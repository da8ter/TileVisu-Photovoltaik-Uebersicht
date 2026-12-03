<?php

declare(strict_types=1);

// Isolierte SDK-Attrappe; nie mit einer laufenden Symcon-Installation verbinden.
const KR_READY = 10103, IPS_KERNELSTARTED = 10001, VM_UPDATE = 10603, MEDIATYPE_IMAGE = 1, KL_ERROR = 10205;
const VARIABLE_PRESENTATION_DATE_TIME = '{497C4845-27FA-6E4F-AE37-5D951D3BDBF9}';

// Signaturen wie IPSModuleStrict: eine abweichende Signatur im Modul scheitert schon beim Laden der Klasse,
// ein falscher Argumenttyp (etwa 1 statt true) unter strict_types beim Aufruf.
class IPSModuleStrict
{
    public array $properties = [], $propertyTypes = [], $attributes = [], $buffers = [], $messages = [],
        $references = [], $updates = [], $logs = [], $hooks = [], $timers = [], $variables = [], $actions = [],
        $formFields = [];
    public int $InstanceID = 12345;
    public function Create(): void {}
    public function ApplyChanges(): void {}
    public function MessageSink(int $TimeStamp, int $SenderID, int $Message, array $Data): void {}
    public function RequestAction(string $Ident, mixed $Value): void {}
    public function GetVisualizationTile(): string { return ''; }
    public function GetConfigurationForm(): string { return ''; }
    protected function ProcessHookData(): void {}
    protected function RegisterPropertyInteger(string $k, int $v): void { $this->registerProperty($k, 'integer', $v); }
    protected function RegisterPropertyFloat(string $k, float $v): void { $this->registerProperty($k, 'float', $v); }
    protected function RegisterPropertyBoolean(string $k, bool $v): void { $this->registerProperty($k, 'boolean', $v); }
    protected function RegisterPropertyString(string $k, string $v): void { $this->registerProperty($k, 'string', $v); }
    protected function ReadPropertyInteger(string $k): int { return $this->readProperty($k, 'integer'); }
    protected function ReadPropertyFloat(string $k): float { return $this->readProperty($k, 'float'); }
    protected function ReadPropertyBoolean(string $k): bool { return $this->readProperty($k, 'boolean'); }
    protected function ReadPropertyString(string $k): string { return $this->readProperty($k, 'string'); }
    protected function RegisterAttributeInteger(string $k, int $v): void { $this->attributes[$k] ??= $v; }
    protected function RegisterAttributeString(string $k, string $v): void { $this->attributes[$k] ??= $v; }
    protected function ReadAttributeInteger(string $k): int { return $this->attributes[$k] ?? throw new RuntimeException('Attribute not registered: ' . $k); }
    protected function ReadAttributeString(string $k): string { return $this->attributes[$k] ?? throw new RuntimeException('Attribute not registered: ' . $k); }
    protected function WriteAttributeInteger(string $k, int $v): void { $this->writeAttribute($k, $v); }
    protected function WriteAttributeString(string $k, string $v): void { $this->writeAttribute($k, $v); }
    protected function RegisterVariableInteger(string $ident, string $name, string|array $presentation = '', int $position = 0): int
    {
        $this->variables[$ident] ??= ['name' => $name, 'presentation' => $presentation, 'value' => 0];
        return 1;
    }
    protected function EnableAction(string $ident): void { $this->actions[] = $ident; }
    protected function GetValue(string $ident): mixed { return $this->variables[$ident]['value'] ?? throw new RuntimeException('Variable not registered: ' . $ident); }
    protected function SetValue(string $ident, mixed $value): bool { $this->variables[$ident]['value'] = $value; return true; }
    protected function RegisterTimer(string $name, int $interval, string $script): void { $this->timers[$name] = $interval; }
    protected function SetTimerInterval(string $name, int $interval): void {
        if (!array_key_exists($name, $this->timers)) throw new RuntimeException('Timer not registered: ' . $name);
        $this->timers[$name] = $interval;
    }
    // Nativer Hook: ohne $hookAvailable gilt er als nicht registriert (etwa vor dem Neuladen des Moduls).
    protected function RegisterHook(string $hook): bool { $this->hooks[] = $hook; return $GLOBALS['hookAvailable']; }
    protected function SetVisualizationType(int $type): void {}
    protected function UpdateVisualizationValue(string $value): void { $this->updates[] = $value; }
    protected function UpdateFormField(string $field, string $parameter, mixed $value): void { $this->formFields[] = [$field, $parameter, $value]; }
    protected function GetReferenceList(): array { return array_keys($this->references); }
    protected function RegisterReference(int $id): void { $this->references[$id] = true; }
    protected function UnregisterReference(int $id): void { unset($this->references[$id]); }
    protected function GetMessageList(): array { return $this->messages; }
    protected function RegisterMessage(int $id, int $message): void {
        if (!in_array($message, $this->messages[$id] ?? [], true)) $this->messages[$id][] = $message;
    }
    protected function UnregisterMessage(int $id, int $message): void {
        if (!isset($this->messages[$id])) return;
        $this->messages[$id] = array_values(array_diff($this->messages[$id], [$message]));
        if ($this->messages[$id] === []) unset($this->messages[$id]);
    }
    protected function GetBuffer(string $k): string { return $this->buffers[$k] ?? ''; }
    protected function SetBuffer(string $k, string $v): void { $this->buffers[$k] = $v; }
    protected function LogMessage(string $message, int $type): void { $this->logs[] = $message; }
    protected function SendDebug(string $name, string $data, int $format): void {}
    protected function Translate(string $text): string { return $GLOBALS['translations'][$text] ?? $text; }

    private function registerProperty(string $k, string $type, mixed $v): void
    {
        $this->properties[$k] = $v;
        $this->propertyTypes[$k] = $type;
    }

    private function writeAttribute(string $k, mixed $v): void
    {
        if (!array_key_exists($k, $this->attributes)) throw new RuntimeException('Attribute not registered: ' . $k);
        $this->attributes[$k] = $v;
    }

    // Unbekannte Eigenschaft oder falscher Typ ist ein Fehler, keine stille Umwandlung.
    private function readProperty(string $k, string $type): mixed
    {
        if (!isset($this->propertyTypes[$k])) throw new RuntimeException('Property not registered: ' . $k);
        if ($this->propertyTypes[$k] !== $type) throw new RuntimeException("Property $k is {$this->propertyTypes[$k]}, read as $type");
        return $this->properties[$k];
    }
}

// Archiv: je Variable die Tageszuwächse [Tagesbeginn => kWh]; $logged = Variablen mit aktivem Logging
$variables = $media = $archive = $logged = $translations = $archiveCalls = [];
$runlevel = KR_READY; $hookAvailable = false; $archiveInstances = [55555]; $now = 0;

// Neue, leere Welt je Prüfabschnitt.
function world(): void
{
    $GLOBALS['variables'] = $GLOBALS['media'] = $GLOBALS['archive'] = $GLOBALS['logged'] = $GLOBALS['translations'] = [];
    $GLOBALS['archiveCalls'] = [];
    $GLOBALS['runlevel'] = KR_READY;
    $GLOBALS['hookAvailable'] = false;
    $GLOBALS['archiveInstances'] = [55555];
}
// Zählervariable mit Logging und Tageszuwächsen
function counter(int $id, array $days): void
{
    $GLOBALS['variables'][$id] = true;
    $GLOBALS['logged'][$id] = true;
    $GLOBALS['archive'][$id] = $days;
}
function image(int $id, string $file, string $bytes, int $type = MEDIATYPE_IMAGE): void
{
    $GLOBALS['media'][$id] = ['MediaType' => $type, 'MediaFile' => $file, 'content' => base64_encode($bytes)];
}

function IPS_GetKernelRunlevel(): int { return $GLOBALS['runlevel']; }
function IPS_GetOption(string $option): mixed { return 1048576; }
function IPS_VariableExists(int $id): bool { return isset($GLOBALS['variables'][$id]); }
function IPS_MediaExists(int $id): bool { return isset($GLOBALS['media'][$id]); }
function IPS_GetMedia(int $id): array { return $GLOBALS['media'][$id] ?? throw new RuntimeException('Media does not exist: ' . $id); }
function IPS_GetMediaContent(int $id): string { return IPS_GetMedia($id)['content']; }
function IPS_GetInstanceListByModuleID(string $guid): array
{
    if ($guid !== '{43192F0B-135B-4CE7-A0A7-1475603F3060}') throw new RuntimeException('Unexpected module: ' . $guid);
    return $GLOBALS['archiveInstances'];
}
function AC_GetLoggingStatus(int $archive, int $id): bool { return $GLOBALS['logged'][$id] ?? false; }
function AC_GetAggregatedValues(int $archive, int $id, int $span, int $start, int $end, int $limit): array
{
    if ($span !== 1) throw new RuntimeException('Expected daily aggregation, got ' . $span);
    $GLOBALS['archiveCalls'][] = [$id, $start, $end];
    $rows = [];
    foreach ($GLOBALS['archive'][$id] ?? [] as $day => $avg) {
        if ($day + 86400 > $start && $day <= $end) $rows[] = ['TimeStamp' => $day, 'Avg' => $avg];
    }
    return $rows;
}

function check(bool $condition, string $label): void
{
    if (!$condition) throw new RuntimeException('FAIL: ' . $label);
    echo 'PASS: ' . $label . PHP_EOL;
}

require __DIR__ . '/../PV_Overview/module.php';

// Wie Symcons HookInstance: macht ProcessHookData aufrufbar und fängt Kopfzeilen und Status ab.
class ProbeTile extends TileVisuPhotovoltaikOverviewTile
{
    public array $sent = [];
    public int $status = 200;
    public function ProcessHookData(): void { parent::ProcessHookData(); }
    protected function SendHeader(string $header): void { $this->sent[] = $header; }
    protected function SendStatus(int $code): void { $this->status = $code; }
    public function hook(array $get): string
    {
        $_GET = $get;
        $_SERVER['HTTP_IF_NONE_MATCH'] = '';
        $this->sent = [];
        $this->status = 200;
        ob_start();
        try {
            $this->ProcessHookData();
        } finally {
            $body = (string) ob_get_clean();
        }
        return $body;
    }
}

function tile(int $instanceID = 12345): ProbeTile
{
    $m = new ProbeTile();
    $m->InstanceID = $instanceID;
    $m->Create();
    return $m;
}
function latest(IPSModuleStrict $m): array { return json_decode(end($m->updates), true, 512, JSON_THROW_ON_ERROR); }
// Startzustand aus dem Kacheldokument: handleMessage(<JSON als JS-String>) am Ende.
function snapshot(TileVisuPhotovoltaikOverviewTile $m): array
{
    $html = $m->GetVisualizationTile();
    $prefix = '<script>handleMessage(';
    $start = strrpos($html, $prefix);
    if ($start === false || !str_ends_with($html, ')</script>')) throw new RuntimeException('Missing initial state');
    $literal = substr($html, $start + strlen($prefix), -strlen(')</script>'));
    return json_decode(json_decode($literal, true, 512, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
}
function query(string $url): array
{
    parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
    return $q;
}
