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
if (! function_exists('Pdark_poly_font')) {
	add_action('admin_print_styles', 'Pdark_poly_font', 1, 2);
	function Pdark_poly_font() {
?>
	<script>
			function loadFont(a, b, c, d) { function e() { if (!window.FontFace) return !1; var a = new FontFace("t", 'url("data:application/font-woff2,") format("woff2")', {}), b = a.load(); try { b.then(null, function() {}) } catch (c) {} return "loading" === a.status } var f = navigator.userAgent, g = !window.addEventListener || f.match(/(Android (2|3|4.0|4.1|4.2|4.3))|(Opera (Mini|Mobi))/) && !f.match(/Chrome/); if (!g) { var h = {}; try { h = localStorage || {} } catch (i) {} var j = "x-font-" + a, k = j + "url", l = j + "css", m = h[k], n = h[l], o = document.createElement("style"); if (o.rel = "stylesheet", document.head.appendChild(o), !n || m !== b && m !== c) { var p = c && e() ? c : b, q = new XMLHttpRequest; q.open("GET", p), q.onload = function() { q.status >= 200 && q.status < 400 && (h[k] = p, h[l] = q.responseText, d || (o.textContent = q.responseText)) }, q.send() } else o.textContent = n } } </script>
		<script>
			loadFont('faldnew2', '<?php echo PCORE_URL ?>css/faf-woff.css', '<?php echo PCORE_URL ?>css/faf-woff2.css')
		</script>
	<?php
	}
}
add_action('admin_print_styles', 'Dcore_inline_critical', 1, 1);
add_action('admin_head', 'Dcore_inline_iconoveride', 99, 1);

function Dcore_inline_critical() { ?>
	<style>
		html {
			color-scheme: dark;
			background: #23282d;
		}
		body {
			font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Oxygen-Sans, Ubuntu, Cantarell, "Helvetica Neue", sans-serif;
			font-size: 16px;
			color: wheat;
			background: #23282d;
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
