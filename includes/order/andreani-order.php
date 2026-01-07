<?php

/**
 * Clase para manejar órdenes con envío Andreani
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
        add_action( 'woocommerce_admin_order_data_after_order_details', array( $this, 'display_andreani_shipping_info_admin' ) );
        add_action( 'woocommerce_thankyou', array( $this, 'send_order_to_andreani' ) );
        add_action( 'woocommerce_order_details_after_customer_details', array( $this, 'display_tracking_info_order_view' ) );

        add_filter( 'manage_shop_order_posts_columns', array( $this, 'add_shipping_column' ), 20 );
        add_action( 'manage_shop_order_posts_custom_column', array( $this, 'show_shipping_column' ), 20, 2 );
        add_filter( 'manage_woocommerce_page_wc-orders_columns', array( $this, 'add_shipping_column' ), 20 );
        add_action( 'manage_woocommerce_page_wc-orders_custom_column', array( $this, 'show_shipping_column' ), 20, 2 );

        add_action( 'wp_ajax_andreani_retry_order', array( $this, 'ajax_retry_order' ) );
        add_action( 'wp_ajax_andreani_get_etiqueta', array( $this, 'ajax_get_etiqueta' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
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
        $saved_client_type = get_post_meta( $order_id, '_order_andreani_client_type', true );
        if ( empty( $saved_client_type ) ) {
            $saved_client_type = Andreani_Api_Manager::get_client_type();
        }

        if ( 'corporativo' === $saved_client_type ) {
            $tracking_number = get_post_meta( $order_id, '_order_andreani_tracking_number', true );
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
        $dni = get_post_meta( $order->get_id(), '_billing_dni', true );
        if ( $dni ) {
            echo '<p><strong>' . esc_html__( 'DNI', 'andreani-shipping' ) . ':</strong> ' . esc_html( $dni ) . '</p>';
        }
    }

    /**
     * Mostrar información de envío Andreani en admin de orden
     *
     * @param WC_Order $order Objeto de la orden
     */
    public function display_andreani_shipping_info_admin( $order ) {
        $order_id = $order->get_id();

        echo wp_kses_post( Andreani_Tracking_Display::render_display( $order_id ) );
    }

    /**
     * AJAX handler: reintentar alta de envío (PyME/Corpo)
     */
    public function ajax_retry_order() {
        check_ajax_referer( 'andreani_retry_order', 'nonce' );

        if ( ! current_user_can( 'edit_shop_orders' ) && ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( array( 'message' => __( 'No tenés permisos para reintentar el envío.', 'andreani-shipping' ) ), 403 );
        }

        $order_id = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
        if ( ! $order_id ) {
            wp_send_json_error( array( 'message' => __( 'ID de orden inválido.', 'andreani-shipping' ) ), 400 );
        }

        $order = wc_get_order( $order_id );
        if ( ! $order ) {
            wp_send_json_error( array( 'message' => __( 'Orden no encontrada.', 'andreani-shipping' ) ), 404 );
        }

        $already_retried = get_post_meta( $order_id, '_andreani_retry', true );
        if ( $already_retried ) {
            Andreani_Utils::andreani_log( "[ORDEN #{$order_id}] Reintento bloqueado - ya se reintentó previamente", 'warning' );
            wp_send_json_error( array( 'message' => __( 'Ya se ha reintentado el alta de envío para esta orden.', 'andreani-shipping' ), 'type' => 'warning' ), 403 );
        }

        Andreani_Utils::andreani_log( "[ORDEN #{$order_id}] Reintentando alta de envío desde admin", 'info' );
        $response = Andreani_Api_Manager::create_orden( $order_id );

        update_post_meta( $order_id, '_andreani_retry', true );

        if ( is_wp_error( $response ) ) {
            Andreani_Utils::andreani_log( "[ORDEN #{$order_id}] Reintento fallido: " . $response->get_error_message(), 'error' );
            wp_send_json_error( array( 'message' => __( 'Hubo un error al reintentar el alta de envío.', 'andreani-shipping' ), 'type' => 'error' ) );
        }

        Andreani_Utils::andreani_log( "[ORDEN #{$order_id}] Reintento exitoso", 'info' );
        wp_send_json_success( array( 'message' => __( 'Alta de envío reintentada correctamente.', 'andreani-shipping' ), 'type' => 'success' ) );
    }

    /**
     * AJAX: Obtener etiqueta (PDF) para orden corporativo
     */
    public function ajax_get_etiqueta() {
        check_ajax_referer( 'andreani_get_etiqueta', 'nonce' );

        if ( ! current_user_can( 'edit_shop_orders' ) && ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( array( 'message' => __( 'No tenés permisos para descargar la etiqueta.', 'andreani-shipping' ) ), 403 );
        }

        $order_id = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
        if ( ! $order_id ) {
            wp_send_json_error( array( 'message' => __( 'ID de orden inválido.', 'andreani-shipping' ) ), 400 );
        }

        Andreani_Utils::andreani_log( "[ORDEN #{$order_id}] Solicitando etiqueta de envío", 'debug' );
        $response = Andreani_Api_Manager::get_etiqueta( $order_id );

        if ( is_wp_error( $response ) ) {
            Andreani_Utils::andreani_log( "[ORDEN #{$order_id}] Error al obtener etiqueta: " . $response->get_error_message(), 'error' );
            /* translators: %1$d: order ID, %2$s: error message */
            wp_send_json_error( array( 'message' => sprintf( __( 'Error al obtener etiqueta para orden %1$d: %2$s', 'andreani-shipping' ), $order_id, $response->get_error_message() ) ), 500 );
        }

        if ( ! isset( $response['response']['pdf'] ) ) {
            Andreani_Utils::andreani_log( "[ORDEN #{$order_id}] Respuesta de etiqueta sin PDF", 'error' );
            wp_send_json_error( array( 'message' => __( 'No se pudo obtener el PDF de la etiqueta.', 'andreani-shipping' ) ), 500 );
        }

        $pdf_base64 = $response['response']['pdf'];
        $tracking_number = get_post_meta( $order_id, '_order_andreani_tracking_number', true );

        $tracking_sanitized = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $tracking_number );
        if ( empty( $tracking_sanitized ) ) {
            $tracking_sanitized = 'sin-tracking';
        }
        $filename = sprintf( 'etiqueta-%d-%s.pdf', $order_id, $tracking_sanitized );

        Andreani_Utils::andreani_log( "[ORDEN #{$order_id}] Etiqueta generada - Tracking: {$tracking_number}", 'info' );
        wp_send_json_success( array( 'pdf' => $pdf_base64, 'filename' => $filename ) );
    }

    /**
     * Enqueue JS en admin (pantalla de pedido)
     */
    public function enqueue_admin_assets( $hook ) {
        if ( ! current_user_can( 'edit_shop_orders' ) && ! current_user_can( 'manage_woocommerce' ) ) {
            return;
        }

        $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

        $is_order_page = false;

        if ( 'post.php' === $hook || 'post-new.php' === $hook ) {
            if ( $screen && isset( $screen->post_type ) && 'shop_order' === $screen->post_type ) {
                $is_order_page = true;
            }
        }

        if ( 'edit.php' === $hook ) {
            if ( $screen && isset( $screen->post_type ) && 'shop_order' === $screen->post_type ) {
                $is_order_page = true;
            }
        }

        if ( $screen && (
            strpos( $screen->id, 'woocommerce_page_wc-orders' ) !== false ||
            strpos( $screen->base, 'woocommerce_page_wc-orders' ) !== false
        ) ) {
            $is_order_page = true;
        }

        if ( ! $is_order_page && is_admin() ) {
            if ( $screen && (
                strpos( $screen->id, 'shop_order' ) !== false ||
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                ( ! empty( $_GET['post_type'] ) && 'shop_order' === sanitize_text_field( wp_unslash( $_GET['post_type'] ) ) ) ||
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                ( ! empty( $_GET['post'] ) && 'shop_order' === get_post_type( absint( $_GET['post'] ) ) )
            ) ) {
                $is_order_page = true;
            }
        }

        if ( $is_order_page ) {
            $this->enqueue_assets( true );
        }
    }

    /**
     * Enqueue assets
     */
    private function enqueue_assets( $enqueue_js = false ) {
        $handle = 'andreani-order';
        $css = ANDREANI_PLUGIN_URL . 'includes/assets/css/order.css';

        if ( ! wp_style_is( $handle, 'enqueued' ) ) {
            wp_enqueue_style( $handle, $css, array(), '1.0.0' );
        }

        if ( $enqueue_js ) {
            $src = ANDREANI_PLUGIN_URL . 'includes/assets/js/order.js';
            if ( ! wp_script_is( $handle, 'enqueued' ) ) {
                wp_enqueue_script( $handle, $src, array( 'jquery' ), '1.0.0', true );
                wp_localize_script( $handle, 'andreani_ajax', array(
                    'url' => admin_url( 'admin-ajax.php' ),
                    'nonce' => wp_create_nonce( 'andreani_retry_order' ),
                    'nonce_etiqueta' => wp_create_nonce( 'andreani_get_etiqueta' )
                ) );
            }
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
            $this->enqueue_assets( true );
        }
    }
}
