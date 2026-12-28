<?php
/**
 * Cart Ajax Helper
 *
 * SPDX-License-Identifier: MIT
 */

namespace OpenTHC\POS\Controller\POS\Cart;

use Edoceo\Radix;
use Edoceo\Radix\Session;
use Edoceo\Radix\ULID;

use OpenTHC\Contact;

class Ajax extends \OpenTHC\Controller\Base
{
	use \OpenTHC\POS\Feature\LoadTaxRateInfo;

	/**
	 *
	 */
	function __invoke($REQ, $RES, $ARG)
	{
		switch ($_POST['a']) {
		case 'discount':
			return $this->discount($RES);
		case 'cart-reload':
			return $this->show_current_state($REQ, $RES);
		case 'cart-update':
		case 'update':
			return $this->update($REQ, $RES);
		case 'cart-option-save':

			$dbc = $this->_container->DB;

			// Do Something

			return $RES->withJSON([
				'data' => null,
				'meta' => [ 'note' => 'Not Implemented [PCA-028]' ],
			], 501);

		case 'loyalty':

			$dbc = $this->_container->DB;

			if (!empty($_POST['phone'])) {

				//$x = _phone_e164($_POST['phone']);

				$x = preg_replace('/[^\d]+/', null, $_POST['phone']);
				$sql = 'SELECT * FROM contact WHERE phone = ?';
				$arg = array($x);
				$chk = $dbc->fetchRow($sql, $arg);
				if (empty($C)) {
					$C = new Contact($dbc);
					$C['id'] = ULID::create();
					$C['guid'] = $C['id'];
					$C['fullname'] = $x;
					$C['phone'] = $x;
					$C->setFlag(Contact::FLAG_B2C_CLIENT);
					$C['hash'] = $C->getHash();
					$C->save();
				} else {
					$C = new Contact($dbc, $chk);
				}
				break;
			} elseif (!empty($_POST['email'])) {
				$x = trim(strtolower($_POST['email']));
				$sql = 'SELECT * FROM contact WHERE email = ?';
				$arg = array($x);
				$chk = $dbc->fetchRow($sql, $arg);
				if (empty($C)) {
					$C = new Contact($dbc);
					$C['id'] = ULID::create();
					$C['guid'] = $C['id'];
					$C['fullname'] = $x;
					$C['email'] = $x;
					$C->setFlag(Contact::FLAG_B2C_CLIENT);
					$C['hash'] = $C->getHash();
					$C->save();
				} else {
					$C = new Contact($dbc, $chk);
				}
				break;
			} elseif (!empty($_POST['other'])) {
				$x = trim(strtolower($_POST['other']));
				$sql = 'SELECT * FROM contact WHERE altid = ?';
				$arg = array($x);
				$chk = $dbc->fetchRow($sql, $arg);
				if (empty($C)) {
					$C = new Contact($dbc);
					$C['id'] = ULID::create();
					$C['guid'] = $C['id'];
					$C['fullname'] = $x;
					$C['altid'] = $x;
					$C->setFlag(Contact::FLAG_B2C_CLIENT);
					$C['hash'] = $C->getHash();
					$C->save();
				} else {
					$C = new Contact($dbc, $chk);
				}
			}
		}

		return $RES->withJSON([
			'data' => null,
			'meta' => [ 'note' => 'Invalid Request' ]
		], 400);

	}

	/**
	 * Percent off the whole ticket, up to the owner's limit
	 */
	private function discount($RES)
	{
		$dbc = $this->_container->DB;
		$max = floatval($dbc->fetchOne("SELECT val::text FROM base_option WHERE key = 'texas/discount_max'"));
		$pct = floatval($_POST['pct'] ?? 0);
		if ($pct < 0 || $pct > $max) {
			return $RES->withJSON([ 'data' => null, 'meta' => [ 'note' => sprintf('The most you can take off is %s%%', $max) ] ], 400);
		}
		$Cart = new \OpenTHC\POS\Cart($this->_container->Redis, $_POST['cart-id'] ?? '');
		$Cart->setDiscount($pct);
		$Cart->save();
		return $RES->withJSON([ 'data' => $Cart, 'meta' => [] ]);
	}

	function show_current_state($REQ, $RES)
	{
		$b2c_cart = $_POST['cart'];
		$b2c_cart = json_decode($b2c_cart, true);

		$Cart = new \OpenTHC\POS\Cart($this->_container->Redis, $b2c_cart['id']);

		$ret = [
			'data' => $Cart,
			'meta' => [],
		];

		return $RES->withJSON($ret);

	}

	/**
	 *
	 */
	function update($REQ, $RES)
	{
		$rdb = $this->_container->Redis;

		$b2c_cart = $_POST['cart'];
		$b2c_cart = json_decode($b2c_cart);

		$Cart = new \OpenTHC\POS\Cart($this->_container->Redis, $b2c_cart->id);
		$Cart->setTaxRateData($this->loadTaxRateInfo());

		$stop = [];
		foreach ($b2c_cart->item_list as $b2c_item) {

			$unit_count = floatval($b2c_item->unit_count);
			if ($unit_count <= 0) {
				$Cart->delItem($b2c_item->id);
				continue;
			}

			// Names and prices come from the shop's stock, never from the browser
			$inv = $this->_container->DB->fetchRow('SELECT * FROM inventory_full WHERE license_id = :l0 AND id = :i0 AND stat = 200', [
				':l0' => $_SESSION['License']['id'],
				':i0' => $b2c_item->id,
			]);
			if (empty($inv['id'])) {
				continue;
			}

			if (\OpenTHC\POS\Texas::applies()) {
				$why = \OpenTHC\POS\Texas::checkInventory($this->_container->DB, $inv['id']);
				if ($why) {
					$Cart->delItem($inv['id']);
					$stop[$inv['id']] = sprintf('%s: %s.', $inv['product_name'], implode('. ', $why));
					continue;
				}
			}

			$Cart->addItem(new \OpenTHC\POS\Cart\Item([
				'id' => $inv['id'],
				'name' => trim(sprintf('%s %s', $inv['product_name'], $inv['variety_name'])),
				'weight' => $inv['package_unit_qom'],
				'unit_count' => min($unit_count, floatval($inv['qty'])),
				'unit_price' => $inv['sell'],
			]));

		}

		$Cart->save();

		$ret = [
			'data' => $Cart,
			'meta' => [ 'stop' => $stop ],
		];

		// Now Create the HTML for the Whole Cart
		// if (is_htmx()) {
		// }

		return $RES->withJSON($ret);

	}
}
