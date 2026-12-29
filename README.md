# IP-Symcon MuellDashboard

Autor: **Malle**

Das Modul lädt den individuellen AVL-Abfuhrkalender als iCalendar-Datei (ICS), zeigt die anstehenden Tonnen in zwei HTMLBoxen an und stellt für jede Box eine eigene Boolean-Variable zur Steuerung der Sichtbarkeit bereit.

## Tonnen-Darstellung

- Jede Tonne ist in der kleinen Ansicht maximal 22 px und in der großen maximal 44 px breit. Die HTML-Seite selbst ist rahmenlos.
- Der Hintergrund ist standardmäßig schwarz oder per Checkbox transparent. Die kleine Ansicht zeigt nur Tonnen. Die große zeigt links den nächsten Abholtermin mit Wochentag und Datum, auch außerhalb der Vorlaufzeit, sofern die Box sichtbar bleibt. Ohne kommenden Termin bleibt das Datum leer.
- Die Bio-Tonne wird braun dargestellt, Papier grün, Restmüll schwarz und LVP/Glas gelb.
- Optional kann per Checkbox aktiviert werden, dass ein Symbol ausschließlich am Abholtag sanft pulsiert. Es bleibt durchgehend sichtbar und wechselt zwischen 78 % und 100 % seiner Größe. Ein Zyklus dauert 2,4 Sekunden. Die Räder bleiben auf derselben Höhe.

Die Tonnenbilder liegen lokal im Modulordner unter `MuellDashboard/media/`. PHP liest diese Dateien direkt vom Symcon-Server und bettet sie als Data-URI in die HTMLBox ein. Nach der Modulinstallation benötigt die Tonnenanzeige deshalb keine Internetverbindung und keinen externen Bildserver.

## Einrichtung

Im Modul Control die Bibliothek https://github.com/Malle80/IPSymcon-MuellDashboard hinzufügen oder aktualisieren. Die Instanz MüllDashboard öffnen.

Im [AVL-Kundenportal](https://kundenportal.avl-lb.de/WasteManagementLudwigsburg/WasteManagementServlet?InFrameMode=TRUE&SubmitAction=wasteDisposalServices) die eigene Adresse und Abfallarten auswählen und den persönlichen Kalenderlink (webcal oder HTTPS) in der Instanz speichern.

Die Vorlaufzeit lässt sich pro Box von 0 bis 30 Kalendertagen einstellen. 0 zeigt nur heutige Abholungen. Die große Box übernimmt beim ersten Einrichten den bisherigen Vorlauf. Das Abrufintervall beträgt 15 bis 1440 Minuten. Bei Tageswechsel wertet das Modul die gespeicherten Termine unabhängig vom Download neu aus. Bei fehlender Verbindung bleiben die letzten gültigen Termine gespeichert.

## IPSView

In IPSView `HTML` mit 100 × 40 px oder `HTMLGross` (MüllDashboard groß) mit 600 × 80 px als HTMLBox einbinden. Für die kleine Box `AnzeigeAktiv` und für die große Box `AnzeigeAktivGross` mit der Sichtbarkeit in IPSView verknüpfen. Jede Variable wird nur aktiv, wenn ihre Box mindestens ein Tonnensymbol enthält. Das Datum allein aktiviert die große Box nicht. In der großen Ansicht liegen zwischen den Tonnenfeldern 32 px Abstand. Der Datumsblock links und die Tonnen rechts stehen gemeinsam mittig. Überschrift und Datum sind zentriert. Glas und LVP teilen sich ein gelbes Symbol. Bei transparentem Hintergrund bestimmt die darunterliegende IPSView-Fläche die sichtbare Farbe. Der Bildtest über „Alle Tonnen 30 Sekunden anzeigen“ aktiviert beide Boxen vorübergehend auch ohne Termine. Danach gilt wieder die normale Vorlaufzeit.

Anzeigeinfo meldet den nächsten erkannten Termin oder fehlende Bilddateien. Status und LetzteAktualisierung zeigen das Ergebnis des Kalenderabrufs und den letzten erfolgreichen Abruf an.
