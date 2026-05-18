<?php
/**
 * @package Andreani_Shipping
 */

defined( 'ABSPATH' ) || exit;

class Andreani_Bulk_Operations {
	use Andreani_Ajax_Helpers_Trait;

	private static $instance = null;

	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'wp_ajax_andreani_bulk_mark_shipped', array( $this, 'handle_bulk_mark_shipped' ) );
		add_action( 'wp_ajax_andreani_get_orders_for_bulk_shipped', array( $this, 'handle_get_orders_for_bulk_shipped' ) );
	}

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
		$has_pyme        = false;

		foreach ( $order_ids as $order_id ) {
			$order = wc_get_order( $order_id );
			if ( ! $order ) {
				continue;
			}

			$type_info = $this->resolve_type_info( $order );

			$created = (bool) $order->get_meta( '_order_andreani_created', true );
			if ( ! $created ) {
				continue;
			}

			if ( (bool) $order->get_meta( $type_info->shipped_meta_key(), true ) ) {
				continue;
			}

			if ( $type_info->supports_manual_tracking() ) {
				$has_pyme = true;
			}

			$andreani_id = $order->get_meta( $type_info->tracking_meta_key(), true );

			$eligible_orders[] = array(
				'order_id'     => $order_id,
				'order_number' => $order->get_order_number(),
				'client_type'  => $type_info->id(),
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

	public function handle_bulk_mark_shipped() {
		check_ajax_referer( 'andreani_bulk_shipped', 'nonce' );

		if ( ! $this->user_can_manage_orders() ) {
			wp_send_json_error( array(
				'message' => __( 'No tenés permisos para esta acción.', 'andreani-shipping' ),
			), 403 );
		}

		$orders_data = isset( $_POST['orders_data'] ) ? (array) wp_unslash( $_POST['orders_data'] ) : array();

		if ( empty( $orders_data ) || ! is_array( $orders_data ) ) {
			wp_send_json_error( array(
				'message' => __( 'No se recibieron datos.', 'andreani-shipping' ),
			), 400 );
		}

		$updated       = 0;
		$with_tracking = 0;
		$errors        = array();
		$updated_ids   = array();

		foreach ( $orders_data as $item ) {
			$order_id = isset( $item['order_id'] ) ? absint( $item['order_id'] ) : 0;
			$tracking = isset( $item['tracking'] ) ? sanitize_text_field( wp_unslash( $item['tracking'] ) ) : '';

			if ( ! $order_id ) {
				continue;
			}

			$order = wc_get_order( $order_id );
			if ( ! $order ) {
				/* translators: %d: order ID */
				$errors[] = sprintf( __( 'Orden #%d no encontrada.', 'andreani-shipping' ), $order_id );
				continue;
			}

			$type_info = $this->resolve_type_info( $order );

			$created = (bool) $order->get_meta( '_order_andreani_created', true );
			if ( ! $created ) {
				/* translators: %d: order ID */
				$errors[] = sprintf( __( 'Orden #%d no es elegible.', 'andreani-shipping' ), $order_id );
				continue;
			}

			$manual_key = $type_info->manual_tracking_meta_key();
			if ( $type_info->supports_manual_tracking() && $manual_key && ! empty( $tracking ) ) {
				$order->update_meta_data( $manual_key, $tracking );
				$with_tracking++;
			}

			$order->update_meta_data( $type_info->shipped_meta_key(), true );
			$order->update_meta_data( $type_info->shipped_date_meta_key(), gmdate( 'c' ) );
			$order->save();

			$log_msg = "[ORDEN #{$order_id}] Marcada como enviada masivamente ({$type_info->id()})";
			if ( $type_info->supports_manual_tracking() && ! empty( $tracking ) ) {
				$log_msg .= " - Tracking: {$tracking}";
			}
			Andreani_Utils::andreani_log( $log_msg, 'info' );

			$updated_ids[] = $order_id;
			$updated++;
		}

		if ( 0 === $updated && ! empty( $errors ) ) {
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
}
