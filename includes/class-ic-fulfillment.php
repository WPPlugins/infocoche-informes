<?php
/**
 * The one place where a report is generated, stored and delivered. Used by the
 * public form (free mode), Stripe (return page + webhook) and the admin
 * (manual request, "Generar ahora", "Reintentar", "Comprobar pago").
 *
 * Delivery is white label: the PDF is emailed from THIS site with its name, via
 * wp_mail. The API is never asked to email, so the site's customer never gets
 * an Info Coche message.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Infocoche_Informes_Fulfillment {

	/** PHPMailer settings our SMTP changes and puts back after each of our emails. */
	const SMTP_PROPS = array( 'Mailer', 'Host', 'Port', 'SMTPSecure', 'SMTPAutoTLS', 'SMTPAuth', 'Username', 'Password', 'Timeout', 'From', 'FromName', 'Sender' );


	const DOWNLOAD_DAYS = 7;
	const MAIL_FAILED   = 'No se pudo enviar el email al cliente.';
	const MAIL_STATUS   = 'infocoche_informes_mail_status';

	private $api;
	private $storage;
	private $settings;
	private $logger;

	public function __construct( $api, $storage, $settings, $logger ) {
		$this->api      = $api;
		$this->storage  = $storage;
		$this->settings = $settings;
		$this->logger   = $logger;
	}

	/**
	 * Stripe path: verify the payment with Stripe, then generate. Safe to call
	 * from the return page and the webhook at the same time.
	 *
	 * @return object|WP_Error The (refreshed) row.
	 */
	public function fulfill_paid( $row, $session_id ) {
		if ( 'AWAITING_PAYMENT' !== $row->status ) {
			return $this->storage->get_request( $row->id ); // Already handled by the other path.
		}
		$stripe = infocoche_informes()->stripe;
		$ok     = $stripe->verify_paid( $row, $session_id );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		return $this->fulfill( $row->id, array( 'AWAITING_PAYMENT' ), true );
	}

	/**
	 * Claim the row and generate the report. Only the caller that wins the claim
	 * spends a credit; everyone else gets the row as it is.
	 *
	 * @param int   $id
	 * @param array $from Statuses this caller may claim from.
	 * @param bool  $paid Whether the customer already paid (changes the alerts).
	 * @return object Row after the attempt.
	 */
	public function fulfill( $id, array $from, $paid = false ) {
		if ( ! $this->storage->claim( $id, $from ) ) {
			return $this->storage->get_request( $id );
		}
		$row = $this->storage->get_request( $id );
		$now = current_time( 'mysql', true );
		if ( $paid && empty( $row->paid_at ) ) {
			$this->storage->update( $id, array( 'paid_at' => $now ) );
		}

		$res  = $this->api->request_report( $row->plate, array( 'wp_request' => (int) $row->id ) );
		$code = (int) $res['code'];
		$b64  = ( 200 === $code || 201 === $code ) ? $this->extract_pdf( $res['body'] ) : '';

		if ( ! $b64 ) {
			$message = ( 200 === $code || 201 === $code )
				? __( 'The response didn\'t include the PDF.', 'infocoche-informes' )
				: Infocoche_Informes_Api_Client::explain( $res );
			if ( 'pre' === $this->settings->get( 'environment' ) && ! preg_match( '/^000[0-9]BBB$/', $row->plate ) ) {
				$message .= ' ' . __( 'In test mode only the plates 0000BBB to 0009BBB work.', 'infocoche-informes' );
			}
			$this->storage->update( $id, array( 'status' => 'ERROR', 'stage' => 'dgt', 'http_code' => $code, 'message' => $message ) );
			$this->logger->error( 'Report failed', array( 'id' => $id, 'plate' => $row->plate, 'code' => $code, 'body' => $res['body'] ) );
			$n = Infocoche_Informes_Notify::get();
			if ( $n ) {
				$n->report_failed( $this->storage->get_request( $id ), $message, $paid );
				$n->report(
					'error',
					'report_failed',
					$message,
					array(
						'http'    => $code,
						'ic_code' => isset( $res['body']['IC_CODE'] ) ? (string) $res['body']['IC_CODE'] : '',
						'paid'    => (bool) $paid,
						'source'  => (string) $row->source,
					)
				);
			}
			$this->alert_owner_failure( $row, $message, $paid );
			do_action( 'infocoche_informes_after_request', $id, $res, array( 'plate' => $row->plate, 'paid' => $paid ) );
			return $this->storage->get_request( $id );
		}

		if ( 201 === $code ) {
			$this->api->spent_one(); // 200 = same report from the last 24 h, no credit spent.
		}
		$this->storage->update(
			$id,
			array(
				'stage'     => 'pdf',
				'http_code' => $code,
				'report_at' => current_time( 'mysql', true ),
				'message'   => 200 === $code ? __( 'Report already ordered in the last 24 h: no charge.', 'infocoche-informes' ) : '',
			)
		);
		// Kept in the private folder: the email attachment and the download link use it.
		$pdf_path = $this->storage->store_pdf_base64( $b64, $row->plate );
		$this->storage->update( $id, array( 'pdf_path' => $pdf_path ) );
		$row = $this->storage->get_request( $id );

		if ( $row->target_email && $pdf_path ) {
			$this->storage->update( $id, array( 'stage' => 'email' ) );
			if ( $this->email_customer( $row ) ) {
				$this->storage->update(
					$id,
					array(
						'emailed_at' => current_time( 'mysql', true ),
						'mail_info'  => $this->mail_via(),
					)
				);
			} else {
				// Shown in Peticiones (with "Reenviar email") and keeps the visitor's
				// page from claiming the email went out.
				$this->storage->update(
					$id,
					array(
						'message'   => self::MAIL_FAILED,
						'mail_info' => mb_substr( $this->last_mail_error, 0, 190 ),
					)
				);
			}
		}
		$this->storage->update(
			$id,
			array(
				'status' => $pdf_path ? 'OK' : 'ERROR',
				'stage'  => 'done',
			) + ( $pdf_path ? array() : array( 'message' => __( 'The PDF could not be saved on your server.', 'infocoche-informes' ) ) )
		);
		$row = $this->storage->get_request( $id );
		if ( 'OK' === $row->status && 'form' === $row->source ) {
			if ( $this->settings->get( 'notify_admin' ) ) {
				$this->notify_owner_sale( $row );
			}
			$n = Infocoche_Informes_Notify::get();
			if ( $n ) {
				$n->sale( $row );
			}
		}
		do_action( 'infocoche_informes_after_request', $id, $res, array( 'plate' => $row->plate, 'paid' => $paid ) );
		return $row;
	}

	/** Which mail server accepted the last email, in words for the owner. */
	public function mail_via() {
		$s = $this->settings;
		if ( $s->get( 'smtp_on' ) && $s->get( 'smtp_host' ) ) {
			return (string) $s->get( 'smtp_host' );
		}
		$plugin = Infocoche_Informes_Admin::smtp_plugin();
		return $plugin ? $plugin : 'wp_mail';
	}

	/** The SMTP status of a mail error ("550 5.1.1"), or '' if it has none. */
	public static function smtp_code( $error ) {
		if ( preg_match( '/\b([2-5][0-9]{2})(?:[ -]([2-5]\.[0-9]{1,3}\.[0-9]{1,3}))?\b/', (string) $error, $m ) ) {
			return isset( $m[2] ) && '' !== $m[2] ? $m[1] . ' ' . $m[2] : $m[1];
		}
		return '';
	}

	/** The API returns the PDF in report_base_64; older paths used other keys. */
	public function extract_pdf( $body ) {
		foreach ( array( 'report_base_64', 'pdf_base64', 'pdf_raw', 'pdf', 'base64' ) as $k ) {
			if ( ! empty( $body[ $k ] ) ) {
				return $body[ $k ];
			}
		}
		return '';
	}

	/* ------------------------------------------------------------------ */
	/* Download links                                                      */
	/* ------------------------------------------------------------------ */

	public function download_url( $row ) {
		return add_query_arg(
			array(
				'action' => 'infocoche_informes_download',
				't'      => $row->token,
			),
			admin_url( 'admin-ajax.php' )
		);
	}

	/** Link valid for DOWNLOAD_DAYS after the request, for whoever holds the token. */
	public function can_download( $row ) {
		if ( ! $row || 'OK' !== $row->status || empty( $row->pdf_path ) || ! file_exists( $row->pdf_path ) ) {
			return false;
		}
		return ( time() - strtotime( $row->created_at . ' UTC' ) ) < self::DOWNLOAD_DAYS * DAY_IN_SECONDS;
	}

	public static function send_pdf( $row ) {
		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: attachment; filename="informe-dgt-' . sanitize_file_name( $row->plate ) . '.pdf"' );
		header( 'Content-Length: ' . filesize( $row->pdf_path ) );
		readfile( $row->pdf_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- streams the PDF to the browser.
		exit;
	}

	/* ------------------------------------------------------------------ */
	/* Emails (from the site, with the site's name)                        */
	/* ------------------------------------------------------------------ */

	private function from_name() {
		$name = $this->settings->get( 'email_from_name' );
		return $name ? $name : $this->settings->brand();
	}

	/** Last wp_mail error, for the "send a test" button and the request log. */
	private $last_mail_error = '';
	/** Its SMTP status ("550 5.1.1"), the only part of it reported to Info Coche. */
	private $last_smtp_code = '';

	public function last_mail_error() {
		return $this->last_mail_error;
	}

	/**
	 * Plain-words cause of the last failed send. The SMTP error alone ("Failed
	 * to connect") hides the usual culprit: many hosts and VPS block outgoing
	 * mail ports by default, so we probe the ports to tell them apart.
	 */
	public function mail_hint() {
		$err = strtolower( $this->last_mail_error );
		$s   = $this->settings;
		if ( ! $s->get( 'smtp_on' ) || ! $s->get( 'smtp_host' ) ) {
			return __( 'Your site sends with the host\'s mail, which is often inactive or ends up in spam. Turn on «Send the reports with my own mail server» or install an SMTP plugin.', 'infocoche-informes' );
		}
		if ( false !== strpos( $err, 'authenticat' ) || false !== strpos( $err, 'autentica' ) ) {
			return __( 'The mail server rejects the username or password. The username is usually the full email.', 'infocoche-informes' );
		}
		if ( false === strpos( $err, 'connect' ) && false === strpos( $err, 'conectar' ) ) {
			return '';
		}
		$host   = $s->get( 'smtp_host' );
		$port   = (int) $s->get( 'smtp_port' );
		$secure = $s->get( 'smtp_secure' );
		if ( gethostbyname( $host ) === $host ) {
			/* translators: %s SMTP host */
			return sprintf( __( 'The server %s doesn\'t exist. Check the name (for example smtp.ionos.es or smtp.gmail.com).', 'infocoche-informes' ), $host );
		}
		$open = array();
		foreach ( array_unique( array( $port, 587, 465 ) ) as $p ) {
			if ( self::port_open( $host, $p ) ) {
				$open[] = $p;
			}
		}
		if ( in_array( $port, $open, true ) ) {
			if ( ( 465 === $port && 'ssl' !== $secure ) || ( 587 === $port && 'ssl' === $secure ) ) {
				return __( 'Port and encryption don\'t match: use 587 with TLS or 465 with SSL.', 'infocoche-informes' );
			}
			return '';
		}
		if ( $open ) {
			/* translators: 1: host, 2: configured port, 3: working port */
			return sprintf( __( 'Your site can\'t reach %1$s on port %2$d, but it can on %3$d. Change the port (587 with TLS, 465 with SSL).', 'infocoche-informes' ), $host, $port, $open[0] );
		}
		/* translators: %s SMTP host */
		return sprintf( __( 'Your site can\'t connect to %s: the mail ports (587 and 465) are closed on your server. Many hosts and VPS block outgoing mail by default. Ask your provider to unblock outgoing SMTP and try again.', 'infocoche-informes' ), $host );
	}

	private static function port_open( $host, $port ) {
		$fp = @fsockopen( $host, $port, $errno, $errstr, 5 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions.file_system_operations_fsockopen -- a network probe of the mail server, not a file.
		if ( $fp ) {
			fclose( $fp ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			return true;
		}
		return false;
	}

	/**
	 * The email shell: brand header (logo or name), title, paragraphs, button,
	 * footer. Inline styles only, so it survives Gmail and Outlook.
	 */
	public function html_email( $title, $paragraphs, $button = null ) {
		$color  = $this->settings->get( 'primary_color' );
		$color  = $color ? $color : '#007a6a';
		$brand  = esc_html( $this->settings->brand() );
		$logo   = $this->settings->logo_url();
		$header = $logo
			? '<img src="' . esc_url( $logo ) . '" alt="' . $brand . '" style="max-height:48px;max-width:220px;display:block;border:0;">'
			: $brand;
		$body = '';
		foreach ( $paragraphs as $p ) {
			$body .= '<p style="margin:0 0 14px;font-size:15px;line-height:1.55;color:#1f2933;">' . $p . '</p>';
		}
		if ( $button ) {
			$body .= '<p style="margin:22px 0;"><a href="' . esc_url( $button['url'] ) . '" style="background:' . esc_attr( $color ) . ';color:#fff;text-decoration:none;padding:12px 20px;border-radius:6px;font-weight:600;display:inline-block;">' . esc_html( $button['label'] ) . '</a></p>';
		}
		$footer = $this->settings->get( 'email_footer' );
		$footer = $footer ? nl2br( esc_html( $footer ) ) : esc_html( home_url() );
		$head_style = $logo
			? 'background:#ffffff;padding:18px 24px;border-bottom:3px solid ' . esc_attr( $color ) . ';'
			: 'background:' . esc_attr( $color ) . ';color:#fff;padding:18px 24px;font-size:17px;font-weight:700;';
		return '<!doctype html><html><body style="margin:0;background:#f4f6f8;font-family:-apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif;">'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:28px 12px;">'
			. '<table role="presentation" width="560" cellpadding="0" cellspacing="0" style="max-width:560px;width:100%;background:#fff;border-radius:10px;overflow:hidden;border:1px solid #e3e8ee;">'
			. '<tr><td style="' . $head_style . '">' . $header . '</td></tr>'
			. '<tr><td style="padding:26px 24px 10px;"><h1 style="margin:0 0 16px;font-size:20px;color:#111;">' . esc_html( $title ) . '</h1>' . $body . '</td></tr>'
			. '<tr><td style="padding:14px 24px 22px;font-size:12px;line-height:1.5;color:#7b8794;border-top:1px solid #eef1f4;">' . $footer . '</td></tr>'
			. '</table></td></tr></table></body></html>';
	}

	/**
	 * Send one email with the brand's sender and, if set, its own SMTP. The
	 * filters are added just for this call, so the rest of the site's mail
	 * (and any SMTP plugin it uses) is untouched.
	 */
	public function mail( $to, $subject, $html, $attachments = array() ) {
		$s         = $this->settings;
		$from_name = $this->from_name();
		$from      = $s->get( 'email_from' );
		$headers   = array( 'Content-Type: text/html; charset=UTF-8' );
		if ( $s->get( 'reply_to' ) ) {
			$headers[] = 'Reply-To: ' . $from_name . ' <' . $s->get( 'reply_to' ) . '>';
		}
		$hooks = array(
			array( 'wp_mail_from_name', function () use ( $from_name ) {
				return $from_name;
			} ),
		);
		if ( $from ) {
			$hooks[] = array( 'wp_mail_from', function () use ( $from ) {
				return $from;
			} );
		}
		foreach ( $hooks as $h ) {
			add_filter( $h[0], $h[1], 999 );
		}
		// The logo travels inside the email (cid:), so it shows even when the
		// site is private (PRE), offline for Gmail's image proxy or blocked.
		$embed = null;
		$logo  = $s->logo_url();
		$file  = $logo ? self::local_path( $logo ) : '';
		if ( $file && false !== strpos( $html, $logo ) ) {
			$html  = str_replace( esc_url( $logo ), 'cid:ic-logo', $html );
			$html  = str_replace( $logo, 'cid:ic-logo', $html );
			$embed = function ( $phpmailer ) use ( $file ) {
				$phpmailer->addEmbeddedImage( $file, 'ic-logo', basename( $file ) );
			};
			add_action( 'phpmailer_init', $embed, 1000 );
		}
		$smtp   = null;
		$mailer = null;
		$saved  = array();
		if ( $s->get( 'smtp_on' ) && $s->get( 'smtp_host' ) ) {
			$cfg  = array(
				'host'   => $s->get( 'smtp_host' ),
				'port'   => (int) $s->get( 'smtp_port' ),
				'secure' => $s->get( 'smtp_secure' ),
				'user'   => $s->get( 'smtp_user' ),
				'pass'   => $s->smtp_password(),
				'from'   => $from,
				'name'   => $from_name,
			);
			// wp_mail() reuses one PHPMailer for the whole request, so whatever we
			// set here would stay for the site's next emails. Remember the values
			// we change and put them back right after our email (see below).
			$smtp = function ( $phpmailer ) use ( $cfg, &$mailer, &$saved ) {
				$mailer = $phpmailer;
				$saved  = array();
				foreach ( self::SMTP_PROPS as $prop ) {
					$saved[ $prop ] = $phpmailer->$prop;
				}
				$phpmailer->isSMTP();
				$phpmailer->Host       = $cfg['host'];
				$phpmailer->Port       = $cfg['port'];
				$phpmailer->SMTPSecure = $cfg['secure'];
				$phpmailer->SMTPAutoTLS = ( '' !== $cfg['secure'] );
				$phpmailer->SMTPAuth   = '' !== $cfg['user'];
				$phpmailer->Username   = $cfg['user'];
				$phpmailer->Password   = $cfg['pass'];
				$phpmailer->Timeout    = 20;
				if ( $cfg['from'] ) {
					$phpmailer->setFrom( $cfg['from'], $cfg['name'], false );
				}
			};
			add_action( 'phpmailer_init', $smtp, 999 );
		}
		$this->last_mail_error = '';
		$this->last_smtp_code  = '';
		$catch = function ( $error ) {
			$this->last_mail_error = $error->get_error_message();
			if ( '' === $this->last_smtp_code ) {
				$this->last_smtp_code = self::smtp_code( $this->last_mail_error );
			}
		};
		add_action( 'wp_mail_failed', $catch );
		// The server's refusal code ("550 5.1.1") is read from PHPMailer's
		// conversation, only during this send; its old settings are put back.
		$listen = null;
		$heard  = null;
		$listen = function ( $phpmailer ) use ( &$heard ) {
			$heard = array( $phpmailer, $phpmailer->SMTPDebug, $phpmailer->Debugoutput );
			if ( 'smtp' !== $phpmailer->Mailer || $phpmailer->SMTPDebug ) {
				return;
			}
			$phpmailer->SMTPDebug   = 2;
			$phpmailer->Debugoutput = function ( $line ) {
				if ( '' === $this->last_smtp_code && preg_match( '/SERVER -> CLIENT: ([45][0-9]{2})(?:[ -]([45]\.[0-9]{1,3}\.[0-9]{1,3}))?/', (string) $line, $m ) ) {
					$this->last_smtp_code = isset( $m[2] ) && '' !== $m[2] ? $m[1] . ' ' . $m[2] : $m[1];
				}
			};
		};
		add_action( 'phpmailer_init', $listen, PHP_INT_MAX );

		$sent = wp_mail( $to, $subject, $html, $headers, $attachments );

		remove_action( 'wp_mail_failed', $catch );
		remove_action( 'phpmailer_init', $listen, PHP_INT_MAX );
		if ( $heard ) {
			$heard[0]->SMTPDebug   = $heard[1];
			$heard[0]->Debugoutput = $heard[2];
		}
		if ( $embed ) {
			remove_action( 'phpmailer_init', $embed, 1000 );
		}
		if ( $smtp ) {
			remove_action( 'phpmailer_init', $smtp, 999 );
			if ( $mailer && $saved ) {
				foreach ( $saved as $prop => $value ) {
					$mailer->$prop = $value;
				}
			}
		}
		foreach ( $hooks as $h ) {
			remove_filter( $h[0], $h[1], 999 );
		}
		if ( ! $sent ) {
			$this->logger->error( 'Email not sent', array( 'to' => $to, 'subject' => $subject, 'error' => $this->last_mail_error ) );
			$n = Infocoche_Informes_Notify::get();
			if ( $n ) {
				$n->error( 'mail_failed', $this->last_mail_error ? $this->last_mail_error : 'wp_mail returned false', array( 'via' => $this->mail_via(), 'smtp' => $this->last_smtp_code ) );
			}
		}
		update_option(
			self::MAIL_STATUS,
			array(
				'ok'    => (bool) $sent,
				'at'    => time(),
				'to'    => is_array( $to ) ? implode( ', ', $to ) : (string) $to,
				'error' => $sent ? '' : $this->last_mail_error,
				'via'   => $this->mail_via(),
			),
			false
		);
		return $sent;
	}

	/** A file in uploads for its URL ('' when it is not ours or missing). */
	private static function local_path( $url ) {
		$up   = wp_upload_dir( null, false );
		$base = set_url_scheme( $up['baseurl'] );
		$url  = set_url_scheme( $url );
		if ( 0 !== strpos( $url, $base ) ) {
			return '';
		}
		$path = $up['basedir'] . substr( $url, strlen( $base ) );
		return file_exists( $path ) ? $path : '';
	}

	/** Fill {matricula} {marca} {dias} in the owner's copy. */
	private function fill( $text, $plate, $html, $name = '' ) {
		$map = array(
			'{cliente}'   => $html ? esc_html( $name ) : $name,
			'{matricula}' => $html ? '<strong>' . esc_html( $plate ) . '</strong>' : $plate,
			'{marca}'     => $html ? esc_html( $this->settings->brand() ) : $this->settings->brand(),
			'{dias}'      => (string) self::DOWNLOAD_DAYS,
		);
		$out = strtr( $html ? esc_html( $text ) : $text, $map );
		// Without a name, "Hola {cliente}:" must read "Hola:", not "Hola :".
		$out = preg_replace( '/[ \t]+([,.:;!?])/u', '$1', $out );
		// "Buenos días, {cliente}:" without a name reads "Buenos días:".
		return preg_replace( '/,([.:;!?])/u', '$1', $out );
	}

	/** Customer email (subject, html) for a plate. Also used by the preview. */
	public function customer_email( $plate, $download_url, $name = '' ) {
		$s       = $this->settings;
		$subject = $this->fill( $s->get( 'email_subject' ) ? $s->get( 'email_subject' ) : Infocoche_Informes_Plugin::defaults()['email_subject'], $plate, false, $name );
		$body    = $s->get( 'email_body' ) ? $s->get( 'email_body' ) : Infocoche_Informes_Plugin::defaults()['email_body'];
		$paras   = array();
		foreach ( preg_split( "/\n\s*\n/", trim( $body ) ) as $block ) {
			$paras[] = nl2br( $this->fill( trim( $block ), $plate, true, $name ) );
		}
		$html = $this->html_email(
			/* translators: %s plate */
			sprintf( __( 'DGT report for %s', 'infocoche-informes' ), $plate ),
			$paras,
			array(
				'url'   => $download_url,
				'label' => __( 'Download the report', 'infocoche-informes' ),
			)
		);
		return array( $subject, $html );
	}

	public function email_customer( $row ) {
		list( $subject, $html ) = $this->customer_email( $row->plate, $this->download_url( $row ), isset( $row->customer_name ) ? (string) $row->customer_name : '' );
		return $this->mail( $row->target_email, $subject, $html, array( $row->pdf_path ) );
	}

	private function admin_link( $status = '' ) {
		return admin_url( 'admin.php?page=infocoche-informes-requests' . ( $status ? '&status=' . $status : '' ) );
	}

	private function notify_owner_sale( $row ) {
		$amount = $row->amount_cents ? ' · ' . self::money( $row->amount_cents ) : '';
		/* translators: 1: plate, 2: amount */
		$subject = sprintf( __( 'Report sold: %1$s%2$s', 'infocoche-informes' ), $row->plate, $amount );
		$html    = $this->html_email(
			__( 'New report delivered', 'infocoche-informes' ),
			array(
				/* translators: 1: plate, 2: email */
				sprintf( __( 'Plate <strong>%1$s</strong>, sent to %2$s.', 'infocoche-informes' ), esc_html( $row->plate ), esc_html( $row->target_email ? $row->target_email : '—' ) ),
			),
			array(
				'url'   => $this->admin_link(),
				'label' => __( 'See requests', 'infocoche-informes' ),
			)
		);
		$this->mail( get_option( 'admin_email' ), $subject, $html );
	}

	/** Always sent: a failure after the customer paid needs a human. */
	/**
	 * Always sent to the site owner: a report could not be made. Who asked,
	 * whether they paid, why, what to do, and a link straight to the request.
	 */
	private function alert_owner_failure( $row, $message, $paid ) {
		$subject = $paid
			/* translators: %s plate */
			? sprintf( __( 'Paid and no report: %s', 'infocoche-informes' ), $row->plate )
			/* translators: %s plate */
			: sprintf( __( 'Could not generate the report %s', 'infocoche-informes' ), $row->plate );
		/* translators: %s plate */
		$paras = array( sprintf( __( 'Plate: <strong>%s</strong>', 'infocoche-informes' ), esc_html( $row->plate ) ) );
		if ( $row->target_email ) {
			/* translators: %s email */
			$paras[] = sprintf( __( 'Customer: %s', 'infocoche-informes' ), esc_html( trim( $row->customer_name . ' ' . $row->target_email ) ) );
		}
		/* translators: %s reason */
		$paras[] = sprintf( __( 'Reason: %s', 'infocoche-informes' ), esc_html( $message ) );
		$paras[] = $paid
			/* translators: %s money */
			? sprintf( __( 'The customer has already paid %s and sees on your site that we\'ll email it. Press <strong>Retry</strong> as soon as possible (the same plate within 24 hours doesn\'t use another credit). If it can\'t be done, refund them in Stripe.', 'infocoche-informes' ), esc_html( self::money( (int) $row->amount_cents ) ) )
			: __( 'Nothing was charged. You can retry it from the request.', 'infocoche-informes' );
		$this->mail(
			get_option( 'admin_email' ),
			$subject,
			$this->html_email(
				$subject,
				$paras,
				array(
					'url'   => admin_url( 'admin.php?page=infocoche-informes-requests&id=' . (int) $row->id ),
					'label' => __( 'Open the request', 'infocoche-informes' ),
				)
			)
		);
	}

	/** Monday morning: last week's sales, if the owner asked for it. */
	public function weekly_summary() {
		if ( ! $this->settings->get( 'weekly_summary' ) ) {
			return;
		}
		$since = gmdate( 'Y-m-d H:i:s', time() - WEEK_IN_SECONDS );
		$sum   = $this->storage->summary_since( $since );
		$paras = array(
			/* translators: %d reports */
			sprintf( _n( '%d report delivered.', '%d reports delivered.', $sum['reports'], 'infocoche-informes' ), $sum['reports'] ),
		);
		if ( $sum['cents'] ) {
			/* translators: 1: money, 2: payments */
			$paras[] = sprintf( __( '%1$s collected by card in %2$d payments.', 'infocoche-informes' ), self::money( $sum['cents'] ), $sum['payments'] );
		}
		$balance = $this->api->balance();
		if ( null !== $balance ) {
			/* translators: %d credits */
			$paras[] = sprintf( __( 'You have %d credits left.', 'infocoche-informes' ), $balance );
		}
		$this->mail(
			get_option( 'admin_email' ),
			__( 'Your weekly reports summary', 'infocoche-informes' ),
			$this->html_email(
				__( 'Your week', 'infocoche-informes' ),
				$paras,
				array(
					'url'   => admin_url( 'admin.php?page=infocoche-informes-stats' ),
					'label' => __( 'See statistics', 'infocoche-informes' ),
				)
			)
		);
	}

	public static function money( $cents ) {
		return number_format_i18n( $cents / 100, 2 ) . ' €';
	}
}
