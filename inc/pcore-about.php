<?php
/**
 * PSM Core - About Page
 *
 * Documents every built-in module, redundant standalone plugins,
 * and provides a searchable showcase of bundled Font Awesome icons.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_menu', function (): void {
	add_submenu_page(
		'pcore-dashboard',
		__( 'About PSM Core', 'psm-core' ),
		__( 'About', 'psm-core' ),
		'manage_options',
		'pcore-about',
		'pcore_about_render_page'
	);
}, 99 );

/**
 * Extract bundled Font Awesome icon class names from css/faf-icons.css.
 *
 * @return array<int, string>
 */
function pcore_about_get_font_icons(): array {
	$css_path = PCORE_DIR . 'css/faf-icons.css';
	if ( ! is_readable( $css_path ) ) {
		return [];
	}

	$css = (string) file_get_contents( $css_path );
	if ( ! preg_match_all( '/\.(fa-[a-z0-9-]+)::?before/i', $css, $matches ) ) {
		return [];
	}

	$icons = array_values( array_unique( $matches[1] ) );
	sort( $icons, SORT_STRING );
	return $icons;
}

function pcore_about_render_page(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$modules = [
		[ 'file' => 'pcore-cleanmarkup.php', 'area' => __( 'Clean Markup & Privacy', 'psm-core' ), 'what' => __( 'Removes emojis, oEmbeds, RSD/WLW links, generator tags, shortlinks, REST/pingback/X-Powered-By HTTP headers, and WordPress admin bar/footer branding.', 'psm-core' ) ],
		[ 'file' => 'pcore-enhancements.php', 'area' => __( 'Core Enhancements', 'psm-core' ), 'what' => __( 'Enables Classic Widgets, adds Duplicate row action for posts/pages, adds a Classic Editor Text-tab "Trim" button, and provides Search Index rebuild handler.', 'psm-core' ) ],
		[ 'file' => 'pcore-javascript.php', 'area' => __( 'JavaScript Handling', 'psm-core' ), 'what' => __( 'Optimizes script loading and moves scripts to the footer where safe.', 'psm-core' ) ],
		[ 'file' => 'pcore-menuedits.php', 'area' => __( 'Admin Menu & Bar Edits', 'psm-core' ), 'what' => __( 'Streamlines WordPress admin menu labels and replaces the "Howdy" greeting.', 'psm-core' ) ],
		[ 'file' => 'pcore-relativeurls.php', 'area' => __( 'Relative URLs & Scanner', 'psm-core' ), 'what' => __( 'Converts internal URLs to root-relative paths and includes an admin Relative URL scanner tool.', 'psm-core' ) ],
		[ 'file' => 'pcore-removestrings.php', 'area' => __( 'Asset Query Strings', 'psm-core' ), 'what' => __( 'Strips ?ver= query strings from enqueued CSS and JS assets for cleaner caching.', 'psm-core' ) ],
		[ 'file' => 'pcore-shortcodes.php', 'area' => __( 'Shortcodes', 'psm-core' ), 'what' => __( 'Provides built-in utility shortcodes for content and theme integration.', 'psm-core' ) ],
		[ 'file' => 'pcore-plugin-helpers.php', 'area' => __( 'Plugin Helpers', 'psm-core' ), 'what' => __( 'Small compatibility helpers and generator removal for third-party plugins.', 'psm-core' ) ],
		[ 'file' => 'pcore-instant-filter.php', 'area' => __( 'Instant Filter', 'psm-core' ), 'what' => __( 'Fast client-side filtering across Quick Actions and admin lists.', 'psm-core' ) ],
		[ 'file' => 'pcore-widget-conditions.php', 'area' => __( 'Widget Visibility', 'psm-core' ), 'what' => __( 'Adds conditional visibility rules for WordPress widgets.', 'psm-core' ) ],
		[ 'file' => 'pcore-disable-comments.php', 'area' => __( 'Disable Comments', 'psm-core' ), 'what' => __( 'Disables comments, comment admin UI, and comment bar menu items.', 'psm-core' ) ],
		[ 'file' => 'pcore-setup-logic.php', 'area' => __( 'Dark Admin Theme', 'psm-core' ), 'what' => __( 'Enqueues psm-core-dark.css, customizer dark styles, bundled Font Awesome icons, and plugin overrides (Wordfence, Cloudflare, Yoast SEO, Check Email, WP User Avatars, IndexNow, etc.).', 'psm-core' ) ],
		[ 'file' => 'pcore-custom-login.php', 'area' => __( 'Custom Login Page', 'psm-core' ), 'what' => __( 'Applies PSM branding and dark styling to the WordPress login screen.', 'psm-core' ) ],
		[ 'file' => 'pcore-notifications.php', 'area' => __( 'Notifications Drawer', 'psm-core' ), 'what' => __( 'Captures admin notices into a detached slide-out drawer with non-blocking toast feedback.', 'psm-core' ) ],
		[ 'file' => 'pcore-dashboard.php', 'area' => __( 'Quick Actions Dashboard', 'psm-core' ), 'what' => __( 'KPI strip, Quick Actions tile grid, recent edits, server info, and Plugin Report.', 'psm-core' ) ],
		[ 'file' => 'pcore-opcache.php', 'area' => __( 'OPcache Dashboard', 'psm-core' ), 'what' => __( 'Monitors PHP OPcache hit rate, memory usage, and lets you flush cached bytecode.', 'psm-core' ) ],
		[ 'file' => 'pcore-icons-showcase.php', 'area' => __( 'SVG Icons Showcase', 'psm-core' ), 'what' => __( 'Browse and copy theme SVG sprite icons and [ic] shortcodes.', 'psm-core' ) ],
		[ 'file' => 'pcore-search-admin.php', 'area' => __( 'Search Index Admin', 'psm-core' ), 'what' => __( 'Controls and rebuilds the theme local Lunr search index.', 'psm-core' ) ],
		[ 'file' => 'pcore-pwa.php', 'area' => __( 'Built-in PWA', 'psm-core' ), 'what' => __( 'Provides web app manifest and Progressive Web App configuration without extra plugins.', 'psm-core' ) ],
		[ 'file' => 'pcore-reindex-ids.php', 'area' => __( 'Safe ID Re-indexer', 'psm-core' ), 'what' => __( 'Interactive dry-run, backup, rollback, and incremental post/page ID re-indexing.', 'psm-core' ) ],
	];

	$redundant_plugins = [
		[ 'plugin' => 'Disable Emojis', 'reason' => __( 'Already handled by inc/pcore-cleanmarkup.php.', 'psm-core' ) ],
		[ 'plugin' => 'Disable Embeds', 'reason' => __( 'Already handled by inc/pcore-cleanmarkup.php.', 'psm-core' ) ],
		[ 'plugin' => 'Disable Comments', 'reason' => __( 'Already built in via inc/pcore-disable-comments.php.', 'psm-core' ) ],
		[ 'plugin' => 'Duplicate Page', 'reason' => __( 'Already built in via inc/pcore-enhancements.php (Duplicate row action for posts and pages).', 'psm-core' ) ],
		[ 'plugin' => 'Classic Widgets', 'reason' => __( 'Already handled by use_widgets_block_editor filter in inc/pcore-enhancements.php.', 'psm-core' ) ],
		[ 'plugin' => 'OPcache Dashboard', 'reason' => __( 'Already built in via inc/pcore-opcache.php.', 'psm-core' ) ],
		[ 'plugin' => 'SuperPWA / PWA plugins', 'reason' => __( 'Already built in via inc/pcore-pwa.php.', 'psm-core' ) ],
		[ 'plugin' => 'Query String Remover', 'reason' => __( 'Already handled by inc/pcore-removestrings.php.', 'psm-core' ) ],
		[ 'plugin' => 'Relative URLs', 'reason' => __( 'Already handled by inc/pcore-relativeurls.php.', 'psm-core' ) ],
		[ 'plugin' => 'SVG Support', 'reason' => __( 'Not needed when SVGs are bundled in the theme itself — avoids extra upload attack surface.', 'psm-core' ) ],
	];

	$font_icons = pcore_about_get_font_icons();
	?>
	<style>
		.psm-about { max-width: 1120px; margin: 16px 0 32px; color: var(--psm-text, #c9d1d9); }
		.psm-about-head { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: 12px; margin-bottom: 18px; }
		.psm-about-head h1 { margin: 0 0 6px; padding: 0; color: var(--psm-text-strong, #f0f4f8); font-size: 22px; font-weight: 600; line-height: 1.3; }
		.psm-about-subhead { margin: 0; max-width: 72ch; font-size: 13px; color: var(--psm-text-muted, #9eb0bc); }
		.psm-about-section { margin-top: 22px; }
		.psm-about-section h2 { margin: 0 0 8px; font-size: 15px; font-weight: 600; color: var(--psm-text-strong, #f0f4f8); }
		.psm-about-section > p { margin: 0 0 10px; font-size: 13px; color: var(--psm-text-muted, #9eb0bc); }
		.psm-about-table-wrap { overflow-x: auto; border: 1px solid var(--psm-border, #242e3b); border-radius: 8px; background: var(--psm-bg-surface, #171d26); }
		.psm-about-table { width: 100%; border-collapse: collapse; }
		.psm-about-table th, .psm-about-table td { padding: 10px 14px; text-align: left; border-bottom: 1px solid var(--psm-border, #242e3b); font-size: 13px; vertical-align: middle; }
		.psm-about-table th {
			font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: .04em;
			color: var(--psm-text-muted, #9eb0bc);
			background: var(--psm-bg-elevated, #1d2530);
		}
		.psm-about-table tbody tr:last-child td { border-bottom: 0; }
		.psm-about-table tbody tr:nth-child(even) { background: rgba(255,255,255,.018); }
		.psm-about-table tbody tr:hover { background: var(--psm-bg-elevated, #1d2530); }
		.psm-about-toolbar { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; margin: 10px 0 14px; }
		.psm-about-filter {
			width: 100%; max-width: 340px; padding: 6px 12px;
			background: var(--psm-bg-surface, #171d26);
			border: 1px solid var(--psm-border, #242e3b);
			border-radius: 6px; color: var(--psm-text-strong, #f0f4f8);
		}
		.psm-about-status { font-size: 12px; color: var(--psm-accent, #38bdf8); font-weight: 600; }
		.psm-about-icon-panel {
			padding: 14px;
			background: var(--psm-bg-surface, #171d26);
			border: 1px solid var(--psm-border, #242e3b);
			border-radius: 8px;
		}
		#pcore-font-icon-grid {
			display: grid; grid-template-columns: repeat(auto-fill, minmax(145px, 1fr));
			gap: 8px; max-height: 520px; overflow: auto; padding-right: 4px;
		}
		.pcore-font-icon-item {
			display: flex; flex-direction: column; align-items: center; justify-content: center;
			gap: 6px; padding: 12px 8px; height: auto; text-align: center;
			background: var(--psm-bg-elevated, #1d2530);
			border: 1px solid var(--psm-border, #242e3b);
			border-radius: 6px;
			color: var(--psm-text, #c9d1d9);
			cursor: pointer;
			transition: border-color 0.15s ease, color 0.15s ease, background-color 0.15s ease;
		}
		.pcore-font-icon-item:hover {
			border-color: var(--psm-accent, #38bdf8);
			color: var(--psm-text-strong, #f0f4f8);
		}
		.pcore-font-icon-item i.fa { font-size: 18px; }
		.pcore-font-icon-item span { font-size: 11px; word-break: break-all; line-height: 1.25; }
		.psm-about-empty {
			padding: 20px; text-align: center;
			color: var(--psm-text-muted, #9eb0bc);
			background: var(--psm-bg-surface, #171d26);
			border: 1px solid var(--psm-border, #242e3b);
			border-radius: 8px;
		}
	</style>

	<div class="wrap psm-about">
		<div class="psm-about-head">
			<div>
				<h1><?php esc_html_e( 'About PSM Core', 'psm-core' ); ?></h1>
				<p class="psm-about-subhead">
					<?php esc_html_e( 'PSM Core consolidates essential WordPress cleanup, performance tuning, dark admin theming, custom login styling, and site utilities into one lightweight plugin — reducing plugin bloat and keeping the dashboard fast and consistent.', 'psm-core' ); ?>
				</p>
			</div>
			<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=pcore-dashboard' ) ); ?>">
				&larr; <?php esc_html_e( 'Back to Quick Actions', 'psm-core' ); ?>
			</a>
		</div>

		<section class="psm-about-section">
			<h2><?php esc_html_e( 'Built-in Capabilities', 'psm-core' ); ?> (<?php echo esc_html( (string) count( $modules ) ); ?>)</h2>
			<div class="psm-about-table-wrap">
				<table class="psm-about-table">
					<thead>
						<tr>
							<th style="width: 210px;"><?php esc_html_e( 'Capability', 'psm-core' ); ?></th>
							<th style="width: 220px;"><?php esc_html_e( 'Module', 'psm-core' ); ?></th>
							<th><?php esc_html_e( 'What It Does', 'psm-core' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $modules as $row ) : ?>
							<tr>
								<td><strong><?php echo esc_html( $row['area'] ); ?></strong></td>
								<td><code><?php echo esc_html( $row['file'] ); ?></code></td>
								<td><?php echo esc_html( $row['what'] ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		</section>

		<section class="psm-about-section">
			<h2><?php esc_html_e( 'Plugins You Do Not Need', 'psm-core' ); ?> (<?php echo esc_html( (string) count( $redundant_plugins ) ); ?>)</h2>
			<p>
				<?php esc_html_e( 'These standalone plugins overlap with features already built into PSM Core or handled directly by the theme. Keeping them deactivated reduces overhead and conflicts.', 'psm-core' ); ?>
			</p>
			<div class="psm-about-table-wrap">
				<table class="psm-about-table">
					<thead>
						<tr>
							<th style="width: 220px;"><?php esc_html_e( 'Plugin', 'psm-core' ); ?></th>
							<th><?php esc_html_e( 'Why It Is Not Needed', 'psm-core' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $redundant_plugins as $row ) : ?>
							<tr>
								<td><strong><?php echo esc_html( $row['plugin'] ); ?></strong></td>
								<td><?php echo esc_html( $row['reason'] ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		</section>

		<section class="psm-about-section">
			<h2>
				<?php esc_html_e( 'Bundled Font Icons', 'psm-core' ); ?>
				(<span id="pcore-font-icon-count"><?php echo esc_html( (string) count( $font_icons ) ); ?></span>)
			</h2>
			<p><?php esc_html_e( 'Click any icon to copy its class (e.g. fa fa-home). Powered by css/faf-icons.css.', 'psm-core' ); ?></p>
			<div class="psm-about-toolbar">
				<input type="search" class="psm-about-filter" id="pcore-font-icon-filter" placeholder="<?php esc_attr_e( 'Filter icons… (e.g. cloud, github, user)', 'psm-core' ); ?>" autocomplete="off" />
				<span id="pcore-font-icon-status" class="psm-about-status" aria-live="polite"></span>
			</div>

			<?php if ( empty( $font_icons ) ) : ?>
				<p class="psm-about-empty"><?php esc_html_e( 'No icons found in css/faf-icons.css.', 'psm-core' ); ?></p>
			<?php else : ?>
				<div class="psm-about-icon-panel">
					<div id="pcore-font-icon-grid">
						<?php foreach ( $font_icons as $icon ) : ?>
							<button type="button" class="pcore-font-icon-item" data-icon="<?php echo esc_attr( $icon ); ?>">
								<i class="fa <?php echo esc_attr( $icon ); ?>" aria-hidden="true"></i>
								<span><?php echo esc_html( $icon ); ?></span>
							</button>
						<?php endforeach; ?>
					</div>
				</div>
				<script>
				(function () {
					var input = document.getElementById('pcore-font-icon-filter');
					var grid = document.getElementById('pcore-font-icon-grid');
					var countEl = document.getElementById('pcore-font-icon-count');
					var statusEl = document.getElementById('pcore-font-icon-status');
					if (!input || !grid) return;

					var items = Array.prototype.slice.call(grid.querySelectorAll('.pcore-font-icon-item'));

					input.addEventListener('input', function () {
						var q = input.value.trim().toLowerCase();
						var shown = 0;
						for (var i = 0; i < items.length; i++) {
							var name = items[i].getAttribute('data-icon') || '';
							var match = !q || name.toLowerCase().indexOf(q) !== -1;
							items[i].hidden = !match;
							items[i].style.display = match ? 'flex' : 'none';
							if (match) shown++;
						}
						if (countEl) countEl.textContent = String(shown);
					});

					grid.addEventListener('click', function (e) {
						var btn = e.target.closest('.pcore-font-icon-item');
						if (!btn) return;
						var cls = 'fa ' + (btn.getAttribute('data-icon') || '');
						if (navigator.clipboard && navigator.clipboard.writeText) {
							navigator.clipboard.writeText(cls).then(function () {
								if (statusEl) statusEl.textContent = 'Copied: ' + cls;
							}).catch(function () {});
						} else if (statusEl) {
							statusEl.textContent = cls;
						}
					});
				})();
				</script>
			<?php endif; ?>
		</section>
	</div>
	<?php
}
