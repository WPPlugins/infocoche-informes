<?php
/**
 * Outgoing notices:
 *
 *  - Telegram (optional, tucked away in Ajustes > Avanzado): sales, requests
 *    and errors of this site to a chat of the owner's choice.
 *  - Errors to Info Coche (off by default, the owner turns it on): only codes
 *    the plugin itself defines (which step failed, HTTP / SMTP / Info Coche
 *    error code, versions). No free text ever leaves the site, so no message
 *    can carry a customer's data. Grouped and throttled on both sides.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Infocoche_Informes_Notify {

	const MAX_REPORTS_HOUR = 20;

	/** The last errors, kept on this site for the diagnostics (same safe fields). */
	const RECENT_OPTION = 'infocoche_informes_recent_errors';
	const RECENT_MAX    = 50;

	/**
	 * The only fields an error report can carry, each with the shape its value
	 * must have. Every value is set by the plugin's code (a status code, a step
	 * name, a file of the plugin), never typed by a customer; anything else, or
	 * any value with another shape, is dropped.
	 */
	const SAFE_FIELDS = array(
		'http'        => 'int',
		'line'        => 'int',
		'paid'        => 'bool',
		'ic_code'     => '/^[A-Z]{2,6}_?[0-9]{1,4}$/',
		'source'      => '/^[a-z_]{1,20}$/',
		'via'         => '/^[A-Za-z0-9._-]{1,80}$/',
		'smtp'        => '/^[2-5][0-9]{2}( [2-5]\.[0-9]{1,3}\.[0-9]{1,3})?$/',
		'stripe_code' => '/^[a-z_]{1,60}$/',
		'path'        => '/^[a-z0-9_\/\x{2026}-]{1,80}$/u',
		'file'        => '/^[A-Za-z0-9_\/.-]{1,120}$/',
		'mode'        => '/^[a-z_]{1,12}$/',
		'env'         => '/^[a-z_]{1,12}$/',
	);

	/** @var Infocoche_Informes_Settings */
	private $settings;
	/** @var Infocoche_Informes_Api_Client */
	private $api;
	/** @var Infocoche_Informes_Logger */
	private $logger;

	public function __construct( $settings, $api, $logger ) {
		$this->settings = $settings;
		$this->api      = $api;
		$this->logger   = $logger;
	}

	/** The plugin's instance, or null very early in the load. */
	public static function get() {
		$p = function_exists( 'infocoche_informes' ) ? infocoche_informes() : null;
		return $p && $p->notify ? $p->notify : null;
	}

	public function register() {
		register_shutdown_function( array( $this, 'catch_fatal' ) );
	}

	/* ------------------------------------------------------------------ */
	/* Telegram                                                            */
	/* ------------------------------------------------------------------ */

	public function telegram_ready() {
		return '' !== (string) $this->settings->get( 'tg_token' ) && '' !== (string) $this->settings->get( 'tg_chat' );
	}

	/** @return true|WP_Error */
	public function telegram( $text, $blocking = false ) {
		if ( ! $this->telegram_ready() ) {
			return new WP_Error( 'off', __( 'The bot token or the chat is missing.', 'infocoche-informes' ) );
		}
		$res = wp_remote_post(
			'https://api.telegram.org/bot' . rawurlencode( $this->settings->get( 'tg_token' ) ) . '/sendMessage',
			array(
				'timeout'  => $blocking ? 10 : 3,
				'blocking' => $blocking,
				'body'     => array(
					'chat_id'                  => $this->settings->get( 'tg_chat' ),
					'text'                     => mb_substr( $text, 0, 4000 ),
					'disable_web_page_preview' => 'true',
				),
			)
		);
		if ( ! $blocking ) {
			return true;
		}
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$body = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( empty( $body['ok'] ) ) {
			return new WP_Error( 'telegram', isset( $body['description'] ) ? $body['description'] : __( 'Telegram did not accept the message.', 'infocoche-informes' ) );
		}
		return true;
	}

	private function site_tag() {
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		return $host . ( 'pre' === $this->settings->get( 'environment' ) ? ' [pruebas]' : '' );
	}

	public function sale( $row ) {
		if ( ! $this->settings->get( 'tg_sales' ) || ! $this->telegram_ready() ) {
			return;
		}
		$lines = array(
			/* translators: %s site */
			sprintf( __( 'Sale on %s', 'infocoche-informes' ), $this->site_tag() ),
			/* translators: %s plate */
			sprintf( __( 'Plate: %s', 'infocoche-informes' ), $row->plate ),
		);
		if ( $row->amount_cents ) {
			/* translators: %s money */
			$lines[] = sprintf( __( 'Amount: %s', 'infocoche-informes' ), Infocoche_Informes_Fulfillment::money( $row->amount_cents ) );
		}
		if ( $row->target_email ) {
			/* translators: %s email */
			$lines[] = sprintf( __( 'Customer: %s', 'infocoche-informes' ), $row->target_email );
		}
		if ( ! empty( $row->billing ) ) {
			$lines[] = __( 'Wants an invoice', 'infocoche-informes' );
		}
		$this->telegram( implode( "\n", $lines ) );
	}

	/** A report that failed: what, for whom, whether it is paid, and where to fix it. */
	public function report_failed( $row, $message, $paid ) {
		if ( ! $row || ! $this->settings->get( 'tg_errors' ) || ! $this->telegram_ready() ) {
			return;
		}
		$lines = array(
			/* translators: %s site */
			sprintf( __( 'Report not generated on %s', 'infocoche-informes' ), $this->site_tag() ),
			/* translators: %s plate */
			sprintf( __( 'Plate: %s', 'infocoche-informes' ), $row->plate ),
		);
		if ( $row->target_email ) {
			/* translators: %s email */
			$lines[] = sprintf( __( 'Customer: %s', 'infocoche-informes' ), $row->target_email );
		}
		/* translators: %s reason */
		$lines[] = sprintf( __( 'Reason: %s', 'infocoche-informes' ), $message );
		if ( $paid && $row->amount_cents ) {
			/* translators: %s money */
			$lines[] = sprintf( __( 'Already paid %s: retry it or refund them in Stripe.', 'infocoche-informes' ), Infocoche_Informes_Fulfillment::money( $row->amount_cents ) );
		} else {
			$lines[] = __( 'Nothing was charged. Retry whenever you want.', 'infocoche-informes' );
		}
		/* translators: %s url */
		$lines[] = sprintf( __( 'Open: %s', 'infocoche-informes' ), admin_url( 'admin.php?page=infocoche-informes-requests&id=' . (int) $row->id ) );
		$this->telegram( implode( "\n", $lines ) );
	}

	public function request( $plate, $email ) {
		if ( ! $this->settings->get( 'tg_requests' ) || ! $this->telegram_ready() ) {
			return;
		}
		/* translators: 1: site, 2: plate, 3: email */
		$this->telegram( sprintf( __( "Solicitud en %1\$s\nMatrícula: %2\$s\nCliente: %3\$s\nPendiente de cobrar y generar.", 'infocoche-informes' ), $this->site_tag(), $plate, $email ) );
	}

	/* ------------------------------------------------------------------ */
	/* Errors                                                              */
	/* ------------------------------------------------------------------ */

	/**
	 * Something failed: log it, tell the owner's Telegram (if on) and Info Coche
	 * (unless switched off). $context must not carry personal data.
	 */
	public function error( $event, $message, array $context = array() ) {
		$this->logger->error( $event . ': ' . $message, $context );
		if ( $this->settings->get( 'tg_errors' ) && $this->telegram_ready() && $this->first_time( 'tg', $event, $message ) ) {
			/* translators: 1: site, 2: message */
			$this->telegram( sprintf( __( "Error en %1\$s\n%2\$s", 'infocoche-informes' ), $this->site_tag(), $message ) );
		}
		$this->report( 'error', $event, $message, $context );
	}

	/** Once an hour per distinct error and channel. */
	private function first_time( $channel, $event, $message ) {
		$key = 'infocoche_informes_seen_' . $channel . '_' . md5( $event . '|' . $message );
		if ( get_transient( $key ) ) {
			return false;
		}
		set_transient( $key, 1, HOUR_IN_SECONDS );
		return true;
	}

	/**
	 * $message stays in this site's log; Info Coche gets only the event name and
	 * the SAFE_FIELDS of $context (see safe_event()).
	 */
	public function report( $level, $event, $message, array $context = array(), $log = '' ) {
		$safe = self::safe_event( $event, $context );
		if ( 'diagnostics' !== $safe['event'] ) {
			self::remember( $level, $safe );
		}
		if ( ! $this->settings->get( 'share_errors' ) && 'diagnostics' !== $safe['event'] ) {
			return false;
		}
		if ( ! $this->api->has_key() ) {
			return false;
		}
		if ( 'diagnostics' !== $safe['event'] ) {
			if ( ! $this->first_time( 'ic', $safe['event'], $safe['message'] ) ) {
				return false;
			}
			$n = (int) get_transient( 'infocoche_informes_reports_hour' );
			if ( $n >= self::MAX_REPORTS_HOUR ) {
				return false;
			}
			set_transient( 'infocoche_informes_reports_hour', $n + 1, HOUR_IN_SECONDS );
		}
		$res = $this->api->plugin_event(
			array(
				'event'   => $safe['event'],
				'level'   => in_array( $level, array( 'info', 'warning', 'error' ), true ) ? $level : 'error',
				'message' => $safe['message'],
				'version' => INFOCOCHE_INFORMES_VERSION,
				'wp'      => get_bloginfo( 'version' ),
				'php'     => PHP_VERSION,
				'context' => $safe['context'],
				'log'     => (string) $log,
			),
			'diagnostics' === $safe['event']
		);
		return 'diagnostics' === $safe['event'] ? $res : true;
	}

	/**
	 * What may leave the site about an error: the event name (a constant of the
	 * plugin) and the allow-listed fields whose value has the expected shape.
	 * The summary line is built from those same fields, so it can't carry
	 * anything else either.
	 */
	public static function safe_event( $event, array $context = array() ) {
		$event = preg_match( '/^[a-z_]{1,40}$/', (string) $event ) ? (string) $event : 'other';
		$safe  = array();
		foreach ( self::SAFE_FIELDS as $key => $rule ) {
			if ( ! array_key_exists( $key, $context ) ) {
				continue;
			}
			$v = $context[ $key ];
			if ( 'int' === $rule ) {
				if ( is_numeric( $v ) ) {
					$safe[ $key ] = (int) $v;
				}
			} elseif ( 'bool' === $rule ) {
				$safe[ $key ] = (bool) $v;
			} elseif ( is_scalar( $v ) && preg_match( $rule, (string) $v ) ) {
				$safe[ $key ] = (string) $v;
			}
		}
		$parts = array( $event );
		foreach ( $safe as $k => $v ) {
			$parts[] = $k . '=' . ( is_bool( $v ) ? ( $v ? '1' : '0' ) : $v );
		}
		return array(
			'event'   => $event,
			'message' => implode( ' ', $parts ),
			'context' => $safe,
		);
	}

	/** Keeps the last errors (safe fields only) for the diagnostics. */
	private static function remember( $level, array $safe ) {
		$list = get_option( self::RECENT_OPTION, array() );
		$list = is_array( $list ) ? $list : array();
		$last = end( $list );
		if ( is_array( $last ) && isset( $last['message'] ) && $last['message'] === $safe['message'] ) {
			$list[ key( $list ) ]['count'] = (int) $last['count'] + 1;
			$list[ key( $list ) ]['at']    = gmdate( 'c' );
		} else {
			$list[] = array(
				'at'      => gmdate( 'c' ),
				'level'   => (string) $level,
				'message' => $safe['message'],
				'count'   => 1,
			);
		}
		update_option( self::RECENT_OPTION, array_slice( $list, -self::RECENT_MAX ), false );
	}

	/** The last errors kept by remember(), newest last. */
	public static function recent() {
		$list = get_option( self::RECENT_OPTION, array() );
		return is_array( $list ) ? array_values( $list ) : array();
	}

	/** A fatal error inside the plugin's own files is reported too. */
	public function catch_fatal() {
		$e = error_get_last();
		if ( ! $e || ! in_array( $e['type'], array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR ), true ) ) {
			return;
		}
		if ( false === strpos( wp_normalize_path( $e['file'] ), wp_normalize_path( INFOCOCHE_INFORMES_DIR ) ) ) {
			return;
		}
		$file = str_replace( wp_normalize_path( INFOCOCHE_INFORMES_DIR ), '', wp_normalize_path( $e['file'] ) );
		$this->error( 'php_fatal', mb_substr( $e['message'], 0, 300 ), array( 'file' => $file, 'line' => (int) $e['line'] ) );
	}
}
