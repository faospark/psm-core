<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Created by PhpStorm.
 * User: faoro
 * Date: 3/16/2018
 * Time: 6:12 PM
 */
/**
 * Clean up output of <script> tags
 */
if (! is_admin()) {
	add_filter('script_loader_tag', 'Pcore_clean_script_tag');
}
function Pcore_clean_script_tag($input)
{
	if (strpos($input, 'src=') === false) {
		return str_replace("type='text/javascript' ", '', $input);
	}

	$input = str_replace("type='text/javascript' ", '', $input);
	$input = \preg_replace_callback(
		'/document.write\(\s*\'(.+)\'\s*\)/is',
		function ($m) {
			return str_replace($m[1], addcslashes($m[1], '"'), $m[0]);
		},
		$input
	);
	return str_replace("'", '"', $input);
}
/*  DISABLE GUTENBERG STYLE IN HEADER| WordPress 5.9 */
function wps_deregister_styles()
{
	wp_dequeue_style('global-styles');
}
add_action('wp_enqueue_scripts', 'wps_deregister_styles', 100);


/**
 * Clean up output of stylesheet <link> tags
 */
add_filter('style_loader_tag', 'Pcore_clean_style_tag', 9999, 1);
function Pcore_clean_style_tag($input): string
{

	preg_match_all("!<link rel='stylesheet'\s?(id='[^']+')?\s+href='(.*)' type='text/css' media='(.*)' />!", $input, $matches);
	if (empty($matches[2])) {
		return $input;
	}
	// Only display media if it is meaningful
	$media = $matches[3][0] !== '' && $matches[3][0] !== 'all' ? ' media="' . $matches[3][0] . '"' : '';
	return '<link rel="stylesheet" href="' . $matches[2][0] . '"' . $media . '>' . "\n";
}

/**
 * Remove Head Junk
 * @link https://github.com/roots/soil/blob/master/modules/clean-up.php
 */
add_action('init', 'Pcore_head_cleanup');
function Pcore_head_cleanup()
{

	// Originally from http://wpengineer.com/1438/wordpress-header/
	remove_action('wp_head', 'feed_links_extra', 3);
	add_action('wp_head', 'ob_start', 1, 0);
	add_action('wp_head', static function () {

		$pattern = '/.*' . preg_quote(esc_url(get_feed_link('comments_' . get_default_feed())), '/') . '.*[\r\n]+/';
		echo preg_replace($pattern, '', ob_get_clean());
	}, 3, 0);
	remove_action('wp_head', 'wp_resource_hints', 2);
	remove_action('wp_head', 'rsd_link');
	remove_action('wp_head', 'wlwmanifest_link');
	remove_action('wp_head', 'adjacent_posts_rel_link_wp_head');
	remove_action('wp_head', 'wp_generator');
	remove_action('wp_head', 'wp_shortlink_wp_head');
	remove_action('wp_head', 'print_emoji_detection_script', 7);
	remove_action('admin_print_scripts', 'print_emoji_detection_script');
	remove_action('wp_print_styles', 'print_emoji_styles');
	remove_action('admin_print_styles', 'print_emoji_styles');
	remove_action('wp_head', 'wp_oembed_add_discovery_links');
	remove_action('wp_head', 'wp_oembed_add_host_js');
	remove_action('wp_head', 'rest_output_link_wp_head', 10);
	remove_filter('the_content_feed', 'wp_staticize_emoji');
	remove_filter('comment_text_rss', 'wp_staticize_emoji');
	remove_filter('wp_mail', 'wp_staticize_emoji_for_email');
	add_filter('use_default_gallery_style', '__return_false');
	add_filter('emoji_svg_url', '__return_false');
	add_filter('show_recent_comments_widget_style', '__return_false');

	// Finish disabling Emojis (TinyMCE)
	add_filter('tiny_mce_plugins', 'pcore_disable_emojis_tinymce');

	// Finish disabling Embeds
	remove_action('rest_api_init', 'wp_oembed_register_route');
	add_filter('embed_oembed_discover', '__return_false');
	remove_filter('oembed_dataparse', 'wp_filter_oembed_result', 10);
	add_filter('tiny_mce_plugins', 'pcore_disable_embeds_tinymce');
	add_filter('rewrite_rules_array', 'pcore_disable_embeds_rewrites');

	// Strip HTTP fingerprint headers
	remove_action('template_redirect', 'rest_output_link_header', 11);
	add_filter('wp_headers', static function ($headers) {
		unset($headers['X-Pingback']);
		return $headers;
	});
	if (!headers_sent() && function_exists('header_remove')) {
		@header_remove('X-Powered-By');
	}

	// Hide WordPress branding in admin bar & footer
	add_action('admin_bar_menu', static function ($wp_admin_bar) {
		$wp_admin_bar->remove_node('wp-logo');
	}, 999);
	add_filter('admin_footer_text', '__return_empty_string', 999);
	add_filter('update_footer', '__return_empty_string', 999);
}

function pcore_disable_emojis_tinymce($plugins)
{
	return is_array($plugins) ? array_diff($plugins, ['wpemoji']) : [];
}

function pcore_disable_embeds_tinymce($plugins)
{
	return is_array($plugins) ? array_diff($plugins, ['wpembed']) : [];
}

function pcore_disable_embeds_rewrites($rules)
{
	foreach ($rules as $rule => $rewrite) {
		if (false !== strpos($rewrite, 'embed=true')) {
			unset($rules[$rule]);
		}
	}
	return $rules;
}

add_action('wp_footer', function () {
	wp_deregister_script('wp-embed');
});


/**
 * Add and remove body_class() classes
 */
add_filter('body_class', 'tar_body_class');
/**
 * Adds post/page slug to body_class() output if not present.
 * Removes unnecessary classes from body_class() output.
 *
 * @param array $classes Existing classes.
 *
 * @return array Modified classes.
 */
function tar_body_class($classes)
{
	// Add post/page slug if not present
	if (is_single() || (is_page() && ! is_front_page())) {
		if (! in_array(basename(get_permalink()), $classes, true)) {
			$classes[] = basename(get_permalink());
		}
	}
	global $template;

	// Remove unnecessary classes
	$home_id_class = 'page-id-' . get_option('page_on_front');
	$page_id_class = 'page-id-' . get_the_ID();
	//$page_template = 'page-template-page-templates' . $template;
	$remove_classes = [
		'page-template',
		'page-template-page-templates',
		'page-template-default',
		//	$page_template ,
		$page_id_class,
		$home_id_class,
		'page-template-page-templatest-prime-php',
		'page-template-page-templatest-f-width-php',
		'page-template-page-templatest-f-header-php',
		'page-template-t-prime',
		'page-template-t-f-width',
		'page-template-t-f-header'
	];
	$classes = array_diff($classes, $remove_classes);

	return $classes;
}


