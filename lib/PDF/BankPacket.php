<?php
/**
 * The bank packet, as a letter-size PDF
 *
 * SPDX-License-Identifier: MIT
 */

namespace OpenTHC\POS\PDF;

class BankPacket extends Base
{
	private $foot = '';

	function __construct()
	{
		parent::__construct('P', 'pt', 'LETTER');
		$this->setMargins(48, 48, 48, true);
		$this->setPrintFooter(true);
		$this->setFooterMargin(36);
		$this->setAutoPageBreak(true, 60);
		$this->setCreator('Hightower Studios');
		$this->setImageScale(1); // the parent's 0 breaks table borders
	}

	function Footer()
	{
		$this->setY(-40);
		$this->setFont('freesans', '', 8);
		$this->setTextColor(80, 80, 80);
		$this->Cell(400, 10, $this->foot, 0, 0, 'L');
		$this->Cell(0, 10, 'Page ' . $this->getAliasNumPage() . ' of ' . $this->getAliasNbPages(), 0, 0, 'R');
	}

	private function part(string $title, string $html) : void
	{
		if ($this->getY() > 620) {
			$this->AddPage();
		}
		$this->setTextColor(16, 35, 60);
		$this->setFont('freesans', 'B', 14);
		$this->Ln(16);
		$this->MultiCell(0, 0, $title, 0, 'L', false, 1);
		$this->Ln(6);
		$this->setFont('freesans', '', 9.5);
		$this->writeHTML($html, true, false, true);
	}

	/**
	 * @param array $col [ heading, width %, align ]
	 */
	private function table(array $col, array $rows) : string
	{
		$h = '<table cellpadding="4" border="0"><thead><tr>';
		foreach ($col as $c) {
			$h .= sprintf('<th width="%s%%" align="%s" bgcolor="#e4eef6"><b>%s</b></th>', $c[1], $c[2] ?? 'left', $c[0]);
		}
		$h .= '</tr></thead>';
		foreach ($rows as $r) {
			$h .= '<tr nobr="true">';
			foreach ($r as $i => $v) {
				$h .= sprintf('<td width="%s%%" align="%s" style="border-bottom:0.5px solid #b9c6d2">%s</td>', $col[$i][1], $col[$i][2] ?? 'left', $v);
			}
			$h .= '</tr>';
		}
		return $h . '</table>';
	}

	function build(array $d) : string
	{
		$m = fn($x) => '$' . number_format($x, 2);
		$n = fn($x) => rtrim(rtrim(number_format((float)$x, 4, '.', ''), '0'), '.');
		$day = fn($x) => $x ? date('M j, Y', strtotime($x)) : 'Not given';
		$today = \OpenTHC\POS\Texas::today();
		$shop = $d['shop'];
		$this->setTitle('Bank packet, ' . $shop['name']);
		$this->setAuthor($shop['name']);
		$this->foot = sprintf('%s. Made from register records on %s.', $shop['name'], $day($today));

		$this->AddPage();
		$this->setTextColor(16, 35, 60);
		$this->setFont('freesans', 'B', 24);
		$this->MultiCell(0, 0, $shop['name'], 0, 'L', false, 1);
		$this->setFont('freesans', '', 12);
		$this->MultiCell(0, 0, sprintf('Records for %s, %s', $d['recipient'], $day($today)), 0, 'L', false, 1);

		$this->part('The shop', $this->table([ [ 'Record', 34 ], [ 'Detail', 66 ] ], [
			[ 'Legal name', __h($shop['legal_name'] ?: 'Not given') ],
			[ 'Address', __h($shop['address'] ?: 'Not given') ],
			[ 'DSHS hemp registration', __h($shop['code'] ?: 'Not given') . ', expires ' . $day($shop['dshs_expires']) ],
		]));

		$hemp = array_filter($d['product_list'], fn($p) => $p['has_hemp']);
		$cnt = fn($f) => count(array_filter($hemp, $f));
		$this->part('Hemp products at a glance', $this->table([ [ 'Products in stock or sold since ' . $day($d['from']), 80 ], [ 'Count', 20, 'right' ] ], [
			[ 'Contain hemp, CBD or THC', count($hemp) ],
			[ 'At or under the federal limit of 0.4 mg THC per container', $cnt(fn($p) => true === $p['federal']) ],
			[ '<b>Over the federal limit</b>', '<b>' . $d['over_federal'] . '</b>' ],
			[ 'THC per container not entered', $cnt(fn($p) => null === $p['federal']) ],
			[ 'Lab report attached', $cnt(fn($p) => $p['coa_file']) ],
			[ 'Not yet marked as hemp or not', count(array_filter($d['product_list'], fn($p) => null === $p['has_hemp'])) ],
		]));

		$this->part('How the register checks each sale', '<ul><li>Every sale needs the birth date and expiry date from a photo ID. The sale stops if the buyer is under 21 or the ID has expired.</li>'
			. '<li>A hemp product stops if its lab report is missing or expired, its results are missing, total THC is over 0.3%, it was made with delta-8, or its lot was recalled.</li>'
			. '<li>' . ($d['hold_federal'] ? 'As of this date, products over the federal limit are stopped too.' : 'As of this date, products over the federal limit are <b>not</b> stopped.') . '</li>'
			. '<li>Each sale and each stopped sale is logged with the time and the cashier. Birth dates and ID numbers are not kept.</li></ul>');
		$rows = [];
		foreach ($d['stop_list'] as $why => $c) {
			$rows[] = [ __h($why), $c ];
		}
		$this->part(sprintf('Sales stopped since %s: %d', $day($d['from']), $d['stopped']), $rows ? $this->table([ [ 'Reason. One sale can have several', 80 ], [ 'Times', 20, 'right' ] ], $rows) : '<p>None.</p>');

		$rows = [];
		$sum = array_fill_keys([ 'c', 'sold', 'back', 'cash', 'card', 'transfer', 'hemp' ], 0);
		foreach ($d['month_list'] as $x) {
			foreach ($sum as $k => $v) {
				$sum[$k] += $x[$k];
			}
			$rows[] = [ $x['month'], $x['c'], $m($x['sold']), $m($x['back']), $m($x['cash']), $m($x['card']), $m($x['transfer']), $m($x['hemp']) ];
		}
		$rows[] = array_map(fn($x) => "<b>$x</b>", [ 'Total', $sum['c'], $m($sum['sold']), $m($sum['back']), $m($sum['cash']), $m($sum['card']), $m($sum['transfer']), $m($sum['hemp']) ]);
		$this->part('Sales by month, with tax', $this->table([ [ 'Month', 12 ], [ 'Sales', 8, 'right' ], [ 'Sold', 14, 'right' ], [ 'Refunded', 13, 'right' ], [ 'Cash', 14, 'right' ], [ 'Card', 13, 'right' ], [ 'Transfer', 13, 'right' ], [ 'Hemp part', 13, 'right' ] ], $rows)
			. '<p>Cash, card, transfer and hemp amounts are before refunds. A month with no sales may be from before this register was in use.</p>');

		$rows = [];
		foreach ($hemp as $p) {
			$known = is_numeric($p['d9_pct']) && is_numeric($p['thca_pct']);
			$rows[] = [
				__h($p['product_name']) . '<br>Lot ' . __h($p['guid']),
				$n($p['sold']),
				$known ? $n(\OpenTHC\POS\Texas::totalThc($p['thca_pct'], $p['d9_pct'])) . '%' : 'Not entered',
				null === $p['federal'] ? 'Not entered' : $n($p['thc_mg_container']) . ' mg<br>' . ($p['federal'] ? 'Within limit' : '<b>Over limit</b>'),
				$p['texas'] ? '<b>' . __h(implode('. ', $p['texas'])) . '</b>' : 'Passes',
				($p['coa_file'] ? 'Attached' : ($p['coa_url'] ? 'Link only' : '<b>Missing</b>')) . ($p['coa_expires'] ? '<br>Expires ' . $day($p['coa_expires']) : ''),
			];
		}
		$this->part('Every hemp product', $rows ? $this->table([ [ 'Product', 27 ], [ 'Units sold', 9, 'right' ], [ 'Total THC', 11, 'right' ], [ 'THC per container', 16 ], [ 'Texas checks', 21 ], [ 'Lab report', 16 ] ], $rows) : '<p>None.</p>');

		$other = array_filter($d['product_list'], fn($p) => ! $p['has_hemp']);
		if ($other) {
			$this->part('Other products', $this->table([ [ 'Product', 60 ], [ 'Units sold', 16, 'right' ], [ 'Hemp', 24 ] ], array_map(fn($p) => [ __h($p['product_name']), $n($p['sold']), false === $p['has_hemp'] ? 'No' : '<b>Not marked yet</b>' ], array_values($other))));
		}

		$this->part('About these records', '<p>' . __h($d['who']) . ' made this packet from the shop’s register and confirmed that the product facts entered are true. The shop typed the THC figures and dates in from its lab reports. The register’s maker hasn’t checked them against the reports. This isn’t a legal opinion, and it doesn’t certify that the shop follows any law.</p>');
		return $this->Output('', 'S');
	}
}
