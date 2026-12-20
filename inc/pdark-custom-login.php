<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action('login_head', 'Dcore_poly_login', 1);
function Dcore_poly_login() {
?><meta name="color-scheme" content="dark">
<style>
		.center-me {
			margin-inline: auto;
		}

		.screen-reader-text {
			width: 1px;
			height: 1px;
			position: relative;
			padding: 0;
			margin: 0;
			overflow: visible;
			clip: rect(0, 0, 0, 0);
			border: 0;
			opacity: 0;
		}
	</style>

<?php
}

// Remove WordPress login logo element entirely

/** add custom style in login**/
add_action('login_enqueue_scripts', 'Dcore_login_stylesheet', 1);
function Dcore_login_stylesheet() {
	$login_css_path = PCORE_DIR . 'css/dcore-login.css';
	$login_css_ver  = file_exists($login_css_path) ? (string) filemtime($login_css_path) : '2026.12';
	wp_register_style('DCore-wp-login', PCORE_URL . 'css/dcore-login.css', [], $login_css_ver);
	wp_enqueue_style('DCore-wp-login');
}


add_filter('login_headertext', 'Dcore_login_headertext', 10, 1);
function Dcore_login_headertext() {
	$login_header_text = esc_html__('Philsocmicro', 'psm');
	return $login_header_text;
}


add_filter('login_title', 'Dcore_login_title', 10, 1);
function Dcore_login_title($login_title) {
	return esc_html__('Tara na mga kaibigan', 'psm') . ' ' . get_bloginfo('title');
}

add_filter('login_headerurl', 'Dcore_login_headerurl', 10, 1);
function Dcore_login_headerurl($url) {
	return get_bloginfo('url');
}

add_action('login_enqueue_scripts', 'Pcore_login_relative', 999);
function Pcore_login_relative() {
	add_filter('style_loader_src', 'wp_make_link_relative');
	add_filter('script_loader_src', 'wp_make_link_relative');
	add_filter('get_site_icon_url', 'wp_make_link_relative');
}

function pdark_filter_login_html($buffer) {
	// Insert custom wrapper right after <body ...>
	$buffer = preg_replace(
		'/(<body[^>]*>)/i',
		'$1<main id="container" class="happiness"><section class="mainphead center-me screen-reader-text">I want to see this</section>',
		$buffer,
		1
	);

	// Username SVG icon
	$svgGoogle = '<svg class="icon" fill="currentColor" xmlns="http://www.w3.org/2000/svg" height="24px" viewBox="0 -960 960 960" width="24px"><path d="M367-527q-47-47-47-113t47-113q47-47 113-47t113 47q47 47 47 113t-47 113q-47 47-113 47t-113-47ZM160-160v-112q0-34 17.5-62.5T224-378q62-31 126-46.5T480-440q66 0 130 15.5T736-378q29 15 46.5 43.5T800-272v112H160Zm80-80h480v-32q0-11-5.5-20T700-306q-54-27-109-40.5T480-360q-56 0-111 13.5T260-306q-9 5-14.5 14t-5.5 20v32Zm296.5-343.5Q560-607 560-640t-23.5-56.5Q513-720 480-720t-56.5 23.5Q400-673 400-640t23.5 56.5Q447-560 480-560t56.5-23.5ZM480-640Zm0 400Z"/></svg>';
	$buffer = preg_replace(
		'/(<input[^>]*name="log"[^>]*id="user_login"[^>]*>)/is',
		'<i class="icon icon-user">' . $svgGoogle . '</i>$1',
		$buffer,
		1
	);

	// Password SVG icon
	$svgPassword = '<svg class="icon" fill="currentColor" xmlns="http://www.w3.org/2000/svg" height="24px" viewBox="0 -960 960 960" width="24px"><path d="M443.5-736.5Q467-760 500-760t56.5 23.5Q580-713 580-680t-23.5 56.5Q533-600 500-600t-56.5-23.5Q420-647 420-680t23.5-56.5ZM500 0 320-180l60-80-60-80 60-85v-47q-54-32-87-86.5T260-680q0-100 70-170t170-70q100 0 170 70t70 170q0 67-33 121.5T620-472v352L500 0ZM340-680q0 56 34 98.5t86 56.5v125l-41 58 61 82-55 71 75 75 40-40v-371q52-14 86-56.5t34-98.5q0-66-47-113t-113-47q-66 0-113 47t-47 113Z"/></svg>';
	$buffer = preg_replace(
		'/(<input[^>]*name="pwd"[^>]*id="user_pass"[^>]*>)/is',
		'<i class="icon icon-key">' . $svgPassword . '</i>$1',
		$buffer,
		1
	);

	// Branded login wrapper
	$buffer = preg_replace('/<div\s+id=["\']login["\']>/i', '<div id="login" class="Dcore">', $buffer, 1);

	// Remove default headings and hidden redirect_to
	$buffer = preg_replace('/<h1\s+class=["\']screen-reader-text["\']>\s*Log\s*In\s*<\/h1>/i', '', $buffer, 1);
	$buffer = preg_replace('/<input type="hidden" name="redirect_to".*?>/', '', $buffer, 1);
	$buffer = preg_replace('/<h1[^>]*class="wp-login-logo"[^>]*>.*?<\/h1>/is', '', $buffer);

	return $buffer;
}

add_action('login_init', function () {
	ob_start('pdark_filter_login_html');
});

add_action('login_footer', function () {
	echo '<div class="center-me screen-reader-text"> Maraming salamat </div></main>';
});

add_action('login_footer', function () {
	$status = ob_get_status();
	if (isset($status['name']) && $status['name'] === 'pdark_filter_login_html') {
		ob_end_flush();
	}
}, 9999);
