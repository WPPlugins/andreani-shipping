<?php
/**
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

	public static function get_client_type() {
		return static::$client_type;
	}

	public static function get_type_info() {
		return Andreani_Client_Type::from_id( static::$client_type );
	}

	public function validate_hash( $hash ) {
		$headers = array(
			'Authorization' => $hash,
			'Content-Type'  => 'application/json',
		);

		$response = Andreani_Utils::make_request( 'POST', $this->api_endpoints['login'], null, $headers );
		$response = Andreani_Api_Response::decode( $response );

		if ( is_wp_error( $response ) || ! isset( $response['response'] ) ) {
			$tipo = ucfirst( static::$client_type );
			Andreani_Utils::andreani_log( "[AUTH] Credencial ID {$tipo} inválida o error de conexión", 'error' );
			return false;
		}

		$this->save_client_info( $response['response'] );
		$this->info_cliente = $response['response'];
		return true;
	}

	public function get_sucursales( $codigo_postal = '' ) {
		if ( empty( $codigo_postal ) ) {
			return new WP_Error( 'invalid_postal_code', 'Debe proporcionar un Código Postal para obtener las sucursales.' );
		}

		$codigo_postal = Andreani_Postcode::normalize( $codigo_postal );

		$headers = array(
			'Content-Type'  => 'application/json',
			'X-Auth-Token'  => $this->info_cliente['accessToken'],
		);

		$url      = add_query_arg( 'postalCode', $codigo_postal, $this->api_endpoints['sucursales'] );
		$response = Andreani_Utils::make_request( 'GET', $url, null, $headers, 0, 15 );
		$response = Andreani_Api_Response::decode( $response );

		return Andreani_Api_Response::process_sucursales( $response );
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

		$cp_destino = Andreani_Postcode::normalize( $cp_destino );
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
		$response = Andreani_Api_Response::decode( $response );
		$result   = Andreani_Api_Response::process_cotizacion( $response );

		if ( is_wp_error( $result ) ) {
			$errors[] = $result->get_error_message();
		} else {
			$cart_total = isset( $package['contents_cost'] ) ? floatval( $package['contents_cost'] ) : 0;
			$rates      = Andreani_Api_Response::build_shipping_rates(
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

	public function create_orden( $order_id ) {
		if ( ! $this->validate_order( $order_id ) ) {
			return new WP_Error(
				'andreani_order_validation_error',
				sprintf( 'Orden %d no es válida para envío Andreani', $order_id )
			);
		}

		$order           = wc_get_order( $order_id );
		$shipping_method = Andreani_Api_Utils::get_order_shipping_method( $order );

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

		$contract = $this->get_contract_for_delivery_mode( $delivery_mode );

		if ( is_wp_error( $contract ) ) {
			return $contract;
		}

		$context = $this->build_order_context( $order, $contract );

		if ( is_wp_error( $context ) ) {
			$tipo      = ucfirst( static::$client_type );
			$error_msg = sprintf(
				'Error al crear orden %d en Andreani %s: %s',
				$order_id,
				$tipo,
				$context->get_error_message()
			);
			$body_payload = array(
				'error_type'    => 'validation_pre_api',
				'error_code'    => $context->get_error_code(),
				'order_id'      => $order_id,
				'client_type'   => static::$client_type,
				'delivery_mode' => $delivery_mode,
				'message'       => $context->get_error_message(),
				'detail'        => $context->get_error_data(),
			);
			$body_json = wp_json_encode( $body_payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
			Andreani_Utils::andreani_log(
				"[ORDEN #{$order_id}] Validación PRE-API fallida ({$context->get_error_code()}): " . $context->get_error_message(),
				'error'
			);
			$order->update_meta_data( '_andreani_last_error', $error_msg );
			$order->update_meta_data( '_andreani_last_error_code', $context->get_error_code() );
			$order->update_meta_data( '_andreani_last_error_body', $body_json );
			$order->save();
			return new WP_Error( $context->get_error_code(), $error_msg, $context->get_error_data() );
		}

		$andreani_data = $this->assemble_order_body( $context, $contract );

		if ( empty( $andreani_data ) ) {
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
			$order->update_meta_data( '_andreani_last_error_code', 'andreani_data_mapping_error' );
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
			$order->update_meta_data( '_andreani_last_error_code', 'andreani_order_creation_error' );
			$order->update_meta_data( '_andreani_last_error_body', $body_json );
			$order->save();
			return new WP_Error( 'andreani_order_creation_error', $error_msg );
		}

		$decoded_response = Andreani_Api_Response::decode( $response );
		if ( is_wp_error( $decoded_response ) ) {
			$error_msg = sprintf( 'Respuesta inválida de Andreani para orden %d: %s', $order_id, $decoded_response->get_error_message() );
			Andreani_Utils::andreani_log(
				"[ORDEN #{$order_id}] Respuesta inválida de Andreani: " . $decoded_response->get_error_message(),
				'error'
			);
			$order->update_meta_data( '_andreani_last_error', $error_msg );
			$order->update_meta_data( '_andreani_last_error_code', $decoded_response->get_error_code() );
			$order->update_meta_data( '_andreani_last_error_body', $body_json );
			$order->save();
			return $decoded_response;
		}

		$this->save_order_response( $order, $decoded_response );

		return $decoded_response;
	}

	protected function get_client_info() {
		return get_option( static::CLIENT_INFO_OPTION, null );
	}

	public function get_access_token() {
		return isset( $this->info_cliente['accessToken'] ) ? $this->info_cliente['accessToken'] : null;
	}

	protected function validate_order( $order_id ) {
		$tipo = ucfirst( static::$client_type );
		return Andreani_Api_Utils::validate_order_for_shipping(
			$order_id,
			static::SHIPPING_METHOD_PREFIX,
			$tipo
		);
	}

	protected function build_order_context( $order, Andreani_Contract $contract ) {
		$destination = Andreani_Order_Mapper::get_destination_data( $order );
		if ( is_wp_error( $destination ) ) {
			return $destination;
		}

		$recipient = Andreani_Order_Mapper::get_recipient_data( $order, $destination['use_shipping'] );

		$recipient_error = self::validate_recipient( $recipient );
		if ( is_wp_error( $recipient_error ) ) {
			return $recipient_error;
		}

		$products = Andreani_Order_Mapper::prepare_products_for_orden( $order, $this->mostrar_sin_decimales );
		if ( is_wp_error( $products ) ) {
			return $products;
		}

		$code_branch = '';
		if ( $contract->is_sucursal() ) {
			$code_branch = Andreani_Order_Mapper::get_branch_code_for_order( $order->get_id() );
			if ( empty( $code_branch ) ) {
				Andreani_Utils::andreani_log(
					"[ORDEN #{$order->get_id()}] Código de sucursal no encontrado - el cliente debe seleccionar una sucursal en el checkout",
					'error'
				);
				return new WP_Error(
					'andreani_branch_missing',
					'Código de sucursal no encontrado: el cliente no seleccionó sucursal en el checkout',
					array(
						'delivery_mode' => 'sucursal',
						'order_id'      => $order->get_id(),
					)
				);
			}
		}

		return array(
			'destination'    => $destination,
			'recipient'      => $recipient,
			'products'       => $products,
			'code_branch'    => $code_branch,
			'shipping_total' => floatval( $order->get_shipping_total() ),
			'remito'         => (string) $order->get_id(),
		);
	}

	protected function save_order_response( $order, $response ) {
		$order_id  = $order->get_id();
		$type_info = static::get_type_info();

		$identifier = isset( $response['response'][ $type_info->tracking_response_key() ] )
			? $response['response'][ $type_info->tracking_response_key() ]
			: '';

		if ( empty( $identifier ) ) {
			Andreani_Utils::andreani_log(
				"[ORDEN #{$order_id}] Respuesta sin {$type_info->tracking_response_key()} - Revisar respuesta de API",
				'error'
			);
			return;
		}

		$order->update_meta_data( $type_info->tracking_meta_key(), sanitize_text_field( $identifier ) );
		$order->update_meta_data( '_order_andreani_created', true );
		$order->update_meta_data( '_order_andreani_client_type', $type_info->id() );
		$order->delete_meta_data( '_andreani_last_error' );
		$order->delete_meta_data( '_andreani_last_error_code' );
		$order->delete_meta_data( '_andreani_last_error_body' );

		if ( ! empty( $response['response']['numeroInterno'] ) ) {
			$order->update_meta_data( '_order_andreani_numero_interno', sanitize_text_field( $response['response']['numeroInterno'] ) );
		}

		$shipping_method = Andreani_Api_Utils::get_order_shipping_method( $order );
		$delivery_mode   = Andreani_Api_Utils::get_delivery_mode_from_shipping_method( $shipping_method, $type_info->prefix() );
		$order->update_meta_data( '_order_andreani_delivery_mode', sanitize_text_field( $delivery_mode ) );

		$contract = $this->get_contract_for_delivery_mode( $delivery_mode );
		if ( $contract instanceof Andreani_Contract && '' !== $contract->get_number() ) {
			$order->update_meta_data( '_order_andreani_contract_number', sanitize_text_field( $contract->get_number() ) );
		}

		$has_origin_meta = (string) $order->get_meta( '_order_andreani_sucursal_origen_nombre', true );
		if ( '' === $has_origin_meta && ! empty( $this->cp_origen ) ) {
			$sucursales = $this->get_sucursales( $this->cp_origen );
			if ( ! is_wp_error( $sucursales ) && ! empty( $sucursales['details'] ) ) {
				$first_code   = array_key_first( $sucursales['details'] );
				$first_branch = $sucursales['details'][ $first_code ];
				$order->update_meta_data( '_order_andreani_sucursal_origen_codigo', sanitize_text_field( (string) $first_code ) );
				if ( ! empty( $first_branch['descripcion'] ) ) {
					$order->update_meta_data( '_order_andreani_sucursal_origen_nombre', sanitize_text_field( (string) $first_branch['descripcion'] ) );
				}
				if ( ! empty( $first_branch['direccion'] ) ) {
					$order->update_meta_data( '_order_andreani_sucursal_origen_direccion', sanitize_text_field( (string) $first_branch['direccion'] ) );
				}
			}
		}

		$order->save();

		Andreani_Utils::andreani_log(
			"[ORDEN #{$order_id}] Creada exitosamente en Andreani {$type_info->label()} - {$type_info->tracking_log_label()}: {$identifier}",
			'info'
		);
	}

	protected static function validate_recipient( array $recipient ) {
		$missing = array();

		if ( empty( $recipient['name'] ) ) {
			$missing[] = 'name';
		}
		if ( empty( $recipient['last_name'] ) ) {
			$missing[] = 'last_name';
		}
		if ( empty( $recipient['phone_number'] ) ) {
			$missing[] = 'phone';
		}

		if ( empty( $missing ) ) {
			return true;
		}

		$labels = array(
			'name'       => 'nombre',
			'last_name'  => 'apellido',
			'phone'      => 'teléfono',
		);
		$missing_labels = array_map(
			function( $field ) use ( $labels ) {
				return isset( $labels[ $field ] ) ? $labels[ $field ] : $field;
			},
			$missing
		);
		$message = sprintf(
			'No se puede crear el envío: falta %s del destinatario. Editá los datos y reintentá.',
			implode( ', ', $missing_labels )
		);

		return new WP_Error(
			'andreani_missing_recipient_fields',
			$message,
			array( 'missing_fields' => $missing )
		);
	}

	abstract protected function build_cotizacion_body( $package );

	abstract protected function get_contract_for_delivery_mode( $delivery_mode );

	abstract protected function assemble_order_body( array $context, Andreani_Contract $contract );

	abstract protected function save_client_info( $data );
}
