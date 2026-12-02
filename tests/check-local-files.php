<?php

declare(strict_types=1);

/*
 * Keine Aktion liest eine Datei, deren Pfad der Aufrufer bestimmt (Store-Review Punkt 1).
 *
 * Bis 2.5 build 110 nahm RequestAction den Ident "LoadMapFile" an, las den übergebenen Wert als
 * Dateipfad (file_exists, file_get_contents, gzdecode) und zeichnete den Inhalt als Karte. Jeder Pfad
 * auf dem System war zulässig, auch über IPS_RequestAction aus einem Skript oder über den MCP-Server.
 * Der einzige Aufrufer im Modul war auskommentiert, es war ein Entwicklungsrest.
 *
 * Fixture: tests/fixtures/karte_a10_nuc_2026-10-03.gz — echte Karte des S6 MaxV am nuc
 * (siehe check-map-blocktypes.php). Damit hätte der alte Zweig eine lesbare Datei vorgefunden.
 *
 * Aufruf: php tests/check-local-files.php (Exit-Code 1 bei Fehler)
 */

require_once __DIR__ . '/harness.php';

/** RequestAction ausführen; liefert die Meldung eines trigger_error oder '' */
function aktion(RoborockHarness $m, string $ident, mixed $wert): string
{
    try {
        IPS_RequestAction($m->id(), $ident, $wert);
    } catch (Throwable $e) {
        return $e->getMessage();
    }
    return '';
}

$m = neueInstanz(ioAntwort: file_get_contents(__DIR__ . '/fixtures/antwort_ok.json'),
    ioAntworten: ['miIO.info' => file_get_contents(__DIR__ . '/fixtures/miio_info_a10.json')]);
pruefe(status($m) === 102, 'Instanz aktiv, Status ' . status($m));

echo "\nLoadMapFile ist kein Ident mehr\n";
$karte   = realpath(__DIR__ . '/fixtures/karte_a10_nuc_2026-10-03.gz');
$meldung = aktion($m, 'LoadMapFile', $karte);
pruefe($meldung !== '' && str_contains($meldung, 'LoadMapFile'), 'vorhandene Kartendatei: Ident wird als unbekannt gemeldet: ' . $meldung);

$meldung = aktion($m, 'LoadMapFile', __DIR__ . '/fixtures/gibt_es_nicht.gz');
pruefe($meldung !== '' && str_contains($meldung, 'LoadMapFile'), 'fehlende Datei: Ident wird als unbekannt gemeldet: ' . $meldung);

echo "\nQuelltext\n";
$quelle = file_get_contents(__DIR__ . '/../Roborock Robot/module.php');
pruefe(!str_contains($quelle, 'loadMapFileFromFile'), 'loadMapFileFromFile gibt es nicht mehr');

/*
 * Das Modul schreibt keine Dateien (Vorab-Review 02.12.2026).
 *
 * Bis 2.6 build 118 band die IO libs/picture.php ein. Deren Funktion createPicture() schrieb per
 * imagepng($newImage, 'temp.png', 9) eine Datei ins Arbeitsverzeichnis. Aufgerufen wurde sie seit dem
 * Ende des Karten-Uploads (build 113) nicht mehr, der Schreibzugriff stand aber weiter im Paket.
 */
echo "\nkein Schreibzugriff auf Dateien\n";
$wurzel = str_replace(chr(92), '/', dirname(__DIR__));
pruefe(!file_exists($wurzel . '/libs/picture.php'), 'libs/picture.php gibt es nicht mehr');

$dateien = array_merge(glob($wurzel . '/Roborock */*.php') ?: [], glob($wurzel . '/libs/*.php') ?: []);
pruefe(count($dateien) >= 7, count($dateien) . ' Quelldateien gefunden');
$schreibend = '/\b(file_put_contents|fopen|fwrite|fputs|unlink|rename|copy|mkdir|rmdir|tempnam|tmpfile|touch|move_uploaded_file)\s*\(/i';
$bildDatei  = '/\bimage(png|jpeg|gif|webp|bmp)\s*\(\s*[^,()]+,(?!\s*null\b)/i';
foreach ($dateien as $datei) {
    $name = str_replace($wurzel . '/', '', str_replace(chr(92), '/', $datei));
    $text = (string) file_get_contents($datei);
    pruefe(!str_contains($text, 'picture.php'), $name . ' bindet picture.php nicht ein');
    pruefe(preg_match($schreibend, $text, $m) === 0, $name . ' ruft keine schreibende Dateifunktion auf' . (isset($m[1]) ? ': ' . $m[1] : ''));
    pruefe(preg_match($bildDatei, $text, $m) === 0, $name . ' schreibt kein Bild in eine Datei' . (isset($m[0]) ? ': ' . $m[0] : ''));
}

ergebnis();
