<?php

declare(strict_types=1);

/*
 * Der Doku-Link in jeder module.json zeigt auf eine Datei, die es im Repo gibt, und auf den Zweig master.
 *
 * Bis 2.6 build 118 stand in beiden module.json .../blob/test_v21/README.md. Den Zweig test_v21 gibt es
 * seit September 2026 nicht mehr (CLAUDE.md, Abschnitt Branches), der Link lief ins Leere. Aufgefallen
 * im Vorab-Review vom 02.12.2026.
 *
 * Aufruf: php tests/check-module-json.php (Exit-Code 1 bei Fehler)
 */

require_once __DIR__ . '/harness.php';

const REPO_URL = 'https://github.com/bumaas/IPSymconRoborock';
const ZWEIG    = 'master';

$wurzel = dirname(__DIR__);
$module = glob($wurzel . '/*/module.json') ?: [];
pruefe(count($module) === 2, count($module) . ' module.json gefunden');

foreach ($module as $datei) {
    $name = basename(dirname($datei));
    $json = json_decode((string) file_get_contents($datei), true);
    $url  = (string) ($json['url'] ?? '');

    echo "\n" . $name . "\n";
    $passt = preg_match('~^' . preg_quote(REPO_URL, '~') . '/blob/([^/]+)/(.+)$~', $url, $m) === 1;
    pruefe($passt, 'url zeigt in das eigene Repo: ' . $url);
    pruefe(($m[1] ?? '') === ZWEIG, 'Zweig ist ' . ZWEIG . ': ' . ($m[1] ?? 'fehlt'));
    pruefe(isset($m[2]) && is_file($wurzel . '/' . $m[2]), 'Zieldatei gibt es im Repo: ' . ($m[2] ?? 'fehlt'));
}

ergebnis();
