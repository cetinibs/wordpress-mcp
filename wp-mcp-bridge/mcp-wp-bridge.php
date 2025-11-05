<?php
/**
 * Plugin Name: MCP WP Bridge
 * Description: Model Context Protocol (MCP) araçlarının WordPress ile konuşabilmesi için REST köprüsü. Yazı/sayfa oluşturma, medya yükleme, tema/eklenti yönetimi ve dosya düzenleme sağlar.
 * Version: 0.1.0
 * Author: MCP Bridge
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * License: GPL-2.0-or-later
 * Text Domain: mcp-wp-bridge
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Sabitler
define( 'MCP_WP_BRIDGE_VERSION', '0.1.0' );
define( 'MCP_WP_BRIDGE_PATH', plugin_dir_path( __FILE__ ) );
define( 'MCP_WP_BRIDGE_URL', plugin_dir_url( __FILE__ ) );

// Basit include
require_once MCP_WP_BRIDGE_PATH . 'includes/class-mcp-utils.php';
require_once MCP_WP_BRIDGE_PATH . 'includes/class-mcp-auth.php';
require_once MCP_WP_BRIDGE_PATH . 'includes/class-mcp-mfa.php';
require_once MCP_WP_BRIDGE_PATH . 'includes/class-mcp-file-editor.php';
require_once MCP_WP_BRIDGE_PATH . 'includes/class-mcp-rest-controller.php';
require_once MCP_WP_BRIDGE_PATH . 'includes/class-mcp-admin.php';

function mcp_wp_bridge_init() {
	// REST Controller
	\MCP_WP_Bridge\MCP_REST_Controller::register();
	// Admin
	\MCP_WP_Bridge\MCP_Admin::register();
}
add_action( 'plugins_loaded', 'mcp_wp_bridge_init' );

// Aktivasyon varsayılanları
function mcp_wp_bridge_activate() {
	if ( ! get_option( 'mcp_bridge_token' ) ) {
		$token = wp_generate_password( 48, false );
		add_option( 'mcp_bridge_token', $token );
	}
	if ( get_option( 'mcp_bridge_mfa_enabled', null ) === null ) {
		add_option( 'mcp_bridge_mfa_enabled', false );
	}
	if ( get_option( 'mcp_bridge_logging_enabled', null ) === null ) {
		add_option( 'mcp_bridge_logging_enabled', false );
	}
	if ( get_option( 'mcp_bridge_rate_max', null ) === null ) {
		add_option( 'mcp_bridge_rate_max', 60 );
	}
	if ( get_option( 'mcp_bridge_rate_window', null ) === null ) {
		add_option( 'mcp_bridge_rate_window', 300 );
	}
}
register_activation_hook( __FILE__, 'mcp_wp_bridge_activate' );
