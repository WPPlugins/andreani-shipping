<?php
/**
 * Andreani_Api_Manager
 *
 * @package Andreani_Shipping
 */

defined( 'ABSPATH' ) || exit;

require_once ANDREANI_PLUGIN_DIR . 'includes/api/andreani-api-interface.php';
require_once ANDREANI_PLUGIN_DIR . 'includes/api/corpo/andreani-corpo.php';
require_once ANDREANI_PLUGIN_DIR . 'includes/api/pyme/andreani-pyme.php';
require_once ANDREANI_PLUGIN_DIR . 'includes/api/common/andreani-api-utils.php';

class Andreani_Api_Manager {
    private static $api_instance = null;
    private static $settings_cache = null;

    const CACHE_TTL_SUCURSALES = 2 * HOUR_IN_SECONDS;
    const CACHE_TTL_COTIZACION = 15 * MINUTE_IN_SECONDS;
    const CACHE_TTL_SETTINGS = HOUR_IN_SECONDS;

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
        $settings = self::get_andreani_settings();

        if ( empty( $settings ) ) {
            Andreani_Utils::andreani_log( '[CONFIG] No hay configuración activa de Andreani - verifique que el método de envío esté configurado y activado', 'warning' );
            return;
        }

        try {
            self::$api_instance = self::create_api_instance($settings);
            $tipo = isset( $settings['tipo_cliente'] ) ? $settings['tipo_cliente'] : 'corporativo';
            Andreani_Utils::andreani_log( "[CONFIG] API inicializada correctamente - Tipo cliente: {$tipo}", 'info' );
        } catch ( Exception $e ) {
            Andreani_Utils::andreani_log( '[CONFIG] Error al inicializar API: ' . $e->getMessage(), 'error' );
            self::$api_instance = null;
        }
    }

    /**
     * Buscar configuración activa
     *
     * @return array
     */
    private static function get_andreani_settings() {
        if ( self::$settings_cache !== null ) {
            return self::$settings_cache;
        }

        $cached_settings = get_transient( 'andreani_active_settings' );
        if ( $cached_settings !== false && is_array( $cached_settings ) ) {
            self::$settings_cache = $cached_settings;
            return $cached_settings;
        }

        $settings = self::find_active_settings();

        if ( ! empty( $settings ) ) {
            set_transient( 'andreani_active_settings', $settings, self::CACHE_TTL_SETTINGS );
            self::$settings_cache = $settings;
        }

        return $settings;
    }

    /**
     * Busca la configuración activa en la base de datos
     *
     * @return array
     */
    private static function find_active_settings() {
        global $wpdb;
        
        $option_pattern = $wpdb->esc_like( 'woocommerce_' . ANDREANI_SHIPPING_METHOD_ID . '_' ) . '%' . $wpdb->esc_like( '_settings' );
        $cache_key = 'andreani_settings_query_' . md5( $option_pattern );
        
        $results = wp_cache_get( $cache_key, 'andreani' );
        
        if ( false === $results ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Necesaria para buscar configuración con patrón LIKE
            $results = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s",
                    $option_pattern
                ),
                ARRAY_A
            );
            
            wp_cache_set( $cache_key, $results, 'andreani', 5 * MINUTE_IN_SECONDS );
        }

        if ( empty( $results ) ) {
            return array();
        }

        foreach ( $results as $row ) {
            $settings = maybe_unserialize( $row['option_value'] );

            if ( ! is_array( $settings ) ) {
                continue;
            }

            // Buscar la primera configuración que tenga credenciales válidas
            if ( ! empty( $settings['hash_andreani'] ) && ! empty( $settings['cp_origen'] ) ) {
                if ( preg_match( '/woocommerce_' . preg_quote( ANDREANI_SHIPPING_METHOD_ID, '/' ) . '_(\d+)_settings/', $row['option_name'], $matches ) ) {
                    return $settings;
                }
            }
        }

        return array();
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
     * @param string $method
     * @param array $args
     * @return mixed|null
     */
    public static function __callStatic( $method, $args ) {
        $cache_result = self::handle_cache($method, $args);
        if ($cache_result !== null) {
            return $cache_result;
        }

        $api = self::get_api();
        if ( ! $api ) {
            return null;
        }

        $result = call_user_func_array( array( $api, $method ), $args );

        self::save_to_cache($method, $args, $result);

        return $result;
    }

    /**
     * Maneja la lógica de cache para diferentes métodos
     *
     * @param string $method
     * @param array $args
     * @return mixed|null
     */
    private static function handle_cache($method, $args) {
        $cache_key = null;

        switch ($method) {
            case 'get_sucursales':
                if (!empty($args[0])) {
                    $cache_key = 'andreani_sucursales_' . $args[0];
                }
                break;

            case 'get_cotizacion':
                if (!empty($args[0])) {
                    $package_hash = md5(serialize($args[0]));
                    $cache_key = 'andreani_cotizacion_' . $package_hash;
                }
                break;
        }

        if ($cache_key) {
            $cached_result = get_transient($cache_key);
            if ($cached_result !== false) {
                return $cached_result;
            }
        }

        return null;
    }

    /**
     * Guarda resultados en cache según el método
     *
     * @param string $method
     * @param array $args
     * @param mixed $result
     */
    private static function save_to_cache($method, $args, $result) {
        if (is_wp_error($result) || empty($result)) {
            return;
        }

        $cache_key = null;
        $ttl = 0;

        switch ($method) {
            case 'get_sucursales':
                if (!empty($args[0])) {
                    $cache_key = 'andreani_sucursales_' . $args[0];
                    $ttl = self::CACHE_TTL_SUCURSALES;
                }
                break;

            case 'get_cotizacion':
                if (!empty($args[0]) && isset($result['rates']) && !empty($result['rates'])) {
                    $package_hash = md5(serialize($args[0]));
                    $cache_key = 'andreani_cotizacion_' . $package_hash;
                    $ttl = self::CACHE_TTL_COTIZACION;
                }
                break;
        }

        if ($cache_key && $ttl > 0) {
            set_transient($cache_key, $result, $ttl);
        }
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
        delete_transient('andreani_active_settings');
        self::$settings_cache = null;
        self::$api_instance = null;
        $option_pattern = 'woocommerce_' . ANDREANI_SHIPPING_METHOD_ID . '_';
        $cache_key = 'andreani_settings_query_' . md5( $option_pattern . '%_settings' );
        wp_cache_delete( $cache_key, 'andreani' );
    }
}