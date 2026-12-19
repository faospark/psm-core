<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Created by PhpStorm.
 * User: faoro
 * Date: 3/16/2018
 * Time: 4:00 PM
 */
/**
 * Shortcodes support
 */
//- allow shortcodes on text widget
add_filter('widget_text', 'do_shortcode');
//- allows shortcodes on widget title
add_filter('widget_title', 'do_shortcode');
add_shortcode('fa', 'so_shortcode_fa');
function so_shortcode_fa($attr, $content) {

	return '<i class="fa fa-' . esc_attr($content) . '"></i>';
}

// Add Shortcode
add_shortcode('faw', 'tar_fa_shotrcode');
function tar_fa_shotrcode($atts, $content) {

	// New Fontawesome style Attributes
	$atts = shortcode_atts(
		[
			'type'  => '',
			'icon' => '',
			'class' => '',
			'fw' => '',
		],
		$atts
	);

	return '<i class="fas fa-' . esc_attr($atts['icon']) . ' ' . esc_attr($atts['class']) . ' ' . esc_html($content) . '">' . '</i>';
}
add_shortcode('ic', 'tar_icon_shotrcode');
function tar_icon_shotrcode($atts, $content) {

	// New Fontawesome style Attributes
	$atts = shortcode_atts(
		[
			'type'  => '',
			'icon' => '',
			'class' => '',
			'fw' => '',
		],
		$atts
	);

	return '<svg class="icon icon-' . esc_attr($atts['icon']) . ' ' . esc_attr($atts['class']) . ' ' . esc_html($content) . '"><use xlink:href="#icon-' . esc_attr($atts['icon']) . '"></use></svg>';

	//<svg class="icon icon-newspaper font-i"><use xlink:href="#icon-newspaper"></use></svg>
}

// Add Shortcode for clear
add_shortcode('clear', 'tar_clear_me');
function tar_clear_me(): string {

	return '<div class="clear"></div>';
}


// Shorcode for expiredate 
// You can use the shortcode like this: [expiredate date="2023-02-12"]
add_shortcode('expiredate', 'expiredate_shortcode');
function expiredate_shortcode(array $atts): string {
	$atts = shortcode_atts(['date' => ''], $atts);

	$expired = false;

	if (!empty($atts['date'])) {
		$date = strtotime($atts['date']);
		$now = time();
		$expired = ($now > $date);
	}

	return $expired ? 'Closed' : '';
}

//add css class strike if a given date has passed
//use [strike date="2022-02-01"] feb 1 2022

function strike_if_past_date_shortcode($atts) {
	$atts = shortcode_atts(array(
		'date' => ''
	), $atts);

	$given_date = strtotime($atts['date']);
	$current_date = time();

	if ($current_date > $given_date) {
		return 'strike';
	} else {
		return '';
	}
}
add_shortcode('strike', 'strike_if_past_date_shortcode');
