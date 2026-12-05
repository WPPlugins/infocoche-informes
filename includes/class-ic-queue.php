<?php
/**
 * Reports asked from the admin run in the background: the browser drives them
 * one by one while the page is open (and shows the progress), and WP-Cron
 * finishes whatever is left if the page is closed. claim() guarantees each row
 * is generated once, whoever gets to it.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Infocoche_Informes_Queue {

	const HOOK        = 'infocoche_informes_process_queue';
	const WEEKLY_HOOK = 'infocoche_informes_weekly_summary';
	const MAX_LINES   = 200;
	const STUCK_MIN   = 15;

	/** @var Infocoche_Informes_Plugin */
	private $p;

	public function __construct( $plugin ) {
		$this->p = $plugin;
	}

	public function register() {
		add_action( self::HOOK, array( $this, 'run' ) );
		add_action( self::WEEKLY_HOOK, array( $this->p->fulfillment, 'weekly_summary' ) );
		if ( ! wp_next_scheduled( self::WEEKLY_HOOK ) ) {
			wp_schedule_event( strtotime( 'next monday 07:00' ) - (int) round( (float) get_option( 'gmt_offset' ) * HOUR_IN_SECONDS ), 'weekly', self::WEEKLY_HOOK );
		}
	}

	public static function schedule( $delay = 45 ) {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_single_event( time() + $delay, self::HOOK );
		}
	}

	/** Cron: generate queued rows for up to ~50 s, then hand over to the next run. */
	public function run() {
		$this->unstick();
		$until = time() + 50;
		foreach ( $this->p->storage->ids_with_status( 'QUEUED', 20 ) as $id ) {
			if ( time() > $until ) {
				break;
			}
			$this->p->fulfillment->fulfill( $id, array( 'QUEUED' ) );
		}
		if ( $this->p->storage->count( 'QUEUED' ) ) {
			self::schedule( 5 );
		}
	}

	/**
	 * A PHP process killed mid-report leaves its row in PROCESSING. Retrying is
	 * safe: within 24 h the API returns the same report without spending.
	 */
	private function unstick() {
		global $wpdb;
		$table = Infocoche_Informes_Storage::table_name();
		$wpdb->query( // phpcs:ignore
			$wpdb->prepare(
				"UPDATE {$table} SET status = 'ERROR', message = %s WHERE status = 'PROCESSING' AND updated_at < %s", // phpcs:ignore
				__( 'It was interrupted. Retrying doesn\'t use another credit within 24 hours.', 'infocoche-informes' ),
				gmdate( 'Y-m-d H:i:s', time() - self::STUCK_MIN * MINUTE_IN_SECONDS )
			)
		);
	}

	/**
	 * One line per vehicle: "plate", "plate, email" or "plate, email, name"
	 * (comma, semicolon or tab, as pasted from a spreadsheet). Repeated plates
	 * count once.
	 *
	 * @return array{items: array, invalid: array}
	 */
	public static function parse_lines( $text ) {
		$items   = array();
		$invalid = array();
		$seen    = array();
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $text ) as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}
			$parts = array_map( 'trim', preg_split( '/[,;\t]/', $line ) );
			$plate = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', array_shift( $parts ) ) );
			$email = '';
			$name  = '';
			foreach ( $parts as $p ) {
				if ( '' === $p ) {
					continue;
				}
				if ( ! $email && is_email( $p ) ) {
					$email = sanitize_email( $p );
				} elseif ( ! $name ) {
					$name = mb_substr( sanitize_text_field( $p ), 0, 120 );
				}
			}
			if ( strlen( $plate ) < 4 || strlen( $plate ) > 17 ) {
				$invalid[] = $line;
				continue;
			}
			if ( isset( $seen[ $plate ] ) ) {
				continue;
			}
			$seen[ $plate ] = true;
			$items[]        = array( 'plate' => $plate, 'email' => $email, 'name' => $name );
		}
		return array( 'items' => array_slice( $items, 0, self::MAX_LINES ), 'invalid' => $invalid );
	}

	/** Queue reports asked from the admin. Returns the row ids. */
	public function enqueue( array $items, $batch_id = null ) {
		$ids = array();
		foreach ( $items as $it ) {
			$ids[] = $this->p->storage->record(
				array(
					'source'        => $batch_id ? 'bulk' : 'admin',
					'batch_id'      => $batch_id,
					'requested_by'  => get_current_user_id(),
					'plate'         => $it['plate'],
					'status'        => 'QUEUED',
					'stage'         => 'queued',
					'target_email'  => $it['email'] ? $it['email'] : null,
					'customer_name' => $it['name'] ? $it['name'] : null,
				)
			);
		}
		self::schedule();
		return $ids;
	}
}
