<?php
/**
 * Check the customer's ID before anything else
 *
 * SPDX-License-Identifier: MIT
 */
$this->layout_file = sprintf('%s/view/_layout/html-pos.php', APP_ROOT);
?>
<form action="/pos/checkout/open" autocomplete="off" class="id-check" id="id-form" method="post">
	<h1>Check the ID</h1>
	<p>Scan the barcode on the back, or type both dates from the card.</p>
	<label for="scan">Scan here</label>
	<textarea autofocus class="form-control" id="scan" rows="2" spellcheck="false"></textarea>
	<div class="two">
		<div><label for="dob">Birth date</label><input class="form-control" id="dob" inputmode="numeric" name="dob" placeholder="MM/DD/YYYY" required></div>
		<div><label for="expires">ID expires</label><input class="form-control" id="expires" inputmode="numeric" name="expires" placeholder="MM/DD/YYYY" required></div>
	</div>
	<p>Check that the photo matches. We don’t save the birth date or the ID number with the sale.</p>
	<button class="btn btn-lg btn-primary">Check and start the sale</button>
</form>
<script>
// US licenses print MMDDYYYY after DBB (birth) and DBA (expiry). The scan box is never sent.
document.querySelector('#scan').addEventListener('input', function() {
	var d = [ 'DBB', 'DBA' ].map(k => (this.value.match(new RegExp(k + '(\\d{2})(\\d{2})(\\d{4})')) || []).slice(1).join('/'));
	if (d[0] && d[1]) {
		document.querySelector('#dob').value = d[0];
		document.querySelector('#expires').value = d[1];
		this.value = '';
		document.querySelector('#id-form button').focus();
	}
});
</script>
