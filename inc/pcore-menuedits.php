<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Created by PhpStorm.
 * User: faoron
 * Date: 3/16/2018
 * Time: 4:24 PM
 */

/**
 * Remove items from the WordPress admin bar.
 *
 * On the front end, this removes the search field, the site name/view site
 * menu, and the edit menu. It also removes the "Howdy, user" menu and its
 * submenus.
 *
 * On the back end, this removes the WordPress logo and its related submenu
 * items.
 *
 * @since 1.0.0
 */
add_action('wp_before_admin_bar_render', 'Pcore_snip_adminbar');
function Pcore_snip_adminbar() {

	global $wp_admin_bar;
	// To remove WordPress logo and related submenu items
	$wp_admin_bar->remove_menu('about');
	$wp_admin_bar->remove_menu('wporg');
	$wp_admin_bar->remove_menu('documentation');
	$wp_admin_bar->remove_menu('support-forums');
	$wp_admin_bar->remove_menu('feedback');
	$wp_admin_bar->remove_node('wp-logo');

	if (! is_admin()) {
		$wp_admin_bar->remove_menu('search');
	}
	// To remove Site name/View Site submenu and Edit menu from front end
	//$wp_admin_bar->remove_menu('site-name');
	//$wp_admin_bar->remove_menu('view-site');
	//$wp_admin_bar->remove_menu('edit');
	// To remove Update Icon/Menu
	// $wp_admin_bar->remove_menu('updates');
	// To remove Comments Icon/Menu
	$wp_admin_bar->remove_menu('comments');
	// To remove 'New' Menu
	//  $wp_admin_bar->remove_menu('new-content');
	// To remove 'Howdy, user' subMenus
	//$wp_admin_bar->remove_menu('user-actions');
	//$wp_admin_bar->remove_menu('user-info');
	//$wp_admin_bar->remove_menu('edit-profile');
	//$wp_admin_bar->remove_menu('logout');
}


/**
 * Removes the 32 pixel bump that WordPress adds to the top of the page when the admin bar is disabled.
 * This is useful for keeping the site layout consistent when the admin bar is not being used.
 *
 * @since 2020.8
 */
function Pcore_remove_admin_login_header() {
	remove_action('wp_head', '_admin_bar_bump_cb');
}
add_action('get_header', 'Pcore_remove_admin_login_header');


/**
 * Replaces the 'Howdy' text in the WordPress admin bar with just the first letter of the display name
 * and removes the gravatar image entirely.
 *
 * @since 2020.8
 *
 * @param WP_Admin_Bar $wp_admin_bar The WordPress admin bar object.
 */

function Pcore_replace_howdy($wp_admin_bar) {
	$my_account = $wp_admin_bar->get_node('my-account');
	if ($my_account) {
		$current_user = wp_get_current_user();
		$display_name = !empty($current_user->display_name) ? $current_user->display_name : $current_user->user_login;

		$wp_admin_bar->add_node(array(
			'id'    => 'my-account',
			'title' => '<span class="ab-icon dashicons dashicons-admin-users" aria-hidden="true"></span><span class="screen-reader-text">' . esc_html($display_name) . '</span>',
		));
	}

	// WP 7.2+ moved "Howdy, <name>" into the user-info dropdown node
	$user_info = $wp_admin_bar->get_node('user-info');
	if ($user_info && !empty($user_info->title)) {
		$wp_admin_bar->add_node(array(
			'id'    => 'user-info',
			'title' => preg_replace('/Howdy,\s*/i', '', $user_info->title),
		));
	}
}
add_filter('admin_bar_menu', 'Pcore_replace_howdy', 9992);



/**
 * Replaces the 'site-name' node in the WordPress admin bar with a custom node
 * pointing to the site's front page.
 *
 * This function is hooked into 'admin_bar_menu' to customize the admin bar by
 * removing the site name node and replacing it with a custom node.
 *
 * @since 1.0.0
 */
function Pcore_admin_bar_menu() {
	global $wp_admin_bar;
	$wp_admin_bar->add_menu(array(
		'id'    => 'replace-sitename',
		'title' => '<span class="ab-icon dashicons dashicons-admin-site-alt2"></span>' . '<span class="ab-label">' . __('', 'philsoc') . '</span>',
		'href'  => site_url(),
	));
}
if (is_admin()) {
	//add_action('admin_bar_menu', 'Pcore_admin_bar_menu');
	//add_action('wp_before_admin_bar_render', 'Pcore_adminbar_front');
}
/**
 * Removes the 'site-name' node from the WordPress admin bar.
 *
 * This function is hooked into 'wp_before_admin_bar_render' to customize
 * the admin bar by removing the site name node.
 *
 * @since 1.0.0
 */
function Pcore_adminbar_front() {
	global $wp_admin_bar;
	$wp_admin_bar->remove_node('site-name');
}

// Function to add a custom node to the admin bar
function add_custom_admin_bar_node($wp_admin_bar) {
	if (defined('WP_ENVIRONMENT_TYPE') && WP_ENVIRONMENT_TYPE === 'development') {
		$wp_admin_bar->add_node([
			'id'    => 'privacy_link',
			'title' => '<span class="ab-icon dashicons dashicons-privacy"></span><span class="ab-label screen-reader-text"> Local Deve</span>',
			'href'  => site_url(),
			'meta'  => [
				'class' => 'first-node'
			],
		]);
	}
}
//add_action('admin_bar_menu', 'add_custom_admin_bar_node', 1);



// Add 'bw' class to admin menu items (sidebar)
add_action('admin_menu', 'Pcore_add_bw_class_to_menus', 999);
function Pcore_add_bw_class_to_menus() {
	global $menu, $submenu;
	if (is_array($menu)) {
		foreach ($menu as &$m) {
			if (isset($m[4]) && is_string($m[4]) && strpos($m[4], 'bw') === false) {
				$m[4] = trim($m[4] . ' bw');
			}
		}
	}
	if (is_array($submenu)) {
		foreach ($submenu as &$group) {
			foreach ($group as &$item) {
				if (isset($item[4]) && is_string($item[4]) && strpos($item[4], 'bw') === false) {
					$item[4] = trim($item[4] . ' bw');
				}
			}
		}
	}
}

// Add 'bw' class to admin body for easy CSS targeting
add_filter('admin_body_class', 'Pcore_admin_body_bw_class');
function Pcore_admin_body_bw_class($classes) {
	return trim($classes . ' bw');
}
