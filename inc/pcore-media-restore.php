<?php
/**
 * Media Restore — scan uploads folder and re-register missing images in the Media Library.
 *
 * @package psm-core
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_menu', 'pcore_media_restore_register_menu' );
add_action( 'wp_ajax_pcore_media_restore_batch_import', 'pcore_media_restore_ajax_batch_import' );
add_action( 'wp_ajax_pcore_media_restore_batch_delete_webp', 'pcore_media_restore_ajax_batch_delete_webp' );
add_action( 'wp_ajax_pcore_media_restore_batch_delete_junk', 'pcore_media_restore_ajax_batch_delete_junk' );

function pcore_media_restore_ajax_batch_import(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => 'Permission denied.' ), 403 );
	}
	check_ajax_referer( 'pcore_media_restore_action', 'nonce' );

	$files = isset( $_POST['files'] ) && is_array( $_POST['files'] ) ? $_POST['files'] : array();
	$res   = pcore_media_restore_import_files( $files );
	wp_send_json_success( $res );
}

function pcore_media_restore_ajax_batch_delete_webp(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => 'Permission denied.' ), 403 );
	}
	check_ajax_referer( 'pcore_dup_webp_action', 'nonce' );

	$files = isset( $_POST['files'] ) && is_array( $_POST['files'] ) ? $_POST['files'] : array();
	$res   = pcore_media_restore_delete_webp( $files );
	wp_send_json_success( $res );
}

function pcore_media_restore_ajax_batch_delete_junk(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => 'Permission denied.' ), 403 );
	}
	check_ajax_referer( 'pcore_junk_action', 'nonce' );

	$files = isset( $_POST['files'] ) && is_array( $_POST['files'] ) ? $_POST['files'] : array();
	$res   = pcore_media_restore_delete_junk( $files );
	wp_send_json_success( $res );
}

function pcore_media_restore_register_menu(): void {
	add_submenu_page(
		'pcore-dashboard',
		__( 'Fix Media', 'psm-core' ),
		__( 'Fix Media', 'psm-core' ),
		'manage_options',
		'pcore-media-restore',
		'pcore_media_restore_render_page'
	);
}

/**
 * Scan uploads directory for image files missing from wp_postmeta (_wp_attached_file).
 *
 * @param string $subdir Optional relative subfolder (e.g. "2020/07").
 * @return array<int, array<string, mixed>>
 */
function pcore_media_restore_scan( string $subdir = '' ): array {
	global $wpdb;

	$upload_dir = wp_upload_dir();
	$basedir    = wp_normalize_path( realpath( $upload_dir['basedir'] ) ?: $upload_dir['basedir'] );
	$baseurl    = untrailingslashit( $upload_dir['baseurl'] );

	$target = $basedir;
	$subdir = trim( str_replace( '\\', '/', $subdir ), '/' );
	if ( '' !== $subdir ) {
		if ( str_contains( $subdir, '..' ) ) {
			return array();
		}
		$candidate = realpath( $basedir . '/' . $subdir );
		if ( false === $candidate ) {
			return array();
		}
		$candidate = wp_normalize_path( $candidate );
		if ( ! str_starts_with( $candidate, $basedir . '/' ) && $candidate !== $basedir ) {
			return array();
		}
		$target = $candidate;
	}

	if ( ! is_dir( $target ) ) {
		return array();
	}

	$existing_rows = $wpdb->get_results(
		"SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE meta_key IN ('_wp_attached_file', '_wp_attachment_metadata')"
	);
	$by_post = array();
	foreach ( $existing_rows as $row ) {
		$by_post[ (int) $row->post_id ][ (string) $row->meta_key ] = (string) $row->meta_value;
	}

	$existing       = array();
	$basedir_prefix = trailingslashit( $basedir );
	foreach ( $by_post as $meta_map ) {
		$dir = '';
		if ( ! empty( $meta_map['_wp_attached_file'] ) ) {
			$rel = wp_normalize_path( $meta_map['_wp_attached_file'] );
			if ( str_starts_with( $rel, $basedir_prefix ) ) {
				$rel = substr( $rel, strlen( $basedir_prefix ) );
			}
			$rel = ltrim( $rel, '/' );
			if ( '' !== $rel ) {
				$existing[ $rel ] = true;
				$d                = dirname( $rel );
				$dir              = '.' === $d ? '' : $d;
			}
		}

		if ( ! empty( $meta_map['_wp_attachment_metadata'] ) ) {
			$meta = maybe_unserialize( $meta_map['_wp_attachment_metadata'] );
			if ( is_array( $meta ) ) {
				if ( ! empty( $meta['file'] ) ) {
					$mf = wp_normalize_path( (string) $meta['file'] );
					if ( str_starts_with( $mf, $basedir_prefix ) ) {
						$mf = substr( $mf, strlen( $basedir_prefix ) );
					}
					$mf = ltrim( $mf, '/' );
					if ( '' !== $mf ) {
						$existing[ $mf ] = true;
						if ( '' === $dir ) {
							$d   = dirname( $mf );
							$dir = '.' === $d ? '' : $d;
						}
					}
				}
				if ( ! empty( $meta['original_image'] ) ) {
					$orig = ltrim( wp_normalize_path( (string) $meta['original_image'] ), '/' );
					$existing[ ( '' !== $dir ? $dir . '/' : '' ) . $orig ] = true;
				}
				if ( ! empty( $meta['sizes'] ) && is_array( $meta['sizes'] ) ) {
					foreach ( $meta['sizes'] as $size_data ) {
						if ( is_array( $size_data ) && ! empty( $size_data['file'] ) ) {
							$sf = ltrim( wp_normalize_path( (string) $size_data['file'] ), '/' );
							$existing[ ( '' !== $dir ? $dir . '/' : '' ) . $sf ] = true;
						}
					}
				}
			}
		}
	}

	$allowed_exts = array( 'jpg', 'jpeg', 'png', 'gif', 'svg' );
	$missing      = array();

	$iterator = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( $target, FilesystemIterator::SKIP_DOTS )
	);

	foreach ( $iterator as $file ) {
		if ( ! $file->isFile() ) {
			continue;
		}
		$ext = strtolower( $file->getExtension() );
		if ( ! in_array( $ext, $allowed_exts, true ) ) {
			continue;
		}
		$filename = $file->getFilename();
		// Skip WordPress-generated resized thumbnails like foo-150x150.png and .bk. backup images
		if ( preg_match( '/-\d+x\d+\.(jpe?g|png|gif|webp|avif)$/i', $filename ) || preg_match( '/\.bk\./i', $filename ) ) {
			continue;
		}

		$full_path = wp_normalize_path( $file->getPathname() );
		$rel_path  = ltrim( substr( $full_path, strlen( $basedir ) ), '/' );

		if ( isset( $existing[ $rel_path ] ) ) {
			continue;
		}

		$missing[] = array(
			'rel_path' => $rel_path,
			'url'      => $baseurl . '/' . str_replace( '%2F', '/', rawurlencode( $rel_path ) ),
			'size'     => $file->getSize(),
			'mtime'    => $file->getMTime(),
			'ext'      => strtoupper( $ext ),
		);
	}

	usort(
		$missing,
		static function ( array $a, array $b ): int {
			return strcmp( $a['rel_path'], $b['rel_path'] );
		}
	);

	return $missing;
}

/**
 * Scan selected folder for .webp files that have a matching non-webp sibling in the same directory.
 * Matches both "image.webp" (sibling "image.jpg|png|...") and "image.jpg.webp" (sibling "image.jpg").
 *
 * @param string $subdir Relative subfolder (e.g. "2020").
 * @return array<int, array<string, mixed>>
 */
function pcore_media_restore_scan_dup_webp( string $subdir = '' ): array {
	$upload_dir = wp_upload_dir();
	$basedir    = wp_normalize_path( realpath( $upload_dir['basedir'] ) ?: $upload_dir['basedir'] );

	$target = $basedir;
	$subdir = trim( str_replace( '\\', '/', $subdir ), '/' );
	if ( '' !== $subdir ) {
		if ( str_contains( $subdir, '..' ) ) {
			return array();
		}
		$candidate = realpath( $basedir . '/' . $subdir );
		if ( false === $candidate ) {
			return array();
		}
		$candidate = wp_normalize_path( $candidate );
		if ( ! str_starts_with( $candidate, $basedir . '/' ) && $candidate !== $basedir ) {
			return array();
		}
		$target = $candidate;
	}

	if ( ! is_dir( $target ) ) {
		return array();
	}

	$sibling_exts = array( 'jpg', 'jpeg', 'png', 'gif', 'avif' );
	$duplicates   = array();

	$iterator = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( $target, FilesystemIterator::SKIP_DOTS )
	);

	foreach ( $iterator as $file ) {
		if ( ! $file->isFile() ) {
			continue;
		}
		if ( 'webp' !== strtolower( $file->getExtension() ) ) {
			continue;
		}

		$full_path = wp_normalize_path( $file->getPathname() );
		$dir       = dirname( $full_path );
		$filename  = $file->getFilename();
		$stem      = substr( $filename, 0, -5 ); // strip ".webp"

		$matched_sibling = '';
		// Case 1: "image.jpg.webp" -> sibling "image.jpg"
		if ( file_exists( $dir . '/' . $stem ) && is_file( $dir . '/' . $stem ) ) {
			$matched_sibling = $stem;
		} else {
			// Case 2: "image.webp" -> sibling "image.jpg|png|..."
			foreach ( $sibling_exts as $ext ) {
				if ( file_exists( $dir . '/' . $stem . '.' . $ext ) ) {
					$matched_sibling = $stem . '.' . $ext;
					break;
				}
				$upper = strtoupper( $ext );
				if ( file_exists( $dir . '/' . $stem . '.' . $upper ) ) {
					$matched_sibling = $stem . '.' . $upper;
					break;
				}
			}
		}

		if ( '' === $matched_sibling ) {
			continue;
		}

		$rel_path     = ltrim( substr( $full_path, strlen( $basedir ) ), '/' );
		$duplicates[] = array(
			'rel_path' => $rel_path,
			'sibling'  => $matched_sibling,
			'size'     => $file->getSize(),
		);
	}

	usort(
		$duplicates,
		static function ( array $a, array $b ): int {
			return strcmp( $a['rel_path'], $b['rel_path'] );
		}
	);

	return $duplicates;
}

/**
 * Safely delete selected duplicate .webp files (only if a non-webp sibling exists).
 *
 * @param array<int, string> $rel_paths Relative paths under uploads basedir.
 * @return array{deleted:int, skipped:int, errors:array<int, string>}
 */
function pcore_media_restore_delete_webp( array $rel_paths ): array {
	$upload_dir   = wp_upload_dir();
	$basedir      = wp_normalize_path( realpath( $upload_dir['basedir'] ) ?: $upload_dir['basedir'] );
	$sibling_exts = array( 'jpg', 'jpeg', 'png', 'gif', 'avif' );

	$result = array(
		'deleted' => 0,
		'skipped' => 0,
		'errors'  => array(),
	);

	foreach ( $rel_paths as $raw_rel ) {
		$rel_path = ltrim( str_replace( '\\', '/', sanitize_text_field( wp_unslash( $raw_rel ) ) ), '/' );
		if ( '' === $rel_path || str_contains( $rel_path, '..' ) ) {
			$result['skipped']++;
			continue;
		}

		$full_path = realpath( $basedir . '/' . $rel_path );
		if ( false === $full_path ) {
			$result['errors'][] = sprintf( 'Missing on disk: %s', $rel_path );
			continue;
		}
		$full_path = wp_normalize_path( $full_path );
		if ( ! str_starts_with( $full_path, $basedir . '/' ) ) {
			$result['skipped']++;
			continue;
		}
		if ( 'webp' !== strtolower( pathinfo( $full_path, PATHINFO_EXTENSION ) ) ) {
			$result['skipped']++;
			continue;
		}

		$dir  = dirname( $full_path );
		$stem = substr( basename( $full_path ), 0, -5 );

		$has_sibling = file_exists( $dir . '/' . $stem ) && is_file( $dir . '/' . $stem );
		if ( ! $has_sibling ) {
			foreach ( $sibling_exts as $ext ) {
				if ( file_exists( $dir . '/' . $stem . '.' . $ext ) || file_exists( $dir . '/' . $stem . '.' . strtoupper( $ext ) ) ) {
					$has_sibling = true;
					break;
				}
			}
		}

		if ( ! $has_sibling ) {
			$result['skipped']++;
			continue;
		}

		wp_delete_file( $full_path );
		if ( file_exists( $full_path ) ) {
			$result['errors'][] = sprintf( 'Could not delete: %s', $rel_path );
		} else {
			$result['deleted']++;
		}
	}

	return $result;
}

/**
 * Find already-imported Media Library attachments whose post_date (YYYY-MM) does not match their YYYY/MM/ folder.
 *
 * @param string $scope Optional "YYYY" or "YYYY/MM" filter; empty string scans all attachments.
 * @return array{mismatched: array<int, array<string, mixed>>, matched: int}
 */
function pcore_media_restore_find_mismatched_dates( string $scope = '' ): array {
	global $wpdb;

	$mismatched = array();
	$matched    = 0;

	if ( '' !== $scope ) {
		if ( ! preg_match( '/^\d{4}(?:\/\d{2})?$/', $scope ) ) {
			return array(
				'mismatched' => array(),
				'matched'    => 0,
			);
		}
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.ID, p.post_date, pm.meta_value AS rel_path
				 FROM {$wpdb->posts} p
				 INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = '_wp_attached_file'
				 WHERE p.post_type = 'attachment' AND pm.meta_value LIKE %s",
				'%' . $wpdb->esc_like( $scope . '/' ) . '%'
			)
		);
	} else {
		$rows = $wpdb->get_results(
			"SELECT p.ID, p.post_date, pm.meta_value AS rel_path
			 FROM {$wpdb->posts} p
			 INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = '_wp_attached_file'
			 WHERE p.post_type = 'attachment'"
		);
	}

	foreach ( $rows as $row ) {
		$raw_path = wp_normalize_path( (string) $row->rel_path );
		$rel_path = ltrim( $raw_path, '/' );

		if ( ! preg_match( '#(?:^|/)(\d{4})/(\d{2})/#', $rel_path, $dm ) ) {
			continue;
		}

		$folder_year  = (int) $dm[1];
		$folder_month = max( 1, min( 12, (int) $dm[2] ) );
		$target_ym    = sprintf( '%04d-%02d', $folder_year, $folder_month );

		if ( substr( (string) $row->post_date, 0, 7 ) === $target_ym ) {
			$matched++;
			continue;
		}

		$mismatched[] = array(
			'ID'        => (int) $row->ID,
			'post_date' => (string) $row->post_date,
			'raw_path'  => $raw_path,
			'rel_path'  => $rel_path,
			'target_ym' => $target_ym,
		);
	}

	return array(
		'mismatched' => $mismatched,
		'matched'    => $matched,
	);
}

/**
 * Scan uploads directory for unwanted or safe-to-delete files (junk, empty, unexpected executables/archives).
 *
 * @param string $subdir Optional relative subfolder (e.g. "2020").
 * @return array<int, array<string, mixed>>
 */
function pcore_media_restore_scan_junk( string $subdir = '' ): array {
	$upload_dir = wp_upload_dir();
	$basedir    = wp_normalize_path( realpath( $upload_dir['basedir'] ) ?: $upload_dir['basedir'] );

	$target = $basedir;
	$subdir = trim( str_replace( '\\', '/', $subdir ), '/' );
	if ( '' !== $subdir ) {
		if ( str_contains( $subdir, '..' ) ) {
			return array();
		}
		$candidate = realpath( $basedir . '/' . $subdir );
		if ( false === $candidate ) {
			return array();
		}
		$candidate = wp_normalize_path( $candidate );
		if ( ! str_starts_with( $candidate, $basedir . '/' ) && $candidate !== $basedir ) {
			return array();
		}
		$target = $candidate;
	}

	if ( ! is_dir( $target ) ) {
		return array();
	}

	$junk_names = array( '.ds_store', 'thumbs.db', 'desktop.ini', 'error_log', 'debug.log' );
	$junk_exts  = array( 'tmp', 'bak', 'orig', 'swp', 'old', 'log' );
	$unexp_exts = array( 'php', 'phtml', 'php5', 'phar', 'exe', 'sh', 'bat', 'cmd', 'sql', 'zip', 'tar', 'gz', 'rar', '7z' );
	$found      = array();

	$iterator = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( $target, FilesystemIterator::SKIP_DOTS )
	);

	foreach ( $iterator as $file ) {
		if ( ! $file->isFile() ) {
			continue;
		}
		$filename = $file->getFilename();
		$lower    = strtolower( $filename );
		$ext      = strtolower( $file->getExtension() );
		$size     = $file->getSize();

		$reason = '';
		if ( preg_match( '/\.bk\./i', $filename ) ) {
			$orig_name = (string) preg_replace( '/\.bk\./i', '.', $filename, 1 );
			$orig_path = dirname( $file->getPathname() ) . '/' . $orig_name;
			$reason    = ( $orig_name !== $filename && file_exists( $orig_path ) && is_file( $orig_path ) )
				? 'BACKUP (safe)'
				: 'BACKUP (no original)';
		} elseif ( in_array( $lower, $junk_names, true ) || str_starts_with( $filename, '._' ) || in_array( $ext, $junk_exts, true ) ) {
			$reason = 'JUNK';
		} elseif ( 0 === $size ) {
			$reason = 'EMPTY';
		} elseif ( in_array( $ext, $unexp_exts, true ) ) {
			$reason = 'UNEXPECTED';
		}

		if ( '' === $reason ) {
			continue;
		}

		$full_path = wp_normalize_path( $file->getPathname() );
		$rel_path  = ltrim( substr( $full_path, strlen( $basedir ) ), '/' );

		$found[] = array(
			'rel_path' => $rel_path,
			'reason'   => $reason,
			'size'     => $size,
			'mtime'    => $file->getMTime(),
		);
	}

	usort(
		$found,
		static function ( array $a, array $b ): int {
			return strcmp( $a['rel_path'], $b['rel_path'] );
		}
	);

	return $found;
}

/**
 * Safely delete selected junk/unwanted files inside uploads basedir.
 *
 * @param array<int, string> $rel_paths Relative paths under uploads basedir.
 * @return array{deleted:int, skipped:int, errors:array<int, string>}
 */
function pcore_media_restore_delete_junk( array $rel_paths ): array {
	$upload_dir = wp_upload_dir();
	$basedir    = wp_normalize_path( realpath( $upload_dir['basedir'] ) ?: $upload_dir['basedir'] );

	$result = array(
		'deleted' => 0,
		'skipped' => 0,
		'errors'  => array(),
	);

	foreach ( $rel_paths as $raw_rel ) {
		$rel_path = ltrim( str_replace( '\\', '/', sanitize_text_field( wp_unslash( $raw_rel ) ) ), '/' );
		if ( '' === $rel_path || str_contains( $rel_path, '..' ) ) {
			$result['skipped']++;
			continue;
		}

		$full_path = realpath( $basedir . '/' . $rel_path );
		if ( false === $full_path || ! is_file( $full_path ) ) {
			$result['errors'][] = sprintf( 'Missing on disk: %s', $rel_path );
			continue;
		}
		$full_path = wp_normalize_path( $full_path );
		if ( ! str_starts_with( $full_path, $basedir . '/' ) ) {
			$result['skipped']++;
			continue;
		}

		// Safety guard: never delete a *.bk.* backup if its original sibling is missing
		$bn = basename( $full_path );
		if ( preg_match( '/\.bk\./i', $bn ) ) {
			$orig_name = (string) preg_replace( '/\.bk\./i', '.', $bn, 1 );
			$orig_path = dirname( $full_path ) . '/' . $orig_name;
			if ( $orig_name === $bn || ! file_exists( $orig_path ) || ! is_file( $orig_path ) ) {
				$result['skipped']++;
				continue;
			}
		}

		wp_delete_file( $full_path );
		if ( file_exists( $full_path ) ) {
			$result['errors'][] = sprintf( 'Could not delete: %s', $rel_path );
		} else {
			$result['deleted']++;
		}
	}

	return $result;
}

/**
 * Fix post_date / post_date_gmt on existing attachments whose date (YYYY-MM) doesn't match their upload folder.
 *
 * @param string $scope Optional "YYYY" or "YYYY/MM" filter; empty string fixes all attachments.
 * @return array{updated:int, skipped:int}
 */
function pcore_media_restore_fix_dates( string $scope = '' ): array {
	global $wpdb;

	$found  = pcore_media_restore_find_mismatched_dates( $scope );
	$result = array(
		'updated' => 0,
		'skipped' => $found['matched'],
	);

	if ( empty( $found['mismatched'] ) ) {
		return $result;
	}

	$upload_dir = wp_upload_dir();
	$basedir    = wp_normalize_path( realpath( $upload_dir['basedir'] ) ?: $upload_dir['basedir'] );

	foreach ( $found['mismatched'] as $item ) {
		$full_path = file_exists( $item['raw_path'] ) ? $item['raw_path'] : ( $basedir . '/' . $item['rel_path'] );
		$mtime     = file_exists( $full_path ) ? filemtime( $full_path ) : false;

		if ( $mtime && gmdate( 'Y-m', $mtime ) === $item['target_ym'] ) {
			$post_date_gmt = gmdate( 'Y-m-d H:i:s', $mtime );
		} else {
			$post_date_gmt = sprintf( '%s-01 00:00:00', $item['target_ym'] );
		}

		$post_date = get_date_from_gmt( $post_date_gmt );

		$updated = $wpdb->update(
			$wpdb->posts,
			array(
				'post_date'         => $post_date,
				'post_date_gmt'     => $post_date_gmt,
				'post_modified'     => $post_date,
				'post_modified_gmt' => $post_date_gmt,
			),
			array( 'ID' => (int) $item['ID'] ),
			array( '%s', '%s', '%s', '%s' ),
			array( '%d' )
		);

		if ( false !== $updated ) {
			clean_post_cache( (int) $item['ID'] );
			$result['updated']++;
		}
	}

	return $result;
}

/**
 * Fix post_date / post_date_gmt on all existing attachments across all years whose date doesn't match their upload folder.
 *
 * @return array{updated:int, skipped:int}
 */
function pcore_media_restore_fix_all_dates(): array {
	return pcore_media_restore_fix_dates( '' );
}

/**
 * List available YYYY year subdirectories in uploads for quick filtering.
 *
 * @return array<int, string>
 */
function pcore_media_restore_list_folders(): array {
	$upload_dir = wp_upload_dir();
	$basedir    = $upload_dir['basedir'];
	$folders    = array();

	if ( ! is_dir( $basedir ) ) {
		return $folders;
	}

	foreach ( glob( $basedir . '/[0-9][0-9][0-9][0-9]', GLOB_ONLYDIR ) ?: array() as $dir ) {
		$folders[] = ltrim( str_replace( wp_normalize_path( $basedir ), '', wp_normalize_path( $dir ) ), '/' );
	}

	rsort( $folders );
	return $folders;
}

/**
 * Import selected relative paths into the WordPress Media Library in-place.
 *
 * @param array<int, string> $rel_paths Relative paths under uploads basedir.
 * @return array{imported:int, skipped:int, errors:array<int, string>}
 */
function pcore_media_restore_import_files( array $rel_paths ): array {
	require_once ABSPATH . 'wp-admin/includes/image.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';

	$upload_dir = wp_upload_dir();
	$basedir    = wp_normalize_path( realpath( $upload_dir['basedir'] ) ?: $upload_dir['basedir'] );
	$baseurl    = untrailingslashit( $upload_dir['baseurl'] );

	$result = array(
		'imported' => 0,
		'skipped'  => 0,
		'errors'   => array(),
	);

	foreach ( $rel_paths as $raw_rel ) {
		$rel_path = ltrim( str_replace( '\\', '/', sanitize_text_field( wp_unslash( $raw_rel ) ) ), '/' );
		if ( '' === $rel_path || str_contains( $rel_path, '..' ) ) {
			$result['skipped']++;
			continue;
		}

		$full_path = realpath( $basedir . '/' . $rel_path );
		if ( false === $full_path ) {
			$result['errors'][] = sprintf( 'Missing on disk: %s', $rel_path );
			continue;
		}
		$full_path = wp_normalize_path( $full_path );
		if ( ! str_starts_with( $full_path, $basedir . '/' ) ) {
			$result['skipped']++;
			continue;
		}

		$filetype = wp_check_filetype( basename( $full_path ) );
		if ( empty( $filetype['type'] ) ) {
			$result['skipped']++;
			continue;
		}

		$title = preg_replace( '/\.[^.]+$/', '', basename( $full_path ) );
		$title = ucwords( str_replace( array( '-', '_' ), ' ', (string) $title ) );

		$mtime = filemtime( $full_path );
		if ( preg_match( '#^(\d{4})/(\d{2})/#', $rel_path, $dm ) ) {
			$folder_year  = (int) $dm[1];
			$folder_month = max( 1, min( 12, (int) $dm[2] ) );
			$target_ym    = sprintf( '%04d-%02d', $folder_year, $folder_month );
			if ( $mtime && gmdate( 'Y-m', $mtime ) === $target_ym ) {
				$post_date_gmt = gmdate( 'Y-m-d H:i:s', $mtime );
			} else {
				$post_date_gmt = sprintf( '%s-01 00:00:00', $target_ym );
			}
		} else {
			$post_date_gmt = gmdate( 'Y-m-d H:i:s', $mtime ?: time() );
		}
		$post_date = get_date_from_gmt( $post_date_gmt );

		$attachment = array(
			'guid'           => $baseurl . '/' . $rel_path,
			'post_mime_type' => $filetype['type'],
			'post_title'     => $title,
			'post_content'   => '',
			'post_status'    => 'inherit',
			'post_date'      => $post_date,
			'post_date_gmt'  => $post_date_gmt,
		);

		$attach_id = wp_insert_attachment( $attachment, $full_path );
		if ( is_wp_error( $attach_id ) || ! $attach_id ) {
			$result['errors'][] = sprintf( 'Failed to insert: %s', $rel_path );
			continue;
		}

		update_attached_file( $attach_id, $rel_path );

		if ( 'image/svg+xml' !== $filetype['type'] ) {
			$meta = wp_generate_attachment_metadata( $attach_id, $full_path );
			if ( is_array( $meta ) && ! empty( $meta ) ) {
				wp_update_attachment_metadata( $attach_id, $meta );
			}
		}

		$result['imported']++;
	}

	return $result;
}

function pcore_media_restore_render_page(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to access this page.', 'psm-core' ) );
	}

	$has_folder_param = isset( $_GET['folder'] );
	$selected_folder  = $has_folder_param ? sanitize_text_field( wp_unslash( $_GET['folder'] ) ) : '';
	if ( str_contains( $selected_folder, '..' ) ) {
		$selected_folder = '';
	}

	$notice      = null;
	$webp_notice = null;
	$date_notice = null;
	$junk_notice = null;
	$folders     = pcore_media_restore_list_folders();
	if ( ! $has_folder_param && ! empty( $folders ) ) {
		$selected_folder = $folders[0];
	}
	if ( isset( $_POST['pcore_fix_all_dates_submit'] ) ) {
		check_admin_referer( 'pcore_fix_dates_action', 'pcore_fix_dates_nonce' );
		$date_notice = pcore_media_restore_fix_all_dates();
	} elseif ( isset( $_POST['pcore_fix_dates_submit'] ) ) {
		check_admin_referer( 'pcore_fix_dates_action', 'pcore_fix_dates_nonce' );
		$date_notice = pcore_media_restore_fix_dates( $selected_folder );
	} elseif ( isset( $_POST['pcore_media_restore_import_all'] ) ) {
		check_admin_referer( 'pcore_media_restore_action', 'pcore_media_restore_nonce' );
		$all_missing = pcore_media_restore_scan( $selected_folder );
		$all_paths   = array_column( $all_missing, 'rel_path' );
		$notice      = pcore_media_restore_import_files( $all_paths );
	} elseif ( isset( $_POST['pcore_media_restore_submit'] ) ) {
		check_admin_referer( 'pcore_media_restore_action', 'pcore_media_restore_nonce' );
		$files  = isset( $_POST['files'] ) && is_array( $_POST['files'] ) ? $_POST['files'] : array();
		$notice = pcore_media_restore_import_files( $files );
	}
	if ( isset( $_POST['pcore_dup_webp_delete_all'] ) ) {
		check_admin_referer( 'pcore_dup_webp_action', 'pcore_dup_webp_nonce' );
		$all_dup_webp = pcore_media_restore_scan_dup_webp( '' );
		$webp_notice  = pcore_media_restore_delete_webp( array_column( $all_dup_webp, 'rel_path' ) );
	} elseif ( isset( $_POST['pcore_dup_webp_delete'] ) ) {
		check_admin_referer( 'pcore_dup_webp_action', 'pcore_dup_webp_nonce' );
		$webp_files  = isset( $_POST['webp_files'] ) && is_array( $_POST['webp_files'] ) ? $_POST['webp_files'] : array();
		$webp_notice = pcore_media_restore_delete_webp( $webp_files );
	}

	if ( isset( $_POST['pcore_junk_delete'] ) ) {
		check_admin_referer( 'pcore_junk_action', 'pcore_junk_nonce' );
		$junk_files  = isset( $_POST['junk_files'] ) && is_array( $_POST['junk_files'] ) ? $_POST['junk_files'] : array();
		$junk_notice = pcore_media_restore_delete_junk( $junk_files );
	}

	$missing          = pcore_media_restore_scan( $selected_folder );
	$dup_webp         = pcore_media_restore_scan_dup_webp( $selected_folder );
	$junk_list        = pcore_media_restore_scan_junk( $selected_folder );
	$all_dup_webp     = pcore_media_restore_scan_dup_webp( '' );
	$all_dup_count    = count( $all_dup_webp );
	$all_mismatched   = pcore_media_restore_find_mismatched_dates( '' );
	$mismatched_count = count( $all_mismatched['mismatched'] );

	$year_summary = array();
	foreach ( $folders as $yr ) {
		$year_summary[] = array(
			'year'    => $yr,
			'missing' => count( pcore_media_restore_scan( $yr ) ),
			'webp'    => count( pcore_media_restore_scan_dup_webp( $yr ) ),
			'junk'    => count( pcore_media_restore_scan_junk( $yr ) ),
		);
	}
	?>
	<div class="wrap">
		<h1 style="display:flex;align-items:center;gap:8px;">
			<span class="dashicons dashicons-images-alt2" style="font-size:28px;width:28px;height:28px;" aria-hidden="true"></span>
			<?php esc_html_e( 'Fix Media', 'psm-core' ); ?>
		</h1>
		<p><?php esc_html_e( 'Scans your uploads folder for images that exist on disk but are missing from the WordPress Media Library, and registers them in-place without duplicating files.', 'psm-core' ); ?></p>

		<?php if ( null !== $notice ) : ?>
			<div class="notice notice-<?php echo empty( $notice['errors'] ) ? 'success' : 'warning'; ?> is-dismissible">
				<p>
					<?php
					printf(
						esc_html__( 'Imported: %1$d | Skipped: %2$d | Errors: %3$d', 'psm-core' ),
						absint( $notice['imported'] ),
						absint( $notice['skipped'] ),
						absint( count( $notice['errors'] ) )
					);
					?>
				</p>
				<?php if ( ! empty( $notice['errors'] ) ) : ?>
					<ul>
						<?php foreach ( $notice['errors'] as $err ) : ?>
							<li><?php echo esc_html( $err ); ?></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			</div>
		<?php endif; ?>

		<div id="pcoreMediaProgressWrap" style="margin:0 0 1.25rem;padding:12px 16px;background:var(--psm-bg-surface,#fff);border:1px solid var(--psm-border,#ccd0d4);border-radius:8px;" hidden>
			<div style="display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:6px;">
				<strong id="pcoreMediaStatus" role="status" aria-live="polite"><?php esc_html_e( 'Working...', 'psm-core' ); ?></strong>
				<button type="button" class="button button-small" id="pcoreMediaStopBtn"><?php esc_html_e( 'Stop', 'psm-core' ); ?></button>
			</div>
			<progress id="pcoreMediaProgress" value="0" max="100" style="width:100%;height:18px;"></progress>
			<div id="pcoreMediaLog" style="max-height:140px;overflow:auto;margin-top:8px;font-family:monospace;font-size:12px;opacity:0.85;"></div>
		</div>

		<?php if ( ! empty( $year_summary ) ) : ?>
			<div style="margin:0 0 1.5rem;">
				<h2 style="margin:0 0 0.5rem;"><?php esc_html_e( 'Summary per Year', 'psm-core' ); ?></h2>
				<table class="widefat striped Pcore-table">
					<thead>
						<tr>
							<th style="width:100px;"><?php esc_html_e( 'Year', 'psm-core' ); ?></th>
							<th><?php esc_html_e( 'Missing Images', 'psm-core' ); ?></th>
							<th><?php esc_html_e( 'Duplicate WebP', 'psm-core' ); ?></th>
							<th><?php esc_html_e( 'Junk / Unexpected', 'psm-core' ); ?></th>
							<th style="width:120px;"><?php esc_html_e( 'Action', 'psm-core' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $year_summary as $ys ) : ?>
							<?php $has_issues = ( $ys['missing'] + $ys['webp'] + $ys['junk'] ) > 0; ?>
							<tr>
								<td><strong><?php echo esc_html( $ys['year'] ); ?></strong></td>
								<td><span class="pcore-pill"><?php echo esc_html( $ys['missing'] ); ?></span></td>
								<td><span class="pcore-pill"><?php echo esc_html( $ys['webp'] ); ?></span></td>
								<td><span class="pcore-pill"><?php echo esc_html( $ys['junk'] ); ?></span></td>
								<td>
									<a class="button button-small <?php echo $has_issues ? 'button-primary' : 'button-secondary'; ?>" href="<?php echo esc_url( add_query_arg( array( 'page' => 'pcore-media-restore', 'folder' => $ys['year'] ), admin_url( 'admin.php' ) ) ); ?>">
										<?php esc_html_e( 'View Year', 'psm-core' ); ?>
									</a>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php endif; ?>

		<form method="get" style="margin:1rem 0;display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
			<input type="hidden" name="page" value="pcore-media-restore">
			<label for="pcore-folder-filter"><strong><?php esc_html_e( 'Year:', 'psm-core' ); ?></strong></label>
			<select id="pcore-folder-filter" name="folder">
				<option value=""><?php esc_html_e( 'All years', 'psm-core' ); ?></option>
				<?php foreach ( $folders as $folder ) : ?>
					<option value="<?php echo esc_attr( $folder ); ?>" <?php selected( $selected_folder, $folder ); ?>>
						<?php echo esc_html( $folder ); ?>
					</option>
				<?php endforeach; ?>
			</select>
			<?php submit_button( __( 'Scan Year', 'psm-core' ), 'secondary', 'submit', false ); ?>
			<span class="pcore-pill"><?php echo esc_html( count( $missing ) . ' missing' ); ?></span>
		</form>

		<form method="post" style="margin:0 0 1rem;display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
			<?php wp_nonce_field( 'pcore_fix_dates_action', 'pcore_fix_dates_nonce' ); ?>
			<?php submit_button( sprintf( __( 'Fix Dates for %s', 'psm-core' ), $selected_folder ), 'secondary', 'pcore_fix_dates_submit', false ); ?>
			<?php submit_button( __( 'Fix All Dates (All Years)', 'psm-core' ), 'primary', 'pcore_fix_all_dates_submit', false ); ?>
			<span class="pcore-pill"><?php echo esc_html( $mismatched_count . ' mismatched in library' ); ?></span>
			<span class="description"><?php esc_html_e( 'Auto-detects and updates any already-imported Media Library attachment whose post date (YYYY-MM) does not match its upload folder.', 'psm-core' ); ?></span>
		</form>

		<?php if ( null !== $date_notice ) : ?>
			<div class="notice notice-success is-dismissible">
				<p>
					<?php
					printf(
						esc_html__( 'Dates fixed: %1$d | Already matched folder date (skipped): %2$d', 'psm-core' ),
						absint( $date_notice['updated'] ),
						absint( $date_notice['skipped'] )
					);
					?>
				</p>
			</div>
		<?php endif; ?>

		<?php if ( empty( $missing ) ) : ?>
			<div class="pcore-empty">
				<p><?php esc_html_e( 'No missing images found for this folder. Everything on disk is already registered in the Media Library.', 'psm-core' ); ?></p>
			</div>
		<?php else : ?>
			<form method="post">
				<?php wp_nonce_field( 'pcore_media_restore_action', 'pcore_media_restore_nonce' ); ?>
				<p style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;">
					<?php submit_button( __( 'Import Selected to Media Library', 'psm-core' ), 'primary', 'pcore_media_restore_submit', false ); ?>
					<?php submit_button( sprintf( __( 'Import All for %s', 'psm-core' ), $selected_folder ), 'secondary', 'pcore_media_restore_import_all', false ); ?>
					<label>
						<input type="checkbox" id="pcore-select-all">
						<?php esc_html_e( 'Select all', 'psm-core' ); ?>
					</label>
				</p>
				<table class="widefat striped Pcore-table">
					<thead>
						<tr>
							<th style="width:36px;"></th>
							<th style="width:72px;"><?php esc_html_e( 'Preview', 'psm-core' ); ?></th>
							<th><?php esc_html_e( 'Relative Path', 'psm-core' ); ?></th>
							<th style="width:72px;"><?php esc_html_e( 'Type', 'psm-core' ); ?></th>
							<th style="width:100px;"><?php esc_html_e( 'Size', 'psm-core' ); ?></th>
							<th style="width:150px;"><?php esc_html_e( 'Modified', 'psm-core' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $missing as $item ) : ?>
							<tr>
								<td>
									<input type="checkbox" class="pcore-file-cb" name="files[]" value="<?php echo esc_attr( $item['rel_path'] ); ?>">
								</td>
								<td>
									<img src="<?php echo esc_url( $item['url'] ); ?>" alt="" style="width:48px;height:48px;object-fit:cover;border-radius:4px;" loading="lazy">
								</td>
								<td>
									<a href="<?php echo esc_url( $item['url'] ); ?>" target="_blank" rel="noopener noreferrer">
										<code><?php echo esc_html( $item['rel_path'] ); ?></code>
									</a>
								</td>
								<td><span class="pcore-badge"><?php echo esc_html( $item['ext'] ); ?></span></td>
								<td><?php echo esc_html( size_format( $item['size'] ) ); ?></td>
								<td><?php echo esc_html( gmdate( 'Y-m-d H:i', $item['mtime'] ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</form>
			<script>
				(function () {
					var all = document.getElementById('pcore-select-all');
					if (!all) return;
					all.addEventListener('change', function () {
						var boxes = document.querySelectorAll('.pcore-file-cb');
						for (var i = 0; i < boxes.length; i++) {
							boxes[i].checked = all.checked;
						}
					});
				})();
			</script>
		<?php endif; ?>

		<hr style="margin:2rem 0;">
		<h2 style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
			<span class="dashicons dashicons-trash" aria-hidden="true"></span>
			<?php esc_html_e( 'Duplicate WebP Cleanup', 'psm-core' ); ?>
			<span class="pcore-pill"><?php echo esc_html( count( $dup_webp ) . ' in ' . $selected_folder ); ?></span>
			<span class="pcore-pill"><?php echo esc_html( $all_dup_count . ' total across all years' ); ?></span>
		</h2>
		<p><?php esc_html_e( 'Deletes .webp files that share a base name with an existing non-WebP image (.jpg, .jpeg, .png, .gif, .avif) in the same folder.', 'psm-core' ); ?></p>

		<form method="post" style="margin:0 0 1rem;display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
			<?php wp_nonce_field( 'pcore_dup_webp_action', 'pcore_dup_webp_nonce' ); ?>
			<?php
			submit_button(
				sprintf( __( 'Delete All Duplicate WebP (All Years: %d)', 'psm-core' ), $all_dup_count ),
				'delete',
				'pcore_dup_webp_delete_all',
				false,
				$all_dup_count > 0 ? array() : array( 'disabled' => 'disabled' )
			);
			?>
		</form>

		<?php if ( null !== $webp_notice ) : ?>
			<div class="notice notice-<?php echo empty( $webp_notice['errors'] ) ? 'success' : 'warning'; ?> is-dismissible">
				<p>
					<?php
					printf(
						esc_html__( 'Deleted: %1$d | Skipped: %2$d | Errors: %3$d', 'psm-core' ),
						absint( $webp_notice['deleted'] ),
						absint( $webp_notice['skipped'] ),
						absint( count( $webp_notice['errors'] ) )
					);
					?>
				</p>
				<?php if ( ! empty( $webp_notice['errors'] ) ) : ?>
					<ul>
						<?php foreach ( $webp_notice['errors'] as $err ) : ?>
							<li><?php echo esc_html( $err ); ?></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			</div>
		<?php endif; ?>

		<?php if ( empty( $dup_webp ) ) : ?>
			<div class="pcore-empty">
				<p><?php esc_html_e( 'No duplicate .webp files found for this year.', 'psm-core' ); ?></p>
			</div>
		<?php else : ?>
			<form method="post">
				<?php wp_nonce_field( 'pcore_dup_webp_action', 'pcore_dup_webp_nonce' ); ?>
				<p style="display:flex;align-items:center;gap:12px;">
					<?php submit_button( __( 'Delete Selected Duplicate WebP', 'psm-core' ), 'delete', 'pcore_dup_webp_delete', false ); ?>
					<label>
						<input type="checkbox" id="pcore-webp-select-all">
						<?php esc_html_e( 'Select all', 'psm-core' ); ?>
					</label>
				</p>
				<table class="widefat striped Pcore-table">
					<thead>
						<tr>
							<th style="width:36px;"></th>
							<th><?php esc_html_e( 'WebP File (to delete)', 'psm-core' ); ?></th>
							<th><?php esc_html_e( 'Original Kept', 'psm-core' ); ?></th>
							<th style="width:100px;"><?php esc_html_e( 'Size', 'psm-core' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $dup_webp as $item ) : ?>
							<tr>
								<td>
									<input type="checkbox" class="pcore-webp-cb" name="webp_files[]" value="<?php echo esc_attr( $item['rel_path'] ); ?>">
								</td>
								<td><code><?php echo esc_html( $item['rel_path'] ); ?></code></td>
								<td><code><?php echo esc_html( $item['sibling'] ); ?></code></td>
								<td><?php echo esc_html( size_format( $item['size'] ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</form>
			<script>
				(function () {
					var all = document.getElementById('pcore-webp-select-all');
					if (!all) return;
					all.addEventListener('change', function () {
						var boxes = document.querySelectorAll('.pcore-webp-cb');
						for (var i = 0; i < boxes.length; i++) {
							boxes[i].checked = all.checked;
						}
					});
				})();
			</script>
		<?php endif; ?>

		<hr style="margin:2rem 0;">
		<h2 style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
			<span class="dashicons dashicons-filter" aria-hidden="true"></span>
			<?php esc_html_e( 'Safe-to-Delete & Unwanted Files', 'psm-core' ); ?>
			<span class="pcore-pill"><?php echo esc_html( count( $junk_list ) . ' found in ' . $selected_folder ); ?></span>
		</h2>
		<p><?php esc_html_e( 'Scans the selected year for OS/editor junk (.DS_Store, Thumbs.db, .tmp, .bak, .log), empty 0-byte files, and unexpected executables or archives (.php, .zip, .sql, etc.) inside uploads.', 'psm-core' ); ?></p>

		<?php if ( null !== $junk_notice ) : ?>
			<div class="notice notice-<?php echo empty( $junk_notice['errors'] ) ? 'success' : 'warning'; ?> is-dismissible">
				<p>
					<?php
					printf(
						esc_html__( 'Deleted: %1$d | Skipped: %2$d | Errors: %3$d', 'psm-core' ),
						absint( $junk_notice['deleted'] ),
						absint( $junk_notice['skipped'] ),
						absint( count( $junk_notice['errors'] ) )
					);
					?>
				</p>
			</div>
		<?php endif; ?>

		<?php if ( empty( $junk_list ) ) : ?>
			<div class="pcore-empty">
				<p><?php esc_html_e( 'No junk or unexpected files found in this year.', 'psm-core' ); ?></p>
			</div>
		<?php else : ?>
			<form method="post">
				<?php wp_nonce_field( 'pcore_junk_action', 'pcore_junk_nonce' ); ?>
				<p style="display:flex;align-items:center;gap:12px;">
					<?php submit_button( __( 'Delete Selected Files', 'psm-core' ), 'delete', 'pcore_junk_delete', false ); ?>
					<label>
						<input type="checkbox" id="pcore-junk-select-all">
						<?php esc_html_e( 'Select all', 'psm-core' ); ?>
					</label>
				</p>
				<table class="widefat striped Pcore-table">
					<thead>
						<tr>
							<th style="width:36px;"></th>
							<th><?php esc_html_e( 'File Path', 'psm-core' ); ?></th>
							<th style="width:110px;"><?php esc_html_e( 'Reason', 'psm-core' ); ?></th>
							<th style="width:100px;"><?php esc_html_e( 'Size', 'psm-core' ); ?></th>
							<th style="width:150px;"><?php esc_html_e( 'Modified', 'psm-core' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $junk_list as $item ) : ?>
							<tr>
								<td>
									<input type="checkbox" class="pcore-junk-cb" name="junk_files[]" value="<?php echo esc_attr( $item['rel_path'] ); ?>">
								</td>
								<td><code><?php echo esc_html( $item['rel_path'] ); ?></code></td>
								<td><span class="pcore-badge"><?php echo esc_html( $item['reason'] ); ?></span></td>
								<td><?php echo esc_html( size_format( $item['size'] ) ); ?></td>
								<td><?php echo esc_html( gmdate( 'Y-m-d H:i', $item['mtime'] ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</form>
			<script>
				(function () {
					var all = document.getElementById('pcore-junk-select-all');
					if (!all) return;
					all.addEventListener('change', function () {
						var boxes = document.querySelectorAll('.pcore-junk-cb');
						for (var i = 0; i < boxes.length; i++) {
							boxes[i].checked = all.checked;
						}
					});
				})();
			</script>
		<?php endif; ?>
	</div>
	<script>
		(function () {
			var wrap = document.getElementById('pcoreMediaProgressWrap');
			var bar = document.getElementById('pcoreMediaProgress');
			var statusEl = document.getElementById('pcoreMediaStatus');
			var logEl = document.getElementById('pcoreMediaLog');
			var stopBtn = document.getElementById('pcoreMediaStopBtn');
			var stopped = false;

			if (!wrap || !bar || !statusEl || !logEl) return;

			if (stopBtn) {
				stopBtn.addEventListener('click', function () {
					stopped = true;
					statusEl.textContent = 'Stopping after current batch...';
				});
			}

			function appendLog(text) {
				var line = document.createElement('div');
				line.textContent = text;
				logEl.appendChild(line);
				logEl.scrollTop = logEl.scrollHeight;
			}

			async function runBatches(action, nonce, files, label) {
				if (!files.length) {
					alert('No files selected.');
					return;
				}
				stopped = false;
				wrap.hidden = false;
				logEl.textContent = '';
				bar.value = 0;
				bar.max = files.length;

				var done = 0;
				var ok = 0;
				var skip = 0;
				var errs = 0;
				var batchSize = action === 'pcore_media_restore_batch_import' ? 3 : 10;

				for (var i = 0; i < files.length; i += batchSize) {
					if (stopped) {
						statusEl.textContent = 'Stopped at ' + done + ' / ' + files.length + '.';
						return;
					}
					var chunk = files.slice(i, i + batchSize);
					statusEl.textContent = label + ': ' + done + ' / ' + files.length + '...';

					var body = new URLSearchParams();
					body.append('action', action);
					body.append('nonce', nonce);
					chunk.forEach(function (f) { body.append('files[]', f); });

					try {
						var resp = await fetch(ajaxurl, { method: 'POST', credentials: 'same-origin', body: body });
						var json = await resp.json();
						if (json && json.success && json.data) {
							ok += (json.data.imported || json.data.deleted || 0);
							skip += (json.data.skipped || 0);
							if (Array.isArray(json.data.errors) && json.data.errors.length) {
								errs += json.data.errors.length;
								json.data.errors.forEach(function (e) { appendLog('ERROR: ' + e); });
							} else {
								chunk.forEach(function (f) { appendLog('OK: ' + f); });
							}
						} else {
							errs += chunk.length;
							appendLog('ERROR: Batch failed for ' + chunk.join(', '));
						}
					} catch (e) {
						errs += chunk.length;
						appendLog('ERROR: Network failure');
					}

					done += chunk.length;
					bar.value = done;
				}

				statusEl.textContent = 'Done! ' + ok + ' processed, ' + skip + ' skipped, ' + errs + ' errors. Refreshing...';
				setTimeout(function () { window.location.reload(); }, 900);
			}

			function bindForm(submitName, action, nonceName, checkboxClass, label, useAll) {
				var btn = document.querySelector('input[name="' + submitName + '"], button[name="' + submitName + '"]');
				if (!btn) return;
				btn.addEventListener('click', function (e) {
					var form = btn.closest('form');
					if (!form) return;
					var nonceEl = form.querySelector('input[name="' + nonceName + '"]');
					if (!nonceEl) return;
					var selector = useAll ? '.' + checkboxClass : '.' + checkboxClass + ':checked';
					var files = Array.prototype.map.call(document.querySelectorAll(selector), function (cb) { return cb.value; });
					if (!files.length) return;
					e.preventDefault();
					runBatches(action, nonceEl.value, files, label);
				});
			}

			bindForm('pcore_media_restore_submit', 'pcore_media_restore_batch_import', 'pcore_media_restore_nonce', 'pcore-file-cb', 'Importing', false);
			bindForm('pcore_media_restore_import_all', 'pcore_media_restore_batch_import', 'pcore_media_restore_nonce', 'pcore-file-cb', 'Importing all', true);
			bindForm('pcore_dup_webp_delete', 'pcore_media_restore_batch_delete_webp', 'pcore_dup_webp_nonce', 'pcore-webp-cb', 'Deleting WebP', false);
			bindForm('pcore_junk_delete', 'pcore_media_restore_batch_delete_junk', 'pcore_junk_nonce', 'pcore-junk-cb', 'Deleting junk', false);
		})();
	</script>
	<?php
}
