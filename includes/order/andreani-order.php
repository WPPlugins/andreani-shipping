<?php

/**
 * Clase para manejar ordenes con envio Andreani
 *
 * Esta clase mantiene la logica de negocio de ordenes.
 * El display y AJAX se delegan a las clases en includes/admin/
 *
 * @package AndreaniPlugin
 */

defined( 'ABSPATH' ) || exit;

require_once ANDREANI_PLUGIN_DIR . 'includes/order/andreani-tracking-display.php';

class Andreani_Order {

    private static $instance = null;

    private function __construct() {
        $this->init_hooks();
    }

    public static function get_instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function init_hooks() {
        add_action( 'woocommerce_admin_order_data_after_billing_address', array( $this, 'display_dni_in_admin' ), 10, 1 );

        add_action( 'woocommerce_thankyou', array( $this, 'send_order_to_andreani' ) );

        add_action( 'woocommerce_order_details_after_customer_details', array( $this, 'display_tracking_info_order_view' ) );

        add_filter( 'manage_shop_order_posts_columns', array( $this, 'add_shipping_column' ), 20 );
        add_action( 'manage_shop_order_posts_custom_column', array( $this, 'show_shipping_column' ), 20, 2 );
        add_filter( 'manage_woocommerce_page_wc-orders_columns', array( $this, 'add_shipping_column' ), 20 );
        add_action( 'manage_woocommerce_page_wc-orders_custom_column', array( $this, 'show_shipping_column' ), 20, 2 );

        add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_front_assets' ) );
    }

    /**
     * Agregar columna de envío
     */
    public function add_shipping_column( $columns ) {
        $columns['andreani_envio'] = '';
        return $columns;
    }

    /**
     * Mostrar contenido de la columna de envío
     */
    public function show_shipping_column( $column, $order_id ) {
        if ( 'andreani_envio' !== $column ) return;

        $order = wc_get_order( $order_id );
        if ( ! $order ) return;

        foreach ( $order->get_shipping_methods() as $method ) {
            if ( $method->get_method_id() === ANDREANI_SHIPPING_METHOD_ID ) {
                $logo_url = ANDREANI_PLUGIN_URL . 'includes/assets/img/andreani.png';
                echo '<img src="' . esc_url( $logo_url ) . '" alt="Andreani" style="width: 60px; height: auto;" />';
                return;
            }
        }

        echo '';
    }

    /**
     * Enviar orden a Andreani
     *
     * @param int $order_id ID de la orden
     */
    public function send_order_to_andreani( $order_id ) {
        $response = Andreani_Api_Manager::create_orden( $order_id );
        if ( is_wp_error( $response ) ) {
            return;
        }
    }

    /**
     * Mostrar información de tracking en la vista de la orden (customer)
     *
     * @param WC_Order $order Objeto de la orden
     */
    public function display_tracking_info_order_view( $order ) {
        if ( ! $order ) {
            return;
        }

        $order_id = $order->get_id();
        $saved_client_type = $order->get_meta( '_order_andreani_client_type', true );
        if ( empty( $saved_client_type ) ) {
            $saved_client_type = Andreani_Api_Manager::get_client_type();
        }

        if ( 'corporativo' === $saved_client_type ) {
            $tracking_number = $order->get_meta( '_order_andreani_tracking_number', true );
            if ( ! empty( $tracking_number ) ) {
                echo wp_kses_post( Andreani_Tracking_Display::render_display( $order_id, null, 'order_view' ) );
            }
        }
    }

    /**
     * Mostrar DNI en admin de orden
     *
     * @param WC_Order $order Objeto de la orden
     */
    public function display_dni_in_admin( $order ) {
        $dni = $order->get_meta( '_billing_dni', true );
        if ( $dni ) {
            echo '<p><strong>' . esc_html__( 'DNI', 'andreani-shipping' ) . ':</strong> ' . esc_html( $dni ) . '</p>';
        }
    }

    /**
     * Enqueue CSS y JS en frontend
     */
    public function enqueue_front_assets() {
        $should_enqueue = false;
        
        if ( function_exists( 'is_order_received_page' ) && is_order_received_page() ) {
            $should_enqueue = true;
        }

        if ( function_exists( 'is_wc_endpoint_url' ) && is_account_page() && is_wc_endpoint_url( 'view-order' ) ) {
            $should_enqueue = true;
        }

        if ( function_exists( 'is_woocommerce' ) && is_woocommerce() ) {
            global $post;
            if ( $post && get_post_type( $post->ID ) === 'shop_order' ) {
                $should_enqueue = true;
            }
        }

        if ( ! $should_enqueue ) {
            $current_url = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
            if ( strpos( $current_url, 'view-order' ) !== false ||
                strpos( $current_url, 'order-received' ) !== false ||
                strpos( $current_url, 'checkout/order-received' ) !== false ) {
                $should_enqueue = true;
            }
        }

        if ( $should_enqueue ) {
            $this->enqueue_front_styles();
        }
    }

    /**
     * Encolar estilos de frontend para tracking
     */
    private function enqueue_front_styles() {
        $handle = 'andreani-order';

        if ( ! wp_style_is( $handle, 'enqueued' ) ) {
            wp_enqueue_style(
                $handle,
                ANDREANI_PLUGIN_URL . 'includes/assets/css/order.css',
                array(),
                ANDREANI_PLUGIN_VERSION
            );
        }

        if ( ! wp_script_is( $handle, 'enqueued' ) ) {
            wp_enqueue_script(
                $handle,
                ANDREANI_PLUGIN_URL . 'includes/assets/js/order.js',
                array( 'jquery' ),
                ANDREANI_PLUGIN_VERSION,
                true
            );
        }
    }
}
