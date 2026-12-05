<?php
/**
 * Who can do what. One capability per permission, granted on the fly from the
 * matrix in Ajustes > Equipo (nothing is written to the roles, so removing the
 * plugin leaves no trace). Administrators always have everything.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Infocoche_Informes_Caps {

	const REQUEST  = 'infocoche_informes_request';   // Ask for reports (one or a batch).
	const REQUESTS = 'infocoche_informes_requests';  // See requests, download, resend.
	const STATS    = 'infocoche_informes_stats';     // Statistics.
	const RECHARGE = 'infocoche_informes_recharge';  // Buy credits, open the web account.
	const SALES    = 'infocoche_informes_sales';     // Payments, price, the web form.
	const SETTINGS = 'infocoche_informes_settings';  // Settings and connection.
	const ANY      = 'infocoche_informes_any';       // Sees the menu at all.
	const MANAGE   = self::SETTINGS;          // v3.0 name.

	/** @var Infocoche_Informes_Settings */
	private $settings;

	public function __construct( $settings ) {
		$this->settings = $settings;
	}

	public function register() {
		add_filter( 'user_has_cap', array( $this, 'grant' ), 10, 4 );
	}

	/** Permission key => label, in the order of the matrix. */
	public static function perms() {
		return array(
			'request'  => array( self::REQUEST, __( 'Request reports, one or in batches', 'infocoche-informes' ) ),
			'requests' => array( self::REQUESTS, __( 'See requests, download and resend', 'infocoche-informes' ) ),
			'stats'    => array( self::STATS, __( 'See statistics', 'infocoche-informes' ) ),
			'recharge' => array( self::RECHARGE, __( 'Top up credits and open the account', 'infocoche-informes' ) ),
			'sales'    => array( self::SALES, __( 'Payments, price and the site\'s form', 'infocoche-informes' ) ),
			'settings' => array( self::SETTINGS, __( 'Settings and connection', 'infocoche-informes' ) ),
		);
	}

	/** What a role gets when first ticked. */
	public static function default_perms() {
		return array( 'request', 'requests', 'stats' );
	}

	/** role => [perm keys]. v3.0 kept a plain list of roles. */
	public function matrix() {
		$m = $this->settings->get( 'role_perms' );
		if ( is_array( $m ) && $m ) {
			return $m;
		}
		$out = array();
		foreach ( (array) $this->settings->get( 'team_roles' ) as $role ) {
			$out[ $role ] = self::default_perms();
		}
		return $out;
	}

	public function grant( $allcaps, $caps, $args, $user ) {
		$ours = array( self::REQUEST, self::REQUESTS, self::STATS, self::RECHARGE, self::SALES, self::SETTINGS, self::ANY );
		if ( ! array_intersect( $caps, $ours ) ) {
			return $allcaps;
		}
		if ( ! empty( $allcaps['manage_options'] ) ) {
			foreach ( $ours as $c ) {
				$allcaps[ $c ] = true;
			}
			return $allcaps;
		}
		if ( ! $user ) {
			return $allcaps;
		}
		$perms  = self::perms();
		$matrix = $this->matrix();
		foreach ( (array) $user->roles as $role ) {
			if ( empty( $matrix[ $role ] ) ) {
				continue;
			}
			foreach ( (array) $matrix[ $role ] as $key ) {
				if ( isset( $perms[ $key ] ) ) {
					$allcaps[ $perms[ $key ][0] ] = true;
					$allcaps[ self::ANY ]         = true;
				}
			}
		}
		return $allcaps;
	}

	/** Roles an owner may give access to (administrators always have it). */
	public static function team_role_choices() {
		$out = array();
		foreach ( wp_roles()->get_names() as $key => $name ) {
			if ( in_array( $key, array( 'administrator', 'subscriber', 'customer' ), true ) ) {
				continue;
			}
			$out[ $key ] = translate_user_role( $name );
		}
		return $out;
	}
}
