<?php
/**
 * Bulk Price Converter - Header Class
 *
 * The bar at the top of the plugin's screens, with the tabs "Change prices", "History" and "Settings", and the stylesheet.
 *
 * @version 3.0.0
 * @since   3.0.0
 *
 * @author  WPFactory
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Alg_WC_Bulk_Price_Converter_Header' ) ) :

class Alg_WC_Bulk_Price_Converter_Header {

	/**
	 * Constructor.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 */
	function __construct() {
		if ( is_admin() ) {
			add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_style' ) );
			add_action( 'all_admin_notices', array( $this, 'output' ), 0 );
		}
	}

	/**
	 * get_screen.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 *
	 * @return  string `tool`, `history`, `settings`, or empty for other pages.
	 */
	function get_screen() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$page = ( isset( $_GET['page'] ) ? sanitize_key( $_GET['page'] ) : '' );
		if ( 'alg-wc-bulk-price-converter-tool' === $page ) {
			return ( isset( $_GET['view'] ) && 'history' === $_GET['view'] ? 'history' : 'tool' );
		}
		if ( 'wc-settings' === $page && isset( $_GET['tab'] ) && 'alg_wc_bulk_price_converter' === $_GET['tab'] ) {
			return 'settings';
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		return '';
	}

	/**
	 * get_url.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 *
	 * @param   string $screen `tool`, `history` or `settings`.
	 */
	function get_url( $screen ) {
		$urls = array(
			'tool'     => 'admin.php?page=alg-wc-bulk-price-converter-tool',
			'history'  => 'admin.php?page=alg-wc-bulk-price-converter-tool&view=history',
			'settings' => 'admin.php?page=wc-settings&tab=alg_wc_bulk_price_converter',
		);
		return admin_url( $urls[ $screen ] );
	}

	/**
	 * enqueue_style.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 */
	function enqueue_style() {
		if ( '' === $this->get_screen() ) {
			return;
		}
		wp_enqueue_style(
			'alg-wc-bpc-admin',
			alg_wc_bulk_price_converter()->plugin_url() . '/assets/css/alg-wc-bpc-admin.css',
			array(),
			$this->get_file_version( 'assets/css/alg-wc-bpc-admin.css' )
		);
	}

	/**
	 * get_file_version.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 *
	 * @return  string Caches must not serve an older file.
	 */
	function get_file_version( $file ) {
		return alg_wc_bulk_price_converter()->version . '.' . filemtime( alg_wc_bulk_price_converter()->plugin_path() . '/' . $file );
	}

	/**
	 * get_pro_url.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 */
	function get_pro_url() {
		return 'https://wpfactory.com/item/bulk-price-converter-for-woocommerce-plugin/';
	}

	/**
	 * get_pro_badge.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 *
	 * @return  string Nothing in Pro.
	 */
	function get_pro_badge() {
		return apply_filters( 'alg_wc_bpc_settings', ' <a class="alg-wc-bpc-pro-badge" target="_blank" href="' . esc_url( $this->get_pro_url() ) . '">' .
			esc_html__( 'Pro', 'bulk-price-converter-for-woocommerce' ) . '</a>' );
	}

	/**
	 * get_pro_box.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 *
	 * @return  string Nothing in Pro.
	 */
	function get_pro_box() {
		$features = array(
			__( 'Undo any earlier change, not only the last one', 'bulk-price-converter-for-woocommerce' ),
			__( 'Change prices later, and put them back at a set time', 'bulk-price-converter-for-woocommerce' ),
			__( 'Start and end dates for sales', 'bulk-price-converter-for-woocommerce' ),
			__( 'Round prices, end them in .99, and never go below a price or your cost', 'bulk-price-converter-for-woocommerce' ),
			__( 'Choose products by tag, attribute and tax class', 'bulk-price-converter-for-woocommerce' ),
			__( 'Save changes you make often, and download old and new prices as CSV', 'bulk-price-converter-for-woocommerce' ),
		);
		return apply_filters( 'alg_wc_bpc_settings', '<div class="alg-wc-bpc-card alg-wc-bpc-pro-box">' .
			'<h2>' . esc_html__( 'Do more with Pro', 'bulk-price-converter-for-woocommerce' ) . '</h2>' .
			'<ul><li>' . implode( '</li><li>', array_map( 'esc_html', $features ) ) . '</li></ul>' .
			'<a class="button button-primary" target="_blank" href="' . esc_url( $this->get_pro_url() ) . '">' . esc_html__( 'Get the Pro version', 'bulk-price-converter-for-woocommerce' ) . '</a>' .
		'</div>' );
	}

	/**
	 * output.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 */
	function output() {
		$screen = $this->get_screen();
		if ( '' === $screen ) {
			return;
		}
		$this->remove_library_title();
		$tabs = array(
			'tool'     => __( 'Change prices', 'bulk-price-converter-for-woocommerce' ),
			'history'  => __( 'History', 'bulk-price-converter-for-woocommerce' ),
			'settings' => __( 'Settings', 'bulk-price-converter-for-woocommerce' ),
		);
		?>
		<?php // The second class is for the scroll script of the WPFactory admin menu library. ?>
		<div class="alg-wc-bpc-header is-<?php echo esc_attr( $screen ); ?> wpfam-woocommerce-layout__header">
			<div class="alg-wc-bpc-header__top">
				<img src="<?php echo esc_url( alg_wc_bulk_price_converter()->plugin_url() . '/assets/images/icon.svg' ); ?>" alt="" width="40" height="40">
				<div class="alg-wc-bpc-header__name">
					<strong><?php esc_html_e( 'Price Update: Bulk Pricing Editor for WooCommerce', 'bulk-price-converter-for-woocommerce' ); ?></strong>
					<span><?php
						/* translators: %s: version number. */
						echo esc_html( sprintf( __( 'Version %s', 'bulk-price-converter-for-woocommerce' ), alg_wc_bulk_price_converter()->version ) );
					?></span>
				</div>
				<div class="alg-wc-bpc-header__links">
					<a href="https://wpfactory.com/docs/bulk-price-editor-for-woocommerce/" target="_blank"><?php esc_html_e( 'Documentation', 'bulk-price-converter-for-woocommerce' ); ?></a>
					<a href="https://wpfactory.com/contact-us/" target="_blank"><?php esc_html_e( 'Support', 'bulk-price-converter-for-woocommerce' ); ?></a>
				</div>
			</div>
			<nav class="alg-wc-bpc-header__tabs" aria-label="<?php esc_attr_e( 'Bulk Price Editor', 'bulk-price-converter-for-woocommerce' ); ?>">
				<?php foreach ( $tabs as $id => $title ) : ?>
					<a href="<?php echo esc_url( $this->get_url( $id ) ); ?>"<?php echo ( $id === $screen ? ' class="current" aria-current="page"' : '' ); ?>><?php echo esc_html( $title ); ?></a>
				<?php endforeach; ?>
			</nav>
		</div>
		<?php
	}

	/**
	 * remove_library_title.
	 *
	 * Removes the logo and title that the WPFactory admin menu library prints. For the plugin's settings tab only.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 */
	function remove_library_title() {
		global $wp_filter;
		if ( empty( $wp_filter['all_admin_notices'] ) ) {
			return;
		}
		foreach ( $wp_filter['all_admin_notices']->callbacks as $priority => $callbacks ) {
			foreach ( $callbacks as $callback ) {
				$function = $callback['function'];
				if (
					is_array( $function ) &&
					is_a( $function[0], 'WPFactory\\WPFactory_Admin_Menu\\WC_Settings_Menu_Item_Swapper' ) &&
					'add_page_title' === $function[1]
				) {
					remove_action( 'all_admin_notices', $function, $priority );
				}
			}
		}
	}

}

endif;

return new Alg_WC_Bulk_Price_Converter_Header();
