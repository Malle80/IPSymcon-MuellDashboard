<?php

declare(strict_types=1);

/**
 * MuellDashboard für IP-Symcon
 *
 * Holt die individuellen Abfuhrtermine der AVL aus einem iCalendar-Feed (ICS)
 * und zeigt anstehende Tonnen in einer HTMLBox an.
 *
 * Autor: Malle
 */
class MuellDashboard extends IPSModule
{
    public function Create()
    {
        parent::Create();

        $this->RegisterPropertyString('CalendarURL', '');
        $this->RegisterPropertyString('LocationLabel', 'Gronau, Schwabstraße 9');
        $this->RegisterPropertyInteger('DisplayDaysBefore', 2);
        $this->RegisterPropertyBoolean('BlinkOnPickupDay', true);
        $this->RegisterPropertyInteger('RefreshMinutes', 360);

        $this->RegisterAttributeString('Events', '[]');
        $this->RegisterAttributeString('LastFetch', '');
        $this->RegisterAttributeString('LastError', '');

        $this->RegisterVariableString('HTML', 'MüllDashboard', '~HTMLBox', 10);
        $this->RegisterVariableBoolean('AnzeigeAktiv', 'Tonnensymbol sichtbar', '~Switch', 20);
        $this->RegisterVariableString('LetzteAktualisierung', 'Letzte Aktualisierung', '', 30);
        $this->RegisterVariableString('Status', 'Status', '', 40);

        $this->RegisterTimer(
            'RefreshTimer',
            0,
            'IPS_RequestAction($_IPS[\'TARGET\'], \'Refresh\', true);'
        );
    }

    public function ApplyChanges()
    {
        parent::ApplyChanges();

        $minutes = max(15, min(1440, $this->ReadPropertyInteger('RefreshMinutes')));
        $this->SetTimerInterval('RefreshTimer', $minutes * 60 * 1000);

        // Modulbilder bleiben im Repository. Für HTMLBox/IPSView werden sie
        // zusätzlich in den lokal vom Symcon-Webserver ausgelieferten user-Ordner kopiert.
        if (!$this->PublishImagesToWebFront()) {
            $this->SetValue('Status', 'Tonnenbilder konnten nicht in webfront/user kopiert werden. Bitte Schreibrechte des Symcon-Dienstes prüfen.');
        }

        if (trim($this->ReadPropertyString('CalendarURL')) === '') {
            // Bereits gespeicherte Termine nicht verwerfen: Auch ohne URL bleibt
            // der zuletzt erfolgreich geladene Kalender im Dashboard sichtbar.
            $this->SetValue('Status', 'Keine Kalender-URL konfiguriert. Gespeicherte Termine werden weiter angezeigt.');
            $this->RenderDashboard();
            return;
        }

        $this->Refresh();
    }

    public function GetConfigurationForm()
    {
        $form = file_get_contents(__DIR__ . '/form.json');
        return $form === false ? '{"elements":[],"actions":[]}' : $form;
    }

    public function RequestAction($Ident, $Value)
    {
        if ($Ident === 'Refresh') {
            $this->Refresh();
            return;
        }

        throw new Exception('Invalid Ident: ' . $Ident);
    }

    public function Refresh()
    {
        $url = trim($this->ReadPropertyString('CalendarURL'));
        if ($url === '') {
            $this->SetValue('Status', 'Keine AVL-Kalender-URL konfiguriert.');
            $this->RenderDashboard();
            return;
        }

        // Die AVL zeigt einen webcal-Link an. Für den Abruf per HTTPS wird nur
        // das Schema umgestellt; Pfad und Abfrageparameter bleiben unverändert.
        if (stripos($url, 'webcal://') === 0) {
            $url = 'https://' . substr($url, 9);
        }

        $ics = $this->DownloadCalendar($url);
        if ($ics === false || trim($ics) === '') {
            // Offline-Fallback: Events ist ein persistentes IP-Symcon-Attribut.
            // Bei Netzwerk-/AVL-Ausfall bleibt der letzte erfolgreiche Stand erhalten.
            $message = 'AVL-Kalender nicht erreichbar. Letzter gespeicherter Stand wird weiterverwendet.';
            $this->WriteAttributeString('LastError', $message);
            $this->SetValue('Status', $message);
            $this->RenderDashboard();
            return;
        }

        $events = $this->ParseCalendar($ics);
        if (count($events) === 0) {
            // Eine leere oder ungewohnt formatierte Antwort darf den Cache nicht löschen.
            $message = 'Kalenderantwort enthält keine erkennbaren Termine. Letzter gespeicherter Stand bleibt erhalten.';
            $this->WriteAttributeString('LastError', $message);
            $this->SetValue('Status', $message);
            $this->RenderDashboard();
            return;
        }

        $this->WriteAttributeString('Events', json_encode($events, JSON_UNESCAPED_UNICODE));
        $this->WriteAttributeString('LastFetch', (string)time());
        $this->WriteAttributeString('LastError', '');

        $this->SetValue('LetzteAktualisierung', date('d.m.Y H:i:s'));
        $this->SetValue('Status', count($events) . ' Abfuhrtermine geladen.');
        $this->RenderDashboard();
    }

    private function DownloadCalendar(string $url)
    {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            if ($ch !== false) {
                curl_setopt_array($ch, [
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_FOLLOWLOCATION => true,
                    CURLOPT_CONNECTTIMEOUT => 10,
                    CURLOPT_TIMEOUT => 25,
                    CURLOPT_USERAGENT => 'IP-Symcon MuellDashboard/1.0',
                    CURLOPT_SSL_VERIFYPEER => true,
                    CURLOPT_SSL_VERIFYHOST => 2
                ]);

                $content = curl_exec($ch);
                $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);

                if ($content !== false && $httpCode >= 200 && $httpCode < 300) {
                    return (string)$content;
                }
            }
        }

        $context = stream_context_create([
            'http' => [
                'timeout' => 25,
                'follow_location' => 1,
                'user_agent' => 'IP-Symcon MuellDashboard/1.0'
            ],
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true
            ]
        ]);

        $content = @file_get_contents($url, false, $context);
        return $content === false ? false : $content;
    }

    private function ParseCalendar(string $ics): array
    {
        // iCalendar erlaubt Zeilenumbrüche mit einem führenden Leerzeichen
        // als Fortsetzung der vorherigen Zeile.
        $ics = preg_replace("/\r\n[ \t]/", '', $ics);
        $ics = preg_replace("/\n[ \t]/", '', (string)$ics);
        $lines = preg_split("/\r\n|\n|\r/", (string)$ics);

        $events = [];
        $current = null;

        foreach ($lines as $line) {
            $line = trim((string)$line);

            if ($line === 'BEGIN:VEVENT') {
                $current = [];
                continue;
            }

            if ($line === 'END:VEVENT') {
                if (is_array($current) && isset($current['date'], $current['summary'])) {
                    $summary = $this->UnescapeICSText($current['summary']);
                    $events[] = [
                        'date' => $current['date'],
                        'summary' => $summary,
                        'type' => $this->ClassifyWasteType($summary)
                    ];
                }
                $current = null;
                continue;
            }

            if (!is_array($current)) {
                continue;
            }

            if (preg_match('/^DTSTART(?:;[^:]*)?:(.+)$/i', $line, $match)) {
                $rawDate = trim($match[1]);
                if (preg_match('/^(\d{8})/', $rawDate, $dateMatch)) {
                    $current['date'] = $dateMatch[1];
                }
            } elseif (preg_match('/^SUMMARY(?:;[^:]*)?:(.*)$/i', $line, $match)) {
                $current['summary'] = trim($match[1]);
            }
        }

        // Doppelte Events desselben Typs am selben Tag vermeiden.
        $unique = [];
        foreach ($events as $event) {
            $key = $event['date'] . '|' . $event['summary'];
            $unique[$key] = $event;
        }

        $events = array_values($unique);
        usort($events, static function ($a, $b) {
            $dateCompare = strcmp($a['date'], $b['date']);
            return $dateCompare !== 0 ? $dateCompare : strcmp($a['summary'], $b['summary']);
        });

        return $events;
    }

    private function UnescapeICSText(string $text): string
    {
        return str_replace(
            ['\\n', '\\N', '\\,', '\\;', '\\\\'],
            ["\n", "\n", ',', ';', '\\'],
            $text
        );
    }

    private function ClassifyWasteType(string $summary): string
    {
        $text = mb_strtolower($summary, 'UTF-8');

        // Restmüll: schwarze Tonne
        if (strpos($text, 'rest') !== false || strpos($text, 'hausmüll') !== false || strpos($text, 'hausmuell') !== false || strpos($text, 'restabfall') !== false) {
            return 'rest';
        }

        // Bio und Papier: grüne Tonne
        if (strpos($text, 'bio') !== false || strpos($text, 'biotonne') !== false) {
            return 'bio';
        }
        if (strpos($text, 'papier') !== false || strpos($text, 'altpapier') !== false) {
            return 'papier';
        }

        // Glas (blau) und LVP (gelb) werden als gemeinsamer Abholtermin dargestellt.
        if (strpos($text, 'lvp') !== false || strpos($text, 'leichtverpack') !== false || strpos($text, 'gelb') !== false || strpos($text, 'verpackungsabfall') !== false) {
            return 'lvp';
        }
        if (strpos($text, 'glas') !== false || strpos($text, 'glassammlung') !== false) {
            return 'glas';
        }

        if (strpos($text, 'schadstoff') !== false) {
            return 'schadstoff';
        }

        return 'sonstig';
    }
    private function PublishImagesToWebFront(): bool
    {
        $kernelDirectory = rtrim(IPS_GetKernelDir(), '/\\');
        $targetDirectory = $kernelDirectory . DIRECTORY_SEPARATOR . 'webfront'
            . DIRECTORY_SEPARATOR . 'user' . DIRECTORY_SEPARATOR . 'MuellDashboard';

        if (!is_dir($targetDirectory) && !@mkdir($targetDirectory, 0775, true) && !is_dir($targetDirectory)) {
            return false;
        }

        $imageFiles = [
            'tonne-schwarz.webp',
            'tonne-braun.webp',
            'tonne-gruen.webp',
            'tonne-gelb.webp'
        ];

        foreach ($imageFiles as $fileName) {
            $source = __DIR__ . DIRECTORY_SEPARATOR . 'media' . DIRECTORY_SEPARATOR . $fileName;
            $target = $targetDirectory . DIRECTORY_SEPARATOR . $fileName;

            if (!is_file($source) || !is_readable($source)) {
                return false;
            }

            // Nur kopieren, wenn die lokale WebFront-Datei fehlt oder sich geändert hat.
            if (!is_file($target) || @md5_file($source) !== @md5_file($target)) {
                if (!@copy($source, $target)) {
                    return false;
                }
            }
        }

        return true;
    }

    private function GetBinImageUrl(string $fileName): string
    {
        $kernelDirectory = rtrim(IPS_GetKernelDir(), '/\\');
        $path = $kernelDirectory . DIRECTORY_SEPARATOR . 'webfront'
            . DIRECTORY_SEPARATOR . 'user' . DIRECTORY_SEPARATOR . 'MuellDashboard'
            . DIRECTORY_SEPARATOR . $fileName;
        $version = is_file($path) ? (string)filemtime($path) : '0';

        // Der Symcon-Webserver stellt webfront/user unter /user bereit.
        return '/user/MuellDashboard/' . rawurlencode($fileName) . '?v=' . $version;
    }

    private function RenderDashboard()
    {
        $events = json_decode($this->ReadAttributeString('Events'), true);
        if (!is_array($events)) {
            $events = [];
        }

        $displayDays = max(0, min(30, $this->ReadPropertyInteger('DisplayDaysBefore')));
        $blinkOnPickupDay = $this->ReadPropertyBoolean('BlinkOnPickupDay');
        $today = strtotime(date('Y-m-d 00:00:00'));
        $lastDay = $today + ($displayDays * 86400);

        // Ohne Datumsanzeige reicht je Tonnenart das nächste Abfuhrdatum.
        // Glas und LVP werden gemeinsam durch das gelbe Symbol dargestellt.
        $visibleTypes = [];
        foreach ($events as $event) {
            if (empty($event['date']) || empty($event['summary'])) {
                continue;
            }

            $dateString = substr($event['date'], 0, 4) . '-' . substr($event['date'], 4, 2) . '-' . substr($event['date'], 6, 2);
            $eventTime = strtotime($dateString . ' 00:00:00');
            if ($eventTime === false || $eventTime < $today || $eventTime > $lastDay) {
                continue;
            }

            $daysUntil = (int)floor(($eventTime - $today) / 86400);
            $type = (string)($event['type'] ?? 'sonstig');

            // Glas und LVP werden gemeinsam abgeholt: nur ein gelbes Symbol zeigen.
            if ($type === 'glas' || $type === 'lvp') {
                $type = 'lvp';
            }

            if (!isset($visibleTypes[$type]) || $daysUntil < $visibleTypes[$type]) {
                $visibleTypes[$type] = $daysUntil;
            }
        }

        $this->SetValue('AnzeigeAktiv', count($visibleTypes) > 0);

        // Die echten Bilddateien werden lokal aus dem Modulverzeichnis gelesen
        // und als Data-URI eingebettet. Dadurch benötigt IPSView keinen Zugriff
        // auf einen externen Bildserver.
        $blackImage = $this->GetBinImageUrl('tonne-schwarz.webp');
        $brownImage = $this->GetBinImageUrl('tonne-braun.webp');
        $greenImage = $this->GetBinImageUrl('tonne-gruen.webp');
        $yellowImage = $this->GetBinImageUrl('tonne-gelb.webp');

        $html = '<!doctype html><html lang="de"><head><meta charset="utf-8">';
        $html .= '<meta name="viewport" content="width=device-width, initial-scale=1">';
        $html .= '<style>
            *{box-sizing:border-box}
            html,body{width:100px;max-width:100px;margin:0;padding:0;overflow:hidden;background:transparent!important}
            body{background:transparent!important}
            .wrap{width:100px;max-width:100px;display:flex;flex-direction:column;align-items:center;gap:3px;padding:0;background:transparent}
            .binitem{width:100px;height:42px;display:flex;align-items:center;justify-content:center;padding:0;margin:0;background:transparent;border:0}
            .bin-image{display:block;width:auto;height:40px;max-width:40px;object-fit:contain;background:transparent}
            .blink{animation:binblink 1s steps(2,start) infinite}
            @keyframes binblink{to{opacity:.28}}
        </style></head><body><div class="wrap">';

        if (count($visibleTypes) > 0) {
            // Feste Reihenfolge; pro Tonnenart nur ein Bild anzeigen.
            $order = ['rest', 'bio', 'papier', 'lvp', 'schadstoff', 'sonstig'];

            foreach ($order as $type) {
                if (!array_key_exists($type, $visibleTypes)) {
                    continue;
                }

                $image = '';
                $imageClass = '';
                if ($type === 'rest' && $blackImage !== '') {
                    $image = $blackImage;
                } elseif ($type === 'bio' && $brownImage !== '') {
                    $image = $brownImage;
                } elseif ($type === 'papier' && $greenImage !== '') {
                    $image = $greenImage;
                } elseif ($type === 'lvp' && $yellowImage !== '') {
                    $image = $yellowImage;
                } else {
                    // Für weitere, nicht standardisierte Fraktionen vorerst
                    // kein Symbol anzeigen statt ein falsches Tonnenbild zu zeigen.
                    continue;
                }

                $blinkClass = ($blinkOnPickupDay && $visibleTypes[$type] === 0) ? ' blink' : '';
                $html .= '<div class="binitem"><img class="bin-image' . $imageClass . $blinkClass . '" src="' . $image . '" alt=""></div>';
            }
        }

        $html .= '</div></body></html>';
        $this->SetValue('HTML', $html);
    }

}
