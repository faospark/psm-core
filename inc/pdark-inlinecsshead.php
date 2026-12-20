<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Inline CSS for the admin area
 * Created by PhpStorm.
 * User: faoro
 * Date: 5/3/2018
 * Time: 7:10 PM
 */
add_action('admin_head', 'Dcore_color_scheme_meta', 0);
add_action('admin_print_styles', 'Dcore_inline_critical', 1, 1);
add_action('admin_head', 'Dcore_inline_iconoveride', 99, 1);

function Dcore_color_scheme_meta() {
	echo '<meta name="color-scheme" content="dark">' . "\n";
}

function Dcore_inline_critical() {
	global $_wp_admin_css_colors;
	$scheme       = get_user_option( 'admin_color' );
	$scheme_color = '';
	if ( $scheme && isset( $_wp_admin_css_colors[ $scheme ]->colors ) && is_array( $_wp_admin_css_colors[ $scheme ]->colors ) ) {
		$colors       = array_values( $_wp_admin_css_colors[ $scheme ]->colors );
		// Pick the scheme's primary accent swatch (index 2, falling back to index 1)
		$candidate    = $colors[2] ?? $colors[1] ?? '';
		if ( is_string( $candidate ) && preg_match( '/^#[0-9a-fA-F]{3,8}$/', $candidate ) ) {
			$scheme_color = $candidate;
		}
	}
	?>
	<style>
		:root {
			<?php if ( $scheme_color ) : ?>
			--psm-scheme-accent: <?php echo esc_attr( $scheme_color ); ?>;
			<?php endif; ?>
		}
		html {
			color-scheme: dark;
			background: #11161d;
		}
		body {
			font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Oxygen-Sans, Ubuntu, Cantarell, "Helvetica Neue", sans-serif;
			font-size: 16px;
			color: #cbd5e1;
			background: #11161d;
		}
		a {
			color: white;
			text-decoration: none
		}
		@media screen and (max-width: 782px) {
			#wpcontent,
			#wpfooter {
				margin-left: 0 !important;
			}
		}
	</style>
<?php
}

function Dcore_inline_iconoveride() {
	echo '
<style id="psm-dark-icon-override">
#toplevel_page_w3tc_dashboard .wp-menu-image { background: none !important; }
/* #toplevel_page_wpseo_dashboard .svg { background-image: none !important; } */
#toplevel_page_superpwa img { display: none; }
/* #wp-admin-bar-wpseo-menu .yoast-logo { display: none !important; } */
#toplevel_page_sucuriscan img { display: none !important; }
</style>';
}
