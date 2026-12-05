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
 * Fixtures: tests/fixtures/get_clean_summary_a10.json und get_clean_record_a10_2026-12-05.json, echte
 * Antworten des S6 MaxV (nuc, Instanz 40962, 05.12.2026, per Roborock_RequestRawData). Zwei Fälle lassen
 * sich nicht mitschneiden und sind aus dem jüngsten echten Datensatz abgeleitet (unten gekennzeichnet):
 * Dauer 0 und ein nachträglich korrigierter Datensatz.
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

$summary = json_decode(file_get_contents(__DIR__ . '/fixtures/get_clean_summary_a10.json'), true, 512, JSON_THROW_ON_ERROR);
$records = json_decode(file_get_contents(__DIR__ . '/fixtures/get_clean_record_a10_2026-12-05.json'), true, 512, JSON_THROW_ON_ERROR);
// Antwort je Start-Zeitstempel (der ist beim S6 MaxV zugleich die ID des Datensatzes)
$antwortJeStart = [];
foreach ($records as $antwort) {
    $antwortJeStart[$antwort['result'][0][0]] = $antwort;
}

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

echo "\nAbholen: älteste zuerst\n";
$ab = count($m->anfragen);
empfange($m, 'get_clean_summary', $summary);
$angefragt = [];
foreach (array_slice($m->anfragen, $ab, null, true) as $i => $methode) {
    if ($methode === 'get_clean_record') {
        $angefragt[] = $m->parameter[$i][0];
    }
}
$erwartet = array_reverse(array_slice($summary['result'][3], 0, 5));
pruefe(count($angefragt) === 5, 'fünf Datensätze angefragt (' . count($angefragt) . ')');
pruefe($angefragt === $erwartet, 'die jüngsten fünf, älteste zuerst: ' . implode(', ', $angefragt));

echo "\nfünf Reinigungen kommen an, wie angefragt\n";
foreach ($angefragt as $start) {
    empfange($m, 'get_clean_record', $antwortJeStart[$start]);
}
$log = geschrieben($m);
pruefe(count($log) === 5, 'je Reinigung ein Schreibvorgang (' . count($log) . ')');
$starts = array_map(static fn(string $j): int => json_decode($j, true)['start'] ?? 0, $log);
pruefe($starts === $erwartet, 'in zeitlicher Folge: ' . implode(', ', $starts));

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
empfange($m, 'get_clean_summary', $summary);
foreach ($angefragt as $start) {
    empfange($m, 'get_clean_record', $antwortJeStart[$start]);
}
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
empfange($m, 'get_clean_record', $korrigiert);
$nachKorrektur = json_decode((string)wert($m, IDENT), true);
pruefe(count(geschrieben($m)) === 6, 'einmal neu geschrieben (' . count(geschrieben($m)) . ')');
pruefe(($nachKorrektur['start'] ?? null) === 1796289742 && ($nachKorrektur['duration'] ?? null) === 714, 'gleicher Start, Dauer jetzt 714 s');

echo "\nnach dem Update: Variable aus den gespeicherten Aufzeichnungen\n";
// Stand einer älteren Version: das Attribut hält Reinigungen, die Variable gab es noch nicht (hier: geleert).
$alt = neueInstanz(ioAntworten: ['miIO.info' => file_get_contents(__DIR__ . '/fixtures/miio_info_a10.json')]);
$gespeichert = [];
foreach ($records as $antwort) {
    // nicht $fehler nennen: so heißt die Fehlerliste des Harness
    [$start, $ende, $dauer, $flaeche, $fehlercode, $fertig] = $antwort['result'][0];
    $gespeichert[$start] = ['starttime' => $start, 'endtime' => $ende, 'cleaningduration' => $dauer, 'area' => $flaeche / 1000000, 'errors' => $fehlercode, 'completed' => $fertig];
}
$alt->attributSetzen('cleaning_records', json_encode($gespeichert, JSON_THROW_ON_ERROR));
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
