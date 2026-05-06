<?php

namespace RTFL\App;

defined( "ABSPATH" ) or exit;

class Constants {
	const HMAC_ALGORITHEM = 'sha256';
	const CIPHER_METHOD = 'AES256';
	const DB_CART_TOKEN_KEY = '_retainful_user_cart_token';
	const CART_TOKEN_KEY = 'retainful_user_cart_token';
	const CART_TRACKING_STARTED_KEY = 'retainful_cart_tracking_started_at';
	const CART_TRACKING_STARTED_KEY_FOR_DB = '_retainful_cart_tracking_started_at';
	const ORDER_CANCELLED_DATE_KEY_FOR_DB = '_retainful_order_cancelled_at';
	const PENDING_RECOVERY_KEY_FOR_DB = '_retainful_is_pending_recovery';
	const USER_IP_KEY_FOR_DB = '_retainful_user_ip_address';
	const ORDER_PLACED_DATE_KEY_FOR_DB = '_retainful_order_placed_at';
	const ORDER_RECOVERED_KEY_FOR_DB = '_retainful_order_recovered';
	const ACCEPTS_MARKETING_KEY_FOR_DB = '_retainful_is_buyer_accepts_marketing';
	const PENDING_RECOVERY_KEY = 'rtfl_is_pending_recovery';

}
