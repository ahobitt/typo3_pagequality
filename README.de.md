# ue_pagequality — Seitenqualitäts-Assistent für TYPO3 v14

*English version: [README.md](README.md)*

Bewertet eine Seite in drei gleichrangigen Dimensionen — Auffindbarkeit (SEO),
Zitierfähigkeit (GEO) und Barrierefreiheit — und verlinkt jeden Befund direkt
auf den Datensatz, der zu ändern ist. Optional schlägt ein lokal betriebenes
Sprachmodell Meta-Beschreibungen vor.

Die Extension prüft das gerenderte
Ergebnis einer Seite auf Auffindbarkeit, Zitierfähigkeit und Barrierefreiheit.
Sie ist kein 1:1-Ersatz für `yoast_seo`: Yoast SEO for TYPO3 wird aktiv
weiterentwickelt (v12 unterstützt TYPO3 14). Übernommen sind Fokus-Keyphrase
(hier „Hauptthema") samt Migration, Cornerstone („Wichtige Seite") und die
Snippet-Vorschau. Bewusst oder noch nicht übernommen sind Social-Vorschau,
interne Linkvorschläge und die Erzeugung strukturierter Daten — Letztere gehört
ins Sitepackage oder eine Schema-Extension; diese Extension prüft sie nur. Umgekehrt fehlen Yoast
die Barrierefreiheits- und GEO-Prüfungen, die Vorschau versteckter Seiten und
die Analyse des tatsächlich ausgelieferten HTML.

## Screenshots

![Seitenmodul mit einer Statuszeile zur Seitenqualität über den Inhaltselementen: Auffindbarkeit 35, Zitierfähigkeit 50, Barrierefreiheit 67, geprüfte Sprache und Zeitpunkt der letzten Prüfung](https://raw.githubusercontent.com/ahobitt/typo3_pagequality/main/Documentation/Images/page-module-panel.png)

*Im Seitenmodul: eine Statuszeile über dem Inhalt — drei Werte, die geprüfte Sprache, der Zeitpunkt der Prüfung.*

![Aufgeklappte Statuszeile mit Suchergebnis-Vorschau, den vier dringendsten Befunden mit Link „Hier beheben“ sowie Seitenaufrufen, Einstiegen und Verweildauer aus Matomo](https://raw.githubusercontent.com/ahobitt/typo3_pagequality/main/Documentation/Images/page-module-panel-details.png)

*Aufgeklappt: Suchergebnis-Vorschau, die dringendsten Befunde mit direktem Link zum Feld und Nutzungszahlen aus Matomo — getrennt von den Werten.*

![Backend-Modul Seitenqualität mit drei Wertekarten, der Suchergebnis-Vorschau und den ersten Befunden zur Auffindbarkeit mit den Schaltflächen „Hier beheben“ und „Beschreibung vorschlagen“](https://raw.githubusercontent.com/ahobitt/typo3_pagequality/main/Documentation/Images/backend-module-report.png)

*Der vollständige Bericht unter Inhalt → Seitenqualität.*

![Drei Vorschläge des Sprachmodells für die Meta-Beschreibung, jeweils mit Zeichenzahl und Kopieren-Schaltfläche, dazu ein Link zum Feld Meta-Beschreibung](https://raw.githubusercontent.com/ahobitt/typo3_pagequality/main/Documentation/Images/ai-meta-description-suggestions.png)

*Vorschläge für die Meta-Beschreibung von einem selbst betriebenen Sprachmodell. Jeder wird gegen die empfohlene Länge geprüft; gespeichert wird nichts automatisch.*

![Konsolenausgabe von pagequality:analyse für 23 Seitenversionen auf 13 Seiten: Tabellen der Seitenversionen mit den meisten Problemen und der langsamsten, mit Werten und Abrufzeiten](https://raw.githubusercontent.com/ahobitt/typo3_pagequality/main/Documentation/Images/cli-bulk-analysis.png)

*Massenanalyse auf der Kommandozeile, mit Abruf- und Gesamtzeit pro Seitenversion.*

## Anforderungen

- TYPO3 ^14.3
- PHP ^8.3
- Erreichbarkeit des eigenen Frontends vom Webserver aus (die Analyse ruft die
  gerenderte Seite ab)
- Optional: OpenAI-kompatibler Inferenz-Endpunkt (Ollama, vLLM, LiteLLM)
- Optional: `EXT:linkvalidator` für die Linkprüfung (ohne sie meldet der Check
  sich sauber als nicht verfügbar ab)

## Installation

**Composer-Modus:**

```bash
composer require ahobitt/pagequality
vendor/bin/typo3 extension:setup
vendor/bin/typo3 cache:flush
```

**Classic Mode:** `ue_pagequality` über *Admin Tools → Extensions → Get
Extensions* aus dem TYPO3 Extension Repository installieren oder von
[extensions.typo3.org](https://extensions.typo3.org/extension/ue_pagequality)
herunterladen und dort hochladen. Danach *Admin Tools → Maintenance → Analyze
Database Structure* ausführen.

Die Extension bringt bewusst keine `ext_emconf.php` mit — die ist seit TYPO3
v14.2 abgekündigt, die Metadaten stehen in der `composer.json` (inklusive
`extra.typo3/cms.version` und einem leeren `providesPackages` für den Classic
Mode). TER-Uploads mit Tailor ab 2.1 kommen ohne sie aus.

## Konfiguration

Alles unter *Administration → Einstellungen → Extension Configuration →
ue_pagequality*.

| Schlüssel | Bedeutung |
|---|---|
| `analysis.requestTimeout` | Timeout beim Abruf der zu prüfenden Seite |
| `analysis.additionalPageTypes` | Eigene Seitentypen (doktype-Nummern, durch Komma getrennt), die wie eine Standardseite rendern, z. B. `50` — siehe unten |
| `ai.enabled` | Hauptschalter. Aus = es verlässt keine Anfrage TYPO3 |
| `ai.baseUrl` | z. B. `https://ollama.example.org` (ohne `/v1` oder `/api`) |
| `ai.textModel` | Modellbezeichner |
| `ai.siteDescription` | Wem die Website gehört, fließt in den Prompt ein — z. B. `Website einer deutschen Universität`. Leer = neutraler Prompt |
| `ai.apiMode` | `ollama` (Standard) oder `openai` — siehe unten |
| `ai.contextLength` | Kontextfenster pro Anfrage, nur native API (Standard 8192) |
| `ai.maxTokens` | maximale Antwortlänge in Tokens (Standard 1000) |
| `ai.requestTimeout` | Großzügig wählen, lokale Modelle brauchen beim Cold Start lange |
| `ai.token` | Leer lassen und stattdessen `UE_PAGEQUALITY_AI_TOKEN` setzen |
| `ai.rateLimit` | Anfragen pro Backend-Nutzer und Stunde |

**Warum die native Ollama-API der Standard ist.** Denkende Modelle wie Gemma 4
liefern über den OpenAI-kompatiblen Endpunkt `/v1/chat/completions` ein leeres
`content`-Feld und legen den gesamten Text in ein separates `reasoning`-Feld —
ein bekanntes Ollama-Verhalten (Issue #15288). Abschalten lässt sich der
Denkmodus nur über die native API mit `"think": false`. Dort lässt sich
außerdem das Kontextfenster pro Anfrage setzen; Ollamas Voreinstellung ist klein
genug, um längere Seitentexte still abzuschneiden. `openai` bleibt für Server,
die kein Ollama sind, oder für ein Gateway, das nur die OpenAI-Schnittstelle
durchreicht. Im OpenAI-Modus wird `reasoning_effort: none` mitgeschickt — das
befolgen manche Modelle (Qwen 3.5), nicht alle.

Kommt trotzdem eine leere Antwort zurück, sagt die Fehlermeldung, woran es lag:
nur Denkinhalt, aufgebrauchtes Token-Budget oder unbekannt.

**Die Anfrage im Terminal prüfen:**

```bash
vendor/bin/typo3 pagequality:suggest --page=20 --language=1
vendor/bin/typo3 pagequality:suggest --page=20 --show-prompt --raw
```

Geht denselben Weg wie der Knopf im Backend — Seite rendern, Prompt bauen,
Modell fragen —, zeigt aber die Konfiguration, die Antwortzeit und bei einem
Fehler den rohen Austausch: welcher Endpunkt, was gesendet, was zurückkam.
Umgeht den Vorschlags-Cache und das Anfragelimit, zeigt also immer, was das
Modell gerade tut.

Das Token gehört in die Umgebung, nicht in die Datenbank:

```bash
UE_PAGEQUALITY_AI_TOKEN=…
```

## Nutzung und Auffindbarkeit (Matomo, Search Console)

Neben der Qualität einer Seite zeigt die Extension, ob sie genutzt und gefunden
wird. Diese Zahlen sind strikt von der Qualitätsbewertung getrennt: Sie fließen
in keinen SEO-, GEO- oder Barrierefreiheitswert ein. Eine gute Seite mit wenig
Besuchern ist nicht schlecht — vielleicht ist ihr Thema schlicht selten gefragt.

| | misst | Quelle | fließt in die Werte ein |
|---|---|---|---|
| **SEO, GEO, Barrierefreiheit** | Qualität der Seite | gerendertes HTML | ja — das sind die Werte |
| **Matomo, Search Console** | Nutzung und Sichtbarkeit | externe Dienste | **nein** |

Beide Bereiche werden bewusst nicht zu einem Gesamtwert vermischt. Eine
Gesamtnote aus „gut gemacht" und „oft besucht" wäre weder das eine noch das
andere, und eine Redakteurin könnte nicht erkennen, woran sie arbeiten soll.

### Einrichten

```bash
vendor/bin/typo3 extension:setup
```

In der Extension-Konfiguration `analytics.enabled`, `analytics.matomo.enabled`,
`analytics.matomo.baseUrl` und `analytics.matomo.siteId` setzen. Das Token kommt
ausschließlich aus der Umgebung:

```bash
UE_PAGEQUALITY_MATOMO_TOKEN=...
```

Für das Token einen eigenen Matomo-Nutzer mit reinem Lese-Recht („view") auf
genau diese Website anlegen, keinen Admin-Zugang. Das Token wird nur im
POST-Body übertragen, erscheint nie in einer URL und damit in keinem
Server- oder Proxy-Log, und es wird aus jeder Fehlermeldung entfernt.

### Search Console einrichten

Die Anmeldung läuft über ein Google-Cloud-Dienstkonto — ohne Nutzerinteraktion,
ohne ablaufende Refresh-Tokens, und ohne Googles PHP-Bibliothek: Die Extension
signiert die Anmeldung selbst mit OpenSSL.

1. In der Google Cloud Console ein Projekt wählen oder anlegen und unter
   „APIs & Services" die **Google Search Console API** aktivieren.
2. Ein Dienstkonto anlegen. Rollen im Cloud-Projekt braucht es keine.
3. Für das Dienstkonto einen JSON-Schlüssel erzeugen und **außerhalb des
   Webroots** ablegen, lesbar nur für den Nutzer, unter dem TYPO3 und der
   Scheduler laufen (`chmod 600`). Eine Datei unterhalb des öffentlichen
   Verzeichnisses weist die Extension ab — dort wäre sie herunterladbar.
4. In der Search Console unter *Einstellungen → Nutzer und Berechtigungen* die
   E-Mail-Adresse des Dienstkontos mit **eingeschränkter** Berechtigung
   hinzufügen. Lesen genügt.
5. In der Umgebung den Pfad zur Datei setzen — den Pfad, nicht den Inhalt:

   ```bash
   UE_PAGEQUALITY_GSC_CREDENTIALS_FILE=/etc/typo3/secrets/search-console.json
   ```

6. In der Extension-Konfiguration `analytics.searchConsole.enabled` und die
   Property setzen, exakt wie in der Search Console: `https://www.example.org/`
   (URL-Präfix, mit Schlussslash) oder `sc-domain:example.org`.

Angefordert wird ausschließlich der Lese-Scope `webmasters.readonly`. Das
Dienstkonto handelt immer als es selbst, nie im Namen einer Person. Der
Token-Endpunkt ist fest im Code hinterlegt und wird nicht aus der Schlüsseldatei
gelesen, damit eine manipulierte Datei die signierte Anmeldung nicht an einen
fremden Server schicken kann. Tokens leben eine Stunde und werden nur im
Arbeitsspeicher des laufenden Befehls gehalten.

Die häufigsten Meldungen und was sie bedeuten:

| Meldung | Ursache |
|---|---|
| *API is not enabled in the Cloud project* | Schritt 1 fehlt |
| *The service account … has no access to the property* | Schritt 4 fehlt, oder die Property ist anders geschrieben |
| *invalid_grant – Invalid JWT Signature* | Schlüssel widerrufen oder Datei beschädigt |
| *invalid_grant – … reasonable timeframe* | Die Serveruhr geht falsch; NTP prüfen |
| *quota is exhausted* | Kontingent erschöpft; der nächste Lauf versucht es erneut |

### Abrufen

```bash
vendor/bin/typo3 pagequality:metrics
vendor/bin/typo3 pagequality:metrics --page=2 --depth=2 --provider=matomo
vendor/bin/typo3 pagequality:metrics --force
```

`--page`, `--depth` und `--language` funktionieren wie bei `pagequality:analyse`;
beide Befehle nutzen denselben Seitenbaum-Durchlauf und dieselbe Sprachauswahl.
Ohne `--force` werden Seiten übersprungen, deren aktueller Zeitraum schon
vollständig vorliegt — gescheiterte Anbieter werden beim nächsten Lauf erneut
versucht. Als Scheduler-Task täglich, **nach** `pagequality:analyse`: Die Analyse
speichert die tatsächlich gerenderte Canonical-URL, und die Metriken greifen
darauf zu, ohne die Seite erneut zu rendern.

Ein Anbieter, der ausfällt, hält die anderen nicht auf. Der Befehl meldet
ihn, speichert für die betroffenen Seiten „Fehler" statt Null, und endet nur
dann mit einem Fehlercode, wenn jeder Anbieter für jede Seite gescheitert ist.

### Wie gerechnet wird

**Sammelabruf.** Pro Anbieter und Zeitraum geht **eine** Anfrage raus, die das
ganze Angebot liefert (bei Matomo `Actions.getPageUrls` mit `flat=1`); danach
wird per URL zugeordnet. Einzelabrufe wären bei tausenden Seiten tausende
Anfragen.

**Zeitraum.** 28 volle Tage, verglichen mit den 28 Tagen direkt davor. Der
Zeitraum endet drei Tage vor heute (`analytics.lagDays`), weil die Search
Console ihre Zahlen mit zwei bis drei Tagen Verzug veröffentlicht; ein Ende
„gestern" machte die letzten Tage systematisch zu niedrig und verfälschte jeden
Trend. Beide Anbieter nutzen denselben Zeitraum.

**Welche URL.** Matomo zählt die tatsächlich aufgerufene Adresse, die Search
Console bündelt nach Canonical. Die Canonical wird nur genutzt, wenn sie auf die
Seite selbst zeigt. Zeigt sie auf eine andere Seite, ordnet Google die Suchdaten
dieser anderen Seite zu — sie hier zu übernehmen, zählte sie doppelt. Die Seite
wird dann gekennzeichnet. Verglichen wird nach Normalisierung: Schlussslash,
http/https, Großschreibung im Host, Prozentkodierung und Tracking-Parameter
spielen keine Rolle; mehrere erfasste Varianten einer Seite werden addiert.

**Welche Search-Console-Zahlen.** Klicks, Impressionen, Klickrate und
durchschnittliche Position, dazu die Top-Suchanfragen. Die Seitenzahlen kommen
aus einer Abfrage über die ganze Property, geblättert in Schritten von 25 000
Zeilen. Einzelabfragen braucht es nur für die Suchanfragen, und nur für Seiten,
die überhaupt in der Suche erschienen sind — die meisten Seiten eines großen
Auftritts tun das nie. Ist das Kontingent erschöpft, hört der Abruf der
Suchanfragen sofort auf, die Seitenzahlen bleiben erhalten. Mehrere Schreibweisen
einer Seite werden korrekt zusammengeführt: Klicks und Impressionen addiert, die
Klickrate aus den Summen neu berechnet statt gemittelt, die Position nach
Impressionen gewichtet.

Die Suchanfragen heißen bewusst **Top-Suchanfragen**: Die API liefert die
obersten Zeilen, und die Search Console lässt seltene Anfragen aus
Datenschutzgründen ganz weg. Die aufgeführten Klicks ergeben deshalb meist
weniger als die Summe der Seite.

**Mehrere Hosts in einer Matomo-Site.** Zeilen mit vollständiger URL werden nur
nach Host und Pfad zugeordnet, nie über den Pfad allein. Nur Zeilen, die Matomo
ohne URL liefert, fallen auf den Pfad zurück — umfasst die Site-ID mehrere Hosts
(etwa `www.` und `blog.`), ist das für solche Zeilen mehrdeutig. Dann einmal gegen
die konkrete Matomo-Konfiguration prüfen.

**Welche Matomo-Zahlen.** Seitenaufrufe, Einstiege und durchschnittliche Zeit auf
der Seite (bei mehreren Varianten nach Seitenaufrufen gewichtet). Nicht
übernommen werden eindeutige und wiederkehrende Besucher: Sie hängen an der
Wiedererkennung von Personen, die Matomo ohne Cookies nur schätzen kann.

**Trends.** Zählwerte als Prozentveränderung, die Klickrate in Prozentpunkten,
die Position mit umgekehrter Richtung — eine kleinere Zahl ist besser. Bei
Vorwert null steht „neu" statt einer Division durch null. Ist der Vorzeitraum
nicht abrufbar, wird kein Trend gezeigt statt eines falschen.

**Status.** Jeder Anbieter hat pro Seite einen von fünf Zuständen: Daten,
keine Daten, nicht zurückgegeben, Fehler, abgeschaltet. „Keine Daten" ist ein
Befund — die vollständige Antwort enthielt die Seite nicht. „Nicht
zurückgegeben" ist keiner: Die Search-Console-Antwort wurde am Sicherheitslimit
von 100 000 Zeilen abgeschnitten, die Seite kann jenseits davon liegen. „Fehler"
ist ebenfalls keiner und wird nie als Null angezeigt.

**Vollständigkeit.** Ein Lauf ohne `--force` überspringt eine Seite nur, wenn
**jeder** angefragte und eingeschaltete Anbieter für den Zeitraum ein
endgültiges Ergebnis hat. Ein reiner Matomo-Lauf macht einen späteren
Search-Console-Lauf also nicht wirkungslos, und ein nachträglich eingeschalteter
Anbieter wird beim nächsten Lauf abgefragt. Jeder Anbieter trägt seinen eigenen
Zeitstempel; „Zuletzt aktualisiert" nennt den ältesten der angezeigten.

**Aktualität der URL.** Die bei der Analyse gespeicherte Adresse wird nur
genutzt, solange die Seite seither nicht geändert wurde. Nach einer
Slug-Änderung, deren Analyse fehlschlug, fragt der Metrik-Lauf die neue Route ab
statt der alten — sonst landeten die Zahlen der alten URL unter der neuen. Eine
bewusste Lücke: Ist der Zeitraum einer Seite schon vollständig abgerufen, wird
sie am selben Tag nicht erneut gefragt, auch nach einer Slug-Änderung. Da der
Zeitraum täglich weiterwandert, erledigt sich das am nächsten Tag; die
Alternative wäre, bei jedem Lauf für jede Seite die URL neu aufzulösen.

### Anzeige

**Im Seitenmodul** bleibt die Statuszeile unverändert: drei Qualitätswerte,
sonst nichts. Erst nach „Details anzeigen" erscheint unterhalb der
Qualitätsbefunde der Abschnitt *Performance* — Zeitraum und letzte
Aktualisierung, die Zahlen je Anbieter mit Veränderung zum Vorzeitraum, die drei
häufigsten Suchanfragen und die Hinweise. Ist nur ein Anbieter eingeschaltet,
erscheint nur dieser; ist Analytics ganz aus, gibt es den Abschnitt nicht.

**Im Modul** gliedert eine Sprungnavigation den Bericht in *Qualität*,
*Performance* und *Google-Suche*; dort stehen die zehn Top-Suchanfragen als
Tabelle. Keine Reiter: Abschnitte mit Überschriften sind einfacher, per Tastatur
und Screenreader ohne Umweg erreichbar, und die Seite bleibt durchsuchbar.

Weder Panel noch Modul fragen je einen externen Dienst an — auch nicht beim
Aufklappen. Sie lesen gespeicherte Zeilen. Kann selbst das nicht gelingen, etwa
weil nach einem Update `extension:setup` noch nicht lief und die Tabelle fehlt,
erscheint ein Hinweis; das Seitenmodul und der Qualitätsbericht bleiben davon
unberührt.

Veränderungen erscheinen als Pfeil mit Text, **ohne Rot und Grün**. Weniger
Seitenaufrufe sind nicht per se schlecht, und die Zahlen sollen nicht
überbewertet werden; gewertet wird allein bei den Qualitätsampeln. Die Zahlen
folgen dem Format der Backend-Sprache (12.430 im deutschen, 12,430 im englischen
Backend). Sind die Zahlen älter als drei Tage, weist ein Hinweis darauf hin, dass
der Scheduler-Task vermutlich nicht mehr läuft.

### Hinweise

Einfache Regeln, jede mit einer Beobachtung und einer Sache zum Nachsehen — kein
Wert, keine Note, keine Aussage wie „diese Seite ist schlecht". Die Regeln stehen
in `AnalyticsInsightService`; eine neue ist eine Methode.

| Hinweis | Bedingung (je 28 Tage) |
|---|---|
| Oft angezeigt, selten angeklickt | ≥ 500 Impressionen **und** eine für die Position klar niedrige Klickrate: < 5 % bis Platz 3, < 2 % bis Platz 6, < 1 % bis Platz 10. Jenseits von Platz 10 ist eine niedrige Rate normal. |
| Potenzial für bessere Platzierungen | ≥ 500 Impressionen, Ø Position 5 bis 15 |
| Viel Suchverkehr, schwacher SEO-Wert | ≥ 100 Klicks, SEO-Wert unter 70 |
| Wichtige Seite, selten aufgerufen | als *Wichtige Seite* markiert, < 50 Seitenaufrufe |
| Canonical zeigt auf eine andere Seite | erklärt, warum die Suchdaten fehlen |

Die Schwelle der Klickrate ist absichtlich positionsabhängig und niedrig
angesetzt: Echte Klickkurven liegen deutlich darüber, gemeldet werden nur die
klaren Fälle. Die Mindestvolumen halten kleine Seiten aus dem Rauschen heraus.
Und jede Regel nutzt nur tatsächlich abgerufene Zahlen — ist ein Dienst
ausgefallen, entsteht kein Hinweis. Unbekannt ist nicht null.

### Keine Wartezeit im Backend

Weder Modul noch Panel analysieren, während die Seite aufgebaut wird. Eine
Seite per HTTP zu rendern kann auf einem großen Auftritt viele Sekunden dauern;
auf einem Produktivsystem wurden beim Öffnen von Seiten ohne gespeicherten Bericht 8 bis 32
Sekunden gemessen, mit nichts als dem Ladebalken des Backends. Fehlt ein
Bericht, öffnet das Modul sofort und startet die Prüfung im Browser — mit
Fortschrittsanzeige, Sekundenzähler und nach 15 Sekunden dem Hinweis, dass die
Dauer davon abhängt, wie schnell TYPO3 die Seite ausliefert.

Damit Redakteure gar nicht erst warten, hält ein **häufiger zweiter
Scheduler-Task** die Berichte frisch:

```bash
# alle 15 Minuten: nur Seiten ohne Bericht oder seither geändert
vendor/bin/typo3 pagequality:analyse --page=1 --depth=99 --only-stale
```

`--only-stale` prüft pro Seitenversion mit wenigen schnellen Datenbankabfragen,
ob der gespeicherte Bericht noch zur Seite passt, und rendert nur die übrigen.

**Wo die Zeit hingeht.** Jede Analyse misst ihre HTTP-Anfragen an das Frontend
einzeln und getrennt von der eigentlichen Prüfung. Das Modul zeigt unten zum
Beispiel „Die letzte Prüfung dauerte 28,6 s: Abruf der Seite 28,3 s
(2 Anfragen), Prüfung 0,3 s". Der Befehl gibt die Zeiten als Spalten aus und
listet die fünf langsamsten Seiten. Liegt die Zeit fast vollständig im Abruf,
rendert TYPO3 die Seite langsam — oder der Weg vom Server zu seiner eigenen
öffentlichen Adresse ist lang. Die Prüfungen selbst brauchen Millisekunden.

### Scheduler

Beide Befehle prüfen standardmäßig bis zu 20 000 Seiten (`--limit`). Eine
niedrigere Voreinstellung hatte bei knapp 10 000 Seiten stillschweigend nur die
ersten 500 geprüft.

Beide Befehle sind als Scheduler-Task registrierbar (*Scheduler → Neue Aufgabe →
Konsolenbefehl ausführen*). Die Reihenfolge zählt, weil die Metriken die bei der
Analyse gespeicherte Canonical-URL nutzen:

```bash
# nachts, zuerst die Qualität, danach die Nutzungsdaten
vendor/bin/typo3 pagequality:analyse --page=1 --depth=6 \
  && vendor/bin/typo3 pagequality:metrics --page=1 --depth=6
```

Der Befehl endet mit einem Fehlercode, wenn jeder **eingeschaltete** Anbieter
für jede Seite gescheitert ist; abgeschaltete zählen dabei nicht mit.

`pagequality:metrics` überspringt Seiten, deren Zeitraum schon vollständig
vorliegt. Ein zweiter Lauf am selben Tag kostet deshalb kaum Anfragen und holt
nur nach, was beim ersten fehlgeschlagen ist.

### Datenschutz

Gespeichert werden ausschließlich aggregierte Werte pro Seite und Zeitraum:
keine IP-Adressen, keine Besucher-IDs, keine einzelnen Sitzungen. Frühere
Zeiträume bleiben `analytics.retentionDays` Tage erhalten (Standard 365, 0 =
unbegrenzt) und werden nach jedem Metrik-Lauf entfernt. Ohne diese Grenze käme
pro Seitenversion jeden Tag eine Zeile hinzu — bei 5 000 Seitenversionen fast
zwei Millionen im Jahr, obwohl nur die jüngste angezeigt wird und die schon den
Vergleichszeitraum enthält.

Eine Einschränkung, die in die Abstimmung mit dem Datenschutz gehört: Die
Top-Suchanfragen sind Texte, die Menschen eingegeben haben. Google filtert
seltene Anfragen heraus, und gespeichert werden nur die häufigsten zehn pro
Seite. Auf Personenseiten können darunter trotzdem Namen stehen — etwa „Professor
Müller Sprechzeiten". Das sind die Namen öffentlich aufgeführter Beschäftigter,
keine Angaben über die Suchenden. Deshalb sind die Suchanfragen **standardmäßig
aus** (`analytics.searchConsole.maxQueries = 0`) — nach Abstimmung mit dem
Datenschutz auf z. B. 10 setzen. Dann kostet jede Seite mit Impressionen einen
eigenen Abruf pro Lauf.

Keine Zugangsdaten landen in der Datenbank, in Logs, im Backend oder in URLs. Das
Matomo-Token reist nur im POST-Body, das Search-Console-Token nur im
Authorization-Header, und beide werden aus jeder Fehlermeldung entfernt. Das
Objekt, das den privaten Schlüssel hält, verbirgt ihn bei jeder Debug-Ausgabe.

## Umstieg von Yoast SEO

Übernommen werden die Fokus-Keyphrase (hier: **Hauptthema**) und das
Cornerstone-Kennzeichen (hier: **Wichtige Seite**). Beide Felder stehen in den
Seiteneigenschaften im SEO-Reiter, direkt nach der Meta-Beschreibung — dort, wo
Redakteure sie von Yoast gewohnt sind.

```bash
vendor/bin/typo3 extension:setup
vendor/bin/typo3 upgrade:run uePageQuality_yoastMigration
```

Der Wizard überschreibt nie einen Wert, der hier schon gesetzt ist, und fasst die
Yoast-Daten nicht an. Er ist wiederholbar, aber nur für Lücken: Ein erneuter
Lauf übernimmt Keyphrases von Seiten, deren Feld hier noch leer ist — neu
angelegte Seiten oder solche, die erst jetzt in Yoast eine Keyphrase bekommen.
Wird eine bereits übernommene Keyphrase danach **in Yoast geändert**, kommt diese
Änderung nicht mehr an; der Wert hier hat Vorrang. Die Übergangszeit sollte
deshalb kurz sein: übernehmen, prüfen, dann in Yoast nicht mehr pflegen. Die
Rückkehr bleibt schlicht: Yoast behalten.

Die beiden Felder folgen unterschiedlichen Übersetzungsregeln, und der Wizard
behandelt sie entsprechend:

- Das **Hauptthema** ist übersetzbar. Jede Zeile behält ihren eigenen Wert, eine
  englische Seite ihre englische Keyphrase.
- **Wichtige Seite** gilt sprachübergreifend — eine Seite trägt den Auftritt oder
  nicht. Maßgeblich ist die Standardsprache. Yoast hat das Flag pro Zeile
  geführt, eine Übersetzung kann also von ihrer Standardsprache abweichen. Der
  Wizard zählt solche Fälle, meldet sie und gleicht die Übersetzung an. Weil er
  per SQL am DataHandler vorbeischreibt, der das sonst übernähme, synchronisiert
  er ausdrücklich.

Das Hauptthema fasst 255 Zeichen. Die Yoast-Quellspalte ist ein `tinytext` ohne
Längenbegrenzung im TCA; ein kürzeres Ziel ließe MySQL im nicht-strikten Modus
beim Migrieren still abschneiden.

Vor dem Lauf lohnt ein Blick, ob Synonyme und verwandte Keyphrases überhaupt
genutzt werden — sie werden nicht übernommen:

```sql
SELECT MAX(CHAR_LENGTH(tx_yoastseo_focuskeyword)) AS max_length FROM pages;
SELECT SUM(tx_yoastseo_focuskeyword_synonyms <> '') AS pages_with_synonyms FROM pages;
SELECT COUNT(*) AS related_keyphrases FROM tx_yoastseo_related_focuskeyword;
```

Nicht übernommen werden verwandte Keyphrases und Synonyme sowie Prominent Words.

**Was die Felder bewirken.** Das Hauptthema prüft `seo.focusTopic` gegen Titel,
Überschrift, Einleitung, Meta-Beschreibung, Zwischenüberschriften und
Seitenadresse — als eine Meldung statt Yoasts sechs Einzelbewertungen: „Fehlt in:
Meta-Beschreibung, Zwischenüberschriften" sagt in einer Zeile, was zu tun ist.
Der Abgleich behandelt deutsche Komposita und Pluralformen („Lehramt" findet
„Lehramtsstudium", „Studiengänge" findet „Studiengang").

Die wichtige Seite ändert die Erwartung: Fehlt einer gewöhnlichen Seite das
Hauptthema, bleibt das still — es ist eine redaktionelle Entscheidung. Fehlt es
einer wichtigen Seite, ist das ein Problem. Das Kennzeichen ist ein
Exclude-Feld, weil die Entscheidung, welche Seiten den Auftritt tragen, bei der
Redaktionsleitung liegt; das Hauptthema dagegen kann jede Redakteurin setzen.

## Benutzung

**„Hier beheben" öffnet nur die betroffenen Felder.** TYPO3 kennt keinen
URL-Parameter für einen bestimmten Reiter, und ein Reiter ließe die Redakteurin
immer noch unter seinen Feldern suchen. Der Link öffnet deshalb über
`columnsOnly` ein Formular mit genau den Feldern des Befunds: bei fehlender
Beschreibung die Meta-Beschreibung, beim Titel Seitentitel *und* SEO-Titel —
denn welcher gerendert wird, entscheidet das Template. Beim Hauptthema erscheint
das Thema zusammen mit den Seitenfeldern, in denen es fehlt. Seit v13 wird
`columnsOnly` als Array pro Tabelle übergeben; die frühere kommagetrennte
Zeichenkette funktioniert nicht mehr.

**Kopieren funktioniert auch ohne HTTPS.** `navigator.clipboard` gibt es nur in
einem sicheren Kontext, also unter HTTPS oder `localhost`. Ein über reines HTTP
erreichtes Testsystem hat es gar nicht, und der Aufruf scheitert dort lautlos.
`clipboard.js` nutzt die Clipboard-API, wo es sie gibt. Fehlt sie, bleibt der
Text markiert und eine Meldung bittet um Strg+C — nie ein Klick, der nichts tut.

**KI-Vorschläge erscheinen am Befund.** Direkt unter der Meta-Beschreibung, mit
„Kopieren" je Vorschlag und einem Link auf das Feld. Während der Anfrage zeigt
der Knopf den Ladezustand und darunter den Hinweis, dass der erste Aufruf bis zu
einer Minute dauern kann, während das Modell geladen wird. Schlägt die Anfrage
fehl, steht die Meldung des Servers an derselben Stelle.

**Panel im Seitenmodul.** Über den Inhaltselementen steht eine einzige Zeile:
die drei Werte mit Ampel, die geprüfte Sprachfassung, der Prüfzeitpunkt und
„Details anzeigen". Das Panel sitzt zwischen Redakteurin und dem Inhalt, den sie
bearbeiten will — standardmäßig ist es eine Statusleiste, kein Bericht.
Aufgeklappt zeigt es Anzahl Probleme und Hinweise, die vier dringendsten Befunde
mit Direktlink und die Knöpfe zum Prüfen und zum vollen Bericht. Eingehängt über
`ModifyPageLayoutContentEvent`.

Aufgeklappt steht als Erstes die **Suchergebnis-Vorschau**: Seitenname, Adresse
als Breadcrumb, Titel und Beschreibung, so wie ein Suchergebnis sie zeigt. Zwei
Entscheidungen dahinter:

- *Aus dem gerenderten HTML, nicht aus den Seitenfeldern.* Templates hängen
  meist den Seitennamen an den Titel, und EXT:seo überschreibt ihn mit dem
  SEO-Titel. Eine Vorschau aus den Feldern zeigte einen Titel, den keine
  Suchmaschine je anzeigt. Deshalb wird der Snippet mit dem Bericht gespeichert
  und nach einer Änderung erst mit „Erneut prüfen" aktuell — wie der Rest des
  Berichts auch.
- *Gekürzt vom Browser, nicht nach Zeichenzahl.* Suchmaschinen kürzen nach
  Pixelbreite; „WWW" und „iii" sind gleich lang, aber sehr verschieden breit.
  Ein Kasten in Breite und Schrift eines Suchergebnisses lässt den Browser
  messen. Screenreader lesen weiterhin den vollen Text.

Fehlt die Meta-Beschreibung, zeigt die Vorschau kursiv die Einleitung der Seite —
das ist der Ausschnitt, den eine Suchmaschine dann am ehesten selbst wählt — mit
einem entsprechenden Hinweis. Gezeigt wird das Desktop-Layout; eine
Mobil-Ansicht gibt es nicht.

Das Aufklappen ist ein natives `<details>`: kein JavaScript, von Haus aus per
Tastatur bedienbar, kein Backend-Request. Der Zustand wird bewusst nicht
gemerkt — jede Seite beginnt kompakt, weil man sie in der Regel bearbeiten und
nicht bewerten will.

Die Ampel wird grün ab 90 Punkten. Das ist bewusst streng: Mit den Gewichten der
Barrierefreiheits-Checks landet eine Seite mit einem einzigen Bild ohne
Alternativtext bei 79. Eine Schwelle von 75 zeigte sie grün — die Redakteurin
hielte die Seite für erledigt, während ein Screenreader an genau diesem Bild
scheitert.

Das Panel prüft nie von selbst — sonst ginge bei jedem Öffnen des Seitenmoduls
eine HTTP-Anfrage ans Frontend. Es zeigt den gespeicherten Bericht, warnt
auffällig, wenn die Seite seither geändert wurde, und bietet sonst den Knopf an.

Seite und Sprache kommen aus dem `PageContext` des Requests, nicht aus den
Query-Parametern: Das Seitenmodul verwaltet seine Sprachauswahl darüber und
sendet `languages[]`, nicht `language`. Die Query-Parameter bleiben als Fallback,
und jeder Fehler beim Lesen des `PageContext` wird verschluckt — ein
Qualitätspanel darf das Seitenmodul nicht mitreißen.

Im Sprachvergleich blendet das Panel die Werte aus und bittet um Auswahl einer
einzelnen Sprache. `getPrimaryLanguageId()` liefert 0 sowohl für „Standardsprache"
als auch für „mehrere gleichzeitig", ein Wert mit deutschem Etikett neben einer
englisch-französischen Gegenüberstellung wäre also schlicht irreführend.

In einem Workspace blendet sich das Panel aus. Die Analyse rendert das
Live-Frontend, nicht den Workspace-Entwurf; ein guter Wert für Inhalte, die der
Redakteur gerade gar nicht bearbeitet, wäre schlimmer als gar keiner.

Der AJAX-Endpunkt des Panels ist ein eigener, der keine Berechtigung für das
Qualitätsmodul verlangt. Sonst sähe eine Redakteurin mit Zugriff auf das
Seitenmodul den Knopf und bekäme beim Klick einen 403. Abgesichert ist er über
`PageAccessService` mit Webmount, `PAGE_SHOW` und Backend-Sprachberechtigung.

**Backend-Modul** unter *Inhalt → Seitenqualität*: Seite im Baum wählen, Bericht
lesen, über „Hier beheben“ direkt in den betroffenen Datensatz springen.

**Massenanalyse** für die zentrale Webredaktion:

```bash
vendor/bin/typo3 pagequality:analyse --page=1 --depth=4
```

`--language` steht standardmäßig auf `all`: Pro Seite werden die Standardsprache
und jede Sprache geprüft, für die tatsächlich ein Übersetzungsdatensatz
existiert. Bei einem Fallback rendert eine fehlende Übersetzung zwar die
Standardsprache, aber die unter einer zweiten Sprach-ID abzulegen würde den
Bericht verdoppeln und vor allem suggerieren, die Übersetzung sei geprüft
worden.

Eine einzelne Sprache geht weiterhin mit `--language=1`. Wichtig dabei: Die
Sprach-ID ist die aus Ihrer Site-Konfiguration, nicht „0 gleich Deutsch" — wenn
Englisch die Standardsprache ist, ist Englisch die 0.

Der Command ist als Scheduler-Task registrierbar (`schedulable: true`). Nachts
laufen lassen, morgens liegt die Arbeitsliste vor.

## Architektur

```
Classes/
├── Analysis/     PageAnalyzer, PageDocumentFactory, ScoreCalculator,
│                 ReadabilityAnalyzer + Readability/-Profile (Deutsch, Englisch),
│                 GermanDateExtractor, StructuredDateCollector,
│                 PreviewTokenService, JsonLdWalker, PageChangeTimestampService
├── Analytics/    MetricsCollector, Anbieter unter Matomo/ und SearchConsole/,
│                 AnalyticsInsightService, TrendCalculator, UrlNormalizer
├── Middleware/   PreviewMiddleware (frontend)
├── Check/        CheckInterface + 20 Checks in Seo/ Geo/ Accessibility/
├── Ai/           SuggestionProviderInterface, OllamaClient, PromptFactory, RateLimiter
├── Backend/      Modul- und AJAX-Controller, Presenter, Event-Listener fürs Seitenmodul
├── Command/      AnalyzePagesCommand, UpdateMetricsCommand, SuggestDescriptionCommand
├── Domain/       AnalysisResultRepository, PageMetricsRepository, BrokenLinkRepository
├── Upgrades/     YoastMigrationWizard
├── Enum/ Model/  Enums und Value Objects (aus der DI ausgenommen)
└── Exception/
```

Drei Entscheidungen, die den Rest erklären:

**Serverseitige Analyse des gerenderten HTML.** Geprüft wird, was ausgeliefert
wird — inklusive Ausgabe anderer Extensions, TypoScript und Seitentemplate.
Redaktionelle Quelldaten allein würden das nicht zeigen.

**Berichte werden nicht invalidiert, sondern als veraltet markiert.** Gespeichert
wird der `tstamp` der Seite zum Prüfzeitpunkt. Ändert sich die Seite, zeigt das
Modul „Bericht ist älter als die letzte Änderung“, statt den Bericht
verschwinden zu lassen.

**Versteckte Seiten werden über ein eigenes Vorschau-Token geprüft.** Abgerufen
wird zuerst die öffentliche URL — eine Live-Seite wird also exakt so analysiert,
wie sie ausgeliefert wird. Erst bei 401/403/404 fasst die Extension mit einem
HMAC-signierten Token nach. Das Weiterreichen des Backend-Cookies wäre
naheliegender gewesen, scheitert aber am nächtlichen CLI-Lauf, der keine Session
hat.

**Redirects werden beim ersten Abruf nicht verfolgt.** TYPO3 kann einen
Zugriffsfehler mit einem `RedirectLoginErrorHandler` beantworten, der anonyme
Besucher auf die Login-Seite schickt. Würde die Extension dem folgen, bekäme sie
HTTP 200 und analysierte die Login-Seite als Inhalt der geschützten Seite —
ein formal gültiger, inhaltlich völlig falscher Bericht ohne jede
Fehlermeldung. Ein 3xx wird deshalb wie ein 403 behandelt: erst Vorschau
versuchen. Liefert die Vorschau 200, ist es ein Zugriffs-Redirect. Leitet auch
sie um, ist es ein gewöhnlicher Canonical- oder Slash-Redirect und wird
verfolgt — aber nur zu einem Host, der zu einer der konfigurierten Sites gehört
(Port eingeschlossen). Wohin ein Redirect führt, entscheidet, wer einen
Redirect-Datensatz oder eine Seite bearbeitet; ihm überallhin zu folgen, ließe
ihn den Webserver eine beliebige Adresse abrufen lassen, auch im eigenen Netz,
und Teile der Antwort im Bericht lesen.

**Welche Seitentypen geprüft werden.** Standardseiten immer. Eigene
Seitentypen einer Site, die wie eine Standardseite rendern — ein Studiengang,
ein Blogbeitrag — werden in der Extension-Konfiguration unter
`analysis.additionalPageTypes` ergänzt, als doktype-Nummern durch Komma
getrennt. Verweise, Mount Points und Links auf externe URLs antworten mit einem
Redirect, Ordner und Abstandhalter rendern nichts Eigenes; sie werden nie
geprüft, egal was eingetragen ist. Das Panel im Seitenmodul erscheint dort
nicht, und der Seitenbaum-Durchlauf beider Befehle steigt durch sie hindurch,
ohne sie selbst zu erfassen — ein Bereich unter einem Verweis oder Ordner wird
also trotzdem geprüft.

Die doktype-Nummer eines Seitentyps steht in der Registrierung des
Seitentyps im Sitepackage, oder in der Datenbank:

```sql
SELECT doktype, COUNT(*) FROM pages WHERE deleted = 0 GROUP BY doktype;
```

**Die URL wird mit einem vorschautauglichen Router-Context erzeugt.** Der Router
lädt den Seitendatensatz, um den Slug zu bilden — mit gewöhnlichem
Frontend-Context kann er eine versteckte oder zeitgesteuerte Seite nicht laden
und fällt auf die Site-Root zurück. Die antwortet mit 200, der Vorschau-Fallback
greift also gar nicht, und die Startseite würde als die versteckte Seite
bewertet. Derselbe stille Fehlertyp wie beim Login-Redirect, deshalb dieselbe
Vorsichtsmaßnahme wie im Core-Preview: ein geklonter Context mit sichtbaren
versteckten und zeitgesteuerten Seiten, nur für die Adressbildung.

**Signiert wird die Ziel-URL, nicht die Seiten-ID.** Die Middleware läuft vor der
Seitenauflösung und kennt die `pageUid` noch gar nicht — sie kennt nur die URL.
Eine frühere Fassung las die `pageUid` aus dem Token und prüfte gegen genau
diesen Wert; die Prüfung war damit tautologisch und ein Token für eine versteckte
Seite öffnete jede andere. Die `pageUid` reist weiterhin als signierte Nutzlast
mit, dient aber ausschließlich dem Nachschlagen der `fe_group`. Autorisierend ist
die URL.

Vorschau-Antworten werden vom Page-Cache ausgenommen, damit eine versteckte Seite
nicht anschließend öffentlich ausgeliefert wird. Der Parameter wird von der
Middleware aus Request und URI entfernt, bevor die Seitenauflösung läuft, und
steht zusätzlich in `cacheHash.excludedParameters` — bei erzwungener
cHash-Prüfung würde ein unbekannter dynamischer Parameter sonst genau den
zweiten Abruf scheitern lassen, für den der Mechanismus existiert.

**Die Vorschau verschiebt die Uhr, statt die Zeitsteuerung abzuschalten.**
`includeScheduledRecords` würde alle zeitgesteuerten Datensätze gleichzeitig
sichtbar machen: Auf einer Seite, die morgen startet, stünde Inhalt, der gestern
endete, neben Inhalt, der nächste Woche beginnt — ein Zustand, den die Seite nie
hat. Stattdessen wird ein Vorschau-Zeitpunkt gesetzt (`DateTimeAspect`,
`SIM_ACCESS_TIME`): bei einer künftigen Seite deren `starttime`, bei einer
abgelaufenen ihr letzter gültiger Moment. Das beantwortet die Frage, die
Redakteure tatsächlich stellen — wie sieht die Seite aus, wenn sie live geht?

Zeitfenster und Zugriffsschutz werden dabei in *einem* Durchlauf über die
Rootline aufgelöst, weil TYPO3 sie mit `extendToSubpages` gemeinsam vererbt: Ein
Bereich, der morgen startet, hält auch seine Unterseiten bis dahin zurück. Der
wirksame Start ist der späteste, das wirksame Ende das früheste aller geltenden
Werte.

Die `fe_group`
wird über die gesamte Rootline gesammelt, weil `extendToSubpages` die
Beschränkung nach unten vererbt; simuliert wird dabei die Magic Group −2, die
jeder eingeloggte Frontend-Nutzer trägt. Der Sonderfall −1 („bei Login
verbergen") löst bewusst keine Simulation aus — eine Session würde genau die
Seite verstecken, die gerendert werden soll. Innerhalb einer Ebene ist `fe_group` eine
ODER-Bedingung: `fe_group = "5,7"` heißt „Gruppe 5 genügt, Gruppe 7 genügt".
Simuliert wird deshalb genau eine der beiden — beide zu simulieren wäre nicht
falsch, aber unnötig, und zeigte im Zweifel Inhalte, die an eine der Gruppen
gebunden sind. Über Ebenen hinweg wirken die Bedingungen dagegen kumulativ: Eine
Seite unterhalb eines geschützten Bereichs muss beide erfüllen, also steuert
jede einschränkende Ebene eine eigene Gruppe bei.

Das weicht bewusst von TYPO3s eigenem Vorschau-Link ab, der nur die
nächstgelegene Einschränkung simuliert — dessen `ADMCMD`-Parameter trägt schlicht
nur eine Gruppe. Maßgeblich ist aber, was TYPO3 beim *Zugriff* tut:
`checkRootlineForIncludeSection` blockiert, sobald irgendeine Rootline-Seite mit
`extendToSubpages` den Zugriff verweigert. Wer eine Seite unter zwei
unterschiedlich geschützten Bereichen sehen kann, ist folglich in einer Gruppe
je Bereich. Nur die nächstgelegene zu simulieren modellierte einen Besucher, der
die Seite gar nicht erreicht — die Vorschau liefe dann in einen 404.
`nestedAccessRestrictionsAreAllSatisfied()` in den Funktionaltests entscheidet
die Frage: Der Test besteht mit der kumulativen Auflösung und schlägt mit einer
nächstgelegenen fehl.

**Ampeln mit Text.** Jede Dimension bekommt einen farbigen Punkt, die Zahl, eine
Statusangabe in Worten („Gut", „Verbesserungswürdig", „Handlungsbedarf") und
einen Balken. Die Farbe trägt die Aussage nie allein — ein Werkzeug, das auf
fremden Seiten WCAG 1.4.1 prüft, darf nicht selbst daran scheitern. Die
Farbtokens haben eine Dark-Mode-Variante, weil das v13+-Backend beide Themes
kennt.

Simuliert wird eine **angemeldete** Sitzung, nicht nur ein Satz Gruppen. Ein
`UserAspect` aus bloßen Gruppen lässt `isLoggedIn()` false, sodass Bedingungen
wie `[frontend.user.isLoggedIn]` weiterhin einen anonymen Besucher sehen. Die
Gruppe wird deshalb auch in das `FrontendUserAuthentication`-Objekt selbst
geschrieben (`user`, `userGroups`), und der Aspect entsteht über dessen
`createUserAspect()` — sonst sähen Extensions und Fluid-Konstrukte wie
`f:security.ifHasRole`, die das rohe Objekt lesen, weiterhin einen Gast ohne
Gruppen. Eine bestehende echte Sitzung behält ihre Identität, die Gruppe kommt
nur hinzu. Die Middleware läuft nach der
Frontend-Authentifizierung, damit die Gruppensimulation nicht überschrieben
wird.

**Lesbarkeit misst je Sprache mit der passenden Formel.** Deutsch nach Amstad,
Englisch nach Flesch Reading Ease, jeweils mit eigener Abkürzungsliste und
eigener Silbenheuristik. Das steckt in `ReadabilityProfileInterface` — eine
weitere Sprache ist eine Klasse. Satztrennung, Wortzählung und
Langsatz-Erkennung sind sprachunabhängig und liegen im gemeinsamen
`ReadabilityAnalyzer`.

Für Sprachen ohne Profil meldet sich der Check als nicht zutreffend ab, statt
eine Zahl auszugeben, die autoritativ aussieht und nichts bedeutet. Dasselbe gilt
weiterhin für `geo.structuredDataConsistency`: Der Datums-Erkenner versteht nur
deutsche Schreibweisen, und „October 21, 2026" als Widerspruch zu melden wäre
schlimmer, als nicht zu prüfen.

**KI-Vorschläge folgen der Sprache der Seite.** Der Prompt zieht den Sprach-Tag
aus der Site-Konfiguration; eine englische Seite bekommt einen englischen
System-Prompt. Die Sprache ist Teil des Cache-Fingerprints.

**Ein technischer Fehler ist kein „nicht zutreffend".** Bricht ein Check ab,
ergibt das `Severity::Error`. Beide verlassen die Wertung, bedeuten aber das
Gegenteil voneinander: „es gab nichts zu messen" gegen „wir konnten nicht
messen". Eine Dimension mit einem gescheiterten Check zeigt deshalb gar keine
Zahl, sondern „nicht vollständig messbar" — ein Defekt, der als 100 Punkte
erscheint, ist die gefährlichste Fehlerart, die ein Qualitätsdashboard haben
kann. Die Konsole gibt dort `n/a` aus. Der Sortierrang hängt am Enum selbst
(`Severity::getSortOrder()`) statt an einer Nachschlagetabelle: Ein neuer Fall
lässt `match` laut scheitern, statt still eine Lücke zu hinterlassen — genau so
war `Error` einmal beim Sortieren zu einem undefinierten Array-Schlüssel
geworden.

**Gespeicherte Berichte werden angezeigt, nicht nur datiert.** Beim erneuten
Öffnen einer Seite wird der gespeicherte Bericht aus der Datenbank
wiederhergestellt und dargestellt; der Veraltet-Hinweis ist ein Banner darüber,
kein Ersatz dafür. Verglichen wird gegen das Maximum aus `pages.tstamp` und den
`tt_content.tstamp` der Seite, weil das Bearbeiten eines Inhaltselements den
Zeitstempel der Seite nicht anfasst. Mitgezählt werden auch
`sys_file_reference`, weil ein geänderter Alternativtext sonst unsichtbar
bliebe, und Inhalte mit `sys_language_uid = -1`. Der Zeitstempel wird *vor* dem
Rendern gelesen, damit eine Änderung während des Requests nicht auf einen
Bericht über den alten Stand gestempelt wird.

Nicht erfasst bleiben Datensätze, die Plugins rendern (News, Termine, eigene
Tabellen) sowie Template- und TypoScript-Änderungen. Zuverlässig wäre dafür nur
eine gezielte Invalidierung über DataHandler-Ereignisse oder Cache-Tags.

**Widersprüche werden asymmetrisch geprüft.** `geo.structuredDataConsistency`
verlangt, dass jedes Datum aus den strukturierten Daten im sichtbaren Text
vorkommt — nicht umgekehrt. Der Text darf beliebig viele weitere Termine nennen,
ohne dass alle ausgezeichnet sein müssen. Das hat eine nützliche Eigenschaft:
Ein zu großzügiger Datums-Erkenner führt zu *weniger* Meldungen, nie zu mehr.
Der Fehler geht also in die sichere Richtung.

**`NotApplicable` statt stiller Erfolg.** Eine Seite ohne Bilder bekommt keine
Punkte dafür, dass ihr keine Alternativtexte fehlen. Solche Ergebnisse fließen
gar nicht in den Score ein.

## Einen eigenen Check hinzufügen

Eine Klasse, sonst nichts. Registrierung läuft über `_instanceof` in der
`Services.yaml`:

```php
final readonly class MyCheck implements CheckInterface
{
    public function getIdentifier(): string { return 'seo.myRule'; }
    public function getDimension(): Dimension { return Dimension::Seo; }

    public function run(AnalysisContext $context): CheckResult
    {
        return CheckResult::create(
            $this->getIdentifier(),
            $this->getDimension(),
            Severity::Problem,
            'check.seo.myRule.failed',
            editTarget: EditTarget::pageProperties($context->getEditablePageUid()),
            weight: 2,
        );
    }
}
```

Dazu drei XLF-Keys: `check.seo.myRule.title`, `.help` und je einen pro Zustand.

## Hinweis zu Virenscannern

Windows Defender hat zwei frühere Fassungen dieser Extension als
`Trojan:Win32/MalUri.A!cl` gemeldet — eine heuristische Cloud-Erkennung per
maschinellem Lernen, keine Signatur bekannter Schadsoftware. Beide Male lag ein
echtes Muster zugrunde, beide sind beseitigt:

**Skriptelemente, in PHP zusammengesetzt.** Ein Test baute seine Testseite, indem
er ein JSON-LD-Skriptelement per Verkettung um eine Variable legte. Das ist nicht
von PHP-Schadcode zu unterscheiden, der Skripte in Webseiten einschleust.
Testseiten mit Skriptelementen liegen deshalb als HTML-Dateien unter
`Tests/*/Fixtures/`.

**Zwischenablage aus einem versteckten Feld beschrieben.** Der Kopierknopf hatte
für unsichere Kontexte einen Rückfallweg: ein unsichtbares Textfeld außerhalb des
Bildschirms, aus dem der ältere Browser-Kopierbefehl in die Zwischenablage
schrieb. Das ist die Technik von „ClickFix"- und Pastejacking-Angriffen, die einen
Befehl in die Zwischenablage legen und dann zum Einfügen in den Ausführen-Dialog
auffordern. Kopiert wurde zwar immer der sichtbare Vorschlag, den die
Redakteurin angeklickt hatte — eine Extension für ein Redaktions-Backend sollte
das Muster trotzdem nicht ausliefern. `clipboard.js` nutzt nur noch die
Clipboard-API, und die gibt es nur unter HTTPS. Über reines HTTP markiert der
Knopf den Text, und die Redakteurin drückt Strg+C.

Regeln für künftige Änderungen: keine Skriptelemente aus PHP-Zeichenketten
zusammensetzen, nicht aus versteckten Elementen in die Zwischenablage schreiben,
und keine pauschalen Scanner-Ausnahmen für das Projektverzeichnis.

## Qualitätssicherung

```bash
composer ci                    # php-cs-fixer, PHPStan Level 8, Unit-Tests
composer ci:tests:functional   # braucht eine Testdatenbank
composer fix:php:cs
```

Unit- und Functional-Tests haben getrennte Konfigurationen unter
`Build/phpunit/`, weil das Testing Framework für beide unterschiedliche
Bootstraps mitbringt: Nur der funktionale legt eine echte TYPO3-Testinstanz mit
Datenbank an.

Der GitHub-Actions-Workflow `.github/workflows/ci.yml` führt die funktionalen
Tests als eigenen Pflichtjob aus, nicht innerhalb von `composer ci`. Sie dauern
länger — aber Vorschau-Token, versteckte Seiten und Frontend-Gruppen lassen sich
mit Unit-Tests überhaupt nicht absichern, der Job darf also nicht optional sein.
Die funktionalen Tests laufen über SQLite, ein Datenbank-Service ist nicht
nötig.

`typo3/coding-standards` liefert die PSR-12-Konfiguration des Cores. Als
Pflicht-Check in der CI lassen, sonst erodiert das nach dem dritten Sprint.

## Was noch nicht drin ist

**Englische Datumsanalyse.** `geo.structuredDataConsistency` steigt auf
englischen Seiten weiterhin aus. Die eigentliche Arbeit dabei ist nicht die
Monatsliste, sondern die Mehrdeutigkeit von `10/21/2026` gegen `21/10/2026` —
falsch geraten wäre das wieder ein stiller Fehler.

**Alt-Text-Befunde verlinken nicht auf das Bild.** Vom gerenderten `<img>` führt
kein Weg zurück zur `sys_file_reference`. Lösbar, indem das Seitentemplate eine
`data-uid` ausgibt oder die FAL-Referenzen der Seite gegengeprüft werden.

**Befunde abnehmen.** Es gibt keine Möglichkeit, einen Befund als bewusste
redaktionelle Entscheidung abzuhaken. Ohne das wird kein Bericht je grün — und
ein Bericht, der nie grün wird, wird nicht mehr gelesen. Braucht eine kleine
Tabelle mit Seite, Check-ID, Pflichtbegründung, Person und Zeitpunkt.

**Sprachumschalter im Modul.** Der `language`-Parameter wird ausgewertet, hat
aber keine Oberfläche.

**FormEngine-Panel in den Seiteneigenschaften.** Das Panel im Seitenmodul deckt
den Alltag ab; in den Seiteneigenschaften säße es näher an den Feldern, die es
bemängelt — vor allem für den KI-Vorschlag zur Meta-Beschreibung. Zurückgestellt,
weil TYPO3 v14 in der FormEngine mehrere APIs abgekündigt hat
(`OuterWrapContainer`, `FormResultCompiler`, `TcaDescription fieldInformation`).
Ein Custom Node sollte gegen die laufende 14.3 geschrieben werden, nicht blind.

**Alt-Text-Vorschläge.** `SuggestionProviderInterface` ist dafür ausgelegt; die
Batch-Verarbeitung via Scheduler steht mit `AnalyzePagesCommand` schon bereit.
Sinnvoll erst, wenn auf dem Inferenz-Server ein Vision-Modell verfügbar ist.

**Duplikat-Erkennung** (gleiche Titel/Beschreibungen über den Seitenbaum) — die
Datenhaltung im Repository ist darauf vorbereitet.

## Release (für Maintainer)

Veröffentlicht wird im TER über `.github/workflows/publish.yml`, sobald ein
Versions-Tag gepusht wird.

1. Neue Version in der `composer.json` unter `extra.typo3/cms.version` setzen
   (z. B. `1.0.1`) und committen.
2. Ein annotiertes Tag mit derselben Version anlegen — dessen Nachricht wird zum
   Upload-Kommentar im TER — und pushen:

   ```bash
   git tag -a 1.0.1 -m "Datumsprüfung für ausgeschriebene Monate korrigiert"
   git push origin 1.0.1
   ```

Der Workflow bricht ab, wenn Tag und `extra.typo3/cms.version` voneinander
abweichen. Er braucht das Repository-Secret `TYPO3_API_TOKEN` (ein TER-Token mit
den Scopes `extension:read` und `extension:write`, beschränkt auf
`ue_pagequality`). Packagist übernimmt das Tag von selbst, sobald der
GitHub-Hook eingerichtet ist.

## Support

- Fehlermeldungen und Fragen: <https://github.com/ahobitt/typo3_pagequality/issues>
- Pull Requests sind willkommen: <https://github.com/ahobitt/typo3_pagequality>

Wenn dir die Extension Arbeit abnimmt, kannst du ihre Weiterentwicklung über
[GitHub Sponsors](https://github.com/sponsors/ahobitt) unterstützen.

## Lizenz

Copyright (C) 2026 ahobitt

Dieses Programm ist freie Software; es darf unter den Bedingungen der GNU
General Public License, wie von der Free Software Foundation veröffentlicht,
weitergegeben und/oder verändert werden, entweder gemäß Version 2 der Lizenz
oder (nach Wahl) jeder späteren Version. Siehe [LICENSE](LICENSE).
