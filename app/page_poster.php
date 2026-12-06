<?php
/** A4-Aushang für Mitarbeitende: QR-Code, Bildschirmfoto der Erfassungsseite, kurze Anleitung (alle Sprachen) */
$e = employee((int)($_GET['id'] ?? 0));
if (!$e) redirect('?p=people');
$lang = lang_ok($_GET['lang'] ?? $e['emp_lang']);
$first = emp_first($e);
$boss = setting('employer_name');
$phone = setting('employer_phone');
$P = [
    'de' => [
        'kicker' => 'Arbeitszeit erfassen', 'title' => "Hallo $first!", 'lead' => 'So trägst du deine Stunden ein – in einer Minute, direkt mit dem Handy.',
        'scan' => 'Mit der Handy-Kamera scannen', 'personal' => 'Dein persönlicher Link – bitte nicht weitergeben.',
        'steps' => [
            ['QR-Code scannen', 'Kamera öffnen, auf den Code halten und den Link antippen. Tipp: «Zum Home-Bildschirm hinzufügen» – dann ist die Seite immer da.'],
            ['«Heute wie immer» antippen', 'Hast du wie üblich gearbeitet, genügt ein Tipp – fertig.'],
            ['Andere Zeiten? Selbst eintragen', 'Datum, Beginn und Ende wählen und «Speichern». Pausen und Bemerkungen findest du unter «+».'],
            ['Auslagen mit Quittung', 'Putzmittel o. Ä. gekauft? Betrag eintragen und die Quittung fotografieren.'],
            ['Kontrollieren und fertig', 'Ende Monat siehst du alle Einträge und den ungefähren Lohn. Die Lohnabrechnung kommt per Mail und steht auch auf der Seite.'],
        ],
        'shot' => 'So sieht deine Seite aus', 'lang' => 'Die Seite gibt es auf Deutsch, Englisch, Französisch, Italienisch, Spanisch und Portugiesisch – oben rechts umschalten.',
        'help' => 'Fragen?', 'thanks' => 'Danke für deine Arbeit!',
    ],
    'en' => [
        'kicker' => 'Record your working hours', 'title' => "Hello $first!", 'lead' => 'This is how you enter your hours – in one minute, right on your phone.',
        'scan' => 'Scan with your phone camera', 'personal' => 'Your personal link – please do not share it.',
        'steps' => [
            ['Scan the QR code', 'Open the camera, point it at the code and tap the link. Tip: “Add to Home Screen” – then the page is always at hand.'],
            ['Tap “Today as usual”', 'If you worked your usual hours, one tap is all it takes.'],
            ['Different hours? Enter them', 'Choose the date, start and end, then tap “Save”. Breaks and notes are under “+”.'],
            ['Expenses with receipt', 'Bought cleaning products or similar? Enter the amount and take a photo of the receipt.'],
            ['Check – done', 'At the end of the month you see all entries and your approximate pay. The payslip comes by email and is also on the page.'],
        ],
        'shot' => 'This is what your page looks like', 'lang' => 'The page is available in German, English, French, Italian, Spanish and Portuguese – switch at the top right.',
        'help' => 'Questions?', 'thanks' => 'Thank you for your work!',
    ],
    'fr' => [
        'kicker' => 'Saisir les heures de travail', 'title' => "Bonjour $first !", 'lead' => 'Voici comment saisir tes heures – en une minute, directement sur ton téléphone.',
        'scan' => 'Scanner avec l’appareil photo du téléphone', 'personal' => 'Ton lien personnel – merci de ne pas le transmettre.',
        'steps' => [
            ['Scanner le code QR', 'Ouvre l’appareil photo, vise le code et touche le lien. Astuce : « Ajouter à l’écran d’accueil » – la page est alors toujours à portée de main.'],
            ['Toucher « Aujourd’hui comme d’habitude »', 'Si tu as travaillé comme d’habitude, un seul toucher suffit.'],
            ['Autres horaires ? Saisis-les', 'Choisis la date, le début et la fin, puis « Enregistrer ». Pauses et remarques se trouvent sous « + ».'],
            ['Frais avec justificatif', 'Tu as acheté des produits de nettoyage ? Indique le montant et photographie le justificatif.'],
            ['Vérifier – terminé', 'À la fin du mois, tu vois toutes les entrées et le salaire approximatif. La fiche de salaire arrive par e-mail et se trouve aussi sur la page.'],
        ],
        'shot' => 'Voici à quoi ressemble ta page', 'lang' => 'La page existe en allemand, anglais, français, italien, espagnol et portugais – choix en haut à droite.',
        'help' => 'Des questions ?', 'thanks' => 'Merci pour ton travail !',
    ],
    'it' => [
        'kicker' => 'Registrare le ore di lavoro', 'title' => "Ciao $first!", 'lead' => 'Ecco come registri le tue ore – in un minuto, direttamente con il telefono.',
        'scan' => 'Scansiona con la fotocamera del telefono', 'personal' => 'Il tuo link personale – per favore non inoltrarlo.',
        'steps' => [
            ['Scansionare il codice QR', 'Apri la fotocamera, inquadra il codice e tocca il link. Consiglio: «Aggiungi alla schermata Home» – così la pagina è sempre a portata di mano.'],
            ['Toccare «Oggi come sempre»', 'Se hai lavorato come al solito, basta un tocco.'],
            ['Altri orari? Registrali tu', 'Scegli data, inizio e fine e tocca «Salvare». Pause e osservazioni si trovano sotto «+».'],
            ['Spese con ricevuta', 'Hai comprato prodotti per la pulizia? Indica l’importo e fotografa la ricevuta.'],
            ['Controllare – fatto', 'A fine mese vedi tutte le registrazioni e il salario approssimativo. Il conteggio di salario arriva per e-mail ed è anche sulla pagina.'],
        ],
        'shot' => 'Ecco come appare la tua pagina', 'lang' => 'La pagina esiste in tedesco, inglese, francese, italiano, spagnolo e portoghese – scelta in alto a destra.',
        'help' => 'Domande?', 'thanks' => 'Grazie per il tuo lavoro!',
    ],
    'es' => [
        'kicker' => 'Registrar las horas de trabajo', 'title' => "¡Hola, $first!", 'lead' => 'Así registras tus horas – en un minuto, directamente con el móvil.',
        'scan' => 'Escanea con la cámara del móvil', 'personal' => 'Tu enlace personal – por favor, no lo compartas.',
        'steps' => [
            ['Escanear el código QR', 'Abre la cámara, apunta al código y toca el enlace. Consejo: «Añadir a pantalla de inicio» – así tendrás la página siempre a mano.'],
            ['Tocar «Hoy como siempre»', 'Si has trabajado como de costumbre, basta con un toque.'],
            ['¿Otro horario? Regístralo tú', 'Elige la fecha, el inicio y el fin y toca «Guardar». Las pausas y observaciones están en «+».'],
            ['Gastos con recibo', '¿Has comprado productos de limpieza? Indica el importe y haz una foto del recibo.'],
            ['Comprobar – listo', 'A final de mes ves todos los registros y el salario aproximado. La nómina llega por correo y también está en la página.'],
        ],
        'shot' => 'Así es tu página', 'lang' => 'La página está en alemán, inglés, francés, italiano, español y portugués – cambia arriba a la derecha.',
        'help' => '¿Preguntas?', 'thanks' => '¡Gracias por tu trabajo!',
    ],
    'pt' => [
        'kicker' => 'Registar horas de trabalho', 'title' => "Olá $first!", 'lead' => 'É assim que registas as tuas horas – num minuto, diretamente no telemóvel.',
        'scan' => 'Digitaliza com a câmara do telemóvel', 'personal' => 'O teu link pessoal – por favor não o partilhes.',
        'steps' => [
            ['Digitalizar o código QR', 'Abre a câmara, aponta para o código e toca no link. Dica: «Adicionar ao ecrã principal» – assim a página está sempre à mão.'],
            ['Tocar em «Hoje como sempre»', 'Se trabalhaste como de costume, basta um toque.'],
            ['Outro horário? Regista tu', 'Escolhe a data, o início e o fim e toca em «Guardar». Pausas e observações estão em «+».'],
            ['Despesas com recibo', 'Compraste produtos de limpeza ou semelhantes? Indica o valor e fotografa o recibo.'],
            ['Verificar – pronto', 'No fim do mês vês todos os registos e o valor aproximado. O recibo de vencimento chega por e-mail e está também na página.'],
        ],
        'shot' => 'Assim é a tua página', 'lang' => 'A página existe em alemão, inglês, francês, italiano, espanhol e português – muda no canto superior direito.',
        'help' => 'Dúvidas?', 'thanks' => 'Obrigado pelo teu trabalho!',
    ],
][$lang];
page_head('Aushang ' . $first, 'people', false, 'poster-body');
?>
<div class="noprint btn-row" style="justify-content:center;margin:0 0 18px">
  <?php foreach (LANGS as $l => $n): ?><a class="btn sm <?= $l === $lang ? 'pri' : '' ?>" href="?p=poster&id=<?= $e['id'] ?>&lang=<?= $l ?>"><?= h($n) ?></a><?php endforeach; ?>
  <button class="btn sm" data-print><?= icon('print', 16) ?> Drucken (A4)</button>
  <a class="btn sm ghost" href="?p=person&id=<?= $e['id'] ?>#qrsec"><?= icon('left', 16) ?> Zurück</a>
</div>
<article class="poster" style="--c:<?= h($e['color']) ?>">
  <header class="pz-head">
    <div><div class="pz-kicker"><?= h($P['kicker']) ?></div><h1><?= h($P['title']) ?></h1><p><?= h($P['lead']) ?></p></div>
    <?= avatar($e, 74) ?>
  </header>
  <div class="pz-main">
    <div class="pz-left">
      <div class="pz-qr"><div id="qr" data-qr="<?= h(emp_url($e, $lang)) ?>" data-size="220"></div><b><?= h($P['scan']) ?></b><span><?= h($P['personal']) ?></span></div>
      <ol class="pz-steps">
        <?php foreach ($P['steps'] as $i => [$t, $d]): ?><li><span><?= $i + 1 ?></span><div><b><?= h($t) ?></b><p><?= h($d) ?></p></div></li><?php endforeach; ?>
      </ol>
    </div>
    <div class="pz-right">
      <div class="pz-phone"><img src="assets/poster-<?= in_array($lang, ['de', 'en', 'pt'], true) ? $lang : 'en' ?>.jpg" alt=""></div>
      <div class="pz-cap"><?= h($P['shot']) ?></div>
      <p class="pz-note"><?= h($P['lang']) ?></p>
    </div>
  </div>
  <footer class="pz-foot">
    <div><b><?= h($P['help']) ?></b> <?= h($boss) ?><?= $phone ? ' · ' . h($phone) : '' ?></div>
    <div class="pz-thanks"><?= h($P['thanks']) ?> ♥</div>
  </footer>
</article>
<script src="assets/qrcode.min.js?v=1"></script>

<?php page_foot();
