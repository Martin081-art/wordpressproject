<?php

namespace RTFL\App\Helpers;


defined( "ABSPATH" ) or exit;

class Multisite {
	/**
	 * Check if running in multisite environment.
	 *
	 * @return bool
	 */
	public static function isMultiSite() {
		return function_exists( 'is_multisite' ) && is_multisite();
	}

	/**
	 * Get current blog ID.
	 *
	 * @return int
	 */
	public static function getBlogId() {
		if ( ! self::isMultiSite() ) {
			return 1;
		}
		return function_exists( 'get_current_blog_id' ) ? get_current_blog_id() : 1;
	}

	/**
	 * Get option value - network level for multisite, regular for single site.
	 *
	 * @param string $option_name Option name.
	 * @param mixed $default Default value.
	 * @param bool $network Optional. Whether to get network-wide option in multisite. Default false.
	 *
	 * @return mixed
	 */
	public static function getOption( $option_name, $default = false, $network = false ) {
		if ( self::isMultiSite() && $network ) {
			return get_site_option( $option_name, $default );
		}
		return get_option( $option_name, $default );
	}

	/**
	 * Update option - network level for multisite when network=true, regular for single site.
	 *
	 * @param string $option_name Option name.
	 * @param mixed $value Option value.
	 * @param bool $network Optional. Whether to update network-wide option in multisite. Default false.
	 *
	 * @return bool
	 */
	public static function updateOption( $option_name, $value, $network = false ) {
		if ( self::isMultiSite() && $network ) {
			return update_site_option( $option_name, $value );
		}
		return update_option( $option_name, $value );
	}

	/**
	 * Delete option - network level for multisite when network=true.
	 *
	 * @param string $option_name Option name.
	 * @param bool $network Optional. Whether to delete network-wide option in multisite. Default false.
	 *
	 * @return bool
	 */
	public static function deleteOption( $option_name, $network = false ) {
		if ( self::isMultiSite() && $network ) {
			return delete_site_option( $option_name );
		}
		return delete_option( $option_name );
	}

	/**
	 * Switch to specific blog in multisite and execute callback.
	 *
	 * @param int $blog_id Blog ID to switch to.
	 * @param callable $callback Callback function to execute.
	 * @param bool $network Optional. Whether to use network-level option. Default false.
	 *
	 * @return mixed
	 */
	public static function switchToBlog( $blog_id, $callback, $network = false ) {
		if ( ! self::isMultiSite() ) {
			return call_user_func( $callback );
		}

		if ( function_exists( 'switch_to_blog' ) ) {
			switch_to_blog( $blog_id );
		}

		$result = call_user_func( $callback );

		if ( function_exists( 'restore_current_blog' ) ) {
			restore_current_blog();
		}

		return $result;
	}

	/**
	 * Get all blogs in the network.
	 *
	 * @param int $limit Optional. Limit number of blogs. Default -1 (all).
	 * @param int $offset Optional. Offset. Default 0.
	 *
	 * @return array
	 */
	public static function getBlogs( $limit = -1, $offset = 0 ) {
		if ( ! self::isMultiSite() ) {
			return [ 1 => [ 'blog_id' => 1, 'domain' => '', 'path' => '/' ] ];
		}

		global $wpdb;

		$blogs = get_sites( [
			'number'   => $limit,
			'offset'   => $offset,
			'public'   => 1,
			'archived' => 0,
			'spam'     => 0,
			'deleted'  => 0,
		] );

		if ( empty( $blogs ) ) {
			return [];
		}

		$result = [];
		foreach ( $blogs as $blog ) {
			$result[ $blog->blog_id ] = [
				'blog_id' => $blog->blog_id,
				'domain'  => $blog->domain,
				'path'    => $blog->path,
			];
		}

		return $result;
	}

	/**
	 * Check if current user is a network super admin.
	 *
	 * @return bool
	 */
	public static function isSuperAdmin() {
		if ( ! self::isMultiSite() ) {
			return current_user_can( 'manage_options' );
		}
		return function_exists( 'is_super_admin' ) && is_super_admin();
	}

	/**
	 * Get network admin URL.
	 *
	 * @return string
	 */
	public static function getNetworkAdminUrl() {
		if ( ! self::isMultiSite() ) {
			return admin_url();
		}
		return network_admin_url();
	}

	/**
	 * Register network activation hook.
	 *
	 * @param string $file Plugin file.
	 * @param callable $callback Activation callback.
	 *
	 * @return void
	 */
	public static function registerNetworkActivation( $file, $callback ) {
		if ( self::isMultiSite() ) {
			add_action( 'network_plugin_activation_' . plugin_basename( $file ), $callback );
		}
	}

	/**
	 * Register network deactivation hook.
	 *
	 * @param string $file Plugin file.
	 * @param callable $callback Deactivation callback.
	 *
	 * @return void
	 */
	public static function registerNetworkDeactivation( $file, $callback ) {
		if ( self::isMultiSite() ) {
			add_action( 'network_plugin_deactivation_' . plugin_basename( $file ), $callback );
		}
	}
}