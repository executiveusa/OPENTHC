<?php
/**
 * The shop's own pages are for owners. A cashier is sent to the code screen.
 *
 * SPDX-License-Identifier: MIT
 */

namespace OpenTHC\POS\Middleware;

use Edoceo\Radix\Session;

class Owner extends \OpenTHC\Middleware\Base
{
	function __invoke($REQ, $RES, $NMW)
	{
		if (empty($_SESSION['owner'])) {
			unset($_SESSION['pos-terminal-contact']);
			$_SESSION['after-code'] = '/texas';
			if ($REQ->isGet() && str_starts_with($_SERVER['REQUEST_URI'], '/texas')) {
				$_SESSION['after-code'] = $_SERVER['REQUEST_URI'];
			}
			Session::flash('warn', 'That page needs an owner’s code.');
			return $RES->withRedirect('/pos');
		}
		return $NMW($REQ, $RES);
	}
}
