<?php
$this->layout_file = APP_ROOT . '/view/_layout/texas.php';
$name = [ 'cash' => 'Cash', 'card' => 'Card', 'transfer' => 'Zelle or bank transfer' ];
$m = fn($x) => ($x < 0 ? '-$' : '$') . number_format(abs($x), 2);
$net = array_sum(array_map(fn($p) => $p['sold'] - $p['back'], $data['pay']));
$cash = 0;
foreach ($data['pay'] as $p) { if ('cash' === $p['type']) { $cash = $p['sold'] - $p['back']; } }
?>
<h1><?= $m($net) ?> <?= $data['is_today'] ? 'today' : 'on ' . date('M j', strtotime($data['day'])) ?></h1>
<p class="lede"><?= count($data['sale_list']) ?> sold, <?= intval($data['stopped']) ?> stopped. <?= __h($_SESSION['License']['name']) ?>.</p>
<div class="acts"><a class="btn-go" href="/pos">Open the register</a><form method="get"><label for="d">Another day</label><input id="d" name="d" type="date" value="<?= __h($data['day']) ?>" onchange="this.form.submit()"></form></div>
<?php if ($data['fix']) { ?><p class="note"><a href="/texas/stock?show=fix"><?= $data['fix'] ?> <?= 1 === $data['fix'] ? 'product' : 'products' ?> can’t be sold yet</a></p><?php } ?>
<?php if ($data['backup_late']) { ?><p class="note">No backup since <?= __h($data['backup_late']) ?>. Call us today.</p><?php } ?>
<?php if ($data['pay']) { ?>
<div class="scroll"><table><tr><th>Paid by</th><th class="n">Sales</th><th class="n">Sold</th><th class="n">Refunded</th><th class="n">Tax collected</th><th class="n">Total</th></tr>
<?php foreach ($data['pay'] as $p) { printf('<tr><td>%s</td><td class="n">%d</td><td class="n">%s</td><td class="n">%s</td><td class="n">%s</td><td class="n"><b>%s</b></td></tr>', $name[$p['type']], $p['c'], $m($p['sold']), $m($p['back']), $m($p['tax']), $m($p['sold'] - $p['back'])); } ?>
</table></div>
<p>The drawer should hold <b><?= $m($cash) ?></b> more than it started with.</p>
<?php } ?>
<?php if ($data['sale_list']) { ?>
<h2>Sales</h2>
<div class="scroll"><table><tr><th>Time</th><th>Cashier</th><th>Paid by</th><th class="n">Total</th><th></th></tr>
<?php foreach ($data['sale_list'] as $s) { printf('<tr><td>%s</td><td>%s</td><td>%s</td><td class="n">%s</td><td class="n"><a href="/texas/sale?id=%s">%s</a></td></tr>', __h($s['at']), __h($s['cashier']), __h($name[$s['type']] ?? $s['type']), $m($s['full_price']), __h($s['id']), $s['back'] > 0 ? $m($s['back']) . ' refunded' : 'Open'); } ?>
</table></div>
<?php } ?>
