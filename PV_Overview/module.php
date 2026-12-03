<?php

declare(strict_types=1);

class TileVisuPhotovoltaikOverviewTile extends IPSModuleStrict
{
    private const ARCHIVE_GUID = '{43192F0B-135B-4CE7-A0A7-1475603F3060}';
    // Quellvariablen (kWh-Zähler mit Archiv-Logging): Referenzen und VM_UPDATE
    private const SOURCE_PROPERTIES = [
        'ProduktionWert', 'SpeicherEntladungWert', 'SpeicherBeladungWert', 'ExportWert', 'VerbrauchWert', 'ImportWert'
    ];
    // Zeitraum: 1 Tag, 2 Woche, 3 Monat, 4 Jahr, 5 individuell (Variablen ZeitraumStart/ZeitraumEnde)
    private const PERIODS = [1 => 'Day', 2 => 'Week', 3 => 'Month', 4 => 'Year', 5 => 'individually'];
    // Tagesaggregation des Archivs
    private const AGGREGATION_DAY = 1;
    // Mehrere Zähler melden meist kurz nacheinander: einmal rechnen, wenn es eine Sekunde ruhig war
    private const UPDATE_DELAY_MS = 1000;
    private const IMAGE_TYPES = [
        'bmp' => 'image/bmp', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg',
        'gif' => 'image/gif', 'png' => 'image/png', 'ico' => 'image/x-icon'
    ];
    private const DEFAULT_BACKGROUND = __DIR__ . '/../imgs/kachelhintergrund1.png';
    private const IMAGE_HOOK = 'pvoverviewimages/';

    public function Create(): void
    {
        // Nie diese Zeile löschen!
        parent::Create();

        $this->RegisterPropertyInteger('ProduktionWert', 0);
        $this->RegisterPropertyString('ProduktionLabel', 'Produktion');
        $this->RegisterPropertyInteger('SpeicherEntladungWert', 0);
        $this->RegisterPropertyInteger('SpeicherBeladungWert', 0);
        $this->RegisterPropertyInteger('ExportWert', 0);
        $this->RegisterPropertyString('ExportLabel', 'Export');
        $this->RegisterPropertyInteger('VerbrauchWert', 0);
        $this->RegisterPropertyString('VerbrauchLabel', 'Verbrauch');
        $this->RegisterPropertyBoolean('VerbrauchBerechnen', false);
        $this->RegisterPropertyInteger('ImportWert', 0);
        $this->RegisterPropertyString('ImportLabel', 'Import');
        $this->RegisterPropertyString('EigenverbrauchLabel', 'Eigenverbrauch');
        $this->RegisterPropertyString('EigenproduktionLabel', 'Eigenproduktion');
        $this->RegisterPropertyInteger('EigenverbrauchVerlaufFarbe1', 2674091);
        $this->RegisterPropertyInteger('EigenverbrauchVerlaufFarbe2', 2132596);
        $this->RegisterPropertyInteger('EigenproduktionVerlaufFarbe1', 2674091);
        $this->RegisterPropertyInteger('EigenproduktionVerlaufFarbe2', 2132596);
        $this->RegisterPropertyInteger('ButtonFarbe1', 2674091);
        $this->RegisterPropertyInteger('ButtonFarbe2', 6579300);
        //Kachellayout
        $this->RegisterPropertyInteger('bgImage', 0);
        $this->RegisterPropertyFloat('Bildtransparenz', 0.7);
        // Neue Instanzen ohne Standardbild und ohne Hintergrundfarbe (-1 = durchsichtig). Bestehende Instanzen
        // behalten ihre Werte: Symcon speichert auch Standardwerte mit.
        $this->RegisterPropertyInteger('Kachelhintergrundfarbe', -1);
        $this->RegisterPropertyBoolean('BG_Off', false);
        $this->RegisterPropertyInteger('SchriftfarbeBalken', 0xFFFFFF);
        $this->RegisterPropertyInteger('SchriftfarbeSub', 0xFFFFFF);
        $this->RegisterPropertyFloat('SchriftgroesseBalken', 1);
        $this->RegisterPropertyFloat('SchriftgroesseSub', 0.8);
        $this->RegisterPropertyFloat('Eckenradius', 6);
        $this->RegisterPropertyInteger('EinspeisungFarbe', 2598689);
        $this->RegisterPropertyInteger('ZukaufFarbe', 9830400);
        $this->RegisterPropertyBoolean('ButtonSwitch', false);

        $this->RegisterAttributeInteger('Zeitraum', 1);
        $dateTime = [
            'PRESENTATION'    => VARIABLE_PRESENTATION_DATE_TIME,
            'DATE'            => 1,
            'MONTH_TEXT'      => false,
            'DAY_OF_THE_WEEK' => false,
            'TIME'            => 1,
        ];
        $this->RegisterVariableInteger('ZeitraumStart', $this->Translate('Period start'), $dateTime, 1);
        $this->EnableAction('ZeitraumStart');
        $this->RegisterVariableInteger('ZeitraumEnde', $this->Translate('Period end'), $dateTime, 2);
        $this->EnableAction('ZeitraumEnde');

        $this->RegisterTimer('Update', 0, 'PVO_UpdateValues($_IPS[\'TARGET\']);');

        // Visualisierungstyp auf 1 setzen, da wir HTML anbieten möchten
        $this->SetVisualizationType(1);

        // Hintergrundbild über einen eigenen Hook statt als Data-URI in jedem Kacheldokument: der Browser
        // cacht es unter versionierter Adresse, das Dokument bleibt klein. Ohne Hook wie bisher eingebettet.
        $this->RegisterAttributeString('ImageHookToken', '');
        $this->SetBuffer('ImageHook', $this->RegisterHook(self::IMAGE_HOOK . $this->InstanceID) ? '1' : '');
    }

    public function ApplyChanges(): void
    {
        parent::ApplyChanges();

        // Kein Heavy Work vor KR_READY: Referenzen, Nachrichten und Archivabfragen erst mit bereitem Kernel
        if (IPS_GetKernelRunlevel() !== KR_READY) {
            $this->RegisterMessage(0, IPS_KERNELSTARTED);
            return;
        }

        $this->EnsureImageHookToken();

        // Referenzen und Abos nur für ausgewählte Objekte (0 = nichts ausgewählt)
        foreach ($this->GetReferenceList() as $ref) {
            $this->UnregisterReference($ref);
        }
        foreach ([...self::SOURCE_PROPERTIES, 'bgImage'] as $property) {
            $id = $this->ReadPropertyInteger($property);
            if ($id > 0) {
                $this->RegisterReference($id);
            }
        }
        foreach ($this->GetMessageList() as $senderID => $messageIDs) {
            foreach ($messageIDs as $messageID) {
                $this->UnregisterMessage($senderID, $messageID);
            }
        }
        foreach (self::SOURCE_PROPERTIES as $property) {
            $id = $this->ReadPropertyInteger($property);
            if ($id > 0) {
                $this->RegisterMessage($id, VM_UPDATE);
            }
        }

        // Volles Update, da sich Parameter geändert haben können; der Prüfwert der Werte gilt danach nicht mehr
        $this->SetTimerInterval('Update', 0);
        $this->SetBuffer('ValuesHash', '');
        $this->UpdateVisualizationValue($this->GetFullUpdateMessage());
    }

    public function MessageSink(int $TimeStamp, int $SenderID, int $Message, array $Data): void
    {
        if ($Message === IPS_KERNELSTARTED) {
            $this->ApplyChanges();
            return;
        }
        if ($Message !== VM_UPDATE || $SenderID <= 0) {
            return;
        }
        foreach (self::SOURCE_PROPERTIES as $property) {
            if ($this->ReadPropertyInteger($property) === $SenderID) {
                // Nicht sofort rechnen: nach einer Sekunde Ruhe einmal für alle Zähler
                $this->SetTimerInterval('Update', self::UPDATE_DELAY_MS);
                return;
            }
        }
    }

    // Timer „Update“: rechnet die Werte des gewählten Zeitraums und schickt sie nur, wenn sie sich geändert haben
    public function UpdateValues(): void
    {
        $this->SetTimerInterval('Update', 0);
        $this->SendValues(false);
    }

    public function RequestAction(string $Ident, mixed $Value): void
    {
        switch ($Ident) {
            case 'Zeitraum':
                // Kommt von der Kachel: nur die bekannten Zeiträume
                $period = is_numeric($Value) ? (int) $Value : 0;
                if (!isset(self::PERIODS[$period])) {
                    throw new Exception('Invalid period: ' . var_export($Value, true));
                }
                $this->WriteAttributeInteger('Zeitraum', $period);
                break;
            case 'ZeitraumStart':
            case 'ZeitraumEnde':
                if (!is_numeric($Value) || (int) $Value < 0) {
                    throw new Exception('Invalid timestamp: ' . var_export($Value, true));
                }
                $this->SetValue($Ident, (int) $Value);
                if ($this->ReadAttributeInteger('Zeitraum') !== 5) {
                    return;
                }
                break;
            default:
                throw new Exception('Invalid ident: ' . $Ident);
        }
        $this->SendValues(true);
    }

    public function GetVisualizationTile(): string
    {
        // Erstaufbau: die Kachel bekommt den vollen Stand, danach geht jede Wertänderung wieder hinaus
        $this->SetBuffer('ValuesHash', '');

        $module = file_get_contents(__DIR__ . '/module.html');
        if ($module === false) {
            $this->LogMessage('module.html could not be loaded', KL_ERROR);
            return '';
        }

        // Startzustand wie bei Änderungen zur Laufzeit; das doppelte Kodieren liefert ein JS-Stringliteral.
        // Wichtig: nach hinten, da handleMessage erst im HTML definiert wird.
        return $module . '<script>handleMessage(' . $this->EncodeJSON($this->GetFullUpdateMessage()) . ')</script>';
    }

    public function GetConfigurationForm(): string
    {
        $form = json_decode((string) file_get_contents(__DIR__ . '/form.json'), true);
        if (!is_array($form)) {
            return '{}';
        }
        // „Verbrauch“ nur, wenn er nicht berechnet wird; schon beim Öffnen, nicht erst nach einem Klick
        $hideConsumption = $this->ReadPropertyBoolean('VerbrauchBerechnen');
        $form['elements'] = self::SetVisible($form['elements'] ?? [], 'VerbrauchWert', !$hideConsumption);
        return $this->EncodeJSON($form);
    }

    public function UpdateVisible(bool $Visible): void
    {
        $this->UpdateFormField('VerbrauchWert', 'visible', !$Visible);
    }

    private static function SetVisible(array $elements, string $name, bool $visible): array
    {
        foreach ($elements as $index => $element) {
            if (!is_array($element)) {
                continue;
            }
            if (($element['name'] ?? '') === $name) {
                $elements[$index]['visible'] = $visible;
            }
            if (isset($element['items']) && is_array($element['items'])) {
                $elements[$index]['items'] = self::SetVisible($element['items'], $name, $visible);
            }
        }
        return $elements;
    }

    // Werte und gewählter Zeitraum; $force schickt auch Unverändertes (Klick auf einen Zeitraum)
    private function SendValues(bool $force): void
    {
        $message = $this->EncodeJSON($this->Values() + ['zeitraum' => $this->ReadAttributeInteger('Zeitraum')]);
        $hash = md5($message);
        if (!$force && $this->GetBuffer('ValuesHash') === $hash) {
            return;
        }
        $this->SetBuffer('ValuesHash', $hash);
        $this->UpdateVisualizationValue($message);
    }

    // Generiere eine Nachricht, die alle Elemente in der HTML-Darstellung aktualisiert
    private function GetFullUpdateMessage(): string
    {
        $color = fn (string $property): string => '#' . sprintf('%06X', $this->ReadPropertyInteger($property));
        $result = [];
        $result['eigenverbrauchverlauffarbe1'] = $color('EigenverbrauchVerlaufFarbe1');
        $result['eigenverbrauchverlauffarbe2'] = $color('EigenverbrauchVerlaufFarbe2');
        $result['eigenproduktionverlauffarbe1'] = $color('EigenproduktionVerlaufFarbe1');
        $result['eigenproduktionverlauffarbe2'] = $color('EigenproduktionVerlaufFarbe2');
        $result['buttonfarbe1'] = $color('ButtonFarbe1');
        $result['buttonfarbe2'] = $color('ButtonFarbe2');
        $result['bildtransparenz'] = $this->ReadPropertyFloat('Bildtransparenz');
        // -1 ergibt den Marker #FFFFFFFFFFFFFFFF: die Kachel macht den Hintergrund dann durchsichtig
        $result['kachelhintergrundfarbe'] = $color('Kachelhintergrundfarbe');
        $result['schriftfarbebalken'] = $color('SchriftfarbeBalken');
        $result['schriftfarbesub'] = $color('SchriftfarbeSub');
        $result['schriftgroessebalken'] = $this->ReadPropertyFloat('SchriftgroesseBalken');
        $result['schriftgroessesub'] = $this->ReadPropertyFloat('SchriftgroesseSub');
        $result['eckenradius'] = $this->ReadPropertyFloat('Eckenradius');
        $result['einspeisungfarbe'] = $color('EinspeisungFarbe');
        $result['zukauffarbe'] = $color('ZukaufFarbe');
        $result['produktionlabel'] = $this->ReadPropertyString('ProduktionLabel');
        $result['exportlabel'] = $this->ReadPropertyString('ExportLabel');
        $result['importlabel'] = $this->ReadPropertyString('ImportLabel');
        $result['verbrauchlabel'] = $this->ReadPropertyString('VerbrauchLabel');
        $result['eigenverbrauchlabel'] = $this->ReadPropertyString('EigenverbrauchLabel');
        $result['eigenproduktionlabel'] = $this->ReadPropertyString('EigenproduktionLabel');
        $result['zeitraum'] = $this->ReadAttributeInteger('Zeitraum');
        $result['buttonswitch'] = $this->ReadPropertyBoolean('ButtonSwitch');
        $result['zeitraumtexte'] = array_map(fn (string $caption): string => $this->Translate($caption), self::PERIODS);
        $result += $this->Values();

        // Hintergrund nur, wenn einer angezeigt wird; mit registriertem Hook als Adresse statt als Data-URI
        $background = $this->BackgroundImage();
        $result['image1'] = $background === '' ? '' : $this->ImageReference('image1', $background);

        // Die beiden Symbole im Speicherbalken sind winzig und bleiben eingebettet
        $result['image_speicher'] = $this->AssetImage('speicher.png');
        $result['image_pv'] = $this->AssetImage('pv.png');

        return $this->EncodeJSON($result);
    }

    // Kennzahlen des gewählten Zeitraums aus dem Archiv (kWh)
    private function Values(): array
    {
        [$start, $end] = $this->Period();
        $archiveID = $this->ArchiveID();
        $sum = fn (string $property): float => $this->ArchiveSum($archiveID, $this->ReadPropertyInteger($property), $start, $end);

        $produktion = $sum('ProduktionWert');
        $entladungSpeicher = $sum('SpeicherEntladungWert');
        $beladungSpeicher = $sum('SpeicherBeladungWert');
        $export = $sum('ExportWert');
        $import = $sum('ImportWert');
        $verbrauch = $sum('VerbrauchWert');

        $eigenverbrauch = round($produktion - $export, 2);
        $eigenproduktion = round($produktion - $export - $beladungSpeicher + $entladungSpeicher, 2);
        if ($this->ReadPropertyBoolean('VerbrauchBerechnen')) {
            $verbrauch = round($produktion - $export - $beladungSpeicher + $entladungSpeicher + $import, 2);
        }

        // Vermeidung von Division durch Null
        $percent = static fn (float $part, float $whole): float => $whole > 0 ? round($part / $whole * 100, 2) : 0.0;
        $eigenproduktionProzent = $percent($eigenproduktion, $verbrauch);
        $speicherProzent = $percent($entladungSpeicher, $verbrauch);

        return [
            'produktion'                            => $produktion,
            'speicherentladungwert'                 => $entladungSpeicher,
            'speicherbeladungwert'                  => $beladungSpeicher,
            'export'                                => $export,
            'import'                                => $import,
            'verbrauch'                             => $verbrauch,
            'export_prozent'                        => $percent($export, $produktion),
            'import_prozent'                        => $percent($import, $verbrauch),
            'eigenverbrauch_prozent'                => $percent($eigenverbrauch, $produktion),
            'eigenproduktion_speicher_prozent'      => $speicherProzent,
            'eigenproduktion_prozent'               => $eigenproduktionProzent,
            'eigenproduktion_prozent_ohne_speicher' => round($eigenproduktionProzent - $speicherProzent, 2),
            'eigenverbrauch'                        => $eigenverbrauch,
            'eigenproduktion'                       => $eigenproduktion,
        ];
    }

    // [Start, Ende] des gewählten Zeitraums als Unix-Zeit
    private function Period(): array
    {
        $now = time();
        switch ($this->ReadAttributeInteger('Zeitraum')) {
            case 2:
                return [(int) strtotime('monday this week 00:00'), $now];
            case 3:
                return [(int) strtotime('first day of this month 00:00'), $now];
            case 4:
                return [(int) strtotime('first day of january this year 00:00'), $now];
            case 5:
                $start = (int) $this->GetValue('ZeitraumStart');
                $end = (int) $this->GetValue('ZeitraumEnde');
                return [$start > 0 ? $start : (int) strtotime('today 00:00'), $end > 0 ? $end : $now];
            default:
                return [(int) strtotime('today 00:00'), $now];
        }
    }

    private function ArchiveID(): int
    {
        $ids = IPS_GetInstanceListByModuleID(self::ARCHIVE_GUID);
        return $ids[0] ?? 0;
    }

    // Summe der Tagesaggregate einer Zählervariable (Aggregationstyp Zähler: Avg ist der Zuwachs je Tag)
    private function ArchiveSum(int $archiveID, int $variableID, int $start, int $end): float
    {
        if ($archiveID === 0 || $variableID <= 0 || !IPS_VariableExists($variableID)
            || !AC_GetLoggingStatus($archiveID, $variableID)) {
            return 0.0;
        }
        $total = 0.0;
        foreach (AC_GetAggregatedValues($archiveID, $variableID, self::AGGREGATION_DAY, $start, $end, 0) as $row) {
            $total += (float) ($row['Avg'] ?? 0);
        }
        return round($total, 2);
    }

    // Der angezeigte Hintergrund als Data-URI, leer ohne Hintergrund. Ein ausgewähltes Medienobjekt hat Vorrang;
    // ist es kein unterstütztes Bild, gibt es keinen Hintergrund. Kodiert wird nur, was angezeigt wird.
    private function BackgroundImage(): string
    {
        $imageID = $this->ReadPropertyInteger('bgImage');
        if ($imageID > 0 && IPS_MediaExists($imageID)) {
            $image = IPS_GetMedia($imageID);
            if ($image['MediaType'] !== MEDIATYPE_IMAGE) {
                return '';
            }
            $imageFile = explode('.', $image['MediaFile']);
            $mime = self::IMAGE_TYPES[end($imageFile)] ?? '';
            // IPS_GetMediaContent liefert den Inhalt bereits base64-codiert
            return $mime === '' ? '' : 'data:' . $mime . ';base64,' . IPS_GetMediaContent($imageID);
        }
        return $this->ReadPropertyBoolean('BG_Off') ? $this->DefaultBackgroundImage() : '';
    }

    // Standard-Hintergrund als Data-URI. Eigene Methode, damit die Tests sehen, wann er kodiert wird.
    protected function DefaultBackgroundImage(): string
    {
        $content = file_exists(self::DEFAULT_BACKGROUND) ? file_get_contents(self::DEFAULT_BACKGROUND) : false;
        if ($content === false) {
            $this->SendDebug('Image', 'Default background could not be loaded', 0);
            return '';
        }
        return 'data:image/png;base64,' . base64_encode($content);
    }

    private function AssetImage(string $file): string
    {
        $content = file_get_contents(__DIR__ . '/assets/' . $file);
        return $content === false ? '' : 'data:image/png;base64,' . base64_encode($content);
    }

    // Hook-Adresse statt Data-URI, sobald der Hook in diesem Kernel-Lauf registriert ist. Die Version (Hash
    // des Inhalts) steht in der Adresse: neuer Inhalt ergibt eine neue Adresse, der Browser darf lange cachen.
    // Was die Ausgabegrenze eines Hooks sprengen würde, bleibt eingebettet.
    private function ImageReference(string $key, string $dataUri): string
    {
        $token = $this->ImageHookActive() ? $this->ReadAttributeString('ImageHookToken') : '';
        $comma = strpos($dataUri, ',');
        if ($token === '' || $comma === false || !str_starts_with($dataUri, 'data:')
            || intdiv((strlen($dataUri) - $comma - 1) * 3, 4) > $this->HookBodyLimit()) {
            return $dataUri;
        }
        return '/hook/' . self::IMAGE_HOOK . $this->InstanceID . '?k=' . rawurlencode($key)
            . '&v=' . substr(hash('sha256', $dataUri), 0, 16) . '&t=' . $token;
    }

    private function ImageHookActive(): bool
    {
        return $this->GetBuffer('ImageHook') === '1';
    }

    private function EnsureImageHookToken(): void
    {
        if ($this->ImageHookActive() && $this->ReadAttributeString('ImageHookToken') === '') {
            $this->WriteAttributeString('ImageHookToken', bin2hex(random_bytes(16)));
        }
    }

    // Größte Antwort, die Symcon unverändert ausliefert (ScriptOutputBufferLimit, ab Werk 1 MiB), mit Reserve
    private function HookBodyLimit(): int
    {
        $limit = 1048576;
        try {
            $option = IPS_GetOption('ScriptOutputBufferLimit');
            if (is_numeric($option) && (int) $option > 0) {
                $limit = (int) $option;
            }
        } catch (Throwable $e) {
            $this->SendDebug('Image', 'ScriptOutputBufferLimit: ' . $e->getMessage(), 0);
        }
        return max(0, $limit - 1024);
    }

    // /hook/pvoverviewimages/<ID>?k=image1&v=<Version>&t=<Token>: der aktuell angezeigte Hintergrund.
    // Ohne gültiges Token keine Antwort, außer dem Hintergrund kein Bildschlüssel.
    protected function ProcessHookData(): void
    {
        $token = $this->ImageHookActive() ? $this->ReadAttributeString('ImageHookToken') : '';
        $given = isset($_GET['t']) && is_string($_GET['t']) ? $_GET['t'] : '';
        if ($token === '' || !hash_equals($token, $given)) {
            $this->SendStatus(403);
            return;
        }
        $key = isset($_GET['k']) && is_string($_GET['k']) ? $_GET['k'] : '';
        $data = $key === 'image1' ? $this->BackgroundImage() : '';
        $comma = strpos($data, ',');
        $mime = $comma === false ? '' : substr($data, 5, (int) strpos($data, ';') - 5);
        $bytes = $comma === false ? false : base64_decode(substr($data, $comma + 1), true);
        if (!str_starts_with($data, 'data:') || !in_array($mime, self::IMAGE_TYPES, true) || $bytes === false) {
            $this->SendStatus(404);
            return;
        }
        $version = substr(hash('sha256', $data), 0, 16);
        $current = isset($_GET['v']) && $_GET['v'] === $version;
        // Nur die passende Version darf lange gecacht werden; eine alte Adresse bekommt den neuen Inhalt ungecacht.
        $this->SendHeader('Cache-Control: ' . ($current ? 'private, max-age=31536000, immutable' : 'no-cache'));
        $this->SendHeader('ETag: "' . $version . '"');
        $this->SendHeader('X-Content-Type-Options: nosniff');
        if ($current && trim((string) ($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === '"' . $version . '"') {
            $this->SendStatus(304);
            return;
        }
        $this->SendHeader('Content-Type: ' . $mime);
        $this->SendHeader('Content-Length: ' . strlen($bytes));
        echo $bytes;
    }

    // Eigene Methoden für Kopfzeilen und Status, damit die Tests den Hook ohne Webserver prüfen können
    protected function SendHeader(string $header): void
    {
        header($header);
    }

    protected function SendStatus(int $code): void
    {
        http_response_code($code);
    }

    // Ungültiges UTF-8 wird ersetzt, statt die ganze Nachricht zu verlieren; das Ergebnis ist immer ein String
    private function EncodeJSON(mixed $data): string
    {
        try {
            return json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            $this->LogMessage('Visualization JSON: ' . $e->getMessage(), KL_ERROR);
            return '{}';
        }
    }
}
