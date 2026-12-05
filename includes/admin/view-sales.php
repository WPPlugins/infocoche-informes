<?php
/**
 * Venta en tu web: how customers pay, the price, the form's texts and where it
 * is, with a live preview of what the customer sees.
 *
 * @var Infocoche_Informes_Admin $this
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template included inside Infocoche_Informes_Admin::view()/part(): its variables are local to that method, not globals.
$s      = $this->p->settings;
$o      = $s->all();
$mode   = $o['payment_mode'];
$conn   = Infocoche_Informes_Stripe::connection();
$s_on   = $s->stripe_secret() && ! empty( $conn['connected_at'] );
$test   = $this->p->stripe->is_test_key();
$pages  = $this->form_pages();
$sample = $this->sample_page();
$money  = function ( $v ) {
	return $v ? number_format( (float) $v, 2, ',', '' ) : '';
};
$this->open( __( 'Sell on your site', 'infocoche-informes' ) );
?>
<div class="ic-sales">
	<div class="ic-sales-main">
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ic-stack" id="ic-sales-form">
			<?php $this->form_head( 'sales' ); ?>

			<section class="ic-card">
				<h2 class="ic-h2"><?php esc_html_e( 'How do your customers pay?', 'infocoche-informes' ); ?></h2>
				<div class="ic-options">
					<label class="ic-option">
						<input type="radio" name="<?php echo esc_attr( $this->field( 'payment_mode' ) ); ?>" value="stripe" <?php checked( $mode, 'stripe' ); ?>>
						<span class="ic-option-box">
							<span class="ic-option-head"><span class="ic-option-ico"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'card', 22 ), Infocoche_Informes_Admin::allowed_html() ); ?></span><strong><?php esc_html_e( 'By card on your site', 'infocoche-informes' ); ?> <em class="ic-rec"><?php esc_html_e( 'Recommended', 'infocoche-informes' ); ?></em></strong><span class="ic-cb"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'check', 12 ), Infocoche_Informes_Admin::allowed_html() ); ?></span></span>
							<span><?php esc_html_e( 'They pay with Stripe and get the report instantly, at any time. The money goes to your account.', 'infocoche-informes' ); ?></span>
							<?php if ( $s_on ) : ?>
								<span class="ic-option-state"><?php echo wp_kses( Infocoche_Informes_Admin::badge( 'OK' ), Infocoche_Informes_Admin::allowed_html() ); ?> <?php echo esc_html( $test ? __( 'Stripe connected, in test mode', 'infocoche-informes' ) : __( 'Stripe connected', 'infocoche-informes' ) ); ?></span>
							<?php endif; ?>
						</span>
					</label>
					<label class="ic-option">
						<input type="radio" name="<?php echo esc_attr( $this->field( 'payment_mode' ) ); ?>" value="manual" <?php checked( $mode, 'manual' ); ?>>
						<span class="ic-option-box">
							<span class="ic-option-head"><span class="ic-option-ico"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'office', 22 ), Infocoche_Informes_Admin::allowed_html() ); ?></span><strong><?php esc_html_e( 'They pay you', 'infocoche-informes' ); ?></strong><span class="ic-cb"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'check', 12 ), Infocoche_Informes_Admin::allowed_html() ); ?></span></span>
							<span><?php esc_html_e( 'They leave the plate and their email. We notify you, you charge however you like (bank transfer, Bizum, at the office) and send it with one click. No credit is used until then.', 'infocoche-informes' ); ?></span>
						</span>
					</label>
					<label class="ic-option">
						<input type="radio" name="<?php echo esc_attr( $this->field( 'payment_mode' ) ); ?>" value="free" <?php checked( $mode, 'free' ); ?>>
						<span class="ic-option-box">
							<span class="ic-option-head"><span class="ic-option-ico"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'users', 22 ), Infocoche_Informes_Admin::allowed_html() ); ?></span><strong><?php esc_html_e( 'Free for your registered users', 'infocoche-informes' ); ?></strong><span class="ic-cb"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'check', 12 ), Infocoche_Informes_Admin::allowed_html() ); ?></span></span>
							<span><?php esc_html_e( 'Only for people signed in to your site, for example members or subscribers. Each report uses one of your credits.', 'infocoche-informes' ); ?></span>
						</span>
					</label>
				</div>
			</section>

			<section class="ic-card" data-ic-show="stripe,manual">
				<h2 class="ic-h2"><?php esc_html_e( 'Price', 'infocoche-informes' ); ?></h2>
				<div class="ic-row2">
					<label class="ic-field"><?php esc_html_e( 'What your customer pays', 'infocoche-informes' ); ?>
						<span class="ic-money"><input type="text" inputmode="decimal" name="<?php echo esc_attr( $this->field( 'price' ) ); ?>" value="<?php echo esc_attr( $money( $o['price'] ) ); ?>" placeholder="19,90" data-ic-preview="price"><b>€</b></span>
						<small><?php esc_html_e( 'VAT and DGT fee included.', 'infocoche-informes' ); ?></small></label>
					<label class="ic-field"><?php esc_html_e( 'How it shows', 'infocoche-informes' ); ?>
						<select name="<?php echo esc_attr( $this->field( 'price_display' ) ); ?>" data-ic-preview="price_display">
							<option value="total" <?php selected( $o['price_display'], 'total' ); ?>><?php esc_html_e( 'Total only', 'infocoche-informes' ); ?></option>
							<option value="split" <?php selected( $o['price_display'], 'split' ); ?>><?php esc_html_e( 'Report + DGT fee, and the total', 'infocoche-informes' ); ?></option>
							<option value="full" <?php selected( $o['price_display'], 'full' ); ?>><?php esc_html_e( 'Fee, service and VAT separately, and the total', 'infocoche-informes' ); ?></option>
						</select></label>
				</div>
				<?php
				$fee  = $s->fee_cents();
				$serv = $s->price_cents() - $fee;
				?>
				<?php if ( $s->price_cents() ) : ?>
					<p class="ic-breakdown">
						<?php
						/* translators: 1: total, 2: fee, 3: rest */
						echo esc_html( sprintf( __( 'Of %1$s, %2$s is the DGT fee and %3$s your service with VAT. The report costs you one credit.', 'infocoche-informes' ), Infocoche_Informes_Fulfillment::money( $s->price_cents() ), Infocoche_Informes_Fulfillment::money( $fee ), Infocoche_Informes_Fulfillment::money( max( 0, $serv ) ) ) );
						?>
					</p>
				<?php endif; ?>
				<details class="ic-more">
					<summary><?php esc_html_e( 'More options', 'infocoche-informes' ); ?></summary>
					<div class="ic-row2">
						<label class="ic-field"><?php esc_html_e( 'DGT fee', 'infocoche-informes' ); ?>
							<span class="ic-money"><input type="text" inputmode="decimal" name="<?php echo esc_attr( $this->field( 'fee_amount' ) ); ?>" value="<?php echo esc_attr( $money( $o['fee_amount'] ) ); ?>" data-ic-preview="fee_amount"><b>€</b></span></label>
						<label class="ic-field"><?php esc_html_e( 'Name on the payment', 'infocoche-informes' ); ?>
							<input type="text" name="<?php echo esc_attr( $this->field( 'product_name' ) ); ?>" value="<?php echo esc_attr( $o['product_name'] ); ?>"></label>
					</div>
					<label class="ic-field"><?php esc_html_e( 'Terms of sale (URL)', 'infocoche-informes' ); ?>
						<input type="url" name="<?php echo esc_attr( $this->field( 'terms_url' ) ); ?>" value="<?php echo esc_attr( $o['terms_url'] ); ?>" placeholder="https://tuweb.es/condiciones">
						<small><?php esc_html_e( 'If set, the customer has to accept them before paying.', 'infocoche-informes' ); ?></small></label>
					<p class="ic-muted ic-small"><?php esc_html_e( 'On your pages, [infocoche_precio], [infocoche_precio tipo="informe"] and [infocoche_precio tipo="tasa"] show these amounts and update automatically.', 'infocoche-informes' ); ?></p>
				</details>
			</section>

			<section class="ic-card">
				<h2 class="ic-h2"><?php esc_html_e( 'Form texts', 'infocoche-informes' ); ?></h2>
				<label class="ic-field"><?php esc_html_e( 'Title', 'infocoche-informes' ); ?>
					<input type="text" name="<?php echo esc_attr( $this->field( 'form_title' ) ); ?>" value="<?php echo esc_attr( $o['form_title'] ); ?>" data-ic-preview="form_title"></label>
				<label class="ic-field"><?php esc_html_e( 'Line below', 'infocoche-informes' ); ?>
					<input type="text" name="<?php echo esc_attr( $this->field( 'intro_text' ) ); ?>" value="<?php echo esc_attr( $o['intro_text'] ); ?>" data-ic-preview="intro_text"></label>
				<div class="ic-row3 ic-row3-eq">
					<label class="ic-field"><?php esc_html_e( 'Button text', 'infocoche-informes' ); ?>
						<input type="text" name="<?php echo esc_attr( $this->field( 'button_label' ) ); ?>" value="<?php echo esc_attr( $o['button_label'] ); ?>" placeholder="<?php esc_attr_e( 'Automatic', 'infocoche-informes' ); ?>" data-ic-preview="button_label"><small><?php esc_html_e( '{precio} inserts the amount.', 'infocoche-informes' ); ?></small></label>
					<label class="ic-field"><?php esc_html_e( 'Button colour', 'infocoche-informes' ); ?>
						<input type="color" name="<?php echo esc_attr( $this->field( 'primary_color' ) ); ?>" value="<?php echo esc_attr( $o['primary_color'] ); ?>" data-ic-preview="primary_color"></label>
					<label class="ic-field"><?php esc_html_e( 'Button text colour', 'infocoche-informes' ); ?>
						<input type="color" name="<?php echo esc_attr( $this->field( 'button_text_color' ) ); ?>" value="<?php echo esc_attr( $o['button_text_color'] ); ?>" data-ic-preview="button_text_color"></label>
				</div>
			</section>

			<section class="ic-card ic-stack">
				<div class="ic-cardhead"><span class="ic-cardhead-ico"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'idcard', 16 ), Infocoche_Informes_Admin::allowed_html() ); ?></span>
					<div><h2 class="ic-h2"><?php esc_html_e( 'Data you ask your customer for', 'infocoche-informes' ); ?></h2>
					<span class="ic-muted"><?php esc_html_e( 'Plate and email are always asked. The rest, as you prefer. The less you ask, the more people finish the purchase.', 'infocoche-informes' ); ?></span></div></div>
				<?php
				$levels = array(
					'off'      => __( 'Don\'t ask', 'infocoche-informes' ),
					'optional' => __( 'Optional', 'infocoche-informes' ),
					'required' => __( 'Required', 'infocoche-informes' ),
				);
				$fields = array(
					'field_name'    => array( 'user', __( 'Full name', 'infocoche-informes' ), __( 'To greet them by name in the email.', 'infocoche-informes' ) ),
					'field_dni'     => array( 'idcard', __( 'DNI or NIE (ID number)', 'infocoche-informes' ), __( 'We check the letter is correct.', 'infocoche-informes' ) ),
					'field_phone'   => array( 'phone', __( 'Phone', 'infocoche-informes' ), __( 'To call them if needed.', 'infocoche-informes' ) ),
					'field_invoice' => array( 'invoice', __( 'Invoice details', 'infocoche-informes' ), __( 'Company name, tax ID and address. «Optional» shows «I want an invoice».', 'infocoche-informes' ) ),
				);
				?>
				<div class="ic-rules">
					<?php foreach ( $fields as $key => $f ) : ?>
						<div class="ic-rule">
							<span class="ic-rule-ico"><?php echo wp_kses( Infocoche_Informes_Admin::icon( $f[0], 15 ), Infocoche_Informes_Admin::allowed_html() ); ?></span>
							<span class="ic-rule-text ic-rule-col"><strong><?php echo esc_html( $f[1] ); ?></strong><small class="ic-muted"><?php echo esc_html( $f[2] ); ?></small></span>
							<div class="ic-seg ic-seg-sm" role="radiogroup" aria-label="<?php echo esc_attr( $f[1] ); ?>">
								<?php foreach ( $levels as $lv => $ll ) : ?>
									<label><input type="radio" name="<?php echo esc_attr( $this->field( $key ) ); ?>" value="<?php echo esc_attr( $lv ); ?>" <?php checked( $o[ $key ], $lv ); ?> data-ic-preview="<?php echo esc_attr( $key ); ?>"><span><?php echo esc_html( $ll ); ?></span></label>
								<?php endforeach; ?>
							</div>
						</div>
					<?php endforeach; ?>
				</div>
				<p class="ic-muted ic-small"><?php esc_html_e( 'This data is stored on your site with each request and shows in Requests and the CSV. Include it in your privacy policy.', 'infocoche-informes' ); ?></p>
			</section>

			<div class="ic-savebar"><button type="submit" class="ic-btn ic-btn-primary ic-btn-lg"><?php esc_html_e( 'Save changes', 'infocoche-informes' ); ?></button></div>
		</form>

		<?php $this->part( 'stripe', array( 'conn' => $conn, 's_on' => $s_on, 'test' => $test, 'page' => 'sales' ) ); ?>

		<section class="ic-card">
			<h2 class="ic-h2"><?php esc_html_e( 'Where the form is', 'infocoche-informes' ); ?></h2>
			<?php if ( $pages ) : ?>
				<ul class="ic-pages">
					<?php foreach ( $pages as $pg ) : ?>
						<li><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'globe', 16 ), Infocoche_Informes_Admin::allowed_html() ); ?><strong><?php echo esc_html( $pg->post_title ); ?></strong>
							<a class="ic-link" href="<?php echo esc_url( get_permalink( $pg->ID ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View', 'infocoche-informes' ); ?></a>
							<a class="ic-link" href="<?php echo esc_url( get_edit_post_link( $pg->ID, 'url' ) ); ?>"><?php esc_html_e( 'Edit', 'infocoche-informes' ); ?></a></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<?php if ( $sample && 'publish' !== $sample->post_status ) : ?>
				<div class="ic-note ic-note-info"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'info' ), Infocoche_Informes_Admin::allowed_html() ); ?><span><?php esc_html_e( 'You have a draft sample page with the form, what the report includes and FAQs.', 'infocoche-informes' ); ?>
					<a class="ic-link" href="<?php echo esc_url( get_preview_post_link( $sample ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'See how it looks', 'infocoche-informes' ); ?></a> ·
					<a class="ic-link" href="<?php echo esc_url( get_edit_post_link( $sample->ID, 'url' ) ); ?>"><?php esc_html_e( 'Edit and publish', 'infocoche-informes' ); ?></a></span></div>
			<?php elseif ( ! $pages ) : ?>
				<p><?php esc_html_e( 'It isn\'t on any published page yet. We\'ll create a draft sample page so you can see how it looks and publish it whenever you want.', 'infocoche-informes' ); ?></p>
				<p><a class="ic-btn ic-btn-primary" href="<?php echo esc_url( $this->action_url( 'create_page' ) ); ?>"><?php esc_html_e( 'Create sample page', 'infocoche-informes' ); ?></a></p>
			<?php endif; ?>
			<div class="ic-howto">
				<div><strong><?php esc_html_e( 'WordPress editor', 'infocoche-informes' ); ?></strong><span><?php esc_html_e( 'Press + and search for «Informe DGT».', 'infocoche-informes' ); ?></span></div>
				<div><strong><?php esc_html_e( 'Elementor, Divi or others', 'infocoche-informes' ); ?></strong><span><?php esc_html_e( 'Use a shortcode block with:', 'infocoche-informes' ); ?></span>
					<span class="ic-copy"><code>[infocoche_informe]</code><button type="button" class="ic-btn ic-btn-ghost ic-btn-sm" data-ic-copy="[infocoche_informe]"><?php esc_html_e( 'Copy', 'infocoche-informes' ); ?></button></span></div>
			</div>
		</section>
	</div>

	<aside class="ic-sales-preview">
		<div class="ic-card ic-preview-card">
			<div class="ic-h2row"><h2 class="ic-h2"><?php esc_html_e( 'How your customers will see it', 'infocoche-informes' ); ?></h2>
				<div class="ic-seg" role="group" aria-label="<?php esc_attr_e( 'Size', 'infocoche-informes' ); ?>"><button type="button" class="is-on" data-ic-device="desktop"><?php esc_html_e( 'Desktop', 'infocoche-informes' ); ?></button><button type="button" data-ic-device="mobile"><?php esc_html_e( 'Mobile', 'infocoche-informes' ); ?></button></div></div>
			<div class="ic-device" data-device="desktop">
				<iframe title="<?php esc_attr_e( 'Form preview', 'infocoche-informes' ); ?>" src="<?php echo esc_url( $this->action_url( 'form_preview' ) ); ?>" data-ic-preview-frame></iframe>
			</div>
			<p class="ic-muted ic-small"><?php esc_html_e( 'Updates as you type. The button does nothing here.', 'infocoche-informes' ); ?></p>
		</div>
	</aside>
</div>
<?php
$this->close();
