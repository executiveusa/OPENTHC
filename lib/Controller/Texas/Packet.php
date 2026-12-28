<?php
/**
 * The bank packet: what a bank or card processor asks a hemp shop for, taken from the register.
 * It shows problems too. A packet that hid them could mislead a bank.
 *
 * SPDX-License-Identifier: MIT
 */

namespace OpenTHC\POS\Controller\Texas;

use Edoceo\Radix\ULID;
use OpenTHC\POS\Texas;

class Packet extends Base
{
	const EXT = [ 'application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png' ];

	function __invoke($REQ, $RES, $ARG)
	{
		$data = $this->facts(12);
		$data['fix'] = $this->fix($data);
		$data['past'] = $this->_container->DB->fetchAll(<<<SQL
		SELECT to_char(k.created_at AT TIME ZONE :tz, 'Mon FMDD, YYYY') AS at, k.recipient, c.fullname AS who, k.sha256
		FROM texas_packet k LEFT JOIN contact c ON c.id = k.contact_id WHERE k.license_id = :l0 ORDER BY k.created_at DESC LIMIT 20
		SQL, [ ':l0' => $this->l0(), ':tz' => $_SESSION['Company']['tz'] ]);
		return $this->page($RES, 'packet', 'Bank packet', $data);
	}

	/**
	 * The lab report on file for one lot
	 */
	function coa($REQ, $RES, $ARG)
	{
		$rec = $this->_container->DB->fetchRow(<<<SQL
		SELECT x.lot_code, x.mime, encode(x.body, 'base64') AS body FROM texas_lot_file x JOIN inventory i ON i.id = x.inventory_id
		WHERE i.id = :i0 AND i.license_id = :l0 ORDER BY x.created_at DESC LIMIT 1
		SQL, [ ':i0' => $_GET['id'] ?? '', ':l0' => $this->l0() ]);
		if (empty($rec['mime'])) {
			return $this->back($RES, '/texas/stock', 'fail', 'No lab report file for that lot.');
		}
		return $RES->withHeader('content-type', $rec['mime'])
			->withHeader('content-disposition', sprintf('attachment; filename="%s.%s"', $this->slug($rec['lot_code']), self::EXT[$rec['mime']]))
			->write(base64_decode($rec['body']));
	}

	function post($REQ, $RES, $ARG)
	{
		$url = '/texas/packet';
		if ( ! $this->formOK()) {
			return $RES->withRedirect($url);
		}
		$to = mb_substr(trim($_POST['recipient'] ?? ''), 0, 120);
		$months = intval($_POST['months'] ?? 0);
		if ('' === $to || ! in_array($months, [ 3, 6, 12 ])) {
			return $this->back($RES, $url, 'fail', 'Say who it’s for and how many months to show.');
		}
		if (empty($_POST['true'])) {
			return $this->back($RES, $url, 'fail', 'Read it over and confirm that what you entered is true.');
		}

		$dbc = $this->_container->DB;
		$data = $this->facts($months);
		$data['recipient'] = $to;
		$data['who'] = $dbc->fetchOne('SELECT fullname FROM contact WHERE id = :i0', [ ':i0' => $_SESSION['pos-terminal-contact'] ?? $_SESSION['Contact']['id'] ]);

		$tmp = tempnam(sys_get_temp_dir(), 'packet');
		$zip = new \ZipArchive();
		$zip->open($tmp, \ZipArchive::OVERWRITE);
		$pdf = new \OpenTHC\POS\PDF\BankPacket();
		$zip->addFromString('Bank packet.pdf', $pdf->build($data));
		foreach ($data['product_list'] as $p) {
			if ( ! $p['coa_file']) {
				continue;
			}
			$x = $dbc->fetchRow("SELECT mime, encode(body, 'base64') AS body FROM texas_lot_file WHERE inventory_id = :i0 AND lot_code = :g0 ORDER BY created_at DESC LIMIT 1", [ ':i0' => $p['id'], ':g0' => $p['guid'] ]);
			$zip->addFromString(sprintf('Lab reports/%s %s.%s', $this->slug($p['guid']), $this->slug($p['product_name']), self::EXT[$x['mime']]), base64_decode($x['body']));
		}
		$zip->close();
		$body = file_get_contents($tmp);
		unlink($tmp);

		$dbc->insert('texas_packet', [
			'id' => ULID::create(), 'license_id' => $this->l0(), 'contact_id' => $_SESSION['pos-terminal-contact'] ?? $_SESSION['Contact']['id'],
			'recipient' => $to, 'month_count' => $months, 'over_federal' => $data['over_federal'], 'sha256' => hash('sha256', $body),
		]);
		return $RES->withHeader('content-type', 'application/zip')
			->withHeader('content-disposition', sprintf('attachment; filename="bank-packet-%s.zip"', Texas::today()))
			->write($body);
	}

	private function slug(string $x) : string
	{
		return trim(mb_substr(preg_replace('/[^A-Za-z0-9 ._-]+/', '', $x), 0, 60), ' .') ?: 'report';
	}

	/**
	 * What to sort out before sending it
	 */
	private function fix(array $d) : array
	{
		$n = [ 'mark' => 0, 'file' => 0, 'texas' => 0 ];
		foreach ($d['product_list'] as $p) {
			$n['mark'] += null === $p['has_hemp'] ? 1 : 0;
			$n['file'] += $p['has_hemp'] && ! $p['coa_file'] ? 1 : 0;
			$n['texas'] += $p['has_hemp'] && $p['texas'] ? 1 : 0;
		}
		$s = fn($n, $a, $b) => $n ? [ sprintf(1 === $n ? $a : $b, $n) ] : [];
		return array_merge(
			$d['shop']['legal_name'] && $d['shop']['address'] && $d['shop']['dshs_expires'] ? [] : [ 'Add the legal name, address and registration date in Settings' ],
			$s($n['mark'], '%d product isn’t marked hemp or not', '%d products aren’t marked hemp or not'),
			$s($n['file'], '%d hemp product has no lab report file', '%d hemp products have no lab report file'),
			$s($n['texas'], '%d hemp product fails a Texas check', '%d hemp products fail a Texas check')
		);
	}

	private function facts(int $months) : array
	{
		$dbc = $this->_container->DB;
		$tz = $_SESSION['Company']['tz'];
		$from = (new \DateTime(substr(Texas::today(), 0, 7) . '-01'))->modify(sprintf('-%d months', $months - 1))->format('Y-m-d');
		$arg = [ ':l0' => $this->l0(), ':tz' => $tz, ':d0' => $from ];
		$Company = new \OpenTHC\Company($dbc, $_SESSION['Company']);
		$shop = $dbc->fetchRow('SELECT name, code FROM license WHERE id = :l0', [ ':l0' => $this->l0() ]);
		foreach ([ 'legal_name', 'address', 'dshs_expires' ] as $k) {
			$shop[$k] = $Company->getOption("texas/$k") ?: '';
		}
		$data = [ 'shop' => $shop, 'from' => $from, 'months' => $months, 'hold_federal' => Texas::holdFederal($dbc), 'over_federal' => 0 ];

		$data['product_list'] = $dbc->fetchAll(<<<SQL
		SELECT * FROM (
			SELECT f.id, f.product_name, f.guid, f.qty, f.has_hemp, t.lot_code, t.coa_url, t.coa_expires, t.d9_pct, t.thca_pct, t.thc_mg_container, t.delta8_added, t.recalled_at,
				EXISTS (SELECT 1 FROM texas_lot_file x WHERE x.inventory_id = f.id AND x.lot_code = f.guid) AS coa_file,
				(SELECT coalesce(sum(s.unit_count - coalesce((SELECT sum(r.unit_count) FROM texas_refund_item r WHERE r.b2c_sale_item_id = s.id), 0)), 0)
					FROM b2c_sale_item s JOIN b2c_sale b ON b.id = s.b2c_sale_id
					WHERE s.inventory_id = f.id AND (b.created_at AT TIME ZONE :tz)::date >= :d0::date) AS sold
			FROM inventory_full f LEFT JOIN texas_lot t ON t.inventory_id = f.id WHERE f.license_id = :l0
		) q WHERE qty > 0 OR sold > 0 ORDER BY has_hemp DESC NULLS FIRST, product_name, guid
		SQL, $arg);
		foreach ($data['product_list'] as &$p) {
			$p['texas'] = Texas::checkProduct($p['has_hemp'], $p['lot_code'] ? $p : null, false);
			$p['federal'] = null; // unknown, or not hemp
			if ($p['has_hemp'] && is_numeric($p['thc_mg_container'])) {
				$p['federal'] = $p['thc_mg_container'] <= Texas::FEDERAL_LIMIT_MG;
			}
			$data['over_federal'] += false === $p['federal'] ? 1 : 0;
		}
		unset($p);

		$data['month_list'] = $dbc->fetchAll(<<<SQL
		WITH m AS (SELECT generate_series(:d0::date, (now() AT TIME ZONE :tz)::date, interval '1 month')::date AS m),
		s AS (
			SELECT date_trunc('month', created_at AT TIME ZONE :tz)::date AS m, count(*) AS c, sum(full_price) AS sold,
				sum(full_price) FILTER (WHERE coalesce(meta->'_POST'->>'payment_type', 'cash') = 'cash') AS cash,
				sum(full_price) FILTER (WHERE meta->'_POST'->>'payment_type' = 'card') AS card,
				sum(full_price) FILTER (WHERE meta->'_POST'->>'payment_type' = 'transfer') AS transfer
			FROM b2c_sale WHERE license_id = :l0 GROUP BY 1
		), h AS (
			SELECT date_trunc('month', b.created_at AT TIME ZONE :tz)::date AS m, sum(i.full_price) AS hemp
			FROM b2c_sale b JOIN b2c_sale_item i ON i.b2c_sale_id = b.id JOIN inventory v ON v.id = i.inventory_id JOIN product p ON p.id = v.product_id
			WHERE b.license_id = :l0 AND p.has_hemp GROUP BY 1
		), r AS (
			SELECT date_trunc('month', k.created_at AT TIME ZONE :tz)::date AS m, sum(x.amount) AS back
			FROM texas_refund k JOIN texas_refund_item x ON x.texas_refund_id = k.id WHERE k.license_id = :l0 GROUP BY 1
		)
		SELECT to_char(m.m, 'Mon YYYY') AS month, coalesce(s.c, 0) AS c, coalesce(s.sold, 0) AS sold, coalesce(s.cash, 0) AS cash, coalesce(s.card, 0) AS card,
			coalesce(s.transfer, 0) AS transfer, coalesce(h.hemp, 0) AS hemp, coalesce(r.back, 0) AS back
		FROM m LEFT JOIN s USING (m) LEFT JOIN h USING (m) LEFT JOIN r USING (m) ORDER BY m.m
		SQL, $arg);

		$data['stop_list'] = [];
		$data['stopped'] = 0;
		foreach ($dbc->fetchAll('SELECT stop_list FROM texas_sale_check WHERE license_id = :l0 AND b2c_sale_id IS NULL AND (created_at AT TIME ZONE :tz)::date >= :d0::date', $arg) as $x) {
			$data['stopped']++;
			foreach (array_unique(array_map(fn($w) => preg_replace('/^.*: /', '', $w), json_decode($x['stop_list'], true))) as $why) {
				$data['stop_list'][$why] = ($data['stop_list'][$why] ?? 0) + 1;
			}
		}
		arsort($data['stop_list']);
		return $data;
	}
}
