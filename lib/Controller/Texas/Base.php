<?php
/**
 * Shared by the shop's own pages
 *
 * SPDX-License-Identifier: MIT
 */

namespace OpenTHC\POS\Controller\Texas;

use Edoceo\Radix\Session;

class Base extends \OpenTHC\Controller\Base
{
	protected function page($RES, $view, $title, $data = [])
	{
		$data['Page'] = [ 'title' => $title ];
		return $RES->write( $this->render("texas/$view.php", $data) );
	}

	/**
	 * True when the form came from our own page
	 */
	protected function formOK() : bool
	{
		if (hash_equals($_SESSION['csrf'] ?? '-', $_POST['csrf'] ?? '')) {
			return true;
		}
		Session::flash('fail', 'That page was out of date. Try again.');
		return false;
	}

	protected function back($RES, string $url, string $type, string $text)
	{
		Session::flash($type, $text);
		return $RES->withRedirect($url);
	}

	protected function l0() : string
	{
		return $_SESSION['License']['id'];
	}
}
