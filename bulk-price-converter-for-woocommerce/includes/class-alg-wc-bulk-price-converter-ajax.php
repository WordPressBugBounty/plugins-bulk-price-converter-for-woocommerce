<?php
/**
 * Bulk Price Converter - AJAX Class
 *
 * The admin page sends one small request after the other.
 *
 * @version 3.0.0
 * @since   3.0.0
 *
 * @author  WPFactory
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Alg_WC_Bulk_Price_Converter_Ajax' ) ) :

class Alg_WC_Bulk_Price_Converter_Ajax {

	/**
	 * Seconds of work per request.
	 *
	 * @since 3.0.0
	 */
	const STEP_SECONDS = 4;

	/**
	 * Constructor.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 */
	function __construct() {
		add_action( 'wp_ajax_alg_wc_bpc', array( $this, 'handle' ) );
	}

	/**
	 * handle.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 */
	function handle() {
		if ( ! check_ajax_referer( 'alg_wc_bpc_action', 'alg_wc_bpc_nonce', false ) ) {
			wp_send_json_error( __( 'This page was open for too long. Please reload it and try again.', 'bulk-price-converter-for-woocommerce' ), 403 );
		}
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( __( 'Only shop managers can change prices.', 'bulk-price-converter-for-woocommerce' ), 403 );
		}
		$do     = ( isset( $_POST['do'] ) ? sanitize_key( $_POST['do'] ) : '' );
		$id     = ( isset( $_POST['run'] ) ? sanitize_key( $_POST['run'] ) : '' );
		$plugin = alg_wc_bulk_price_converter();
		switch ( $do ) {

			case 'count':
				$atts = $plugin->tool->get_atts();
				wp_send_json_success( $plugin->tool->get_selection_text( count( $plugin->core->get_product_ids( $atts ) ), $atts ) );

			case 'check':
				$atts  = $plugin->tool->get_atts();
				$error = $plugin->tool->get_atts_error( $atts );
				if ( '' !== $error ) {
					wp_send_json_error( $error );
				}
				$run = $plugin->runs->create( $atts, $plugin->tool->describe( $atts ) );
				$this->send_run( $plugin->runs->work( $run['id'], self::STEP_SECONDS ) );

			case 'step':
				$this->send_run( $plugin->runs->work( $id, self::STEP_SECONDS ) );

			case 'apply':
				$run = $plugin->runs->start( $id );
				$this->send_run( is_wp_error( $run ) ? $run : $plugin->runs->work( $id, self::STEP_SECONDS ) );

			case 'undo':
				$last = $plugin->undo->get_info();
				$run  = $plugin->runs->get( $id );
				if ( ! $run || ( ( ! $last || $last['id'] !== $id ) && ! apply_filters( 'alg_wc_bpc_can_undo', false, $run ) ) ) {
					wp_send_json_error( __( 'There is no price change to undo.', 'bulk-price-converter-for-woocommerce' ) );
				}
				$run = ( 'undoing' === $run['status'] ? $run : $plugin->runs->undo( $id ) );
				$this->send_run( is_wp_error( $run ) ? $run : $plugin->runs->work( $id, self::STEP_SECONDS ) );

			case 'rows':
				$run = $plugin->runs->get( $id );
				if ( ! $run ) {
					wp_send_json_error( __( 'This review is no longer available. Please review the prices again.', 'bulk-price-converter-for-woocommerce' ) );
				}
				wp_send_json_success( $plugin->tool->get_rows_html(
					$run,
					( isset( $_POST['show'] ) ? sanitize_key( $_POST['show'] ) : 'all' ),
					( isset( $_POST['paged'] ) ? max( 1, absint( $_POST['paged'] ) ) : 1 )
				) );

		}
		do_action( 'alg_wc_bpc_ajax', $do, $id );
		wp_send_json_error( __( 'Something went wrong. Please reload the page and try again.', 'bulk-price-converter-for-woocommerce' ), 400 );
	}

	/**
	 * send_run.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 *
	 * @param   array|WP_Error $run Run.
	 */
	function send_run( $run ) {
		if ( is_wp_error( $run ) ) {
			wp_send_json_error( array( 'code' => $run->get_error_code(), 'message' => $run->get_error_message() ) );
		}
		$tool = alg_wc_bulk_price_converter()->tool;
		wp_send_json_success( array(
			'id'       => $run['id'],
			'status'   => $run['status'],
			'progress' => $tool->get_progress( $run ),
			'text'     => $tool->get_progress_text( $run ),
			'html'     => ( in_array( $run['status'], array( 'checked', 'done', 'undone' ), true ) ? $tool->get_run_html( $run ) : '' ),
		) );
	}

}

endif;

return new Alg_WC_Bulk_Price_Converter_Ajax();
