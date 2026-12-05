<?php
/**
 * Inicio: what needs attention (each notice with its button), balance, the
 * week, money, a quick request and the latest requests.
 *
 * @var Infocoche_Informes_Admin $this
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template included inside Infocoche_Informes_Admin::view()/part(): its variables are local to that method, not globals.
$s       = $this->p->settings;
$store   = $this->p->storage;
$st      = $this->status();
$manage   = current_user_can( Infocoche_Informes_Caps::SETTINGS );
$recharge = current_user_can( Infocoche_Informes_Caps::RECHARGE );
$can_req  = current_user_can( Infocoche_Informes_Caps::REQUEST );
$can_list = current_user_can( Infocoche_Informes_Caps::REQUESTS );
$sales    = current_user_can( Infocoche_Informes_Caps::SALES );
$mode    = $s->get( 'payment_mode' );
$alerts  = array();
$btn     = function ( $url, $label, $primary = false, $attrs = '' ) {
	return '<a class="ic-btn ' . ( $primary ? 'ic-btn-primary' : 'ic-btn-ghost' ) . '" href="' . esc_url( $url ) . '" ' . $attrs . '>' . esc_html( $label ) . '</a>';
};
$ext     = 'target="_blank" rel="noopener"';

if ( $manage && ! $s->get( 'wizard_done' ) ) {
	$alerts[] = array( 'info', 'info', __( 'Finish setting up the plugin', 'infocoche-informes' ), __( 'Five steps, and most are already filled in.', 'infocoche-informes' ), $btn( $this->url( 'wizard' ), __( 'Continue setup', 'infocoche-informes' ), true ) );
}
if ( ! empty( $st['plugin']['updateRequired'] ) ) {
	$pl       = $st['plugin'];
	$alerts[] = array(
		empty( $pl['blocked'] ) ? 'warn' : 'err',
		'alert',
		empty( $pl['blocked'] ) ? __( 'Update the Info Coche plugin', 'infocoche-informes' ) : __( 'This version of the plugin can no longer request reports', 'infocoche-informes' ),
		! empty( $pl['message'] ) ? (string) $pl['message'] : (
			/* translators: 1: installed version, 2: required version */
			sprintf( __( 'You have version %1$s; Info Coche asks for %2$s or later.', 'infocoche-informes' ), INFOCOCHE_INFORMES_VERSION, isset( $pl['minimum'] ) ? (string) $pl['minimum'] : '' )
		),
		current_user_can( 'update_plugins' ) ? $btn( admin_url( 'plugins.php?plugin_status=upgrade' ), __( 'Update now', 'infocoche-informes' ), true ) : '',
	);
}
if ( 'none' === $st['state'] ) {
	$alerts[] = array( 'warn', 'link', __( 'Your site is not connected to Info Coche', 'infocoche-informes' ), __( 'Reports can\'t be requested without a connection.', 'infocoche-informes' ), $manage ? $btn( $this->url( 'settings', array( 'tab' => 'account' ) ), __( 'Connect', 'infocoche-informes' ), true ) . $btn( Infocoche_Informes_Connect::request_account_url(), __( 'I don\'t have an account', 'infocoche-informes' ), false, $ext ) : '' );
} elseif ( 'error' === $st['state'] ) {
	$alerts[] = array( 'err', 'alert', __( 'No connection with Info Coche', 'infocoche-informes' ), $st['message'], '<button type="button" class="ic-btn ic-btn-primary ic-js-health">' . esc_html__( 'Check now', 'infocoche-informes' ) . '</button>' );
} else {
	$below = max( 10, (int) get_option( 'infocoche_informes_alert_below', 0 ) );
	if ( null !== $st['credits'] && $st['credits'] <= $below ) {
		$alerts[] = array(
			$st['credits'] <= 0 ? 'err' : 'warn',
			'alert',
			/* translators: %d credits */
			sprintf( _n( 'You have %d credit left', 'You have %d credits left', $st['credits'], 'infocoche-informes' ), $st['credits'] ),
			$st['credits'] <= 0 ? __( 'Your customers can\'t buy until you top up. They are not charged anything.', 'infocoche-informes' ) : __( 'Top up before your customers are left without a report.', 'infocoche-informes' ),
			( $recharge ? $btn( Infocoche_Informes_Connect::go_url( 'packs' ), __( 'Top up now', 'infocoche-informes' ), true, $ext ) : '' ) . ( $manage ? $btn( $this->url( 'settings', array( 'tab' => 'account' ) ) . '#ic-alerts', __( 'Warn me earlier', 'infocoche-informes' ) ) : '' ),
		);
	}
	if ( isset( $st['dgt'] ) && 'down' === $st['dgt'] ) {
		$alerts[] = array( 'warn', 'clock', __( 'The DGT is not responding right now', 'infocoche-informes' ), __( 'Reports may fail or take longer. It usually comes back in a few minutes; failed ones can be retried at no cost.', 'infocoche-informes' ), '' );
	}
}
$pending = $can_req ? $store->ids_with_status( 'PENDING' ) : array();
if ( $pending ) {
	$alerts[] = array(
		'warn',
		'clock',
		/* translators: %d requests */
		sprintf( _n( '%d customer is waiting for their report', '%d customers are waiting for their report', count( $pending ), 'infocoche-informes' ), count( $pending ) ),
		__( 'They ordered on your site. Once you\'ve been paid, generate them and they are sent automatically.', 'infocoche-informes' ),
		'<button type="button" class="ic-btn ic-btn-primary" data-ic-runall="' . esc_attr( implode( ',', $pending ) ) . '">' . esc_html( sprintf( /* translators: %d number of reports */ _n( 'Generate and send %d report', 'Generate and send all %d', count( $pending ), 'infocoche-informes' ), count( $pending ) ) ) . '</button>' . $btn( $this->url( 'requests', array( 'status' => 'PENDING' ) ), __( 'See which', 'infocoche-informes' ) ),
	);
}
$errors = $can_req ? $store->ids_with_status( 'ERROR' ) : array();
if ( $errors ) {
	$alerts[] = array(
		'err',
		'alert',
		/* translators: %d requests */
		sprintf( _n( '%d report could not be generated', '%d reports could not be generated', count( $errors ), 'infocoche-informes' ), count( $errors ) ),
		__( 'Retrying doesn\'t use another credit if it\'s the same plate within 24 hours.', 'infocoche-informes' ),
		'<button type="button" class="ic-btn ic-btn-primary" data-ic-runall="' . esc_attr( implode( ',', $errors ) ) . '">' . esc_html__( 'Retry', 'infocoche-informes' ) . '</button>' . $btn( $this->url( 'requests', array( 'status' => 'ERROR' ) ), __( 'See which', 'infocoche-informes' ) ),
	);
}
$stale = $can_list ? $store->stale_payments() : 0;
if ( $stale ) {
	$alerts[] = array( 'warn', 'card', __( 'Unconfirmed payments', 'infocoche-informes' ), __( 'Customers who went to pay and didn\'t come back. If they paid, the report goes out when you check.', 'infocoche-informes' ), $btn( $this->url( 'requests', array( 'status' => 'AWAITING_PAYMENT' ) ), __( 'Check', 'infocoche-informes' ), true ) );
}
if ( $sales && 'stripe' === $mode && $this->p->stripe->is_test_key() ) {
	$alerts[] = array( 'info', 'card', __( 'Stripe is in test mode', 'infocoche-informes' ), __( 'Payments on your site aren\'t real yet.', 'infocoche-informes' ), $btn( $this->url( 'sales' ) . '#ic-stripe', __( 'Start charging for real', 'infocoche-informes' ), true ) );
}
$mail = get_option( Infocoche_Informes_Fulfillment::MAIL_STATUS );
if ( $manage && is_array( $mail ) && empty( $mail['ok'] ) ) {
	$alerts[] = array( 'err', 'mail', __( 'Emails are not going out', 'infocoche-informes' ), $mail['error'] ? $mail['error'] : __( 'The last send failed.', 'infocoche-informes' ), $btn( $this->url( 'settings', array( 'tab' => 'emails' ) ), __( 'Fix it', 'infocoche-informes' ), true ) );
}
if ( $sales && $s->get( 'uses_web' ) && $s->get( 'wizard_done' ) && ! $this->form_pages() ) {
	$sample   = $this->sample_page();
	$alerts[] = array(
		'info',
		'globe',
		__( 'The form isn\'t on your site yet', 'infocoche-informes' ),
		$sample ? __( 'You have a draft sample page. Review it and publish it.', 'infocoche-informes' ) : __( 'Create a draft sample page and see how it looks.', 'infocoche-informes' ),
		$sample ? $btn( get_preview_post_link( $sample ), __( 'See how it looks', 'infocoche-informes' ), true, $ext ) . $btn( get_edit_post_link( $sample->ID, 'url' ), __( 'Edit and publish', 'infocoche-informes' ) ) : $btn( $this->action_url( 'create_page' ), __( 'Create sample page', 'infocoche-informes' ), true ),
	);
}

$month    = $store->summary_since( gmdate( 'Y-m-01 00:00:00' ) );
$week     = $store->daily( 7 );
$week_max = 1;
$week_sum = 0;
foreach ( $week as $d ) {
	$week_max  = max( $week_max, $d['web'] + $d['office'] );
	$week_sum += $d['web'] + $d['office'];
}
$recent = $store->search( array(), 6 );

$this->open( __( 'Home', 'infocoche-informes' ), $can_req ? '<a class="ic-btn ic-btn-primary" href="' . esc_url( $this->url( 'request' ) ) . '">' . Infocoche_Informes_Admin::icon( 'plus', 16 ) . esc_html__( 'Request report', 'infocoche-informes' ) . '</a>' : '' );
?>
<?php if ( $alerts ) : ?>
	<section class="ic-alerts" aria-label="<?php esc_attr_e( 'Alerts', 'infocoche-informes' ); ?>">
		<?php foreach ( $alerts as $a ) : ?>
			<div class="ic-alert ic-alert-<?php echo esc_attr( $a[0] ); ?>">
				<span class="ic-alert-ico"><?php echo wp_kses( Infocoche_Informes_Admin::icon( $a[1], 20 ), Infocoche_Informes_Admin::allowed_html() ); ?></span>
				<div class="ic-alert-body"><strong><?php echo esc_html( $a[2] ); ?></strong><span><?php echo esc_html( $a[3] ); ?></span></div>
				<div class="ic-actions"><?php echo wp_kses( $a[4], Infocoche_Informes_Admin::allowed_html() ); ?></div>
			</div>
		<?php endforeach; ?>
	</section>
<?php else : ?>
	<div class="ic-alert ic-alert-ok"><span class="ic-alert-ico"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'check', 20 ), Infocoche_Informes_Admin::allowed_html() ); ?></span><div class="ic-alert-body"><strong><?php esc_html_e( 'All good', 'infocoche-informes' ); ?></strong><span><?php esc_html_e( 'Nothing pending.', 'infocoche-informes' ); ?></span></div></div>
<?php endif; ?>

<div class="ic-cards3">
	<div class="ic-card ic-kpi">
		<div class="ic-kpi-label"><?php esc_html_e( 'Balance', 'infocoche-informes' ); ?></div>
		<div class="ic-kpi-value"><?php echo 'ok' === $st['state'] && null !== $st['credits'] ? esc_html( number_format_i18n( $st['credits'] ) ) : '—'; ?> <small><?php esc_html_e( 'credits', 'infocoche-informes' ); ?></small></div>
		<div class="ic-kpi-sub"><?php esc_html_e( '1 credit = 1 report, DGT fee included.', 'infocoche-informes' ); ?></div>
		<?php if ( $recharge && 'ok' === $st['state'] ) : ?>
			<div class="ic-actions"><a class="ic-btn ic-btn-primary" href="<?php echo esc_url( Infocoche_Informes_Connect::go_url( 'packs' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Top up', 'infocoche-informes' ); ?> <?php echo wp_kses( Infocoche_Informes_Admin::icon( 'external', 14 ), Infocoche_Informes_Admin::allowed_html() ); ?></a></div>
		<?php endif; ?>
	</div>
	<div class="ic-card ic-kpi">
		<div class="ic-kpi-label"><?php esc_html_e( 'This week', 'infocoche-informes' ); ?></div>
		<div class="ic-kpi-value"><?php echo (int) $week_sum; ?> <small><?php echo esc_html( _n( 'report', 'reports', $week_sum, 'infocoche-informes' ) ); ?></small></div>
		<div class="ic-minibars" role="img" aria-label="<?php esc_attr_e( 'Reports per day in the last 7 days', 'infocoche-informes' ); ?>">
			<?php foreach ( $week as $d ) : ?>
				<?php $n = $d['web'] + $d['office']; ?>
				<span title="<?php echo esc_attr( date_i18n( 'D j', strtotime( $d['date'] ) ) . ': ' . $n ); ?>"><i style="height:<?php echo esc_attr( max( 4, round( $n / $week_max * 100 ) ) ); ?>%" class="<?php echo $n ? '' : 'is-zero'; ?>"></i><b><?php echo esc_html( date_i18n( 'D', strtotime( $d['date'] ) ) ); ?></b></span>
			<?php endforeach; ?>
		</div>
		<a class="ic-link" href="<?php echo esc_url( $this->url( 'stats' ) ); ?>"><?php esc_html_e( 'See statistics', 'infocoche-informes' ); ?></a>
	</div>
	<div class="ic-card ic-kpi">
		<div class="ic-kpi-label"><?php esc_html_e( 'This month', 'infocoche-informes' ); ?></div>
		<div class="ic-kpi-value"><?php echo esc_html( number_format_i18n( $month['reports'] ) ); ?> <small><?php echo esc_html( _n( 'report', 'reports', $month['reports'], 'infocoche-informes' ) ); ?></small></div>
		<div class="ic-kpi-sub">
			<?php
			if ( $month['cents'] ) {
				/* translators: %s money */
				echo esc_html( sprintf( __( '%s collected by card', 'infocoche-informes' ), Infocoche_Informes_Fulfillment::money( $month['cents'] ) ) );
			} else {
				esc_html_e( 'No card payments this month', 'infocoche-informes' );
			}
			?>
		</div>
	</div>
</div>

<div class="ic-grid2">
	<?php if ( $can_req ) : ?>
	<section>
		<h2 class="ic-h2"><?php esc_html_e( 'Request a report', 'infocoche-informes' ); ?></h2>
		<?php $this->part( 'request-form', array( 'compact' => true ) ); ?>
	</section>
	<?php endif; ?>
	<?php if ( $can_list ) : ?>
	<section>
		<div class="ic-h2row"><h2 class="ic-h2"><?php esc_html_e( 'Latest requests', 'infocoche-informes' ); ?></h2><a class="ic-link" href="<?php echo esc_url( $this->url( 'requests' ) ); ?>"><?php esc_html_e( 'See all', 'infocoche-informes' ); ?></a></div>
		<div class="ic-card ic-card-flush">
			<?php if ( ! $recent['rows'] ) : ?>
				<p class="ic-empty"><?php esc_html_e( 'No requests yet. The first one will show here.', 'infocoche-informes' ); ?></p>
			<?php else : ?>
				<ul class="ic-mini-list">
					<?php foreach ( $recent['rows'] as $r ) : ?>
						<li><a href="<?php echo esc_url( $this->url( 'requests', array( 'id' => (int) $r->id ) ) ); ?>">
							<span class="ic-plate"><?php echo esc_html( $r->plate ); ?></span>
							<span class="ic-mini-who"><?php echo esc_html( $r->customer_name ? $r->customer_name : ( $r->target_email ? $r->target_email : Infocoche_Informes_Admin::source_label( $r->source ) ) ); ?><small><?php echo esc_html( $this->ago( $r->created_at ) ); ?></small></span>
							<?php echo wp_kses( Infocoche_Informes_Admin::badge( $r->status ), Infocoche_Informes_Admin::allowed_html() ); ?>
						</a></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</div>
	</section>
	<?php endif; ?>
</div>
<?php
$this->close();
