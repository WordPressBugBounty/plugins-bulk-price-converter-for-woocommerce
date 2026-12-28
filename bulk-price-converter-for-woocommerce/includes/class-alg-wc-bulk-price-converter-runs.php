<?php
/**
 * Bulk Price Converter - Runs Class
 *
 * A run is one price change. It is checked first (old and new prices are saved, nothing is written to the products), then
 * applied, and can be undone. All of it happens in small steps, and a step can be repeated without changing a price twice.
 *
 * Storage: options that are not autoloaded. `alg_wc_bpc_runs` is the list of IDs, `alg_wc_bpc_run_{id}` describes a run,
 * `alg_wc_bpc_run_{id}_q{n}` are the products to check and `alg_wc_bpc_run_{id}_i{n}` are the old and new prices.
 *
 * @version 3.0.0
 * @since   3.0.0
 *
 * @author  WPFactory
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Alg_WC_Bulk_Price_Converter_Runs' ) ) :

class Alg_WC_Bulk_Price_Converter_Runs {

	/**
	 * List of run IDs, oldest first.
	 *
	 * @since 3.0.0
	 */
	const INDEX = 'alg_wc_bpc_runs';

	/**
	 * Prefix of the options of a run.
	 *
	 * @since 3.0.0
	 */
	const OPTION = 'alg_wc_bpc_run_';

	/**
	 * Only one step at a time.
	 *
	 * @since 3.0.0
	 */
	const LOCK = 'alg_wc_bpc_lock';

	/**
	 * Products per queue option.
	 *
	 * @since 3.0.0
	 */
	const QUEUE_SIZE = 2000;

	/**
	 * Products and variations per price option. Also the smallest step when prices are written.
	 *
	 * @since 3.0.0
	 */
	const CHUNK_SIZE = 200;

	/**
	 * Price meta keys, in the order they are saved.
	 *
	 * @since 3.0.0
	 *
	 * @var   array
	 */
	public $meta_keys = array( '_regular_price', '_sale_price', '_price', '_sale_price_dates_from', '_sale_price_dates_to' );

	/**
	 * Whether this request has the lock.
	 *
	 * @since 3.0.0
	 *
	 * @var   bool
	 */
	protected $is_locked = false;

	/**
	 * get_ids.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 *
	 * @return  string[] Oldest first.
	 */
	function get_ids() {
		$ids = get_option( self::INDEX, array() );
		return ( is_array( $ids ) ? $ids : array() );
	}

	/**
	 * get.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 *
	 * @return  array|false
	 */
	function get( $id ) {
		$run = ( preg_match( '/^[a-z0-9]{12}$/', (string) $id ) ? get_option( self::OPTION . $id, false ) : false );
		return ( is_array( $run ) ? $run : false );
	}

	/**
	 * save.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 */
	function save( $run ) {
		$run['updated'] = time();
		update_option( self::OPTION . $run['id'], $run, false );
		return $run;
	}

	/**
	 * get_changes.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 *
	 * @return  array[] Runs that wrote prices, newest first.
	 */
	function get_changes() {
		$runs = array();
		foreach ( array_reverse( $this->get_ids() ) as $id ) {
			$run = $this->get( $id );
			if ( $run && ! in_array( $run['status'], array( 'checking', 'checked' ), true ) ) {
				$runs[] = $run;
			}
		}
		usort( $runs, function ( $a, $b ) {
			return $b['time'] - $a['time'];
		} );
		return $runs;
	}

	/**
	 * create.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 *
	 * @param   array  $atts   Price change options.
	 * @param   string $label  What it does, in words.
	 * @param   string $source Who started it: `admin` or `schedule`.
	 * @return  array  Run.
	 */
	function create( $atts, $label = '', $source = 'admin' ) {
		$this->delete_old_checks( $source );
		$ids   = alg_wc_bulk_price_converter()->core->get_product_ids( $atts );
		$run   = array(
			'id'         => strtolower( wp_generate_password( 12, false ) ),
			'status'     => 'checking',
			'source'     => $source,
			'user_id'    => get_current_user_id(),
			'created'    => time(),
			'time'       => time(),
			'atts'       => $atts,
			'label'      => $label,
			'total'      => count( $ids ),
			'pos'        => 0,  // Products checked
			'chunks'     => 0,  // Price options
			'chunk'      => 0,  // Price options applied or undone
			'items'      => 0,  // Prices to change
			'products'   => 0,
			'variations' => 0,
			'done'       => 0,  // Products and variations changed
			'undone'     => 0,
			'skipped'    => array(),
			'flags'      => array(),
		);
		foreach ( array_chunk( $ids, self::QUEUE_SIZE ) as $i => $chunk ) {
			update_option( self::OPTION . $run['id'] . '_q' . $i, implode( ',', $chunk ), false );
		}
		$run   = $this->save( $run );
		$all   = $this->get_ids();
		$all[] = $run['id'];
		update_option( self::INDEX, $all, false );
		return $run;
	}

	/**
	 * delete_old_checks.
	 *
	 * Checks that were never applied: the last one of this user, and everything older than a day.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 */
	function delete_old_checks( $source ) {
		foreach ( $this->get_ids() as $id ) {
			$run = $this->get( $id );
			if (
				! $run ||
				(
					in_array( $run['status'], array( 'checking', 'checked' ), true ) &&
					(
						$run['updated'] < time() - DAY_IN_SECONDS ||
						( 'admin' === $source && 'admin' === $run['source'] && get_current_user_id() === $run['user_id'] )
					)
				)
			) {
				$this->delete( $id );
			}
		}
	}

	/**
	 * delete.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 */
	function delete( $id ) {
		$run = $this->get( $id );
		if ( $run ) {
			for ( $i = 0; $i * self::QUEUE_SIZE < $run['total']; $i++ ) {
				delete_option( self::OPTION . $id . '_q' . $i );
			}
			// One more than counted: a step that stopped halfway can leave one
			for ( $i = 0; $i <= $run['chunks']; $i++ ) {
				delete_option( self::OPTION . $id . '_i' . $i );
			}
			delete_option( self::OPTION . $id );
		}
		update_option( self::INDEX, array_values( array_diff( $this->get_ids(), array( $id ) ) ), false );
	}

	/**
	 * delete_old_changes.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 */
	function delete_old_changes() {
		$keep = max( 1, (int) apply_filters( 'alg_wc_bpc_runs_to_keep', 1 ) );
		foreach ( array_slice( $this->get_changes(), $keep ) as $run ) {
			if ( ! in_array( $run['status'], array( 'running', 'undoing' ), true ) && ! apply_filters( 'alg_wc_bpc_keep_run', false, $run ) ) {
				$this->delete( $run['id'] );
			}
		}
	}

	/**
	 * get_items.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 *
	 * @return  array[] By product or variation ID: `p` product, `o` old prices, `n` new prices, `f` notes, `s` state.
	 */
	function get_items( $run, $chunk ) {
		$items = get_option( self::OPTION . $run['id'] . '_i' . $chunk, array() );
		return ( is_array( $items ) ? $items : array() );
	}

	/**
	 * start.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 *
	 * @return  array|WP_Error
	 */
	function start( $id ) {
		$run = $this->get( $id );
		if ( ! $run || 'checked' !== $run['status'] ) {
			return new WP_Error( 'alg_wc_bpc_status', __( 'This review is no longer available. Please review the prices again.', 'bulk-price-converter-for-woocommerce' ) );
		}
		$run['status'] = 'running';
		$run['time']   = time();
		$run['chunk']  = 0;
		return $this->save( $run );
	}

	/**
	 * undo.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 *
	 * @return  array|WP_Error
	 */
	function undo( $id ) {
		$run = $this->get( $id );
		if ( ! $run || ! in_array( $run['status'], array( 'running', 'done' ), true ) ) {
			return new WP_Error( 'alg_wc_bpc_status', __( 'There is no price change to undo.', 'bulk-price-converter-for-woocommerce' ) );
		}
		$run['status'] = 'undoing';
		$run['chunk']  = 0;
		$run['undone'] = 0;
		return $this->save( $run );
	}

	/**
	 * lock.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 *
	 * @return  bool
	 */
	function lock() {
		global $wpdb;
		// The insert fails if another request has the lock, also when both come at the same moment
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value < %d", self::LOCK, time() - 5 * MINUTE_IN_SECONDS ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- An atomic lock cannot use the options cache.
		return (bool) $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} ( option_name, option_value, autoload ) VALUES ( %s, %d, 'off' )", self::LOCK, time() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- An atomic lock cannot use the options cache.
	}

	/**
	 * unlock.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 */
	function unlock() {
		global $wpdb;
		$this->is_locked = false;
		$wpdb->delete( $wpdb->options, array( 'option_name' => self::LOCK ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- An atomic lock cannot use the options cache.
	}

	/**
	 * work.
	 *
	 * Does the next steps of a run: check, apply or undo.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 *
	 * @param   string        $id       Run ID.
	 * @param   int           $seconds  Stop after this time. Zero: until it is done.
	 * @param   callable|null $on_check Called for each product and variation that is checked.
	 * @return  array|WP_Error Run.
	 */
	function work( $id, $seconds = 0, $on_check = null ) {
		if ( ! $this->lock() ) {
			return new WP_Error( 'alg_wc_bpc_busy', __( 'Another price change is being worked on right now. Please wait a moment and try again.', 'bulk-price-converter-for-woocommerce' ) );
		}
		$this->is_locked = true;
		register_shutdown_function( function () { // A fatal error or the server's time limit
			if ( $this->is_locked ) {
				$this->unlock();
			}
		} );
		try {
			$run        = $this->get( $id );
			$end        = microtime( true ) + $seconds;
			$time_limit = (int) get_option( 'alg_wc_bulk_price_converter_time_limit', -1 );
			$wrote      = false;
			while ( $run && in_array( $run['status'], array( 'checking', 'running', 'undoing' ), true ) ) {
				if ( -1 !== $time_limit && function_exists( 'wc_set_time_limit' ) ) {
					wc_set_time_limit( $time_limit );
				}
				if ( 'checking' === $run['status'] ) {
					$run = $this->check_step( $run, $on_check );
				} else {
					$run   = $this->write_step( $run );
					$wrote = true;
				}
				if ( $seconds && ( microtime( true ) >= $end || $this->is_memory_low() ) ) {
					break;
				}
			}
			if ( $wrote && function_exists( 'wc_delete_product_transients' ) ) {
				wc_delete_product_transients(); // Shop-wide price caches
			}
		} finally {
			$this->unlock();
		}
		return ( $run ? $run : new WP_Error( 'alg_wc_bpc_status', __( 'This review is no longer available. Please review the prices again.', 'bulk-price-converter-for-woocommerce' ) ) );
	}

	/**
	 * is_memory_low.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 */
	function is_memory_low() {
		$limit = wp_convert_hr_to_bytes( ini_get( 'memory_limit' ) );
		return ( $limit > 0 && memory_get_usage( true ) > $limit * 0.8 );
	}

	/**
	 * check_step.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 */
	function check_step( $run, $on_check ) {

		$core  = alg_wc_bulk_price_converter()->core;
		$size  = max( 1, min( 100, (int) get_option( 'alg_wc_bulk_price_converter_block_size', 1024 ) ) );
		$queue = get_option( self::OPTION . $run['id'] . '_q' . floor( $run['pos'] / self::QUEUE_SIZE ), '' );
		$ids   = array_slice( array_filter( array_map( 'intval', explode( ',', $queue ) ) ), $run['pos'] % self::QUEUE_SIZE, $size );

		// The last price option can have room left
		$chunk = max( 0, $run['chunks'] - 1 );
		$items = ( $run['chunks'] ? $this->get_items( $run, $chunk ) : array() );
		$again = $this->get_last_changed_ids( $run );

		_prime_post_caches( $ids );
		foreach ( $ids as $product_id ) {
			$product = wc_get_product( $product_id );
			if ( ! $product ) {
				continue;
			}
			$changed = 0;
			foreach ( $core->get_item_ids( $product, $run['atts'] ) as $id ) {
				$change = $core->get_change( $id, $run['atts'] );
				if ( $on_check ) {
					$on_check( $product, $id, $change );
				}
				if ( '' !== $change['skip'] ) {
					$run['skipped'][ $change['skip'] ] = ( isset( $run['skipped'][ $change['skip'] ] ) ? $run['skipped'][ $change['skip'] ] : 0 ) + 1;
					if ( 'same' === $change['skip'] ) {
						continue; // Only counted
					}
				} else {
					if ( isset( $again[ $id ] ) ) {
						$change['flags'][] = 'again';
					}
					foreach ( $change['flags'] as $flag ) {
						$run['flags'][ $flag ] = ( isset( $run['flags'][ $flag ] ) ? $run['flags'][ $flag ] : 0 ) + 1;
					}
					$changed++;
				}
				if ( count( $items ) >= self::CHUNK_SIZE ) {
					update_option( self::OPTION . $run['id'] . '_i' . $chunk, $items, false );
					$items = array();
					$chunk++;
				}
				$items[ $id ] = array(
					'p' => $product_id,
					'o' => $change['old'],
					'n' => $change['new'],
					'f' => $change['flags'],
					's' => $change['skip'],
				);
			}
			if ( $changed ) {
				$run['items'] += $changed;
				$run['products']++;
				if ( $product->is_type( 'variable' ) ) {
					$run['variations'] += $changed;
				}
			}
		}

		if ( ! empty( $items ) ) {
			update_option( self::OPTION . $run['id'] . '_i' . $chunk, $items, false );
			$run['chunks'] = $chunk + 1;
		}
		$run['pos'] += $size;
		if ( $run['pos'] >= $run['total'] ) {
			$run['pos']    = $run['total'];
			$run['status'] = 'checked';
		}
		return $this->save( $run );
	}

	/**
	 * get_last_changed_ids.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 *
	 * @return  array Products and variations that the last change of the last 24 hours touched, as keys.
	 */
	function get_last_changed_ids( $run ) {
		static $cache = array();
		$changes = $this->get_changes();
		if ( ! $changes || 'done' !== $changes[0]['status'] || $changes[0]['time'] < time() - DAY_IN_SECONDS || $changes[0]['items'] > 50000 ) {
			return array();
		}
		$last = $changes[0];
		if ( ! isset( $cache[ $last['id'] ] ) ) {
			$cache = array( $last['id'] => array() );
			for ( $i = 0; $i < $last['chunks']; $i++ ) {
				foreach ( $this->get_items( $last, $i ) as $id => $item ) {
					if ( 'done' === $item['s'] ) {
						$cache[ $last['id'] ][ $id ] = true;
					}
				}
			}
		}
		return $cache[ $last['id'] ];
	}

	/**
	 * write_step.
	 *
	 * Applies or undoes one price option.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 */
	function write_step( $run ) {

		if ( $run['chunk'] < $run['chunks'] ) {
			$core    = alg_wc_bulk_price_converter()->core;
			$items   = $this->get_items( $run, $run['chunk'] );
			$is_undo = ( 'undoing' === $run['status'] );
			$parents = array();
			_prime_post_caches( array_keys( $items ), false, true );
			foreach ( $items as $id => $item ) {
				$type = get_post_type( $id );
				if ( ! in_array( $type, array( 'product', 'product_variation' ), true ) ) {
					if ( '' === $item['s'] ) {
						$items[ $id ]['s'] = 'deleted';
					}
					continue;
				}
				$now = $core->get_old_prices( $id );
				if ( $is_undo ) {
					if ( 'done' !== $item['s'] && ! ( '' === $item['s'] && $core->are_same_prices( $now, $item['n'] ) ) ) {
						continue; // Never changed by this run
					}
					$this->write( $id, $item['o'] );
					$items[ $id ]['s'] = 'undone';
				} else {
					if ( '' !== $item['s'] ) {
						continue;
					}
					if ( ! $core->are_same_prices( $now, $item['n'] ) ) { // Else: written by a step that stopped halfway
						if ( ! $core->are_same_prices( $now, $item['o'] ) ) {
							$items[ $id ]['s'] = 'edited';
							continue;
						}
						$this->write( $id, $item['n'] );
					}
					$items[ $id ]['s'] = 'done';
				}
				if ( 'product_variation' === $type ) {
					$parents[ $item['p'] ? $item['p'] : (int) wp_get_post_parent_id( $id ) ] = true;
				} else {
					$this->refresh( $id );
				}
			}
			foreach ( array_keys( $parents ) as $id ) {
				$core->sync_variable_product( wc_get_product( $id ) );
				$this->refresh( $id );
			}
			foreach ( array( 'done', 'undone' ) as $state ) {
				if ( ( 'undone' === $state ) === $is_undo ) {
					$run[ $state ] += count( wp_list_filter( $items, array( 's' => $state ) ) );
				}
			}
			foreach ( array( 'edited', 'deleted' ) as $state ) {
				$count = ( $is_undo ? 0 : count( wp_list_filter( $items, array( 's' => $state ) ) ) );
				if ( $count ) {
					$run['skipped'][ $state ] = ( isset( $run['skipped'][ $state ] ) ? $run['skipped'][ $state ] : 0 ) + $count;
				}
			}
			update_option( self::OPTION . $run['id'] . '_i' . $run['chunk'], $items, false );
			$run['chunk']++;
		}

		if ( $run['chunk'] >= $run['chunks'] ) {
			$this->sync_grouped_products();
			$is_done       = ( 'running' === $run['status'] );
			$run['status'] = ( $is_done ? 'done' : 'undone' );
			$run           = $this->save( $run );
			if ( $is_done ) {
				$this->delete_old_changes();
			}
			do_action( 'alg_wc_bpc_run_finished', $run );
			return $run;
		}
		return $this->save( $run );

	}

	/**
	 * write.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 *
	 * @param   int   $id     Product or variation.
	 * @param   array $prices In the order of `$meta_keys`. `null` removes the value.
	 */
	function write( $id, $prices ) {
		foreach ( $prices as $i => $value ) {
			$meta_key = $this->meta_keys[ $i ];
			if ( null === $value ) {
				if ( metadata_exists( 'post', $id, $meta_key ) ) {
					delete_post_meta( $id, $meta_key );
				}
			} elseif ( '' !== (string) $value || metadata_exists( 'post', $id, $meta_key ) ) {
				update_post_meta( $id, $meta_key, wp_slash( $value ) );
			}
		}
		if ( 'product_variation' === get_post_type( $id ) ) {
			$this->refresh( $id );
		}
	}

	/**
	 * refresh.
	 *
	 * Updates the table WooCommerce uses to sort and filter products by price.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 */
	function refresh( $id ) {
		static $store = null;
		if ( null === $store ) {
			$store = false;
			if ( class_exists( 'WC_Product_Data_Store_CPT' ) && method_exists( 'WC_Product_Data_Store_CPT', 'update_lookup_table' ) ) {
				require_once plugin_dir_path( __FILE__ ) . 'class-alg-wc-bulk-price-converter-data-store.php';
				$store = new Alg_WC_Bulk_Price_Converter_Data_Store();
			}
		}
		if ( $store ) {
			$store->refresh( $id );
		}
		do_action( 'alg_wc_bpc_prices_written', $id );
	}

	/**
	 * sync_grouped_products.
	 *
	 * The price range of a grouped product comes from the products in it.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 */
	function sync_grouped_products() {
		$ids = wc_get_products( array( 'type' => 'grouped', 'limit' => -1, 'return' => 'ids', 'status' => array( 'publish', 'private', 'draft', 'pending', 'future' ) ) );
		foreach ( $ids as $id ) {
			WC_Product_Grouped::sync( $id );
			$this->refresh( $id );
		}
	}

	/**
	 * import_old_undo.
	 *
	 * The change that version 2.1.0 saved for its "Undo last change" button.
	 *
	 * @version 3.0.0
	 * @since   3.0.0
	 */
	function import_old_undo() {
		$option = 'alg_wc_bulk_price_converter_undo';
		$info   = get_option( $option, false );
		if ( ! is_array( $info ) || empty( $info['chunks'] ) || $this->get_changes() ) {
			return;
		}
		$run = array(
			'id'         => strtolower( wp_generate_password( 12, false ) ),
			'status'     => 'done',
			'source'     => 'admin',
			'user_id'    => (int) $info['user_id'],
			'created'    => (int) $info['time'],
			'time'       => (int) $info['time'],
			'atts'       => array(),
			'label'      => '',
			'total'      => 0,
			'pos'        => 0,
			'chunks'     => (int) $info['chunks'],
			'chunk'      => 0,
			'items'      => (int) $info['items'],
			'products'   => (int) $info['products'],
			'variations' => (int) $info['variations'],
			'done'       => (int) $info['items'],
			'undone'     => 0,
			'skipped'    => array(),
			'flags'      => array(),
		);
		for ( $i = 0; $i < $run['chunks']; $i++ ) {
			$items = array();
			foreach ( (array) get_option( $option . '_chunk_' . $i, array() ) as $id => $prices ) {
				$items[ $id ] = array( 'p' => 0, 'o' => $prices, 'n' => array(), 'f' => array(), 's' => 'done' );
			}
			update_option( self::OPTION . $run['id'] . '_i' . $i, $items, false );
		}
		$this->save( $run );
		update_option( self::INDEX, array_merge( $this->get_ids(), array( $run['id'] ) ), false );
		for ( $i = 0; $i < $run['chunks']; $i++ ) {
			delete_option( $option . '_chunk_' . $i );
		}
		delete_option( $option );
	}

}

endif;

return new Alg_WC_Bulk_Price_Converter_Runs();
