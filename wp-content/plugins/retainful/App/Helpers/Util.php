<?php

namespace RTFL\App\Helpers;

defined( "ABSPATH" ) or exit;

class Util {
	/**
	 * Render template.
	 *
	 * @param string $file File path.
	 * @param array $data Template data.
	 * @param bool $display Display or not.
	 *
	 * @return string|void
	 */
	public static function renderTemplate( string $file, array $data = [], bool $display = true ) {
		$content = '';
		if ( file_exists( $file ) ) {
			ob_start();
			extract( $data );
			include $file;
			$content = ob_get_clean();
		}

		if ( $display ) {
			//phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo $content;
		} else {
			return $content;
		}
	}

	/**
	 * Get WordPress general store settings.
	 *
	 * @return array Store settings array.
	 */
	public static function getWordpressGeneralSettings() {
		return [
			'site_title'    => get_option( 'blogname', '' ),
			'tagline'       => get_option( 'blogdescription', '' ),
			'site_url'      => get_option( 'siteurl', '' ),
			'admin_email'   => get_option( 'admin_email', '' ),
			'timezone'      => get_option( 'timezone_string', get_option( 'gmt_offset', 0 ) ),
			'date_format'   => get_option( 'date_format', 'Y-m-d' ),
			'time_format'   => get_option( 'time_format', 'H:i' ),
			'start_of_week' => get_option( 'start_of_week', 1 ),
			'wordpress_url' => get_option( 'home', '' ),
			'store_address' => [
				'address_1' => get_option( 'woocommerce_store_address', '' ),
				'address_2' => get_option( 'woocommerce_store_address_2', '' ),
				'city'      => get_option( 'woocommerce_store_city', '' ),
				'postcode'  => get_option( 'woocommerce_store_postcode', '' ),
				'country'   => get_option( 'woocommerce_default_country', '' ),
			],
		];
	}


	/**
	 * Check if method exists on object or class.
	 *
	 * @param object|string $object_or_class Object instance or class name.
	 * @param string $method Method name to check.
	 *
	 * @return bool True if method exists.
	 */
	public static function isMethodExists( $object_or_class, $method ): bool {
		return is_object( $object_or_class ) && method_exists( $object_or_class, $method );
	}

	/**
	 * Get client ip.
	 * @return string
	 */


}
