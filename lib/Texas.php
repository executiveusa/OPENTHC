<?php
/**
 * Texas consumable hemp checks
 *
 * 25 TAC 300, rules in force March 31, 2026. Not legal advice.
 * Every check fails closed: a missing fact stops the sale.
 *
 * SPDX-License-Identifier: MIT
 */

namespace OpenTHC\POS;

use Edoceo\Radix\ULID;

class Texas
{
	const CRE = 'usa-tx';
	const THC_LIMIT = 0.3;         // percent total delta-9 THC, dry weight
	const FEDERAL_LIMIT_MG = 0.4;  // mg total THC per container, federal, from Dec 11, 2026

	static function applies() : bool
	{
		return self::CRE === ($_SESSION['cre']['id'] ?? '') || ! empty(\OpenTHC\Config::get('texas/enabled'));
	}

	static function today() : string
	{
		return (new \DateTime('now', new \DateTimeZone($_SESSION['Company']['tz'] ?? 'America/Chicago')))->format('Y-m-d');
	}

	/**
	 * Accepts YYYY-MM-DD or MM/DD/YYYY, returns YYYY-MM-DD or null
	 */
	static function date($x) : ?string
	{
		$x = trim((string)$x);
		foreach (['Y-m-d', 'm/d/Y'] as $f) {
			$d = \DateTime::createFromFormat('!' . $f, $x);
			if ($d && $d->format($f) === $x) {
				return $d->format('Y-m-d');
			}
		}
		return null;
	}

	static function checkBuyer($dob, $expires, string $today) : array
	{
		$dob = self::date($dob);
		$expires = self::date($expires);
		if (empty($dob) || empty($expires)) {
			return ['The ID must show a birth date and an expiry date'];
		}
		$stop = [];
		if ($expires < $today) {
			$stop[] = 'This ID has expired';
		}
		$turns21 = sprintf('%04d%s', substr($dob, 0, 4) + 21, substr($dob, 4));
		if ($turns21 > $today) {
			$stop[] = 'Under 21';
		}
		return $stop;
	}

	static function totalThc($thca, $d9) : float
	{
		return (0.877 * $thca) + $d9;
	}

	/**
	 * @param array|null $lot a texas_lot record
	 */
	static function checkLot($lot, bool $hold_federal = true) : array
	{
		if (empty($lot)) {
			return ['No Texas lot record'];
		}
		$stop = [];
		if ($lot['recalled_at']) {
			$stop[] = 'This lot was recalled';
		}
		if (empty($lot['coa_url']) && empty($lot['coa_file'])) {
			$stop[] = 'No lab report on file';
		} elseif (empty($lot['coa_expires'])) {
			$stop[] = 'Add the date the lab report expires';
		} elseif ($lot['coa_expires'] < self::today()) { // 25 TAC 300.301: an expired report isn't valid
			$stop[] = 'The lab report has expired';
		}
		if ($lot['delta8_added']) {
			$stop[] = 'Delta-8 is a controlled substance in Texas';
		}
		if ( ! is_numeric($lot['d9_pct']) || ! is_numeric($lot['thca_pct']) || ! is_numeric($lot['thc_mg_container'])) {
			$stop[] = 'Lab results are missing';
			return $stop;
		}
		if (self::totalThc($lot['thca_pct'], $lot['d9_pct']) > self::THC_LIMIT) {
			$stop[] = sprintf('Total THC is over %s%%', self::THC_LIMIT);
		}
		if ($hold_federal && $lot['thc_mg_container'] > self::FEDERAL_LIMIT_MG) {
			$stop[] = sprintf('Over the federal limit of %s mg THC per container', self::FEDERAL_LIMIT_MG);
		}
		return $stop;
	}

	/**
	 * The owner's setting. On unless they turned it off.
	 */
	static function holdFederal($dbc) : bool
	{
		return 'false' !== $dbc->fetchOne("SELECT val::text FROM base_option WHERE key = 'texas/hold_federal'");
	}

	static function checkProduct($has_hemp, $lot, bool $hold_federal = true) : array
	{
		if (null === $has_hemp) {
			return ['Say whether it contains hemp'];
		}
		return $has_hemp ? self::checkLot($lot, $hold_federal) : [];
	}

	static function checkInventory($dbc, string $id) : array
	{
		$rec = $dbc->fetchRow('SELECT p.has_hemp, t.*, EXISTS (SELECT 1 FROM texas_lot_file x WHERE x.inventory_id = i.id AND x.lot_code = t.lot_code) AS coa_file FROM inventory i JOIN product p ON p.id = i.product_id LEFT JOIN texas_lot t ON t.inventory_id = i.id WHERE i.id = :i0', [ ':i0' => $id ]);
		return self::checkProduct($rec['has_hemp'] ?? null, empty($rec['lot_code']) ? null : $rec, self::holdFederal($dbc));
	}

	/**
	 * Everything that stops this cart from being sold
	 */
	static function checkCart($dbc, $Cart, string $today) : array
	{
		$id = $Cart->id_check ?? null;
		if (empty($id) || $id->date !== $today) {
			$stop = ['Check an ID first'];
		} else {
			$stop = self::checkBuyer($id->dob, $id->expires, $today);
		}

		foreach ($Cart->item_list as $item) {
			if (floatval($item->unit_count) <= 0) {
				continue;
			}
			foreach (self::checkInventory($dbc, $item->id) as $why) {
				$stop[] = sprintf('%s: %s', $item->name ?? $item->id, $why);
			}
		}
		return $stop;
	}

	/**
	 * Log a check, stopped or not. Birth dates stay out of the log.
	 */
	static function log($dbc, array $stop, $b2c_sale_id = null) : void
	{
		$dbc->insert('texas_sale_check', [
			'id' => ULID::create(),
			'license_id' => $_SESSION['License']['id'],
			'contact_id' => $_SESSION['pos-terminal-contact'] ?? $_SESSION['Contact']['id'],
			'b2c_sale_id' => $b2c_sale_id,
			'stop_list' => json_encode($stop),
		]);
	}
}
