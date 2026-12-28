<?php
$this->layout_file = APP_ROOT . '/view/_layout/texas.php';
$v = fn($k) => __h((string)($data[$k] ?? ''));
?>
<div class="cols even"><form method="post"><h1>Shop</h1><?php require __DIR__ . '/_csrf.php'; ?>
<label for="name">Shop name</label><input id="name" name="name" required maxlength="80" value="<?= $v('name') ?>">
<label for="ln">Legal name of the business</label><input id="ln" name="legal_name" maxlength="120" value="<?= $v('legal_name') ?>">
<label for="ad">Shop address</label><input id="ad" name="address" maxlength="200" value="<?= $v('address') ?>">
<div class="two"><div><label for="code">DSHS registration number</label><input id="code" name="code" maxlength="40" value="<?= $v('code') ?>"></div><div><label for="dx">Registration expires</label><input id="dx" name="dshs_expires" type="date" value="<?= $v('dshs_expires') ?>"></div></div>
<div class="two"><div><label for="st">State sales tax, %</label><input id="st" name="state_tax" inputmode="decimal" required value="<?= $v('state_tax') ?>"></div><div><label for="lt">Local sales tax, %</label><input id="lt" name="local_tax" inputmode="decimal" required value="<?= $v('local_tax') ?>"></div></div>
<label for="dm">Biggest discount a cashier can give, %</label><input id="dm" name="discount_max" inputmode="decimal" required value="<?= $v('discount_max') ?>">
<label for="rh">Top of the receipt, such as your address and phone</label><textarea id="rh" name="receipt_head" maxlength="400" rows="3"><?= $v('receipt_head') ?></textarea>
<label for="rf">Bottom of the receipt, such as your return policy</label><textarea id="rf" name="receipt_foot" maxlength="400" rows="3"><?= $v('receipt_foot') ?></textarea>
<label class="tick"><input name="hold_federal" type="checkbox" value="1"<?= $data['hold_federal'] ? ' checked' : '' ?>> Stop products over the federal limit of 0.4 mg THC per container</label>
<p>Texas and federal limits differ. Talk to a lawyer before you turn this off.</p>
<button name="a" value="save">Save</button></form>
<form method="post"><h2>Change your password</h2><?php require __DIR__ . '/_csrf.php'; ?>
<label for="old">Current password</label><input autocomplete="current-password" id="old" name="old" required type="password">
<label for="new">New password, 10 or more characters</label><input autocomplete="new-password" id="new" minlength="10" name="new" required type="password">
<button name="a" value="password">Change password</button></form></div>
