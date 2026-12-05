<?php
/**
 * Ajustes > Avanzado: PDF retention, proxy, diagnostics, developer tools.
 *
 * @var Infocoche_Informes_Admin    $this
 * @var Infocoche_Informes_Settings $s
 * @var array       $o
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template included inside Infocoche_Informes_Admin::view()/part(): its variables are local to that method, not globals.
?>
<div class="ic-grid2">
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ic-card ic-stack">
		<?php $this->form_head( 'settings', 'advanced' ); ?>
		<div class="ic-cardhead"><span class="ic-cardhead-ico"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'server', 16 ), Infocoche_Informes_Admin::allowed_html() ); ?></span>
			<div><h2 class="ic-h2"><?php esc_html_e( 'How it works', 'infocoche-informes' ); ?></h2>
			<span class="ic-muted"><?php esc_html_e( 'Usually there\'s nothing to change here.', 'infocoche-informes' ); ?></span></div></div>
		<div class="ic-rules">
			<div class="ic-rule">
				<span class="ic-rule-ico"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'file', 15 ), Infocoche_Informes_Admin::allowed_html() ); ?></span>
				<span class="ic-rule-text ic-rule-col"><strong><?php esc_html_e( 'Copy of the PDFs on your site', 'infocoche-informes' ); ?></strong>
					<small class="ic-muted"><?php esc_html_e( 'Your customer already has it by email. The PDF is deleted, not the request.', 'infocoche-informes' ); ?></small></span>
				<label class="ic-inline ic-days"><?php esc_html_e( 'Delete after', 'infocoche-informes' ); ?>
					<input type="number" min="0" max="3650" class="ic-num" name="<?php echo esc_attr( $this->field( 'pdf_retention_days' ) ); ?>" value="<?php echo (int) $o['pdf_retention_days']; ?>" aria-describedby="ic-days-help">
					<?php esc_html_e( 'days', 'infocoche-informes' ); ?></label>
			</div>
			<div class="ic-rule">
				<span class="ic-rule-ico"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'shield', 15 ), Infocoche_Informes_Admin::allowed_html() ); ?></span>
				<span class="ic-rule-text ic-rule-col"><strong><?php esc_html_e( 'Cloudflare or a proxy in front of your site', 'infocoche-informes' ); ?></strong>
					<small class="ic-muted"><?php esc_html_e( 'Used to limit orders per visitor. Only set it if your site uses one.', 'infocoche-informes' ); ?></small></span>
				<div class="ic-seg ic-seg-sm" role="radiogroup" aria-label="<?php esc_attr_e( 'Proxy', 'infocoche-informes' ); ?>">
					<?php foreach ( array( '' => __( 'No', 'infocoche-informes' ), 'cf' => 'Cloudflare', 'xff' => __( 'Other', 'infocoche-informes' ) ) as $v => $l ) : ?>
						<label><input type="radio" name="<?php echo esc_attr( $this->field( 'proxy_header' ) ); ?>" value="<?php echo esc_attr( $v ); ?>" <?php checked( $o['proxy_header'], $v ); ?>><span><?php echo esc_html( $l ); ?></span></label>
					<?php endforeach; ?>
				</div>
			</div>
		</div>
		<small class="ic-muted" id="ic-days-help"><?php esc_html_e( 'With 0 days the PDFs are never deleted.', 'infocoche-informes' ); ?></small>
		<div><button type="submit" class="ic-btn ic-btn-primary"><?php esc_html_e( 'Save changes', 'infocoche-informes' ); ?></button></div>
	</form>

	<section class="ic-card ic-stack">
		<div class="ic-cardhead"><span class="ic-cardhead-ico"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'info', 16 ), Infocoche_Informes_Admin::allowed_html() ); ?></span>
			<div><h2 class="ic-h2"><?php esc_html_e( 'If something fails', 'infocoche-informes' ); ?></h2>
			<span class="ic-muted"><?php esc_html_e( 'This way we can help before you write to us.', 'infocoche-informes' ); ?></span></div></div>
		<ul class="ic-facts ic-whosees">
			<li><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'users', 15 ), Infocoche_Informes_Admin::allowed_html() ); ?><div><strong><?php esc_html_e( 'Your customer', 'infocoche-informes' ); ?></strong><small><?php esc_html_e( 'If they already paid, they see that we\'ll email the report as soon as it\'s ready. If not, to try again in a few minutes. They never see technical details.', 'infocoche-informes' ); ?></small></div></li>
			<li><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'mail', 15 ), Infocoche_Informes_Admin::allowed_html() ); ?><div><strong><?php esc_html_e( 'You', 'infocoche-informes' ); ?></strong><?php /* translators: %s admin email */ ?><small><?php echo esc_html( sprintf( __( 'An email to %s with the customer, whether they paid, the reason and a link to the request to retry it. It also shows in Home and Requests, and on Telegram if you turn it on below.', 'infocoche-informes' ), get_option( 'admin_email' ) ) ); ?></small></div></li>
			<li><img src="<?php echo esc_url( INFOCOCHE_INFORMES_URL . 'assets/img/infocoche-icon.png' ); ?>" alt="" width="15" height="15"><div><strong><?php esc_html_e( 'Info Coche', 'infocoche-informes' ); ?></strong><small><?php esc_html_e( 'What failed and in which version, without your customers\' data, so we can help before you write to us.', 'infocoche-informes' ); ?></small></div></li>
		</ul>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ic-stack">
			<?php $this->form_head( 'settings', 'advanced', array( 'share_errors' ) ); ?>
			<?php $this->toggle( 'share_errors', __( 'Report errors to Info Coche', 'infocoche-informes' ), __( 'What failed and the plugin version; never your customers\' data.', 'infocoche-informes' ) ); ?>
			<div><button type="submit" class="ic-btn ic-btn-ghost ic-btn-sm"><?php esc_html_e( 'Save', 'infocoche-informes' ); ?></button></div>
		</form>
		<div class="ic-actions">
			<a class="ic-btn ic-btn-primary" href="<?php echo esc_url( $this->url( 'settings', array( 'tab' => 'advanced', 'diag' => 'review' ) ) . '#ic-diag' ); ?>"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'send', 13 ), Infocoche_Informes_Admin::allowed_html() ); ?><?php esc_html_e( 'Send diagnostics to Info Coche', 'infocoche-informes' ); ?></a>
			<a class="ic-btn ic-btn-ghost" href="<?php echo esc_url( $this->action_url( 'diag' ) ); ?>"><?php esc_html_e( 'Download it', 'infocoche-informes' ); ?></a>
		</div>
		<?php if ( isset( $_GET['diag'] ) && 'review' === $_GET['diag'] ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only shows a screen. ?>
			<?php $ic_diag = $this->p->logger->build_diagnostics( true ); ?>
			<form id="ic-diag" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ic-stack ic-diag-review">
				<input type="hidden" name="action" value="infocoche_informes_send_diag">
				<?php wp_nonce_field( 'infocoche_informes_send_diag_0' ); ?>
				<strong><?php esc_html_e( 'This is exactly what will be sent', 'infocoche-informes' ); ?></strong>
				<p class="ic-muted ic-small"><?php esc_html_e( 'It goes to Info Coche (api.infocoche.net) with your site address, only once and only when you press Send. It has no keys and nothing about your customers: just your settings, the versions and the last errors as codes (which step failed and its error code). The log stays on your site; if we need it, download it and send it to us.', 'infocoche-informes' ); ?></p>
				<pre class="ic-diag-pre"><?php echo esc_html( wp_json_encode( $ic_diag, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ); ?></pre>
				<label class="ic-check"><input type="checkbox" name="ic_diag_consent" value="1" required> <?php esc_html_e( 'I agree to send this to Info Coche', 'infocoche-informes' ); ?></label>
				<div class="ic-actions"><button type="submit" class="ic-btn ic-btn-primary"><?php esc_html_e( 'Send', 'infocoche-informes' ); ?></button>
					<a class="ic-btn ic-btn-ghost" href="<?php echo esc_url( $this->url( 'settings', array( 'tab' => 'advanced' ) ) ); ?>"><?php esc_html_e( 'Cancel', 'infocoche-informes' ); ?></a></div>
			</form>
		<?php endif; ?>
		<details class="ic-more"><summary><?php esc_html_e( 'View the log', 'infocoche-informes' ); ?></summary>
			<textarea readonly rows="14" class="ic-log"><?php echo esc_textarea( $this->p->logger->get_tail( 200 ) ); ?></textarea>
			<p><a class="ic-link ic-danger" href="<?php echo esc_url( $this->action_url( 'clearlog' ) ); ?>" onclick="return confirm('<?php echo esc_js( __( 'Delete the log?', 'infocoche-informes' ) ); ?>');"><?php esc_html_e( 'Delete log', 'infocoche-informes' ); ?></a></p></details>
	</section>

	<?php if ( current_user_can( 'update_plugins' ) ) : ?>
		<?php $auto = Infocoche_Informes_Connect::auto_update_on(); ?>
		<section class="ic-card ic-stack">
			<div class="ic-cardhead"><span class="ic-cardhead-ico"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'check', 16 ), Infocoche_Informes_Admin::allowed_html() ); ?></span>
				<div><h2 class="ic-h2"><?php esc_html_e( 'Updates', 'infocoche-informes' ); ?></h2>
				<?php /* translators: %s version */ ?>
				<span class="ic-muted"><?php echo esc_html( sprintf( __( 'Version %s.', 'infocoche-informes' ), INFOCOCHE_INFORMES_VERSION ) ); ?> <?php echo esc_html( $auto ? __( 'WordPress updates it automatically.', 'infocoche-informes' ) : __( 'Automatic updates are off: you\'ll have to update it by hand in Plugins.', 'infocoche-informes' ) ); ?></span></div></div>
			<div class="ic-actions"><a class="ic-btn <?php echo $auto ? 'ic-btn-ghost' : 'ic-btn-primary'; ?>" href="<?php echo esc_url( $this->action_url( 'autoupdate', 0, array( 'on' => $auto ? 0 : 1 ) ) ); ?>"><?php echo esc_html( $auto ? __( 'Turn off automatic updates', 'infocoche-informes' ) : __( 'Turn on automatic updates', 'infocoche-informes' ) ); ?></a></div>
		</section>
	<?php endif; ?>

	<section class="ic-card ic-stack">
		<details class="ic-more" <?php echo $o['tg_chat'] ? 'open' : ''; ?>>
			<summary><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'send', 13 ), Infocoche_Informes_Admin::allowed_html() ); ?> <?php esc_html_e( 'Telegram alerts', 'infocoche-informes' ); ?></summary>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ic-stack">
				<?php $this->form_head( 'settings', 'advanced', array( 'tg_sales', 'tg_requests', 'tg_errors' ) ); ?>
				<p class="ic-muted ic-small"><?php esc_html_e( 'To get this site\'s sales and errors in a Telegram group or channel. Create a bot with @BotFather, add it to the group and paste its token and the chat id here.', 'infocoche-informes' ); ?></p>
				<div class="ic-row2">
					<label class="ic-field"><?php esc_html_e( 'Bot token', 'infocoche-informes' ); ?>
						<input type="password" name="<?php echo esc_attr( $this->field( 'tg_token' ) ); ?>" value="" autocomplete="new-password" placeholder="<?php echo $o['tg_token'] ? esc_attr__( '•••••••• saved', 'infocoche-informes' ) : '123456:ABC…'; ?>"></label>
					<label class="ic-field"><?php esc_html_e( 'Chat', 'infocoche-informes' ); ?>
						<input type="text" name="<?php echo esc_attr( $this->field( 'tg_chat' ) ); ?>" value="<?php echo esc_attr( $o['tg_chat'] ); ?>" placeholder="-1001234567890"></label>
				</div>
				<?php
				$this->toggle( 'tg_sales', __( 'Sales', 'infocoche-informes' ) );
				$this->toggle( 'tg_requests', __( 'Requests you have to send yourself', 'infocoche-informes' ) );
				$this->toggle( 'tg_errors', __( 'Errors', 'infocoche-informes' ) );
				?>
				<div class="ic-actions"><button type="submit" class="ic-btn ic-btn-primary"><?php esc_html_e( 'Save', 'infocoche-informes' ); ?></button>
					<?php if ( $o['tg_token'] && $o['tg_chat'] ) : ?><a class="ic-btn ic-btn-ghost" href="<?php echo esc_url( $this->action_url( 'tg_test' ) ); ?>"><?php esc_html_e( 'Send a test message', 'infocoche-informes' ); ?></a><?php endif; ?></div>
			</form>
		</details>
	</section>

	<section class="ic-card ic-stack">
		<h2 class="ic-h2"><?php esc_html_e( 'For developers', 'infocoche-informes' ); ?></h2>
		<p class="ic-muted"><?php esc_html_e( 'Filters and actions to plug in your own logic (another gateway, a CRM, WooCommerce):', 'infocoche-informes' ); ?></p>
		<pre class="ic-pre">infocoche_informes_can_request ( $can, $plate, $ctx )
infocoche_informes_before_request ( $plate, $ctx )
infocoche_informes_after_request ( $request_id, $api_result, $ctx )
infocoche_informes_global_limit ( $max, $status )</pre>
		<details class="ic-more"><summary><?php esc_html_e( 'Convert base64 to PDF', 'infocoche-informes' ); ?></summary>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ic-stack">
				<input type="hidden" name="action" value="infocoche_informes_b64"><?php wp_nonce_field( 'infocoche_informes_b64_0' ); ?>
				<textarea name="b64" rows="5" class="ic-log" placeholder="JVBERi0xLj..."></textarea>
				<div><button type="submit" class="ic-btn ic-btn-ghost"><?php esc_html_e( 'Download PDF', 'infocoche-informes' ); ?></button></div>
			</form></details>
	</section>
</div>
