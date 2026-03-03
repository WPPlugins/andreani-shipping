<?php
/**
 * Checkout class for Andreani WooCommerce plugin.
 *
 * @package AndreaniPlugin
 */

defined( 'ABSPATH' ) || exit;

class Andreani_Checkout {
    private static $instance = null;

    public static function get_instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action( 'wp_enqueue_scripts', array( $this, 'add_checkout_scripts' ) );
        add_filter( 'script_loader_tag', array( $this, 'add_defer_attribute' ), 10, 2 );
        add_action('woocommerce_review_order_after_shipping', array($this, 'get_andreani_sucursales'), 10 );
        add_action('woocommerce_checkout_update_order_meta', array($this, 'update_andreani_order_meta'), 10, 1);
        add_filter('woocommerce_checkout_fields', array($this, 'update_checkout_fields'));
        add_action('woocommerce_checkout_init', array($this, 'update_cp_from_session'));
        add_action('woocommerce_after_calculate_totals', array($this, 'process_after_shipping_calculator'), 10);
        add_action('woocommerce_checkout_update_order_review', array($this, 'capture_postcode_from_checkout_update'), 5);
        add_action('wp_ajax_andreani_get_sucursales', array($this, 'ajax_get_sucursales'));
        add_action('wp_ajax_nopriv_andreani_get_sucursales', array($this, 'ajax_get_sucursales'));
        add_action('woocommerce_checkout_process', array($this, 'validate_sucursal_field'));
        add_action('woocommerce_cart_calculate_fees', array($this, 'agregar_costo_adicional'));
    }

    public function update_checkout_fields($fields) {
        $dni_field_names = array('billing_dni', 'billing_vat', 'billing_cedula', 'billing_document', 'billing_cuit');

        $billing_dni_exists = false;
        foreach ($dni_field_names as $field_name) {
            if (isset($fields['billing'][$field_name])) {
                $billing_dni_exists = true;
                $fields['billing'][$field_name]['required'] = true;
                break;
            }
        }

        if (!$billing_dni_exists) {
            $fields['billing']['billing_dni'] = array(
                'label'       => __('DNI', 'andreani-shipping'),
                'placeholder' => _x('DNI', 'placeholder', 'andreani-shipping'),
                'required'    => true,
                'class'       => array('form-row-wide'),
                'clear'       => true,
                'priority'    => 25,
            );
        }

        $shipping_dni_field_names = array('shipping_dni', 'shipping_vat', 'shipping_cedula', 'shipping_document', 'shipping_cuit');
        $shipping_dni_exists = false;
        foreach ($shipping_dni_field_names as $field_name) {
            if (isset($fields['shipping'][$field_name])) {
                $shipping_dni_exists = true;
                $fields['shipping'][$field_name]['required'] = true;
                break;
            }
        }

        if (!$shipping_dni_exists) {
            $fields['shipping']['shipping_dni'] = array(
                'label'       => __('DNI', 'andreani-shipping'),
                'placeholder' => _x('DNI', 'placeholder', 'andreani-shipping'),
                'required'    => true,
                'class'       => array('form-row-wide'),
                'clear'       => true,
                'priority'    => 25,
            );
        }

        $fields['shipping']['shipping_phone'] = array(
            'label'       => __('Teléfono', 'andreani-shipping'),
            'required'    => true,
            'class'       => array('form-row-wide'),
            'clear'       => true,
            'priority'    => 110,
            'type'        => 'tel',
        );

        if (isset($fields['billing']['billing_phone'])) {
            $fields['billing']['billing_phone']['required'] = true;
        }

        if (isset($fields['shipping']['shipping_phone'])) {
            $fields['shipping']['shipping_phone']['required'] = true;
        }

        return $fields;
    }

    public function update_cp_from_session() {
        $cp_destino = Andreani_Utils::get_session_data('cp_destino', '');
        if (!empty($cp_destino)) {
            $current_billing_postcode = WC()->customer->get_billing_postcode();
            if (empty($current_billing_postcode) || $current_billing_postcode !== $cp_destino) {
                WC()->customer->set_billing_postcode($cp_destino);
            }
            $current_shipping_postcode = WC()->customer->get_shipping_postcode();
            if (empty($current_shipping_postcode) || $current_shipping_postcode !== $cp_destino) {
                WC()->customer->set_shipping_postcode($cp_destino);
            }
            WC()->customer->save();
        }
    }

    /**
     * Verifica si el método de envío es de Andreani con sucursal
     *
     * @param string $method ID del método de envío
     * @return bool
     */
    private function is_andreani_sucursal_method( $method ) {
        $method_lower = strtolower( $method );
        return strpos( $method_lower, 'andreani' ) !== false
            && strpos( $method_lower, 'sucursal' ) !== false;
    }

    public function get_andreani_sucursales() {
        $chosen_methods = WC()->session->get('chosen_shipping_methods');
        $show_sucursales = false;

        if (!empty($chosen_methods)) {
            foreach ($chosen_methods as $method) {
                if ( $this->is_andreani_sucursal_method( $method ) ) {
                    $show_sucursales = true;
                    break;
                }
            }
        }

        if (!$show_sucursales) {
            return;
        }

        $cp_destino = $this->get_current_postcode();

        echo '<tr class="andreani-sucursales-row">';
        echo '<th>' . esc_html__( 'Sucursal', 'andreani-shipping' ) . ' <span class="required">*</span></th>';
        echo '<td>';
        echo '<select name="sucursales_andreani" id="sucursales_andreani" class="select" required>';
        if ( empty( $cp_destino ) ) {
            printf( '<option value="0">%s</option>', esc_html__( 'Ingrese un código postal para ver las sucursales disponibles', 'andreani-shipping' ) );
        } else {
            printf( '<option value="0">%s</option>', esc_html__( 'Seleccione una sucursal', 'andreani-shipping' ) );
        }
        echo '</select>';
        echo '<input type="hidden" name="sucursal_nombre" id="sucursal_nombre" value="">';
        echo '<input type="hidden" name="sucursal_direccion" id="sucursal_direccion" value="">';
        echo '<div id="andreani-sucursal-details" class="andreani-sucursal-details" style="display:none;"></div>';
        echo '</td>';
        echo '</tr>';
    }

    /**
     * Verificar si el checkbox "enviar a dirección diferente" está activo
     *
     * @return bool
     */
    private function is_ship_to_different_address() {
        if ( ! empty( $_POST ) ) {
            $nonce_field = 'security';
            $nonce_action = 'update-order-review';
            if ( ! isset( $_POST[ $nonce_field ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ $nonce_field ] ) ), $nonce_action ) ) {
                $customer = WC()->customer;
                if ($customer) {
                    $billing_postcode = $customer->get_billing_postcode();
                    $shipping_postcode = $customer->get_shipping_postcode();
                    return !empty($shipping_postcode) && $shipping_postcode !== $billing_postcode;
                }
                return false;
            }
        }

        if (isset($_POST['ship_to_different_address']) && !empty($_POST)) {
            return !empty(sanitize_text_field(wp_unslash($_POST['ship_to_different_address'])));
        }

        $customer = WC()->customer;
        if ($customer) {
            $billing_postcode = $customer->get_billing_postcode();
            $shipping_postcode = $customer->get_shipping_postcode();

            return !empty($shipping_postcode) && $shipping_postcode !== $billing_postcode;
        }

        return false;
    }

    /**
     * Obtener código postal actual desde diferentes fuentes
     *
     * @return string
     */
    private function get_current_postcode() {
        $cp_session = Andreani_Utils::get_session_data('cp_destino', '');
        if (!empty($cp_session)) {
            return $cp_session;
        }

        $is_ship_to_different = $this->is_ship_to_different_address();

        if ($is_ship_to_different) {
            $shipping_postcode = WC()->customer->get_shipping_postcode();
            if (!empty($shipping_postcode)) {
                return $shipping_postcode;
            }

            if ( ! empty( $_POST ) ) {
                $nonce_field = 'security';
                $nonce_action = 'update-order-review';
                if ( isset( $_POST[ $nonce_field ] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ $nonce_field ] ) ), $nonce_action ) ) {
                    if (isset($_POST['shipping_postcode']) && !empty($_POST['shipping_postcode'])) {
                        return sanitize_text_field(wp_unslash($_POST['shipping_postcode']));
                    }
                }
            }
        } else {
            $billing_postcode = WC()->customer->get_billing_postcode();
            if (!empty($billing_postcode)) {
                return $billing_postcode;
            }

            if ( ! empty( $_POST ) ) {
                $nonce_field = 'security';
                $nonce_action = 'update-order-review';
                if ( isset( $_POST[ $nonce_field ] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ $nonce_field ] ) ), $nonce_action ) ) {
                    if (isset($_POST['billing_postcode']) && !empty($_POST['billing_postcode'])) {
                        return sanitize_text_field(wp_unslash($_POST['billing_postcode']));
                    }
                }
            }
        }

        return '';
    }

    /**
     * Capturar código postal durante actualizaciones del checkout
     *
     * @param string $post_data Datos del formulario
     */
    public function capture_postcode_from_checkout_update($post_data) {
        parse_str($post_data, $form_data);

        $current_cp = Andreani_Utils::get_session_data('cp_destino', '');
        $new_cp = '';

        $is_ship_to_different = !empty($form_data['ship_to_different_address']);

        if ($is_ship_to_different) {
            if (!empty($form_data['shipping_postcode'])) {
                $new_cp = sanitize_text_field($form_data['shipping_postcode']);
            }
        } else {
            if (!empty($form_data['billing_postcode'])) {
                $new_cp = sanitize_text_field($form_data['billing_postcode']);
            }
        }

        if (!empty($new_cp) && strlen($new_cp) >= 4 && $new_cp !== $current_cp) {
            Andreani_Utils::set_session_data('cp_destino', $new_cp);
        }
    }

    public function add_checkout_scripts() {
        if (is_checkout()) {
            wp_enqueue_style('andreani-checkout', ANDREANI_PLUGIN_URL . '/includes/assets/css/checkout.css', array(), ANDREANI_PLUGIN_VERSION);

            wp_enqueue_script('andreani-checkout-js', ANDREANI_PLUGIN_URL . '/includes/assets/js/checkout.js', array('jquery'), ANDREANI_PLUGIN_VERSION, true);
        }
    }

    /**
     * Agregar atributo defer a nuestro script para carga no bloqueante
     *
     * @param string $tag Tag HTML del script
     * @param string $handle Handle del script
     * @return string Tag modificado
     */
    public function add_defer_attribute( $tag, $handle ) {
        if ( 'andreani-checkout-js' === $handle ) {
            return str_replace( ' src', ' defer src', $tag );
        }
        return $tag;
    }

    public function process_after_shipping_calculator() {
        if ( empty( $_POST ) || ( ! is_cart() && ! is_checkout() ) ) {
            return;
        }

        $nonce_action = is_checkout() ? 'update-order-review' : 'woocommerce-cart';
        $nonce_field = is_checkout() ? 'security' : 'woocommerce-cart-nonce';
        
        if ( ! isset( $_POST[ $nonce_field ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ $nonce_field ] ) ), $nonce_action ) ) {
            return;
        }

        $current_cp = Andreani_Utils::get_session_data('cp_destino', '');

        $new_cp = '';
        if ( isset( $_POST['calc_shipping_postcode'] ) && ! empty( $_POST['calc_shipping_postcode'] ) ) {
            $new_cp = sanitize_text_field( wp_unslash( $_POST['calc_shipping_postcode'] ) );
        } elseif ( isset( $_POST['shipping_postcode'] ) && ! empty( $_POST['shipping_postcode'] ) && $this->is_ship_to_different_address() ) {
            $new_cp = sanitize_text_field( wp_unslash( $_POST['shipping_postcode'] ) );
        } elseif ( isset( $_POST['billing_postcode'] ) && ! empty( $_POST['billing_postcode'] ) ) {
            $new_cp = sanitize_text_field( wp_unslash( $_POST['billing_postcode'] ) );
        }

        if (!empty($new_cp) && strlen($new_cp) >= 4 && $new_cp !== $current_cp) {
            Andreani_Utils::set_session_data('cp_destino', $new_cp);
        }

        if ( is_cart() && isset( $_POST['calc_shipping_postcode'] ) ) {
            Andreani_Utils::set_session_data('cp_destino', sanitize_text_field( wp_unslash( $_POST['calc_shipping_postcode'] ) ) );
        }

        if ( is_checkout() ) {
            $sucursal_code = $this->get_selected_sucursal_from_post();
            if ( ! empty( $sucursal_code ) ) {
                Andreani_Utils::set_session_data( 'codigo_sucursal', $sucursal_code );
            }
        }
    }

    /**
     * Actualizar meta de orden con datos de Andreani
     *
     * @param int $order_id ID del pedido
     */
    public function update_andreani_order_meta( $order_id ) {
        if ( ! $order_id ) {
            return;
        }

        if ( ! empty( $_POST ) ) {
            if ( ! isset( $_POST['woocommerce-process-checkout-nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['woocommerce-process-checkout-nonce'] ) ), 'woocommerce-process_checkout' ) ) {
                return;
            }
        }

        $order = wc_get_order( $order_id );
        if ( ! $order ) {
            return;
        }

        $meta_updated = false;

        $chosen_shipping = WC()->session->get( 'chosen_shipping_methods' );
        if ( ! empty( $chosen_shipping ) && is_array( $chosen_shipping ) ) {
            $shipping_method = sanitize_text_field( $chosen_shipping[0] );
            $order->update_meta_data( '_chosen_shipping', $shipping_method );
            $meta_updated = true;

            if ( strpos( $shipping_method, 'andreani' ) !== false ) {
                Andreani_Utils::andreani_log( "[ORDEN #{$order_id}] Checkout completado - Método de envío: {$shipping_method}", 'info' );
            }
        }

        $billing_dni_fields = array('billing_dni', 'billing_vat', 'billing_cedula', 'billing_document', 'billing_cuit');
        $billing_dni = '';
        foreach ($billing_dni_fields as $field_name) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing
            if ( ! empty( $_POST[$field_name] ) ) {
                $billing_dni = sanitize_text_field( wp_unslash( $_POST[$field_name] ) );
                break;
            }
        }
        if ( ! empty( $billing_dni ) && $this->validate_dni( $billing_dni ) ) {
            $order->update_meta_data( '_billing_dni', $billing_dni );
            $meta_updated = true;
        }

        $shipping_dni_fields = array('shipping_dni', 'shipping_vat', 'shipping_cedula', 'shipping_document', 'shipping_cuit');
        $shipping_dni = '';
        foreach ($shipping_dni_fields as $field_name) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing
            if ( ! empty( $_POST[$field_name] ) ) {
                $shipping_dni = sanitize_text_field( wp_unslash( $_POST[$field_name] ) );
                break;
            }
        }
        if ( ! empty( $shipping_dni ) && $this->validate_dni( $shipping_dni ) ) {
            $order->update_meta_data( '_shipping_dni', $shipping_dni );
            $meta_updated = true;
        }

        $sucursal = $this->get_selected_sucursal_from_post();

        if ( ! empty( $sucursal ) ) {
            $order->update_meta_data( 'sucursal_andreani', $sucursal );
            $order->update_meta_data( '_shipping_branch_code', $sucursal );
            $meta_updated = true;

            // phpcs:ignore WordPress.Security.NonceVerification.Missing
            $nombre = ! empty( $_POST['sucursal_nombre'] ) ? sanitize_text_field( wp_unslash( $_POST['sucursal_nombre'] ) ) : '';
            // phpcs:ignore WordPress.Security.NonceVerification.Missing
            if ( empty( $nombre ) && ! empty( $_POST['sucursal_nombre_sync'] ) ) {
                $nombre = sanitize_text_field( wp_unslash( $_POST['sucursal_nombre_sync'] ) );
            }
            if ( ! empty( $nombre ) ) {
                $order->update_meta_data( '_andreani_sucursal_nombre', $nombre );
            }

            // phpcs:ignore WordPress.Security.NonceVerification.Missing
            $direccion = ! empty( $_POST['sucursal_direccion'] ) ? sanitize_text_field( wp_unslash( $_POST['sucursal_direccion'] ) ) : '';
            // phpcs:ignore WordPress.Security.NonceVerification.Missing
            if ( empty( $direccion ) && ! empty( $_POST['sucursal_direccion_sync'] ) ) {
                $direccion = sanitize_text_field( wp_unslash( $_POST['sucursal_direccion_sync'] ) );
            }
            if ( ! empty( $direccion ) ) {
                $order->update_meta_data( '_andreani_sucursal_direccion', $direccion );
            }

            Andreani_Utils::andreani_log( "[ORDEN #{$order_id}] Sucursal seleccionada: {$sucursal}", 'info' );
        }

        if ( $meta_updated ) {
            $order->save();
        }
    }

    public function ajax_get_sucursales() {
        if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'update-order-review' ) ) {
            wp_send_json_error(array('message' => 'Nonce inválido'));
            return;
        }

        if ( ! isset( $_POST['postcode'] ) ) {
            wp_send_json_error(array('message' => 'Código postal requerido'));
            return;
        }

        $postcode = sanitize_text_field( wp_unslash( $_POST['postcode'] ) );
        
        if ( ! Andreani_Api_Utils::validate_postcode( $postcode ) ) {
            wp_send_json_error( array( 
                'message' => __( 'Formato de código postal inválido. Debe ser de 4 dígitos o formato CPA (ej: C1425ABC).', 'andreani-shipping' )
            ) );
            return;
        }
        
        if ( empty( $postcode ) || strlen( $postcode ) < 4 ) {
            wp_send_json_error(array('message' => 'Código postal inválido'));
            return;
        }

        Andreani_Utils::set_session_data('cp_destino', $postcode);
        Andreani_Utils::andreani_log("[CHECKOUT] Solicitando sucursales para CP: {$postcode}", 'debug');

        $result = Andreani_Api_Manager::get_sucursales($postcode);

        if (is_wp_error($result)) {
            Andreani_Utils::andreani_log("[CHECKOUT] Error al obtener sucursales para CP {$postcode}: " . $result->get_error_message(), 'error');
            wp_send_json_error(array('message' => $result->get_error_message()));
            return;
        }

        if (empty($result)) {
            Andreani_Utils::andreani_log("[CHECKOUT] No se encontraron sucursales para CP {$postcode}", 'warning');
            wp_send_json_success(array(
                'options' => array("0" => "No se encontraron sucursales para el código postal " . $postcode),
                'details' => array(),
                'postcode' => $postcode
            ));
            return;
        }

        if (isset($result['options'])) {
            $options = $result['options'];
            $details = isset($result['details']) ? $result['details'] : array();
        } else {
            $options = $result;
            $details = array();
        }

        $count = is_array($options) ? count($options) : 0;
        Andreani_Utils::andreani_log("[CHECKOUT] Enviando {$count} sucursales al frontend para CP {$postcode}", 'debug');

        wp_send_json_success(array(
            'options' => $options,
            'details' => $details,
            'postcode' => $postcode
        ));
    }

    /**
     * Extraer código de sucursal seleccionada desde POST
     *
     * @return string Código de sucursal o vacío
     */
    private function get_selected_sucursal_from_post() {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $sucursal_code = isset( $_POST['sucursales_andreani'] ) && $_POST['sucursales_andreani'] !== '0'
            ? sanitize_text_field( wp_unslash( $_POST['sucursales_andreani'] ) )
            : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        if ( empty( $sucursal_code ) && ! empty( $_POST['sucursales_andreani_sync'] ) && $_POST['sucursales_andreani_sync'] !== '0' ) {
            $sucursal_code = sanitize_text_field( wp_unslash( $_POST['sucursales_andreani_sync'] ) );
        }
        return $sucursal_code;
    }

    /**
     * Validar formato de DNI argentino
     *
     * @param string $dni DNI a validar
     * @return bool True si es válido
     */
    private function validate_dni( $dni ) {
        $dni = preg_replace( '/[.\s]/', '', $dni );
        
        return preg_match( '/^\d{7,8}$/', $dni );
    }

    public function validate_sucursal_field() {
        $chosen_methods = WC()->session->get('chosen_shipping_methods');
        $needs_sucursal = false;

        if (!empty($chosen_methods)) {
            foreach ($chosen_methods as $method) {
                if ( $this->is_andreani_sucursal_method( $method ) ) {
                    $needs_sucursal = true;
                    break;
                }
            }
        }

        if ($needs_sucursal) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce maneja la verificación del nonce
            $sucursal_id = isset($_POST['sucursales_andreani']) ? sanitize_text_field(wp_unslash($_POST['sucursales_andreani'])) : '';

            // Fallback: si WooCommerce reemplazó el order review via AJAX y se perdió el valor
            // del select, usar el campo sync que persiste fuera del order review
            // phpcs:ignore WordPress.Security.NonceVerification.Missing
            if (empty($sucursal_id) || $sucursal_id === '0') {
                $sucursal_id = isset($_POST['sucursales_andreani_sync']) ? sanitize_text_field(wp_unslash($_POST['sucursales_andreani_sync'])) : '';
            }

            if (empty($sucursal_id) || $sucursal_id === '0') {
                wc_add_notice(__('Por favor seleccione una sucursal de Andreani para continuar con su pedido.', 'andreani-shipping'), 'error');
            }
        }
    }

    public function agregar_costo_adicional() {
        if ( is_admin() && ! defined( 'DOING_AJAX' ) ) {
            return;
        }

        $chosen_methods = WC()->session->get( 'chosen_shipping_methods' );
        if ( empty( $chosen_methods ) ) {
            return;
        }

        $method = $chosen_methods[0];
        if ( strpos( $method, 'andreani' ) === false ) {
            return;
        }

        $modo = $this->extraer_modo_de_metodo( $method );
        if ( ! $modo ) {
            return;
        }

        $config_json = Andreani_Settings_Service::get( 'config_por_modo', '{}' );
        $config_por_modo = json_decode( $config_json, true );
        if ( ! is_array( $config_por_modo ) ) {
            $config_por_modo = array();
        }

        $modo_config = isset( $config_por_modo[ $modo ] ) ? $config_por_modo[ $modo ] : array();
        $costo_adicional_enabled = isset( $modo_config['costo_adicional_enabled'] ) ? $modo_config['costo_adicional_enabled'] : false;

        if ( ! $costo_adicional_enabled ) {
            return;
        }

        $costo = isset( $modo_config['costo_adicional'] ) ? floatval( $modo_config['costo_adicional'] ) : 0;

        if ( $costo <= 0 ) {
            return;
        }

        $motivo = isset( $modo_config['motivo'] ) && ! empty( $modo_config['motivo'] )
            ? sanitize_text_field( $modo_config['motivo'] )
            : '';

        $fee_label = __( 'Costos adicionales', 'andreani-shipping' );
        if ( ! empty( $motivo ) ) {
            $fee_label .= ' (' . $motivo . ')';
        }

        WC()->cart->add_fee( $fee_label, $costo );
    }

    /**
     * Extraer el modo de entrega del ID del método de envío
     *
     * @param string $method ID del método (ej: andreani_pyme_estándar)
     * @return string|null Modo de entrega o null
     */
    private function extraer_modo_de_metodo( $method ) {
        $prefixes = array( 'andreani_pyme_', 'andreani_corporativo_' );
        foreach ( $prefixes as $prefix ) {
            if ( strpos( $method, $prefix ) === 0 ) {
                return str_replace( $prefix, '', $method );
            }
        }
        Andreani_Utils::andreani_log( "[CHECKOUT] No se pudo extraer modo de entrega del método: {$method}", 'warning' );
        return null;
    }
}