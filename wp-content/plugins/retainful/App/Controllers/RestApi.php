<?php

namespace RTFL\App\Controllers;

defined( "ABSPATH" ) or exit;

use RTFL\App\Controllers\Payloads\Category;
use RTFL\App\Controllers\Payloads\Products;
use RTFL\App\Helpers\Auth;
use RTFL\App\Helpers\Common;
use RTFL\App\Helpers\Platform;
use RTFL\App\Helpers\Plugins;
use RTFL\App\Helpers\Product;
use RTFL\App\Helpers\RateLimiter;
use RTFL\App\Helpers\Settings;
use RTFL\App\Helpers\Util;


class RestApi implements Controller {


	public static $namespace = 'retainful/v2';

	public static function register() {
		// Register routes on rest_api_init hook (standard WordPress way)
		// Priority 10 ensures routes are registered early
		add_action( 'rest_api_init', [ self::class, 'init' ], 10 );
		add_filter( 'woocommerce_rest_prepare_product_object', [
			self::class,
			'addCustomDataToProductsRestApi'
		], 100, 3 );
		add_filter( 'woocommerce_rest_prepare_product_variation_object', [
			self::class,
			'addCustomDataToProductsRestApi'
		], 100, 3 );
	}

	public static function init() {
		// Ensure namespace is correct and routes are registered
		if ( empty( self::$namespace ) ) {
			return;
		}
		register_rest_route( self::$namespace, '/handshake/wordpress',
			[
				'methods'             => 'POST',
				'callback'            => [ self::class, 'wpHandShakeWithSass' ],
				'permission_callback' => '__return_true',
				'args'                => [
					'auth_type'        => [
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					],
					'api_key'          => [
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					],
					'organization_uid' => [
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					],
					'url'              => [
						'required'          => true,
						'sanitize_callback' => 'esc_url_raw',
						'validate_callback' => function ( $param ) {
							return filter_var( $param, FILTER_VALIDATE_URL ) !== false;
						},
					],
				]
			]
		);

		register_rest_route( self::$namespace, '/handshake',
			[
				'methods'             => 'POST',
				'callback'            => [ self::class, 'handShakeWithSass' ],
				'permission_callback' => [ Auth::class, 'verifyApiAuth' ],
				'args'                => [
					'organization_uid' => [
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					],
					'auth_type'        => [
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					],
					'app_id'           => [
						'sanitize_callback' => 'sanitize_text_field',
					],
					'webhook_secret'   => [
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					],
					'access_token'     => [
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					],
					'refresh_token'    => [
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					],
					'url'              => [
						'required'          => true,
						'sanitize_callback' => 'esc_url_raw',
						'validate_callback' => function ( $param ) {
							return filter_var( $param, FILTER_VALIDATE_URL ) !== false;
						},
					],
					'webhook_urls'     => [
						'required'          => true,
						'sanitize_callback' => function ( $param ) {
							if ( ! is_array( $param ) ) {
								return [];
							}

							// Sanitize each URL in the array
							return array_map( 'esc_url_raw', $param );
						},
						'validate_callback' => function ( $param ) {
							if ( ! is_array( $param ) ) {
								return false;
							}
							// Validate each URL
							foreach ( $param as $url ) {
								if ( filter_var( $url, FILTER_VALIDATE_URL ) === false ) {
									return false;
								}
							}

							return true;
						},
					],
				],
			]
		);

		register_rest_route(
			self::$namespace,
			'/disconnect',
			[
				'methods'             => 'POST',
				'callback'            => [ self::class, 'disconnectRetainful' ],
				'permission_callback' => [ Auth::class, 'verifyApiAuth' ],
			]
		);

		register_rest_route(
			self::$namespace,
			'/disconnect/wordpress',
			[
				'methods'             => 'POST',
				'callback'            => [ self::class, 'disconnectWordpress' ],
				// SECURITY FIX: Enable authentication to prevent unauthorized disconnection
				'permission_callback' => [ Auth::class, 'verifyApiAuth' ],
			]
		);

		register_rest_route(
			self::$namespace,
			'/getStoreData',
			[
				'methods'             => 'GET',
				'callback'            => [ self::class, 'getStoreData' ],
				'permission_callback' => [ Auth::class, 'verifyApiAuth' ],
			]
		);

		register_rest_route(
			self::$namespace,
			'/checkWooCommerce',
			[
				'methods'             => 'GET',
				'callback'            => [ self::class, 'checkWooCommerce' ],
				'permission_callback' => '__return_true',
			]
		);

		register_rest_route(
			self::$namespace,
			'/coupons',
			[
				'methods'             => 'POST',
				'callback'            => [ self::class, 'createCustomCoupon' ],
				'permission_callback' => [ Auth::class, 'verifyApiAuth' ],
				// OK if you rely exclusively on HMAC; otherwise replace with capability check
				//No need: date_created,date_created_gmt,date_modified,date_modified_gmt,date_expires_gmt,usage_count,used_by,meta_data
				'args'                => [
					'code'                        => [
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					],
					'description'                 => [
						'required'          => false,
						'sanitize_callback' => 'sanitize_text_field',
					],
					'discount_type'               => [
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => function ( $param, $request, $key ) {
							$allowed = [ 'percent', 'fixed_cart', 'fixed_product' ];

							return in_array( $param, $allowed, true );
						},
					],
					'amount'                      => [
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					],
					'free_shipping'               => [
						'required'          => false,
						'sanitize_callback' => function ( $p ) {
							return filter_var( $p, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE );
						},
						'validate_callback' => function ( $param, $request, $key ) {
							return is_bool( $param );
						},
					],
					'minimum_amount'              => [
						'required'          => false,
						'sanitize_callback' => 'sanitize_text_field',
					],
					'maximum_amount'              => [
						'required'          => false,
						'sanitize_callback' => 'sanitize_text_field',
					],
					'product_ids'                 => [
						'required'          => false,
						// allow array or comma-separated integers
						'sanitize_callback' => function ( $p ) {
							if ( is_array( $p ) ) {
								return array_map( 'intval', $p );
							}
							if ( is_string( $p ) ) {
								$parts = array_filter( array_map( 'trim', explode( ',', $p ) ), 'strlen' );

								return array_map( 'intval', $parts );
							}

							return [];
						},
						'validate_callback' => function ( $param, $request, $key ) {
							return is_array( $param );
						},
					],
					'excluded_product_ids'        => [
						'required'          => false,
						'sanitize_callback' => function ( $p ) {
							if ( is_array( $p ) ) {
								return array_map( 'intval', $p );
							}
							if ( is_string( $p ) ) {
								$parts = array_filter( array_map( 'trim', explode( ',', $p ) ), 'strlen' );

								return array_map( 'intval', $parts );
							}

							return [];
						},
						'validate_callback' => function ( $param, $request, $key ) {
							return is_array( $param );
						},
					],
					'exclude_sale_items'          => [
						'required'          => false,
						'sanitize_callback' => function ( $p ) {
							return filter_var( $p, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE );
						},
						'validate_callback' => function ( $param, $request, $key ) {
							return is_bool( $param );
						},
					],
					'date_expires'                => [
						'required'          => false,
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => function ( $param ) {
							if ( empty( $param ) ) {
								return true;
							}
							try {
								new \DateTime( $param );

								return true;
							} catch ( \Exception $e ) {
								return false;
							}
						},
					],
					'email_restrictions'          => [
						'required'          => false,
						'sanitize_callback' => function ( $p ) {
							if ( is_array( $p ) ) {
								return array_map( 'sanitize_email', $p );
							}
							if ( is_string( $p ) ) {
								$parts = array_filter( array_map( 'trim', explode( ',', $p ) ), 'strlen' );

								return array_map( 'sanitize_email', $parts );
							}

							return [];
						},
						'validate_callback' => function ( $param, $request, $key ) {
							return is_array( $param );
						},
					],
					'usage_limit'                 => [
						'required'          => false,
						'sanitize_callback' => 'absint',
						'validate_callback' => function ( $param, $request, $key ) {
							return is_int( $param );
						},
					],
					'individual_use'              => [
						'required'          => false,
						'sanitize_callback' => function ( $p ) {
							return filter_var( $p, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE );
						},
						'validate_callback' => function ( $param, $request, $key ) {
							return is_bool( $param );
						},
					],
					'usage_limit_per_user'        => [
						'required'          => false,
						'sanitize_callback' => 'absint',
						'validate_callback' => function ( $param, $request, $key ) {
							return is_int( $param );
						},
					],
					'limit_usage_to_x_items'      => [
						'required'          => false,
						'sanitize_callback' => 'absint',
						'validate_callback' => function ( $param, $request, $key ) {
							return is_int( $param );
						},
					],
					'product_categories'          => [
						'required'          => false,
						'sanitize_callback' => function ( $p ) {
							if ( is_array( $p ) ) {
								return array_map( 'intval', $p );
							}
							if ( is_string( $p ) ) {
								$parts = array_filter( array_map( 'trim', explode( ',', $p ) ), 'strlen' );

								return array_map( 'intval', $parts );
							}

							return [];
						},
						'validate_callback' => function ( $param, $request, $key ) {
							return is_array( $param );
						},
					],
					'excluded_product_categories' => [
						'required'          => false,
						'sanitize_callback' => function ( $p ) {
							if ( is_array( $p ) ) {
								return array_map( 'intval', $p );
							}
							if ( is_string( $p ) ) {
								$parts = array_filter( array_map( 'trim', explode( ',', $p ) ), 'strlen' );

								return array_map( 'intval', $parts );
							}

							return [];
						},
						'validate_callback' => function ( $param, $request, $key ) {
							return is_array( $param );
						},
					]
				],
			]
		);


		register_rest_route(
			self::$namespace,
			'/updateOptions',
			[
				'methods'             => 'POST',
				'callback'            => [ self::class, 'updateOptions' ],
				'permission_callback' => [ Auth::class, 'verifyApiAuth' ],
				'args'                => [
					'option_type' => [
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => function ( $param ) {
							return in_array( $param, [ 'popup_json' ], true );
						},
					],
					'data'        => [
						'required'          => true,
						'sanitize_callback' => function ( $param ) {
							if ( ! is_array( $param ) ) {
								return [];
							}
						},
						'validate_callback' => function ( $param ) {
							return is_array( $param );
						},
					],
				],
			]
		);


	}


	public static function wpHandShakeWithSass( \WP_REST_Request $request ) {
		try {
			// Rate limiting check
			if ( RateLimiter::isEnabled() ) {
				$rate_limit = RateLimiter::checkLimit( 'handshakeWordpress' );
				if ( ! $rate_limit['allowed'] ) {
					$error = RateLimiter::getLimitExceededResponse( $rate_limit );

					return new \WP_REST_Response(
						[
							'success' => false,
							'message' => $error['message'] ?? __( 'Rate limit exceeded', 'retainful' ),
						],
						429
					);
				}
			}
			$data        = $request->get_params();
			do_action( 'rtfl_clear_cache' );
			$api_key     = sanitize_text_field( $data['api_key'] ?? '' );
			$auth_type   = sanitize_text_field( $data['auth_type'] ?? '' );
			$option_data = Settings::getRetainfulPluginOption();
			if ( Plugins::isActive( 'woocommerce/woocommerce.php' ) ) {
				if ( ( ! empty( $option_data ) && is_array( $option_data ) ) ) {
					$option_data['wordpress'] = [
						'api_key'          => $api_key,
						'organization_uid' => ! empty( $data['organization_uid'] ) ? esc_url_raw( $data['organization_uid'] ) : '',
						'app_url'          => ! empty( $data['url'] ) ? esc_url_raw( $data['url'] ) : '',
					];
				} else {
					$option_data = [
						'auth_type' => $auth_type,
						'wordpress' => [
							'api_key'          => $api_key,
							'organization_uid' => ! empty( $data['organization_uid'] ) ? esc_url_raw( $data['organization_uid'] ) : '',
							'app_url'          => ! empty( $data['url'] ) ? esc_url_raw( $data['url'] ) : '',
						],
					];
				}
			} else {
				if ( ( ! empty( $option_data ) && is_array( $option_data ) ) ) {
					$option_data['auth_type'] = $auth_type;
					$option_data['wordpress'] = [
						'api_key'          => $api_key,
						'organization_uid' => ! empty( $data['organization_uid'] ) ? esc_url_raw( $data['organization_uid'] ) : '',
						'app_url'          => ! empty( $data['url'] ) ? esc_url_raw( $data['url'] ) : '',
					];
				} else {
					$option_data = [
						'auth_type' => $auth_type,
						'wordpress' => [
							'api_key'          => $api_key,
							'organization_uid' => ! empty( $data['organization_uid'] ) ? esc_url_raw( $data['organization_uid'] ) : '',
							'app_url'          => ! empty( $data['url'] ) ? esc_url_raw( $data['url'] ) : '',
						],
					];
				}
			}
			Settings::updateRetainfulOptionSettings( $option_data );
			wp_send_json( [
				'message'  => __( 'Successfully performed handshake', 'retainful' ),
				'settings' => Util::getWordpressGeneralSettings(),
			] );
		} catch ( \Throwable $e ) {
			Settings::logMessage( $e->getMessage(), 'wpHandShakeWithSass error' );
			wp_send_json_error( [
				'message' => __( 'Error occurred while performing handshake', 'retainful' ),
				'error'   => $e->getMessage(),
			], 400 );
		}
	}


	/**
	 * Handshake with Retainful sass.
	 *
	 * @param \WP_REST_Request $request
	 *
	 * @return void
	 */
	public static function handShakeWithSass( \WP_REST_Request $request ) {
		try {

			// Rate limiting check
			if ( RateLimiter::isEnabled() ) {
				$rate_limit = RateLimiter::checkLimit( 'handshake' );
				if ( ! $rate_limit['allowed'] ) {
					$error = RateLimiter::getLimitExceededResponse( $rate_limit );
					wp_send_json_error( $error, 429 );
				}
			}

			$data                  = $request->get_params();
			$webhook_secret_key    = sanitize_text_field( $data['webhook_secret'] ?? '' );
			$app_id                = sanitize_text_field( $data['app_id'] ?? '' );

			do_action( 'rtfl_clear_cache' );
			$hash_secret_key = Auth::getConsumerKey( $request );
			if ( empty( $hash_secret_key ) ) {
				wp_send_json_error( [
					'message' => __( 'Hash verification failed', 'retainful' )
				], 400 );
			}

			$received_webhook_urls = ! empty( $data['webhook_urls'] ) ? $data['webhook_urls'] : '';
			$webhook_urls          = Webhook::getWebhookUrls( $received_webhook_urls );
			Settings::updateRetainfulOptions( 'woocommerce', 'webhooks', [] );
			$options = Settings::getRetainfulPluginOption();
			$options['auth_type'] = ! empty( $data['auth_type'] ) ? sanitize_text_field( $data['auth_type'] ) : '';
			$options['woocommerce']['sync'] = [
				'organization_uid' => ! empty( $data['organization_uid'] ) ? sanitize_text_field( $data['organization_uid'] ) : '',
				'webhook_secret'   => $webhook_secret_key,
				'hash_key'         => $hash_secret_key,
				'app_id'           => $app_id,
				'app_url'          => ! empty( $data['url'] ) ? esc_url_raw( $data['url'] ) : '',
				'access_token'     => ! empty( $data['access_token'] ) ? $data['access_token'] : '',
				'refresh_token'    => ! empty( $data['refresh_token'] ) ? $data['refresh_token'] : '',
				'webhook_urls'     => $webhook_urls,
			];

			Webhook::deletePreviousWebhooksForThisOrganization( $webhook_secret_key );
			$webhooksCreatedList = Webhook::registerWebhooks( $webhook_urls, $webhook_secret_key );
			if ( empty( $webhooksCreatedList ) ) {
				wp_send_json_error( [
					'message' => __( 'Failed to register webhooks', 'retainful' ),
				], 400 );
			}
			$options['woocommerce']['webhooks'] = $webhooksCreatedList;

			Settings::updateRetainfulOptionSettings( $options );

			// Build store details and return in handshake response (no external API hit)
			$store_details = self::getStoreDetails( $app_id, $webhook_secret_key );

			wp_send_json( [
				'message'       => __( 'Successfully performed handshake', 'retainful' ),
				'settings'      => Util::getWordpressGeneralSettings(),
				'store_details' => $store_details,
			] );
		} catch ( \Throwable $e ) {
			Settings::logMessage( $e->getMessage(), 'handShakeWithSass error' );
			wp_send_json_error( [
				'message' => __( 'Error occurred while performing handshake', 'retainful' ),
				'error'   => $e->getMessage(),
			], 400 );
		}
	}


	public static function disconnectWordpress( \WP_REST_Request $request ) {
		try {
			// Rate limiting check
			if ( RateLimiter::isEnabled() ) {
				$rate_limit = RateLimiter::checkLimit( 'disconnectWordpress' );
				if ( ! $rate_limit['allowed'] ) {
					$error = RateLimiter::getLimitExceededResponse( $rate_limit );
					wp_send_json_error( $error, 429 );
				}
			}
			do_action( 'rtfl_clear_cache' );
			$option_data = Settings::getRetainfulPluginOption();
			if ( ! empty( $option_data ) && is_array( $option_data ) && ! empty( $option_data['wordpress'] ) ) {
				unset( $option_data['wordpress'] );
				Settings::updateRetainfulOptionSettings( $option_data );
			}

			wp_send_json_success( [
				'message' => __( 'disconnected', 'retainful' )
			] );
		} catch ( \Throwable $e ) {
			Settings::logMessage( $e->getMessage(), 'disconnectWordpress error' );
			wp_send_json_error( [
				'message' => __( 'Error occurred while disconnecting WordPress', 'retainful' ),
				'error'   => $e->getMessage(),
			], 400 );
		}
	}


	/**
	 * Disconnected with retainful sass.
	 *
	 * @param \WP_REST_Request $request
	 *
	 * @return void
	 */
	public static function disconnectRetainful( \WP_REST_Request $request ) {
		try {
			// Rate limiting check
			if ( RateLimiter::isEnabled() ) {
				$rate_limit = RateLimiter::checkLimit( 'disconnect' );
				if ( ! $rate_limit['allowed'] ) {
					$error = RateLimiter::getLimitExceededResponse( $rate_limit );
					wp_send_json_error( $error, 429 );
				}
			}

			$sync_options = Settings::getRetainfulOption( 'sync', 'woocommerce' );
			$app_id       = intval( $request->get_param( 'app_id' ) ?? '' );
			if ( empty( $sync_options ) || ! is_array( $sync_options ) || empty( $sync_options['webhook_secret'] ) ) {
				wp_send_json_error( [
					'message' => __( 'Basic Validation Failed', 'retainful' )
				], 400 );
			}
			do_action( 'rtfl_clear_cache' );

			// Delete webhooks for this organization
			Webhook::deletePreviousWebhooksForThisOrganization( $sync_options['webhook_secret'] );

			if ( ! empty( $app_id ) ) {
				// Delete REST API keys
				Settings::deleteRestKeys( $app_id );
			}


			$option_data = Settings::getRetainfulPluginOption();
			if ( ! empty( $option_data ) && is_array( $option_data ) && ! empty( $option_data['woocommerce'] ) ) {
				unset( $option_data['woocommerce'] );
				Settings::updateRetainfulOptionSettings( $option_data );
			}

			wp_send_json_success( [
				'message' => __( 'disconnected', 'retainful' )
			] );
		} catch ( \Throwable $e ) {
			Settings::logMessage( $e->getMessage(), 'disconnectYuko error' );
			wp_send_json_error( [
				'message' => __( 'Error occurred while disconnecting Yuko', 'retainful' ),
				'error'   => $e->getMessage(),
			], 400 );
		}
	}


	/**
	 * Get store statistics: orders, products, customers, reviews.
	 */
	public static function getStoreData( \WP_REST_Request $request ) {
		try {
			// Rate limiting check
			if ( RateLimiter::isEnabled() ) {
				$rate_limit = RateLimiter::checkLimit( 'getStoreData' );
				if ( ! $rate_limit['allowed'] ) {
					$error = RateLimiter::getLimitExceededResponse( $rate_limit );
					wp_send_json_error( $error, 429 );
				}
			}

			do_action( 'rtfl_clear_cache' );
			$using_hpos     = Common::isHPOSEnabld();
			$order_statuses = apply_filters( 'rtfl_yuko_order_sync_order_status', array_diff( array_keys( wc_get_order_statuses() ),
				[ 'wc-failed', 'wc-checkout-draft' ] ) );

			global $wpdb;

			$status_placeholders = implode( ', ', array_fill( 0, count( $order_statuses ), '%s' ) );

			if ( $using_hpos && function_exists( 'wc_get_orders' ) ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$orders = (int) $wpdb->get_var(
					$wpdb->prepare(
						// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Safe dynamic IN() placeholders.
						"SELECT COUNT(*) FROM {$wpdb->prefix}wc_orders WHERE status IN ($status_placeholders)",
						...$order_statuses
					)
				);
			} else {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$orders = (int) $wpdb->get_var(
					$wpdb->prepare(
						// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Safe dynamic IN() placeholders.
						"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'shop_order' AND post_status IN ($status_placeholders)",
						...$order_statuses
					)
				);
			}

			// Products

			$products_status = apply_filters( 'retainful_product_sync_status', [
				'publish',
				'pending',
				'private',
				'future'
			] );
			$product_placeholders = implode( ', ', array_fill( 0, count( $products_status ), '%s' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$product_count = (int) $wpdb->get_var(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Safe dynamic IN() placeholders.
					"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'product' AND post_status IN ($product_placeholders)",
					...$products_status
				)
			);

			wp_send_json_success( [
				'orders'   => $orders,
				'products' => $product_count,
			] );
		} catch ( \Throwable $e ) {
			Settings::logMessage( $e->getMessage(), 'StoreData error' );
			wp_send_json_error( [
				'message' => __( 'Error occurred while fetching store data', 'retainful' ),
				'error'   => $e->getMessage(),
			], 400 );
		}
	}

	/**
	 * Check if WooCommerce is installed and activated.
	 *
	 * @param \WP_REST_Request $request
	 *
	 * @return void
	 */
	public static function checkWooCommerce( \WP_REST_Request $request ) {
		try {
			// Check if WooCommerce plugin is active using Plugins helper
			$is_active = Plugins::isActive( 'woocommerce/woocommerce.php' );
			// Additional check: Verify WooCommerce class exists (more reliable check)
			$has_wc_class = class_exists( 'WooCommerce' ) || ( function_exists( 'WC' ) && is_object( WC() ) );

			// WooCommerce is considered active if either check passes
			$is_woocommerce_active = $is_active || $has_wc_class;

			wp_send_json_success( [
				'is_active' => $is_woocommerce_active,
				'status'    => $is_woocommerce_active ? 'active' : 'inactive',
				'message'   => $is_woocommerce_active
					? __( 'WooCommerce is installed and activated.', 'retainful' )
					: __( 'WooCommerce is not installed or not activated.', 'retainful' ),
			], 200 );
		
		} catch ( \Throwable $e ) {
			Settings::logMessage( $e->getMessage(), 'checkWooCommerce error' );
			wp_send_json_error( [
				'message' => __( 'Error occurred while checking WooCommerce status', 'retainful' ),
				'error'   => $e->getMessage(),
			], 500 );
		}
	}


	public static function createCustomCoupon( \WP_REST_Request $request ) {
		// Ensure WooCommerce is active
		if ( ! class_exists( 'WC_Coupon' ) ) {
			return new \WP_REST_Response( [
				'success' => false,
				'message' => __( 'WooCommerce is not active', 'retainful' )
			], 400 );
		}

		try {
			// Rate limiting check
			if ( RateLimiter::isEnabled() ) {
				$rate_limit = RateLimiter::checkLimit( 'createCustomCoupon' );
				if ( ! $rate_limit['allowed'] ) {
					$error = RateLimiter::getLimitExceededResponse( $rate_limit );
					wp_send_json_error( $error, 429 );
				}
			}
			do_action( 'rtfl_clear_cache' );
			$params = $request->get_params();

			// map inputs to local vars (with safe defaults)
			$code                = ! empty( $params['code'] ) ? sanitize_text_field( $params['code'] ) : '';
			$description         = ! empty( $params['description'] ) ? sanitize_text_field( $params['description'] ) : '';
			$discount_type       = ! empty( $params['discount_type'] ) ? sanitize_text_field( $params['discount_type'] ) : '';
			$amount              = ! empty( $params['amount'] ) && is_numeric( $params['amount'] ) ? (float) $params['amount'] : 0.0;
			$free_shipping       = ( ! empty( $params['free_shipping'] ) ) ? (bool) filter_var( $params['free_shipping'], FILTER_VALIDATE_BOOLEAN ) : false;
			$minimum_amount      = ( ! empty( $params['minimum_amount'] ) && $params['minimum_amount'] !== '' && is_numeric( $params['minimum_amount'] ) ) ? (float) $params['minimum_amount'] : '';
			$product_ids         = ! empty( $params['product_ids'] ) && is_array( $params['product_ids'] ) ? array_map( 'intval', $params['product_ids'] ) : [];
			$exclude_product_ids = ! empty( $params['excluded_product_ids'] ) && is_array( $params['excluded_product_ids'] ) ? array_map( 'intval', $params['excluded_product_ids'] ) : [];
			$exclude_sale_items  = ( ! empty( $params['exclude_sale_items'] ) ) ? (bool) filter_var( $params['exclude_sale_items'], FILTER_VALIDATE_BOOLEAN ) : false;
			$date_expires        = ! empty( $params['date_expires'] ) && $params['date_expires'] !== '' ? $params['date_expires'] : '';
			$email_restrictions  = ! empty( $params['email_restrictions'] ) && is_array( $params['email_restrictions'] ) ? array_map( 'sanitize_email', $params['email_restrictions'] ) : [];
			$usage_limit         = ! empty( $params['usage_limit'] ) ? (int) $params['usage_limit'] : 1;

			$individual_use              = isset($params['individual_use']) ? (bool) $params['individual_use'] : true;

			$usage_limit_per_user        = ! empty( $params['usage_limit_per_user'] ) ? (int) $params['usage_limit_per_user'] : 1;
			$limit_usage_to_x_items      = ! empty( $params['limit_usage_to_x_items'] ) ? (int) $params['limit_usage_to_x_items'] : 0;
			$product_categories          = ! empty( $params['product_categories'] ) && is_array( $params['product_categories'] ) ? array_map( 'intval', $params['product_categories'] ) : [];
			$excluded_product_categories = ! empty( $params['excluded_product_categories'] ) && is_array( $params['excluded_product_categories'] ) ? array_map( 'intval', $params['excluded_product_categories'] ) : [];
			$maximum_amount              = ( ! empty( $params['maximum_amount'] ) && $params['maximum_amount'] !== '' && is_numeric( $params['maximum_amount'] ) ) ? (float) $params['maximum_amount'] : '';


			// validate required
			if ( empty( $code ) ) {
				return new \WP_REST_Response( [
					'success' => false,
					'message' => __( 'Coupon code is required', 'retainful' )
				], 400 );
			}

			// prevent duplicates
			if ( function_exists( 'wc_get_coupon_id_by_code' ) && wc_get_coupon_id_by_code( $code ) ) {
				return new \WP_REST_Response( [
					'success' => false,
					'message' => __( 'Coupon code already exists', 'retainful' )
				], 409 );
			}

			// validate discount type
			$allowed_types = [ 'percent', 'fixed_cart', 'fixed_product' ];
			if ( ! in_array( $discount_type, $allowed_types, true ) ) {
				return new \WP_REST_Response( [
					'success' => false,
					'message' => __( 'Invalid discount_type', 'retainful' )
				], 400 );
			}

			// Create coupon
			$coupon = new \WC_Coupon();
			$coupon->set_code( $code );
			$coupon->set_discount_type( $discount_type );
			$coupon->set_amount( $amount );
			$coupon->set_free_shipping( $free_shipping );
			$coupon->set_description( $description );
			//
			$coupon->set_individual_use( $individual_use );
			if ( $usage_limit_per_user > 0 ) {
				$coupon->set_usage_limit_per_user( $usage_limit_per_user );
			}

			if ( $limit_usage_to_x_items > 0 ) {
				$coupon->set_limit_usage_to_x_items( $limit_usage_to_x_items );
			}

			if ( ! empty( $product_categories ) ) {
				$coupon->set_product_categories( $product_categories );
			}

			if ( ! empty( $excluded_product_categories ) ) {
				$coupon->set_excluded_product_categories( $excluded_product_categories );
			}

			if ( ! empty( $maximum_amount ) ) {
				$coupon->set_maximum_amount( (string) $maximum_amount ); // WC stores as string internally
			}

			if ( $minimum_amount !== '' ) {
				$coupon->set_minimum_amount( (string) $minimum_amount ); // WC stores as string internally
			}

			if ( ! empty( $product_ids ) ) {
				$coupon->set_product_ids( $product_ids );
			}

			if ( ! empty( $exclude_product_ids ) ) {
				$coupon->set_excluded_product_ids( $exclude_product_ids );
			}

			$coupon->set_exclude_sale_items( $exclude_sale_items );

			if ( ! empty( $date_expires ) ) {
				// Use WC_DateTime to handle timezone & format
				try {
					$dt = new \WC_DateTime( $date_expires );
					$coupon->set_date_expires( $dt );
				} catch ( \Exception $e ) {
					// invalid date format
					return new \WP_REST_Response( [
						'success' => false,
						'message' => __( 'Invalid date_expires format', 'retainful' )
					], 400 );
				}
			}

			if ( ! empty( $email_restrictions ) ) {
				$coupon->set_email_restrictions( $email_restrictions );
			}

			if ( $usage_limit > 0 ) {
				$coupon->set_usage_limit( $usage_limit );
			}

			// Mark coupons created from this Retainful endpoint.
			if ( Util::isMethodExists( $coupon, 'update_meta_data' ) ) {
				$coupon->update_meta_data( 'rtfl_retainful_coupon', '1' );
			}

			$coupon_id = $coupon->save();

			if ( ! $coupon_id ) {
				throw new \Exception( __( 'Coupon save returned false/0', 'retainful' ) );
			}

			$coupon = new \WC_Coupon( $coupon_id );

			$response = [
				'id'                          => Util::isMethodExists( $coupon, 'get_id' ) ? $coupon->get_id() : 0,
				'code'                        => Util::isMethodExists( $coupon, 'get_code' ) ? $coupon->get_code() : '',
				'amount'                      => Util::isMethodExists( $coupon, 'get_amount' ) ? wc_format_decimal( $coupon->get_amount(), 2 ) : 0,
				'date_created'                => Util::isMethodExists( $coupon, 'get_date_created' ) && $coupon->get_date_created() ? $coupon->get_date_created()->date( 'Y-m-d\TH:i:s' ) : null,
				'date_created_gmt'            => Util::isMethodExists( $coupon, 'get_date_created' ) && $coupon->get_date_created() ? $coupon->get_date_created()->date( 'Y-m-d\TH:i:s', new \DateTimeZone( 'GMT' ) ) : null,
				'date_modified'               => Util::isMethodExists( $coupon, 'get_date_modified' ) && $coupon->get_date_modified() ? $coupon->get_date_modified()->date( 'Y-m-d\TH:i:s' ) : null,
				'date_modified_gmt'           => Util::isMethodExists( $coupon, 'get_date_modified' ) && $coupon->get_date_modified() ? $coupon->get_date_modified()->date( 'Y-m-d\TH:i:s', new \DateTimeZone( 'GMT' ) ) : null,
				'discount_type'               => Util::isMethodExists( $coupon, 'get_discount_type' ) ? $coupon->get_discount_type() : '',
				'description'                 => Util::isMethodExists( $coupon, 'get_description' ) ? $coupon->get_description() : '',
				'date_expires'                => Util::isMethodExists( $coupon, 'get_date_expires' ) && $coupon->get_date_expires() ? $coupon->get_date_expires()->date( 'Y-m-d\TH:i:s' ) : null,
				'date_expires_gmt'            => Util::isMethodExists( $coupon, 'get_date_expires' ) && $coupon->get_date_expires() ? $coupon->get_date_expires()->date( 'Y-m-d\TH:i:s', new \DateTimeZone( 'GMT' ) ) : null,
				'usage_count'                 => Util::isMethodExists( $coupon, 'get_usage_count' ) ? (int) $coupon->get_usage_count() : 0,
				'individual_use'              => Util::isMethodExists( $coupon, 'get_individual_use' ) ? (bool) $coupon->get_individual_use() : false,
				'product_ids'                 => Util::isMethodExists( $coupon, 'get_product_ids' ) ? array_map( 'intval', (array) $coupon->get_product_ids() ) : [],
				'excluded_product_ids'        => Util::isMethodExists( $coupon, 'get_excluded_product_ids' ) ? array_map( 'intval', (array) $coupon->get_excluded_product_ids() ) : [],
				'usage_limit'                 => Util::isMethodExists( $coupon, 'get_usage_limit' ) && $coupon->get_usage_limit() ? (int) $coupon->get_usage_limit() : null,
				'usage_limit_per_user'        => Util::isMethodExists( $coupon, 'get_usage_limit_per_user' ) && $coupon->get_usage_limit_per_user() ? (int) $coupon->get_usage_limit_per_user() : null,
				'limit_usage_to_x_items'      => Util::isMethodExists( $coupon, 'get_limit_usage_to_x_items' ) && $coupon->get_limit_usage_to_x_items() ? (int) $coupon->get_limit_usage_to_x_items() : null,
				'free_shipping'               => Util::isMethodExists( $coupon, 'get_free_shipping' ) ? (bool) $coupon->get_free_shipping() : false,
				'product_categories'          => Util::isMethodExists( $coupon, 'get_product_categories' ) ? array_map( 'intval', (array) $coupon->get_product_categories() ) : [],
				'excluded_product_categories' => Util::isMethodExists( $coupon, 'get_excluded_product_categories' ) ? array_map( 'intval', (array) $coupon->get_excluded_product_categories() ) : [],
				'exclude_sale_items'          => Util::isMethodExists( $coupon, 'get_exclude_sale_items' ) ? (bool) $coupon->get_exclude_sale_items() : false,
				'minimum_amount'              => Util::isMethodExists( $coupon, 'get_minimum_amount' ) ? wc_format_decimal( $coupon->get_minimum_amount(), 2 ) : 0,
				'maximum_amount'              => Util::isMethodExists( $coupon, 'get_maximum_amount' ) ? wc_format_decimal( $coupon->get_maximum_amount(), 2 ) : 0,
				'email_restrictions'          => Util::isMethodExists( $coupon, 'get_email_restrictions' ) ? (array) $coupon->get_email_restrictions() : [],
				'used_by'                     => Util::isMethodExists( $coupon, 'get_used_by' ) ? (array) $coupon->get_used_by() : [],
				'meta_data'                   => Util::isMethodExists( $coupon, 'get_meta_data' )
					? array_map(
						function ( $meta ) {
							return [
								'id'    => $meta->id ?? 0,
								'key'   => $meta->key ?? '',
								'value' => maybe_unserialize( $meta->value ?? '' ),
							];
						},
						(array) $coupon->get_meta_data()
					)
					: [],
				'_links'                      => [],
			];

			return new \WP_REST_Response( $response, 200 );

		} catch ( \Exception $e ) {
			// log the error safely
			Settings::logMessage( $e->getMessage(), 'coupon creating error' );

			return new \WP_REST_Response( [
				'success' => false,
				'message' => __( 'Error occurred while creating the custom coupon', 'retainful' ),
				'error'   => $e->getMessage()
			], 400 );
		}
	}

	/**
	 * Update options data in the option table.
	 *
	 * @param \WP_REST_Request $request
	 *
	 * @return \WP_REST_Response
	 */
	public static function updateOptions( \WP_REST_Request $request ) {
		try {
			// Rate limiting check
			if ( RateLimiter::isEnabled() ) {
				$rate_limit = RateLimiter::checkLimit( 'updateOptions' );
				if ( ! $rate_limit['allowed'] ) {
					$error = RateLimiter::getLimitExceededResponse( $rate_limit );

					return new \WP_REST_Response(
						[
							'success' => false,
							'message' => $error['message'] ?? __( 'Rate limit exceeded', 'retainful' ),
						],
						429
					);
				}
			}
			do_action( 'rtfl_clear_cache' );
			$params      = $request->get_params();
			$option_type = ! empty( $params['option_type'] ) ? sanitize_text_field( $params['option_type'] ) : '';
			$data        = '';
			$body_data   = ! empty( $request->get_body() ) ? json_decode( $request->get_body(), true ) : [];
			if ( ! empty( $body_data ) ) {
				$data = ! empty( $body_data['data'] ) && is_array( $body_data['data'] ) ? json_encode( $body_data['data'] ) : '';
			}

			// Update based on option type
			if ( ! empty( $option_type ) && $option_type === 'popup_json' && ! empty( $data ) ) {
				// Get existing settings and merge with new data
				update_option( 'retainful_popup_json', $data );

				return new \WP_REST_Response(
					[
						'success' => true,
						'message' => __( 'updated successfully', 'retainful' ),
					],
					200
				);
			} else {
				return new \WP_REST_Response(
					[
						'success' => false,
						'message' => __( 'Failed to update the data', 'retainful' ),
					],
					400
				);
			}

		} catch ( \Throwable $e ) {
			Settings::logMessage( $e->getMessage(), 'updateOptions error' );

			return new \WP_REST_Response(
				[
					'success' => false,
					'message' => __( 'Error occurred while updating options', 'retainful' ),
					'error'   => $e->getMessage(),
				],
				500
			);
		}
	}

	public static function addCustomDataToProductsRestApi( $response, $product, $request ) {
		if ( ! $product instanceof \WC_Product || ! Auth::isEligibleForRetainfulData( $request ) ) {
			return $response;
		}

		$response->data['currency_code'] = Platform::getCurrentCurrencyCode();

		return $response;
	}

	/**
	 * Get store details
	 *
	 * @param string $app_id API key/app ID.
	 * @param string $secret_key Secret key.
	 *
	 * @return array
	 */
	private static function getStoreDetails( $app_id, $secret_key ) {
		$scheme = wc_site_is_https() ? 'https' : 'http';
		$country_details = get_option( 'woocommerce_default_country', '' );
		
		// Parse country code and state code (format: "FR:XX" or "FR")
		$country_code = '';
		$state_code = null;
		if ( ! empty( $country_details ) ) {
			$parts = explode( ':', $country_details );
			$country_code = $parts[0] ?? '';
			$state_code = $parts[1] ?? null;
		}
		
		$default_language = Platform::getDefaultLanguage();
		if ( empty( $default_language ) ) {
			$default_language = Platform::getSiteDefaultLanagage();
		}
		
		$base_currency = Platform::getDefaultCurrency();
		$available_currencies = self::getAllAvailableCurrencies();

		$wc_base_location = function_exists('wc_get_base_location') ? wc_get_base_location() : [];
		$country = $wc_base_location['country'] ?? $country_code; 
		
		// Encrypt secret key using API key as encryption key 
		// Old plugin: $api_obj->encryptData($api_key, $secret_key) - uses api_key to encrypt secret_key
		$encrypted_secret = self::encryptData( $secret_key, $app_id );
		
		$details = array(
			'woocommerce_app_id'            => $app_id,
			'secret_key'                    => $encrypted_secret,
			'id'                            => null,
			'name'                          => get_option( 'blogname', '' ),
			'email'                         => get_option( 'admin_email', '' ),
			'domain'                        => get_home_url( null, null, $scheme ),
			'address1'                      => get_option( 'woocommerce_store_address', null ),
			'address2'                      => get_option( 'woocommerce_store_address_2', null ),
			'currency'                      => $base_currency,
			'city'                          => get_option( 'woocommerce_store_city', null ),
			'zip'                           => get_option( 'woocommerce_store_postcode', null ),
			'country'                       => $country,
			'timezone'                      => self::getSiteTimeZone(),
			'weight_unit'                   => get_option( 'woocommerce_weight_unit', 'kg' ),
			'country_code'                  => $country_code,
			'province_code'                 => $state_code,
			'force_ssl'                     => ( get_option( 'woocommerce_force_ssl_checkout', 'no' ) === 'yes' ),
			'enabled_presentment_currencies' => $available_currencies,
			'primary_locale'                => $default_language,
		);
		
		return $details;
	}

	/**
	 * Get all available currencies 
	 *
	 * @return array
	 */
	private static function getAllAvailableCurrencies() {
		$base_currency = Platform::getDefaultCurrency();
		$currencies = array( $base_currency );
		
		// Allow filters to add more currencies (for multi-currency plugins)
		return apply_filters( 'rtfl_get_available_currencies', $currencies );
	}

	/**
	 * Get site timezone 
	 *
	 * @return string
	 */
	private static function getSiteTimeZone() {
		// Prefer a real timezone string if set
		if ( function_exists( 'wp_timezone_string' ) ) {
			$tz_string = wp_timezone_string();
		} else {
			$tz_string = get_option( 'timezone_string' );
		}

		// If a timezone string exists (e.g., "Asia/Kolkata"), return it
		if ( ! empty( $tz_string ) ) {
			return $tz_string;
		}

		// Fallback: format the numeric GMT offset as a UTC±HH:MM string
		$offset = get_option( 'gmt_offset', 0 );
		if ( empty( $offset ) ) {
			return 'UTC';
		}

		$sign   = $offset < 0 ? '-' : '+';
		$abs    = abs( $offset );
		$hours  = floor( $abs );
		$minutes = ( $abs - $hours ) * 60;

		// Ensure two-digit hours and minutes
		$hours   = str_pad( (string) $hours, 2, '0', STR_PAD_LEFT );
		$minutes = str_pad( (string) $minutes, 2, '0', STR_PAD_LEFT );

		return sprintf( 'UTC%s%s:%s', $sign, $hours, $minutes );
	}

	/**
	 * Encrypt data
	 *
	 * @param string $data Data to encrypt.
	 * @param string $secret Secret key for encryption.
	 *
	 * @return string|null
	 */
	private static function encryptData( $data, $secret = null ) {
		if ( ! extension_loaded( 'openssl' ) ) {
			return $data; // Return as-is if OpenSSL not available
		}
		
		if ( is_array( $data ) || is_object( $data ) ) {
			$data = wp_json_encode( $data );
		}
		
		try {
			if ( empty( $secret ) ) {
				$store_info = Settings::getStoreInfo();
				$secret = $store_info['webhook_secret'] ?? '';
			}
			
			if ( empty( $secret ) ) {
				return $data; // Return as-is if no secret
			}
			
			$cipher_method = 'AES256';
			$hmac_algorithm = 'sha256';
			
			$iv_len = openssl_cipher_iv_length( $cipher_method );
			$iv = openssl_random_pseudo_bytes( $iv_len );
			$cipher_text_raw = openssl_encrypt( $data, $cipher_method, $secret, OPENSSL_RAW_DATA, $iv );
			$hmac = hash_hmac( $hmac_algorithm, $cipher_text_raw, $secret, true );
			
			return base64_encode( bin2hex( $iv ) . ':retainful:' . bin2hex( $hmac ) . ':retainful:' . bin2hex( $cipher_text_raw ) );
		} catch ( \Exception $e ) {
			Settings::logMessage( 'Encryption failed: ' . $e->getMessage(), 'encryptData_error' );
			return $data; // Return as-is on error
		}
	}

}