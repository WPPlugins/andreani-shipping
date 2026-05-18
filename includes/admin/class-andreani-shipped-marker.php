<?php
/**
 * @package Andreani_Shipping
 */

defined( 'ABSPATH' ) || exit;

class Andreani_Shipped_Marker {
	use Andreani_Ajax_Helpers_Trait;

	private static $instance = null;

	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'wp_ajax_andreani_mark_shipped', array( $this, 'handle_mark_shipped' ) );
		add_action( 'wp_ajax_andreani_unmark_shipped', array( $this, 'handle_unmark_shipped' ) );
	}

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

		$type_info = $this->resolve_type_info( $order );

		$created = (bool) $order->get_meta( '_order_andreani_created', true );
		if ( ! $created ) {
			wp_send_json_error( array(
				'message' => __( 'Esta acción solo está disponible para envíos generados.', 'andreani-shipping' ),
			), 400 );
		}

		$shipped_key         = $type_info->shipped_meta_key();
		$date_key            = $type_info->shipped_date_meta_key();
		$manual_tracking_key = $type_info->manual_tracking_meta_key();
		$supports_manual     = $type_info->supports_manual_tracking();
		$already_shipped     = (bool) $order->get_meta( $shipped_key, true );

		$is_edit_mode   = isset( $_POST['edit_mode'] ) && 'true' === sanitize_text_field( wp_unslash( $_POST['edit_mode'] ) );
		$unmark_shipped = isset( $_POST['unmark_shipped'] ) && 'true' === sanitize_text_field( wp_unslash( $_POST['unmark_shipped'] ) );
		$tracking       = isset( $_POST['tracking_number'] ) ? sanitize_text_field( wp_unslash( $_POST['tracking_number'] ) ) : '';

		if ( $is_edit_mode && $supports_manual ) {
			if ( ! $already_shipped ) {
				wp_send_json_error( array(
					'message' => __( 'Este envío no está marcado como enviado.', 'andreani-shipping' ),
				), 400 );
			}

			if ( $unmark_shipped ) {
				$order->delete_meta_data( $shipped_key );
				$order->delete_meta_data( $date_key );
				if ( $manual_tracking_key ) {
					$order->delete_meta_data( $manual_tracking_key );
				}
				$order->save();

				Andreani_Utils::andreani_log( "[ORDEN #{$order_id}] Desmarcada como enviada ({$type_info->id()})", 'info' );

				wp_send_json_success( array(
					'message' => __( 'Envío desmarcado correctamente.', 'andreani-shipping' ),
				) );
			}

			if ( $manual_tracking_key ) {
				if ( ! empty( $tracking ) ) {
					$order->update_meta_data( $manual_tracking_key, $tracking );
				} else {
					$order->delete_meta_data( $manual_tracking_key );
				}
			}

			$order->save();

			Andreani_Utils::andreani_log( "[ORDEN #{$order_id}] Tracking editado ({$type_info->id()})" . ( $tracking ? " - Nuevo: {$tracking}" : ' - Eliminado' ), 'info' );

			wp_send_json_success( array(
				'message'  => sprintf(
					/* translators: %s: order number */
					__( 'Pedido #%s: número de seguimiento actualizado.', 'andreani-shipping' ),
					$order->get_order_number()
				),
				'row_html' => $this->get_row_html( $order_id ),
			) );
		}

		if ( $already_shipped ) {
			wp_send_json_error( array(
				'message' => __( 'Este envío ya fue marcado como enviado.', 'andreani-shipping' ),
			), 400 );
		}

		$order->update_meta_data( $shipped_key, true );
		$order->update_meta_data( $date_key, gmdate( 'c' ) );

		if ( $supports_manual && $manual_tracking_key && ! empty( $tracking ) ) {
			$order->update_meta_data( $manual_tracking_key, $tracking );
		}

		$order->save();

		$log_msg = "[ORDEN #{$order_id}] Marcada como enviada ({$type_info->id()})";
		if ( $supports_manual && ! empty( $tracking ) ) {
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

		$type_info   = $this->resolve_type_info( $order );
		$shipped_key = $type_info->shipped_meta_key();
		$date_key    = $type_info->shipped_date_meta_key();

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

		$manual_key = $type_info->manual_tracking_meta_key();
		if ( $manual_key ) {
			$order->delete_meta_data( $manual_key );
		}

		$order->save();

		Andreani_Utils::andreani_log( "[ORDEN #{$order_id}] Desmarcada como enviada ({$type_info->id()})", 'info' );

		wp_send_json_success( array(
			'message'  => sprintf(
				/* translators: %s: order number */
				__( 'Pedido #%s volvió a estado pendiente.', 'andreani-shipping' ),
				$order->get_order_number()
			),
			'row_html' => $this->get_row_html( $order_id ),
		) );
	}
}
