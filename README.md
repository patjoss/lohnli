# Lohnli

**Lohnabrechnung für Haushaltshilfen in der Schweiz** – für Privathaushalte, die eine Putzhilfe, Nanny,
Haushalts- oder Gartenhilfe im Stundenlohn beschäftigen und über die SVA abrechnen – im vereinfachten oder im ordentlichen Verfahren.

Die Mitarbeitenden erfassen ihre Stunden selbst per persönlichem Link oder QR-Code. Am Monatsende erstellt
Lohnli die Lohnabrechnung und die Zahlungsdatei (pain.001) fürs E-Banking; im Januar liefert es alle Werte
für AHVeasy, die UVG-Meldung und den Lohnausweis.

<p align="center"><img src="docs/screenshots/uebersicht.webp" alt="Übersicht mit Kennzahlen, Bruttolohn pro Monat und Terminen" width="860"></p>

## Funktionen

**Für die Mitarbeitenden – am Handy, ohne Passwort**
- Stunden erfassen («Heute wie immer» mit einem Tipp), Pausen, Auslagen mit Quittungsfoto
- Ferien, Krankheit oder Unfall melden, Arztzeugnis hochladen
- Lohnabrechnungen, Lohnausweise und Dokumente jederzeit abrufen
- In ihrer Sprache: Deutsch, Englisch, Französisch, Italienisch, Spanisch, Portugiesisch – auch Mails und PDFs

**Für dich als Arbeitgeber**
- Lohnabrechnung mit AHV, ALV, NBU, Ferien- und Feiertagszuschlag, als PDF per Mail
- Vereinfachtes Verfahren (mit 5 % Steuerabzug) oder ordentliches Verfahren (mit Akontobeiträgen); Quellensteuer und BVG werden nicht berechnet
- Zahlungsdatei pain.001 fürs E-Banking
- Spesen prüfen und genehmigen oder mit Begründung ablehnen
- Jahresabschluss: Werte für AHVeasy, UVG-Meldung, Lohnausweis (Formular 11), Checkliste
- Absenzen mit Lohnfortzahlung nach Zürcher, Berner oder Basler Skala, Krankentaggeld und Unfall
- Arbeitsvertrag, Schlüsselquittung, Dokumentablage; Werte mit Gültigkeit ab einem Monat (Zeiträume)
- Erinnerungen per Mail, Vergleich über die Jahre, Protokoll aller Änderungen

**Sicher und selbst gehostet**
- Anmeldung mit Passwort, Passkey oder OpenID Connect (z. B. Authentik)
- Zwei-Faktor-Pflicht für Admins: Authenticator-App oder Passkey
- Persönlicher Link für Mitarbeitende, optional mit Ablaufdatum
- Verschlüsselte Backups per Mail, WebDAV (z. B. Nextcloud, mit Rotation) oder Download, einfach wieder einspielen
- Reines PHP 8 + SQLite, keine Abhängigkeiten – läuft auf jedem gewöhnlichen PHP-Webhosting

## Screenshots

| Monat abrechnen | Mitarbeitende |
|---|---|
| <img src="docs/screenshots/monat.webp" alt="Monatsansicht mit Arbeitszeiten und Abrechnung" width="420"> | <img src="docs/screenshots/person.webp" alt="Stammdaten einer Mitarbeiterin" width="420"> |
| **Jahresabschluss** | **AHVeasy Schritt für Schritt** |
| <img src="docs/screenshots/jahr.webp" alt="Jahresübersicht mit Lohnausweis" width="420"> | <img src="docs/screenshots/ahveasy.webp" alt="Werte zum Eintragen in AHVeasy" width="420"> |

**Erfassungsseite der Mitarbeitenden**

<p>
<img src="docs/screenshots/handy-erfassen.webp" alt="Stunden erfassen" width="200">
<img src="docs/screenshots/handy-monat.webp" alt="Monatsübersicht mit Spesen" width="200">
<img src="docs/screenshots/handy-absenzen.webp" alt="Ferien, Krankheit oder Unfall melden" width="200">
<img src="docs/screenshots/handy-dokumente.webp" alt="Eigene Dokumente" width="200">
</p>

<sub>Alle Screenshots mit erfundenen Demo-Daten.</sub>

> Lohnli ersetzt keine Rechts- oder Steuerberatung. Massgebend sind Arbeitsvertrag, Normalarbeitsvertrag (NAV),
> die Vorgaben der Ausgleichskasse und eure Versicherungspolicen. Prüfe die Sätze in den Einstellungen.

## Aufbau

```
app/      Programmcode            (vom Web aus nicht erreichbar)
cli/      restore.php – Backup auf dem Server einspielen
data/     lohn.sqlite, config.php, Dokumente, Belege   (nicht im Repository)
public/   Dokumentstamm: index.php (Admin), h.php (Mitarbeitende), cron.php, assets/
tests/    php tests/run.php
```

## Installation

Voraussetzungen: PHP 8.1 oder neuer mit den Erweiterungen `pdo_sqlite`, `zip`, `gd`, `fileinfo`, `openssl`, `mbstring`;
für Backups auf WebDAV zusätzlich `curl` und `dom`.

1. Code auf den Server bringen (z. B. Plesk → Git mit Webhook, oder per FTP hochladen).
2. Dokumentstamm der Domain auf `…/public` setzen. Der Ordner `data/` muss für PHP beschreibbar sein.
3. Seite aufrufen: `data/config.php` wird mit einem Setup-Schlüssel angelegt → Admin-Konto einrichten
   (oder auf derselben Seite ein bestehendes Backup einspielen). Die Adresse der App wird dabei in
   `data/config.php` eingetragen.
4. Einstellungen ausfüllen (Arbeitgeber, IBAN, Mail/SMTP, Absenzen, Sozialversicherungen), Testmail senden.
5. Cronjob **stündlich** (Einstellungen → System zeigt die drei Varianten: PHP-Skript, Befehl, URL).

Datenbank-Anpassungen führt die App beim nächsten Aufruf selbst aus (`SCHEMA_VERSION` in `app/bootstrap.php`).

## Tests

`php tests/run.php` – Lohnberechnung (von Hand nachgerechnete Beispiele, auf den Rappen), Spesen, Regeln, Richtwerte,
Backup und Wiederherstellung, Übersetzungen, Sicherheitsfunktionen. Läuft mit einer temporären Datenbank.

## Sicherheit (orientiert an BSI IT-Grundschutz APP.3.1 / CON.10)

- **Trennung**: Nur `public/` ist erreichbar; Datenbank, Dokumente und Konfiguration liegen ausserhalb (Rechte 0750, umask 027).
- **Anmeldung**: Passwort (min. 10 Zeichen, bcrypt), Passkeys (WebAuthn mit Origin-, RP-ID- und Zählerprüfung) oder OIDC
  (PKCE, state, nonce, Signatur-, iss-, aud- und exp-Prüfung). Sperre nach 5 Fehlversuchen pro IP für 15 Minuten.
- **Zwei-Faktor**: TOTP (RFC 6238) mit Authenticator-App, Schutz vor Wiederverwendung, Wiederherstellungscodes (gehasht);
  in den Einstellungen als Pflicht für alle Admins schaltbar – erfüllt mit Authenticator-App oder Passkey (OIDC: Anmeldedienst).
- **Sitzung**: eigenes Cookie (HttpOnly, Secure, SameSite=Lax, strict mode), neue ID nach Anmeldung, Ablauf nach 4 Std.
  Inaktivität bzw. 7 Tagen.
- **Anfragen**: CSRF-Token für alle Änderungen, Prepared Statements, Ausgaben HTML-escaped, Rücksprünge nur relativ.
- **Header**: CSP ohne Inline-Skripte (`script-src 'self'`), `frame-ancestors 'none'`, HSTS, nosniff, Referrer-Policy,
  Permissions-Policy, COOP/CORP; Seiten `no-store`.
- **Uploads**: Typ per Inhalt geprüft (finfo), Grösse begrenzt, zufällige Dateinamen; nur PDF/Bilder im Browser,
  alles andere als Download mit `sandbox`-CSP; SVG-Logos werden geprüft.
- **Fehler**: eigene Fehlerseite (404, 403, 400, 500 – für Mitarbeitende in ihrer Sprache), keine Details an Besucher, technische Fehler nur im Server-Log.
- **Protokoll**: Anmeldungen, Fehlversuche und Änderungen; Aufbewahrung 5 Jahre.
- **Backup**: ZIP mit AES-256 (Passwort in den Einstellungen), per Mail, WebDAV (nur https, z. B. Nextcloud, mit Rotation) oder Download.
- **Backup einspielen**: Einstellungen → Backup, bei einer Neuinstallation direkt auf der Seite «Ersteinrichtung» (mit Setup-Schlüssel), oder auf dem Server mit `php cli/restore.php Backup.zip` (Passwort per Rückfrage oder `LOHN_BACKUP_PW`, `--yes` ohne Bestätigung). Der bisherige Stand wird vorher unter `data/restore/` gesichert; `data/config.php` bleibt unverändert.
- **Leeres Hosting**: Jedes Backup enthält auch das Programm und `recovery.php`. Dokumentstamm auf einen Ordner `public` setzen, `recovery.php` und das ZIP hineinlegen, im Browser öffnen, Backup-Passwort eingeben. Überschreibt nie eine bestehende Installation und löscht sich danach selbst.
- **Mitarbeitende**: bewusst ohne Passwort über einen geheimen Link (96 Bit Zufall, `no-referrer`, nur aktive Personen,
  optional mit Ablaufdatum); bei Verlust unter *QR-Code* einen neuen Link erzeugen.

Restrisiken: `style-src 'unsafe-inline'` (nur Stile), Zwei-Faktor-Pflicht standardmässig aus (einschalten empfohlen),
Mitarbeiter-Link standardmässig ohne Ablauf (gewollt).

## Lizenz

Lohnli steht unter der [GNU Affero General Public License v3.0](LICENSE) (AGPL-3.0).
Du darfst Lohnli frei nutzen, verändern und weitergeben. Wer eine veränderte Version weitergibt oder
als Online-Dienst für andere betreibt, muss den Quellcode dieser Version ebenfalls unter der AGPL offenlegen.

Mitgelieferte Drittsoftware: `public/assets/qrcode.min.js` (MIT, siehe `qrcode.LICENSE.txt`).

© 2026 patjoss
