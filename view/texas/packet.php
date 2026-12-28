<?php $this->layout_file = APP_ROOT . '/view/_layout/texas.php'; ?>
<h1>Records for your bank</h1>
<p class="lede">One download with your registration, products, lab reports, sales and ID checks. Use it when a bank or card company asks for paperwork.</p>
<?php if ($data['fix']) { ?><h2>Fix these first</h2><ul class="fix"><?php foreach ($data['fix'] as $x) { printf('<li><b>%s</b></li>', __h($x)); } ?></ul><p><a href="/texas/stock?show=fix">Go to stock</a> or <a href="/texas/settings">settings</a>. You can still make the packet. It will show what’s missing.</p><?php } ?>
<?php if ($data['over_federal']) { ?><p class="note"><?= $data['over_federal'] ?> <?= 1 === $data['over_federal'] ? 'product is' : 'products are' ?> over the federal THC limit, and the packet says so. Talk to a lawyer before you send it.</p><?php } ?>
<form class="narrow" method="post"><?php require __DIR__ . '/_csrf.php'; ?>
<label for="to">Who is it for?</label><input id="to" maxlength="120" name="recipient" required>
<fieldset><legend>Sales to show</legend><?php foreach ([ 3, 6, 12 ] as $m) { printf('<label class="tick"><input type="radio" name="months" value="%d"%s> %d months</label>', $m, 6 === $m ? ' checked' : '', $m); } ?></fieldset>
<label class="tick"><input name="true" required type="checkbox" value="1"> What I entered matches my lab reports and my registration</label>
<button>Download the packet</button></form>
<p>Most banks also ask for things this can’t make: your formation papers, tax ID, owner’s ID and bank statements.</p>
<?php if ($data['past']) { ?><h2>Packets you’ve made</h2><div class="scroll"><table><tr><th>Date</th><th>For</th><th>Made by</th><th>File check (SHA-256)</th></tr><?php foreach ($data['past'] as $p) { printf('<tr><td>%s</td><td>%s</td><td>%s</td><td><code>%s</code></td></tr>', __h($p['at']), __h($p['recipient']), __h($p['who']), __h(substr($p['sha256'], 0, 16))); } ?></table></div><?php } ?>
