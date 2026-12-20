<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

//content filter
remove_filter('the_excerpt', 'wpautop');
/**
 * Remove unnecessary self-closing tags
 */
function Pcore_remove_self_closing_tags($input) {
	return str_replace(' />', '>', $input);
}

/**
 * Remove unnecessary self-closing tags from various elements
 */
add_filter('get_avatar', 'Pcore_remove_self_closing_tags'); // <img />
add_filter('comment_id_fields', 'Pcore_remove_self_closing_tags'); // <input />
add_filter('post_thumbnail_html', 'Pcore_remove_self_closing_tags'); // <img />
add_filter('style_loader_tag', 'Pcore_remove_self_closing_tags'); //

add_filter('intermediate_image_sizes', function ($sizes) {
	return array_diff($sizes, ['medium_large']);  // Medium Large (768 x 0)
});

add_action('init', 'Pcore_remove_large_image_sizes');
/**
 * Removes unnecessary large image sizes from the list of available image sizes.
 *
 * By default WordPress generates images at 2x the size of the image size for
 * use on retina displays. These sizes are not needed for many use cases.
 *
 * This function can be removed or modified as needed to fit your specific use
 * case.
 *
 * @since 1.0.0
 */
function Pcore_remove_large_image_sizes() {
	remove_image_size('1536x1536');             // 2 x Medium Large (1536 x 1536)
	remove_image_size('2048x2048');             // 2 x Large (2048 x 2048)
}


//remove unecessary widgets you dont use
add_action('widgets_init', 'Pcore_remove_widgets', 11);
function Pcore_remove_widgets() {

	//  	unregister_widget('WP_Widget_Archives');
	//	    unregister_widget('WP_Widget_Links');
	//		unregister_widget('WP_Widget_Categories');
	//		unregister_widget('WP_Widget_Recent_Posts');
	unregister_widget('WP_Widget_Calendar');
	unregister_widget('WP_Widget_Meta');
	unregister_widget('WP_Widget_Recent_Comments');
	unregister_widget('WP_Widget_RSS');
	unregister_widget('WP_Widget_Tag_Cloud');
	if (class_exists('Jetpack_Options')) {

		unregister_widget('Jetpack_Gallery_Widget');
		unregister_widget('Jetpack_Google_Translate_Widget');
		unregister_widget('Jetpack_Gallery_Widget');
	}
}

if (is_admin()) {
	add_filter('gettext',  'wps_translate_words_array');
	add_filter('ngettext',  'wps_translate_words_array');
}

function wps_translate_words_array($translated) {
	if ($translated === 'By') {
		return '';
	}

	$words = [
		// 'word to translate' = > 'translation'
		'All dates' => 'Dates',
		'All Categories' => 'Categories',
		'All media items' => 'Media Items',
		'All formats' => 'Formats',
		'All SEO Scores' => 'SEO Mark',
		'Screen Options' => 'Options',
		'View details' => 'Details',
		'Add New' => 'Add',
		'Save Changes' => 'Save',
		'Category base' => 'Base Category',
		'Tag base' => "Base Tag",
		"Automatic Updates" => "Auto-Update",
		"Not Activated" => "Off",
		// "Filter" => "ᗊ",


	];

	$translated = str_replace(array_keys($words),  $words,  $translated);
	return $translated;
}

//if ( is_admin()){
//	add_action( 'admin_init', 'add_admin_menu_class' );
//}

function add_admin_menu_class() {
	global $menu;
	foreach ($menu as $key => $value) {
		$menu[$key][4] .= ' ba lozad';
	}
}


//add_action( 'admin_init','wpse_60168_var_dump_and_die' );

function wpse_60168_var_dump_and_die() {
	global $menu;
	echo '<pre>' . print_r($menu, true) . '</pre>';
	wp_die();
}

// add a back to top link on dashboard

add_action('admin_footer', 'Pcore_admin_backtotop');

function Pcore_admin_backtotop() {

	echo '<a id="back-to-top" class="dash-up bw" href="javascript:void(0);" onclick="scrollToTop(300);"><i class="fa fa-arrow-up"></i> </a>';
}
add_action('admin_enqueue_scripts', 'Pcore_admin_scripts', 99);
function Pcore_admin_scripts() {
	wp_enqueue_script('DCore-js', PCORE_URL . 'js/psm-core.min.js', [], '2020.4', true);
	//wp_add_inline_script( 'DCore-js', 'const observer = lozad(); observer.observe();Waves.init(); Waves.attach(\'.bw\'); Waves.attach(\'a.ba\'); ' );
}

//disables attachment pages 
add_action('template_redirect', 'Pcore_disable_attachment_pages');
function Pcore_disable_attachment_pages() {
	if (is_attachment()) {
		global $post;
		if ($post && $post->post_parent) {
			wp_redirect(esc_url(get_permalink($post->post_parent)), 301);
			exit;
		} else {
			wp_redirect(esc_url(home_url('/')), 301);
			exit;
		}
	}
}


//allows better import
//add_filter( 'http_request_host_is_external', '__return_true' );

// Change default WordPress email address
add_filter('wp_mail_from', 'new_mail_from');
add_filter('wp_mail_from_name', 'new_mail_from_name');

function new_mail_from($old) {
	return 'info@psm.org.ph';
}
function new_mail_from_name($old) {
	return 'PSM Domain';
}

// Send WordPress mail through Google SMTP (matches working CodeIgniter config).
// Define PSM_SMTP_USER and PSM_SMTP_PASS in wp-config.php.
// Falls back to local Postfix sendmail if SMTP constants are not configured.
add_action('phpmailer_init', function ($phpmailer) {
	if (!defined('PSM_SMTP_USER') || !defined('PSM_SMTP_PASS')) {
		if (file_exists('/usr/sbin/sendmail.postfix')) {
			$phpmailer->isSendmail();
			$phpmailer->Sendmail = '/usr/sbin/sendmail.postfix';
		}
		return;
	}
	$phpmailer->isSMTP();
	$phpmailer->Host       = 'smtp.gmail.com';
	$phpmailer->Port       = 587;
	$phpmailer->SMTPAuth   = true;
	$phpmailer->SMTPSecure = 'tls';
	$phpmailer->Timeout    = 30;
	$phpmailer->CharSet    = 'UTF-8';
	$phpmailer->Username   = PSM_SMTP_USER;
	$phpmailer->Password   = PSM_SMTP_PASS;
});

add_action('admin_head', function () {
	ob_start('pcore_filter_ui_words');
});
add_action('admin_footer', function () {
	$status = ob_get_status();
	if (isset($status['name']) && $status['name'] === 'pcore_filter_ui_words') {
		ob_end_flush();
	}
}, 9999);

function pcore_filter_ui_words($buffer) {
	// Replace "Add Page" / "Add Post" / etc. with a compact + icon button
	$buffer = str_replace('page-title-action">Add Page', 'page-title-action pcore-button"> + <span class="screen-reader-text">Add Page</span>', $buffer);
	$buffer = str_replace('page-title-action">Add Post', 'page-title-action pcore-button"> + <span class="screen-reader-text">Add Post</span>', $buffer);
	$buffer = str_replace('page-title-action">Add Plugin', 'page-title-action pcore-button"> + <span class="screen-reader-text">Add Plugin</span>', $buffer);
	$buffer = str_replace('page-title-action">Add Theme', 'page-title-action pcore-button"> + <span class="screen-reader-text">Add Theme</span>', $buffer);
	$buffer = str_replace('page-title-action">Add User', 'page-title-action pcore-button"> + <span class="screen-reader-text">Add User</span>', $buffer);
	$buffer = str_replace('page-title-action">Add Link', 'page-title-action pcore-button"> + <span class="screen-reader-text">Add Link</span>', $buffer);

	// Convert circular list-table submit <input> or <button> elements to icon <button>s (any attribute order/spacing)
	$icon_map = [
		'doaction'          => ['dashicons-yes', 'Apply'],
		'doaction2'         => ['dashicons-yes', 'Apply'],
		'post-query-submit' => ['dashicons-filter', 'Filter'],
		'changeit'          => ['dashicons-yes', 'Change'],
		'changeit2'         => ['dashicons-yes', 'Change'],
		'search-submit'     => ['dashicons-search', 'Search'],
	];

	$buffer = preg_replace_callback(
		'/<input\b([^>]*\bid=["\'](doaction|doaction2|post-query-submit|changeit|changeit2|search-submit)["\'][^>]*)\/?>/i',
		function ($m) use ($icon_map) {
			$attrs = $m[1];
			$id    = strtolower($m[2]);
			[$icon, $fallback] = $icon_map[$id];
			$label = $fallback;
			if (preg_match('/\bvalue=["\']([^"\']*)["\']/i', $attrs, $vm) && $vm[1] !== '') {
				$label = $vm[1];
			}
			// Keep type="submit", id, name, class, value, etc. so form handlers still work
			$attrs = preg_replace('/\btype=["\'][^"\']*["\']/i', 'type="submit"', $attrs);
			$safe_label = esc_attr($label);
			return '<button' . $attrs . ' title="' . $safe_label . '" aria-label="' . $safe_label . '"><span class="dashicons ' . $icon . '" aria-hidden="true"></span><span class="screen-reader-text">' . esc_html($label) . '</span></button>';
		},
		$buffer
	);

	$buffer = preg_replace_callback(
		'/<button\b([^>]*\bid=["\'](doaction|doaction2|post-query-submit|changeit|changeit2|search-submit)["\'][^>]*)>(.*?)<\/button>/is',
		function ($m) use ($icon_map) {
			if (strpos($m[3], 'dashicons') !== false) {
				return $m[0];
			}
			$attrs = $m[1];
			$id    = strtolower($m[2]);
			[$icon, $fallback] = $icon_map[$id];
			$text  = trim(wp_strip_all_tags($m[3]));
			$label = $text !== '' ? $text : $fallback;
			$safe_label = esc_attr($label);
			return '<button' . $attrs . ' title="' . $safe_label . '" aria-label="' . $safe_label . '"><span class="dashicons ' . $icon . '" aria-hidden="true"></span><span class="screen-reader-text">' . esc_html($label) . '</span></button>';
		},
		$buffer
	);

	$buffer = str_replace('</a> |</li>', '</a></li>', $buffer);
	return $buffer;
}
