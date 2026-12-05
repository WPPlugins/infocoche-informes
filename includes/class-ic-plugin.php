<?php
/**
 * Orchestrator: wires settings, shortcode/block, payments, admin UI and updater.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Infocoche_Informes_Plugin {

	const OPTION = 'infocoche_informes_settings';

	/** @var Infocoche_Informes_Settings */
	public $settings;
	/** @var Infocoche_Informes_Api_Client */
	public $api;
	/** @var Infocoche_Informes_Storage */
	public $storage;
	/** @var Infocoche_Informes_Logger */
	public $logger;
	/** @var Infocoche_Informes_Stripe */
	public $stripe;
	/** @var Infocoche_Informes_Fulfillment */
	public $fulfillment;
	/** @var Infocoche_Informes_Connect */
	public $connect;
	/** @var Infocoche_Informes_Queue */
	public $queue;
	/** @var Infocoche_Informes_Notify */
	public $notify;

	/** Bumped when stored names change; see migrate_names(). */
	const NAMES_VERSION = 2;

	/**
	 * Up to 3.7.0 the plugin's own options and cron events used the short
	 * prefix "ic_informes_". Sites updating from those versions keep their
	 * connection, Stripe, private folder and the rest under the new names.
	 * Runs once (a single autoloaded option read afterwards).
	 */
	public static function migrate_names() {
		if ( (int) get_option( 'infocoche_informes_names_version', 0 ) >= self::NAMES_VERSION ) {
			return;
		}
		$options = array( 'connection', 'stripe', 'mail_status', 'alert_below', 'sample_page', 'private_dir', 'last_webhook', 'update_mailed' );
		foreach ( $options as $name ) {
			$old = get_option( 'ic_informes_' . $name, null );
			if ( null !== $old && null === get_option( 'infocoche_informes_' . $name, null ) ) {
				add_option( 'infocoche_informes_' . $name, $old, '', false );
			}
			delete_option( 'ic_informes_' . $name );
		}
		// The new events are scheduled again on this same request (Queue, init()).
		foreach ( array( 'process_queue', 'weekly_summary', 'purge_pdfs' ) as $hook ) {
			wp_clear_scheduled_hook( 'ic_informes_' . $hook );
		}
		update_option( 'infocoche_informes_names_version', self::NAMES_VERSION, true );
	}

	public function init() {
		self::migrate_names();
		Infocoche_Informes_Storage::maybe_upgrade();
		add_action( Infocoche_Informes_Storage::PURGE_HOOK, array( 'Infocoche_Informes_Storage', 'purge_old_pdfs' ) );
		if ( ! wp_next_scheduled( Infocoche_Informes_Storage::PURGE_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', Infocoche_Informes_Storage::PURGE_HOOK );
		}

		$this->logger      = new Infocoche_Informes_Logger();
		$this->settings    = new Infocoche_Informes_Settings();
		$this->storage     = new Infocoche_Informes_Storage();
		$this->api         = new Infocoche_Informes_Api_Client( $this->settings, $this->logger );
		$this->stripe      = new Infocoche_Informes_Stripe( $this->settings, $this->logger );
		$this->notify      = new Infocoche_Informes_Notify( $this->settings, $this->api, $this->logger );
		$this->notify->register();
		$this->fulfillment = new Infocoche_Informes_Fulfillment( $this->api, $this->storage, $this->settings, $this->logger );
		$this->connect     = new Infocoche_Informes_Connect( $this );
		$this->queue       = new Infocoche_Informes_Queue( $this );

		$caps = new Infocoche_Informes_Caps( $this->settings );
		$caps->register();
		$this->connect->register();
		$this->queue->register();

		load_plugin_textdomain( 'infocoche-informes', false, dirname( INFOCOCHE_INFORMES_BASENAME ) . '/languages' );

		// Front end: shortcode, block and their AJAX endpoints (anonymous allowed).
		$shortcode = new Infocoche_Informes_Shortcode( $this );
		$shortcode->register();
		$block = new Infocoche_Informes_Block( $shortcode );
		$block->register();

		// Stripe webhook (REST route).
		$this->stripe->register_webhook( $this );

		if ( is_admin() ) {
			$admin = new Infocoche_Informes_Admin( $this );
			$admin->register();
		}

		// Self-hosted updates (Info Coche keeps version control).
		if ( class_exists( 'Infocoche_Informes_Updater' ) ) {
			$updater = new Infocoche_Informes_Updater( $this->settings );
			$updater->register();
		}
	}

	public static function defaults() {
		return array(
			'environment'           => 'prod',
			'api_key'               => '',
			// stripe: the visitor pays on Stripe Checkout (site owner's account).
			// manual: the request is queued, the owner charges and generates it.
			// free:   generated at once with no payment, only for logged-in users
			//         (an open free form would let anyone spend the credits).
			'payment_mode'          => 'manual',
			// How the site uses the reports (set in the setup wizard).
			'uses_team'             => 1,
			'uses_web'              => 1,
			// Roles that may ask for reports besides administrators.
			'team_roles'            => array(),
			// role => [request, requests, stats, recharge, sales, settings].
			'role_perms'            => array(),
			'wizard_done'           => 0,
			'ask_name'              => 1,
			'price'                 => '',
			'product_name'          => 'Informe DGT completo',
			'stripe_secret_key'     => '',
			'stripe_webhook_secret' => '',
			'terms_url'             => '',
			'notify_admin'          => 1,
			'notify_pending'        => 1,
			'weekly_summary'        => 0,
			// Visitor IP for the form's limits: '' REMOTE_ADDR, 'cf' Cloudflare, 'xff' proxy.
			'proxy_header'          => '',
			// Errors (no customer data) to Info Coche, so we can help.
			'share_errors'          => 0, // Opt-in (wordpress.org guideline 7).
			// Telegram, optional: bot token + chat, and what to send.
			'tg_token'              => '',
			'tg_chat'               => '',
			'tg_sales'              => 1,
			'tg_requests'           => 1,
			'tg_errors'             => 1,
			// 'split' shows "report + DGT fee" lines above the total (same total charged).
			'price_display'         => 'total',
			'fee_amount'            => '8.67',
			// Report PDFs are deleted from this server after N days (0 = keep).
			'pdf_retention_days'    => 30,
			// Brand: shown in the emails (header) and as the sender name.
			'brand_name'            => '',
			'logo_id'               => 0,
			// Sending. Without SMTP, WordPress' own mail (or the site's SMTP plugin).
			'email_from_name'       => '',
			'email_from'            => '',
			'reply_to'              => '',
			'smtp_on'               => 0,
			'mail_provider'         => '',
			'smtp_host'             => '',
			'smtp_port'             => 587,
			'smtp_secure'           => 'tls',
			'smtp_user'             => '',
			'smtp_pass'             => '',
			// Customer email copy. Placeholders: {cliente} {matricula} {marca} {dias}.
			'email_subject'         => 'Tu informe DGT del vehículo {matricula}',
			'email_body'            => "Hola {cliente}:\n\nTe adjuntamos el informe DGT completo del vehículo con matrícula {matricula}.\n\nTambién puedes descargarlo con el botón de abajo durante {dias} días.\n\nGracias por confiar en {marca}.",
			'email_footer'          => '',
			'primary_color'         => '#007a6a',
			'button_text_color'     => '#ffffff',
			// What the form asks for: off | optional | required.
			'field_name'            => 'optional',
			'field_dni'             => 'off',
			'field_phone'           => 'off',
			'field_invoice'         => 'off',
			'form_title'            => 'Informe DGT del vehículo',
			'button_label'          => '',
			'intro_text'            => 'Titulares, cargas, ITV y kilómetros de cualquier vehículo matriculado en España.',
		);
	}

	/** First activation opens the setup wizard. */
	public static function activate() {
		Infocoche_Informes_Storage::activate();
		$o = get_option( self::OPTION, array() );
		if ( empty( $o['wizard_done'] ) && empty( $o['api_key'] ) ) {
			set_transient( 'infocoche_informes_open_wizard', 1, MINUTE_IN_SECONDS );
		}
	}

	public static function deactivate() {
		// Keep data + tables on deactivate; only clear the update cache and crons.
		delete_site_transient( 'update_plugins' );
		wp_clear_scheduled_hook( Infocoche_Informes_Storage::PURGE_HOOK );
		wp_clear_scheduled_hook( Infocoche_Informes_Queue::HOOK );
		wp_clear_scheduled_hook( Infocoche_Informes_Queue::WEEKLY_HOOK );
	}
}
