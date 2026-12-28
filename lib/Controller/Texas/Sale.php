<?php
/**
 * One sale, and its refunds
 *
 * SPDX-License-Identifier: MIT
 */

namespace OpenTHC\POS\Controller\Texas;

use Edoceo\Radix\ULID;

class Sale extends Base
{
	const LINES = <<<SQL
	SELECT s.id, s.inventory_id, s.unit_count, s.unit_price, s.full_price, s.full_price - s.base_price AS tax, i.guid AS lot, p.name,
		coalesce((SELECT sum(r.unit_count) FROM texas_refund_item r WHERE r.b2c_sale_item_id = s.id), 0) AS back_count,
		coalesce((SELECT sum(r.amount) FROM texas_refund_item r WHERE r.b2c_sale_item_id = s.id), 0) AS back_amount,
		coalesce((SELECT sum(r.tax) FROM texas_refund_item r WHERE r.b2c_sale_item_id = s.id), 0) AS back_tax
	FROM b2c_sale_item s JOIN inventory i ON i.id = s.inventory_id JOIN product p ON p.id = i.product_id
	WHERE s.b2c_sale_id = :s0 ORDER BY s.id
	SQL;

	function __invoke($REQ, $RES, $ARG)
	{
		$dbc = $this->_container->DB;
		$sale = $dbc->fetchRow(<<<SQL
		SELECT s.id, to_char(s.created_at AT TIME ZONE :tz, 'Mon FMDD, YYYY FMHH12:MI AM') AS at, s.full_price, c.fullname AS cashier,
			coalesce(s.meta->'_POST'->>'payment_type', 'cash') AS payment_type, s.meta->'Cart'->>'discount_pct' AS discount_pct
		FROM b2c_sale s LEFT JOIN contact c ON c.id = s.contact_id WHERE s.id = :s0 AND s.license_id = :l0
		SQL, [ ':s0' => $_GET['id'] ?? '', ':l0' => $this->l0(), ':tz' => $_SESSION['Company']['tz'] ]);
		if (empty($sale['id'])) {
			return $this->back($RES, '/texas', 'fail', 'That sale isn’t in this shop.');
		}
		$refund_list = $dbc->fetchAll(<<<SQL
		SELECT to_char(r.created_at AT TIME ZONE :tz, 'Mon FMDD FMHH12:MI AM') AS at, r.reason, r.payment_type, c.fullname AS who, sum(x.amount) AS amount
		FROM texas_refund r JOIN texas_refund_item x ON x.texas_refund_id = r.id LEFT JOIN contact c ON c.id = r.contact_id
		WHERE r.b2c_sale_id = :s0 GROUP BY r.id, c.fullname ORDER BY r.created_at
		SQL, [ ':s0' => $sale['id'], ':tz' => $_SESSION['Company']['tz'] ]);
		return $this->page($RES, 'sale', 'Sale', [ 'sale' => $sale, 'refund_list' => $refund_list, 'line_list' => $dbc->fetchAll(self::LINES, [ ':s0' => $sale['id'] ]) ]);
	}

	function refund($REQ, $RES, $ARG)
	{
		$id = $_POST['id'] ?? '';
		$url = '/texas/sale?id=' . rawurlencode($id);
		if ( ! $this->formOK()) {
			return $RES->withRedirect($url);
		}
		$reason = trim($_POST['reason'] ?? '');
		$type = $_POST['payment_type'] ?? '';
		if ('' === $reason || ! in_array($type, [ 'cash', 'card', 'transfer' ])) {
			return $this->back($RES, $url, 'fail', 'Add a reason and how you gave the money back.');
		}

		$dbc = $this->_container->DB;
		$dbc->query('BEGIN');
		try {
			// Locks the sale, so two refunds can't both take the last item
			$sale = $dbc->fetchRow('SELECT id FROM b2c_sale WHERE id = :s0 AND license_id = :l0 FOR UPDATE', [ ':s0' => $id, ':l0' => $this->l0() ]);
			if (empty($sale['id'])) {
				throw new \DomainException('That sale isn’t in this shop.');
			}

			$restock = ! empty($_POST['restock']);
			$r0 = ULID::create();
			$sum = 0;
			$dbc->insert('texas_refund', [ 'id' => $r0, 'license_id' => $this->l0(), 'contact_id' => $_SESSION['pos-terminal-contact'] ?? $_SESSION['Contact']['id'], 'b2c_sale_id' => $id, 'payment_type' => $type, 'reason' => mb_substr($reason, 0, 200) ]);
			foreach ($dbc->fetchAll(self::LINES, [ ':s0' => $id ]) as $x) {
				$n = floatval($_POST['count'][$x['id']] ?? 0);
				if ($n <= 0) {
					continue;
				}
				$done = $x['back_count'] + $n;
				if ($done > $x['unit_count'] + 0.0001) {
					throw new \DomainException("You can’t refund more {$x['name']} than were sold.");
				}
				// Worked out on the running total, so a line refunded in parts comes to what was paid
				$amount = round($x['full_price'] * $done / $x['unit_count'], 2) - $x['back_amount'];
				$tax = round($x['tax'] * $done / $x['unit_count'], 2) - $x['back_tax'];
				$dbc->insert('texas_refund_item', [ 'id' => ULID::create(), 'texas_refund_id' => $r0, 'b2c_sale_item_id' => $x['id'], 'unit_count' => $n, 'amount' => $amount, 'tax' => $tax, 'restocked' => $restock ? 't' : 'f' ]);
				if ($restock) {
					$dbc->query('UPDATE inventory SET qty = qty + :n0 WHERE id = :i0', [ ':n0' => $n, ':i0' => $x['inventory_id'] ]);
				}
				$sum += $amount;
			}
			if ($sum <= 0) {
				throw new \DomainException('Choose what’s coming back.');
			}
			$dbc->query('COMMIT');
		} catch (\DomainException $e) {
			$dbc->query('ROLLBACK');
			return $this->back($RES, $url, 'fail', $e->getMessage());
		} catch (\Exception $e) {
			$dbc->query('ROLLBACK');
			error_log($e->getMessage());
			return $this->back($RES, $url, 'fail', 'That refund didn’t save. Try again.');
		}
		return $this->back($RES, $url, 'info', sprintf('Give back $%s.', number_format($sum, 2)));
	}
}
