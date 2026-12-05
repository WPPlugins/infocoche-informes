<?php
/**
 * Ajustes > Marca: what the customer sees (name, logo, colour).
 *
 * @var Infocoche_Informes_Admin    $this
 * @var Infocoche_Informes_Settings $s
 * @var array       $o
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template included inside Infocoche_Informes_Admin::view()/part(): its variables are local to that method, not globals.
$logo = $s->logo_url();
?>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ic-grid2">
	<?php $this->form_head( 'settings', 'brand' ); ?>
	<section class="ic-card ic-stack">
		<h2 class="ic-h2"><?php esc_html_e( 'Your brand', 'infocoche-informes' ); ?></h2>
		<p class="ic-muted"><?php esc_html_e( 'It\'s what your customers see in the form and the emails. Info Coche appears nowhere.', 'infocoche-informes' ); ?></p>
		<label class="ic-field"><?php esc_html_e( 'Trading name', 'infocoche-informes' ); ?>
			<input type="text" name="<?php echo esc_attr( $this->field( 'brand_name' ) ); ?>" value="<?php echo esc_attr( $o['brand_name'] ); ?>" placeholder="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>"></label>
		<div class="ic-field"><?php esc_html_e( 'Logo', 'infocoche-informes' ); ?>
			<div class="ic-logo" data-ic-logo>
				<input type="hidden" name="<?php echo esc_attr( $this->field( 'logo_id' ) ); ?>" value="<?php echo (int) $o['logo_id']; ?>">
				<div class="ic-logo-preview"><?php echo $logo ? '<img src="' . esc_url( $logo ) . '" alt="">' : '<span class="ic-muted">' . esc_html__( 'No logo: your name is shown', 'infocoche-informes' ) . '</span>'; ?></div>
				<button type="button" class="ic-btn ic-btn-ghost ic-logo-pick"><?php esc_html_e( 'Choose logo', 'infocoche-informes' ); ?></button>
				<button type="button" class="ic-link ic-logo-clear" <?php echo $logo ? '' : 'hidden'; ?>><?php esc_html_e( 'Remove', 'infocoche-informes' ); ?></button>
			</div>
			<small><?php esc_html_e( 'Best horizontal with a transparent background.', 'infocoche-informes' ); ?></small></div>
		<label class="ic-field"><?php esc_html_e( 'Buttons colour', 'infocoche-informes' ); ?>
			<input type="color" name="<?php echo esc_attr( $this->field( 'primary_color' ) ); ?>" value="<?php echo esc_attr( $o['primary_color'] ); ?>"></label>
		<div><button type="submit" class="ic-btn ic-btn-primary"><?php esc_html_e( 'Save changes', 'infocoche-informes' ); ?></button></div>
	</section>
	<section class="ic-card">
		<h2 class="ic-h2"><?php esc_html_e( 'How it looks in the email', 'infocoche-informes' ); ?></h2>
		<?php list( $subject, $html ) = $this->p->fulfillment->customer_email( '1234BCD', home_url( '/' ), 'Ana' ); ?>
		<div class="ic-mail-subject"><?php echo esc_html( $subject ); ?></div>
		<iframe class="ic-mail-frame" title="<?php esc_attr_e( 'Email preview', 'infocoche-informes' ); ?>" srcdoc="<?php echo esc_attr( $html ); ?>" sandbox=""></iframe>
	</section>
</form>
