<?php

namespace MCP_WP_Bridge;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MCP_MFA {
	public static function is_enabled(): bool {
		return (bool) get_option( 'mcp_bridge_mfa_enabled', false );
	}

	public static function get_secret(): string {
		return (string) get_option( 'mcp_bridge_mfa_secret', '' );
	}

	public static function ensure_secret(): string {
		$secret = self::get_secret();
		if ( empty( $secret ) ) {
			$secret = self::generate_base32_secret( 20 );
			update_option( 'mcp_bridge_mfa_secret', $secret );
		}
		return $secret;
	}

	public static function verify_otp( string $code, int $window = 1 ): bool {
		$secret = self::get_secret();
		if ( empty( $secret ) || ! preg_match( '/^\d{6}$/', $code ) ) {
			return false;
		}
		$timeStep = 30;
		$time = floor( time() / $timeStep );
		for ( $i = -$window; $i <= $window; $i++ ) {
			if ( self::totp( $secret, $time + $i ) === $code ) {
				return true;
			}
		}
		return false;
	}

	private static function totp( string $secret, int $timeSlice ): string {
		$key = self::base32_decode( $secret );
		$time = pack( 'N*', 0 ) . pack( 'N*', $timeSlice );
		$hash = hash_hmac( 'sha1', $time, $key, true );
		$offset = ord( substr( $hash, -1 ) ) & 0x0F;
		$truncated = ( ( ord( $hash[$offset] ) & 0x7F ) << 24 ) |
			( ( ord( $hash[$offset + 1] ) & 0xFF ) << 16 ) |
			( ( ord( $hash[$offset + 2] ) & 0xFF ) << 8 ) |
			( ord( $hash[$offset + 3] ) & 0xFF );
		$code = $truncated % 1000000;
		return str_pad( (string) $code, 6, '0', STR_PAD_LEFT );
	}

	private static function generate_base32_secret( int $length = 16 ): string {
		$alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
		$secret = '';
		for ( $i = 0; $i < $length; $i++ ) {
			$secret .= $alphabet[ random_int( 0, strlen( $alphabet ) - 1 ) ];
		}
		return $secret;
	}

	private static function base32_decode( string $b32 ): string {
		$alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
		$b32 = strtoupper( $b32 );
		$buffer = 0;
		$bitsLeft = 0;
		$out = '';
		for ( $i = 0; $i < strlen( $b32 ); $i++ ) {
			$val = strpos( $alphabet, $b32[$i] );
			if ( $val === false ) { continue; }
			$buffer = ($buffer << 5) | $val;
			$bitsLeft += 5;
			if ( $bitsLeft >= 8 ) {
				$bitsLeft -= 8;
				$out .= chr( ($buffer >> $bitsLeft) & 0xFF );
			}
		}
		return $out;
	}
}
