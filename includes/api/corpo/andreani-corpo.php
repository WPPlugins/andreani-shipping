<?php
/**
 * Andreani_Corpo_Api
 *
 * @package Andreani_Shipping
 */

defined( 'ABSPATH' ) || exit;

require_once ANDREANI_PLUGIN_DIR . 'includes/api/common/andreani-api-config.php';

class Andreani_Corpo_Api implements Andreani_API_Interface {
    const SHIPPING_METHOD_PREFIX = 'andreani_corporativo_';
    const CLIENT_INFO_OPTION = 'andreani_corporativo_info';
    private static $instance = null;
    private $api_endpoints = array();
    private $cp_origen;
    private $mostrar_sin_decimales;
    private $envio_gratis;
    private $envio_gratis_monto_minimo;
    private $hash_andreani;
    private $info_cliente;
    private static $client_type = 'corporativo';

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
                throw new Exception('Error al validar el hash de cliente Corporativo');
            }
        }
    }

    /**
     * Obtener cotización Corporativo
     *
     * @param array $package
     * @return array
     */
    public function get_cotizacion($package) {
        $rates = array();
        $errors = array();

        $validation_error = Andreani_Api_Utils::validate_package( $package );
        if ( is_wp_error( $validation_error ) ) {
            return array();
        }

        $cp_destino = isset( $package['destination']['postcode'] ) ? $package['destination']['postcode'] : '';
        if ( empty( $cp_destino ) ) {
            return array(
                'rates' => $rates,
                'errors' => $errors
            );
        } else {
            Andreani_Utils::set_session_data( 'cp_destino', $cp_destino );
        }

        $contratos = isset($this->info_cliente['contratos']) ? $this->info_cliente['contratos'] : array();

        if (empty($contratos)) {
            return array(
                'rates' => $rates,
                'errors' => $errors
            );
        }

        $body = array(
            'cl' => $this->info_cliente['cl'],
            'postal_code_origin' => $this->cp_origen,
            'postal_code_destination' => $package['destination']['postcode'],
            'products' => Andreani_Api_Utils::prepare_products_for_cotizacion($package, $this->mostrar_sin_decimales),
            'Contracts' => array()
        );

        foreach ( $contratos as $contrato ) {
            $body['Contracts'][] = array(
                'contract' => $contrato['numeroDeContrato'],
                'delivery_mode' => $contrato['modoDeEntregaNombre'],
            );
        }

        $headers = array(
            'Content-Type' => 'application/json',
            'X-Auth-Token' => $this->info_cliente['accessToken'],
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
     * Crear orden Corporativo
     *
     * @param int $order_id
     * @return WP_Error
     */
    public function create_orden($order_id) {
        if ( ! $this->validate_order( $order_id ) ) {
            return new WP_Error( 'andreani_order_validation_error', sprintf( 'Orden %d no es válida para envío Andreani', $order_id ) );
        }

        $order = wc_get_order( $order_id );
        $has_corpo_created = get_post_meta( $order_id, 'corpo_created', true );
        if ( ! empty( $has_corpo_created ) ) {
            return new WP_Error( 'andreani_order_exists', sprintf( 'La orden %d ya fue creada en Andreani Corporativo', $order_id ) );
        }

        $shipping_method = get_post_meta( $order_id, "_chosen_shipping", true );
        if ( strpos( $shipping_method, self::SHIPPING_METHOD_PREFIX ) === false ) {
            return new WP_Error( 'andreani_order_invalid_shipping', sprintf( 'La orden %d no tiene un método de envío Andreani Corporativo', $order_id ) );
        }

        $delivery_mode = Andreani_Api_Utils::get_delivery_mode_from_shipping_method($shipping_method, self::SHIPPING_METHOD_PREFIX);

        if ( empty($delivery_mode) ) {
            return new WP_Error( 'andreani_order_invalid_delivery_mode', sprintf( 'La orden %d no tiene un modo de entrega válido', $order_id ) );
        }

        $contrato = null;
        foreach ( $this->info_cliente['contratos'] as $item ) {
            if ( $item['modoDeEntregaNombre'] === $delivery_mode ) {
                $contrato = $item;
                break;
            }
        }

        if ( is_null( $contrato ) ) {
            return new WP_Error( 'andreani_order_invalid_delivery_mode', sprintf( 'La orden %d tiene un modo de entrega que no esta configurado en los contratos de Andreani Corporativo', $order_id ) );
        }

        $andreani_data = $this->map_order_data($order, $contrato);

        if ( ! $andreani_data ) {
            return new WP_Error( 'andreani_data_mapping_error', sprintf( 'Error al mapear datos de orden %d para Andreani Corporativo', $order_id ) );
        }

        $cp_destino = isset($andreani_data['destination']['postal_code']) ? $andreani_data['destination']['postal_code'] : 'N/A';
        Andreani_Utils::andreani_log( "[ORDEN #{$order_id}] Enviando a Andreani Corporativo - CP destino: {$cp_destino}, Método: {$delivery_mode}", 'info' );

        $headers = array(
            'Content-Type' => 'application/json',
            'X-Auth-Token' => $this->info_cliente['accessToken'],
        );

        $response = Andreani_Utils::make_request( 'POST', $this->api_endpoints['orden'], $andreani_data, $headers, 3 );

        if ( is_wp_error( $response ) ) {
            Andreani_Utils::andreani_log( "[ORDEN #{$order_id}] Error al crear en Andreani Corporativo: " . $response->get_error_message(), 'error' );
            return new WP_Error( 'andreani_order_creation_error', sprintf( 'Error al crear orden %d en Andreani Corporativo: %s', $order_id, $response->get_error_message() ) );
        }

        $decoded_response = Andreani_Api_Utils::decode_api_response($response);
        if ( is_wp_error( $decoded_response ) ) {
            Andreani_Utils::andreani_log( "[ORDEN #{$order_id}] Respuesta inválida de Andreani: " . $decoded_response->get_error_message(), 'error' );
            return $decoded_response;
        }

        if ( isset( $decoded_response['response']['trackingNumber'] ) ) {
            $tracking_number = $decoded_response['response']['trackingNumber'];
            update_post_meta( $order_id, '_order_andreani_tracking_number', sanitize_text_field( $tracking_number ) );
            update_post_meta( $order_id, '_order_andreani_created', true );
            update_post_meta( $order_id, '_order_andreani_client_type', self::$client_type );
            Andreani_Utils::andreani_log( "[ORDEN #{$order_id}] Creada exitosamente en Andreani Corporativo - Tracking: {$tracking_number}", 'info' );
        } else {
            Andreani_Utils::andreani_log( "[ORDEN #{$order_id}] Respuesta sin trackingNumber - Revisar respuesta de API", 'error' );
        }

        return $decoded_response;
    }

    /**
     * Obtener sucursales
     *
     * @param string $codigo_postal
     * @return array|WP_Error
     */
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
            Andreani_Utils::andreani_log('[AUTH] Credencial ID Corporativo inválida o error de conexión', 'error');
            return false;
        }

        $this->save_client_info($response['response']);

        return true;
    }

    /**
     * Obtiene la etiqueta del envío
     *
     * @param int $order_id ID de la orden WooCommerce
     * @return string Etiqueta del envío
     */
    public function get_etiqueta($order_id) {
        if ( ! $this->validate_order( $order_id ) ) {
            return new WP_Error( 'andreani_order_validation_error', sprintf( 'Orden %d no es válida para envío Andreani', $order_id ) );
        }

        $tracking_number = get_post_meta( $order_id, '_order_andreani_tracking_number', true );
        if ( empty( $tracking_number ) ) {
            return new WP_Error( 'andreani_order_not_created', sprintf( 'La orden %d no ha sido creada en Andreani', $order_id ) );
        }

        $body = array(
            'trackingNumbers' => array($tracking_number),
        );

        $headers = array(
            'Content-Type' => 'application/json',
            'X-Auth-Token' => $this->info_cliente['accessToken'],
        );

        $response = Andreani_Utils::make_request('POST', $this->api_endpoints['etiqueta'], $body, $headers);

        if ( is_wp_error( $response ) ) {
            return new WP_Error( 'andreani_etiqueta_error', sprintf( 'Error al obtener etiqueta para orden %d: %s', $order_id, $response->get_error_message() ) );
        }

        return array(
            'success' => true,
            'response' => array(
                'trackingNumber' => $tracking_number,
                'pdf' => base64_encode( $response ),
            )
        );
    }

    /**
     * Guarda la información del cliente Corporativo en la base de datos
     *
     * @param array $data Datos del cliente obtenidos de la API
     */
    private function save_client_info($data) {
        if (isset($data['contratos']) && is_array($data['contratos'])) {
            foreach ($data['contratos'] as &$contrato) {
                if (isset($contrato['modoDeEntregaNombre'])) {
                    $contrato['modoDeEntregaNombre'] = $this->normalize_modo_entrega_nombre($contrato['modoDeEntregaNombre']);
                }
            }
        }

        update_option(self::CLIENT_INFO_OPTION, $data);
    }

    /**
     * Obtiene la información del cliente Corporativo desde la base de datos
     *
     * @return array|null
     */
    private function get_client_info() {
        return get_option(self::CLIENT_INFO_OPTION, null);
    }

    /**
     * Normaliza el nombre del modo de entrega
     *
     * @param string $modo_entrega_nombre
     * @return string
     */
    private function normalize_modo_entrega_nombre($modo_entrega_nombre) {
        $delivery_mode_mapping = array(
            'A domicilio' => 'estándar',
            'A sucursal' => 'sucursal',
            'Llega hoy' => 'llega hoy'
        );

        if (isset($delivery_mode_mapping[$modo_entrega_nombre])) {
            return $delivery_mode_mapping[$modo_entrega_nombre];
        }

        return strtolower($modo_entrega_nombre);
    }

    /**
     * Mapea los datos del pedido a la estructura requerida por la API de Andreani
     *
     * @param WC_Order $order
     * @return array
     */
    private function map_order_data( $order, $contrato ) {
        $order_id = $order->get_id();
        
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
        if ($contrato['modoDeEntregaNombre'] === 'sucursal') {
            $code_branch = Andreani_Api_Utils::get_branch_code_for_order($order_id);
            if (empty($code_branch)) {
                Andreani_Utils::andreani_log("[ORDEN #{$order_id}] Código de sucursal no encontrado - el cliente debe seleccionar una sucursal en el checkout", 'error');
                return null;
            }
        }

        return array(
            'price_shipment' => floatval($order->get_shipping_total()),
            'origin' => array(
                'postal_code' => $this->cp_origen
            ),
            'destination' => array(
                'street' => $destination_data['address'],
                'number' => '-',
                'floor' => '-',
                'postal_code' => $destination_data['postcode'],
                'locality' => $destination_data['city'],
                'code_branch' => $code_branch
            ),
            'recipient' => $recipient_data,
            'products' => $products,
            "userAO" => array_merge(
                array(
                    "clientId" => $this->info_cliente['clienteId']
                ),
                Andreani_Utils::extract_name_parts($this->info_cliente['name']),
                array(
                    "dni" => $this->info_cliente['cuit'],
                    "email" => $this->info_cliente['email'],
                    "phoneNumber" => $this->info_cliente['phoneNumber'] ? $this->info_cliente['phoneNumber'] : '-'
                )
            ),
            "contract" => array(
                "contract_number" => $contrato['numeroDeContrato'],
                "shipping_type" => $contrato['tipoDeEnvioNombre'],
                "delivery_mode" => $contrato['modoDeEntregaNombre'],
                "description" => $contrato['plantilla']
            )
        );
    }

    /**
     * Validar orden
     *
     * @param int $order_id ID de la orden
     * @return bool True si es válida
     */
    private function validate_order( $order_id ) {
        return Andreani_Api_Utils::validate_order_for_shipping($order_id, self::SHIPPING_METHOD_PREFIX, 'Corporativo');
    }
}