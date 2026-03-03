<?php
/**
 * Panel de bultos adicionales en la ficha de producto
 *
 * @package AndreaniPlugin
 */

defined( 'ABSPATH' ) || exit;

class Andreani_Product_Bultos {

	private static $instance = null;

	const META_KEY  = '_andreani_bultos_adicionales';
	const NONCE_KEY = 'andreani_bultos_nonce';

	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'woocommerce_product_options_shipping', array( $this, 'render_panel' ) );
		add_action( 'woocommerce_process_product_meta', array( $this, 'save_bultos' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Renderizar el panel de bultos adicionales en el tab Envío
	 */
	public function render_panel() {
		global $post;

		if ( ! $post ) {
			return;
		}

		$bultos = self::get_bultos( $post->ID );

		include ANDREANI_PLUGIN_DIR . 'includes/admin/views/product-bultos-panel.php';
	}

	/**
	 * Guardar bultos adicionales
	 *
	 * @param int $post_id ID del producto
	 */
	public function save_bultos( $post_id ) {
		if ( ! isset( $_POST[ self::NONCE_KEY ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE_KEY ] ) ), 'andreani_save_bultos' ) ) {
			return;
		}

		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( ! current_user_can( 'edit_product', $post_id ) ) {
			return;
		}

		$bultos = array();

		if ( ! empty( $_POST['andreani_bulto_weight'] ) && is_array( $_POST['andreani_bulto_weight'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$weights = array_map( 'sanitize_text_field', wp_unslash( $_POST['andreani_bulto_weight'] ) );
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$widths  = isset( $_POST['andreani_bulto_width'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['andreani_bulto_width'] ) ) : array();
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$heights = isset( $_POST['andreani_bulto_height'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['andreani_bulto_height'] ) ) : array();
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$lengths = isset( $_POST['andreani_bulto_length'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['andreani_bulto_length'] ) ) : array();

			foreach ( $weights as $i => $weight ) {
				$w = floatval( $weight );
				$width  = isset( $widths[ $i ] ) ? floatval( $widths[ $i ] ) : 0;
				$height = isset( $heights[ $i ] ) ? floatval( $heights[ $i ] ) : 0;
				$length = isset( $lengths[ $i ] ) ? floatval( $lengths[ $i ] ) : 0;

				if ( $w > 0 && $width > 0 && $height > 0 && $length > 0 ) {
					$bultos[] = array(
						'weight' => $w,
						'width'  => $width,
						'height' => $height,
						'length' => $length,
					);
				}
			}
		}

		if ( ! empty( $bultos ) ) {
			update_post_meta( $post_id, self::META_KEY, wp_json_encode( $bultos ) );
		} else {
			delete_post_meta( $post_id, self::META_KEY );
		}
	}

	/**
	 * Encolar assets solo en pantalla de edición de producto
	 *
	 * @param string $hook Hook de la página actual
	 */
	public function enqueue_assets( $hook ) {
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'product' !== $screen->post_type ) {
			return;
		}

		wp_enqueue_style(
			'andreani-product-bultos',
			ANDREANI_PLUGIN_URL . 'includes/assets/css/product-bultos.css',
			array(),
			ANDREANI_PLUGIN_VERSION
		);

		wp_enqueue_script(
			'andreani-product-bultos',
			ANDREANI_PLUGIN_URL . 'includes/assets/js/product-bultos.js',
			array( 'jquery' ),
			ANDREANI_PLUGIN_VERSION,
			true
		);
	}

	/**
	 * Obtener bultos adicionales de un producto
	 *
	 * @param int $product_id ID del producto
	 * @return array
	 */
	public static function get_bultos( $product_id ) {
		$json = get_post_meta( $product_id, self::META_KEY, true );

		if ( empty( $json ) ) {
			return array();
		}

		$bultos = json_decode( $json, true );

		if ( ! is_array( $bultos ) ) {
			return array();
		}

		return $bultos;
	}
}
