<?php
/**
 * Maneja las peticiones AJAX de Andreani en admin
 *
 * @package AndreaniPlugin
 */

defined( 'ABSPATH' ) || exit;

class Andreani_Ajax_Handler {

	private static $instance = null;

	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'wp_ajax_andreani_retry_order', array( $this, 'handle_retry_order' ) );
		add_action( 'wp_ajax_andreani_get_etiqueta', array( $this, 'handle_get_etiqueta' ) );
		add_action( 'wp_ajax_andreani_mark_shipped', array( $this, 'handle_mark_shipped' ) );
		add_action( 'wp_ajax_andreani_unmark_shipped', array( $this, 'handle_unmark_shipped' ) );
		add_action( 'wp_ajax_andreani_bulk_mark_shipped', array( $this, 'handle_bulk_mark_shipped' ) );
		add_action( 'wp_ajax_andreani_get_orders_for_bulk_shipped', array( $this, 'handle_get_orders_for_bulk_shipped' ) );
		add_action( 'wp_ajax_andreani_export_shipments', array( $this, 'handle_export_shipments' ) );
		add_action( 'wp_ajax_andreani_load_shipments_table', array( $this, 'handle_load_shipments_table' ) );
	}

	/**
	 * Reintentar alta de envio
	 */
	public function handle_retry_order() {
		check_ajax_referer( 'andreani_retry_order', 'nonce' );

		if ( ! $this->user_can_manage_orders() ) {
			wp_send_json_error( array(
				'message' => __( 'No tenes permisos para reintentar el envio.', 'andreani-shipping' ),
			), 403 );
		}

		$order_id = $this->get_order_id_from_request();
		if ( ! $order_id ) {
			wp_send_json_error( array(
				'message' => __( 'ID de orden invalido.', 'andreani-shipping' ),
			), 400 );
		}

		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			wp_send_json_error( array(
				'message' => __( 'Orden no encontrada.', 'andreani-shipping' ),
			), 404 );
		}

		$retry_count = (int) $order->get_meta( '_andreani_retry_count', true );
		$max_retries = 3;

		if ( $retry_count >= $max_retries ) {
			Andreani_Utils::andreani_log( "[ORDEN #{$order_id}] Reintento bloqueado - limite alcanzado ({$retry_count}/{$max_retries})", 'warning' );
			wp_send_json_error( array(
				'message' => sprintf(
					/* translators: %d: max retries allowed */
					__( 'Se alcanzó el limite de %d reintentos para esta orden.', 'andreani-shipping' ),
					$max_retries
				),
				'type' => 'warning',
			), 403 );
		}

		$current_attempt = $retry_count + 1;
		Andreani_Utils::andreani_log( "[ORDEN #{$order_id}] Reintentando alta de envio desde admin (intento {$current_attempt}/{$max_retries})", 'info' );

		$response = Andreani_Api_Manager::create_orden( $order_id );

		$order->update_meta_data( '_andreani_retry_count', $current_attempt );
		$order->save();

		if ( is_wp_error( $response ) ) {
			$remaining = $max_retries - $current_attempt;
			Andreani_Utils::andreani_log( "[ORDEN #{$order_id}] Reintento fallido: " . $response->get_error_message(), 'error' );
			wp_send_json_error( array(
				'message' => sprintf(
					/* translators: %d: remaining retries */
					__( 'Error al reintentar. Te quedan %d intentos.', 'andreani-shipping' ),
					$remaining
				),
				'type' => 'error',
			) );
		}

		Andreani_Utils::andreani_log( "[ORDEN #{$order_id}] Reintento exitoso", 'info' );
		wp_send_json_success( array(
			'message'  => __( 'Alta de envio reintentada correctamente.', 'andreani-shipping' ),
			'type'     => 'success',
			'row_html' => $this->get_row_html( $order_id ),
		) );
	}

	/**
	 * Obtener etiqueta PDF
	 */
	public function handle_get_etiqueta() {
		check_ajax_referer( 'andreani_get_etiqueta', 'nonce' );

		if ( ! $this->user_can_manage_orders() ) {
			wp_send_json_error( array(
				'message' => __( 'No tenes permisos para descargar la etiqueta.', 'andreani-shipping' ),
			), 403 );
		}

		$order_id = $this->get_order_id_from_request();
		if ( ! $order_id ) {
			wp_send_json_error( array(
				'message' => __( 'ID de orden invalido.', 'andreani-shipping' ),
			), 400 );
		}

		Andreani_Utils::andreani_log( "[ORDEN #{$order_id}] Solicitando etiqueta de envio", 'debug' );

		$response = Andreani_Api_Manager::get_etiqueta( $order_id );

		if ( is_wp_error( $response ) ) {
			Andreani_Utils::andreani_log( "[ORDEN #{$order_id}] Error al obtener etiqueta: " . $response->get_error_message(), 'error' );
			wp_send_json_error( array(
				'message' => sprintf(
					/* translators: %1$d: order ID, %2$s: error message */
					__( 'Error al obtener etiqueta para orden %1$d: %2$s', 'andreani-shipping' ),
					$order_id,
					$response->get_error_message()
				),
			), 500 );
		}

		if ( ! isset( $response['response']['pdf'] ) ) {
			Andreani_Utils::andreani_log( "[ORDEN #{$order_id}] Respuesta de etiqueta sin PDF", 'error' );
			wp_send_json_error( array(
				'message' => __( 'No se pudo obtener el PDF de la etiqueta.', 'andreani-shipping' ),
			), 500 );
		}

		$pdf_base64 = $response['response']['pdf'];
		$order      = wc_get_order( $order_id );
		$tracking   = $order ? $order->get_meta( '_order_andreani_tracking_number', true ) : '';

		$tracking_sanitized = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $tracking );
		if ( empty( $tracking_sanitized ) ) {
			$tracking_sanitized = 'sin-tracking';
		}

		$filename = sprintf( 'etiqueta-%d-%s.pdf', $order_id, $tracking_sanitized );

		Andreani_Utils::andreani_log( "[ORDEN #{$order_id}] Etiqueta generada - Tracking: {$tracking}", 'info' );

		wp_send_json_success( array(
			'pdf'      => $pdf_base64,
			'filename' => $filename,
		) );
	}

	/**
	 * Marcar envío como enviado o editar tracking (Pyme y Corpo)
	 */
	public function handle_mark_shipped() {
		check_ajax_referer( 'andreani_mark_shipped', 'nonce' );

		if ( ! $this->user_can_manage_orders() ) {
			wp_send_json_error( array(
				'message' => __( 'No tenés permisos para esta acción.', 'andreani-shipping' ),
			), 403 );
		}

		$order_id = $this->get_order_id_from_request();
		if ( ! $order_id ) {
			wp_send_json_error( array(
				'message' => __( 'ID de orden inválido.', 'andreani-shipping' ),
			), 400 );
		}

		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			wp_send_json_error( array(
				'message' => __( 'Orden no encontrada.', 'andreani-shipping' ),
			), 404 );
		}

		$client_type = $order->get_meta( '_order_andreani_client_type', true );
		if ( empty( $client_type ) ) {
			$client_type = Andreani_Api_Manager::get_client_type();
		}

		$created = (bool) $order->get_meta( '_order_andreani_created', true );
		if ( ! $created ) {
			wp_send_json_error( array(
				'message' => __( 'Esta acción solo está disponible para envíos generados.', 'andreani-shipping' ),
			), 400 );
		}

		$is_pyme       = 'pyme' === $client_type;
		$shipped_key   = $is_pyme ? '_andreani_pyme_shipped' : '_andreani_corpo_shipped';
		$date_key      = $is_pyme ? '_andreani_pyme_shipped_date' : '_andreani_corpo_shipped_date';
		$already_shipped = (bool) $order->get_meta( $shipped_key, true );

		$is_edit_mode   = isset( $_POST['edit_mode'] ) && 'true' === $_POST['edit_mode'];
		$unmark_shipped = isset( $_POST['unmark_shipped'] ) && 'true' === $_POST['unmark_shipped'];
		$tracking       = isset( $_POST['tracking_number'] ) ? sanitize_text_field( wp_unslash( $_POST['tracking_number'] ) ) : '';

		// Modo edición (solo Pyme)
		if ( $is_edit_mode && $is_pyme ) {
			if ( ! $already_shipped ) {
				wp_send_json_error( array(
					'message' => __( 'Este envío no está marcado como enviado.', 'andreani-shipping' ),
				), 400 );
			}

			if ( $unmark_shipped ) {
				$order->delete_meta_data( $shipped_key );
				$order->delete_meta_data( $date_key );
				$order->delete_meta_data( '_andreani_pyme_manual_tracking' );
				$order->save();

				Andreani_Utils::andreani_log( "[ORDEN #{$order_id}] Desmarcada como enviada ({$client_type})", 'info' );

				wp_send_json_success( array(
					'message' => __( 'Envío desmarcado correctamente.', 'andreani-shipping' ),
				) );
			}

			if ( ! empty( $tracking ) ) {
				$order->update_meta_data( '_andreani_pyme_manual_tracking', $tracking );
			} else {
				$order->delete_meta_data( '_andreani_pyme_manual_tracking' );
			}

			$order->save();

			Andreani_Utils::andreani_log( "[ORDEN #{$order_id}] Tracking editado ({$client_type})" . ( $tracking ? " - Nuevo: {$tracking}" : ' - Eliminado' ), 'info' );

			wp_send_json_success( array(
				'message'  => sprintf(
					/* translators: %s: order number */
					__( 'Pedido #%s: número de seguimiento actualizado.', 'andreani-shipping' ),
					$order->get_order_number()
				),
				'row_html' => $this->get_row_html( $order_id ),
			) );
		}

		// Marcar como enviado (Pyme y Corpo)
		if ( $already_shipped ) {
			wp_send_json_error( array(
				'message' => __( 'Este envío ya fue marcado como enviado.', 'andreani-shipping' ),
			), 400 );
		}

		$order->update_meta_data( $shipped_key, true );
		$order->update_meta_data( $date_key, gmdate( 'c' ) );

		if ( $is_pyme && ! empty( $tracking ) ) {
			$order->update_meta_data( '_andreani_pyme_manual_tracking', $tracking );
		}

		$order->save();

		$log_msg = "[ORDEN #{$order_id}] Marcada como enviada ({$client_type})";
		if ( $is_pyme && ! empty( $tracking ) ) {
			$log_msg .= " - Tracking: {$tracking}";
		}
		Andreani_Utils::andreani_log( $log_msg, 'info' );

		wp_send_json_success( array(
			'message'  => sprintf(
				/* translators: %s: order number */
				__( 'Pedido #%s marcado como enviado.', 'andreani-shipping' ),
				$order->get_order_number()
			),
			'row_html' => $this->get_row_html( $order_id ),
		) );
	}

	/**
	 * Volver envío a estado pendiente
	 */
	public function handle_unmark_shipped() {
		check_ajax_referer( 'andreani_unmark_shipped', 'nonce' );

		if ( ! $this->user_can_manage_orders() ) {
			wp_send_json_error( array(
				'message' => __( 'No tenés permisos para esta acción.', 'andreani-shipping' ),
			), 403 );
		}

		$order_id = $this->get_order_id_from_request();
		if ( ! $order_id ) {
			wp_send_json_error( array(
				'message' => __( 'ID de orden inválido.', 'andreani-shipping' ),
			), 400 );
		}

		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			wp_send_json_error( array(
				'message' => __( 'Orden no encontrada.', 'andreani-shipping' ),
			), 404 );
		}

		$client_type = $order->get_meta( '_order_andreani_client_type', true );
		if ( empty( $client_type ) ) {
			$client_type = Andreani_Api_Manager::get_client_type();
		}

		$is_pyme     = 'pyme' === $client_type;
		$shipped_key = $is_pyme ? '_andreani_pyme_shipped' : '_andreani_corpo_shipped';
		$date_key    = $is_pyme ? '_andreani_pyme_shipped_date' : '_andreani_corpo_shipped_date';

		$created = (bool) $order->get_meta( '_order_andreani_created', true );
		if ( ! $created ) {
			wp_send_json_error( array(
				'message' => __( 'Este envío no fue generado en Andreani.', 'andreani-shipping' ),
			), 400 );
		}

		$is_shipped = (bool) $order->get_meta( $shipped_key, true );
		if ( ! $is_shipped ) {
			wp_send_json_error( array(
				'message' => __( 'Este envío no está marcado como enviado.', 'andreani-shipping' ),
			), 400 );
		}

		$order->delete_meta_data( $shipped_key );
		$order->delete_meta_data( $date_key );

		if ( $is_pyme ) {
			$order->delete_meta_data( '_andreani_pyme_manual_tracking' );
		}

		$order->save();

		Andreani_Utils::andreani_log( "[ORDEN #{$order_id}] Desmarcada como enviada ({$client_type})", 'info' );

		wp_send_json_success( array(
			'message'  => sprintf(
				/* translators: %s: order number */
				__( 'Pedido #%s volvió a estado pendiente.', 'andreani-shipping' ),
				$order->get_order_number()
			),
			'row_html' => $this->get_row_html( $order_id ),
		) );
	}

	/**
	 * Verificar si el usuario puede gestionar pedidos
	 */
	private function user_can_manage_orders() {
		return current_user_can( 'edit_shop_orders' ) || current_user_can( 'manage_woocommerce' );
	}

	/**
	 * Obtener order_id desde request
	 */
	private function get_order_id_from_request() {
		return isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
	}

	/**
	 * Obtener HTML de fila para actualización parcial
	 */
	private function get_row_html( $order_id ) {
		$list_table = new Andreani_Shipments_List();
		return $list_table->get_row_html( $order_id );
	}

	/**
	 * Obtener órdenes elegibles para marcar como enviadas (Pyme y Corpo)
	 */
	public function handle_get_orders_for_bulk_shipped() {
		check_ajax_referer( 'andreani_bulk_shipped', 'nonce' );

		if ( ! $this->user_can_manage_orders() ) {
			wp_send_json_error( array(
				'message' => __( 'No tenés permisos para esta acción.', 'andreani-shipping' ),
			), 403 );
		}

		$order_ids = isset( $_POST['order_ids'] ) ? array_map( 'absint', (array) $_POST['order_ids'] ) : array();

		if ( empty( $order_ids ) ) {
			wp_send_json_error( array(
				'message' => __( 'No se seleccionaron órdenes.', 'andreani-shipping' ),
			), 400 );
		}

		$eligible_orders = array();
		$has_pyme = false;

		foreach ( $order_ids as $order_id ) {
			$order = wc_get_order( $order_id );
			if ( ! $order ) {
				continue;
			}

			$client_type = $order->get_meta( '_order_andreani_client_type', true );
			if ( empty( $client_type ) ) {
				$client_type = Andreani_Api_Manager::get_client_type();
			}

			$created = (bool) $order->get_meta( '_order_andreani_created', true );
			if ( ! $created ) {
				continue;
			}

			$is_pyme  = 'pyme' === $client_type;
			$shipped  = $is_pyme
				? (bool) $order->get_meta( '_andreani_pyme_shipped', true )
				: (bool) $order->get_meta( '_andreani_corpo_shipped', true );

			if ( $shipped ) {
				continue;
			}

			if ( $is_pyme ) {
				$has_pyme = true;
			}

			// Obtener ID de Andreani según tipo
			$andreani_id = '';
			if ( $is_pyme ) {
				$andreani_id = $order->get_meta( '_order_andreani_pedido_id', true );
			} else {
				$andreani_id = $order->get_meta( '_order_andreani_tracking_number', true );
			}

			$eligible_orders[] = array(
				'order_id'     => $order_id,
				'order_number' => $order->get_order_number(),
				'client_type'  => $client_type,
				'andreani_id'  => $andreani_id,
			);
		}

		if ( empty( $eligible_orders ) ) {
			wp_send_json_success( array(
				'orders'   => array(),
				'has_pyme' => false,
				'message'  => __( 'Las órdenes seleccionadas ya están marcadas como enviadas. Usá el botón de editar seguimiento en cada orden para modificar el tracking.', 'andreani-shipping' ),
			) );
		}

		wp_send_json_success( array(
			'orders'   => $eligible_orders,
			'has_pyme' => $has_pyme,
		) );
	}

	/**
	 * Marcar órdenes como enviadas masivamente (Pyme y Corpo)
	 */
	public function handle_bulk_mark_shipped() {
		check_ajax_referer( 'andreani_bulk_shipped', 'nonce' );

		if ( ! $this->user_can_manage_orders() ) {
			wp_send_json_error( array(
				'message' => __( 'No tenés permisos para esta acción.', 'andreani-shipping' ),
			), 403 );
		}

		$orders_data = isset( $_POST['orders_data'] ) ? $_POST['orders_data'] : array();

		if ( empty( $orders_data ) || ! is_array( $orders_data ) ) {
			wp_send_json_error( array(
				'message' => __( 'No se recibieron datos.', 'andreani-shipping' ),
			), 400 );
		}

		$updated = 0;
		$with_tracking = 0;
		$errors = array();
		$updated_ids = array();

		foreach ( $orders_data as $item ) {
			$order_id = isset( $item['order_id'] ) ? absint( $item['order_id'] ) : 0;
			$tracking = isset( $item['tracking'] ) ? sanitize_text_field( wp_unslash( $item['tracking'] ) ) : '';

			if ( ! $order_id ) {
				continue;
			}

			$order = wc_get_order( $order_id );
			if ( ! $order ) {
				$errors[] = sprintf( __( 'Orden #%d no encontrada.', 'andreani-shipping' ), $order_id );
				continue;
			}

			$client_type = $order->get_meta( '_order_andreani_client_type', true );
			if ( empty( $client_type ) ) {
				$client_type = Andreani_Api_Manager::get_client_type();
			}

			$created = (bool) $order->get_meta( '_order_andreani_created', true );
			if ( ! $created ) {
				$errors[] = sprintf( __( 'Orden #%d no es elegible.', 'andreani-shipping' ), $order_id );
				continue;
			}

			$is_pyme = 'pyme' === $client_type;

			if ( $is_pyme && ! empty( $tracking ) ) {
				$order->update_meta_data( '_andreani_pyme_manual_tracking', $tracking );
				$with_tracking++;
			}

			$shipped_key = $is_pyme ? '_andreani_pyme_shipped' : '_andreani_corpo_shipped';
			$date_key    = $is_pyme ? '_andreani_pyme_shipped_date' : '_andreani_corpo_shipped_date';

			$order->update_meta_data( $shipped_key, true );
			$order->update_meta_data( $date_key, gmdate( 'c' ) );
			$order->save();

			$log_msg = "[ORDEN #{$order_id}] Marcada como enviada masivamente ({$client_type})";
			if ( $is_pyme && ! empty( $tracking ) ) {
				$log_msg .= " - Tracking: {$tracking}";
			}
			Andreani_Utils::andreani_log( $log_msg, 'info' );

			$updated_ids[] = $order_id;
			$updated++;
		}

		if ( $updated === 0 && ! empty( $errors ) ) {
			wp_send_json_error( array(
				'message' => implode( ' ', $errors ),
			) );
		}

		$message = sprintf(
			/* translators: %d: number of orders updated */
			_n(
				'%d orden marcada como enviada.',
				'%d órdenes marcadas como enviadas.',
				$updated,
				'andreani-shipping'
			),
			$updated
		);

		if ( $with_tracking > 0 ) {
			$message .= ' ' . sprintf(
				/* translators: %d: number of orders with tracking */
				_n(
					'(%d con número de seguimiento)',
					'(%d con número de seguimiento)',
					$with_tracking,
					'andreani-shipping'
				),
				$with_tracking
			);
		}

		$rows_html = array();
		foreach ( $updated_ids as $uid ) {
			$rows_html[ $uid ] = $this->get_row_html( $uid );
		}

		wp_send_json_success( array(
			'message'       => $message,
			'updated'       => $updated,
			'with_tracking' => $with_tracking,
			'rows_html'     => $rows_html,
		) );
	}

	/**
	 * Exportar envíos a Excel (CSV)
	 */
	public function handle_export_shipments() {
		check_ajax_referer( 'andreani_export_shipments', 'nonce' );

		if ( ! $this->user_can_manage_orders() ) {
			wp_send_json_error( array(
				'message' => __( 'No tenés permisos para exportar.', 'andreani-shipping' ),
			), 403 );
		}

		$client_type_filter   = isset( $_POST['client_type'] ) ? sanitize_text_field( wp_unslash( $_POST['client_type'] ) ) : '';
		$andreani_status_filter = isset( $_POST['andreani_status'] ) ? sanitize_text_field( wp_unslash( $_POST['andreani_status'] ) ) : '';
		$search               = isset( $_POST['search'] ) ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '';

		$orders_args = array(
			'type'            => 'shop_order',
			'limit'           => -1,
			'orderby'         => 'date',
			'order'           => 'DESC',
			'shipping_method' => ANDREANI_SHIPPING_METHOD_ID,
		);

		if ( ! empty( $search ) ) {
			if ( is_numeric( $search ) ) {
				$orders_args['id'] = absint( $search );
			} else {
				$orders_args['meta_query'] = array(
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

		$orders = wc_get_orders( $orders_args );

		$rows = array();

		foreach ( $orders as $order ) {
			$row = $this->build_export_row( $order );

			if ( ! empty( $client_type_filter ) && $row['client_type'] !== $client_type_filter ) {
				continue;
			}
			if ( ! empty( $andreani_status_filter ) && $row['andreani_status'] !== $andreani_status_filter ) {
				continue;
			}

			$rows[] = $row;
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

	/**
	 * Construir fila de exportación desde orden
	 */
	private function build_export_row( $order ) {
		$order_id        = $order->get_id();
		$created         = (bool) $order->get_meta( '_order_andreani_created', true );
		$client_type     = $order->get_meta( '_order_andreani_client_type', true );
		$tracking        = $order->get_meta( '_order_andreani_tracking_number', true );
		$pedido_id       = $order->get_meta( '_order_andreani_pedido_id', true );
		$delivery_mode   = $order->get_meta( '_order_andreani_delivery_mode', true );
		$pyme_shipped    = (bool) $order->get_meta( '_andreani_pyme_shipped', true );
		$corpo_shipped   = (bool) $order->get_meta( '_andreani_corpo_shipped', true );
		$manual_tracking = $order->get_meta( '_andreani_pyme_manual_tracking', true );

		if ( empty( $client_type ) ) {
			$client_type = Andreani_Api_Manager::get_client_type();
		}

		if ( empty( $delivery_mode ) ) {
			$shipping_method = $order->get_meta( '_chosen_shipping', true );
			if ( ! empty( $shipping_method ) ) {
				$prefix        = 'corporativo' === $client_type ? 'andreani_corporativo_' : 'andreani_pyme_';
				$delivery_mode = Andreani_Api_Utils::get_delivery_mode_from_shipping_method( $shipping_method, $prefix );
			}
		}

		$is_pyme  = 'pyme' === $client_type;
		$is_corpo = 'corporativo' === $client_type;
		$shipped  = $is_pyme ? $pyme_shipped : $corpo_shipped;

		if ( $created && $shipped ) {
			$status = 'shipped';
			$status_label = __( 'Enviado', 'andreani-shipping' );
		} elseif ( $created ) {
			$status = 'success';
			$status_label = __( 'Generado', 'andreani-shipping' );
		} else {
			$status = 'error';
			$status_label = __( 'Error', 'andreani-shipping' );
		}

		$andreani_pedido_id = '';
		if ( $is_pyme && ! empty( $pedido_id ) ) {
			$andreani_pedido_id = '#' . $order->get_order_number() . '-' . $pedido_id;
		}

		$display_tracking = $is_corpo ? $tracking : $manual_tracking;

		$product_names = array();
		foreach ( $order->get_items() as $item ) {
			$product_names[] = $item->get_quantity() . '× ' . $item->get_name();
		}

		return array(
			'order_number'       => $order->get_order_number(),
			'customer_name'      => $order->get_formatted_billing_full_name(),
			'dni'                => $order->get_meta( '_billing_dni', true ),
			'shipping_address'   => $order->get_shipping_address_1(),
			'shipping_city'      => $order->get_shipping_city(),
			'shipping_state'     => $order->get_shipping_state(),
			'shipping_postcode'  => $order->get_shipping_postcode(),
			'products'           => implode( ' | ', $product_names ),
			'client_type'        => $client_type,
			'client_type_label'  => 'corporativo' === $client_type ? 'Corpo' : 'Pyme',
			'delivery_mode'      => ucfirst( $delivery_mode ),
			'andreani_status'    => $status,
			'status_label'       => $status_label,
			'andreani_pedido_id' => $andreani_pedido_id,
			'display_tracking'   => $display_tracking,
			'date_created'       => $order->get_date_created() ? $order->get_date_created()->date( 'd/m/Y H:i' ) : '',
			'order_total'        => $order->get_total(),
		);
	}

	/**
	 * Generar CSV desde filas
	 */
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

		// BOM UTF-8 para Excel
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

	/**
	 * Cargar tabla de envíos via AJAX
	 */
	public function handle_load_shipments_table() {
		check_ajax_referer( 'andreani_load_shipments', 'nonce' );

		if ( ! $this->user_can_manage_orders() ) {
			wp_send_json_error( array(
				'message' => __( 'No tenés permisos para ver los envíos.', 'andreani-shipping' ),
			), 403 );
		}

		$_REQUEST['paged']           = isset( $_POST['paged'] ) ? absint( $_POST['paged'] ) : 1;
		$_REQUEST['orderby']         = isset( $_POST['orderby'] ) ? sanitize_text_field( wp_unslash( $_POST['orderby'] ) ) : '';
		$_REQUEST['order']           = isset( $_POST['order'] ) ? sanitize_text_field( wp_unslash( $_POST['order'] ) ) : '';
		$_REQUEST['client_type']     = isset( $_POST['client_type'] ) ? sanitize_text_field( wp_unslash( $_POST['client_type'] ) ) : '';
		$_REQUEST['andreani_status'] = isset( $_POST['andreani_status'] ) ? sanitize_text_field( wp_unslash( $_POST['andreani_status'] ) ) : '';
		$_REQUEST['s']               = isset( $_POST['s'] ) ? sanitize_text_field( wp_unslash( $_POST['s'] ) ) : '';

		$list_table = new Andreani_Shipments_List();
		$list_table->prepare_items();

		ob_start();
		$list_table->display();
		$table_html = ob_get_clean();

		wp_send_json_success( array(
			'html'        => $table_html,
			'total_items' => $list_table->get_pagination_arg( 'total_items' ),
			'total_pages' => $list_table->get_pagination_arg( 'total_pages' ),
		) );
	}
}
