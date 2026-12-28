<?php $this->layout_file = APP_ROOT . '/view/_layout/texas.php'; ?>
<div class="cols"><form method="post"><h1>Add someone</h1><?php require __DIR__ . '/_csrf.php'; ?>
<label for="name">Name</label><input id="name" name="name" maxlength="80" required>
<label for="code">Register code, 6 to 8 digits</label><input autocomplete="off" id="code" inputmode="numeric" name="code" pattern="\d{6,8}" required type="password">
<label class="tick"><input name="owner" type="checkbox" value="1"> Can also see stock, refunds and settings</label>
<button name="a" value="add">Add</button></form>
<section><h2>Who can use the register</h2><ul class="lots">
<?php foreach ($data['list'] as $p) { $on = 200 == $p['stat']; ?>
<li><div><b><?= __h($p['fullname']) ?></b><span><?= $on ? ('owner' === $p['role'] ? 'Everything' : 'Register only') : 'Turned off' ?></span></div>
<form method="post" class="row"><?php require __DIR__ . '/_csrf.php'; ?><input name="id" type="hidden" value="<?= __h($p['id']) ?>"><?php if ($on) { ?><input aria-label="New code for <?= __h($p['fullname']) ?>" autocomplete="off" inputmode="numeric" name="code" placeholder="New code" type="password"><button class="plain" name="a" value="code">Change code</button><?php } if ( ! $p['signs_in']) { ?><button class="plain" name="a" value="<?= $on ? 'off' : 'on' ?>"><?= $on ? 'Turn off' : 'Turn on' ?></button><?php } ?></form></li>
<?php } ?></ul></section></div>
