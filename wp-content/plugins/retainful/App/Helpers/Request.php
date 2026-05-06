<?php
namespace RTFL\App\Helpers;


defined('ABSPATH') || exit;

class Request {
	static public $app_url = "https://app.retainful.com/";
	static public $domain = "https://api.retainful.com/v1/";

	static public $product_domain = "https://webhooks.retainful.net/v3";

	static public $checkout_webhook_url = 'https://events.retainful.net/v5/api/checkout/';

	public static function getDomain()
	{
		return apply_filters('retainful_domain_url', self::$domain);
	}

	public static function getProductDomain()
	{
		return apply_filters('retainful_product_sync_domain_url', self::$product_domain);
	}

	public static function getAbandonedCartApiUrl()
	{
		return apply_filters('retainful_abandoned_cart_api_url', self::$checkout_webhook_url);
	}

	public static function getCheckoutWebhookUrl($organization_uuid, $checkout_token)
	{
		$url = rtrim(self::getAbandonedCartApiUrl(), '/');
		$url .= '/'.rawurlencode($organization_uuid);
		$url .= '/' . rawurlencode($checkout_token);
		return $url;
	}

	public static function getRetrieveCart($organization_uuid, $checkout_token)
	{
		$url = self::getCheckoutWebhookUrl($organization_uuid, $checkout_token);
		$headers = array(
			'Origin' => self::siteURL(),
		);

		return self::request($url, array(), 'get', '', $headers);
	}

	public static function siteURL()
	{
		$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' || (!empty($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 443)) ? "https://" : "http://";
		$domainName = !empty($_SERVER['SERVER_NAME']) ? sanitize_text_field(wp_unslash($_SERVER['SERVER_NAME'] . '/')) : ''; //phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return $protocol . $domainName;
	}
	/**
	 * get operation for Remote URL
	 * @param $url
	 * @param $body
	 * @param $method
	 * @param array $fields
	 * @param array $headers
	 * @param bool $blocking
	 * @return array|bool|mixed|object|string
	 */
	public static function request($url, $fields = array(), $method = 'get', $body = '', $headers = array(), $blocking = true)
	{
		$response = '';
		try {

			/* Append query params */
			if (is_array($fields) && !empty($fields)) {
				$url = rtrim($url, '/');
				$url .= '?' . http_build_query($fields);
			}

			/* Default headers */
			if (empty($headers) || !is_array($headers)) {
				$headers = array(
					'Origin' => self::siteURL(),
				);
			}

			$args = array(
				'timeout'     => 30,
				'httpversion' => '1.0',
				'blocking'    => $blocking,
				'headers'     => $headers,
			);

			if (!empty($body)) {
				$args['body'] = $body;
			}

			switch ($method) {

				case 'post':
					$result = wp_remote_post($url, $args);
					break;

				case 'get':
				default:
					$result = wp_remote_get($url, $args);
					break;
			}

			/* Handle WP_Error */
			if (is_wp_error($result)) {
				return (object) array(
					'success' => false,
					'error'   => $result->get_error_message(),
				);
			}

			$body = wp_remote_retrieve_body($result);

			if (is_string($body)) {
				$decoded = json_decode($body);
				$response = (json_last_error() === JSON_ERROR_NONE) ? $decoded : (object) array('raw' => $body);
			} elseif (is_object($body)) {
				$response = $body;
			} elseif (is_array($body)) {
				$response = (object) $body;
			} else {
				$response = new \stdClass();
			}

		} catch (\Exception $e) {
			$response = (object) array(
				'success' => false,
				'error'   => $e->getMessage(),
			);
		}

		return $response;
	}


}