<?php
/**
 * This is a Hello World test plugin for WP Super Duper Class.
 *
 * @wordpress-plugin
 * Plugin Name: Super Duper - Examples
 * Description: This is a Hello World test plugin for WP Super Duper Class.
 * Version: 1.2.23
 * Author: AyeCode
 * Author URI: https://ayecode.io
 * Text Domain: super-duper
 * Domain Path: /languages
 * Requires at least: 5.0
 * Tested up to: 7.1
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_Super_Duper' ) ) {
	// include the class if needed
	include_once( __DIR__ . '/wp-super-duper.php' );
}

/*
 * Hello world example.
 */
include_once( __DIR__ . '/hello-world.php' );

/*
 * Map example.
 */
include_once( __DIR__ . '/map.php' );
