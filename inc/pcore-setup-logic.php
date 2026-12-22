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

/**
 * Return the active 2-state admin/login color mode ('dark' or 'light').
 */
function pcore_get_color_mode(): string {
	$mode = '';
	if ( is_user_logged_in() ) {
		$mode = (string) get_user_meta( get_current_user_id(), 'pcore_color_mode', true );
	}
	if ( '' === $mode && isset( $_COOKIE['psm_color_mode'] ) ) {
		$mode = sanitize_key( wp_unslash( $_COOKIE['psm_color_mode'] ) );
	}
	return 'light' === $mode ? 'light' : 'dark';
}

add_action( 'admin_post_pcore_toggle_color_mode', 'pcore_handle_toggle_color_mode' );
function pcore_handle_toggle_color_mode(): void {
	if ( ! is_user_logged_in() ) {
		wp_die( esc_html__( 'You must be logged in to change the color mode.', 'psm-core' ) );
	}
	check_admin_referer( 'pcore_toggle_color_mode' );

	$current = pcore_get_color_mode();
	$next    = 'light' === $current ? 'dark' : 'light';

	update_user_meta( get_current_user_id(), 'pcore_color_mode', $next );
	setcookie( 'psm_color_mode', $next, time() + YEAR_IN_SECONDS, COOKIEPATH ?: '/', COOKIE_DOMAIN ?: '', is_ssl(), false );

	$redirect = wp_get_referer();
	wp_safe_redirect( $redirect ? $redirect : admin_url() );
	exit;
}

add_action( 'admin_bar_menu', 'pcore_add_theme_toggle_bar_item', 9989 );
function pcore_add_theme_toggle_bar_item( $wp_admin_bar ): void {
	if ( ! is_admin() || ! is_user_logged_in() ) {
		return;
	}

	$is_light = 'light' === pcore_get_color_mode();
	$label    = $is_light ? __( 'Switch to Dark Mode', 'psm-core' ) : __( 'Switch to Light Mode', 'psm-core' );
	$url      = wp_nonce_url( admin_url( 'admin-post.php?action=pcore_toggle_color_mode' ), 'pcore_toggle_color_mode' );
	$icon_svg = $is_light
		? '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>'
		: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2"/><path d="M12 20v2"/><path d="m4.93 4.93 1.41 1.41"/><path d="m17.66 17.66 1.41 1.41"/><path d="M2 12h2"/><path d="M20 12h2"/><path d="m6.34 17.66-1.41 1.41"/><path d="m19.07 4.93-1.41 1.41"/></svg>';

	$wp_admin_bar->add_node( [
		'id'     => 'psm-theme-toggle',
		'parent' => 'top-secondary',
		'title'  => '<a href="' . esc_url( $url ) . '" class="psm-theme-toggle" title="' . esc_attr( $label ) . '" aria-label="' . esc_attr( $label ) . '">' . $icon_svg . '</a>',
		'href'   => false,
		'meta'   => [
			'class' => 'psm-theme-toggle-node',
		],
	] );
}

add_action( 'admin_enqueue_scripts', 'mpdark_style', 999 );
function mpdark_style() {
	if ( is_customize_preview() ) {
		return;
	}
	$fa_css_path = PCORE_DIR . 'css/faf-icons.css';
	$fa_css_ver  = file_exists( $fa_css_path ) ? (string) filemtime( $fa_css_path ) : '2026.12';
	wp_enqueue_style( 'DCore-fa-icons', PCORE_URL . 'css/faf-icons.css', [], $fa_css_ver );

	$is_light   = 'light' === pcore_get_color_mode();
	$theme_file = $is_light ? 'psm-core-light.css' : 'psm-core-dark.css';
	$theme_path = PCORE_DIR . $theme_file;
	$theme_ver  = file_exists( $theme_path ) ? (string) filemtime( $theme_path ) : '2026.12';
	wp_register_style( 'DCore-dark-styles', PCORE_URL . $theme_file, [ 'wp-admin', 'common', 'DCore-fa-icons' ], $theme_ver );
	wp_enqueue_style( 'DCore-dark-styles' );

	$notices_js_path = PCORE_DIR . 'js/psm-notices.js';
	$notices_js_ver  = file_exists( $notices_js_path ) ? (string) filemtime( $notices_js_path ) : '2026.12';
	wp_enqueue_script( 'DCore-notices', PCORE_URL . 'js/psm-notices.js', [], $notices_js_ver, true );
}

add_action( 'customize_controls_enqueue_scripts', 'mpdark_customizer_style', 999 );
function mpdark_customizer_style() {
	if ( 'light' === pcore_get_color_mode() ) {
		return;
	}
	$cust_css_path = PCORE_DIR . 'psm-core-dark-customizer.css';
	$cust_css_ver  = file_exists( $cust_css_path ) ? (string) filemtime( $cust_css_path ) : '2023.02';
	wp_register_style( 'DCore-dark-customizer', PCORE_URL . 'psm-core-dark-customizer.css', [ 'customize-controls' ], $cust_css_ver );
	wp_enqueue_style( 'DCore-dark-customizer' );
}
add_filter('admin_body_class','add_admin_body_class', 110);
function add_admin_body_class( $classes ) {
	$mode = 'light' === pcore_get_color_mode() ? 'psm-light' : 'psm-dark';
	// Right: Add a leading space and a trailing space.
	$classes .= ' psm-core ' . $mode . ' ';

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

