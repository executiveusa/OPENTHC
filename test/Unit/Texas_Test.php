<?php
/**
 * Texas checks. The database test runs when OPENTHC_TEXAS_TEST_DSN is set.
 *
 * SPDX-License-Identifier: MIT
 */

namespace OpenTHC\POS\Test\Unit;

use OpenTHC\POS\Texas;

class Texas_Test extends \PHPUnit\Framework\TestCase
{
	const TODAY = '2026-12-28';

	private function lot(array $x = []) : array
	{
		return array_merge([
			'lot_code' => 'A1', 'coa_url' => 'https://example.com/a1.pdf', 'coa_expires' => '2099-01-01', 'd9_pct' => '0.1000', 'thca_pct' => '0.0000',
			'thc_mg_container' => '0.000', 'delta8_added' => false, 'recalled_at' => null,
		], $x);
	}

	function test_buyer()
	{
		$this->assertSame([], Texas::checkBuyer('12/28/2005', '2027-01-01', self::TODAY));
		$this->assertSame(['Under 21'], Texas::checkBuyer('2005-12-29', '2027-01-01', self::TODAY));
		$this->assertSame(['This ID has expired'], Texas::checkBuyer('1980-01-01', '12/27/2026', self::TODAY));
		$this->assertNotEmpty(Texas::checkBuyer('', '2027-01-01', self::TODAY));
		$this->assertNotEmpty(Texas::checkBuyer('02/30/1980', '2027-01-01', self::TODAY));
	}

	function test_lot()
	{
		$this->assertSame([], Texas::checkLot($this->lot()));
		$this->assertSame([], Texas::checkLot($this->lot(['d9_pct' => '0.3000'])));
		$this->assertNotEmpty(Texas::checkLot(null));
		foreach ([ ['thca_pct' => '22'], ['delta8_added' => true], ['recalled_at' => '2026-12-01'], ['coa_url' => ''], ['coa_expires' => null], ['coa_expires' => '2026-01-01'], ['d9_pct' => null], ['thc_mg_container' => null] ] as $bad) {
			$this->assertCount(1, Texas::checkLot($this->lot($bad)), json_encode($bad));
		}
	}

	function test_federal_limit_is_the_owners_choice()
	{
		$lot = $this->lot(['thc_mg_container' => '100']);
		$this->assertCount(1, Texas::checkLot($lot));
		$this->assertSame([], Texas::checkLot($lot, false));
	}

	function test_cart_against_database()
	{
		$dsn = getenv('OPENTHC_TEXAS_TEST_DSN');
		if (empty($dsn)) {
			$this->markTestSkipped('OPENTHC_TEXAS_TEST_DSN is not set');
		}
		$dbc = new \Edoceo\Radix\DB\SQL($dsn);
		foreach ([ 'standalone', 'texas' ] as $f) {
			foreach (explode(';', preg_replace('/--.*$/m', '', file_get_contents(dirname(__DIR__, 2) . "/etc/$f.sql"))) as $sql) {
				if (trim($sql)) {
					$dbc->query($sql);
				}
			}
		}
		$dbc->query("TRUNCATE auth_company, license, product_type, product, inventory, b2c_sale CASCADE");
		$dbc->insert('license', [ 'id' => 'L1', 'name' => 'Test' ]);
		$dbc->insert('product_type', [ 'id' => 'T1', 'name' => 'Test' ]);
		foreach ([ 'GOOD' => 't', 'BAD' => 't', 'NOLOT' => 't', 'GLASS' => 'f', 'NEW' => null ] as $id => $hemp) {
			$dbc->insert('product', [ 'id' => "P-$id", 'license_id' => 'L1', 'product_type_id' => 'T1', 'name' => $id, 'has_hemp' => $hemp ]);
			$dbc->insert('inventory', [ 'id' => $id, 'guid' => $id, 'license_id' => 'L1', 'product_id' => "P-$id", 'qty' => 5, 'sell' => 1 ]);
		}
		$dbc->query('DELETE FROM texas_lot');
		$dbc->query('DELETE FROM texas_sale_check');
		$dbc->insert('texas_lot', [ 'id' => 'L-GOOD', 'inventory_id' => 'GOOD', 'lot_code' => 'B-1', 'coa_url' => 'https://example.com/b1.pdf', 'coa_expires' => '2099-01-01', 'd9_pct' => 0.1, 'thca_pct' => 0, 'thc_mg_container' => 0 ]);
		$dbc->insert('texas_lot', [ 'id' => 'L-BAD', 'inventory_id' => 'BAD', 'lot_code' => 'F-4', 'coa_url' => 'https://example.com/f4.pdf', 'coa_expires' => '2099-01-01', 'd9_pct' => 0.2, 'thca_pct' => 22, 'thc_mg_container' => 0 ]);

		$_SESSION = [ 'License' => [ 'id' => 'L1' ], 'Contact' => [ 'id' => 'C1' ] ];
		$item = fn($id) => (object)[ 'id' => $id, 'unit_count' => 1, 'name' => $id ];
		$cart = (object)[ 'id_check' => null, 'item_list' => (object)[ 'a' => $item('GOOD') ] ];

		$this->assertSame(['Check an ID first'], Texas::checkCart($dbc, $cart, self::TODAY));

		$cart->id_check = (object)[ 'date' => self::TODAY, 'dob' => '1990-01-01', 'expires' => '2028-01-01' ];
		$this->assertSame([], Texas::checkCart($dbc, $cart, self::TODAY));
		$this->assertSame(['Check an ID first'], Texas::checkCart($dbc, $cart, '2026-12-29'));

		$dbc->query('UPDATE texas_lot SET recalled_at = now() WHERE inventory_id = :i', [ ':i' => 'GOOD' ]);
		$cart->item_list->b = $item('BAD');
		$cart->item_list->c = $item('NOLOT');
		$cart->item_list->d = $item('GLASS');
		$cart->item_list->e = $item('NEW');
		$stop = Texas::checkCart($dbc, $cart, self::TODAY);
		$this->assertSame(['GOOD: This lot was recalled', 'BAD: Total THC is over 0.3%', 'NOLOT: No Texas lot record', 'NEW: Say whether it contains hemp'], $stop);

		Texas::log($dbc, $stop);
		Texas::log($dbc, [], 'S1');
		$this->assertEquals(2, $dbc->fetchOne('SELECT count(*) FROM texas_sale_check'));
		$this->assertEquals(4, $dbc->fetchOne('SELECT jsonb_array_length(stop_list) FROM texas_sale_check WHERE b2c_sale_id IS NULL'));
	}
}
