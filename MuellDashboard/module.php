<?php

declare(strict_types=1);

/**
 * MuellDashboard für IP-Symcon
 *
 * Holt die individuellen Abfuhrtermine der AVL aus einem iCalendar-Feed (ICS)
 * und zeigt anstehende Tonnen in zwei HTMLBoxen an.
 *
 * Autor: Malle
 */
class MuellDashboard extends IPSModule
{
    public function Create()
    {
        parent::Create();
        $this->RegisterPropertyBoolean('TransparentBackground', false);
        $this->RegisterTimer('DisplayTimer', 0, 'IPS_RequestAction($_IPS["TARGET"], "Display", true);');

        $this->RegisterPropertyString('CalendarURL', '');
        $this->RegisterPropertyString('LocationLabel', '');
        $this->RegisterPropertyInteger('DisplayDaysBefore', 2);
        // Beim ersten Registrieren den bisherigen Vorlauf übernehmen.
        $this->RegisterPropertyInteger('DisplayDaysBeforeLarge', $this->ReadPropertyInteger('DisplayDaysBefore'));
        $this->RegisterPropertyBoolean('BlinkOnPickupDay', true);
        $this->RegisterPropertyInteger('RefreshMinutes', 360);

        $this->RegisterAttributeString('Events', '[]');
        $this->RegisterAttributeString('LastFetch', '');
        $this->RegisterAttributeString('LastError', '');

        $this->RegisterVariableString('HTML', 'MüllDashboard', '~HTMLBox', 10);
        $this->RegisterVariableString('HTMLGross', 'MüllDashboard groß', '~HTMLBox', 11);
        $this->RegisterVariableBoolean('AnzeigeAktiv', 'Tonnensymbol sichtbar', '~Switch', 20);
        $this->RegisterVariableBoolean('AnzeigeAktivGross', 'Tonnensymbol sichtbar (groß)', '~Switch', 21);
        $this->RegisterVariableString('LetzteAktualisierung', 'Letzte Aktualisierung', '', 30);
        $this->RegisterVariableString('AnzeigeInfo', 'Anzeigeinfo', '', 50);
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

        $this->RenderDashboard();
        if (trim($this->ReadPropertyString('CalendarURL')) !== '') {
            $this->Refresh();
        } else {
            $this->SetValue('Status', 'Keine Kalender-URL. Anzeige aus gespeichertem Kalender.');
        }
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

        if ($Ident === 'Display' || $Ident === 'Preview') {
            $this->RenderDashboard($Ident === 'Preview');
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
        if (stripos($ics, 'END:VCALENDAR') === false || !$this->HasUsableEvents($events)) {
            // Eine leere oder ungewohnt formatierte Antwort darf den Cache nicht löschen.
            $message = 'Kalenderantwort enthält keine erkennbaren Termine. Letzter gespeicherter Stand bleibt erhalten.';
            $this->WriteAttributeString('LastError', $message);
            $this->SetValue('Status', $message);
            $this->RenderDashboard();
            return;
        }

        $this->WriteAttributeString('Events', json_encode($events, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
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
        $text = strtolower(str_replace('Ü', 'ü', $summary));

        // Restmüll: schwarze Tonne
        if (strpos($text, 'rest') !== false || strpos($text, 'hausmüll') !== false || strpos($text, 'hausmuell') !== false || strpos($text, 'restabfall') !== false) {
            return 'rest';
        }

        // Bio braun, Papier grün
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
    private const BINS = ['rest' => 'schwarz', 'bio' => 'braun', 'papier' => 'gruen', 'lvp' => 'gelb'];

    private function HasUsableEvents(array $events): bool
    {
        foreach ($events as $event) {
            if ($event['date'] >= date('Ymd') && ($event['type'] === 'glas' || isset(self::BINS[$event['type']]))) {
                return true;
            }
        }
        return false;
    }

    private function RenderDashboard(bool $preview = false)
    {
        // Nach der Vorschau bzw. zum Tageswechsel unabhängig vom Download neu zeichnen.
        $this->SetTimerInterval('DisplayTimer', $preview ? 30000 : max(1, strtotime('tomorrow') - time()) * 1000);
        $events = json_decode($this->ReadAttributeString('Events'), true);
        $days = max(0, min(30, $this->ReadPropertyInteger('DisplayDaysBefore')));
        $largeDays = max(0, min(30, $this->ReadPropertyInteger('DisplayDaysBeforeLarge')));
        $today = date('Ymd');
        $until = date('Ymd', strtotime('+' . $days . ' days'));
        $largeUntil = date('Ymd', strtotime('+' . $largeDays . ' days'));
        $visible = [];
        $next = null;
        foreach (is_array($events) ? $events : [] as $event) {
            $date = $event['date'] ?? '';
            $type = $this->ClassifyWasteType($event['summary'] ?? '');
            if ($type === 'glas') {
                $type = 'lvp';
            }
            if ($date < $today || !isset(self::BINS[$type])) {
                continue;
            }
            $next = min($next ?? $date, $date);
            if ($date <= max($until, $largeUntil)) {
                $visible[$type] = min($visible[$type] ?? $date, $date);
            }
        }

        $icons = '';
        $largeIcons = '';
        $missing = [];
        foreach (self::BINS as $type => $color) {
            if (!$preview && !isset($visible[$type])) {
                continue;
            }
            $file = 'tonne-' . $color . '.webp';
            $bytes = @file_get_contents(__DIR__ . '/media/' . $file);
            if (!$bytes || substr($bytes, 0, 4) !== 'RIFF' || substr($bytes, 8, 4) !== 'WEBP') {
                $missing[] = $file;
                continue;
            }
            $pulse = !$preview && $visible[$type] === $today && $this->ReadPropertyBoolean('BlinkOnPickupDay');
            $icon = '<img class="' . ($pulse ? 'pulse' : '') . '" data-bin="' . $type . '" alt="" src="data:image/webp;base64,' . base64_encode($bytes) . '">';
            if ($preview || $visible[$type] <= $until) {
                $icons .= $icon;
            }
            if ($preview || $visible[$type] <= $largeUntil) {
                $largeIcons .= $icon;
            }
        }
        $background = $this->ReadPropertyBoolean('TransparentBackground') ? 'transparent' : '#000';
        $this->SetValue('HTML', $this->BuildBox($icons, $background, 10, 100, 0));
        $large = '<div class="bins">' . $largeIcons . '</div>';
        if ($next !== null) {
            $timestamp = strtotime($next);
            $weekday = ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'][date('w', $timestamp)];
            $large .= '<div class="pickup">Nächste Abholung<strong>' . $weekday . ', ' . date('d.m.Y', $timestamp) . '</strong></div>';
        }
        $this->SetValue('HTMLGross', $this->BuildBox($large, $background, 20, 600, 32));
        $this->SetValue('AnzeigeAktiv', $icons !== '');
        $this->SetValue('AnzeigeAktivGross', $largeIcons !== '');
        $info = $preview ? 'Bildtest für 30 Sekunden' : ($next ? 'Nächste Abholung am ' . date('d.m.Y', strtotime($next)) : 'Keine kommenden Tonnen im Speicher');
        $this->SetValue('AnzeigeInfo', $missing ? 'Bild fehlt oder defekt: ' . implode(', ', $missing) : $info);
    }

    private function BuildBox(string $content, string $background, int $unit, int $width, int $gap): string
    {
        return '<!doctype html><html><head><meta name="viewport" content="width=device-width, initial-scale=1"><style>
            html{font-size:' . $unit . 'px}
            html,body,img{border:0!important;outline:none!important;box-shadow:none!important;border-radius:0!important}
            html,body{margin:0;padding:0;overflow:hidden;background:' . $background . '!important}
            body{display:flex;width:' . $width . 'px;max-width:100%;column-gap:' . $gap . 'px;height:4rem;justify-content:center;align-items:center}
            .bins{display:flex;align-items:center;justify-content:center;column-gap:inherit;flex:none}
            .bins:empty{display:none}
            .pickup{order:-1;flex:none;text-align:center;color:white;font:18px/1.3 Arial,sans-serif;white-space:nowrap;text-shadow:0 1px 3px #000}
            .pickup strong{display:block;font-size:30px}
            img{display:block;flex:0 0 2.5rem;width:2.5rem;min-width:2.5rem;background:transparent!important;height:3rem;object-fit:fill;transform:scaleX(.88);transform-origin:50% calc(100% - 0.1rem)}
            /* Das gelbe WebP hat oben mehr transparenten Rand (8 von 47 px). */
            img[data-bin="lvp"]{height:3.5rem;position:relative;top:-0.25rem}
            .pulse{animation:binpulse 2.4s ease-in-out infinite}
            @keyframes binpulse{
                0%,100%{transform:scaleX(.88) scale(1)}
                50%{transform:scaleX(.88) scale(.78)}
            }
        </style></head><body>' . $content . '</body></html>';
    }
}
