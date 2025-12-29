<?php
/**
 * Clase para manejar el envío con Andreani
 *
 * @package AndreaniPlugin
 */

defined( 'ABSPATH' ) || exit;

class Andreani_Shipping extends WC_Shipping_Method {
	public $init_form_fields = array();
	public $instance_form_fields = array();
	public $activo;
	public $titulo;
	public $tipo_cliente;
	public $cp_origen;
	public $mostrar_sin_decimales;
	public $hash_andreani;

	public function __construct( $instance_id = 0 ) {
		$this->id = ANDREANI_SHIPPING_METHOD_ID;
		$this->instance_id = absint( $instance_id );
		$this->method_title = __( 'Andreani Envios', 'andreani-shipping' );
		$this->method_description = __( 'Obtiene las tasas de envio de andreani.', 'andreani-shipping' );
		$this->title = $this->get_option( 'titulo', $this->method_title );
		$this->supports = array(
			'shipping-zones',
			'instance-settings',
		);

		$this->init();

		add_action('woocommerce_after_shipping_calculator', array($this, 'process_after_shipping_calculator'), 10);
		add_action('woocommerce_update_options_shipping_' . $this->id, array( $this, 'process_admin_options' ) );
	}

	public function init() {
		$form_fields = include ANDREANI_PLUGIN_DIR . 'includes/shipping/andreani-form-fields-shipping-config.php';
		$this->init_form_fields = is_array( $form_fields ) ? $form_fields : array();
		$this->init_settings();
		$this->instance_form_fields = $this->init_form_fields;
		$this->activo = $this->get_option( 'activo', 'no' );
		$this->tipo_cliente = $this->get_option( 'tipo_cliente', 'corporativo' );
		$this->titulo = $this->get_option( 'titulo', $this->method_title );
		$cp_origen_value = $this->get_option( 'cp_origen', '' );
		$this->cp_origen = apply_filters( 'andreani_origin_postal_code', str_replace( ' ', '', strtoupper( $cp_origen_value ) ) );
		$this->mostrar_sin_decimales = $this->get_option( 'mostrar_sin_decimales', 'no' ) === 'yes';
		$this->hash_andreani = $this->get_option( 'hash_andreani', '' );
	}

	/**
	 * Procesar datos después del cálculo de envío
	 **/
	public function process_after_shipping_calculator() {
		if ( empty( $_POST ) || ( ! is_checkout() && ! is_cart() ) ) {
			return;
		}
		
		$nonce_action = is_checkout() ? 'update-order-review' : 'woocommerce-cart';
		$nonce_field = is_checkout() ? 'security' : 'woocommerce-cart-nonce';
		if ( ! isset( $_POST[ $nonce_field ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ $nonce_field ] ) ), $nonce_action ) ) {
			return;
		}

		if ( is_checkout() && isset( $_POST['sucursales_andreani'] ) ) {
			Andreani_Utils::set_session_data('codigo_sucursal', sanitize_text_field( wp_unslash( $_POST['sucursales_andreani'] ) ) );
		}

		if ( is_cart() && isset( $_POST['calc_shipping_postcode'] ) ) {
			Andreani_Utils::set_session_data('cp_destino', sanitize_text_field( wp_unslash( $_POST['calc_shipping_postcode'] ) ) );
		}
	}

	/**
	 * Procesar opciones del admin con validación personalizada
	 *
	 * @return bool
	 */
	public function process_admin_options() {
		$post_data = $this->get_post_data();
		$prefix = 'woocommerce_' . $this->id . '_';

		$activo = $this->get_post_field( $post_data, $prefix . 'activo', 'no' );

		if ( $activo === '1' ) {
			$errors = $this->validate_required_fields( $post_data, $prefix );

			if ( ! empty( $errors ) ) {
				foreach ( $errors as $error ) {
					Andreani_Utils::show_error_message( $error, 'error' );
				}
				return false;
			}
			Andreani_Api_Manager::clear_settings_cache();
		}

		return parent::process_admin_options();
	}

	/**
	 * Validar campos obligatorios
	 *
	 * @param array $post_data Datos del formulario
	 * @param string $prefix Prefijo de los campos
	 * @return array Errores de validación
	 */
	private function validate_required_fields( $post_data, $prefix ) {
		$errors = [];

		$cp_origen = $this->get_post_field( $post_data, $prefix . 'cp_origen' );
		if ( empty( $cp_origen ) ) {
			$errors[] = __( 'Error: El campo Código Postal Origen (*) es obligatorio.', 'andreani-shipping' );
		}

		$hash_andreani = $this->get_post_field( $post_data, $prefix . 'hash_andreani' );
		$tipo_cliente = $this->get_post_field( $post_data, $prefix . 'tipo_cliente', 'pyme' );

		if ( empty( $hash_andreani ) ) {
			$errors[] = __( 'Error: El campo Credencial ID (*) es obligatorio.', 'andreani-shipping' );
		} else {
			if ( ! Andreani_Api_Manager::validate_hash( $hash_andreani, $tipo_cliente ) ) {
				$errors[] = __( 'Error: la Credencial ID ingresada no es válida.', 'andreani-shipping' );
			}
		}

		return $errors;
	}

	/**
	 * Obtener valor de $_POST con sanitización (helper interno)
	 * No sobreescribe WC_Settings_API::get_field_value.
	 */
	private function get_post_field( $post_data, $field_name, $default = '' ) {
		return isset( $post_data[ $field_name ] )
			? trim( sanitize_text_field( wp_unslash( $post_data[ $field_name ] ) ) )
			: $default;
	}

	/**
	 * Obtener paquetes de Andreani
	 *
	 * @param array $package Datos del paquete.
	 * @return array
	 */
	public function calculate_shipping( $package = array() ) {
		if ( $codigo_sucursal = Andreani_Utils::get_session_data( 'codigo_sucursal', '' ) ) {
			$package['codigo_sucursal'] = $codigo_sucursal;
		}
		$result = Andreani_Api_Manager::get_cotizacion( $package );

		if ( is_wp_error( $result ) ) {
			Andreani_Utils::andreani_log( 'Error en cotización - ' . $result->get_error_message(), 'error' );
		}

		if ( empty( $result['rates'] ) && empty( $result['errors'] ) ) {
			return;
		}

		foreach ( $result['rates'] as $rate ) {
			$this->add_rate( $rate );
		}

		foreach ( $result['errors'] as $error ) {
			Andreani_Utils::andreani_log( 'Error en cotización: ' . $error, 'warning' );
		}
	}
}