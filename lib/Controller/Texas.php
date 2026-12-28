<?php
/**
 * The shop's own pages: today, stock and the check log
 *
 * SPDX-License-Identifier: MIT
 */

namespace OpenTHC\POS\Controller;

use Edoceo\Radix\Session;
use Edoceo\Radix\ULID;

use OpenTHC\POS\Texas as Rule;

class Texas extends Texas\Base
{
	const STOCK = <<<SQL
	SELECT f.id, f.guid, f.product_name, f.product_type_name, f.qty, f.sell, f.product_id, f.barcode, f.has_hemp, t.lot_code, t.coa_expires, EXISTS (SELECT 1 FROM texas_lot_file x WHERE x.inventory_id = f.id AND x.lot_code = t.lot_code) AS coa_file, t.coa_url, t.d9_pct, t.thca_pct, t.thc_mg_container, t.delta8_added, t.recalled_at
	FROM inventory_full f LEFT JOIN texas_lot t ON t.inventory_id = f.id
	WHERE f.license_id = :l0
	SQL;

	function today($REQ, $RES, $ARG)
	{
		$dbc = $this->_container->DB;
		$day = Rule::date($_GET['d'] ?? '') ?: Rule::today();
		$arg = [ ':l0' => $this->l0(), ':tz' => $_SESSION['Company']['tz'], ':d0' => $day ];

		$data = [ 'day' => $day, 'is_today' => $day === Rule::today() ];
		$data['sale_list'] = $dbc->fetchAll(<<<SQL
		SELECT s.id, to_char(s.created_at AT TIME ZONE :tz, 'FMHH12:MI AM') AS at, c.fullname AS cashier, s.full_price, s.full_price - s.base_price AS tax,
			coalesce(s.meta->'_POST'->>'payment_type', 'cash') AS type,
			(SELECT coalesce(sum(x.amount), 0) FROM texas_refund r JOIN texas_refund_item x ON x.texas_refund_id = r.id WHERE r.b2c_sale_id = s.id) AS back
		FROM b2c_sale s LEFT JOIN contact c ON c.id = s.contact_id
		WHERE s.license_id = :l0 AND (s.created_at AT TIME ZONE :tz)::date = :d0::date ORDER BY s.created_at DESC
		SQL, $arg);
		// Refunds count on the day the money goes back
		$refund = $dbc->fetchAll(<<<SQL
		SELECT r.payment_type AS type, sum(x.amount) AS amount, sum(x.tax) AS tax
		FROM texas_refund r JOIN texas_refund_item x ON x.texas_refund_id = r.id
		WHERE r.license_id = :l0 AND (r.created_at AT TIME ZONE :tz)::date = :d0::date GROUP BY 1
		SQL, $arg);
		$data['pay'] = [];
		foreach ([ 'cash', 'card', 'transfer' ] as $t) {
			$x = [ 'type' => $t, 'c' => 0, 'sold' => 0, 'back' => 0, 'tax' => 0 ];
			foreach ($data['sale_list'] as $rec) {
				if ($t === $rec['type']) {
					$x['c']++;
					$x['sold'] += $rec['full_price'];
					$x['tax'] += $rec['tax'];
				}
			}
			foreach ($refund as $rec) {
				if ($t === $rec['type']) {
					$x['back'] = $rec['amount'];
					$x['tax'] -= $rec['tax'];
				}
			}
			if ($x['c'] || $x['back']) {
				$data['pay'][] = $x;
			}
		}
		$data['stopped'] = $dbc->fetchOne(<<<SQL
		SELECT count(*) FROM texas_sale_check
		WHERE license_id = :l0 AND b2c_sale_id IS NULL AND (created_at AT TIME ZONE :tz)::date = :d0::date
		SQL, $arg);

		$data['fix'] = 0;
		$hold = Rule::holdFederal($dbc);
		foreach ($dbc->fetchAll(self::STOCK . ' AND f.qty > 0', [ ':l0' => $this->l0() ]) as $rec) {
			$data['fix'] += Rule::checkProduct($rec['has_hemp'], $rec['lot_code'] ? $rec : null, $hold) ? 1 : 0;
		}
		// The nightly backup writes the time it finished
		$data['backup_late'] = '';
		if (getenv('SMOKE_BACKUPS')) {
			$at = json_decode($dbc->fetchOne("SELECT val::text FROM base_option WHERE key = 'texas/backup_at'") ?: '""');
			if (strtotime($at) < time() - 129600) {
				$data['backup_late'] = $at ? date('M j', strtotime($at)) : 'this was set up';
			}
		}
		return $this->page($RES, 'today', 'Today', $data);
	}

	function stock($REQ, $RES, $ARG)
	{
		$dbc = $this->_container->DB;
		$hold = Rule::holdFederal($dbc);
		$q = trim($_GET['q'] ?? '');
		$show = $_GET['show'] ?? '';
		$data = [ 'q' => $q, 'show' => $show, 'edit' => [], 'list' => [], 'more' => 0, 'count' => [ '' => 0, 'fix' => 0, 'new' => 0, 'low' => 0 ] ];
		foreach ($dbc->fetchAll(self::STOCK . ' ORDER BY f.product_name, f.guid', [ ':l0' => $this->l0() ]) as $rec) {
			$rec['stop'] = Rule::checkProduct($rec['has_hemp'], $rec['lot_code'] ? $rec : null, $hold);
			if ($rec['id'] === ($_GET['id'] ?? '')) {
				$data['edit'] = $rec;
			}
			$in = [ '' => true, 'fix' => (bool)$rec['stop'], 'new' => null === $rec['has_hemp'], 'low' => $rec['qty'] <= 3 ];
			foreach ($in as $k => $yes) {
				$data['count'][$k] += $yes ? 1 : 0;
			}
			if (empty($in[$show]) || ('' !== $q && false === stripos("{$rec['product_name']} {$rec['guid']} {$rec['barcode']}", $q))) {
				continue;
			}
			if (count($data['list']) < 200) {
				$data['list'][] = $rec;
			} else {
				$data['more']++;
			}
		}
		$data['type_list'] = $dbc->fetchAll('SELECT name FROM product_type ORDER BY name');
		return $this->page($RES, 'stock', 'Stock', $data);
	}

	function stock_post($REQ, $RES, $ARG)
	{
		if ( ! $this->formOK()) {
			return $RES->withRedirect('/texas/stock');
		}
		$dbc = $this->_container->DB;
		$l0 = $this->l0();

		// Many at once, after an import
		if (in_array($_POST['a'] ?? '', [ 'hemp-no', 'hemp-yes' ])) {
			$n = 0;
			foreach ((array)($_POST['pick'] ?? []) as $x) {
				$n += $dbc->query('UPDATE product SET has_hemp = :h0 WHERE id = (SELECT product_id FROM inventory WHERE id = :i0 AND license_id = :l0)', [ ':h0' => 'hemp-yes' === $_POST['a'] ? 't' : 'f', ':i0' => $x, ':l0' => $l0 ]);
			}
			return $this->back($RES, '/texas/stock?show=new', 'info', 'hemp-yes' === $_POST['a'] ? "$n marked as hemp. Add their lab results before you sell them." : "$n marked as not hemp.");
		}

		$id = $_POST['id'] ?? '';
		$old = $id ? $dbc->fetchRow(self::STOCK . ' AND f.id = :i0', [ ':l0' => $l0, ':i0' => $id ]) : [];
		if ($id && empty($old['id'])) {
			Session::flash('fail', 'That product isn’t in this shop.');
			return $RES->withRedirect('/texas/stock');
		}

		if (in_array($_POST['a'] ?? '', [ 'recall', 'recall-undo' ]) && $id) {
			$dbc->query('INSERT INTO texas_lot (id, inventory_id, lot_code) VALUES (:t0, :i0, :g0) ON CONFLICT (inventory_id) DO NOTHING', [ ':t0' => ULID::create(), ':i0' => $id, ':g0' => $old['guid'] ]);
			$dbc->query('UPDATE texas_lot SET recalled_at = ' . ('recall' === $_POST['a'] ? 'now()' : 'NULL') . ' WHERE inventory_id = :i0', [ ':i0' => $id ]);
			Session::flash('info', 'recall' === $_POST['a'] ? 'Recalled. The register won’t sell this lot.' : 'Recall removed.');
			return $RES->withRedirect('/texas/stock');
		}

		$num = fn($k) => is_numeric($_POST[$k] ?? '') && $_POST[$k] >= 0 ? $_POST[$k] : null;
		$name = trim($_POST['name'] ?? '');
		$type = trim($_POST['type'] ?? '') ?: 'Other';
		$lot = trim($_POST['lot_code'] ?? '');
		$coa = trim($_POST['coa_url'] ?? '');
		$code = trim($_POST['barcode'] ?? '');
		$bad = [];
		if ('' === $name) { $bad[] = 'Add a product name'; }
		$hemp = [ 'yes' => 't', 'no' => 'f' ][$_POST['has_hemp'] ?? ''] ?? null;
		if (null === $hemp) { $bad[] = 'Say whether it contains hemp'; }
		if ('t' === $hemp && '' === $lot) { $bad[] = 'Add the lot number'; }
		if ('' === $lot) { $lot = $old['guid'] ?? 'NEW-' . substr(ULID::create(), -8); }
		if (null === $num('qty')) { $bad[] = 'Add how many you have'; }
		if ( ! $num('sell')) { $bad[] = 'Add a price'; }
		if ($coa && ! preg_match('#^https?://#i', $coa)) { $bad[] = 'The lab report link must start with https://'; }
		$exp = Rule::date($_POST['coa_expires'] ?? '');
		if ('' !== trim($_POST['coa_expires'] ?? '') && ! $exp) { $bad[] = 'Check the date the lab report expires'; }
		$file = $_FILES['coa_file'] ?? [];
		$mime = '';
		if (UPLOAD_ERR_NO_FILE !== ($file['error'] ?? UPLOAD_ERR_NO_FILE)) {
			if (UPLOAD_ERR_OK === $file['error']) {
				$mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
			}
			if ( ! isset(Texas\Packet::EXT[$mime])) { $bad[] = 'The lab report must be a PDF or a photo under 8 MB'; }
		}
		if ($bad) {
			Session::flash('fail', implode('. ', $bad) . '.');
			return $RES->withRedirect('/texas/stock' . ($id ? '?id=' . rawurlencode($id) : ''));
		}

		$dbc->query('BEGIN');
		try {
			$t0 = $dbc->fetchOne('SELECT id FROM product_type WHERE name = :n0', [ ':n0' => $type ]);
			if (empty($t0)) {
				$t0 = ULID::create();
				$dbc->insert('product_type', [ 'id' => $t0, 'name' => $type ]);
			}
			$inv = [ 'guid' => $lot, 'qty' => $num('qty'), 'sell' => $num('sell') ];
			$fact = [
				'lot_code' => $lot, 'coa_url' => $coa ?: null, 'coa_expires' => $exp ?: null, 'd9_pct' => $num('d9_pct'), 'thca_pct' => $num('thca_pct'),
				'thc_mg_container' => $num('thc_mg_container'), 'delta8_added' => empty($_POST['delta8_added']) ? 'f' : 't',
			];
			if ($id) {
				$dbc->update('product', [ 'name' => $name, 'product_type_id' => $t0, 'has_hemp' => $hemp, 'barcode' => $code ?: null ], [ 'id' => $old['product_id'] ]);
				$dbc->update('inventory', $inv, [ 'id' => $id ]);
			} else {
				$id = ULID::create();
				$p0 = ULID::create();
				$dbc->insert('product', [ 'id' => $p0, 'license_id' => $l0, 'product_type_id' => $t0, 'name' => $name, 'has_hemp' => $hemp, 'barcode' => $code ?: null ]);
				$dbc->insert('inventory', $inv + [ 'id' => $id, 'license_id' => $l0, 'product_id' => $p0 ]);
			}
			if ($dbc->fetchOne('SELECT id FROM texas_lot WHERE inventory_id = :i0', [ ':i0' => $id ])) {
				$dbc->update('texas_lot', $fact, [ 'inventory_id' => $id ]);
			} else {
				$dbc->insert('texas_lot', $fact + [ 'id' => ULID::create(), 'inventory_id' => $id ]);
			}
			if ($mime) {
				$dbc->query("INSERT INTO texas_lot_file (id, inventory_id, lot_code, mime, body) VALUES (:t0, :i0, :g0, :m0, decode(:b0, 'base64'))", [
					':t0' => ULID::create(), ':i0' => $id, ':g0' => $lot, ':m0' => $mime, ':b0' => base64_encode(file_get_contents($file['tmp_name'])),
				]);
			}
			$dbc->query('COMMIT');
			Session::flash('info', 'Saved.');
		} catch (\Exception $e) {
			$dbc->query('ROLLBACK');
			error_log($e->getMessage());
			Session::flash('fail', 'That didn’t save. Is the lot number already used?');
		}
		return $RES->withRedirect('/texas/stock');
	}

	/**
	 * Every check, for the owner or an inspector. ?csv=1 downloads all of them.
	 */
	function checks($REQ, $RES, $ARG)
	{
		$sql = <<<SQL
		SELECT to_char(k.created_at AT TIME ZONE :tz, 'YYYY-MM-DD HH24:MI') AS at, c.fullname AS cashier, k.b2c_sale_id AS sale, k.stop_list,
			(SELECT string_agg(i.guid || ' x' || trim_scale(s.unit_count), ', ') FROM b2c_sale_item s JOIN inventory i ON i.id = s.inventory_id WHERE s.b2c_sale_id = k.b2c_sale_id) AS lots,
			(SELECT full_price FROM b2c_sale b WHERE b.id = k.b2c_sale_id) AS total
		FROM texas_sale_check k LEFT JOIN contact c ON c.id = k.contact_id
		WHERE k.license_id = :l0 ORDER BY k.created_at DESC
		SQL;
		$arg = [ ':l0' => $this->l0(), ':tz' => $_SESSION['Company']['tz'] ];
		$list = $this->_container->DB->fetchAll($sql . (empty($_GET['csv']) ? ' LIMIT 200' : ''), $arg);
		foreach ($list as &$rec) {
			$rec['why'] = implode('. ', json_decode($rec['stop_list'], true));
		}
		unset($rec);
		if (empty($_GET['csv'])) {
			return $this->page($RES, 'checks', 'Checks', [ 'list' => $list ]);
		}

		$fh = fopen('php://temp', 'w+');
		fputcsv($fh, [ 'time', 'result', 'reason', 'lots', 'total', 'cashier', 'sale' ], ',', '"', '');
		$safe = fn($x) => preg_match('/^[=+\-@\t]/', (string)$x) ? "'" . $x : $x; // keep spreadsheets from running text
		foreach ($list as $r) {
			fputcsv($fh, array_map($safe, [ $r['at'], $r['sale'] ? 'sold' : 'stopped', $r['why'], $r['lots'], $r['total'], $r['cashier'], $r['sale'] ]), ',', '"', '');
		}
		rewind($fh);
		return $RES->withHeader('content-type', 'text/csv; charset=utf-8')->withHeader('content-disposition', 'attachment; filename="texas-checks.csv"')->write(stream_get_contents($fh));
	}
}
