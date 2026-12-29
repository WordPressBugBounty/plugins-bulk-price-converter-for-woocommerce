<?php
/**
 * Bulk Price Converter - Core Class
 *
 * Finds the products and works out the new prices. It writes nothing: see `Alg_WC_Bulk_Price_Converter_Runs`.
 *
 * @version 3.0.0
 * @since   1.0.0
 *
 * @author  WPFactory
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Alg_WC_Bulk_Price_Converter_Core' ) ) :

class Alg_WC_Bulk_Price_Converter_Core {

	/**
	 * attribute_taxonomies.
	 */
	public $attribute_taxonomies;

	/**
	 * atts.
	 *
	 * @version 2.0.5
	 * @since   2.0.5
	 */
	public $atts;

	/**
	 * result.
	 *
	 * @version 2.0.5
	 * @since   2.0.5
	 */
	public $result;

	/**
	 * alg_wc_get_attribute_taxonomies.
	 *
	 * @version 2.0.5
	 * @since   2.0.5
	 */
	function alg_wc_get_attribute_taxonomies() {
		if ( ! isset( $this->attribute_taxonomies ) ) {
			$this->attribute_taxonomies = ( function_exists( 'wc_get_attribute_taxonomies' ) ? wc_get_attribute_taxonomies() : array() );
		}
		return $this->attribute_taxonomies;
	}

	/**
	 * get_default_atts.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 */
	function get_default_atts() {
		$atts = array(
			// What to change
			'action'                  => 'prices', // `prices`, `sale_set`, `sale_remove`
			'direct_price'            => '',
			'percentage_prices_by'    => 0,
			'multiply_prices_by'      => 1,
			'divide_prices_by'        => 1,
			'add_to_price'            => 0,
			'minus_to_price'          => 0,
			'price_types'             => 'both',
			'sale_off_type'           => 'percent', // `percent`, `amount`
			'sale_off'                => 0,
			'round_function'          => 'none',
			'round_coef'              => 0.05,
			'pretty_prices_threshold' => 0,
			// Which products
			'product_cats'            => 'any',
			'product_tags'            => 'any',
			'exclude_cats'            => array(),
			'include_ids'             => array(),
			'exclude_ids'             => array(),
			'price_from'              => '',
			'price_to'                => '',
			'stock_status'            => 'any',
			'on_sale'                 => 'any',
			'product_status'          => 'any',
			// Mode
			'is_preview'              => false,
			'is_change'               => false,
		);
		foreach ( $this->alg_wc_get_attribute_taxonomies() as $taxn ) {
			$atts[ 'pa_' . $taxn->attribute_name ] = 'any';
		}
		return $atts;
	}

	/**
	 * is_any.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 *
	 * @param   string|array $terms `any`, `none`, a slug, or a list of slugs.
	 */
	function is_any( $terms ) {
		return ( empty( $terms ) || in_array( 'any', (array) $terms, true ) );
	}

	/**
	 * get_tax_query.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 *
	 * @param   string       $taxonomy Taxonomy.
	 * @param   string|array $terms    Slugs. `none` means: products without a term.
	 */
	function get_tax_query( $taxonomy, $terms ) {
		$slugs = array_values( array_diff( (array) $terms, array( 'none' ) ) );
		$query = array();
		if ( ! empty( $slugs ) ) {
			$query[] = array(
				'taxonomy' => $taxonomy,
				'field'    => 'slug',
				'terms'    => $slugs,
				'operator' => 'IN',
			);
		}
		if ( in_array( 'none', (array) $terms, true ) ) {
			$query[] = array(
				'taxonomy' => $taxonomy,
				'operator' => 'NOT EXISTS',
			);
		}
		return ( 1 === count( $query ) ? $query[0] : array_merge( array( 'relation' => 'OR' ), $query ) );
	}

	/**
	 * get_product_ids.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 *
	 * @param   array $atts Price change options.
	 * @return  int[] Products to look at. Variations are not in the list, their parents are.
	 */
	function get_product_ids( $atts ) {

		$args = array(
			'post_type'              => 'product',
			'post_status'            => ( 'publish' === $atts['product_status'] ? 'publish' : 'any' ),
			'posts_per_page'         => -1,
			'fields'                 => 'ids',
			'orderby'                => 'ID',
			'order'                  => 'ASC',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		);

		if ( ! $this->is_any( $atts['product_cats'] ) ) {
			$args['tax_query'][] = $this->get_tax_query( 'product_cat', $atts['product_cats'] );
		}
		if ( ! empty( $atts['exclude_cats'] ) ) {
			$args['tax_query'][] = array(
				'taxonomy' => 'product_cat',
				'field'    => 'slug',
				'terms'    => (array) $atts['exclude_cats'],
				'operator' => 'NOT IN',
			);
		}
		if ( ! $this->is_any( $atts['product_tags'] ) ) {
			$args = apply_filters( 'alg_wc_bpc_product_query', $args, 'product_tag', $atts['product_tags'] );
		}
		foreach ( $this->alg_wc_get_attribute_taxonomies() as $taxn ) {
			$attr_slug = 'pa_' . $taxn->attribute_name;
			if ( isset( $atts[ $attr_slug ] ) && ! $this->is_any( $atts[ $attr_slug ] ) ) {
				$args = apply_filters( 'alg_wc_bpc_product_query', $args, $attr_slug, $atts[ $attr_slug ] );
			}
		}
		if ( ! empty( $atts['include_ids'] ) ) {
			$args['post__in'] = array_map( array( $this, 'get_parent_id' ), $atts['include_ids'] );
		}

		$query = new WP_Query( $args );
		$ids   = array_map( 'intval', $query->posts );

		return ( empty( $atts['exclude_ids'] ) ? $ids : array_values( array_diff( $ids, $atts['exclude_ids'] ) ) );

	}

	/**
	 * get_parent_id.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 *
	 * @return  int The product of a variation, or the product itself.
	 */
	function get_parent_id( $id ) {
		return ( 'product_variation' === get_post_type( $id ) ? (int) wp_get_post_parent_id( $id ) : (int) $id );
	}

	/**
	 * get_item_ids.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 *
	 * @param   WC_Product $product Product.
	 * @param   array      $atts    Price change options.
	 * @return  int[] The product itself, or its variations that match the filters. Products without a price of their own have none.
	 */
	function get_item_ids( $product, $atts ) {
		if ( $product->is_type( 'grouped' ) ) {
			return array(); // Its price comes from the products in it.
		}
		$ids = array( $product->get_id() );
		if ( $product->is_type( 'variable' ) ) {
			$ids = apply_filters(
				'alg_wc_bpc_get_variation_ids',
				$product->get_children(),
				$product,
				$atts,
				$this->alg_wc_get_attribute_taxonomies()
			);
			// Only some variations of this product were picked
			if ( ! empty( $atts['include_ids'] ) && ! in_array( $product->get_id(), $atts['include_ids'], true ) ) {
				$ids = array_intersect( $ids, $atts['include_ids'] );
			}
			$ids = array_diff( $ids, (array) $atts['exclude_ids'] );
		}
		update_meta_cache( 'post', $ids );
		return array_values( array_filter( $ids, function ( $id ) use ( $atts ) {
			return $this->is_item_selected( $id, $atts );
		} ) );
	}

	/**
	 * is_item_selected.
	 *
	 * Filters that are checked for each variation.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 */
	function is_item_selected( $id, $atts ) {
		$price = get_post_meta( $id, '_price', true );
		if ( '' !== $atts['price_from'] && ( ! is_numeric( $price ) || $price < $atts['price_from'] ) ) {
			return false;
		}
		if ( '' !== $atts['price_to'] && ( ! is_numeric( $price ) || $price > $atts['price_to'] ) ) {
			return false;
		}
		if ( 'any' !== $atts['stock_status'] && get_post_meta( $id, '_stock_status', true ) !== $atts['stock_status'] ) {
			return false;
		}
		if ( 'any' !== $atts['on_sale'] ) {
			$sale    = get_post_meta( $id, '_sale_price', true );
			$on_sale = ( '' !== $sale && (float) $sale === (float) $price && (float) $sale < (float) get_post_meta( $id, '_regular_price', true ) );
			if ( ( 'yes' === $atts['on_sale'] ) !== $on_sale ) {
				return false;
			}
		}
		return (bool) apply_filters( 'alg_wc_bpc_is_item_selected', true, $id, $atts );
	}

	/**
	 * get_old_prices.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 *
	 * @return  array Regular price, sale price, price, sale start, sale end. `null` if the product does not have the value at all.
	 */
	function get_old_prices( $id ) {
		$prices = array();
		foreach ( array( '_regular_price', '_sale_price', '_price', '_sale_price_dates_from', '_sale_price_dates_to' ) as $meta_key ) {
			$values   = get_post_meta( $id, $meta_key, false );
			$prices[] = ( empty( $values ) ? null : $values[0] );
		}
		return $prices;
	}

	/**
	 * finish_price.
	 *
	 * Rounding and "pretty prices".
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 */
	function finish_price( $price, $atts ) {
		if ( 'none' !== $atts['round_function'] ) {
			$price = apply_filters( 'alg_wc_bpc_round_price', $price, $atts['round_function'], $atts['round_coef'] );
		}
		$price = round( $price, (int) get_option( 'woocommerce_price_num_decimals', 2 ) );
		if ( $atts['pretty_prices_threshold'] > 0 ) {
			$price = apply_filters( 'alg_wc_bpc_pretty_price', $price, $atts['pretty_prices_threshold'] );
		}
		return max( 0, apply_filters( 'alg_wc_bpc_finish_price', $price, $atts ) );
	}

	/**
	 * calculate_price.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 *
	 * @param   string $price Old price, can be empty.
	 * @param   array  $atts  Price change options.
	 * @param   string $min   Lowest result, empty for no limit.
	 * @param   string $max   Highest result, empty for no limit.
	 * @param   array  $flags Notes for the merchant are added here.
	 * @return  string New price.
	 */
	function calculate_price( $price, $atts, $min, $max, &$flags ) {
		if ( '' !== $atts['direct_price'] ) {
			$price = $atts['direct_price'];
		}
		if ( '' === $price ) {
			return '';
		}
		$price = (float) $price;
		// Percentage, multiply, divide, add, subtract
		$price = ( $price * (float) $atts['percentage_prices_by'] / 100 ) + $price;
		$price = $price * (float) $atts['multiply_prices_by'];
		$price = apply_filters( 'alg_wc_bpc_divide_price', $price, $atts['divide_prices_by'] );
		$price = $price + (float) $atts['add_to_price'];
		$price = apply_filters( 'alg_wc_bpc_subtract_price', $price, $atts['minus_to_price'] );
		// Rounding
		$price = $this->finish_price( $price, $atts );
		// Limits
		if ( is_numeric( $min ) && 0 != $min && $price < $min ) {
			$flags[] = 'limit_sale';
			return (string) $min;
		}
		if ( is_numeric( $max ) && 0 != $max && $price > $max ) {
			$flags[] = 'limit_regular';
			return (string) $max;
		}
		return (string) $price;
	}

	/**
	 * is_sale_time.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 *
	 * @param   int|string|null $from Sale start.
	 * @param   int|string|null $to   Sale end.
	 */
	function is_sale_time( $from, $to ) {
		return ( ( empty( $from ) || $from <= time() ) && ( empty( $to ) || $to > time() ) );
	}

	/**
	 * get_change.
	 *
	 * Works out the new prices of one product or variation.
	 *
	 * @version 3.0.1
	 * @since   3.0.0
	 *
	 * @param   int   $id   Product or variation.
	 * @param   array $atts Price change options.
	 * @return  array {
	 *     @type array  $old     See `get_old_prices()`.
	 *     @type array  $new     Same order. Sale dates only if they change.
	 *     @type array  $flags   Notes for the merchant.
	 *     @type string $skip    Why nothing changes: `bad_price`, `no_regular`, `not_lower`, `same`, or empty.
	 *     @type array  $touched Prices that were worked out: 2 price, 1 sale, 0 regular.
	 * }
	 */
	function get_change( $id, $atts ) {

		$old                               = $this->get_old_prices( $id );
		$flags                             = array();
		$touched                           = array();
		$skip                              = '';
		list( $regular, $sale, $price )    = array_map( 'strval', $old );
		$new                               = array( $regular, $sale, $price, (string) $old[3], (string) $old[4] );

		foreach ( array( $regular, $sale, $price ) as $value ) {
			if ( '' !== $value && ! is_numeric( $value ) ) {
				return array( 'old' => $old, 'new' => $old, 'flags' => $flags, 'skip' => 'bad_price', 'touched' => $touched );
			}
		}

		switch ( $atts['action'] ) {

			case 'sale_set':
				if ( ! is_numeric( $regular ) || $regular <= 0 ) {
					$skip = 'no_regular';
					break;
				}
				$value = ( 'amount' === $atts['sale_off_type'] ? $regular - $atts['sale_off'] : $regular * ( 1 - $atts['sale_off'] / 100 ) );
				$value = $this->finish_price( max( 0, $value ), $atts );
				if ( $value >= $regular ) {
					$skip = 'not_lower';
					break;
				}
				$touched = array( 2, 1 );
				$new[1]  = (string) $value;
				$dates   = apply_filters( 'alg_wc_bpc_sale_dates', array( '', '' ), $atts );
				$new[3]  = (string) $dates[0];
				$new[4]  = (string) $dates[1];
				$new[2]  = ( $this->is_sale_time( $new[3], $new[4] ) ? $new[1] : $regular );
				if ( $new[2] === $regular && (float) $price < (float) $regular ) {
					$flags[] = 'sale_later';
				}
				break;

			case 'sale_remove':
				if ( '' === $sale ) {
					$skip = 'same';
					break;
				}
				if ( '' === $regular ) {
					$skip = 'no_regular';
					break;
				}
				$touched = array( 2, 1 );
				$new     = array( $regular, '', $regular, '', '' );
				break;

			default:
				switch ( $atts['price_types'] ) {

					case 'sale_prices':
						if ( '' === $sale && ( '' === $atts['direct_price'] || '' === $regular ) ) {
							$skip = 'same'; // No sale price to change, and nothing to compare a new one with.
							break;
						}
						$touched = array( 1 );
						$new[1]  = $this->calculate_price( $sale, $atts, '', $regular, $flags );
						if ( ( $price === $sale && ( $sale !== $regular || $this->is_sale_time( $old[3], $old[4] ) ) ) || ( '' === $sale && $this->is_sale_time( $old[3], $old[4] ) ) ) {
							$touched = array( 2, 1 );
							$new[2]  = $new[1];
						}
						break;

					case 'regular_prices':
						$touched = array( 0 );
						$new[0]  = $this->calculate_price( $regular, $atts, $sale, '', $flags );
						if ( $price === $regular ) {
							$touched = array( 2, 0 );
							$new[2]  = $new[0];
							if ( '' !== $sale && $price === $sale && (float) $sale < (float) $new[0] && $this->is_sale_time( $old[3], $old[4] ) ) {
								$new[2] = $sale; // All prices were the same: now the sale price is lower, customers pay that one.
							}
						}
						break;

					default: // Both
						$touched = array( 2, 1, 0 );
						$new[2]  = $this->calculate_price( $price, $atts, '', '', $flags );
						$new[0]  = $this->calculate_price( $regular, $atts, '', '', $flags );
						if ( '' !== $sale ) { // One price for all products must not add a sale price that is no sale.
							$new[1] = $this->calculate_price( $sale, $atts, '', '', $flags );
						}
				}
		}

		if ( '' === $skip ) {
			$result = apply_filters( 'alg_wc_bpc_new_prices', array( 'new' => $new, 'flags' => $flags ), $id, $atts, $old );
			$new    = $result['new'];
			$flags  = $result['flags'];
			$skip   = ( isset( $result['skip'] ) ? $result['skip'] : '' );
			if ( '' === $skip && $this->are_same_prices( $old, $new ) ) {
				$skip = 'same';
			}
		}

		if ( '' !== $skip ) {
			return array( 'old' => $old, 'new' => $old, 'flags' => ( 'same' === $skip ? array_unique( $flags ) : array() ), 'skip' => $skip, 'touched' => $touched );
		}

		// Warnings
		if ( (float) $price > 0 && 0.0 === (float) $new[2] ) {
			$flags[] = 'zero';
		} elseif ( (float) $price > 0 && (float) $new[2] < (float) $price / 2 ) {
			$flags[] = 'big_drop';
		}
		if ( '' !== $new[1] && '' !== $new[0] && (float) $new[1] > (float) $new[0] ) {
			$flags[] = 'sale_above';
		}

		return array( 'old' => $old, 'new' => $new, 'flags' => array_values( array_unique( $flags ) ), 'skip' => '', 'touched' => $touched );

	}

	/**
	 * are_same_prices.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 *
	 * @return  bool `10` and `10.00` are the same, a missing price and an empty one too.
	 */
	function are_same_prices( $a, $b ) {
		foreach ( $b as $i => $value ) {
			$first  = ( isset( $a[ $i ] ) ? (string) $a[ $i ] : '' );
			$second = (string) $value;
			if ( $first !== $second && ! ( is_numeric( $first ) && is_numeric( $second ) && abs( $first - $second ) < 0.0000001 ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * change_all_products_prices.
	 *
	 * Does the whole job in one go. The admin page works in small steps instead, see `Alg_WC_Bulk_Price_Converter_Runs::work()`.
	 *
	 * @version 3.0.0
	 *
	 * @param   array $atts Price change options.
	 * @return  array Rows: product, categories, tags, price type, old price, new price.
	 */
	function change_all_products_prices( $atts ) {
		$atts = array_merge( $this->get_default_atts(), $atts );
		if ( $atts['multiply_prices_by'] <= 0 ) {
			return;
		}
		$this->atts   = $atts;
		$this->result = array();
		$runs         = alg_wc_bulk_price_converter()->runs;
		$run          = $runs->create( $atts );
		$run          = $runs->work( $run['id'], 0, function ( $product, $id, $change ) {
			$this->add_result_rows( $product->get_id(), $id, $change );
		} );
		if ( is_wp_error( $run ) ) {
			return $this->result;
		}
		if ( ! empty( $atts['is_preview'] ) ) {
			$runs->delete( $run['id'] );
		} else {
			$runs->start( $run['id'] );
			$runs->work( $run['id'], 0 );
		}
		return $this->result;
	}

	/**
	 * add_result_rows.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 */
	function add_result_rows( $product_id, $id, $change ) {
		$types = array( 'regular price', 'sale price', 'price' );
		foreach ( $change['touched'] as $type ) {
			$old = (string) $change['old'][ $type ];
			$new = (string) $change['new'][ $type ];
			if ( '' === $old && '' === $new ) {
				continue;
			}
			$this->result[] = array(
				get_the_title( $id ) . ' (#' . $id . ')',
				$this->get_term_names( $product_id, 'product_cat' ),
				$this->get_term_names( $product_id, 'product_tag' ),
				'<code>' . $types[ $type ] . '</code>',
				( is_numeric( $old ) ? wc_price( $old ) : $old ),
				'<span' . ( $new != $old ? ' style="color:orange;"' : '' ) . '>' . ( is_numeric( $new ) ? wc_price( $new ) : $new ) . '</span>',
			);
		}
	}

	/**
	 * get_term_names.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 */
	function get_term_names( $product_id, $taxonomy ) {
		$terms = get_the_terms( $product_id, $taxonomy );
		return ( is_array( $terms ) ? esc_html( implode( ', ', wp_list_pluck( $terms, 'name' ) ) ) : '' );
	}

	/**
	 * sync_variable_product.
	 *
	 * Syncs a variable product so its own prices and price range reflect its variations.
	 *
	 * @version 2.1.0
	 * @since   2.1.0
	 *
	 * @param   WC_Product|false $product Variable product.
	 */
	function sync_variable_product( $product ) {
		if ( ! $product || ! method_exists( 'WC_Product_Variable', 'sync' ) ) {
			return;
		}
		if ( ( new ReflectionMethod( 'WC_Product_Variable', 'sync' ) )->isStatic() ) {
			WC_Product_Variable::sync( $product );
		} else {
			$product->sync();
		}
	}

}

endif;

return new Alg_WC_Bulk_Price_Converter_Core();
