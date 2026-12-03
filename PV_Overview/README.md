# Photovoltaik-Übersicht Kachel

![Bild+Variable Kachel](https://github.com/da8ter/images/blob/1c5fe63e9757e81e6d8c4c84a63e0b39fa00247c/pv_uebersicht.jpg)

Support: https://community.symcon.de/t/html-kachelsammlung-bewohnerstatus-waermepumpe-etc/


### Inhaltsverzeichnis

1. [Funktionsumfang](#1-funktionsumfang)
2. [Voraussetzungen](#2-voraussetzungen)
3. [Software-Installation](#3-software-installation)
4. [Einrichten der Instanzen in IP-Symcon](#4-einrichten-der-instanzen-in-ip-symcon)
5. [Begriffsdefinition](#5-begriffsdefinition)
6. [Kachelkonfiguration](#6-Kachelkonfiguration)

### 1. Funktionsumfang

* Die "Photovoltaik-Übersicht Kachel" dient der Visualisierung von PV-Produktion, Export, Import, Eigenverbrauch inkl. Batteriespeicher für den aktuellen Tag oder, mit den Zeitraum-Buttons, für Woche, Monat, Jahr oder einen eigenen Zeitraum (Variablen „Zeitraum Start“ und „Zeitraum Ende“ der Instanz).
* #### Wichtig: Alle Variablen benötigen ein aktives Logging mit dem Aggregationstyp „Zähler“ und müssen Werte als kWh bereitstellen. Die Kachel summiert die Tageswerte des gewählten Zeitraums aus dem Archiv! Unterschiedliche Einheiten wie kWh und Wh führen zu fehlerhaften Anzeigen.
* Die Kachel rechnet neu, sobald sich eine der Variablen ändert; melden mehrere kurz nacheinander, einmal nach einer Sekunde Ruhe. Sie schickt nur geänderte Werte.
* Wie bei all meinen Kacheln kann das Aussehen weitestgehend frei konfiguriert werden. Möglich sind eigene Hintergrundbilder (inkl. einstellbarer Transparenz), Hintergrundfarben und Schriftgrößen.

### 2. Voraussetzungen

- Symcon ab Version 8.1

### 3. Software-Installation

* Über den Module Store
* Über das Module Control folgende URL hinzufügen
https://github.com/da8ter/TileVisu-Photovoltaik-Uebersicht.git


### 4. Einrichten der Instanzen in IP-Symcon

 Unter 'Instanz hinzufügen' kann die Photovoltaik-Übersicht Kachel mithilfe des Schnellfilters gefunden werden. (Suchbegriff: Photovoltaik, Übersicht, TileVisu oder Kachel)  
	- Weitere Informationen zum Hinzufügen von Instanzen in der [Dokumentation der Instanzen](https://www.symcon.de/service/dokumentation/konzepte/instanzen/#Instanz_hinzufügen)

### 5. Begriffsdefinition

* Produktion: Der von der PV-Analge produzierte Strom.
* Eigenverbrauch: Der prozentuale Anteil der PV Produktion welcher direkt im Haus selbst verbraucht wurde.
* Import/Strombezug: Der Strom welcher aus dem Netz zugekauft werden musst. 
* Verbrauch: Der komplett im Haus verbrauchte Strom. Egal ob aus dem Netz oder der PV-Anlage.
* Eigenproduktion: Der prozentuale Anteil vom Verbrauch der durch den PV Strom abgedeckt wurde.
* Export/Einspeisung: Der Strom welcher von der PV-Anlage erzeugt und in das Stromnetz eingespeist wurde.


### 6. Kachelkonfiguration

Grundsätzlicher Hinweis:
Standardmäßig sind alle Objekte in der Kachelansicht ausgeblendet. Sie werden nur angezeigt, wenn du sie entsprechend konfigurierst.


__Kacheldesign__
Name     | Beschreibung
-------- | ------------------
Standard-Hintergrundbild|Ein-/Ausschalten des Standard-Hintergrundbildes. Neue Instanzen starten ohne Bild und ohne Hintergrundfarbe; bestehende behalten ihre Einstellung.
Hintergrundbild|Auswahl eines eigenen Medienobjekts als Hintergrund.
Transparenz Bild|Einstellung der Transparenz des Hintergrundbildes, um es abzudunkeln oder farblich anzupassen. 
Kachelhintergrundfarbe|Farbe des Kachelhintergrunds (wird nur bei eingestellter Bildtransparenz sichtbar)
Eckenradius|Der Eckenradius der Balken und Buttons in Pixel

__Balkendesign__
Name     | Beschreibung
-------- | ------------------
Schriftfarbe Balken|Schriftfarbe aller Texte in den Balken.
Schriftfarbe Zusatzinfos|Schriftfarbe aller Texte außerhalb Balken.
Farbe Export/Einspeisung|Balkenfarbe für den Export/Eispeisung. 
Farbe Import|Balkenfarbe für den Import/Strombezug. 
Farbe 1 Balken Eigenverbrauch|Farbe eins vom Balken-Farbverlauf für die Eingenverbrauchsanzeige.
Farbe 2 Balken Eigenverbrauch|Farbe zwei vom Balken-Farbverlauf für die Eingenverbrauchsanzeige.
Farbe 1 Balken Eigenproduktion|Farbe eins vom Balken-Farbverlauf für die Eigenproduktion.
Farbe 2 Balken Eigenproduktion|Farbe zwei vom Balken-Farbverlauf für die Eigenproduktion.
Button aktiv|Farbe des Buttons für den gewählten Zeitraum.
Button inaktiv|Farbe der übrigen Zeitraum-Buttons.
Schriftgrößen|Schriftgröße der Balken und der Zusatzinfos (in em).
Button für Zeitraum einblenden|Blendet die Buttons Tag, Woche, Monat, Jahr und individuell unter den Balken ein.

__Variable__
Name     | Beschreibung
-------- | ------------------
Verbrauch berechnen|Berechnet den Verbrauch aus PV-Produktion, Export, Speicher und Strombezug (Import). Die Auswahl „Verbrauch“ ist dann ausgeblendet.
Produktion/Erzeugung|Zählervariable für die PV-Produktion in kWh.
Label Produktion/Erzeugung|Text der in der Kachel angezeigt werden soll.
Enladung Speicher|Zählervariable für die aus einem Batteriespeicher entladenen kWh.
Beladung Speicher|Zählervariable für die in einen Batteriespeicher geladenen kWh.
Label Verbruch|Text der in der Kachel angezeigt werden soll.
Import/Bezug|Zählervariable für den Strombezug (import) in kWh.
Label Import/Bezug|Text der in der Kachel angezeigt werden soll.
Export/Einspeisung|Zählervariable für die Einspeisung (export) in kWh.
Label Export/Einspeisung|Text der in der Kachel angezeigt werden soll.
Label Eigenproduktion|Text der in der Kachel angezeigt werden soll.
Label Eigenverbrauch|Text der in der Kachel angezeigt werden soll
