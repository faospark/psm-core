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
	$mode = function_exists( 'pcore_get_color_mode' ) ? pcore_get_color_mode() : 'dark';
	echo '<meta name="color-scheme" content="' . esc_attr( $mode ) . '">' . "\n";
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
	$is_light = function_exists( 'pcore_get_color_mode' ) && 'light' === pcore_get_color_mode();
	?>
	<style>
		:root {
			<?php if ( $scheme_color ) : ?>
			--psm-scheme-accent: <?php echo esc_attr( $scheme_color ); ?>;
			<?php endif; ?>
		}
		html {
			color-scheme: <?php echo $is_light ? 'light' : 'dark'; ?>;
			background: <?php echo $is_light ? '#f1f5f9' : '#11161d'; ?>;
		}
		body {
			font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Oxygen-Sans, Ubuntu, Cantarell, "Helvetica Neue", sans-serif;
			font-size: 16px;
			color: <?php echo $is_light ? '#334155' : '#cbd5e1'; ?>;
			background: <?php echo $is_light ? '#f1f5f9' : '#11161d'; ?>;
		}
		a {
			color: <?php echo $is_light ? 'var(--psm-scheme-accent, #2563eb)' : 'white'; ?>;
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

/**
 * Align Query Monitor 4.x open Shadow DOM panel flush with the 200px psm-core sidebar
 * without setting transform on #query-monitor-container (which breaks QM's open/close).
 */
add_action( 'admin_footer', 'pcore_align_query_monitor_shadow_dom', 9999 );
function pcore_align_query_monitor_shadow_dom(): void {
	if ( ! class_exists( 'QueryMonitor' ) ) {
		return;
	}
	?>
	<script>
		(function () {
			function inject(host) {
				if (!host || !host.shadowRoot || host.shadowRoot.getElementById('psm-qm-align')) {
					return !! (host && host.shadowRoot);
				}
				var style = document.createElement('style');
				style.id = 'psm-qm-align';
				style.textContent = '@media screen and (min-width: 782px) { #query-monitor-main:not(.qm-show-right).wp-admin { left: unset; width: calc(100% - 200px) !important; } }';
				host.shadowRoot.appendChild(style);
				return true;
			}

			function run() {
				var host = document.getElementById('query-monitor-container');
				if (inject(host)) return;
				var tries = 0;
				var timer = setInterval(function () {
					host = document.getElementById('query-monitor-container');
					if (inject(host) || ++tries >= 40) {
						clearInterval(timer);
					}
				}, 100);
			}

			if (document.readyState === 'loading') {
				document.addEventListener('DOMContentLoaded', run, { once: true });
			} else {
				run();
			}
		})();
	</script>
	<?php
}
