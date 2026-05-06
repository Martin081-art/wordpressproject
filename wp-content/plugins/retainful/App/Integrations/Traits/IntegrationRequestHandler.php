<?php
namespace RTFL\App\Integrations\Traits;
defined( "ABSPATH" ) or exit;

trait IntegrationRequestHandler {
	protected static $url = 'https://api.retainful.net/api/v1/contact-groups';

	protected static function getHeaders(string $api_key, bool $json_body = false){
		$headers = [
			'retainful-api-key' => $api_key,
		];
		if ( $json_body ) {
			$headers['Content-Type'] = 'application/json';
		}
		return $headers;
	}
	public static function getList(string $api_key) {
		$url     = self::$url;
		$args    = [
			'method'  => 'GET',
			'timeout' => 10,
			'headers' => self::getHeaders($api_key),
		];

		$response = wp_remote_request( $url, $args );

		if ( is_wp_error( $response ) ) {
			return array(
				'error'   => true,
				'message' => $response->get_error_message(),
			);
		}

		$body = wp_remote_retrieve_body( $response );

		return json_decode( $body, true );
	}

	public static function addToList(string $list_uuid,string $api_key,array $data = []) {
		// Omit empty optional fields - Retainful API may reject empty strings.
		$payload = array_filter( $data, function ( $v ) {
			return $v !== '' && $v !== null;
		} );

		$url     = self::$url . '/' . $list_uuid . '/contacts';
		$args    = [
			'method'  => 'POST',
			'timeout' => 10,
			'headers' => self::getHeaders( $api_key, true ),
			'body'    => wp_json_encode( $payload ),
		];

		$response = wp_remote_post( $url, $args );
		if ( is_wp_error( $response ) ) {
			return array(
				'error'   => true,
				'message' => $response->get_error_message(),
			);
		}

		$body = wp_remote_retrieve_body( $response );

		return json_decode( $body, true );
	}
}