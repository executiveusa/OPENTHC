#!/usr/bin/env php
<?php
/**
 * Set up one shop, or a demo shop with --demo.
 *   SMOKE_ADMIN_PASS=... SMOKE_PIN=123456 php bin/setup.php --name="My Shop" --email=me@example.com --dshs=12345 --state-tax=6.25 --local-tax=2
 *
 * SPDX-License-Identifier: MIT
 */

use Edoceo\Radix\ULID;

if ( ! is_file(dirname(__DIR__) . '/etc/config.php')) {
	copy(dirname(__DIR__) . '/etc/config-standalone.php', dirname(__DIR__) . '/etc/config.php');
}
require_once(dirname(__DIR__) . '/boot.php');

$opt = getopt('', [ 'demo', 'name:', 'email:', 'dshs:', 'cashier:', 'state-tax:', 'local-tax:' ]);
$pass = getenv('SMOKE_ADMIN_PASS');
$pin = getenv('SMOKE_PIN');
if (empty($opt['name']) || empty($opt['email']) || strlen((string)$pass) < 10 || ! preg_match('/^\d{6,8}$/', (string)$pin)) {
	fwrite(STDERR, "Needs --name and --email, plus SMOKE_ADMIN_PASS (10 or more characters) and SMOKE_PIN (6 to 8 digits)\n");
	exit(1);
}

require_once(__DIR__ . '/migrate.php');
if ($dbc->fetchOne('SELECT count(*) FROM auth_company')) {
	fwrite(STDERR, "This database already has a shop\n");
	exit(1);
}

$dbc->query('BEGIN');
$c0 = ULID::create(); $l0 = ULID::create(); $u0 = ULID::create();
$dbc->insert('auth_company', [ 'id' => $c0, 'name' => $opt['name'], 'cre' => 'usa-tx', 'dsn' => 'main' ]);
$dbc->insert('license', [ 'id' => $l0, 'company_id' => $c0, 'name' => $opt['name'], 'code' => $opt['dshs'] ?? '', 'guid' => $opt['dshs'] ?? '', 'type' => 'Retail', 'flag' => 0x01000000 ]);
$dbc->insert('auth_contact', [ 'id' => $u0, 'company_id' => $c0, 'username' => strtolower($opt['email']), 'password' => password_hash($pass, PASSWORD_DEFAULT), 'meta' => json_encode([ 'role' => 'owner', 'code_hash' => password_hash($pin, PASSWORD_DEFAULT) ]) ]);
$dbc->insert('contact', [ 'id' => $u0, 'guid' => $u0, 'type' => 'EMPLOYEE', 'stat' => 200, 'fullname' => $opt['cashier'] ?? 'Owner' ]);
$dbc->query('INSERT INTO base_option (key, val) VALUES (:k0, :v0), (:k1, :v1), (\'texas/discount_max\', \'20\'), (\'texas/hold_federal\', \'true\')', [
	':k0' => "/$l0/b2c-item-price-adjust/010PENTHC00BIPA0SST03Q484J", ':v0' => json_encode(floatval($opt['state-tax'] ?? 6.25)),
	':k1' => "/$l0/b2c-item-price-adjust/010PENTHC00BIPA0CIT5H9S6T3", ':v1' => json_encode(floatval($opt['local-tax'] ?? 2)),
]);

if (isset($opt['demo'])) {
	// Sample products, not real ones
	$list = [
		[ 'CBD muscle balm', 'Topicals', 32, 24, 'B-1182', 1, 0, 0, 0, 0, 0 ],
		[ 'CBD tincture, 30 ml', 'Tinctures', 45, 18, 'T-3307', 1, 0.01, 0, 0.3, 0, 0 ],
		[ 'CBD tincture, new delivery', 'Tinctures', 45, 12, 'T-3391', 0, null, null, null, 0, 0 ],
		[ 'CBD sleep capsules', 'Capsules', 38, 20, 'C-5521', 1, 0, 0, 0, 0, 1 ],
		[ 'Glass water pipe', 'Glass', 59.99, 6, 'GL-100', null, null, null, null, 0, 0 ],
		[ 'Rolling papers', 'Papers', 2.99, 140, 'RP-20', null, null, null, null, 0, 0 ],
		[ 'Delta-9 gummies, 10 pack', 'Edibles', 24, 40, 'G-2206', 1, 0.2, 0, 100, 0, 0 ],
		[ 'THCA flower, 3.5 g', 'Flower', 40, 15, 'F-0419', 1, 0.2, 22, 680, 0, 0 ],
		[ 'Delta-8 gummies', 'Edibles', 28, 10, 'D-7730', 1, 0.1, 0, 250, 1, 0 ],
	];
	$type = [];
	foreach ($list as [$name, $kind, $sell, $qty, $lot, $coa, $d9, $thca, $mg, $d8, $recall]) {
		if (empty($type[$kind])) {
			$type[$kind] = ULID::create();
			$dbc->insert('product_type', [ 'id' => $type[$kind], 'name' => $kind ]);
		}
		$p0 = ULID::create(); $i0 = ULID::create();
		$dbc->insert('product', [ 'id' => $p0, 'license_id' => $l0, 'product_type_id' => $type[$kind], 'name' => $name, 'has_hemp' => null === $coa ? 'f' : 't', 'barcode' => '0000' . sprintf('%08d', crc32($lot) % 100000000) ]);
		$dbc->insert('inventory', [ 'id' => $i0, 'guid' => $lot, 'license_id' => $l0, 'product_id' => $p0, 'qty' => $qty, 'sell' => $sell ]);
		if (null === $coa) {
			continue;
		}
		$dbc->insert('texas_lot', [ 'id' => ULID::create(), 'inventory_id' => $i0, 'lot_code' => $lot, 'coa_url' => $coa ? "https://example.com/$lot.pdf" : null, 'coa_expires' => $coa ? date('Y-m-d', strtotime('+6 months')) : null, 'd9_pct' => $d9, 'thca_pct' => $thca, 'thc_mg_container' => $mg, 'delta8_added' => $d8 ? 't' : 'f', 'recalled_at' => $recall ? date('c') : null ]);
	}
}
$dbc->query('COMMIT');
echo "Ready. Sign in as {$opt['email']}\n";
