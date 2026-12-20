<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Instant client-side search filter for WordPress admin screens
 * whose items are already rendered in the DOM (no AJAX round-trip).
 *
 * Primarily replaces the slow admin-ajax.php search on Installed Plugins
 * (plugins.php), and also supports unpaginated list tables.
 */
add_action( 'admin_enqueue_scripts', 'pcore_enqueue_instant_filter', 20 );
function pcore_enqueue_instant_filter( $hook ) {
	$allowed_hooks = [
		'plugins.php',
		'themes.php',
		'users.php',
		'edit.php',
		'edit-tags.php',
		'edit-comments.php',
	];

	if ( ! in_array( $hook, $allowed_hooks, true ) ) {
		return;
	}

	wp_enqueue_script(
		'pcore-instant-filter',
		PCORE_URL . 'js/pcore-instant-filter.js',
		[],
		'2026.12',
		true
	);
}
