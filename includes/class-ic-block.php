<?php
/**
 * "Informe DGT" block for the block editor. Rendered on the server with the same
 * code as the shortcode, so the editor preview is exactly what visitors see.
 * No build step: the editor script uses the wp.* globals.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Infocoche_Informes_Block {

	private $shortcode;

	public function __construct( $shortcode ) {
		$this->shortcode = $shortcode;
	}

	public function register() {
		add_action( 'init', array( $this, 'register_block' ) );
	}

	public function register_block() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		wp_register_script(
			'infocoche-informes-block',
			INFOCOCHE_INFORMES_URL . 'assets/js/block.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render', 'wp-i18n' ),
			INFOCOCHE_INFORMES_VERSION,
			true
		);
		wp_set_script_translations( 'infocoche-informes-block', 'infocoche-informes', INFOCOCHE_INFORMES_DIR . 'languages' );
		register_block_type(
			'infocoche/informe',
			array(
				'api_version'     => 2,
				'editor_script'   => 'infocoche-informes-block',
				'style'           => 'infocoche-informes',
				'render_callback' => array( $this, 'render' ),
				'attributes'      => self::attributes(),
			)
		);
		// The block's front-end style handle must exist in the editor too.
		if ( ! wp_style_is( 'infocoche-informes', 'registered' ) ) {
			wp_register_style( 'infocoche-informes', INFOCOCHE_INFORMES_URL . 'assets/css/form.css', array(), INFOCOCHE_INFORMES_VERSION );
		}
	}

	/** Block attribute => shortcode attribute. Empty means "as in the settings". */
	const MAP = array(
		'title'     => 'title',
		'intro'     => 'intro',
		'label'     => 'label',
		'color'     => 'color',
		'textColor' => 'text_color',
		'plate'     => 'matricula',
		'askName'   => 'nombre',
		'askDni'    => 'dni',
		'askPhone'  => 'telefono',
		'invoice'   => 'factura',
		'display'   => 'desglose',
	);

	public static function attributes() {
		$out = array();
		foreach ( array_keys( self::MAP ) as $k ) {
			$out[ $k ] = array( 'type' => 'string', 'default' => '' );
		}
		return $out;
	}

	public function render( $attributes ) {
		$atts = array();
		foreach ( self::MAP as $k => $sc ) {
			if ( ! empty( $attributes[ $k ] ) ) {
				$atts[ $sc ] = $attributes[ $k ];
			}
		}
		return $this->shortcode->render( $atts );
	}
}
