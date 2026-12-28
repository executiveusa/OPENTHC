<?php
/**
 * A Cart Cache Wrapper
 *
 * SPDX-License-Identifier: MIT
 */

namespace OpenTHC\POS;

use \OpenTHC\POS\Cart\Item;

class Cart
{
	public $id;

	public $key;

	public $item_count       = 0;
	public $unit_count       = 0;
	public $unit_price_total = 0;
	public $tax_total        = 0;
	public $tax_rate_data    = null;
	public $full_price       = 0;

	public $item_list = null;

	public $Contact;

	public $type;

	public $base_price_total = 0;

	public $discount_pct = 0;

	public $id_check = null; // Texas: the ID seen for this sale

	private $rdb;

	/**
	 *
	 */
	function __construct($rdb, $key=null)
	{
		$this->rdb = $rdb;

		if (empty($key)) {
			$key = _ulid();
		}

		$this->id = $key;
		$this->key = sprintf('/%s/cart/%s', $_SESSION['License']['id'], $this->id);
		$this->type = 'REC';
		$this->item_list = new \stdClass();
		$this->tax_rate_data = new \stdClass();

		$chk = $this->rdb->get($this->key);
		if ( ! empty($chk)) {
			$chk = json_decode($chk);
			foreach ($chk as $k => $v) {
				$this->{$k} = $v;
			}
		}

		if ( empty($this->item_list)) {
			$this->item_list = new \stdClass();
		}

	}

	function setTaxRateData($tax_rate_data)
	{
		$this->tax_rate_data = json_decode(json_encode($tax_rate_data));
	}

	function save()
	{
		$val = json_encode($this);

		// $val = [];
		// $val['id'] = $this->id;
		// $val['key'] = $this->key;
		// $val['name'] = $this->name;
		// $val['Contact'] = $this->contact;
		// $val['item_list'] = $this->item_list;

		$this->rdb->set($this->key, $val, [ 'ex' => 86400 ]);

	}

	/**
	 * Set one line. base_price, tax_total and full_price are totals for the line.
	 */
	function addItem(Item $b2c_item)
	{
		$this->item_list->{ $b2c_item->id } = $b2c_item;
		$this->updateTotals();
	}

	function delItem($b2c_item_id)
	{
		unset($this->item_list->{$b2c_item_id});
		$this->updateTotals();
	}

	function setDiscount(float $pct) : void
	{
		$this->discount_pct = $pct;
		$this->updateTotals();
	}

	/**
	 * Tax is worked out on the whole ticket, then shared over the lines,
	 * so the lines always add up to the total.
	 */
	protected function updateTotals()
	{
		$tax_list = (array)($this->tax_rate_data->tax_rate_list ?? []);
		$tax_included = ! empty($this->tax_rate_data->tax_included);
		$rate_sum = 0;
		foreach ($tax_list as $tax) {
			$rate_sum += $tax->rate;
		}

		$this->item_count = 0;
		$this->unit_count = 0;
		$this->unit_price_total = 0;
		$this->base_price_total = 0;
		$this->tax_total = 0;
		$this->full_price = 0;

		$run = 0;
		$run_tax = [];
		foreach ($this->item_list as $obj) {

			$line = round($obj->unit_price * $obj->unit_count * (100 - $this->discount_pct) / 100, 2);
			$run += $line;
			$base = $tax_included ? ($run / (1 + $rate_sum)) : $run;

			$obj->unit_price_total = sprintf('%0.2f', $line);
			$obj->tax_rate_data = new \stdClass();
			$obj->tax_total = 0;
			foreach ($tax_list as $id => $tax) {
				$sum = round($base * $tax->rate, 2);
				$amount = round($sum - ($run_tax[$id] ?? 0), 2);
				$run_tax[$id] = $sum;
				$obj->tax_rate_data->{ $id } = (object)[ 'id' => $id, 'name' => $tax->name, 'rate' => $tax->rate, 'amount' => $amount ];
				$obj->tax_total = round($obj->tax_total + $amount, 2);
			}
			$obj->full_price = $tax_included ? $line : round($line + $obj->tax_total, 2);
			$obj->base_price = round($obj->full_price - $obj->tax_total, 2);

			$this->item_count++;
			$this->unit_count += $obj->unit_count;
			$this->unit_price_total = round($this->unit_price_total + $line, 2);
			$this->base_price_total = round($this->base_price_total + $obj->base_price, 2);
			$this->tax_total = round($this->tax_total + $obj->tax_total, 2);
			$this->full_price = round($this->full_price + $obj->full_price, 2);
		}
	}
}
