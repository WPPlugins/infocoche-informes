<?php
/**
 * Pedir informe: one (with live progress) or many at once (a batch that runs
 * in the background and stays listed in Peticiones).
 *
 * @var Infocoche_Informes_Admin $this
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template included inside Infocoche_Informes_Admin::view()/part(): its variables are local to that method, not globals.
$tab     = isset( $_GET['tab'] ) && 'bulk' === $_GET['tab'] ? 'bulk' : 'one'; // phpcs:ignore WordPress.Security.NonceVerification
$st      = $this->status();
$batches = $this->p->storage->batches( 8 );
$this->open( __( 'Request report', 'infocoche-informes' ) );
?>
<nav class="ic-tabs" aria-label="<?php esc_attr_e( 'How many reports', 'infocoche-informes' ); ?>">
	<a href="<?php echo esc_url( $this->url( 'request' ) ); ?>" class="<?php echo 'one' === $tab ? 'is-on' : ''; ?>"><?php esc_html_e( 'One', 'infocoche-informes' ); ?></a>
	<a href="<?php echo esc_url( $this->url( 'request', array( 'tab' => 'bulk' ) ) ); ?>" class="<?php echo 'bulk' === $tab ? 'is-on' : ''; ?>"><?php esc_html_e( 'Several at once', 'infocoche-informes' ); ?></a>
</nav>

<?php if ( 'one' === $tab ) : ?>
	<?php $this->part( 'request-form' ); ?>
<?php else : ?>
	<div class="ic-grid2" data-ic-bulk data-credits="<?php echo 'ok' === $st['state'] && null !== $st['credits'] ? (int) $st['credits'] : ''; ?>">
		<form class="ic-card ic-bulkform" novalidate>
			<label class="ic-field"><?php esc_html_e( 'Plates, one per line', 'infocoche-informes' ); ?>
				<textarea name="lines" rows="12" spellcheck="false" placeholder="1234BCD&#10;5678FGH, cliente@ejemplo.com&#10;9012JKL, otro@ejemplo.com, Ana Gil"></textarea></label>
			<p class="ic-muted"><?php esc_html_e( 'If you want each customer to get theirs, put their email after the plate and, optionally, their name, separated by commas. You can also paste two or three columns from a spreadsheet.', 'infocoche-informes' ); ?></p>
			<div class="ic-bulk-sum" aria-live="polite"><strong class="ic-bulk-count">0</strong> <span class="ic-bulk-label"><?php esc_html_e( 'plates', 'infocoche-informes' ); ?></span><span class="ic-bulk-warn" hidden></span></div>
			<button type="submit" class="ic-btn ic-btn-primary ic-btn-lg" disabled data-label="<?php /* translators: %d number of plates */ esc_attr_e( 'Request %d reports', 'infocoche-informes' ); ?>"><?php esc_html_e( 'Request reports', 'infocoche-informes' ); ?></button>
			<p class="ic-muted ic-small"><?php esc_html_e( 'They are requested one by one, in the background. You can close this page: they carry on and you\'ll see them in Requests. A plate repeated within 24 hours doesn\'t use another credit.', 'infocoche-informes' ); ?></p>
			<p class="ic-formerr" role="alert" hidden></p>
		</form>
		<section class="ic-card ic-card-flush ic-bulk-run" aria-live="polite">
			<div class="ic-bulk-idle ic-empty">
				<?php echo wp_kses( Infocoche_Informes_Admin::icon( 'list', 40 ), Infocoche_Informes_Admin::allowed_html() ); ?>
				<strong><?php esc_html_e( 'You\'ll see the batch here', 'infocoche-informes' ); ?></strong>
				<span><?php esc_html_e( 'Each plate with its status, as they arrive.', 'infocoche-informes' ); ?></span>
			</div>
			<div class="ic-bulk-live" hidden>
				<div class="ic-bulk-head"><strong class="ic-bulk-progress"></strong><div class="ic-bar"><i></i></div><a class="ic-link ic-bulk-link" href="#"><?php esc_html_e( 'Open the batch in Requests', 'infocoche-informes' ); ?></a></div>
				<table class="ic-table"><tbody></tbody></table>
			</div>
		</section>
	</div>
	<?php if ( $batches ) : ?>
		<h2 class="ic-h2"><?php esc_html_e( 'Previous batches', 'infocoche-informes' ); ?></h2>
		<div class="ic-card ic-card-flush">
			<table class="ic-table">
				<thead><tr><th><?php esc_html_e( 'Date', 'infocoche-informes' ); ?></th><th><?php esc_html_e( 'Reports', 'infocoche-informes' ); ?></th><th><?php esc_html_e( 'Status', 'infocoche-informes' ); ?></th><th></th></tr></thead>
				<tbody>
				<?php foreach ( $batches as $b ) : ?>
					<tr>
						<td><?php echo esc_html( $this->local_time( $b->created_at ) ); ?></td>
						<td><?php echo (int) $b->n; ?></td>
						<td>
							<?php
							if ( (int) $b->waiting ) {
								/* translators: 1: done, 2: total */
								echo wp_kses( Infocoche_Informes_Admin::badge( 'PROCESSING' ), Infocoche_Informes_Admin::allowed_html() ) . ' <span class="ic-muted">' . esc_html( sprintf( __( '%1$d of %2$d', 'infocoche-informes' ), (int) $b->ok, (int) $b->n ) ) . '</span>';
							} elseif ( (int) $b->err ) {
								/* translators: %d errors */
								echo wp_kses( Infocoche_Informes_Admin::badge( 'ERROR' ), Infocoche_Informes_Admin::allowed_html() ) . ' <span class="ic-muted">' . esc_html( sprintf( _n( '%d with errors', '%d with errors', (int) $b->err, 'infocoche-informes' ), (int) $b->err ) ) . '</span>';
							} else {
								echo wp_kses( Infocoche_Informes_Admin::badge( 'OK' ), Infocoche_Informes_Admin::allowed_html() ); 
							}
							?>
						</td>
						<td class="ic-right"><a class="ic-link" href="<?php echo esc_url( $this->url( 'requests', array( 'batch' => $b->batch_id ) ) ); ?>"><?php esc_html_e( 'View', 'infocoche-informes' ); ?></a></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	<?php endif; ?>
<?php endif; ?>
<?php
$this->close();
