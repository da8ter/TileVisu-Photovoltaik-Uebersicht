<?php

declare(strict_types=1);

// Regressionstests ohne laufendes Symcon: Module Strict, Eigenschaften und Payload wie bisher, Rechnung,
// sparsame Updates, Bild-Hook, Formular und die Kachel-HTML.
require __DIR__ . '/bootstrap.php';
set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

const ALTSTAND = '339b5fb'; // Stand 1.0.5 vor Module Strict

$root = dirname(__DIR__);
$source = file_get_contents($root . '/PV_Overview/module.php');
$html = file_get_contents($root . '/PV_Overview/module.html');
$png = file_get_contents($root . '/imgs/kachelhintergrund1.png');

// --- Module Strict -------------------------------------------------------------------------------------
check(str_starts_with($source, "<?php\n\ndeclare(strict_types=1);\n"), 'strict_types is the first statement');
check(!str_contains($source, '?>'), 'No closing PHP tag');
check(get_parent_class(TileVisuPhotovoltaikOverviewTile::class) === 'IPSModuleStrict', 'Module extends IPSModuleStrict');
$untyped = [];
foreach ((new ReflectionClass(TileVisuPhotovoltaikOverviewTile::class))->getMethods() as $method) {
    if ($method->class !== TileVisuPhotovoltaikOverviewTile::class) continue;
    if (!$method->hasReturnType()) $untyped[] = $method->name . '()';
    foreach ($method->getParameters() as $p) {
        if (!$p->hasType()) $untyped[] = $method->name . '($' . $p->name . ')';
    }
}
check($untyped === [], 'All methods fully typed' . ($untyped ? ': ' . implode(', ', $untyped) : ''));
check(!preg_match('/RegisterVariable\w+\([^;]*\'~?UnixTimestamp\'/', $source), 'No variable profile for own variables');

// --- Eigenschaften wie im Altstand ------------------------------------------------------------------------
world();
exec('git -C ' . escapeshellarg($root) . ' show ' . ALTSTAND . ':PV_Overview/module.php 2>/dev/null', $oldLines, $code);
check($code === 0, 'Old state ' . ALTSTAND . ' readable from Git history');
preg_match_all('/RegisterProperty(Integer|String|Boolean|Float)\("(\w+)",\s*([^)]+)\)/', implode("\n", $oldLines), $old, PREG_SET_ORDER);
$m = tile();
$expected = [];
foreach ($old as [, $type, $name, $default]) {
    $default = trim($default, " \"");
    $expected[$name] = [
        'Integer' => ['integer', (int) intval($default, 0)],
        'String'  => ['string', $default],
        'Boolean' => ['boolean', (bool) (int) $default],
        'Float'   => ['float', (float) $default],
    ][$type];
}
$actual = [];
foreach ($m->properties as $name => $value) {
    $actual[$name] = [$m->propertyTypes[$name], $value];
}
// Einzige Abweichung: neue Instanzen starten ohne Standard-Hintergrundbild
check($expected['BG_Off'] === ['boolean', true] && $actual['BG_Off'] === ['boolean', false], 'New instances: no default background image');
unset($expected['BG_Off'], $actual['BG_Off']);
check($actual['Kachelhintergrundfarbe'] === ['integer', -1], 'New instances: no background color (transparent)');
ksort($expected);
ksort($actual);
check(count($expected) === 30 && $actual === $expected, 'Other 30 properties with the same names, types and defaults as ' . ALTSTAND);
check($m->attributes['Zeitraum'] === 1, 'Period attribute defaults to day');
check(($m->variables['ZeitraumStart']['presentation']['PRESENTATION'] ?? '') === VARIABLE_PRESENTATION_DATE_TIME
    && ($m->variables['ZeitraumEnde']['presentation']['PRESENTATION'] ?? '') === VARIABLE_PRESENTATION_DATE_TIME,
    'Period variables use the date/time presentation');
check($m->actions === ['ZeitraumStart', 'ZeitraumEnde'], 'Period variables can be set');
check(($m->timers['Update'] ?? null) === 0, 'Update timer registered and off');

// --- Kernelstart, Referenzen und Abos ----------------------------------------------------------------------
world();
$GLOBALS['runlevel'] = 10102;
$m = tile();
$m->ApplyChanges();
check($m->updates === [] && $m->messages === [0 => [IPS_KERNELSTARTED]], 'Before KR_READY: only wait for the kernel');
$GLOBALS['runlevel'] = KR_READY;
$m->MessageSink(0, 0, IPS_KERNELSTARTED, []);
check(count($m->updates) === 1 && $m->messages === [], 'After the kernel start: full update, nothing unassigned subscribed');
check($m->references === [], 'No references for unassigned IDs (0)');

world();
counter(101, []);
$m = tile();
$m->properties['ProduktionWert'] = 101;
$m->properties['SpeicherBeladungWert'] = 1; // gibt es nicht: wird gemerkt wie ausgewählt, aber nie gerechnet
$m->properties['bgImage'] = 300;
$m->ApplyChanges();
check($m->messages === [101 => [VM_UPDATE], 1 => [VM_UPDATE]], 'Only assigned variables are subscribed (no 0, no period number)');
check(array_keys($m->references) === [101, 1, 300], 'References for assigned objects only');

// --- Rechnung -----------------------------------------------------------------------------------------------
world();
$today = strtotime('today 00:00');
counter(101, [$today - 86400 => 30.0, $today => 20.0]);  // Produktion
counter(102, [$today => 8.0]);                            // Export
counter(103, [$today => 5.0]);                            // Import
counter(104, [$today => 6.0]);                            // Speicher laden
counter(105, [$today => 3.0]);                            // Speicher entladen
counter(106, [$today => 99.0]);                           // Verbrauch (gemessen)
$m = tile();
foreach (['ProduktionWert' => 101, 'ExportWert' => 102, 'ImportWert' => 103, 'SpeicherBeladungWert' => 104,
    'SpeicherEntladungWert' => 105, 'VerbrauchWert' => 106] as $property => $id) {
    $m->properties[$property] = $id;
}
$state = snapshot($m);
check($state['produktion'] === 20 && $state['export'] === 8 && $state['import'] === 5 && $state['verbrauch'] === 99,
    'Day: sums of today from the archive, measured consumption');
$m->properties['VerbrauchBerechnen'] = true;
$state = snapshot($m);
check($state['verbrauch'] === 14 && $state['eigenverbrauch'] === 12 && $state['eigenproduktion'] === 9,
    'Calculated consumption 20 - 8 - 6 + 3 + 5 = 14, self-consumption 12, self-production 9');
check($state['export_prozent'] === 40 && $state['import_prozent'] === 35.71 && $state['eigenverbrauch_prozent'] === 60
    && $state['eigenproduktion_prozent'] === 64.29 && $state['eigenproduktion_speicher_prozent'] === 21.43
    && $state['eigenproduktion_prozent_ohne_speicher'] === 42.86, 'Percentages as before (rounded to 2 places)');
$m->attributes['Zeitraum'] = 4;
check(snapshot($m)['produktion'] === 50, 'Year includes yesterday');
$m->attributes['Zeitraum'] = 5;
$m->variables['ZeitraumStart']['value'] = $today - 86400;
$m->variables['ZeitraumEnde']['value'] = $today - 1;
check(snapshot($m)['produktion'] === 30, 'Custom period reads the period variables');
$GLOBALS['archiveInstances'] = [];
check(snapshot($m)['produktion'] === 0, 'Without an archive instance: zeros, no error');

world();
$m = tile();
$state = snapshot($m);
check($state['verbrauch'] === 0 && $state['eigenproduktion_prozent'] === 0, 'Without variables: zeros, no division by zero');

// --- Payload ----------------------------------------------------------------------------------------------
$keys = ['eigenverbrauchverlauffarbe1', 'eigenverbrauchverlauffarbe2', 'eigenproduktionverlauffarbe1',
    'eigenproduktionverlauffarbe2', 'buttonfarbe1', 'buttonfarbe2', 'bildtransparenz', 'kachelhintergrundfarbe',
    'schriftfarbebalken', 'schriftfarbesub', 'schriftgroessebalken', 'schriftgroessesub', 'eckenradius',
    'einspeisungfarbe', 'zukauffarbe', 'produktionlabel', 'exportlabel', 'importlabel', 'verbrauchlabel',
    'eigenverbrauchlabel', 'eigenproduktionlabel', 'zeitraum', 'buttonswitch', 'zeitraumtexte', 'produktion',
    'speicherentladungwert', 'speicherbeladungwert', 'export', 'import', 'verbrauch', 'export_prozent',
    'import_prozent', 'eigenverbrauch_prozent', 'eigenproduktion_speicher_prozent', 'eigenproduktion_prozent',
    'eigenproduktion_prozent_ohne_speicher', 'eigenverbrauch', 'eigenproduktion', 'image1', 'image_speicher', 'image_pv'];
check(array_keys($state) === $keys, 'Full update: keys and order');
check($state['kachelhintergrundfarbe'] === '#FFFFFFFFFFFFFFFF', 'Transparent background marker as before');
$GLOBALS['translations'] = ['Day' => 'Tag', 'individually' => 'individuell'];
check(snapshot($m)['zeitraumtexte'] === ['1' => 'Tag', '2' => 'Week', '3' => 'Month', '4' => 'Year', '5' => 'individuell'],
    'Period button captions are translated');
$m->properties['ProduktionLabel'] = "</script><b>\xB1";
$doc = $m->GetVisualizationTile();
check(!str_contains(substr($doc, strlen($html)), '</script><b>'), 'Labels cannot close the start script');
check(snapshot($m)['produktionlabel'] === "<\/script><b>\u{FFFD}" || snapshot($m)['produktionlabel'] === "</script><b>\u{FFFD}",
    'Invalid UTF-8 is replaced instead of losing the message');

// --- Sparsame Updates -------------------------------------------------------------------------------------
world();
counter(101, [strtotime('today 00:00') => 20.0]);
counter(102, [strtotime('today 00:00') => 8.0]);
$m = tile();
$m->properties['ProduktionWert'] = 101;
$m->properties['ExportWert'] = 102;
$m->ApplyChanges();
$m->updates = [];
$GLOBALS['archiveCalls'] = [];
$m->MessageSink(0, 101, VM_UPDATE, [1.0, true, 0.0, 1]);
$m->MessageSink(0, 102, VM_UPDATE, [1.0, true, 0.0, 1]);
$m->MessageSink(0, 999, VM_UPDATE, [1.0, true, 0.0, 1]);
check($m->updates === [] && $GLOBALS['archiveCalls'] === [], 'VM_UPDATE neither computes nor sends right away');
check($m->timers['Update'] === 1000, 'VM_UPDATE of a source variable starts the one-second timer');
$m->UpdateValues();
check(count($m->updates) === 1 && $m->timers['Update'] === 0, 'Timer: one message, timer off again');
check(array_keys(latest($m)) === [...array_slice($keys, 24, 14), 'zeitraum'], 'Value message: only values and period, no images');
$m->UpdateValues();
check(count($m->updates) === 1, 'Unchanged values are not sent again');
$GLOBALS['archive'][101][strtotime('today 00:00')] = 21.0;
$m->UpdateValues();
check(count($m->updates) === 2 && latest($m)['produktion'] === 21, 'Changed values are sent');
$m->GetVisualizationTile();
$m->UpdateValues();
check(count($m->updates) === 3, 'After the initial build of a tile the values go out again');

// --- RequestAction ------------------------------------------------------------------------------------------
$m->updates = [];
$m->RequestAction('Zeitraum', 3);
check($m->attributes['Zeitraum'] === 3 && count($m->updates) === 1 && latest($m)['zeitraum'] === 3,
    'Period from the tile: stored, values sent once');
check(!array_key_exists('image1', latest($m)), 'A period click does not resend the background');
foreach ([['Zeitraum', 0], ['Zeitraum', 6], ['Zeitraum', 'abc'], ['ZeitraumStart', -5], ['Fremd', 1]] as [$ident, $value]) {
    try {
        $m->RequestAction($ident, $value);
        $ok = false;
    } catch (Exception $e) {
        $ok = true;
    }
    check($ok && $m->attributes['Zeitraum'] === 3, 'Rejected: ' . $ident . ' = ' . var_export($value, true));
}
$m->updates = [];
$m->RequestAction('ZeitraumStart', 1700000000);
check($m->variables['ZeitraumStart']['value'] === 1700000000 && $m->updates === [], 'Period start stored; no update outside the custom period');
$m->RequestAction('Zeitraum', 5);
$m->RequestAction('ZeitraumEnde', 1700086400);
check(count($m->updates) === 2, 'Changing the end in the custom period sends the values');

// --- Bild-Hook ----------------------------------------------------------------------------------------------
world();
$m = tile(12600);
check(snapshot($m)['image1'] === '', 'New instance: no background image');
$m->properties['BG_Off'] = true;
$m->ApplyChanges();
check(str_starts_with(snapshot($m)['image1'], 'data:image/png;base64,'), 'Without a registered hook: data URI as before');
$GLOBALS['hookAvailable'] = true;
$m = tile(12600);
$m->properties['BG_Off'] = true;
check($m->hooks === ['pvoverviewimages/12600'], 'Hook registered per instance');
$m->ApplyChanges();
$url = snapshot($m)['image1'];
$q = query($url);
check(str_starts_with($url, '/hook/pvoverviewimages/12600?') && $q['k'] === 'image1' && strlen($q['t']) === 32,
    'With the hook: address instead of base64');
check($m->hook($q) === $png && $m->status === 200 && in_array('Content-Type: image/png', $m->sent, true), 'Hook delivers the background');
check($m->hook(['k' => 'image1', 'v' => $q['v']]) === '' && $m->status === 403, 'Hook without token: 403');
check($m->hook(['k' => 'image_pv', 't' => $q['t']]) === '' && $m->status === 404, 'Hook: unknown key 404');
$m->properties['BG_Off'] = false;
check(snapshot($m)['image1'] === '', 'Without a background: empty');
check($m->hook($q) === '' && $m->status === 404, 'Hook without a background: 404');
image(300, 'bild.jpg', 'JPEGDATEN');
$m->properties['bgImage'] = 300;
$q2 = query(snapshot($m)['image1']);
check($q2['v'] !== $q['v'] && $m->hook($q2) === 'JPEGDATEN', 'Own image: new address, own bytes');

// --- Formular -----------------------------------------------------------------------------------------------
world();
$m = tile();
$findVisible = static function (array $elements) use (&$findVisible): ?bool {
    foreach ($elements as $e) {
        if (($e['name'] ?? '') === 'VerbrauchWert') return $e['visible'] ?? null;
        $found = isset($e['items']) ? $findVisible($e['items']) : null;
        if ($found !== null) return $found;
    }
    return null;
};
check($findVisible(json_decode($m->GetConfigurationForm(), true)['elements']) === true, 'Form: consumption visible when measured');
$m->properties['VerbrauchBerechnen'] = true;
check($findVisible(json_decode($m->GetConfigurationForm(), true)['elements']) === false, 'Form: consumption hidden when calculated, right on opening');
$m->UpdateVisible(true);
check($m->formFields === [['VerbrauchWert', 'visible', false]], 'Form: checkbox toggles the field');

// --- Kachel-HTML --------------------------------------------------------------------------------------------
check(!str_contains($html, 'icons.js'), 'Tile does not load icons.js (no icons used)');
check(str_contains($html, 'var(--eigenverbrauchverlauffarbe1)') && str_contains($html, 'var(--eigenproduktionverlauffarbe2)'),
    'Bar gradients use the configured colors');
check(!str_contains($html, "case 'eigenproduktionverlauffarbe1':\r\n                        root.style.setProperty('--eigenverbrauch"),
    'Self-production colors set their own variables');
check(str_contains($html, '.schalterOff {') && !str_contains($html, '.schalteroff'), 'Inactive button color matches the class name');
check(str_contains($html, "case 'zeitraumtexte':"), 'Tile sets the translated button captions');
check(str_contains($html, "decodedData[parameter] ? 'buttondiv' : 'hidden'"), 'Period buttons can be hidden again');
check(str_contains($html, "decodedData[parameter] > 0 ? 'balken_links_eigenproduktion_speicher' : 'hidden'"),
    'Battery part can be hidden again');

echo "OK\n";
