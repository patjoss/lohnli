<?php
page_head('Protokoll', 'log');
?>
<div class="page-head"><div class="grow"><h1>Protokoll</h1><p class="sub">Die letzten 300 Ereignisse</p></div></div>
<div class="card"><div class="table-wrap"><table>
  <tr><th>Zeit</th><th>Wer</th><th>Ereignis</th></tr>
  <?php foreach (db()->query('SELECT * FROM log ORDER BY id DESC LIMIT 300') as $r): ?>
  <tr><td class="small mut nowrap"><?= h(date('d.m.Y H:i', strtotime($r['at']))) ?></td><td class="small nowrap"><?= h($r['who']) ?></td><td class="small"><?= h($r['what']) ?></td></tr>
  <?php endforeach; ?>
</table></div></div>
<?php page_foot();
