<?php
/**
 * Bring products over from a Square, Clover or other CSV export
 *
 * SPDX-License-Identifier: MIT
 */

namespace OpenTHC\POS\Controller\Texas;

use Edoceo\Radix\ULID;

class Import extends Base
{
	const COLUMN = [
		'name' => [ 'item name', 'name', 'product name', 'product', 'title', 'description' ],
		'variation' => [ 'variation name', 'variation', 'variant', 'option1 value' ],
		'price' => [ 'price', 'default price', 'retail price', 'selling price', 'variant price' ],
		'barcode' => [ 'gtin', 'upc', 'barcode', 'product code', 'variant barcode' ],
		'sku' => [ 'sku', 'variant sku' ],
		'kind' => [ 'category', 'categories', 'reporting category', 'department', 'labels', 'type' ],
		'qty' => [ 'quantity', 'stock', 'on hand', 'qty', 'inventory', 'stock count' ],
	];

	function __invoke($REQ, $RES, $ARG)
	{
		return $this->page($RES, 'import', 'Stock');
	}

	/**
	 * @return array field => column number
	 */
	static function mapHeader(array $head) : array
	{
		$head = array_map(fn($x) => trim(strtolower(preg_replace('/^\xEF\xBB\xBF/', '', (string)$x))), $head);
		$map = [];
		foreach (self::COLUMN as $field => $names) {
			foreach ($names as $n) {
				$i = array_search($n, $head, true);
				if (false !== $i) {
					$map[$field] = $i;
					break;
				}
			}
		}
		// Square adds the shop's name to this one
		if ( ! isset($map['qty'])) {
			foreach ($head as $i => $h) {
				if (str_starts_with($h, 'current quantity')) {
					$map['qty'] = $i;
					break;
				}
			}
		}
		return $map;
	}

	function post($REQ, $RES, $ARG)
	{
		$url = '/texas/import';
		if ( ! $this->formOK()) {
			return $RES->withRedirect($url);
		}
		$f = $_FILES['file'] ?? [];
		if (UPLOAD_ERR_OK !== ($f['error'] ?? -1) || $f['size'] > 8 * 1024 * 1024) {
			return $this->back($RES, $url, 'fail', 'Choose a CSV file under 8 MB.');
		}
		$fh = fopen($f['tmp_name'], 'r');
		$map = self::mapHeader(fgetcsv($fh, null, ',', '"', '') ?: []);
		if ( ! isset($map['name'], $map['price'])) {
			return $this->back($RES, $url, 'fail', 'We couldn’t find a name column and a price column. Is it a CSV file with headings in the first row?');
		}

		$dbc = $this->_container->DB;
		$l0 = $this->l0();
		$type = [];
		foreach ($dbc->fetchAll('SELECT id, name FROM product_type') as $x) {
			$type[$x['name']] = $x['id'];
		}
		$have = [];
		foreach ($dbc->fetchAll('SELECT guid, barcode, product_name FROM inventory_full WHERE license_id = :l0', [ ':l0' => $l0 ]) as $x) {
			$have['g' . $x['guid']] = true;
			$have['b' . $x['barcode']] = true;
			$have['n' . strtolower($x['product_name'])] = true;
		}

		$add = $old = $bad = 0;
		$dbc->query('BEGIN');
		try {
			while (false !== ($row = fgetcsv($fh, null, ',', '"', ''))) {
				$v = fn($k) => isset($map[$k]) ? trim((string)($row[$map[$k]] ?? '')) : '';
				if ('' === implode('', $row)) {
					continue;
				}
				$name = $v('name');
				$var = $v('variation');
				if ('' !== $var && ! in_array(strtolower($var), [ 'regular', 'default title', strtolower($name) ])) {
					$name .= ", $var";
				}
				$name = mb_substr(mb_convert_encoding($name, 'UTF-8', 'UTF-8'), 0, 160);
				$price = preg_replace('/[$,\s]/', '', $v('price'));
				if ('' === $name || ! is_numeric($price) || $price <= 0) {
					$bad++;
					continue;
				}
				$code = ltrim($v('barcode'), "'");
				$sku = ltrim($v('sku'), "'");
				if (('' !== $code && isset($have["b$code"])) || ('' !== $sku && isset($have["g$sku"])) || ('' === $code && '' === $sku && isset($have['n' . strtolower($name)]))) {
					$old++;
					continue;
				}
				$kind = mb_substr(trim(explode(',', $v('kind'))[0]), 0, 60) ?: 'Other';
				if (empty($type[$kind])) {
					$type[$kind] = ULID::create();
					$dbc->insert('product_type', [ 'id' => $type[$kind], 'name' => $kind ]);
				}
				$p0 = ULID::create();
				$guid = '' !== $sku ? $sku : 'NEW-' . substr($p0, -8);
				$qty = str_replace(',', '', $v('qty'));
				$dbc->insert('product', [ 'id' => $p0, 'license_id' => $l0, 'product_type_id' => $type[$kind], 'name' => $name, 'barcode' => $code ?: null ]);
				$dbc->insert('inventory', [ 'id' => ULID::create(), 'guid' => $guid, 'license_id' => $l0, 'product_id' => $p0, 'qty' => is_numeric($qty) && $qty > 0 ? $qty : 0, 'sell' => $price ]);
				$have["g$guid"] = $have["b$code"] = $have['n' . strtolower($name)] = true;
				$add++;
			}
			$dbc->query('COMMIT');
		} catch (\Exception $e) {
			$dbc->query('ROLLBACK');
			error_log($e->getMessage());
			return $this->back($RES, $url, 'fail', 'Nothing was brought in. One of the rows couldn’t be read.');
		}
		$text = sprintf('%d brought in.', $add) . ($old ? " $old were already here." : '') . ($bad ? " $bad had no name or price." : '');
		return $this->back($RES, '/texas/stock?show=new', $add ? 'info' : 'warn', $text . ' Now say which ones contain hemp.');
	}
}
