<?php $this->layout_file = APP_ROOT . '/view/_layout/texas.php'; ?>
<h1>Bring in your products</h1>
<p class="lede">Export your product list from Square, Clover or another register as a CSV file, then choose it here.</p>
<form class="narrow" enctype="multipart/form-data" method="post"><?php require __DIR__ . '/_csrf.php'; ?>
<label for="file">CSV file</label><input accept=".csv,text/csv" id="file" name="file" required type="file">
<p>We bring in names, prices, categories, barcodes, SKUs and counts. Products already here are left alone. Nothing new can be sold until you say whether it contains hemp.</p>
<button>Bring them in</button> <a href="/texas/stock">Back to stock</a></form>
