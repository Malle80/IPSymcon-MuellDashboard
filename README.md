# IP-Symcon MuellDashboard

Autor: **Malle**

Das Modul lädt den individuellen AVL-Abfuhrkalender als iCalendar-Datei (ICS), zeigt die anstehenden Tonnen in einer HTMLBox an und stellt eine Boolean-Variable bereit, mit der IPSView die HTMLBox ein- oder ausblenden kann.

## Funktionen

- AVL-Kalender über eine individuelle ICS-/webcal-URL abrufen
- Bio-, Restmüll-, Papier-, Gelbe Tonne, Glas und Schadstofftermine erkennen
- Einstellen, wie viele Tage vor dem Abfuhrtermin das Tonsymbol angezeigt wird
- Einstellen, ab wie vielen Tagen vorher das Symbol blinkt
- HTMLBox-Variable `HTML`
- Boolean-Variable `AnzeigeAktiv`: true, sobald mindestens ein Tonnensymbol sichtbar ist
- Automatische Kalenderaktualisierung in konfigurierbarem Intervall
- Bei vorübergehendem Abruffehler bleiben die zuletzt geladenen Termine gespeichert

## Standort

Voreingestellte Anzeige: **Gronau, Schwabstraße 9**.

Die AVL stellt individuelle Abfuhrkalender über das Kundenportal bereit. Ein individueller Kalender lässt sich als PDF oder Kalenderdatei herunterladen. Das Modul benötigt den zugehörigen individuellen webcal-/ICS-Link.

## Einmalige Einrichtung des Kalenderlinks

1. AVL-Kundenportal öffnen: https://kundenportal.avl-lb.de/WasteManagementLudwigsburg/WasteManagementServlet?InFrameMode=TRUE&SubmitAction=wasteDisposalServices
2. Bei Ort **Oberstenfeld** auswählen.
3. Straße **Schwabstraße**, Hausnummer **9** auswählen.
4. Jahresübersicht **2027** auswählen und die gewünschten Abfallarten markieren.
5. Die Kalender-/Abo-URL anzeigen lassen und den vollständigen `webcal://`- oder `https://`-Link kopieren.
6. In der IP-Symcon-Instanz unter **AVL-Kalender-URL** einfügen.

Der Link wird im Modul gespeichert und danach automatisch regelmäßig abgerufen. Wenn die AVL für das Folgejahr einen neuen Abo-Link ausgibt, kann er hier ersetzt werden.

## Konfiguration

- **AVL-Kalender-URL:** individueller ICS-/webcal-Link der AVL
- **Standortanzeige:** Text oberhalb der Tonnen
- **Tonnensymbol anzeigen (Tage vorher):** z. B. 2
- **Blinken ab (Tage vorher):** z. B. 1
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

## Hinweise

- Das Modul benötigt ausgehenden HTTPS-Zugriff vom IP-Symcon-Server auf das AVL-Kundenportal.
- Die AVL kann Abfuhrtermine korrigieren. Das Modul übernimmt Änderungen beim nächsten erfolgreichen Abruf.
- Ein Test mit der konkreten AVL-Abonnement-URL für Schwabstraße 9 ist vor Ort erforderlich; der Link wird nicht aus der Anschrift abgeleitet.
