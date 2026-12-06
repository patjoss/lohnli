<?php
page_head('Mitarbeitende', 'people');
?>
<div class="page-head">
  <div class="grow"><h1>Mitarbeitende</h1><p class="sub">Stammdaten, Lohn, Arbeitszeiten und QR-Code pro Person</p></div>
  <a class="btn pri" href="?p=person&id=0"><?= icon('plus') ?> Person hinzufügen</a>
</div>
<?php $nInactive = count(array_filter($EMPS, fn($e) => !$e['active'])); ?>
<?php if ($EMPS): ?>
<div class="people-tools">
  <div class="list-search grow"><?= icon('search', 18) ?><input type="search" id="peopleSearch" placeholder="Suchen: Name, Ort, Tätigkeit, AHV-Nr., E-Mail …" autocomplete="off"><span class="small mut" id="peopleCount"></span></div>
  <label class="switch"<?= $nInactive ? '' : ' title="Keine inaktiven Personen"' ?>><input type="checkbox" id="showInactive"<?= $nInactive ? '' : ' disabled' ?>><span class="track"></span><span>Inaktive anzeigen (<?= $nInactive ?>)</span></label>
</div>
<?php endif; ?>
<div class="people-cards" id="peopleCards">
<?php foreach ($EMPS as $e): $ps = mb_strtolower(implode(' ', [$e['emp_name'], $e['emp_job'], $e['emp_city'], $e['emp_ahv'], $e['emp_email'], $e['active'] ? 'aktiv' : 'inaktiv'])); ?>
  <a class="pcard" data-s="<?= h($ps) ?>" data-active="<?= $e['active'] ? 1 : 0 ?>"<?= $e['active'] ? '' : ' hidden' ?> href="?p=person&id=<?= $e['id'] ?>" style="--c:<?= h($e['color']) ?>;color:inherit;text-decoration:none<?= $e['active'] ? '' : ';opacity:.6' ?>">
    <div class="person"><?= avatar($e, 46) ?><div style="flex:1"><b><?= h($e['emp_name']) ?></b><span class="mut"><?= h($e['emp_job']) ?><?= $e['emp_city'] ? ' · ' . h($e['emp_city']) : '' ?></span></div><?= $e['active'] ? '' : '<span class="chip">inaktiv</span>' ?></div>
    <div class="nums">
      <div><b>CHF <?= chf((float)emp_at($e)['rate_hour']) ?></b><span>pro Stunde</span></div>
      <div><b><?= h(LANGS[$e['emp_lang']] ?? $e['emp_lang']) ?></b><span>Sprache</span></div>
    </div>
  </a>
<?php endforeach; ?>
</div>
<div class="card empty" id="peopleEmpty" hidden>Keine Person gefunden.</div>
<?php page_foot();
