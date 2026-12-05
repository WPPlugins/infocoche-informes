<?php
/**
 * Ajustes > Cuenta: the connection with Info Coche and the balance alerts.
 *
 * @var Infocoche_Informes_Admin    $this
 * @var Infocoche_Informes_Settings $s
 * @var array       $o
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template included inside Infocoche_Informes_Admin::view()/part(): its variables are local to that method, not globals.
$st   = $this->p->connect->status();
$info = Infocoche_Informes_Connect::info();
?>
<div class="ic-grid2">
	<section class="ic-card ic-stack">
		<div class="ic-cardhead"><span class="ic-cardhead-ico"><img src="<?php echo esc_url( INFOCOCHE_INFORMES_URL . 'assets/img/infocoche-icon.png' ); ?>" alt="" width="34" height="34"></span>
			<div><h2 class="ic-h2"><?php esc_html_e( 'Your Info Coche account', 'infocoche-informes' ); ?></h2>
			<?php if ( 'ok' === $st['state'] ) : ?><span class="ic-muted"><?php echo esc_html( $st['email'] ); ?></span><?php endif; ?></div></div>
		<?php if ( 'ok' === $st['state'] ) : ?>
			<ul class="ic-facts">
				<li><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'coins', 15 ), Infocoche_Informes_Admin::allowed_html() ); ?><span><?php esc_html_e( 'Credits', 'infocoche-informes' ); ?></span><strong><?php echo null === $st['credits'] ? '—' : esc_html( number_format_i18n( $st['credits'] ) ); ?></strong></li>
				<li><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'server', 15 ), Infocoche_Informes_Admin::allowed_html() ); ?><span><?php esc_html_e( 'Environment', 'infocoche-informes' ); ?></span><strong><?php echo 'pre' === $st['env'] ? esc_html__( 'Test', 'infocoche-informes' ) : esc_html__( 'Production', 'infocoche-informes' ); ?></strong></li>
				<li><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'car', 15 ), Infocoche_Informes_Admin::allowed_html() ); ?><span><?php esc_html_e( 'DGT service', 'infocoche-informes' ); ?></span>
					<strong><?php echo wp_kses( 'down' === $st['dgt'] ? '<span class="ic-badge ic-badge-err">' . Infocoche_Informes_Admin::icon( 'alert', 12 ) . esc_html__( 'Down', 'infocoche-informes' ) . '</span>' : '<span class="ic-badge ic-badge-ok">' . Infocoche_Informes_Admin::icon( 'check', 12 ) . esc_html__( 'Working', 'infocoche-informes' ) . '</span>', Infocoche_Informes_Admin::allowed_html() ); ?></strong></li>
				<?php if ( ! empty( $info['connected_at'] ) ) : ?>
					<li><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'link', 15 ), Infocoche_Informes_Admin::allowed_html() ); ?><span><?php esc_html_e( 'Connected on', 'infocoche-informes' ); ?></span><strong><?php echo esc_html( wp_date( 'd/m/Y', $info['connected_at'] ) ); ?></strong></li>
				<?php endif; ?>
				<?php /* translators: %s human time */ ?>
				<li><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'refresh', 15 ), Infocoche_Informes_Admin::allowed_html() ); ?><span><?php esc_html_e( 'Checked', 'infocoche-informes' ); ?></span><strong><?php echo esc_html( sprintf( __( '%s ago', 'infocoche-informes' ), human_time_diff( $st['checked'] ) ) ); ?> · <button type="button" class="ic-link ic-js-health"><?php esc_html_e( 'Check now', 'infocoche-informes' ); ?></button></strong></li>
			</ul>
			<div class="ic-actions">
				<?php if ( current_user_can( Infocoche_Informes_Caps::RECHARGE ) ) : ?>
					<a class="ic-btn ic-btn-primary" href="<?php echo esc_url( Infocoche_Informes_Connect::go_url( 'packs' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Top up credits', 'infocoche-informes' ); ?> <?php echo wp_kses( Infocoche_Informes_Admin::icon( 'external', 12 ), Infocoche_Informes_Admin::allowed_html() ); ?></a>
					<a class="ic-btn ic-btn-ghost" href="<?php echo esc_url( Infocoche_Informes_Connect::go_url( 'stats' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open my account', 'infocoche-informes' ); ?></a>
				<?php endif; ?>
				<a class="ic-link ic-danger ic-push" href="<?php echo esc_url( $this->action_url( 'disconnect' ) ); ?>" onclick="return confirm('<?php echo esc_js( __( 'Disconnect this site from Info Coche? It won\'t be able to request reports until you connect it again.', 'infocoche-informes' ) ); ?>');"><?php esc_html_e( 'Disconnect', 'infocoche-informes' ); ?></a>
			</div>
		<?php else : ?>
			<?php if ( 'error' === $st['state'] ) : ?>
				<div class="ic-note ic-note-err"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'alert' ), Infocoche_Informes_Admin::allowed_html() ); ?><span><?php echo esc_html( $st['message'] ); ?></span></div>
			<?php endif; ?>
			<?php $this->part( 'connect', array( 'page' => 'settings' ) ); ?>
		<?php endif; ?>
	</section>

	<section class="ic-card ic-stack" id="ic-alerts">
		<div class="ic-cardhead"><span class="ic-cardhead-ico"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'bell', 18 ), Infocoche_Informes_Admin::allowed_html() ); ?></span>
			<div><h2 class="ic-h2"><?php esc_html_e( 'Balance alerts', 'infocoche-informes' ); ?></h2>
			<span class="ic-muted"><?php esc_html_e( 'We email you before you run out of credits.', 'infocoche-informes' ); ?></span></div></div>
		<?php
		$alerts = 'ok' === $st['state'] ? $this->p->api->credit_alerts() : null;
		$a_ok   = $alerts && 200 === (int) $alerts['code'];
		$a      = $a_ok ? $alerts['body'] : array();
		if ( $a_ok ) {
			update_option( 'infocoche_informes_alert_below', ! empty( $a['creditsOn'] ) ? (int) $a['creditsBelow'] : 0, false );
		}
		?>
		<?php if ( 'ok' !== $st['state'] ) : ?>
			<p class="ic-muted"><?php esc_html_e( 'Connect your account first.', 'infocoche-informes' ); ?></p>
		<?php elseif ( ! $a_ok ) : ?>
			<p class="ic-muted"><?php echo esc_html( Infocoche_Informes_Api_Client::explain( $alerts ) ); ?></p>
		<?php else : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ic-stack">
				<input type="hidden" name="action" value="infocoche_informes_save_alerts">
				<?php wp_nonce_field( 'infocoche_informes_save_alerts_0' ); ?>
				<div class="ic-rules">
					<div class="ic-rule">
						<span class="ic-rule-ico"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'coins', 16 ), Infocoche_Informes_Admin::allowed_html() ); ?></span>
						<span class="ic-rule-text"><?php esc_html_e( 'When fewer than', 'infocoche-informes' ); ?>
							<input type="number" min="1" name="creditsBelow" value="<?php echo (int) $a['creditsBelow']; ?>" class="ic-num" aria-label="<?php esc_attr_e( 'Credits', 'infocoche-informes' ); ?>">
							<?php esc_html_e( 'credits remain', 'infocoche-informes' ); ?></span>
						<label class="ic-toggle ic-toggle-only"><input type="checkbox" name="creditsOn" value="1" <?php checked( ! empty( $a['creditsOn'] ) ); ?>><span class="ic-switch"></span><span class="screen-reader-text"><?php esc_html_e( 'Turn on', 'infocoche-informes' ); ?></span></label>
					</div>
					<div class="ic-rule">
						<span class="ic-rule-ico"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'clock', 16 ), Infocoche_Informes_Admin::allowed_html() ); ?></span>
						<span class="ic-rule-text"><?php esc_html_e( 'When, at the current pace, fewer than', 'infocoche-informes' ); ?>
							<input type="number" min="1" max="90" name="daysBelow" value="<?php echo (int) $a['daysBelow']; ?>" class="ic-num" aria-label="<?php esc_attr_e( 'Days', 'infocoche-informes' ); ?>">
							<?php esc_html_e( 'days remain', 'infocoche-informes' ); ?></span>
						<label class="ic-toggle ic-toggle-only"><input type="checkbox" name="daysOn" value="1" <?php checked( ! empty( $a['daysOn'] ) ); ?>><span class="ic-switch"></span><span class="screen-reader-text"><?php esc_html_e( 'Turn on', 'infocoche-informes' ); ?></span></label>
					</div>
				</div>
				<label class="ic-field"><span class="ic-label-ico"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'mail', 13 ), Infocoche_Informes_Admin::allowed_html() ); ?> <?php esc_html_e( 'Send to', 'infocoche-informes' ); ?></span>
					<input type="text" name="emails" value="<?php echo esc_attr( implode( ', ', (array) $a['emails'] ) ); ?>"><small><?php esc_html_e( 'Separate several with commas.', 'infocoche-informes' ); ?></small></label>
				<div><button type="submit" class="ic-btn ic-btn-primary"><?php esc_html_e( 'Save alerts', 'infocoche-informes' ); ?></button></div>
			</form>
		<?php endif; ?>
	</section>
</div>
