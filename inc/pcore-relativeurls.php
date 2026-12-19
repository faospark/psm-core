<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Created by PhpStorm.
 * User: faoro
 * Date: 3/16/2018
 * Time: 9:57 PM
 */
/**
 * Make a URL relative
 */
function root_relative_url($input) {
	if (is_feed() || !is_string($input) || $input === '') {
		return $input;
	}

	$url = parse_url($input);
	if (! isset($url['host'], $url['path'])) {
		return $input;
	}
	$site_url = parse_url(network_home_url());  // falls back to home_url

	if (!isset($url['scheme'])) {
		$url['scheme'] = $site_url['scheme'];
	}
	$hosts_match = $site_url['host'] === $url['host'];
	$schemes_match = $site_url['scheme'] === $url['scheme'];
	$ports_exist = isset($site_url['port'], $url['port']);
	$ports_match = ($ports_exist) ? $site_url['port'] === $url['port'] : true;

	if ($hosts_match && $schemes_match && $ports_match) {
		return wp_make_link_relative($input);
	}
	return $input;
}

/**
 * Compare URL against relative URL
 */
function url_compare($url, $rel) {
	$url = trailingslashit($url);
	$rel = trailingslashit($rel);

	return ((strcasecmp($url, $rel) === 0) || root_relative_url($url) === $rel);
}


/**
 * Hooks a single callback to multiple tags
 */
function add_filters($tags, $function, $priority = 10, $accepted_args = 1) {
	foreach ((array) $tags as $tag) {
		add_filter($tag, $function, $priority, $accepted_args);
	}
}


/**
 * Display error alerts in admin panel
 */
function alerts($errors, $capability = 'activate_plugins') {
	if (! did_action('init')) {
		return add_action('init', function () use ($errors, $capability) {
			alerts($errors, $capability);
		});
	}
	$alert = function ($message) {
		echo '<div class="error"><p>' . $message . '</p></div>';
	};
	if (call_user_func_array('current_user_can', (array) $capability)) {
		add_action('admin_notices', function () use ($alert, $errors) {
			array_map($alert, (array) $errors);
		});
	}
}
add_action('template_redirect', 'Pcore_theme_relativeurls', 9999);
function Pcore_theme_relativeurls() {
	//	if ( is_feed() || get_query_var( 'sitemap' ) || isset( $_GET['sitemap'] ) || isset ( $_POST['cws_links_to'] ) || in_array( $GLOBALS['pagenow'], [ 'wp-login.php', 'wp-register.php' ] ) ) {
	//		return;
	//	}
	if (isset($_GET['sitemap']) || isset($_POST['cws_links_to']) || in_array($GLOBALS['pagenow'], ['wp-login.php', 'wp-register.php']) || (is_admin() && !wp_doing_ajax())) {
		return;
	}

	$filters = [
		'the_permalink',
		'post_link',            // Normal post link
		'post_type_link',       // Custom post type link
		'page_link',            // Page linkenty
		'attachment_link',      // Attachment link
		'get_shortlink',        // Shortlink
		'get_site_icon_url',    // Site icon link
		'wp_get_attachment_url',
		'wp_list_pages',
		'wp_list_categories',
		'post_type_archive_link',    // Post type archive link
		'get_pagenum_link',          // Paginated link
		'get_comments_pagenum_link', // Paginated comment link
		'term_link',   // Term link, including category, tag
		'search_link', // Search link
		'the_author_posts_link',
		'day_link',   // Date archive link
		'month_link',
		'year_link',
		'script_loader_src',
		'style_loader_src',
		'template_directory_uri',
		'theme_file_uri'
	];
	foreach ($filters as $filter) {
		add_filter($filter, 'root_relative_url');
	}
}

// make admin use relative urls for simple sources
add_action('admin_init', 'Pcore_admin_relative', 1);
function Pcore_admin_relative() {
	add_filter('style_loader_src', 'wp_make_link_relative');
	add_filter('script_loader_src', 'wp_make_link_relative');
	add_filter('get_site_icon_url', 'wp_make_link_relative');
}