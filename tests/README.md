# Regressionstests

Ohne Zugriff auf einen Symcon-Server aus dem Repository-Verzeichnis ausführen:

```sh
find . -name '*.php' -not -path './.git/*' -exec php -l {} \;
php tests/module_test.php
git diff --check
```

`tests/bootstrap.php` ist eine isolierte SDK-Attrappe: `IPSModuleStrict` mit typisierten Signaturen, ein Archiv mit Tageszuwächsen je Variable und der Prüfling `ProbeTile`, der den Hook wie Symcons HookInstance aufruft. Warnungen und Hinweise brechen den Lauf ab.

`tests/module_test.php` prüft:

- **Module Strict:** `strict_types`, `IPSModuleStrict`, alle Methoden voll typisiert, kein Variablenprofil, Datum/Uhrzeit-Darstellung für „Zeitraum Start/Ende“.
- **Eigenschaften wie bisher:** dieselben 31 Eigenschaften mit Namen, Typen und Standardwerten wie im Stand `339b5fb` (1.0.5, aus der Git-Historie gelesen). Einzige Abweichung: `BG_Off` ist für neue Instanzen aus; `Kachelhintergrundfarbe` bleibt -1 (durchsichtig).
- **Kernelstart, Referenzen, Abos:** vor `KR_READY` nichts, danach volles Update; keine Referenzen und Abos auf ID 0 oder auf die Zeitraum-Nummer.
- **Rechnung:** Summen der Tagesaggregate je Zeitraum (Tag, Jahr, individuell), berechneter Verbrauch, Prozentwerte, ohne Archiv-Instanz und ohne Variablen nur Nullen.
- **Payload:** Schlüssel und Reihenfolge des Voll-Updates, Transparenz-Marker `#FFFFFFFFFFFFFFFF`, übersetzte Zeitraum-Buttons, Maskierung des Start-Skripts, ungültiges UTF-8.
- **Sparsame Updates:** `VM_UPDATE` startet nur den Timer (eine Sekunde); der Timer schickt eine Nachricht mit Werten und Zeitraum, ohne Bilder, und nur bei Änderung; nach dem Erstaufbau wieder.
- **RequestAction:** Zeitraum 1–5 aus der Kachel, Start/Ende als Zeitstempel; alles andere wird abgewiesen. Ein Klick schickt kein Hintergrundbild.
- **Bild-Hook** `/hook/pvoverviewimages/<ID>?k=image1&v=<Version>&t=<Token>`: Adresse statt Base64, Auslieferung, 403 ohne Token, 404 für unbekannte Schlüssel oder ohne Hintergrund, neue Adresse bei neuem Bild; ohne registrierten Hook die Data-URI wie bisher.
- **Formular:** „Verbrauch“ schon beim Öffnen ausgeblendet, wenn er berechnet wird.
- **Kachel-HTML:** kein `icons.js`, Balkenfarben aus den Eigenschaften, Klasse für „Button inaktiv“, Beschriftungen, Zeitraum-Buttons und Speicheranteil lassen sich wieder ausblenden.

Vor einer Veröffentlichung in einer Symcon-Testinstanz prüfen:

- Nach dem Update das Modul neu laden. Erst dann läuft `Create()` erneut und der Hook ist registriert.
- Kachel mit Standard-Hintergrund, eigenem Bild und ohne Hintergrund öffnen, lokal und über Symcon Connect; `/hook/pvoverviewimages/<ID>` ohne Token muss 403 liefern.
- Zeitraum-Buttons bedienen, Zählervariablen ändern; die Werte folgen nach etwa einer Sekunde.
- Symcon neu starten und die Kachel nach dem Kernelstart prüfen.
