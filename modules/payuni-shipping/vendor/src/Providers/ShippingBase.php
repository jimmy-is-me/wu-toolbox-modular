<?php

namespace WuDigital\Payuni\Shipping\Providers;
/**
 * Abstract PAYUNi shipping method
 *
 * ShippingBase abstract class file.
 *
 * @package payuni-shipping
 */

defined( 'ABSPATH' ) || exit;

/**
 * The PAYUNi shipping base payment method.
 */
abstract class ShippingBase extends \WC_Shipping_Method {

	public $cost = 0;
	/**
	 * Goods type.
	 *
	 * @var int
	 */
	public $goods_type;

	/**
	 * Lgs type.
	 * @var string
	 */
	public $lgs_type;

	/**
	 * Ship type.
	 * @var int
	 */
	public $ship_type;

	/**
	 * Minimum order amount for free shipping.
	 *
	 * @var int
	 */
	public $free_shipping_requires;

	/**
	 * Minimum order amount for free shipping.
	 *
	 * @var int
	 */
	public $free_shipping_min_amount;

	/**
	 * Constructor function
	 */
	public function __construct() {
		$this->supports = array(
			'shipping-zones',
			'instance-settings',
			'instance-settings-modal',
		);
	}

	/**
	 * Get shipping cost and check if met free shipping
	 *
	 * @return int
	 */
	protected function get_cost() {

		if ( 'min_amount' === $this->free_shipping_requires ) {
			return ( $this->has_met_min_amount() ) ? 0 : $this->cost;
		}

		if ( 'coupon' === $this->free_shipping_requires ) {
			return ( $this->has_free_shipping_coupon() ) ? 0 : $this->cost;
		}

		if ( 'either' === $this->free_shipping_requires ) {
			return ( $this->has_met_min_amount() || $this->has_free_shipping_coupon() ) ? 0 : $this->cost;
		}

		if ( 'both' === $this->free_shipping_requires ) {
			return ( $this->has_met_min_amount() && $this->has_free_shipping_coupon() ) ? 0 : $this->cost;
		}

		return $this->cost;

	}

	/**
	 * Check if minimum amount is met for free shipping.
	 *
	 * @return boolean
	 */
	private function has_met_min_amount() {
		$has_met_min_amount = false;

		$total = $this->free_shipping_subtotal();
		if ( $total >= $this->free_shipping_min_amount ) {
			$has_met_min_amount = true;
		}

		return $has_met_min_amount;
	}

	/** The amount used by PAYUNi itself, including its existing tax treatment. */
	public function free_shipping_subtotal(): float {
		$total = WC()->cart->get_displayed_subtotal();
		if ( WC()->cart->display_prices_including_tax() ) {
			$total = $total - WC()->cart->get_discount_tax();
		}

		return round( $total, wc_get_price_decimals() );

	}

	/** Read the same coupon eligibility used by the shipping charge. */
	public function free_shipping_coupon_applied(): bool {
		return $this->has_free_shipping_coupon();
	}

	/**
	 * Check if coupon is allowed free shipping.
	 *
	 * @return boolean
	 */
	private function has_free_shipping_coupon() {

		$has_coupon = false;
		$coupons    = WC()->cart->get_coupons();

		if ( $coupons ) {
			foreach ( $coupons as $code => $coupon ) {
				if ( $coupon->is_valid() && $coupon->get_free_shipping() ) {
					$has_coupon = true;
					break;
				}
			}
		}

		return $has_coupon;
	}

}
