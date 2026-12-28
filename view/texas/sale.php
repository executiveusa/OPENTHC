<?php
$this->layout_file = APP_ROOT . '/view/_layout/texas.php';
$s = $data['sale'];
$name = [ 'cash' => 'Cash', 'card' => 'Card', 'transfer' => 'Zelle or bank transfer' ];
$n = fn($x) => rtrim(rtrim(number_format($x, 3, '.', ''), '0'), '.');
$left = array_sum(array_map(fn($x) => $x['unit_count'] - $x['back_count'], $data['line_list']));
?>
<h1>$<?= number_format($s['full_price'], 2) ?></h1>
<p class="lede"><?= __h($s['at']) ?>. <?= __h($s['cashier']) ?>. <?= __h($name[$s['payment_type']] ?? $s['payment_type']) ?>.<?= $s['discount_pct'] > 0 ? ' ' . $n($s['discount_pct']) . '% off.' : '' ?></p>
<a class="btn-go" href="/pos/checkout/receipt?a=pdf&amp;s=<?= __h($s['id']) ?>" target="_blank" rel="noopener">Print the receipt again</a>
<form method="post"><?php require __DIR__ . '/_csrf.php'; ?><input name="id" type="hidden" value="<?= __h($s['id']) ?>">
<div class="scroll"><table><tr><th>Product</th><th>Lot</th><th class="n">Sold</th><th class="n">Paid</th><th class="n">Returned</th><?= $left ? '<th class="n">Give back</th>' : '' ?></tr>
<?php foreach ($data['line_list'] as $x) { $can = $x['unit_count'] - $x['back_count']; ?>
<tr><td><?= __h($x['name']) ?></td><td><?= __h($x['lot']) ?></td><td class="n"><?= $n($x['unit_count']) ?></td><td class="n">$<?= number_format($x['full_price'], 2) ?></td><td class="n"><?= $n($x['back_count']) ?></td><?php if ($left) { ?><td class="n"><?php if ($can > 0) { ?><input class="few" aria-label="How many <?= __h($x['name']) ?> to give back" name="count[<?= __h($x['id']) ?>]" type="number" min="0" max="<?= $n($can) ?>" step="any" value="0"><?php } ?></td><?php } ?></tr>
<?php } ?></table></div>
<?php if ($left) { ?>
<div class="narrow"><h2>Refund</h2>
<label for="reason">Why</label><input id="reason" name="reason" maxlength="200" required>
<fieldset><legend>Money goes back by</legend><?php foreach ($name as $k => $v) { printf('<label class="tick"><input type="radio" name="payment_type" value="%s"%s> %s</label>', $k, $k === $s['payment_type'] ? ' checked' : '', $v); } ?></fieldset>
<label class="tick"><input name="restock" type="checkbox" value="1"> Unopened, so put it back in stock</label>
<button>Refund</button></div>
<?php } ?></form>
<?php if ($data['refund_list']) { ?><h2>Refunded</h2><ul class="fix"><?php foreach ($data['refund_list'] as $r) { printf('<li><b>$%s</b><span>%s. %s. %s. %s</span></li>', number_format($r['amount'], 2), __h($r['at']), __h($r['who']), __h($name[$r['payment_type']]), __h($r['reason'])); } ?></ul><?php } ?>
