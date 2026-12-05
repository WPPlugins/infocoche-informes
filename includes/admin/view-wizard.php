<?php
/**
 * Setup wizard, opened on activation: connect, how the reports are used, how
 * customers pay, the brand, and done (with a draft page to look at).
 * Everything comes pre-filled from the site; every step can be skipped.
 *
 * @var Infocoche_Informes_Admin $this
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template included inside Infocoche_Informes_Admin::view()/part(): its variables are local to that method, not globals.
$s     = $this->p->settings;
$o     = $s->all();
$st    = $this->status();
$step  = isset( $_GET['step'] ) ? (int) $_GET['step'] : ( 'ok' === $st['state'] ? 2 : 1 ); // phpcs:ignore WordPress.Security.NonceVerification
$step  = max( 1, min( 5, $step ) );
$names = array(
	1 => __( 'Connection', 'infocoche-informes' ),
	2 => __( 'Use', 'infocoche-informes' ),
	3 => __( 'Payment', 'infocoche-informes' ),
	4 => __( 'Your brand', 'infocoche-informes' ),
	5 => __( 'Done', 'infocoche-informes' ),
);
$post  = function ( $n ) {
	echo '<input type="hidden" name="action" value="infocoche_informes_wizard"><input type="hidden" name="step" value="' . (int) $n . '">';
	wp_nonce_field( 'infocoche_informes_wizard_0' );
};
$skip  = function ( $to, $label = '' ) {
	echo '<a class="ic-link" href="' . esc_url( $this->url( 'wizard', array( 'step' => $to ) ) ) . '">' . esc_html( $label ? $label : __( 'Skip this step', 'infocoche-informes' ) ) . '</a>';
};
// Pre-filled from the site.
$domain = preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
if ( ! $o['logo_id'] && get_theme_mod( 'custom_logo' ) ) {
	$o['logo_id'] = (int) get_theme_mod( 'custom_logo' );
}
?>
<div class="wrap ic-wrap ic-wizard">
	<header class="ic-wz-top">
		<img src="<?php echo esc_url( INFOCOCHE_INFORMES_URL . 'assets/img/infocoche-logo.png' ); ?>" alt="Info Coche" width="124" height="60">
		<ol class="ic-wz-steps">
			<?php foreach ( $names as $n => $label ) : ?>
				<li class="<?php echo esc_attr( $n < $step ? 'is-done' : ( $n === $step ? 'is-on' : '' ) ); ?>"><span><?php echo wp_kses( $n < $step ? Infocoche_Informes_Admin::icon( 'check', 14 ) : (string) (int) $n, Infocoche_Informes_Admin::allowed_html() ); ?></span><?php echo esc_html( $label ); ?></li>
			<?php endforeach; ?>
		</ol>
		<a class="ic-wz-exit" href="<?php echo esc_url( $this->url() ); ?>"><?php esc_html_e( 'Exit', 'infocoche-informes' ); ?></a>
	</header>
	<hr class="wp-header-end">
	<?php
	$flash = get_transient( 'infocoche_informes_flash_' . get_current_user_id() );
	if ( $flash && '' !== $flash['msg'] ) {
		delete_transient( 'infocoche_informes_flash_' . get_current_user_id() );
		echo '<div class="ic-note ic-note-' . esc_attr( 'error' === $flash['type'] ? 'err' : 'ok' ) . ' ic-wz-note">' . wp_kses( Infocoche_Informes_Admin::icon( 'error' === $flash['type'] ? 'alert' : 'check' ), Infocoche_Informes_Admin::allowed_html() ) . '<span>' . wp_kses_post( $flash['msg'] ) . '</span></div>';
	} elseif ( $flash ) {
		delete_transient( 'infocoche_informes_flash_' . get_current_user_id() );
	}
	?>
	<main class="ic-wz-card">
	<?php if ( 1 === $step ) : ?>
		<h1><?php esc_html_e( 'Connect your Info Coche account', 'infocoche-informes' ); ?></h1>
		<p class="ic-lead"><?php esc_html_e( 'Your reports come from your account: each one uses a credit, DGT fee included.', 'infocoche-informes' ); ?></p>
		<?php if ( 'ok' === $st['state'] ) : ?>
			<div class="ic-alert ic-alert-ok"><span class="ic-alert-ico"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'check', 20 ), Infocoche_Informes_Admin::allowed_html() ); ?></span><div class="ic-alert-body"><strong><?php echo esc_html( $st['email'] ); ?></strong>
				<?php /* translators: 1: credits, 2: environment */ ?>
				<span><?php echo esc_html( sprintf( __( '%1$d credits · %2$s', 'infocoche-informes' ), (int) $st['credits'], 'pre' === $st['env'] ? __( 'Test', 'infocoche-informes' ) : __( 'Production', 'infocoche-informes' ) ) ); ?></span></div></div>
			<div class="ic-wz-foot"><span></span><a class="ic-btn ic-btn-primary ic-btn-lg" href="<?php echo esc_url( $this->url( 'wizard', array( 'step' => 2 ) ) ); ?>"><?php esc_html_e( 'Next', 'infocoche-informes' ); ?></a></div>
		<?php else : ?>
			<?php $this->part( 'connect', array( 'page' => 'wizard' ) ); ?>
			<div class="ic-wz-help">
				<strong><?php esc_html_e( 'No account yet?', 'infocoche-informes' ); ?></strong>
				<span><?php esc_html_e( 'Ask for one and we\'ll activate it the same day: first a test account, so you see it working, then the real one.', 'infocoche-informes' ); ?></span>
				<a class="ic-link" href="<?php echo esc_url( Infocoche_Informes_Connect::request_account_url() ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Ask for an account', 'infocoche-informes' ); ?></a>
			</div>
		<?php endif; ?>

	<?php elseif ( 2 === $step ) : ?>
		<h1><?php esc_html_e( 'How will you use the reports?', 'infocoche-informes' ); ?></h1>
		<p class="ic-lead"><?php esc_html_e( 'You can tick both. You can change it whenever you want.', 'infocoche-informes' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ic-stack">
			<?php $post( 2 ); ?>
			<div class="ic-options ic-options-2">
				<label class="ic-option ic-option-check"><input type="checkbox" name="<?php echo esc_attr( $this->field( 'uses_team' ) ); ?>" value="1" <?php checked( $o['uses_team'], 1 ); ?>>
					<span class="ic-option-box"><span class="ic-option-head"><span class="ic-option-ico"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'office', 22 ), Infocoche_Informes_Admin::allowed_html() ); ?></span><strong><?php esc_html_e( 'My team requests them from here', 'infocoche-informes' ); ?></strong><span class="ic-cb"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'check', 12 ), Infocoche_Informes_Admin::allowed_html() ); ?></span></span><span><?php esc_html_e( 'For customers who come to the office or write to you. One by one or many at once.', 'infocoche-informes' ); ?></span></span></label>
				<label class="ic-option ic-option-check"><input type="checkbox" name="<?php echo esc_attr( $this->field( 'uses_web' ) ); ?>" value="1" <?php checked( $o['uses_web'], 1 ); ?>>
					<span class="ic-option-box"><span class="ic-option-head"><span class="ic-option-ico"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'globe', 22 ), Infocoche_Informes_Admin::allowed_html() ); ?></span><strong><?php esc_html_e( 'My customers buy them on my site', 'infocoche-informes' ); ?></strong><span class="ic-cb"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'check', 12 ), Infocoche_Informes_Admin::allowed_html() ); ?></span></span><span><?php esc_html_e( 'A form on your site: they enter the plate, pay and get it by email with your brand.', 'infocoche-informes' ); ?></span></span></label>
			</div>
			<input type="hidden" name="<?php echo esc_attr( $this->field( 'team_roles' ) ); ?>[]" value="">
			<fieldset class="ic-wz-roles">
				<legend><?php esc_html_e( 'Who in your team can request them?', 'infocoche-informes' ); ?></legend>
				<div class="ic-chips">
					<span class="ic-chip is-on is-fixed"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'check', 14 ), Infocoche_Informes_Admin::allowed_html() ); ?><?php esc_html_e( 'Administrators', 'infocoche-informes' ); ?></span>
					<?php $wz_matrix = ( new Infocoche_Informes_Caps( $s ) )->matrix(); ?>
					<?php foreach ( Infocoche_Informes_Caps::team_role_choices() as $key => $label ) : ?>
						<label class="ic-chip ic-chip-check"><input type="checkbox" name="<?php echo esc_attr( $this->field( 'team_roles' ) ); ?>[]" value="<?php echo esc_attr( $key ); ?>" <?php checked( isset( $wz_matrix[ $key ] ) ); ?>><span class="ic-cb"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'check', 12 ), Infocoche_Informes_Admin::allowed_html() ); ?></span><?php echo esc_html( $label ); ?></label>
					<?php endforeach; ?>
				</div>
				<small class="ic-muted"><?php esc_html_e( 'Each person signs in with their WordPress user. They\'ll be able to request reports and see requests and statistics; in Settings › Team you can fine-tune what each role does.', 'infocoche-informes' ); ?></small>
			</fieldset>
			<div class="ic-wz-foot"><a class="ic-link" href="<?php echo esc_url( $this->url( 'wizard', array( 'step' => 1 ) ) ); ?>"><?php esc_html_e( 'Back', 'infocoche-informes' ); ?></a><button type="submit" class="ic-btn ic-btn-primary ic-btn-lg"><?php esc_html_e( 'Next', 'infocoche-informes' ); ?></button></div>
		</form>

	<?php elseif ( 3 === $step ) : ?>
		<?php
		$conn = Infocoche_Informes_Stripe::connection();
		$s_on = $s->stripe_secret() && ! empty( $conn['connected_at'] );
		?>
		<h1><?php esc_html_e( 'How do your customers pay?', 'infocoche-informes' ); ?></h1>
		<p class="ic-lead"><?php esc_html_e( 'Your site\'s form adapts to what you choose.', 'infocoche-informes' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ic-stack" id="ic-wz-pay">
			<?php $post( 3 ); ?>
			<div class="ic-options">
				<label class="ic-option"><input type="radio" name="<?php echo esc_attr( $this->field( 'payment_mode' ) ); ?>" value="stripe" <?php checked( $o['payment_mode'], 'stripe' ); ?>>
					<span class="ic-option-box"><span class="ic-option-head"><span class="ic-option-ico"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'card', 22 ), Infocoche_Informes_Admin::allowed_html() ); ?></span><strong><?php esc_html_e( 'By card on your site', 'infocoche-informes' ); ?> <em class="ic-rec"><?php esc_html_e( 'Recommended', 'infocoche-informes' ); ?></em></strong><span class="ic-cb"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'check', 12 ), Infocoche_Informes_Admin::allowed_html() ); ?></span></span><span><?php esc_html_e( 'With your Stripe account. They get the report instantly, at any time.', 'infocoche-informes' ); ?></span></span></label>
				<label class="ic-option"><input type="radio" name="<?php echo esc_attr( $this->field( 'payment_mode' ) ); ?>" value="manual" <?php checked( $o['payment_mode'], 'manual' ); ?>>
					<span class="ic-option-box"><span class="ic-option-head"><span class="ic-option-ico"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'office', 22 ), Infocoche_Informes_Admin::allowed_html() ); ?></span><strong><?php esc_html_e( 'They pay you', 'infocoche-informes' ); ?></strong><span class="ic-cb"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'check', 12 ), Infocoche_Informes_Admin::allowed_html() ); ?></span></span><span><?php esc_html_e( 'We notify you of each request; you charge however you like and send it with one click.', 'infocoche-informes' ); ?></span></span></label>
				<label class="ic-option"><input type="radio" name="<?php echo esc_attr( $this->field( 'payment_mode' ) ); ?>" value="free" <?php checked( $o['payment_mode'], 'free' ); ?>>
					<span class="ic-option-box"><span class="ic-option-head"><span class="ic-option-ico"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'users', 22 ), Infocoche_Informes_Admin::allowed_html() ); ?></span><strong><?php esc_html_e( 'Free for your registered users', 'infocoche-informes' ); ?></strong><span class="ic-cb"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'check', 12 ), Infocoche_Informes_Admin::allowed_html() ); ?></span></span><span><?php esc_html_e( 'Only for people signed in to your site.', 'infocoche-informes' ); ?></span></span></label>
			</div>
			<label class="ic-field ic-field-narrow" data-ic-show="stripe,manual"><?php esc_html_e( 'Price per report', 'infocoche-informes' ); ?>
				<span class="ic-money"><input type="text" inputmode="decimal" name="<?php echo esc_attr( $this->field( 'price' ) ); ?>" value="<?php echo esc_attr( $o['price'] ? number_format( (float) $o['price'], 2, ',', '' ) : '19,90' ); ?>"><b>€</b></span>
				<small><?php esc_html_e( 'VAT and DGT fee included. Change it any time in «Sell on your site».', 'infocoche-informes' ); ?></small></label>
		</form>
		<?php if ( ! $s_on ) : ?>
			<div data-ic-show="stripe"><?php $this->part( 'stripe', array( 'conn' => $conn, 's_on' => false, 'test' => false, 'page' => 'wizard' ) ); ?></div>
		<?php else : ?>
			<p class="ic-okline" data-ic-show="stripe"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'check' ), Infocoche_Informes_Admin::allowed_html() ); ?><?php esc_html_e( 'Stripe connected.', 'infocoche-informes' ); ?></p>
		<?php endif; ?>
		<div class="ic-wz-foot"><a class="ic-link" href="<?php echo esc_url( $this->url( 'wizard', array( 'step' => 2 ) ) ); ?>"><?php esc_html_e( 'Back', 'infocoche-informes' ); ?></a><button type="submit" form="ic-wz-pay" class="ic-btn ic-btn-primary ic-btn-lg"><?php esc_html_e( 'Next', 'infocoche-informes' ); ?></button></div>

	<?php elseif ( 4 === $step ) : ?>
		<?php
		$logo = $o['logo_id'] ? wp_get_attachment_image_url( (int) $o['logo_id'], 'medium' ) : '';
		?>
		<h1><?php esc_html_e( 'Your brand', 'infocoche-informes' ); ?></h1>
		<p class="ic-lead"><?php esc_html_e( 'Your customers see your name and logo in the form and the email. We\'ve filled it in with your site\'s details.', 'infocoche-informes' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ic-stack">
			<?php $post( 4 ); ?>
			<div class="ic-row2">
				<label class="ic-field"><?php esc_html_e( 'Trading name', 'infocoche-informes' ); ?>
					<input type="text" name="<?php echo esc_attr( $this->field( 'brand_name' ) ); ?>" value="<?php echo esc_attr( $o['brand_name'] ? $o['brand_name'] : wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ); ?>"></label>
				<label class="ic-field"><?php esc_html_e( 'Colour', 'infocoche-informes' ); ?>
					<input type="color" name="<?php echo esc_attr( $this->field( 'primary_color' ) ); ?>" value="<?php echo esc_attr( $o['primary_color'] ); ?>"></label>
			</div>
			<div class="ic-field"><?php esc_html_e( 'Logo', 'infocoche-informes' ); ?>
				<div class="ic-logo" data-ic-logo>
					<input type="hidden" name="<?php echo esc_attr( $this->field( 'logo_id' ) ); ?>" value="<?php echo (int) $o['logo_id']; ?>">
					<div class="ic-logo-preview"><?php echo $logo ? '<img src="' . esc_url( $logo ) . '" alt="">' : '<span class="ic-muted">' . esc_html__( 'No logo: your name is shown', 'infocoche-informes' ) . '</span>'; ?></div>
					<button type="button" class="ic-btn ic-btn-ghost ic-logo-pick"><?php esc_html_e( 'Choose logo', 'infocoche-informes' ); ?></button>
					<button type="button" class="ic-link ic-logo-clear" <?php echo $logo ? '' : 'hidden'; ?>><?php esc_html_e( 'Remove', 'infocoche-informes' ); ?></button>
				</div></div>
			<div class="ic-row2">
				<label class="ic-field"><?php esc_html_e( 'Emails are sent from', 'infocoche-informes' ); ?>
					<input type="email" name="<?php echo esc_attr( $this->field( 'email_from' ) ); ?>" value="<?php echo esc_attr( $o['email_from'] ? $o['email_from'] : 'informes@' . $domain ); ?>"></label>
				<label class="ic-field"><?php esc_html_e( 'Replies go to', 'infocoche-informes' ); ?>
					<input type="email" name="<?php echo esc_attr( $this->field( 'reply_to' ) ); ?>" value="<?php echo esc_attr( $o['reply_to'] ? $o['reply_to'] : get_option( 'admin_email' ) ); ?>"></label>
			</div>
			<p class="ic-muted ic-small"><?php esc_html_e( 'So they don\'t end up in spam, choose your mail provider and enter the password in Settings › Emails.', 'infocoche-informes' ); ?></p>
			<div class="ic-autoupd"><label class="ic-check"><input type="checkbox" name="<?php echo esc_attr( $this->field( 'share_errors' ) ); ?>" value="1" <?php checked( $o['share_errors'], 1 ); ?>>
				<?php esc_html_e( 'Report the plugin\'s errors to Info Coche', 'infocoche-informes' ); ?></label>
			<p class="ic-muted ic-small"><?php esc_html_e( 'What failed and the plugin version, never your customers\' data, so we can fix it before you have to write to us. You can change it in Settings › Advanced.', 'infocoche-informes' ); ?></p></div>
			<?php if ( current_user_can( 'update_plugins' ) && ! Infocoche_Informes_Connect::auto_update_on() ) : ?>
				<?php /* Unticked: WordPress' update setting only changes if the owner ticks it (wordpress.org guideline). */ ?>
				<div class="ic-autoupd"><label class="ic-check"><input type="checkbox" name="ic_autoupdate" value="1">
					<?php esc_html_e( 'Update the plugin automatically', 'infocoche-informes' ); ?></label>
				<p class="ic-muted ic-small"><?php esc_html_e( 'WordPress installs new versions on its own, so you always have the fixes and changes in the DGT.', 'infocoche-informes' ); ?></p></div>
			<?php endif; ?>
			<div class="ic-wz-foot"><a class="ic-link" href="<?php echo esc_url( $this->url( 'wizard', array( 'step' => $o['uses_web'] ? 3 : 2 ) ) ); ?>"><?php esc_html_e( 'Back', 'infocoche-informes' ); ?></a><button type="submit" class="ic-btn ic-btn-primary ic-btn-lg"><?php esc_html_e( 'Finish', 'infocoche-informes' ); ?></button></div>
		</form>

	<?php else : ?>
		<?php $sample = $this->sample_page(); ?>
		<div class="ic-wz-done">
			<span class="ic-wz-check"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'check', 34 ), Infocoche_Informes_Admin::allowed_html() ); ?></span>
			<h1><?php esc_html_e( 'All set', 'infocoche-informes' ); ?></h1>
			<p class="ic-lead"><?php esc_html_e( 'You can request reports now. This is what we recommend next:', 'infocoche-informes' ); ?></p>
		</div>
		<div class="ic-wz-next">
			<?php if ( $sample ) : ?>
				<div class="ic-card"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'globe', 22 ), Infocoche_Informes_Admin::allowed_html() ); ?><strong><?php esc_html_e( 'Look at your sales page', 'infocoche-informes' ); ?></strong>
					<span><?php esc_html_e( 'We\'ve created it as a draft, with the form and FAQs. Review it and publish it.', 'infocoche-informes' ); ?></span>
					<div class="ic-actions"><a class="ic-btn ic-btn-primary" href="<?php echo esc_url( get_preview_post_link( $sample ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'See how it looks', 'infocoche-informes' ); ?></a><a class="ic-btn ic-btn-ghost" href="<?php echo esc_url( get_edit_post_link( $sample->ID, 'url' ) ); ?>"><?php esc_html_e( 'Edit and publish', 'infocoche-informes' ); ?></a></div></div>
			<?php endif; ?>
			<div class="ic-card"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'plus', 22 ), Infocoche_Informes_Admin::allowed_html() ); ?><strong><?php esc_html_e( 'Request your first report', 'infocoche-informes' ); ?></strong>
				<span><?php echo 'pre' === $st['env'] ? esc_html__( 'Try the plate 0000BBB: it\'s a sample and costs nothing.', 'infocoche-informes' ) : esc_html__( 'Use your email to see what your customer receives.', 'infocoche-informes' ); ?></span>
				<div class="ic-actions"><a class="ic-btn ic-btn-primary" href="<?php echo esc_url( $this->url( 'request' ) ); ?>"><?php esc_html_e( 'Request report', 'infocoche-informes' ); ?></a></div></div>
			<div class="ic-card"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'mail', 22 ), Infocoche_Informes_Admin::allowed_html() ); ?><strong><?php esc_html_e( 'Check your email', 'infocoche-informes' ); ?></strong>
				<span><?php esc_html_e( 'Choose your provider and send yourself a test.', 'infocoche-informes' ); ?></span>
				<div class="ic-actions"><a class="ic-btn ic-btn-ghost" href="<?php echo esc_url( $this->url( 'settings', array( 'tab' => 'emails' ) ) ); ?>"><?php esc_html_e( 'Go to Emails', 'infocoche-informes' ); ?></a></div></div>
		</div>
		<div class="ic-wz-foot"><span></span><a class="ic-btn ic-btn-primary ic-btn-lg" href="<?php echo esc_url( $this->url() ); ?>"><?php esc_html_e( 'Go to Home', 'infocoche-informes' ); ?></a></div>
	<?php endif; ?>
	</main>
	<footer class="ic-wz-bottom"><?php esc_html_e( 'Official DGT reports by Info Coche', 'infocoche-informes' ); ?> · <a href="mailto:info@infocoche.net">info@infocoche.net</a></footer>
</div>
