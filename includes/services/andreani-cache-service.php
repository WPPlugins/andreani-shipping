<?php
/**
 * Andreani_Cache_Service
 * Servicio centralizado para manejo de cache del plugin
 *
 * @package Andreani_Shipping
 */

defined( 'ABSPATH' ) || exit;

class Andreani_Cache_Service {
	/**
	 * TTL para cache de sucursales (2 horas)
	 */
	const TTL_SUCURSALES = 2 * HOUR_IN_SECONDS;

	/**
	 * TTL para cache de cotización exitosa (15 minutos)
	 */
	const TTL_COTIZACION = 15 * MINUTE_IN_SECONDS;

	const TTL_COTIZACION_FAILED = 5;

	/**
	 * Prefijos de cache
	 */
	const PREFIX_SUCURSALES = 'andreani_sucursales_';
	const PREFIX_COTIZACION = 'andreani_cotizacion_';

	/**
	 * Obtener resultado cacheado para un método
	 *
	 * @param string $method Nombre del método API
	 * @param array  $args   Argumentos del método
	 * @return mixed|null Resultado cacheado o null si no existe
	 */
	public static function get( $method, $args ) {
		$cache_key = self::build_cache_key( $method, $args );

		if ( empty( $cache_key ) ) {
			return null;
		}

		$cached_result = get_transient( $cache_key );
		return $cached_result !== false ? $cached_result : null;
	}

	/**
	 * Guardar resultado en cache
	 *
	 * @param string $method Nombre del método API
	 * @param array  $args   Argumentos del método
	 * @param mixed  $result Resultado a cachear
	 * @return bool True si se guardó correctamente
	 */
	public static function set( $method, $args, $result ) {
		if ( is_wp_error( $result ) || empty( $result ) ) {
			return false;
		}

		$cache_key = self::build_cache_key( $method, $args );
		$ttl       = self::get_ttl( $method, $result );

		if ( empty( $cache_key ) || $ttl <= 0 ) {
			return false;
		}

		return set_transient( $cache_key, $result, $ttl );
	}

	/**
	 * Obtener sucursales cacheadas
	 *
	 * @param string $postal_code Código postal
	 * @return array|null
	 */
	public static function get_sucursales( $postal_code ) {
		if ( empty( $postal_code ) ) {
			return null;
		}

		$cache_key     = self::PREFIX_SUCURSALES . $postal_code;
		$cached_result = get_transient( $cache_key );

		return $cached_result !== false ? $cached_result : null;
	}

	/**
	 * Guardar sucursales en cache
	 *
	 * @param string $postal_code Código postal
	 * @param array  $sucursales  Lista de sucursales
	 * @return bool
	 */
	public static function set_sucursales( $postal_code, $sucursales ) {
		if ( empty( $postal_code ) || is_wp_error( $sucursales ) || empty( $sucursales ) ) {
			return false;
		}

		$cache_key = self::PREFIX_SUCURSALES . $postal_code;
		return set_transient( $cache_key, $sucursales, self::TTL_SUCURSALES );
	}

	/**
	 * Obtener cotización cacheada
	 *
	 * @param array $package Paquete de WooCommerce
	 * @return array|null
	 */
	public static function get_cotizacion( $package ) {
		if ( empty( $package ) ) {
			return null;
		}

		$cache_key     = self::PREFIX_COTIZACION . self::hash_package( $package );
		$cached_result = get_transient( $cache_key );

		return $cached_result !== false ? $cached_result : null;
	}

	/**
	 * Guardar cotización en cache
	 *
	 * @param array $package Paquete de WooCommerce
	 * @param array $result  Resultado de cotización
	 * @return bool
	 */
	public static function set_cotizacion( $package, $result ) {
		if ( empty( $package ) || is_wp_error( $result ) ) {
			return false;
		}

		$cache_key = self::PREFIX_COTIZACION . self::hash_package( $package );

		if ( ! isset( $result['rates'] ) || empty( $result['rates'] ) ) {
			return set_transient( $cache_key, $result, self::TTL_COTIZACION_FAILED );
		}

		return set_transient( $cache_key, $result, self::TTL_COTIZACION );
	}

	/**
	 * Limpiar cache de sucursales para un código postal
	 *
	 * @param string $postal_code Código postal (opcional, vacío para limpiar todo)
	 */
	public static function clear_sucursales( $postal_code = '' ) {
		if ( ! empty( $postal_code ) ) {
			delete_transient( self::PREFIX_SUCURSALES . $postal_code );
		}
	}

	/**
	 * Construir clave de cache basada en método y argumentos
	 *
	 * @param string $method Nombre del método
	 * @param array  $args   Argumentos
	 * @return string|null Clave de cache o null
	 */
	private static function build_cache_key( $method, $args ) {
		switch ( $method ) {
			case 'get_sucursales':
				if ( ! empty( $args[0] ) ) {
					return self::PREFIX_SUCURSALES . $args[0];
				}
				break;

			case 'get_cotizacion':
				if ( ! empty( $args[0] ) ) {
					return self::PREFIX_COTIZACION . self::hash_package( $args[0] );
				}
				break;
		}

		return null;
	}

	/**
	 * Obtener TTL para un método específico
	 *
	 * @param string $method Nombre del método
	 * @param mixed  $result Resultado (para validaciones adicionales)
	 * @return int TTL en segundos
	 */
	private static function get_ttl( $method, $result ) {
		switch ( $method ) {
			case 'get_sucursales':
				return self::TTL_SUCURSALES;

			case 'get_cotizacion':
				return ( isset( $result['rates'] ) && ! empty( $result['rates'] ) )
					? self::TTL_COTIZACION
					: self::TTL_COTIZACION_FAILED;

			default:
				return 0;
		}
	}

	/**
	 * Generar hash único para un paquete
	 *
	 * Normaliza las keys relevantes para evitar cache misses por orden diferente.
	 *
	 * @param array $package Paquete de WooCommerce
	 * @return string Hash MD5
	 */
	private static function hash_package( $package ) {
		$key_data = array();

		if ( isset( $package['destination']['postcode'] ) ) {
			$key_data['postcode'] = $package['destination']['postcode'];
		}

		if ( isset( $package['contents'] ) ) {
			$items = array();
			foreach ( $package['contents'] as $item ) {
				$items[] = array(
					'id'  => isset( $item['product_id'] ) ? $item['product_id'] : 0,
					'qty' => isset( $item['quantity'] ) ? $item['quantity'] : 1,
				);
			}
			usort( $items, function( $a, $b ) {
				return $a['id'] - $b['id'];
			} );
			$key_data['items'] = $items;
		}

		if ( isset( $package['contents_cost'] ) ) {
			$key_data['cost'] = $package['contents_cost'];
		}

		if ( isset( $package['codigo_sucursal'] ) ) {
			$key_data['sucursal'] = $package['codigo_sucursal'];
		}

		return md5( wp_json_encode( $key_data ) );
	}
}
