<?php

namespace MCP_WP_Bridge;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MCP_Admin {
	public static function register() {
		add_action( 'admin_menu', [ __CLASS__, 'menu' ] );
		add_action( 'admin_init', [ __CLASS__, 'settings' ] );
	}

	public static function menu() {
		add_options_page( 'MCP Bridge', 'MCP Bridge', 'manage_options', 'mcp-bridge', [ __CLASS__, 'render' ] );
	}

	public static function settings() {
		register_setting( 'mcp_bridge', 'mcp_bridge_token' );
		register_setting( 'mcp_bridge', 'mcp_bridge_mfa_enabled', [ 'type' => 'boolean', 'sanitize_callback' => function( $v ){ return (bool) $v; } ] );
		register_setting( 'mcp_bridge', 'mcp_bridge_mfa_secret' );
		register_setting( 'mcp_bridge', 'mcp_bridge_logging_enabled', [ 'type' => 'boolean', 'sanitize_callback' => function( $v ){ return (bool) $v; } ] );
		register_setting( 'mcp_bridge', 'mcp_bridge_rate_max', [ 'type' => 'integer', 'sanitize_callback' => function( $v ){ $v=(int)$v; return $v>0?$v:60; } ] );
		register_setting( 'mcp_bridge', 'mcp_bridge_rate_window', [ 'type' => 'integer', 'sanitize_callback' => function( $v ){ $v=(int)$v; return $v>0?$v:300; } ] );

		add_settings_section( 'mcp_bridge_main', 'Genel Ayarlar', function () {
			echo '<p>MCP araçlarının HTTP isteklerinde kullanacağı güvenlik ve performans ayarları.</p>';
		}, 'mcp_bridge' );

		add_settings_field( 'mcp_bridge_token', 'API Token', function () {
			$value = esc_attr( get_option( 'mcp_bridge_token', '' ) );
			echo '<input type="password" name="mcp_bridge_token" value="' . $value . '" class="regular-text" autocomplete="off" />';
			echo '<p class="description">İsteklerde X-MCP-Token başlığı ile gönderin.</p>';
		}, 'mcp_bridge', 'mcp_bridge_main' );

		add_settings_field( 'mcp_bridge_mfa_enabled', 'MFA (TOTP) Zorunlu', function () {
			$enabled = (bool) get_option( 'mcp_bridge_mfa_enabled', false );
			echo '<label><input type="checkbox" name="mcp_bridge_mfa_enabled" value="1" ' . checked( $enabled, true, false ) . ' /> OTP zorunlu (X-MCP-OTP)</label>';
		}, 'mcp_bridge', 'mcp_bridge_main' );

		add_settings_field( 'mcp_bridge_mfa_secret', 'MFA Secret', function () {
			$secret = esc_html( get_option( 'mcp_bridge_mfa_secret', '' ) );
			if ( empty( $secret ) ) { $secret = MCP_MFA::ensure_secret(); }
			echo '<input type="text" readonly value="' . $secret . '" class="regular-text" />';
			$otpauth = 'otpauth://totp/MCP%20WP%20Bridge?secret=' . urlencode( $secret );
			echo '<p class="description">OTP uygulamasına ekleyin: ' . esc_html( $otpauth ) . '</p>';
		}, 'mcp_bridge', 'mcp_bridge_main' );

		add_settings_field( 'mcp_bridge_logging_enabled', 'Loglama', function () {
			$enabled = (bool) get_option( 'mcp_bridge_logging_enabled', false );
			echo '<label><input type="checkbox" name="mcp_bridge_logging_enabled" value="1" ' . checked( $enabled, true, false ) . ' /> Olayları error_log ve hook ile kaydet</label>';
		}, 'mcp_bridge', 'mcp_bridge_main' );

		add_settings_field( 'mcp_bridge_rate', 'Rate Limit', function () {
			$max = (int) get_option( 'mcp_bridge_rate_max', 60 );
			$window = (int) get_option( 'mcp_bridge_rate_window', 300 );
			echo 'Maks istek: <input type="number" min="1" name="mcp_bridge_rate_max" value="' . $max . '" class="small-text" /> ';
			echo 'Pencere (sn): <input type="number" min="1" name="mcp_bridge_rate_window" value="' . $window . '" class="small-text" />';
		}, 'mcp_bridge', 'mcp_bridge_main' );
	}

	public static function render() {
		?>
		<div class="wrap">
			<h1>MCP WP Bridge</h1>
			<form method="post" action="options.php">
				<?php settings_fields( 'mcp_bridge' ); ?>
				<?php do_settings_sections( 'mcp_bridge' ); ?>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}
}
