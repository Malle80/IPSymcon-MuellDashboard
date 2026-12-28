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
        $this->RegisterPropertyInteger('BlinkDaysBefore', 1);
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

        if (trim($this->ReadPropertyString('CalendarURL')) === '') {
            $this->SetValue('Status', 'Bitte AVL-Kalender-URL in der Konfiguration eintragen.');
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
            $message = 'AVL-Kalender konnte nicht geladen werden.';
            $this->WriteAttributeString('LastError', $message);
            $this->SetValue('Status', $message . ' Vorhandene Termine bleiben gespeichert.');
            $this->RenderDashboard();
            return;
        }

        $events = $this->ParseCalendar($ics);
        if (count($events) === 0) {
            $message = 'Kalender wurde geladen, enthält aber keine erkennbaren Termine.';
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
    private function RenderDashboard()
    {
        $events = json_decode($this->ReadAttributeString('Events'), true);
        if (!is_array($events)) {
            $events = [];
        }

        $displayDays = max(0, min(30, $this->ReadPropertyInteger('DisplayDaysBefore')));
        $blinkDays = max(0, min($displayDays, $this->ReadPropertyInteger('BlinkDaysBefore')));
        $today = strtotime(date('Y-m-d 00:00:00'));
        $lastDay = $today + ($displayDays * 86400);

        // Termine nach Abholtag gruppieren. Glas und LVP werden gemeinsam
        // dargestellt, weil beide Tonnen am selben Abholtermin geleert werden.
        $grouped = [];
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

            if (!isset($grouped[$dateString])) {
                $grouped[$dateString] = [
                    'timestamp' => $eventTime,
                    'daysUntil' => $daysUntil,
                    'types' => []
                ];
            }

            if ($type === 'glas' || $type === 'lvp') {
                $grouped[$dateString]['types']['glas'] = true;
                $grouped[$dateString]['types']['lvp'] = true;
            } else {
                $grouped[$dateString]['types'][$type] = true;
            }
        }

        $this->SetValue('AnzeigeAktiv', count($grouped) > 0);

        $location = htmlspecialchars($this->ReadPropertyString('LocationLabel'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $html = '<!doctype html><html lang="de"><head><meta charset="utf-8">';
        $html .= '<meta name="viewport" content="width=device-width, initial-scale=1">';
        $html .= '<style>
            *{box-sizing:border-box}
            html,body{margin:0;padding:0;background:transparent;color:#f5f5f5;font-family:Arial,sans-serif}
            .wrap{display:flex;flex-direction:column;gap:8px;padding:4px}
            .place{font-size:12px;opacity:.65;padding:0 3px 2px}
            .day{display:flex;align-items:center;gap:12px;padding:10px 12px;border-radius:12px;background:rgba(35,35,35,.92);border:1px solid rgba(255,255,255,.09)}
            .dayinfo{min-width:88px;display:flex;flex-direction:column;gap:3px}
            .date{font-size:13px;font-weight:700}
            .remaining{font-size:11px;opacity:.65}
            .bins{display:flex;align-items:center;gap:12px;flex-wrap:wrap}
            .binitem{display:flex;align-items:center;flex-direction:column;gap:4px;min-width:48px}
            .bin{position:relative;width:28px;height:39px;border-radius:4px 4px 6px 6px;background:var(--bin);box-shadow:inset -5px 0 0 rgba(0,0,0,.17)}
            .bin:before{content:"";position:absolute;left:-3px;top:-5px;width:34px;height:5px;border-radius:3px;background:var(--lid)}
            .bin:after{content:"";position:absolute;left:8px;top:8px;width:3px;height:22px;border-radius:2px;background:rgba(255,255,255,.4);box-shadow:8px 0 0 rgba(255,255,255,.28)}
            .label{font-size:10px;opacity:.86;white-space:nowrap}
            .bio{--bin:#238b45;--lid:#43b765}
            .papier{--bin:#238b45;--lid:#43b765}
            .rest{--bin:#17191c;--lid:#35383d}
            .glas{--bin:#2876bf;--lid:#4897d8}
            .lvp{--bin:#efc928;--lid:#ffe35a}
            .schadstoff{--bin:#8b4da9;--lid:#aa70c1}
            .sonstig{--bin:#72777d;--lid:#969ba0}
            .blink{animation:binblink 1s steps(2,start) infinite}
            @keyframes binblink{to{opacity:.28}}
            .empty{padding:12px 14px;border-radius:10px;background:rgba(35,35,35,.82);font-size:13px;opacity:.75}
            @media(max-width:360px){.day{gap:7px;padding:9px}.dayinfo{min-width:76px}.bins{gap:8px}}
        </style></head><body><div class="wrap">';

        if ($location !== '') {
            $html .= '<div class="place">' . $location . '</div>';
        }

        if (count($grouped) === 0) {
            $html .= '<div class="empty">In den nächsten ' . $displayDays . ' Tagen muss keine Tonne bereitgestellt werden.</div>';
        } else {
            $weekdayNames = ['Sonntag', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag'];
            $typeLabels = [
                'bio' => 'Bio',
                'rest' => 'Restmüll',
                'papier' => 'Papier',
                'glas' => 'Glas',
                'lvp' => 'LVP',
                'schadstoff' => 'Schadstoff',
                'sonstig' => 'Sonstiges'
            ];

            ksort($grouped);
            foreach ($grouped as $date => $dayData) {
                $dateTime = $dayData['timestamp'];
                $weekday = $weekdayNames[(int)date('w', $dateTime)];
                $dateLabel = $weekday . ', ' . date('d.m.', $dateTime);

                if ($dayData['daysUntil'] === 0) {
                    $remaining = 'Heute';
                } elseif ($dayData['daysUntil'] === 1) {
                    $remaining = 'Morgen';
                } else {
                    $remaining = 'in ' . $dayData['daysUntil'] . ' Tagen';
                }

                $html .= '<div class="day"><div class="dayinfo"><div class="date">' . $dateLabel . '</div><div class="remaining">' . $remaining . '</div></div><div class="bins">';

                $types = array_keys($dayData['types']);
                sort($types);
                foreach ($types as $type) {
                    $label = $typeLabels[$type] ?? 'Sonstiges';
                    $blinkClass = $dayData['daysUntil'] <= $blinkDays ? ' blink' : '';
                    $html .= '<div class="binitem"><div class="bin ' . htmlspecialchars($type, ENT_QUOTES, 'UTF-8') . $blinkClass . '"></div><div class="label">' . $label . '</div></div>';
                }

                $html .= '</div></div>';
            }
        }

        $html .= '</div></body></html>';
        $this->SetValue('HTML', $html);
    }
}}
