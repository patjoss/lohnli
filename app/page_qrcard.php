<?php
$e = employee((int)($_GET['id'] ?? 0));
if (!$e) redirect('?p=people');
$lang = lang_ok($_GET['lang'] ?? $e['emp_lang']);
$T = tr($lang);
page_head('QR-Karte ' . emp_first($e), 'people', false);
?>
<div class="noprint btn-row" style="justify-content:center;margin-bottom:20px">
  <?php foreach (LANGS as $l => $n): ?><a class="btn sm <?= $l === $lang ? 'pri' : '' ?>" href="?p=qrcard&id=<?= $e['id'] ?>&lang=<?= $l ?>"><?= h($n) ?></a><?php endforeach; ?>
  <button class="btn sm" data-print><?= icon('print', 16) ?> Drucken</button>
</div>
<div class="qr-card" style="--c:<?= h($e['color']) ?>">
  <?= avatar($e, 54) ?>
  <h2><?= h($T['qr_title']) ?></h2>
  <div class="mut"><?= h(emp_first($e)) ?> · <?= h(setting('employer_name')) ?></div>
  <div id="qr" data-qr="<?= h(emp_url($e, $lang)) ?>" data-size="230"></div>
  <p><?= h($T['qr_scan']) ?></p>
  <p class="small mut"><?= h($T['qr_home']) ?></p>
</div>
<script src="assets/qrcode.min.js?v=1"></script>

<?php page_foot();
