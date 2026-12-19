<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Created by PhpStorm.
 * User: faoro
 * Date: 4/10/2018
 * Time: 5:48 PM
 * Description enhances javascirpt component wordpress
 *

 */

/**
 * Moves all scripts to wp_footer action
 *
 * You can enable/disable this feature in functions.php (or lib/setup.php if you're using Sage):
 * add_theme_support('soil-js-to-footer');
 * @link https://github.com/roots/soil/blob/master/modules/js-to-footer.php
 */
function Pcore_js_to_footer() {
	remove_action( 'wp_head', 'wp_print_scripts' );
	remove_action( 'wp_head', 'wp_enqueue_scripts', 1 );
	if ( !is_user_logged_in() )
	{
		remove_action( 'wp_head', 'wp_print_head_scripts', 9 );

	}


}
if ( ! is_admin() ) {
	//do nothing
	add_action('wp_enqueue_scripts','Pcore_js_to_footer');

}

/**
 * Automatically Preloading JavaScript Assets in WordPress
 * @link https://macarthur.me/posts/preloading-javascript-in-wordpress/
 **/
//add_action( 'wp_head', 'Pcore_preload_wp_js', 101 );
//add_action('admin_print_scripts', 'Pcore_preload_wp_js' , 1);
function Pcore_preload_wp_js() {
	global $wp_scripts;
	foreach ( $wp_scripts->queue as $handle ) {
		//-- Spit out the tag.
		$script = $wp_scripts->registered[ $handle ];
		$source = root_relative_url( $script->src );
		echo "<link rel='preload' href='{$source}' as='script'/>\n";
	}
}

//remove
if ( is_admin() && ! is_customize_preview() ) {
//	add_action( 'admin_enqueue_scripts', 'Pcore_admin_preload_js', 10 );
}

// preload admin Scriots
function Pcore_admin_preload_js() {

	echo "
<link rel='preload' href='/wp-includes/js/jquery/jquery.js' as='script'/>
<link rel='preload' href='/wp-includes/js/hoverIntent.min.js' as='script'/>
<link rel='preload' href='/wp-admin/js/common.min.js' as='script'/>
<link rel='preload' href='/wp-includes/js/admin-bar.min.js' as='script'/>
<link rel='preload' href='/wp-admin/js/svg-painter.js' as='script'/>
<link rel='preload' href='/wp-includes/js/utils.min.js' as='script'/>
<link rel='preload' href='/wp-includes/js/heartbeat.min.js' as='script'/>
";

}
function defer_parsing_of_js($url)
{
	if (is_admin()) return $url; //don't break WP Admin
	if (false === strpos($url, '.js')) return $url;
	if (strpos($url, 'jquery.js')) return $url;
	return str_replace(' src', ' defer src', $url);
}
// add_filter('script_loader_tag', 'defer_parsing_of_js', 10);




