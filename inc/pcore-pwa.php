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
	<style>
		.psm-pwa { max-width: 1120px; margin: 16px 0 32px; color: var(--psm-text, #c9d1d9); }
		.psm-pwa-head { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: 12px; margin-bottom: 16px; }
		.psm-pwa-head h1 { margin: 0 0 6px; padding: 0; color: var(--psm-text-strong, #f0f4f8); font-size: 22px; font-weight: 600; line-height: 1.3; }
		.psm-pwa-subhead { margin: 0; max-width: 72ch; font-size: 13px; color: var(--psm-text-muted, #9eb0bc); }
		.psm-pwa-actions { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
		.psm-pwa-card {
			overflow: hidden; margin-bottom: 16px;
			background: var(--psm-bg-surface, #171d26);
			border: 1px solid var(--psm-border, #242e3b);
			border-radius: 8px;
		}
		.psm-pwa-table { width: 100%; border-collapse: collapse; }
		.psm-pwa-table th, .psm-pwa-table td { padding: 14px 16px; text-align: left; border-bottom: 1px solid var(--psm-border, #242e3b); font-size: 13px; vertical-align: middle; }
		.psm-pwa-table tbody tr:last-child th, .psm-pwa-table tbody tr:last-child td { border-bottom: 0; }
		.psm-pwa-table th { width: 230px; font-weight: 600; color: var(--psm-text-strong, #f0f4f8); background: var(--psm-bg-elevated, #1d2530); }
		.psm-pwa-table td .description { margin: 6px 0 0; font-size: 12px; color: var(--psm-text-muted, #9eb0bc); }
		.psm-pwa-field-row { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
		.psm-pwa-field-row input.regular-text { flex: 1 1 280px; max-width: 440px; }
		.psm-pwa-table input[type="color"] { width: 44px; height: 34px; padding: 2px; border-radius: 6px; cursor: pointer; background: var(--psm-bg-elevated, #1d2530); border: 1px solid var(--psm-border, #242e3b); }
		.psm-pwa .submit { margin: 0; padding: 0; }
	</style>

	<div class="wrap psm-pwa">
		<div class="psm-pwa-head">
			<div>
				<h1><?php esc_html_e( 'PSM Progressive Web App', 'psm-core' ); ?></h1>
				<p class="psm-pwa-subhead">
					<?php esc_html_e( 'Lightweight, zero-bloat PWA built into psm-core. Admin pages, login, REST API, AJAX, and /x-container/ & /x-mods/ paths are always excluded from the Service Worker.', 'psm-core' ); ?>
				</p>
			</div>
			<div class="psm-pwa-actions">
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
		</div>

		<form method="post" action="options.php">
			<?php settings_fields( 'psm_pwa_group' ); ?>
			<div class="psm-pwa-card">
				<table class="psm-pwa-table" role="presentation">
					<tbody>
						<tr>
							<th scope="row"><label for="psm-pwa-enabled"><?php esc_html_e( 'Enable PWA', 'psm-core' ); ?></label></th>
							<td>
								<label for="psm-pwa-enabled">
									<input id="psm-pwa-enabled" type="checkbox" name="<?php echo esc_attr( PCORE_PWA_OPTION ); ?>[enabled]" value="1" <?php checked( 1, $s['enabled'] ); ?>>
									<?php esc_html_e( 'Serve manifest, meta tags, and Service Worker on the front end', 'psm-core' ); ?>
								</label>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="psm-pwa-name"><?php esc_html_e( 'Application Name', 'psm-core' ); ?></label></th>
							<td><input id="psm-pwa-name" type="text" class="regular-text" name="<?php echo esc_attr( PCORE_PWA_OPTION ); ?>[name]" value="<?php echo esc_attr( $s['name'] ); ?>"></td>
						</tr>
						<tr>
							<th scope="row"><label for="psm-pwa-short-name"><?php esc_html_e( 'Short Name', 'psm-core' ); ?></label></th>
							<td>
								<input id="psm-pwa-short-name" type="text" maxlength="20" class="regular-text" name="<?php echo esc_attr( PCORE_PWA_OPTION ); ?>[short_name]" value="<?php echo esc_attr( $s['short_name'] ); ?>">
								<p class="description"><?php esc_html_e( '20 characters or less.', 'psm-core' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="psm-pwa-desc"><?php esc_html_e( 'Description', 'psm-core' ); ?></label></th>
							<td><input id="psm-pwa-desc" type="text" class="large-text" name="<?php echo esc_attr( PCORE_PWA_OPTION ); ?>[description]" value="<?php echo esc_attr( $s['description'] ); ?>"></td>
						</tr>
						<tr>
							<th scope="row"><label for="psm-pwa-icon-192"><?php esc_html_e( 'App Icon (192×192 PNG)', 'psm-core' ); ?></label></th>
							<td>
								<div class="psm-pwa-field-row">
									<input id="psm-pwa-icon-192" type="url" class="regular-text" name="<?php echo esc_attr( PCORE_PWA_OPTION ); ?>[icon_192]" value="<?php echo esc_attr( $s['icon_192'] ); ?>">
									<button type="button" class="button psm-pwa-upload" data-target="#psm-pwa-icon-192"><?php esc_html_e( 'Choose Icon', 'psm-core' ); ?></button>
								</div>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="psm-pwa-icon-512"><?php esc_html_e( 'Splash Icon (512×512 PNG)', 'psm-core' ); ?></label></th>
							<td>
								<div class="psm-pwa-field-row">
									<input id="psm-pwa-icon-512" type="url" class="regular-text" name="<?php echo esc_attr( PCORE_PWA_OPTION ); ?>[icon_512]" value="<?php echo esc_attr( $s['icon_512'] ); ?>">
									<button type="button" class="button psm-pwa-upload" data-target="#psm-pwa-icon-512"><?php esc_html_e( 'Choose Icon', 'psm-core' ); ?></button>
								</div>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="psm-pwa-theme-color"><?php esc_html_e( 'Theme Color', 'psm-core' ); ?></label></th>
							<td><input id="psm-pwa-theme-color" type="color" name="<?php echo esc_attr( PCORE_PWA_OPTION ); ?>[theme_color]" value="<?php echo esc_attr( $s['theme_color'] ); ?>"></td>
						</tr>
						<tr>
							<th scope="row"><label for="psm-pwa-bg-color"><?php esc_html_e( 'Background Color', 'psm-core' ); ?></label></th>
							<td><input id="psm-pwa-bg-color" type="color" name="<?php echo esc_attr( PCORE_PWA_OPTION ); ?>[background_color]" value="<?php echo esc_attr( $s['background_color'] ); ?>"></td>
						</tr>
						<tr>
							<th scope="row"><label for="psm-pwa-cache-version"><?php esc_html_e( 'Cache Version', 'psm-core' ); ?></label></th>
							<td>
								<input id="psm-pwa-cache-version" type="text" class="small-text" name="<?php echo esc_attr( PCORE_PWA_OPTION ); ?>[cache_version]" value="<?php echo esc_attr( $s['cache_version'] ); ?>">
								<p class="description"><?php esc_html_e( "Bump this value to clear old cached pages in users' browsers.", 'psm-core' ); ?></p>
							</td>
						</tr>
					</tbody>
				</table>
			</div>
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
