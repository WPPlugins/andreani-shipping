<?php
/**
 * Metabox de Andreani en la pagina de pedido
 *
 * @package AndreaniPlugin
 */

defined( 'ABSPATH' ) || exit;

class Andreani_Order_Metabox {

	private static $instance = null;

	const METABOX_ID = 'andreani-shipping-metabox';

	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'add_meta_boxes', array( $this, 'register_metabox' ), 10, 2 );
	}

	public function register_metabox( $post_type, $post_or_order ) {
		$order = $this->get_order_from_context( $post_type, $post_or_order );

		if ( ! $order || ! $this->order_has_andreani_shipping( $order ) ) {
			return;
		}

		$screen = $this->get_order_screen();

		$logo_url = ANDREANI_PLUGIN_URL . 'includes/assets/img/andreani.png';
		$title    = sprintf(
			'<img src="%s" alt="Andreani" style="height:16px;vertical-align:middle;">',
			esc_url( $logo_url )
		);

		add_meta_box(
			self::METABOX_ID,
			$title,
			array( $this, 'render_metabox' ),
			$screen,
			'side',
			'high'
		);
	}

	/**
	 * Obtener orden desde contexto (compatible HPOS)
	 */
	private function get_order_from_context( $post_type, $post_or_order ) {
		if ( $post_or_order instanceof WC_Order ) {
			return $post_or_order;
		}

		if ( 'shop_order' === $post_type && $post_or_order instanceof WP_Post ) {
			return wc_get_order( $post_or_order->ID );
		}

		return null;
	}

	/**
	 * Obtener screen ID para metabox (compatible HPOS)
	 */
	private function get_order_screen() {
		if ( class_exists( 'Automattic\WooCommerce\Utilities\OrderUtil' )
			&& Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() ) {
			return wc_get_page_screen_id( 'shop-order' );
		}
		return 'shop_order';
	}

	private function order_has_andreani_shipping( $order ) {
		foreach ( $order->get_shipping_methods() as $method ) {
			if ( ANDREANI_SHIPPING_METHOD_ID === $method->get_method_id() ) {
				return true;
			}
		}
		return false;
	}

	public function render_metabox( $post_or_order ) {
		$order = $post_or_order instanceof WC_Order ? $post_or_order : wc_get_order( $post_or_order->ID );

		if ( ! $order ) {
			return;
		}

		$data = $this->get_order_shipping_data( $order );

		include ANDREANI_PLUGIN_DIR . 'includes/admin/views/metabox-tracking.php';
	}

	private function get_order_shipping_data( $order ) {
		$order_id     = $order->get_id();
		$created      = (bool) $order->get_meta( '_order_andreani_created', true );
		$client_type  = $order->get_meta( '_order_andreani_client_type', true );
		$tracking     = $order->get_meta( '_order_andreani_tracking_number', true );
		$pedido_id    = $order->get_meta( '_order_andreani_pedido_id', true );
		$sucursal     = $order->get_meta( 'sucursal_andreani', true );
		$retry_count  = (int) $order->get_meta( '_andreani_retry_count', true );

		if ( empty( $client_type ) ) {
			$client_type = Andreani_Api_Manager::get_client_type();
		}

		$status = 'error';
		$status_label = __( 'Error al generar', 'andreani-shipping' );

		if ( $created ) {
			if ( 'corporativo' === $client_type && ! empty( $tracking ) ) {
				$status = 'success';
				$status_label = __( 'Generado', 'andreani-shipping' );
			} elseif ( 'pyme' === $client_type && ! empty( $pedido_id ) ) {
				$status = 'success';
				$status_label = __( 'Generado', 'andreani-shipping' );
			} else {
				$status = 'success';
				$status_label = __( 'Generado', 'andreani-shipping' );
			}
		}

		$identifier = $tracking;
		$identifier_label = __( 'Nro. Seguimiento', 'andreani-shipping' );

		if ( empty( $identifier ) && ! empty( $pedido_id ) ) {
			// Numero interno: persistido por save_order_response. Fallback al formato
			// "#{order_number}-{pedido_id}" para órdenes pre-cambio de API.
			$numero_interno = (string) $order->get_meta( '_order_andreani_numero_interno', true );
			$identifier     = '' !== $numero_interno
				? $numero_interno
				: '#' . $order->get_order_number() . '-' . $pedido_id;
			$identifier_label = __( 'ID Orden', 'andreani-shipping' );
		}

		$last_error      = $order->get_meta( '_andreani_last_error', true );
		$last_error_body = $order->get_meta( '_andreani_last_error_body', true );

		return array(
			'order_id'         => $order_id,
			'status'           => $status,
			'status_label'     => $status_label,
			'client_type'      => $client_type,
			'tracking_number'  => $tracking,
			'pedido_id'        => $pedido_id,
			'identifier'       => $identifier,
			'identifier_label' => $identifier_label,
			'sucursal'         => $sucursal,
			'can_retry'        => ! $created,
			'can_download'     => 'corporativo' === $client_type && ! empty( $tracking ),
			'created'          => $created,
			'last_error'       => $last_error,
			'last_error_body'  => $last_error_body,
		);
	}
}
