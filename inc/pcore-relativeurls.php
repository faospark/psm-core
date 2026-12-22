<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Created by PhpStorm.
 * User: faoro
 * Date: 3/16/2018
 * Time: 9:57 PM
 */
/**
 * Make a URL relative
 */
function root_relative_url($input) {
	if (is_feed() || !is_string($input) || $input === '') {
		return $input;
	}

	$url = parse_url($input);
	if (! isset($url['host'], $url['path'])) {
		return $input;
	}
	$site_url = parse_url(network_home_url());  // falls back to home_url

	if (!isset($url['scheme'])) {
		$url['scheme'] = $site_url['scheme'];
	}
	$hosts_match = $site_url['host'] === $url['host'];
	$schemes_match = $site_url['scheme'] === $url['scheme'];
	$ports_exist = isset($site_url['port'], $url['port']);
	$ports_match = ($ports_exist) ? $site_url['port'] === $url['port'] : true;

	if ($hosts_match && $schemes_match && $ports_match) {
		return wp_make_link_relative($input);
	}
	return $input;
}

/**
 * Compare URL against relative URL
 */
function url_compare($url, $rel) {
	$url = trailingslashit($url);
	$rel = trailingslashit($rel);

	return ((strcasecmp($url, $rel) === 0) || root_relative_url($url) === $rel);
}


/**
 * Hooks a single callback to multiple tags
 */
function add_filters($tags, $function, $priority = 10, $accepted_args = 1) {
	foreach ((array) $tags as $tag) {
		add_filter($tag, $function, $priority, $accepted_args);
	}
}


/**
 * Display error alerts in admin panel
 */
function alerts($errors, $capability = 'activate_plugins') {
	if (! did_action('init')) {
		return add_action('init', function () use ($errors, $capability) {
			alerts($errors, $capability);
		});
	}
	$alert = function ($message) {
		echo '<div class="error"><p>' . $message . '</p></div>';
	};
	if (call_user_func_array('current_user_can', (array) $capability)) {
		add_action('admin_notices', function () use ($alert, $errors) {
			array_map($alert, (array) $errors);
		});
	}
}
add_action('template_redirect', 'Pcore_theme_relativeurls', 9999);
function Pcore_theme_relativeurls() {
	//	if ( is_feed() || get_query_var( 'sitemap' ) || isset( $_GET['sitemap'] ) || isset ( $_POST['cws_links_to'] ) || in_array( $GLOBALS['pagenow'], [ 'wp-login.php', 'wp-register.php' ] ) ) {
	//		return;
	//	}
	if (isset($_GET['sitemap']) || isset($_POST['cws_links_to']) || in_array($GLOBALS['pagenow'], ['wp-login.php', 'wp-register.php']) || (is_admin() && !wp_doing_ajax())) {
		return;
	}

	$filters = [
		'the_permalink',
		'post_link',            // Normal post link
		'post_type_link',       // Custom post type link
		'page_link',            // Page linkenty
		'attachment_link',      // Attachment link
		'get_shortlink',        // Shortlink
		'get_site_icon_url',    // Site icon link
		'wp_get_attachment_url',
		'wp_list_pages',
		'wp_list_categories',
		'post_type_archive_link',    // Post type archive link
		'get_pagenum_link',          // Paginated link
		'get_comments_pagenum_link', // Paginated comment link
		'term_link',   // Term link, including category, tag
		'search_link', // Search link
		'the_author_posts_link',
		'day_link',   // Date archive link
		'month_link',
		'year_link',
		'script_loader_src',
		'style_loader_src',
		'template_directory_uri',
		'theme_file_uri'
	];
	foreach ($filters as $filter) {
		add_filter($filter, 'root_relative_url');
	}
}

// make admin use relative urls for simple sources
add_action('admin_init', 'Pcore_admin_relative', 1);
function Pcore_admin_relative() {
	add_filter('style_loader_src', 'wp_make_link_relative');
	add_filter('script_loader_src', 'wp_make_link_relative');
	add_filter('get_site_icon_url', 'wp_make_link_relative');
}

// Convert same-domain media URLs to root-relative paths when inserted in the Classic Editor.
add_filter('image_send_to_editor', 'pcore_relurl_convert_inserted_media', 20);
add_filter('media_send_to_editor', 'pcore_relurl_convert_inserted_media', 20);
function pcore_relurl_convert_inserted_media($html) {
	return is_string($html) ? pcore_relurl_convert_string($html) : $html;
}

/**
 * Relative URL Scanner & Converter (Tools -> Relative URL Scanner)
 * Scans post_content and post_excerpt for posts and pages, previews matches,
 * and converts selected items to root-relative URLs.
 */
function pcore_relurl_get_domain(): string {
	$default = (string) parse_url( home_url(), PHP_URL_HOST );
	$default = preg_replace( '#^www\.#i', '', $default );
	if ( $default === '' ) {
		$default = 'psm.org.ph';
	}

	$saved = get_option( 'pcore_relurl_domain', $default );
	return pcore_relurl_normalize_domain( is_string( $saved ) ? $saved : $default, $default );
}

function pcore_relurl_normalize_domain( string $input, string $fallback = 'psm.org.ph' ): string {
	$domain = trim( $input );
	$domain = preg_replace( '#^https?://#i', '', $domain );
	$domain = preg_replace( '#^www\.#i', '', $domain );
	$domain = explode( '/', $domain )[0];
	$domain = explode( '?', $domain )[0];
	$domain = explode( '#', $domain )[0];
	$domain = strtolower( trim( $domain ) );

	if ( $domain === '' || ! preg_match( '/^[a-z0-9.-]+$/', $domain ) ) {
		return $fallback;
	}

	return $domain;
}

function pcore_relurl_pattern(): string {
	$quoted = preg_quote( pcore_relurl_get_domain(), '#' );
	return '#https?://(?:www\.)?' . $quoted . '/(?=[^\s"\'<>\#?,/])#i';
}

function pcore_relurl_convert_string( string $text, int &$count = 0 ): string {
	$result = preg_replace( pcore_relurl_pattern(), '/', $text, -1, $count );
	return is_string( $result ) ? $result : $text;
}

function pcore_relurl_find_urls( string $text ): array {
	$matches = [];
	$quoted  = preg_quote( pcore_relurl_get_domain(), '~' );
	if ( preg_match_all( '~https?://(?:www\.)?' . $quoted . '/[^\s"\'<>#?,/][^\s"\'<>#,]*~i', $text, $found ) ) {
		$matches = array_values( array_unique( $found[0] ) );
	}
	return $matches;
}

function pcore_relurl_convert_recursive( $value, int &$count = 0, ?array &$urls = null ) {
	if ( is_string( $value ) ) {
		if ( is_array( $urls ) ) {
			$found = pcore_relurl_find_urls( $value );
			if ( ! empty( $found ) ) {
				$urls = array_merge( $urls, $found );
			}
		}
		$c = 0;
		$converted = pcore_relurl_convert_string( $value, $c );
		$count += $c;
		return $converted;
	}

	if ( is_array( $value ) ) {
		foreach ( $value as $k => $v ) {
			$value[ $k ] = pcore_relurl_convert_recursive( $v, $count, $urls );
		}
		return $value;
	}

	return $value;
}

function pcore_relurl_scan_widgets(): array {
	global $wpdb;

	$option_names = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_name ASC",
			$wpdb->esc_like( 'widget_' ) . '%'
		)
	);

	if ( empty( $option_names ) ) {
		return [];
	}

	$results = [];
	foreach ( $option_names as $option_name ) {
		$value = get_option( $option_name );
		if ( empty( $value ) || ( ! is_string( $value ) && ! is_array( $value ) ) ) {
			continue;
		}

		$count = 0;
		$urls  = [];
		pcore_relurl_convert_recursive( $value, $count, $urls );

		if ( $count === 0 ) {
			continue;
		}

		$results[] = [
			'option_name' => $option_name,
			'count'       => $count,
			'urls'        => array_values( array_unique( $urls ) ),
		];
	}

	return $results;
}

function pcore_relurl_scan_posts(): array {
	global $wpdb;

	$statuses = [ 'publish', 'draft', 'pending', 'private', 'future' ];
	$status_placeholders = implode( ', ', array_fill( 0, count( $statuses ), '%s' ) );

	$domain = pcore_relurl_get_domain();
	$like   = '%' . $wpdb->esc_like( $domain ) . '%';

	$sql = $wpdb->prepare(
		"SELECT ID, post_title, post_type, post_status, post_content, post_excerpt
		 FROM {$wpdb->posts}
		 WHERE post_type IN ('post', 'page')
		   AND post_status IN ($status_placeholders)
		   AND ( post_content LIKE %s OR post_excerpt LIKE %s )
		 ORDER BY post_type ASC, ID ASC",
		array_merge( $statuses, [ $like, $like ] )
	);

	$rows = $wpdb->get_results( $sql );
	if ( empty( $rows ) ) {
		return [];
	}

	$results = [];
	foreach ( $rows as $row ) {
		$content_count = 0;
		$excerpt_count = 0;
		pcore_relurl_convert_string( (string) $row->post_content, $content_count );
		pcore_relurl_convert_string( (string) $row->post_excerpt, $excerpt_count );

		if ( $content_count === 0 && $excerpt_count === 0 ) {
			continue;
		}

		$results[] = [
			'id'            => (int) $row->ID,
			'title'         => $row->post_title !== '' ? $row->post_title : '(no title)',
			'type'          => $row->post_type,
			'status'        => $row->post_status,
			'content_count' => $content_count,
			'excerpt_count' => $excerpt_count,
			'urls'          => array_values(
				array_unique(
					array_merge(
						pcore_relurl_find_urls( (string) $row->post_content ),
						pcore_relurl_find_urls( (string) $row->post_excerpt )
					)
				)
			),
		];
	}

	return $results;
}

add_action( 'admin_menu', 'pcore_relurl_register_admin_page', 20 );
function pcore_relurl_register_admin_page(): void {
	add_submenu_page(
		'pcore-dashboard',
		__( 'Relative URL Scanner', 'psm-core' ),
		__( 'Relative URLs', 'psm-core' ),
		'manage_options',
		'pcore-relative-url-scanner',
		'pcore_relurl_render_admin_page'
	);
}

function pcore_relurl_render_admin_page(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to access this page.', 'psm-core' ) );
	}

	global $wpdb;
	$notice = '';

	if ( isset( $_POST['pcore_relurl_save_domain'] ) ) {
		check_admin_referer( 'pcore_relurl_domain_action', 'pcore_relurl_domain_nonce' );
		$raw_domain = isset( $_POST['pcore_relurl_domain'] ) ? sanitize_text_field( wp_unslash( $_POST['pcore_relurl_domain'] ) ) : '';
		$normalized = pcore_relurl_normalize_domain( $raw_domain, pcore_relurl_get_domain() );
		update_option( 'pcore_relurl_domain', $normalized );
		$notice = sprintf(
			/* translators: %s: saved domain */
			esc_html__( 'Target domain updated to %s.', 'psm-core' ),
			$normalized
		);
	}

	if ( isset( $_POST['pcore_relurl_execute'] ) ) {
		check_admin_referer( 'pcore_relurl_execute_action', 'pcore_relurl_nonce' );

		$raw_ids = isset( $_POST['post_ids'] ) ? (array) wp_unslash( $_POST['post_ids'] ) : [];
		$post_ids = array_values( array_filter( array_map( 'absint', $raw_ids ) ) );

		$raw_widgets    = isset( $_POST['widget_options'] ) ? (array) wp_unslash( $_POST['widget_options'] ) : [];
		$widget_options = array_values( array_filter( array_map( 'sanitize_key', $raw_widgets ) ) );

		$updated_posts      = 0;
		$updated_widgets    = 0;
		$total_replacements = 0;

		foreach ( $post_ids as $post_id ) {
			$post = get_post( $post_id );
			if ( ! $post || ! in_array( $post->post_type, [ 'post', 'page' ], true ) ) {
				continue;
			}

			$c_count = 0;
			$e_count = 0;
			$new_content = pcore_relurl_convert_string( (string) $post->post_content, $c_count );
			$new_excerpt = pcore_relurl_convert_string( (string) $post->post_excerpt, $e_count );

			if ( $c_count === 0 && $e_count === 0 ) {
				continue;
			}

			$updated = $wpdb->update(
				$wpdb->posts,
				[
					'post_content' => $new_content,
					'post_excerpt' => $new_excerpt,
				],
				[ 'ID' => $post_id ],
				[ '%s', '%s' ],
				[ '%d' ]
			);

			if ( $updated !== false ) {
				clean_post_cache( $post_id );
				$updated_posts++;
				$total_replacements += $c_count + $e_count;
			}
		}

		foreach ( $widget_options as $option_name ) {
			if ( strpos( $option_name, 'widget_' ) !== 0 ) {
				continue;
			}

			$value = get_option( $option_name );
			if ( empty( $value ) || ( ! is_string( $value ) && ! is_array( $value ) ) ) {
				continue;
			}

			$w_count   = 0;
			$new_value = pcore_relurl_convert_recursive( $value, $w_count );

			if ( $w_count === 0 ) {
				continue;
			}

			if ( update_option( $option_name, $new_value ) ) {
				$updated_widgets++;
				$total_replacements += $w_count;
			}
		}

		$notice = sprintf(
			/* translators: 1: number of updated posts, 2: number of updated widget options, 3: number of replaced URLs */
			esc_html__( 'Updated %1$d post(s)/page(s) and %2$d widget option(s); converted %3$d URL(s) to relative paths.', 'psm-core' ),
			$updated_posts,
			$updated_widgets,
			$total_replacements
		);
	}

	$scanned = true;
	if ( isset( $_POST['pcore_relurl_scan'] ) ) {
		check_admin_referer( 'pcore_relurl_scan_action', 'pcore_relurl_scan_nonce' );
	}
	$items   = pcore_relurl_scan_posts();
	$widgets = pcore_relurl_scan_widgets();
	$target_domain = pcore_relurl_get_domain();
	?>
	<style>
		.psm-rel { max-width: 1120px; margin: 16px 0 32px; color: var(--psm-text, #c9d1d9); }
		.psm-rel-head { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: 12px; margin-bottom: 16px; }
		.psm-rel-head h1 { margin: 0 0 6px; padding: 0; color: var(--psm-text-strong, #f0f4f8); font-size: 22px; font-weight: 600; line-height: 1.3; }
		.psm-rel-subhead { margin: 0; max-width: 72ch; font-size: 13px; color: var(--psm-text-muted, #9eb0bc); }
		.psm-rel-toolbar {
			display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px;
			padding: 14px 16px; margin-bottom: 18px;
			background: var(--psm-bg-surface, #171d26);
			border: 1px solid var(--psm-border, #242e3b);
			border-radius: 8px;
		}
		.psm-rel-toolbar form { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin: 0; }
		.psm-rel-toolbar label { font-size: 13px; font-weight: 600; color: var(--psm-text-strong, #f0f4f8); }
		.psm-rel-toolbar input.regular-text { max-width: 240px; padding: 5px 10px; }
		.psm-rel-empty {
			padding: 14px 18px; margin: 16px 0;
			background: var(--psm-bg-surface, #171d26);
			border: 1px solid var(--psm-border, #242e3b);
			border-left: 3px solid var(--psm-accent, #38bdf8);
			border-radius: 8px;
			font-size: 13px; color: var(--psm-text-strong, #f0f4f8);
		}
		.psm-rel-empty p { margin: 0; }
		.psm-rel-section { margin-top: 22px; }
		.psm-rel-section h2 { margin: 0 0 6px; font-size: 15px; font-weight: 600; color: var(--psm-text-strong, #f0f4f8); }
		.psm-rel-section > p { margin: 0 0 10px; font-size: 13px; color: var(--psm-text-muted, #9eb0bc); }
		.psm-rel-table-wrap { overflow-x: auto; border: 1px solid var(--psm-border, #242e3b); border-radius: 8px; background: var(--psm-bg-surface, #171d26); }
		.psm-rel-table { width: 100%; border-collapse: collapse; }
		.psm-rel-table th, .psm-rel-table td { padding: 10px 14px; text-align: left; border-bottom: 1px solid var(--psm-border, #242e3b); font-size: 13px; vertical-align: top; }
		.psm-rel-table thead th, .psm-rel-table thead td {
			font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: .04em;
			color: var(--psm-text-muted, #9eb0bc);
			background: var(--psm-bg-elevated, #1d2530);
			vertical-align: middle;
		}
		.psm-rel-table tbody tr:last-child th, .psm-rel-table tbody tr:last-child td { border-bottom: 0; }
		.psm-rel-table tbody tr:nth-child(even) { background: rgba(255,255,255,.018); }
		.psm-rel-table tbody tr:hover { background: var(--psm-bg-elevated, #1d2530); }
		.psm-rel-table .is-num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
		.psm-rel-table .check-column { width: 38px; text-align: center; padding: 10px 8px; }
		.psm-rel-pill {
			display: inline-block; padding: 2px 8px; border-radius: 999px;
			font-size: 11px; font-weight: 600;
			background: var(--psm-bg-elevated, #1d2530);
			color: var(--psm-accent, #38bdf8);
		}
		.psm-rel-urls { margin: 0; padding: 0; list-style: none; display: flex; flex-direction: column; gap: 4px; font-size: 12px; }
		.psm-rel-submit { margin-top: 16px; }
	</style>

	<div class="wrap psm-rel">
		<div class="psm-rel-head">
			<div>
				<h1><?php esc_html_e( 'Relative URL Scanner', 'psm-core' ); ?></h1>
				<p class="psm-rel-subhead">
					<?php
					echo esc_html(
						sprintf(
							/* translators: %s: target domain */
							__( 'Scans post content, excerpt (posts and pages), and widgets containing absolute %s URLs so you can review and convert them to root-relative paths.', 'psm-core' ),
							$target_domain
						)
					);
					?>
				</p>
			</div>
			<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=pcore-dashboard' ) ); ?>">
				&larr; <?php esc_html_e( 'Back to Quick Actions', 'psm-core' ); ?>
			</a>
		</div>

		<?php if ( $notice !== '' ) : ?>
			<div class="notice notice-success is-dismissible"><p><?php echo esc_html( $notice ); ?></p></div>
		<?php endif; ?>

		<div class="psm-rel-toolbar">
			<form method="post">
				<?php wp_nonce_field( 'pcore_relurl_domain_action', 'pcore_relurl_domain_nonce' ); ?>
				<label for="pcore-relurl-domain"><?php esc_html_e( 'Target domain:', 'psm-core' ); ?></label>
				<input type="text" id="pcore-relurl-domain" name="pcore_relurl_domain" value="<?php echo esc_attr( $target_domain ); ?>" placeholder="psm.org.ph" class="regular-text" />
				<button type="submit" name="pcore_relurl_save_domain" class="button">
					<?php esc_html_e( 'Save Domain', 'psm-core' ); ?>
				</button>
			</form>

			<form method="post">
				<?php wp_nonce_field( 'pcore_relurl_scan_action', 'pcore_relurl_scan_nonce' ); ?>
				<button type="submit" name="pcore_relurl_scan" class="button button-primary">
					<?php esc_html_e( 'Re-analyze Posts, Pages & Widgets', 'psm-core' ); ?>
				</button>
			</form>
		</div>

		<?php if ( $scanned ) : ?>
			<?php if ( empty( $items ) && empty( $widgets ) ) : ?>
				<div class="psm-rel-empty">
					<p>
						<?php
						echo esc_html(
							sprintf(
								/* translators: %s: target domain */
								__( 'No absolute %s URLs found in post content, excerpt, or widgets.', 'psm-core' ),
								$target_domain
							)
						);
						?>
					</p>
				</div>
			<?php else : ?>
				<form method="post">
					<?php wp_nonce_field( 'pcore_relurl_execute_action', 'pcore_relurl_nonce' ); ?>
					<?php if ( ! empty( $items ) ) : ?>
					<section class="psm-rel-section">
						<h2><?php esc_html_e( 'Posts & Pages', 'psm-core' ); ?></h2>
						<p>
							<?php
							echo esc_html(
								sprintf(
									/* translators: %1$d: number of matching posts/pages, %2$s: target domain */
									__( 'Found %1$d post(s)/page(s) with absolute %2$s URLs.', 'psm-core' ),
									count( $items ),
									$target_domain
								)
							);
							?>
						</p>
						<div class="psm-rel-table-wrap">
							<table class="psm-rel-table">
								<thead>
									<tr>
										<td class="check-column">
											<input type="checkbox" id="pcore-relurl-select-all" checked />
										</td>
										<th class="is-num"><?php esc_html_e( 'ID', 'psm-core' ); ?></th>
										<th><?php esc_html_e( 'Title', 'psm-core' ); ?></th>
										<th><?php esc_html_e( 'Type', 'psm-core' ); ?></th>
										<th><?php esc_html_e( 'Status', 'psm-core' ); ?></th>
										<th class="is-num"><?php esc_html_e( 'Content', 'psm-core' ); ?></th>
										<th class="is-num"><?php esc_html_e( 'Excerpt', 'psm-core' ); ?></th>
										<th><?php esc_html_e( 'Matched URLs', 'psm-core' ); ?></th>
									</tr>
								</thead>
								<tbody>
									<?php foreach ( $items as $item ) : ?>
										<tr>
											<th scope="row" class="check-column">
												<input type="checkbox" name="post_ids[]" value="<?php echo esc_attr( (string) $item['id'] ); ?>" checked />
											</th>
											<td class="is-num"><?php echo esc_html( (string) $item['id'] ); ?></td>
											<td>
												<a href="<?php echo esc_url( get_edit_post_link( $item['id'] ) ?? '' ); ?>" target="_blank" rel="noopener noreferrer">
													<?php echo esc_html( $item['title'] ); ?>
												</a>
											</td>
											<td><span class="psm-rel-pill"><?php echo esc_html( $item['type'] ); ?></span></td>
											<td><?php echo esc_html( $item['status'] ); ?></td>
											<td class="is-num"><?php echo esc_html( (string) $item['content_count'] ); ?></td>
											<td class="is-num"><?php echo esc_html( (string) $item['excerpt_count'] ); ?></td>
											<td>
												<ul class="psm-rel-urls">
													<?php foreach ( array_slice( $item['urls'], 0, 5 ) as $url ) : ?>
														<li><code><?php echo esc_html( $url ); ?></code> &rarr; <code><?php echo esc_html( pcore_relurl_convert_string( $url ) ); ?></code></li>
													<?php endforeach; ?>
													<?php if ( count( $item['urls'] ) > 5 ) : ?>
														<li><em><?php echo esc_html( sprintf( __( '…and %d more', 'psm-core' ), count( $item['urls'] ) - 5 ) ); ?></em></li>
													<?php endif; ?>
												</ul>
											</td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
						</div>
					</section>
					<?php endif; ?>

					<?php if ( ! empty( $widgets ) ) : ?>
					<section class="psm-rel-section">
						<h2><?php esc_html_e( 'Widgets', 'psm-core' ); ?></h2>
						<p>
							<?php
							echo esc_html(
								sprintf(
									/* translators: %1$d: number of matching widget options, %2$s: target domain */
									__( 'Found %1$d widget option(s) with absolute %2$s URLs.', 'psm-core' ),
									count( $widgets ),
									$target_domain
								)
							);
							?>
						</p>
						<div class="psm-rel-table-wrap">
							<table class="psm-rel-table">
								<thead>
									<tr>
										<td class="check-column">
											<input type="checkbox" id="pcore-relurl-select-all-widgets" checked />
										</td>
										<th><?php esc_html_e( 'Option Name', 'psm-core' ); ?></th>
										<th class="is-num"><?php esc_html_e( 'Matches', 'psm-core' ); ?></th>
										<th><?php esc_html_e( 'Matched URLs', 'psm-core' ); ?></th>
									</tr>
								</thead>
								<tbody>
									<?php foreach ( $widgets as $widget ) : ?>
										<tr>
											<th scope="row" class="check-column">
												<input type="checkbox" name="widget_options[]" value="<?php echo esc_attr( $widget['option_name'] ); ?>" checked />
											</th>
											<td><code><?php echo esc_html( $widget['option_name'] ); ?></code></td>
											<td class="is-num"><?php echo esc_html( (string) $widget['count'] ); ?></td>
											<td>
												<ul class="psm-rel-urls">
													<?php foreach ( array_slice( $widget['urls'], 0, 5 ) as $url ) : ?>
														<li><code><?php echo esc_html( $url ); ?></code> &rarr; <code><?php echo esc_html( pcore_relurl_convert_string( $url ) ); ?></code></li>
													<?php endforeach; ?>
													<?php if ( count( $widget['urls'] ) > 5 ) : ?>
														<li><em><?php echo esc_html( sprintf( __( '…and %d more', 'psm-core' ), count( $widget['urls'] ) - 5 ) ); ?></em></li>
													<?php endif; ?>
												</ul>
											</td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
						</div>
					</section>
					<?php endif; ?>

					<p class="psm-rel-submit">
						<button type="submit" name="pcore_relurl_execute" class="button button-primary">
							<?php esc_html_e( 'Convert Selected to Relative URLs', 'psm-core' ); ?>
						</button>
					</p>
				</form>
				<script>
					(function () {
						var selectAll = document.getElementById('pcore-relurl-select-all');
						if (selectAll) {
							selectAll.addEventListener('change', function () {
								var boxes = document.querySelectorAll('input[name="post_ids[]"]');
								for (var i = 0; i < boxes.length; i++) {
									boxes[i].checked = selectAll.checked;
								}
							});
						}
						var selectAllWidgets = document.getElementById('pcore-relurl-select-all-widgets');
						if (selectAllWidgets) {
							selectAllWidgets.addEventListener('change', function () {
								var boxes = document.querySelectorAll('input[name="widget_options[]"]');
								for (var i = 0; i < boxes.length; i++) {
									boxes[i].checked = selectAllWidgets.checked;
								}
							});
						}
					})();
				</script>
			<?php endif; ?>
		<?php endif; ?>
	</div>
	<?php
}
