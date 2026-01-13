<?php

/**
 * Plugin Name:  Andreani - WooCommerce (shipping plugin)
 *
 * @package AndreaniPlugin
 */

defined( 'ABSPATH' ) || exit;

class Andreani_Plugin {
    private static $instance = null;
    public $version = '1.4.0';

    private function __construct() {
        $this->define_constants();
        $this->includes();
        $this->init();
    }

    public static function get_instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function define_constants() {
        $constants = array(
            'ANDREANI_PLUGIN_VERSION'      => $this->version,
            'ANDREANI_PLUGIN_FILE'  => ANDREANI_PLUGIN_DIR . 'andreani-plugin.php',
            'ANDREANI_PLUGIN_URL'   => plugin_dir_url( ANDREANI_PLUGIN_FILE ),
        );

        foreach ( $constants as $name => $value ) {
            defined( $name ) || define( $name, $value );
        }
    }

    private function includes() {
        $files = array(
            'includes/utils/andreani-utils.php',
            'includes/class-andreani-upgrader.php',
            'includes/api/andreani-api-manager.php',
            'includes/checkout/andreani-checkout.php',
            'includes/order/andreani-order.php',
        );

        foreach ( $files as $file ) {
            $file_path = ANDREANI_PLUGIN_DIR . $file;
            if ( file_exists( $file_path ) ) {
                require_once $file_path;
            }
        }

        if ( is_admin() ) {
            $admin_files = array(
                'includes/admin/class-andreani-admin-menu.php',
                'includes/admin/class-andreani-shipments-list.php',
                'includes/admin/class-andreani-order-metabox.php',
                'includes/admin/class-andreani-ajax-handler.php',
                'includes/admin/class-andreani-admin-assets.php',
            );

            foreach ( $admin_files as $file ) {
                $file_path = ANDREANI_PLUGIN_DIR . $file;
                if ( file_exists( $file_path ) ) {
                    require_once $file_path;
                }
            }
        }
    }

    public function init() {
        add_action( 'admin_init', array( 'Andreani_Upgrader', 'maybe_upgrade' ) );
        
        if ( isset( $_COOKIE['andreani_notice'] ) && current_user_can( 'manage_options' ) ) {
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Sanitizado inmediatamente
            $notice_raw = isset( $_COOKIE['andreani_notice'] ) ? $_COOKIE['andreani_notice'] : '';
            
            $notice = sanitize_text_field( wp_unslash( $notice_raw ) );
            
            if ( strlen( $notice ) > 500 ) {
                $notice = substr( $notice, 0, 500 );
            }
            
            if ( ! empty( $notice ) ) {
                Andreani_Utils::set_session_data( 'andreani_notice', $notice );
                add_action( 'admin_notices', array( 'Andreani_Utils', 'show_andreani_admin_notice' ) );
                
                if ( ! headers_sent() ) {
                    setcookie( 'andreani_notice', '', time() - 3600, COOKIEPATH, COOKIE_DOMAIN, is_ssl(), true );
                }
            }
        }

        if ( ! self::is_woocommerce_active() ) {
            add_action( 'admin_notices', array( 'Andreani_Utils', 'show_woocommerce_missing_notice' ) );
            return;
        }

        add_filter( 'plugin_action_links_' . plugin_basename( ANDREANI_PLUGIN_FILE ), array( $this, 'andreani_plugin_actions_links' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'admin_enqueue_scripts' ) );
        add_filter( 'woocommerce_shipping_methods', array( $this, 'add_andreani_shipping_method' ) );
        add_action( 'woocommerce_shipping_init', array( $this, 'init_andreani_shipping_method' ) );
        add_action( 'wp_ajax_andreani_refresh_contratos', array( $this, 'ajax_refresh_contratos' ) );

        Andreani_Checkout::get_instance();
        Andreani_Order::get_instance();

        if ( is_admin() ) {
            Andreani_Admin_Menu::get_instance();
            Andreani_Order_Metabox::get_instance();
            Andreani_Ajax_Handler::get_instance();
            Andreani_Admin_Assets::get_instance();
        }
    }

    /**
     * Verifica si WooCommerce está activo
     *
     * @return bool
     */
    private static function is_woocommerce_active() {
        return in_array( 'woocommerce/woocommerce.php', apply_filters( 'active_plugins', get_option( 'active_plugins' ) ) );
    }

    /**
     * Inicializa el método de envío Andreani
     * Se utiliza para registrar el método de envío en WooCommerce.
     */
    public function init_andreani_shipping_method() {
        if ( ! class_exists( 'Andreani_Shipping' ) ) {
            $shipping_file = ANDREANI_PLUGIN_DIR . 'includes/shipping/andreani-shipping.php';

            if ( file_exists( $shipping_file ) ) {
                require_once $shipping_file;
            }
        }
    }

    /**
     * Registra el método de envío de Andreani
     *
     * @param array $methods
     * @return array
     */
    public function add_andreani_shipping_method( $methods ) {
        $this->init_andreani_shipping_method();

        if ( class_exists( 'Andreani_Shipping' ) ) {
            $methods[ANDREANI_SHIPPING_METHOD_ID] = 'Andreani_Shipping';
        }

        return $methods;
    }

    /**
     * Verifica si WooCommerce está activo y si no hay conflictos con otros plugins
     *
     * @return void
     */
    public static function activation_check() {
        if ( ! self::is_woocommerce_active() ) {
            self::deactivate_with_message( 'El plugin Grupo Logístico Andreani requiere WooCommerce para funcionar.' );
        }

        $country_raw   = get_option( 'woocommerce_default_country', '' );
        $base_country  = is_string( $country_raw ) ? strtoupper( $country_raw ) : '';
        if ( strpos( $base_country, ':' ) !== false ) {
            $base_country = substr( $base_country, 0, strpos( $base_country, ':' ) );
        }
        if ( 'AR' !== $base_country ) {
            self::deactivate_with_message( 'Este plugin solo puede activarse para tiendas con país base Argentina (AR). Vaya a WooCommerce > Ajustes > General y configure Ubicación de la tienda en Argentina.' );
        }
        $conflicting_plugins = array(
            'wanderlust-andreani-shipping/wanderlust-andreani-shipping.php',
        );
        foreach ( $conflicting_plugins as $plugin ) {
            if ( in_array( $plugin, apply_filters( 'active_plugins', get_option( 'active_plugins' ) ) ) ) {
                $plugin_name = strpos( $plugin, '/' ) !== false ? substr( $plugin, 0, strpos( $plugin, '/' ) ) : $plugin;
                self::deactivate_with_message( 'El plugin Andreani Shipping no se puede activar debido a conflicto con otro plugin de Andreani. Por favor desactive ' . $plugin_name . ' primero.' );
            }
        }
    }

    /**
     * Desactiva el plugin y muestra un mensaje de error
     *
     * @param string $message Mensaje a mostrar al desactivar el plugin
     */
    private static function deactivate_with_message( $message ) {
        deactivate_plugins( plugin_basename( ANDREANI_PLUGIN_FILE ) );
        wp_die(
            esc_html( $message ),
            'Error de activación',
            array( 'back_link' => true )
        );
    }

    /**
     * Agregar enlaces de acción al plugin
     *
     * @param array $links Enlaces del plugin
     * @return array
     */
    public function andreani_plugin_actions_links( $links ) {
        $plugin_links = array(
            '<a href="http://www.andreani.com">' . __( 'Soporte', 'andreani-shipping' ) . '</a>',
        );

        return array_merge( $plugin_links, $links );
    }

    /**
     * AJAX handler para refrescar contratos corporativos
     */
    public function ajax_refresh_contratos() {
        check_ajax_referer( 'andreani_refresh_contratos', 'nonce' );

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( array( 'message' => __( 'No tienes permisos para realizar esta acción.', 'andreani-shipping' ) ) );
        }

        $hash_andreani = Andreani_Settings_Service::get( 'hash_andreani', '' );
        $tipo_cliente  = Andreani_Settings_Service::get_client_type();

        if ( empty( $hash_andreani ) || 'corporativo' !== $tipo_cliente ) {
            wp_send_json_error( array( 'message' => __( 'Configuración no válida para refrescar contratos.', 'andreani-shipping' ) ) );
        }

        $corpo_api = Andreani_Corpo_Api::get_instance();
        $result = $corpo_api->validate_hash( $hash_andreani );

        if ( ! $result ) {
            wp_send_json_error( array( 'message' => __( 'Error al conectar con Andreani. Verifica tu credencial.', 'andreani-shipping' ) ) );
        }

        Andreani_Api_Manager::clear_settings_cache();

        wp_send_json_success( array( 'message' => __( 'Contratos actualizados correctamente.', 'andreani-shipping' ) ) );
    }

    /**
     * Enqueue scripts for admin settings page
     */
    public function admin_enqueue_scripts() {
        wp_enqueue_script( 'jquery-ui-sortable' );

        $screen = get_current_screen();
        if ( $screen && 'woocommerce_page_wc-settings' === $screen->id ) {
            wp_enqueue_script(
                'andreani-settings',
                ANDREANI_PLUGIN_URL . 'includes/assets/js/admin.js',
                array( 'jquery' ),
                ANDREANI_PLUGIN_VERSION,
                true
            );
            wp_enqueue_style(
                'andreani-settings',
                ANDREANI_PLUGIN_URL . 'includes/assets/css/admin.css',
                array(),
                ANDREANI_PLUGIN_VERSION
            );
        }
    }
}
