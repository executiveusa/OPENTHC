<?php
// Sends every request to main.php, for bin/serve.sh
$root = dirname(__DIR__) . '/webroot';
$file = realpath($root . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
if ($file && str_starts_with($file, "$root/") && is_file($file) && ! str_ends_with($file, '.php')) {
	return false;
}
chdir($root);
require "$root/main.php";
