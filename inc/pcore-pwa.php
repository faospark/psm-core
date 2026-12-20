<?php
/**
 * PSM Core - Lightweight Progressive Web App (PWA)
 *
 * Replaces bloated third-party PWA plugins with a minimal Web App Manifest,
 * Service Worker, and Settings -> PSM PWA admin page.
 * Strictly skips wp-admin, wp-login, REST, AJAX, and preview requests.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const PCORE_PWA_OPTION = 'psm_pwa_settings';

/**
 * Default PWA settings.
 */
function pcore_pwa_defaults(): array {
	return array(
		'enabled'          => 1,
		'name'             => 'PSM',
		'short_name'       => 'PSM',
		'description'      => 'Philippine Society for Microbiology, Inc.',
		'icon_192'         => '',
		'icon_512'         => '',
		'theme_color'      => '#0f766e',
		'background_color' => '#ffffff',
		'cache_version'    => '1',
	);
}

/**
 * Get merged PWA settings.
 */
function pcore_pwa_get_settings(): array {
	$saved = get_option( PCORE_PWA_OPTION, array() );
	if ( ! is_array( $saved ) ) {
		$saved = array();
	}
	return wp_parse_args( $saved, pcore_pwa_defaults() );
}

/**
 * Sanitize PWA settings on save.
 */
function pcore_pwa_sanitize_settings( $input ): array {
	$defaults = pcore_pwa_defaults();
	if ( ! is_array( $input ) ) {
		return $defaults;
	}

	$theme_color = sanitize_hex_color( $input['theme_color'] ?? '' );
	$bg_color    = sanitize_hex_color( $input['background_color'] ?? '' );

	return array(
		'enabled'          => ! empty( $input['enabled'] ) ? 1 : 0,
		'name'             => sanitize_text_field( $input['name'] ?? $defaults['name'] ),
		'short_name'       => sanitize_text_field( substr( (string) ( $input['short_name'] ?? $defaults['short_name'] ), 0, 20 ) ),
		'description'      => sanitize_text_field( $input['description'] ?? $defaults['description'] ),
		'icon_192'         => esc_url_raw( $input['icon_192'] ?? '' ),
		'icon_512'         => esc_url_raw( $input['icon_512'] ?? '' ),
		'theme_color'      => $theme_color ?: $defaults['theme_color'],
		'background_color' => $bg_color ?: $defaults['background_color'],
		'cache_version'    => sanitize_key( (string) ( $input['cache_version'] ?? $defaults['cache_version'] ) ) ?: '1',
	);
}

/**
 * Return true only on public front-end HTML page requests.
 */
function pcore_pwa_is_frontend(): bool {
	if ( is_admin() || is_customize_preview() || is_feed() ) {
		return false;
	}
	if ( wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return false;
	}
	$pagenow = $GLOBALS['pagenow'] ?? '';
	if ( in_array( $pagenow, array( 'wp-login.php', 'wp-register.php' ), true ) ) {
		return false;
	}
	return true;
}

/**
 * Return the site-relative path for a PWA endpoint.
 */
function pcore_pwa_endpoint_url( string $filename ): string {
	return home_url( '/' . ltrim( $filename, '/' ) );
}

/**
 * Serve /psm-manifest.json and /psm-sw.js directly without rewrite flushes.
 */
add_action( 'init', function (): void {
	if ( is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
		return;
	}

	$request_uri = $_SERVER['REQUEST_URI'] ?? '';
	$path        = wp_parse_url( $request_uri, PHP_URL_PATH );
	if ( ! is_string( $path ) || $path === '' ) {
		return;
	}

	$base_path = untrailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );
	$relative  = substr( $path, strlen( $base_path ) );

	if ( $relative !== '/psm-manifest.json' && $relative !== '/psm-sw.js' ) {
		return;
	}

	$settings = pcore_pwa_get_settings();
	if ( empty( $settings['enabled'] ) ) {
		status_header( 404 );
		exit;
	}

	if ( $relative === '/psm-manifest.json' ) {
		pcore_pwa_render_manifest( $settings );
		exit;
	}

	if ( $relative === '/psm-sw.js' ) {
		pcore_pwa_render_service_worker( $settings );
		exit;
	}
}, 1 );

/**
 * Output Web App Manifest JSON.
 */
function pcore_pwa_render_manifest( array $settings ): void {
	$icons = array();

	if ( ! empty( $settings['icon_192'] ) ) {
		$icons[] = array(
			'src'   => $settings['icon_192'],
			'sizes' => '192x192',
			'type'  => 'image/png',
		);
	}

	if ( ! empty( $settings['icon_512'] ) ) {
		$icons[] = array(
			'src'   => $settings['icon_512'],
			'sizes' => '512x512',
			'type'  => 'image/png',
		);
	}

	$home_path = wp_parse_url( home_url( '/' ), PHP_URL_PATH ) ?: '/';

	$manifest = array(
		'name'             => $settings['name'],
		'short_name'       => $settings['short_name'],
		'description'      => $settings['description'],
		'start_url'        => $home_path,
		'scope'            => $home_path,
		'display'          => 'standalone',
		'theme_color'      => $settings['theme_color'],
		'background_color' => $settings['background_color'],
		'icons'            => $icons,
	);

	nocache_headers();
	header( 'Content-Type: application/manifest+json; charset=utf-8' );
	echo wp_json_encode( $manifest, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT );
}

/**
 * Output minimal Service Worker JS.
 * Strictly bypasses wp-admin, wp-login, REST API, AJAX, cron, and previews.
 */
function pcore_pwa_render_service_worker( array $settings ): void {
	$cache_name = 'psm-pwa-v' . $settings['cache_version'];
	$site_name  = wp_json_encode( $settings['name'] );

	header( 'Content-Type: application/javascript; charset=utf-8' );
	header( 'Service-Worker-Allowed: ' . ( wp_parse_url( home_url( '/' ), PHP_URL_PATH ) ?: '/' ) );
	header( 'Cache-Control: no-cache, no-store, must-revalidate' );

	echo <<<JS
const CACHE_NAME = '{$cache_name}';
const EXCLUDED_PATHS = [
	'/wp-admin',
	'/wp-login.php',
	'/wp-register.php',
	'/wp-json',
	'/wp-cron.php',
	'/xmlrpc.php',
	'/x-container/',
	'/x-mods/'
];

self.addEventListener('install', () => {
	self.skipWaiting();
});

self.addEventListener('activate', (event) => {
	event.waitUntil(
		caches.keys().then((keys) =>
			Promise.all(
				keys
					.filter((key) => key.startsWith('psm-pwa-') && key !== CACHE_NAME)
					.map((key) => caches.delete(key))
			)
		).then(() => self.clients.claim())
	);
});

self.addEventListener('fetch', (event) => {
	const req = event.request;
	if (req.method !== 'GET') return;

	const url = new URL(req.url);
	if (url.origin !== self.location.origin) return;

	if (
		EXCLUDED_PATHS.some((p) => url.pathname.includes(p)) ||
		url.searchParams.has('preview') ||
		url.searchParams.has('s')
	) {
		return;
	}

	if (req.mode === 'navigate') {
		event.respondWith(
			fetch(req)
				.then((res) => {
					if (res && res.ok) {
						const clone = res.clone();
						caches.open(CACHE_NAME).then((cache) => cache.put(req, clone));
					}
					return res;
				})
				.catch(() =>
					caches.match(req).then((cached) =>
						cached ||
						new Response(
							'<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' + {$site_name} + ' - Offline</title><body style="font-family:system-ui,sans-serif;padding:2rem;text-align:center"><h1>You are offline</h1><p>Please check your internet connection and try again.</p></body>',
							{ headers: { 'Content-Type': 'text/html; charset=utf-8' } }
						)
					)
				)
		);
	}
});
JS;
}

/**
 * Output manifest link, theme-color, and Apple touch icon on front-end only.
 */
add_action( 'wp_head', function (): void {
	if ( ! pcore_pwa_is_frontend() ) {
		return;
	}

	$settings = pcore_pwa_get_settings();
	if ( empty( $settings['enabled'] ) ) {
		return;
	}

	echo '<link rel="manifest" href="' . esc_url( pcore_pwa_endpoint_url( 'psm-manifest.json' ) ) . '">' . "\n";
	echo '<meta name="theme-color" content="' . esc_attr( $settings['theme_color'] ) . '">' . "\n";

	if ( ! empty( $settings['icon_192'] ) ) {
		echo '<link rel="apple-touch-icon" href="' . esc_url( $settings['icon_192'] ) . '">' . "\n";
	}
}, 5 );

/**
 * Register Service Worker in footer on front-end only.
 */
add_action( 'wp_footer', function (): void {
	if ( ! pcore_pwa_is_frontend() ) {
		return;
	}

	$settings = pcore_pwa_get_settings();
	if ( empty( $settings['enabled'] ) ) {
		return;
	}

	$sw_url = esc_url( pcore_pwa_endpoint_url( 'psm-sw.js' ) );
	$scope  = esc_js( wp_parse_url( home_url( '/' ), PHP_URL_PATH ) ?: '/' );
	?>
	<script>
	if ('serviceWorker' in navigator) {
		window.addEventListener('load', function () {
			navigator.serviceWorker.register('<?php echo $sw_url; ?>', { scope: '<?php echo $scope; ?>' }).catch(function () {});
		});
	}
	</script>
	<?php
}, 99 );

/**
 * Admin settings page registration.
 */
add_action( 'admin_menu', function (): void {
	add_submenu_page(
		'pcore-dashboard',
		'PSM PWA Settings',
		'PWA',
		'manage_options',
		'psm-pwa',
		'pcore_pwa_render_admin_page'
	);
}, 20 );

add_action( 'admin_init', function (): void {
	register_setting(
		'psm_pwa_group',
		PCORE_PWA_OPTION,
		array(
			'type'              => 'array',
			'sanitize_callback' => 'pcore_pwa_sanitize_settings',
			'default'           => pcore_pwa_defaults(),
		)
	);
} );

add_action( 'admin_enqueue_scripts', function ( string $hook ): void {
	if ( ! str_ends_with( $hook, '_page_psm-pwa' ) ) {
		return;
	}
	wp_enqueue_media();
	wp_enqueue_script( 'jquery' );
} );

/**
 * Render Settings -> PSM PWA admin page.
 */
function pcore_pwa_render_admin_page(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$s = pcore_pwa_get_settings();
	?>
	<div class="wrap">
		<h1 style="margin:0 0 14px;"><?php esc_html_e( 'PSM Progressive Web App', 'psm-core' ); ?></h1>
		<div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin-bottom:18px;">
					<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=pcore-dashboard' ) ); ?>">
						&larr; <?php esc_html_e( 'Back to Quick Actions', 'psm-core' ); ?>
					</a>
					<a class="button" href="<?php echo esc_url( pcore_pwa_endpoint_url( 'psm-manifest.json' ) ); ?>" target="_blank" rel="noopener">
						<?php esc_html_e( 'View Manifest', 'psm-core' ); ?>
					</a>
					<a class="button" href="<?php echo esc_url( pcore_pwa_endpoint_url( 'psm-sw.js' ) ); ?>" target="_blank" rel="noopener">
						<?php esc_html_e( 'View Service Worker', 'psm-core' ); ?>
					</a>
				</div>
				<p style="margin-top:0;">Lightweight, zero-bloat PWA built into <code>psm-core</code>. Admin pages, login, REST API, AJAX, and custom <code>/x-container/</code> &amp; <code>/x-mods/</code> paths are always excluded from the Service Worker.</p>

				<form method="post" action="options.php">
					<?php settings_fields( 'psm_pwa_group' ); ?>
					<table class="widefat Pcore-table" role="presentation" style="margin-bottom:18px;">
						<tbody>
							<tr>
								<td style="width:220px;"><label>Enable PWA</label></td>
								<td>
									<label>
										<input type="checkbox" name="<?php echo esc_attr( PCORE_PWA_OPTION ); ?>[enabled]" value="1" <?php checked( 1, $s['enabled'] ); ?>>
										Serve manifest, meta tags, and Service Worker on the front end
									</label>
								</td>
							</tr>
							<tr>
								<td><label for="psm-pwa-name">Application Name</label></td>
								<td><input id="psm-pwa-name" type="text" class="regular-text" name="<?php echo esc_attr( PCORE_PWA_OPTION ); ?>[name]" value="<?php echo esc_attr( $s['name'] ); ?>"></td>
							</tr>
							<tr>
								<td><label for="psm-pwa-short-name">Short Name</label></td>
								<td>
									<input id="psm-pwa-short-name" type="text" maxlength="20" class="regular-text" name="<?php echo esc_attr( PCORE_PWA_OPTION ); ?>[short_name]" value="<?php echo esc_attr( $s['short_name'] ); ?>">
									<p class="description">20 characters or less.</p>
								</td>
							</tr>
							<tr>
								<td><label for="psm-pwa-desc">Description</label></td>
								<td><input id="psm-pwa-desc" type="text" class="large-text" name="<?php echo esc_attr( PCORE_PWA_OPTION ); ?>[description]" value="<?php echo esc_attr( $s['description'] ); ?>"></td>
							</tr>
							<tr>
								<td><label for="psm-pwa-icon-192">App Icon (192×192 PNG)</label></td>
								<td>
									<input id="psm-pwa-icon-192" type="url" class="regular-text" name="<?php echo esc_attr( PCORE_PWA_OPTION ); ?>[icon_192]" value="<?php echo esc_attr( $s['icon_192'] ); ?>">
									<button type="button" class="button psm-pwa-upload" data-target="#psm-pwa-icon-192">Choose Icon</button>
								</td>
							</tr>
							<tr>
								<td><label for="psm-pwa-icon-512">Splash Icon (512×512 PNG)</label></td>
								<td>
									<input id="psm-pwa-icon-512" type="url" class="regular-text" name="<?php echo esc_attr( PCORE_PWA_OPTION ); ?>[icon_512]" value="<?php echo esc_attr( $s['icon_512'] ); ?>">
									<button type="button" class="button psm-pwa-upload" data-target="#psm-pwa-icon-512">Choose Icon</button>
								</td>
							</tr>
							<tr>
								<td><label for="psm-pwa-theme-color">Theme Color</label></td>
								<td><input id="psm-pwa-theme-color" type="color" name="<?php echo esc_attr( PCORE_PWA_OPTION ); ?>[theme_color]" value="<?php echo esc_attr( $s['theme_color'] ); ?>"></td>
							</tr>
							<tr>
								<td><label for="psm-pwa-bg-color">Background Color</label></td>
								<td><input id="psm-pwa-bg-color" type="color" name="<?php echo esc_attr( PCORE_PWA_OPTION ); ?>[background_color]" value="<?php echo esc_attr( $s['background_color'] ); ?>"></td>
							</tr>
							<tr>
								<td><label for="psm-pwa-cache-version">Cache Version</label></td>
								<td>
									<input id="psm-pwa-cache-version" type="text" class="small-text" name="<?php echo esc_attr( PCORE_PWA_OPTION ); ?>[cache_version]" value="<?php echo esc_attr( $s['cache_version'] ); ?>">
									<p class="description">Bump this value to clear old cached pages in users' browsers.</p>
								</td>
							</tr>
						</tbody>
					</table>
					<?php submit_button(); ?>
				</form>
	</div>

	<script>
	jQuery(function ($) {
		$('.psm-pwa-upload').on('click', function (e) {
			e.preventDefault();
			var target = $(this).data('target');
			var frame = wp.media({
				title: 'Select PNG Icon',
				library: { type: 'image/png' },
				button: { text: 'Use Icon' },
				multiple: false
			});
			frame.on('select', function () {
				var attachment = frame.state().get('selection').first().toJSON();
				$(target).val(attachment.url);
			});
			frame.open();
		});
	});
	</script>
	<?php
}
