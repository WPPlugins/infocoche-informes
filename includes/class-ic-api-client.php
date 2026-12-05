<?php
/**
 * Server-side HTTP client for the Info Coche API.
 *
 * The API key never reaches the browser: every call happens here, on the server,
 * with the X-IC-API-KEY header. Transient failures (timeouts, 5xx, DGT down) are
 * retried with exponential backoff.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Infocoche_Informes_Api_Client {

	const MAX_RETRIES = 2;          // total attempts = 1 + MAX_RETRIES
	const BASE_BACKOFF_MS = 600;    // 0.6s, 1.2s, ...
	const TIMEOUT = 45;
	const BALANCE_CACHE = 'infocoche_informes_balance';

	/** @var Infocoche_Informes_Settings */
	private $settings;
	/** @var Infocoche_Informes_Logger */
	private $logger;

	public function __construct( $settings, $logger ) {
		$this->settings = $settings;
		$this->logger   = $logger;
	}

	public function base_url( $env = null ) {
		$env = $env ? $env : $this->settings->get( 'environment' );
		return ( 'pre' === $env ) ? INFOCOCHE_INFORMES_API_PRE : INFOCOCHE_INFORMES_API_PROD;
	}

	/** infocoche.net (or the PRE web) for an environment. */
	public static function web_url( $env ) {
		return ( 'pre' === $env ) ? INFOCOCHE_INFORMES_WEB_PRE : INFOCOCHE_INFORMES_WEB_PROD;
	}

	/** ic_test_… keys belong to PRE, ic_live_… to production. */
	public static function env_from_key( $key ) {
		if ( 0 === strpos( (string) $key, 'ic_test_' ) ) {
			return 'pre';
		}
		if ( 0 === strpos( (string) $key, 'ic_live_' ) ) {
			return 'prod';
		}
		return '';
	}

	private function api_key() {
		return $this->settings->api_key();
	}

	public function has_key() {
		return '' !== $this->api_key();
	}

	private function headers() {
		return array(
			'X-IC-API-KEY' => $this->api_key(),
			'Content-Type' => 'application/json',
			'Accept'       => 'application/json',
			'User-Agent'   => 'InfoCoche-WP/' . INFOCOCHE_INFORMES_VERSION . '; ' . home_url(),
			// Lets Info Coche see which site uses each key (and, later, lock a key to it).
			'X-IC-SITE'    => home_url(),
		);
	}

	/**
	 * Whether a result should be retried (transient).
	 */
	private function is_transient( $code, $is_wp_error ) {
		if ( $is_wp_error ) {
			return true; // network/timeout
		}
		return ( $code >= 500 && $code <= 599 ) || 0 === $code;
	}

	/**
	 * Low-level request with retries. Returns array( code, body_array, raw, error ).
	 */
	/** The only call allowed before an account is connected: the owner pressed «Connect». */
	const CONNECT_PATH = '/user/v2/plugin-connect/';

	private function request( $method, $path, $body = null, $retries = self::MAX_RETRIES, $env = null ) {
		// Nothing leaves the site until the owner connects an account: no plate,
		// no site address, no status check. Every caller gets a clean "not
		// connected" answer instead of a network call.
		if ( self::CONNECT_PATH !== $path && ! $this->has_key() ) {
			return array( 'code' => 0, 'body' => array(), 'raw' => '', 'error' => 'not_connected' );
		}
		$url     = trailingslashit( $this->base_url( $env ) ) . ltrim( $path, '/' );
		$args    = array(
			'method'    => $method,
			'timeout'   => self::TIMEOUT,
			'sslverify' => true,
			'headers'   => $this->headers(),
		);
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}

		$attempt = 0;
		$last    = array( 'code' => 0, 'body' => array(), 'raw' => '', 'error' => 'unknown' );

		while ( $attempt <= $retries ) {
			$response = wp_remote_request( $url, $args );
			$is_err   = is_wp_error( $response );
			$code     = $is_err ? 0 : (int) wp_remote_retrieve_response_code( $response );
			$raw      = $is_err ? '' : wp_remote_retrieve_body( $response );
			$decoded  = $raw ? json_decode( $raw, true ) : array();

			$last = array(
				'code'  => $code,
				'body'  => is_array( $decoded ) ? $decoded : array(),
				'raw'   => $raw,
				'error' => $is_err ? $response->get_error_message() : '',
			);

			if ( ! $this->is_transient( $code, $is_err ) ) {
				return $last;
			}

			$this->logger->warning(
				'Transient API failure, will retry',
				array( 'attempt' => $attempt, 'code' => $code, 'path' => $path, 'error' => $last['error'] )
			);

			$attempt++;
			if ( $attempt <= $retries ) {
				// Exponential backoff (usleep takes microseconds).
				usleep( self::BASE_BACKOFF_MS * 1000 * pow( 2, $attempt - 1 ) );
			}
		}

		return $last;
	}

	/**
	 * Account info (email, fullName, crLeft, status).
	 */
	public function whoami() {
		$res = $this->request( 'GET', '/user/v2/whoami/' );
		if ( 200 === (int) $res['code'] && isset( $res['body']['crLeft'] ) ) {
			set_transient( self::BALANCE_CACHE, (int) $res['body']['crLeft'], 10 * MINUTE_IN_SECONDS );
		}
		return $res;
	}

	/**
	 * Credits left, cached for a few minutes (null if unknown). Used before
	 * taking a payment: never charge a visitor when no report can be produced.
	 */
	public function balance( $fresh = false ) {
		$cached = get_transient( self::BALANCE_CACHE );
		if ( ! $fresh && false !== $cached ) {
			return (int) $cached;
		}
		$res = $this->whoami();
		return ( 200 === (int) $res['code'] && isset( $res['body']['crLeft'] ) ) ? (int) $res['body']['crLeft'] : null;
	}

	/** The API answer doesn't carry the balance: keep the cache honest. */
	public function spent_one() {
		$cached = get_transient( self::BALANCE_CACHE );
		if ( false !== $cached ) {
			set_transient( self::BALANCE_CACHE, max( 0, (int) $cached - 1 ), 10 * MINUTE_IN_SECONDS );
		}
	}

	/**
	 * Translate an API failure into a sentence for the site owner.
	 */
	public static function explain( $res ) {
		$code   = (int) $res['code'];
		$body   = is_array( $res['body'] ) ? $res['body'] : array();
		$reason = isset( $body['reason'] ) ? (string) $body['reason'] : '';
		$ic     = isset( $body['IC_CODE'] ) ? (string) $body['IC_CODE'] : '';
		if ( 0 === $code ) {
			return __( 'No connection with Info Coche. Check that your server can reach the internet.', 'infocoche-informes' );
		}
		if ( 426 === $code ) {
			$extra = isset( $body['pluginMessage'] ) ? trim( (string) $body['pluginMessage'] ) : '';
			return trim( __( 'This version of the plugin can no longer request reports. Update it in WordPress, Plugins.', 'infocoche-informes' ) . ' ' . $extra );
		}
		if ( 401 === $code ) {
			return __( 'The API key is not valid or has been revoked.', 'infocoche-informes' );
		}
		if ( 403 === $code && 'NOT_ACCEPTED_TERMS_OF_USE' === $ic ) {
			return __( 'The terms of use haven\'t been accepted: sign in to your infocoche.net dashboard and accept them.', 'infocoche-informes' );
		}
		if ( 400 === $code && ( 'Invalid user' === $reason || false !== stripos( $reason, 'left' ) ) ) {
			return __( 'You have no credits left. Top up a pack at infocoche.net.', 'infocoche-informes' );
		}
		if ( false !== stripos( $reason, 'temporary down' ) ) {
			return __( 'The DGT service isn\'t available right now. Try again in a few minutes.', 'infocoche-informes' );
		}
		$desc = isset( $body['IC_DESCRIPTION'] ) && '' !== (string) $body['IC_DESCRIPTION'] ? (string) $body['IC_DESCRIPTION'] : $reason;
		if ( false !== stripos( $desc, 'no DGT fee available' ) ) {
			return __( 'The report can\'t be requested from the DGT right now. Retry in a few minutes.', 'infocoche-informes' );
		}
		if ( false !== stripos( $desc, 'DGT service is not responding' ) || false !== stripos( $desc, 'connect to the DGT' ) ) {
			return __( 'The DGT isn\'t responding right now. Retry in a few minutes.', 'infocoche-informes' );
		}
		if ( '' === $desc && 400 === $code ) {
			return __( 'The DGT could not issue the report. Retry in a few minutes; if it fails again, write to us.', 'infocoche-informes' );
		}
		/* translators: 1: HTTP code, 2: API message */
		return sprintf( __( 'Error %1$d: %2$s', 'infocoche-informes' ), $code, $desc ? $desc : __( 'no details', 'infocoche-informes' ) );
	}

	/**
	 * When Info Coche emails the owner that credits are running low (the same
	 * settings as the web's analytics page). GET reads, POST saves.
	 */
	public function credit_alerts() {
		return $this->request( 'GET', '/user/v2/credit-alerts/' );
	}

	public function save_credit_alerts( array $data ) {
		return $this->request( 'POST', '/user/v2/credit-alerts/', $data, 0 );
	}

	/**
	 * A single-use link (5 minutes) that opens the account on infocoche.net:
	 * dest packs (buy credits), stats (analytics) or alerts.
	 */
	public function login_link( $dest ) {
		return $this->request( 'POST', '/user/v2/login-link/', array( 'dest' => $dest ), 0 );
	}

	/**
	 * "Conectar con mi cuenta de Info Coche": exchange the code the web sent
	 * back for an API key bound to this site. No key needed yet.
	 */
	public function exchange_connect_code( $code, $env ) {
		return $this->request( 'POST', self::CONNECT_PATH, array( 'code' => $code, 'site' => home_url() ), 0, $env );
	}

	/**
	 * An error (or the diagnostics the owner chose to send) to Info Coche.
	 * Errors go without waiting for the answer.
	 */
	public function plugin_event( array $body, $blocking = false ) {
		if ( $blocking ) {
			return $this->request( 'POST', '/user/v2/plugin-events/', $body, 0 );
		}
		wp_remote_post(
			trailingslashit( $this->base_url() ) . 'user/v2/plugin-events/',
			array(
				'timeout'  => 3,
				'blocking' => false,
				'headers'  => $this->headers(),
				'body'     => wp_json_encode( $body ),
			)
		);
		return array( 'code' => 0, 'body' => array() );
	}

	/** Revoke this site's own key (on "Desconectar"). */
	public function revoke_key( $prefix ) {
		return $this->request( 'POST', '/user/v2/apikey/revoke/', array( 'prefix' => $prefix ), 0 );
	}

	/**
	 * Complete-report service status.
	 */
	public function system_status() {
		return $this->request( 'GET', '/reports_api/v2/reports-system-status/COMPLETE_REPORT/' );
	}

	/**
	 * Request a complete report WITHOUT a fee (managed-CR); the PDF comes back
	 * in base64 and the plugin delivers it itself (white label: the end customer
	 * never gets an Info Coche email).
	 *
	 * Never retried: a timeout may still have spent a DGT fee on our side. Instead
	 * allow_already_asked=false makes a second call for the same plate within
	 * 24 h return the report already paid, at no extra cost.
	 *
	 * @param string $plate
	 * @param array  $echo  Opaque object echoed back (useful to match your own id).
	 */
	public function request_report( $plate, $echo = array() ) {
		$plate = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) $plate ) );
		$body  = array( 'allow_already_asked' => false );
		if ( ! empty( $echo ) ) {
			$body['echo'] = $echo;
		}
		return $this->request( 'POST', '/reports_api/v2/request-complete-report/' . rawurlencode( $plate ) . '/', $body, 0 );
	}
}
