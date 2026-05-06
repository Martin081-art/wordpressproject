<?php

namespace RTFL\App\Helpers;

defined('ABSPATH') || exit;

class PurgeCache
{
	/**
	 * Clear all known WordPress cache systems.
	 */
	public static function clearCache()
	{
		global $wp_fastest_cache;

		// WP Rocket
		if (function_exists('rocket_clean_domain')) {
			rocket_clean_domain();
		}

		// LiteSpeed
		//phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		do_action('litespeed_purge_all');

		// SG Optimizer
		//phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		do_action('sg_cachepress_purge_cache');

		// Hummingbird
		//phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		do_action('wphb_clear_page_cache');

		// Cache Enabler
		//phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		do_action('cache_enabler_clear_site_cache');

		// Kinsta MU
		//phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		do_action('kinsta-cache/purge-all');

		// Cloudflare official plugin
		//phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		do_action('cloudflare_purge_all');

		// Breeze
		//phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		do_action('breeze_clear_all_cache');
		if (function_exists('breeze_cache_flush')) {
			breeze_cache_flush();
		}

		// WP core caches
		if (function_exists('wp_cache_flush')) {
			wp_cache_flush();
		}

		if (function_exists('wp_cache_clear_cache')) {
			wp_cache_clear_cache();
		}

		// W3 Total Cache
		if (function_exists('w3tc_flush_posts')) {
			w3tc_flush_posts();
		}

		// Cache Enabler per post
		if (has_action('ce_clear_cache')) {
			//phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
			do_action('ce_clear_cache');
		}

		try {
			// Breeze class
			if (class_exists('\Breeze_PurgeCache') && method_exists('\Breeze_PurgeCache', 'breeze_cache_flush')) {
				\Breeze_PurgeCache::breeze_cache_flush();
			}

			// Swift Performance
			if (class_exists('\Swift_Performance_Cache') && method_exists('\Swift_Performance_Cache', 'clear_all_cache')) {
				\Swift_Performance_Cache::clear_all_cache();
			}

			// WP Fastest Cache
			if (!empty($wp_fastest_cache) && Util::isMethodExists($wp_fastest_cache, 'deleteCache')) {
				$wp_fastest_cache->deleteCache();
			}

			// WP Engine
			if (class_exists('\WpeCommon')) {
				if (method_exists('\WpeCommon', 'purge_memcached')) {
					\WpeCommon::purge_memcached();
				}
				if (method_exists('\WpeCommon', 'clear_maxcdn_cache')) {
					\WpeCommon::clear_maxcdn_cache();
				}
				if (method_exists('\WpeCommon', 'purge_varnish_cache')) {
					\WpeCommon::purge_varnish_cache();
				}
			}
		} catch (\Throwable $e) {
			if (function_exists('wc_get_logger')) {
				wc_get_logger()->add('retainful', $e->getMessage());
			}
		}

		// SG Optimizer fallback
		if (function_exists('sg_cachepress_purge_cache')) {
			sg_cachepress_purge_cache();
		}
	}

	/**
	 * Clear cache for a single post.
	 */
	public static function clearCacheSingle( $postId)
	{
		if (function_exists('wp_cache_post_change')) {
			wp_cache_post_change($postId);
		}

		if (function_exists('w3tc_flush_post')) {
			w3tc_flush_post($postId);
		}

		if (has_action('ce_clear_post_cache')) {
			//phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
			do_action('ce_clear_post_cache', $postId);
		}
	}

	/**
	 * Purge a list of URLs across known cache systems.
	 *
	 * @param array $urls
	 */
	public static function purgeUrls($urls)
	{
		if (empty($urls)) {
			return;
		}

		$urls = array_values(array_unique(array_filter(array_map('esc_url_raw', $urls))));

		if (empty($urls)) {
			return;
		}

		foreach ($urls as $url) {
			// LiteSpeed
			//phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
			do_action('litespeed_purge_url', $url);

			// WP Rocket
			if (function_exists('rocket_clean_files')) {
				rocket_clean_files($url);
			}

			// Cache Enabler
			//phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
			do_action('cache_enabler_clear_page_cache_by_url', $url);

			// SiteGround
			//phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
			do_action('sg_cachepress_purge_single', $url);

			// Kinsta
			//phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
			do_action('kinsta-cache/purge-url', $url);

			// Cloudflare per-URL: plugin does not expose function consistently
		}
	}
}
