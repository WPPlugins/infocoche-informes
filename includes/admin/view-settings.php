<?php
/**
 * Ajustes in tabs: Cuenta (connection + balance alerts), Marca, Emails,
 * Equipo (who may ask for reports) and Avanzado (diagnostics).
 *
 * @var Infocoche_Informes_Admin $this
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template included inside Infocoche_Informes_Admin::view()/part(): its variables are local to that method, not globals.
$s    = $this->p->settings;
$o    = $s->all();
$tabs = array(
	'account'  => __( 'Account', 'infocoche-informes' ),
	'brand'    => __( 'Brand', 'infocoche-informes' ),
	'emails'   => __( 'Emails', 'infocoche-informes' ),
	'team'     => __( 'Team', 'infocoche-informes' ),
	'advanced' => __( 'Advanced', 'infocoche-informes' ),
);
$tab  = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'account'; // phpcs:ignore WordPress.Security.NonceVerification
$tab  = isset( $tabs[ $tab ] ) ? $tab : 'account';
$this->open( __( 'Settings', 'infocoche-informes' ) );
?>
<nav class="ic-tabs" aria-label="<?php esc_attr_e( 'Settings sections', 'infocoche-informes' ); ?>">
	<?php foreach ( $tabs as $k => $l ) : ?>
		<a href="<?php echo esc_url( $this->url( 'settings', array( 'tab' => $k ) ) ); ?>" class="<?php echo $tab === $k ? 'is-on' : ''; ?>"><?php echo esc_html( $l ); ?></a>
	<?php endforeach; ?>
</nav>
<?php
$this->part( 'settings-' . $tab, array( 's' => $s, 'o' => $o ) );
$this->close();
