<?php
namespace RTFL\App\Helpers;


defined( "ABSPATH" ) or die();

class Guard {
	public static function isWCGuard(){
        // Check class exits
		if ( ! function_exists( 'WC' ) || ! is_object( WC() ) || ! isset( WC()->session ) ) {
			return false;
		}
        // Check plugin is active
        return Plugins::isActive( 'woocommerce/woocommerce.php' );
	}
    // can implement other guards here
}