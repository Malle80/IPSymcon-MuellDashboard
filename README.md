# IP-Symcon MuellDashboard

Autor: **Malle**

Das Modul lädt den individuellen AVL-Abfuhrkalender als iCalendar-Datei (ICS), zeigt die anstehenden Tonnen in einer HTMLBox an und stellt eine Boolean-Variable bereit, mit der IPSView die HTMLBox ein- oder ausblenden kann.

## Tonnen-Darstellung

- Jede Tonne ist maximal 22 px breit und bleibt in ihrem 25 × 40 px großen Bereich zentriert. Die HTML-Seite selbst ist rahmenlos.
- Der Hintergrund ist standardmäßig schwarz oder per Checkbox transparent und es werden keine Beschriftungen oder Datumsangaben eingeblendet.
- Die Bio-Tonne wird braun dargestellt, Papier grün, Restmüll schwarz und LVP/Glas gelb.
- Optional kann per Checkbox aktiviert werden, dass ein Symbol ausschließlich am Abholtag sanft pulsiert. Beim Ausblenden schrumpft es auf 78 % und beim Einblenden wächst es wieder auf die volle Größe. Ein Zyklus dauert 2,4 Sekunden. Die Räder bleiben auf derselben Höhe.

Die Tonnenbilder liegen lokal im Modulordner unter `MuellDashboard/media/`. PHP liest diese Dateien direkt vom Symcon-Server und bettet sie als Data-URI in die HTMLBox ein. Nach der Modulinstallation benötigt die Tonnenanzeige deshalb keine Internetverbindung und keinen externen Bildserver.

## Einrichtung

Im Modul Control die Bibliothek https://github.com/Malle80/IPSymcon-MuellDashboard hinzufügen oder aktualisieren. Die Instanz MüllDashboard öffnen.

Im [AVL-Kundenportal](https://kundenportal.avl-lb.de/WasteManagementLudwigsburg/WasteManagementServlet?InFrameMode=TRUE&SubmitAction=wasteDisposalServices) die eigene Adresse und Abfallarten auswählen und den persönlichen Kalenderlink (webcal oder HTTPS) in der Instanz speichern.

Die Vorlaufzeit beträgt 0 bis 30 Kalendertage. Das Abrufintervall beträgt 15 bis 1440 Minuten. Bei Tageswechsel wertet das Modul die gespeicherten Termine unabhängig vom Download neu aus. Bei fehlender Verbindung bleiben die letzten gültigen Termine gespeichert.

## IPSView

Die Variable HTML als HTMLBox mit 100 × 40 px einbinden. Mehrere Tonnen stehen nebeneinander und bleiben gleich groß. Glas und LVP teilen sich ein gelbes Symbol. Bei transparentem Hintergrund bestimmt die darunterliegende IPSView-Fläche die sichtbare Farbe. AnzeigeAktiv steuert die Sichtbarkeit. Der Bildtest über „Alle Tonnen 30 Sekunden anzeigen“ aktiviert die Box vorübergehend auch ohne Termine. Danach gilt wieder die normale Vorlaufzeit.

Anzeigeinfo meldet den nächsten erkannten Termin oder fehlende Bilddateien. Status und LetzteAktualisierung zeigen das Ergebnis des Kalenderabrufs und den letzten erfolgreichen Abruf an.
