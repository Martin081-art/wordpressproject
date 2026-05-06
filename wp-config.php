<?php
/**
 * The base configuration for WordPress
 *
 * The wp-config.php creation script uses this file during the installation.
 * You don't have to use the web site, you can copy this file to "wp-config.php"
 * and fill in the values.
 *
 * This file contains the following configurations:
 *
 * * Database settings
 * * Secret keys
 * * Database table prefix
 * * Localized language
 * * ABSPATH
 *
 * @link https://wordpress.org/support/article/editing-wp-config-php/
 *
 * @package WordPress
 */

// ** Database settings - You can get this info from your web host ** //
/** The name of the database for WordPress */
define( 'DB_NAME', 'local' );

/** Database username */
define( 'DB_USER', 'root' );

/** Database password */
define( 'DB_PASSWORD', 'root' );

/** Database hostname */
define( 'DB_HOST', 'localhost' );

/** Database charset to use in creating database tables. */
define( 'DB_CHARSET', 'utf8' );

/** The database collate type. Don't change this if in doubt. */
define( 'DB_COLLATE', '' );

/**#@+
 * Authentication unique keys and salts.
 *
 * Change these to different unique phrases! You can generate these using
 * the {@link https://api.wordpress.org/secret-key/1.1/salt/ WordPress.org secret-key service}.
 *
 * You can change these at any point in time to invalidate all existing cookies.
 * This will force all users to have to log in again.
 *
 * @since 2.6.0
 */
define( 'AUTH_KEY',          'V<Du/.s9V3!dzNWe}kV)Z>hGP{BdE7Ji]qq~IJ9q@:m(`MU![$9D!S0IpuZ&6tCA' );
define( 'SECURE_AUTH_KEY',   '<Mv]X9#7wlE^)2pG]:mG>LD]uSD4aa*=Gje  c.^viU+Ucsfkl7JO;o?l*CfL6`r' );
define( 'LOGGED_IN_KEY',     'vv7v!FJ_n6ku11<m:2qvI=ei7Oix5TU0l9ClX;yx:7R@MDCX[,w<tm+xfK8BQko[' );
define( 'NONCE_KEY',         'CU/Ox``a)u1]&3P|aN$__j;bDZN;FnVs*S=VYE:mxwn).F<g9Lem01o=a;8ip1&u' );
define( 'AUTH_SALT',         'sZ02/ /w0G#yrSwS@^4BX94*cD`se7@n&NEVF`W8rf:-[#<d%0{c]WO.!Zlgtjy}' );
define( 'SECURE_AUTH_SALT',  '%bx7iH<<7s,qve>v;h3 >V=:_RImO)6N^5 $]1flVm^MIc$JDPgnZ?,}/h[E Z u' );
define( 'LOGGED_IN_SALT',    '&[8a xM<J1*`5;70`^?gYtm.!:TIm&])}1g49X0MRXJh+?OhiGKCguY~lQTU`V!0' );
define( 'NONCE_SALT',        'ZPRar3qb`mO.7kE^S9/]zb*6RYyQKzl>8fG}^5B%Nn#L-o<JAj#wl:r&fp_G@<e;' );
define( 'WP_CACHE_KEY_SALT', 'cqLvN-#&>Uc6=4Fsim&qZ>3J%:0}0#!@QU*Q43tlRvHWF@76L)k:6Ap=*]}J,|/M' );


/**#@-*/

/**
 * WordPress database table prefix.
 *
 * You can have multiple installations in one database if you give each
 * a unique prefix. Only numbers, letters, and underscores please!
 */
$table_prefix = 'wp_';


/* Add any custom values between this line and the "stop editing" line. */



/**
 * For developers: WordPress debugging mode.
 *
 * Change this to true to enable the display of notices during development.
 * It is strongly recommended that plugin and theme developers use WP_DEBUG
 * in their development environments.
 *
 * For information on other constants that can be used for debugging,
 * visit the documentation.
 *
 * @link https://wordpress.org/support/article/debugging-in-wordpress/
 */
if ( ! defined( 'WP_DEBUG' ) ) {
	define( 'WP_DEBUG', false );
}

define( 'WP_ENVIRONMENT_TYPE', 'local' );
/* That's all, stop editing! Happy publishing. */

/** Absolute path to the WordPress directory. */
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}

/** Sets up WordPress vars and included files. */
require_once ABSPATH . 'wp-settings.php';
