<?php
/**
 * Detail of one request: who, what, and its history (asked, paid, report,
 * email, downloaded), with the actions that make sense for its status.
 *
 * @var Infocoche_Informes_Admin $this
 * @var object   $r
 * @var string   $close_url
 * @var string   $client_url
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template included inside Infocoche_Informes_Admin::view()/part(): its variables are local to that method, not globals.
$events = array();
$who    = $r->requested_by ? get_userdata( (int) $r->requested_by ) : null;
$origin = array(
	'form'  => __( 'Ordered on your site', 'infocoche-informes' ),
	'admin' => __( 'Ordered from the office', 'infocoche-informes' ),
	'bulk'  => __( 'Ordered in a batch', 'infocoche-informes' ),
);
$events[] = array( 'done', isset( $origin[ $r->source ] ) ? $origin[ $r->source ] : __( 'Ordered', 'infocoche-informes' ), $r->created_at, $who ? $who->display_name : ( $r->requester_ip ? 'IP ' . $r->requester_ip : '' ) );
if ( ! empty( $r->terms_accepted_at ) ) {
	/* translators: %s url */
	$events[] = array( 'done', __( 'Accepted the terms of sale', 'infocoche-informes' ), $r->terms_accepted_at, $r->terms_url );
}
if ( 'AWAITING_PAYMENT' === $r->status ) {
	$events[] = array( 'wait', __( 'Waiting for payment', 'infocoche-informes' ), '', __( 'If the customer paid and closed the tab, press «Check payment».', 'infocoche-informes' ) );
} elseif ( 'CANCELLED' === $r->status ) {
	$events[] = array( 'muted', __( 'The customer did not finish paying', 'infocoche-informes' ), $r->updated_at, '' );
}
if ( $r->paid_at ) {
	/* translators: %s money */
	$events[] = array( 'done', sprintf( __( 'Paid by card · %s', 'infocoche-informes' ), Infocoche_Informes_Fulfillment::money( (int) $r->amount_cents ) ), $r->paid_at, '' );
}
if ( 'PENDING' === $r->status ) {
	$events[] = array( 'wait', __( 'Waiting for you to generate it', 'infocoche-informes' ), '', __( 'Once you\'ve been paid, press «Generate and send».', 'infocoche-informes' ) );
}
if ( in_array( $r->status, array( 'QUEUED', 'PROCESSING' ), true ) ) {
	$events[] = array( 'info', __( 'Being generated now', 'infocoche-informes' ), '', '' );
}
if ( $r->report_at ) {
	$events[] = array( 'done', __( 'Report received from the DGT', 'infocoche-informes' ), $r->report_at, 200 === (int) $r->http_code ? __( 'Already ordered in 24 h: no charge', 'infocoche-informes' ) : '' );
}
if ( 'ERROR' === $r->status ) {
	$events[] = array( 'err', __( 'Could not be generated', 'infocoche-informes' ), $r->updated_at, $r->message );
}
if ( $r->target_email && 'OK' === $r->status ) {
	if ( $r->emailed_at ) {
		$via = 'wp_mail' === $r->mail_info ? __( 'your site\'s mail', 'infocoche-informes' ) : $r->mail_info;
		/* translators: %s server */
		$events[] = array( 'done', __( 'Email sent', 'infocoche-informes' ), $r->emailed_at, $via ? sprintf( __( 'Accepted by %s', 'infocoche-informes' ), $via ) : '' );
	} else {
		$events[] = array( 'err', __( 'The email did not go out', 'infocoche-informes' ), '', $r->mail_info ? $r->mail_info : $r->message );
	}
}
if ( $r->downloaded_at ) {
	/* translators: %d times */
	$events[] = array( 'done', __( 'Downloaded by the customer', 'infocoche-informes' ), $r->downloaded_at, (int) $r->download_count > 1 ? sprintf( __( '%d times', 'infocoche-informes' ), (int) $r->download_count ) : '' );
} elseif ( 'OK' === $r->status && $r->target_email ) {
	$events[] = array( 'muted', __( 'The customer has not downloaded it from the link yet', 'infocoche-informes' ), '', __( 'They may have opened the attachment.', 'infocoche-informes' ) );
}
// What people did by hand: notes and manual status changes, with who.
foreach ( Infocoche_Informes_Storage::notes( $r ) as $n ) {
	$u    = ! empty( $n['user'] ) ? get_userdata( (int) $n['user'] ) : null;
	$who2 = $u ? $u->display_name : __( 'Someone', 'infocoche-informes' );
	if ( 'status' === $n['kind'] ) {
		$to       = Infocoche_Informes_Admin::status_info( $n['to'] );
		/* translators: 1: status, 2: person */
		$events[] = array( 'person', sprintf( __( 'Marked as «%1$s» by %2$s', 'infocoche-informes' ), $to[2], $who2 ), $n['at'], $n['text'] );
	} else {
		/* translators: %s person */
		$events[] = array( 'note', sprintf( __( 'Note from %s', 'infocoche-informes' ), $who2 ), $n['at'], $n['text'] );
	}
}
$ico = array( 'done' => 'check', 'wait' => 'clock', 'info' => 'refresh', 'err' => 'alert', 'muted' => 'info', 'person' => 'user', 'note' => 'list' );
$has_pdf = 'OK' === $r->status && $r->pdf_path && file_exists( $r->pdf_path );
?>
<aside class="ic-card ic-detail" aria-label="<?php esc_attr_e( 'Request details', 'infocoche-informes' ); ?>">
	<div class="ic-detail-head">
		<span class="ic-plate ic-plate-lg"><?php echo esc_html( $r->plate ); ?></span>
		<a class="ic-detail-close" href="<?php echo esc_url( $close_url ); ?>" aria-label="<?php esc_attr_e( 'Close', 'infocoche-informes' ); ?>"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'x', 18 ), Infocoche_Informes_Admin::allowed_html() ); ?></a>
	</div>
	<div class="ic-detail-meta">
		<?php echo wp_kses( Infocoche_Informes_Admin::badge( $r->status ), Infocoche_Informes_Admin::allowed_html() ); ?>
		<?php if ( $r->amount_cents ) : ?><strong><?php echo esc_html( Infocoche_Informes_Fulfillment::money( (int) $r->amount_cents ) ); ?></strong><?php endif; ?>
	</div>
	<?php $bill = ! empty( $r->billing ) ? json_decode( $r->billing, true ) : null; ?>
	<?php if ( $r->customer_name || $r->target_email || ! empty( $r->customer_dni ) || ! empty( $r->customer_phone ) ) : ?>
		<div class="ic-detail-client">
			<?php if ( $r->customer_name ) : ?><strong><?php echo esc_html( $r->customer_name ); ?></strong><?php endif; ?>
			<?php if ( $r->target_email ) : ?><span><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'mail', 12 ), Infocoche_Informes_Admin::allowed_html() ); ?> <?php echo esc_html( $r->target_email ); ?></span><?php endif; ?>
			<?php if ( ! empty( $r->customer_dni ) ) : ?><span><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'idcard', 12 ), Infocoche_Informes_Admin::allowed_html() ); ?> <?php echo esc_html( $r->customer_dni ); ?></span><?php endif; ?>
			<?php if ( ! empty( $r->customer_phone ) ) : ?><span><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'phone', 12 ), Infocoche_Informes_Admin::allowed_html() ); ?> <a href="tel:<?php echo esc_attr( preg_replace( '/[^0-9+]/', '', $r->customer_phone ) ); ?>"><?php echo esc_html( $r->customer_phone ); ?></a></span><?php endif; ?>
			<?php if ( $client_url ) : ?><a class="ic-link" href="<?php echo esc_url( $client_url ); ?>"><?php esc_html_e( 'See all from this customer', 'infocoche-informes' ); ?></a><?php endif; ?>
		</div>
	<?php endif; ?>
	<?php if ( is_array( $bill ) ) : ?>
		<div class="ic-detail-client ic-detail-bill">
			<small class="ic-muted"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'invoice', 12 ), Infocoche_Informes_Admin::allowed_html() ); ?> <?php esc_html_e( 'Wants an invoice', 'infocoche-informes' ); ?></small>
			<strong><?php echo esc_html( $bill['name'] ); ?></strong>
			<span><?php echo esc_html( $bill['nif'] ); ?></span>
			<span><?php echo esc_html( $bill['address'] . ', ' . $bill['zip'] . ' ' . $bill['city'] ); ?></span>
		</div>
	<?php endif; ?>
	<ol class="ic-timeline">
		<?php foreach ( $events as $e ) : ?>
			<li class="is-<?php echo esc_attr( $e[0] ); ?>">
				<span class="ic-tl-dot"><?php echo wp_kses( Infocoche_Informes_Admin::icon( $ico[ $e[0] ], 14 ), Infocoche_Informes_Admin::allowed_html() ); ?></span>
				<div><strong><?php echo esc_html( $e[1] ); ?></strong>
					<?php if ( $e[2] ) : ?><time><?php echo esc_html( $this->local_time( $e[2] ) ); ?></time><?php endif; ?>
					<?php if ( $e[3] ) : ?><small><?php echo esc_html( $e[3] ); ?></small><?php endif; ?></div>
			</li>
		<?php endforeach; ?>
	</ol>
	<?php if ( 'OK' === $r->status && $r->message && Infocoche_Informes_Fulfillment::MAIL_FAILED !== $r->message ) : ?>
		<p class="ic-muted ic-small"><?php echo esc_html( $r->message ); ?></p>
	<?php endif; ?>
	<div class="ic-actions ic-actions-col">
		<?php if ( $has_pdf ) : ?>
			<a class="ic-btn ic-btn-primary" href="<?php echo esc_url( $this->action_url( 'admin_dl', $r->id ) ); ?>"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'download', 16 ), Infocoche_Informes_Admin::allowed_html() ); ?><?php esc_html_e( 'Download PDF', 'infocoche-informes' ); ?></a>
			<?php if ( $r->target_email ) : ?>
				<a class="ic-btn ic-btn-ghost" href="<?php echo esc_url( $this->action_url( 'resend', $r->id ) ); ?>"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'mail', 16 ), Infocoche_Informes_Admin::allowed_html() ); ?><?php esc_html_e( 'Resend email', 'infocoche-informes' ); ?></a>
			<?php endif; ?>
		<?php elseif ( 'OK' === $r->status ) : ?>
			<p class="ic-muted ic-small"><?php esc_html_e( 'The PDF is no longer on your server. Your customer has it in their email.', 'infocoche-informes' ); ?></p>
		<?php elseif ( 'PENDING' === $r->status ) : ?>
			<button type="button" class="ic-btn ic-btn-primary" data-ic-runall="<?php echo (int) $r->id; ?>" data-ic-noconfirm><?php esc_html_e( 'Generate and send · 1 credit', 'infocoche-informes' ); ?></button>
		<?php elseif ( 'ERROR' === $r->status ) : ?>
			<button type="button" class="ic-btn ic-btn-primary" data-ic-runall="<?php echo (int) $r->id; ?>" data-ic-noconfirm><?php esc_html_e( 'Retry', 'infocoche-informes' ); ?></button>
		<?php elseif ( 'AWAITING_PAYMENT' === $r->status && $r->payment_ref ) : ?>
			<a class="ic-btn ic-btn-primary" href="<?php echo esc_url( $this->action_url( 'check_payment', $r->id ) ); ?>"><?php esc_html_e( 'Check payment', 'infocoche-informes' ); ?></a>
		<?php endif; ?>
	</div>
	<?php if ( ! empty( $r->paid_at ) && 'REFUNDED' !== $r->status && 'OK' !== $r->status && current_user_can( Infocoche_Informes_Caps::SALES ) ) : ?>
		<?php /* translators: %s amount */ ?>
		<a class="ic-btn ic-btn-ghost ic-danger" href="<?php echo esc_url( $this->action_url( 'refund', $r->id ) ); ?>" onclick="return confirm('<?php echo esc_js( sprintf( __( 'Refund %s to the customer in Stripe? This cannot be undone.', 'infocoche-informes' ), Infocoche_Informes_Fulfillment::money( (int) $r->amount_cents ) ) ); ?>');"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'coins', 14 ), Infocoche_Informes_Admin::allowed_html() ); ?><?php esc_html_e( 'Refund the payment in Stripe', 'infocoche-informes' ); ?></a>
	<?php endif; ?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ic-noteform">
		<input type="hidden" name="action" value="infocoche_informes_note"><input type="hidden" name="id" value="<?php echo (int) $r->id; ?>">
		<?php wp_nonce_field( 'infocoche_informes_note_' . (int) $r->id ); ?>
		<label class="screen-reader-text" for="ic-note-<?php echo (int) $r->id; ?>"><?php esc_html_e( 'Internal note', 'infocoche-informes' ); ?></label>
		<textarea id="ic-note-<?php echo (int) $r->id; ?>" name="note" rows="2" placeholder="<?php esc_attr_e( 'Internal note (only your team sees it)', 'infocoche-informes' ); ?>"></textarea>
		<button type="submit" class="ic-btn ic-btn-ghost ic-btn-sm"><?php esc_html_e( 'Add note', 'infocoche-informes' ); ?></button>
	</form>
	<?php if ( ! in_array( $r->status, array( 'PROCESSING', 'QUEUED' ), true ) ) : ?>
		<details class="ic-more">
			<summary><?php esc_html_e( 'Change the status by hand', 'infocoche-informes' ); ?></summary>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ic-stack">
				<input type="hidden" name="action" value="infocoche_informes_set_status"><input type="hidden" name="id" value="<?php echo (int) $r->id; ?>">
				<?php wp_nonce_field( 'infocoche_informes_set_status_' . (int) $r->id ); ?>
				<div class="ic-statuspick">
					<?php foreach ( Infocoche_Informes_Admin::manual_statuses() as $k => $label ) : ?>
						<?php
						if ( $k === $r->status ) {
							continue;
						}
						?>
						<label><input type="radio" name="status" value="<?php echo esc_attr( $k ); ?>" required><span><?php echo wp_kses( Infocoche_Informes_Admin::badge( $k ), Infocoche_Informes_Admin::allowed_html() ); ?><small><?php echo esc_html( $label ); ?></small></span></label>
					<?php endforeach; ?>
				</div>
				<textarea name="note" rows="2" placeholder="<?php esc_attr_e( 'Why (optional): «sent it by WhatsApp», «refunded in Stripe»…', 'infocoche-informes' ); ?>"></textarea>
				<div><button type="submit" class="ic-btn ic-btn-primary ic-btn-sm"><?php esc_html_e( 'Save status', 'infocoche-informes' ); ?></button></div>
				<small class="ic-muted"><?php esc_html_e( 'It only changes how you see it here: it doesn\'t charge, refund or send anything.', 'infocoche-informes' ); ?></small>
			</form>
		</details>
	<?php endif; ?>
</aside>
