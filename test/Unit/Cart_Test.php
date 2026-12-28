<?php
/**
 * SPDX-License-Identifier: MIT
 */

namespace OpenTHC\POS\Test\Unit;

use OpenTHC\POS\Cart;
use OpenTHC\POS\Cart\Item;

class Cart_Test extends \PHPUnit\Framework\TestCase
{
	private function cart(bool $included) : Cart
	{
		$_SESSION['License'] = [ 'id' => 'L1' ];
		$Cart = new Cart(new class { function get($k) { return null; } }, 'C1');
		$Cart->setTaxRateData([ 'tax_included' => $included, 'tax_rate_list' => [ 'S' => [ 'name' => 'State', 'rate' => 0.0625 ], 'L' => [ 'name' => 'Local', 'rate' => 0.02 ] ] ]);
		$Cart->addItem(new Item([ 'id' => 'A', 'unit_price' => 32, 'unit_count' => 2 ]));
		$Cart->addItem(new Item([ 'id' => 'B', 'unit_price' => 4.99, 'unit_count' => 3 ]));
		return $Cart;
	}

	private function assertLinesAddUp(Cart $Cart) : void
	{
		$sum = 0;
		foreach ($Cart->item_list as $x) {
			$sum += $x->full_price;
			$this->assertEqualsWithDelta($x->full_price, $x->base_price + $x->tax_total, 0.001);
		}
		$this->assertEqualsWithDelta($Cart->full_price, $sum, 0.001);
	}

	function test_tax_is_added_to_the_ticket()
	{
		$Cart = $this->cart(false);
		$this->assertSame(78.97, $Cart->base_price_total);
		$this->assertSame(6.52, $Cart->tax_total);	// 4.94 + 1.58
		$this->assertSame(85.49, $Cart->full_price);
		$this->assertLinesAddUp($Cart);
	}

	function test_tax_included_in_the_price()
	{
		$Cart = $this->cart(true);
		$this->assertSame(78.97, $Cart->full_price);
		$this->assertLinesAddUp($Cart);
	}

	function test_changing_the_count_replaces_the_line()
	{
		$Cart = $this->cart(false);
		$Cart->addItem(new Item([ 'id' => 'A', 'unit_price' => 32, 'unit_count' => 1 ]));
		$this->assertSame(46.97, $Cart->base_price_total);
		$Cart->delItem('A');
		$this->assertSame(14.97, $Cart->base_price_total);
	}
}
