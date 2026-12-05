# Roborock — Projekt-Hinweise

Symcon-Modulbibliothek zur Steuerung von Roborock-/Xiaomi-Saugrobotern
(`IPSModuleStrict`, zwei Module).

## Struktur

- `Roborock IO/module.php` — I/O-Instanz: UDP-Kommunikation (miIO-Protokoll, Port 54321),
  Cloud-Login (Xiaomi-Konto inkl. 2FA-Verifizierung), Warteschlange (keinen WebHook mehr: Karten-Upload und
  Joystick sind entfernt, `tests/check-webhook.php`)
- `Roborock Robot/module.php` — Geräteinstanz: Variablen, Timer, Karte, Formular
  (das Konfigurationsformular wird **im Code** aufgebaut — `FormElements()`/`FormActions()`,
  keine form.json)
- `Roborock Robot/roborock_vacuum.php` — Gerätedefinitionen (Modelle, Verbrauchsmaterial,
  Fan-Power-Stufen je Modell)
- `Roborock Robot/RRMapFileParser.php` / `RRMapDraw.php` — Kartendaten parsen/zeichnen
- `libs/VariablePresentations.php` — Presentation-Helfer (statt Legacy-Profilen)
- `library.json` (Repo-Wurzel) — Version, Build, Datum (Build-Konvention siehe globale CLAUDE.md)

## Branches

Gearbeitet und released wird auf **`master`**, dem einzigen Branch; darauf zeigen auch
die Store-Releases. Die früheren Zweige `test_v21`, `Beta`, `Old_Version` und `master_v11`
gibt es nicht mehr (Stand 24.09.2026) — ihre Commits liegen sämtlich in der master-Historie.

## Übersetzungen

Englische Texte sind die Übersetzungsschlüssel; deutsche Übersetzungen in
`Roborock Robot/locale.json` bzw. `Roborock IO/locale.json`. Da das Formular im Code
aufgebaut wird, gelten auch die `'caption'/'label'/'suffix'`-Literale in module.php als
Schlüssel. Vollständigkeit prüfen mit:

```
php tests/check_locale.php
```

(läuft auch in der CI; viele de-Schlüssel werden nur dynamisch genutzt — z. B.
Wochentage, Statusnamen — und erscheinen deshalb als „verwaist", das ist kein Fehler).

## Darstellungen prüfen

```
php tests/check_presentations.php
```

Prüft, dass jede Darstellung im Quelltext nur Parameter setzt, die es in dieser Darstellung
gibt (Symcon 9.1 validiert das selbst); läuft auch in der CI.

Die Einträge der Listenparameter (`INTERVALS`, `OPTIONS`) sieht diese Prüfung nicht. Das
übernimmt `tests/check-presentation-parameters.php`: Er legt eine Instanz mit allen Schaltern an
und vergleicht jede Variable mit der Ausgabe von `IPS_GetPresentation()` vom nuc
(`tests/fixtures/darstellungen_nuc_9.1/`). Anlass war die Store-Ablehnung der Stable am
25.11.2026: `valueEnumeration()` schrieb im Intervall `Color`, die Wertanzeige kennt dort nur
`ColorActive`/`ColorValue` (die Aufzählung dagegen heißt das Feld `Color`). Symcon warnt dann
beim Anlegen „Entry in parameter INTERVALS includes unknown sub-parameters“. Verwendet das Modul
eine weitere Darstellung, deren Definition dort als Fixture ablegen.

## Kartenzeichnung: Bildpunkte sind festgehalten

```
php tests/check-map-rendering.php
```

Zeichnet eine synthetische Karte über alle Zeichenwege von `RRMapDraw` und vergleicht die
Bildpunkte je Maßstab (1,0 / 1,5 / 2,0) gegen festgehaltene Prüfsummen. Der Test ist
entstanden, um `declare(strict_types=1)` abzusichern: Der Kartenpfad rechnet durchweg mit
`float` — `getImage(float $scale)` reicht den Maßstab bis in jede Zeichenmethode — und
übergibt die Ergebnisse an GD-Funktionen, die `int` erwarten.

Casts an den GD-Aufruf, nicht an die Berechnung — `drawObstacles` rechnet mit
`round($x - imagesx(...) / 2)` weiter (Grundsätze: globale Checkliste Punkt 7). Ändert sich
der Zeichencode absichtlich, die Karte ansehen und die Sollwerte mit `MAP_HASH_ERMITTELN=1`
neu ermitteln. Lokal braucht der Lauf GD: `php -d extension=gd tests/check-map-rendering.php`.

## Modultests gegen den Kernel-Stub

`tests/harness.php` bindet das Modul an den offiziellen Kernel-Stub (`symcon/SymconStubs`,
Submodul `tests/stubs`, gepinnt; nach dem Klonen `git submodule update --init`). Der Harness
ersetzt nur die Roborock IO: `SendDataToParent()` liefert `$ioAntwort` — `"false"` ist das, was
die echte IO bei ausbleibender Antwort zurückgibt. Neue Tests als `tests/check-*.php` mit
`require_once __DIR__ . '/harness.php'` und in die CI (Schritt „Modultests“) eintragen.

Der Stub ist strenger als der Kernel: Lesen einer noch nicht registrierten Property/eines
Attributs wirft eine Exception (das `@` fängt sie nicht), `$_IPS` gibt es im CLI-PHP nicht.
Solche Stellen im Modul robust machen, nicht im Test umgehen.

## Debug: Zugangsdaten werden maskiert

Robot und IO binden `libs/DebugMaskTrait.php` ein: Er überschreibt `SendDebug()` und ersetzt in jeder
Textausgabe (Format 0) die Werte unter `token`, `ssecurity`, `serviceToken`, `passToken`, `_sign`,
`password` sowie die Geheimnisse aus `DebugSecrets()` (Geräte-Token) durch `***` plus die letzten vier
Zeichen. Grund: Das Debug liest jede KI mit Lesezugriff über den MCP-Server. Neue Debug-Ausgaben
brauchen deshalb keine eigene Maskierung; neue Geheimnisse gehören in die Schlüsselliste bzw. in
`DebugSecrets()`. Die Karten-URL bleibt bewusst unmaskiert (signiert, verfällt, zum Testen nützlich).

**Auch Rückgaben sind ein Ausgang** (Blindtest 04.10.2026): `RequestData()` gibt bei sofortigen Anfragen
Auftrag und Antwort zusammen zurück — ohne das Token (`unset($data['token'])`), denn die Rückgabe vieler
`Roborock_*`-Funktionen liest eine KI direkt. Geheimnisse aus `DebugSecrets()` können im Reload-Fenster `false`
sein; der Trait prüft deshalb `is_string()`. Test: `tests/check-return-values.php`, `tests/check-debug-secrets.php`.

## Besonderheiten

- Die DND-Zeiten (`dnd_starttime`/`dnd_endtime`) sind Unix-Timestamps mit
  DateTime-Presentation „nur Uhrzeit" (`VariablePresentations::timeOnly()`, DATE=0/TIME=2).
- `GetValueFormatted()` wird an mehreren Stellen zur Anzeige verwendet — Presentations
  der betroffenen Variablen nicht entfernen, ohne diese Stellen zu prüfen.
- Timeout beim UDP-Senden ist bewusst 5 s (`load_multi_map` braucht länger als 2 s).
- Gerätebefehle aus `RequestAction` gehen sofort an den Sauger (`sendImmediately`); maßgeblich ist
  der erste Befehl (`deviceRequests[0]['result']`: `ok`, `rejected`, `silent`, `unclear`). Scheitert
  er, setzt `RequestAction` die Variable auf den Wert vor der Aktion zurück, und `RequestData`
  schickt keine Folgeabfragen mehr hinterher (auch der Karten-Timer bleibt aus, `ActionCommandFailed()`). **Abgelehnt ist nur, was das Fehlerobjekt des Saugers
  trägt** (`{"error":{"error":{"code":…}}}`); andere `error`-Antworten verpackt die IO selbst
  (`_validateResponse`, z. B. falsche Message-ID) — dann ist offen, ob der Befehl ausgeführt wurde.
  Test: `tests/check-action-failure.php`.
- **Keine Aktion liest eine Datei, deren Pfad der Aufrufer bestimmt** (Store-Review Punkt 1). Bis
  build 110 las der Ident `LoadMapFile` jeden übergebenen Pfad als Karte ein, ein Entwicklungsrest.
  Lokale Dateien liest das Modul nur aus dem eigenen Modulordner. Test: `tests/check-local-files.php`.
- **Die Mindestversion folgt der Basisklasse** (Anmerkung des Symcon-Reviews zur Stable 2.6 build 117):
  `IPSModuleStrict` gibt es seit Symcon 8.1, `compatibility.version` in `library.json` nennt deshalb
  mindestens 8.1, und beide README nennen dieselbe Version. Test: `tests/check-compatibility.php`.
- **„Letzte Reinigung“ (`last_cleaning`) ist für das Archiv gedacht** (seit 2.7): ein JSON-Objekt je
  Reinigung (`start`, `end`, `duration`, `area`, `error`, `completed`), geschrieben in
  `WriteLastCleaning()`. Jeder Schreibvorgang wird beim Anwender ein Archiveintrag, deshalb schreibt
  das Modul nur einen neueren Start oder denselben Start mit geänderten Werten.
  Die Archivierung schaltet das Modul nicht selbst ein. Die Schlüsselnamen stehen in beiden README
  und sind damit Schnittstelle. Die Variable wird versteckt angelegt (`IPS_SetHidden` nur, wenn
  `RegisterVariableString` sie neu erstellt hat). Test: `tests/check-last-cleaning.php`.
- **Reinigungsdatensätze kommen einzeln und in zeitlicher Folge** (Code-Review 05.12.2026): Nach
  `get_clean_summary` fragt das Modul nur an, was noch nicht im Attribut `cleaning_records` steht, dazu
  den jüngsten Datensatz zur Nachkontrolle (`CleanRecordsToRequest()`), älteste zuerst. Der nächste folgt
  erst, wenn der vorige angekommen ist (`RequestNextCleanRecord()`, Buffer `clean_record_queue`). Bleibt
  eine Antwort aus, endet die Reihe: `WriteLastCleaning()` übergeht jeden Start vor dem gespeicherten,
  eine jüngere Reinigung darf die ältere deshalb nie überholen. Die IO verwirft nach einer gescheiterten
  Anfrage den Rest ihrer Schlange, darum steht vor der neuen Reinigung keine Anfrage nach Bekanntem.
  Dass die ID eines Datensatzes seine Startzeit ist, ist nur am S6 MaxV belegt; sonst bleibt es bei fünf.
- **Gespeicherten Stand älterer Versionen mitdenken** (Code-Review 2.4): Eine neue, abgeleitete
  Variable wird in `ApplyChanges` aus dem vorhandenen Attribut gefüllt (sonst bleibt sie nach dem
  Update leer, z. B. `cleaning_records_text`), und Fremdtext wird **beim Lesen** gereinigt, nicht nur
  beim Empfang (`GetMapStatusOptions`). Tests stellen den alten Stand mit `attributSetzen()` des
  Harness nach.
