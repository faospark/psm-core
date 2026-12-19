<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Remove version query strings from front-end styles and scripts.
 * Also provides Pcore_adminjs_to_footer() helper for moving admin scripts.
 *
 * @package    psm-core
 * @subpackage inc
 * @author     faoro
 * @since      2018-03-16
 */

function Pcore_adminjs_to_footer() {
	remove_action( 'admin_head', 'admin_enqueue_scripts' );
	remove_action( 'admin_head', 'admin_print_scripts', 9 );
	remove_action( 'admin_head', 'admin_enqueue_scripts', 1 );
}

/**
 * Remove version query string from front-end styles and scripts.
 * Admin assets retain their ?ver= parameter to preserve cache busting after updates.
 */
function remove_script_version($src) {
	if (is_admin()) {
		return $src;
	}
	return $src ? esc_url(remove_query_arg('ver', $src)) : false;
}
add_filter('script_loader_src','remove_script_version', 15, 1);
add_filter('style_loader_src', 'remove_script_version', 15, 1);



