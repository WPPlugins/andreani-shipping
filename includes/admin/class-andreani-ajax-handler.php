<?php
defined( 'ABSPATH' ) || exit;

require_once ANDREANI_PLUGIN_DIR . 'includes/admin/trait-andreani-ajax-helpers.php';
require_once ANDREANI_PLUGIN_DIR . 'includes/admin/class-andreani-shipped-marker.php';
require_once ANDREANI_PLUGIN_DIR . 'includes/admin/class-andreani-bulk-operations.php';
require_once ANDREANI_PLUGIN_DIR . 'includes/admin/class-andreani-shipment-exporter.php';

class Andreani_Ajax_Handler {
	use Andreani_Ajax_Helpers_Trait;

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
		add_action( 'wp_ajax_andreani_load_shipments_table', array( $this, 'handle_load_shipments_table' ) );
		add_action( 'wp_ajax_andreani_update_recipient_and_retry', array( $this, 'handle_update_recipient_and_retry' ) );

		Andreani_Shipped_Marker::get_instance();
		Andreani_Bulk_Operations::get_instance();
		Andreani_Shipment_Exporter::get_instance();
	}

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

		$retry_count     = (int) $order->get_meta( '_andreani_retry_count', true );
		$current_attempt = $retry_count + 1;
		Andreani_Utils::andreani_log( "[ORDEN #{$order_id}] Reintentando alta de envio desde admin (intento {$current_attempt})", 'info' );

		$this->fix_shipping_method_prefix( $order );

		$response = Andreani_Api_Manager::create_orden( $order_id );

		$order->update_meta_data( '_andreani_retry_count', $current_attempt );

		if ( is_wp_error( $response ) ) {
			$order->update_meta_data( '_andreani_last_error', $response->get_error_message() );
			$order->save();
			Andreani_Utils::andreani_log( "[ORDEN #{$order_id}] Reintento fallido: " . $response->get_error_message(), 'error' );
			wp_send_json_error( array(
				'message' => __( 'Error al reintentar el envío.', 'andreani-shipping' ),
				'type'    => 'error',
			) );
		}

		$order->save();

		Andreani_Utils::andreani_log( "[ORDEN #{$order_id}] Reintento exitoso", 'info' );
		wp_send_json_success( array(
			'message'  => __( 'Alta de envio reintentada correctamente.', 'andreani-shipping' ),
			'type'     => 'success',
			'row_html' => $this->get_row_html( $order_id ),
		) );
	}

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

	public function handle_update_recipient_and_retry() {
		check_ajax_referer( 'andreani_update_recipient_and_retry', 'nonce' );

		if ( ! $this->user_can_manage_orders() ) {
			wp_send_json_error( array(
				'message' => __( 'No tenes permisos para editar el envío.', 'andreani-shipping' ),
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

		if ( $order->get_meta( '_order_andreani_created', true ) ) {
			wp_send_json_error( array(
				'message' => __( 'El envío ya fue generado en Andreani. No se puede editar.', 'andreani-shipping' ),
			), 409 );
		}

		$phone = isset( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( $_POST['phone'] ) ) : '';
		$dni   = isset( $_POST['dni'] )   ? sanitize_text_field( wp_unslash( $_POST['dni'] ) )   : '';

		$errors = $this->validate_recipient_input( $phone, $dni );
		if ( ! empty( $errors ) ) {
			wp_send_json_error( array(
				'message' => __( 'Datos inválidos.', 'andreani-shipping' ),
				'errors'  => $errors,
			), 422 );
		}

		$order->set_billing_phone( $phone );
		if ( method_exists( $order, 'set_shipping_phone' ) ) {
			$order->set_shipping_phone( $phone );
		}
		if ( '' !== $dni ) {
			$order->update_meta_data( '_billing_dni', $dni );
		}
		$order->save();

		Andreani_Utils::andreani_log( "[ORDEN #{$order_id}] Destinatario actualizado por admin (phone={$phone}, dni={$dni}), reintentando alta", 'info' );

		$this->fix_shipping_method_prefix( $order );

		$retry_count     = (int) $order->get_meta( '_andreani_retry_count', true );
		$current_attempt = $retry_count + 1;
		$order->update_meta_data( '_andreani_retry_count', $current_attempt );

		Andreani_Utils::andreani_log( "[ORDEN #{$order_id}] Llamando Andreani_Api_Manager::create_orden (intento {$current_attempt})", 'info' );
		$response = Andreani_Api_Manager::create_orden( $order_id );
		Andreani_Utils::andreani_log( "[ORDEN #{$order_id}] create_orden retornó: " . ( is_wp_error( $response ) ? 'WP_Error: ' . $response->get_error_message() : 'OK' ), 'info' );

		if ( is_wp_error( $response ) ) {
			$order->save();
			wp_send_json_error( array(
				'message'  => $response->get_error_message(),
				'type'     => 'error',
				'row_html' => $this->get_row_html( $order_id ),
			) );
		}

		$order->save();

		wp_send_json_success( array(
			'message'  => __( 'Datos actualizados y envío generado correctamente.', 'andreani-shipping' ),
			'type'     => 'success',
			'row_html' => $this->get_row_html( $order_id ),
		) );
	}

	private function validate_recipient_input( $phone, $dni ) {
		$errors = array();

		if ( '' === $phone ) {
			$errors['phone'] = __( 'El teléfono es obligatorio.', 'andreani-shipping' );
		} else {
			$phone_digits = preg_replace( '/\D/', '', $phone );
			if ( strlen( $phone_digits ) < 8 ) {
				$errors['phone'] = __( 'El teléfono debe tener al menos 8 dígitos.', 'andreani-shipping' );
			}
		}
		if ( '' === $dni ) {
			$errors['dni'] = __( 'El DNI/CUIT es obligatorio.', 'andreani-shipping' );
		} else {
			$dni_digits = preg_replace( '/\D/', '', $dni );
			if ( strlen( $dni_digits ) < 7 || strlen( $dni_digits ) > 11 ) {
				$errors['dni'] = __( 'El DNI/CUIT debe tener entre 7 y 11 dígitos.', 'andreani-shipping' );
			}
		}

		return $errors;
	}

	public function handle_load_shipments_table() {
		check_ajax_referer( 'andreani_load_shipments', 'nonce' );

		if ( ! $this->user_can_manage_orders() ) {
			wp_send_json_error( array(
				'message' => __( 'No tenés permisos para ver los envíos.', 'andreani-shipping' ),
			), 403 );
		}

		Andreani_Shipments_List::apply_ajax_request_args( $_POST );

		$list_table = new Andreani_Shipments_List();
		$list_table->prepare_items();

		ob_start();
		$list_table->display();
		$table_html = ob_get_clean();

		$table_html = $list_table->get_api_failure_notice_html()
			. $list_table->get_fallback_notice_html()
			. $table_html;

		wp_send_json_success( array(
			'html'        => $table_html,
			'total_items' => $list_table->get_pagination_arg( 'total_items' ),
			'total_pages' => $list_table->get_pagination_arg( 'total_pages' ),
		) );
	}
}
