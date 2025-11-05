<?php

namespace MCP_WP_Bridge_Tests;

use Brain\Monkey;
use MCP_WP_Bridge\MCP_Auth;
use MCP_WP_Bridge\MCP_MFA;
use PHPUnit\Framework\TestCase;

class AuthTest extends TestCase {
	protected function setUp(): void {
		Monkey\setUp();
	}

	protected function tearDown(): void {
		Monkey\tearDown();
	}

	public function test_denies_when_no_token_set() {
		\Brain\Monkey\Functions\when( 'get_option' )->alias( function( $key ){ return ''; } );
		$request = new class {
			public function get_header( $h ) { return null; }
		};
		self::assertFalse( MCP_Auth::validate_request( $request ) );
	}

	public function test_validates_with_matching_token() {
		\Brain\Monkey\Functions\when( 'get_option' )->alias( function( $key ){
			if ( $key === 'mcp_bridge_token' ) return 't0ken';
			if ( $key === 'mcp_bridge_mfa_enabled' ) return false;
			return null;
		} );
		$request = new class {
			public function get_header( $h ) { return $h === 'X-MCP-Token' ? 't0ken' : null; }
		};
		self::assertTrue( MCP_Auth::validate_request( $request ) );
	}

	public function test_mfa_required_and_valid_code() {
		$secret = 'JBSWY3DPEHPK3PXP'; // "Hello!" base32 örneği (test amaçlı)
		\Brain\Monkey\Functions\when( 'get_option' )->alias( function( $key ) use( $secret ){
			if ( $key === 'mcp_bridge_token' ) return 't0ken';
			if ( $key === 'mcp_bridge_mfa_enabled' ) return true;
			if ( $key === 'mcp_bridge_mfa_secret' ) return $secret;
			return null;
		} );

		$code = $this->currentTotp( $secret );
		$request = new class($code) {
			private $code;
			public function __construct($c){ $this->code = $c; }
			public function get_header( $h ) {
				if ( $h === 'X-MCP-Token' ) return 't0ken';
				if ( $h === 'X-MCP-OTP' ) return $this->code;
				return null;
			}
		};
		self::assertTrue( MCP_Auth::validate_request( $request ) );
	}

	public function test_mfa_required_and_invalid_code_denied() {
		\Brain\Monkey\Functions\when( 'get_option' )->alias( function( $key ){
			if ( $key === 'mcp_bridge_token' ) return 't0ken';
			if ( $key === 'mcp_bridge_mfa_enabled' ) return true;
			if ( $key === 'mcp_bridge_mfa_secret' ) return 'JBSWY3DPEHPK3PXP';
			return null;
		} );
		$request = new class {
			public function get_header( $h ) { return $h === 'X-MCP-Token' ? 't0ken' : null; }
		};
		self::assertFalse( MCP_Auth::validate_request( $request ) );
	}

	private function currentTotp( string $secret ): string {
		$ref = new \ReflectionClass( MCP_MFA::class );
		$method = $ref->getMethod( 'verify_otp' );
		// Direkt totp hesaplamak için verify kullanmayacağız; secret ile zaman dilimi hesaplamalıyız.
		// Burada basitçe MCP_MFA::verify_otp yerine private totp'ye erişemediğimizden,
		// geçerli bir kod üretmek için aynı algoritmayı yeniden uygularız.
		return $this->totp($secret, floor(time()/30));
	}

	private function totp( string $secret, int $timeSlice ): string {
		$key = $this->base32_decode( $secret );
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

	private function base32_decode( string $b32 ): string {
		$alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
		$b32 = strtoupper( $b32 );
		$buffer = 0; $bitsLeft = 0; $out = '';
		for ( $i = 0; $i < strlen( $b32 ); $i++ ) {
			$val = strpos( $alphabet, $b32[$i] );
			if ( $val === false ) { continue; }
			$buffer = ($buffer << 5) | $val; $bitsLeft += 5;
			if ( $bitsLeft >= 8 ) { $bitsLeft -= 8; $out .= chr( ($buffer >> $bitsLeft) & 0xFF ); }
		}
		return $out;
	}
}
