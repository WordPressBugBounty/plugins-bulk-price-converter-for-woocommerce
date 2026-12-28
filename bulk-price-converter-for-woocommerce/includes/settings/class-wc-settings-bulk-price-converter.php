<?php
/**
 * Bulk Price Converter - Settings
 *
 * @version 3.0.0
 * @since   1.0.0
 *
 * @author  WPFactory
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Alg_WC_Settings_Bulk_Price_Converter' ) ) :

class Alg_WC_Settings_Bulk_Price_Converter extends WC_Settings_Page {

	/**
	 * Constructor.
	 *
	 * @version 2.1.0
	 * @since   1.0.0
	 */
	function __construct() {
		$this->id    = 'alg_wc_bulk_price_converter';
		$this->label = __( 'Bulk Price Editor', 'bulk-price-converter-for-woocommerce' );
		parent::__construct();

		require_once plugin_dir_path( __FILE__ ) . 'class-alg-wc-bulk-price-converter-settings-section.php';
		require_once plugin_dir_path( __FILE__ ) . 'class-alg-wc-bulk-price-converter-settings-general.php';

	}

	/**
	 * output_sections.
	 *
	 * There is one section only, and the header has the tabs.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 *
	 * @see     Alg_WC_Bulk_Price_Converter_Header::output()
	 */
	function output_sections() {}

	/**
	 * output.
	 *
	 * Each group of settings is a card.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 */
	function output() {
		$header  = alg_wc_bulk_price_converter()->header;
		$pro_box = $header->get_pro_box();
		echo '<div class="alg-wc-bpc' . ( '' !== $pro_box ? ' has-pro-box' : '' ) . '">' . wp_kses_post( $pro_box ) . '<div class="alg-wc-bpc-main">';
		foreach ( $this->get_settings() as $field ) {
			if ( 'title' === $field['type'] ) {
				echo '<div class="alg-wc-bpc-card">';
			}
			if ( $this->is_locked( $field ) ) {
				ob_start();
				WC_Admin_Settings::output_fields( array( $field ) );
				echo preg_replace( '/<\\/th>/', $header->get_pro_badge() . '</th>', ob_get_clean(), 1 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped where it is built.
			} else {
				WC_Admin_Settings::output_fields( array( $field ) );
			}
			if ( 'sectionend' === $field['type'] ) {
				echo '</div>';
			}
		}
		echo '</div></div>';
	}

	/**
	 * is_locked.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 */
	function is_locked( $field ) {
		return isset( $field['custom_attributes']['disabled'] );
	}

	/**
	 * save_settings_for_current_section.
	 *
	 * Locked fields are not sent by the browser. Without this, their saved values would be replaced with empty values.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 */
	protected function save_settings_for_current_section() {
		WC_Admin_Settings::save_fields( array_values( array_filter( $this->get_settings(), function ( $field ) {
			return ! $this->is_locked( $field );
		} ) ) );
	}

	/**
	 * get_settings.
	 *
	 * @version 2.0.5
	 * @since   1.0.0
	 */
	function get_settings() {
		global $current_section;
		return array_merge(
			// Matches the filter registered in `Alg_WC_Bulk_Price_Converter_Settings_Section`.
			apply_filters( 'alg_wc_bulk_price_converter_get_settings_' . $current_section, array() ),
			array(
				array(
					'title'     => __( 'Reset settings', 'bulk-price-converter-for-woocommerce' ),
					'type'      => 'title',
					'id'        => $this->id . '_' . $current_section . '_reset_options',
				),
				array(
					'title'     => __( 'Reset', 'bulk-price-converter-for-woocommerce' ),
					'desc'      => __( 'Put the settings on this page back to their defaults when I save', 'bulk-price-converter-for-woocommerce' ),
					'id'        => $this->id . '_' . $current_section . '_reset',
					'default'   => 'no',
					'type'      => 'checkbox',
				),
				array(
					'type'      => 'sectionend',
					'id'        => $this->id . '_' . $current_section . '_reset_options',
				),
			)
		);
	}

	/**
	 * maybe_reset_settings.
	 *
	 * @version 1.5.0
	 * @since   1.5.0
	 */
	function maybe_reset_settings() {
		global $current_section;
		if ( 'yes' === get_option( $this->id . '_' . $current_section . '_reset', 'no' ) ) {
			foreach ( $this->get_settings() as $value ) {
				if ( isset( $value['id'] ) ) {
					$id = explode( '[', $value['id'] );
					delete_option( $id[0] );
				}
			}
			add_action( 'admin_notices', array( $this, 'admin_notice_settings_reset' ) );
		}
	}

	/**
	 * admin_notice_settings_reset.
	 *
	 * @version 2.0.0
	 * @since   1.5.0
	 */
	function admin_notice_settings_reset() {
		echo '<div class="notice notice-warning is-dismissible"><p><strong>' .
			esc_html__( 'Your settings have been reset.', 'bulk-price-converter-for-woocommerce' ) .
		'</strong></p></div>';
	}

	/**
	 * Save settings.
	 *
	 * @version 1.5.0
	 * @since   1.5.0
	 */
	function save() {
		parent::save();
		$this->maybe_reset_settings();
	}

}

endif;

return new Alg_WC_Settings_Bulk_Price_Converter();
