<?php

namespace RTFL\App\Controllers\Payloads\Traits;

use Jaybizzle\CrawlerDetect\CrawlerDetect;
use RTFL\App\Constants;
use RTFL\App\Controllers\Store\Popup;
use RTFL\App\Helpers\Cart;
use RTFL\App\Helpers\Customer;
use RTFL\App\Helpers\Order;
use RTFL\App\Helpers\Platform;
use RTFL\App\Helpers\Product;
use RTFL\App\Helpers\Settings;

defined( 'ABSPATH' ) or exit();


trait SyncData {


	/**
	 * Get cart token.
	 *
	 * @return string
	 */
	public static function getCartToken() {
		$cart_token = self::retrieveCartToken();
		if ( empty( $cart_token ) ) {
			$cart_token = self::generateCartToken();
			self::setCartToken( $cart_token );
		}

		return apply_filters( 'rtfl_get_cart_token', $cart_token );
	}


	/**
	 * Retrieve cart token.
	 *
	 * @param int $user_id User id.
	 *
	 * @return string
	 */
	public static function retrieveCartToken( $user_id = null ) {
		if ( $user_id == null && function_exists( 'get_current_user_id' ) ) {
			$user_id = get_current_user_id();
		}
		if ( ! empty( $user_id ) && function_exists( 'get_user_meta' ) ) {
			$token = get_user_meta( $user_id, Constants::DB_CART_TOKEN_KEY, true );
		} else {
			$storage = Settings::getStorage();
			$token   = $storage->get( Constants::CART_TOKEN_KEY );
		}

		return apply_filters( 'rtfl_retrieve_cart_token', $token, $user_id );
	}


	/**
	 * generate the random cart token
	 * @return string
	 */
	public static function generateCartToken() {
		try {
			$data    = random_bytes( 16 );
			$data[6] = chr( ord( $data[6] ) & 0x0f | 0x40 ); // set version to 0100
			$data[8] = chr( ord( $data[8] ) & 0x3f | 0x80 ); // set bits 6-7 to 10
			$token   = vsprintf( '%s%s-%s-%s-%s-%s%s%s', str_split( bin2hex( $data ), 4 ) );
		} catch ( Exception $e ) {
			// fall back to mt_rand if random_bytes is unavailable
			$token = sprintf( '%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
				// 32 bits for "time_low"
				wp_rand( 0, 0xffff ), wp_rand( 0, 0xffff ),
				// 16 bits for "time_mid"
				wp_rand( 0, 0xffff ),
				// 16 bits for "time_hi_and_version",
				// four most significant bits holds version number 4
				wp_rand( 0, 0x0fff ) | 0x4000,
				// 16 bits, 8 bits for "clk_seq_hi_res",
				// 8 bits for "clk_seq_low",
				// two most significant bits holds zero and one for variant DCE1.1
				wp_rand( 0, 0x3fff ) | 0x8000,
				// 48 bits for "node"
				wp_rand( 0, 0xffff ), wp_rand( 0, 0xffff ), wp_rand( 0, 0xffff )
			);
		}

		return md5( $token . time() );
	}


	/**
	 * Set the cart token for the session
	 *
	 * @param $cart_token
	 * @param $user_id
	 */
	public static function setCartToken( $cart_token, $user_id = null ) {
		$cart_token     = apply_filters( 'rtfl_before_set_cart_token', $cart_token, $user_id );
		$session = Settings::getStorage();
		$old_cart_token = $session->get( Constants::CART_TOKEN_KEY );
		if ( empty( $old_cart_token ) ) {
			$current_time = current_time( 'timestamp', true );
			$session->set( Constants::CART_TOKEN_KEY, $cart_token );
			$session->set( Constants::CART_TRACKING_STARTED_KEY, $current_time );
			if ( ! empty( $user_id ) || $user_id = get_current_user_id() ) {
				update_user_meta( $user_id, Constants::DB_CART_TOKEN_KEY, $cart_token );
				self::setCartCreatedDate( $current_time, $user_id );
			}
		}
	}


	/**
	 * When user start adding to cart
	 *
	 * @param null $user_id
	 * @param null $time
	 *
	 * @return array|mixed|string|null
	 */
	public static function setCartCreatedDate( $time = null, $user_id = null ) {
		if ( empty( $time ) ) {
			$time = current_time( 'timestamp', true );
		}

		if ( ! empty( $user_id ) || $user_id = get_current_user_id() ) {
			update_user_meta( $user_id, Constants::CART_TRACKING_STARTED_KEY_FOR_DB, $time );
		}

		return $time;
	}


	/*
	 * Cart hash dedup removed — no longer needed.
	 * comparePreviousCartHash() compared session hashes to avoid re-syncing
	 * an unchanged cart. Kept here for reference if dedup needs to be restored.
	 *
	public static function comparePreviousCartHash( $current_cart_hash ) {
		$storage        = Settings::getStorage();
		$old_cart_hash  = $storage->get( Constants::PREVIOUS_CART_HASH_KEY );
		$is_not_similar = ( $old_cart_hash != $current_cart_hash );
		if ( $is_not_similar ) {
			$storage->set( Constants::PREVIOUS_CART_HASH_KEY, $current_cart_hash );
			$storage->set( 'rtfl_current_cart_hash', $current_cart_hash );
		}

		return $is_not_similar;
	}
	*/


	/**
	 * Check is valid cart to track.
	 *
	 * @return bool
	 */
	public static function isValidCartToTrack( $order = null ) {
		// Skip crawler detection in background/scheduled contexts (no HTTP request)
		// When processing orders from scheduled actions, there's no actual HTTP request,
		// so crawler detection would incorrectly identify it as a crawler
		$is_background_context = (
			( defined( 'DOING_CRON' ) && DOING_CRON ) || // WP-Cron
			( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) || // WP-Cron check
			( function_exists( 'as_has_scheduled_action' ) && ! isset( $_SERVER['REQUEST_METHOD'] ) ) || // Action Scheduler without HTTP request
			empty( $_SERVER['REQUEST_METHOD'] ) || // No HTTP request method
			( $order instanceof \WC_Order ) // Processing an order (not live cart tracking)
		);
		
		// Only run crawler detection if we're in a real HTTP request context (not background/scheduled)
		if ( ! $is_background_context ) {
			$crawler_detect = new CrawlerDetect();
			if ( $crawler_detect->isCrawler() ) {
				return false;
			}
		}
		$ip_address  = null;
		$order_total = 0;
		if ( $order instanceof \WC_Order ) {
			$ip_address  = Order::getOrderMeta( Constants::USER_IP_KEY_FOR_DB, $order );
			$order_total = Order::getOrderTotal( $order );

		}

		if ( ! self::isValidIpAddress( $ip_address ) ) {
			return false;
		}

		if ( ! self::isTrackZeroValueCart( $order_total ) ) {
			return false;
		}

		return true;
	}

	public static function isTrackZeroValueCart( $cart_total = null ) {
		$track_zero_value_carts = Settings::getAdminSetting( RTFL_PLUGIN_PREFIX . 'track_zero_value_carts' ) == 'yes';
		if ( $track_zero_value_carts ) {
			return true;
		}

		$cart_total = ! empty( $cart_total ) ? $cart_total : \RTFL\App\Helpers\Cart::getCartTotal( 'edit' );

		return ( floatval( $cart_total ) > 0 );
	}

	/**
	 * Can track abandoned cart.
	 *
	 * @param string $ip_address Ip address.
	 *
	 * @return bool
	 */
	public static function isValidIpAddress( $ip_address = null ) {
		$is_enable_ip_filter = (bool) Settings::getAdminSetting( RTFL_PLUGIN_PREFIX . 'enable_ip_filter' );
		if ( apply_filters( 'rtfl_is_cart_has_valid_ip', $is_enable_ip_filter, $ip_address ) ) {
			$ignored_ip_addresses = Settings::getAdminSetting( RTFL_PLUGIN_PREFIX . 'ignored_ip_addresses' );
			if ( ! empty( $ignored_ip_addresses ) ) {
				$black_list_ip = explode( ',', $ignored_ip_addresses );
				$client_ip     = empty( $ip_address ) ? Customer::getClientIP() : $ip_address;
				if ( self::isBlockedIp( $client_ip, $black_list_ip ) ) {
					return false;
				}
			}
		}

		return true;
	}

	/**
	 * Check the IP address is valid.
	 *
	 * @param string $client_ip Client ip.
	 * @param array $black_list_ip List of blocked ip.
	 *
	 * @return bool
	 */
	public static function isBlockedIp( $client_ip, $black_list_ip ) {
		if ( empty( $black_list_ip ) ) {
			return false;
		}

		$blocked = false;
		foreach ( $black_list_ip as $ip ) {
			if ( $client_ip == $ip ) {
				$blocked = true;
				break;
			} elseif ( strpos( $ip, '*' ) !== false ) {
				$digits           = explode( ".", $ip );
				$client_ip_digits = explode( ".", $client_ip );
				if ( isset( $digits[1] ) && isset( $client_ip_digits[0] ) && $digits[1] == '*' && $digits[0] == $client_ip_digits[0] ) {
					$blocked = true;
					break;
				} elseif ( isset( $digits[2] ) && isset( $client_ip_digits[1] ) && $digits[2] == '*' && $digits[0] == $client_ip_digits[0] && $digits[1] == $client_ip_digits[1] ) {
					$blocked = true;
					break;
				} elseif ( isset( $digits[3] ) && isset( $client_ip_digits[2] ) && $digits[3] == '*' && $digits[0] == $client_ip_digits[0] && $digits[1] == $client_ip_digits[1] && $digits[2] == $client_ip_digits[2] ) {
					$blocked = true;
					break;
				}
			} elseif ( strpos( $ip, "-" ) !== false ) {
				list( $start_ip, $end_ip ) = explode( "-", $ip );
				$start_ip       = preg_replace( '/\s+/', '', $start_ip );
				$end_ip         = preg_replace( '/\s+/', '', $end_ip );
				$start_ip_long  = ip2long( $start_ip );
				$end_ip_long    = ip2long( $end_ip );
				$client_ip_long = ip2long( $client_ip );
				if ( $client_ip_long >= $start_ip_long && $client_ip_long <= $end_ip_long ) {
					$blocked = true;
					break;
				}
			}
		}

		return $blocked;
	}


	/**
	 * Need to track cart.
	 *
	 * @return bool
	 */
	public static function needToTrackCart() {
		$cart_created_at = self::getTrackingStartAt();

		if ( empty( $cart_created_at ) ) {
			return false;
		}

		/*
		 * Cart hash dedup removed. Previously generateCartHash() was used to
		 * detect whether the cart changed between requests and skip redundant syncs.
		 * The backend now handles idempotency.
		 *
		 * $cart_hash = self::generateCartHash();
		 * if ( empty( $cart_hash ) && empty( $cart_created_at ) ) {
		 *     return false;
		 * } elseif ( empty( $cart_hash ) && ! empty( $cart_created_at ) ) {
		 *     return self::comparePreviousCartHash( $cart_hash );
		 * } elseif ( ! empty( $cart_hash ) && empty( $cart_created_at ) ) {
		 *     $time    = current_time( 'timestamp', true );
		 *     $storage = Settings::getStorage();
		 *     $storage->set( Constants::CART_TRACKING_STARTED_KEY, $time );
		 *     if ( $user_id = get_current_user_id() ) {
		 *         self::setCartCreatedDate( $time, $user_id );
		 *     }
		 *     return self::comparePreviousCartHash( $cart_hash );
		 * } else {
		 *     return self::comparePreviousCartHash( $cart_hash );
		 * }
		 */

		return true;
	}

	/*
	 * Cart hash generation removed — no longer needed.
	 * generateCartHash() built an MD5 from serialised cart contents + total.
	 * It was used only for local dedup (comparePreviousCartHash) and was
	 * never sent to the Retainful API.
	 *
	public static function generateCartHash() {
		$cart = Cart::getCart();
		if ( empty( $cart ) ) {
			return '';
		}
		$cart_session = [];

		foreach ( $cart as $key => $values ) {
			$cart_session[ $key ] = $values;
			unset( $cart_session[ $key ]['data'] ); // Unset product object.
		}

		return $cart_session ? md5( wp_json_encode( $cart_session ) . \RTFL\App\Helpers\Cart::getCartTotal() ) : '';
	}
	*/


	/**
	 * Get tracking start date.
	 *
	 * @param int|null $user_id User id.
	 *
	 * @return mixed
	 */
	public static function getTrackingStartAt( $user_id = null ) {
		if ( $user_id || $user_id = get_current_user_id() ) {
			$cart_created_at = get_user_meta( $user_id, Constants::CART_TRACKING_STARTED_KEY_FOR_DB, true );
		} else {
			$storage         = Settings::getStorage();
			$cart_created_at = $storage->get( Constants::CART_TRACKING_STARTED_KEY );
		}

		return $cart_created_at;
	}

	/**
	 * Get line item total.
	 *
	 * @param array $item Line item.
	 *
	 * @return float
	 */
	public static function getLineItemTotal( $item ) {
		$line_total     = ( isset( $item['line_total'] ) && ! empty( $item['line_total'] ) ) ? $item['line_total'] : 0;
		$line_total_tax = 0;
		if ( ! Platform::isPriceExcludingTax() ) {
			$line_total_tax = ( isset( $item['line_tax'] ) && ! empty( $item['line_tax'] ) ) ? $item['line_tax'] : 0;
		}
		$total = $line_total + $line_total_tax;

		return apply_filters( 'retainful_get_line_item_total', $total, $line_total, $line_total_tax, $item );
	}

	/**
	 * Get currency details.
	 *
	 * @param float $cart_total Cart total.
	 * @param string $current_currency_code Current currency.
	 * @param string $default_currency_code default currency.
	 *
	 * @return array
	 */
	public static function getCurrencyDetails( $cart_total, $current_currency_code, $default_currency_code ) {
		if ( $current_currency_code != $default_currency_code ) {
			$exchange_rate   = apply_filters( 'rtfl_get_currency_rate', $cart_total, $current_currency_code );
			$shop_cart_total = self::convertToCurrency( $cart_total, $exchange_rate );
		} else {
			$shop_cart_total = $cart_total;
		}
		$details = [
			'shop_money'        => [
				'amount'        => $shop_cart_total,
				'currency_code' => $default_currency_code
			],
			'presentment_money' => [
				'amount'        => $cart_total,
				'currency_code' => $current_currency_code
			]
		];

		return apply_filters( 'rtfl_get_cart_currency_details', $details, $current_currency_code, $default_currency_code );
	}

	/**
	 * Convert price.
	 *
	 * @param float $price Price.
	 * @param float $rate Convert rate.
	 *
	 * @return float
	 */
	public static function convertToCurrency( $price, $rate ) {
		if ( ! empty( $price ) && ! empty( $rate ) ) {
			return $price / $rate;
		}

		return $price;
	}


	/**
	 * Get recovery url.
	 *
	 * @param string $cart_token Cart token.
	 *
	 * @return string
	 */
	public static function getRecoveryLink( $cart_token ) {
		if ( ! is_string( $cart_token ) ) {
			return '';
		}
		$data = [ 'cart_token' => $cart_token ];
		// encode
		$data         = base64_encode( wp_json_encode( $data ) );
		$setting_data = Settings::getRetainfulOption( 'sync', 'woocommerce' );
		if ( empty( $setting_data ) || ! is_array( $setting_data ) || empty( $setting_data['webhook_secret'] ) ) {
			return '';
		}

		$hash = hash_hmac( Constants::HMAC_ALGORITHEM, $data, $setting_data['webhook_secret'] );

		$url = self::getRetainfulApiUrl();

		return esc_url_raw( add_query_arg( array( 'token' => rawurlencode( $data ), 'hash' => $hash ), $url ) );
	}

	/**
	 * Get retainful api url.
	 *
	 * @return string
	 */
	private static function getRetainfulApiUrl() {
		$scheme = function_exists( 'wc_site_is_https' ) && wc_site_is_https() ? 'https' : 'http';

		return get_option( 'permalink_structure' )
			? get_home_url( null, 'wc-api/retainful', $scheme )
			: add_query_arg( 'wc-api', 'retainful', get_home_url( null, null, $scheme ) );
	}


	/**
	 * Get client sessions.
	 *
	 * @return array
	 */
	public static function getClientSession() {
		$session = [
			'cart'                      => Platform::getSession( 'cart' ),
			'applied_coupons'           => Platform::getSession( 'applied_coupons' ),
			'chosen_shipping_methods'   => Platform::getSession( 'chosen_shipping_methods' ),
			'shipping_method_counts'    => Platform::getSession( 'shipping_method_counts' ),
			'chosen_payment_method'     => Platform::getSession( 'chosen_payment_method' ),
			'previous_shipping_methods' => Platform::getSession( 'previous_shipping_methods' ),
		];

		return apply_filters( 'rtfl_get_client_session', $session );
	}

	/**
	 * Check is buyer accepts marketing
	 * @return bool
	 */
	public static function isBuyerAcceptsMarketing() {
		if ( Popup::isPopupHaveMarketingConsent() ) {
			return true;
		}
		$enable_gdpr_compliance = Settings::getAdminSetting( RTFL_PLUGIN_PREFIX . 'enable_gdpr_compliance' );
		if ( $enable_gdpr_compliance ) {
			
			$result = in_array( Settings::getStorage()->get( 'is_buyer_accepting_marketing' ), array( 1, 'true' ) );
			
			return $result == 1 ? true : false;
		}

		return true;
	}


	/**
	 * Check is buyer accepts sms marketing
	 * @return bool
	 */
	public static function isSmsConsent() {
		$enable_sms_compliance = Settings::getAdminSetting( RTFL_PLUGIN_PREFIX . 'enable_sms_consent' );
		if ( $enable_sms_compliance ) {
			$result = in_array( Settings::getStorage()->get( 'is_buyer_accepting_sms_marketing' ), array( 1, 'true' ) );
			return $result == 1 ? true : false;
		}

		return true;
	}


	/**
	 * Get cart line items.
	 *
	 * @return array
	 */
	public static function getLineItemsDetails( $order ) {

		if ( empty( $order ) ) {
			return [];
		}
		$items    = [];
		$cat_cache = [];

		foreach ( $order as $item_key => $item ) {
			$variant_id = isset( $item['variation_id'] ) && $item['variation_id'] > 0 ? $item['variation_id'] : 0;
			$product_id = isset( $item['product_id'] ) && $item['product_id'] > 0 ? $item['product_id'] : 0;
			$product = $item['data'];
			if ( empty( $product ) ) {
				if ( $variant_id > 0 ) {
					$product = Product::getProduct( $variant_id );
				} else {
					$product = Product::getProduct( $product_id );
				}
			}

			if ( ! $product instanceof \WC_Product ) {
				continue;
			}

			$line_tax  = ! empty( $item['line_tax'] ) ? $item['line_tax'] : 0;
			$tax_lines = [];
			if ( $line_tax > 0 ) {
				$tax_lines[] = [
					'rate'       => 0,
					'zone'       => 'province',
					'price'      => Platform::formatDecimalPriceRemoveTrailingZeros( $line_tax ),
					'title'      => 'tax',
					'source'     => 'WooCommerce',
					'position'   => 1,
					'compare_at' => 0,
				];
			}

			$price    = Platform::formatDecimalPriceRemoveTrailingZeros( Product::getPrice( $product ) );
			$name     = Product::getName( $product );
			$cat_ids  = [];
			$cat_name = [];

			if ( ! empty( $product_id ) && $product_id > 0 ) {
				if ( isset( $cat_cache[ $product_id ] ) ) {
					$cat_ids  = $cat_cache[ $product_id ]['ids'];
					$cat_name = $cat_cache[ $product_id ]['names'];
				} else {
					$terms = get_the_terms( $product_id, 'product_cat' );
					$cat_ids = ! empty( $terms ) && ! is_wp_error( $terms ) ? wp_list_pluck( $terms, 'term_id' ) : [];
					if ( ! empty( $terms ) && ! is_wp_error( $terms ) ) {
						$cat_name = wp_list_pluck( $terms, 'name' );
					}
					$cat_cache[ $product_id ] = [
						'ids'   => $cat_ids,
						'names' => $cat_name
					];
				}
			}

			$items[] = apply_filters( 'rtfl_get_line_item_details', [
				'key'            => $item_key,
				'sku'            => Product::getSku( $product ),
				'price'          => $price,
				'title'          => $name,
				'taxable'        => ( $line_tax != 0 ),
				'quantity'       => ! empty( $item['quantity'] ) ? $item['quantity'] : 1,
				'tax_lines'      => $tax_lines,
				'line_price'     => Platform::formatDecimalPriceRemoveTrailingZeros( self::getLineItemTotal( $item ) ),
				'product_id'     => $product_id,
				'cat_ids'        => implode( ',', $cat_ids ),
				'cat_names'      => $cat_name,
				'variant_id'     => $variant_id,
				'variant_price'  => $variant_id > 0 ? $price : 0,
				'variant_title'  => $variant_id > 0 ? $name : '',
				'image_url'      => Product::getProductImageSrc( $product ),
				'product_url'    => Product::getProductUrl( $product ),
				'properties'     => []
			], $order, $item_key, $product, $item );
		}

		return apply_filters( 'rtfl_get_abandoned_cart_line_items', $items, $order );
	}


}