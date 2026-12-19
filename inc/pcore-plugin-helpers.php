<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Created by PhpStorm.
 * User: faoro
 * Date: 3/15/2019
 * Time: 6:11 PM
 *
 */

/**
 * Customizations of enhancements that are plugin related
 */

//disable advance custom field filter
add_filter( 'acf/settings/remove_wp_meta_box', '__return_false' );
//removes wordpress generator
add_filter( 'the_generator', '__return_false' );
//removes w3total cache comments
add_filter( 'w3tc_can_print_comment', '__return_false' );
//remove jetpack sharing counts
add_filter( 'jetpack_sharing_counts', '__return_false', 99 );
//remove jetpack css
add_filter( 'jetpack_implode_frontend_css', '__return_false' , 99);
//
//add_filter( 'wordfence::_retargetWordfenceSubmenuCallout', '__return_false' );

/**
 * Protocol relative autoptimize support
 * @link http://blog.futtta.be/2016/08/02/how-to-force-autoptimize-to-output-protocol-relative-urls/
 **/
add_filter( 'autoptimize_filter_cache_getname', 'root_relative_url' );
add_filter( 'autoptimize_filter_base_replace_cdn', 'root_relative_url' );
function protocollesser( $urlIn ) {
	$urlOut = preg_replace( '/https?:/i', '', $urlIn );
	return $urlOut;
}


/**
 * Compatibility with The SEO Framework
 *
 */
add_filter( 'the_seo_framework_ogimage_output', function ( $image ) {
	return home_url( $image );
} );
add_filter( 'the_seo_framework_twitterimage_output', function ( $image ) {
	return home_url( $image );
} );
add_filter( 'image_send_to_editor', 'switch_to_relative_url', 10, 8 );
function switch_to_relative_url( $html, $id, $caption, $title, $align, $url, $size, $alt ) {

	$imageurl    = wp_get_attachment_image_src( $id, $size );
	$relativeurl = wp_make_link_relative( $imageurl[0] );
	$html        = str_replace( $imageurl[0], $relativeurl, $html );

	return $html;

}
//remove jetpack css and widgets if jetpack is active
if ( class_exists( 'Jetpack' ) || defined( 'JETPACK__VERSION' ) ) {
	add_action( 'wp_print_styles', 'jeherve_remove_all_jp_css' );
	add_action( 'widgets_init', 'Pcore_remove_jpwidgets', 1 );
}

// Then, remove each CSS file, one at a time
function jeherve_remove_all_jp_css() {
	wp_deregister_style( 'AtD_style' ); // After the Deadline
	wp_deregister_style( 'jetpack_likes' ); // Likes
	wp_deregister_style( 'jetpack_related-posts' ); //Related Posts
	wp_deregister_style( 'jetpack-carousel' ); // Carousel
	wp_deregister_style( 'grunion.css' ); // Grunion contact form
	wp_deregister_style( 'the-neverending-homepage' ); // Infinite Scroll
	wp_deregister_style( 'infinity-twentyten' ); // Infinite Scroll - Twentyten Theme
	wp_deregister_style( 'infinity-twentyeleven' ); // Infinite Scroll - Twentyeleven Theme
	wp_deregister_style( 'infinity-twentytwelve' ); // Infinite Scroll - Twentytwelve Theme
	wp_deregister_style( 'noticons' ); // Notes
	wp_deregister_style( 'post-by-email' ); // Post by Email
	wp_deregister_style( 'publicize' ); // Publicize
	wp_deregister_style( 'sharedaddy' ); // Sharedaddy
	wp_deregister_style( 'sharing' ); // Sharedaddy Sharing
	wp_deregister_style( 'stats_reports_css' ); // Stats
	wp_deregister_style( 'jetpack-widgets' ); // Widgets
	wp_deregister_style( 'jetpack-slideshow' ); // Slideshows
	wp_deregister_style( 'presentations' ); // Presentation shortcode
	wp_deregister_style( 'jetpack-subscriptions' ); // Subscriptions
	wp_deregister_style( 'tiled-gallery' ); // Tiled Galleries
	wp_deregister_style( 'widget-conditions' ); // Widget Visibility
	wp_deregister_style( 'jetpack_display_posts_widget' ); // Display Posts Widget
	wp_deregister_style( 'gravatar-profile-widget' ); // Gravatar Widget
	wp_deregister_style( 'widget-grid-and-list' ); // Top Posts widget
	wp_deregister_style( 'jetpack_css' ); // Widgets
}

function Pcore_remove_jpwidgets() {
	$modules = [
		'jetpack_facebook_likebox_init',
		'jetpack_blog_stats_widget_init',
		'jetpack_contact_info_widget_init',
		'jetpack_register_eu_cookie_law_widget',
		'jetpack_register_flickr_widget',
		'jetpack_goodreads_widget_init',
		'jetpack_google_translate_widget_init',
		'jetpack_googleplus_badge_init',
		'jetpack_gravatar_profile_widget_init',
		'jetpack_rss_links_widget_init',
		'jetpack_register_widget_authors',
		'jetpack_gallery_widget_init',
		'jetpack_mailchimp_subscriber_popup_widget_init',
		'jetpack_my_community_init',
		'jetpack_search_widget_init',
		'jetpack_widget_social_icons_load',
		'wpcom_social_media_icons_widget_load_widget',
		'jetpack_top_posts_widget_init',
		'jetpack_twitter_timeline_widget_init',
		'upcoming_events_register_widgets',
		'jetpack_migrate_image_widget',
		'jetpack_migrate_gallery_widget',
	];
	foreach ( $modules as $module ) {
		remove_action( 'widgets_init', $module );
	}

}

//remove jetpack stuff
add_action( 'init', 'Pcore_remove_jpinits', 999 );
function Pcore_remove_jpinits() {
	$modules = [
		//post-types
		'Jetpack_Comic::init',
		'Jetpack_Testimonial::init',
		'Nova_Restaurant::init',
		'jetpack_bbpress_compat',
		//shotcodes
		'jetpack_lytro_register_embed_handler',
		'wpcom_vimeo_embed_url_init',
		'wpcom_youtube_embed_crazy_url_init',
		//theme-tools
		'jetpack_content_options_init',
		'jetpack_theme_supports_social_links',
	];
	foreach ( $modules as $modi ) {
		remove_action( 'init', $modi );
	}
	remove_action( 'admin_print_footer_scripts', [ 'simple_links_admin', 'pointer_flag' ], 10 );

}


add_action( 'admin_menu', 'yep_remove_menus',9999);
function yep_remove_menus(){
	remove_menu_page( 'wa-plugins' );
}

add_action('wp_enqueue_scripts', 'philsoc_remove_yep', 999);
function philsoc_remove_yep(){
	wp_deregister_script( 'yep-for-wordpress' );
	wp_dequeue_script( 'yep-for-wordpress' );
}

/**
 * Suppress WP 6.7+ early-translation notice from Health Check plugin (survives plugin updates).
 */
add_filter( 'doing_it_wrong_trigger_error', 'pcore_suppress_health_check_jit_notice', 10, 3 );
function pcore_suppress_health_check_jit_notice( $trigger, $function_name, $message ) {
	if ( $function_name === '_load_textdomain_just_in_time' && strpos( (string) $message, 'health-check' ) !== false ) {
		return false;
	}
	return $trigger;
}
