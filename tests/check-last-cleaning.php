<?php

declare(strict_types=1);

/*
 * Variable „Letzte Reinigung“ (Ident last_cleaning): jede Reinigung einmal als JSON-Objekt.
 *
 * Die HTML-Tabelle und der Klartext der Reinigungsaufzeichnungen sind Darstellung und halten nur die
 * letzten fünf Reinigungen. Wer den Verlauf aus dem Archiv lesen will, braucht je Reinigung genau einen
 * maschinenlesbaren Wert (Auftrag Burkhard 05.12.2026). Deshalb:
 *   - Schlüssel start, end (Unix), duration (Sekunden, vom Sauger gemeldet), area (m²), error, completed;
 *   - geschrieben wird nur eine neuere Reinigung, ein erneut abgeholter Datensatz nicht;
 *   - die Datensätze werden vom ältesten zum jüngsten abgeholt, damit mehrere neue Reinigungen in
 *     zeitlicher Folge ankommen;
 *   - nach dem Update füllt ApplyChanges die Variable aus den gespeicherten Aufzeichnungen.
 *
 * Abholfolge (Code-Review 05.12.2026, Befunde 1 und 2):
 *   - angefragt werden nur Datensätze, die noch nicht gespeichert sind, dazu der jüngste zur Nachkontrolle.
 *     Vorher stand die neue Reinigung hinter vier längst bekannten; scheiterte eine dieser Anfragen, verwarf
 *     die IO den Rest ihrer Schlange und die neue Reinigung fehlte;
 *   - der nächste Datensatz wird erst angefragt, wenn der vorige angekommen ist. Vorher kam nach einer
 *     ausgefallenen Antwort die jüngere Reinigung an, und die ältere galt danach für immer als überholt.
 *
 * Fixtures: tests/fixtures/get_clean_summary_a10.json und get_clean_record_a10_2026-12-05.json, echte
 * Antworten des S6 MaxV (nuc, Instanz 40962, 05.12.2026, per Roborock_RequestRawData);
 * tests/fixtures/antwort_fremde_id.json ist die Hülle, die die IO bei falscher Message-ID weiterreicht.
 * Drei Fälle lassen sich nicht mitschneiden und sind aus den echten Antworten abgeleitet (unten
 * gekennzeichnet): Dauer 0, ein nachträglich korrigierter Datensatz und ein Sauger, dessen Datensatz-IDs
 * keine Startzeiten sind.
 *
 * Aufruf: php tests/check-last-cleaning.php (Exit-Code 1 bei Fehler)
 */

require_once __DIR__ . '/harness.php';

const IDENT = 'last_cleaning';

function wert(RoborockHarness $m, string $ident): ?string
{
    $id = @IPS_GetObjectIDByIdent($ident, $m->id());
    return $id ? (string)GetValue($id) : null;
}

/** @return list<string> alles, was bisher in die Variable geschrieben wurde */
function geschrieben(RoborockHarness $m): array
{
    return $m->geschrieben[IDENT] ?? [];
}

/** @return list<int> die Startzeiten aller Schreibvorgänge, in ihrer Folge */
function geschriebeneStarts(RoborockHarness $m): array
{
    return array_map(static fn(string $j): int => json_decode($j, true)['start'] ?? 0, geschrieben($m));
}

/** Start der Reinigung, die gerade in der Variable steht */
function aktuellerStart(RoborockHarness $m): int
{
    return json_decode((string)wert($m, IDENT), true)['start'] ?? 0;
}

/**
 * Spielt die Roborock IO: beantwortet jede seit $ab gestellte Anfrage nach einem Datensatz in der Folge,
 * in der sie gestellt wurde, auch solche, die erst durch eine Antwort entstehen.
 *
 * $ausfall je Datensatz-ID: 'stumm' heißt, der Sauger antwortet nicht. Die IO gibt dann nach dem Timeout
 * auf und verwirft den Rest ihrer Schlange (Roborock IO/module.php, HandleQueue). Ein Array ist die Antwort,
 * die statt des Datensatzes ankommt; die IO arbeitet danach weiter.
 *
 * @return list<int> die angefragten Datensätze in ihrer Folge
 */
function beantworten(RoborockHarness $m, int $ab, array $antwortJeId, array $ausfall = []): array
{
    $angefragt = [];
    for ($i = $ab; $i < count($m->anfragen); $i++) {
        if ($m->anfragen[$i] !== 'get_clean_record') {
            continue;
        }
        $id          = $m->parameter[$i][0];
        $angefragt[] = $id;
        if (($ausfall[$id] ?? null) === 'stumm') {
            break;
        }
        empfange($m, 'get_clean_record', $ausfall[$id] ?? $antwortJeId[$id]);
    }
    return $angefragt;
}

/** Ein ganzer Abruf: Zusammenfassung, danach die Datensätze. @return list<int> die angefragten Datensätze */
function abholen(RoborockHarness $m, array $summary, array $antwortJeId, array $ausfall = []): array
{
    $ab = count($m->anfragen);
    empfange($m, 'get_clean_summary', $summary);
    return beantworten($m, $ab, $antwortJeId, $ausfall);
}

/** Die Antworten so, wie das Modul sie im Attribut cleaning_records hält (Stand nach früheren Abrufen) */
function alsAttribut(array $antworten): string
{
    $gespeichert = [];
    foreach ($antworten as $antwort) {
        // nicht $fehler nennen: so heißt die Fehlerliste des Harness
        [$start, $ende, $dauer, $flaeche, $fehlercode, $fertig] = $antwort['result'][0];
        $gespeichert[$start] = ['starttime' => $start, 'endtime' => $ende, 'cleaningduration' => $dauer, 'area' => $flaeche / 1000000, 'errors' => $fehlercode, 'completed' => $fertig];
    }
    return json_encode($gespeichert, JSON_THROW_ON_ERROR);
}

/** Instanz, die die Reinigungen $bekannt schon gespeichert hat; „Letzte Reinigung“ steht auf der jüngsten davon */
function instanzMitStand(array $antwortJeStart, array $bekannt): RoborockHarness
{
    $m = neueInstanz(ioAntworten: ['miIO.info' => file_get_contents(__DIR__ . '/fixtures/miio_info_a10.json')]);
    $m->attributSetzen('cleaning_records', alsAttribut(array_map(static fn(int $start): array => $antwortJeStart[$start], $bekannt)));
    IPS_SetProperty($m->id(), 'clean_time', true);
    IPS_ApplyChanges($m->id());
    return $m;
}

$summary = json_decode(file_get_contents(__DIR__ . '/fixtures/get_clean_summary_a10.json'), true, 512, JSON_THROW_ON_ERROR);
$records = json_decode(file_get_contents(__DIR__ . '/fixtures/get_clean_record_a10_2026-12-05.json'), true, 512, JSON_THROW_ON_ERROR);
// Antwort je Start-Zeitstempel (der ist beim S6 MaxV zugleich die ID des Datensatzes)
$antwortJeStart = [];
foreach ($records as $antwort) {
    $antwortJeStart[$antwort['result'][0][0]] = $antwort;
}
// die jüngsten fünf Reinigungen des Mitschnitts, älteste zuerst
[$r1, $r2, $r3, $r4, $r5] = array_reverse(array_slice($summary['result'][3], 0, 5));

$m = neueInstanz(ioAntworten: ['miIO.info' => file_get_contents(__DIR__ . '/fixtures/miio_info_a10.json')]);
IPS_SetProperty($m->id(), 'clean_time', true);
IPS_ApplyChanges($m->id());

echo "Variable\n";
$vid = @IPS_GetObjectIDByIdent(IDENT, $m->id());
pruefe($vid !== false && $vid > 0, 'Variable last_cleaning angelegt, wenn die Reinigungszeiten gewählt sind');
pruefe($vid && IPS_GetVariable($vid)['VariableType'] === VARIABLETYPE_STRING, 'Typ String');
pruefe($vid && IPS_GetName($vid) === 'Last Cleaning', 'Name „Last Cleaning“ (Schlüssel der Übersetzung): ' . ($vid ? IPS_GetName($vid) : '-'));
pruefe(wert($m, IDENT) === '', 'ohne Reinigung leer');
$locale = json_decode(file_get_contents(dirname(__DIR__) . '/Roborock Robot/locale.json'), true, 512, JSON_THROW_ON_ERROR);
pruefe(($locale['translations']['de']['Last Cleaning'] ?? '') === 'Letzte Reinigung', 'deutsch „Letzte Reinigung“');

echo "\nversteckt angelegt (rohes JSON gehört nicht in die Visualisierung)\n";
pruefe($vid && IPS_GetObject($vid)['ObjectIsHidden'] === true, 'beim Anlegen versteckt');
$textId = @IPS_GetObjectIDByIdent('cleaning_records_text', $m->id());
pruefe($textId && IPS_GetObject($textId)['ObjectIsHidden'] === false, 'der Klartext daneben bleibt sichtbar');
// Die Sichtbarkeit gehört nach dem Anlegen dem Anwender (Store-Richtlinien Punkt 11).
IPS_SetHidden((int)$vid, false);
IPS_ApplyChanges($m->id());
pruefe($vid && IPS_GetObject($vid)['ObjectIsHidden'] === false, 'vom Anwender eingeblendet: bleibt nach erneutem Übernehmen sichtbar');

echo "\nerster Abruf, noch nichts gespeichert: älteste zuerst, eine Anfrage nach der anderen\n";
$ab = count($m->anfragen);
empfange($m, 'get_clean_summary', $summary);
$offen = array_keys(array_slice($m->anfragen, $ab, null, true), 'get_clean_record', true);
pruefe(count($offen) === 1, 'nach der Zusammenfassung steht genau eine Anfrage aus (' . count($offen) . ')');
pruefe(($m->parameter[$offen[0] ?? -1][0] ?? null) === $r1, 'es ist die älteste der fünf');
$angefragt = beantworten($m, $ab, $antwortJeStart);
$erwartet  = [$r1, $r2, $r3, $r4, $r5];
pruefe(count($angefragt) === 5, 'fünf Datensätze angefragt (' . count($angefragt) . ')');
pruefe($angefragt === $erwartet, 'die jüngsten fünf, älteste zuerst: ' . implode(', ', $angefragt));

echo "\nfünf Reinigungen kommen an, wie angefragt\n";
$log = geschrieben($m);
pruefe(count($log) === 5, 'je Reinigung ein Schreibvorgang (' . count($log) . ')');
pruefe(geschriebeneStarts($m) === $erwartet, 'in zeitlicher Folge: ' . implode(', ', geschriebeneStarts($m)));

$json  = (string)wert($m, IDENT);
$letzt = json_decode($json, true);
echo '        | ' . $json . "\n";
pruefe(is_array($letzt) && array_keys($letzt) === ['start', 'end', 'duration', 'area', 'error', 'completed'], 'Schlüssel start, end, duration, area, error, completed');
pruefe(($letzt['start'] ?? null) === 1796289742 && ($letzt['end'] ?? null) === 1796290396, 'Start und Ende als Unix-Zeit (jüngste Reinigung)');
pruefe(($letzt['duration'] ?? null) === 654, 'Dauer 654 s als Ganzzahl');
pruefe(is_float($letzt['area'] ?? null) && abs($letzt['area'] - 9.9925) < 0.00001, 'Fläche 9,9925 m² als Kommazahl');
pruefe(($letzt['error'] ?? null) === 0, 'Fehlercode 0');
pruefe(($letzt['completed'] ?? null) === true, 'abgeschlossen als bool');

// 4. Datensatz: Ende - Start = 793 s, der Sauger meldet 755 s; 5. Datensatz: nicht abgeschlossen
$vierter = json_decode($log[1] ?? '{}', true);
pruefe(($vierter['duration'] ?? null) === 755 && ($vierter['end'] ?? 0) - ($vierter['start'] ?? 0) === 793, 'Dauer ist die gemeldete (755 s), nicht Ende minus Start (793 s)');
$fuenfter = json_decode($log[0] ?? '{}', true);
pruefe(($fuenfter['completed'] ?? null) === false, 'abgebrochene Reinigung: completed false');

echo "\nderselbe Stand wird erneut abgeholt\n";
$angefragt = abholen($m, $summary, $antwortJeStart);
pruefe($angefragt === [$r5], 'nur der jüngste Datensatz wird noch einmal angefragt: ' . implode(', ', $angefragt));
pruefe(count(geschrieben($m)) === 5, 'kein weiterer Schreibvorgang (' . count(geschrieben($m)) . ')');
pruefe(wert($m, IDENT) === $json, 'Wert unverändert');

echo "\nDauer 0 (abgeleitet: jüngster Datensatz, zwei Stunden später, Ende = Start, Dauer 0)\n";
$leer                 = $antwortJeStart[1796289742];
$leer['result'][0][0] += 7200;
$leer['result'][0][1] = $leer['result'][0][0];
$leer['result'][0][2] = 0;
empfange($m, 'get_clean_record', $leer);
pruefe(count(geschrieben($m)) === 5, 'nicht geschrieben');

echo "\nnachträglich korrigierter Datensatz (abgeleitet: jüngster Datensatz, Ende und Dauer 60 s länger)\n";
$korrigiert                 = $antwortJeStart[1796289742];
$korrigiert['result'][0][1] += 60;
$korrigiert['result'][0][2] += 60;
$angefragt     = abholen($m, $summary, [$r5 => $korrigiert] + $antwortJeStart);
$nachKorrektur = json_decode((string)wert($m, IDENT), true);
pruefe($angefragt === [$r5], 'der jüngste Datensatz wird zur Nachkontrolle angefragt: ' . implode(', ', $angefragt));
pruefe(count(geschrieben($m)) === 6, 'einmal neu geschrieben (' . count(geschrieben($m)) . ')');
pruefe(($nachKorrektur['start'] ?? null) === 1796289742 && ($nachKorrektur['duration'] ?? null) === 714, 'gleicher Start, Dauer jetzt 714 s');

echo "\neine neue Reinigung, vier sind gespeichert (Befund 1)\n";
// Stand vor der Reinigung vom 03.12.2026: die vier davor sind gespeichert, der Sauger meldet fünf.
$b = instanzMitStand($antwortJeStart, [$r1, $r2, $r3, $r4]);
pruefe(aktuellerStart($b) === $r4, 'Ausgang: „Letzte Reinigung“ steht auf der jüngsten gespeicherten');
// Der Sauger antwortet auf die Frage nach dem ältesten Datensatz nicht. Den kennt das Modul längst.
$angefragt = abholen($b, $summary, $antwortJeStart, [$r1 => 'stumm']);
pruefe($angefragt === [$r5], 'angefragt wird nur die neue Reinigung: ' . implode(', ', $angefragt));
pruefe(aktuellerStart($b) === $r5, 'die neue Reinigung steht in „Letzte Reinigung“, auch wenn der Sauger zu einem alten Datensatz schweigt');
pruefe(isset(json_decode($b->attribut('cleaning_records'), true)[$r5]), 'und in den Aufzeichnungen für Tabelle und Klartext');
pruefe(geschriebeneStarts($b) === [$r4, $r5], 'zwei Schreibvorgänge: ' . implode(', ', geschriebeneStarts($b)));

echo "\nzwei neue Reinigungen, die Antwort zur älteren fällt aus (Befund 2)\n";
// Die IO reicht statt des Datensatzes ihre Hülle für eine falsche Message-ID weiter und arbeitet weiter.
$fremdeId = json_decode(file_get_contents(__DIR__ . '/fixtures/antwort_fremde_id.json'), true, 512, JSON_THROW_ON_ERROR);
$c        = instanzMitStand($antwortJeStart, [$r1, $r2, $r3]);
$angefragt = abholen($c, $summary, $antwortJeStart, [$r4 => $fremdeId]);
pruefe($angefragt === [$r4], 'nach der ausgefallenen Antwort wird die jüngere nicht mehr angefragt: ' . implode(', ', $angefragt));
pruefe(aktuellerStart($c) === $r3, '„Letzte Reinigung“ bleibt auf dem alten Stand, die jüngere überholt die ältere nicht');
$angefragt = abholen($c, $summary, $antwortJeStart);
pruefe($angefragt === [$r4, $r5], 'der nächste Abruf holt beide, die ältere zuerst: ' . implode(', ', $angefragt));
pruefe(geschriebeneStarts($c) === [$r3, $r4, $r5], 'beide stehen in zeitlicher Folge im Verlauf: ' . implode(', ', geschriebeneStarts($c)));

echo "\nder Sauger schweigt zur älteren von zwei neuen Reinigungen\n";
$d         = instanzMitStand($antwortJeStart, [$r1, $r2, $r3]);
$angefragt = abholen($d, $summary, $antwortJeStart, [$r4 => 'stumm']);
pruefe(aktuellerStart($d) === $r3, 'nichts geschrieben');
$angefragt = abholen($d, $summary, $antwortJeStart);
pruefe($angefragt === [$r4, $r5], 'der nächste Abruf beginnt wieder bei der älteren: ' . implode(', ', $angefragt));
pruefe(geschriebeneStarts($d) === [$r3, $r4, $r5], 'beide in zeitlicher Folge: ' . implode(', ', geschriebeneStarts($d)));

echo "\nDatensatz-IDs sind keine Startzeiten (abgeleitet: IDs des Mitschnitts durch laufende Nummern ersetzt)\n";
// Belegt ist nur der S6 MaxV, dort ist die ID die Startzeit. Kennt das Modul keine der IDs, holt es alle fünf.
$nummern               = range(920, 901);
$summaryNummern        = $summary;
$summaryNummern['result'][3] = $nummern;
$antwortJeNummer       = array_combine(array_slice($nummern, 0, 5), [$antwortJeStart[$r5], $antwortJeStart[$r4], $antwortJeStart[$r3], $antwortJeStart[$r2], $antwortJeStart[$r1]]);
$e                     = neueInstanz(ioAntworten: ['miIO.info' => file_get_contents(__DIR__ . '/fixtures/miio_info_a10.json')]);
IPS_SetProperty($e->id(), 'clean_time', true);
IPS_ApplyChanges($e->id());
$angefragt = abholen($e, $summaryNummern, $antwortJeNummer, [918 => 'stumm']);
pruefe($angefragt === [916, 917, 918], 'älteste zuerst, nach der ausgebliebenen Antwort ist Schluss: ' . implode(', ', $angefragt));
pruefe(geschriebeneStarts($e) === [$r1, $r2], 'zwei Reinigungen geschrieben');
$angefragt = abholen($e, $summaryNummern, $antwortJeNummer);
pruefe($angefragt === [916, 917, 918, 919, 920], 'der nächste Abruf holt wieder alle fünf: ' . implode(', ', $angefragt));
pruefe(geschriebeneStarts($e) === [$r1, $r2, $r3, $r4, $r5], 'jede Reinigung einmal, in zeitlicher Folge: ' . implode(', ', geschriebeneStarts($e)));

echo "\nnach dem Update: Variable aus den gespeicherten Aufzeichnungen\n";
// Stand einer älteren Version: das Attribut hält Reinigungen, die Variable gab es noch nicht (hier: geleert).
$alt = neueInstanz(ioAntworten: ['miIO.info' => file_get_contents(__DIR__ . '/fixtures/miio_info_a10.json')]);
$alt->attributSetzen('cleaning_records', alsAttribut($records));
IPS_SetProperty($alt->id(), 'clean_time', true);
IPS_ApplyChanges($alt->id());
$nachUpdate = json_decode((string)wert($alt, IDENT), true);
pruefe(($nachUpdate['start'] ?? null) === 1796289742, 'nach dem Übernehmen steht die jüngste gespeicherte Reinigung drin: ' . wert($alt, IDENT));
pruefe(count($alt->geschrieben[IDENT] ?? []) === 1, 'ein Schreibvorgang, nicht fünf');
IPS_ApplyChanges($alt->id());
pruefe(count($alt->geschrieben[IDENT] ?? []) === 1, 'erneutes Übernehmen schreibt nicht noch einmal');

echo "\nReinigungszeiten abgewählt\n";
IPS_SetProperty($alt->id(), 'clean_time', false);
IPS_ApplyChanges($alt->id());
pruefe(@IPS_GetObjectIDByIdent(IDENT, $alt->id()) === false, 'Variable entfernt');

ergebnis();
