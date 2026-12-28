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

class Texas extends \OpenTHC\Controller\Base
{
	const STOCK = <<<SQL
	SELECT f.id, f.guid, f.product_name, f.product_type_name, f.qty, f.sell, f.product_id, t.lot_code, t.coa_url, t.d9_pct, t.thca_pct, t.thc_mg_container, t.delta8_added, t.recalled_at
	FROM inventory_full f LEFT JOIN texas_lot t ON t.inventory_id = f.id
	WHERE f.license_id = :l0
	SQL;

	private function page($RES, $view, $title, $data = [])
	{
		$data['Page'] = [ 'title' => $title ];
		return $RES->write( $this->render("texas/$view.php", $data) );
	}

	private function hold() : bool
	{
		return (bool)(\OpenTHC\Config::get('texas/hold_federal') ?? true);
	}

	function today($REQ, $RES, $ARG)
	{
		$dbc = $this->_container->DB;
		$tz = $_SESSION['Company']['tz'];
		$arg = [ ':l0' => $_SESSION['License']['id'], ':tz' => $tz, ':d0' => Rule::today() ];

		$data = [];
		$data['pay'] = $dbc->fetchAll(<<<SQL
		SELECT coalesce(meta->'_POST'->>'payment_type', 'cash') AS type, count(*) AS c, sum(full_price) AS total, sum(full_price - base_price) AS tax
		FROM b2c_sale WHERE license_id = :l0 AND (created_at AT TIME ZONE :tz)::date = :d0::date GROUP BY 1 ORDER BY 1
		SQL, $arg);
		$data['stopped'] = $dbc->fetchOne(<<<SQL
		SELECT count(*) FROM texas_sale_check
		WHERE license_id = :l0 AND b2c_sale_id IS NULL AND (created_at AT TIME ZONE :tz)::date = :d0::date
		SQL, $arg);

		$data['fix'] = [];
		foreach ($dbc->fetchAll(self::STOCK . ' AND f.qty > 0 ORDER BY f.product_name', [ ':l0' => $_SESSION['License']['id'] ]) as $rec) {
			$stop = Rule::checkLot($rec['lot_code'] ? $rec : null, $this->hold());
			if ($stop) {
				$data['fix'][] = [ 'id' => $rec['id'], 'name' => $rec['product_name'], 'stop' => $stop ];
			}
		}
		return $this->page($RES, 'today', 'Today', $data);
	}

	function stock($REQ, $RES, $ARG)
	{
		$dbc = $this->_container->DB;
		$data = [ 'hold' => $this->hold() ];
		$data['list'] = $dbc->fetchAll(self::STOCK . ' ORDER BY f.product_name, f.guid', [ ':l0' => $_SESSION['License']['id'] ]);
		$data['type_list'] = $dbc->fetchAll('SELECT name FROM product_type ORDER BY name');
		$data['edit'] = [];
		foreach ($data['list'] as $rec) {
			if ($rec['id'] === ($_GET['id'] ?? '')) {
				$data['edit'] = $rec;
			}
		}
		return $this->page($RES, 'stock', 'Stock', $data);
	}

	function stock_post($REQ, $RES, $ARG)
	{
		if ( ! hash_equals($_SESSION['csrf'] ?? '-', $_POST['csrf'] ?? '')) {
			Session::flash('fail', 'That page was out of date. Try again.');
			return $RES->withRedirect('/texas/stock');
		}
		$dbc = $this->_container->DB;
		$l0 = $_SESSION['License']['id'];
		$id = $_POST['id'] ?? '';
		$old = $id ? $dbc->fetchRow(self::STOCK . ' AND f.id = :i0', [ ':l0' => $l0, ':i0' => $id ]) : [];
		if ($id && empty($old['id'])) {
			Session::flash('fail', 'That product isn’t in this shop.');
			return $RES->withRedirect('/texas/stock');
		}

		if (in_array($_POST['a'] ?? '', [ 'recall', 'recall-undo' ]) && $id) {
			$dbc->query('UPDATE texas_lot SET recalled_at = ' . ('recall' === $_POST['a'] ? 'now()' : 'NULL') . ' WHERE inventory_id = :i0', [ ':i0' => $id ]);
			Session::flash('info', 'recall' === $_POST['a'] ? 'Recalled. The register won’t sell this lot.' : 'Recall removed.');
			return $RES->withRedirect('/texas/stock');
		}

		$num = fn($k) => is_numeric($_POST[$k] ?? '') && $_POST[$k] >= 0 ? $_POST[$k] : null;
		$name = trim($_POST['name'] ?? '');
		$type = trim($_POST['type'] ?? '') ?: 'Other';
		$lot = trim($_POST['lot_code'] ?? '');
		$coa = trim($_POST['coa_url'] ?? '');
		$bad = [];
		if ('' === $name) { $bad[] = 'Add a product name'; }
		if ('' === $lot) { $bad[] = 'Add the lot number'; }
		if (null === $num('qty')) { $bad[] = 'Add how many you have'; }
		if ( ! $num('sell')) { $bad[] = 'Add a price'; }
		if ($coa && ! preg_match('#^https?://#i', $coa)) { $bad[] = 'The lab report link must start with https://'; }
		if ($bad) {
			Session::flash('fail', implode('. ', $bad) . '.');
			return $RES->withRedirect('/texas/stock' . ($id ? "?id=$id" : ''));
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
				'lot_code' => $lot, 'coa_url' => $coa ?: null, 'd9_pct' => $num('d9_pct'), 'thca_pct' => $num('thca_pct'),
				'thc_mg_container' => $num('thc_mg_container'), 'delta8_added' => empty($_POST['delta8_added']) ? 'f' : 't',
			];
			if ($id) {
				$dbc->update('product', [ 'name' => $name, 'product_type_id' => $t0 ], [ 'id' => $old['product_id'] ]);
				$dbc->update('inventory', $inv, [ 'id' => $id ]);
			} else {
				$id = ULID::create();
				$p0 = ULID::create();
				$dbc->insert('product', [ 'id' => $p0, 'license_id' => $l0, 'product_type_id' => $t0, 'name' => $name ]);
				$dbc->insert('inventory', $inv + [ 'id' => $id, 'license_id' => $l0, 'product_id' => $p0 ]);
			}
			if ($dbc->fetchOne('SELECT id FROM texas_lot WHERE inventory_id = :i0', [ ':i0' => $id ])) {
				$dbc->update('texas_lot', $fact, [ 'inventory_id' => $id ]);
			} else {
				$dbc->insert('texas_lot', $fact + [ 'id' => ULID::create(), 'inventory_id' => $id ]);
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
		$arg = [ ':l0' => $_SESSION['License']['id'], ':tz' => $_SESSION['Company']['tz'] ];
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
