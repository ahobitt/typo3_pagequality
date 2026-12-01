/*
 * This file is part of the TYPO3 extension "ue_pagequality".
 *
 * In the quality module this is progressive enhancement - the re-analyse button
 * is an ordinary link that works without JavaScript. In the page module panel
 * the link points at the quality module, which an editor may not be allowed to
 * open, so there the button really does need this script.
 */
import AjaxRequest from '@typo3/core/ajax/ajax-request.js';
import Notification from '@typo3/backend/notification.js';
import { copyText, selectContents } from '@ahobitt/ue-pagequality/clipboard.js';

/**
 * Labels come from the XLF files through addInlineLanguageLabelFile, so this
 * file carries no user facing English.
 */
function label(key, fallback) {
  return (window.TYPO3 && TYPO3.lang && TYPO3.lang['js.' + key]) || fallback;
}

/**
 * The server says exactly what went wrong - "No authenticated backend user",
 * "The AI service could not be reached" - and hiding that behind one generic
 * toast turns every failure into a guessing game.
 */
async function describeError(error, fallbackKey, fallbackText) {
  try {
    const data = await error?.response?.json();
    if (data && typeof data.error === 'string' && data.error !== '') {
      return data.error;
    }
  } catch (ignored) {
    // Not a JSON error response; fall back to the generic message.
  }

  return label(fallbackKey, fallbackText);
}

function prefersReducedMotion() {
  return window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
}

class PageQuality {
  constructor() {
    this.container = document.querySelector('.ue-pagequality');
    if (this.container === null) {
      return;
    }

    this.pageUid = parseInt(this.container.dataset.pageUid, 10);
    this.languageId = parseInt(this.container.dataset.languageId, 10);
    // The panel in the page module and the quality module use different
    // endpoints, because they are reachable with different permissions.
    this.analyseRoute = this.container.dataset.analyseRoute || 'ue_pagequality_analyse';

    // A page without a report: the module opened at once and starts the
    // analysis here, with visible progress, instead of the server holding the
    // whole page back until the analysis is done.
    if (this.container.dataset.autostart === '1') {
      const startButton = this.container.querySelector('[data-action="analyse"]');
      if (startButton !== null) {
        this.analyse(startButton);
      }
    }

    this.container.addEventListener('click', (event) => {
      const suggestButton = event.target.closest('[data-action="suggest-description"]');
      if (suggestButton !== null) {
        event.preventDefault();
        this.suggestDescription(suggestButton);
        return;
      }

      const analyseButton = event.target.closest('[data-action="analyse"]');
      if (analyseButton !== null) {
        event.preventDefault();
        this.analyse(analyseButton);
      }
    });
  }

  /**
   * Fetching and checking a page can take many seconds on a large site. The
   * progress shows that something is happening and for how long, and after a
   * while says why: the duration depends on how fast TYPO3 delivers the page.
   * The button keeps its content (it carries an icon) and is only disabled.
   */
  async analyse(button) {
    if (button.disabled) {
      return;
    }

    button.disabled = true;
    button.setAttribute('aria-busy', 'true');

    const progress = this.container.querySelector('.ue-pagequality-progress');
    const started = Date.now();
    let timer = null;

    if (progress !== null) {
      const text = progress.querySelector('.ue-pagequality-progress__text');
      const elapsed = progress.querySelector('.ue-pagequality-progress__elapsed');
      const hint = progress.querySelector('.ue-pagequality-progress__hint');

      text.textContent = label('analysing', 'Fetching and checking the page …');
      elapsed.textContent = '';
      hint.hidden = true;
      progress.classList.remove('ue-pagequality-progress--failed');
      progress.hidden = false;

      timer = window.setInterval(() => {
        const seconds = Math.round((Date.now() - started) / 1000);
        elapsed.textContent = `${seconds} s`;

        if (seconds >= 15 && hint.hidden) {
          hint.textContent = label('analysingSlow', 'This page takes longer than usual. The duration depends on how fast TYPO3 delivers the page.');
          hint.hidden = false;
        }
      }, 1000);
    }

    try {
      await new AjaxRequest(TYPO3.settings.ajaxUrls[this.analyseRoute])
        .post({ pageUid: this.pageUid, languageId: this.languageId });

      // The report is rendered server side; reloading shows the freshly
      // stored one without duplicating the rendering in JavaScript.
      window.location.reload();
    } catch (error) {
      const message = await describeError(error, 'analysisFailed', 'Analysis failed.');

      if (progress !== null) {
        // The reason stays visible in place; a toast would vanish.
        progress.querySelector('.ue-pagequality-progress__text').textContent = message;
        progress.classList.add('ue-pagequality-progress--failed');
      } else {
        Notification.warning('Page Quality', message);
      }

      button.disabled = false;
      button.removeAttribute('aria-busy');
    } finally {
      if (timer !== null) {
        window.clearInterval(timer);
      }
    }
  }

  /**
   * The suggestions appear right below the finding that asked for them.
   *
   * An earlier version wrote them into one container at the very end of the
   * report, far below the button. Both the loading notice and the result
   * landed out of sight, so a click looked like it did nothing - whether the
   * request had succeeded or was still waiting for the model.
   */
  async suggestDescription(button) {
    const finding = button.closest('.ue-pagequality-finding');
    const output = this.outputFor(finding);
    const previousLabel = button.textContent;

    button.disabled = true;
    button.setAttribute('aria-busy', 'true');
    button.textContent = label('loading', 'Generating suggestions…');

    // A locally hosted model can take a while on its first request, while the
    // weights are loaded. Saying so keeps a slow answer from looking broken.
    this.showStatus(output, label('loadingHint', 'This can take up to a minute the first time.'));

    try {
      const response = await new AjaxRequest(TYPO3.settings.ajaxUrls.ue_pagequality_suggest_description)
        .post({ pageUid: this.pageUid, languageId: this.languageId });
      const data = await response.resolve();

      this.renderSuggestions(output, data, finding);
    } catch (error) {
      const message = error.response && error.response.status === 429
        ? label('rateLimit', 'Rate limit reached.')
        : await describeError(error, 'unavailable', 'The suggestion service is not reachable right now.');

      // Shown in place as well as in a toast: the toast disappears, the
      // explanation next to the button stays until the next attempt.
      this.showStatus(output, message, true);
      Notification.warning('Page Quality', message);
    } finally {
      button.disabled = false;
      button.removeAttribute('aria-busy');
      button.textContent = previousLabel;
    }
  }

  outputFor(finding) {
    const host = finding?.querySelector('.ue-pagequality-finding__body') ?? this.container;

    let output = host.querySelector(':scope > .ue-pagequality-suggestions');
    if (output === null) {
      output = document.createElement('div');
      output.className = 'ue-pagequality-suggestions';
      output.setAttribute('aria-live', 'polite');
      output.tabIndex = -1;
      host.appendChild(output);
    }

    return output;
  }

  showStatus(output, message, isError = false) {
    output.hidden = false;
    output.replaceChildren();

    const paragraph = document.createElement('p');
    paragraph.className = isError
      ? 'ue-pagequality-suggestions__status ue-pagequality-suggestions__status--error'
      : 'ue-pagequality-suggestions__status';
    paragraph.textContent = message;
    output.appendChild(paragraph);
  }

  renderSuggestions(output, data, finding) {
    output.hidden = false;
    output.replaceChildren();

    const heading = document.createElement('p');
    heading.className = 'ue-pagequality-suggestions__heading';
    heading.textContent = label('suggestionsHeading', 'Suggestions');
    output.appendChild(heading);

    const list = document.createElement('ul');

    (data.suggestions || []).forEach((suggestion) => {
      const item = document.createElement('li');

      const text = document.createElement('p');
      // textContent, never innerHTML: model output is untrusted input.
      text.textContent = suggestion.text;
      item.appendChild(text);

      // Length is shown as a number, never as colour alone.
      const meta = document.createElement('p');
      meta.className = 'ue-pagequality-suggestion-meta';
      meta.textContent = `${suggestion.length} ${label('characters', 'characters')}`
        + (suggestion.withinRecommendedLength ? '' : ` — ${label('outsideRange', 'outside the recommended range')}`);
      item.appendChild(meta);

      const copy = document.createElement('button');
      copy.type = 'button';
      copy.className = 'btn btn-default btn-sm';
      copy.textContent = label('copy', 'Copy');
      copy.addEventListener('click', async () => {
        if (await copyText(suggestion.text)) {
          Notification.success('Page Quality', label('copied', 'Copied to clipboard.'));
          return;
        }

        // No clipboard access - over plain HTTP the browser does not offer
        // it. Select the visible text so Ctrl+C finishes the job, and say
        // why. Never fail silently.
        selectContents(text);
        Notification.info(
          'Page Quality',
          label('copyManually', 'One-click copy needs HTTPS. The text is selected - press Ctrl+C.'),
        );
      });
      item.appendChild(copy);

      list.appendChild(item);
    });

    output.appendChild(list);

    // Copying is only half the job; the field to paste into is one click away.
    const editLink = finding?.querySelector('[data-edit-link]');
    if (editLink) {
      const edit = document.createElement('a');
      edit.className = 'btn btn-default btn-sm';
      edit.href = editLink.getAttribute('href');
      edit.textContent = label('editDescription', 'Edit meta description');
      output.appendChild(edit);
    }

    const note = document.createElement('p');
    note.className = 'ue-pagequality-suggestion-meta';
    note.textContent = label('aiNote', 'Suggestions come from the configured AI service and are not saved automatically.');
    output.appendChild(note);

    output.scrollIntoView({ block: 'nearest', behavior: prefersReducedMotion() ? 'auto' : 'smooth' });
    // Keyboard and screen reader users land on the result too, not only
    // sighted mouse users.
    output.focus({ preventScroll: true });
  }
}

export default new PageQuality();
