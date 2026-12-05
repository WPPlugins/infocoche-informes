<?php
/**
 * Admin: Inicio, Pedir informe (one or many), Peticiones, Estadísticas, Venta,
 * Ajustes and the setup wizard. Each screen's markup lives in includes/admin/;
 * this class holds the menu, the shared chrome (Info Coche band with the
 * connection status) and every action handler.
 *
 * Capabilities: Infocoche_Informes_Caps::REQUEST for the day to day (the roles chosen in
 * Ajustes > Equipo), Infocoche_Informes_Caps::MANAGE for money, settings and connection.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Infocoche_Informes_Admin {

	const SLUG  = 'infocoche-informes';
	const NONCE = 'infocoche_informes_admin';

	/** @var Infocoche_Informes_Plugin */
	public $p;

	public function __construct( $plugin ) {
		$this->p = $plugin;
	}

	public function register() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_head', array( $this, 'hide_wizard_entry' ) );
		add_action( 'admin_init', array( $this, 'maybe_open_wizard' ) );
		add_action( 'admin_init', array( $this, 'redirect_legacy' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_filter( 'admin_body_class', array( $this, 'body_class' ) );
		add_action( 'current_screen', array( $this, 'quiet_screen' ) );
		add_action( 'admin_notices', array( $this, 'update_notice' ) );
		$posts = array( 'save', 'key', 'disconnect', 'admin_dl', 'resend', 'check_payment', 'create_page', 'test_email', 'save_alerts', 'stripe_connect', 'stripe_disconnect', 'diag', 'clearlog', 'b64', 'export', 'form_preview', 'wizard', 'send_diag', 'tg_test', 'note', 'set_status', 'refund', 'autoupdate' );
		foreach ( $posts as $a ) {
			add_action( 'admin_post_infocoche_informes_' . $a, array( $this, 'post_' . $a ) );
		}
		foreach ( array( 'create', 'run', 'rows', 'health' ) as $a ) {
			add_action( 'wp_ajax_infocoche_informes_' . $a, array( $this, 'ajax_' . $a ) );
		}
		add_filter( 'plugin_action_links_' . INFOCOCHE_INFORMES_BASENAME, array( $this, 'action_links' ) );
	}

	/* ------------------------------------------------------------------ */
	/* Plumbing                                                            */
	/* ------------------------------------------------------------------ */

	public function url( $page = '', $args = array() ) {
		return add_query_arg( $args, admin_url( 'admin.php?page=' . self::SLUG . ( $page ? '-' . $page : '' ) ) );
	}

	public function action_url( $action, $id = 0, $args = array() ) {
		$args = array_merge( array( 'action' => 'infocoche_informes_' . $action ), $args );
		if ( $id ) {
			$args['id'] = (int) $id;
		}
		return wp_nonce_url( add_query_arg( $args, admin_url( 'admin-post.php' ) ), 'infocoche_informes_' . $action . '_' . (int) $id );
	}

	private function guard( $action, $id = 0, $cap = Infocoche_Informes_Caps::MANAGE ) {
		if ( ! current_user_can( $cap ) ) {
			wp_die( esc_html__( 'Not allowed.', 'infocoche-informes' ) );
		}
		check_admin_referer( 'infocoche_informes_' . $action . '_' . (int) $id );
	}

	public function back( $page, $msg, $type = 'success', $args = array() ) {
		set_transient( 'infocoche_informes_flash_' . get_current_user_id(), array( 'msg' => $msg, 'type' => $type ), 60 );
		wp_safe_redirect( $this->url( $page, $args ) );
		exit;
	}

	private function ajax_guard( $cap = Infocoche_Informes_Caps::REQUEST ) {
		check_ajax_referer( self::NONCE );
		if ( ! current_user_can( $cap ) ) {
			wp_send_json_error( array( 'message' => __( 'Not allowed.', 'infocoche-informes' ) ), 403 );
		}
	}

	public function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( $this->url() ) . '">' . esc_html__( 'Open', 'infocoche-informes' ) . '</a>' );
		return $links;
	}

	public function menu() {
		$attention = current_user_can( Infocoche_Informes_Caps::REQUESTS ) ? $this->p->storage->count_attention() : 0;
		$bubble    = $attention ? ' <span class="awaiting-mod">' . (int) $attention . '</span>' : '';
		$any       = Infocoche_Informes_Caps::ANY;
		$m         = Infocoche_Informes_Caps::SETTINGS;
		add_menu_page( __( 'Info Coche', 'infocoche-informes' ), __( 'Info Coche', 'infocoche-informes' ) . $bubble, $any, self::SLUG, array( $this, 'page_home' ), INFOCOCHE_INFORMES_URL . 'assets/img/infocoche-menu.png', 58 );
		$pages = array(
			''         => array( __( 'Home', 'infocoche-informes' ), $any, 'page_home' ),
			'request'  => array( __( 'Request report', 'infocoche-informes' ), Infocoche_Informes_Caps::REQUEST, 'page_request' ),
			'requests' => array( __( 'Requests', 'infocoche-informes' ), Infocoche_Informes_Caps::REQUESTS, 'page_requests' ),
			'stats'    => array( __( 'Statistics', 'infocoche-informes' ), Infocoche_Informes_Caps::STATS, 'page_stats' ),
			'sales'    => array( __( 'Sell on your site', 'infocoche-informes' ), Infocoche_Informes_Caps::SALES, 'page_sales' ),
			'settings' => array( __( 'Settings', 'infocoche-informes' ), $m, 'page_settings' ),
			'wizard'   => array( __( 'Set up', 'infocoche-informes' ), $m, 'page_wizard' ),
			// v2 pages, kept so old links and emails still land somewhere.
			'credits'  => array( __( 'Credits', 'infocoche-informes' ), $m, 'page_legacy' ),
			'support'  => array( __( 'Support', 'infocoche-informes' ), $m, 'page_legacy' ),
		);
		foreach ( $pages as $key => $pg ) {
			$label = $pg[0] . ( 'requests' === $key ? $bubble : '' );
			add_submenu_page( self::SLUG, $pg[0], $label, $pg[1], self::SLUG . ( $key ? '-' . $key : '' ), array( $this, $pg[2] ) );
		}
	}

	/** The wizard and the v2 pages are reachable but not listed in the menu. */
	public function hide_wizard_entry() {
		foreach ( array( 'wizard', 'credits', 'support' ) as $k ) {
			remove_submenu_page( self::SLUG, self::SLUG . '-' . $k );
		}
	}

	public function maybe_open_wizard() {
		if ( ! get_transient( 'infocoche_informes_open_wizard' ) ) {
			return;
		}
		delete_transient( 'infocoche_informes_open_wizard' );
		if ( wp_doing_ajax() || is_network_admin() || isset( $_GET['activate-multi'] ) || ! current_user_can( Infocoche_Informes_Caps::MANAGE ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		wp_safe_redirect( $this->url( 'wizard' ) );
		exit;
	}

	private function is_ours( $hook ) {
		return false !== strpos( (string) $hook, self::SLUG );
	}

	/** WordPress' own "update available" nag stays out of our screens (it is still on the Dashboard). */
	public function quiet_screen( $screen ) {
		if ( $screen && $this->is_ours( $screen->id ) ) {
			remove_action( 'admin_notices', 'update_nag', 3 );
			remove_action( 'network_admin_notices', 'update_nag', 3 );
			remove_action( 'admin_notices', 'maintenance_nag', 10 );
		}
	}

	public function body_class( $classes ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && $this->is_ours( $screen->id ) ) {
			$classes .= ' ic-admin' . ( false !== strpos( $screen->id, 'wizard' ) ? ' ic-admin-wizard' : '' );
		}
		return $classes;
	}

	public function assets( $hook ) {
		wp_add_inline_style( 'admin-menu', '#adminmenu .toplevel_page_' . self::SLUG . ' .wp-menu-image img{width:20px;height:20px;padding:7px 0 0;opacity:1;border-radius:5px}' );
		if ( ! $this->is_ours( $hook ) ) {
			return;
		}
		wp_enqueue_style( 'infocoche-informes-admin', INFOCOCHE_INFORMES_URL . 'assets/css/admin.css', array(), INFOCOCHE_INFORMES_VERSION );
		wp_enqueue_script( 'infocoche-informes-admin', INFOCOCHE_INFORMES_URL . 'assets/js/admin.js', array(), INFOCOCHE_INFORMES_VERSION, true );
		if ( false !== strpos( (string) $hook, 'settings' ) || false !== strpos( (string) $hook, 'wizard' ) ) {
			wp_enqueue_media(); // Logo picker.
		}
		wp_localize_script(
			'infocoche-informes-admin',
			'InfococheInformesAdmin',
			array(
				'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( self::NONCE ),
				'requests' => $this->url( 'requests' ),
				'origin'   => home_url(),
				'i18n'     => array(
					'error'      => __( 'Something went wrong. Please try again.', 'infocoche-informes' ),
					'copied'     => __( 'Copied', 'infocoche-informes' ),
					'popup'      => __( 'Your browser blocked the window. Allow pop-ups for this site and press again.', 'infocoche-informes' ),
					'closed'     => __( 'The window closed before finishing. Press «Connect» again.', 'infocoche-informes' ),
					'pickLogo'   => __( 'Choose logo', 'infocoche-informes' ),
					'check'      => self::icon( 'check', 14 ),
					'alert'      => self::icon( 'alert', 14 ),
					/* translators: %d number of reports */
					'confirmRun' => __( 'Generate and send %d reports? Each report uses one credit.', 'infocoche-informes' ),
					/* translators: %s seconds */
					'elapsed'    => __( '%s s', 'infocoche-informes' ),
					/* translators: 1: done, 2: total */
					'reports'    => __( '%1$d of %2$d', 'infocoche-informes' ),
				),
			)
		);
	}

	/* ------------------------------------------------------------------ */
	/* Shared chrome                                                       */
	/* ------------------------------------------------------------------ */

	/** Font Awesome Free icons (assets/icons, CC BY 4.0), inline so they take currentColor. */
	/**
	 * What our own admin HTML may contain when it is echoed: the usual post
	 * markup plus the inline SVG icons and the buttons and small forms of the
	 * action rows. Used with wp_kses() at every echo of HTML built by us.
	 */
	public static function allowed_html() {
		static $allowed = null;
		if ( null !== $allowed ) {
			return $allowed;
		}
		$common  = array(
			'class'      => true,
			'id'         => true,
			'title'      => true,
			'role'       => true,
			'style'      => true,
			'aria-label' => true,
			'aria-hidden' => true,
			'data-*'     => true,
		);
		$allowed = array_merge(
			wp_kses_allowed_html( 'post' ),
			array(
				'svg'    => array(
					'class'       => true,
					'aria-hidden' => true,
					'focusable'   => true,
					'fill'        => true,
					'width'       => true,
					'height'      => true,
					'viewbox'     => true,
					'xmlns'       => true,
					'role'        => true,
				),
				'path'   => array(
					'd'    => true,
					'fill' => true,
				),
				'button' => array_merge( $common, array( 'type' => true, 'name' => true, 'value' => true, 'disabled' => true, 'form' => true ) ),
				'form'   => array_merge( $common, array( 'method' => true, 'action' => true ) ),
				'input'  => array_merge( $common, array( 'type' => true, 'name' => true, 'value' => true, 'checked' => true, 'disabled' => true, 'placeholder' => true, 'required' => true ) ),
				'a'      => array_merge( $common, array( 'href' => true, 'target' => true, 'rel' => true, 'download' => true ) ),
				'span'   => $common,
				'div'    => $common,
			)
		);
		return $allowed;
	}

	public static function icon( $name, $size = 16 ) {
		static $cache = array();
		if ( ! isset( $cache[ $name ] ) ) {
			$file = INFOCOCHE_INFORMES_DIR . 'assets/icons/' . sanitize_file_name( $name ) . '.svg';
			if ( ! file_exists( $file ) ) {
				$file = INFOCOCHE_INFORMES_DIR . 'assets/icons/info.svg';
			}
			$cache[ $name ] = (string) file_get_contents( $file ); // phpcs:ignore
		}
		return str_replace(
			'<svg ',
			'<svg class="ic-i" aria-hidden="true" focusable="false" fill="currentColor" width="' . (int) $size . '" height="' . (int) $size . '" ',
			$cache[ $name ]
		);
	}

	public function status() {
		return $this->p->connect->status();
	}

	/** Info Coche band + title row. Every screen starts here. */
	public function open( $title, $actions = '' ) {
		$st     = $this->status();
		$env    = 'pre' === $st['env'] ? __( 'Test', 'infocoche-informes' ) : __( 'Production', 'infocoche-informes' );
		$manage   = current_user_can( Infocoche_Informes_Caps::SETTINGS );
		$recharge = current_user_can( Infocoche_Informes_Caps::RECHARGE );
		echo '<div class="wrap ic-wrap">';
		echo '<header class="ic-band">';
		echo '<a class="ic-band-brand" href="' . esc_url( $this->url() ) . '"><img src="' . esc_url( INFOCOCHE_INFORMES_URL . 'assets/img/infocoche-logo.png' ) . '" alt="Info Coche" width="124" height="60"><span>' . esc_html__( 'DGT reports', 'infocoche-informes' ) . '</span></a>';
		echo '<div class="ic-band-side">';
		if ( 'ok' === $st['state'] ) {
			$dgt_down = isset( $st['dgt'] ) && 'down' === $st['dgt'];
			printf(
				'<button type="button" class="ic-pill ic-js-health" title="%s"><span class="ic-dot %s"></span>%s</button>',
				esc_attr( $dgt_down ? __( 'The DGT is not responding right now', 'infocoche-informes' ) : __( 'Check the connection', 'infocoche-informes' ) ),
				$dgt_down ? 'is-warn' : 'is-ok',
				esc_html( $dgt_down ? __( 'DGT down', 'infocoche-informes' ) : sprintf( /* translators: %s environment */ __( 'Connected · %s', 'infocoche-informes' ), $env ) )
			);
			if ( null !== $st['credits'] ) {
				/* translators: %s credits */
				echo '<span class="ic-pill ic-pill-dark">' . esc_html( sprintf( _n( '%s credit', '%s credits', (int) $st['credits'], 'infocoche-informes' ), number_format_i18n( (int) $st['credits'] ) ) ) . '</span>';
			}
			if ( $recharge ) {
				echo '<a class="ic-btn ic-btn-white" href="' . esc_url( Infocoche_Informes_Connect::go_url( 'packs' ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Top up', 'infocoche-informes' ) . '</a>';
			}
		} elseif ( 'error' === $st['state'] ) {
			printf( '<button type="button" class="ic-pill ic-js-health" title="%s"><span class="ic-dot is-err"></span>%s</button>', esc_attr( $st['message'] ), esc_html__( 'No connection', 'infocoche-informes' ) );
			if ( $manage ) {
				echo '<a class="ic-btn ic-btn-white" href="' . esc_url( $this->url( 'settings' ) ) . '">' . esc_html__( 'Review', 'infocoche-informes' ) . '</a>';
			}
		} else {
			echo '<span class="ic-pill"><span class="ic-dot"></span>' . esc_html__( 'Not connected', 'infocoche-informes' ) . '</span>';
			if ( $manage ) {
				echo '<a class="ic-btn ic-btn-white" href="' . esc_url( $this->url( $this->p->settings->get( 'wizard_done' ) ? 'settings' : 'wizard' ) ) . '">' . esc_html__( 'Connect', 'infocoche-informes' ) . '</a>';
			}
		}
		echo '</div></header>';
		echo '<div class="ic-titlebar"><h1>' . esc_html( $title ) . '</h1>' . ( $actions ? '<div class="ic-titlebar-actions">' . wp_kses( $actions, self::allowed_html() ) . '</div>' : '' ) . '</div>';
		echo '<hr class="wp-header-end">';
		$this->flash();
		if ( 'pre' === $st['env'] && 'none' !== $st['state'] ) {
			echo '<div class="ic-note ic-note-info">' . wp_kses( self::icon( 'info' ), self::allowed_html() ) . '<span>' . esc_html__( 'Test mode: reports are samples and don\'t use real credits. Use the plates 0000BBB to 0009BBB.', 'infocoche-informes' ) . '</span></div>';
		}
	}

	public function close() {
		echo '<footer class="ic-foot"><img src="' . esc_url( INFOCOCHE_INFORMES_URL . 'assets/img/infocoche-icon.png' ) . '" alt="" width="20" height="20"><span>' . esc_html__( 'Official DGT reports by Info Coche', 'infocoche-informes' ) . '</span>';
		echo '<a href="' . esc_url( Infocoche_Informes_Connect::plugin_page_url() ) . '" target="_blank" rel="noopener">' . esc_html__( 'Help', 'infocoche-informes' ) . '</a>';
		echo '<a href="mailto:info@infocoche.net">info@infocoche.net</a>';
		echo '<span class="ic-foot-v">v' . esc_html( INFOCOCHE_INFORMES_VERSION ) . '</span></footer></div>';
	}

	private function flash() {
		$flash = get_transient( 'infocoche_informes_flash_' . get_current_user_id() );
		if ( ! $flash ) {
			return;
		}
		delete_transient( 'infocoche_informes_flash_' . get_current_user_id() );
		$map = array( 'success' => 'ok', 'error' => 'err', 'warning' => 'warn', 'info' => 'info' );
		$cls = isset( $map[ $flash['type'] ] ) ? $map[ $flash['type'] ] : 'info';
		$ico = array( 'ok' => 'check', 'err' => 'alert', 'warn' => 'alert', 'info' => 'info' );
		echo '<div class="ic-note ic-note-' . esc_attr( $cls ) . '" role="status">' . wp_kses( self::icon( $ico[ $cls ] ), self::allowed_html() ) . '<span>' . wp_kses_post( $flash['msg'] ) . '</span></div>';
	}

	/* ------------------------------------------------------------------ */
	/* Shared bits                                                         */
	/* ------------------------------------------------------------------ */

	public static function status_info( $status ) {
		$map = array(
			'OK'               => array( 'ok', 'check', __( 'Delivered', 'infocoche-informes' ) ),
			'PENDING'          => array( 'wait', 'clock', __( 'To generate', 'infocoche-informes' ) ),
			'QUEUED'           => array( 'info', 'clock', __( 'Queued', 'infocoche-informes' ) ),
			'AWAITING_PAYMENT' => array( 'muted', 'card', __( 'Awaiting payment', 'infocoche-informes' ) ),
			'PROCESSING'       => array( 'info', 'refresh', __( 'Generating', 'infocoche-informes' ) ),
			'PROCESSING_NEW'   => array( 'info', 'refresh', __( 'Generating', 'infocoche-informes' ) ),
			'ERROR'            => array( 'err', 'alert', __( 'Error', 'infocoche-informes' ) ),
			'CANCELLED'        => array( 'muted', 'x', __( 'Cancelled', 'infocoche-informes' ) ),
			'OK_MANUAL'        => array( 'ok', 'check', __( 'Resolved by hand', 'infocoche-informes' ) ),
			'REFUNDED'         => array( 'muted', 'coins', __( 'Refunded', 'infocoche-informes' ) ),
		);
		return isset( $map[ $status ] ) ? $map[ $status ] : array( 'muted', 'info', $status );
	}

	public static function badge( $status ) {
		$b = self::status_info( $status );
		return '<span class="ic-badge ic-badge-' . esc_attr( $b[0] ) . '">' . self::icon( $b[1], 14 ) . esc_html( $b[2] ) . '</span>';
	}

	public static function source_label( $source ) {
		$map = array(
			'form'  => __( 'Web', 'infocoche-informes' ),
			'admin' => __( 'Office', 'infocoche-informes' ),
			'bulk'  => __( 'Batch', 'infocoche-informes' ),
		);
		return isset( $map[ $source ] ) ? $map[ $source ] : __( 'Office', 'infocoche-informes' );
	}

	public function local_time( $utc, $format = 'd/m/Y H:i' ) {
		return $utc ? get_date_from_gmt( $utc, $format ) : '';
	}

	/** "hace 4 minutos" / "18/11 12:41". */
	public function ago( $utc ) {
		if ( ! $utc ) {
			return '';
		}
		$ts = strtotime( $utc . ' UTC' );
		if ( time() - $ts < DAY_IN_SECONDS ) {
			/* translators: %s human time */
			return sprintf( __( '%s ago', 'infocoche-informes' ), human_time_diff( $ts ) );
		}
		return $this->local_time( $utc, 'd/m H:i' );
	}

	public function form_pages( $status = 'publish' ) {
		global $wpdb;
		return $wpdb->get_results( // phpcs:ignore
			$wpdb->prepare(
				"SELECT ID, post_title, post_status FROM {$wpdb->posts} WHERE post_status = %s AND post_type IN ('page','post')
				 AND (post_content LIKE %s OR post_content LIKE %s) ORDER BY ID LIMIT 5",
				$status,
				'%[infocoche_informe%',
				'%wp:infocoche/informe%'
			)
		);
	}

	public function sample_page() {
		$id = (int) get_option( 'infocoche_informes_sample_page', 0 );
		$p  = $id ? get_post( $id ) : null;
		return ( $p && 'trash' !== $p->post_status ) ? $p : null;
	}

	public function row_json( $r ) {
		$name = isset( $r->customer_name ) ? (string) $r->customer_name : '';
		return array(
			'id'       => (int) $r->id,
			'plate'    => $r->plate,
			'status'   => $r->status,
			'stage'    => $r->stage ? $r->stage : '',
			'message'  => (string) $r->message,
			'email'    => (string) $r->target_email,
			'name'     => $name,
			'emailed'  => ! empty( $r->emailed_at ),
			'mailInfo' => (string) $r->mail_info,
			'badge'    => self::badge( $r->status ),
			'download' => ( 'OK' === $r->status && $r->pdf_path ) ? $this->action_url( 'admin_dl', $r->id ) : '',
			'detail'   => $this->url( 'requests', array( 'id' => (int) $r->id ) ),
		);
	}

	/** A known SMTP plugin already handling the site's mail, if any. */
	public static function smtp_plugin() {
		if ( defined( 'WPMS_PLUGIN_VER' ) ) {
			return 'WP Mail SMTP';
		}
		if ( defined( 'FLUENTMAIL' ) || defined( 'FLUENTMAIL_PLUGIN_VERSION' ) ) {
			return 'FluentSMTP';
		}
		if ( defined( 'POST_SMTP_VER' ) ) {
			return 'Post SMTP';
		}
		return '';
	}

	private function view( $name, $vars = array() ) {
		extract( $vars ); // phpcs:ignore WordPress.PHP.DontExtract
		include INFOCOCHE_INFORMES_DIR . 'includes/admin/view-' . $name . '.php';
	}

	public function part( $name, $vars = array() ) {
		extract( $vars ); // phpcs:ignore WordPress.PHP.DontExtract
		include INFOCOCHE_INFORMES_DIR . 'includes/admin/part-' . $name . '.php';
	}

	/* ------------------------------------------------------------------ */
	/* Pages                                                               */
	/* ------------------------------------------------------------------ */

	public function page_home() {
		$this->view( 'home' );
	}

	public function page_request() {
		$this->view( 'request' );
	}

	public function page_requests() {
		$this->view( 'requests' );
	}

	public function page_stats() {
		$this->view( 'stats' );
	}

	public function page_sales() {
		$this->view( 'sales' );
	}

	public function page_settings() {
		$this->view( 'settings' );
	}

	public function page_wizard() {
		$this->view( 'wizard' );
	}

	/** The v2 pages (Credits, Support) now live in Settings: send old links there before any output. */
	public function redirect_legacy() {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only redirect.
		if ( self::SLUG . '-credits' !== $page && self::SLUG . '-support' !== $page ) {
			return;
		}
		$tab = self::SLUG . '-credits' === $page ? 'account' : 'advanced';
		wp_safe_redirect( $this->url( 'settings', array( 'tab' => $tab ) ) );
		exit;
	}

	/** Only reached if the redirect above could not run (it always does in wp-admin). */
	public function page_legacy() {
		echo '<div class="wrap"><p><a href="' . esc_url( $this->url( 'settings' ) ) . '">' . esc_html__( 'Settings', 'infocoche-informes' ) . '</a></p></div>';
	}

	/* ------------------------------------------------------------------ */
	/* AJAX: ask for reports in the background                             */
	/* ------------------------------------------------------------------ */

	/** One plate (with name/email) or a batch of lines. Returns the queued ids. */
	public function ajax_create() {
		$this->ajax_guard();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- ajax_guard.
		if ( ! $this->p->api->has_key() ) {
			wp_send_json_error( array( 'message' => __( 'Connect your Info Coche account first.', 'infocoche-informes' ) ) );
		}
		$lines = isset( $_POST['lines'] ) ? sanitize_textarea_field( wp_unslash( $_POST['lines'] ) ) : '';
		if ( '' !== trim( $lines ) ) {
			$parsed = Infocoche_Informes_Queue::parse_lines( $lines );
			if ( ! $parsed['items'] ) {
				wp_send_json_error( array( 'message' => __( 'No valid plate found.', 'infocoche-informes' ) ) );
			}
			if ( $this->p->settings->is_test() ) {
				$keep = array();
				foreach ( $parsed['items'] as $it ) {
					if ( Infocoche_Informes_Settings::is_sample_plate( $it['plate'] ) ) {
						$keep[] = $it;
					} else {
						$parsed['invalid'][] = $it['plate'];
					}
				}
				if ( ! $keep ) {
					wp_send_json_error( array( 'message' => $this->p->settings->plate_problem( 'X' ) ) );
				}
				$parsed['items'] = $keep;
			}
			$batch = Infocoche_Informes_Storage::new_batch_id();
			$ids   = $this->p->queue->enqueue( $parsed['items'], $batch );
			wp_send_json_success(
				array(
					'ids'     => $ids,
					'batch'   => $batch,
					'invalid' => $parsed['invalid'],
					'list'    => $this->url( 'requests', array( 'batch' => $batch ) ),
				)
			);
		}
		$plate = isset( $_POST['plate'] ) ? strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', sanitize_text_field( wp_unslash( $_POST['plate'] ) ) ) ) : '';
		$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		$name  = isset( $_POST['name'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST['name'] ) ), 0, 120 ) : '';
		// phpcs:enable
		if ( strlen( $plate ) < 4 || strlen( $plate ) > 17 ) {
			wp_send_json_error( array( 'message' => __( 'Enter a valid plate.', 'infocoche-informes' ) ) );
		}
		if ( $email && ! is_email( $email ) ) {
			wp_send_json_error( array( 'message' => __( 'The email is not valid.', 'infocoche-informes' ) ) );
		}
		$problem = $this->p->settings->plate_problem( $plate );
		if ( $problem ) {
			wp_send_json_error( array( 'message' => $problem ) );
		}
		if ( ! $this->p->api->has_key() ) {
			wp_send_json_error( array( 'message' => __( 'Connect your Info Coche account first.', 'infocoche-informes' ) ) );
		}
		$ids = $this->p->queue->enqueue( array( array( 'plate' => $plate, 'email' => $email, 'name' => $name ) ) );
		wp_send_json_success( array( 'ids' => $ids ) );
	}

	/**
	 * Generate one row. The browser fires this and polls ajax_rows meanwhile;
	 * it keeps going if the page is closed. Waiting rows (QUEUED), requests from
	 * the web in manual mode (PENDING) and failed ones (ERROR) may be run.
	 */
	public function ajax_run() {
		$this->ajax_guard();
		$id  = isset( $_POST['id'] ) ? (int) $_POST['id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$row = $this->p->storage->get_request( $id );
		if ( ! $row ) {
			wp_send_json_error( array( 'message' => __( 'Request not found.', 'infocoche-informes' ) ), 404 );
		}
		ignore_user_abort( true );
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 180 ); // phpcs:ignore
		}
		if ( function_exists( 'session_write_close' ) ) {
			@session_write_close(); // phpcs:ignore -- don't block the polling.
		}
		$paid = 'form' === $row->source && $row->amount_cents > 0;
		$row  = $this->p->fulfillment->fulfill( $id, array( 'QUEUED', 'PENDING', 'ERROR' ), $paid );
		wp_send_json_success( $this->row_json( $row ) );
	}

	public function ajax_rows() {
		$this->ajax_guard( current_user_can( Infocoche_Informes_Caps::REQUESTS ) ? Infocoche_Informes_Caps::REQUESTS : Infocoche_Informes_Caps::REQUEST );
		$ids  = isset( $_POST['ids'] ) ? array_map( 'absint', explode( ',', sanitize_text_field( wp_unslash( $_POST['ids'] ) ) ) ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$rows = array();
		foreach ( $this->p->storage->get_many( array_slice( $ids, 0, 250 ) ) as $r ) {
			$rows[] = $this->row_json( $r );
		}
		$st = get_transient( Infocoche_Informes_Api_Client::BALANCE_CACHE );
		wp_send_json_success( array( 'rows' => $rows, 'credits' => false === $st ? null : (int) $st ) );
	}

	public function ajax_health() {
		$this->ajax_guard( Infocoche_Informes_Caps::ANY );
		$st = $this->p->connect->status( true );
		wp_send_json_success( $st );
	}

	/* ------------------------------------------------------------------ */
	/* Settings, connection, alerts                                        */
	/* ------------------------------------------------------------------ */

	/** Every settings form posts here with its page/tab and the fields it shows. */
	public function post_save() {
		$this->guard( 'save' );
		$in   = isset( $_POST['ic'] ) && is_array( $_POST['ic'] ) ? wp_unslash( $_POST['ic'] ) : array(); // phpcs:ignore -- sanitized by Infocoche_Informes_Settings.
		$page = isset( $_POST['ic_page'] ) ? sanitize_key( $_POST['ic_page'] ) : 'settings'; // phpcs:ignore WordPress.Security.NonceVerification -- verified in guard() (check_admin_referer).
		$tab  = isset( $_POST['ic_tab'] ) ? sanitize_key( $_POST['ic_tab'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- verified in guard() (check_admin_referer).
		if ( isset( $_POST['ic_boxes'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- verified in guard() (check_admin_referer).
			$in['_boxes'] = sanitize_text_field( wp_unslash( $_POST['ic_boxes'] ) ); // phpcs:ignore WordPress.Security.NonceVerification -- verified in guard() (check_admin_referer).
		}
		if ( isset( $_POST['ic_roles'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- verified in guard() (check_admin_referer).
			$in['_roles'] = 1;
		}
		$this->p->settings->save( $in );
		$this->back( $page, __( 'Changes saved.', 'infocoche-informes' ), 'success', $tab ? array( 'tab' => $tab ) : array() );
	}

	public function post_key() {
		$this->guard( 'key' );
		$key  = isset( $_POST['api_key'] ) ? sanitize_text_field( wp_unslash( $_POST['api_key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- verified in guard() (check_admin_referer).
		$page = isset( $_POST['ic_page'] ) && 'wizard' === $_POST['ic_page'] ? 'wizard' : 'settings'; // phpcs:ignore WordPress.Security.NonceVerification -- verified in guard() (check_admin_referer).
		$res  = $this->p->connect->save_pasted_key( $key );
		if ( is_wp_error( $res ) ) {
			$this->back( $page, esc_html( $res->get_error_message() ), 'error', 'wizard' === $page ? array() : array( 'tab' => 'account' ) );
		}
		/* translators: %s email */
		$this->back( $page, esc_html( sprintf( __( 'Connected to the account %s.', 'infocoche-informes' ), $res['email'] ) ), 'success', 'wizard' === $page ? array( 'step' => 2 ) : array( 'tab' => 'account' ) );
	}

	public function post_disconnect() {
		$this->guard( 'disconnect' );
		$this->p->connect->disconnect();
		$this->back( 'settings', __( 'Disconnected. We\'ve revoked this site\'s key in your Info Coche account.', 'infocoche-informes' ), 'success', array( 'tab' => 'account' ) );
	}

	public function post_save_alerts() {
		$this->guard( 'save_alerts' );
		// phpcs:disable WordPress.Security.NonceVerification -- checked in guard().
		$data = array(
			'emails'       => isset( $_POST['emails'] ) ? sanitize_text_field( wp_unslash( $_POST['emails'] ) ) : '',
			'creditsOn'    => ! empty( $_POST['creditsOn'] ),
			'creditsBelow' => isset( $_POST['creditsBelow'] ) ? (int) $_POST['creditsBelow'] : 0,
			'daysOn'       => ! empty( $_POST['daysOn'] ),
			'daysBelow'    => isset( $_POST['daysBelow'] ) ? (int) $_POST['daysBelow'] : 0,
		);
		// phpcs:enable
		$res = $this->p->api->save_credit_alerts( $data );
		$tab = array( 'tab' => 'account' );
		if ( 200 === (int) $res['code'] ) {
			update_option( 'infocoche_informes_alert_below', $data['creditsOn'] ? $data['creditsBelow'] : 0, false );
			$this->back( 'settings', __( 'Alerts saved. We\'ll write to those addresses.', 'infocoche-informes' ), 'success', $tab );
		}
		$reason = isset( $res['body']['reason'] ) ? $res['body']['reason'] : '';
		$map    = array(
			'Invalid emails'     => __( 'Check the emails.', 'infocoche-informes' ),
			'At least one email' => __( 'Enter at least one email to receive the alerts.', 'infocoche-informes' ),
			'creditsBelow must'  => __( 'The number of credits must be a whole number above 0.', 'infocoche-informes' ),
			'daysBelow must'     => __( 'Days must be between 1 and 90.', 'infocoche-informes' ),
		);
		$msg = Infocoche_Informes_Api_Client::explain( $res );
		foreach ( $map as $start => $text ) {
			if ( 0 === strpos( $reason, $start ) ) {
				$msg = $text;
			}
		}
		$this->back( 'settings', esc_html( $msg ), 'error', $tab );
	}

	public function post_test_email() {
		$this->guard( 'test_email' );
		$to   = isset( $_POST['to'] ) ? sanitize_email( wp_unslash( $_POST['to'] ) ) : wp_get_current_user()->user_email; // phpcs:ignore WordPress.Security.NonceVerification
		$page = isset( $_POST['ic_page'] ) && 'wizard' === $_POST['ic_page'] ? 'wizard' : 'settings'; // phpcs:ignore WordPress.Security.NonceVerification -- verified in guard() (check_admin_referer).
		$args = 'wizard' === $page ? array( 'step' => 4 ) : array( 'tab' => 'emails' );
		if ( ! is_email( $to ) ) {
			$this->back( $page, __( 'Enter a valid email for the test.', 'infocoche-informes' ), 'error', $args );
		}
		$f                      = $this->p->fulfillment;
		list( $subject, $html ) = $f->customer_email( '1234BCD', home_url( '/' ), 'Ana' );
		if ( $f->mail( $to, '[' . __( 'Test email', 'infocoche-informes' ) . '] ' . $subject, $html ) ) {
			/* translators: %s email */
			$this->back( $page, esc_html( sprintf( __( 'Test email sent to %s. Check the spam folder too.', 'infocoche-informes' ), $to ) ), 'success', $args );
		}
		$hint = $f->mail_hint();
		/* translators: %s error */
		$msg = sprintf( __( 'Could not send: %s', 'infocoche-informes' ), $f->last_mail_error() ? $f->last_mail_error() : __( 'unknown error', 'infocoche-informes' ) );
		$this->back( $page, esc_html( $hint ? $hint . ' (' . $msg . ')' : $msg ), 'error', $args );
	}

	/* ------------------------------------------------------------------ */
	/* Requests: download, resend, payment check, CSV                      */
	/* ------------------------------------------------------------------ */

	public function post_admin_dl() {
		$id = isset( $_GET['id'] ) ? (int) $_GET['id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification -- verified in guard() (check_admin_referer).
		$this->guard( 'admin_dl', $id, Infocoche_Informes_Caps::REQUESTS );
		$row = $this->p->storage->get_request( $id );
		if ( ! $row || empty( $row->pdf_path ) || ! file_exists( $row->pdf_path ) ) {
			wp_die( esc_html__( 'The PDF is no longer on your server (it\'s deleted after the time set in Settings). Your customer has it in their email.', 'infocoche-informes' ) );
		}
		Infocoche_Informes_Fulfillment::send_pdf( $row );
	}

	public function post_resend() {
		$id = isset( $_GET['id'] ) ? (int) $_GET['id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification -- verified in guard() (check_admin_referer).
		$this->guard( 'resend', $id, Infocoche_Informes_Caps::REQUESTS );
		$row  = $this->p->storage->get_request( $id );
		$back = array( 'id' => $id );
		if ( ! $row || 'OK' !== $row->status || ! $row->target_email || ! $row->pdf_path || ! file_exists( $row->pdf_path ) ) {
			$this->back( 'requests', __( 'There\'s no report to resend.', 'infocoche-informes' ), 'error', $back );
		}
		$f = $this->p->fulfillment;
		if ( $f->email_customer( $row ) ) {
			$this->p->storage->update(
				$id,
				array(
					'emailed_at' => current_time( 'mysql', true ),
					'mail_info'  => $f->mail_via(),
					'message'    => Infocoche_Informes_Fulfillment::MAIL_FAILED === $row->message ? '' : $row->message,
				)
			);
			/* translators: %s email */
			$this->back( 'requests', esc_html( sprintf( __( 'Resent to %s.', 'infocoche-informes' ), $row->target_email ) ), 'success', $back );
		}
		$hint = $f->mail_hint();
		$this->back( 'requests', esc_html( $hint ? $hint : __( 'The email could not be sent. Check Settings > Emails.', 'infocoche-informes' ) ), 'error', $back );
	}

	public function post_check_payment() {
		$id = isset( $_GET['id'] ) ? (int) $_GET['id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification -- verified in guard() (check_admin_referer).
		$this->guard( 'check_payment', $id, Infocoche_Informes_Caps::REQUESTS );
		$row = $this->p->storage->get_request( $id );
		if ( ! $row ) {
			$this->back( 'requests', __( 'Request not found.', 'infocoche-informes' ), 'error' );
		}
		$res = $this->p->fulfillment->fulfill_paid( $row, $row->payment_ref );
		if ( is_wp_error( $res ) ) {
			$msg = 'unpaid' === $res->get_error_code()
				? __( 'Stripe says this payment was not completed. Nothing to send.', 'infocoche-informes' )
				/* translators: %s error */
				: sprintf( __( 'Could not check with Stripe: %s', 'infocoche-informes' ), $res->get_error_message() );
			$this->back( 'requests', esc_html( $msg ), 'warning', array( 'id' => $id ) );
		}
		$ok = 'OK' === $res->status;
		$this->back(
			'requests',
			esc_html( $ok ? __( 'Payment confirmed and report sent.', 'infocoche-informes' ) : $res->message ),
			$ok ? 'success' : 'error',
			array( 'id' => $id )
		);
	}

	/** Statuses a person may set by hand, and what they mean. */
	public static function manual_statuses() {
		return array(
			'OK_MANUAL' => __( 'Resolved by hand (delivered another way)', 'infocoche-informes' ),
			'REFUNDED'  => __( 'Refunded to the customer', 'infocoche-informes' ),
			'CANCELLED' => __( 'Cancelled', 'infocoche-informes' ),
			'PENDING'   => __( 'To generate (it can be generated from here)', 'infocoche-informes' ),
		);
	}

	public function post_note() {
		$id = isset( $_POST['id'] ) ? (int) $_POST['id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification -- verified in guard() (check_admin_referer).
		$this->guard( 'note', $id, Infocoche_Informes_Caps::REQUESTS );
		$text = isset( $_POST['note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['note'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- verified in guard() (check_admin_referer).
		if ( '' === trim( $text ) ) {
			$this->back( 'requests', __( 'Write the note.', 'infocoche-informes' ), 'error', array( 'id' => $id ) );
		}
		$this->p->storage->add_note( $id, $text );
		$this->back( 'requests', __( 'Note added.', 'infocoche-informes' ), 'success', array( 'id' => $id ) );
	}

	public function post_set_status() {
		$id = isset( $_POST['id'] ) ? (int) $_POST['id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification -- verified in guard() (check_admin_referer).
		$this->guard( 'set_status', $id, Infocoche_Informes_Caps::REQUESTS );
		$to   = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- verified in guard() (check_admin_referer).
		$to   = strtoupper( $to );
		$note = isset( $_POST['note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['note'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- verified in guard() (check_admin_referer).
		$row  = $this->p->storage->get_request( $id );
		$all  = self::manual_statuses();
		if ( ! $row || ! isset( $all[ $to ] ) ) {
			$this->back( 'requests', __( 'Choose the new status.', 'infocoche-informes' ), 'error', array( 'id' => $id ) );
		}
		if ( in_array( $row->status, array( 'PROCESSING', 'QUEUED' ), true ) ) {
			$this->back( 'requests', __( 'It\'s being generated right now; wait for it to finish.', 'infocoche-informes' ), 'error', array( 'id' => $id ) );
		}
		$this->p->storage->update( $id, array( 'status' => $to ) );
		$this->p->storage->add_note( $id, $note, 'status', array( 'from' => $row->status, 'to' => $to ) );
		$this->back( 'requests', __( 'Status changed.', 'infocoche-informes' ), 'success', array( 'id' => $id ) );
	}

	/** Give the customer their money back in Stripe and mark the request. */
	public function post_refund() {
		$id = isset( $_GET['id'] ) ? (int) $_GET['id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification -- verified in guard() (check_admin_referer).
		$this->guard( 'refund', $id, Infocoche_Informes_Caps::SALES );
		$row = $this->p->storage->get_request( $id );
		if ( ! $row || empty( $row->paid_at ) || 'REFUNDED' === $row->status ) {
			$this->back( 'requests', __( 'There is no card payment to refund here.', 'infocoche-informes' ), 'error', array( 'id' => $id ) );
		}
		$r = $this->p->stripe->refund( $row );
		if ( is_wp_error( $r ) ) {
			/* translators: %s Stripe error */
			$this->back( 'requests', esc_html( sprintf( __( 'Stripe did not refund it: %s', 'infocoche-informes' ), $r->get_error_message() ) ), 'error', array( 'id' => $id ) );
		}
		$this->p->storage->update( $id, array( 'status' => 'REFUNDED' ) );
		/* translators: 1: amount, 2: Stripe refund id */
		$this->p->storage->add_note( $id, sprintf( __( 'Refunded %1$s in Stripe (%2$s).', 'infocoche-informes' ), Infocoche_Informes_Fulfillment::money( (int) $row->amount_cents ), $r ), 'status', array( 'from' => $row->status, 'to' => 'REFUNDED' ) );
		/* translators: %s amount */
		$this->back( 'requests', esc_html( sprintf( __( '%s refunded. The customer sees it on their card in 5 to 10 days.', 'infocoche-informes' ), Infocoche_Informes_Fulfillment::money( (int) $row->amount_cents ) ) ), 'success', array( 'id' => $id ) );
	}

	/** Filters shared by Peticiones and its CSV export. */
	public function request_filters() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters.
		$g      = function ( $k ) {
			return isset( $_GET[ $k ] ) ? sanitize_text_field( wp_unslash( $_GET[ $k ] ) ) : '';
		};
		$status = strtoupper( sanitize_key( $g( 'status' ) ) );
		$days   = (int) $g( 'days' );
		$source = sanitize_key( $g( 'source' ) );
		// phpcs:enable
		return array(
			'q'      => mb_substr( $g( 'q' ), 0, 100 ),
			'status' => in_array( $status, array( 'OK', 'PENDING', 'ERROR', 'AWAITING_PAYMENT', 'PROCESSING', 'CANCELLED', 'OK_MANUAL', 'REFUNDED' ), true ) ? $status : '',
			'days'   => in_array( $days, array( 1, 7, 30, 90, 365 ), true ) ? $days : 0,
			'source' => in_array( $source, array( 'form', 'admin', 'bulk' ), true ) ? $source : '',
			'client' => sanitize_email( $g( 'client' ) ),
			'batch'  => preg_match( '/^L[0-9a-z]{6,19}$/', $g( 'batch' ) ) ? $g( 'batch' ) : '',
		);
	}

	/**
	 * A CSV cell that a spreadsheet will show as text, never run as a formula.
	 * Customers type their own name and billing data on the public form, so a
	 * value like =HYPERLINK(...) must not become a live formula in Excel.
	 */
	public static function csv_cell( $value ) {
		$value = (string) $value;
		if ( '' !== $value && false !== strpos( "=+-@\t\r", $value[0] ) ) {
			return "'" . $value;
		}
		return $value;
	}

	public function post_export() {
		$this->guard( 'export', 0, Infocoche_Informes_Caps::REQUESTS );
		$f   = $this->request_filters();
		$res = $this->p->storage->search( $f, 5000, 0 );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="peticiones-' . gmdate( 'Y-m-d' ) . '.csv"' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore -- Excel needs the BOM for accents.
		fputcsv( $out, array( 'Fecha', 'Matrícula', 'Cliente', 'Email', 'DNI', 'Teléfono', 'Factura: nombre', 'Factura: NIF', 'Factura: dirección', 'Origen', 'Lote', 'Estado', 'Importe', 'Email enviado', 'Descargas', 'Aceptó condiciones', 'IP', 'Detalle' ), ';' );
		foreach ( $res['rows'] as $r ) {
			$st   = self::status_info( $r->status );
			$bill = ! empty( $r->billing ) ? json_decode( $r->billing, true ) : null;
			fputcsv(
				$out,
				array_map(
					array( __CLASS__, 'csv_cell' ),
					array(
					$this->local_time( $r->created_at ),
					$r->plate,
					$r->customer_name,
					$r->target_email,
					$r->customer_dni,
					$r->customer_phone,
					$bill ? $bill['name'] : '',
					$bill ? $bill['nif'] : '',
					$bill ? $bill['address'] . ', ' . $bill['zip'] . ' ' . $bill['city'] : '',
					self::source_label( $r->source ),
					$r->batch_id,
					$st[2],
					$r->amount_cents ? number_format( $r->amount_cents / 100, 2, ',', '' ) : '',
					$r->emailed_at ? $this->local_time( $r->emailed_at ) : '',
					(int) $r->download_count,
					! empty( $r->terms_accepted_at ) ? $this->local_time( $r->terms_accepted_at ) : '',
					$r->requester_ip,
					$r->message,
					)
				),
				';'
			);
		}
		fclose( $out ); // phpcs:ignore
		exit;
	}

	/* ------------------------------------------------------------------ */
	/* Venta: sample page, preview, Stripe                                 */
	/* ------------------------------------------------------------------ */

	/** A draft page with the form, ready to look at and publish. */
	public function create_sample_page() {
		$existing = $this->sample_page();
		if ( $existing ) {
			return $existing->ID;
		}
		$brand   = $this->p->settings->brand();
		$p       = function ( $t ) {
			return "<!-- wp:paragraph -->\n<p>" . esc_html( $t ) . "</p>\n<!-- /wp:paragraph -->\n\n";
		};
		$h       = function ( $t ) {
			return "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">" . esc_html( $t ) . "</h2>\n<!-- /wp:heading -->\n\n";
		};
		$list    = function ( array $items ) {
			$li = '';
			foreach ( $items as $i ) {
				$li .= "<!-- wp:list-item -->\n<li>" . esc_html( $i ) . "</li>\n<!-- /wp:list-item -->\n";
			}
			return "<!-- wp:list -->\n<ul class=\"wp-block-list\">" . $li . "</ul>\n<!-- /wp:list -->\n\n";
		};
		$content = $p( __( 'Before buying a used car, check its official history. Enter the plate and get the DGT report in your email in a few minutes.', 'infocoche-informes' ) )
			. "<!-- wp:infocoche/informe /-->\n\n"
			. $h( __( 'What the report includes', 'infocoche-informes' ) )
			. $list(
				array(
					__( 'Holders and number of owners', 'infocoche-informes' ),
					__( 'Liens, seizures and impoundments', 'infocoche-informes' ),
					__( 'Technical inspections (ITV) and recorded mileage', 'infocoche-informes' ),
					__( 'Technical data and registration date', 'infocoche-informes' ),
				)
			)
			. $h( __( 'Frequently asked questions', 'infocoche-informes' ) )
			. "<!-- wp:paragraph -->\n<p><strong>" . esc_html__( 'Is it an official report?', 'infocoche-informes' ) . '</strong><br>' . esc_html__( 'Yes. It\'s the data the DGT holds for that vehicle.', 'infocoche-informes' ) . "</p>\n<!-- /wp:paragraph -->\n\n"
			. "<!-- wp:paragraph -->\n<p><strong>" . esc_html__( 'How long does it take?', 'infocoche-informes' ) . '</strong><br>' . esc_html__( 'Usually less than a minute. It arrives by email as a PDF.', 'infocoche-informes' ) . "</p>\n<!-- /wp:paragraph -->\n\n"
			. "<!-- wp:paragraph -->\n<p><strong>" . esc_html__( 'Do I need to own the car?', 'infocoche-informes' ) . '</strong><br>' . esc_html__( 'No. Anyone can request the report for a vehicle registered in Spain.', 'infocoche-informes' ) . "</p>\n<!-- /wp:paragraph -->\n";
		$id = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'draft',
				/* translators: %s brand */
				'post_title'   => __( 'Vehicle DGT report', 'infocoche-informes' ),
				'post_content' => $content,
			)
		);
		if ( is_wp_error( $id ) || ! $id ) {
			return 0;
		}
		update_option( 'infocoche_informes_sample_page', (int) $id, false );
		unset( $brand );
		return (int) $id;
	}

	public function post_create_page() {
		$this->guard( 'create_page', 0, Infocoche_Informes_Caps::SALES );
		$id = $this->create_sample_page();
		if ( ! $id ) {
			$this->back( 'sales', __( 'The page could not be created.', 'infocoche-informes' ), 'error' );
		}
		$this->back(
			'sales',
			sprintf(
				/* translators: 1: preview link, 2: edit link */
				__( 'Draft sample page created. %1$s · %2$s', 'infocoche-informes' ),
				'<a href="' . esc_url( get_preview_post_link( $id ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'See how it looks', 'infocoche-informes' ) . '</a>',
				'<a href="' . esc_url( get_edit_post_link( $id, 'url' ) ) . '">' . esc_html__( 'Edit and publish', 'infocoche-informes' ) . '</a>'
			)
		);
	}

	/**
	 * The form as a visitor sees it, inside the Venta preview. GET values override
	 * the saved ones so the preview follows what the owner is typing.
	 */
	public function post_form_preview() {
		$this->guard( 'form_preview', 0, Infocoche_Informes_Caps::SALES );
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- guard().
		$over = array();
		foreach ( array( 'form_title', 'intro_text', 'button_label', 'primary_color', 'button_text_color', 'payment_mode', 'price', 'price_display', 'fee_amount', 'field_name', 'field_dni', 'field_phone', 'field_invoice' ) as $k ) {
			if ( isset( $_GET[ $k ] ) ) {
				$over[ $k ] = sanitize_text_field( wp_unslash( $_GET[ $k ] ) );
			}
		}
		// phpcs:enable
		$s = $this->p->settings;
		$s->preview( $over );
		$shortcode = new Infocoche_Informes_Shortcode( $this->p );
		$shortcode->preview = true;
		$shortcode->assets(); // Registers the form's own stylesheet, which the preview builds on.
		$html      = $shortcode->render( array() );
		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		// A standalone preview document (no wp_head here): its stylesheet and the
		// script that keeps the preview form from submitting go through the
		// WordPress dependency API and are printed with it.
		wp_register_style( 'infocoche-informes-preview', INFOCOCHE_INFORMES_URL . 'assets/css/preview.css', array( 'infocoche-informes' ), INFOCOCHE_INFORMES_VERSION );
		wp_register_script( 'infocoche-informes-preview', INFOCOCHE_INFORMES_URL . 'assets/js/preview.js', array(), INFOCOCHE_INFORMES_VERSION, false );
		echo '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
		wp_print_styles( array( 'infocoche-informes-preview' ) );
		wp_print_scripts( array( 'infocoche-informes-preview' ) );
		echo '</head><body>';
		echo wp_kses( $html, Infocoche_Informes_Shortcode::allowed_html() );
		echo '</body></html>';
		exit;
	}

	/** Stripe in one step: paste the secret key, press Connect. */
	public function post_stripe_connect() {
		$this->guard( 'stripe_connect', 0, Infocoche_Informes_Caps::SALES );
		$s     = $this->p->settings;
		$key   = isset( $_POST['ic_stripe_key'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['ic_stripe_key'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- verified in guard() (check_admin_referer).
		$prev  = (string) $s->get( 'stripe_secret_key' );
		$page  = isset( $_POST['ic_page'] ) && 'wizard' === $_POST['ic_page'] ? 'wizard' : 'sales'; // phpcs:ignore WordPress.Security.NonceVerification -- verified in guard() (check_admin_referer).
		$args  = 'wizard' === $page ? array( 'step' => 3 ) : array();

		if ( '' !== $key ) {
			if ( 0 === strpos( $key, 'pk_' ) ) {
				$this->back( $page, esc_html__( 'That\'s the publishable key (pk_…). We need the secret one, starting with sk_ or rk_.', 'infocoche-informes' ), 'error', $args );
			}
			if ( ! Infocoche_Informes_Stripe::key_format_ok( $key ) ) {
				$this->back( $page, esc_html__( 'That doesn\'t look like a Stripe secret key: it starts with sk_test_, sk_live_, rk_test_ or rk_live_.', 'infocoche-informes' ), 'error', $args );
			}
			$s->save( array( 'stripe_secret_key' => $key ) );
		} elseif ( ! $s->stripe_secret() ) {
			$this->back( $page, esc_html__( 'Paste your Stripe secret key first.', 'infocoche-informes' ), 'error', $args );
		}

		$info = $this->p->stripe->connect();
		if ( is_wp_error( $info ) ) {
			if ( '' !== $key ) { // Don't keep a key that doesn't work.
				$s->save( '' !== $prev ? array( 'stripe_secret_key' => $prev ) : array( 'stripe_secret_key_clear' => 1 ) );
			}
			$this->back( $page, esc_html( $info->get_error_message() ), 'error', $args );
		}
		$secret = isset( $info['webhook_secret'] ) ? $info['webhook_secret'] : '';
		unset( $info['webhook_secret'] );
		$save = array( 'payment_mode' => 'stripe' );
		if ( $secret ) {
			$save['stripe_webhook_secret'] = $secret;
			delete_option( Infocoche_Informes_Stripe::LAST_WEBHOOK );
		}
		$s->save( $save );
		update_option( Infocoche_Informes_Stripe::CONN_OPTION, $info, false );

		$msg = $info['account_name']
			/* translators: %s account name */
			? sprintf( __( 'Stripe connected to %s.', 'infocoche-informes' ), $info['account_name'] )
			: __( 'Stripe connected.', 'infocoche-informes' );
		$msg .= ' ' . ( $secret ? __( 'Payment notice created and card payments enabled.', 'infocoche-informes' ) : __( 'Card payments enabled.', 'infocoche-informes' ) );
		$type = 'success';
		if ( $info['webhook_error'] ) {
			$msg .= ' ' . $info['webhook_error'];
			$type = 'warning';
		}
		if ( $s->price_cents() < 50 ) {
			$msg .= ' ' . __( 'The price per report is missing.', 'infocoche-informes' );
			$type = 'warning';
		}
		$this->back( $page, esc_html( $msg ), $type, $args );
	}

	public function post_stripe_disconnect() {
		$this->guard( 'stripe_disconnect', 0, Infocoche_Informes_Caps::SALES );
		$this->p->stripe->disconnect();
		$this->p->settings->save(
			array(
				'stripe_secret_key_clear'     => 1,
				'stripe_webhook_secret_clear' => 1,
				'payment_mode'                => 'manual',
			)
		);
		$msg = __( 'Stripe disconnected: we removed the payment notice from your Stripe and the form switches to «They pay you».', 'infocoche-informes' );
		$this->back( 'sales', esc_html( $msg ) );
	}

	/* ------------------------------------------------------------------ */
	/* Wizard                                                              */
	/* ------------------------------------------------------------------ */

	/** On the Dashboard and Plugins screens, when Info Coche asks for an update. */
	public function update_notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! in_array( $screen->id, array( 'dashboard', 'plugins' ), true ) || ! current_user_can( 'update_plugins' ) ) {
			return;
		}
		$st = get_transient( Infocoche_Informes_Connect::STATUS ); // Never a remote call here.
		if ( ! is_array( $st ) || empty( $st['plugin']['updateRequired'] ) ) {
			return;
		}
		$blocked = ! empty( $st['plugin']['blocked'] );
		printf(
			'<div class="notice notice-%1$s"><p><strong>%2$s</strong> %3$s</p></div>',
			$blocked ? 'error' : 'warning',
			esc_html__( 'Info Coche — DGT reports:', 'infocoche-informes' ),
			esc_html( $blocked ? __( 'this version can no longer request reports. Update the plugin to continue.', 'infocoche-informes' ) : __( 'Info Coche asks you to update the plugin so everything keeps working.', 'infocoche-informes' ) )
		);
	}

	public function post_autoupdate() {
		$this->guard( 'autoupdate' );
		if ( ! current_user_can( 'update_plugins' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'infocoche-informes' ) );
		}
		$on = ! empty( $_GET['on'] ); // phpcs:ignore WordPress.Security.NonceVerification -- checked in guard().
		Infocoche_Informes_Connect::set_auto_update( $on );
		$this->back( 'settings', $on ? __( 'Automatic updates on.', 'infocoche-informes' ) : __( 'Automatic updates off.', 'infocoche-informes' ), 'success', array( 'tab' => 'advanced' ) );
	}

	public function post_wizard() {
		$this->guard( 'wizard' );
		$step = isset( $_POST['step'] ) ? (int) $_POST['step'] : 1; // phpcs:ignore WordPress.Security.NonceVerification -- verified in guard() (check_admin_referer).
		$in   = isset( $_POST['ic'] ) && is_array( $_POST['ic'] ) ? wp_unslash( $_POST['ic'] ) : array(); // phpcs:ignore -- sanitized by Infocoche_Informes_Settings.
		$s    = $this->p->settings;
		if ( 2 === $step ) {
			$in['_boxes'] = 'uses_team,uses_web';
			if ( ! isset( $in['team_roles'] ) ) {
				$in['team_roles'] = array();
			}
			$s->save( $in );
			$this->back( 'wizard', '', 'info', array( 'step' => $s->get( 'uses_web' ) ? 3 : 4 ) );
		}
		if ( 3 === $step ) {
			$s->save( $in );
			$this->back( 'wizard', '', 'info', array( 'step' => 4 ) );
		}
		if ( 4 === $step ) {
			$in['_boxes'] = 'share_errors';
			$s->save( $in );
			// Only an explicit tick turns it on; leaving it unticked changes nothing.
			if ( current_user_can( 'update_plugins' ) && ! empty( $_POST['ic_autoupdate'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- checked in guard().
				Infocoche_Informes_Connect::set_auto_update( true );
			}
			if ( $s->get( 'uses_web' ) ) {
				$this->create_sample_page();
			}
			$s->save( array( 'wizard_done' => 1, '_boxes' => 'wizard_done' ) );
			$this->back( 'wizard', '', 'info', array( 'step' => 5 ) );
		}
		$this->back( 'wizard', '', 'info', array( 'step' => $step ) );
	}

	/* ------------------------------------------------------------------ */
	/* Avanzado: diagnostics                                               */
	/* ------------------------------------------------------------------ */

	public function post_b64() {
		$this->guard( 'b64' );
		$raw   = isset( $_POST['b64'] ) ? trim( (string) wp_unslash( $_POST['b64'] ) ) : ''; // phpcs:ignore
		$raw   = preg_replace( '#^data:application/pdf;base64,#', '', $raw );
		$bytes = $raw ? base64_decode( $raw, true ) : false;
		if ( false === $bytes || 0 !== strpos( $bytes, '%PDF' ) ) {
			wp_die( esc_html__( 'That\'s not a base64 PDF.', 'infocoche-informes' ) );
		}
		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: attachment; filename="informe.pdf"' );
		header( 'Content-Length: ' . strlen( $bytes ) );
		// A PDF is binary: it is written to the response as is, not echoed as text.
		$out = fopen( 'php://output', 'wb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- the response body, not a file.
		fwrite( $out, $bytes ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	public function post_diag() {
		$this->guard( 'diag' );
		nocache_headers();
		header( 'Content-Type: application/json' );
		header( 'Content-Disposition: attachment; filename="infocoche-diagnostico.json"' );
		echo wp_json_encode( $this->p->logger->build_diagnostics(), JSON_PRETTY_PRINT );
		exit;
	}

	public function post_send_diag() {
		$this->guard( 'send_diag' );
		// Sent only from the review screen, after the owner has seen exactly
		// what goes and ticked that they agree.
		if ( empty( $_POST['ic_diag_consent'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- verified in guard() (check_admin_referer).
			$this->back( 'settings', __( 'Nothing was sent: tick that you agree to send it.', 'infocoche-informes' ), 'error', array( 'tab' => 'advanced', 'diag' => 'review' ) );
		}
		$d   = $this->p->logger->build_diagnostics( true );
		$res = $this->p->notify->report( 'info', 'diagnostics', 'Diagnostics sent from the dashboard', array( 'mode' => (string) $this->p->settings->get( 'payment_mode' ), 'env' => (string) $this->p->settings->get( 'environment' ) ), wp_json_encode( $d ) );
		$ok  = is_array( $res ) && 200 === (int) $res['code'];
		$this->back( 'settings', $ok ? __( 'Diagnostics sent. We have it; if you write to us, tell us what happened.', 'infocoche-informes' ) : __( 'Could not send it. Download it and send it to info@infocoche.net.', 'infocoche-informes' ), $ok ? 'success' : 'error', array( 'tab' => 'advanced' ) );
	}

	public function post_tg_test() {
		$this->guard( 'tg_test' );
		/* translators: %s site */
		$res = $this->p->notify->telegram( sprintf( __( 'Test from %s: alerts work.', 'infocoche-informes' ), home_url() ), true );
		/* translators: %s error */
		$this->back( 'settings', is_wp_error( $res ) ? esc_html( sprintf( __( 'Telegram did not accept it: %s', 'infocoche-informes' ), $res->get_error_message() ) ) : __( 'Message sent to Telegram.', 'infocoche-informes' ), is_wp_error( $res ) ? 'error' : 'success', array( 'tab' => 'advanced' ) );
	}

	public function post_clearlog() {
		$this->guard( 'clearlog' );
		$this->p->logger->clear();
		$this->back( 'settings', __( 'Log deleted.', 'infocoche-informes' ), 'success', array( 'tab' => 'advanced' ) );
	}

	/** Hidden fields every settings form needs. */
	public function form_head( $page, $tab = '', $boxes = array() ) {
		echo '<input type="hidden" name="action" value="infocoche_informes_save">';
		wp_nonce_field( 'infocoche_informes_save_0' );
		echo '<input type="hidden" name="ic_page" value="' . esc_attr( $page ) . '">';
		if ( $tab ) {
			echo '<input type="hidden" name="ic_tab" value="' . esc_attr( $tab ) . '">';
		}
		if ( $boxes ) {
			echo '<input type="hidden" name="ic_boxes" value="' . esc_attr( implode( ',', $boxes ) ) . '">';
		}
	}

	public function field( $key ) {
		return 'ic[' . $key . ']';
	}

	public function toggle( $key, $label, $hint = '' ) {
		$on = (int) $this->p->settings->get( $key );
		printf(
			'<label class="ic-toggle"><input type="checkbox" name="%s" value="1" %s><span class="ic-switch" aria-hidden="true"></span><span class="ic-toggle-text">%s%s</span></label>',
			esc_attr( $this->field( $key ) ),
			checked( $on, 1, false ),
			esc_html( $label ),
			$hint ? '<small>' . esc_html( $hint ) . '</small>' : ''
		);
	}
}
