<?php
/**
 * Estadísticas from this site's own data, plus a link to the full analytics
 * of the account on infocoche.net (single-use link, no password).
 *
 * @var Infocoche_Informes_Admin $this
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template included inside Infocoche_Informes_Admin::view()/part(): its variables are local to that method, not globals.
$store  = $this->p->storage;
$days   = isset( $_GET['days'] ) ? (int) $_GET['days'] : 30; // phpcs:ignore WordPress.Security.NonceVerification
$days   = in_array( $days, array( 7, 30, 365 ), true ) ? $days : 30;
$since  = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
$before = gmdate( 'Y-m-d H:i:s', time() - 2 * $days * DAY_IN_SECONDS );
$now    = $store->summary_since( $since );
$prev   = $store->summary_since( $before, $since );
$repeat = $store->repeat_clients( $since );
$hours  = $store->hours( $since );
$aband  = $store->abandoned( $since );
$series = $store->daily( 365 === $days ? 365 : $days );
if ( 365 === $days ) { // Twelve monthly bars instead of 365 thin ones.
	$months = array();
	foreach ( $series as $d ) {
		$k = substr( $d['date'], 0, 7 );
		if ( ! isset( $months[ $k ] ) ) {
			$months[ $k ] = array( 'date' => $k . '-01', 'web' => 0, 'office' => 0 );
		}
		$months[ $k ]['web']    += $d['web'];
		$months[ $k ]['office'] += $d['office'];
	}
	$series = array_slice( array_values( $months ), -12 );
}
$max = 1;
foreach ( $series as $d ) {
	$max = max( $max, $d['web'] + $d['office'] );
}
$delta = $prev['reports'] ? round( ( $now['reports'] - $prev['reports'] ) / $prev['reports'] * 100 ) : null;
$per   = array(
	7   => __( 'the previous week', 'infocoche-informes' ),
	30  => __( 'the previous month', 'infocoche-informes' ),
	365 => __( 'the previous year', 'infocoche-informes' ),
);

$seg = '<div class="ic-seg" role="group" aria-label="' . esc_attr__( 'Period', 'infocoche-informes' ) . '">';
foreach ( array( 7 => __( '7 days', 'infocoche-informes' ), 30 => __( '30 days', 'infocoche-informes' ), 365 => __( '12 months', 'infocoche-informes' ) ) as $v => $l ) {
	$seg .= '<a class="' . ( $days === $v ? 'is-on' : '' ) . '" href="' . esc_url( $this->url( 'stats', array( 'days' => $v ) ) ) . '">' . esc_html( $l ) . '</a>';
}
$seg .= '</div>';
$this->open( __( 'Statistics', 'infocoche-informes' ), $seg );
?>
<div class="ic-cards4">
	<div class="ic-card ic-kpi"><div class="ic-kpi-label"><?php esc_html_e( 'Reports', 'infocoche-informes' ); ?></div><div class="ic-kpi-value"><?php echo esc_html( number_format_i18n( $now['reports'] ) ); ?></div>
		<div class="ic-kpi-sub">
			<?php
			if ( null !== $delta ) {
				/* translators: 1: percent, 2: previous period */
				echo esc_html( sprintf( __( '%1$s %% vs %2$s', 'infocoche-informes' ), ( $delta > 0 ? '+' : '' ) . $delta, $per[ $days ] ) );
			} else {
				echo '&nbsp;';
			}
			?>
		</div></div>
	<div class="ic-card ic-kpi"><div class="ic-kpi-label"><?php esc_html_e( 'Collected by card', 'infocoche-informes' ); ?></div><div class="ic-kpi-value"><?php echo esc_html( Infocoche_Informes_Fulfillment::money( $now['cents'] ) ); ?></div>
		<?php /* translators: %d payments */ ?>
		<div class="ic-kpi-sub"><?php echo esc_html( sprintf( _n( '%d payment', '%d payments', $now['payments'], 'infocoche-informes' ), $now['payments'] ) ); ?></div></div>
	<div class="ic-card ic-kpi"><div class="ic-kpi-label"><?php esc_html_e( 'Different customers', 'infocoche-informes' ); ?></div><div class="ic-kpi-value"><?php echo esc_html( number_format_i18n( $now['clients'] ) ); ?></div>
		<?php /* translators: %d clients */ ?>
		<div class="ic-kpi-sub"><?php echo esc_html( sprintf( _n( '%d returning', '%d returning', count( $repeat ), 'infocoche-informes' ), count( $repeat ) ) ); ?></div></div>
	<div class="ic-card ic-kpi"><div class="ic-kpi-label"><?php esc_html_e( 'Abandoned payments', 'infocoche-informes' ); ?></div><div class="ic-kpi-value"><?php echo (int) $aband; ?></div>
		<div class="ic-kpi-sub"><?php if ( $aband ) : ?><a class="ic-link" href="<?php echo esc_url( $this->url( 'requests', array( 'status' => 'CANCELLED', 'days' => min( $days, 365 ) ) ) ); ?>"><?php esc_html_e( 'See which', 'infocoche-informes' ); ?></a><?php else : ?>&nbsp;<?php endif; ?></div></div>
</div>

<section class="ic-card">
	<div class="ic-h2row"><h2 class="ic-h2"><?php echo 365 === $days ? esc_html__( 'Reports per month', 'infocoche-informes' ) : esc_html__( 'Reports per day', 'infocoche-informes' ); ?></h2>
		<span class="ic-legend"><span><i class="is-web"></i><?php esc_html_e( 'Your site', 'infocoche-informes' ); ?></span><span><i class="is-office"></i><?php esc_html_e( 'Office and batches', 'infocoche-informes' ); ?></span></span></div>
	<div class="ic-bars" role="img" aria-label="<?php echo esc_attr( sprintf( /* translators: %d max */ __( 'Reports per period, max %d', 'infocoche-informes' ), $max ) ); ?>">
		<?php foreach ( $series as $d ) : ?>
			<?php
			$label = 365 === $days ? date_i18n( 'M Y', strtotime( $d['date'] ) ) : date_i18n( 'j M', strtotime( $d['date'] ) );
			?>
			<span class="ic-bar-col" title="<?php echo esc_attr( $label . ': ' . $d['web'] . ' + ' . $d['office'] ); ?>">
				<i class="is-office" style="height:<?php echo esc_attr( round( $d['office'] / $max * 100, 1 ) ); ?>%"></i>
				<i class="is-web" style="height:<?php echo esc_attr( round( $d['web'] / $max * 100, 1 ) ); ?>%"></i>
			</span>
		<?php endforeach; ?>
	</div>
	<div class="ic-bars-axis">
		<?php
		$n     = count( $series );
		$marks = array_unique( array( 0, (int) floor( $n / 4 ), (int) floor( $n / 2 ), (int) floor( 3 * $n / 4 ), $n - 1 ) );
		foreach ( $marks as $i ) {
			$d = $series[ $i ];
			echo '<span>' . esc_html( 365 === $days ? date_i18n( 'M', strtotime( $d['date'] ) ) : ( $i === $n - 1 ? __( 'Today', 'infocoche-informes' ) : date_i18n( 'j M', strtotime( $d['date'] ) ) ) ) . '</span>';
		}
		?>
	</div>
</section>

<div class="ic-cards3">
	<section class="ic-card">
		<h2 class="ic-h2"><?php esc_html_e( 'Returning customers', 'infocoche-informes' ); ?></h2>
		<?php if ( $repeat ) : ?>
			<ul class="ic-rank">
				<?php foreach ( $repeat as $c ) : ?>
					<li><a href="<?php echo esc_url( $this->url( 'requests', array( 'client' => $c->email ) ) ); ?>"><?php echo esc_html( $c->email ); ?></a><strong><?php echo (int) $c->n; ?></strong></li>
				<?php endforeach; ?>
			</ul>
			<p class="ic-muted ic-small"><?php esc_html_e( 'Good candidates for a volume price.', 'infocoche-informes' ); ?></p>
		<?php else : ?>
			<p class="ic-muted"><?php esc_html_e( 'Nobody has come back in this period yet.', 'infocoche-informes' ); ?></p>
		<?php endif; ?>
	</section>
	<section class="ic-card">
		<h2 class="ic-h2"><?php esc_html_e( 'When they buy on your site', 'infocoche-informes' ); ?></h2>
		<?php if ( $hours['total'] ) : ?>
			<div class="ic-hbars">
				<?php
				$labels = array(
					'morning'   => __( '7 to 14 h', 'infocoche-informes' ),
					'afternoon' => __( '14 to 20 h', 'infocoche-informes' ),
					'evening'   => __( '20 to 24 h', 'infocoche-informes' ),
					'night'     => __( '0 to 7 h', 'infocoche-informes' ),
				);
				foreach ( $labels as $k => $l ) :
					$pct = round( $hours['buckets'][ $k ] / $hours['total'] * 100 );
					?>
					<div><span><?php echo esc_html( $l ); ?></span><i><b style="width:<?php echo (int) $pct; ?>%"></b></i><em><?php echo (int) $pct; ?> %</em></div>
				<?php endforeach; ?>
			</div>
			<?php /* translators: %d percent */ ?>
			<p class="ic-muted ic-small"><?php echo esc_html( sprintf( __( '%d %% arrive outside office hours (7 pm to 9 am).', 'infocoche-informes' ), round( $hours['off_hours'] / $hours['total'] * 100 ) ) ); ?></p>
		<?php else : ?>
			<p class="ic-muted"><?php esc_html_e( 'No sales on your site in this period.', 'infocoche-informes' ); ?></p>
		<?php endif; ?>
	</section>
	<section class="ic-card ic-card-dark">
		<img src="<?php echo esc_url( INFOCOCHE_INFORMES_URL . 'assets/img/infocoche-icon.png' ); ?>" alt="" width="40" height="40">
		<h2 class="ic-h2"><?php esc_html_e( 'Your full analytics', 'infocoche-informes' ); ?></h2>
		<p><?php esc_html_e( 'Credit usage, invoices and balance alerts, in your infocoche.net account.', 'infocoche-informes' ); ?></p>
		<?php if ( current_user_can( Infocoche_Informes_Caps::RECHARGE ) && $this->p->api->has_key() ) : ?>
			<a class="ic-btn ic-btn-white" href="<?php echo esc_url( Infocoche_Informes_Connect::go_url( 'stats' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open my analytics', 'infocoche-informes' ); ?> <?php echo wp_kses( Infocoche_Informes_Admin::icon( 'external', 14 ), Infocoche_Informes_Admin::allowed_html() ); ?></a>
		<?php else : ?>
			<small><?php esc_html_e( 'Ask whoever manages the site.', 'infocoche-informes' ); ?></small>
		<?php endif; ?>
	</section>
</div>
<?php
$this->close();
