<?php
/**
 * Ajustes > Equipo: what each WordPress role may do, permission by permission.
 *
 * @var Infocoche_Informes_Admin    $this
 * @var Infocoche_Informes_Settings $s
 * @var array       $o
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template included inside Infocoche_Informes_Admin::view()/part(): its variables are local to that method, not globals.
$roles  = Infocoche_Informes_Caps::team_role_choices();
$perms  = Infocoche_Informes_Caps::perms();
$caps   = new Infocoche_Informes_Caps( $s );
$matrix = $caps->matrix();
$counts = count_users();
$icons  = array( 'request' => 'plus', 'requests' => 'list', 'stats' => 'chart', 'recharge' => 'coins', 'sales' => 'card', 'settings' => 'key' );
?>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ic-stack">
	<?php $this->form_head( 'settings', 'team' ); ?>
	<input type="hidden" name="ic_roles" value="1">
	<section class="ic-card ic-stack">
		<div class="ic-cardhead"><span class="ic-cardhead-ico"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'users', 18 ), Infocoche_Informes_Admin::allowed_html() ); ?></span>
			<div><h2 class="ic-h2"><?php esc_html_e( 'What each person can do', 'infocoche-informes' ); ?></h2>
			<span class="ic-muted"><?php esc_html_e( 'Each person signs in with their own WordPress user. Tick what they can do by role. The reports they request use your account\'s credits.', 'infocoche-informes' ); ?></span></div></div>
		<div class="ic-matrix-wrap">
			<table class="ic-matrix">
				<thead><tr>
					<th></th>
					<th><?php esc_html_e( 'Administrators', 'infocoche-informes' ); ?><small><?php esc_html_e( 'always everything', 'infocoche-informes' ); ?></small></th>
					<?php foreach ( $roles as $key => $label ) : ?>
						<?php $n = isset( $counts['avail_roles'][ $key ] ) ? (int) $counts['avail_roles'][ $key ] : 0; ?>
						<?php /* translators: %d users */ ?>
						<th><?php echo esc_html( $label ); ?><small><?php echo esc_html( sprintf( _n( '%d user', '%d users', $n, 'infocoche-informes' ), $n ) ); ?></small></th>
					<?php endforeach; ?>
				</tr></thead>
				<tbody>
				<?php foreach ( $perms as $pk => $p ) : ?>
					<tr>
						<th scope="row"><span class="ic-perm"><?php echo wp_kses( Infocoche_Informes_Admin::icon( $icons[ $pk ], 15 ), Infocoche_Informes_Admin::allowed_html() ); ?><?php echo esc_html( $p[1] ); ?></span></th>
						<td><span class="ic-cb is-on is-fixed" aria-label="<?php esc_attr_e( 'Always', 'infocoche-informes' ); ?>"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'check', 12 ), Infocoche_Informes_Admin::allowed_html() ); ?></span></td>
						<?php foreach ( $roles as $key => $label ) : ?>
							<td><label class="ic-cbl"><input type="checkbox" name="<?php echo esc_attr( $this->field( 'role_perms' ) . '[' . $key . '][]' ); ?>" value="<?php echo esc_attr( $pk ); ?>" <?php checked( ! empty( $matrix[ $key ] ) && in_array( $pk, (array) $matrix[ $key ], true ) ); ?>>
								<span class="ic-cb"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'check', 12 ), Infocoche_Informes_Admin::allowed_html() ); ?></span><span class="screen-reader-text"><?php echo esc_html( $label . ': ' . $p[1] ); ?></span></label></td>
						<?php endforeach; ?>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<div class="ic-actions"><button type="submit" class="ic-btn ic-btn-primary"><?php esc_html_e( 'Save changes', 'infocoche-informes' ); ?></button>
			<a class="ic-link" href="<?php echo esc_url( admin_url( 'user-new.php' ) ); ?>"><?php echo wp_kses( Infocoche_Informes_Admin::icon( 'user', 13 ), Infocoche_Informes_Admin::allowed_html() ); ?> <?php esc_html_e( 'Add a person', 'infocoche-informes' ); ?></a></div>
	</section>
</form>
