<?php
$this->layout_file = APP_ROOT . '/view/_layout/texas.php';
$name = [ 'cash' => 'Cash', 'card' => 'Card', 'transfer' => 'Zelle or bank transfer' ];
$sum = array_sum(array_column($data['pay'], 'total'));
?>
<h1>$<?= number_format($sum, 2) ?> today</h1>
<p class="lede"><?= array_sum(array_column($data['pay'], 'c')) ?> sold, <?= intval($data['stopped']) ?> stopped. <?= __h($_SESSION['License']['name']) ?>.</p>
<a class="btn-go" href="/pos">Open the register</a>
<?php if ($data['pay']) { ?>
<table><tr><th>Paid by</th><th class="n">Sales</th><th class="n">Tax</th><th class="n">Total</th></tr>
<?php foreach ($data['pay'] as $p) { printf('<tr><td>%s</td><td class="n">%d</td><td class="n">$%s</td><td class="n">$%s</td></tr>', __h($name[$p['type']] ?? $p['type']), $p['c'], number_format($p['tax'], 2), number_format($p['total'], 2)); } ?>
</table>
<?php } ?>
<h2>Can’t be sold yet</h2>
<?php if (empty($data['fix'])) { echo '<p>Everything in stock passes the checks.</p>'; } else { echo '<ul class="fix">'; foreach ($data['fix'] as $f) { printf('<li><a href="/texas/stock?id=%s">%s</a><span>%s</span></li>', __h($f['id']), __h($f['name']), __h(implode('. ', $f['stop']))); } echo '</ul>'; } ?>
