<?php

namespace RTFL\App\Helpers;


defined( "ABSPATH" ) or exit;

class Plugins {
	/**
	 * Dependency check.
	 *
	 * @param bool $allow_exit Allow exit.
	 *
	 * @return bool
	 */
	public static function checkDependencies( $allow_exit = false ) {
		if ( ! self::isPHPCompatible() ) {
			// translators: First %s will replace plugin name, Second %s replace minimum PHP version
			$message = sprintf( esc_html( '%1$s requires minimum PHP version %2$s' ), RTFL_PLUGIN_NAME, RTFL_REQUIRED_PHP_VERSION );
			$allow_exit ? die( esc_html( $message ) ) : self::adminNotice( esc_html( $message ), 'error' );

			return false;
		}

		if ( ! self::isWordPressCompatible() ) {
			// translators: First %s will replace plugin name, Second %s replace a minimum WordPress version
			$message = sprintf( esc_html( '%1$s requires minimum WordPress version %2$s' ), RTFL_PLUGIN_NAME, RTFL_REQUIRED_WP_VERSION );
			$allow_exit ? exit( esc_html( $message ) ) : self::adminNotice( esc_html( $message ), 'error' );

			return false;
		}

		return true;
	}

	/**
	 * Check if a plugin is active.
	 *
	 * @param string $plugin_path Plugin path relative to plugins directory.
	 *
	 * @return bool True if plugin is active.
	 */
	public static function isActive( $plugin_path ) {
		$active_plugins = apply_filters( 'rtfl_active_plugins', get_option( 'active_plugins', [] ) );
		if ( is_multisite() ) {
			$active_plugins = array_merge( $active_plugins, get_site_option( 'active_sitewide_plugins', [] ) );
		}

		return in_array( $plugin_path, $active_plugins ) || array_key_exists( $plugin_path, $active_plugins );
	}


	/**
	 * Check WordPress required version.
	 *
	 * @return bool True if WordPress version meets minimum requirement.
	 */
	protected static function isWordPressCompatible() {
		return version_compare( get_bloginfo( 'version' ), RTFL_REQUIRED_WP_VERSION, '>=' );
	}

	/**
	 * Check php version is compatible.
	 *
	 * @return bool True if PHP version meets minimum requirement.
	 */
	protected static function isPHPCompatible() {
		return version_compare( PHP_VERSION, RTFL_REQUIRED_PHP_VERSION, '>=' );
	}

	/**
	 * Check woocommerce is compatible.
	 *
	 * @return bool True if WooCommerce version meets minimum requirement.
	 */
	protected static function isWooCompatible() {
		$woo_version = self::getWooVersion();

		return version_compare( $woo_version, RTFL_WC_REQUIRED_VERSION, '>=' );
	}

	/**
	 * Get WooCommerce version.
	 *
	 * @return string WooCommerce version number or '1.0.0' if not found.
	 */
	protected static function getWooVersion() {
		if ( defined( 'WC_VERSION' ) ) {
			return WC_VERSION;
		}
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once( ABSPATH . 'wp-admin/includes/plugin.php' );
		}
		if ( ! file_exists( WP_PLUGIN_DIR . '/woocommerce/woocommerce.php' ) ) {
			return '1.0.0';
		}
		$plugin_folder = get_plugins( '/woocommerce' );

		return $plugin_folder['woocommerce.php']['Version'] ?? '1.0.0';
	}


	/**
	 * Display an admin notice.
	 *
	 * @param string $message Notice message to display.
	 * @param string $status Notice type: 'success', 'error', 'warning', or 'info'. Default 'success'.
	 *
	 * @return void
	 */
	public static function adminNotice( $message, $status = "success" ) {
		add_action( 'admin_notices', function () use ( $message, $status ) {
			?>
            <div class="notice notice-<?php echo esc_attr( $status ); ?>">
                <p><?php echo wp_kses_post( $message ); ?></p>
            </div>
			<?php
		}, 1 );
	}


}