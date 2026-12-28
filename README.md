# IP-Symcon MuellDashboard

Autor: **Malle**

Das Modul lädt den individuellen AVL-Abfuhrkalender als iCalendar-Datei (ICS), zeigt die anstehenden Tonnen in einer HTMLBox an und stellt eine Boolean-Variable bereit, mit der IPSView die HTMLBox ein- oder ausblenden kann.

## Tonnen-Darstellung

- Tonnenbilder werden mit einer Höhe von 40 px angezeigt.
- Der Hintergrund ist transparent und es werden keine Beschriftungen oder Datumsangaben eingeblendet.
- Die Bio-Tonne wird braun dargestellt, Papier grün, Restmüll schwarz und LVP/Glas gelb.
- Optional kann per Checkbox aktiviert werden, dass ein Symbol ausschließlich am eigentlichen Abholtag blinkt.

Die Tonnenbilder liegen lokal im Modulordner unter `MuellDashboard/media/`. PHP liest diese Dateien direkt vom Symcon-Server und bettet sie als Data-URI in die HTMLBox ein. Nach der Modulinstallation benötigt die Tonnenanzeige deshalb keine Internetverbindung und keinen externen Bildserver.

Die Symbole verwenden die gewünschte Farbzuordnung:
- Restmüll: schwarze Tonne
- Bio: grüne Tonne
- Glas: blaue Tonne
- LVP / Gelbe Tonne: gelbe Tonne
- Papier: grüne Tonne

Glas und LVP werden als gemeinsamer Abholtermin zusammengefasst. Sobald im Kalender Glas oder LVP an einem Datum eingetragen ist, zeigt das Dashboard beide Symbole (blau und gelb) in einer gemeinsamen Zeile an.

## Funktionen

- AVL-Kalender über eine individuelle ICS-/webcal-URL abrufen
- Restmüll, Bio, Papier, Glas, LVP und Schadstofftermine erkennen
- Einstellen, wie viele Tage vor dem Abfuhrtermin das Tonsymbol angezeigt wird
- Einstellen, ab wie vielen Tagen vorher das Symbol blinkt
- Termine desselben Tages in einer Zeile zusammenfassen
- HTMLBox-Variable `HTML`
- Boolean-Variable `AnzeigeAktiv`: true sobald mindestens ein Tonnensymbol sichtbar ist
- Automatische Kalenderaktualisierung in konfigurierbarem Intervall
- Bei Internet- oder AVL-Ausfall bleiben die zuletzt erfolgreich geladenen Termine dauerhaft im IP-Symcon-Attributcache gespeichert und werden weiter angezeigt
- Eine leere oder fehlerhafte Kalenderantwort überschreibt den letzten gültigen Kalenderstand nicht
- Die Anzeige benötigt nach der Modulinstallation keine Internetverbindung; nur die Aktualisierung der Termine benötigt Internet

## Standort und individueller Kalenderlink

Voreingestellte Anzeige: **Gronau, Schwabstraße 9**.

Die AVL stellt die individuellen Abfuhrtermine über ihr Kundenportal bereit. Die 2027-Termine sind dort abrufbar. Ein individueller Kalenderlink wird über die Adressauswahl erzeugt.

1. AVL-Kundenportal öffnen: https://kundenportal.avl-lb.de/WasteManagementLudwigsburg/WasteManagementServlet?InFrameMode=TRUE&SubmitAction=wasteDisposalServices
2. Ort **Oberstenfeld** wählen.
3. Straße **Schwabstraße** und Hausnummer **9** auswählen.
4. Jahresübersicht **2027** wählen.
5. Die benötigten Fraktionen markieren: Biomüll, Restmüll, Papier, Gelbe Tonne und Glas.
6. Den Kalender-/Abo-Link über „URL anzeigen“ bzw. Kalender abonnieren kopieren und in der IP-Symcon-Konfiguration bei **AVL-Kalender-URL** einfügen.

Das Modul wandelt einen `webcal://`-Link automatisch in HTTPS um und ruft den Kalender regelmäßig ab. Wenn die AVL für Folgejahre einen neuen Abo-Link bereitstellt, kann dieser im Konfigurator ersetzt werden.

## Konfiguration

- **AVL-Kalender-URL:** individueller ICS-/webcal-Link der AVL
- **Standortanzeige:** Text oberhalb der Tonnen
- **Tonnensymbol anzeigen (Tage vorher):** z. B. 2
- **Tonnensymbol am Abholtag blinken lassen:** Checkbox; blinkt nur am Abfuhrtag, nicht an den Vortagen.
- **Kalender aktualisieren (Minuten):** z. B. 360

Beispiel mit den Standardwerten: Das Symbol erscheint zwei Tage vor der Leerung. Ab dem Vortag und am Abfuhrtag blinkt es.

## Variablen

- `HTML` – HTMLBox mit den anstehenden Tonnen
- `AnzeigeAktiv` – Boolean, true sobald mindestens ein Tonnensymbol in der HTMLBox dargestellt wird
- `LetzteAktualisierung` – Zeitpunkt des letzten erfolgreichen Kalenderabrufs
- `Status` – Status oder Fehlermeldung des letzten Abrufs

In IPSView kann die HTMLBox anhand von `AnzeigeAktiv` ein- oder ausgeblendet werden.

## Installation

Repository-URL für IP-Symcon Module Control:

`https://github.com/Malle80/IPSymcon-MuellDashboard`

Danach eine Instanz **MuellDashboard** anlegen und die AVL-Kalender-URL eintragen.

## Offline-Verhalten und lokale Daten

- Erfolgreich geladene ICS-Termine werden dauerhaft in einem IP-Symcon-Attribut gespeichert. Sie überstehen damit auch einen Neustart von IP-Symcon.
- Wenn Internet oder AVL vorübergehend nicht erreichbar sind, wird der letzte erfolgreiche Kalenderstand weiterverwendet. Er wird erst ersetzt, wenn ein neuer Kalender erfolgreich geladen und geparst wurde.
- Termine werden anhand des eingestellten Anzeigezeitraums gefiltert. Alte Cache-Einträge werden nicht wegen eines Abruffehlers gelöscht.
- Tonnenbilder sind lokale Dateien im Modulverzeichnis und werden in die HTMLBox eingebettet.

## Hinweise

- Das Modul benötigt ausgehenden HTTPS-Zugriff vom IP-Symcon-Server auf das AVL-Kundenportal.
- Die AVL kann Abfuhrtermine korrigieren. Das Modul übernimmt Änderungen beim nächsten erfolgreichen Abruf.
- Die konkrete individuelle Kalender-URL muss aus dem AVL-Portal für die ausgewählte Adresse übernommen werden; sie lässt sich nicht zuverlässig allein aus einer Straßenadresse ableiten.
- Die Tonnenfarben folgen der gewünschten IPSView-Darstellung.
