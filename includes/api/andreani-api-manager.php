<?php
/**
 * Andreani_Api_Manager
 *
 * @package Andreani_Shipping
 */

defined( 'ABSPATH' ) || exit;

require_once ANDREANI_PLUGIN_DIR . 'includes/services/andreani-settings-service.php';
require_once ANDREANI_PLUGIN_DIR . 'includes/services/andreani-cache-service.php';
require_once ANDREANI_PLUGIN_DIR . 'includes/api/andreani-api-interface.php';
require_once ANDREANI_PLUGIN_DIR . 'includes/api/common/andreani-base-api.php';
require_once ANDREANI_PLUGIN_DIR . 'includes/api/corpo/andreani-corpo.php';
require_once ANDREANI_PLUGIN_DIR . 'includes/api/pyme/andreani-pyme.php';
require_once ANDREANI_PLUGIN_DIR . 'includes/api/common/andreani-api-utils.php';

class Andreani_Api_Manager {
    private static $api_instance = null;

    /**
     * Obtener la instancia de API configurada
     * Punto de entrada principal - se auto-inicializa
     *
     * @return mixed|null
     */
    public static function get_api() {
        if ( null === self::$api_instance ) {
            self::initialize_from_settings();
        }
        return self::$api_instance;
    }

    /**
     * Verificar si la API está disponible
     *
     * @return bool
     */
    public static function is_api_available() {
        return self::get_api() !== null;
    }

    /**
     * Inicializar API desde configuración guardada
     */
    private static function initialize_from_settings() {
        $settings = Andreani_Settings_Service::get_settings();

        if ( empty( $settings ) ) {
            Andreani_Utils::andreani_log( '[CONFIG] No hay configuración activa de Andreani - verifique que el método de envío esté configurado y activado', 'warning' );
            return;
        }

        try {
            self::$api_instance = self::create_api_instance( $settings );
            $tipo = Andreani_Settings_Service::get_client_type();
            Andreani_Utils::andreani_log( "[CONFIG] API inicializada correctamente - Tipo cliente: {$tipo}", 'info' );
        } catch ( Exception $e ) {
            Andreani_Utils::andreani_log( '[CONFIG] Error al inicializar API: ' . $e->getMessage(), 'error' );
            self::$api_instance = null;
        }
    }

    /**
     * Obtener el tipo de cliente configurado
     *
     * @return string 'pyme' o 'corporativo'
     */
    public static function get_client_type() {
        return Andreani_Settings_Service::get_client_type();
    }

    /**
     * Crear instancia API basada en el tipo de cliente
     * Factory method consolidado
     *
     * @param array $settings
     * @return Andreani_API_Interface|null
     */
    private static function create_api_instance($settings) {
        if (empty($settings['hash_andreani'])) {
            Andreani_Utils::andreani_log("[CONFIG] Credencial ID no configurada - configure el método de envío Andreani", 'error');
            return null;
        }

        $tipo_cliente = isset($settings['tipo_cliente']) && ! empty($settings['tipo_cliente'])
            ? $settings['tipo_cliente']
            : Andreani_Utils::detect_client_type_from_hash($settings['hash_andreani']);

        if (empty($tipo_cliente)) {
            Andreani_Utils::andreani_log("[CONFIG] No se pudo detectar el tipo de cliente desde la credencial", 'error');
            return null;
        }

        $config = array(
            'hash_andreani' => $settings['hash_andreani'],
            'cp_origen' => isset($settings['cp_origen']) ? $settings['cp_origen'] : '',
            'mostrar_sin_decimales' => isset($settings['mostrar_sin_decimales']) ? $settings['mostrar_sin_decimales'] === 'yes' : false,
            'envio_gratis' => isset($settings['envio_gratis']) ? $settings['envio_gratis'] === 'yes' : false,
            'envio_gratis_monto_minimo' => isset($settings['envio_gratis_monto_minimo']) && $settings['envio_gratis_monto_minimo'] !== '' ? floatval($settings['envio_gratis_monto_minimo']) : 0,
        );

        try {
            if ($tipo_cliente === 'pyme') {
                $api = Andreani_Pyme_Api::get_instance();
            } else {
                $api = Andreani_Corpo_Api::get_instance();
            }

            $api->init_with_credentials($config);
            return $api;

        } catch (Exception $e) {
            Andreani_Utils::andreani_log("[CONFIG] Error al inicializar API ({$tipo_cliente}): " . $e->getMessage(), 'error');
            return null;
        }
    }

    /**
     * Método estático para delegar llamadas a la instancia de la API configurada
     *
     * @param string $method Nombre del método
     * @param array  $args   Argumentos
     * @return mixed|null
     */
    public static function __callStatic( $method, $args ) {
        $cache_result = Andreani_Cache_Service::get( $method, $args );
        if ( $cache_result !== null ) {
            return $cache_result;
        }

        $api = self::get_api();
        if ( ! $api ) {
            return null;
        }

        $result = call_user_func_array( array( $api, $method ), $args );
        Andreani_Cache_Service::set( $method, $args, $result );

        return $result;
    }

    /**
     * Validar hash (para configuración admin)
     *
     * @param string $hash
     * @param string $tipo_cliente (opcional, se detecta automáticamente desde el hash)
     * @return bool
     */
    public static function validate_hash( $hash, $tipo_cliente = null ) {
        if ( empty( $tipo_cliente ) ) {
            $tipo_cliente = Andreani_Utils::detect_client_type_from_hash( $hash );
        }

        if ( empty( $tipo_cliente ) ) {
            return false;
        }

        $temp_settings = array(
            'tipo_cliente' => $tipo_cliente,
            'hash_andreani' => $hash,
            'cp_origen' => ''
        );

        $temp_api = self::create_api_instance($temp_settings);
        return $temp_api ? $temp_api->validate_hash( $hash ) : false;
    }

    /**
     * Limpiar cache de configuración
     * Útil cuando se actualiza la configuración
     */
    public static function clear_settings_cache() {
        Andreani_Settings_Service::clear_cache();
        self::$api_instance = null;
    }
}