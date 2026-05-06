<?php
namespace RTFL\App\Integrations;
defined( "ABSPATH" ) or exit;
interface IntegrationInterface {

	/**
	 * Get the name of the integration
	 * @return string
	 */
	public static function getName();
	/**
	 * Get the description of the integration
	 * @return string
	 */
	public static function getDescription();

	/**
	 * Get the settings of the integration
	 * @return array
	 */
	public static function getSettings();

	/**
	 * Check if the plugin is active
	 * @return bool
	 */
	public static function isPluginActive();

	/**
	 * Check if the integration is active
	 * @return bool
	 */
	public static function isActive();

	/**
	 * Get the plugin key of the integration
	 * @return string
	 */
	public static function getPluginKey();

	/**
	 * Get the field mapping of the integration
	 * @return array
	 */
	public static function getFieldMapping();

	/**
	 * Register the integration hooks and filters
	 * @return void
	 */
	public static function register();
}