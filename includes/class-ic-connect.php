<?php
/**
 * The link with the Info Coche account:
 *
 *  - Connection status (account, credits, environment, DGT service), cached a
 *    few minutes and shown on every screen.
 *  - "Conectar con mi cuenta de Info Coche": a popup to infocoche.net/connect/
 *    where the client presses "Permitir"; the web sends the popup back here
 *    with a single-use code that our server exchanges for an API key bound to
 *    this site. The key never travels through the browser.
 *  - Single-use links into the web account (Recargar, Ver analíticas).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Infocoche_Informes_Connect {

	const STATUS = 'infocoche_informes_status';
	const INFO   = 'infocoche_informes_connection';
	const STATE  = 'infocoche_informes_connect_';
	const DESTS  = array( 'packs', 'stats', 'alerts' );

	/** @var Infocoche_Informes_Plugin */
	private $p;

	public function __construct( $plugin ) {
		$this->p = $plugin;
	}

	public function register() {
		add_action( 'admin_post_infocoche_informes_connect_start', array( $this, 'start' ) );
		add_action( 'admin_post_infocoche_informes_connect_cb', array( $this, 'callback' ) );
		add_action( 'admin_post_infocoche_informes_go', array( $this, 'go' ) );
	}

	public static function default_env() {
		return ( defined( 'INFOCOCHE_INFORMES_DEFAULT_ENV' ) && 'pre' === INFOCOCHE_INFORMES_DEFAULT_ENV ) ? 'pre' : 'prod';
	}

	/* ------------------------------------------------------------------ */
	/* Status                                                              */
	/* ------------------------------------------------------------------ */

	/**
	 * @return array state (none|ok|error), message, email, credits, env, dgt (up|down|unknown), checked
	 */
	public function status( $fresh = false ) {
		$api = $this->p->api;
		$env = $this->p->settings->get( 'environment' );
		if ( ! $api->has_key() ) {
			return array( 'state' => 'none', 'env' => $env, 'message' => __( 'Not connected', 'infocoche-informes' ) );
		}
		$cached = get_transient( self::STATUS );
		if ( ! $fresh && is_array( $cached ) ) {
			// The balance moves with every report; the cache of the balance is fresher.
			$bal = get_transient( Infocoche_Informes_Api_Client::BALANCE_CACHE );
			if ( false !== $bal && 'ok' === $cached['state'] ) {
				$cached['credits'] = (int) $bal;
			}
			return $cached;
		}
		$who = $api->whoami();
		if ( 200 === (int) $who['code'] ) {
			$sys = $api->system_status();
			$dgt = 'unknown';
			if ( 200 === (int) $sys['code'] && isset( $sys['body']['status'] ) ) {
				$dgt = 'UP' === strtoupper( (string) $sys['body']['status'] ) ? 'up' : 'down';
			}
			$out = array(
				'state'   => 'ok',
				'env'     => $env,
				'email'   => isset( $who['body']['email'] ) ? (string) $who['body']['email'] : '',
				'credits' => isset( $who['body']['crLeft'] ) ? (int) $who['body']['crLeft'] : null,
				'dgt'     => $dgt,
				'message' => '',
				'plugin'  => isset( $who['body']['plugin'] ) && is_array( $who['body']['plugin'] ) ? $who['body']['plugin'] : null,
			);
			$this->mail_update_notice( $out['plugin'] );
		} else {
			$out = array(
				'state'   => 'error',
				'env'     => $env,
				'code'    => (int) $who['code'],
				'message' => Infocoche_Informes_Api_Client::explain( $who ),
			);
		}
		$out['checked'] = time();
		set_transient( self::STATUS, $out, 'ok' === $out['state'] ? 5 * MINUTE_IN_SECONDS : MINUTE_IN_SECONDS );
		return $out;
	}

	public static function forget() {
		delete_transient( self::STATUS );
		delete_transient( Infocoche_Informes_Api_Client::BALANCE_CACHE );
	}

	public static function info() {
		$i = get_option( self::INFO, array() );
		return is_array( $i ) ? $i : array();
	}

	/* ------------------------------------------------------------------ */
	/* Connect with the account (popup)                                    */
	/* ------------------------------------------------------------------ */

	public static function start_url( $env = '' ) {
		$args = array( 'action' => 'infocoche_informes_connect_start' );
		if ( $env ) {
			$args['env'] = $env;
		}
		return wp_nonce_url( add_query_arg( $args, admin_url( 'admin-post.php' ) ), 'infocoche_informes_connect_start' );
	}

	public function start() {
		if ( ! current_user_can( Infocoche_Informes_Caps::MANAGE ) ) {
			wp_die( esc_html__( 'Not allowed.', 'infocoche-informes' ) );
		}
		check_admin_referer( 'infocoche_informes_connect_start' );
		$env   = isset( $_GET['env'] ) && 'pre' === $_GET['env'] ? 'pre' : ( isset( $_GET['env'] ) ? 'prod' : self::default_env() );
		$state = wp_generate_password( 40, false );
		set_transient( self::STATE . get_current_user_id(), array( 'state' => $state, 'env' => $env ), 15 * MINUTE_IN_SECONDS );
		$url = add_query_arg(
			array(
				'site'   => rawurlencode( home_url() ),
				'state'  => $state,
				'return' => rawurlencode( admin_url( 'admin-post.php?action=infocoche_informes_connect_cb' ) ),
				'name'   => rawurlencode( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ),
			),
			trailingslashit( Infocoche_Informes_Api_Client::web_url( $env ) ) . 'connect/'
		);
		wp_redirect( $url ); // phpcs:ignore WordPress.Security.SafeRedirect -- our own web.
		exit;
	}

	public function callback() {
		if ( ! current_user_can( Infocoche_Informes_Caps::MANAGE ) ) {
			$this->finish( false, __( 'Your WordPress user can\'t change the connection.', 'infocoche-informes' ) );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the state is the CSRF token.
		$state = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '';
		$code  = isset( $_GET['ic_connect'] ) ? sanitize_text_field( wp_unslash( $_GET['ic_connect'] ) ) : '';
		$error = isset( $_GET['ic_connect_error'] ) ? sanitize_key( wp_unslash( $_GET['ic_connect_error'] ) ) : '';
		// phpcs:enable
		$saved = get_transient( self::STATE . get_current_user_id() );
		if ( ! is_array( $saved ) || ! hash_equals( $saved['state'], $state ) ) {
			$this->finish( false, __( 'The connection expired. Press «Connect» again.', 'infocoche-informes' ) );
		}
		delete_transient( self::STATE . get_current_user_id() );
		if ( 'denied' === $error || ! $code ) {
			$this->finish( false, __( 'You cancelled the connection.', 'infocoche-informes' ), 'denied' );
		}
		$res = $this->p->api->exchange_connect_code( $code, $saved['env'] );
		if ( 200 !== (int) $res['code'] || empty( $res['body']['apiKey'] ) ) {
			$this->finish( false, self::explain_connect( $res ) );
		}
		$b = $res['body'];
		$this->p->settings->save(
			array(
				'api_key'     => $b['apiKey'],
				'environment' => 'pre' === $saved['env'] ? 'pre' : 'prod',
			)
		);
		update_option(
			self::INFO,
			array(
				'method'       => 'connect',
				'email'        => isset( $b['email'] ) ? (string) $b['email'] : '',
				'prefix'       => isset( $b['prefix'] ) ? (string) $b['prefix'] : '',
				'connected_at' => time(),
				'by'           => get_current_user_id(),
			),
			false
		);
		self::forget();
		$this->p->logger->info( 'Connected with the Info Coche account', array( 'env' => $saved['env'], 'email' => isset( $b['email'] ) ? $b['email'] : '' ) );
		$this->finish( true, '' );
	}

	private static function explain_connect( $res ) {
		$code   = (int) $res['code'];
		$reason = isset( $res['body']['reason'] ) ? (string) $res['body']['reason'] : '';
		if ( 409 === $code ) {
			return __( 'This site is already connected to another Info Coche account. Disconnect it from that account or write to info@infocoche.net.', 'infocoche-informes' );
		}
		if ( 403 === $code ) {
			return __( 'Your Info Coche account doesn\'t have website access enabled yet. Ask for it at infocoche.net/plugin/.', 'infocoche-informes' );
		}
		if ( 'Code expired' === $reason || 'Code already used' === $reason ) {
			return __( 'Too much time has passed. Press «Connect» again.', 'infocoche-informes' );
		}
		if ( 'Site does not match' === $reason ) {
			return __( 'Your site\'s address doesn\'t match the one that asked for the connection. Check the site address in Settings > General.', 'infocoche-informes' );
		}
		return Infocoche_Informes_Api_Client::explain( $res );
	}

	/** Answer inside the popup: tell the admin page and close; or redirect. */
	private function finish( $ok, $message, $kind = '' ) {
		$back = admin_url( 'admin.php?page=infocoche-informes-' . ( $this->p->settings->get( 'wizard_done' ) ? 'settings' : 'wizard' ) );
		if ( ! $ok && $message ) {
			set_transient( 'infocoche_informes_flash_' . get_current_user_id(), array( 'msg' => esc_html( $message ), 'type' => 'error' ), 60 );
		}
		wp_register_style( 'infocoche-informes-connect-done', INFOCOCHE_INFORMES_URL . 'assets/css/connect-done.css', array(), INFOCOCHE_INFORMES_VERSION );
		wp_register_script( 'infocoche-informes-connect-done', INFOCOCHE_INFORMES_URL . 'assets/js/connect-done.js', array(), INFOCOCHE_INFORMES_VERSION, false );
		wp_localize_script(
			'infocoche-informes-connect-done',
			'InfococheInformesConnect',
			array(
				'result' => array(
					'icConnect' => $ok ? 'ok' : ( $kind ? $kind : 'error' ),
					'message'   => $message,
				),
				'origin' => self::origin(),
				'back'   => $back,
			)
		);
		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		echo '<!doctype html><html lang="es"><head><meta charset="utf-8"><title>Info Coche</title>';
		wp_print_styles( array( 'infocoche-informes-connect-done' ) );
		echo '</head><body><p>' . ( $ok ? esc_html__( 'Connected. You can close this window.', 'infocoche-informes' ) : esc_html( $message ) ) . '</p>';
		wp_print_scripts( array( 'infocoche-informes-connect-done' ) );
		echo '</body></html>';
		exit;
	}

	private static function origin() {
		$u = wp_parse_url( admin_url() );
		return $u['scheme'] . '://' . $u['host'] . ( isset( $u['port'] ) ? ':' . $u['port'] : '' );
	}

	/** Pasted key: the environment comes from the key itself. */
	public function save_pasted_key( $key ) {
		$key = trim( (string) $key );
		$env = Infocoche_Informes_Api_Client::env_from_key( $key );
		if ( ! $env ) {
			return new WP_Error( 'format', __( 'That doesn\'t look like an Info Coche API key: it starts with ic_live_ or ic_test_.', 'infocoche-informes' ) );
		}
		$prev = $this->p->settings->all();
		$this->p->settings->save( array( 'api_key' => $key, 'environment' => $env ) );
		self::forget();
		$st = $this->status( true );
		if ( 'ok' !== $st['state'] ) {
			$this->p->settings->save(
				'' !== $prev['api_key']
					? array( 'api_key' => $prev['api_key'], 'environment' => $prev['environment'] )
					: array( 'api_key_clear' => 1, 'environment' => $prev['environment'] )
			);
			self::forget();
			return new WP_Error( 'api', $st['message'] );
		}
		update_option(
			self::INFO,
			array(
				'method'       => 'key',
				'email'        => $st['email'],
				'prefix'       => substr( $key, 0, 12 ),
				'connected_at' => time(),
				'by'           => get_current_user_id(),
			),
			false
		);
		return $st;
	}

	public function disconnect() {
		$info   = self::info();
		$key    = (string) $this->p->settings->get( 'api_key' );
		$prefix = ! empty( $info['prefix'] ) ? $info['prefix'] : substr( $key, 0, 12 );
		if ( $key && $prefix ) {
			$this->p->api->revoke_key( $prefix ); // Best effort: a dead key is worthless anyway.
		}
		$this->p->settings->save( array( 'api_key_clear' => 1 ) );
		delete_option( self::INFO );
		self::forget();
	}

	/* ------------------------------------------------------------------ */
	/* Single-use links into the web account                               */
	/* ------------------------------------------------------------------ */

	public static function go_url( $dest ) {
		return wp_nonce_url( add_query_arg( array( 'action' => 'infocoche_informes_go', 'dest' => $dest ), admin_url( 'admin-post.php' ) ), 'infocoche_informes_go' );
	}

	public function go() {
		if ( ! current_user_can( Infocoche_Informes_Caps::RECHARGE ) ) {
			wp_die( esc_html__( 'You don\'t have permission to open the Info Coche account.', 'infocoche-informes' ) );
		}
		check_admin_referer( 'infocoche_informes_go' );
		$dest = isset( $_GET['dest'] ) ? sanitize_key( wp_unslash( $_GET['dest'] ) ) : 'packs';
		$dest = in_array( $dest, self::DESTS, true ) ? $dest : 'packs';
		$res  = $this->p->api->login_link( $dest );
		$url  = isset( $res['body']['url'] ) ? (string) $res['body']['url'] : '';
		$web  = wp_parse_url( Infocoche_Informes_Api_Client::web_url( $this->p->settings->get( 'environment' ) ), PHP_URL_HOST );
		if ( 200 === (int) $res['code'] && $url && wp_parse_url( $url, PHP_URL_HOST ) === $web ) {
			wp_redirect( $url ); // phpcs:ignore WordPress.Security.SafeRedirect -- checked host.
			exit;
		}
		// Old servers without links, or any failure: the normal login still works.
		$paths = array( 'packs' => 'packs/', 'stats' => 'creports/analytics/', 'alerts' => 'avisos/' );
		wp_redirect( trailingslashit( Infocoche_Informes_Api_Client::web_url( $this->p->settings->get( 'environment' ) ) ) . $paths[ $dest ] ); // phpcs:ignore
		exit;
	}

	/** ES when WordPress is in Spanish (or a language of Spain), EN otherwise. */
	public static function web_lang() {
		return preg_match( '/^(es|ca|gl|eu)(_|$)/', determine_locale() ) ? 'ES' : 'EN';
	}

	/** The account request form on infocoche.net, with this site filled in. */
	public static function request_account_url() {
		return add_query_arg(
			array( 'from' => 'plugin', 'lang' => self::web_lang(), 'site' => rawurlencode( home_url() ) ),
			trailingslashit( INFOCOCHE_INFORMES_WEB_PROD ) . 'plugin/request/'
		);
	}

	/** The plugin's page on infocoche.net, in the site's language. */
	public static function plugin_page_url() {
		return trailingslashit( INFOCOCHE_INFORMES_WEB_PROD ) . ( 'ES' === self::web_lang() ? 'plugin/' : 'en/plugin/' );
	}

	/** WordPress automatic updates for this plugin: on or off. */
	public static function auto_update_on() {
		return in_array( INFOCOCHE_INFORMES_BASENAME, (array) get_site_option( 'auto_update_plugins', array() ), true );
	}

	public static function set_auto_update( $on ) {
		$list = array_values( array_diff( (array) get_site_option( 'auto_update_plugins', array() ), array( INFOCOCHE_INFORMES_BASENAME ) ) );
		if ( $on ) {
			$list[] = INFOCOCHE_INFORMES_BASENAME;
		}
		update_site_option( 'auto_update_plugins', $list );
	}

	/**
	 * Info Coche asks for a newer version (whoami `plugin.updateRequired`):
	 * email the site admin once per required version.
	 */
	private function mail_update_notice( $plugin ) {
		if ( empty( $plugin['updateRequired'] ) ) {
			return;
		}
		$key = (string) ( isset( $plugin['minimum'] ) ? $plugin['minimum'] : '' ) . '|' . ( empty( $plugin['blocked'] ) ? '' : 'b' );
		if ( get_option( 'infocoche_informes_update_mailed' ) === $key ) {
			return;
		}
		update_option( 'infocoche_informes_update_mailed', $key, false );
		$subject = empty( $plugin['blocked'] )
			? __( 'Update the Info Coche plugin on your site', 'infocoche-informes' )
			: __( 'Your site can\'t request reports until you update the Info Coche plugin', 'infocoche-informes' );
		$lines   = array(
			/* translators: 1: site URL, 2: installed version */
			sprintf( __( 'Your site %1$s has version %2$s of the Info Coche plugin.', 'infocoche-informes' ), home_url(), INFOCOCHE_INFORMES_VERSION ),
			! empty( $plugin['message'] ) ? (string) $plugin['message'] : ( empty( $plugin['blocked'] )
				? __( 'Update it soon so everything keeps working.', 'infocoche-informes' )
				: __( 'This version can no longer request reports. Update it to continue.', 'infocoche-informes' ) ),
			/* translators: %s URL */
			sprintf( __( 'Update it in WordPress, Plugins: %s', 'infocoche-informes' ), admin_url( 'plugins.php' ) ),
			__( 'Tip: turn on automatic updates for the plugin and you won\'t have to do it by hand.', 'infocoche-informes' ),
		);
		wp_mail( get_option( 'admin_email' ), $subject, implode( "\n\n", $lines ) );
	}
}
