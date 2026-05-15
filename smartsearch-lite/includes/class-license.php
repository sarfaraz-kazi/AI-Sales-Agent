<?php
/**
 * License activation and status management for SmartSearch AI Lite.
 *
 * Calls the remote license server to activate/deactivate/recheck a key.
 * The verify URL is filterable via 'smartsearch_license_verify_url'.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SmartSearch_License {

	const OPTION_KEY        = 'smartsearch_license_key';
	const OPTION_STATUS     = 'smartsearch_license_status';
	const OPTION_EXPIRY     = 'smartsearch_license_expires';
	const OPTION_PLAN       = 'smartsearch_license_plan';
	const OPTION_LAST_CHECK = 'smartsearch_license_last_check';

	const STATUS_ACTIVE   = 'active';
	const STATUS_INVALID  = 'invalid';
	const STATUS_EXPIRED  = 'expired';
	const STATUS_INACTIVE = 'inactive';

	/** @var string Remote license validation endpoint. */
	private string $verify_url;

	public function __construct() {
		$this->verify_url = (string) apply_filters(
			'smartsearch_license_verify_url',
			'https://plugatiq.com/wp-json/smartsearch-license/v1/validate'
		);

		add_action( 'wp_ajax_smartsearch_activate_license',   [ $this, 'ajax_activate' ] );
		add_action( 'wp_ajax_smartsearch_deactivate_license', [ $this, 'ajax_deactivate' ] );
		add_action( 'smartsearch_license_periodic_check',     [ $this, 'periodic_recheck' ] );
	}

	// -------------------------------------------------------------------------
	// Static helpers — safe to call from anywhere without an instance.
	// -------------------------------------------------------------------------

	public static function get_key(): string {
		return (string) get_option( self::OPTION_KEY, '' );
	}

	public static function get_status(): string {
		return (string) get_option( self::OPTION_STATUS, self::STATUS_INACTIVE );
	}

	public static function is_active(): bool {
		return self::get_status() === self::STATUS_ACTIVE;
	}

	public static function get_expiry(): string {
		return (string) get_option( self::OPTION_EXPIRY, '' );
	}

	public static function get_plan(): string {
		return (string) get_option( self::OPTION_PLAN, '' );
	}

	/** Returns the key with all but last 4 chars masked: sk_live_••••••••WXYZ */
	public static function masked_key(): string {
		$key = self::get_key();
		if ( mb_strlen( $key ) <= 4 ) {
			return str_repeat( '•', mb_strlen( $key ) );
		}
		return str_repeat( '•', mb_strlen( $key ) - 4 ) . mb_substr( $key, - 4 );
	}

	// -------------------------------------------------------------------------
	// Core activate / deactivate
	// -------------------------------------------------------------------------

	/**
	 * Activate a license key for this site.
	 *
	 * @return array{ success: bool, message: string, expires_at?: string, plan?: string }
	 */
	public function activate( string $key ): array {
		$key = sanitize_text_field( trim( $key ) );

		if ( empty( $key ) ) {
			return [ 'success' => false, 'message' => __( 'Please enter a license key.', 'smartsearch-lite' ) ];
		}

		// Dev test key — bypasses remote server. Remove or override via filter before going live.
		$test_key = (string) apply_filters( 'smartsearch_test_license_key', 'TEST-SMARTSEARCH-PRO-2026' );
		if ( $test_key !== '' && $key === $test_key ) {
			update_option( self::OPTION_KEY,        $key );
			update_option( self::OPTION_STATUS,     self::STATUS_ACTIVE );
			update_option( self::OPTION_EXPIRY,     '2099-12-31' );
			update_option( self::OPTION_PLAN,       'pro' );
			update_option( self::OPTION_LAST_CHECK, time() );
			return [
				'success'    => true,
				'message'    => __( 'Test license activated. Remove this key before going live.', 'smartsearch-lite' ),
				'expires_at' => '2099-12-31',
				'plan'       => 'pro',
			];
		}

		$response = wp_remote_post(
			$this->verify_url,
			[
				'timeout'    => 20,
				'user-agent' => 'SmartSearch-Lite/' . SMARTSEARCH_VERSION . '; ' . home_url( '/' ),
				'body'       => [
					'license_key' => $key,
					'site_url'    => home_url( '/' ),
					'action'      => 'activate',
					'plugin'      => 'smartsearch-lite',
					'version'     => SMARTSEARCH_VERSION,
				],
			]
		);

		if ( is_wp_error( $response ) ) {
			return [
				'success' => false,
				'message' => __( 'Could not reach the license server. Please check your internet connection and try again.', 'smartsearch-lite' ),
			];
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( ! is_array( $body ) ) {
			return [ 'success' => false, 'message' => __( 'Unexpected response from license server.', 'smartsearch-lite' ) ];
		}

		if ( ! empty( $body['valid'] ) ) {
			update_option( self::OPTION_KEY,        $key );
			update_option( self::OPTION_STATUS,     self::STATUS_ACTIVE );
			update_option( self::OPTION_EXPIRY,     sanitize_text_field( $body['expires_at'] ?? '' ) );
			update_option( self::OPTION_PLAN,       sanitize_text_field( $body['plan'] ?? '' ) );
			update_option( self::OPTION_LAST_CHECK, time() );

			return [
				'success'    => true,
				'message'    => __( 'License activated successfully!', 'smartsearch-lite' ),
				'expires_at' => $body['expires_at'] ?? '',
				'plan'       => $body['plan'] ?? '',
			];
		}

		// Activation failed — store key so the field re-populates, mark invalid.
		update_option( self::OPTION_KEY,    $key );
		update_option( self::OPTION_STATUS, self::STATUS_INVALID );
		update_option( self::OPTION_EXPIRY, '' );
		update_option( self::OPTION_PLAN,   '' );

		$error_msg = isset( $body['message'] )
			? sanitize_text_field( $body['message'] )
			: __( 'License key is invalid or already active on another site.', 'smartsearch-lite' );

		return [ 'success' => false, 'message' => $error_msg ];
	}

	/**
	 * Deactivate the stored license key for this site.
	 *
	 * @return array{ success: bool, message: string }
	 */
	public function deactivate(): array {
		$key = self::get_key();

		if ( ! empty( $key ) ) {
			// Non-blocking — we don't need to wait for the server response.
			wp_remote_post(
				$this->verify_url,
				[
					'timeout'    => 10,
					'blocking'   => false,
					'user-agent' => 'SmartSearch-Lite/' . SMARTSEARCH_VERSION . '; ' . home_url( '/' ),
					'body'       => [
						'license_key' => $key,
						'site_url'    => home_url( '/' ),
						'action'      => 'deactivate',
						'plugin'      => 'smartsearch-lite',
					],
				]
			);
		}

		update_option( self::OPTION_STATUS, self::STATUS_INACTIVE );
		update_option( self::OPTION_EXPIRY, '' );
		update_option( self::OPTION_PLAN,   '' );
		// Intentionally keep the key so the user can re-activate without re-typing it.

		return [ 'success' => true, 'message' => __( 'License deactivated.', 'smartsearch-lite' ) ];
	}

	/**
	 * Silent verification — sends action=verify, never action=activate.
	 *
	 * Returns: true  = server confirmed valid (status updated to active).
	 *          false = server explicitly rejected (status updated to invalid).
	 *          null  = server unreachable or 5xx — caller decides grace behaviour.
	 */
	public function verify(): ?bool {
		$key = self::get_key();
		if ( empty( $key ) ) {
			return false;
		}

		$response = wp_remote_post(
			$this->verify_url,
			[
				'timeout'    => 15,
				'user-agent' => 'SmartSearch-Lite/' . SMARTSEARCH_VERSION . '; ' . home_url( '/' ),
				'body'       => [
					'license_key' => $key,
					'site_url'    => home_url( '/' ),
					'action'      => 'verify',
					'plugin'      => 'smartsearch-lite',
					'version'     => SMARTSEARCH_VERSION,
				],
			]
		);

		if ( is_wp_error( $response ) ) {
			return null;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code >= 500 ) {
			return null;
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $body ) ) {
			return null;
		}

		if ( ! empty( $body['valid'] ) ) {
			update_option( self::OPTION_STATUS,     self::STATUS_ACTIVE );
			update_option( self::OPTION_LAST_CHECK, time() );
			update_option( self::OPTION_EXPIRY,     sanitize_text_field( $body['expires_at'] ?? '' ) );
			update_option( self::OPTION_PLAN,       sanitize_text_field( $body['plan'] ?? '' ) );
			return true;
		}

		// Server explicitly rejected — hard failure, grace does not apply.
		update_option( self::OPTION_STATUS, self::STATUS_INVALID );
		update_option( self::OPTION_EXPIRY, '' );
		update_option( self::OPTION_PLAN,   '' );
		return false;
	}

	/**
	 * Periodic license recheck — hooked to weekly WP-Cron event.
	 * Silently updates status; does not send admin notices.
	 * Uses verify() (action=verify) so the server never counts this as a new activation.
	 * Applies a grace window when the server is temporarily unreachable.
	 */
	public function periodic_recheck(): void {
		$key = self::get_key();
		if ( empty( $key ) || self::get_status() === self::STATUS_INACTIVE ) {
			return;
		}

		$result = $this->verify();

		if ( $result === null ) {
			// Server unreachable — honour grace window before invalidating.
			$last_check = (int) get_option( self::OPTION_LAST_CHECK, 0 );
			$grace_secs = (int) apply_filters( 'smartsearch_license_grace_days', 3 ) * DAY_IN_SECONDS;

			if ( $last_check > 0 && ( time() - $last_check ) < $grace_secs ) {
				return; // Still within grace — leave status unchanged.
			}

			update_option( self::OPTION_STATUS, self::STATUS_INVALID );
		}
		// true → already handled in verify().
		// false → already handled in verify().
	}

	// -------------------------------------------------------------------------
	// AJAX endpoints
	// -------------------------------------------------------------------------

	public function ajax_activate(): void {
		check_ajax_referer( 'smartsearch_admin', 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( [ 'message' => __( 'Unauthorized.', 'smartsearch-lite' ) ] );
		}

		$key    = sanitize_text_field( wp_unslash( $_POST['license_key'] ?? '' ) );
		$result = $this->activate( $key );

		if ( $result['success'] ) {
			wp_send_json_success( $result );
		} else {
			wp_send_json_error( $result );
		}
	}

	public function ajax_deactivate(): void {
		check_ajax_referer( 'smartsearch_admin', 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( [ 'message' => __( 'Unauthorized.', 'smartsearch-lite' ) ] );
		}

		$result = $this->deactivate();
		wp_send_json_success( $result );
	}
}
