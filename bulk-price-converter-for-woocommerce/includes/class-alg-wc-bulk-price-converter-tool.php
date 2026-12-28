<?php
/**
 * Bulk Price Converter - Tool Class
 *
 * The admin page: what to change, which products, check and apply. And the history.
 *
 * @version 3.0.0
 * @since   1.4.0
 *
 * @author  WPFactory
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Alg_WC_Bulk_Price_Converter_Tool' ) ) :

class Alg_WC_Bulk_Price_Converter_Tool {

	/**
	 * Products and variations per page of the prices table.
	 *
	 * @since 3.0.0
	 */
	const ROWS = 50;

	/**
	 * Constructor.
	 *
	 * @version 3.0.0
	 * @since   1.4.0
	 */
	function __construct() {
		if ( is_admin() ) {
			add_action( 'admin_menu', array( $this, 'add_bulk_price_converter_tool' ), PHP_INT_MAX );
			add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
		}
	}

	/**
	 * enqueue_scripts.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 */
	function enqueue_scripts() {
		$header = alg_wc_bulk_price_converter()->header;
		if ( ! in_array( $header->get_screen(), array( 'tool', 'history' ), true ) ) {
			return;
		}
		wp_enqueue_style( 'woocommerce_admin_styles' );
		wp_enqueue_script( 'wc-enhanced-select' );
		wp_enqueue_script(
			'alg-wc-bpc-admin',
			alg_wc_bulk_price_converter()->plugin_url() . '/assets/js/alg-wc-bpc-admin.js',
			array( 'jquery', 'wc-enhanced-select' ),
			$header->get_file_version( 'assets/js/alg-wc-bpc-admin.js' ),
			true
		);
		wp_localize_script( 'alg-wc-bpc-admin', 'algWcBpc', array(
			'url'      => admin_url( 'admin-ajax.php', 'relative' ),
			'nonce'    => wp_create_nonce( 'alg_wc_bpc_action' ),
			'undo'     => __( 'Put back the prices from before this change? Prices you edited by hand on these products since then are replaced too.', 'bulk-price-converter-for-woocommerce' ),
			'undoOld'  => __( 'Put back the prices from before this change? Later changes to these products are replaced too, also changes by hand.', 'bulk-price-converter-for-woocommerce' ),
			'leave'    => __( 'Prices are still being changed.', 'bulk-price-converter-for-woocommerce' ),
			'stopping' => __( 'Stopping...', 'bulk-price-converter-for-woocommerce' ),
			'offline'  => __( 'The connection was lost. Nothing is broken: press Continue to go on where it stopped.', 'bulk-price-converter-for-woocommerce' ),
			'stopped'  => __( 'Stopped. Press Continue to go on where it stopped.', 'bulk-price-converter-for-woocommerce' ),
		) );
	}

	/**
	 * add_bulk_price_converter_tool.
	 *
	 * @version 2.1.0
	 */
	function add_bulk_price_converter_tool() {
		add_submenu_page(
			'woocommerce',
			__( 'Bulk Price Editor', 'bulk-price-converter-for-woocommerce' ),
			__( 'Bulk Price Editor', 'bulk-price-converter-for-woocommerce' ),
			'manage_woocommerce',
			'alg-wc-bulk-price-converter-tool',
			array( $this, 'create_bulk_price_converter_tool' )
		);
	}

	/**
	 * get_posted_number.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 *
	 * @return  float|mixed The default if the field is empty or not a number.
	 */
	function get_posted_number( $post, $key, $default ) {
		$value = ( isset( $post[ 'alg_wc_bpc_' . $key ] ) && is_scalar( $post[ 'alg_wc_bpc_' . $key ] ) ?
			str_replace( ',', '.', sanitize_text_field( wp_unslash( $post[ 'alg_wc_bpc_' . $key ] ) ) ) : '' );
		return ( is_numeric( $value ) ? (float) $value : $default );
	}

	/**
	 * get_posted_choice.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 *
	 * @param   string[] $choices Allowed values. The first one is the default.
	 */
	function get_posted_choice( $post, $key, $choices ) {
		$value = ( isset( $post[ 'alg_wc_bpc_' . $key ] ) && is_scalar( $post[ 'alg_wc_bpc_' . $key ] ) ? sanitize_text_field( wp_unslash( $post[ 'alg_wc_bpc_' . $key ] ) ) : '' );
		return ( in_array( $value, $choices, true ) ? $value : $choices[0] );
	}

	/**
	 * get_posted_slugs.
	 *
	 * `sanitize_text_field()` would remove letters of other alphabets, they are saved as `%d8%a7`.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 *
	 * @return  string[]
	 */
	function get_posted_slugs( $post, $key ) {
		$values = ( isset( $post[ 'alg_wc_bpc_' . $key ] ) ? array_filter( (array) wp_unslash( $post[ 'alg_wc_bpc_' . $key ] ), 'is_scalar' ) : array() );
		return array_values( array_filter( array_map( 'sanitize_title', $values ), 'strlen' ) );
	}

	/**
	 * get_posted_terms.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 *
	 * @return  string|string[] `any`, or a list of slugs.
	 */
	function get_posted_terms( $post, $key ) {
		$slugs = $this->get_posted_slugs( $post, $key );
		return ( empty( $slugs ) || in_array( 'any', $slugs, true ) ? 'any' : $slugs );
	}

	/**
	 * get_atts.
	 *
	 * @version 3.0.0
	 * @since   1.4.0
	 *
	 * @return  array Price change options, see `Alg_WC_Bulk_Price_Converter_Core::get_default_atts()`.
	 */
	function get_atts() {
		$core  = alg_wc_bulk_price_converter()->core;
		$atts  = $core->get_default_atts();
		$nonce = ( isset( $_POST['alg_wc_bpc_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['alg_wc_bpc_nonce'] ) ) : '' );
		if ( ! wp_verify_nonce( $nonce, 'alg_wc_bpc_action' ) ) {
			return $atts;
		}
		$post = $_POST; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Each value is sanitized when it is read.

		// What to change
		$action = $this->get_posted_choice( $post, 'action', array( 'advanced', 'percent', 'amount', 'fixed', 'sale_set', 'sale_remove' ) );
		switch ( $action ) {
			case 'percent':
				$atts['percentage_prices_by'] = abs( $this->get_posted_number( $post, 'percent', 0 ) ) * ( 'down' === $this->get_posted_choice( $post, 'percent_direction', array( 'up', 'down' ) ) ? -1 : 1 );
				break;
			case 'amount':
				$atts['add_to_price'] = abs( $this->get_posted_number( $post, 'amount', 0 ) ) * ( 'down' === $this->get_posted_choice( $post, 'amount_direction', array( 'up', 'down' ) ) ? -1 : 1 );
				break;
			case 'fixed':
				$price                = $this->get_posted_number( $post, 'fixed_price', '' );
				$atts['direct_price'] = ( '' === $price ? '' : (string) max( 0, $price ) );
				break;
			case 'sale_set':
				$atts['action']        = 'sale_set';
				$atts['sale_off_type'] = $this->get_posted_choice( $post, 'sale_off_type', array( 'percent', 'amount' ) );
				$atts['sale_off']      = abs( $this->get_posted_number( $post, 'sale_off', 0 ) );
				break;
			case 'sale_remove':
				$atts['action'] = 'sale_remove';
				break;
			default:
				$price                           = $this->get_posted_number( $post, 'direct_price', '' );
				$atts['direct_price']            = ( '' === $price ? '' : (string) max( 0, $price ) );
				$atts['percentage_prices_by']    = $this->get_posted_number( $post, 'percentage_prices_by', 0 );
				$atts['multiply_prices_by']      = $this->get_posted_number( $post, 'multiply_prices_by', 1 );
				$atts['divide_prices_by']        = $this->get_posted_number( $post, 'divide_prices_by', 1 );
				$atts['add_to_price']            = $this->get_posted_number( $post, 'add_to_price', 0 );
				$atts['minus_to_price']          = $this->get_posted_number( $post, 'minus_to_price', 0 );
				$atts['pretty_prices_threshold'] = $this->get_posted_number( $post, 'pretty_prices_threshold', 0 );
		}
		$atts['price_types'] = $this->get_posted_choice( $post, 'price_types', array( 'both', 'sale_prices', 'regular_prices' ) );
		if ( 'sale_remove' !== $action ) {
			$atts['round_function'] = $this->get_posted_choice( $post, 'round_function', array( 'none', 'round', 'floor', 'ceil' ) );
			$atts['round_coef']     = $this->get_posted_number( $post, 'round_coef', 0 );
		}

		// Which products
		$atts['product_cats']   = $this->get_posted_terms( $post, 'product_cats' );
		$atts['product_tags']   = $this->get_posted_terms( $post, 'product_tags' );
		$atts['exclude_cats']   = $this->get_posted_slugs( $post, 'exclude_cats' );
		$atts['include_ids']    = wp_parse_id_list( isset( $post['alg_wc_bpc_include_ids'] ) ? $post['alg_wc_bpc_include_ids'] : array() );
		$atts['exclude_ids']    = wp_parse_id_list( isset( $post['alg_wc_bpc_exclude_ids'] ) ? $post['alg_wc_bpc_exclude_ids'] : array() );
		$atts['price_from']     = $this->get_posted_number( $post, 'price_from', '' );
		$atts['price_to']       = $this->get_posted_number( $post, 'price_to', '' );
		$atts['stock_status']   = $this->get_posted_choice( $post, 'stock_status', array( 'any', 'instock', 'outofstock', 'onbackorder' ) );
		$atts['on_sale']        = $this->get_posted_choice( $post, 'on_sale', array( 'any', 'yes', 'no' ) );
		$atts['product_status'] = $this->get_posted_choice( $post, 'product_status', array( 'any', 'publish' ) );
		foreach ( $core->alg_wc_get_attribute_taxonomies() as $taxn ) {
			$atts[ 'pa_' . $taxn->attribute_name ] = $this->get_posted_terms( $post, 'product_attribute_pa_' . $taxn->attribute_name );
		}

		// Mode
		$atts['is_preview'] = isset( $post['alg_wc_bpc_preview_prices'] );
		$atts['is_change']  = isset( $post['alg_wc_bpc_change_prices'] );

		return apply_filters( 'alg_wc_bpc_atts', $atts, $post, $this );
	}

	/**
	 * get_atts_error.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 *
	 * @return  string Empty if everything is fine.
	 */
	function get_atts_error( $atts ) {
		if ( 'sale_set' === $atts['action'] ) {
			if ( $atts['sale_off'] <= 0 ) {
				return __( 'Step 1: enter how much to take off the regular price.', 'bulk-price-converter-for-woocommerce' );
			}
			if ( 'percent' === $atts['sale_off_type'] && $atts['sale_off'] >= 100 ) {
				return __( 'Step 1: a sale of 100% or more would make the products free. Enter a number below 100.', 'bulk-price-converter-for-woocommerce' );
			}
		} elseif ( 'prices' === $atts['action'] ) {
			if ( $atts['multiply_prices_by'] <= 0 ) {
				return __( 'Step 1: "Multiply by" must be more than zero.', 'bulk-price-converter-for-woocommerce' );
			}
			if (
				'' === $atts['direct_price'] && ! $atts['percentage_prices_by'] && 1.0 === (float) $atts['multiply_prices_by'] && 1.0 === (float) $atts['divide_prices_by'] &&
				! $atts['add_to_price'] && ! $atts['minus_to_price'] && 'none' === $atts['round_function'] && ! $atts['pretty_prices_threshold'] && ! apply_filters( 'alg_wc_bpc_has_change', false, $atts )
			) {
				return __( 'Step 1: enter the new price, or how much to change.', 'bulk-price-converter-for-woocommerce' );
			}
		}
		if ( '' !== $atts['price_from'] && '' !== $atts['price_to'] && $atts['price_from'] > $atts['price_to'] ) {
			return __( 'Step 2: the lowest price is higher than the highest price.', 'bulk-price-converter-for-woocommerce' );
		}
		return apply_filters( 'alg_wc_bpc_atts_error', '', $atts );
	}

	/**
	 * format_number.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 */
	function format_number( $number ) {
		return str_replace( '.', wc_get_price_decimal_separator(), (string) round( (float) $number, 6 ) );
	}

	/**
	 * format_price.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 *
	 * @return  string Plain text.
	 */
	function format_price( $price ) {
		return html_entity_decode( wp_strip_all_tags( wc_price( $price ) ), ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * describe.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 *
	 * @return  string The change in words, for the summary and the history.
	 */
	function describe( $atts ) {
		$parts = array();
		$types = array(
			'both'           => __( 'regular and sale prices', 'bulk-price-converter-for-woocommerce' ),
			'sale_prices'    => __( 'sale prices only', 'bulk-price-converter-for-woocommerce' ),
			'regular_prices' => __( 'regular prices only', 'bulk-price-converter-for-woocommerce' ),
		);
		if ( 'sale_remove' === $atts['action'] ) {
			$parts[] = __( 'Remove sale prices', 'bulk-price-converter-for-woocommerce' );
		} elseif ( 'sale_set' === $atts['action'] ) {
			$parts[] = sprintf(
				/* translators: %s: percentage or amount. */
				__( 'Put on sale: %s off the regular price', 'bulk-price-converter-for-woocommerce' ),
				( 'percent' === $atts['sale_off_type'] ? $this->format_number( $atts['sale_off'] ) . '%' : $this->format_price( $atts['sale_off'] ) )
			);
		} else {
			if ( '' !== $atts['direct_price'] ) {
				/* translators: %s: price. */
				$parts[] = sprintf( __( 'Set to %s', 'bulk-price-converter-for-woocommerce' ), $this->format_price( $atts['direct_price'] ) );
			}
			if ( $atts['percentage_prices_by'] ) {
				/* translators: %s: percentage or amount. */
				$parts[] = sprintf( ( $atts['percentage_prices_by'] > 0 ? __( 'Raise by %s', 'bulk-price-converter-for-woocommerce' ) : __( 'Lower by %s', 'bulk-price-converter-for-woocommerce' ) ), $this->format_number( abs( $atts['percentage_prices_by'] ) ) . '%' );
			}
			if ( 1.0 !== (float) $atts['multiply_prices_by'] ) {
				/* translators: %s: number. */
				$parts[] = sprintf( __( 'Multiply by %s', 'bulk-price-converter-for-woocommerce' ), $this->format_number( $atts['multiply_prices_by'] ) );
			}
			if ( $atts['add_to_price'] ) {
				/* translators: %s: percentage or amount. */
				$parts[] = sprintf( ( $atts['add_to_price'] > 0 ? __( 'Raise by %s', 'bulk-price-converter-for-woocommerce' ) : __( 'Lower by %s', 'bulk-price-converter-for-woocommerce' ) ), $this->format_price( abs( $atts['add_to_price'] ) ) );
			}
		}
		$parts = apply_filters( 'alg_wc_bpc_describe_change', $parts, $atts, $this );
		if ( 'prices' === $atts['action'] ) {
			$parts[] = $types[ $atts['price_types'] ];
		}
		return implode( ', ', array_merge( $parts, $this->describe_selection( $atts ) ) );
	}

	/**
	 * describe_selection.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 *
	 * @return  string[]
	 */
	function describe_selection( $atts ) {
		$parts = array();
		if ( ! alg_wc_bulk_price_converter()->core->is_any( $atts['product_cats'] ) ) {
			/* translators: %s: category names. */
			$parts[] = sprintf( __( 'in %s', 'bulk-price-converter-for-woocommerce' ), $this->get_slug_names( 'product_cat', $atts['product_cats'] ) );
		}
		if ( ! empty( $atts['exclude_cats'] ) ) {
			/* translators: %s: category names. */
			$parts[] = sprintf( __( 'not in %s', 'bulk-price-converter-for-woocommerce' ), $this->get_slug_names( 'product_cat', $atts['exclude_cats'] ) );
		}
		if ( ! empty( $atts['include_ids'] ) ) {
			$count = count( $atts['include_ids'] );
			/* translators: %s: number of products. */
			$parts[] = sprintf( _n( '%s picked product', '%s picked products', $count, 'bulk-price-converter-for-woocommerce' ), number_format_i18n( $count ) );
		}
		if ( ! empty( $atts['exclude_ids'] ) ) {
			$count = count( $atts['exclude_ids'] );
			/* translators: %s: number of products. */
			$parts[] = sprintf( _n( '%s product left out', '%s products left out', $count, 'bulk-price-converter-for-woocommerce' ), number_format_i18n( $count ) );
		}
		if ( '' !== $atts['price_from'] ) {
			/* translators: %s: price. */
			$parts[] = sprintf( __( 'priced from %s', 'bulk-price-converter-for-woocommerce' ), $this->format_price( $atts['price_from'] ) );
		}
		if ( '' !== $atts['price_to'] ) {
			/* translators: %s: price. */
			$parts[] = sprintf( __( 'priced up to %s', 'bulk-price-converter-for-woocommerce' ), $this->format_price( $atts['price_to'] ) );
		}
		if ( 'any' !== $atts['stock_status'] ) {
			$stock   = wc_get_product_stock_status_options();
			$parts[] = ( isset( $stock[ $atts['stock_status'] ] ) ? $stock[ $atts['stock_status'] ] : $atts['stock_status'] );
		}
		if ( 'any' !== $atts['on_sale'] ) {
			$parts[] = ( 'yes' === $atts['on_sale'] ? __( 'on sale now', 'bulk-price-converter-for-woocommerce' ) : __( 'not on sale now', 'bulk-price-converter-for-woocommerce' ) );
		}
		if ( 'publish' === $atts['product_status'] ) {
			$parts[] = __( 'published only', 'bulk-price-converter-for-woocommerce' );
		}
		return apply_filters( 'alg_wc_bpc_describe_selection', $parts, $atts, $this );
	}

	/**
	 * get_slug_names.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 */
	function get_slug_names( $taxonomy, $slugs ) {
		$names = array();
		foreach ( (array) $slugs as $slug ) {
			$term    = ( 'none' === $slug ? false : get_term_by( 'slug', $slug, $taxonomy ) );
			$names[] = ( $term ? html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ) : ( 'none' === $slug ? __( 'None', 'bulk-price-converter-for-woocommerce' ) : $slug ) );
		}
		return implode( ' + ', $names );
	}

	/**
	 * get_selection_text.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 */
	function get_selection_text( $count, $atts ) {
		if ( ! $count ) {
			return __( 'No products match. Change the filters above.', 'bulk-price-converter-for-woocommerce' );
		}
		if ( apply_filters( 'alg_wc_bpc_has_item_filter', ( '' !== $atts['price_from'] || '' !== $atts['price_to'] || 'any' !== $atts['stock_status'] || 'any' !== $atts['on_sale'] ), $atts ) ) {
			return sprintf(
				/* translators: %s: number of products. */
				_n( 'Up to %s product matches. The review in step 3 looks at the other filters.', 'Up to %s products match. The review in step 3 looks at the other filters.', $count, 'bulk-price-converter-for-woocommerce' ),
				number_format_i18n( $count )
			);
		}
		/* translators: %s: number of products. */
		return sprintf( _n( '%s product matches.', '%s products match.', $count, 'bulk-price-converter-for-woocommerce' ), number_format_i18n( $count ) );
	}

	/**
	 * get_products_count_text.
	 *
	 * @version 2.1.0
	 * @since   2.1.0
	 *
	 * @param   int $products   Number of products.
	 * @param   int $variations Number of variations.
	 * @return  string E.g. "3 products" or "3 products with 12 variations".
	 */
	function get_products_count_text( $products, $variations ) {
		$products   = (int) $products;
		$variations = (int) $variations;
		$text       = sprintf(
			/* translators: %s: number of products. */
			_n( '%s product', '%s products', $products, 'bulk-price-converter-for-woocommerce' ),
			number_format_i18n( $products )
		);
		if ( $variations > 0 ) {
			$text = sprintf(
				/* translators: 1: number of products, e.g. "3 products". 2: number of variations, e.g. "12 variations". */
				__( '%1$s with %2$s', 'bulk-price-converter-for-woocommerce' ),
				$text,
				sprintf(
					/* translators: %s: number of variations. */
					_n( '%s variation', '%s variations', $variations, 'bulk-price-converter-for-woocommerce' ),
					number_format_i18n( $variations )
				)
			);
		}
		return $text;
	}

	/**
	 * get_progress.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 *
	 * @return  int 0 to 100.
	 */
	function get_progress( $run ) {
		if ( 'checking' === $run['status'] ) {
			return ( $run['total'] ? (int) floor( 100 * $run['pos'] / $run['total'] ) : 100 );
		}
		return ( $run['chunks'] ? (int) floor( 100 * $run['chunk'] / $run['chunks'] ) : 100 );
	}

	/**
	 * get_progress_text.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 */
	function get_progress_text( $run ) {
		switch ( $run['status'] ) {
			case 'checking':
				/* translators: 1: number of products checked. 2: number of products in total. */
				return sprintf( __( 'Reviewing prices: %1$s of %2$s products', 'bulk-price-converter-for-woocommerce' ), number_format_i18n( $run['pos'] ), number_format_i18n( $run['total'] ) );
			case 'running':
				/* translators: 1: number of prices changed. 2: number of prices in total. */
				return sprintf( __( 'Changing prices: %1$s of %2$s', 'bulk-price-converter-for-woocommerce' ), number_format_i18n( $run['done'] ), number_format_i18n( $run['items'] ) );
			case 'undoing':
				/* translators: 1: number of prices put back. 2: number of prices in total. */
				return sprintf( __( 'Putting prices back: %1$s of %2$s', 'bulk-price-converter-for-woocommerce' ), number_format_i18n( $run['undone'] ), number_format_i18n( $run['done'] ) );
		}
		return '';
	}

	/**
	 * get_flag_texts.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 *
	 * @return  string[]
	 */
	function get_flag_texts() {
		return apply_filters( 'alg_wc_bpc_flag_texts', array(
			// Warnings
			'zero'          => __( 'New price is zero: customers get it for free', 'bulk-price-converter-for-woocommerce' ),
			'big_drop'      => __( 'Price drops by more than half', 'bulk-price-converter-for-woocommerce' ),
			'sale_later'    => __( 'The sale running now ends, and the new one starts later', 'bulk-price-converter-for-woocommerce' ),
			'sale_above'    => __( 'Sale price is higher than the regular price', 'bulk-price-converter-for-woocommerce' ),
			'again'         => __( 'Also changed by your last price change', 'bulk-price-converter-for-woocommerce' ),
			'limit_sale'    => __( 'Stopped at the sale price: the regular price cannot be lower', 'bulk-price-converter-for-woocommerce' ),
			'limit_regular' => __( 'Stopped at the regular price: the sale price cannot be higher', 'bulk-price-converter-for-woocommerce' ),
			// Not changed
			'bad_price'     => __( 'Not changed: the saved price is not a number. Fix it on the product page', 'bulk-price-converter-for-woocommerce' ),
			'no_regular'    => __( 'Not changed: no regular price', 'bulk-price-converter-for-woocommerce' ),
			'not_lower'     => __( 'Not changed: the sale price would not be lower than the regular price', 'bulk-price-converter-for-woocommerce' ),
			'edited'        => __( 'Not changed: somebody edited the price after the review', 'bulk-price-converter-for-woocommerce' ),
			'deleted'       => __( 'Not changed: the product was deleted after the review', 'bulk-price-converter-for-woocommerce' ),
			'same'          => __( 'Already have this price, or have no price to change', 'bulk-price-converter-for-woocommerce' ),
		) );
	}

	/**
	 * get_notes_html.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 *
	 * @return  string What to look at in this run: warnings and products that do not change.
	 */
	function get_notes_html( $run ) {
		$texts = $this->get_flag_texts();
		$html  = '';
		foreach ( array_merge( $run['flags'], $run['skipped'] ) as $flag => $count ) {
			if ( isset( $texts[ $flag ] ) ) {
				$html .= '<li' . ( 'same' === $flag ? '' : ' class="is-warning"' ) . '><strong>' . esc_html( number_format_i18n( $count ) ) . '</strong> ' . esc_html( $texts[ $flag ] ) . '</li>';
			}
		}
		return ( '' === $html ? '' : '<ul class="alg-wc-bpc-notes">' . $html . '</ul>' );
	}

	/**
	 * has_warnings.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 */
	function has_warnings( $run ) {
		return ( ! empty( $run['flags'] ) || array_diff_key( $run['skipped'], array( 'same' => 1 ) ) );
	}

	/**
	 * get_run_html.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 *
	 * @param   array $run Run with the status `checked`, `done` or `undone`.
	 */
	function get_run_html( $run ) {
		$html = '<div class="alg-wc-bpc-result is-' . esc_attr( $run['status'] ) . '" data-run="' . esc_attr( $run['id'] ) . '">';
		switch ( $run['status'] ) {

			case 'checked':
				$count = $this->get_products_count_text( $run['products'], $run['variations'] );
				if ( ! $run['items'] ) {
					$html .= '<p class="alg-wc-bpc-result__title" tabindex="-1">' . esc_html__( 'No prices would change.', 'bulk-price-converter-for-woocommerce' ) . '</p>' . $this->get_notes_html( $run );
					break;
				}
				$html .= '<p class="alg-wc-bpc-result__title" tabindex="-1">' . esc_html( sprintf(
					/* translators: %s: number of products, e.g. "3 products with 12 variations". */
					__( 'Ready to change %s. Nothing is changed yet.', 'bulk-price-converter-for-woocommerce' ),
					$count
				) ) . '</p>';
				$html .= '<p>' . esc_html( $run['label'] ) . '</p>';
				$html .= $this->get_notes_html( $run );
				$html .= $this->get_rows_html( $run );
				$html .= '<div class="alg-wc-bpc-actions">';
				$html .= '<button type="button" class="button button-primary alg-wc-bpc-apply">' . esc_html( sprintf(
					/* translators: %s: number of products, e.g. "3 products with 12 variations". */
					__( 'Change prices of %s', 'bulk-price-converter-for-woocommerce' ),
					$count
				) ) . '</button>';
				$html .= apply_filters( 'alg_wc_bpc_run_actions', '', $run );
				$html .= '<span class="alg-wc-bpc-hint">' . esc_html__( 'You can undo this afterwards.', 'bulk-price-converter-for-woocommerce' ) . '</span>';
				$html .= '</div>' . apply_filters( 'alg_wc_bpc_after_run_actions', '', $run );
				break;

			case 'done':
				$html .= '<p class="alg-wc-bpc-result__title" tabindex="-1">' . esc_html( sprintf(
					/* translators: %s: number of prices. */
					_n( 'Done. %s price changed.', 'Done. %s prices changed.', $run['done'], 'bulk-price-converter-for-woocommerce' ),
					number_format_i18n( $run['done'] )
				) ) . '</p>' . $this->get_notes_html( $run );
				$html .= '<div class="alg-wc-bpc-actions">';
				$html .= '<a class="button button-primary" href="' . esc_url( alg_wc_bulk_price_converter()->header->get_url( 'tool' ) ) . '">' . esc_html__( 'Make another change', 'bulk-price-converter-for-woocommerce' ) . '</a>';
				$html .= '<button type="button" class="button alg-wc-bpc-undo">' . esc_html__( 'Undo this change', 'bulk-price-converter-for-woocommerce' ) . '</button>';
				$html .= apply_filters( 'alg_wc_bpc_run_actions', '', $run );
				$html .= '</div>';
				break;

			case 'undone':
				$html .= '<p class="alg-wc-bpc-result__title" tabindex="-1">' . esc_html( sprintf(
					/* translators: %s: number of prices. */
					_n( 'Undo done. %s price is back to what it was before the change.', 'Undo done. %s prices are back to what they were before the change.', $run['undone'], 'bulk-price-converter-for-woocommerce' ),
					number_format_i18n( $run['undone'] )
				) ) . '</p>';
				$html .= '<div class="alg-wc-bpc-actions"><a class="button button-primary" href="' . esc_url( alg_wc_bulk_price_converter()->header->get_url( 'tool' ) ) . '">' . esc_html__( 'Make another change', 'bulk-price-converter-for-woocommerce' ) . '</a></div>';
		}
		return $html . '</div>';
	}

	/**
	 * get_rows.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 *
	 * @param   string $show `all` or `warnings`.
	 * @return  array  Items of one page, and the number of items.
	 */
	function get_rows( $run, $show, $paged ) {
		$rows  = array();
		$count = 0;
		$first = ( $paged - 1 ) * self::ROWS;
		for ( $i = 0; $i < $run['chunks']; $i++ ) {
			foreach ( alg_wc_bulk_price_converter()->runs->get_items( $run, $i ) as $id => $item ) {
				if ( 'warnings' === $show && empty( $item['f'] ) && in_array( $item['s'], array( '', 'done', 'undone' ), true ) ) {
					continue;
				}
				if ( $count >= $first && $count < $first + self::ROWS ) {
					$rows[ $id ] = $item;
				}
				$count++;
			}
		}
		return array( $rows, $count );
	}

	/**
	 * get_rows_html.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 */
	function get_rows_html( $run, $show = 'all', $paged = 1 ) {
		list( $rows, $count ) = $this->get_rows( $run, $show, $paged );
		$pages                = max( 1, (int) ceil( $count / self::ROWS ) );
		$texts                = $this->get_flag_texts();
		_prime_post_caches( array_merge( array_keys( $rows ), array_unique( array_filter( wp_list_pluck( $rows, 'p' ) ) ) ), false, true );
		$head = array(
			__( 'Product', 'bulk-price-converter-for-woocommerce' ),
			__( 'Regular price', 'bulk-price-converter-for-woocommerce' ),
			__( 'Sale price', 'bulk-price-converter-for-woocommerce' ),
			__( 'Customer pays', 'bulk-price-converter-for-woocommerce' ),
			__( 'Notes', 'bulk-price-converter-for-woocommerce' ),
		);
		$html = '<div class="alg-wc-bpc-rows">';
		if ( $this->has_warnings( $run ) ) {
			$html .= '<p class="alg-wc-bpc-show">';
			foreach ( array( 'all' => __( 'All', 'bulk-price-converter-for-woocommerce' ), 'warnings' => __( 'Only with notes', 'bulk-price-converter-for-woocommerce' ) ) as $id => $label ) {
				$html .= '<button type="button" class="button-link" data-show="' . $id . '" data-paged="1"' . ( $id === $show ? ' aria-current="true"' : '' ) . '>' . esc_html( $label ) . '</button> ';
			}
			$html .= '</p>';
		}
		$html .= '<table class="widefat alg-wc-bpc-table"><thead><tr>';
		foreach ( $head as $label ) {
			$html .= '<th scope="col">' . esc_html( $label ) . '</th>';
		}
		$html .= '</tr></thead><tbody>';
		foreach ( $rows as $id => $item ) {
			$notes = array_intersect_key( $texts, array_flip( array_merge( $item['f'], array( $item['s'] ) ) ) );
			$html .= '<tr' . ( empty( $notes ) ? '' : ' class="has-notes"' ) . '><td>' . $this->get_product_html( $id, $item ) . '</td>';
			foreach ( array( 0, 1, 2 ) as $i ) {
				$old   = ( isset( $item['o'][ $i ] ) ? $item['o'][ $i ] : '' );
				$new   = ( isset( $item['n'][ $i ] ) ? $item['n'][ $i ] : null );
				$html .= '<td data-label="' . esc_attr( $head[ $i + 1 ] ) . '">' . $this->get_price_change_html( $old, $new ) . '</td>';
			}
			$html .= '<td' . ( empty( $notes ) ? ' class="is-empty"' : '' ) . '>' . esc_html( implode( '. ', $notes ) ) . '</td></tr>';
		}
		$html .= '</tbody></table>';
		if ( $pages > 1 ) {
			$html .= '<p class="alg-wc-bpc-pages">';
			$html .= '<button type="button" class="button" data-show="' . esc_attr( $show ) . '" data-paged="' . ( $paged - 1 ) . '"' . disabled( $paged <= 1, true, false ) . '>' . esc_html__( 'Previous', 'bulk-price-converter-for-woocommerce' ) . '</button> ';
			/* translators: 1: page number. 2: number of pages. */
			$html .= '<span>' . esc_html( sprintf( __( 'Page %1$s of %2$s', 'bulk-price-converter-for-woocommerce' ), number_format_i18n( $paged ), number_format_i18n( $pages ) ) ) . '</span> ';
			$html .= '<button type="button" class="button" data-show="' . esc_attr( $show ) . '" data-paged="' . ( $paged + 1 ) . '"' . disabled( $paged >= $pages, true, false ) . '>' . esc_html__( 'Next', 'bulk-price-converter-for-woocommerce' ) . '</button>';
			$html .= '</p>';
		}
		return $html . '</div>';
	}

	/**
	 * get_product_html.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 */
	function get_product_html( $id, $item ) {
		$product = wc_get_product( $id );
		if ( ! $product ) {
			return '#' . (int) $id;
		}
		$parent_id = ( $product->get_parent_id() ? $product->get_parent_id() : $id );
		$html      = '<a href="' . esc_url( get_edit_post_link( $parent_id, 'raw' ) ) . '" target="_blank">' . esc_html( get_the_title( $parent_id ) ) . '</a>';
		if ( $product->is_type( 'variation' ) ) {
			$html .= '<br><small>' . esc_html( wp_strip_all_tags( wc_get_formatted_variation( $product, true, true ) ) ) . '</small>';
		}
		$status = get_post_status( $parent_id );
		if ( 'publish' !== $status ) {
			$object = get_post_status_object( $status );
			$html  .= ' <small class="alg-wc-bpc-status">' . esc_html( $object ? $object->label : $status ) . '</small>';
		}
		return $html;
	}

	/**
	 * get_price_change_html.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 *
	 * @param   string      $old Old price, can be empty.
	 * @param   string|null $new New price, `null` if it is not known.
	 */
	function get_price_change_html( $old, $new ) {
		$format = function ( $price ) {
			return ( is_numeric( $price ) ? esc_html( $this->format_price( $price ) ) : ( '' === (string) $price ? '<span class="alg-wc-bpc-none">' . esc_html__( 'none', 'bulk-price-converter-for-woocommerce' ) . '</span>' : esc_html( $price ) ) );
		};
		if ( null === $new || alg_wc_bulk_price_converter()->core->are_same_prices( array( $old ), array( $new ) ) ) {
			return $format( $old );
		}
		return '<del><span class="screen-reader-text">' . esc_html__( 'Old price:', 'bulk-price-converter-for-woocommerce' ) . ' </span>' . $format( $old ) . '</del> ' .
			'<ins><span class="screen-reader-text">' . esc_html__( 'New price:', 'bulk-price-converter-for-woocommerce' ) . ' </span>' . $format( $new ) . '</ins>';
	}

	/**
	 * format_time.
	 *
	 * @version 3.0.0
	 * @since   2.1.0
	 *
	 * @param   int $timestamp Unix timestamp.
	 * @return  string Date and time in the site's time zone.
	 */
	function format_time( $timestamp ) {
		/* translators: 1: date. 2: time. */
		return sprintf( __( '%1$s at %2$s', 'bulk-price-converter-for-woocommerce' ), wp_date( get_option( 'date_format' ), $timestamp ), wp_date( get_option( 'time_format' ), $timestamp ) );
	}

	/**
	 * get_run_label.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 */
	function get_run_label( $run ) {
		return ( '' !== $run['label'] ? $run['label'] : __( 'Price change', 'bulk-price-converter-for-woocommerce' ) );
	}

	/**
	 * get_change_html.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 *
	 * @return  string One change in the history, or the last change on the first tab.
	 */
	function get_change_html( $run, $is_last ) {
		$user     = ( $run['user_id'] ? get_userdata( $run['user_id'] ) : false );
		$statuses = array(
			'running' => __( 'Stopped halfway', 'bulk-price-converter-for-woocommerce' ),
			'undoing' => __( 'Undo stopped halfway', 'bulk-price-converter-for-woocommerce' ),
			'undone'  => __( 'Undone', 'bulk-price-converter-for-woocommerce' ),
		);
		$html  = '<div class="alg-wc-bpc-change" data-run="' . esc_attr( $run['id'] ) . '">';
		$html .= '<div class="alg-wc-bpc-change__text"><strong>' . esc_html( $this->get_run_label( $run ) ) . '</strong>';
		if ( isset( $statuses[ $run['status'] ] ) ) {
			$html .= ' <span class="alg-wc-bpc-status">' . esc_html( $statuses[ $run['status'] ] ) . '</span>';
		}
		$html .= '<p>' . esc_html( implode( ' | ', array_filter( array(
			$this->format_time( $run['time'] ),
			( 'schedule' === $run['source'] ? __( 'Planned change', 'bulk-price-converter-for-woocommerce' ) : ( $user ? $user->display_name : '' ) ),
			( in_array( $run['status'], array( 'running', 'undoing' ), true ) ? $this->get_progress_text( $run ) : $this->get_products_count_text( $run['products'], $run['variations'] ) ),
		) ) ) ) . '</p>' . apply_filters( 'alg_wc_bpc_change_info', '', $run ) . '</div>';
		$html .= '<div class="alg-wc-bpc-actions">';
		if ( in_array( $run['status'], array( 'running', 'undoing' ), true ) ) {
			$html .= '<button type="button" class="button button-primary alg-wc-bpc-continue">' . esc_html__( 'Continue', 'bulk-price-converter-for-woocommerce' ) . '</button>';
		}
		if ( in_array( $run['status'], array( 'running', 'done' ), true ) && ( $is_last || apply_filters( 'alg_wc_bpc_can_undo', false, $run ) ) ) {
			$html .= '<button type="button" class="button alg-wc-bpc-undo"' . ( $is_last ? '' : ' data-old="1"' ) . '>' . esc_html__( 'Undo', 'bulk-price-converter-for-woocommerce' ) . '</button>';
		}
		$html .= '<button type="button" class="button alg-wc-bpc-see" aria-expanded="false">' . esc_html__( 'See prices', 'bulk-price-converter-for-woocommerce' ) . '</button>';
		$html .= apply_filters( 'alg_wc_bpc_run_actions', '', $run );
		return $html . '</div><div class="alg-wc-bpc-change__rows" hidden></div></div>';
	}

	/**
	 * create_bulk_price_converter_tool.
	 *
	 * @version 3.0.0
	 */
	function create_bulk_price_converter_tool() {
		$header  = alg_wc_bulk_price_converter()->header;
		$changes = alg_wc_bulk_price_converter()->runs->get_changes();
		$pro_box = $header->get_pro_box();
		echo '<div class="wrap alg-wc-bpc-wrap"><h1 class="screen-reader-text">' . esc_html__( 'Bulk Price Editor', 'bulk-price-converter-for-woocommerce' ) . '</h1><hr class="wp-header-end">';
		echo '<noscript><div class="notice notice-error"><p>' . esc_html__( 'This page needs JavaScript. Please turn it on in your browser.', 'bulk-price-converter-for-woocommerce' ) . '</p></div></noscript>';
		echo '<div class="alg-wc-bpc' . ( '' !== $pro_box ? ' has-pro-box' : '' ) . '">' . wp_kses_post( $pro_box ) . '<div class="alg-wc-bpc-main">';
		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped where it is built.
		if ( 'history' === $header->get_screen() ) {
			echo apply_filters( 'alg_wc_bpc_before_history', '' );
			echo '<div class="alg-wc-bpc-card"><h2>' . esc_html__( 'History', 'bulk-price-converter-for-woocommerce' ) . '</h2>';
			echo '<p class="alg-wc-bpc-intro">' . esc_html( apply_filters( 'alg_wc_bpc_history_intro', __( 'Your last price change. Undo puts all its old prices back.', 'bulk-price-converter-for-woocommerce' ) ) ) . '</p>';
			if ( empty( $changes ) ) {
				echo '<p class="alg-wc-bpc-intro"><em>' . esc_html__( 'No price changes yet.', 'bulk-price-converter-for-woocommerce' ) . '</em></p>';
			}
			foreach ( $changes as $i => $run ) {
				echo $this->get_change_html( $run, 0 === $i );
			}
			echo '</div>';
		} else {
			if ( ! empty( $changes ) && 'undone' !== $changes[0]['status'] ) {
				echo '<div class="alg-wc-bpc-card alg-wc-bpc-last"><h2>' . esc_html__( 'Last change', 'bulk-price-converter-for-woocommerce' ) . '</h2>' . $this->get_change_html( $changes[0], true ) . '</div>';
			}
			echo apply_filters( 'alg_wc_bpc_before_form', '' );
			$this->output_form();
		}
		// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<div id="alg-wc-bpc-progress" class="alg-wc-bpc-card alg-wc-bpc-progress" hidden>' .
			'<p role="status"></p><progress max="100" value="0" aria-label="' . esc_attr__( 'Progress', 'bulk-price-converter-for-woocommerce' ) . '"></progress> ' .
			'<button type="button" class="button alg-wc-bpc-stop">' . esc_html__( 'Stop', 'bulk-price-converter-for-woocommerce' ) . '</button>' .
			'<button type="button" class="button button-primary alg-wc-bpc-resume" hidden>' . esc_html__( 'Continue', 'bulk-price-converter-for-woocommerce' ) . '</button></div>';
		echo '<div id="alg-wc-bpc-result"></div>';
		echo '</div></div></div>';
	}

	/**
	 * output_field.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 *
	 * @param   array $field {
	 *     @type string $name   Without the `alg_wc_bpc_` prefix.
	 *     @type string $label  Label.
	 *     @type string $type   `number`, `select`, `terms`, `products`.
	 *     @type string $desc   Help text.
	 *     @type bool   $is_pro Locked in the free version.
	 * }
	 */
	function output_field( $field ) {
		$field = array_merge( array( 'type' => 'number', 'desc' => '', 'is_pro' => false, 'value' => '', 'options' => array(), 'min' => '0', 'unit' => '', 'before' => array(), 'placeholder' => '' ), $field );
		$id    = 'alg_wc_bpc_' . $field['name'];
		$lock  = ( $field['is_pro'] ? apply_filters( 'alg_wc_bpc_settings', 'disabled' ) : '' );
		$lock  = ( '' !== $lock ? ' disabled' : '' );
		$desc  = ( '' !== $field['desc'] ? ' aria-describedby="' . esc_attr( $id ) . '_desc"' : '' );
		$step  = 1 / pow( 10, min( 10, max( 0, (int) get_option( 'alg_wc_bulk_price_converter_step', 6 ) ) ) );
		echo '<div class="alg-wc-bpc-field"><div class="alg-wc-bpc-field__label"><label for="' . esc_attr( $id ) . '">' . esc_html( $field['label'] ) . '</label>' .
			( $field['is_pro'] ? wp_kses_post( alg_wc_bulk_price_converter()->header->get_pro_badge() ) : '' ) . '</div><div class="alg-wc-bpc-field__input"><div class="alg-wc-bpc-field__row">';
		if ( ! empty( $field['before'] ) ) {
			echo '<select name="alg_wc_bpc_' . esc_attr( $field['before']['name'] ) . '" aria-label="' . esc_attr( $field['before']['label'] ) . '"' . esc_attr( $lock ) . '>';
			$this->output_options( $field['before']['options'], '' );
			echo '</select>';
		}
		switch ( $field['type'] ) {
			case 'select':
				echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $id ) . '"' . esc_attr( $lock ) . $desc . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
				$this->output_options( $field['options'], $field['value'] );
				echo '</select>';
				break;
			case 'terms':
				echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $id ) . '[]" multiple class="wc-enhanced-select" data-placeholder="' . esc_attr( $field['placeholder'] ) . '"' . esc_attr( $lock ) . $desc . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
				$this->output_options( $field['options'], '' );
				echo '</select>';
				break;
			case 'products':
				echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $id ) . '[]" multiple class="wc-product-search" data-action="woocommerce_json_search_products_and_variations" data-placeholder="' . esc_attr__( 'Search for a product', 'bulk-price-converter-for-woocommerce' ) . '"' . $desc . '></select>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
				break;
			default:
				echo '<input type="' . esc_attr( $field['type'] ) . '" id="' . esc_attr( $id ) . '" name="' . esc_attr( $id ) . '" value="' . esc_attr( $field['value'] ) . '"' .
					( 'number' === $field['type'] ? ' step="' . esc_attr( rtrim( number_format( $step, 10, '.', '' ), '0' ) ) . '"' . ( '' !== $field['min'] ? ' min="' . esc_attr( $field['min'] ) . '"' : '' ) : '' ) .
					esc_attr( $lock ) . $desc . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
		}
		echo ( '' !== $field['unit'] ? '<span class="alg-wc-bpc-unit">' . esc_html( $field['unit'] ) . '</span>' : '' ) . '</div>';
		echo ( '' !== $field['desc'] ? '<p class="description" id="' . esc_attr( $id ) . '_desc">' . esc_html( $field['desc'] ) . '</p>' : '' );
		echo '</div></div>';
	}

	/**
	 * output_options.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 */
	function output_options( $options, $value ) {
		foreach ( $options as $id => $label ) {
			echo '<option value="' . esc_attr( $id ) . '"' . selected( (string) $id, (string) $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
	}

	/**
	 * get_terms_options.
	 *
	 * @version 3.0.0
	 * @since   1.4.0
	 *
	 * @param   string $none Label for products without a term, empty to leave it out.
	 * @return  string[] Slugs and names, subcategories below their parents.
	 */
	function get_terms_options( $taxonomy, $none = '' ) {
		$options = ( '' !== $none ? array( 'none' => $none ) : array() );
		$terms   = get_terms( array( 'taxonomy' => $taxonomy, 'orderby' => 'name', 'hide_empty' => false ) );
		if ( empty( $terms ) || is_wp_error( $terms ) ) {
			return $options;
		}
		$by_parent = array();
		$ids       = wp_list_pluck( $terms, 'term_id' );
		foreach ( $terms as $term ) {
			$by_parent[ in_array( $term->parent, $ids, true ) ? $term->parent : 0 ][] = $term;
		}
		$add = function ( $parent, $path ) use ( &$add, &$options, $by_parent ) {
			foreach ( ( isset( $by_parent[ $parent ] ) ? $by_parent[ $parent ] : array() ) as $term ) {
				$name                   = $path . html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' );
				$options[ $term->slug ] = $name;
				$add( $term->term_id, $name . ' > ' );
			}
		};
		$add( 0, '' );
		return $options;
	}

	/**
	 * output_form.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 */
	function output_form() {
		$currency = html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' );
		$up_down  = array(
			'up'   => __( 'Raise by', 'bulk-price-converter-for-woocommerce' ),
			'down' => __( 'Lower by', 'bulk-price-converter-for-woocommerce' ),
		);
		$actions  = array(
			'percent'     => array( __( 'Raise or lower by %', 'bulk-price-converter-for-woocommerce' ), __( 'For example 10% more', 'bulk-price-converter-for-woocommerce' ) ),
			'amount'      => array( __( 'Raise or lower by an amount', 'bulk-price-converter-for-woocommerce' ), __( 'For example 5 less', 'bulk-price-converter-for-woocommerce' ) ),
			'fixed'       => array( __( 'Set one price', 'bulk-price-converter-for-woocommerce' ), __( 'The same price for all', 'bulk-price-converter-for-woocommerce' ) ),
			'sale_set'    => array( __( 'Put on sale', 'bulk-price-converter-for-woocommerce' ), __( 'Sale price from the regular price', 'bulk-price-converter-for-woocommerce' ) ),
			'sale_remove' => array( __( 'Remove sales', 'bulk-price-converter-for-woocommerce' ), __( 'Back to the regular price', 'bulk-price-converter-for-woocommerce' ) ),
			'advanced'    => array( __( 'Advanced', 'bulk-price-converter-for-woocommerce' ), __( 'Multiply, divide and combine', 'bulk-price-converter-for-woocommerce' ) ),
		);
		?>
		<form id="alg-wc-bpc-form" method="post" action="">
			<?php wp_nonce_field( 'alg_wc_bpc_action', 'alg_wc_bpc_nonce' ); ?>
			<div class="alg-wc-bpc-card">
				<h2><span class="alg-wc-bpc-step">1</span> <?php esc_html_e( 'What to change', 'bulk-price-converter-for-woocommerce' ); ?></h2>
				<fieldset class="alg-wc-bpc-tiles">
					<legend class="screen-reader-text"><?php esc_html_e( 'What to change', 'bulk-price-converter-for-woocommerce' ); ?></legend>
					<?php foreach ( $actions as $id => $action ) : ?>
						<label><input type="radio" name="alg_wc_bpc_action" value="<?php echo esc_attr( $id ); ?>"<?php checked( 'percent', $id ); ?>><strong><?php echo esc_html( $action[0] ); ?></strong> <span><?php echo esc_html( $action[1] ); ?></span></label>
					<?php endforeach; ?>
				</fieldset>
				<div data-for="percent"><?php
					$this->output_field( array( 'name' => 'percent', 'label' => __( 'How much', 'bulk-price-converter-for-woocommerce' ), 'unit' => '%',
						'before' => array( 'name' => 'percent_direction', 'label' => __( 'Raise or lower', 'bulk-price-converter-for-woocommerce' ), 'options' => $up_down ) ) );
				?></div>
				<div data-for="amount"><?php
					$this->output_field( array( 'name' => 'amount', 'label' => __( 'How much', 'bulk-price-converter-for-woocommerce' ), 'unit' => $currency,
						'before' => array( 'name' => 'amount_direction', 'label' => __( 'Raise or lower', 'bulk-price-converter-for-woocommerce' ), 'options' => $up_down ) ) );
				?></div>
				<div data-for="fixed"><?php
					$this->output_field( array( 'name' => 'fixed_price', 'label' => __( 'New price', 'bulk-price-converter-for-woocommerce' ), 'unit' => $currency ) );
				?></div>
				<div data-for="sale_set"><?php
					$this->output_field( array( 'name' => 'sale_off', 'label' => __( 'Off the regular price', 'bulk-price-converter-for-woocommerce' ),
						'desc'   => __( 'Regular prices stay. Existing sale prices are replaced.', 'bulk-price-converter-for-woocommerce' ),
						'before' => array( 'name' => 'sale_off_type', 'label' => __( 'Percent or amount', 'bulk-price-converter-for-woocommerce' ), 'options' => array(
							'percent' => __( 'Percent (%)', 'bulk-price-converter-for-woocommerce' ),
							/* translators: %s: currency symbol. */
							'amount'  => sprintf( __( 'Amount (%s)', 'bulk-price-converter-for-woocommerce' ), $currency ),
						) ) ) );
					$this->output_field( array( 'name' => 'sale_from', 'type' => 'date', 'label' => __( 'Sale starts', 'bulk-price-converter-for-woocommerce' ), 'is_pro' => true, 'desc' => __( 'Empty: right away.', 'bulk-price-converter-for-woocommerce' ) ) );
					$this->output_field( array( 'name' => 'sale_to', 'type' => 'date', 'label' => __( 'Last day of the sale', 'bulk-price-converter-for-woocommerce' ), 'is_pro' => true, 'desc' => __( 'Empty: no end.', 'bulk-price-converter-for-woocommerce' ) ) );
				?></div>
				<div data-for="sale_remove"><p class="alg-wc-bpc-intro"><?php esc_html_e( 'Sale prices and sale dates are removed. Customers pay the regular price again.', 'bulk-price-converter-for-woocommerce' ); ?></p></div>
				<div data-for="advanced">
					<p class="alg-wc-bpc-intro"><?php esc_html_e( 'You can fill in more than one field. They are applied from top to bottom. Leave a field empty if you do not need it.', 'bulk-price-converter-for-woocommerce' ); ?></p>
					<?php
					$this->output_field( array( 'name' => 'direct_price', 'label' => __( 'Start from this price', 'bulk-price-converter-for-woocommerce' ), 'unit' => $currency, 'desc' => __( 'Instead of the current price of each product.', 'bulk-price-converter-for-woocommerce' ) ) );
					$this->output_field( array( 'name' => 'percentage_prices_by', 'label' => __( 'Change by percent', 'bulk-price-converter-for-woocommerce' ), 'unit' => '%', 'min' => '', 'desc' => __( 'With a minus the price goes down: -10', 'bulk-price-converter-for-woocommerce' ) ) );
					$this->output_field( array( 'name' => 'multiply_prices_by', 'label' => __( 'Multiply by', 'bulk-price-converter-for-woocommerce' ) ) );
					$this->output_field( array( 'name' => 'divide_prices_by', 'label' => __( 'Divide by', 'bulk-price-converter-for-woocommerce' ), 'is_pro' => true ) );
					$this->output_field( array( 'name' => 'add_to_price', 'label' => __( 'Add', 'bulk-price-converter-for-woocommerce' ), 'unit' => $currency, 'min' => '' ) );
					$this->output_field( array( 'name' => 'minus_to_price', 'label' => __( 'Subtract', 'bulk-price-converter-for-woocommerce' ), 'unit' => $currency, 'min' => '', 'is_pro' => true ) );
					?>
				</div>
				<div data-for="percent amount fixed advanced"><?php
					$this->output_field( array( 'name' => 'price_types', 'type' => 'select', 'value' => 'both', 'label' => __( 'Which prices', 'bulk-price-converter-for-woocommerce' ), 'options' => array(
						'both'           => __( 'Regular and sale prices', 'bulk-price-converter-for-woocommerce' ),
						'regular_prices' => __( 'Regular prices only', 'bulk-price-converter-for-woocommerce' ),
						'sale_prices'    => __( 'Sale prices only', 'bulk-price-converter-for-woocommerce' ),
					) ) );
				?></div>
				<div data-for="percent amount fixed sale_set advanced">
					<details class="alg-wc-bpc-more">
						<summary><?php esc_html_e( 'Rounding and lowest price', 'bulk-price-converter-for-woocommerce' ); echo wp_kses_post( alg_wc_bulk_price_converter()->header->get_pro_badge() ); ?></summary>
						<?php
						$this->output_field( array( 'name' => 'round_function', 'type' => 'select', 'value' => 'none', 'is_pro' => true, 'label' => __( 'Round prices', 'bulk-price-converter-for-woocommerce' ), 'options' => array(
							'none'  => __( 'Do not round', 'bulk-price-converter-for-woocommerce' ),
							'round' => __( 'To the nearest', 'bulk-price-converter-for-woocommerce' ),
							'floor' => __( 'Always down', 'bulk-price-converter-for-woocommerce' ),
							'ceil'  => __( 'Always up', 'bulk-price-converter-for-woocommerce' ),
						) ) );
						$this->output_field( array( 'name' => 'round_coef', 'is_pro' => true, 'value' => '0.05', 'label' => __( 'Round to steps of', 'bulk-price-converter-for-woocommerce' ), 'desc' => __( 'For example 0.05, 1, 10 or 1000. Used only if prices are rounded.', 'bulk-price-converter-for-woocommerce' ) ) );
						$this->output_field( array( 'name' => 'price_ending', 'type' => 'select', 'is_pro' => true, 'label' => __( 'End prices in', 'bulk-price-converter-for-woocommerce' ), 'options' => array(
							''   => __( 'No change', 'bulk-price-converter-for-woocommerce' ),
							'99' => '.99',
							'95' => '.95',
							'90' => '.90',
						), 'desc' => __( 'The nearest price with this ending, for example 19.99.', 'bulk-price-converter-for-woocommerce' ) ) );
						?>
						<div data-for="advanced"><?php
							$this->output_field( array( 'name' => 'pretty_prices_threshold', 'is_pro' => true, 'label' => __( '"Pretty prices" limit', 'bulk-price-converter-for-woocommerce' ), 'desc' => __( 'Prices below this limit end in .99 (48.99), prices from this limit end in 9 (119). Empty: not used.', 'bulk-price-converter-for-woocommerce' ) ) );
						?></div>
						<?php
						$this->output_field( array( 'name' => 'floor', 'is_pro' => true, 'label' => __( 'Never go below', 'bulk-price-converter-for-woocommerce' ), 'unit' => '',
							'desc'   => __( 'Empty: no limit. The cost is the one saved in WooCommerce.', 'bulk-price-converter-for-woocommerce' ),
							'before' => array( 'name' => 'floor_type', 'label' => __( 'Kind of limit', 'bulk-price-converter-for-woocommerce' ), 'options' => array(
								/* translators: %s: currency symbol. */
								'price' => sprintf( __( 'This price (%s)', 'bulk-price-converter-for-woocommerce' ), $currency ),
								'cost'  => __( 'Product cost plus (%)', 'bulk-price-converter-for-woocommerce' ),
							) ) ) );
						?>
					</details>
				</div>
			</div>
			<div class="alg-wc-bpc-card">
				<h2><span class="alg-wc-bpc-step">2</span> <?php esc_html_e( 'Which products', 'bulk-price-converter-for-woocommerce' ); ?></h2>
				<?php
				$categories = $this->get_terms_options( 'product_cat', __( 'Products without a category', 'bulk-price-converter-for-woocommerce' ) );
				$this->output_field( array( 'name' => 'product_cats', 'type' => 'terms', 'label' => __( 'Categories', 'bulk-price-converter-for-woocommerce' ), 'placeholder' => __( 'All products', 'bulk-price-converter-for-woocommerce' ), 'options' => $categories, 'desc' => __( 'Subcategories are included. A product in two categories is changed once.', 'bulk-price-converter-for-woocommerce' ) ) );
				unset( $categories['none'] );
				?>
				<details class="alg-wc-bpc-more">
					<summary><?php esc_html_e( 'More filters', 'bulk-price-converter-for-woocommerce' ); ?></summary>
					<?php
					$this->output_field( array( 'name' => 'exclude_cats', 'type' => 'terms', 'label' => __( 'Leave out categories', 'bulk-price-converter-for-woocommerce' ), 'options' => $categories ) );
					$this->output_field( array( 'name' => 'include_ids', 'type' => 'products', 'label' => __( 'Only these products', 'bulk-price-converter-for-woocommerce' ), 'desc' => __( 'Products or single variations.', 'bulk-price-converter-for-woocommerce' ) ) );
					$this->output_field( array( 'name' => 'exclude_ids', 'type' => 'products', 'label' => __( 'Leave out products', 'bulk-price-converter-for-woocommerce' ) ) );
					$this->output_field( array( 'name' => 'price_from', 'label' => __( 'Lowest price now', 'bulk-price-converter-for-woocommerce' ), 'unit' => $currency ) );
					$this->output_field( array( 'name' => 'price_to', 'label' => __( 'Highest price now', 'bulk-price-converter-for-woocommerce' ), 'unit' => $currency ) );
					$this->output_field( array( 'name' => 'on_sale', 'type' => 'select', 'label' => __( 'Sale', 'bulk-price-converter-for-woocommerce' ), 'options' => array(
						'any' => __( 'On sale or not', 'bulk-price-converter-for-woocommerce' ),
						'yes' => __( 'On sale now', 'bulk-price-converter-for-woocommerce' ),
						'no'  => __( 'Not on sale now', 'bulk-price-converter-for-woocommerce' ),
					) ) );
					$this->output_field( array( 'name' => 'stock_status', 'type' => 'select', 'label' => __( 'Stock', 'bulk-price-converter-for-woocommerce' ), 'options' => array( 'any' => __( 'In stock or not', 'bulk-price-converter-for-woocommerce' ) ) + wc_get_product_stock_status_options() ) );
					$this->output_field( array( 'name' => 'product_status', 'type' => 'select', 'label' => __( 'Status', 'bulk-price-converter-for-woocommerce' ), 'options' => array(
						'any'     => __( 'All, also drafts and private products', 'bulk-price-converter-for-woocommerce' ),
						'publish' => __( 'Published only', 'bulk-price-converter-for-woocommerce' ),
					) ) );
					$this->output_field( array( 'name' => 'product_tags', 'type' => 'terms', 'is_pro' => true, 'label' => __( 'Tags', 'bulk-price-converter-for-woocommerce' ), 'options' => $this->get_terms_options( 'product_tag', __( 'Products without a tag', 'bulk-price-converter-for-woocommerce' ) ) ) );
					foreach ( alg_wc_bulk_price_converter()->core->alg_wc_get_attribute_taxonomies() as $taxn ) {
						$this->output_field( array( 'name' => 'product_attribute_pa_' . $taxn->attribute_name, 'type' => 'terms', 'is_pro' => true, 'label' => $taxn->attribute_label,
							/* translators: %s: attribute name, e.g. "Color". */
							'options' => $this->get_terms_options( 'pa_' . $taxn->attribute_name, sprintf( __( 'Products without %s', 'bulk-price-converter-for-woocommerce' ), $taxn->attribute_label ) ) ) );
					}
					$this->output_field( array( 'name' => 'tax_class', 'type' => 'select', 'is_pro' => true, 'label' => __( 'Tax class', 'bulk-price-converter-for-woocommerce' ), 'options' => array( 'any' => __( 'All', 'bulk-price-converter-for-woocommerce' ), 'standard' => __( 'Standard', 'bulk-price-converter-for-woocommerce' ) ) + array_combine( WC_Tax::get_tax_class_slugs(), WC_Tax::get_tax_classes() ) ) );
					?>
				</details>
				<p id="alg-wc-bpc-count" class="alg-wc-bpc-count" role="status"></p>
			</div>
			<div class="alg-wc-bpc-card">
				<h2><span class="alg-wc-bpc-step">3</span> <?php esc_html_e( 'Review and apply', 'bulk-price-converter-for-woocommerce' ); ?></h2>
				<p class="alg-wc-bpc-intro"><?php esc_html_e( 'See the old and new prices first. Nothing changes until you confirm.', 'bulk-price-converter-for-woocommerce' ); ?></p>
				<div class="alg-wc-bpc-actions">
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Review', 'bulk-price-converter-for-woocommerce' ); ?></button>
					<button type="reset" class="button"><?php esc_html_e( 'Clear the form', 'bulk-price-converter-for-woocommerce' ); ?></button>
					<?php echo apply_filters( 'alg_wc_bpc_form_actions', '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped where it is built. ?>
				</div>
				<p id="alg-wc-bpc-error" class="alg-wc-bpc-error" role="alert"></p>
			</div>
		</form>
		<?php
	}

}

endif;

return new Alg_WC_Bulk_Price_Converter_Tool();
