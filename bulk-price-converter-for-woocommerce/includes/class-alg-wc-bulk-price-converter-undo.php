<?php
/**
 * Bulk Price Converter - Undo Class
 *
 * Undo of the last change in one go, for code that uses it. The admin page undoes in small steps, see
 * `Alg_WC_Bulk_Price_Converter_Runs`.
 *
 * @version 3.0.0
 * @since   2.1.0
 *
 * @author  WPFactory
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Alg_WC_Bulk_Price_Converter_Undo' ) ) :

class Alg_WC_Bulk_Price_Converter_Undo {

	/**
	 * get_info.
	 *
	 * @version 3.0.0
	 * @since   2.1.0
	 *
	 * @return  array|false The last change, or false if there is nothing to undo.
	 */
	function get_info() {
		$runs = alg_wc_bulk_price_converter()->runs->get_changes();
		return ( $runs && in_array( $runs[0]['status'], array( 'running', 'done', 'undoing' ), true ) ? $runs[0] : false );
	}

	/**
	 * restore.
	 *
	 * @version 3.0.0
	 * @since   2.1.0
	 *
	 * @return  array|false Restored counts, or false if there was nothing to undo.
	 */
	function restore() {
		$runs = alg_wc_bulk_price_converter()->runs;
		$info = $this->get_info();
		if ( ! $info ) {
			return false;
		}
		if ( 'undoing' !== $info['status'] ) {
			$runs->undo( $info['id'] );
		}
		$run = $runs->work( $info['id'] );
		return ( is_wp_error( $run ) ? false : array( 'products' => $run['products'], 'variations' => $run['variations'] ) );
	}

	/**
	 * clear.
	 *
	 * @version 3.0.0
	 * @since   2.1.0
	 */
	function clear() {
		$info = $this->get_info();
		if ( $info ) {
			alg_wc_bulk_price_converter()->runs->delete( $info['id'] );
		}
	}

}

endif;

return new Alg_WC_Bulk_Price_Converter_Undo();
