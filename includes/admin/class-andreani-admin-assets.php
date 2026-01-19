<?php
/**
 * Maneja los assets de admin para Andreani
 *
 * @package AndreaniPlugin
 */

defined( 'ABSPATH' ) || exit;

class Andreani_Admin_Assets {

	private static $instance = null;

	const HANDLE = 'andreani-admin';

	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	public function enqueue_assets( $hook ) {
		if ( ! $this->user_can_manage_orders() ) {
			return;
		}

		if ( ! $this->should_load_assets( $hook ) ) {
			return;
		}

		$this->enqueue_styles();
		$this->enqueue_scripts();
	}

	/**
	 * Verificar si debe cargar assets
	 */
	private function should_load_assets( $hook ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( $this->is_andreani_page( $hook ) ) {
			return true;
		}

		if ( $this->is_wc_settings_page( $screen ) ) {
			return true;
		}

		if ( $this->is_order_page( $hook, $screen ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Es pagina de Andreani
	 */
	private function is_andreani_page( $hook ) {
		return 'toplevel_page_andreani-shipping' === $hook;
	}

	/**
	 * Es pagina de WooCommerce Settings (donde está config de Andreani Shipping)
	 */
	private function is_wc_settings_page( $screen ) {
		return $screen && 'woocommerce_page_wc-settings' === $screen->id;
	}

	/**
	 * Es pagina de pedido
	 */
	private function is_order_page( $hook, $screen ) {
		if ( in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			if ( $screen && isset( $screen->post_type ) && 'shop_order' === $screen->post_type ) {
				return true;
			}
		}

		if ( $screen ) {
			if ( strpos( $screen->id, 'woocommerce_page_wc-orders' ) !== false ) {
				return true;
			}
			if ( strpos( $screen->id, 'shop_order' ) !== false ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Encolar estilos
	 */
	private function enqueue_styles() {
		if ( wp_style_is( self::HANDLE, 'enqueued' ) ) {
			return;
		}

		wp_enqueue_style(
			self::HANDLE,
			ANDREANI_PLUGIN_URL . 'includes/assets/css/admin.css',
			array(),
			ANDREANI_PLUGIN_VERSION
		);
	}

	/**
	 * Encolar scripts
	 */
	private function enqueue_scripts() {
		if ( wp_script_is( self::HANDLE, 'enqueued' ) ) {
			return;
		}

		wp_enqueue_script(
			self::HANDLE,
			ANDREANI_PLUGIN_URL . 'includes/assets/js/admin.js',
			array( 'jquery' ),
			ANDREANI_PLUGIN_VERSION,
			true
		);

		wp_localize_script( self::HANDLE, 'andreani_admin', array(
			'ajax_url'       => admin_url( 'admin-ajax.php' ),
			'nonce_retry'    => wp_create_nonce( 'andreani_retry_order' ),
			'nonce_etiqueta' => wp_create_nonce( 'andreani_get_etiqueta' ),
			'i18n'           => array(
				'retry_loading'   => __( 'Reintentando...', 'andreani-shipping' ),
				'retry_success'   => __( 'Envio reintentado correctamente.', 'andreani-shipping' ),
				'retry_error'     => __( 'Error al reintentar. Intenta nuevamente.', 'andreani-shipping' ),
				'label_loading'   => __( 'Generando etiqueta...', 'andreani-shipping' ),
				'label_success'   => __( 'Etiqueta descargada correctamente.', 'andreani-shipping' ),
				'label_error'     => __( 'Error al obtener la etiqueta.', 'andreani-shipping' ),
				'copy_success'    => __( 'Copiado!', 'andreani-shipping' ),
				'network_error'   => __( 'Error de red. Intenta nuevamente.', 'andreani-shipping' ),
			),
		) );
	}

	/**
	 * Verificar permisos
	 */
	private function user_can_manage_orders() {
		return current_user_can( 'edit_shop_orders' ) || current_user_can( 'manage_woocommerce' );
	}
}
