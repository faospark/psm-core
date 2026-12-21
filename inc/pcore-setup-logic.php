<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plugin Name: PSM Dark
 * Description: A dark mode plugin for the WordPress admin area.
 * Version: 2.0
 * Author: faospark
 * License: GPL2
 */

add_action( 'admin_enqueue_scripts', 'mpdark_style', 999 );
function mpdark_style() {
	if ( is_customize_preview() ) {
		return;
	}
	$fa_css_path = PCORE_DIR . 'css/faf-icons.css';
	$fa_css_ver  = file_exists( $fa_css_path ) ? (string) filemtime( $fa_css_path ) : '2026.12';
	wp_enqueue_style( 'DCore-fa-icons', PCORE_URL . 'css/faf-icons.css', [], $fa_css_ver );

	$dark_css_path = PCORE_DIR . 'psm-core-dark.css';
	$dark_css_ver  = file_exists( $dark_css_path ) ? (string) filemtime( $dark_css_path ) : '2023.02';
	wp_register_style( 'DCore-dark-styles', PCORE_URL . 'psm-core-dark.css', [ 'wp-admin', 'common', 'DCore-fa-icons' ], $dark_css_ver );
	wp_enqueue_style( 'DCore-dark-styles' );

	$notices_js_path = PCORE_DIR . 'js/psm-notices.js';
	$notices_js_ver  = file_exists( $notices_js_path ) ? (string) filemtime( $notices_js_path ) : '2026.12';
	wp_enqueue_script( 'DCore-notices', PCORE_URL . 'js/psm-notices.js', [], $notices_js_ver, true );
}

add_action( 'customize_controls_enqueue_scripts', 'mpdark_customizer_style', 999 );
function mpdark_customizer_style() {
	$cust_css_path = PCORE_DIR . 'psm-core-dark-customizer.css';
	$cust_css_ver  = file_exists( $cust_css_path ) ? (string) filemtime( $cust_css_path ) : '2023.02';
	wp_register_style( 'DCore-dark-customizer', PCORE_URL . 'psm-core-dark-customizer.css', [ 'customize-controls' ], $cust_css_ver );
	wp_enqueue_style( 'DCore-dark-customizer' );
}
add_filter('admin_body_class','add_admin_body_class', 110);
function add_admin_body_class( $classes ) {
	// Right: Add a leading space and a trailing space.
	$classes .= ' psm-core psm-dark ';

	return $classes;
}

/**
 * remove stuff on the admin head
 */
add_action('admin_enqueue_scripts','remove_stuff', 110);
add_action('admin_footer','remove_stuff');
function remove_stuff(){
	$current_screen = get_current_screen();
	if ( $current_screen && $current_screen->id === 'toplevel_page_pcore-dashboard' ) {
		wp_dequeue_style('wp_user_activity');
	}

}

add_action( 'admin_enqueue_scripts', 'mpdark_style_remove', 110 );
function mpdark_style_remove() {
	wp_dequeue_style( 'wordfence-font-awesome-style' );
	wp_dequeue_style( 'wordfence-font' );
}
if ( is_admin()){
	add_action( 'admin_bar_menu', 'newadd_admin_menu_class' );
}

function newadd_admin_menu_class()
{
	global $menu;
	if ( ! is_array( $menu ) ) {
		return;
	}
	foreach( $menu as $key => $value )
	{
		if ( isset( $value[4] ) && is_string( $value[4] ) ) {
			$menu[$key][4] .= ' fa fas';
		}
	}
}

add_action( 'admin_enqueue_scripts', 'mpdash_style', 99 );
function mpdash_style() {
	$current_screen = get_current_screen();
	if ( ! $current_screen ) {
		return;
	}
	if ( $current_screen->id === 'toplevel_page_pcore-dashboard' ||
	     $current_screen->id === 'toplevel_page_pcore-dashboard-network' ) {
		$dash_css_path = PCORE_DIR . 'css/psm-dash.css';
		$dash_css_ver  = file_exists( $dash_css_path ) ? (string) filemtime( $dash_css_path ) : '2026.12';
		$dash_js_path  = PCORE_DIR . 'js/psm-dash.min.js';
		$dash_js_ver   = file_exists( $dash_js_path ) ? (string) filemtime( $dash_js_path ) : '2026.12';
		wp_enqueue_style( 'psm-dashboard', PCORE_URL . 'css/psm-dash.css', [ 'DCore-dark-styles' ], $dash_css_ver );
		wp_enqueue_script( 'psm-dashjs', PCORE_URL . 'js/psm-dash.min.js', [], $dash_js_ver, true );
	}

}




/*
 * Remove Javascript that is not needed on the Dashboard Custom
 */
// function remove_st() {
// 	$current_screen = get_current_screen();
// 	if ($current_screen->id === 'toplevel_page_pcore-dashboard-network'
// 	    || $current_screen->id === 'toplevel_page_pcore-dashboard'
// 	) {
// 		wp_dequeue_script( 'ame-helper-script' );
// 		wp_dequeue_script( 'ame-menu-fix' );
// 		wp_dequeue_script( 'gadwp-backend-ui' );
// 		wp_dequeue_script( 'jetpack-advanced-settings' );
// 		wp_dequeue_script( 'ame-menu-fix' );
// 		wp_dequeue_script( 'simple_links_admin_script' );
// //		wp_dequeue_script( 'yoast-seo-babel-polyfill' );
// //		wp_dequeue_script( 'yoast-seo-admin-global-script' );
// //		wp_dequeue_script( 'yoast-seo-yoast-modal' );
// 		wp_dequeue_script( 'PO-colorpicker' );
// //		wp_dequeue_script( 'dismissible-notices' );
// 		wp_dequeue_style( 'gadwp' );
// 		wp_dequeue_style( 'ame-helper-style' );
// 		wp_dequeue_style( 'PO-colorpicker' );
// //		wp_dequeue_style( 'yoast-seo-admin-global' );
// //		wp_dequeue_style( 'yoast-seo-dismissible' );

// 	}
// 	return true;

// }
//add class on menu


//
//add_action( 'admin_bar_menu','wpse_60168_var_dump_and_die' );
//
//function wpse_60168_var_dump_and_die()
//{
//	global $menu;
//	echo '<pre>' . print_r( $menu, true ) . '</pre>';
//	wp_die();
//}



add_action( 'current_screen', 'this_screen' );
function this_screen() {
	$current_screen = get_current_screen();
	if ( $current_screen && $current_screen->id === "toplevel_page_pcore-dashboard" ) {

		// Run some code, only on the admin widgets page
		add_action( 'admin_footer', 'script_pcore_inline', 99, 1 );
	}

}
function script_pcore_inline() {
	echo "
<script>
jQuery('.page-title-action').addClass('fa').text('\\uf067');
jQuery('#delete_all').addClass('fa').val('\\uf2ed');
jQuery('.search-form input[type=search]').attr('placeholder', 'Search');
</script> ";

}

