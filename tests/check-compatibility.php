<?php

declare(strict_types=1);

/*
 * Die Mindestversion in library.json passt zu dem, was die Module brauchen, und die README nennt dieselbe.
 *
 * Anlass war die Anmerkung des Symcon-Reviews zur Stable 2.6 build 117 (02.12.2026): Beide Module
 * erben von IPSModuleStrict, die Basisklasse gibt es seit Symcon 8.1, compatibility.version nannte
 * aber 8.0. Auf einer 8.0 hätte der Store das Modul angeboten, und es wäre beim Laden gescheitert.
 * Die README standen noch bei 6.3 (de) und 5.1 (en).
 *
 * Aufruf: php tests/check-compatibility.php (Exit-Code 1 bei Fehler)
 */

require_once __DIR__ . '/harness.php';

// Seit Symcon 8.1 gibt es IPSModuleStrict (Doku Entwicklerbereich, SDK PHP, Seite „Module“).
const STRICT_AB = '8.1';

$wurzel  = dirname(__DIR__);
$library = json_decode((string) file_get_contents($wurzel . '/library.json'), true);
$version = (string) ($library['compatibility']['version'] ?? '');

echo "library.json\n";
pruefe(preg_match('/^\d+\.\d+$/', $version) === 1, 'compatibility.version ist gesetzt: ' . $version);
pruefe((int) ($library['compatibility']['date'] ?? 0) === 0, 'compatibility.date bleibt 0');

$strict = [];
foreach (glob($wurzel . '/*/module.json') ?: [] as $modulJson) {
    $quelle = (string) file_get_contents(dirname($modulJson) . '/module.php');
    if (preg_match('/\bextends\s+IPSModuleStrict\b/', $quelle) === 1) {
        $strict[] = basename(dirname($modulJson));
    }
}
pruefe($strict !== [], 'Module mit IPSModuleStrict gefunden: ' . implode(', ', $strict));
pruefe(
    version_compare($version, STRICT_AB, '>='),
    'IPSModuleStrict verlangt mindestens Symcon ' . STRICT_AB . ', library.json nennt ' . $version
);

echo "\nREADME nennt dieselbe Mindestversion\n";
$stellen = [
    'docs/de/README.md' => [
        'Einleitung'      => '/^Modul für Symcon ab Version (\d+\.\d+)\s*$/m',
        'Voraussetzungen' => '/^\s*- Symcon (\d+\.\d+)\s*$/m',
    ],
    'docs/en/README.md' => [
        'Einleitung'      => '/^Module for Symcon version (\d+\.\d+) or higher\s*$/m',
        'Voraussetzungen' => '/^\s*- Symcon (\d+\.\d+)\s*$/m',
        'Badge'           => '/Symcon%20Version-%3E%3D%20(\d+\.\d+)-/',
    ],
];
foreach ($stellen as $datei => $muster) {
    $text = (string) file_get_contents($wurzel . '/' . $datei);
    foreach ($muster as $name => $regex) {
        $gefunden = preg_match($regex, $text, $m) === 1 ? $m[1] : 'fehlt';
        pruefe($gefunden === $version, $datei . ', ' . $name . ': ' . $gefunden);
    }
    // Verweise auf ältere Symcon-Versionen (Zweig „Old-Version“ für 4.3 bis 5.0) gibt es nicht mehr.
    pruefe(
        preg_match('/Symcon[^\n]{0,40}?\b[4-7]\.(\d+|x)\b/', $text, $m) === 0,
        $datei . ' nennt keine ältere Symcon-Version' . (isset($m[0]) ? ': ' . $m[0] : '')
    );
}

ergebnis();
