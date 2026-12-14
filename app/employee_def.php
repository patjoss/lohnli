<?php
/**
 * Felder pro Mitarbeiterin / Mitarbeiter: key => [Standardwert, Bezeichnung, Gruppe, Typ, Hinweis]
 */
return [
    'emp_name'   => ['', 'Vollständiger Name', 'Person', 'text'],
    'emp_short'  => ['', 'Rufname', 'Person', 'text', 'Wird in der App und in Mails verwendet'],
    'emp_last'   => ['', 'Nachname', 'Person', 'text', 'Für SVA-Lohndeklaration (leer = letztes Wort des Namens)'],
    'emp_canton' => ['ZH', 'Wohnkanton', 'Person', 'text', 'Kürzel, z. B. ZH – für die Quellensteuer'],
    'emp_sex'    => ['F', 'Geschlecht', 'Person', 'select:F|M'],
    'emp_street' => ['', 'Strasse / Nr.', 'Person', 'text'],
    'emp_zip'    => ['', 'PLZ', 'Person', 'text'],
    'emp_city'   => ['', 'Ort', 'Person', 'text'],
    'emp_email'  => ['', 'E-Mail', 'Person', 'email'],
    'emp_phone'  => ['', 'Telefon', 'Person', 'text'],
    'emp_lang'   => ['de', 'Sprache (Erfassung, Mails, Abrechnung)', 'Person', 'select:de|en|fr|it|es|pt', 'In dieser Sprache sieht sie ihre Seite, Mails und Dokumente'],
    'emp_birth'  => ['', 'Geburtsdatum', 'Person', 'date'],
    'emp_nation' => ['', 'Heimatstaat', 'Person', 'text', 'Staatsangehörigkeit, z. B. Spanien – wird in AHVeasy abgefragt'],
    'emp_relation' => ['nicht verwandt / andere', 'Verwandtschaftsgrad', 'Person', 'select:nicht verwandt / andere|Ehegatte/Ehegattin|Kind|Eltern|Geschwister|andere Verwandte', 'Zum Arbeitgeber – wird in AHVeasy abgefragt'],
    'emp_ahv'    => ['', 'AHV-Nummer', 'Person', 'text', '756.xxxx.xxxx.xx'],
    'emp_iban'   => ['', 'IBAN Lohnkonto', 'Person', 'iban'],

    'emp_entry'  => ['', 'Eintritt', 'Anstellung', 'date'],
    'emp_exit'   => ['', 'Austritt', 'Anstellung', 'date'],
    'emp_job'    => ['Raumpflegerin', 'Tätigkeit', 'Anstellung', 'text'],
    'emp_grade'  => ['', 'Anstellungsgrad in %', 'Anstellung', 'number'],
    'uvg_code'   => ['A3', 'UVG-Code', 'Anstellung', 'text', 'A3 = nur Berufsunfall (unter 8 Std./Woche)'],

    'rate_hour'  => ['35.00', 'Stundenlohn brutto (ohne Ferien)', 'Lohn & Abzüge', 'money'],
    'pct_vac'    => ['10.64', 'Ferienzuschlag %', 'Lohn & Abzüge', 'pct', '8.33 = 4 Wo., 10.64 = 5 Wo., 13.04 = 6 Wo.'],
    'pct_tax'    => ['5.00', 'Steuerabzug vereinfachtes Verfahren %', 'Lohn & Abzüge', 'pct', '0 = kein Abzug. Im ordentlichen Verfahren wird nichts abgezogen.'],
    'pct_hol'    => ['0.00', 'Feiertagszuschlag %', 'Lohn & Abzüge', 'pct', 'Nur nötig ab durchschn. 5 Std./Woche (NAV): pro bezahltem Feiertag ca. 0.39 %, leer/0 = keiner'],
    'pct_nbu'    => ['0.00', 'NBU Arbeitnehmer %', 'Lohn & Abzüge', 'pct', 'Erst ab 8 Std./Woche nötig'],
    'emp_nav_cat' => ['ungelernt', 'Kategorie Mindestlohn (NAV Hauswirtschaft)', 'Lohn & Abzüge', 'select:ungelernt|ungelernt, mind. 4 Jahre Erfahrung|gelernt mit EFZ|gelernt mit EBA', 'Für die Prüfung des Mindestlohns'],
    'ahv_exempt' => ['0', 'AHV/ALV-befreit (z. B. unter 18 oder über Rentenalter)', 'Lohn & Abzüge', 'bool'],

    'spesen_per_visit'   => ['0.00', 'Spesen pro Einsatz', 'Spesen', 'money'],
    'spesen_per_month'   => ['0.00', 'Spesen pro Monat', 'Spesen', 'money'],
    'spesen_emp_allowed' => ['1', 'Darf Auslagen selbst erfassen', 'Spesen', 'bool'],

    // --- Absenzen: leer / «wie Arbeitgeber» = Einstellung des Arbeitgebers
    'emp_abs_sick_ktg'      => ['wie Arbeitgeber', 'Krankentaggeldversicherung', 'Absenzen', 'select:wie Arbeitgeber|ja|nein'],
    'emp_abs_sick_wait'     => ['', 'KTG-Wartefrist (Tage)', 'Absenzen', 'number', 'leer = wie Arbeitgeber'],
    'emp_abs_sick_wait_pct' => ['', 'Lohn in der Wartefrist %', 'Absenzen', 'pct', 'leer = wie Arbeitgeber'],
    'emp_abs_sick_scale'    => ['wie Arbeitgeber', 'Skala ohne KTG', 'Absenzen', 'select:wie Arbeitgeber|Zürcher Skala|Berner Skala|Basler Skala'],
    'emp_abs_sick_pct'      => ['', 'Lohn bei Krankheit ohne KTG %', 'Absenzen', 'pct', 'leer = wie Arbeitgeber'],
    'emp_abs_sick_start'    => ['wie Arbeitgeber', 'Anspruch bei Krankheit', 'Absenzen', 'select:wie Arbeitgeber|ab Beginn (unbefristet, NAV Zürich)|nach 3 Monaten (OR)'],
    'emp_abs_acc_wait_pct'  => ['', 'Unfall: Unfalltag + 2 Tage %', 'Absenzen', 'pct', 'leer = wie Arbeitgeber'],
    'emp_abs_acc_after'     => ['wie Arbeitgeber', 'Unfall ab dem 3. Tag', 'Absenzen', 'select:wie Arbeitgeber|Versicherung zahlt Taggeld direkt|Arbeitgeber zahlt weiter (Taggeld an Arbeitgeber)'],
    'emp_abs_acc_after_pct' => ['', 'Unfall ab 3. Tag: Lohn durch Arbeitgeber %', 'Absenzen', 'pct', 'leer = wie Arbeitgeber'],

    // --- Arbeitsvertrag (Optionen, werden auf der Personenseite gepflegt)
    'ct_hours'  => ['', 'Pensum (Std. pro Woche)', 'Arbeitsvertrag', 'number', 'Leer = übliche Stunden × Arbeitstage'],
    'ct_days'   => ['', 'Einsatztage / Zeiten', 'Arbeitsvertrag', 'text', 'z. B. «dienstags vormittags» – leer = aus Arbeitszeiten'],
    'ct_tasks'  => ['Reinigung der Wohnung (Böden, Bad/WC, Küche, Staub wischen); Wäsche und Bügeln nach Absprache', 'Aufgaben', 'Arbeitsvertrag', 'text'],
    'ct_trial'  => ['3', 'Probezeit (Monate)', 'Arbeitsvertrag', 'select:0|1|2|3'],
    'ct_keys'   => ['nein', 'Wohnungsschlüssel wird übergeben', 'Arbeitsvertrag', 'select:nein|ja'],
    'ct_extra'  => ['', 'Weitere Vereinbarungen', 'Arbeitsvertrag', 'text', 'Erscheint als eigener Punkt im Vertrag'],

    'work_days'     => ['2', 'Übliche Arbeitstage', 'Arbeitszeiten', 'weekdays'],
    'work_start'    => ['08:30', 'Beginn', 'Arbeitszeiten', 'text'],
    'work_hours'    => ['3.00', 'Stunden pro Einsatz', 'Arbeitszeiten', 'number'],
    'notify_admins' => ['', 'Mails bei ihren Erfassungen an', 'Mitteilungen', 'text', 'IDs der Admins, kommagetrennt; leer = alle Admins'],
    'emp_edit_days' => ['10', 'Rückwirkend (Tage)', 'Arbeitszeiten', 'number', 'So viele Tage zurück kann sie eigene Einträge erfassen oder ändern'],
];
