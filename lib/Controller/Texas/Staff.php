<?php
/**
 * Who can use the register
 *
 * SPDX-License-Identifier: MIT
 */

namespace OpenTHC\POS\Controller\Texas;

use Edoceo\Radix\ULID;

class Staff extends Base
{
	function __invoke($REQ, $RES, $ARG)
	{
		$sql = <<<SQL
		SELECT a.id, c.fullname, a.stat, a.meta->>'role' AS role, a.password <> '!' AS signs_in
		FROM auth_contact a JOIN contact c ON c.id = a.id WHERE a.company_id = :c0 ORDER BY a.stat, c.fullname
		SQL;
		return $this->page($RES, 'staff', 'Staff', [ 'list' => $this->_container->DB->fetchAll($sql, [ ':c0' => $_SESSION['Company']['id'] ]) ]);
	}

	function post($REQ, $RES, $ARG)
	{
		$url = '/texas/staff';
		if ( ! $this->formOK()) {
			return $RES->withRedirect($url);
		}
		$dbc = $this->_container->DB;
		$c0 = $_SESSION['Company']['id'];
		$code = $_POST['code'] ?? '';
		$codeOK = preg_match('/^\d{6,8}$/', $code) && ! preg_match('/^(\d)\1+$/', $code) && ! str_contains('0123456789876543210', $code);

		switch ($_POST['a'] ?? '') {
		case 'add':
			$name = trim($_POST['name'] ?? '');
			if ('' === $name) {
				return $this->back($RES, $url, 'fail', 'Add their name.');
			}
			if ( ! $codeOK) {
				return $this->back($RES, $url, 'fail', 'Use a code of 6 to 8 digits that isn’t easy to guess.');
			}
			$id = ULID::create();
			$dbc->query('BEGIN');
			$dbc->insert('contact', [ 'id' => $id, 'guid' => $id, 'type' => 'EMPLOYEE', 'stat' => 200, 'fullname' => mb_substr($name, 0, 80) ]);
			$dbc->insert('auth_contact', [ 'id' => $id, 'company_id' => $c0, 'username' => "staff-$id", 'password' => '!', 'meta' => json_encode([ 'role' => empty($_POST['owner']) ? 'cashier' : 'owner', 'code_hash' => password_hash($code, PASSWORD_DEFAULT) ]) ]);
			$dbc->query('COMMIT');
			return $this->back($RES, $url, 'info', "$name can use the register.");
		case 'code':
			if ( ! $codeOK) {
				return $this->back($RES, $url, 'fail', 'Use a code of 6 to 8 digits that isn’t easy to guess.');
			}
			$dbc->query("UPDATE auth_contact SET meta = jsonb_set(meta, '{code_hash}', to_jsonb(:h0::text)) WHERE id = :i0 AND company_id = :c0", [ ':h0' => password_hash($code, PASSWORD_DEFAULT), ':i0' => $_POST['id'] ?? '', ':c0' => $c0 ]);
			return $this->back($RES, $url, 'info', 'New code saved.');
		case 'off':
		case 'on':
			// The person with the password always stays on, so nobody gets locked out
			$dbc->query("UPDATE auth_contact SET stat = :s0 WHERE id = :i0 AND company_id = :c0 AND password = '!'", [ ':s0' => 'on' === $_POST['a'] ? 200 : 410, ':i0' => $_POST['id'] ?? '', ':c0' => $c0 ]);
			return $this->back($RES, $url, 'info', 'on' === $_POST['a'] ? 'Turned back on.' : 'Turned off. Their code no longer works.');
		}
		return $RES->withRedirect($url);
	}
}
