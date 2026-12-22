<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'PSM_Search_Dashboard' ) ) {
	final class PSM_Search_Dashboard {
		private const MENU_SLUG     = 'psm-search';
		private const REBUILD_ACT   = 'psm_search_rebuild';
		private const FLUSH_ACT     = 'psm_search_flush';

		public static function init(): void {
			add_action( 'admin_menu', [ self::class, 'register_menu' ], 20 );
			add_action( 'admin_post_' . self::REBUILD_ACT, [ self::class, 'handle_rebuild' ] );
			add_action( 'admin_post_' . self::FLUSH_ACT, [ self::class, 'handle_flush' ] );
		}

		public static function register_menu(): void {
			add_submenu_page(
				'pcore-dashboard',
				__( 'Search Index', 'psm-core' ),
				__( 'Search Index', 'psm-core' ),
				'manage_options',
				self::MENU_SLUG,
				[ self::class, 'render_page' ]
			);
		}

		private static function get_paths(): array {
			if ( function_exists( 'philsoc_search_paths' ) ) {
				return philsoc_search_paths();
			}
			$u = wp_upload_dir();
			return [
				'dir'  => trailingslashit( $u['basedir'] ) . 'psm-search',
				'file' => trailingslashit( $u['basedir'] ) . 'psm-search/index.json',
				'url'  => trailingslashit( $u['baseurl'] ) . 'psm-search/index.json',
			];
		}

		public static function handle_rebuild(): void {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'You do not have permission to rebuild the search index.', 'psm-core' ) );
			}
			check_admin_referer( self::REBUILD_ACT );

			$ok = function_exists( 'philsoc_search_build_index' ) ? (bool) philsoc_search_build_index() : false;
			wp_safe_redirect(
				add_query_arg(
					[
						'page'   => self::MENU_SLUG,
						'status' => $ok ? 'rebuilt' : 'rebuild_failed',
					],
					admin_url( 'admin.php' )
				)
			);
			exit;
		}

		public static function handle_flush(): void {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'You do not have permission to flush the search index.', 'psm-core' ) );
			}
			check_admin_referer( self::FLUSH_ACT );

			$paths = self::get_paths();
			$ok    = true;
			if ( file_exists( $paths['file'] ) ) {
				$ok = @unlink( $paths['file'] );
			}
			if ( $ok ) {
				delete_option( 'philsoc_search_version' );
			}

			wp_safe_redirect(
				add_query_arg(
					[
						'page'   => self::MENU_SLUG,
						'status' => $ok ? 'flushed' : 'flush_failed',
					],
					admin_url( 'admin.php' )
				)
			);
			exit;
		}

		public static function render_page(): void {
			if ( ! current_user_can( 'manage_options' ) ) {
				return;
			}

			$paths       = self::get_paths();
			$has_file    = file_exists( $paths['file'] );
			$docs        = [];
			$file_size   = 0;
			$updated_str = __( 'Never', 'psm-core' );

			if ( $has_file ) {
				$file_size = (int) filesize( $paths['file'] );
				$mtime     = (int) filemtime( $paths['file'] );
				if ( $mtime > 0 ) {
					$updated_str = wp_date( 'M j, Y H:i:s', $mtime );
				}
				$raw = file_get_contents( $paths['file'] );
				if ( is_string( $raw ) && $raw !== '' ) {
					$decoded = json_decode( $raw, true );
					if ( is_array( $decoded ) ) {
						$docs = $decoded;
					}
				}
			}

			$types       = function_exists( 'philsoc_search_post_types' ) ? philsoc_search_post_types() : [ 'post', 'page' ];
			$type_counts = [];
			foreach ( $docs as $doc ) {
				$t                 = isset( $doc['type'] ) ? (string) $doc['type'] : 'unknown';
				$type_counts[ $t ] = ( $type_counts[ $t ] ?? 0 ) + 1;
			}
			arsort( $type_counts );

			$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
			$can_build = function_exists( 'philsoc_search_build_index' );
			?>
			<style>
				.psm-si { max-width: 1120px; margin: 16px 0 32px; color: var(--psm-text, #c9d1d9); }
				.psm-si-head { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: 12px; margin-bottom: 16px; }
				.psm-si-head h1 { margin: 0 0 6px; padding: 0; color: var(--psm-text-strong, #f0f4f8); font-size: 22px; font-weight: 600; line-height: 1.3; }
				.psm-si-subhead { margin: 0; max-width: 72ch; font-size: 13px; color: var(--psm-text-muted, #9eb0bc); }
				.psm-si-actions { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
				.psm-si-actions form { margin: 0; }
				.psm-si-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 12px; margin-bottom: 20px; }
				.psm-si-card {
					padding: 16px 18px;
					background: var(--psm-bg-surface, #171d26);
					border: 1px solid var(--psm-border, #242e3b);
					border-radius: 8px;
					display: flex; flex-direction: column; gap: 4px;
				}
				.psm-si-label { font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: .04em; color: var(--psm-text-muted, #9eb0bc); }
				.psm-si-value { font-size: 24px; font-weight: 700; line-height: 1.2; color: var(--psm-text-strong, #f0f4f8); font-variant-numeric: tabular-nums; }
				.psm-si-sub { font-size: 12px; color: var(--psm-text-muted, #9eb0bc); font-variant-numeric: tabular-nums; }
				.psm-si-toolbar { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; margin-bottom: 12px; }
				.psm-si-filter {
					width: 100%; max-width: 380px; padding: 6px 12px;
					background: var(--psm-bg-surface, #171d26);
					border: 1px solid var(--psm-border, #242e3b);
					border-radius: 6px; color: var(--psm-text-strong, #f0f4f8);
				}
				.psm-si-table-wrap { overflow-x: auto; border: 1px solid var(--psm-border, #242e3b); border-radius: 8px; background: var(--psm-bg-surface, #171d26); }
				.psm-si-table { width: 100%; border-collapse: collapse; }
				.psm-si-table th, .psm-si-table td { padding: 10px 14px; text-align: left; border-bottom: 1px solid var(--psm-border, #242e3b); font-size: 13px; vertical-align: middle; }
				.psm-si-table th {
					font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: .04em;
					color: var(--psm-text-muted, #9eb0bc);
					background: var(--psm-bg-elevated, #1d2530);
				}
				.psm-si-table tbody tr:last-child td { border-bottom: 0; }
				.psm-si-table tbody tr:nth-child(even) { background: rgba(255,255,255,.018); }
				.psm-si-table tbody tr:hover { background: var(--psm-bg-elevated, #1d2530); }
				.psm-si-mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 12px; word-break: break-all; }
				.psm-si-pill {
					display: inline-block; padding: 2px 8px; border-radius: 999px;
					font-size: 11px; font-weight: 600;
					background: var(--psm-bg-elevated, #1d2530);
					color: var(--psm-accent, #38bdf8);
				}
				.psm-si-empty {
					padding: 28px; text-align: center;
					color: var(--psm-text-muted, #9eb0bc);
					background: var(--psm-bg-surface, #171d26);
					border: 1px solid var(--psm-border, #242e3b);
					border-radius: 8px;
				}
			</style>
			<div class="wrap psm-si">
				<div class="psm-si-head">
					<div>
						<h1><?php esc_html_e( 'Search Index', 'psm-core' ); ?></h1>
						<p class="psm-si-subhead"><?php esc_html_e( 'Inspect, filter, rebuild, or flush the local Lunr JSON search index used by the theme.', 'psm-core' ); ?></p>
					</div>
					<div class="psm-si-actions">
						<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=pcore-dashboard' ) ); ?>">
							&larr; <?php esc_html_e( 'Back to Quick Actions', 'psm-core' ); ?>
						</a>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<input type="hidden" name="action" value="<?php echo esc_attr( self::REBUILD_ACT ); ?>">
							<?php wp_nonce_field( self::REBUILD_ACT ); ?>
							<button type="submit" class="button button-primary" <?php disabled( ! $can_build ); ?>><?php esc_html_e( 'Rebuild Index', 'psm-core' ); ?></button>
						</form>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('<?php echo esc_js( __( 'Flush the search index file? Search will be empty until rebuilt.', 'psm-core' ) ); ?>');">
							<input type="hidden" name="action" value="<?php echo esc_attr( self::FLUSH_ACT ); ?>">
							<?php wp_nonce_field( self::FLUSH_ACT ); ?>
							<button type="submit" class="button" <?php disabled( ! $has_file ); ?>><?php esc_html_e( 'Flush Index', 'psm-core' ); ?></button>
						</form>
					</div>
				</div>

				<?php if ( $status === 'rebuilt' ) : ?>
					<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Search index has been rebuilt.', 'psm-core' ); ?></p></div>
				<?php elseif ( $status === 'rebuild_failed' ) : ?>
					<div class="notice notice-error is-dismissible"><p><?php esc_html_e( 'Failed to rebuild the search index.', 'psm-core' ); ?></p></div>
				<?php elseif ( $status === 'flushed' ) : ?>
					<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Search index has been flushed.', 'psm-core' ); ?></p></div>
				<?php elseif ( $status === 'flush_failed' ) : ?>
					<div class="notice notice-error is-dismissible"><p><?php esc_html_e( 'Failed to flush the search index.', 'psm-core' ); ?></p></div>
				<?php endif; ?>

				<?php if ( ! $can_build ) : ?>
					<div class="notice notice-warning"><p><?php esc_html_e( 'The active theme does not expose philsoc_search_build_index(). Rebuilding is unavailable.', 'psm-core' ); ?></p></div>
				<?php endif; ?>

				<div class="psm-si-grid">
					<div class="psm-si-card">
						<div class="psm-si-label"><?php esc_html_e( 'Indexed Documents', 'psm-core' ); ?></div>
						<div class="psm-si-value"><?php echo esc_html( number_format_i18n( count( $docs ) ) ); ?></div>
						<div class="psm-si-sub">
							<?php
							if ( ! empty( $type_counts ) ) {
								$parts = [];
								foreach ( $type_counts as $type => $cnt ) {
									$parts[] = $type . ': ' . number_format_i18n( $cnt );
								}
								echo esc_html( implode( ' · ', $parts ) );
							} else {
								esc_html_e( 'No documents indexed', 'psm-core' );
							}
							?>
						</div>
					</div>
					<div class="psm-si-card">
						<div class="psm-si-label"><?php esc_html_e( 'Index File Size', 'psm-core' ); ?></div>
						<div class="psm-si-value"><?php echo $has_file ? esc_html( size_format( $file_size, 1 ) ) : esc_html__( 'Missing', 'psm-core' ); ?></div>
						<div class="psm-si-sub psm-si-mono"><?php echo esc_html( $has_file ? 'psm-search/index.json' : __( 'Flushed or not built yet', 'psm-core' ) ); ?></div>
					</div>
					<div class="psm-si-card">
						<div class="psm-si-label"><?php esc_html_e( 'Last Updated', 'psm-core' ); ?></div>
						<div class="psm-si-value" style="font-size:18px;"><?php echo esc_html( $updated_str ); ?></div>
						<div class="psm-si-sub"><?php echo esc_html( __( 'Version: ', 'psm-core' ) . (string) get_option( 'philsoc_search_version', '—' ) ); ?></div>
					</div>
					<div class="psm-si-card">
						<div class="psm-si-label"><?php esc_html_e( 'Searchable Types', 'psm-core' ); ?></div>
						<div class="psm-si-value" style="font-size:18px;"><?php echo esc_html( implode( ', ', $types ) ); ?></div>
						<div class="psm-si-sub"><a href="<?php echo esc_url( admin_url( 'customize.php?autofocus[section]=philsoc_search_section' ) ); ?>"><?php esc_html_e( 'Configure in Customizer', 'psm-core' ); ?></a></div>
					</div>
				</div>

				<?php if ( empty( $docs ) ) : ?>
					<div class="psm-si-empty">
						<?php esc_html_e( 'No indexed documents found. Click "Rebuild Index" to generate the search index.', 'psm-core' ); ?>
					</div>
				<?php else : ?>
					<div class="psm-si-toolbar">
						<input type="search" class="psm-si-filter" id="psm-si-filter" placeholder="<?php esc_attr_e( 'Filter indexed items by title, ID, type, or URL…', 'psm-core' ); ?>">
						<span class="psm-si-sub" id="psm-si-count"><?php echo esc_html( sprintf( __( 'Showing %s items', 'psm-core' ), number_format_i18n( count( $docs ) ) ) ); ?></span>
					</div>
					<div class="psm-si-table-wrap">
						<table class="psm-si-table" id="psm-si-table">
							<thead>
								<tr>
									<th><?php esc_html_e( 'ID', 'psm-core' ); ?></th>
									<th><?php esc_html_e( 'Title', 'psm-core' ); ?></th>
									<th><?php esc_html_e( 'Type', 'psm-core' ); ?></th>
									<th><?php esc_html_e( 'Date', 'psm-core' ); ?></th>
									<th><?php esc_html_e( 'URL', 'psm-core' ); ?></th>
								</tr>
							</thead>
							<tbody>
							<?php foreach ( $docs as $doc ) :
								$id       = isset( $doc['id'] ) ? (string) $doc['id'] : '';
								$title    = isset( $doc['title'] ) ? (string) $doc['title'] : __( '(no title)', 'psm-core' );
								$type     = isset( $doc['type'] ) ? (string) $doc['type'] : '';
								$date     = isset( $doc['date'] ) ? (string) $doc['date'] : '';
								$url      = isset( $doc['url'] ) ? (string) $doc['url'] : '';
								$edit_url = ctype_digit( $id ) ? get_edit_post_link( (int) $id ) : '';
								?>
								<tr>
									<td class="psm-si-mono"><?php echo esc_html( $id ); ?></td>
									<td>
										<?php if ( $edit_url ) : ?>
											<a href="<?php echo esc_url( $edit_url ); ?>"><?php echo esc_html( $title ); ?></a>
										<?php else : ?>
											<?php echo esc_html( $title ); ?>
										<?php endif; ?>
									</td>
									<td><span class="psm-si-pill"><?php echo esc_html( $type ); ?></span></td>
									<td><?php echo esc_html( $date ); ?></td>
									<td class="psm-si-mono"><?php echo esc_html( $url ); ?></td>
								</tr>
							<?php endforeach; ?>
							</tbody>
						</table>
					</div>
					<script>
						(function () {
							var input = document.getElementById('psm-si-filter');
							var count = document.getElementById('psm-si-count');
							var rows = document.querySelectorAll('#psm-si-table tbody tr');
							if (!input) return;
							input.addEventListener('input', function () {
								var q = input.value.toLowerCase().trim();
								var shown = 0;
								rows.forEach(function (tr) {
									var match = !q || tr.textContent.toLowerCase().indexOf(q) !== -1;
									tr.style.display = match ? '' : 'none';
									if (match) shown++;
								});
								if (count) {
									count.textContent = 'Showing ' + shown.toLocaleString() + ' items';
								}
							});
						})();
					</script>
				<?php endif; ?>
			</div>
			<?php
		}
	}

	PSM_Search_Dashboard::init();
}
