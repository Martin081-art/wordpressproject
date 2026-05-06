<?php

namespace RTFL\App\Helpers;

defined( "ABSPATH" ) or exit;

/**
 * Rate Limiter Helper
 *
 * Prevents abuse by limiting the number of requests per IP address per time window.
 */
class RateLimiter {
	/**
	 * Default rate limiting rules.
	 * Format: [requests => max_requests, window => time_in_seconds]
	 */
	private static $default_limits = [
		'handshake'           => [ 'requests' => 10, 'window' => 60 ],
		'handshakeWordpress'  => [ 'requests' => 10, 'window' => 60 ],
		'disconnectWordpress' => [ 'requests' => 10, 'window' => 60 ],   // 10 requests per minutes
		'disconnect'          => [ 'requests' => 10, 'window' => 60 ],     // 10 requests per minutes
		'getStoreData'        => [ 'requests' => 20, 'window' => 60 ],
		'productListData'     => [ 'requests' => 20, 'window' => 60 ],   // 20 requests per minute
		'categoriesListData'  => [ 'requests' => 20, 'window' => 60 ], // 20 requests per minute
		'createCustomCoupon' => [ 'requests' => 10, 'window' => 60 ],   // 10 requests per minute
		'updateOptions' => [ 'requests' => 20, 'window' => 60 ],        // 20 requests per minute
		'default'             => [ 'requests' => 20, 'window' => 60 ],     // Default: 20 requests per minute
	];

	/**
	 * Check if request should be allowed based on rate limit.
	 *
	 * @param string $endpoint The endpoint identifier (e.g., 'handshake', 'disconnect').
	 * @param string|null $identifier Optional custom identifier (defaults to IP address).
	 *
	 * @return array ['allowed' => bool, 'remaining' => int, 'reset_time' => int]
	 */
	public static function checkLimit( $endpoint, $identifier = null ) {
		// Get the identifier (IP address by default)
		if ( empty( $identifier ) ) {
			$identifier = self::getClientIp();
		}

		// Get rate limit configuration for this endpoint
		$limits       = self::getLimits( $endpoint );
		$max_requests = $limits['requests'];
		$time_window  = $limits['window'];

		// Create unique transient key
		$transient_key = self::getTransientKey( $endpoint, $identifier );

		// Get current request count
		$request_data = get_transient( $transient_key );

		if ( false === $request_data ) {
			// First request in this window
			$request_data = [
				'count'         => 1,
				'first_request' => time(),
				'window'        => $time_window,
			];
			set_transient( $transient_key, $request_data, $time_window );

			return [
				'allowed'    => true,
				'remaining'  => $max_requests - 1,
				'reset_time' => time() + $time_window,
				'limit'      => $max_requests,
			];
		}

		// Check if we're still within the same time window
		$elapsed_time = time() - $request_data['first_request'];

		if ( $elapsed_time > $time_window ) {
			// Time window expired, reset counter
			$request_data = [
				'count'         => 1,
				'first_request' => time(),
				'window'        => $time_window,
			];
			set_transient( $transient_key, $request_data, $time_window );

			return [
				'allowed'    => true,
				'remaining'  => $max_requests - 1,
				'reset_time' => time() + $time_window,
				'limit'      => $max_requests,
			];
		}

		// Increment request count
		$request_data['count'] ++;

		// Check if limit exceeded
		if ( $request_data['count'] > $max_requests ) {
			// Update transient
			set_transient( $transient_key, $request_data, $time_window - $elapsed_time );

			return [
				'allowed'     => false,
				'remaining'   => 0,
				'reset_time'  => $request_data['first_request'] + $time_window,
				'limit'       => $max_requests,
				'retry_after' => $time_window - $elapsed_time,
			];
		}

		// Update transient with new count
		set_transient( $transient_key, $request_data, $time_window - $elapsed_time );

		return [
			'allowed'    => true,
			'remaining'  => $max_requests - $request_data['count'],
			'reset_time' => $request_data['first_request'] + $time_window,
			'limit'      => $max_requests,
		];
	}

	/**
	 * Get rate limits for a specific endpoint.
	 *
	 * @param string $endpoint The endpoint identifier.
	 *
	 * @return array Rate limit configuration.
	 */
	private static function getLimits( $endpoint ) {
		$limits = apply_filters( 'retainful_rate_limits', self::$default_limits );

		if ( isset( $limits[ $endpoint ] ) ) {
			return $limits[ $endpoint ];
		}

		return $limits['default'];
	}

	/**
	 * Generate transient key for rate limiting.
	 *
	 * @param string $endpoint The endpoint identifier.
	 * @param string $identifier The client identifier.
	 *
	 * @return string Transient key.
	 */
	private static function getTransientKey( $endpoint, $identifier ) {
		// Sanitize and hash the identifier for security
		$hash = md5( $identifier );

		return 'retainful_rate_limit_' . sanitize_key( $endpoint ) . '_' . $hash;
	}

	/**
	 * Get client IP address.
	 *
	 * @return string Client IP address.
	 */
	private static function getClientIp() {
		$ip_keys = [
			'HTTP_CF_CONNECTING_IP', // CloudFlare
			'HTTP_X_FORWARDED_FOR',  // Proxy
			'HTTP_X_REAL_IP',        // Nginx proxy
			'REMOTE_ADDR',           // Direct connection
		];

		foreach ( $ip_keys as $key ) {
			if ( isset( $_SERVER[ $key ] ) && ! empty( $_SERVER[ $key ] ) ) {
				$ip = sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) );

				// Handle comma-separated IPs (X-Forwarded-For can contain multiple IPs)
				if ( strpos( $ip, ',' ) !== false ) {
					$ips = explode( ',', $ip );
					$ip  = trim( $ips[0] );
				}

				// Validate IP address
				if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
					return $ip;
				}
			}
		}

		// Fallback to REMOTE_ADDR without filtering (for local development)
		if ( isset( $_SERVER['REMOTE_ADDR'] ) ) {
			return sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
		}

		return '0.0.0.0';
	}

	/**
	 * Create rate limit error response.
	 *
	 * @param array $limit_result Result from checkLimit().
	 *
	 * @return array Error response.
	 */
	public static function getLimitExceededResponse( $limit_result ) {
		$retry_after = isset( $limit_result['retry_after'] ) ? $limit_result['retry_after'] : 60;

		return [
			'code'    => 'rate_limit_exceeded',
			/* translators: %s: retry timing */
			'message' => sprintf( __( 'Rate limit exceeded. Please try again in %s seconds.', 'retainful' ), $retry_after ),
			'data'    => [
				'status'      => 429,
				'limit'       => $limit_result['limit'] ?? 0,
				'remaining'   => 0,
				'reset_time'  => $limit_result['reset_time'] ?? time(),
				'retry_after' => $retry_after,
			],
		];
	}

	/**
	 * Check if rate limiting is enabled.
	 *
	 * @return bool
	 */
	public static function isEnabled() {
		return apply_filters( 'retainful_rate_limiting_enabled', true );
	}

	/**
	 * Clear rate limit for specific endpoint and identifier.
	 *
	 * @param string $endpoint The endpoint identifier.
	 * @param string|null $identifier Optional custom identifier (defaults to IP address).
	 *
	 * @return bool True on success, false on failure.
	 */
	public static function clearLimit( $endpoint, $identifier = null ) {
		if ( empty( $identifier ) ) {
			$identifier = self::getClientIp();
		}

		$transient_key = self::getTransientKey( $endpoint, $identifier );

		return delete_transient( $transient_key );
	}

	/**
	 * Add rate limit headers to response.
	 *
	 * @param \WP_REST_Response $response The REST response object.
	 * @param array $limit_result Result from checkLimit().
	 *
	 * @return \WP_REST_Response Modified response with headers.
	 */
	public static function addRateLimitHeaders( $response, $limit_result ) {
		if ( is_a( $response, '\WP_REST_Response' ) ) {
			$response->header( 'X-RateLimit-Limit', $limit_result['limit'] ?? 0 );
			$response->header( 'X-RateLimit-Remaining', $limit_result['remaining'] ?? 0 );
			$response->header( 'X-RateLimit-Reset', $limit_result['reset_time'] ?? time() );

			if ( ! $limit_result['allowed'] ) {
				$response->header( 'Retry-After', $limit_result['retry_after'] ?? 60 );
			}
		}

		return $response;
	}
}
