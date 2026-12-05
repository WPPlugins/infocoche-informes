<?php
/**
 * Charging the end customer with Stripe Checkout, on the SITE OWNER's Stripe
 * account (their money, their invoices). No SDK: three REST calls.
 *
 *  1. create_session(): the visitor is sent to a Stripe-hosted payment page.
 *  2. Stripe sends them back to the same page (?ic_return=<token>) and/or calls
 *     the webhook. Whoever arrives first verifies the session against Stripe and
 *     claims the request; the report is generated exactly once.
 *  3. If neither happened (tab closed, no webhook), "Comprobar pago" in the
 *     admin does the same check by hand.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Infocoche_Informes_Stripe {

	const API_VERSION  = '2024-06-20';
	const TOLERANCE    = 300; // seconds allowed between Stripe's signature and now.
	const REST_NS      = 'infocoche/v1';
	const REST_ROUTE   = '/stripe-webhook';
	const LAST_WEBHOOK = 'infocoche_informes_last_webhook';

	private $settings;
	private $logger;

	public function __construct( $settings, $logger ) {
		$this->settings = $settings;
		$this->logger   = $logger;
	}

	private function base() {
		return defined( 'INFOCOCHE_STRIPE_API' ) ? INFOCOCHE_STRIPE_API : 'https://api.stripe.com';
	}

	public static function webhook_url() {
		return rest_url( self::REST_NS . self::REST_ROUTE );
	}

	public function is_test_key() {
		$key = $this->settings->stripe_secret();
		return 0 === strpos( $key, 'sk_test_' ) || 0 === strpos( $key, 'rk_test_' );
	}

	/* ------------------------------------------------------------------ */
	/* One-click connection                                                */
	/* ------------------------------------------------------------------ */

	const CONN_OPTION = 'infocoche_informes_stripe';

	public static function key_format_ok( $key ) {
		return (bool) preg_match( '/^(sk|rk)_(test|live)_[A-Za-z0-9]{10,}$/', (string) $key );
	}

	/** What the last "Conectar con Stripe" found: account, mode, webhook. */
	public static function connection() {
		$c = get_option( self::CONN_OPTION, array() );
		return is_array( $c ) ? $c : array();
	}

	/** Stripe only calls public https URLs: not localhost, .local or bare IPs. */
	public static function public_https( $url ) {
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );
		if ( 'https' !== wp_parse_url( $url, PHP_URL_SCHEME ) || '' === $host || 'localhost' === $host ) {
			return false;
		}
		if ( filter_var( $host, FILTER_VALIDATE_IP ) || preg_match( '/\.(local|test|localhost|invalid)$/', $host ) ) {
			return false;
		}
		return true;
	}

	/**
	 * Everything the owner would otherwise do by hand in Stripe: check the key,
	 * read the account name and create our webhook (replacing any older one for
	 * this same URL, since Stripe shows a webhook's secret only once).
	 *
	 * @return array|WP_Error Connection info; 'webhook_secret' is set when created.
	 */
	public function connect() {
		$acc = $this->call( 'GET', '/v1/account' );
		if ( 401 === $acc['code'] ) {
			return new WP_Error( 'key', __( 'Stripe doesn\'t recognise that key. Copy it again from Developers → API keys.', 'infocoche-informes' ) );
		}
		if ( 0 === $acc['code'] ) {
			/* translators: %s error */
			return new WP_Error( 'net', sprintf( __( 'Your server can\'t connect to Stripe: %s', 'infocoche-informes' ), $acc['error'] ) );
		}
		$info = array(
			'account_id'    => '',
			'account_name'  => '',
			'livemode'      => ! $this->is_test_key(),
			'connected_at'  => time(),
			'webhook_id'    => '',
			'webhook_error' => '',
		);
		// A restricted key may not read the account (403): carry on without the name.
		if ( 200 === $acc['code'] ) {
			$b                    = $acc['body'];
			$info['account_id']   = isset( $b['id'] ) ? $b['id'] : '';
			$names                = array(
				isset( $b['settings']['dashboard']['display_name'] ) ? $b['settings']['dashboard']['display_name'] : '',
				isset( $b['business_profile']['name'] ) ? $b['business_profile']['name'] : '',
				isset( $b['email'] ) ? $b['email'] : '',
			);
			$info['account_name'] = (string) current( array_filter( $names ) );
		}

		// The one thing a key must be able to do: create the payment page.
		$cs = $this->call( 'GET', '/v1/checkout/sessions?limit=1' );
		if ( 403 === $cs['code'] ) {
			return new WP_Error( 'perm', __( 'This key can\'t create payments. In your restricted key, give «Write» to «Checkout Sessions» and connect again.', 'infocoche-informes' ) );
		}
		$rf               = $this->call( 'GET', '/v1/refunds?limit=1' );
		$info['refunds']  = 403 !== $rf['code'];

		$url = self::webhook_url();
		if ( ! self::public_https( $url ) ) {
			$info['webhook_error'] = __( 'Your site isn\'t reachable from the internet over https (for example, it\'s on your computer), so Stripe can\'t notify it of payments. You can still charge: the report is sent when the customer returns to your site after paying.', 'infocoche-informes' );
			return $info;
		}
		$list = $this->call( 'GET', '/v1/webhook_endpoints?limit=100' );
		if ( 200 === $list['code'] && ! empty( $list['body']['data'] ) ) {
			foreach ( $list['body']['data'] as $ep ) {
				if ( isset( $ep['url'], $ep['id'] ) && $ep['url'] === $url ) {
					$this->call( 'DELETE', '/v1/webhook_endpoints/' . rawurlencode( $ep['id'] ) );
				}
			}
		}
		$res = $this->call(
			'POST',
			'/v1/webhook_endpoints',
			array(
				'url'            => $url,
				'enabled_events' => array( 'checkout.session.completed', 'checkout.session.async_payment_succeeded' ),
				/* translators: %s site name */
				'description'    => sprintf( __( '%s · DGT reports', 'infocoche-informes' ), get_bloginfo( 'name' ) ),
				'metadata'       => array( 'source' => 'infocoche-informes' ),
			)
		);
		if ( 200 === $res['code'] && ! empty( $res['body']['secret'] ) ) {
			$info['webhook_id']     = $res['body']['id'];
			$info['webhook_secret'] = $res['body']['secret'];
		} elseif ( 403 === $res['code'] ) {
			$info['webhook_error'] = __( 'This key can\'t create the payment notice. Use the secret key (sk_…) or give your restricted key write access to «Webhook Endpoints» and connect again.', 'infocoche-informes' );
		} else {
			$info['webhook_error'] = $res['error'] ? $res['error'] : __( 'The payment notice could not be created.', 'infocoche-informes' );
		}
		return $info;
	}

	/** Remove our webhook from Stripe and forget the connection. */
	public function disconnect() {
		$c = self::connection();
		if ( ! empty( $c['webhook_id'] ) && $this->settings->stripe_secret() ) {
			$this->call( 'DELETE', '/v1/webhook_endpoints/' . rawurlencode( $c['webhook_id'] ) );
		}
		delete_option( self::CONN_OPTION );
		delete_option( self::LAST_WEBHOOK );
	}

	private function call( $method, $path, $body = null ) {
		$args = array(
			'method'  => $method,
			'timeout' => 20,
			'headers' => array(
				'Authorization'  => 'Bearer ' . $this->settings->stripe_secret(),
				'Stripe-Version' => self::API_VERSION,
			),
		);
		if ( null !== $body ) {
			$args['body'] = $body; // WordPress form-encodes nested arrays the way Stripe expects.
		}
		$res = wp_remote_request( $this->base() . $path, $args );
		if ( is_wp_error( $res ) ) {
			$this->logger->error( 'Stripe unreachable', array( 'path' => $path, 'error' => $res->get_error_message() ) );
			return array( 'code' => 0, 'body' => array(), 'error' => $res->get_error_message() );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$data = json_decode( wp_remote_retrieve_body( $res ), true );
		$data = is_array( $data ) ? $data : array();
		if ( $code >= 400 ) {
			$msg = isset( $data['error']['message'] ) ? $data['error']['message'] : 'HTTP ' . $code;
			$this->logger->error( 'Stripe error', array( 'path' => $path, 'code' => $code, 'message' => $msg ) );
			$n = Infocoche_Informes_Notify::get();
			if ( $n ) {
				$n->error(
					'stripe_error',
					(string) $msg,
					array(
						'path'        => preg_replace( '/[a-z]{2,4}_[A-Za-z0-9]+/', '…', strtok( (string) $path, '?' ) ),
						'http'        => (int) $code,
						'stripe_code' => isset( $data['error']['code'] ) ? (string) $data['error']['code'] : ( isset( $data['error']['type'] ) ? (string) $data['error']['type'] : '' ),
					)
				);
			}
			return array( 'code' => $code, 'body' => $data, 'error' => $msg );
		}
		return array( 'code' => $code, 'body' => $data, 'error' => '' );
	}

	/**
	 * Create a Checkout Session for one report. Returns the hosted URL or WP_Error.
	 *
	 * @param object $row      Request row (AWAITING_PAYMENT).
	 * @param string $page_url Page with the form; Stripe returns the visitor there.
	 */
	public function create_session( $row, $page_url ) {
		$return = add_query_arg( array( 'ic_return' => $row->token ), $page_url );
		$cancel = add_query_arg( array( 'ic_cancel' => $row->token ), $page_url );
		$name   = $this->settings->get( 'product_name' );
		$body   = array(
			'mode'                => 'payment',
			'locale'              => 'es',
			'customer_email'      => $row->target_email,
			'client_reference_id' => $row->token,
			// {CHECKOUT_SESSION_ID} is filled in by Stripe; add_query_arg would encode the braces.
			'success_url'         => $return . '&session_id={CHECKOUT_SESSION_ID}',
			'cancel_url'          => $cancel,
			'line_items'          => array(
				array(
					'quantity'   => 1,
					'price_data' => array(
						'currency'     => 'eur',
						'unit_amount'  => (int) $row->amount_cents,
						'product_data' => array(
							'name'        => $name ? $name : 'Informe DGT',
							/* translators: %s plate */
							'description' => sprintf( __( 'Plate %s', 'infocoche-informes' ), $row->plate ),
						),
					),
				),
			),
			'metadata'            => array(
				'ic_request' => (string) $row->id,
				'ic_token'   => $row->token,
				'plate'      => $row->plate,
				'source'     => 'infocoche-informes',
			),
			'payment_intent_data' => array(
				/* translators: %s plate */
				'description' => sprintf( __( 'DGT report %s', 'infocoche-informes' ), $row->plate ),
				'metadata'    => array(
					'ic_token' => $row->token,
					'plate'    => $row->plate,
				),
			),
		);
		$res = $this->call( 'POST', '/v1/checkout/sessions', $body );
		if ( 200 !== $res['code'] || empty( $res['body']['url'] ) ) {
			return new WP_Error( 'stripe', $res['error'] ? $res['error'] : 'Stripe' );
		}
		return array(
			'id'  => $res['body']['id'],
			'url' => $res['body']['url'],
		);
	}

	/**
	 * Ask Stripe whether the session for this row is paid. Checks the session
	 * belongs to the row and the amount matches, so a session from another
	 * purchase can't unlock this one.
	 *
	 * @return true|WP_Error
	 */
	public function verify_paid( $row, $session_id ) {
		if ( ! $session_id || ( $row->payment_ref && $row->payment_ref !== $session_id ) ) {
			return new WP_Error( 'mismatch', 'session' );
		}
		$res = $this->call( 'GET', '/v1/checkout/sessions/' . rawurlencode( $session_id ) );
		if ( 200 !== $res['code'] ) {
			return new WP_Error( 'stripe', $res['error'] );
		}
		$s = $res['body'];
		if ( ( isset( $s['client_reference_id'] ) ? $s['client_reference_id'] : '' ) !== $row->token ) {
			return new WP_Error( 'mismatch', 'reference' );
		}
		if ( (int) ( isset( $s['amount_total'] ) ? $s['amount_total'] : -1 ) !== (int) $row->amount_cents ) {
			return new WP_Error( 'mismatch', 'amount' );
		}
		if ( 'paid' !== ( isset( $s['payment_status'] ) ? $s['payment_status'] : '' ) ) {
			return new WP_Error( 'unpaid', isset( $s['payment_status'] ) ? $s['payment_status'] : '' );
		}
		return true;
	}

	/**
	 * Refund the whole payment of a request (its Checkout Session).
	 *
	 * @return string|WP_Error Refund id.
	 */
	public function refund( $row ) {
		if ( ! $row->payment_ref ) {
			return new WP_Error( 'none', 'no session' );
		}
		$res = $this->call( 'GET', '/v1/checkout/sessions/' . rawurlencode( $row->payment_ref ) );
		if ( 200 !== $res['code'] ) {
			return new WP_Error( 'stripe', $res['error'] );
		}
		$s = $res['body'];
		if ( ( isset( $s['client_reference_id'] ) ? $s['client_reference_id'] : '' ) !== $row->token || empty( $s['payment_intent'] ) ) {
			return new WP_Error( 'mismatch', 'session' );
		}
		$pi  = is_array( $s['payment_intent'] ) ? $s['payment_intent']['id'] : $s['payment_intent'];
		$ref = $this->call( 'POST', '/v1/refunds', array( 'payment_intent' => $pi, 'metadata' => array( 'wp_request' => (int) $row->id ) ) );
		if ( 403 === $ref['code'] ) {
			return new WP_Error( 'perm', __( 'your Stripe key can\'t refund. Give «Write» to «Refunds» in the restricted key, or refund it in Stripe.', 'infocoche-informes' ) );
		}
		if ( 200 !== $ref['code'] ) {
			return new WP_Error( 'stripe', $ref['error'] );
		}
		return isset( $ref['body']['id'] ) ? (string) $ref['body']['id'] : '';
	}

	/* ------------------------------------------------------------------ */
	/* Webhook                                                             */
	/* ------------------------------------------------------------------ */

	public function register_webhook( $plugin ) {
		add_action(
			'rest_api_init',
			function () use ( $plugin ) {
				register_rest_route(
					self::REST_NS,
					self::REST_ROUTE,
					array(
						'methods'             => 'POST',
						'permission_callback' => '__return_true', // Authenticated by the Stripe signature.
						'callback'            => function ( $request ) use ( $plugin ) {
							return $plugin->stripe->handle_webhook( $request, $plugin );
						},
					)
				);
			}
		);
	}

	/**
	 * Verify the Stripe-Signature header (HMAC-SHA256 of "timestamp.payload").
	 */
	public function valid_signature( $payload, $header, $secret, $now = null ) {
		if ( ! $secret || ! $header ) {
			return false;
		}
		$now       = null === $now ? time() : $now;
		$timestamp = 0;
		$sigs      = array();
		foreach ( explode( ',', $header ) as $part ) {
			$kv = explode( '=', trim( $part ), 2 );
			if ( 2 !== count( $kv ) ) {
				continue;
			}
			if ( 't' === $kv[0] ) {
				$timestamp = (int) $kv[1];
			} elseif ( 'v1' === $kv[0] ) {
				$sigs[] = $kv[1];
			}
		}
		if ( ! $timestamp || abs( $now - $timestamp ) > self::TOLERANCE ) {
			return false;
		}
		$expected = hash_hmac( 'sha256', $timestamp . '.' . $payload, $secret );
		foreach ( $sigs as $sig ) {
			if ( hash_equals( $expected, $sig ) ) {
				return true;
			}
		}
		return false;
	}

	public function handle_webhook( $request, $plugin ) {
		$payload = $request->get_body();
		$header  = $request->get_header( 'stripe_signature' );
		if ( ! $this->valid_signature( $payload, $header, $this->settings->stripe_webhook_secret() ) ) {
			$this->logger->warning( 'Stripe webhook with an invalid signature' );
			$n = Infocoche_Informes_Notify::get();
			if ( $n ) {
				$n->error( 'stripe_webhook_signature', 'Stripe webhook with an invalid signature' );
			}
			return new WP_REST_Response( array( 'error' => 'signature' ), 400 );
		}
		update_option( self::LAST_WEBHOOK, time(), false );

		$event = json_decode( $payload, true );
		$type  = isset( $event['type'] ) ? $event['type'] : '';
		if ( ! in_array( $type, array( 'checkout.session.completed', 'checkout.session.async_payment_succeeded' ), true ) ) {
			return new WP_REST_Response( array( 'ignored' => $type ), 200 );
		}
		$session = isset( $event['data']['object'] ) ? $event['data']['object'] : array();
		$token   = isset( $session['client_reference_id'] ) ? $session['client_reference_id'] : '';
		$row     = $plugin->storage->get_by_token( $token );
		if ( ! $row ) {
			// Another integration on the same Stripe account: not ours.
			return new WP_REST_Response( array( 'ignored' => 'unknown' ), 200 );
		}
		// Don't trust the event body for money: ask Stripe again.
		$plugin->fulfillment->fulfill_paid( $row, isset( $session['id'] ) ? $session['id'] : '' );
		return new WP_REST_Response( array( 'ok' => true ), 200 );
	}
}
