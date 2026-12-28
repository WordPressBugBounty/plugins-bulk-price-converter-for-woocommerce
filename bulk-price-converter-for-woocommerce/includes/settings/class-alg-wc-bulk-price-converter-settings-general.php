<?php
/**
 * Bulk Price Converter - General Section Settings
 *
 * @version 3.0.0
 * @since   1.0.0
 *
 * @author  WPFactory
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Alg_WC_Bulk_Price_Converter_Settings_General' ) ) :

class Alg_WC_Bulk_Price_Converter_Settings_General extends Alg_WC_Bulk_Price_Converter_Settings_Section {

	/**
	 * Constructor.
	 *
	 * @version 1.3.0
	 * @since   1.0.0
	 */
	function __construct() {
		$this->id   = '';
		$this->desc = __( 'General', 'bulk-price-converter-for-woocommerce' );
		parent::__construct();
	}

	/**
	 * get_settings.
	 *
	 * @version 3.0.0
	 * @since   1.0.0
	 */
	function get_settings() {
		$lock     = ( '' !== apply_filters( 'alg_wc_bpc_settings', 'disabled' ) ? array( 'disabled' => 'disabled' ) : array() );
		$settings = array(
			array(
				'title'     => __( 'Settings', 'bulk-price-converter-for-woocommerce' ),
				'desc'      => __( 'Most shops never need to change these.', 'bulk-price-converter-for-woocommerce' ),
				'type'      => 'title',
				'id'        => 'alg_wc_bulk_price_converter_options',
			),
			array(
				'title'     => __( 'Changes to keep', 'bulk-price-converter-for-woocommerce' ),
				'desc'      => __( 'How many price changes stay in the history. Each of them can be undone.', 'bulk-price-converter-for-woocommerce' ),
				'id'        => 'alg_wc_bpc_runs_limit',
				'default'   => 20,
				'type'      => 'number',
				'custom_attributes' => array( 'min' => 1, 'max' => 200 ) + $lock,
			),
			array(
				'title'     => __( 'Decimals in the number fields', 'bulk-price-converter-for-woocommerce' ),
				'desc'      => __( 'For example 6 lets you type 1.123456. New prices are always rounded to the decimals of your shop.', 'bulk-price-converter-for-woocommerce' ),
				'id'        => 'alg_wc_bulk_price_converter_step',
				'default'   => 6,
				'type'      => 'number',
				'custom_attributes' => array( 'min' => 0, 'max' => 10 ),
			),
			array(
				'title'     => __( 'Products per step', 'bulk-price-converter-for-woocommerce' ),
				'desc'      => __( 'Prices are reviewed in small steps of 100 products or fewer. Enter a smaller number, for example 20, if your server stops during a review.', 'bulk-price-converter-for-woocommerce' ),
				'id'        => 'alg_wc_bulk_price_converter_block_size',
				'default'   => 1024,
				'type'      => 'number',
				'custom_attributes' => array( 'min' => 1 ),
			),
			array(
				'title'     => __( 'Time limit', 'bulk-price-converter-for-woocommerce' ),
				'desc'      => __( 'Seconds each step may take. -1 uses the limit of your server, 0 means no limit.', 'bulk-price-converter-for-woocommerce' ),
				'id'        => 'alg_wc_bulk_price_converter_time_limit',
				'default'   => -1,
				'type'      => 'number',
				'custom_attributes' => array( 'min' => -1 ),
			),
			array(
				'type'      => 'sectionend',
				'id'        => 'alg_wc_bulk_price_converter_options',
			),
		);
		return $settings;
	}

}

endif;

return new Alg_WC_Bulk_Price_Converter_Settings_General();
