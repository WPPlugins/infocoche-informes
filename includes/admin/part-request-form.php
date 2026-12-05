<?php
/**
 * One report: the form and, next to it, its progress step by step. The
 * request runs in the background (admin.js): it keeps going if the page is
 * closed and shows up in Peticiones.
 *
 * @var Infocoche_Informes_Admin $this
 * @var bool     $compact Smaller version for Inicio.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template included inside Infocoche_Informes_Admin::view()/part(): its variables are local to that method, not globals.
$compact = ! empty( $compact );
$steps   = array(
	'dgt'   => array( __( 'Requesting the report from the DGT', 'infocoche-informes' ), __( 'It usually takes 5 to 20 seconds', 'infocoche-informes' ), __( 'Official report received', 'infocoche-informes' ) ),
	'pdf'   => array( __( 'Preparing the PDF', 'infocoche-informes' ), __( 'We keep it on your site', 'infocoche-informes' ), __( 'PDF ready', 'infocoche-informes' ) ),
	/* translators: %s customer email */
	'email' => array( __( 'Sending the email to %s', 'infocoche-informes' ), __( 'With your brand and the PDF attached', 'infocoche-informes' ), __( 'Sent', 'infocoche-informes' ) ),
	/* translators: %s mail server */
	'done'  => array( __( 'Delivered to the mail server', 'infocoche-informes' ), __( 'Waiting for confirmation', 'infocoche-informes' ), __( 'Accepted by %s', 'infocoche-informes' ) ),
);
$texts   = array(
	'steps'      => $steps,
	'queued'     => __( 'Queued, starting shortly', 'infocoche-informes' ),
	'ready'      => __( 'Done. You can download it now.', 'infocoche-informes' ),
	/* translators: %s customer name or email */
	'mailed'     => __( 'Done. %s has it in their inbox.', 'infocoche-informes' ),
	'mailFailed' => __( 'The report is ready, but the email did not go out. Download it or resend it from Requests.', 'infocoche-informes' ),
	'failed'     => __( 'Could not be generated', 'infocoche-informes' ),
	/* translators: %s plate */
	'title'      => __( 'Report for %s', 'infocoche-informes' ),
	'wp_mail'    => __( 'your site\'s mail', 'infocoche-informes' ),
);
$st      = $this->status();
?>
<div class="ic-reqbox <?php echo $compact ? 'is-compact' : ''; ?>" data-ic-request data-texts="<?php echo esc_attr( wp_json_encode( $texts ) ); ?>">
	<form class="ic-card ic-reqform" novalidate>
		<?php if ( ! $compact ) : ?>
			<p class="ic-muted"><?php esc_html_e( 'For customers who come to the office or write to you. Uses 1 credit; repeating a plate within 24 hours doesn\'t use another.', 'infocoche-informes' ); ?></p>
		<?php endif; ?>
		<label class="ic-field"><?php esc_html_e( 'Plate', 'infocoche-informes' ); ?>
			<input type="text" name="plate" class="ic-plate-input" maxlength="17" autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="<?php echo $this->p->settings->is_test() ? '0000 BBB' : '1234 BCD'; ?>" required></label>
		<div class="ic-row2">
			<label class="ic-field"><?php esc_html_e( 'Customer name', 'infocoche-informes' ); ?> <small><?php esc_html_e( 'optional', 'infocoche-informes' ); ?></small>
				<input type="text" name="name" maxlength="120" autocomplete="off"></label>
			<label class="ic-field"><?php esc_html_e( 'Customer email', 'infocoche-informes' ); ?> <small><?php esc_html_e( 'optional; otherwise you download it', 'infocoche-informes' ); ?></small>
				<input type="email" name="email" autocomplete="off" placeholder="cliente@ejemplo.com"></label>
		</div>
		<button type="submit" class="ic-btn ic-btn-primary ic-btn-lg" <?php disabled( 'none' === $st['state'] ); ?>><?php esc_html_e( 'Request report · 1 credit', 'infocoche-informes' ); ?></button>
		<p class="ic-formerr" role="alert" hidden></p>
	</form>
	<section class="ic-card ic-progress" aria-live="polite">
		<div class="ic-progress-idle">
			<?php echo wp_kses( Infocoche_Informes_Admin::icon( 'list', 40 ), Infocoche_Informes_Admin::allowed_html() ); ?>
			<strong><?php esc_html_e( 'You\'ll see the progress here', 'infocoche-informes' ); ?></strong>
			<span><?php esc_html_e( 'Press «Request report» and we\'ll show each step: the DGT, the PDF and the email.', 'infocoche-informes' ); ?></span>
		</div>
		<div class="ic-progress-run" hidden>
			<div class="ic-progress-head"><h2></h2><span class="ic-muted ic-elapsed"></span></div>
			<ol class="ic-steps"></ol>
			<div class="ic-progress-end" hidden>
				<strong class="ic-progress-msg"></strong>
				<div class="ic-actions">
					<a class="ic-btn ic-btn-primary ic-dl" href="#"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'download', 16 ), Infocoche_Informes_Admin::allowed_html() ); ?><?php esc_html_e( 'Download PDF', 'infocoche-informes' ); ?></a>
					<a class="ic-btn ic-btn-ghost ic-see" href="#"><?php esc_html_e( 'See in requests', 'infocoche-informes' ); ?></a>
					<button type="button" class="ic-btn ic-btn-ghost ic-again"><?php esc_html_e( 'Request another', 'infocoche-informes' ); ?></button>
				</div>
			</div>
		</div>
	</section>
</div>
