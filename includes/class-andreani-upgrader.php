<?php
/**
 * Andreani Upgrader
 *
 * Maneja las migraciones y actualizaciones de la base de datos del plugin.
 *
 * @package AndreaniPlugin
 */

defined( 'ABSPATH' ) || exit;

class Andreani_Upgrader {

	/**
	 * Opción de base de datos que almacena la versión actual del esquema.
	 */
	const DB_VERSION_OPTION = 'andreani_db_version';

	/**
	 * Registro de versiones y sus métodos de actualización correspondientes.
	 *
	 * @var array
	 */
	private static $upgrades = array(
		'1.4.0' => 'upgrade_1_4_0',
		'1.4.5' => 'upgrade_1_4_5',
	);

	/**
	 * Ejecuta las migraciones pendientes si es necesario.
	 *
	 * Compara la versión almacenada en la base de datos con la versión actual
	 * del plugin y ejecuta las actualizaciones necesarias.
	 *
	 * @return void
	 */
	public static function maybe_upgrade() {
		$db_version = get_option( self::DB_VERSION_OPTION, '0' );

		if ( version_compare( $db_version, ANDREANI_PLUGIN_VERSION, '>=' ) ) {
			return;
		}

		self::run_pending_upgrades( $db_version );
		update_option( self::DB_VERSION_OPTION, ANDREANI_PLUGIN_VERSION, false );
	}

	/**
	 * Ejecuta las actualizaciones pendientes basándose en la versión actual.
	 *
	 * @param string $from_version Versión desde la cual actualizar.
	 * @return void
	 */
	private static function run_pending_upgrades( $from_version ) {
		if ( '0' === $from_version ) {
			return;
		}

		foreach ( self::$upgrades as $version => $method ) {
			if ( version_compare( $from_version, $version, '<' ) && method_exists( __CLASS__, $method ) ) {
				Andreani_Utils::andreani_log( "[UPGRADE] Ejecutando migración a v{$version}", 'info' );
				
				try {
					call_user_func( array( __CLASS__, $method ) );
					Andreani_Utils::andreani_log( "[UPGRADE] Migración a v{$version} completada", 'info' );
				} catch ( \Throwable $e ) {
					Andreani_Utils::andreani_log( "[UPGRADE] Error en migración a v{$version}: " . $e->getMessage(), 'error' );
				}
			}
		}
	}

	/**
	 * Migración a versión 1.4.0
	 *
	 * Limpia el cache legacy de información Pyme.
	 *
	 * @return void
	 */
	private static function upgrade_1_4_0() {
		delete_option( 'andreani_pyme_info' );
		Andreani_Utils::andreani_log( '[UPGRADE 1.4.0] Cache Pyme limpiado', 'info' );
	}

	/**
	 * Migración a versión 1.4.5
	 *
	 * Migra el campo 'costo_adicional_enabled' en configuración de modos de envío.
	 * Añade el campo si no existe, basándose en si hay un costo adicional configurado.
	 *
	 * @return void
	 */
	private static function upgrade_1_4_5() {
		global $wpdb;

		$instances = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT option_name, option_value 
				FROM {$wpdb->options} 
				WHERE option_name LIKE %s 
				AND option_name LIKE %s",
				'woocommerce_andreani_%',
				'%_settings'
			)
		);

		if ( empty( $instances ) ) {
			Andreani_Utils::andreani_log( '[UPGRADE 1.4.5] No se encontraron instancias de Andreani', 'info' );
			return;
		}

		$migrated_count = 0;

		foreach ( $instances as $row ) {
			$settings = maybe_unserialize( $row->option_value );

			if ( ! is_array( $settings ) ) {
				continue;
			}

			$config_por_modo_json = isset( $settings['config_por_modo'] ) ? $settings['config_por_modo'] : '{}';
			$config_por_modo = json_decode( $config_por_modo_json, true );

			if ( ! is_array( $config_por_modo ) || empty( $config_por_modo ) ) {
				continue;
			}

			$changed = false;

			foreach ( $config_por_modo as $modo_id => &$modo_config ) {
				if ( ! is_array( $modo_config ) ) {
					continue;
				}
				if ( ! isset( $modo_config['costo_adicional_enabled'] ) ) {
					$tiene_costo = isset( $modo_config['costo_adicional'] ) && $modo_config['costo_adicional'] > 0;
					$modo_config['costo_adicional_enabled'] = $tiene_costo;
					$changed = true;
				}
			}
			unset( $modo_config );

			if ( $changed ) {
				$settings['config_por_modo'] = wp_json_encode( $config_por_modo );
				update_option( $row->option_name, $settings, false );
				$migrated_count++;
			}
		}

		Andreani_Utils::andreani_log( "[UPGRADE 1.4.5] {$migrated_count} instancia(s) migradas", 'info' );
	}
}
