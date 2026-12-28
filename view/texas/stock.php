<?php
$this->layout_file = APP_ROOT . '/view/_layout/texas.php';
$e = $data['edit'];
$n = fn($x) => rtrim(rtrim(number_format((float)$x, 4, '.', ''), '0'), '.');
$v = fn($k) => __h($e[$k] ?? '');
$f = fn($k) => isset($e[$k]) ? $n($e[$k]) : '';
$hemp = $e['has_hemp'] ?? null;
$tab = [ '' => 'All', 'new' => 'Hemp or not', 'fix' => 'Can’t be sold', 'low' => '3 or fewer' ];
?>
<div class="cols<?= $e ? '' : ' list-first' ?>">
<form method="post" action="/texas/stock" class="edit" enctype="multipart/form-data"><h1><?= $e ? 'Change this product' : 'Add a product' ?></h1><?php require __DIR__ . '/_csrf.php'; ?><input name="id" type="hidden" value="<?= $v('id') ?>">
<label for="name">Product</label><input id="name" name="name" required maxlength="160" value="<?= $v('product_name') ?>">
<label for="type">Kind</label><input id="type" name="type" list="types" maxlength="60" value="<?= $v('product_type_name') ?>"><datalist id="types"><?php foreach ($data['type_list'] as $t) { printf('<option value="%s">', __h($t['name'])); } ?></datalist>
<div class="two"><div><label for="sell">Price</label><input id="sell" name="sell" required inputmode="decimal" value="<?= $v('sell') ?>"></div><div><label for="qty">How many</label><input id="qty" name="qty" required inputmode="decimal" value="<?= $f('qty') ?>"></div></div>
<label for="code">Barcode</label><input id="code" name="barcode" maxlength="64" value="<?= $v('barcode') ?>" onkeydown="if('Enter'===event.key)event.preventDefault()">
<fieldset><legend>Does it contain hemp, CBD or THC?</legend>
<label class="tick"><input type="radio" name="has_hemp" value="yes" required<?= true === $hemp ? ' checked' : '' ?>> Yes</label>
<label class="tick"><input type="radio" name="has_hemp" value="no"<?= false === $hemp ? ' checked' : '' ?>> No</label></fieldset>
<div class="lab"><label for="lot">Lot number</label><input id="lot" name="lot_code" maxlength="64" value="<?= $v('guid') ?>">
<label for="cf">Lab report, as a PDF or photo</label><input accept="application/pdf,image/jpeg,image/png" id="cf" name="coa_file" type="file"><?php if ( ! empty($e['coa_file'])) { ?><p><a href="/texas/coa?id=<?= $v('id') ?>">See the one on file</a></p><?php } ?>
<label for="coa">Or a link to it</label><input id="coa" name="coa_url" type="url" value="<?= $v('coa_url') ?>">
<label for="cx">Date the lab report expires</label><input id="cx" name="coa_expires" type="date" value="<?= $v('coa_expires') ?>">
<p>Copy these from the lab report. If it says none was found, enter 0.</p>
<div class="two"><div><label for="d9">Delta-9 THC, %</label><input id="d9" name="d9_pct" inputmode="decimal" value="<?= $f('d9_pct') ?>"></div><div><label for="thca">THCA, %</label><input id="thca" name="thca_pct" inputmode="decimal" value="<?= $f('thca_pct') ?>"></div></div>
<label for="mg">Total THC in the whole package, mg</label><input id="mg" name="thc_mg_container" inputmode="decimal" value="<?= $f('thc_mg_container') ?>">
<label class="tick"><input name="delta8_added" type="checkbox" value="1"<?= empty($e['delta8_added']) ? '' : ' checked' ?>> Made with delta-8</label></div>
<button name="a" value="save">Save</button> <?php if ($e) { ?><a href="/texas/stock">Cancel</a><?php } ?>
</form>
<section><div class="acts"><form method="get" action="/texas/stock"><input name="show" type="hidden" value="<?= __h($data['show']) ?>"><label for="q">Find a product</label><input id="q" name="q" type="search" value="<?= __h($data['q']) ?>"></form><a class="btn-go" href="/texas/import">Bring in a list</a></div>
<p class="tabs"><?php foreach ($tab as $k => $t) { printf('<a href="/texas/stock?show=%s"%s>%s, %d</a> ', $k, $k === $data['show'] ? ' aria-current="page"' : '', $t, $data['count'][$k]); } ?></p>
<?php if ('new' === $data['show'] && $data['list']) { ?>
<form method="post" action="/texas/stock"><?php require __DIR__ . '/_csrf.php'; ?>
<p>Tick products, then say what they are. Anything with hemp, CBD or THC in it needs lab results.</p>
<label class="tick"><input type="checkbox" onchange="this.form.querySelectorAll('[name=&quot;pick[]&quot;]').forEach(x=>x.checked=this.checked)"> Tick all <?= count($data['list']) ?></label>
<ul class="lots pick"><?php foreach ($data['list'] as $r) { printf('<li><label class="tick"><input name="pick[]" type="checkbox" value="%s"> <span>%s<small>%s, $%s</small></span></label></li>', __h($r['id']), __h($r['product_name']), __h($r['product_type_name']), number_format($r['sell'], 2)); } ?></ul>
<div class="stick"><button name="a" value="hemp-no">No hemp in these</button> <button class="plain" name="a" value="hemp-yes">These contain hemp</button></div></form>
<?php } else { ?>
<ul class="lots">
<?php foreach ($data['list'] as $r) { ?>
<li class="<?= $r['stop'] ? 'no' : 'ok' ?>"><div><a href="/texas/stock?id=<?= __h($r['id']) ?>"><?= __h($r['product_name']) ?></a><span><?= __h($r['guid']) ?>, <?= $n($r['qty']) ?> left, $<?= number_format($r['sell'], 2) ?></span><strong><?= $r['stop'] ? __h(implode('. ', $r['stop'])) : 'OK to sell' ?></strong></div>
<?php if ($r['has_hemp']) { ?><form method="post" action="/texas/stock"><?php require __DIR__ . '/_csrf.php'; ?><input name="id" type="hidden" value="<?= __h($r['id']) ?>"><button class="plain" name="a" value="<?= $r['recalled_at'] ? 'recall-undo' : 'recall' ?>"><?= $r['recalled_at'] ? 'Undo recall' : 'Recall' ?></button></form><?php } ?></li>
<?php } ?>
</ul>
<?php } if ($data['more']) { printf('<p>%d more. Search to find them.</p>', $data['more']); } if (empty($data['list'])) { echo '<p>Nothing here.</p>'; } ?></section></div>
