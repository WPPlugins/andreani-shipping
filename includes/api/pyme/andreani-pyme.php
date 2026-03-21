<?php
/**
 * Andreani_Pyme_Api
 * Implementación específica para clientes Pyme
 *
 * @package Andreani_Shipping
 */

defined( 'ABSPATH' ) || exit;

require_once ANDREANI_PLUGIN_DIR . 'includes/api/common/andreani-api-config.php';

class Andreani_Pyme_Api extends Andreani_Base_Api {
	const SHIPPING_METHOD_PREFIX = 'andreani_pyme_';
	const CLIENT_INFO_OPTION     = 'andreani_pyme_info';
	protected static $client_type = 'pyme';

	/**
	 * Construir body de cotización para API Pyme
	 *
	 * @param array $package Paquete de WooCommerce
	 * @return array Body para la API
	 */
	protected function build_cotizacion_body( $package ) {
		$products = Andreani_Api_Utils::prepare_products_for_cotizacion( $package, $this->mostrar_sin_decimales );
		if ( empty( $products ) ) {
			return null;
		}
		return array(
			'postal_code_origin'      => $this->cp_origen,
			'postal_code_destination' => $package['destination']['postcode'],
			'products'                => $products,
		);
	}

	/**
	 * Obtener contrato para modo de entrega
	 *
	 * @param string $delivery_mode Modo de entrega
	 * @return array|WP_Error Array con contract_id e is_sucursal, o error
	 */
	protected function get_contract_for_delivery_mode( $delivery_mode ) {
		$contract_id = null;
		foreach ( $this->info_cliente['contratos'] as $contrato ) {
			if ( $contrato['modoDeEntregaNombre'] === $delivery_mode ) {
				$contract_id = $contrato['id'];
				break;
			}
		}

		if ( is_null( $contract_id ) ) {
			return new WP_Error(
				'andreani_order_invalid_delivery_mode',
				'El modo de entrega no está configurado en los contratos de Andreani Pyme'
			);
		}

		return array(
			'contract_id' => $contract_id,
			'is_sucursal' => $delivery_mode === 'sucursal',
		);
	}

	/**
	 * Mapear datos de orden a estructura de API Pyme
	 *
	 * @param WC_Order $order Orden de WooCommerce
	 * @param array    $contract_data Array con contract_id e is_sucursal
	 * @return array|null Datos mapeados o null si error
	 */
	protected function map_order_data( $order, $contract_data ) {
		$order_id    = $order->get_id();
		$store_email = get_option( 'woocommerce_email_from_address', '' );

		$destination_data = Andreani_Api_Utils::get_order_destination_data( $order );
		if ( ! $destination_data ) {
			return null;
		}

		$recipient_data = Andreani_Api_Utils::get_order_recipient_data(
			$order,
			$destination_data['use_shipping']
		);

		$products = Andreani_Api_Utils::prepare_products_for_orden(
			$order,
			$this->mostrar_sin_decimales
		);
		if ( empty( $products ) ) {
			Andreani_Utils::andreani_log(
				"[ORDEN #{$order_id}] Sin productos válidos para envío - verifique que los productos tengan peso y dimensiones",
				'error'
			);
			return null;
		}

		$code_branch = '';
		if ( $contract_data['is_sucursal'] ) {
			$code_branch = Andreani_Api_Utils::get_branch_code_for_order( $order_id );
			if ( empty( $code_branch ) ) {
				Andreani_Utils::andreani_log(
					"[ORDEN #{$order_id}] Código de sucursal no encontrado - el cliente debe seleccionar una sucursal en el checkout",
					'error'
				);
				return null;
			}
		}

		return array(
			'contract'       => array(
				'id_contract' => $contract_data['contract_id'],
			),
			'price_shipment' => floatval( $order->get_shipping_total() ),
			'origin'         => array(
				'postal_code' => $this->cp_origen,
			),
			'destination'    => array(
				'street'      => $destination_data['street'],
				'number'      => $destination_data['number'],
				'floor'       => ! empty( $destination_data['address_2'] ) ? $destination_data['address_2'] : '',
				'postal_code' => $destination_data['postcode'],
				'locality'    => $destination_data['city'],
				'code_branch' => $code_branch,
			),
			'recipient'      => $recipient_data,
			'products'       => $products,
			'email_merchant' => $store_email,
			'remito'         => (string) $order_id,
		);
	}

	/**
	 * Guardar respuesta de creación de orden Pyme
	 *
	 * @param WC_Order $order Orden de WooCommerce
	 * @param array    $response Respuesta de la API
	 */
	protected function save_order_response( $order, $response ) {
		$order_id = $order->get_id();

		if ( isset( $response['response']['pedidoId'] ) ) {
			$pedido_id = $response['response']['pedidoId'];
			$order->update_meta_data( '_order_andreani_pedido_id', sanitize_text_field( $pedido_id ) );
			$order->update_meta_data( '_order_andreani_created', true );
			$order->update_meta_data( '_order_andreani_client_type', static::$client_type );
			$order->delete_meta_data( '_andreani_last_error' );
			$order->delete_meta_data( '_andreani_last_error_body' );

			$shipping_method = $order->get_meta( '_chosen_shipping', true );
			$delivery_mode   = Andreani_Api_Utils::get_delivery_mode_from_shipping_method( $shipping_method, static::SHIPPING_METHOD_PREFIX );
			$order->update_meta_data( '_order_andreani_delivery_mode', sanitize_text_field( $delivery_mode ) );

			$order->save();
			Andreani_Utils::andreani_log(
				"[ORDEN #{$order_id}] Creada exitosamente en Andreani Pyme - Pedido ID: {$pedido_id}",
				'info'
			);
		} else {
			Andreani_Utils::andreani_log(
				"[ORDEN #{$order_id}] Respuesta sin pedidoId - Revisar respuesta de API",
				'error'
			);
		}
	}

	/**
	 * Guardar información del cliente Pyme
	 * Filtra contratos para incluir solo encomienda, paquetes y normal
	 *
	 * @param array $data Datos del cliente desde API
	 */
	protected function save_client_info( $data ) {
		update_option( self::CLIENT_INFO_OPTION, $data );
	}

	/**
	 * Obtener etiqueta del envío (no disponible para Pyme)
	 *
	 * @param int $order_id ID de la orden WooCommerce
	 * @return string Vacío (no soportado en Pyme)
	 */
	public function get_etiqueta( $order_id ) {
		return '';
	}
}
