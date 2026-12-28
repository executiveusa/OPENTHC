<?php
/**
 * Shop details, tax, limits and the owner's password
 *
 * SPDX-License-Identifier: MIT
 */

namespace OpenTHC\POS\Controller\Texas;

class Settings extends Base
{
	const STATE_TAX = '010PENTHC00BIPA0SST03Q484J';
	const LOCAL_TAX = '010PENTHC00BIPA0CIT5H9S6T3';

	private function keys() : array
	{
		$l0 = $this->l0();
		return [
			'state_tax' => "/$l0/b2c-item-price-adjust/" . self::STATE_TAX,
			'local_tax' => "/$l0/b2c-item-price-adjust/" . self::LOCAL_TAX,
			'receipt_head' => "/$l0/receipt/head",
			'receipt_foot' => "/$l0/receipt/foot",
			'legal_name' => 'texas/legal_name',
			'address' => 'texas/address',
			'dshs_expires' => 'texas/dshs_expires',
			'discount_max' => 'texas/discount_max',
			'hold_federal' => 'texas/hold_federal',
		];
	}

	function __invoke($REQ, $RES, $ARG)
	{
		$dbc = $this->_container->DB;
		$Company = new \OpenTHC\Company($dbc, $_SESSION['Company']);
		$data = $dbc->fetchRow('SELECT name, code FROM license WHERE id = :l0', [ ':l0' => $this->l0() ]);
		foreach ($this->keys() as $k => $key) {
			$data[$k] = $Company->getOption($key);
		}
		$data['hold_federal'] = \OpenTHC\POS\Texas::holdFederal($dbc);
		return $this->page($RES, 'settings', 'Settings', $data);
	}

	function post($REQ, $RES, $ARG)
	{
		$url = '/texas/settings';
		if ( ! $this->formOK()) {
			return $RES->withRedirect($url);
		}
		$dbc = $this->_container->DB;

		if ('password' === ($_POST['a'] ?? '')) {
			$old = $dbc->fetchOne('SELECT password FROM auth_contact WHERE id = :i0', [ ':i0' => $_SESSION['Contact']['id'] ]);
			if ( ! password_verify($_POST['old'] ?? '', $old)) {
				return $this->back($RES, $url, 'fail', 'Your current password isn’t right.');
			}
			if (strlen($_POST['new'] ?? '') < 10) {
				return $this->back($RES, $url, 'fail', 'Use 10 or more characters.');
			}
			$dbc->query('UPDATE auth_contact SET password = :p0 WHERE id = :i0', [ ':p0' => password_hash($_POST['new'], PASSWORD_DEFAULT), ':i0' => $_SESSION['Contact']['id'] ]);
			return $this->back($RES, $url, 'info', 'Password changed.');
		}

		$name = trim($_POST['name'] ?? '');
		$num = [];
		foreach ([ 'state_tax' => 15, 'local_tax' => 15, 'discount_max' => 100 ] as $k => $max) {
			$x = $_POST[$k] ?? '';
			if ( ! is_numeric($x) || $x < 0 || $x > $max) {
				return $this->back($RES, $url, 'fail', "Check the numbers. Each is a percent between 0 and $max.");
			}
			$num[$k] = floatval($x);
		}
		if ('' === $name) {
			return $this->back($RES, $url, 'fail', 'Add the shop’s name.');
		}

		$Company = new \OpenTHC\Company($dbc, $_SESSION['Company']);
		$exp = \OpenTHC\POS\Texas::date($_POST['dshs_expires'] ?? '');
		$val = $num + [
			'legal_name' => mb_substr(trim($_POST['legal_name'] ?? ''), 0, 120),
			'address' => mb_substr(trim($_POST['address'] ?? ''), 0, 200),
			'dshs_expires' => $exp ?: '',
			'receipt_head' => mb_substr(trim($_POST['receipt_head'] ?? ''), 0, 400),
			'receipt_foot' => mb_substr(trim($_POST['receipt_foot'] ?? ''), 0, 400),
			'hold_federal' => ! empty($_POST['hold_federal']),
		];
		$dbc->query('BEGIN');
		foreach ($this->keys() as $k => $key) {
			$Company->setOption($key, $val[$k]);
		}
		$dbc->query('UPDATE license SET name = :n0, code = :c0, guid = :c0 WHERE id = :l0', [ ':n0' => $name, ':c0' => trim($_POST['code'] ?? ''), ':l0' => $this->l0() ]);
		$dbc->query('COMMIT');
		$_SESSION['License']['name'] = $name;
		$_SESSION['License']['code'] = trim($_POST['code'] ?? '');
		return $this->back($RES, $url, 'info', 'Saved.');
	}
}
