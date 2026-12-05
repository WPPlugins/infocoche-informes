<?php
/**
 * Ajustes > Emails: is mail going out (with a test to any address), who sends,
 * through which server (fields always editable; providers only pre-fill
 * them), what the owner is told, and the customer's email.
 *
 * @var Infocoche_Informes_Admin    $this
 * @var Infocoche_Informes_Settings $s
 * @var array       $o
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template included inside Infocoche_Informes_Admin::view()/part(): its variables are local to that method, not globals.
$mail    = get_option( Infocoche_Informes_Fulfillment::MAIL_STATUS );
$presets = Infocoche_Informes_Settings::mail_providers();
$plugin  = Infocoche_Informes_Admin::smtp_plugin();
$domain  = preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
$has_pw  = '' !== $s->smtp_password();
$own     = (int) $o['smtp_on'];
$test_to = $o['reply_to'] ? $o['reply_to'] : get_option( 'admin_email' );
?>
<div class="ic-grid2 ic-grid2-wide">
	<div class="ic-stack">
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ic-alert <?php echo is_array( $mail ) ? ( $mail['ok'] ? 'ic-alert-ok' : 'ic-alert-err' ) : 'ic-alert-info'; ?>">
			<input type="hidden" name="action" value="infocoche_informes_test_email"><?php wp_nonce_field( 'infocoche_informes_test_email_0' ); ?>
			<span class="ic-alert-ico"><?php echo wp_kses( Infocoche_Informes_Admin::icon( is_array( $mail ) && ! $mail['ok'] ? 'alert' : ( is_array( $mail ) ? 'check' : 'mail' ), 18 ), Infocoche_Informes_Admin::allowed_html() ); ?></span>
			<div class="ic-alert-body">
				<?php if ( is_array( $mail ) ) : ?>
					<strong><?php echo $mail['ok'] ? esc_html__( 'Emails are going out fine.', 'infocoche-informes' ) : esc_html__( 'The last email did not go out.', 'infocoche-informes' ); ?></strong>
					<?php /* translators: 1: address, 2: time */ ?>
					<span><?php echo esc_html( $mail['ok'] ? sprintf( __( 'Last one, to %1$s %2$s ago.', 'infocoche-informes' ), $mail['to'], human_time_diff( $mail['at'] ) ) : $mail['error'] ); ?></span>
				<?php else : ?>
					<strong><?php esc_html_e( 'No email has gone out yet.', 'infocoche-informes' ); ?></strong>
					<span><?php esc_html_e( 'Send a test to see how it arrives.', 'infocoche-informes' ); ?></span>
				<?php endif; ?>
			</div>
			<div class="ic-testmail">
				<input type="email" name="to" value="<?php echo esc_attr( $test_to ); ?>" aria-label="<?php esc_attr_e( 'Send the test to', 'infocoche-informes' ); ?>" required>
				<button type="submit" class="ic-btn ic-btn-ghost"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'send', 13 ), Infocoche_Informes_Admin::allowed_html() ); ?><?php esc_html_e( 'Send test', 'infocoche-informes' ); ?></button>
			</div>
		</form>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ic-stack">
			<?php $this->form_head( 'settings', 'emails', array( 'notify_admin', 'notify_pending', 'weekly_summary', 'smtp_on' ) ); ?>
			<section class="ic-card ic-stack">
				<div class="ic-cardhead"><span class="ic-cardhead-ico"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'user', 16 ), Infocoche_Informes_Admin::allowed_html() ); ?></span>
					<div><h2 class="ic-h2"><?php esc_html_e( 'Sender', 'infocoche-informes' ); ?></h2><span class="ic-muted"><?php esc_html_e( 'What your customer sees in their inbox.', 'infocoche-informes' ); ?></span></div></div>
				<div class="ic-row3 ic-row3-eq">
					<label class="ic-field"><?php esc_html_e( 'Name', 'infocoche-informes' ); ?>
						<input type="text" name="<?php echo esc_attr( $this->field( 'email_from_name' ) ); ?>" value="<?php echo esc_attr( $o['email_from_name'] ); ?>" placeholder="<?php echo esc_attr( $s->brand() ); ?>"></label>
					<label class="ic-field"><?php esc_html_e( 'Address', 'infocoche-informes' ); ?>
						<input type="email" name="<?php echo esc_attr( $this->field( 'email_from' ) ); ?>" value="<?php echo esc_attr( $o['email_from'] ); ?>" placeholder="informes@<?php echo esc_attr( $domain ); ?>"></label>
					<label class="ic-field"><?php esc_html_e( 'Replies go to', 'infocoche-informes' ); ?>
						<input type="email" name="<?php echo esc_attr( $this->field( 'reply_to' ) ); ?>" value="<?php echo esc_attr( $o['reply_to'] ); ?>" placeholder="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>"></label>
				</div>
			</section>

			<section class="ic-card ic-stack" data-ic-mail>
				<div class="ic-cardhead"><span class="ic-cardhead-ico"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'server', 16 ), Infocoche_Informes_Admin::allowed_html() ); ?></span>
					<div><h2 class="ic-h2"><?php esc_html_e( 'How they are sent', 'infocoche-informes' ); ?></h2><span class="ic-muted"><?php esc_html_e( 'With your own mail they reach the inbox, not spam.', 'infocoche-informes' ); ?></span></div></div>
				<div class="ic-options ic-options-2">
					<label class="ic-option"><input type="radio" name="<?php echo esc_attr( $this->field( 'smtp_on' ) ); ?>" value="1" <?php checked( $own, 1 ); ?>>
						<span class="ic-option-box"><span class="ic-option-head"><span class="ic-option-ico"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'mail', 18 ), Infocoche_Informes_Admin::allowed_html() ); ?></span><strong><?php esc_html_e( 'With my email', 'infocoche-informes' ); ?> <em class="ic-rec"><?php esc_html_e( 'Recommended', 'infocoche-informes' ); ?></em></strong><span class="ic-cb"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'check', 12 ), Infocoche_Informes_Admin::allowed_html() ); ?></span></span>
						<span><?php esc_html_e( 'Your company\'s: Google, Microsoft, IONOS…', 'infocoche-informes' ); ?></span></span></label>
					<label class="ic-option"><input type="radio" name="<?php echo esc_attr( $this->field( 'smtp_on' ) ); ?>" value="0" <?php checked( $own, 0 ); ?>>
						<span class="ic-option-box"><span class="ic-option-head"><span class="ic-option-ico"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'globe', 18 ), Infocoche_Informes_Admin::allowed_html() ); ?></span><strong><?php esc_html_e( 'With the site\'s mail', 'infocoche-informes' ); ?></strong><span class="ic-cb"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'check', 12 ), Infocoche_Informes_Admin::allowed_html() ); ?></span></span>
						<?php /* translators: %s plugin name */ ?>
						<span><?php echo $plugin ? esc_html( sprintf( __( 'Uses %s, which you already have installed.', 'infocoche-informes' ), $plugin ) ) : esc_html__( 'The host\'s. It may end up in spam.', 'infocoche-informes' ); ?></span></span></label>
				</div>
				<div class="ic-stack" data-ic-mail-own>
					<div class="ic-presets"><span class="ic-muted"><?php esc_html_e( 'Fill in with the settings of:', 'infocoche-informes' ); ?></span>
						<?php foreach ( $presets as $k => $p ) : ?>
							<button type="button" class="ic-chip <?php echo $o['mail_provider'] === $k ? 'is-on' : ''; ?>" data-ic-preset="<?php echo esc_attr( wp_json_encode( array( 'key' => $k, 'host' => $p['host'], 'port' => $p['port'], 'secure' => $p['secure'] ) ) ); ?>"><?php echo esc_html( $p['label'] ); ?></button>
						<?php endforeach; ?>
						<input type="hidden" name="<?php echo esc_attr( $this->field( 'mail_provider' ) ); ?>" value="<?php echo esc_attr( $o['mail_provider'] ? $o['mail_provider'] : 'other' ); ?>" data-ic-preset-key>
					</div>
					<div class="ic-row2">
						<label class="ic-field"><?php esc_html_e( 'Username', 'infocoche-informes' ); ?>
							<input type="text" name="<?php echo esc_attr( $this->field( 'smtp_user' ) ); ?>" value="<?php echo esc_attr( $o['smtp_user'] ); ?>" placeholder="<?php echo esc_attr( $o['email_from'] ? $o['email_from'] : 'informes@' . $domain ); ?>" autocomplete="off"><small><?php esc_html_e( 'Almost always the full address.', 'infocoche-informes' ); ?></small></label>
						<label class="ic-field"><?php esc_html_e( 'Password', 'infocoche-informes' ); ?>
							<input type="password" name="<?php echo esc_attr( $this->field( 'smtp_pass' ) ); ?>" value="" autocomplete="new-password" placeholder="<?php echo $has_pw ? esc_attr__( '•••••••• saved; type to change it', 'infocoche-informes' ) : ''; ?>">
							<small data-ic-google-hint <?php echo 'google' === $o['mail_provider'] ? '' : 'hidden'; ?>><?php esc_html_e( 'With Google it\'s an «app password», not your usual one.', 'infocoche-informes' ); ?></small></label>
					</div>
					<div class="ic-row3">
						<label class="ic-field"><?php esc_html_e( 'Server', 'infocoche-informes' ); ?><input type="text" name="<?php echo esc_attr( $this->field( 'smtp_host' ) ); ?>" value="<?php echo esc_attr( $o['smtp_host'] ); ?>" placeholder="smtp.tuproveedor.es" data-ic-smtp="host"></label>
						<label class="ic-field"><?php esc_html_e( 'Port', 'infocoche-informes' ); ?><input type="number" name="<?php echo esc_attr( $this->field( 'smtp_port' ) ); ?>" value="<?php echo (int) $o['smtp_port']; ?>" data-ic-smtp="port"></label>
						<label class="ic-field"><?php esc_html_e( 'Encryption', 'infocoche-informes' ); ?>
							<select name="<?php echo esc_attr( $this->field( 'smtp_secure' ) ); ?>" data-ic-smtp="secure">
								<option value="tls" <?php selected( $o['smtp_secure'], 'tls' ); ?>>TLS (587)</option>
								<option value="ssl" <?php selected( $o['smtp_secure'], 'ssl' ); ?>>SSL (465)</option>
								<option value="" <?php selected( $o['smtp_secure'], '' ); ?>><?php esc_html_e( 'None', 'infocoche-informes' ); ?></option>
							</select></label>
					</div>
				</div>
			</section>

			<section class="ic-card ic-stack">
				<?php /* translators: %s admin email */ ?>
				<div class="ic-cardhead"><span class="ic-cardhead-ico"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'bell', 16 ), Infocoche_Informes_Admin::allowed_html() ); ?></span>
					<div><h2 class="ic-h2"><?php esc_html_e( 'Notify me', 'infocoche-informes' ); ?></h2><span class="ic-muted"><?php /* translators: %s admin email */ echo esc_html( sprintf( __( 'To %s. Errors are always notified.', 'infocoche-informes' ), get_option( 'admin_email' ) ) ); ?></span></div></div>
				<?php
				$this->toggle( 'notify_admin', __( 'For each report sold on my site', 'infocoche-informes' ) );
				$this->toggle( 'notify_pending', __( 'When a customer requests a report and I have to send it', 'infocoche-informes' ) );
				$this->toggle( 'weekly_summary', __( 'Weekly sales summary, on Mondays', 'infocoche-informes' ) );
				?>
			</section>

			<section class="ic-card ic-stack">
				<div class="ic-cardhead"><span class="ic-cardhead-ico"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'file', 16 ), Infocoche_Informes_Admin::allowed_html() ); ?></span>
					<div><h2 class="ic-h2"><?php esc_html_e( 'Your customer\'s email', 'infocoche-informes' ); ?></h2></div></div>
				<label class="ic-field"><?php esc_html_e( 'Subject', 'infocoche-informes' ); ?>
					<input type="text" id="ic-subject" name="<?php echo esc_attr( $this->field( 'email_subject' ) ); ?>" value="<?php echo esc_attr( $o['email_subject'] ); ?>"></label>
				<label class="ic-field"><?php esc_html_e( 'Text', 'infocoche-informes' ); ?>
					<textarea id="ic-body" name="<?php echo esc_attr( $this->field( 'email_body' ) ); ?>" rows="8"><?php echo esc_textarea( $o['email_body'] ); ?></textarea></label>
				<div class="ic-tags"><span class="ic-muted"><?php esc_html_e( 'Insert:', 'infocoche-informes' ); ?></span>
					<?php
					$tags = array(
						'{cliente}'   => __( 'name', 'infocoche-informes' ),
						'{matricula}' => __( 'plate', 'infocoche-informes' ),
						'{marca}'     => __( 'your brand', 'infocoche-informes' ),
						'{dias}'      => __( 'link days', 'infocoche-informes' ),
					);
					foreach ( $tags as $tag => $help ) {
						printf( '<button type="button" class="ic-chip" data-ic-tag="%1$s">%2$s</button>', esc_attr( $tag ), esc_html( $help ) );
					}
					?>
				</div>
				<p class="ic-muted ic-small"><?php esc_html_e( 'Leave a blank line between paragraphs. If the customer gives no name, «Hola {cliente}:» becomes «Hola:». The download button and the attached PDF are added automatically.', 'infocoche-informes' ); ?></p>
				<label class="ic-field"><?php esc_html_e( 'Footer', 'infocoche-informes' ); ?>
					<textarea id="ic-footer" name="<?php echo esc_attr( $this->field( 'email_footer' ) ); ?>" rows="2" placeholder="<?php esc_attr_e( 'Company name, address, phone…', 'infocoche-informes' ); ?>"><?php echo esc_textarea( $o['email_footer'] ); ?></textarea></label>
			</section>
			<div class="ic-savebar"><button type="submit" class="ic-btn ic-btn-primary ic-btn-lg"><?php esc_html_e( 'Save changes', 'infocoche-informes' ); ?></button></div>
		</form>
	</div>

	<aside class="ic-card ic-sticky">
		<h2 class="ic-h2"><?php esc_html_e( 'What your customer receives', 'infocoche-informes' ); ?></h2>
		<?php list( $subject, $html ) = $this->p->fulfillment->customer_email( '1234BCD', home_url( '/' ), 'Ana' ); ?>
		<div class="ic-mail-subject"><?php echo esc_html( $subject ); ?></div>
		<iframe class="ic-mail-frame" title="<?php esc_attr_e( 'Email preview', 'infocoche-informes' ); ?>" srcdoc="<?php echo esc_attr( $html ); ?>" sandbox=""></iframe>
		<p class="ic-muted ic-small"><?php esc_html_e( 'With the PDF attached and only your brand. Updates when you save.', 'infocoche-informes' ); ?></p>
	</aside>
</div>
