#!/usr/bin/env php
<?php
/**
 * Create or update the tables. Safe to run every time.
 *
 * SPDX-License-Identifier: MIT
 */
require_once(dirname(__DIR__) . '/boot.php');

$dbc = _dbc('main');
foreach ([ 'standalone', 'texas' ] as $f) {
	foreach (explode(';', preg_replace('/--.*$/m', '', file_get_contents(APP_ROOT . "/etc/$f.sql"))) as $sql) {
		if (trim($sql)) {
			$dbc->query($sql);
		}
	}
}
echo "Tables are up to date\n";
