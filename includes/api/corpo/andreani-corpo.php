<?php
/**
 * Andreani_Corpo_Api
 * Implementación específica para clientes Corporativos
 *
 * @package Andreani_Shipping
 */

defined( 'ABSPATH' ) || exit;

require_once ANDREANI_PLUGIN_DIR . 'includes/api/common/andreani-api-config.php';

class Andreani_Corpo_Api extends Andreani_Base_Api {
	const SHIPPING_METHOD_PREFIX = 'andreani_corporativo_';
	const CLIENT_INFO_OPTION     = 'andreani_corporativo_info';
	protected static $client_type = 'corporativo';

	/**
	 * Construir body de cotización para API Corporativo
	 *
	 * @param array $package Paquete de WooCommerce
	 * @return array|null Body para la API, null si no hay contratos
	 */
	protected function build_cotizacion_body( $package ) {
		$contratos = isset( $this->info_cliente['contratos'] ) ? $this->info_cliente['contratos'] : array();

		if ( empty( $contratos ) ) {
			return null;
		}

		$products = Andreani_Api_Utils::prepare_products_for_cotizacion( $package, $this->mostrar_sin_decimales );
		if ( empty( $products ) ) {
			return null;
		}

		$body = array(
			'cl'                      => $this->info_cliente['cl'],
			'postal_code_origin'      => $this->cp_origen,
			'postal_code_destination' => $package['destination']['postcode'],
			'products'                => $products,
			'Contracts'               => array(),
		);

		foreach ( $contratos as $contrato ) {
			$body['Contracts'][] = array(
				'contract'      => $contrato['numeroDeContrato'],
				'delivery_mode' => $contrato['modoDeEntregaNombre'],
			);
		}

		return $body;
	}

	/**
	 * Obtener contrato para modo de entrega
	 *
	 * @param string $delivery_mode Modo de entrega
	 * @return array|WP_Error Objeto contrato completo o error
	 */
	protected function get_contract_for_delivery_mode( $delivery_mode ) {
		$contrato = null;
		foreach ( $this->info_cliente['contratos'] as $item ) {
			if ( $item['modoDeEntregaNombre'] === $delivery_mode ) {
				$contrato = $item;
				break;
			}
		}

		if ( is_null( $contrato ) ) {
			return new WP_Error(
				'andreani_order_invalid_delivery_mode',
				'El modo de entrega no está configurado en los contratos de Andreani Corporativo'
			);
		}

		return $contrato;
	}

	/**
	 * Mapear datos de orden a estructura de API Corporativo
	 *
	 * @param WC_Order $order Orden de WooCommerce
	 * @param array    $contract_data Objeto contrato completo
	 * @return array|null Datos mapeados o null si error
	 */
	protected function map_order_data( $order, $contract_data ) {
		$order_id = $order->get_id();

		$destination_data = Andreani_Api_Utils::get_order_destination_data( $order );
		if ( is_wp_error( $destination_data ) ) {
			return $destination_data;
		}

		$recipient_data = Andreani_Api_Utils::get_order_recipient_data(
			$order,
			$destination_data['use_shipping']
		);

		$products = Andreani_Api_Utils::prepare_products_for_orden(
			$order,
			$this->mostrar_sin_decimales
		);
		if ( is_wp_error( $products ) ) {
			return $products;
		}

		$code_branch = '';
		if ( $contract_data['modoDeEntregaNombre'] === 'sucursal' ) {
			$code_branch = Andreani_Api_Utils::get_branch_code_for_order( $order_id );
			if ( empty( $code_branch ) ) {
				Andreani_Utils::andreani_log(
					"[ORDEN #{$order_id}] Código de sucursal no encontrado - el cliente debe seleccionar una sucursal en el checkout",
					'error'
				);
				return new WP_Error(
					'andreani_branch_missing',
					'Código de sucursal no encontrado: el cliente no seleccionó sucursal en el checkout',
					array(
						'delivery_mode' => 'sucursal',
						'order_id'      => $order_id,
					)
				);
			}
		}

		return array(
			'price_shipment' => floatval( $order->get_shipping_total() ),
			'remito'         => (string) $order_id,
			'origin'         => array(
				'postal_code' => $this->cp_origen,
			),
			'destination'    => array(
				'street'      => $destination_data['street'],
				'number'      => $destination_data['number'],
				'floor'       => ! empty( $destination_data['address_2'] ) ? $destination_data['address_2'] : '',
				'postal_code' => $destination_data['postcode'],
				'locality'    => $destination_data['city'],
				'province'    => $destination_data['state'],
				'code_branch' => $code_branch,
			),
			'recipient'      => $recipient_data,
			'products'       => $products,
			'userAO'         => array_merge(
				array(
					'clientId' => $this->info_cliente['clienteId'],
				),
				Andreani_Utils::extract_name_parts( $this->info_cliente['name'] ),
				array(
					'dni'         => $this->info_cliente['cuit'],
					'email'       => $this->info_cliente['email'],
					'phoneNumber' => $this->info_cliente['phoneNumber'] ? $this->info_cliente['phoneNumber'] : '-',
				)
			),
			'contract'       => array(
				'contract_number' => $contract_data['numeroDeContrato'],
				'shipping_type'   => $contract_data['tipoDeEnvioNombre'],
				'delivery_mode'   => $contract_data['modoDeEntregaNombre'],
				'description'     => $contract_data['plantilla'],
			),
		);
	}

	/**
	 * Guardar respuesta de creación de orden Corporativo
	 *
	 * @param WC_Order $order Orden de WooCommerce
	 * @param array    $response Respuesta de la API
	 */
	protected function save_order_response( $order, $response ) {
		$order_id = $order->get_id();

		if ( isset( $response['response']['trackingNumber'] ) ) {
			$tracking_number = $response['response']['trackingNumber'];
			$order->update_meta_data( '_order_andreani_tracking_number', sanitize_text_field( $tracking_number ) );
			$order->update_meta_data( '_order_andreani_created', true );
			$order->update_meta_data( '_order_andreani_client_type', static::$client_type );
			$order->delete_meta_data( '_andreani_last_error' );
			$order->delete_meta_data( '_andreani_last_error_body' );

			// numeroInterno = "#{remito}-{shipmentId}" — formato del portal de Andreani.
			// Construido por la API intermedia con el Mongo ObjectId del documento.
			// Lo guardamos para mostrarlo en la grilla.
			if ( ! empty( $response['response']['numeroInterno'] ) ) {
				$order->update_meta_data( '_order_andreani_numero_interno', sanitize_text_field( $response['response']['numeroInterno'] ) );
			}

			$shipping_method = $order->get_meta( '_chosen_shipping', true );
			$delivery_mode   = Andreani_Api_Utils::get_delivery_mode_from_shipping_method( $shipping_method, static::SHIPPING_METHOD_PREFIX );
			$order->update_meta_data( '_order_andreani_delivery_mode', sanitize_text_field( $delivery_mode ) );

			// Persistir el numeroDeContrato real usado al momento de crear el envío.
			// Si la cuenta cambia los contratos en el futuro, el dato del meta sigue
			// siendo correcto. El render del detalle lo lee desde acá y solo cae a
			// inferencia (cruce con la option) cuando este meta no existe.
			$contract_data = $this->get_contract_for_delivery_mode( $delivery_mode );
			if ( ! is_wp_error( $contract_data ) && ! empty( $contract_data['numeroDeContrato'] ) ) {
				$order->update_meta_data( '_order_andreani_contract_number', sanitize_text_field( $contract_data['numeroDeContrato'] ) );
			}

			$order->save();
			Andreani_Utils::andreani_log(
				"[ORDEN #{$order_id}] Creada exitosamente en Andreani Corporativo - Tracking: {$tracking_number}",
				'info'
			);
		} else {
			Andreani_Utils::andreani_log(
				"[ORDEN #{$order_id}] Respuesta sin trackingNumber - Revisar respuesta de API",
				'error'
			);
		}
	}

	/**
	 * Guardar información del cliente Corporativo
	 * Filtra contratos para incluir solo encomienda y paquetes
	 * Normaliza nombres de modos de entrega antes de guardar
	 *
	 * @param array $data Datos del cliente desde API
	 */
	protected function save_client_info( $data ) {
		if ( isset( $data['contratos'] ) && is_array( $data['contratos'] ) ) {
			$data['contratos'] = array_values(
				array_filter( $data['contratos'], function( $contrato ) {
					$tipo_envio = isset( $contrato['tipoDeEnvioNombre'] )
						? strtolower( $contrato['tipoDeEnvioNombre'] )
						: '';
					return in_array( $tipo_envio, array( 'encomienda', 'paquetes', 'bigger' ), true );
				} )
			);

			foreach ( $data['contratos'] as &$contrato ) {
				$tipo_envio = isset( $contrato['tipoDeEnvioNombre'] ) ? strtolower( $contrato['tipoDeEnvioNombre'] ) : '';
				if ( 'bigger' === $tipo_envio ) {
					$contrato['modoDeEntregaNombre'] = 'bigger';
				} elseif ( isset( $contrato['modoDeEntregaNombre'] ) ) {
					$contrato['modoDeEntregaNombre'] = $this->normalize_modo_entrega_nombre(
						$contrato['modoDeEntregaNombre']
					);
				}
			}
		}

		update_option( self::CLIENT_INFO_OPTION, $data );
	}

	/**
	 * Normalizar el nombre del modo de entrega
	 * Convierte nombres de la API a nombres internos del plugin
	 *
	 * @param string $modo_entrega_nombre Nombre desde la API
	 * @return string Nombre normalizado
	 */
	private function normalize_modo_entrega_nombre( $modo_entrega_nombre ) {
		$delivery_mode_mapping = array(
			'A domicilio' => 'estándar',
			'A sucursal'  => 'sucursal',
			'Llega hoy'   => 'llega hoy',
		);

		if ( isset( $delivery_mode_mapping[ $modo_entrega_nombre ] ) ) {
			return $delivery_mode_mapping[ $modo_entrega_nombre ];
		}

		return strtolower( $modo_entrega_nombre );
	}

	/**
	 * Obtener etiqueta del envío en formato PDF
	 *
	 * @param int $order_id ID de la orden WooCommerce
	 * @return array|WP_Error Array con PDF en base64 o error
	 */
	public function get_etiqueta( $order_id ) {
		if ( ! $this->validate_order( $order_id ) ) {
			return new WP_Error(
				'andreani_order_validation_error',
				sprintf( 'Orden %d no es válida para envío Andreani', $order_id )
			);
		}

		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return new WP_Error(
				'andreani_order_not_found',
				sprintf( 'Orden %d no encontrada', $order_id )
			);
		}

		$tracking_number = $order->get_meta( '_order_andreani_tracking_number', true );
		if ( empty( $tracking_number ) ) {
			return new WP_Error(
				'andreani_order_not_created',
				sprintf( 'La orden %d no ha sido creada en Andreani', $order_id )
			);
		}

		$body = array(
			'trackingNumbers' => array( $tracking_number ),
		);

		$headers = array(
			'Content-Type'  => 'application/json',
			'X-Auth-Token'  => $this->info_cliente['accessToken'],
		);

		$response = Andreani_Utils::make_request( 'POST', $this->api_endpoints['etiqueta'], $body, $headers );

		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'andreani_etiqueta_error',
				sprintf( 'Error al obtener etiqueta para orden %d: %s', $order_id, $response->get_error_message() )
			);
		}

		return array(
			'success'  => true,
			'response' => array(
				'trackingNumber' => $tracking_number,
				'pdf'            => base64_encode( $response ),
			),
		);
	}
}
