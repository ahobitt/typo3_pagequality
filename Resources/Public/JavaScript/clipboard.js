/*
 * This file is part of the TYPO3 extension "ue_pagequality".
 */

/**
 * Copies text to the clipboard where the browser allows it.
 *
 * Only the Clipboard API is used, and only in a secure context (HTTPS or
 * localhost), where the browser applies its own permission model. There is
 * deliberately no workaround for insecure contexts: where the API is missing,
 * the caller selects the visible text and the editor presses Ctrl+C. The README
 * explains why ("Hinweis zu Virenscannern").
 *
 * @param {string} text
 * @returns {Promise<boolean>} Whether the text is now in the clipboard
 */
export async function copyText(text) {
  if (!canCopy()) {
    return false;
  }

  try {
    await navigator.clipboard.writeText(text);
    return true;
  } catch (ignored) {
    // Permission denied or document not focused.
    return false;
  }
}

/**
 * @returns {boolean}
 */
export function canCopy() {
  return window.isSecureContext === true
    && typeof navigator.clipboard?.writeText === 'function';
}

/**
 * Selects the contents of a visible element, so the editor only has to press
 * Ctrl+C. The same thing a person does with the mouse, nothing more.
 *
 * @param {Element} element
 */
export function selectContents(element) {
  const selection = window.getSelection();
  if (!selection) {
    return;
  }

  const range = document.createRange();
  range.selectNodeContents(element);
  selection.removeAllRanges();
  selection.addRange(range);
}
