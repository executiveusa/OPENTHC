<?php
/**
 * Email and password sign-in for a shop that runs without OpenTHC SSO
 *
 * SPDX-License-Identifier: MIT
 */

namespace OpenTHC\POS\Controller\Auth;

use Edoceo\Radix\Session;

class Local extends \OpenTHC\Controller\Base
{
	function __invoke($REQ, $RES, $ARG)
	{
		$data = [ 'Page' => [ 'title' => 'Sign in' ] ];
		return $RES->write( $this->render('auth/local.php', $data) );
	}

	function post($REQ, $RES, $ARG)
	{
		$username = strtolower(trim($_POST['username'] ?? ''));

		// Ten tries in fifteen minutes, per email and address
		$rdb = $this->_container->Redis;
		$key = sprintf('/auth/local/%s', sha1($username . '|' . $_SERVER['REMOTE_ADDR']));
		$try = $rdb->incr($key);
		if (1 === $try) {
			$rdb->expire($key, 900);
		}
		if ($try > 10) {
			Session::flash('fail', 'Too many tries. Wait 15 minutes.');
			return $RES->withRedirect('/auth/open');
		}

		$dbc = _dbc('auth');
		$Contact = $dbc->fetchRow('SELECT id, company_id, username, password FROM auth_contact WHERE username = :u0 AND stat = 200', [ ':u0' => $username ]);
		$hash = $Contact['password'] ?? '$2y$10$usesomesillystringforsaltuO0r1b5W5jDkq1u9T7p0QyJ0yGm2a6';
		if ( ! password_verify($_POST['password'] ?? '', $hash) || empty($Contact['id'])) {
			Session::flash('fail', 'That email and password don’t match.');
			return $RES->withRedirect('/auth/open');
		}
		$rdb->del($key);

		session_regenerate_id(true);
		$_SESSION['Contact'] = [ 'id' => $Contact['id'], 'username' => $Contact['username'] ];
		$_SESSION['Company'] = $dbc->fetchRow('SELECT id, name, tz, cre FROM auth_company WHERE id = :c0', [ ':c0' => $Contact['company_id'] ]);
		$_SESSION['License'] = $dbc->fetchRow('SELECT id, name, code, guid, stat FROM license WHERE company_id = :c0 AND stat = 200 ORDER BY id LIMIT 1', [ ':c0' => $Contact['company_id'] ]);
		$_SESSION['dsn'] = 'main';
		$_SESSION['cre'] = [ 'id' => $_SESSION['Company']['cre'], 'engine' => 'standalone' ];
		$_SESSION['owner'] = true; // only owners have a password
		$_SESSION['csrf'] = bin2hex(random_bytes(16));

		return $RES->withRedirect('/texas');
	}
}
