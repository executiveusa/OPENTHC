<?php
$this->layout_file = APP_ROOT . '/view/_layout/texas.php';
use OpenTHC\POS\Texas;
$e = $data['edit'];
$v = fn($k) => __h(isset($e[$k]) && is_numeric($e[$k]) && ! in_array($k, [ 'lot_code', 'product_name', 'sell' ]) ? rtrim(rtrim($e[$k], '0'), '.') ?: '0' : ($e[$k] ?? ''));
$csrf = sprintf('<input name="csrf" type="hidden" value="%s">', __h($_SESSION['csrf']));
?>
<div class="cols">
<form method="post" action="/texas/stock"><h1><?= $e ? 'Change this product' : 'Add a product' ?></h1><?= $csrf ?><input name="id" type="hidden" value="<?= __h($e['id'] ?? '') ?>">
<label for="name">Product</label><input id="name" name="name" required maxlength="120" value="<?= $v('product_name') ?>">
<label for="type">Kind</label><input id="type" name="type" list="types" maxlength="60" value="<?= $v('product_type_name') ?>"><datalist id="types"><?php foreach ($data['type_list'] as $t) { printf('<option value="%s">', __h($t['name'])); } ?></datalist>
<div class="two"><div><label for="sell">Price</label><input id="sell" name="sell" required inputmode="decimal" value="<?= $v('sell') ?>"></div><div><label for="qty">How many</label><input id="qty" name="qty" required inputmode="decimal" value="<?= $v('qty') ?>"></div></div>
<label for="lot">Lot number</label><input id="lot" name="lot_code" required maxlength="64" value="<?= $v('lot_code') ?>">
<label for="coa">Link to the lab report</label><input id="coa" name="coa_url" type="url" value="<?= $v('coa_url') ?>">
<p>Copy these from the lab report. If it says none was found, enter 0.</p>
<div class="two"><div><label for="d9">Delta-9 THC, %</label><input id="d9" name="d9_pct" inputmode="decimal" value="<?= $v('d9_pct') ?>"></div><div><label for="thca">THCA, %</label><input id="thca" name="thca_pct" inputmode="decimal" value="<?= $v('thca_pct') ?>"></div></div>
<label for="mg">Total THC in the whole package, mg</label><input id="mg" name="thc_mg_container" inputmode="decimal" value="<?= $v('thc_mg_container') ?>">
<label class="tick"><input name="delta8_added" type="checkbox" value="1"<?= empty($e['delta8_added']) ? '' : ' checked' ?>> Made with delta-8</label>
<button name="a" value="save">Save</button> <?php if ($e) { ?><a href="/texas/stock">Cancel</a><?php } ?>
</form>
<section><h2><?= count($data['list']) ?> in stock</h2><ul class="lots">
<?php foreach ($data['list'] as $r) {
	$stop = Texas::checkLot($r['lot_code'] ? $r : null, $data['hold']); ?>
<li class="<?= $stop ? 'no' : 'ok' ?>"><div><a href="/texas/stock?id=<?= __h($r['id']) ?>"><?= __h($r['product_name']) ?></a><span><?= __h($r['guid']) ?>, <?= rtrim(rtrim($r['qty'], '0'), '.') ?: 0 ?> left, $<?= number_format($r['sell'], 2) ?></span><strong><?= $stop ? __h(implode('. ', $stop)) : 'OK to sell' ?></strong></div>
<form method="post" action="/texas/stock"><?= $csrf ?><input name="id" type="hidden" value="<?= __h($r['id']) ?>"><button class="plain" name="a" value="<?= $r['recalled_at'] ? 'recall-undo' : 'recall' ?>"><?= $r['recalled_at'] ? 'Undo recall' : 'Recall' ?></button></form></li>
<?php } ?>
</ul></section></div>
