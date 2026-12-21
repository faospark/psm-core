<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_menu', 'pcore_icons_register_admin_page', 20 );
function pcore_icons_register_admin_page(): void {
	add_submenu_page(
		'pcore-dashboard',
		__( 'Philsoc SVG Icons', 'psm-core' ),
		__( 'SVG Icons', 'psm-core' ),
		'manage_options',
		'pcore-icons',
		'pcore_icons_render_admin_page'
	);
}

function pcore_icons_get_symbols(): array {
	$candidates = [
		get_template_directory() . '/add-ons/icons-source.svg',
		get_template_directory() . '/add-ons/icons.svg',
		get_template_directory() . '/add-ons/icons-slim.svg',
	];

	$svg_file = '';
	foreach ( $candidates as $path ) {
		if ( file_exists( $path ) && is_readable( $path ) ) {
			$svg_file = $path;
			break;
		}
	}

	if ( $svg_file === '' ) {
		return [ 'file' => '', 'symbols' => [] ];
	}

	$raw = (string) file_get_contents( $svg_file );
	$symbols = [];

	if ( preg_match_all( '/<symbol\b([^>]*)>(.*?)<\/symbol>/is', $raw, $matches, PREG_SET_ORDER ) ) {
		foreach ( $matches as $m ) {
			$attrs = $m[1];
			$inner = trim( $m[2] );
			if ( ! preg_match( '/\bid=["\']([^"\']+)["\']/i', $attrs, $id_match ) ) {
				continue;
			}
			$id      = $id_match[1];
			$viewbox = '0 0 24 24';
			if ( preg_match( '/\bviewBox=["\']([^"\']+)["\']/i', $attrs, $vb_match ) ) {
				$viewbox = $vb_match[1];
			}
			$symbols[] = [
				'id'      => $id,
				'viewBox' => $viewbox,
				'inner'   => $inner,
			];
		}
	}

	return [
		'file'    => basename( $svg_file ),
		'symbols' => $symbols,
	];
}

function pcore_icons_render_admin_page(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to access this page.', 'psm-core' ) );
	}

	$data    = pcore_icons_get_symbols();
	$symbols = $data['symbols'];
	$file    = $data['file'];
	?>
	<style>
		.pcore-icons-wrap { max-width: 1200px; }
		.pcore-icons-toolbar { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; margin: 14px 0 18px; }
		.pcore-icons-toolbar input[type="search"] { min-width: 260px; max-width: 380px; }
		.pcore-icons-grid {
			display: grid;
			grid-template-columns: repeat(auto-fill, minmax(175px, 1fr));
			gap: 12px;
		}
		.pcore-icon-card {
			display: flex;
			flex-direction: column;
			align-items: center;
			gap: 10px;
			padding: 16px 12px 12px;
			border-radius: 10px;
			background: var(--psm-bg-chrome, #161b26);
			box-shadow: 0 2px 10px rgba(0, 0, 0, 0.18);
			text-align: center;
		}
		.pcore-icon-card[hidden] {
			display: none;
		}
		.pcore-icon-preview {
			width: 44px;
			height: 44px;
			display: flex;
			align-items: center;
			justify-content: center;
			color: var(--psm-text-strong, #f0f4f8);
		}
		.pcore-icon-preview svg {
			width: 34px;
			height: 34px;
			fill: currentColor;
		}
		.pcore-icon-id {
			font-size: 12px;
			word-break: break-word;
			color: var(--psm-text, #c9d1d9);
		}
		.pcore-icon-actions {
			display: flex;
			gap: 6px;
			flex-wrap: wrap;
			justify-content: center;
		}
	</style>
	<div class="wrap pcore-icons-wrap">
		<h1><?php esc_html_e( 'Philsoc SVG Icons', 'psm-core' ); ?></h1>
		<p>
			<?php
			if ( $file !== '' ) {
				echo esc_html(
					sprintf(
						/* translators: 1: number of icons, 2: svg sprite filename */
						__( 'Showing %1$d SVG icon(s) from the active theme (%2$s). Click a button to copy the icon ID or full inline SVG markup.', 'psm-core' ),
						count( $symbols ),
						$file
					)
				);
			} else {
				esc_html_e( 'No SVG sprite file (add-ons/icons-source.svg, add-ons/icons.svg, or add-ons/icons-slim.svg) found in the active theme.', 'psm-core' );
			}
			?>
		</p>

		<div style="margin: 12px 0 16px; padding: 12px 16px; border-radius: 8px; background: var(--psm-bg-chrome, #161b26); box-shadow: 0 2px 8px rgba(0, 0, 0, 0.14);">
			<strong><?php esc_html_e( 'How to use:', 'psm-core' ); ?></strong>
			<ul style="margin: 6px 0 0 18px; list-style: disc;">
				<li>
					<strong><?php esc_html_e( 'Shortcode:', 'psm-core' ); ?></strong>
					<code>[ic icon="menu"]</code>
					<?php esc_html_e( '(supports optional', 'psm-core' ); ?> <code>class="..."</code><?php esc_html_e( ')', 'psm-core' ); ?>
				</li>
				<li><?php esc_html_e( 'Click "Copy SVG" on any icon card and paste the full inline <svg> markup directly into your HTML, widget, or template.', 'psm-core' ); ?></li>
				<li>
					<?php esc_html_e( 'Or click "Copy ID" to reference it from the sprite:', 'psm-core' ); ?>
					<code>&lt;svg class="icon" aria-hidden="true"&gt;&lt;use href="&lt;?php echo esc_url( get_template_directory_uri() . '/add-ons/icons-source.svg' ); ?&gt;#icon-menu"&gt;&lt;/use&gt;&lt;/svg&gt;</code>
				</li>
			</ul>
		</div>

		<?php if ( ! empty( $symbols ) ) : ?>
			<div class="pcore-icons-toolbar">
				<input type="search" id="pcoreIconFilter" class="regular-text" placeholder="<?php esc_attr_e( 'Filter icons by name…', 'psm-core' ); ?>" autocomplete="off" />
				<span id="pcoreIconCount" aria-live="polite">
					<?php echo esc_html( sprintf( __( '%d icons', 'psm-core' ), count( $symbols ) ) ); ?>
				</span>
				<span id="pcoreIconStatus" role="status" aria-live="polite" style="font-weight:600;color:#4ade80;"></span>
			</div>

			<div class="pcore-icons-grid" id="pcoreIconsGrid">
				<?php foreach ( $symbols as $sym ) :
					$short_name = preg_replace( '/^icon-/', '', $sym['id'] );
					$shortcode  = '[ic icon="' . $short_name . '"]';
					$full_svg   = '<svg viewBox="' . esc_attr( $sym['viewBox'] ) . '" class="icon ' . esc_attr( $sym['id'] ) . '" aria-hidden="true">' . $sym['inner'] . '</svg>';
					?>
					<div class="pcore-icon-card" data-icon-id="<?php echo esc_attr( strtolower( $sym['id'] ) ); ?>">
						<div class="pcore-icon-preview">
							<?php
							// Output inline SVG symbol from the trusted local theme file.
							echo $full_svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
							?>
						</div>
						<code class="pcore-icon-id"><?php echo esc_html( $sym['id'] ); ?></code>
						<div class="pcore-icon-actions">
							<button type="button" class="button button-small" data-copy="<?php echo esc_attr( $shortcode ); ?>">
								<?php esc_html_e( 'Copy [ic]', 'psm-core' ); ?>
							</button>
							<button type="button" class="button button-small" data-copy="<?php echo esc_attr( $sym['id'] ); ?>">
								<?php esc_html_e( 'Copy ID', 'psm-core' ); ?>
							</button>
							<button type="button" class="button button-small" data-copy="<?php echo esc_attr( $full_svg ); ?>">
								<?php esc_html_e( 'Copy SVG', 'psm-core' ); ?>
							</button>
						</div>
					</div>
				<?php endforeach; ?>
			</div>

			<script>
			(function () {
				var filter = document.getElementById('pcoreIconFilter');
				var grid = document.getElementById('pcoreIconsGrid');
				var countEl = document.getElementById('pcoreIconCount');
				var statusEl = document.getElementById('pcoreIconStatus');
				var cards = grid ? Array.prototype.slice.call(grid.querySelectorAll('.pcore-icon-card')) : [];

				if (filter) {
					filter.addEventListener('input', function () {
						var q = filter.value.trim().toLowerCase();
						var visible = 0;
						cards.forEach(function (card) {
							var id = card.getAttribute('data-icon-id') || '';
							var show = q === '' || id.indexOf(q) !== -1;
							card.hidden = !show;
							if (show) {
								visible++;
							}
						});
						if (countEl) {
							countEl.textContent = visible + (visible === 1 ? ' icon' : ' icons');
						}
					});
				}

				if (grid) {
					grid.addEventListener('click', function (e) {
						var btn = e.target.closest('button[data-copy]');
						if (!btn || !navigator.clipboard) {
							return;
						}
						var text = btn.getAttribute('data-copy') || '';
						navigator.clipboard.writeText(text).then(function () {
							if (statusEl) {
								statusEl.textContent = 'Copied!';
								clearTimeout(statusEl._t);
								statusEl._t = setTimeout(function () {
									statusEl.textContent = '';
								}, 1600);
							}
						});
					});
				}
			})();
			</script>
		<?php endif; ?>
	</div>
	<?php
}
