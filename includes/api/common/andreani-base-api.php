<?php
/**
 * Andreani_Base_Api
 * Clase base abstracta para APIs de Andreani (Pyme y Corporativo)
 * Contiene toda la lógica común entre las implementaciones
 *
 * @package Andreani_Shipping
 */

defined( 'ABSPATH' ) || exit;

abstract class Andreani_Base_Api implements Andreani_API_Interface {
	const SHIPPING_METHOD_PREFIX = '';
	const CLIENT_INFO_OPTION = '';

	protected static $instance = null;
	protected static $client_type;
	protected $api_endpoints = array();
	protected $cp_origen;
	protected $mostrar_sin_decimales;
	protected $hash_andreani;
	protected $info_cliente;

	/**
	 * Obtener instancia única (Singleton)
	 *
	 * @return static
	 */
	public static function get_instance() {
		if ( null === static::$instance ) {
			static::$instance = new static();
		}
		return static::$instance;
	}

	public function __construct() {
		$this->api_endpoints = Andreani_Api_Config::get_endpoints( static::$client_type );
	}

	/**
	 * Inicializar con credenciales
	 *
	 * @param array $settings Configuración con credenciales
	 * @throws Exception Si no se puede validar el hash
	 */
	public function init_with_credentials( $settings = array() ) {
		$this->cp_origen             = $settings['cp_origen'];
		$this->hash_andreani         = $settings['hash_andreani'];
		$this->mostrar_sin_decimales = isset( $settings['mostrar_sin_decimales'] ) ? $settings['mostrar_sin_decimales'] === 'yes' : false;
		$this->info_cliente          = $this->get_client_info();

		if ( empty( $this->info_cliente ) ) {
			if ( ! $this->validate_hash( $this->hash_andreani ) ) {
				$tipo = ucfirst( static::$client_type );
				throw new Exception( "Error al validar el hash de cliente {$tipo}" );
			}
		}
	}

	/**
	 * Obtener tipo de cliente
	 *
	 * @return string 'pyme' o 'corporativo'
	 */
	public static function get_client_type() {
		return static::$client_type;
	}

	/**
	 * Validar hash de autenticación
	 *
	 * @param string $hash Credencial ID
	 * @return bool True si es válido
	 */
	public function validate_hash( $hash ) {
		$headers = array(
			'Authorization' => $hash,
			'Content-Type'  => 'application/json',
		);

		$response = Andreani_Utils::make_request( 'POST', $this->api_endpoints['login'], null, $headers );
		$response = Andreani_Api_Utils::decode_api_response( $response );

		if ( is_wp_error( $response ) || ! isset( $response['response'] ) ) {
			$tipo = ucfirst( static::$client_type );
			Andreani_Utils::andreani_log( "[AUTH] Credencial ID {$tipo} inválida o error de conexión", 'error' );
			return false;
		}

		$this->save_client_info( $response['response'] );
		return true;
	}

	/**
	 * Obtener sucursales disponibles por código postal
	 *
	 * @param string $codigo_postal Código postal destino
	 * @return array|WP_Error Lista de sucursales o error
	 */
	public function get_sucursales( $codigo_postal = '' ) {
		if ( empty( $codigo_postal ) ) {
			return new WP_Error( 'invalid_postal_code', 'Debe proporcionar un Código Postal para obtener las sucursales.' );
		}

		$codigo_postal = Andreani_Api_Utils::normalize_postcode( $codigo_postal );

		$headers = array(
			'Content-Type'  => 'application/json',
			'X-Auth-Token'  => $this->info_cliente['accessToken'],
		);

		$url      = add_query_arg( 'postalCode', $codigo_postal, $this->api_endpoints['sucursales'] );
		$response = Andreani_Utils::make_request( 'GET', $url, null, $headers, 0, 15 );
		$response = Andreani_Api_Utils::decode_api_response( $response );

		return Andreani_Api_Utils::process_sucursales_response( $response );
	}

	/**
	 * Obtener cotización de envío (Template Method)
	 * Las clases hijas deben implementar build_cotizacion_body()
	 *
	 * @param array $package Paquete de WooCommerce
	 * @return array Array con 'rates' y 'errors'
	 */
	public function get_cotizacion( $package ) {
		$rates  = array();
		$errors = array();

		$validation_error = Andreani_Api_Utils::validate_package( $package );
		if ( is_wp_error( $validation_error ) ) {
			$errors[] = $validation_error->get_error_message();
			return array(
				'rates'  => $rates,
				'errors' => $errors,
			);
		}

		$cp_destino = isset( $package['destination']['postcode'] ) ? $package['destination']['postcode'] : '';
		if ( empty( $cp_destino ) ) {
			$errors[] = __( 'Código postal de destino no proporcionado.', 'andreani-shipping' );
			return array(
				'rates'  => $rates,
				'errors' => $errors,
			);
		}

		$cp_destino = Andreani_Api_Utils::normalize_postcode( $cp_destino );
		$package['destination']['postcode'] = $cp_destino;

		Andreani_Utils::set_session_data( 'cp_destino', $cp_destino );

		$headers = array(
			'Content-Type'  => 'application/json',
			'X-Auth-Token'  => $this->info_cliente['accessToken'],
		);

		$body = $this->build_cotizacion_body( $package );

		if ( null === $body ) {
			return array(
				'rates'  => $rates,
				'errors' => $errors,
			);
		}

		$response = Andreani_Utils::make_request( 'POST', $this->api_endpoints['cotizacion'], $body, $headers );
		$response = Andreani_Api_Utils::decode_api_response( $response );
		$result   = Andreani_Api_Utils::process_cotizacion_response( $response );

		if ( is_wp_error( $result ) ) {
			$errors[] = $result->get_error_message();
		} else {
			$cart_total = isset( $package['contents_cost'] ) ? floatval( $package['contents_cost'] ) : 0;
			$rates      = Andreani_Api_Utils::create_shipping_rate_from_response(
				$result,
				static::SHIPPING_METHOD_PREFIX,
				$cart_total
			);
		}

		return array(
			'rates'  => $rates,
			'errors' => $errors,
		);
	}

	/**
	 * Crear orden en Andreani (Template Method)
	 * Las clases hijas deben implementar:
	 * - get_contract_for_delivery_mode()
	 * - map_order_data()
	 * - save_order_response()
	 *
	 * @param int $order_id ID de la orden WooCommerce
	 * @return array|WP_Error Respuesta de la API o error
	 */
	public function create_orden( $order_id ) {
		if ( ! $this->validate_order( $order_id ) ) {
			return new WP_Error(
				'andreani_order_validation_error',
				sprintf( 'Orden %d no es válida para envío Andreani', $order_id )
			);
		}

		$order           = wc_get_order( $order_id );
		$shipping_method = $order->get_meta( '_chosen_shipping', true );

		if ( strpos( $shipping_method, static::SHIPPING_METHOD_PREFIX ) === false ) {
			$tipo = ucfirst( static::$client_type );
			return new WP_Error(
				'andreani_order_invalid_shipping',
				sprintf( 'La orden %d no tiene un método de envío Andreani %s', $order_id, $tipo )
			);
		}

		$delivery_mode = Andreani_Api_Utils::get_delivery_mode_from_shipping_method(
			$shipping_method,
			static::SHIPPING_METHOD_PREFIX
		);

		if ( empty( $delivery_mode ) ) {
			return new WP_Error(
				'andreani_order_invalid_delivery_mode',
				sprintf( 'La orden %d no tiene un modo de entrega válido', $order_id )
			);
		}

		$contract_data = $this->get_contract_for_delivery_mode( $delivery_mode );

		if ( is_wp_error( $contract_data ) ) {
			return $contract_data;
		}

		$andreani_data = $this->map_order_data( $order, $contract_data );

		// Validación PRE-API: si map_order_data devuelve WP_Error, lo persistimos con
		// detalle estructurado en _andreani_last_error_body para que el modal de error
		// del admin (botón "Copiar payload") lleve info accionable a soporte.
		if ( is_wp_error( $andreani_data ) ) {
			$tipo      = ucfirst( static::$client_type );
			$error_msg = sprintf(
				'Error al crear orden %d en Andreani %s: %s',
				$order_id,
				$tipo,
				$andreani_data->get_error_message()
			);
			$body_payload = array(
				'error_type'    => 'validation_pre_api',
				'error_code'    => $andreani_data->get_error_code(),
				'order_id'      => $order_id,
				'client_type'   => static::$client_type,
				'delivery_mode' => $delivery_mode,
				'message'       => $andreani_data->get_error_message(),
				'detail'        => $andreani_data->get_error_data(),
			);
			$body_json = wp_json_encode( $body_payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
			Andreani_Utils::andreani_log(
				"[ORDEN #{$order_id}] Validación PRE-API fallida ({$andreani_data->get_error_code()}): " . $andreani_data->get_error_message(),
				'error'
			);
			$order->update_meta_data( '_andreani_last_error', $error_msg );
			$order->update_meta_data( '_andreani_last_error_body', $body_json );
			$order->save();
			return new WP_Error( $andreani_data->get_error_code(), $error_msg, $andreani_data->get_error_data() );
		}

		if ( ! $andreani_data ) {
			$tipo = ucfirst( static::$client_type );
			$error_msg = sprintf( 'Error al mapear datos de orden %d para Andreani %s', $order_id, $tipo );
			$body_payload = array(
				'error_type'    => 'validation_pre_api',
				'error_code'    => 'andreani_data_mapping_error',
				'order_id'      => $order_id,
				'client_type'   => static::$client_type,
				'delivery_mode' => $delivery_mode,
				'message'       => $error_msg,
			);
			$body_json = wp_json_encode( $body_payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
			$order->update_meta_data( '_andreani_last_error', $error_msg );
			$order->update_meta_data( '_andreani_last_error_body', $body_json );
			$order->save();
			return new WP_Error( 'andreani_data_mapping_error', $error_msg );
		}

		$cp_destino = isset( $andreani_data['destination']['postal_code'] ) ? $andreani_data['destination']['postal_code'] : 'N/A';
		$tipo       = ucfirst( static::$client_type );
		Andreani_Utils::andreani_log(
			"[ORDEN #{$order_id}] Enviando a Andreani {$tipo} - CP destino: {$cp_destino}, Método: {$delivery_mode}",
			'info'
		);

		$headers = array(
			'Content-Type'  => 'application/json',
			'X-Auth-Token'  => $this->info_cliente['accessToken'],
		);

		$response = Andreani_Utils::make_request( 'POST', $this->api_endpoints['orden'], $andreani_data, $headers, 3 );

		$body_json = wp_json_encode( $andreani_data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );

		if ( is_wp_error( $response ) ) {
			$error_msg = sprintf( 'Error al crear orden %d en Andreani %s: %s', $order_id, $tipo, $response->get_error_message() );
			Andreani_Utils::andreani_log(
				"[ORDEN #{$order_id}] Error al crear en Andreani {$tipo}: " . $response->get_error_message(),
				'error'
			);
			$order->update_meta_data( '_andreani_last_error', $error_msg );
			$order->update_meta_data( '_andreani_last_error_body', $body_json );
			$order->save();
			return new WP_Error( 'andreani_order_creation_error', $error_msg );
		}

		$decoded_response = Andreani_Api_Utils::decode_api_response( $response );
		if ( is_wp_error( $decoded_response ) ) {
			$error_msg = sprintf( 'Respuesta inválida de Andreani para orden %d: %s', $order_id, $decoded_response->get_error_message() );
			Andreani_Utils::andreani_log(
				"[ORDEN #{$order_id}] Respuesta inválida de Andreani: " . $decoded_response->get_error_message(),
				'error'
			);
			$order->update_meta_data( '_andreani_last_error', $error_msg );
			$order->update_meta_data( '_andreani_last_error_body', $body_json );
			$order->save();
			return $decoded_response;
		}

		$this->save_order_response( $order, $decoded_response );

		return $decoded_response;
	}

	/**
	 * Obtener información del cliente desde base de datos
	 *
	 * @return array|null
	 */
	protected function get_client_info() {
		return get_option( static::CLIENT_INFO_OPTION, null );
	}

	/**
	 * Validar orden para envío Andreani
	 *
	 * @param int $order_id ID de la orden
	 * @return bool True si es válida
	 */
	protected function validate_order( $order_id ) {
		$tipo = ucfirst( static::$client_type );
		return Andreani_Api_Utils::validate_order_for_shipping(
			$order_id,
			static::SHIPPING_METHOD_PREFIX,
			$tipo
		);
	}

	/**
	 * Construir body de la petición de cotización
	 * Cada tipo de cliente tiene estructura diferente
	 *
	 * @param array $package Paquete de WooCommerce
	 * @return array|null Body para la API
	 */
	abstract protected function build_cotizacion_body( $package );

	/**
	 * Obtener contrato para modo de entrega
	 * Pyme devuelve array con contract_id e is_sucursal
	 * Corpo devuelve el objeto contrato completo
	 *
	 * @param string $delivery_mode Modo de entrega (estándar, sucursal, etc)
	 * @return array|WP_Error Datos del contrato o error
	 */
	abstract protected function get_contract_for_delivery_mode( $delivery_mode );

	/**
	 * Mapear datos de orden a estructura de API
	 * Pyme y Corpo tienen estructuras diferentes
	 *
	 * @param WC_Order $order Orden de WooCommerce
	 * @param array    $contract_data Datos del contrato
	 * @return array|null Datos mapeados para la API
	 */
	abstract protected function map_order_data( $order, $contract_data );

	/**
	 * Guardar respuesta de creación de orden
	 * Pyme guarda pedidoId, Corpo guarda trackingNumber
	 *
	 * @param WC_Order $order Orden de WooCommerce
	 * @param array    $response Respuesta de la API
	 */
	abstract protected function save_order_response( $order, $response );

	/**
	 * Guardar información del cliente
	 * Corpo normaliza modos de entrega antes de guardar
	 *
	 * @param array $data Datos del cliente desde API
	 */
	abstract protected function save_client_info( $data );
}
