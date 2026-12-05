<?php
/**
 * Peticiones: search by email, name or plate; filters by status, date, origin,
 * client and batch; a detail panel with the history of each request.
 *
 * @var Infocoche_Informes_Admin $this
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template included inside Infocoche_Informes_Admin::view()/part(): its variables are local to that method, not globals.
$store  = $this->p->storage;
$f      = $this->request_filters();
$paged  = max( 1, isset( $_GET['paged'] ) ? (int) $_GET['paged'] : 1 ); // phpcs:ignore WordPress.Security.NonceVerification
$per    = 50;
$res    = $store->search( $f, $per, ( $paged - 1 ) * $per );
$counts = $store->status_counts( $f );
$sel_id = isset( $_GET['id'] ) ? (int) $_GET['id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification
$sel    = $sel_id ? $store->get_request( $sel_id ) : null;
$keep   = array_filter( $f );
$link   = function ( $over = array(), $drop = array() ) use ( $keep ) {
	$args = array_merge( $keep, $over );
	foreach ( $drop as $d ) {
		unset( $args[ $d ] );
	}
	return $this->url( 'requests', array_filter( $args ) );
};
$tabs = array(
	''                 => __( 'All', 'infocoche-informes' ),
	'PENDING'          => __( 'To generate', 'infocoche-informes' ),
	'PROCESSING'       => __( 'In progress', 'infocoche-informes' ),
	'ERROR'            => __( 'With errors', 'infocoche-informes' ),
	'OK'               => __( 'Completed', 'infocoche-informes' ),
	'AWAITING_PAYMENT' => __( 'Awaiting payment', 'infocoche-informes' ),
	'CANCELLED'        => __( 'Cancelled', 'infocoche-informes' ),
	'OK_MANUAL'        => __( 'Resolved manually', 'infocoche-informes' ),
	'REFUNDED'         => __( 'Refunds', 'infocoche-informes' ),
);
$counts['PROCESSING'] = ( isset( $counts['PROCESSING'] ) ? $counts['PROCESSING'] : 0 ) + ( isset( $counts['QUEUED'] ) ? $counts['QUEUED'] : 0 );
$all                  = array_sum( $counts ) - ( isset( $counts['QUEUED'] ) ? $counts['QUEUED'] : 0 );

$actions = '<a class="ic-btn ic-btn-ghost" href="' . esc_url( $this->action_url( 'export', 0, $keep ) ) . '">' . Infocoche_Informes_Admin::icon( 'download', 16 ) . esc_html__( 'Export CSV', 'infocoche-informes' ) . '</a>';
$this->open( __( 'Requests', 'infocoche-informes' ), $actions );
?>
<form class="ic-filters" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" data-ic-autosubmit>
	<input type="hidden" name="page" value="<?php echo esc_attr( Infocoche_Informes_Admin::SLUG . '-requests' ); ?>">
	<?php foreach ( array( 'status', 'client', 'batch' ) as $k ) : ?>
		<?php if ( $f[ $k ] ) : ?><input type="hidden" name="<?php echo esc_attr( $k ); ?>" value="<?php echo esc_attr( $f[ $k ] ); ?>"><?php endif; ?>
	<?php endforeach; ?>
	<label class="ic-search"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'search', 18 ), Infocoche_Informes_Admin::allowed_html() ); ?><span class="screen-reader-text"><?php esc_html_e( 'Search', 'infocoche-informes' ); ?></span>
		<input type="search" name="q" value="<?php echo esc_attr( $f['q'] ); ?>" placeholder="<?php esc_attr_e( 'Email, name or plate', 'infocoche-informes' ); ?>"></label>
	<label class="ic-select"><span><?php esc_html_e( 'When', 'infocoche-informes' ); ?></span>
		<select name="days">
			<?php foreach ( array( 0 => __( 'Always', 'infocoche-informes' ), 1 => __( 'Today', 'infocoche-informes' ), 7 => __( 'Last 7 days', 'infocoche-informes' ), 30 => __( 'Last 30 days', 'infocoche-informes' ), 90 => __( 'Last 3 months', 'infocoche-informes' ), 365 => __( 'Last year', 'infocoche-informes' ) ) as $v => $l ) : ?>
				<option value="<?php echo (int) $v; ?>" <?php selected( $f['days'], $v ); ?>><?php echo esc_html( $l ); ?></option>
			<?php endforeach; ?>
		</select></label>
	<label class="ic-select"><span><?php esc_html_e( 'Source', 'infocoche-informes' ); ?></span>
		<select name="source">
			<option value=""><?php esc_html_e( 'Any source', 'infocoche-informes' ); ?></option>
			<option value="form" <?php selected( $f['source'], 'form' ); ?>><?php esc_html_e( 'Your site', 'infocoche-informes' ); ?></option>
			<option value="admin" <?php selected( $f['source'], 'admin' ); ?>><?php esc_html_e( 'Office', 'infocoche-informes' ); ?></option>
			<option value="bulk" <?php selected( $f['source'], 'bulk' ); ?>><?php esc_html_e( 'Batches', 'infocoche-informes' ); ?></option>
		</select></label>
	<button type="submit" class="ic-btn ic-btn-ghost ic-js-hide"><?php esc_html_e( 'Filter', 'infocoche-informes' ); ?></button>
</form>

<nav class="ic-chips" aria-label="<?php esc_attr_e( 'Status', 'infocoche-informes' ); ?>">
	<?php foreach ( $tabs as $key => $label ) : ?>
		<?php
		$n = '' === $key ? $all : ( isset( $counts[ $key ] ) ? $counts[ $key ] : 0 );
		if ( $key && ! $n && $f['status'] !== $key ) {
			continue;
		}
		?>
		<a class="ic-chip <?php echo $f['status'] === $key ? 'is-on' : ''; ?>" href="<?php echo esc_url( $link( array( 'status' => $key ), array( 'status', 'paged', 'id' ) ) ); ?>"><?php echo esc_html( $label ); ?> <b><?php echo (int) $n; ?></b></a>
	<?php endforeach; ?>
</nav>

<?php if ( $f['client'] || $f['batch'] ) : ?>
	<div class="ic-activefilters">
		<?php if ( $f['client'] ) : ?>
			<?php $cs = $store->client_summary( $f['client'] ); ?>
			<span class="ic-tag"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'users', 14 ), Infocoche_Informes_Admin::allowed_html() ); ?>
				<?php
				/* translators: 1: client, 2: count */
				echo esc_html( sprintf( _n( 'Customer: %1$s · %2$d report', 'Customer: %1$s · %2$d reports', $cs['count'], 'infocoche-informes' ), $cs['name'] ? $cs['name'] . ' (' . $f['client'] . ')' : $f['client'], $cs['count'] ) . ( $cs['cents'] ? ' · ' . Infocoche_Informes_Fulfillment::money( $cs['cents'] ) : '' ) );
				?>
				<a href="<?php echo esc_url( $link( array(), array( 'client' ) ) ); ?>" aria-label="<?php esc_attr_e( 'Remove filter', 'infocoche-informes' ); ?>"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'x', 14 ), Infocoche_Informes_Admin::allowed_html() ); ?></a></span>
		<?php endif; ?>
		<?php if ( $f['batch'] ) : ?>
			<span class="ic-tag"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'list', 14 ), Infocoche_Informes_Admin::allowed_html() ); ?><?php esc_html_e( 'Batch', 'infocoche-informes' ); ?> <?php echo esc_html( $f['batch'] ); ?>
				<a href="<?php echo esc_url( $link( array(), array( 'batch' ) ) ); ?>" aria-label="<?php esc_attr_e( 'Remove filter', 'infocoche-informes' ); ?>"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'x', 14 ), Infocoche_Informes_Admin::allowed_html() ); ?></a></span>
		<?php endif; ?>
	</div>
<?php endif; ?>

<?php if ( 'PENDING' === $f['status'] && $res['rows'] ) : ?>
	<?php $ids = wp_list_pluck( $res['rows'], 'id' ); ?>
	<div class="ic-alert ic-alert-warn"><span class="ic-alert-ico"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'clock', 20 ), Infocoche_Informes_Admin::allowed_html() ); ?></span><div class="ic-alert-body"><strong><?php esc_html_e( 'Once you\'ve been paid, generate them and they are sent automatically.', 'infocoche-informes' ); ?></strong></div>
		<div class="ic-actions"><button type="button" class="ic-btn ic-btn-primary" data-ic-runall="<?php echo esc_attr( implode( ',', $ids ) ); ?>"><?php echo esc_html( sprintf( /* translators: %d number of reports */ _n( 'Generate and send %d report', 'Generate and send all %d', count( $ids ), 'infocoche-informes' ), count( $ids ) ) ); ?></button></div></div>
<?php endif; ?>

<div class="ic-split <?php echo $sel ? 'has-detail' : ''; ?>">
	<div class="ic-card ic-card-flush">
		<?php if ( ! $res['rows'] ) : ?>
			<p class="ic-empty"><?php echo array_filter( $keep ) ? esc_html__( 'No requests match these filters.', 'infocoche-informes' ) : esc_html__( 'No requests yet.', 'infocoche-informes' ); ?></p>
		<?php else : ?>
			<table class="ic-table ic-table-click">
				<thead><tr>
					<th><?php esc_html_e( 'Date', 'infocoche-informes' ); ?></th>
					<th><?php esc_html_e( 'Plate', 'infocoche-informes' ); ?></th>
					<th><?php esc_html_e( 'Customer', 'infocoche-informes' ); ?></th>
					<th class="ic-right"><?php esc_html_e( 'Amount', 'infocoche-informes' ); ?></th>
					<th><?php esc_html_e( 'Status', 'infocoche-informes' ); ?></th>
				</tr></thead>
				<tbody>
				<?php foreach ( $res['rows'] as $r ) : ?>
					<?php $row_url = $link( array( 'id' => (int) $r->id ) ); ?>
					<tr class="<?php echo $sel && (int) $sel->id === (int) $r->id ? 'is-sel' : ''; ?>" data-href="<?php echo esc_url( $row_url ); ?>">
						<td class="ic-nowrap"><?php echo esc_html( $this->local_time( $r->created_at, 'd/m H:i' ) ); ?><small class="ic-src"><?php echo esc_html( Infocoche_Informes_Admin::source_label( $r->source ) ); ?></small></td>
						<td><a class="ic-plate" href="<?php echo esc_url( $row_url ); ?>"><?php echo esc_html( $r->plate ); ?></a></td>
						<td class="ic-client">
							<?php if ( $r->target_email ) : ?>
								<?php if ( $r->customer_name ) : ?><span><?php echo esc_html( $r->customer_name ); ?></span><?php endif; ?>
								<a href="<?php echo esc_url( $link( array( 'client' => $r->target_email ), array( 'paged', 'id' ) ) ); ?>" title="<?php esc_attr_e( 'See all from this customer', 'infocoche-informes' ); ?>"><?php echo esc_html( $r->target_email ); ?></a>
							<?php else : ?>
								<span class="ic-muted"><?php echo esc_html( $r->customer_name ? $r->customer_name : '—' ); ?></span>
							<?php endif; ?>
						</td>
						<td class="ic-right ic-nowrap"><?php echo $r->amount_cents ? esc_html( Infocoche_Informes_Fulfillment::money( $r->amount_cents ) ) : '<span class="ic-muted">—</span>'; ?></td>
						<td><?php echo wp_kses( Infocoche_Informes_Admin::badge( $r->status ), Infocoche_Informes_Admin::allowed_html() ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php if ( $res['total'] > $per ) : ?>
				<div class="ic-pager">
					<?php /* translators: 1: from, 2: to, 3: total */ ?>
					<span class="ic-muted"><?php echo esc_html( sprintf( __( '%1$d–%2$d of %3$d', 'infocoche-informes' ), ( $paged - 1 ) * $per + 1, min( $res['total'], $paged * $per ), $res['total'] ) ); ?></span>
					<?php if ( $paged > 1 ) : ?><a class="ic-btn ic-btn-ghost" href="<?php echo esc_url( $link( array( 'paged' => $paged - 1 ), array( 'id' ) ) ); ?>"><?php esc_html_e( 'Previous', 'infocoche-informes' ); ?></a><?php endif; ?>
					<?php if ( $paged * $per < $res['total'] ) : ?><a class="ic-btn ic-btn-ghost" href="<?php echo esc_url( $link( array( 'paged' => $paged + 1 ), array( 'id' ) ) ); ?>"><?php esc_html_e( 'Next page', 'infocoche-informes' ); ?></a><?php endif; ?>
				</div>
			<?php endif; ?>
		<?php endif; ?>
	</div>

	<?php if ( $sel ) : ?>
		<?php $this->part( 'request-detail', array( 'r' => $sel, 'close_url' => $link( array(), array( 'id' ) ), 'client_url' => $sel->target_email ? $link( array( 'client' => $sel->target_email ), array( 'id', 'paged' ) ) : '' ) ); ?>
	<?php endif; ?>
</div>
<p class="ic-muted ic-small"><?php esc_html_e( 'Your customers can download the report for 7 days with the email link. From here you can download or resend it while it is still on your server.', 'infocoche-informes' ); ?></p>
<?php
$this->close();
