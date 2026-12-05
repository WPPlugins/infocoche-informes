<?php
/**
 * Front end: [infocoche_informe] renders the plate form (the block uses the same
 * renderer). What the submit does depends on the payment mode:
 *
 *   stripe -> row AWAITING_PAYMENT, redirect to Stripe Checkout; on return the
 *             page confirms the payment and shows the download (polling if the
 *             webhook got there first).
 *   manual -> row PENDING, nothing spent; the owner generates it from the admin.
 *   free   -> generated at once, only for logged-in users.
 *
 * The API key and the Stripe key never reach the browser.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Infocoche_Informes_Shortcode {

	const THROTTLE_MAX    = 10; // submissions per IP per hour
	const THROTTLE_WINDOW = HOUR_IN_SECONDS;
	// Whole-site caps per hour, whatever the IPs: many IPs (or one proxy IP
	// shared by everyone) must not flood the owner's inbox or Stripe.
	const GLOBAL_PENDING_MAX  = 30;
	const GLOBAL_CHECKOUT_MAX = 60;
	// Owner emails about new requests per hour; the rest wait in Peticiones.
	const PENDING_EMAILS_MAX = 10;

	/** @var Infocoche_Informes_Plugin */
	private $p;

	/** Rendering inside the admin preview: show the form whatever the setup. */
	public $preview = false;

	public function __construct( $plugin ) {
		$this->p = $plugin;
	}

	public function register() {
		add_shortcode( 'infocoche_informe', array( $this, 'render' ) );
		add_shortcode( 'infocoche_precio', array( $this, 'render_price' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'assets' ) );
		foreach ( array( 'request', 'confirm', 'status', 'download' ) as $a ) {
			add_action( 'wp_ajax_infocoche_informes_' . $a, array( $this, 'ajax_' . $a ) );
			add_action( 'wp_ajax_nopriv_infocoche_informes_' . $a, array( $this, 'ajax_' . $a ) );
		}
	}

	public function assets() {
		wp_register_style( 'infocoche-informes', INFOCOCHE_INFORMES_URL . 'assets/css/form.css', array(), INFOCOCHE_INFORMES_VERSION );
		wp_register_script( 'infocoche-informes', INFOCOCHE_INFORMES_URL . 'assets/js/form.js', array(), INFOCOCHE_INFORMES_VERSION, true );
		wp_localize_script(
			'infocoche-informes',
			'InfococheInformes',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'i18n'    => array(
					'working'    => __( 'Generating the report…', 'infocoche-informes' ),
					'redirect'   => __( 'Taking you to the secure payment…', 'infocoche-informes' ),
					'confirming' => __( 'Payment received. Generating your report…', 'infocoche-informes' ),
					'error'      => __( 'It could not be completed. Please try again in a few minutes.', 'infocoche-informes' ),
					'download'   => __( 'Download report (PDF)', 'infocoche-informes' ),
					'plate'      => __( 'Enter a valid plate.', 'infocoche-informes' ),
				),
			)
		);
	}

	private function mode() {
		$mode = $this->p->settings->get( 'payment_mode' );
		if ( $this->preview ) {
			return $mode;
		}
		if ( 'stripe' === $mode && ! $this->p->settings->stripe_ready() ) {
			return 'unconfigured';
		}
		return $mode;
	}

	private function default_button( $mode ) {
		if ( 'stripe' === $mode ) {
			/* translators: %s price */
			return sprintf( __( 'Pay %s and get the report', 'infocoche-informes' ), Infocoche_Informes_Fulfillment::money( $this->p->settings->price_cents() ) );
		}
		if ( 'manual' === $mode ) {
			return __( 'Ask for the report', 'infocoche-informes' );
		}
		return __( 'Get report', 'infocoche-informes' );
	}

	/**
	 * [infocoche_precio] for content pages: tipo="total" (default), "informe"
	 * (total minus the DGT fee) or "tasa". Always the settings' numbers, so a
	 * price change updates every page.
	 */
	public function render_price( $atts ) {
		$atts  = shortcode_atts( array( 'tipo' => 'total' ), $atts, 'infocoche_precio' );
		$s     = $this->p->settings;
		$cents = $s->price_cents();
		if ( 'tasa' === $atts['tipo'] ) {
			$cents = $s->fee_cents();
		} elseif ( 'informe' === $atts['tipo'] ) {
			$cents = max( 0, $cents - $s->fee_cents() );
		}
		return $cents ? esc_html( Infocoche_Informes_Fulfillment::money( $cents ) ) : '';
	}

	/** off | optional | required */
	private static function level( $v, $default ) {
		return in_array( $v, array( 'off', 'optional', 'required' ), true ) ? $v : $default;
	}

	/**
	 * What this form asks for. The settings give the defaults; each block or
	 * shortcode may override them (nombre, dni, telefono, factura, desglose).
	 */
	public function form_config( array $atts = array() ) {
		$s = $this->p->settings;
		$g = function ( $k ) use ( $atts ) {
			return isset( $atts[ $k ] ) ? strtolower( (string) $atts[ $k ] ) : '';
		};
		$display = $g( 'desglose' );
		return array(
			'name'    => self::level( $g( 'nombre' ), self::level( $s->get( 'field_name' ), 'optional' ) ),
			'dni'     => self::level( $g( 'dni' ), self::level( $s->get( 'field_dni' ), 'off' ) ),
			'phone'   => self::level( $g( 'telefono' ), self::level( $s->get( 'field_phone' ), 'off' ) ),
			'invoice' => self::level( $g( 'factura' ), self::level( $s->get( 'field_invoice' ), 'off' ) ),
			'display' => in_array( $display, array( 'total', 'split', 'full' ), true ) ? $display : ( in_array( $s->get( 'price_display' ), array( 'split', 'full' ), true ) ? $s->get( 'price_display' ) : 'total' ),
		);
	}

	/** The config travels with the form, signed, so the server knows what is required. */
	private static function sign( array $cfg ) {
		$raw = base64_encode( wp_json_encode( $cfg ) );
		return array( $raw, wp_hash( 'ic_form|' . $raw ) );
	}

	private function config_from_post() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- signed config, public form.
		$raw = isset( $_POST['ic_cfg'] ) ? sanitize_text_field( wp_unslash( $_POST['ic_cfg'] ) ) : '';
		$sig = isset( $_POST['ic_sig'] ) ? sanitize_text_field( wp_unslash( $_POST['ic_sig'] ) ) : '';
		// phpcs:enable
		if ( $raw && $sig && hash_equals( wp_hash( 'ic_form|' . $raw ), $sig ) ) {
			$cfg = json_decode( base64_decode( $raw ), true );
			if ( is_array( $cfg ) ) {
				return $this->form_config(
					array(
						'nombre'   => isset( $cfg['name'] ) ? $cfg['name'] : '',
						'dni'      => isset( $cfg['dni'] ) ? $cfg['dni'] : '',
						'telefono' => isset( $cfg['phone'] ) ? $cfg['phone'] : '',
						'factura'  => isset( $cfg['invoice'] ) ? $cfg['invoice'] : '',
						'desglose' => isset( $cfg['display'] ) ? $cfg['display'] : '',
					)
				);
			}
		}
		return $this->form_config();
	}

	/** Spanish DNI, NIE or company NIF (CIF), with the control character. */
	public static function valid_nif( $v ) {
		$v = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) $v ) );
		$letters = 'TRWAGMYFPDXBNJZSQVHLCKE';
		if ( preg_match( '/^(\d{8})([A-Z])$/', $v, $m ) ) {
			return $letters[ (int) $m[1] % 23 ] === $m[2];
		}
		if ( preg_match( '/^([XYZ])(\d{7})([A-Z])$/', $v, $m ) ) {
			$n = (int) ( strpos( 'XYZ', $m[1] ) . $m[2] );
			return $letters[ $n % 23 ] === $m[3];
		}
		if ( preg_match( '/^([ABCDEFGHJNPQRSUVW])(\d{7})([0-9A-J])$/', $v, $m ) ) {
			$sum = 0;
			for ( $i = 0; $i < 7; $i++ ) {
				$d = (int) $m[2][ $i ];
				if ( 0 === $i % 2 ) {
					$d *= 2;
					$d  = $d > 9 ? $d - 9 : $d;
				}
				$sum += $d;
			}
			$c = ( 10 - $sum % 10 ) % 10;
			return $m[3] === (string) $c || $m[3] === 'JABCDEFGHI'[ $c ];
		}
		return false;
	}

	/**
	 * What the public form's own HTML may contain when it is echoed (its fields
	 * and the admin preview of the whole form), for wp_kses().
	 */
	public static function allowed_html() {
		static $allowed = null;
		if ( null !== $allowed ) {
			return $allowed;
		}
		$common  = array(
			'class'       => true,
			'id'          => true,
			'style'       => true,
			'role'        => true,
			'title'       => true,
			'hidden'      => true,
			'aria-label'  => true,
			'aria-hidden' => true,
			'aria-live'   => true,
			'aria-describedby' => true,
			'data-*'      => true,
		);
		$field   = array(
			'type'           => true,
			'name'           => true,
			'value'          => true,
			'placeholder'    => true,
			'required'       => true,
			'checked'        => true,
			'disabled'       => true,
			'readonly'       => true,
			'autocomplete'   => true,
			'autocapitalize' => true,
			'maxlength'      => true,
			'minlength'      => true,
			'pattern'        => true,
			'inputmode'      => true,
			'spellcheck'     => true,
			'for'            => true,
		);
		$allowed = array_merge(
			wp_kses_allowed_html( 'post' ),
			array(
				'form'     => array_merge( $common, array( 'method' => true, 'action' => true, 'novalidate' => true ) ),
				'input'    => array_merge( $common, $field ),
				'select'   => array_merge( $common, $field ),
				'option'   => array_merge( $common, array( 'value' => true, 'selected' => true ) ),
				'textarea' => array_merge( $common, $field, array( 'rows' => true ) ),
				'label'    => array_merge( $common, array( 'for' => true ) ),
				'button'   => array_merge( $common, array( 'type' => true, 'name' => true, 'value' => true, 'disabled' => true ) ),
				'span'     => $common,
				'div'      => $common,
				'p'        => $common,
				'svg'      => array( 'class' => true, 'aria-hidden' => true, 'focusable' => true, 'fill' => true, 'width' => true, 'height' => true, 'viewbox' => true, 'xmlns' => true, 'role' => true ),
				'path'     => array( 'd' => true, 'fill' => true ),
			)
		);
		return $allowed;
	}

	private static function field( $type, $name, $label, $level, $attrs = '' ) {
		if ( 'off' === $level ) {
			return '';
		}
		$req = 'required' === $level;
		return '<label class="ic-label">' . esc_html( $label ) . ( $req ? '' : ' <span class="ic-optional">' . esc_html__( '(optional)', 'infocoche-informes' ) . '</span>' )
			. '<input type="' . esc_attr( $type ) . '" name="' . esc_attr( $name ) . '" class="ic-' . esc_attr( $name ) . '" ' . ( $req ? 'required ' : '' ) . $attrs . ' /></label>';
	}

	/**
	 * Render the form, or the result panel when coming back from Stripe.
	 *
	 * Attributes: title, intro, label (button text), color (button), text_color
	 * (button text), matricula (pre-filled plate), nombre, dni, telefono,
	 * factura (off|optional|required) and desglose (total|split).
	 */
	public function render( $atts ) {
		// Not connected yet: the form would have nowhere to send the plate, and
		// nothing may be sent before the owner connects an account. Visitors see
		// nothing; whoever can fix it sees how.
		if ( ! $this->p->api->has_key() && empty( $this->preview ) ) {
			if ( current_user_can( 'manage_options' ) ) {
				return '<p class="ic-informes-inactive">' . esc_html__( 'This report form is not active yet: connect your Info Coche account in Info Coche › Settings.', 'infocoche-informes' ) . '</p>';
			}
			return '';
		}
		$s    = $this->p->settings;
		$raw  = is_array( $atts ) ? $atts : array();
		$atts = shortcode_atts(
			array(
				'color'      => $s->get( 'primary_color' ),
				'text_color' => $s->get( 'button_text_color' ),
				'title'      => $s->get( 'form_title' ),
				'intro'      => $s->get( 'intro_text' ),
				'label'      => $s->get( 'button_label' ),
				'matricula'  => '',
				'nombre'     => '',
				'dni'        => '',
				'telefono'   => '',
				'factura'    => '',
				'desglose'   => '',
			),
			$raw,
			'infocoche_informe'
		);
		wp_enqueue_style( 'infocoche-informes' );
		wp_enqueue_script( 'infocoche-informes' );

		$mode  = $this->mode();
		$cfg   = $this->form_config( $atts );
		$color = sanitize_hex_color( $atts['color'] );
		$color = $color ? $color : '#007a6a';
		$text  = sanitize_hex_color( $atts['text_color'] );
		$text  = $text ? $text : '#ffffff';
		$style = '--ic-color:' . $color . ';--ic-btn-text:' . $text . ';';

		// Coming back from Stripe.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only, verified against Stripe.
		$return = isset( $_GET['ic_return'] ) ? sanitize_text_field( wp_unslash( $_GET['ic_return'] ) ) : '';
		$cancel = isset( $_GET['ic_cancel'] ) ? sanitize_text_field( wp_unslash( $_GET['ic_cancel'] ) ) : '';
		$sess   = isset( $_GET['session_id'] ) ? sanitize_text_field( wp_unslash( $_GET['session_id'] ) ) : '';
		// phpcs:enable
		if ( $return && ! $this->preview ) {
			ob_start();
			?>
			<div class="ic-card ic-return" style="<?php echo esc_attr( $style ); ?>" data-token="<?php echo esc_attr( $return ); ?>" data-session="<?php echo esc_attr( $sess ); ?>">
				<div class="ic-spinner" aria-hidden="true"></div>
				<p class="ic-result" role="status" aria-live="polite"><?php esc_html_e( 'Checking the payment…', 'infocoche-informes' ); ?></p>
			</div>
			<?php
			return ob_get_clean();
		}

		$notice = '';
		if ( $cancel ) {
			$row = $this->p->storage->get_by_token( $cancel );
			if ( $row && 'AWAITING_PAYMENT' === $row->status ) {
				$this->p->storage->update( $row->id, array( 'status' => 'CANCELLED' ) );
			}
			$notice = __( 'Payment cancelled. You haven\'t been charged.', 'infocoche-informes' );
		}

		if ( 'unconfigured' === $mode ) {
			if ( current_user_can( Infocoche_Informes_Caps::SALES ) ) {
				return '<div class="ic-card"><p>' . esc_html__( 'Card payments (Stripe and price) still need setting up in Info Coche › Sell on your site. Only you see this notice.', 'infocoche-informes' ) . '</p></div>';
			}
			return '';
		}

		$needs_login = ( 'free' === $mode && ! is_user_logged_in() && ! $this->preview );
		$label       = $atts['label'] ? $atts['label'] : $this->default_button( $mode );
		$label       = str_replace( '{precio}', Infocoche_Informes_Fulfillment::money( $s->price_cents() ), $label );
		$email_req   = ( 'free' !== $mode );
		$terms       = $s->get( 'terms_url' );
		$plate       = strtoupper( preg_replace( '/[^A-Za-z0-9 ]/', '', (string) $atts['matricula'] ) );
		list( $cfg_raw, $cfg_sig ) = self::sign( $cfg );
		$uid = wp_unique_id( 'ic-' );

		ob_start();
		?>
		<form class="ic-card ic-informes-form" style="<?php echo esc_attr( $style ); ?>" novalidate>
			<input type="hidden" name="ic_cfg" value="<?php echo esc_attr( $cfg_raw ); ?>">
			<input type="hidden" name="ic_sig" value="<?php echo esc_attr( $cfg_sig ); ?>">
			<?php if ( $atts['title'] ) : ?>
				<h3 class="ic-title"><?php echo esc_html( $atts['title'] ); ?></h3>
			<?php endif; ?>
			<?php if ( $atts['intro'] ) : ?>
				<p class="ic-intro"><?php echo esc_html( $atts['intro'] ); ?></p>
			<?php endif; ?>
			<?php if ( $notice ) : ?>
				<p class="ic-notice"><?php echo esc_html( $notice ); ?></p>
			<?php endif; ?>

			<?php if ( $needs_login ) : ?>
				<p class="ic-notice"><?php esc_html_e( 'Sign in to request reports.', 'infocoche-informes' ); ?>
					<a href="<?php echo esc_url( wp_login_url( get_permalink() ) ); ?>"><?php esc_html_e( 'Sign in', 'infocoche-informes' ); ?></a></p>
			<?php else : ?>
				<label class="ic-label" for="<?php echo esc_attr( $uid ); ?>-plate"><?php esc_html_e( 'Plate', 'infocoche-informes' ); ?></label>
				<div class="ic-plate-wrap">
					<span class="ic-plate-eu" aria-hidden="true"><span class="ic-plate-stars"></span>E</span>
					<input type="text" id="<?php echo esc_attr( $uid ); ?>-plate" name="plate" class="ic-plate" maxlength="10" autocomplete="off" autocapitalize="characters" spellcheck="false"
						placeholder="<?php echo $s->is_test() ? '0000 BBB' : '1234 BCD'; ?>" value="<?php echo esc_attr( $plate ); ?>" required />
				</div>
				<?php if ( $s->is_test() ) : ?>
					<p class="ic-testnote"><?php esc_html_e( 'Test site: use a sample plate, 0000BBB to 0009BBB.', 'infocoche-informes' ); ?></p>
				<?php endif; ?>

				<?php
				echo wp_kses( self::field( 'text', 'name', __( 'Full name', 'infocoche-informes' ), $cfg['name'], 'autocomplete="name" maxlength="120"' ), self::allowed_html() );
				echo wp_kses( self::field( 'text', 'dni', __( 'DNI or NIE (ID number)', 'infocoche-informes' ), $cfg['dni'], 'autocomplete="off" maxlength="12" autocapitalize="characters"' ), self::allowed_html() );
				?>
				<label class="ic-label"><?php echo $email_req ? esc_html__( 'Email to receive the report', 'infocoche-informes' ) : esc_html__( 'Email (optional)', 'infocoche-informes' ); ?>
					<input type="email" name="email" class="ic-email" autocomplete="email" placeholder="tu@email.com" <?php echo $email_req ? 'required' : ''; ?> />
				</label>
				<?php echo wp_kses( self::field( 'tel', 'phone', __( 'Phone', 'infocoche-informes' ), $cfg['phone'], 'autocomplete="tel" maxlength="30"' ), self::allowed_html() ); ?>

				<?php if ( 'off' !== $cfg['invoice'] ) : ?>
					<?php if ( 'optional' === $cfg['invoice'] ) : ?>
						<label class="ic-check"><input type="checkbox" name="invoice" value="1" class="ic-invoice-toggle" /> <span><?php esc_html_e( 'I want an invoice in the name of a company or self-employed person', 'infocoche-informes' ); ?></span></label>
					<?php else : ?>
						<input type="hidden" name="invoice" value="1" />
					<?php endif; ?>
					<fieldset class="ic-billing" <?php echo 'optional' === $cfg['invoice'] ? 'hidden' : ''; ?>>
						<legend><?php esc_html_e( 'Billing details', 'infocoche-informes' ); ?></legend>
						<label class="ic-label"><?php esc_html_e( 'Company name or full name', 'infocoche-informes' ); ?><input type="text" name="bill_name" autocomplete="organization" maxlength="120" data-ic-bill-required /></label>
						<label class="ic-label"><?php esc_html_e( 'Tax ID (NIF)', 'infocoche-informes' ); ?><input type="text" name="bill_nif" maxlength="12" autocapitalize="characters" data-ic-bill-required /></label>
						<label class="ic-label"><?php esc_html_e( 'Address', 'infocoche-informes' ); ?><input type="text" name="bill_address" autocomplete="street-address" maxlength="160" data-ic-bill-required /></label>
						<div class="ic-row">
							<label class="ic-label"><?php esc_html_e( 'Postcode', 'infocoche-informes' ); ?><input type="text" name="bill_zip" autocomplete="postal-code" maxlength="10" inputmode="numeric" data-ic-bill-required /></label>
							<label class="ic-label"><?php esc_html_e( 'Town', 'infocoche-informes' ); ?><input type="text" name="bill_city" autocomplete="address-level2" maxlength="80" data-ic-bill-required /></label>
						</div>
					</fieldset>
				<?php endif; ?>

				<?php if ( $terms ) : ?>
					<label class="ic-check"><input type="checkbox" name="terms" value="1" required />
						<span><?php
						printf(
							/* translators: %s: link to the terms */
							esc_html__( 'I accept the %s', 'infocoche-informes' ),
							'<a href="' . esc_url( $terms ) . '" target="_blank" rel="noopener">' . esc_html__( 'terms of sale', 'infocoche-informes' ) . '</a>'
						);
						if ( get_privacy_policy_url() ) {
							echo ' ' . esc_html__( 'and the', 'infocoche-informes' ) . ' <a href="' . esc_url( get_privacy_policy_url() ) . '" target="_blank" rel="noopener">' . esc_html__( 'privacy policy', 'infocoche-informes' ) . '</a>';
						}
						?></span></label>
				<?php endif; ?>

				<?php if ( 'stripe' === $mode || ( $this->preview && 'manual' === $mode && $s->price_cents() ) ) : ?>
					<?php
					$fee     = $s->fee_cents();
					$service = $s->price_cents() - $fee;
					?>
					<?php if ( 'full' === $cfg['display'] && $fee > 0 && $service > 0 ) : ?>
						<?php
						$net = (int) round( $service / 1.21 );
						?>
						<div class="ic-price-lines">
							<div><span><?php esc_html_e( 'DGT fee', 'infocoche-informes' ); ?></span><span><?php echo esc_html( Infocoche_Informes_Fulfillment::money( $fee ) ); ?></span></div>
							<?php /* translators: %s brand */ ?>
							<div><span><?php echo esc_html( sprintf( __( '%s service', 'infocoche-informes' ), $s->brand() ) ); ?></span><span><?php echo esc_html( Infocoche_Informes_Fulfillment::money( $net ) ); ?></span></div>
							<div><span><?php esc_html_e( 'VAT (21% of the service)', 'infocoche-informes' ); ?></span><span><?php echo esc_html( Infocoche_Informes_Fulfillment::money( $service - $net ) ); ?></span></div>
						</div>
					<?php elseif ( 'split' === $cfg['display'] && $fee > 0 && $service > 0 ) : ?>
						<div class="ic-price-lines">
							<div><span><?php esc_html_e( 'Report (VAT included)', 'infocoche-informes' ); ?></span><span><?php echo esc_html( Infocoche_Informes_Fulfillment::money( $service ) ); ?></span></div>
							<div><span><?php esc_html_e( 'DGT fee (no VAT)', 'infocoche-informes' ); ?></span><span><?php echo esc_html( Infocoche_Informes_Fulfillment::money( $fee ) ); ?></span></div>
						</div>
					<?php endif; ?>
					<div class="ic-price"><span><?php esc_html_e( 'Total', 'infocoche-informes' ); ?></span>
						<strong><?php echo esc_html( Infocoche_Informes_Fulfillment::money( $s->price_cents() ) ); ?></strong>
						<small><?php esc_html_e( 'VAT included', 'infocoche-informes' ); ?></small></div>
				<?php endif; ?>
				<button type="submit" class="ic-submit"><?php echo esc_html( $label ); ?></button>

				<?php if ( 'stripe' === $mode ) : ?>
					<p class="ic-fineprint"><?php esc_html_e( 'Secure card payment. You get the PDF on screen and by email in under a minute.', 'infocoche-informes' ); ?></p>
				<?php elseif ( 'manual' === $mode ) : ?>
					<p class="ic-fineprint"><?php esc_html_e( 'We\'ll contact you for payment and email you the report.', 'infocoche-informes' ); ?></p>
				<?php endif; ?>
				<div class="ic-result" role="status" aria-live="polite"></div>
			<?php endif; ?>
		</form>
		<?php
		return ob_get_clean();
	}

	/* ------------------------------------------------------------------ */
	/* AJAX                                                                */
	/* ------------------------------------------------------------------ */

	/**
	 * Visitor IP. Behind Cloudflare or a proxy every visitor arrives from the
	 * proxy's IP, so the owner can say which header carries the real one
	 * (Ajustes > Avanzado). Only then is the header trusted.
	 */
	private function client_ip() {
		$h   = $this->p->settings->get( 'proxy_header' );
		$key = 'cf' === $h ? 'HTTP_CF_CONNECTING_IP' : ( 'xff' === $h ? 'HTTP_X_FORWARDED_FOR' : 'REMOTE_ADDR' );
		$raw = isset( $_SERVER[ $key ] ) ? sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) ) : '';
		if ( '' === $raw && 'REMOTE_ADDR' !== $key && isset( $_SERVER['REMOTE_ADDR'] ) ) {
			$raw = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
		}
		$ip = trim( explode( ',', $raw )[0] );
		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}

	/** The site-wide hourly cap for a status, filterable. */
	private function over_global_cap( $status, $max ) {
		$max = (int) apply_filters( 'infocoche_informes_global_limit', $max, $status );
		return $max > 0 && $this->p->storage->count_recent( 'ANY' ) >= $max;
	}

	private function throttled( $ip ) {
		if ( ! $ip || current_user_can( 'manage_options' ) ) {
			return false;
		}
		$key   = 'infocoche_informes_thr_' . md5( $ip );
		$count = (int) get_transient( $key );
		if ( $count >= self::THROTTLE_MAX ) {
			return true;
		}
		set_transient( $key, $count + 1, self::THROTTLE_WINDOW );
		return false;
	}

	private static function fail( $message, $status = 200 ) {
		wp_send_json_error( array( 'message' => $message ), $status );
	}

	/** Public message for a visitor; the detail goes to the owner. */
	private function public_result( $row ) {
		$f = $this->p->fulfillment;
		if ( 'OK' === $row->status ) {
			$mailed = $row->target_email && Infocoche_Informes_Fulfillment::MAIL_FAILED !== $row->message;
			return array(
				'state'        => 'ok',
				'title'        => __( 'Your report is ready', 'infocoche-informes' ),
				'message'      => $mailed
					/* translators: %s email */
					? sprintf( __( 'We\'ve also sent it to %s.', 'infocoche-informes' ), $row->target_email )
					/* translators: %d days */
					: sprintf( __( 'Download it now: the link is valid for %d days.', 'infocoche-informes' ), Infocoche_Informes_Fulfillment::DOWNLOAD_DAYS ),
				'download_url' => $f->can_download( $row ) ? $f->download_url( $row ) : '',
			);
		}
		if ( 'PROCESSING' === $row->status || 'AWAITING_PAYMENT' === $row->status ) {
			return array( 'state' => 'processing' );
		}
		if ( 'ERROR' === $row->status && $row->amount_cents ) {
			return array(
				'state'   => 'error',
				'message' => __( 'We\'ve received your payment, but the report is delayed. We\'ll email it as soon as it\'s ready; you don\'t need to do anything.', 'infocoche-informes' ),
			);
		}
		return array(
			'state'   => 'error',
			'message' => __( 'We couldn\'t generate the report right now. Please try again in a few minutes.', 'infocoche-informes' ),
		);
	}

	/**
	 * Form submit. No nonce on purpose: these endpoints are public, a nonce adds
	 * nothing against anonymous abuse and breaks pages served from a cache. Abuse
	 * is bounded by the IP throttle and, in stripe/manual mode, nothing is spent
	 * before a person acts (pays or the owner approves).
	 */
	public function ajax_request() {
		$s     = $this->p->settings;
		$mode  = $this->mode();
		$plate = isset( $_POST['plate'] ) ? strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', sanitize_text_field( wp_unslash( $_POST['plate'] ) ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$page  = isset( $_POST['page_url'] ) ? esc_url_raw( wp_unslash( $_POST['page_url'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$terms = ! empty( $_POST['terms'] ); // phpcs:ignore WordPress.Security.NonceVerification
		$name  = isset( $_POST['name'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST['name'] ) ), 0, 120 ) : ''; // phpcs:ignore WordPress.Security.NonceVerification

		if ( ! $this->p->api->has_key() ) {
			self::fail( __( 'The service isn\'t available right now. You haven\'t been charged.', 'infocoche-informes' ), 503 );
		}
		if ( strlen( $plate ) < 4 || strlen( $plate ) > 17 ) {
			self::fail( __( 'Enter a valid plate.', 'infocoche-informes' ) );
		}
		if ( 'free' !== $mode && ! is_email( $email ) ) {
			self::fail( __( 'Enter a valid email to send you the report.', 'infocoche-informes' ) );
		}
		if ( $s->get( 'terms_url' ) && ! $terms ) {
			self::fail( __( 'You have to accept the terms of sale.', 'infocoche-informes' ) );
		}
		if ( 'unconfigured' === $mode ) {
			self::fail( __( 'The service isn\'t available right now.', 'infocoche-informes' ) );
		}
		$problem = $s->plate_problem( $plate );
		if ( $problem ) {
			self::fail( $problem );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- public form, see above.
		$cfg   = $this->config_from_post();
		$p     = function ( $k, $len ) {
			return isset( $_POST[ $k ] ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST[ $k ] ) ), 0, $len ) : '';
		};
		$dni   = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', $p( 'dni', 20 ) ) );
		$phone = preg_replace( '/[^0-9+ ]/', '', $p( 'phone', 30 ) );
		$want_invoice = 'required' === $cfg['invoice'] || ( 'optional' === $cfg['invoice'] && ! empty( $_POST['invoice'] ) );
		// phpcs:enable
		if ( 'required' === $cfg['name'] && '' === trim( $name ) ) {
			self::fail( __( 'Enter your full name.', 'infocoche-informes' ) );
		}
		if ( 'off' !== $cfg['dni'] && ( '' !== $dni || 'required' === $cfg['dni'] ) && ! self::valid_nif( $dni ) ) {
			self::fail( __( 'The DNI or NIE is not valid. Check the numbers and the letter.', 'infocoche-informes' ) );
		}
		if ( 'required' === $cfg['phone'] && strlen( preg_replace( '/\D/', '', $phone ) ) < 9 ) {
			self::fail( __( 'Enter a contact phone number.', 'infocoche-informes' ) );
		}
		$billing = null;
		if ( $want_invoice ) {
			$bill = array(
				'name'    => $p( 'bill_name', 120 ),
				'nif'     => strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', $p( 'bill_nif', 20 ) ) ),
				'address' => $p( 'bill_address', 160 ),
				'zip'     => $p( 'bill_zip', 10 ),
				'city'    => $p( 'bill_city', 80 ),
			);
			if ( in_array( '', $bill, true ) ) {
				self::fail( __( 'Complete the invoice details.', 'infocoche-informes' ) );
			}
			if ( ! self::valid_nif( $bill['nif'] ) ) {
				self::fail( __( 'The invoice tax ID is not valid.', 'infocoche-informes' ) );
			}
			$billing = wp_json_encode( $bill );
		}
		if ( 'free' === $mode && ! is_user_logged_in() ) {
			self::fail( __( 'Sign in to request reports.', 'infocoche-informes' ), 403 );
		}
		$ip = $this->client_ip();
		if ( $this->throttled( $ip ) ) {
			self::fail( __( 'Too many requests in a row. Try again in a while.', 'infocoche-informes' ), 429 );
		}

		$context = array( 'source' => 'form', 'mode' => $mode, 'plate' => $plate, 'email' => $email, 'ip' => $ip );
		$can     = apply_filters( 'infocoche_informes_can_request', true, $plate, $context );
		if ( is_wp_error( $can ) ) {
			self::fail( $can->get_error_message(), 403 );
		}
		if ( false === $can ) {
			self::fail( __( 'Request not allowed.', 'infocoche-informes' ), 403 );
		}
		do_action( 'infocoche_informes_before_request', $plate, $context );

		$base = array(
			'source'       => 'form',
			'plate'        => $plate,
			'target_email' => $email ? $email : null,
			'customer_name' => $name ? $name : null,
			'customer_dni'   => 'off' !== $cfg['dni'] && $dni ? $dni : null,
			'customer_phone' => 'off' !== $cfg['phone'] && $phone ? $phone : null,
			'billing'        => $billing,
			// Evidence of the acceptance (time, page of the terms; the IP is above).
			'terms_accepted_at' => $s->get( 'terms_url' ) && $terms ? current_time( 'mysql', true ) : null,
			'terms_url'         => $s->get( 'terms_url' ) && $terms ? mb_substr( $s->get( 'terms_url' ), 0, 255 ) : null,
			'requester_ip' => $ip,
		);

		if ( 'manual' === $mode ) {
			if ( $this->over_global_cap( 'PENDING', self::GLOBAL_PENDING_MAX ) ) {
				$this->p->logger->warning( 'Global cap reached for new requests', array( 'ip' => $ip ) );
				$this->p->notify->report( 'warning', 'global_cap', 'Global cap reached for new requests' );
				self::fail( __( 'We\'re getting too many requests right now. Try again in a while.', 'infocoche-informes' ), 429 );
			}
			$recent = $this->p->storage->count_recent( 'PENDING' );
			$this->p->storage->record( array_merge( $base, array( 'status' => 'PENDING' ) ) );
			if ( $s->get( 'notify_pending' ) && $recent < self::PENDING_EMAILS_MAX ) {
				$this->notify_owner_pending( $plate, $email );
			}
			$this->p->notify->request( $plate, $email );
			wp_send_json_success(
				array(
					'state'   => 'queued',
					'message' => __( 'Request received. We\'ll write to the email you gave.', 'infocoche-informes' ),
				)
			);
		}

		if ( 'stripe' === $mode ) {
			if ( $this->over_global_cap( 'AWAITING_PAYMENT', self::GLOBAL_CHECKOUT_MAX ) ) {
				$this->p->logger->warning( 'Global cap reached for checkouts', array( 'ip' => $ip ) );
				$this->p->notify->report( 'warning', 'global_cap', 'Global cap reached for checkouts' );
				self::fail( __( 'We\'re getting too many requests right now. Try again in a while.', 'infocoche-informes' ), 429 );
			}
			// Never charge a visitor when the account can't produce the report.
			$balance = $this->p->api->balance();
			if ( null !== $balance && $balance <= 0 ) {
				$this->p->notify->error( 'no_credits', 'Payment refused: no credits left' );
				self::fail( __( 'The service isn\'t available right now. You haven\'t been charged.', 'infocoche-informes' ) );
			}
			$page = $page ? wp_validate_redirect( $page, home_url( '/' ) ) : home_url( '/' );
			$page = remove_query_arg( array( 'ic_return', 'ic_cancel', 'session_id' ), $page );
			$id   = $this->p->storage->record(
				array_merge(
					$base,
					array(
						'status'       => 'AWAITING_PAYMENT',
						'amount_cents' => $s->price_cents(),
						'currency'     => 'EUR',
					)
				)
			);
			$row     = $this->p->storage->get_request( $id );
			$session = $this->p->stripe->create_session( $row, $page );
			if ( is_wp_error( $session ) ) {
				$this->p->storage->update( $id, array( 'status' => 'CANCELLED', 'message' => 'Stripe: ' . $session->get_error_message() ) );
				self::fail( __( 'The payment could not be opened. Please try again in a few minutes.', 'infocoche-informes' ) );
			}
			$this->p->storage->update( $id, array( 'payment_ref' => $session['id'] ) );
			wp_send_json_success( array( 'state' => 'redirect', 'url' => $session['url'] ) );
		}

		// free
		$id  = $this->p->storage->record( array_merge( $base, array( 'status' => 'PROCESSING_NEW' ) ) );
		$row = $this->p->fulfillment->fulfill( $id, array( 'PROCESSING_NEW' ) );
		$out = $this->public_result( $row );
		if ( 'ok' !== $out['state'] && current_user_can( 'manage_options' ) && $row->message ) {
			$out['message'] = $row->message; // The owner testing the form sees the real reason.
		}
		wp_send_json_success( $out );
	}

	/** Return page: verify with Stripe and generate (or report what the webhook did). */
	public function ajax_confirm() {
		$token   = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$session = isset( $_POST['session'] ) ? sanitize_text_field( wp_unslash( $_POST['session'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$row     = $this->p->storage->get_by_token( $token );
		if ( ! $row ) {
			self::fail( __( 'We can\'t find this purchase.', 'infocoche-informes' ), 404 );
		}
		if ( 'AWAITING_PAYMENT' === $row->status ) {
			$res = $this->p->fulfillment->fulfill_paid( $row, $session );
			if ( is_wp_error( $res ) ) {
				if ( 'unpaid' === $res->get_error_code() ) {
					wp_send_json_success( array( 'state' => 'processing' ) ); // e.g. delayed payment methods.
				}
				self::fail( __( 'We couldn\'t confirm the payment. If you were charged, write to us and we\'ll sort it out.', 'infocoche-informes' ) );
			}
			$row = $res;
		}
		wp_send_json_success( $this->public_result( $row ) );
	}

	public function ajax_status() {
		$token = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$row   = $this->p->storage->get_by_token( $token );
		if ( ! $row ) {
			self::fail( __( 'We can\'t find this purchase.', 'infocoche-informes' ), 404 );
		}
		wp_send_json_success( $this->public_result( $row ) );
	}

	/** Download by token, valid for a week (the same link goes in the email). */
	public function ajax_download() {
		$token = isset( $_GET['t'] ) ? sanitize_text_field( wp_unslash( $_GET['t'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$row   = $this->p->storage->get_by_token( $token );
		if ( ! $this->p->fulfillment->can_download( $row ) ) {
			status_header( 404 );
			wp_die( esc_html__( 'The link has expired or is not valid.', 'infocoche-informes' ), '', array( 'response' => 404 ) );
		}
		if ( ! current_user_can( Infocoche_Informes_Caps::REQUESTS ) ) {
			$this->p->storage->mark_downloaded( $row->id ); // Shown in the request's history.
		}
		Infocoche_Informes_Fulfillment::send_pdf( $row );
	}

	private function notify_owner_pending( $plate, $email ) {
		$f = $this->p->fulfillment;
		/* translators: %s plate */
		$subject = sprintf( __( 'New report request: %s', 'infocoche-informes' ), $plate );
		$html    = $f->html_email(
			__( 'New report request', 'infocoche-informes' ),
			array(
				/* translators: 1: plate, 2: email */
				sprintf( __( 'Plate <strong>%1$s</strong>. Customer email: %2$s.', 'infocoche-informes' ), esc_html( $plate ), esc_html( $email ) ),
				__( 'Once you\'ve been paid, press «Generate and send» in Requests.', 'infocoche-informes' ),
			),
			array(
				'url'   => admin_url( 'admin.php?page=infocoche-informes-requests&status=PENDING' ),
				'label' => __( 'Open requests', 'infocoche-informes' ),
			)
		);
		$f->mail( get_option( 'admin_email' ), $subject, $html );
	}
}
