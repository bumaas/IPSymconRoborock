<?php

declare(strict_types=1);

/*
 * Jede Variable der Instanz trägt nur Darstellungsparameter, die Symcon kennt, auch in den Listen
 * (INTERVALS, OPTIONS u. a.).
 *
 * Anlass: Store-Ablehnung der Stable vom 25.11.2026. Beim Anlegen der Instanz meldete Symcon
 * „Warning: Entry in parameter INTERVALS includes unknown sub-parameters“ (module.php:614, Variable
 * „Status“). VariablePresentations::valueEnumeration() schrieb in jedes Intervall den Schlüssel
 * Color; die Wertanzeige kennt dort nur ColorActive und ColorValue. tests/check_presentations.php
 * prüft nur die Schlüssel der obersten Ebene im Quelltext und sah den Fehler deshalb nicht.
 *
 * Fixtures: tests/fixtures/darstellungen_nuc_9.1/*.json, die unveränderte Ausgabe von
 * IPS_GetPresentation(<GUID>) am nuc (Symcon 9.1, Rust, 25.11.2026) für jede Darstellung, die das
 * Modul verwendet. Erlaubt sind die presentationParameters der Darstellung und der Gruppe, deren
 * restrictions.variableType zum Variablentyp passt; bei Listenparametern die Schlüssel unter
 * „parameters“.
 *
 * Aufruf: php tests/check-presentation-parameters.php (Exit-Code 1 bei Fehler)
 */

require_once __DIR__ . '/harness.php';

/** @return array<string, array> Darstellungsdefinitionen je GUID */
function darstellungen(): array
{
    $definitionen = [];
    foreach (glob(__DIR__ . '/fixtures/darstellungen_nuc_9.1/*.json') as $datei) {
        $definition                        = json_decode(file_get_contents($datei), true, 512, JSON_THROW_ON_ERROR);
        $definitionen[$definition['id']] = $definition;
    }
    return $definitionen;
}

/** @return array<string, array> erlaubte Parameter für einen Variablentyp, je Parameter dessen Definition */
function erlaubteParameter(array $definition, int $variablenTyp): array
{
    $parameter = $definition['presentationParameters'] ?? [];
    foreach ($definition['groups'] ?? [] as $gruppe) {
        if (in_array($variablenTyp, $gruppe['restrictions']['variableType'] ?? [], true)) {
            $parameter += $gruppe['presentationParameters'] ?? [];
        }
    }
    return $parameter;
}

$m = neueInstanz(ioAntworten: ['miIO.info' => file_get_contents(__DIR__ . '/fixtures/miio_info_a10.json')]);
// alle Schalter des Formulars an, damit jede optionale Variable entsteht
foreach (json_decode(IPS_GetConfiguration($m->id()), true) as $name => $wert) {
    if (is_bool($wert)) {
        IPS_SetProperty($m->id(), $name, true);
    }
}
IPS_ApplyChanges($m->id());

$definitionen = darstellungen();
$geprueft     = 0;
foreach (IPS_GetChildrenIDs($m->id()) as $id) {
    if (!IPS_VariableExists($id)) {
        continue;
    }
    $variable     = IPS_GetVariable($id);
    $darstellung  = $variable['VariablePresentation'];
    $ident        = IPS_GetObject($id)['ObjectIdent'];
    if ($darstellung === []) {
        continue;
    }
    $guid = (string)$darstellung['PRESENTATION'];
    if (!isset($definitionen[$guid])) {
        pruefe(false, "$ident: Darstellung $guid fehlt in den Fixtures");
        continue;
    }
    $geprueft++;
    $erlaubt = erlaubteParameter($definitionen[$guid], $variable['VariableType']);
    foreach ($darstellung as $name => $wert) {
        if ($name === 'PRESENTATION') {
            continue;
        }
        if (!isset($erlaubt[$name])) {
            pruefe(false, "$ident: Parameter $name gibt es in der Darstellung {$definitionen[$guid]['caption']} nicht");
            continue;
        }
        if (!isset($erlaubt[$name]['parameters'])) {
            continue;
        }
        $eintraege = is_string($wert) ? json_decode($wert, true) : $wert;
        $unbekannt = [];
        foreach ((array)$eintraege as $eintrag) {
            $unbekannt = array_merge($unbekannt, array_diff(array_keys((array)$eintrag), array_keys($erlaubt[$name]['parameters'])));
        }
        $unbekannt = array_values(array_unique($unbekannt));
        pruefe($unbekannt === [], "$ident: Einträge in $name nur mit bekannten Unterparametern" . ($unbekannt === [] ? '' : ' (unbekannt: ' . implode(', ', $unbekannt) . ')'));
    }
}
pruefe($geprueft >= 10, "mindestens 10 Variablen mit Darstellung geprüft ($geprueft)");

ergebnis();
