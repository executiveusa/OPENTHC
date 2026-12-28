<?php
/**
 * Selling needs someone's register code. Every sale carries their name.
 *
 * SPDX-License-Identifier: MIT
 */

namespace OpenTHC\POS\Middleware;

class Cashier extends \OpenTHC\Middleware\Base
{
	function __invoke($REQ, $RES, $NMW)
	{
		if (\OpenTHC\POS\Texas::applies() && empty($_SESSION['pos-terminal-contact']) && ! in_array(rtrim($REQ->getUri()->getPath(), '/'), [ '/pos', '/pos/shut' ])) {
			return $RES->withRedirect('/pos');
		}
		return $NMW($REQ, $RES);
	}
}
