<?php
/**
 * Stripe in one step: paste the secret key, press Conectar. We check it, read
 * the account, create the payment notice (webhook) and turn card payments on.
 *
 * @var Infocoche_Informes_Admin $this
 * @var array    $conn
 * @var bool     $s_on
 * @var bool     $test
 * @var string   $page sales|wizard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template included inside Infocoche_Informes_Admin::view()/part(): its variables are local to that method, not globals.
$const   = false;
$hook_at = (int) get_option( Infocoche_Informes_Stripe::LAST_WEBHOOK, 0 );
$dash    = 'https://dashboard.stripe.com/' . ( $test ? 'test/' : '' );
$key_box = function ( $label, $primary ) use ( $const ) {
	if ( ! $const ) {
		echo '<input type="password" name="ic_stripe_key" autocomplete="new-password" placeholder="rk_live_… / sk_live_…">';
	}
	echo '<button type="submit" class="ic-btn ' . ( $primary ? 'ic-btn-primary' : 'ic-btn-ghost' ) . '">' . esc_html( $label ) . '</button>';
};
?>
<section class="ic-card ic-stripe" id="ic-stripe" data-ic-show="stripe">
	<div class="ic-h2row"><h2 class="ic-h2"><?php esc_html_e( 'Your Stripe account', 'infocoche-informes' ); ?></h2>
		<?php if ( $s_on ) : ?><span class="ic-badge <?php echo $test ? 'ic-badge-wait' : 'ic-badge-ok'; ?>"><?php echo $test ? esc_html__( 'Test mode', 'infocoche-informes' ) : esc_html__( 'Charging for real', 'infocoche-informes' ); ?></span><?php endif; ?></div>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="infocoche_informes_stripe_connect">
		<input type="hidden" name="ic_page" value="<?php echo esc_attr( $page ); ?>">
		<?php wp_nonce_field( 'infocoche_informes_stripe_connect_0' ); ?>
		<?php if ( $s_on ) : ?>
			<p class="ic-okline"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'check' ), Infocoche_Informes_Admin::allowed_html() ); ?>
				<?php
				echo ! empty( $conn['account_name'] )
					/* translators: %s account */
					? esc_html( sprintf( __( 'Connected to %s.', 'infocoche-informes' ), $conn['account_name'] ) )
					: esc_html__( 'Connected.', 'infocoche-informes' );
				echo ' ';
				if ( ! empty( $conn['webhook_id'] ) ) {
					echo $hook_at
						/* translators: %s date */
						? esc_html( sprintf( __( 'Last payment notice: %s.', 'infocoche-informes' ), wp_date( 'd/m/Y H:i', $hook_at ) ) )
						: esc_html__( 'The payment notice is set up; the first one will arrive with the first payment.', 'infocoche-informes' );
				} elseif ( ! empty( $conn['webhook_error'] ) ) {
					echo '<span class="ic-warn-text">' . esc_html( $conn['webhook_error'] ) . '</span>';
				}
				?>
			</p>
			<?php if ( isset( $conn['refunds'] ) && ! $conn['refunds'] ) : ?>
				<p class="ic-muted ic-small"><?php esc_html_e( 'This key can\'t refund: refunds are done in Stripe. To do them from the request, give «Write» to «Refunds» in the key and press «Check the connection».', 'infocoche-informes' ); ?></p>
			<?php endif; ?>
			<?php if ( $test ) : ?>
				<div class="ic-note ic-note-info"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'info' ), Infocoche_Informes_Admin::allowed_html() ); ?><span><?php esc_html_e( 'Try a payment on your site with the card 4242 4242 4242 4242, any future date and any CVC. When everything works, paste your live key (sk_live_…) and connect.', 'infocoche-informes' ); ?></span></div>
				<div class="ic-inline"><?php $key_box( __( 'Connect live key', 'infocoche-informes' ), true ); ?></div>
			<?php endif; ?>
			<div class="ic-actions">
				<a class="ic-btn ic-btn-ghost" href="<?php echo esc_url( $dash . 'payments' ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'See payments in Stripe', 'infocoche-informes' ); ?> <?php echo wp_kses( Infocoche_Informes_Admin::icon( 'external', 14 ), Infocoche_Informes_Admin::allowed_html() ); ?></a>
				<button type="submit" class="ic-btn ic-btn-ghost"><?php esc_html_e( 'Check the connection', 'infocoche-informes' ); ?></button>
				<a class="ic-link ic-danger" href="<?php echo esc_url( $this->action_url( 'stripe_disconnect' ) ); ?>" onclick="return confirm('<?php echo esc_js( __( 'Disconnect Stripe? The form will stop taking card payments and switch to «They pay you».', 'infocoche-informes' ) ); ?>');"><?php esc_html_e( 'Disconnect', 'infocoche-informes' ); ?></a>
			</div>
		<?php else : ?>
			<ol class="ic-numbered">
				<li><?php printf( /* translators: %s link */ esc_html__( 'Open your Stripe at %s and press «Create restricted key».', 'infocoche-informes' ), '<a href="https://dashboard.stripe.com/apikeys" target="_blank" rel="noopener">' . esc_html__( 'Developers › API keys', 'infocoche-informes' ) . '</a>' ); ?></li>
				<li><?php esc_html_e( 'Name it, for example, «Web: DGT reports», and give «Write» to these three permissions and nothing else:', 'infocoche-informes' ); ?>
					<ul class="ic-perms">
						<li><strong>Checkout Sessions</strong> · <?php esc_html_e( 'to create the payment page', 'infocoche-informes' ); ?></li>
						<li><strong>Webhook Endpoints</strong> · <?php esc_html_e( 'to set up the payment notice', 'infocoche-informes' ); ?></li>
						<li><strong>Refunds</strong> · <?php esc_html_e( 'to refund from the request (optional)', 'infocoche-informes' ); ?></li>
					</ul></li>
				<li><?php esc_html_e( 'Create it, copy the key (rk_live_…), paste it here and press Connect. We check it has what it needs.', 'infocoche-informes' ); ?></li>
			</ol>
			<p class="ic-muted ic-small"><?php esc_html_e( 'A restricted key can only do those things: it can\'t see your balance, your customers or move money out. To test first, do the same in test mode (rk_test_…). The general secret key (sk_…) also works, but it can do everything.', 'infocoche-informes' ); ?></p>
			<div class="ic-inline"><?php $key_box( __( 'Connect with Stripe', 'infocoche-informes' ), true ); ?></div>
			<p class="ic-muted ic-small"><?php esc_html_e( 'The key is stored in your WordPress and only used from your server. The money goes straight to your Stripe account.', 'infocoche-informes' ); ?></p>
		<?php endif; ?>
	</form>
</section>
