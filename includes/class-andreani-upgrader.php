<?php
/**
 * Andreani Upgrader
 *
 * @package AndreaniPlugin
 */

defined( 'ABSPATH' ) || exit;

class Andreani_Upgrader {

	const DB_VERSION_OPTION = 'andreani_db_version';

	private static $upgrades = array(
		'1.4.0' => 'upgrade_1_4_0',
	);

	public static function maybe_upgrade() {
		$db_version = get_option( self::DB_VERSION_OPTION, '0' );

		if ( version_compare( $db_version, ANDREANI_PLUGIN_VERSION, '>=' ) ) {
			return;
		}

		self::run_pending_upgrades( $db_version );
		update_option( self::DB_VERSION_OPTION, ANDREANI_PLUGIN_VERSION );
	}

	private static function run_pending_upgrades( $from_version ) {
		if ( $from_version === '0' ) {
			return;
		}

		foreach ( self::$upgrades as $version => $method ) {
			if ( version_compare( $from_version, $version, '<' ) && method_exists( __CLASS__, $method ) ) {
				Andreani_Utils::andreani_log( "[UPGRADE] Ejecutando migración a v{$version}", 'info' );
				call_user_func( array( __CLASS__, $method ) );
			}
		}
	}

	/**
	 * v1.4.0: Forzar re-login Pyme por cambio en estructura de contratos
	 */
	private static function upgrade_1_4_0() {
		delete_option( 'andreani_pyme_info' );
		Andreani_Utils::andreani_log( '[UPGRADE 1.4.0] Cache Pyme limpiado', 'info' );
	}
}
