<?php
/**
 * Andreani_Pyme_Api
 *
 * @package Andreani_Shipping
 */

defined( 'ABSPATH' ) || exit;

require_once ANDREANI_PLUGIN_DIR . 'includes/api/common/andreani-api-config.php';

class Andreani_Pyme_Api implements Andreani_API_Interface {
    const SHIPPING_METHOD_PREFIX = 'andreani_pyme_';
    const CLIENT_INFO_OPTION = 'andreani_pyme_info';
    private static $instance = null;
    private $api_endpoints = array();
    private $cp_origen;
    private $mostrar_sin_decimales;
    private $envio_gratis;
    private $envio_gratis_monto_minimo;
    private $hash_andreani;
    private $info_cliente;
    private static $client_type = 'pyme';

    public static function get_instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function __construct() {
        $this->api_endpoints = Andreani_Api_Config::get_endpoints( self::$client_type );
    }

    public function init_with_credentials($settings = array()) {
        $this->cp_origen = $settings['cp_origen'];
        $this->hash_andreani = $settings['hash_andreani'];
        $this->mostrar_sin_decimales = isset($settings['mostrar_sin_decimales']) ? $settings['mostrar_sin_decimales'] === 'yes' : false;
        $this->envio_gratis = isset($settings['envio_gratis']) ? $settings['envio_gratis'] : false;
        $this->envio_gratis_monto_minimo = isset($settings['envio_gratis_monto_minimo']) ? floatval($settings['envio_gratis_monto_minimo']) : 0;
        $this->info_cliente = $this->get_client_info();

        if (empty($this->info_cliente) ) {
            if ( !$this->validate_hash($this->hash_andreani) ) {
                throw new Exception('Error al validar el hash de cliente Pyme');
            }
        }
    }

    public static function get_client_type() {
        return self::$client_type;
    }

    public function validate_hash($hash) {
        $headers = array(
            'Authorization' => $hash,
            'Content-Type' => 'application/json'
        );
        $response = Andreani_Utils::make_request('POST', $this->api_endpoints['login'], null, $headers);
        $response = Andreani_Api_Utils::decode_api_response($response);

        if (is_wp_error($response) || !isset($response['response'])) {
            Andreani_Utils::andreani_log('[AUTH] Credencial ID Pyme inválida o error de conexión', 'error');
            return false;
        }

        $this->save_client_info($response['response']);

        return true;
    }

    public function create_orden($order_id) {
        if ( ! $this->validate_order( $order_id ) ) {
            return new WP_Error( 'andreani_order_validation_error', sprintf( 'Orden %d no es válida para envío Andreani', $order_id ) );
        }

        $order = wc_get_order( $order_id );
        $has_pyme_created = get_post_meta( $order_id, 'pyme_created', true );
        if ( ! empty( $has_pyme_created ) ) {
            return new WP_Error( 'andreani_order_exists', sprintf( 'La orden %d ya fue creada en Andreani Pyme', $order_id ) );
        }

        $shipping_method = get_post_meta( $order_id, "_chosen_shipping", true );
        if ( strpos( $shipping_method, self::SHIPPING_METHOD_PREFIX ) === false ) {
            return new WP_Error( 'andreani_order_invalid_shipping', sprintf( 'La orden %d no tiene un método de envío Andreani Pyme', $order_id ) );
        }

        $delivery_mode = Andreani_Api_Utils::get_delivery_mode_from_shipping_method($shipping_method, self::SHIPPING_METHOD_PREFIX);

        if ( empty($delivery_mode) ) {
            return new WP_Error( 'andreani_order_invalid_delivery_mode', sprintf( 'La orden %d no tiene un modo de entrega válido', $order_id ) );
        }

        $contract_id = null;
        foreach ( $this->info_cliente['contratos'] as $contrato ) {
            if ( $contrato['modoDeEntregaNombre'] === $delivery_mode ) {
                $contract_id = $contrato['id'];
                break;
            }
        }

        if ( is_null( $contract_id ) ) {
            return new WP_Error( 'andreani_order_invalid_delivery_mode', sprintf( 'La orden %d tiene un modo de entrega que no esta configurado en los contratos de Andreani Pyme', $order_id ) );
        }

        $andreani_data = $this->map_order_data( $order, $contract_id, $delivery_mode === 'sucursal' );

        if ( ! $andreani_data ) {
            return new WP_Error( 'andreani_data_mapping_error', sprintf( 'Error al mapear datos de orden %d para Andreani Pyme', $order_id ) );
        }

        $cp_destino = isset($andreani_data['destination']['postal_code']) ? $andreani_data['destination']['postal_code'] : 'N/A';
        Andreani_Utils::andreani_log( "[ORDEN #{$order_id}] Enviando a Andreani Pyme - CP destino: {$cp_destino}, Método: {$delivery_mode}", 'info' );

        $headers = array(
            'Content-Type' => 'application/json',
            'X-Auth-Token' => $this->info_cliente['accessToken'],
        );

        $response = Andreani_Utils::make_request( 'POST', $this->api_endpoints['orden'], $andreani_data, $headers, 3 );
        if ( is_wp_error( $response ) ) {
            Andreani_Utils::andreani_log( "[ORDEN #{$order_id}] Error al crear en Andreani Pyme: " . $response->get_error_message(), 'error' );
            return new WP_Error( 'andreani_order_creation_error', sprintf( 'Error al crear orden %d en Andreani Pyme: %s', $order_id, $response->get_error_message() ) );
        }

        $decoded_response = Andreani_Api_Utils::decode_api_response($response);
        if ( is_wp_error( $decoded_response ) ) {
            Andreani_Utils::andreani_log( "[ORDEN #{$order_id}] Respuesta inválida de Andreani: " . $decoded_response->get_error_message(), 'error' );
            return $decoded_response;
        }

        if ( isset( $decoded_response['response']['pedidoId'] ) ) {
            $pedido_id = $decoded_response['response']['pedidoId'];
            update_post_meta( $order_id, '_order_andreani_pedido_id', sanitize_text_field( $pedido_id ) );
            update_post_meta( $order_id, '_order_andreani_created', true );
            update_post_meta( $order_id, '_order_andreani_client_type', self::$client_type );
            Andreani_Utils::andreani_log( "[ORDEN #{$order_id}] Creada exitosamente en Andreani Pyme - Pedido ID: {$pedido_id}", 'info' );
        } else {
            Andreani_Utils::andreani_log( "[ORDEN #{$order_id}] Respuesta sin pedidoId - Revisar respuesta de API", 'error' );
        }

        return $decoded_response;
    }

    /**
     * Validar orden
     *
     * @param int $order_id ID de la orden
     * @return bool True si es válida
     */
    private function validate_order( $order_id ) {
        return Andreani_Api_Utils::validate_order_for_shipping($order_id, self::SHIPPING_METHOD_PREFIX, 'Pyme');
    }

    private function map_order_data( $order, $id_contrato, $to_sucursal = false ) {
        $order_id = $order->get_id();
        $store_email = get_option( 'woocommerce_email_from_address', '' );

        $destination_data = Andreani_Api_Utils::get_order_destination_data($order);
        if (!$destination_data) {
            return null;
        }

        $recipient_data = Andreani_Api_Utils::get_order_recipient_data($order, $destination_data['use_shipping']);

        $products = Andreani_Api_Utils::prepare_products_for_orden($order, $this->mostrar_sin_decimales);
        if (empty($products)) {
            Andreani_Utils::andreani_log("[ORDEN #{$order_id}] Sin productos válidos para envío - verifique que los productos tengan peso y dimensiones", 'error');
            return null;
        }

        $code_branch = '';
        if ($to_sucursal) {
            $code_branch = Andreani_Api_Utils::get_branch_code_for_order($order_id);
            if (empty($code_branch)) {
                Andreani_Utils::andreani_log("[ORDEN #{$order_id}] Código de sucursal no encontrado - el cliente debe seleccionar una sucursal en el checkout", 'error');
                return null;
            }
        }

        return array(
            'contract' => array(
                'id_contract' => $id_contrato
            ),
            'price_shipment' => floatval($order->get_shipping_total()),
            'origin' => array(
                'postal_code' => $this->cp_origen
            ),
            'destination' => array(
                'street' => $destination_data['address'],
                'number' => '-',
                'postal_code' => $destination_data['postcode'],
                'locality' => $destination_data['city'],
                'code_branch' => $code_branch
            ),
            'recipient' => $recipient_data,
            'products' => $products,
            'email_merchant' => $store_email,
            'remito' => (string) $order_id
        );
    }

    public function get_sucursales($codigo_postal = '') {
        if ( empty( $codigo_postal ) ) {
            return new WP_Error( 'invalid_postal_code', 'Debe proporcionar un Código Postal para obtener las sucursales.' );
        }

        $headers = array(
            'Content-Type' => 'application/json',
            'X-Auth-Token' => $this->info_cliente['accessToken'],
        );
        $url = add_query_arg( 'postalCode', $codigo_postal, $this->api_endpoints['sucursales'] );

        $response = Andreani_Utils::make_request('GET', $url, null, $headers, 0, 15);
        $response = Andreani_Api_Utils::decode_api_response($response);
        return Andreani_Api_Utils::process_sucursales_response( $response );
    }

    public function get_cotizacion($package) {
        $rates = array();
        $errors = array();
        $validation_error = Andreani_Api_Utils::validate_package( $package );
        if ( is_wp_error( $validation_error ) ) {
            $errors[] = $validation_error->get_error_message();
            return array(
                'rates' => $rates,
                'errors' => $errors
            );
        }

        $cp_destino = isset( $package['destination']['postcode'] ) ? $package['destination']['postcode'] : '';
        if ( empty( $cp_destino ) ) {
            $errors[] = __( 'Código postal de destino no proporcionado.', 'andreani-shipping' );
            return array(
                'rates' => $rates,
                'errors' => $errors
            );
        } else {
            Andreani_Utils::set_session_data( 'cp_destino', $cp_destino );
        }

        $headers = array(
            'Content-Type' => 'application/json',
            'X-Auth-Token' => $this->info_cliente['accessToken'],
        );

        $body = array(
            'postal_code_origin' => $this->cp_origen,
            'postal_code_destination' => $package['destination']['postcode'],
            'products' => Andreani_Api_Utils::prepare_products_for_cotizacion($package, $this->mostrar_sin_decimales),
        );

        $response = Andreani_Utils::make_request('POST', $this->api_endpoints['cotizacion'], $body, $headers);
        $response = Andreani_Api_Utils::decode_api_response($response);
        $result = Andreani_Api_Utils::process_cotizacion_response( $response );

        if ( is_wp_error( $result ) ) {
            $errors[] = $result->get_error_message();
        } else {
            $cart_total = isset( $package['contents_cost'] ) ? floatval( $package['contents_cost'] ) : 0;
            $rates = Andreani_Api_Utils::create_shipping_rate_from_response( $result, self::SHIPPING_METHOD_PREFIX, $this->envio_gratis, $this->envio_gratis_monto_minimo, $cart_total );
        }

        return array(
            'rates' => $rates,
            'errors' => $errors
        );
    }

    /**
     * Guarda la información del cliente Pyme en la base de datos
     *
     * @param array $data Datos del cliente obtenidos de la API
     */
    private function save_client_info($data) {
        update_option(self::CLIENT_INFO_OPTION, $data);
    }

    /**
     * Obtiene la información del cliente Pyme desde la base de datos
     *
     * @return array|null
     */
    private function get_client_info() {
        return get_option(self::CLIENT_INFO_OPTION, null);
    }

    /**
     * Obtiene la etiqueta del envío
     *
     * @param int $order_id ID de la orden WooCommerce
     * @return string Etiqueta del envío
     */
    public function get_etiqueta($order_id) {
        return '';
    }
}