<?php
/**
 * Thin wrapper over the single options array, with sanitization.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Infocoche_Informes_Settings {

	private $opts;

	public function __construct() {
		$stored = get_option( Infocoche_Informes_Plugin::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		$this->opts = wp_parse_args( self::migrate( $stored ), Infocoche_Informes_Plugin::defaults() );
	}

	/**
	 * v1 had request_mode instant|pending. Keep each site doing what it did:
	 * pending -> manual, instant -> free (and the admin shows a warning about it).
	 */
	private static function migrate( array $stored ) {
		if ( ! isset( $stored['payment_mode'] ) && isset( $stored['request_mode'] ) ) {
			$stored['payment_mode']       = ( 'pending' === $stored['request_mode'] ) ? 'manual' : 'free';
		}
		// v2/v3.0 had a single "ask the name" box.
		if ( ! isset( $stored['field_name'] ) && isset( $stored['ask_name'] ) ) {
			$stored['field_name'] = $stored['ask_name'] ? 'optional' : 'off';
		}
		// Sites configured before the setup wizard existed don't need it.
		if ( ! isset( $stored['wizard_done'] ) && ! empty( $stored['api_key'] ) ) {
			$stored['wizard_done'] = 1;
		}
		return $stored;
	}

	public function get( $key ) {
		return isset( $this->opts[ $key ] ) ? $this->opts[ $key ] : null;
	}

	public function all() {
		return $this->opts;
	}

	public function save( array $input ) {
		$clean = $this->sanitize( $input );
		update_option( Infocoche_Informes_Plugin::OPTION, $clean );
		$this->opts = wp_parse_args( $clean, Infocoche_Informes_Plugin::defaults() );
		return $this->opts;
	}

	/** Use unsaved values for this request only (the Venta preview). */
	public function preview( array $over ) {
		$this->opts = wp_parse_args( $this->sanitize( $over ), $this->opts );
	}

	/** API key: what the panel saved; a wp-config constant only as a fallback. */
	public function api_key() {
		$key = (string) $this->get( 'api_key' );
		if ( '' === $key && defined( 'INFOCOCHE_API_KEY' ) && INFOCOCHE_API_KEY ) {
			return INFOCOCHE_API_KEY;
		}
		return $key;
	}

	public function stripe_secret() {
		$v = (string) $this->get( 'stripe_secret_key' );
		if ( '' === $v && defined( 'INFOCOCHE_STRIPE_SECRET_KEY' ) && INFOCOCHE_STRIPE_SECRET_KEY ) {
			return INFOCOCHE_STRIPE_SECRET_KEY;
		}
		return $v;
	}

	public function stripe_webhook_secret() {
		$v = (string) $this->get( 'stripe_webhook_secret' );
		if ( '' === $v && defined( 'INFOCOCHE_STRIPE_WEBHOOK_SECRET' ) && INFOCOCHE_STRIPE_WEBHOOK_SECRET ) {
			return INFOCOCHE_STRIPE_WEBHOOK_SECRET;
		}
		return $v;
	}

	public function smtp_password() {
		$pw = (string) $this->get( 'smtp_pass' );
		if ( '' === $pw && defined( 'INFOCOCHE_SMTP_PASSWORD' ) && INFOCOCHE_SMTP_PASSWORD ) {
			return INFOCOCHE_SMTP_PASSWORD;
		}
		return $pw;
	}

	/** Commercial name: the setting, else the site title. */
	public function brand() {
		$b = $this->get( 'brand_name' );
		return $b ? $b : wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	}

	public function logo_url() {
		$id = (int) $this->get( 'logo_id' );
		if ( ! $id ) {
			return '';
		}
		$src = wp_get_attachment_image_src( $id, 'medium' );
		return $src ? $src[0] : '';
	}

	/** DGT fee shown in the "report + fee" display (it is part of the price). */
	public function fee_cents() {
		return (int) round( (float) $this->get( 'fee_amount' ) * 100 );
	}

	public function price_cents() {
		return (int) round( (float) $this->get( 'price' ) * 100 );
	}

	/** Stripe mode is only "ready" with a key and a price. */
	public function stripe_ready() {
		return '' !== $this->stripe_secret() && $this->price_cents() >= 50;
	}

	/** In test mode only the sample plates have a report. */
	public function is_test() {
		return 'pre' === $this->get( 'environment' );
	}

	public static function is_sample_plate( $plate ) {
		return (bool) preg_match( '/^000[0-9]BBB$/', strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) $plate ) ) );
	}

	/** null when the plate can be asked for; otherwise why not. */
	public function plate_problem( $plate ) {
		if ( $this->is_test() && ! self::is_sample_plate( $plate ) ) {
			return __( 'In test mode there are only reports for the sample plates 0000BBB to 0009BBB. Once you switch to production you can request any.', 'infocoche-informes' );
		}
		return null;
	}

	/** SMTP presets: the owner picks the provider and only types the password. */
	public static function mail_providers() {
		return array(
			'google'    => array( 'label' => 'Google', 'hint' => 'Gmail, Workspace', 'host' => 'smtp.gmail.com', 'port' => 587, 'secure' => 'tls' ),
			'microsoft' => array( 'label' => 'Microsoft', 'hint' => 'Outlook, 365', 'host' => 'smtp.office365.com', 'port' => 587, 'secure' => 'tls' ),
			'ionos'     => array( 'label' => 'IONOS', 'hint' => '', 'host' => 'smtp.ionos.es', 'port' => 587, 'secure' => 'tls' ),
			'hostinger' => array( 'label' => 'Hostinger', 'hint' => '', 'host' => 'smtp.hostinger.com', 'port' => 465, 'secure' => 'ssl' ),
		);
	}

	public function sanitize( array $in ) {
		$out = $this->opts;
		unset( $out['request_mode'], $out['free_require_login'] );

		if ( isset( $in['environment'] ) ) {
			$out['environment'] = ( 'pre' === $in['environment'] ) ? 'pre' : 'prod';
		}
		foreach ( array( 'api_key', 'stripe_secret_key', 'stripe_webhook_secret', 'smtp_pass', 'tg_token' ) as $secret ) {
			// Secret fields are rendered empty; an empty submit keeps the stored value.
			if ( isset( $in[ $secret ] ) && '' !== trim( $in[ $secret ] ) ) {
				$out[ $secret ] = trim( sanitize_text_field( $in[ $secret ] ) );
			}
			if ( ! empty( $in[ $secret . '_clear' ] ) ) {
				$out[ $secret ] = '';
			}
		}
		if ( isset( $in['payment_mode'] ) ) {
			$out['payment_mode'] = in_array( $in['payment_mode'], array( 'stripe', 'manual', 'free' ), true ) ? $in['payment_mode'] : 'manual';
		}
		if ( isset( $in['price'] ) ) {
			$price        = (float) str_replace( ',', '.', (string) $in['price'] );
			$out['price'] = $price > 0 ? number_format( $price, 2, '.', '' ) : '';
		}
		if ( isset( $in['product_name'] ) ) {
			$out['product_name'] = sanitize_text_field( $in['product_name'] );
		}
		if ( isset( $in['terms_url'] ) ) {
			$out['terms_url'] = esc_url_raw( $in['terms_url'] );
		}
		foreach ( array( 'email_from_name', 'brand_name', 'smtp_host', 'smtp_user', 'email_subject' ) as $text ) {
			if ( isset( $in[ $text ] ) ) {
				$out[ $text ] = sanitize_text_field( $in[ $text ] );
			}
		}
		foreach ( array( 'email_from', 'reply_to' ) as $mail ) {
			if ( isset( $in[ $mail ] ) ) {
				$out[ $mail ] = is_email( trim( $in[ $mail ] ) ) ? sanitize_email( $in[ $mail ] ) : '';
			}
		}
		foreach ( array( 'email_body', 'email_footer' ) as $long ) {
			if ( isset( $in[ $long ] ) ) {
				$out[ $long ] = sanitize_textarea_field( $in[ $long ] );
			}
		}
		if ( isset( $in['price_display'] ) ) {
			$out['price_display'] = in_array( $in['price_display'], array( 'split', 'full' ), true ) ? $in['price_display'] : 'total';
		}
		if ( isset( $in['fee_amount'] ) ) {
			$fee               = (float) str_replace( ',', '.', (string) $in['fee_amount'] );
			$out['fee_amount'] = $fee >= 0 ? number_format( $fee, 2, '.', '' ) : '8.67';
		}
		if ( isset( $in['pdf_retention_days'] ) ) {
			$out['pdf_retention_days'] = min( 3650, absint( $in['pdf_retention_days'] ) );
		}
		if ( isset( $in['logo_id'] ) ) {
			$out['logo_id'] = absint( $in['logo_id'] );
		}
		if ( isset( $in['smtp_port'] ) ) {
			$port              = absint( $in['smtp_port'] );
			$out['smtp_port'] = ( $port > 0 && $port < 65536 ) ? $port : 587;
		}
		if ( isset( $in['smtp_secure'] ) ) {
			$out['smtp_secure'] = in_array( $in['smtp_secure'], array( '', 'ssl', 'tls' ), true ) ? $in['smtp_secure'] : 'tls';
		}
		if ( isset( $in['primary_color'] ) ) {
			$color                = sanitize_hex_color( $in['primary_color'] );
			$out['primary_color'] = $color ? $color : '#007a6a';
		}
		foreach ( array( 'button_label', 'intro_text', 'form_title' ) as $text ) {
			if ( isset( $in[ $text ] ) ) {
				$out[ $text ] = sanitize_text_field( $in[ $text ] );
			}
		}
		foreach ( array( 'field_name', 'field_dni', 'field_phone', 'field_invoice' ) as $f ) {
			if ( isset( $in[ $f ] ) ) {
				$out[ $f ] = in_array( $in[ $f ], array( 'off', 'optional', 'required' ), true ) ? $in[ $f ] : 'off';
			}
		}
		if ( isset( $in['button_text_color'] ) ) {
			$c                        = sanitize_hex_color( $in['button_text_color'] );
			$out['button_text_color'] = $c ? $c : '#ffffff';
		}
		if ( isset( $in['tg_chat'] ) ) {
			$out['tg_chat'] = preg_replace( '/[^0-9@A-Za-z_-]/', '', (string) $in['tg_chat'] );
		}
		if ( isset( $in['mail_provider'] ) ) {
			$out['mail_provider'] = in_array( $in['mail_provider'], array( '', 'google', 'microsoft', 'ionos', 'hostinger', 'other' ), true ) ? $in['mail_provider'] : 'other';
		}
		if ( isset( $in['proxy_header'] ) ) {
			$out['proxy_header'] = in_array( $in['proxy_header'], array( '', 'cf', 'xff' ), true ) ? $in['proxy_header'] : '';
		}
		$valid = array_diff( array_keys( wp_roles()->get_names() ), array( 'administrator' ) );
		$perms = array_keys( Infocoche_Informes_Caps::perms() );
		if ( ! empty( $in['_roles'] ) ) {
			// Ajustes > Equipo: the whole matrix (unticked boxes are absent).
			$m = array();
			foreach ( ( isset( $in['role_perms'] ) && is_array( $in['role_perms'] ) ) ? $in['role_perms'] : array() as $role => $list ) {
				$role = sanitize_key( $role );
				$list = array_values( array_intersect( array_map( 'sanitize_key', (array) $list ), $perms ) );
				if ( in_array( $role, $valid, true ) && $list ) {
					$m[ $role ] = $list;
				}
			}
			$out['role_perms'] = $m;
			$out['team_roles'] = array_keys( $m );
		} elseif ( isset( $in['team_roles'] ) ) {
			// Wizard: roles ticked get the usual permissions, others lose them.
			$old   = is_array( $out['role_perms'] ) ? $out['role_perms'] : array();
			$roles = array_intersect( array_map( 'sanitize_key', (array) $in['team_roles'] ), $valid );
			$m     = array();
			foreach ( $roles as $role ) {
				$m[ $role ] = ! empty( $old[ $role ] ) ? $old[ $role ] : Infocoche_Informes_Caps::default_perms();
			}
			$out['role_perms'] = $m;
			$out['team_roles'] = array_values( $roles );
		}
		// An unticked checkbox is simply absent: each form lists the boxes it
		// shows in _boxes, and only those are read.
		$boxes = array( 'notify_admin', 'notify_pending', 'weekly_summary', 'smtp_on', 'ask_name', 'uses_team', 'uses_web', 'wizard_done', 'share_errors', 'tg_sales', 'tg_requests', 'tg_errors' );
		$sent  = isset( $in['_boxes'] ) ? array_map( 'trim', explode( ',', (string) $in['_boxes'] ) ) : array();
		if ( ! empty( $in['_form'] ) ) {
			$sent = array( 'notify_admin', 'smtp_on', 'ask_name' ); // v2 settings form.
		}
		foreach ( array_intersect( $boxes, $sent ) as $box ) {
			$out[ $box ] = empty( $in[ $box ] ) ? 0 : 1;
		}
		return $out;
	}
}
