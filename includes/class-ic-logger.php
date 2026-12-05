<?php
/**
 * File logger. Writes JSON lines to a file in the plugin's private folder (random name under uploads) so we (or the
 * site owner) can inspect what happened, and can be sent to Info Coche support.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Infocoche_Informes_Logger {

	const MAX_BYTES = 2097152; // 2 MB before rotation.

	/** The private folder (random name, see Infocoche_Informes_Storage::private_dir()). */
	private function log_dir() {
		$dir = Infocoche_Informes_Storage::log_dir();
		if ( ! file_exists( $dir ) ) {
			Infocoche_Informes_Storage::ensure_dirs();
		}
		return $dir;
	}

	private function file() {
		return $this->log_dir() . '/plugin.log';
	}

	public function log( $level, $message, $context = array() ) {
		$file = $this->file();
		if ( file_exists( $file ) && filesize( $file ) > self::MAX_BYTES ) {
			@rename( $file, $file . '.1' ); // phpcs:ignore -- keep one rotation in the plugin's own private folder.
		}
		$line = wp_json_encode(
			array(
				'ts'      => gmdate( 'c' ),
				'level'   => $level,
				'msg'     => $message,
				'context' => $context,
			)
		);
		@file_put_contents( $file, $line . "\n", FILE_APPEND | LOCK_EX );
	}

	public function info( $m, $c = array() ) {
		$this->log( 'info', $m, $c );
	}

	public function warning( $m, $c = array() ) {
		$this->log( 'warning', $m, $c );
	}

	public function error( $m, $c = array() ) {
		$this->log( 'error', $m, $c );
	}

	public function get_tail( $lines = 200 ) {
		$file = $this->file();
		if ( ! file_exists( $file ) ) {
			return '';
		}
		$content = file( $file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES );
		if ( ! $content ) {
			return '';
		}
		return implode( "\n", array_slice( $content, -1 * absint( $lines ) ) );
	}

	public function clear() {
		$file = $this->file();
		if ( file_exists( $file ) ) {
			wp_delete_file( $file );
		}
	}

	/** The site's own settings for support: no keys, passwords or customers' data. */
	private static function public_config() {
		$o = get_option( Infocoche_Informes_Plugin::OPTION, array() );
		$o = is_array( $o ) ? $o : array();
		return array(
			'environment'    => isset( $o['environment'] ) ? $o['environment'] : '',
			'payment_mode'   => isset( $o['payment_mode'] ) ? $o['payment_mode'] : '',
			'price'          => isset( $o['price'] ) ? $o['price'] : '',
			'has_api_key'    => ! empty( $o['api_key'] ) || ( defined( 'INFOCOCHE_API_KEY' ) && INFOCOCHE_API_KEY ),
			'has_stripe'     => ! empty( $o['stripe_secret_key'] ) || ( defined( 'INFOCOCHE_STRIPE_SECRET_KEY' ) && INFOCOCHE_STRIPE_SECRET_KEY ),
			'has_webhook'    => ! empty( $o['stripe_webhook_secret'] ) || ( defined( 'INFOCOCHE_STRIPE_WEBHOOK_SECRET' ) && INFOCOCHE_STRIPE_WEBHOOK_SECRET ),
			'last_webhook'   => (int) get_option( 'infocoche_informes_last_webhook', 0 ),
			'smtp_on'        => ! empty( $o['smtp_on'] ),
			'smtp_host'      => isset( $o['smtp_host'] ) ? $o['smtp_host'] : '',
		);
	}

	/**
	 * $for_info_coche: what the Send button sends. It never includes log lines
	 * (they are free text): only the last errors as codes, see
	 * Infocoche_Informes_Notify::safe_event(). The downloaded file keeps the
	 * full log, for the owner to read or forward themselves.
	 */
	public function build_diagnostics( $for_info_coche = false ) {
		$d = array(
			'site'           => home_url(),
			'plugin_version' => INFOCOCHE_INFORMES_VERSION,
			'wp_version'     => get_bloginfo( 'version' ),
			'php_version'    => PHP_VERSION,
			'generated_at'   => gmdate( 'c' ),
			// Non-secret configuration only: keys are never exported.
			'config'         => self::public_config(),
		);
		if ( $for_info_coche ) {
			$d['recent_errors'] = Infocoche_Informes_Notify::recent();
		} else {
			$d['log_tail'] = $this->get_tail( 300 );
		}
		return $d;
	}
}
