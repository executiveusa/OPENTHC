<?php
/**
 * SPDX-License-Identifier: MIT
 */

namespace OpenTHC\POS\Test\Unit;

use OpenTHC\POS\Controller\Texas\Import;

class Import_Test extends \PHPUnit\Framework\TestCase
{
	function test_square_and_clover_headings()
	{
		$square = Import::mapHeader([ "\xEF\xBB\xBFToken", 'Item Name', 'Variation Name', 'SKU', 'Description', 'Categories', 'GTIN', 'Price', 'Current Quantity Main St' ]);
		$this->assertSame([ 'name' => 1, 'variation' => 2, 'price' => 7, 'barcode' => 6, 'sku' => 3, 'kind' => 5, 'qty' => 8 ], $square);
		$clover = Import::mapHeader([ 'Clover ID', 'Name', 'Price', 'Product Code', 'SKU', 'Quantity' ]);
		$this->assertSame([ 'name' => 1, 'price' => 2, 'barcode' => 3, 'sku' => 4, 'qty' => 5 ], $clover);
		$this->assertArrayNotHasKey('price', Import::mapHeader([ 'Name', 'Colour' ]));
	}
}
