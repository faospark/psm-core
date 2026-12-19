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
	wp_enqueue_script( 'DCore-waves', PCORE_URL . 'js/waves.min.js', null, 'v1.9.0' );
	wp_enqueue_script( 'DCore-o', PCORE_URL . 'js/mp-dark.min.js', null, 'v1.9.0' );
	$dark_css_path = PCORE_DIR . 'mp-dark.css';
	$dark_css_ver  = file_exists( $dark_css_path ) ? (string) filemtime( $dark_css_path ) : '2023.02';
	$cust_css_path = PCORE_DIR . 'mp-dark-customizer.css';
	$cust_css_ver  = file_exists( $cust_css_path ) ? (string) filemtime( $cust_css_path ) : '2023.02';
	wp_register_style( 'DCore-dark-customizer', PCORE_URL . 'mp-dark-customizer.css', [ 'wp-admin' ], $cust_css_ver );
	wp_register_style( 'DCore-dark-styles', PCORE_URL . 'mp-dark.css', [ 'wp-admin', 'common' ], $dark_css_ver );


	if ( ! is_customize_preview() ) {
		wp_enqueue_style( 'DCore-dark-styles' );
	}
	if ( is_customize_preview() ) {
		wp_enqueue_style( 'DCore-dark-customizer' );
	}

	$current_screen = get_current_screen();
	if ( $current_screen && $current_screen->id === 'toplevel_page_pcore-dashboard' ) {
		wp_enqueue_script( 'thickbox' );
	}
	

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
	wp_register_style( 'psm-dashboard', PCORE_URL . 'css/psm-dash.css' );
	$current_screen = get_current_screen();
	if ( ! $current_screen ) {
		return;
	}
	if ( $current_screen->id === 'toplevel_page_pcore-dashboard' ) {
		wp_enqueue_script( 'thickbox' );
	}
	if ( $current_screen->id === 'toplevel_page_pcore-dashboard'||
	     $current_screen->id === 'toplevel_page_pcore-dashboard-network' ) {
		wp_enqueue_style('psm-dashboard');
		wp_enqueue_script( 'psm-dashjs', PCORE_URL . 'js/psm-dash.min.js', [ 'jquery' ], '2020.4', true );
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
var modal = document.getElementById('myModal');
var btn = document.getElementById('myBtn');
var span = document.getElementsByClassName('close')[0];
if (modal && btn && span) {
	btn.onclick = function() { modal.style.display = 'block'; };
	span.onclick = function() { modal.style.display = 'none'; };
	window.onclick = function(event) {
		if (event.target === modal) { modal.style.display = 'none'; }
	};
}
</script> ";

}
if ( ! function_exists('Pdark_poly_font') ) {
	add_action( 'admin_print_styles', 'Plocal_poly_font', 1, 2 );
	function Plocal_poly_font(){
		?>
		<script src="/fa/js/all.min.js"></script>
		<?php
	}
}

