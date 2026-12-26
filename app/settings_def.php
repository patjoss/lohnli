<?php
/**
 * Globale Einstellungen: key => [Standardwert, Bezeichnung, Gruppe, Typ, Hinweis]
 * Typen: text, email, number, pct, money, iban, date, password, bool, weekdays, select:a|b
 * Personenbezogene Werte (Lohn, Adresse, Sprache …) stehen bei den Mitarbeitenden.
 */
return [
    // --- Arbeitgeber -------------------------------------------------------
    'employer_name'   => ['', 'Name', 'Arbeitgeber', 'text', 'z. B. Anna & Marco Muster'],
    'employer_street' => ['', 'Strasse / Nr.', 'Arbeitgeber', 'text'],
    'employer_zip'    => ['', 'PLZ', 'Arbeitgeber', 'text'],
    'employer_city'   => ['', 'Ort', 'Arbeitgeber', 'text'],
    'employer_canton' => ['ZH', 'Kanton (Arbeitsort)', 'Arbeitgeber', 'text', 'Kürzel, z. B. ZH – Arbeitsort für AHVeasy und FAK'],
    'employer_phone'  => ['', 'Telefon', 'Arbeitgeber', 'text'],
    'employer_email'  => ['', 'E-Mail für Kopien und Erinnerungen', 'Arbeitgeber', 'email'],
    'employer_iban'   => ['', 'IBAN Belastungskonto', 'Arbeitgeber', 'iban'],
    'employer_bic'    => ['', 'BIC Bank', 'Arbeitgeber', 'text', 'z. B. ZKBKCHZZ80A (ZKB)'],
    'sva_member_no'   => ['', 'SVA Mitgliednummer', 'Arbeitgeber', 'text'],
    'uvg_insurer'     => ['', 'UVG-Versicherer', 'Arbeitgeber', 'text'],
    'uvg_contract'    => ['', 'UVG Vertragsnummer', 'Arbeitgeber', 'text'],
    'uvg_customer'    => ['', 'UVG Kundennummer', 'Arbeitgeber', 'text'],

    // --- Sozialversicherungen (für alle gleich) -----------------------------
    'sva_procedure' => ['vereinfacht', 'Abrechnungsverfahren AHV', 'Sozialversicherungen', 'select:vereinfacht|ordentlich', 'Vereinfacht: AHV und 5 % Steuer werden einmal im Jahr abgerechnet (nur bis zu den Lohngrenzen). Ordentlich: Akontorechnungen der SVA, kein Steuerabzug – die Angestellten versteuern den Lohn mit dem Lohnausweis. Wechsel jeweils auf den 1. Januar.'],
    'pct_ahv'    => ['5.30', 'AHV/IV/EO Arbeitnehmer %', 'Sozialversicherungen', 'pct'],
    'pct_alv'    => ['1.10', 'ALV Arbeitnehmer %', 'Sozialversicherungen', 'pct'],
    'pct_ag_ahv' => ['5.30', 'AHV/IV/EO Arbeitgeber %', 'Sozialversicherungen', 'pct'],
    'pct_ag_alv' => ['1.10', 'ALV Arbeitgeber %', 'Sozialversicherungen', 'pct'],
    'pct_vk'     => ['5.00', 'Verwaltungskosten SVA % (auf AHV-Beiträgen)', 'Sozialversicherungen', 'pct'],
    'pct_fak'    => ['1.20', 'FAK Arbeitgeber %', 'Sozialversicherungen', 'pct'],
    'pct_uvg'    => ['0.778', 'Berufsunfall UVG Arbeitgeber %', 'Sozialversicherungen', 'pct', 'Schätzung, effektiv gemäss Rechnung des UVG-Versicherers'],
    'rounding'   => ['0.05', 'Rundung Beträge (CHF)', 'Sozialversicherungen', 'select:0.05|0.01'],
    'hours_rounding' => ['5', 'Arbeitszeiten runden auf Minuten', 'Sozialversicherungen', 'select:1|5|10|15'],

    // --- Absenzen: Lohnfortzahlung (Vorschläge, pro Person anpassbar) --------
    'abs_sick_ktg'      => ['0', 'Krankentaggeldversicherung (KTG) abgeschlossen', 'Absenzen', 'bool', 'Der NAV des Kantons Zürich verlangt eine KTG (80 % ab dem 31. Krankheitstag, 720 Tage). Ohne KTG gilt die Skala unten, und ihr haftet selbst.'],
    'abs_sick_wait'     => ['30', 'KTG: Wartefrist (Tage)', 'Absenzen', 'number', 'Laut Police, NAV Zürich: 30 Tage'],
    'abs_sick_wait_pct' => ['80', 'KTG: Lohn während der Wartefrist %', 'Absenzen', 'pct', 'NAV Zürich: dieselben 80 % wie die Versicherung'],
    'abs_sick_scale'    => ['Zürcher Skala', 'Ohne KTG: Dauer nach Skala', 'Absenzen', 'select:Zürcher Skala|Berner Skala|Basler Skala', 'Zürich, Schaffhausen, Thurgau: Zürcher Skala; Basel: Basler; übrige Kantone: Berner'],
    'abs_sick_pct'      => ['100', 'Ohne KTG: Lohn bei Krankheit %', 'Absenzen', 'pct', 'Art. 324a OR: voller Lohn während der Skala-Dauer'],
    'abs_sick_start'    => ['ab Beginn (unbefristet, NAV Zürich)', 'Anspruch bei Krankheit', 'Absenzen', 'select:ab Beginn (unbefristet, NAV Zürich)|nach 3 Monaten (OR)', 'NAV Zürich: bei unbefristeter Anstellung ab dem ersten Tag'],
    'abs_acc_wait_pct'  => ['80', 'Unfall: Lohn am Unfalltag und 2 Folgetagen %', 'Absenzen', 'pct', 'Art. 324b OR: mindestens 80 %'],
    'abs_acc_after'     => ['Versicherung zahlt Taggeld direkt', 'Unfall ab dem 3. Tag', 'Absenzen', 'select:Versicherung zahlt Taggeld direkt|Arbeitgeber zahlt weiter (Taggeld an Arbeitgeber)', 'UVG-Taggeld 80 % ab dem 3. Tag'],
    'abs_acc_after_pct' => ['80', 'Unfall ab 3. Tag: Lohn durch Arbeitgeber %', 'Absenzen', 'pct', 'Nur wenn der Arbeitgeber weiterzahlt'],

    // --- Zahlung ----------------------------------------------------------
    'pay_day'  => ['25', 'Zahltag (Tag im Monat)', 'Zahlung', 'number', 'Liegt er in der Vergangenheit: nächster Werktag'],
    'pay_text' => ['Lohn {monat} {jahr}', 'Zahlungszweck', 'Zahlung', 'text', 'Platzhalter: {monat}, {jahr}'],

    // --- Mail / SMTP ------------------------------------------------------
    'mail_from'      => ['', 'Absenderadresse', 'Mail', 'email', 'Muss ein Postfach der Domain sein'],
    'mail_from_name' => ['', 'Absendername', 'Mail', 'text'],
    'mail_signature' => ['', 'Gruss unter den Mails', 'Mail', 'text', 'z. B. «Anna und Marco» – «und» wird automatisch übersetzt (and / e). Leer = Name des Arbeitgebers'],
    'smtp_host'      => ['', 'SMTP-Server', 'Mail', 'text', 'Leer = PHP mail() des Hostings'],
    'smtp_port'      => ['465', 'SMTP-Port', 'Mail', 'number', '465 = SSL, 587 = STARTTLS'],
    'smtp_user'      => ['', 'SMTP-Benutzer', 'Mail', 'text'],
    'smtp_pass'      => ['', 'SMTP-Passwort', 'Mail', 'password'],
    'mail_admin_report' => ['1', 'Bericht an alle Admins, wenn eine Lohnabrechnung versendet wird', 'Mail', 'bool', 'Zusammenfassung mit allen Beträgen und der Abrechnung als PDF'],
    'mail_pain_admins' => ['1', 'Zahlungsdatei beim Erstellen der Abrechnung mailen', 'Mail', 'bool', 'pain.001 fürs E-Banking als Anhang – nur an die Person, die die Abrechnung erstellt'],
    'mail_bcc_admin' => ['1', 'Kopie aller Abrechnungen an Arbeitgeber', 'Mail', 'bool', 'Nur wenn der Bericht an die Admins ausgeschaltet ist'],
    'mail_payslip'   => ['1', 'Lohnabrechnung standardmässig mailen', 'Mail', 'bool'],

    // --- Anmeldung (OIDC / Authentik) ----------------------------------------
    'oidc_enabled'       => ['0', 'Anmeldung über OIDC (z. B. Authentik) aktivieren', 'Anmeldung', 'bool'],
    'oidc_label'         => ['Mit Authentik anmelden', 'Beschriftung des Knopfs', 'Anmeldung', 'text'],
    'oidc_issuer'        => ['', 'Issuer-URL', 'Anmeldung', 'text', 'Authentik: https://auth.example.ch/application/o/lohn/'],
    'oidc_client_id'     => ['', 'Client-ID', 'Anmeldung', 'text'],
    'oidc_client_secret' => ['', 'Client-Secret', 'Anmeldung', 'password'],
    'oidc_group'         => ['', 'Erforderliche Gruppe', 'Anmeldung', 'text', 'Name der Authentik-Gruppe der Berechtigten. Mitglieder werden beim ersten Login automatisch als Admin angelegt. Leer = keine Prüfung, nur eingeladene Admins'],
    'login_passkey'      => ['1', 'Anmeldung mit Passkey anzeigen', 'Anmeldung', 'bool', 'Ausschalten blendet den Passkey-Knopf auf der Anmeldeseite aus'],
    'login_password'     => ['1', 'Anmeldung mit Passwort erlauben', 'Anmeldung', 'bool', 'Ausschalten erst, wenn OIDC oder Passkey funktioniert'],
    'login_2fa_required' => ['0', 'Zwei-Faktor oder Passkey für Admins Pflicht', 'Anmeldung', 'bool', 'Jedes Admin-Konto braucht eine Authenticator-App oder einen Passkey; Passwort allein genügt nicht mehr. Wer noch nichts hat, richtet eines davon bei der nächsten Anmeldung ein. Bei OIDC entscheidet der Anmeldedienst.'],

    // --- Erinnerungen -------------------------------------------------------
    'remind_emp'       => ['1', 'Mitarbeitende vor Monatsende an Stundenkontrolle erinnern', 'Erinnerungen', 'bool'],
    'remind_emp_days'  => ['2', '… so viele Tage vor Monatsende', 'Erinnerungen', 'number'],
    'remind_admin'     => ['1', 'Mich an offene Monatsabrechnungen erinnern', 'Erinnerungen', 'bool'],
    'remind_admin_day' => ['1', '… am Tag X des Folgemonats', 'Erinnerungen', 'number'],
    'remind_year'      => ['1', 'Im Januar an Jahresabschluss (SVA, UVG, Lohnausweis) erinnern', 'Erinnerungen', 'bool'],
    'backup_enabled'   => ['0', 'Automatisches Backup', 'Backup', 'bool', 'Läuft mit dem Cronjob (Einstellungen → System)'],
    'backup_via'       => ['Mail', 'Ziel', 'Backup', 'select:Mail|WebDAV|Mail und WebDAV'],
    'backup_interval'  => ['täglich', 'Häufigkeit', 'Backup', 'select:täglich|wöchentlich', 'Wöchentlich = jeweils montags'],
    'backup_email'     => ['', 'An E-Mail', 'Backup', 'email', 'Leer = E-Mail des Arbeitgebers. Dorthin geht auch die Meldung, wenn WebDAV nicht klappt'],
    'backup_password'  => ['', 'Backup-Passwort', 'Backup', 'password', 'Verschlüsselt das ZIP (AES-256), mind. 8 Zeichen – gut aufbewahren, ohne Passwort lässt sich das Backup nicht öffnen'],
    'backup_files'     => ['1', 'Dokumente und Quittungen mitsichern', 'Backup', 'bool', 'Wird das Backup zu gross für eine Mail, kommt nur die Datenbank (WebDAV: immer alles)'],
    'backup_dav_url'   => ['', 'WebDAV-Adresse', 'Backup', 'text', 'Nextcloud: Dateien → Einstellungen (unten links) → WebDAV, z. B. https://cloud.example.ch/remote.php/dav/files/anna'],
    'backup_dav_user'  => ['', 'Benutzer', 'Backup', 'text'],
    'backup_dav_pass'  => ['', 'App-Passwort', 'Backup', 'password', 'Nextcloud: Persönliche Einstellungen → Sicherheit → App-Passwort erstellen'],
    'backup_dav_dir'   => ['Lohn-Backup', 'Ordner', 'Backup', 'text', 'Wird angelegt, falls er fehlt. Pro Installation ein eigener Ordner'],
    'backup_keep'        => ['14', 'Letzte Backups behalten', 'Backup', 'number', 'Anzahl, 0 = nie löschen'],
    'backup_keep_months' => ['12', 'Dazu Monats-Backups', 'Backup', 'number', 'Je das letzte Backup der letzten X Monate'],
    'notify_on_entry'  => ['0', 'Mail bei jeder Stundenerfassung durch Mitarbeitende', 'Erinnerungen', 'bool', 'An wen, stellst du pro Person ein (Personen › Stammdaten › Mails an Admins). Standard: alle Admins'],
];
