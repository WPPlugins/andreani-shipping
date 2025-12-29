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
    * @return array|WP_Error
    */
    public static function make_request( $method, $endpoint, $body = array(), $headers = array('Content-Type' => 'application/json'), $retries = 0 ) {
        $args = array(
            'method'  => $method,
            'headers' => $headers,
            'timeout' => 30,
        );

        if ( ! empty( $body ) && 'GET' !== $method ) {
            $args['body'] = wp_json_encode( $body );
        }

        //TODO: debug petición
        // $curl = "curl -X {$method} '{$endpoint}'";
        // foreach ( $headers as $key => $value ) {
        //     $curl .= " -H '{$key}: {$value}'";
        // }
        // if ( ! empty( $body ) && 'GET' !== $method ) {
        //     $pretty_body = json_encode( $body, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE );
        //     $pretty_body = str_replace("'", "\\'", $pretty_body);
        //     $curl .= " -d '\n" . $pretty_body . "\n'";
        // }
        // self::andreani_log( $curl, 'debug' );

        $attempt = 0;
        while ( $attempt <= $retries ) {
            $response = wp_remote_request( $endpoint, $args );

            // Error de conexión o WP_Error
            if ( is_wp_error( $response ) ) {
                $msg = 'Error en petición HTTP: ' . $response->get_error_message();
                self::andreani_log( $msg, 'error' );
                if ( ++$attempt > $retries ) return $response;
                self::sleep_retry($attempt);
                continue;
            }

            $response_code = wp_remote_retrieve_response_code( $response );
            if ( $response_code < 200 || $response_code >= 300 ) {
                $msg = sprintf( 'Error HTTP %d en petición a %s', $response_code, $endpoint );
                self::andreani_log( $msg, 'error' );
                if ( ++$attempt > $retries ) return new WP_Error( 'http_error', $msg );
                self::sleep_retry($attempt);
                continue;
            }

            $response_body = wp_remote_retrieve_body( $response );

            return $response_body;
        }
        return new WP_Error( 'request_failed', 'La petición falló después de varios intentos.' );
    }

    /**
     * Helper para sleep exponencial en reintentos
     */
    private static function sleep_retry($attempt) {
        if ( $attempt > 1 ) {
            $sleep = 3 * pow(2, $attempt - 2);
            sleep($sleep);
        }
    }

    /**
     * Función para logging
     *
     * @param string $message Mensaje a loggear
     * @param string $type Nivel del log (info, error, debug, warning)
     */
    public static function andreani_log( $message, $type = 'debug' ) {
        if( ! defined( 'WP_DEBUG' ) || ! WP_DEBUG ) {
            return;
        }

        $timestamp = current_time( 'Y-m-d H:i:s' );
        $log_message = "[$timestamp][Andreani][$type] $message";
        
        if ( defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            error_log( $log_message );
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
     * Obtener datos de sesión de forma segura
     *
     * @param string $key Clave de sesión a obtener
     * @param mixed  $default Valor por defecto si no existe
     * @return mixed Valor de sesión o default
     */
    public static function get_session_data( $key, $default = null ) {
        if ( ! session_id() ) {
            session_start();
        }

        $key = sanitize_key( $key );
        
        if ( ! isset( $_SESSION[$key] ) ) {
            return $default;
        }

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitizado inmediatamente según tipo de dato
        $session_value = $_SESSION[$key];
        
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
        
        self::andreani_log( 
            sprintf( 
                'Tipo de dato inesperado en sesión para key "%s": %s. Retornando valor por defecto.',
                $key,
                gettype( $session_value )
            ),
            'warning'
        );
        
        return $default;
    }

    /**
     * Establecer datos en sesión
     *
     * @param string $key Clave de sesión
     * @param mixed  $value Valor a guardar
     * @return bool True si se guardó correctamente
     */
    public static function set_session_data( $key, $value ) {
        if ( ! session_id() ) {
            session_start();
        }

        $key = sanitize_key( $key );
        
        if ( is_object( $value ) ) {
            self::andreani_log( 
                sprintf( 'Intento de guardar objeto en sesión para clave "%s" - no permitido', $key ),
                'error'
            );
            return false;
        }
        
        if ( is_string( $value ) ) {
            $value = sanitize_text_field( $value );
        } elseif ( is_array( $value ) ) {
            $value = array_map( 'sanitize_text_field', $value );
        } elseif ( is_numeric( $value ) ) {
            $value = absint( $value );
        } elseif ( ! is_bool( $value ) && ! is_null( $value ) ) {
            self::andreani_log( 
                sprintf( 'Tipo de dato no soportado para sesión: %s', gettype( $value ) ),
                'warning'
            );
            return false;
        }
        
        $_SESSION[$key] = $value;
        return true;
    }

    /**
     * Eliminar datos de sesión
     *
     * @param string $key Clave a eliminar
     * @return bool True si se eliminó
     */
    public static function unset_session_data( $key ) {
        if ( ! session_id() ) {
            session_start();
        }

        $key = sanitize_key( $key );

        if ( ! array_key_exists( $key, $_SESSION ) ) {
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
        self::andreani_log( "Mensaje admin mostrado [{$type}]: {$message}", 'debug' );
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