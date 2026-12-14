<?php
declare(strict_types=1);

require_once __DIR__ . '/i18n_more.php';

const LANGS = ['de' => 'Deutsch', 'en' => 'English', 'fr' => 'Français', 'it' => 'Italiano', 'es' => 'Español', 'pt' => 'Português'];
const MONTHS = [
    'de' => [1 => 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'],
    'en' => [1 => 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
    'fr' => [1 => 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'],
    'it' => [1 => 'gennaio', 'febbraio', 'marzo', 'aprile', 'maggio', 'giugno', 'luglio', 'agosto', 'settembre', 'ottobre', 'novembre', 'dicembre'],
    'es' => [1 => 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'],
    'pt' => [1 => 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'],
];
const WEEKDAYS = [
    'de' => [1 => 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'],
    'en' => [1 => 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'],
    'fr' => [1 => 'lun', 'mar', 'mer', 'jeu', 'ven', 'sam', 'dim'],
    'it' => [1 => 'lun', 'mar', 'mer', 'gio', 'ven', 'sab', 'dom'],
    'es' => [1 => 'lun', 'mar', 'mié', 'jue', 'vie', 'sáb', 'dom'],
    'pt' => [1 => 'seg', 'ter', 'qua', 'qui', 'sex', 'sáb', 'dom'],
];
const MONTHS_DE = MONTHS['de'];
const WD_DE = WEEKDAYS['de'];

function month_name(int $m, string $lang = 'de'): string { return MONTHS[$lang][$m] ?? MONTHS['de'][$m]; }
function lang_ok(?string $l): string { return isset(LANGS[$l ?? '']) ? $l : 'de'; }

/** Texte für Erfassungsseite, Mails und QR-Karte */
function tr(string $lang): array
{
    static $T = null;
    $T ??= [
        'de' => [
            'title' => 'Meine Stunden', 'hello' => 'Hallo', 'new' => 'Stunden erfassen', 'edit' => 'Eintrag ändern',
            'quick' => 'Heute wie immer', 'date' => 'Datum', 'from' => 'Beginn', 'to' => 'Ende', 'pause' => 'Pause (Min.)',
            'hours' => 'oder Stunden', 'more' => 'Pause, Auslagen, Bemerkung', 'exp' => 'Auslagen CHF', 'expnote' => 'Wofür? (z. B. Putzmittel)',
            'note' => 'Bemerkung', 'save' => 'Speichern', 'cancel' => 'Abbrechen', 'del' => 'Löschen', 'delq' => 'Eintrag löschen?',
            'total' => 'Total Monat', 'h' => 'Std.', 'visits' => 'Einsätze', 'est' => 'Auszahlung (ca.)', 'none' => 'Noch keine Einträge in diesem Monat.',
            'vac_title' => 'Ferien melden', 'vac_intro' => 'Du bist in den Ferien? Trage hier den Zeitraum ein – wir sehen es sofort.', 'vac_from' => 'Von', 'vac_to' => 'Bis', 'vac_btn' => 'Ferien eintragen', 'vac_saved' => 'Ferien eingetragen ({n} Arbeitstage). Schöne Ferien!', 'vac_none' => 'In diesem Zeitraum gibt es keinen deiner üblichen Arbeitstage.', 'vac_list' => 'Eingetragene Ferien', 'vac_delq' => 'Ferientag löschen?', 'vac_range' => 'Bitte ein gültiges Von- und Bis-Datum wählen (höchstens 60 Tage).', 'saved' => 'Gespeichert. Danke!', 'deleted' => 'Gelöscht.', 'locked' => 'Dieser Monat ist bereits abgerechnet.',
            'tooold' => 'Dieses Datum liegt zu weit zurück. Bitte melde dich bei', 'missing' => 'Bitte Beginn und Ende (oder Stunden) angeben.',
            'future' => 'Das Datum darf nicht in der Zukunft liegen.', 'slips' => 'Lohnabrechnungen', 'mydocs' => 'Meine Dokumente', 'la_doc' => 'Lohnausweis', 'la_older' => 'Frühere Lohnausweise', 'ct_doc' => 'Arbeitsvertrag', 'paid' => 'bezahlt', 'payon' => 'Zahlung am',
            'tab_add' => 'Erfassen', 'tab_month' => 'Monat', 'tab_vac' => 'Absenzen', 'abs_title' => 'Abwesenheit melden', 'abs_intro' => 'Ferien, krank oder Unfall? Trage hier den Zeitraum ein – wir sehen es sofort.', 'k_ferien' => 'Ferien', 'k_krank' => 'Krank', 'k_unfall' => 'Unfall', 'abs_doc' => 'Arztzeugnis (optional)', 'abs_doc_hint' => 'Foto oder PDF. Du kannst es auch später nachreichen: gleichen Zeitraum wählen und nur das Zeugnis hochladen.', 'abs_btn' => 'Eintragen', 'abs_saved' => '{kind}: {n} Arbeitstage eingetragen.', 'abs_well' => 'Gute Besserung!', 'abs_doc_saved' => 'Arztzeugnis hochgeladen. Danke!', 'abs_list' => 'Eingetragene Absenzen', 'abs_delq' => 'Diesen Tag löschen?', 'abs_range' => 'Bitte ein gültiges Von- und Bis-Datum wählen (höchstens 60 Tage, nicht älter als 60 Tage).', 'abs_doctype' => 'Bitte ein Foto oder PDF hochladen.', 'doc_arzt' => 'Arztzeugnis', 'abs_drop' => 'Arztzeugnis hierher ziehen', 'exp_st_pending' => 'wird geprüft', 'exp_st_approved' => 'genehmigt', 'exp_st_rejected' => 'abgelehnt', 'm_exp_ok_subj' => 'Spesen genehmigt: CHF {betrag}', 'm_exp_ok' => 'deine Spesen vom {datum} über CHF {betrag} ({wofuer}) sind genehmigt. Sie werden mit dem Lohn für {monat} ausbezahlt.', 'm_exp_no_subj' => 'Spesen nicht genehmigt: CHF {betrag}', 'm_exp_no' => 'deine Spesen vom {datum} über CHF {betrag} ({wofuer}) können wir leider nicht genehmigen.', 'm_exp_reason' => 'Begründung', 'm_exp_fix' => 'Du kannst den Eintrag anpassen und neu einreichen, solange der Monat nicht abgerechnet ist.', 'tab_docs' => 'Dokumente', 'k_month' => 'Stunden diesen Monat', 'k_pay' => 'Lohn (geschätzt)', 'k_next' => 'Nächste Ferien', 'k_last' => 'Letzter Lohn', 'no_docs' => 'Noch keine Dokumente vorhanden.', 'help' => 'Fragen? Melde dich bei', 'invalid' => 'Dieser Link ist ungültig.', 'already' => 'Für heute ist bereits ein Eintrag vorhanden.', 'overlap' => 'Diese Zeit überschneidet sich mit einem bestehenden Eintrag ({zeit}).',
            'qr_title' => 'Stunden erfassen', 'qr_scan' => 'Code mit der Handykamera scannen.', 'qr_home' => 'Tipp: Seite zum Startbildschirm hinzufügen.',
            'm_link_subj' => 'Dein Link zur Stundenerfassung', 'm_link_intro' => 'hier ist dein persönlicher Link zur Stundenerfassung. Damit erfasst du deine Stunden, meldest Ferien und findest deine Lohnabrechnungen und Dokumente – ohne Passwort.', 'm_link_tip' => 'Tipp: Öffne den Link auf dem Handy und lege die Seite auf den Home-Bildschirm. Bitte gib den Link nicht weiter.', 'm_link_btn' => 'Meine Seite öffnen', 'm_hello' => 'Hallo {name}',
            'm_slip_subj' => 'Deine Lohnabrechnung {monat} {jahr}', 'm_slip_pre' => 'Auszahlung {betrag} – PDF im Anhang',
            'm_slip_intro' => 'Deine Lohnabrechnung für {monat} {jahr} ist bereit. Du findest sie als PDF im Anhang.',
            'm_slip_thanks' => 'Herzlichen Dank für deinen Einsatz und deine zuverlässige Arbeit, {name}! Wir schätzen sehr, was du für uns machst.',
            'm_l_hours' => 'Arbeitsstunden', 'm_l_visits' => 'Einsätze', 'm_l_date' => 'Überweisung am', 'm_l_pay' => 'Auszahlung',
            'm_btn' => 'Meine Stunden ansehen', 'm_regards' => 'Herzliche Grüsse',
            'm_rem_subj' => 'Kurze Erinnerung: Stunden {monat}', 'm_rem_intro' => 'Der {monat} geht bald zu Ende. Bitte prüfe kurz, ob alle deine Stunden erfasst sind – danke!',
            'm_rem_sofar' => 'Bisher erfasst', 'm_rem_btn' => 'Stunden prüfen',
            'm_la_subj' => 'Dein Lohnausweis {jahr}', 'm_la_intro' => 'Im Anhang findest du deinen Lohnausweis für das Jahr {jahr}. Du brauchst ihn für deine Steuererklärung.',
            'm_la_thanks' => 'Von Herzen danke für deinen grossen Einsatz im ganzen Jahr {jahr}, {name}! Es ist schön, dich bei uns zu haben – wir freuen uns auf das nächste Jahr mit dir.',
            'm_la_gross' => 'Bruttolohn', 'm_la_net' => 'Nettolohn (Ziffer 11)', 'm_la_hours' => 'Arbeitsstunden im Jahr',
            'receipt' => 'Quittung (Foto oder PDF)', 'receipt_req' => 'Bitte zu den Auslagen eine Quittung hochladen (Foto oder PDF).', 'receipt_have' => 'Quittung', 'receipt_keep' => 'Quittung vorhanden – nur bei Bedarf neu hochladen', 'report' => 'Arbeitszeiten als PDF',
            'receipt_type' => 'Nur Fotos (JPG, PNG, HEIC) oder PDF bis 12 MB.',
            'exp_report' => 'Spesenabrechnung',
            'drop_title' => 'Quittung hierher ziehen', 'drop_sub' => 'Foto oder PDF', 'drop_pick' => 'Auswählen', 'drop_cam' => 'Foto aufnehmen',
        ],
        'en' => [
            'title' => 'My hours', 'hello' => 'Hello', 'new' => 'Record hours', 'edit' => 'Edit entry',
            'quick' => 'Today as usual', 'date' => 'Date', 'from' => 'Start', 'to' => 'End', 'pause' => 'Break (min.)',
            'hours' => 'or hours', 'more' => 'Break, expenses, note', 'exp' => 'Expenses CHF', 'expnote' => 'What for? (e.g. cleaning products)',
            'note' => 'Note', 'save' => 'Save', 'cancel' => 'Cancel', 'del' => 'Delete', 'delq' => 'Delete this entry?',
            'total' => 'Month total', 'h' => 'hrs', 'visits' => 'Visits', 'est' => 'Payment (approx.)', 'none' => 'No entries this month yet.',
            'vac_title' => 'Report holidays', 'vac_intro' => 'Going on holiday? Enter the dates here – we will see it right away.', 'vac_from' => 'From', 'vac_to' => 'To', 'vac_btn' => 'Enter holidays', 'vac_saved' => 'Holidays entered ({n} working days). Enjoy!', 'vac_none' => 'None of your usual working days fall in this period.', 'vac_list' => 'Holidays entered', 'vac_delq' => 'Delete this holiday day?', 'vac_range' => 'Please choose a valid from and to date (60 days at most).', 'saved' => 'Saved. Thank you!', 'deleted' => 'Deleted.', 'locked' => 'This month has already been paid.',
            'tooold' => 'This date is too far back. Please contact', 'missing' => 'Please enter start and end (or hours).',
            'future' => 'The date cannot be in the future.', 'slips' => 'Payslips', 'mydocs' => 'My documents', 'la_doc' => 'Salary certificate', 'la_older' => 'Earlier salary certificates', 'ct_doc' => 'Employment contract', 'paid' => 'paid', 'payon' => 'payment on',
            'tab_add' => 'Record', 'tab_month' => 'Month', 'tab_vac' => 'Absences', 'abs_title' => 'Report an absence', 'abs_intro' => 'Holidays, sick or accident? Enter the dates here – we will see it right away.', 'k_ferien' => 'Holidays', 'k_krank' => 'Illness', 'k_unfall' => 'Accident', 'abs_doc' => 'Medical certificate (optional)', 'abs_doc_hint' => 'Photo or PDF. You can also send it later: choose the same dates and upload only the certificate.', 'abs_btn' => 'Submit', 'abs_saved' => '{kind}: {n} working days entered.', 'abs_well' => 'Get well soon!', 'abs_doc_saved' => 'Medical certificate uploaded. Thank you!', 'abs_list' => 'Absences entered', 'abs_delq' => 'Delete this day?', 'abs_range' => 'Please choose a valid from and to date (60 days at most, not older than 60 days).', 'abs_doctype' => 'Please upload a photo or PDF.', 'doc_arzt' => 'Medical certificate', 'abs_drop' => 'Drag the certificate here', 'exp_st_pending' => 'being checked', 'exp_st_approved' => 'approved', 'exp_st_rejected' => 'rejected', 'm_exp_ok_subj' => 'Expenses approved: CHF {betrag}', 'm_exp_ok' => 'Your expenses from {datum} of CHF {betrag} ({wofuer}) have been approved. They will be paid with your salary for {monat}.', 'm_exp_no_subj' => 'Expenses not approved: CHF {betrag}', 'm_exp_no' => 'Unfortunately we cannot approve your expenses from {datum} of CHF {betrag} ({wofuer}).', 'm_exp_reason' => 'Reason', 'm_exp_fix' => 'You can change the entry and submit it again as long as the month has not been paid.', 'tab_docs' => 'Documents', 'k_month' => 'Hours this month', 'k_pay' => 'Pay (estimate)', 'k_next' => 'Next holidays', 'k_last' => 'Last pay', 'no_docs' => 'No documents yet.', 'help' => 'Questions? Contact', 'invalid' => 'This link is not valid.', 'already' => 'There is already an entry for today.', 'overlap' => 'This time overlaps with an existing entry ({zeit}).',
            'qr_title' => 'Record hours', 'qr_scan' => 'Scan the code with your phone camera.', 'qr_home' => 'Tip: add the page to your home screen.',
            'm_link_subj' => 'Your link for recording hours', 'm_link_intro' => 'Here is your personal link for recording your hours. Use it to enter your hours, report holidays and find your payslips and documents – no password needed.', 'm_link_tip' => 'Tip: open the link on your phone and add the page to your home screen. Please do not share the link.', 'm_link_btn' => 'Open my page', 'm_hello' => 'Hello {name},',
            'm_slip_subj' => 'Your payslip {monat} {jahr}', 'm_slip_pre' => 'Payment {betrag} – PDF attached',
            'm_slip_intro' => 'Your payslip for {monat} {jahr} is ready. You will find it attached as a PDF.',
            'm_slip_thanks' => 'Thank you so much for your commitment and reliable work, {name}! We really appreciate everything you do for us.',
            'm_l_hours' => 'Hours worked', 'm_l_visits' => 'Visits', 'm_l_date' => 'Transfer on', 'm_l_pay' => 'Payment',
            'm_btn' => 'View my hours', 'm_regards' => 'Kind regards',
            'm_rem_subj' => 'Quick reminder: hours for {monat}', 'm_rem_intro' => '{monat} is almost over. Please check that all your hours are recorded – thank you!',
            'm_rem_sofar' => 'Recorded so far', 'm_rem_btn' => 'Check my hours',
            'm_la_subj' => 'Your salary certificate {jahr}', 'm_la_intro' => 'Please find attached your salary certificate (Lohnausweis) for {jahr}. You will need it for your tax return.',
            'm_la_thanks' => 'A heartfelt thank you for all your hard work throughout {jahr}, {name}! We are very happy to have you with us and look forward to the coming year together.',
            'm_la_gross' => 'Gross salary', 'm_la_net' => 'Net salary (item 11)', 'm_la_hours' => 'Hours worked this year',
            'receipt' => 'Receipt (photo or PDF)', 'receipt_req' => 'Please upload a receipt for the expenses (photo or PDF).', 'receipt_have' => 'Receipt', 'receipt_keep' => 'Receipt saved – upload again only if needed', 'report' => 'Working hours as PDF',
            'receipt_type' => 'Only photos (JPG, PNG, HEIC) or PDF up to 12 MB.',
            'exp_report' => 'Expense report',
            'drop_title' => 'Drop your receipt here', 'drop_sub' => 'Photo or PDF', 'drop_pick' => 'Choose file', 'drop_cam' => 'Take photo',
        ],
        'pt' => [
            'title' => 'As minhas horas', 'hello' => 'Olá', 'new' => 'Registar horas', 'edit' => 'Alterar registo',
            'quick' => 'Hoje como sempre', 'date' => 'Data', 'from' => 'Início', 'to' => 'Fim', 'pause' => 'Pausa (min.)',
            'hours' => 'ou horas', 'more' => 'Pausa, despesas, observação', 'exp' => 'Despesas CHF', 'expnote' => 'Para quê? (ex. produtos de limpeza)',
            'note' => 'Observação', 'save' => 'Guardar', 'cancel' => 'Cancelar', 'del' => 'Apagar', 'delq' => 'Apagar este registo?',
            'total' => 'Total do mês', 'h' => 'horas', 'visits' => 'Serviços', 'est' => 'Valor a pagar (aprox.)', 'none' => 'Ainda sem registos neste mês.',
            'vac_title' => 'Comunicar férias', 'vac_intro' => 'Vais de férias? Indica aqui o período – vemos logo.', 'vac_from' => 'De', 'vac_to' => 'Até', 'vac_btn' => 'Registar férias', 'vac_saved' => 'Férias registadas ({n} dias de trabalho). Boas férias!', 'vac_none' => 'Neste período não há nenhum dos teus dias de trabalho habituais.', 'vac_list' => 'Férias registadas', 'vac_delq' => 'Apagar este dia de férias?', 'vac_range' => 'Escolhe uma data de início e de fim válidas (no máximo 60 dias).', 'saved' => 'Guardado. Obrigado!', 'deleted' => 'Apagado.', 'locked' => 'Este mês já foi pago e não pode ser alterado.',
            'tooold' => 'Esta data já é demasiado antiga. Por favor fale com', 'missing' => 'Indique o início e o fim (ou as horas).',
            'future' => 'A data não pode ser no futuro.', 'slips' => 'Recibos de vencimento', 'mydocs' => 'Os meus documentos', 'la_doc' => 'Certificado de salário', 'la_older' => 'Certificados de salário anteriores', 'ct_doc' => 'Contrato de trabalho', 'paid' => 'pago', 'payon' => 'pagamento em',
            'tab_add' => 'Registar', 'tab_month' => 'Mês', 'tab_vac' => 'Ausências', 'abs_title' => 'Comunicar ausência', 'abs_intro' => 'Férias, doença ou acidente? Indica aqui o período – vemos logo.', 'k_ferien' => 'Férias', 'k_krank' => 'Doença', 'k_unfall' => 'Acidente', 'abs_doc' => 'Atestado médico (opcional)', 'abs_doc_hint' => 'Foto ou PDF. Também o podes enviar mais tarde: escolhe o mesmo período e carrega só o atestado.', 'abs_btn' => 'Registar', 'abs_saved' => '{kind}: {n} dias de trabalho registados.', 'abs_well' => 'As melhoras!', 'abs_doc_saved' => 'Atestado médico enviado. Obrigado!', 'abs_list' => 'Ausências registadas', 'abs_delq' => 'Apagar este dia?', 'abs_range' => 'Escolhe uma data de início e de fim válidas (no máximo 60 dias, não mais de 60 dias atrás).', 'abs_doctype' => 'Carrega uma foto ou um PDF.', 'doc_arzt' => 'Atestado médico', 'abs_drop' => 'Arrasta o atestado para aqui', 'exp_st_pending' => 'em análise', 'exp_st_approved' => 'aprovado', 'exp_st_rejected' => 'recusado', 'm_exp_ok_subj' => 'Despesas aprovadas: CHF {betrag}', 'm_exp_ok' => 'As tuas despesas de {datum} no valor de CHF {betrag} ({wofuer}) foram aprovadas. Serão pagas com o salário de {monat}.', 'm_exp_no_subj' => 'Despesas não aprovadas: CHF {betrag}', 'm_exp_no' => 'Infelizmente não podemos aprovar as tuas despesas de {datum} no valor de CHF {betrag} ({wofuer}).', 'm_exp_reason' => 'Motivo', 'm_exp_fix' => 'Podes alterar o registo e enviá-lo de novo enquanto o mês não estiver pago.', 'tab_docs' => 'Documentos', 'k_month' => 'Horas este mês', 'k_pay' => 'Salário (estimativa)', 'k_next' => 'Próximas férias', 'k_last' => 'Último salário', 'no_docs' => 'Ainda não há documentos.', 'help' => 'Dúvidas? Fale com', 'invalid' => 'Este link não é válido.', 'already' => 'Já existe um registo para hoje.', 'overlap' => 'Este horário sobrepõe-se a um registo existente ({zeit}).',
            'qr_title' => 'Registar horas', 'qr_scan' => 'Digitalize o código com a câmara do telemóvel.', 'qr_home' => 'Dica: adicione a página ao ecrã inicial.',
            'm_link_subj' => 'O teu link para registar as horas', 'm_link_intro' => 'Aqui está o teu link pessoal para registar as horas. Com ele registas as tuas horas, comunicas férias e encontras os teus recibos e documentos – sem palavra-passe.', 'm_link_tip' => 'Dica: abre o link no telemóvel e adiciona a página ao ecrã principal. Por favor, não partilhes o link.', 'm_link_btn' => 'Abrir a minha página', 'm_hello' => 'Olá {name},',
            'm_slip_subj' => 'O seu recibo de vencimento de {monat} {jahr}', 'm_slip_pre' => 'Valor a pagar {betrag} – PDF em anexo',
            'm_slip_intro' => 'O seu recibo de vencimento de {monat} {jahr} está pronto. Encontra-o em anexo, em PDF.',
            'm_slip_thanks' => 'Muito obrigado pela sua dedicação e pelo seu trabalho de confiança, {name}! Valorizamos muito tudo o que faz por nós.',
            'm_l_hours' => 'Horas trabalhadas', 'm_l_visits' => 'Serviços', 'm_l_date' => 'Transferência em', 'm_l_pay' => 'Valor a pagar',
            'm_btn' => 'Ver as minhas horas', 'm_regards' => 'Um abraço',
            'm_rem_subj' => 'Lembrete: horas de {monat}', 'm_rem_intro' => 'O mês de {monat} está a terminar. Por favor verifique se todas as suas horas estão registadas – obrigado!',
            'm_rem_sofar' => 'Registado até agora', 'm_rem_btn' => 'Verificar horas',
            'm_la_subj' => 'O seu certificado de salário {jahr}', 'm_la_intro' => 'Em anexo encontra o seu certificado de salário (Lohnausweis) de {jahr}. Vai precisar dele para a sua declaração de impostos.',
            'm_la_thanks' => 'Do fundo do coração, obrigado por todo o seu empenho durante o ano de {jahr}, {name}! É muito bom tê-la connosco – esperamos com alegria pelo próximo ano consigo.',
            'm_la_gross' => 'Salário bruto', 'm_la_net' => 'Salário líquido (ponto 11)', 'm_la_hours' => 'Horas trabalhadas no ano',
            'receipt' => 'Recibo (foto ou PDF)', 'receipt_req' => 'Por favor carregue o recibo das despesas (foto ou PDF).', 'receipt_have' => 'Recibo', 'receipt_keep' => 'Recibo guardado – só carregue de novo se necessário', 'report' => 'Horas trabalhadas em PDF',
            'receipt_type' => 'Apenas fotos (JPG, PNG, HEIC) ou PDF até 12 MB.',
            'exp_report' => 'Relatório de despesas',
            'drop_title' => 'Arraste o recibo para aqui', 'drop_sub' => 'Foto ou PDF', 'drop_pick' => 'Escolher', 'drop_cam' => 'Tirar foto',
        ],
    ];
    static $more = false;
    if (!$more) { $T += tr_more(); $more = true; }
    return $T[lang_ok($lang)];
}

/** Sprache, in der ein Dokument erstellt wird: gewählte Sprache (Anzeige/Viewer) oder die der Person */
function pdf_lang(?string $set = null): ?string
{
    static $l = null;
    if ($set !== null) $l = isset(LANGS[$set]) ? $set : null;
    return $l;
}
function doc_lang(?array $e): string
{
    $l = pdf_lang() ?: lang_ok($e['emp_lang'] ?? 'de');
    doc_lang_cur($l);
    return $l;
}
/** Sprache des gerade erstellten Dokuments (für Kopf, Fuss und dt()) */
function doc_lang_cur(?string $set = null): string
{
    static $l = 'de';
    if ($set !== null) $l = lang_ok($set);
    return $l;
}
/** Text eines Dokuments in seiner Sprache (Deutsch als Vorlage, {x} wird ersetzt) */
function dt(string $de, array $vars = []): string
{
    static $DE = [
        'spesen_note' => 'Spesen sind nicht AHV-pflichtig und werden mit dem Lohn des jeweiligen Monats ausbezahlt (Lohnausweis Ziffer 13.1.2).',
        'beleg_pdf' => 'Dieser Beleg liegt als {ext}-Datei vor und kann nicht eingebettet werden. Er ist in der App abrufbar: {name}',
        'fuss_nr' => 'Sozialversicherungen und Steuerabzug abgerechnet im vereinfachten Abrechnungsverfahren, SVA Zürich, Mitglied-Nr. {nr}.',
        'fuss_nr_o' => 'Sozialversicherungsbeiträge abgerechnet mit der SVA Zürich, Mitglied-Nr. {nr}.',
    ];
    $l = doc_lang_cur();
    if ($l === 'de') $s = $DE[$de] ?? $de;
    else {
        $L = pdf_labels($l); $W = doc_words()[$l] ?? [];
        $s = $L[$de] ?? $W[$de] ?? null;
        if ($s === null && str_starts_with($de, 'Auslagen ') && isset($L['Auslagen'])) $s = $L['Auslagen'] . substr($de, 8);
        $s ??= $DE[$de] ?? $de;
    }
    return $vars ? fill($s, $vars) : $s;
}
/** Monat und Wochentag in der Dokumentsprache */
function dt_month(int $m): string { $n = month_name($m, doc_lang_cur()); return doc_lang_cur() === 'de' ? $n : mb_strtoupper(mb_substr($n, 0, 1)) . mb_substr($n, 1); }
function dt_wd(int $n): string { return WEEKDAYS[doc_lang_cur()][$n] ?? WD_DE[$n]; }

function pdf_labels(string $lang): array
{
    if ($lang === 'de') return [];
    $L = [
        'en' => ['Lohnabrechnung' => 'Payslip', 'Lohnperiode' => 'Pay period', 'AHV-Nummer' => 'AHV no.', 'Arbeitsstunden' => 'Hours worked',
                 'Zahltag' => 'Pay date', 'Lohnart' => 'Item', 'Basis' => 'Base', 'Prozent' => '%', 'Menge' => 'Qty', 'Betrag CHF' => 'Amount CHF',
                 'Bruttolohn' => 'Gross salary', 'Total Abzüge' => 'Total deductions', 'Nettolohn' => 'Net salary', 'Spesen total' => 'Total expenses',
                 'Auszahlung' => 'Payment', 'Überweisung am' => 'Transfer on', 'Arbeitszeiten' => 'Working hours', 'Einsätze' => 'Visits',
                 'Stundenlohn' => 'Hourly wage', 'Ferienvergütung' => 'Holiday pay', 'AHV/IV/EO-Beitrag' => 'AHV/IV/EO contribution',
                 'ALV-Beitrag' => 'Unemployment insurance', 'NBU-Beitrag' => 'Non-occupational accident ins.', 'Steuerabzug (vereinfachtes Verfahren)' => 'Tax (simplified procedure)',
                 'Spesenpauschale pro Einsatz' => 'Expense allowance per visit', 'Spesenpauschale Monat' => 'Monthly expense allowance', 'Auslagen' => 'Expenses',
                 'Zulage' => 'Allowance', 'Abzug' => 'Deduction', 'Spesen' => 'Expenses', 'Total' => 'Total',
                 'Lohnfortzahlung Krankheit' => 'Sick pay', 'Feiertagsvergütung' => 'Public holiday pay', 'Lohnfortzahlung Unfall' => 'Accident pay', 'Absenzen' => 'Absences',
                 'Krankheit' => 'Illness', 'Unfall' => 'Accident', 'Ferien' => 'Holiday',
                 'fuss' => 'Social security and tax settled in the simplified procedure (SVA Zürich).'],
        'pt' => ['Lohnabrechnung' => 'Recibo de vencimento', 'Lohnperiode' => 'Período', 'AHV-Nummer' => 'N.º AVS', 'Arbeitsstunden' => 'Horas trabalhadas',
                 'Zahltag' => 'Data de pagamento', 'Lohnart' => 'Rubrica', 'Basis' => 'Base', 'Prozent' => '%', 'Menge' => 'Quant.', 'Betrag CHF' => 'Valor CHF',
                 'Bruttolohn' => 'Salário bruto', 'Total Abzüge' => 'Total de deduções', 'Nettolohn' => 'Salário líquido', 'Spesen total' => 'Total de despesas',
                 'Auszahlung' => 'Valor a pagar', 'Überweisung am' => 'Transferência em', 'Arbeitszeiten' => 'Horas trabalhadas', 'Einsätze' => 'Serviços',
                 'Stundenlohn' => 'Salário por hora', 'Ferienvergütung' => 'Compensação de férias', 'AHV/IV/EO-Beitrag' => 'Contribuição AVS/AI/APG',
                 'ALV-Beitrag' => 'Contribuição AD (desemprego)', 'NBU-Beitrag' => 'Seguro acidentes não profissionais', 'Steuerabzug (vereinfachtes Verfahren)' => 'Imposto (procedimento simplificado)',
                 'Spesenpauschale pro Einsatz' => 'Ajuda de custo por serviço', 'Spesenpauschale Monat' => 'Ajuda de custo mensal', 'Auslagen' => 'Despesas',
                 'Zulage' => 'Subsídio', 'Abzug' => 'Dedução', 'Spesen' => 'Despesas', 'Total' => 'Total',
                 'Lohnfortzahlung Krankheit' => 'Salário em caso de doença', 'Feiertagsvergütung' => 'Compensação de feriados', 'Lohnfortzahlung Unfall' => 'Salário em caso de acidente', 'Absenzen' => 'Ausências',
                 'Krankheit' => 'Doença', 'Unfall' => 'Acidente', 'Ferien' => 'Férias',
                 'fuss' => 'Contribuições sociais e imposto liquidados no procedimento simplificado (SVA Zürich).'],
    ];
    $L += pdf_labels_more();
    return $L[$lang] ?? [];
}

function fill(string $tpl, array $vars): string
{
    $r = [];
    foreach ($vars as $k => $v) $r['{' . $k . '}'] = (string)$v;
    return strtr($tpl, $r);
}
