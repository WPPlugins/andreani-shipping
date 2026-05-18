<?php
/**
 * @package Andreani_Shipping
 */

defined( 'ABSPATH' ) || exit;

class Andreani_Shipment_Exporter {
	use Andreani_Ajax_Helpers_Trait;

	private static $instance = null;

	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'wp_ajax_andreani_export_shipments', array( $this, 'handle_export_shipments' ) );
	}

	public function handle_export_shipments() {
		check_ajax_referer( 'andreani_export_shipments', 'nonce' );

		if ( ! $this->user_can_manage_orders() ) {
			wp_send_json_error( array(
				'message' => __( 'No tenés permisos para exportar.', 'andreani-shipping' ),
			), 403 );
		}

		$client_type_filter     = isset( $_POST['client_type'] ) ? sanitize_text_field( wp_unslash( $_POST['client_type'] ) ) : '';
		$andreani_status_filter = isset( $_POST['andreani_status'] ) ? sanitize_text_field( wp_unslash( $_POST['andreani_status'] ) ) : '';
		$search                 = isset( $_POST['search'] ) ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '';

		$orders_args = array(
			'type'            => 'shop_order',
			'limit'           => 5000,
			'orderby'         => 'date',
			'order'           => 'DESC',
			'shipping_method' => ANDREANI_SHIPPING_METHOD_ID,
		);

		$meta_conditions = array();

		if ( ! empty( $search ) ) {
			if ( is_numeric( $search ) ) {
				$orders_args['id'] = absint( $search );
			} else {
				$meta_conditions[] = array(
					'relation' => 'OR',
					array(
						'key'     => '_order_andreani_tracking_number',
						'value'   => $search,
						'compare' => 'LIKE',
					),
					array(
						'key'     => '_billing_last_name',
						'value'   => $search,
						'compare' => 'LIKE',
					),
					array(
						'key'     => '_order_andreani_pedido_id',
						'value'   => $search,
						'compare' => 'LIKE',
					),
				);
			}
		}

		$filter_conditions = Andreani_Shipments_List::build_filter_meta_query( $client_type_filter, $andreani_status_filter );
		foreach ( $filter_conditions as $condition ) {
			$meta_conditions[] = $condition;
		}

		if ( 1 === count( $meta_conditions ) ) {
			$orders_args['meta_query'] = $meta_conditions[0];
		} elseif ( count( $meta_conditions ) > 1 ) {
			$orders_args['meta_query'] = array_merge(
				array( 'relation' => 'AND' ),
				$meta_conditions
			);
		}

		$orders = wc_get_orders( $orders_args );

		$rows = array();
		foreach ( $orders as $order ) {
			$rows[] = $this->build_export_row( $order );
		}

		if ( empty( $rows ) ) {
			wp_send_json_error( array(
				'message' => __( 'No hay envíos para exportar.', 'andreani-shipping' ),
			), 400 );
		}

		$csv = $this->generate_csv( $rows );

		wp_send_json_success( array(
			'csv'      => $csv,
			'filename' => 'andreani-envios-' . gmdate( 'Y-m-d' ) . '.csv',
			'count'    => count( $rows ),
		) );
	}

	private function build_export_row( $order ) {
		$data = Andreani_Shipments_List::get_order_shipment_data( $order );

		if ( 'shipped' === $data['andreani_status'] ) {
			$status_label = __( 'Enviado', 'andreani-shipping' );
		} elseif ( 'success' === $data['andreani_status'] ) {
			$status_label = __( 'Generado', 'andreani-shipping' );
		} else {
			$status_label = __( 'Error', 'andreani-shipping' );
		}

		$andreani_pedido_id = (string) $order->get_meta( '_order_andreani_numero_interno', true );
		if ( '' === $andreani_pedido_id && $data['is_pyme'] && ! empty( $data['pedido_id'] ) ) {
			$andreani_pedido_id = '#' . $data['order_number'] . '-' . $data['pedido_id'];
		}

		$product_names = array();
		foreach ( $order->get_items() as $item ) {
			$product_names[] = $item->get_quantity() . '× ' . $item->get_name();
		}

		$type_info = Andreani_Client_Type::from_id( $data['client_type'] );

		return array(
			'order_number'       => $data['order_number'],
			'customer_name'      => $order->get_formatted_billing_full_name(),
			'dni'                => $order->get_meta( '_billing_dni', true ),
			'shipping_address'   => $order->get_shipping_address_1(),
			'shipping_city'      => $order->get_shipping_city(),
			'shipping_state'     => $order->get_shipping_state(),
			'shipping_postcode'  => $order->get_shipping_postcode(),
			'products'           => implode( ' | ', $product_names ),
			'client_type'        => $data['client_type'],
			'client_type_label'  => $type_info ? $type_info->short_label() : 'Pyme',
			'delivery_mode'      => ucfirst( $data['delivery_mode'] ),
			'andreani_status'    => $data['andreani_status'],
			'status_label'       => $status_label,
			'andreani_pedido_id' => $andreani_pedido_id,
			'display_tracking'   => $data['display_tracking'],
			'date_created'       => $order->get_date_created() ? $order->get_date_created()->date( 'd/m/Y H:i' ) : '',
			'order_total'        => $order->get_total(),
		);
	}

	private function generate_csv( $rows ) {
		$headers = array(
			__( 'Pedido', 'andreani-shipping' ),
			__( 'Cliente', 'andreani-shipping' ),
			__( 'DNI', 'andreani-shipping' ),
			__( 'Dirección', 'andreani-shipping' ),
			__( 'Ciudad', 'andreani-shipping' ),
			__( 'Provincia', 'andreani-shipping' ),
			__( 'CP', 'andreani-shipping' ),
			__( 'Productos', 'andreani-shipping' ),
			__( 'Tipo', 'andreani-shipping' ),
			__( 'Servicio', 'andreani-shipping' ),
			__( 'Estado', 'andreani-shipping' ),
			__( 'ID Orden', 'andreani-shipping' ),
			__( 'Nro Seguimiento', 'andreani-shipping' ),
			__( 'Fecha', 'andreani-shipping' ),
			__( 'Total', 'andreani-shipping' ),
		);

		$output = fopen( 'php://temp', 'r+' );

		fwrite( $output, "\xEF\xBB\xBF" );

		fputcsv( $output, $headers, ';' );

		foreach ( $rows as $row ) {
			$csv_row = array(
				$row['order_number'],
				$row['customer_name'],
				$row['dni'],
				$row['shipping_address'],
				$row['shipping_city'],
				$row['shipping_state'],
				$row['shipping_postcode'],
				$row['products'],
				$row['client_type_label'],
				$row['delivery_mode'],
				$row['status_label'],
				$row['andreani_pedido_id'],
				$row['display_tracking'],
				$row['date_created'],
				number_format( (float) $row['order_total'], 2, ',', '.' ),
			);
			fputcsv( $output, $csv_row, ';' );
		}

		rewind( $output );
		$csv = stream_get_contents( $output );
		fclose( $output );

		return $csv;
	}
}
