<?php
/**
 * @package Andreani_Shipping
 */

defined( 'ABSPATH' ) || exit;

require_once ANDREANI_PLUGIN_DIR . 'includes/api/common/andreani-api-config.php';

class Andreani_Corpo_Api extends Andreani_Base_Api {
	const SHIPPING_METHOD_PREFIX = 'andreani_corporativo_';
	const CLIENT_INFO_OPTION     = 'andreani_corporativo_info';
	protected static $client_type = 'corporativo';

	/**
	 * @param array $package Paquete de WooCommerce
	 * @return array|null Body para la API, null si no hay contratos
	 */
	protected function build_cotizacion_body( $package ) {
		$contratos = isset( $this->info_cliente['contratos'] ) ? $this->info_cliente['contratos'] : array();

		if ( empty( $contratos ) ) {
			return null;
		}

		$products = Andreani_Api_Response::prepare_products_for_cotizacion( $package, $this->mostrar_sin_decimales );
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

	protected function get_contract_for_delivery_mode( $delivery_mode ) {
		foreach ( $this->info_cliente['contratos'] as $item ) {
			if ( $item['modoDeEntregaNombre'] === $delivery_mode ) {
				return new Andreani_Contract( $item );
			}
		}

		return new WP_Error(
			'andreani_order_invalid_delivery_mode',
			'El modo de entrega no está configurado en los contratos de Andreani Corporativo'
		);
	}

	protected function assemble_order_body( array $context, Andreani_Contract $contract ) {
		$destination = $context['destination'];

		return array(
			'price_shipment' => $context['shipping_total'],
			'remito'         => $context['remito'],
			'origin'         => array(
				'postal_code' => $this->cp_origen,
			),
			'destination'    => array(
				'street'      => $destination['street'],
				'number'      => $destination['number'],
				'floor'       => ! empty( $destination['address_2'] ) ? $destination['address_2'] : '',
				'postal_code' => $destination['postcode'],
				'locality'    => $destination['city'],
				'province'    => $destination['state'],
				'code_branch' => $context['code_branch'],
			),
			'recipient'      => $context['recipient'],
			'products'       => $context['products'],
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
				'contract_number' => $contract->get_number(),
				'shipping_type'   => $contract->get_shipping_type(),
				'delivery_mode'   => $contract->get_delivery_mode(),
				'description'     => $contract->get_template(),
			),
		);
	}

	/**
	 * Filtra contratos a encomienda/paquetes/bigger y normaliza nombres de modos de entrega.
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
	 * Convierte nombres de la API ('A domicilio', 'A sucursal', etc.) a nombres internos del plugin.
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
