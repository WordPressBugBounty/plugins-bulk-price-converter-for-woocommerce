<?php
/**
 * Bulk Price Converter - Data Store Class
 *
 * Gives access to the WooCommerce method that updates its product lookup table. Loaded only when prices are written.
 *
 * @version 3.0.0
 * @since   3.0.0
 *
 * @author  WPFactory
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Alg_WC_Bulk_Price_Converter_Data_Store' ) ) :

class Alg_WC_Bulk_Price_Converter_Data_Store extends WC_Product_Data_Store_CPT {

	/**
	 * refresh.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 */
	function refresh( $id ) {
		$this->update_lookup_table( $id, 'wc_product_meta_lookup' );
	}

}

endif;
