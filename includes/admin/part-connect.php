<?php
/**
 * Connect the site: "Conectar con mi cuenta de Info Coche" (popup, default) or
 * paste an API key. Used by the wizard and Ajustes > Cuenta.
 *
 * @var Infocoche_Informes_Admin $this
 * @var string   $page wizard|settings
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template included inside Infocoche_Informes_Admin::view()/part(): its variables are local to that method, not globals.
$env  = Infocoche_Informes_Connect::default_env();
// Which account the button connects. Every new account starts as a test one, so
// an unconnected site defaults to "test"; a connected one keeps what it has.
$cur = $this->p->api->has_key() ? (string) $this->p->settings->get( 'environment' ) : '';
$env = $cur ? ( 'pre' === $cur ? 'pre' : 'prod' ) : ( defined( 'INFOCOCHE_INFORMES_DEFAULT_ENV' ) ? $env : 'pre' );
$next = 'wizard' === $page ? $this->url( 'wizard', array( 'step' => 2 ) ) : $this->url( 'settings', array( 'tab' => 'account' ) );
?>
<div class="ic-connect" data-ic-connect data-next="<?php echo esc_url( $next ); ?>"
	data-url-prod="<?php echo esc_url( Infocoche_Informes_Connect::start_url( 'prod' ) ); ?>" data-url-pre="<?php echo esc_url( Infocoche_Informes_Connect::start_url( 'pre' ) ); ?>">
	<div class="ic-options ic-options-2 ic-connect-envs" role="radiogroup" aria-label="<?php esc_attr_e( 'Which account', 'infocoche-informes' ); ?>">
		<label class="ic-option"><input type="radio" name="ic_connect_env" value="pre" class="ic-connect-env" <?php checked( 'pre', $env ); ?>>
			<span class="ic-option-box"><span class="ic-option-head"><span class="ic-option-ico"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'shield', 18 ), Infocoche_Informes_Admin::allowed_html() ); ?></span><strong><?php esc_html_e( 'Test account', 'infocoche-informes' ); ?></strong><span class="ic-cb"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'check', 12 ), Infocoche_Informes_Admin::allowed_html() ); ?></span></span>
			<span><?php esc_html_e( 'Sample reports with the plates 0000BBB to 0009BBB; nothing is charged. New accounts start here.', 'infocoche-informes' ); ?></span></span></label>
		<label class="ic-option"><input type="radio" name="ic_connect_env" value="prod" class="ic-connect-env" <?php checked( 'prod', $env ); ?>>
			<span class="ic-option-box"><span class="ic-option-head"><span class="ic-option-ico"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'car', 18 ), Infocoche_Informes_Admin::allowed_html() ); ?></span><strong><?php esc_html_e( 'Real account', 'infocoche-informes' ); ?></strong><span class="ic-cb"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'check', 12 ), Infocoche_Informes_Admin::allowed_html() ); ?></span></span>
			<span><?php esc_html_e( 'Real reports for any vehicle; each one uses a credit.', 'infocoche-informes' ); ?></span></span></label>
	</div>
	<button type="button" class="ic-btn ic-btn-primary ic-btn-xl ic-connect-go">
		<img src="<?php echo esc_url( INFOCOCHE_INFORMES_URL . 'assets/img/infocoche-icon.png' ); ?>" alt="" width="24" height="24">
		<?php esc_html_e( 'Connect my Info Coche account', 'infocoche-informes' ); ?>
	</button>
	<p class="ic-muted ic-small"><?php esc_html_e( 'infocoche.net opens in a window: sign in with your email and press «Allow». No keys to copy.', 'infocoche-informes' ); ?>
		<?php if ( 'wizard' !== $page ) : ?><a class="ic-link" href="<?php echo esc_url( Infocoche_Informes_Connect::request_account_url() ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'I don\'t have an account', 'infocoche-informes' ); ?></a><?php endif; ?></p>
	<ol class="ic-steps ic-connect-steps" hidden>
		<li data-step="open"><span class="ic-step-dot"></span><div><strong><?php esc_html_e( 'Opening infocoche.net', 'infocoche-informes' ); ?></strong></div></li>
		<li data-step="allow"><span class="ic-step-dot"></span><div><strong><?php esc_html_e( 'Sign in and press «Allow»', 'infocoche-informes' ); ?></strong><small><?php esc_html_e( 'In the window that just opened', 'infocoche-informes' ); ?></small></div></li>
		<li data-step="link"><span class="ic-step-dot"></span><div><strong><?php esc_html_e( 'Connecting your site', 'infocoche-informes' ); ?></strong><small><?php esc_html_e( 'We create a key for this site only', 'infocoche-informes' ); ?></small></div></li>
		<li data-step="read"><span class="ic-step-dot"></span><div><strong><?php esc_html_e( 'Reading your account', 'infocoche-informes' ); ?></strong><small class="ic-connect-who"></small></div></li>
	</ol>
	<p class="ic-formerr" role="alert" hidden></p>
	<details class="ic-more">
		<summary><?php esc_html_e( 'I\'d rather paste the API key', 'infocoche-informes' ); ?></summary>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ic-inline">
			<input type="hidden" name="action" value="infocoche_informes_key">
			<input type="hidden" name="ic_page" value="<?php echo esc_attr( $page ); ?>">
			<?php wp_nonce_field( 'infocoche_informes_key_0' ); ?>
			<input type="password" name="api_key" autocomplete="off" placeholder="ic_live_…" aria-label="<?php esc_attr_e( 'API key', 'infocoche-informes' ); ?>">
			<button type="submit" class="ic-btn ic-btn-ghost"><?php esc_html_e( 'Check and save', 'infocoche-informes' ); ?></button>
		</form>
		<p class="ic-muted ic-small"><?php esc_html_e( 'You\'ll find it on infocoche.net, in your dashboard, API section. It is only used from your server.', 'infocoche-informes' ); ?></p>
	</details>
</div>
