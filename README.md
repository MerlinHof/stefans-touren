# Stefans Touren

Ein persönliches Radtourenbuch mit Jahresstatistiken, Tourfotos und JSON-Export. PHP und statische HTML-, CSS- und JavaScript-Dateien; kein Build-Schritt.

## Auf Observatory betreiben

**Dieses Release hat keine eigene Anmeldung. Erst die Website-Sperre am Server aktivieren und prüfen, dann deployen.** Die PHP-Sitzung schützt Schreibzugriffe vor CSRF, ersetzt aber keine Anmeldung.

- PHP-Website mit dem bestehenden Dokumentenstamm betreiben. Für das private Repository einen getrennten, nur lesenden SSH-Deploy-Key benutzen.
- In der Website-Konfiguration unter `github` das Repository `MerlinHof/stefans-touren`, `transport: "ssh"` und den Namen des Schlüssels setzen. Die erste Bereitstellung manuell durchführen.
- Die **aktuellen Serverordner** `data/` (Jahresdateien und `images/`) und `backups/` separat sichern, unverändert am bisherigen Ort behalten und in `github.preserve` eintragen. Beide müssen für PHP beschreibbar bleiben. Daten aus einem lokalen Projekt-ZIP niemals darüberkopieren.
- Vor der Umstellung sicherstellen, dass der Server ohne Anmeldung weder die Website, die API noch Fotos ausliefert und dass kein separater PHP-Port den Schutz umgeht. Direkte Zugriffe auf `data/` und `backups/` müssen auch nach Anmeldung gesperrt bleiben.
- Nach dem Deploy vorhandene Jahre, Touranzahlen, Fotos und JSON-Export prüfen. Erst danach automatische Updates einschalten.

Ohne Server-Sperre nur lokal an `127.0.0.1` testen: `php -S 127.0.0.1:8080 router.php`. Keine echten Tourdaten ins Repository aufnehmen.
