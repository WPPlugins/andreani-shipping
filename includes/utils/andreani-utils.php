<?php
/**
 * Clase con utilidades para el plugin Andreani WooCommerce
 *
 * @package AndreaniPlugin
 */

defined( 'ABSPATH' ) || exit;

class Andreani_Utils {
    /**
     * Realizar petición HTTP genérica
     *
     * @param string $method   Método HTTP (GET, POST, PUT, DELETE)
     * @param string $endpoint URL del endpoint
     * @param array  $body     Datos del cuerpo (opcional)
     * @param array  $headers  Headers HTTP (opcional)
     * @param int    $retries  Número de reintentos en caso de error (opcional, por defecto 0)
     * @param int    $timeout  Timeout en segundos (opcional, por defecto 15)
     * @return array|WP_Error
     */
    public static function make_request( $method, $endpoint, $body = array(), $headers = array('Content-Type' => 'application/json'), $retries = 0, $timeout = null ) {
        if ( null === $timeout || $timeout <= 0 ) {
            $timeout = 15;
        }

        $args = array(
            'method'  => $method,
            'headers' => $headers,
            'timeout' => $timeout,
        );

        if ( ! empty( $body ) && 'GET' !== $method ) {
            $args['body'] = wp_json_encode( $body );
        }

        $endpoint_path = wp_parse_url( $endpoint, PHP_URL_PATH );
        $endpoint_path = $endpoint_path ? basename( $endpoint_path ) : 'unknown';

        $body_log = '';
        if ( ! empty( $body ) && 'GET' !== $method ) {
            $body_json = wp_json_encode( $body );
            $body_log = ' | Body: ' . $body_json;
        }

        $attempt = 0;
        $start_time = microtime( true );

        while ( $attempt <= $retries ) {
            $response = wp_remote_request( $endpoint, $args );
            $elapsed_ms = round( ( microtime( true ) - $start_time ) * 1000 );

            if ( is_wp_error( $response ) ) {
                $error_code = $response->get_error_code();
                $error_msg = $response->get_error_message();
                self::andreani_log( "[HTTP] {$method} /{$endpoint_path} - Error de conexión: [{$error_code}] {$error_msg} (intento " . ( $attempt + 1 ) . ", {$elapsed_ms}ms){$body_log}", 'error' );
                if ( ++$attempt > $retries ) return $response;
                self::sleep_retry($attempt);
                $start_time = microtime( true );
                continue;
            }

            $response_code = wp_remote_retrieve_response_code( $response );
            if ( $response_code < 200 || $response_code >= 300 ) {
                $response_body = wp_remote_retrieve_body( $response );
                $error_detail = self::extract_api_error_message( $response_body );
                self::andreani_log( "[HTTP] {$method} /{$endpoint_path} - Error {$response_code}: {$error_detail} (intento " . ( $attempt + 1 ) . ", {$elapsed_ms}ms){$body_log}", 'error' );
                if ( ++$attempt > $retries ) return new WP_Error( 'http_error', "Error HTTP {$response_code}: {$error_detail}" );
                self::sleep_retry($attempt);
                $start_time = microtime( true );
                continue;
            }

            $response_body = wp_remote_retrieve_body( $response );
            self::andreani_log( "[HTTP] {$method} /{$endpoint_path} - OK {$response_code} ({$elapsed_ms}ms){$body_log}", 'debug' );

            return $response_body;
        }
        return new WP_Error( 'request_failed', 'La petición falló después de varios intentos.' );
    }

    /**
     * Helper para sleep exponencial en reintentos
     * Solo aplica en contexto admin/backend para no bloquear el frontend
     */
    private static function sleep_retry($attempt) {
        if ( ! is_admin() && ! ( defined( 'DOING_CRON' ) && DOING_CRON ) ) {
            return;
        }

        if ( $attempt > 1 ) {
            $sleep = min( 3 * pow(2, $attempt - 2), 10 );
            sleep($sleep);
        }
    }

    /**
     * Extrae el mensaje de error de una respuesta de API
     *
     * @param string $response_body Cuerpo de la respuesta
     * @return string Mensaje de error legible
     */
    private static function extract_api_error_message( $response_body ) {
        if ( empty( $response_body ) ) {
            return 'Sin respuesta del servidor';
        }

        $decoded = json_decode( $response_body, true );
        if ( json_last_error() !== JSON_ERROR_NONE ) {
            return substr( $response_body, 0, 200 );
        }

        if ( isset( $decoded['message'] ) ) {
            return $decoded['message'];
        }
        if ( isset( $decoded['error']['message'] ) ) {
            return $decoded['error']['message'];
        }
        if ( isset( $decoded['response']['message'] ) ) {
            return $decoded['response']['message'];
        }
        if ( isset( $decoded['errors'] ) && is_array( $decoded['errors'] ) ) {
            return implode( ', ', array_map( function( $e ) {
                return is_array( $e ) && isset( $e['message'] ) ? $e['message'] : (string) $e;
            }, $decoded['errors'] ) );
        }

        return 'Error desconocido';
    }

    /**
     * Cache para el estado del modo debug
     *
     * @var bool|null
     */
    private static $debug_mode_cache = null;

    /**
     * Verificar si el modo debug está habilitado
     *
     * @return bool
     */
    private static function is_debug_mode_enabled() {
        if ( self::$debug_mode_cache !== null ) {
            return self::$debug_mode_cache;
        }

        if ( ! function_exists( 'WC' ) ) {
            self::$debug_mode_cache = false;
            return false;
        }

        $cached_settings = get_transient( 'andreani_active_settings' );
        if ( $cached_settings !== false && is_array( $cached_settings ) ) {
            if ( ! isset( $cached_settings['modo_debug'] ) ) {
                self::$debug_mode_cache = false;
                return false;
            }
            self::$debug_mode_cache = ( $cached_settings['modo_debug'] === 'yes' );
            return self::$debug_mode_cache;
        }

        global $wpdb;
        $option_pattern = $wpdb->esc_like( 'woocommerce_andreani_shipping_' ) . '%' . $wpdb->esc_like( '_settings' );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $results = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT option_value FROM {$wpdb->options} WHERE option_name LIKE %s LIMIT 1",
                $option_pattern
            ),
            ARRAY_A
        );

        if ( ! empty( $results ) ) {
            $settings = maybe_unserialize( $results[0]['option_value'] );
            if ( is_array( $settings ) ) {
                if ( ! isset( $settings['modo_debug'] ) ) {
                    self::$debug_mode_cache = false;
                    return false;
                }
                self::$debug_mode_cache = ( $settings['modo_debug'] === 'yes' );
                return self::$debug_mode_cache;
            }
        }

        self::$debug_mode_cache = false;
        return false;
    }

    /**
     * Limpiar cache del modo debug (llamar cuando se actualiza la configuración)
     */
    public static function clear_debug_mode_cache() {
        self::$debug_mode_cache = null;
    }

    /**
     * Función para logging usando WooCommerce Logger
     *
     * @param string $message Mensaje a loggear
     * @param string $type Nivel del log (info, error, debug, warning)
     */
    public static function andreani_log( $message, $type = 'debug' ) {
        if ( ! self::is_debug_mode_enabled() ) {
            return;
        }

        if ( ! function_exists( 'wc_get_logger' ) ) {
            return;
        }

        $logger = wc_get_logger();
        $context = array( 'source' => 'andreani-shipping' );

        switch ( $type ) {
            case 'error':
                $logger->error( $message, $context );
                break;
            case 'warning':
                $logger->warning( $message, $context );
                break;
            case 'info':
                $logger->info( $message, $context );
                break;
            case 'debug':
            default:
                $logger->debug( $message, $context );
                break;
        }
    }

    /**
     * Mostrar mensaje de error en el admin
     *
     * @param string $message Mensaje a mostrar
     * @param bool   $is_dismissible Si el mensaje se puede cerrar
     */
    public static function show_error_message( $message, $is_dismissible = true ) {
        self::show_admin_notice( $message, 'error', $is_dismissible );
    }

    /**
     * Mostrar mensaje de información en el admin
     *
     * @param string $message Mensaje a mostrar
     * @param bool   $is_dismissible Si el mensaje se puede cerrar
     */
    public static function show_info_message( $message, $is_dismissible = true ) {
        self::show_admin_notice( $message, 'info', $is_dismissible );
    }

    /**
     * Mostrar mensaje de advertencia en el admin
     *
     * @param string $message Mensaje a mostrar
     * @param bool   $is_dismissible Si el mensaje se puede cerrar
     */
    public static function show_warning_message( $message, $is_dismissible = true ) {
        self::show_admin_notice( $message, 'warning', $is_dismissible );
    }

    /**
     * Mostrar mensaje de éxito en el admin
     *
     * @param string $message Mensaje a mostrar
     * @param bool   $is_dismissible Si el mensaje se puede cerrar
     */
    public static function show_success_message( $message, $is_dismissible = true ) {
        self::show_admin_notice( $message, 'success', $is_dismissible );
    }

    /**
     * Obtener datos de sesión usando WooCommerce session (más eficiente)
     *
     * @param string $key Clave de sesión a obtener
     * @param mixed  $default Valor por defecto si no existe
     * @return mixed Valor de sesión o default
     */
    public static function get_session_data( $key, $default = null ) {
        $key = sanitize_key( 'andreani_' . $key );

        if ( function_exists( 'WC' ) && WC()->session ) {
            $session_value = WC()->session->get( $key, $default );
        } else {
            if ( ! session_id() && ! headers_sent() ) {
                session_start();
            }
            $session_value = isset( $_SESSION[$key] ) ? $_SESSION[$key] : $default;
        }

        if ( is_null( $session_value ) ) {
            return $default;
        }

        if ( is_string( $session_value ) ) {
            return sanitize_text_field( $session_value );
        }

        if ( is_array( $session_value ) ) {
            return array_map( 'sanitize_text_field', $session_value );
        }

        if ( is_numeric( $session_value ) ) {
            return absint( $session_value );
        }

        if ( is_bool( $session_value ) ) {
            return (bool) $session_value;
        }

        return $default;
    }

    /**
     * Establecer datos en sesión usando WooCommerce session
     *
     * @param string $key Clave de sesión
     * @param mixed  $value Valor a guardar
     * @return bool True si se guardó correctamente
     */
    public static function set_session_data( $key, $value ) {
        $key = sanitize_key( 'andreani_' . $key );

        if ( is_object( $value ) ) {
            return false;
        }

        if ( is_string( $value ) ) {
            $value = sanitize_text_field( $value );
        } elseif ( is_array( $value ) ) {
            $value = array_map( 'sanitize_text_field', $value );
        } elseif ( is_numeric( $value ) ) {
            $value = absint( $value );
        } elseif ( ! is_bool( $value ) && ! is_null( $value ) ) {
            return false;
        }

        if ( function_exists( 'WC' ) && WC()->session ) {
            WC()->session->set( $key, $value );
        } else {
            if ( ! session_id() && ! headers_sent() ) {
                session_start();
            }
            $_SESSION[$key] = $value;
        }

        return true;
    }

    /**
     * Eliminar datos de sesión
     *
     * @param string $key Clave a eliminar
     * @return bool True si se eliminó
     */
    public static function unset_session_data( $key ) {
        $key = sanitize_key( 'andreani_' . $key );

        if ( function_exists( 'WC' ) && WC()->session ) {
            WC()->session->set( $key, null );
            return true;
        }

        if ( ! session_id() && ! headers_sent() ) {
            session_start();
        }

        if ( ! isset( $_SESSION[$key] ) ) {
            return false;
        }

        unset( $_SESSION[$key] );
        return true;
    }

    /**
     * Mostrar mensaje de WooCommerce faltante
     */
    public static function show_woocommerce_missing_notice() {
        self::show_error_message(
            __('El plugin Andreani Shipping requiere WooCommerce para funcionar.', 'andreani-shipping'),
            false
        );
    }

    /**
     * Mostrar notificaciones de admin de Andreani desde sesión
     */
    public static function show_andreani_admin_notice() {
        $notice = self::get_session_data('andreani_notice');

        if ( ! empty( $notice ) ) {
            $notice = sanitize_text_field( $notice );
            self::show_error_message( $notice );
        }
    }

    /**
     * Mostrar mensaje de admin
     *
     * @param string $message Mensaje a mostrar
     * @param string $type Tipo de mensaje (error, info, warning, success)
     * @param bool   $is_dismissible Si el mensaje se puede cerrar
     */
    private static function show_admin_notice( $message, $type = 'info', $is_dismissible = true ) {
        $dismissible_class = $is_dismissible ? 'is-dismissible' : '';
        $notice_class = "notice notice-{$type} {$dismissible_class}";

        ?>
        <div class="<?php echo esc_attr( $notice_class ); ?>">
            <p><?php echo esc_html( $message ); ?></p>
        </div>
        <?php
    }

    /**
     * Detecta el tipo de cliente desde la credencial ID (hash)
     * La credencial decodificada tiene formato: TipoCliente|hash_real
     * Ejemplo: Pyme|08h5R0YKMu1ImFf8GbNJJgGfW2uxAanKjuqGpHbR9ng=
     *
     * @param string $hash Credencial ID en base64
     * @return string|null 'pyme', 'corporativo' o null si no se puede detectar
     */
    public static function detect_client_type_from_hash( $hash ) {
        if ( empty( $hash ) ) {
            return null;
        }

        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Necesario para decodificar credencial de Andreani
        $decoded = base64_decode( $hash, true );
        if ( false === $decoded ) {
            return null;
        }

        $pipe_pos = strpos( $decoded, '|' );
        if ( false === $pipe_pos ) {
            return null;
        }

        $type_raw = substr( $decoded, 0, $pipe_pos );
        $type_lower = strtolower( trim( $type_raw ) );

        if ( 'pyme' === $type_lower ) {
            return 'pyme';
        }

        if ( 'corpo' === $type_lower || 'corporativo' === $type_lower ) {
            return 'corporativo';
        }

        return null;
    }

    /**
     * Extrae el firstName y lastName desde el nombre completo
     * @param string $full_name Nombre completo
     * @return array Array con 'firstName' y 'lastName'
     */
    public static function extract_name_parts($full_name) {
        if (empty($full_name)) {
            return array('firstName' => '', 'lastName' => '-');
        }

        $name_parts = explode(' ', trim($full_name));
        
        if (count($name_parts) === 1) {
            return array(
                'firstName' => $name_parts[0],
                'lastName' => '-'
            );
        }

        $last_name = array_pop($name_parts);
        $first_name = implode(' ', $name_parts);

        return array(
            'firstName' => $first_name,
            'lastName' => $last_name
        );
    }
}