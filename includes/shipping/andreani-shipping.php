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
	public $tipo_cliente;
	public $cp_origen;
	public $mostrar_sin_decimales;
	public $hash_andreani;

	public function __construct( $instance_id = 0 ) {
		$this->id = ANDREANI_SHIPPING_METHOD_ID;
		$this->instance_id = absint( $instance_id );
		$this->method_title = __( 'Andreani Envios', 'andreani-shipping' );
		$this->method_description = __( 'Obtiene las tasas de envio de andreani.', 'andreani-shipping' );
		$this->title = $this->method_title;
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
		$this->tipo_cliente = $this->get_option( 'tipo_cliente', 'corporativo' );
		$cp_origen_value = $this->get_option( 'cp_origen', '' );
		$this->cp_origen = apply_filters( 'andreani_origin_postal_code', str_replace( ' ', '', strtoupper( $cp_origen_value ) ) );
		$this->mostrar_sin_decimales = $this->get_option( 'mostrar_sin_decimales', 'no' ) === 'yes';
		$this->hash_andreani = $this->get_option( 'hash_andreani', '' );
	}

	/**
	 * Generate hidden field HTML (for tipo_cliente auto-detected from hash)
	 *
	 * @param string $key  Field key
	 * @param array  $data Field data
	 * @return string
	 */
	public function generate_hidden_html( $key, $data ) {
		$field_key = $this->get_field_key( $key );
		$value = $this->get_option( $key );

		return '<input type="hidden" name="' . esc_attr( $field_key ) . '" id="' . esc_attr( $field_key ) . '" value="' . esc_attr( $value ) . '" />';
	}

	/**
	 * Output admin options with custom styling
	 */
	public function admin_options() {
		$logo_url = ANDREANI_PLUGIN_URL . 'includes/assets/img/andreani.png';
		$tipo_cliente = $this->get_option( 'tipo_cliente', '' );
		$hash_andreani = $this->get_option( 'hash_andreani', '' );
		$tipo_label = '';
		$tipo_class = '';

		if ( ! empty( $hash_andreani ) && 'pyme' === $tipo_cliente ) {
			$tipo_label = __( 'Pyme', 'andreani-shipping' );
			$tipo_class = 'andreani-badge--pyme';
		} elseif ( ! empty( $hash_andreani ) && 'corporativo' === $tipo_cliente ) {
			$tipo_label = __( 'Corporativo', 'andreani-shipping' );
			$tipo_class = 'andreani-badge--corpo';
		}
		?>
		<div class="andreani-settings-wrapper">
			<div class="andreani-settings-header">
				<h2 class="andreani-settings-header__title"><?php esc_html_e( 'Configuración de Envíos', 'andreani-shipping' ); ?></h2>
				<img class="andreani-settings-header__logo" src="<?php echo esc_url( $logo_url ); ?>" alt="Andreani" />
			</div>

			<div class="andreani-settings-card andreani-settings-card--collapsible andreani-settings-card--expanded" data-card="credentials">
				<div class="andreani-settings-card__header">
					<div class="andreani-settings-card__icon">
						<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M12 1L3 5v6c0 5.55 3.84 10.74 9 12 5.16-1.26 9-6.45 9-12V5l-9-4zm0 10.99h7c-.53 4.12-3.28 7.79-7 8.94V12H5V6.3l7-3.11v8.8z"/></svg>
					</div>
					<h3 class="andreani-settings-card__title"><?php esc_html_e( 'Credenciales y Opciones', 'andreani-shipping' ); ?></h3>
					<?php if ( ! empty( $tipo_label ) ) : ?>
						<span class="andreani-badge <?php echo esc_attr( $tipo_class ); ?>">
							<?php echo esc_html( $tipo_label ); ?>
						</span>
					<?php endif; ?>
					<button type="button" class="andreani-settings-card__toggle" aria-label="<?php esc_attr_e( 'Expandir/colapsar sección', 'andreani-shipping' ); ?>">
						<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M7.41 8.59L12 13.17l4.59-4.58L18 10l-6 6-6-6 1.41-1.41z"/></svg>
					</button>
				</div>
				<div class="andreani-settings-card__body">
					<table class="form-table">
						<?php $this->generate_settings_html( $this->get_instance_form_fields() ); ?>
					</table>
				</div>
			</div>

			<?php
			$contratos_deshabilitados = $this->get_option( 'contratos_deshabilitados', '' );
			$contratos_deshabilitados_arr = ! empty( $contratos_deshabilitados ) ? explode( ',', $contratos_deshabilitados ) : array();

			if ( 'corporativo' === $tipo_cliente && ! empty( $hash_andreani ) ) :
				$info_corporativo = get_option( 'andreani_corporativo_info', array() );
				$contratos_raw = isset( $info_corporativo['contratos'] ) ? $info_corporativo['contratos'] : array();

				$tipos_permitidos = array( 'paquetes', 'encomienda');
				$contratos_filtrados = array_filter( $contratos_raw, function( $contrato ) use ( $tipos_permitidos ) {
					$tipo = isset( $contrato['tipoDeEnvioNombre'] ) ? strtolower( $contrato['tipoDeEnvioNombre'] ) : '';
					return in_array( $tipo, $tipos_permitidos, true );
				} );

				$contratos = array();
				$modos_vistos = array();
				foreach ( $contratos_filtrados as $contrato ) {
					$modo = $contrato['modoDeEntregaNombre'];
					if ( ! in_array( $modo, $modos_vistos, true ) ) {
						$modos_vistos[] = $modo;
						$contratos[] = $contrato;
					}
				}

				if ( ! empty( $contratos ) ) :
				$total_contratos = count( $contratos );
				$deshabilitados_corpo = 0;
				foreach ( $contratos as $c ) {
					if ( in_array( $c['modoDeEntregaNombre'], $contratos_deshabilitados_arr, true ) ) {
						$deshabilitados_corpo++;
					}
				}
				$habilitados_corpo = $total_contratos - $deshabilitados_corpo;
			?>
			<div class="andreani-settings-card andreani-settings-card--contratos andreani-settings-card--collapsible andreani-settings-card--collapsed" data-card="contratos-corpo">
				<div class="andreani-settings-card__header">
					<div class="andreani-settings-card__icon">
						<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M14 2H6c-1.1 0-1.99.9-1.99 2L4 20c0 1.1.89 2 1.99 2H18c1.1 0 2-.9 2-2V8l-6-6zm2 16H8v-2h8v2zm0-4H8v-2h8v2zm-3-5V3.5L18.5 9H13z"/></svg>
					</div>
					<h3 class="andreani-settings-card__title"><?php esc_html_e( 'Contratos Disponibles', 'andreani-shipping' ); ?></h3>
					<span class="andreani-contratos-stats" data-total="<?php echo esc_attr( $total_contratos ); ?>">Habilitados <span class="andreani-contratos-stats__count"><?php echo esc_html( $habilitados_corpo ); ?>/<?php echo esc_html( $total_contratos ); ?></span></span>
					<button type="button" class="andreani-refresh-contratos" data-nonce="<?php echo esc_attr( wp_create_nonce( 'andreani_refresh_contratos' ) ); ?>">
						<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M17.65 6.35C16.2 4.9 14.21 4 12 4c-4.42 0-7.99 3.58-7.99 8s3.57 8 7.99 8c3.73 0 6.84-2.55 7.73-6h-2.08c-.82 2.33-3.04 4-5.65 4-3.31 0-6-2.69-6-6s2.69-6 6-6c1.66 0 3.14.69 4.22 1.78L13 11h7V4l-2.35 2.35z"/></svg>
						<?php esc_html_e( 'Actualizar', 'andreani-shipping' ); ?>
					</button>
					<button type="button" class="andreani-settings-card__toggle" aria-label="<?php esc_attr_e( 'Expandir/colapsar sección', 'andreani-shipping' ); ?>">
						<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M7.41 8.59L12 13.17l4.59-4.58L18 10l-6 6-6-6 1.41-1.41z"/></svg>
					</button>
				</div>
				<div class="andreani-settings-card__body">
					<p class="andreani-contratos-description"><?php esc_html_e( 'Desmarque los contratos que no desea ofrecer a sus clientes.', 'andreani-shipping' ); ?></p>
					<div class="andreani-contratos-list andreani-contratos-list--toggleable">
						<?php foreach ( $contratos as $contrato ) :
							$contrato_id = $contrato['modoDeEntregaNombre'];
							$is_disabled = in_array( $contrato_id, $contratos_deshabilitados_arr, true );
						?>
							<label class="andreani-contrato-item andreani-contrato-item--toggleable <?php echo $is_disabled ? 'andreani-contrato-item--disabled' : ''; ?>">
								<div class="andreani-contrato-item__toggle">
									<input type="checkbox"
										class="andreani-contrato-checkbox"
										data-contrato="<?php echo esc_attr( $contrato_id ); ?>"
										<?php checked( ! $is_disabled ); ?> />
									<span class="andreani-contrato-item__toggle-slider"></span>
								</div>
								<div class="andreani-contrato-item__content">
									<div class="andreani-contrato-item__row">
										<span class="andreani-contrato-item__label"><?php esc_html_e( 'Servicio:', 'andreani-shipping' ); ?></span>
										<span class="andreani-contrato-item__value"><?php echo esc_html( $contrato['tipoDeEnvioNombre'] ); ?></span>
									</div>
									<div class="andreani-contrato-item__row">
										<span class="andreani-contrato-item__label"><?php esc_html_e( 'Modo de entrega:', 'andreani-shipping' ); ?></span>
										<span class="andreani-contrato-item__value"><?php echo esc_html( ucfirst( $contrato['modoDeEntregaNombre'] ) ); ?></span>
									</div>
									<div class="andreani-contrato-item__row">
										<span class="andreani-contrato-item__label"><?php esc_html_e( 'Contrato:', 'andreani-shipping' ); ?></span>
										<span class="andreani-contrato-item__value andreani-contrato-item__value--code"><?php echo esc_html( $contrato['numeroDeContrato'] ); ?></span>
									</div>
								</div>
							</label>
						<?php endforeach; ?>
					</div>
				</div>
			</div>
			<?php
				endif;
			endif;

			if ( 'pyme' === $tipo_cliente && ! empty( $hash_andreani ) ) :
				$info_pyme = get_option( 'andreani_pyme_info', array() );
				$contratos_pyme_raw = isset( $info_pyme['contratos'] ) ? $info_pyme['contratos'] : array();

				$orden_modos = array( 'llega hoy', 'estándar', 'sucursal', 'bigger' );
				$contratos_pyme = array();
				$modos_vistos = array();
				foreach ( $contratos_pyme_raw as $contrato ) {
					$modo = $contrato['modoDeEntregaNombre'];
					if ( ! in_array( $modo, $modos_vistos, true ) ) {
						$modos_vistos[] = $modo;
						$contratos_pyme[] = $contrato;
					}
				}
				usort( $contratos_pyme, function( $a, $b ) use ( $orden_modos ) {
					$pos_a = array_search( strtolower( $a['modoDeEntregaNombre'] ), $orden_modos );
					$pos_b = array_search( strtolower( $b['modoDeEntregaNombre'] ), $orden_modos );
					$pos_a = $pos_a === false ? 999 : $pos_a;
					$pos_b = $pos_b === false ? 999 : $pos_b;
					return $pos_a - $pos_b;
				} );

				if ( ! empty( $contratos_pyme ) ) :
				$total_pyme = count( $contratos_pyme );
				$deshabilitados_pyme = 0;
				foreach ( $contratos_pyme as $c ) {
					if ( in_array( $c['modoDeEntregaNombre'], $contratos_deshabilitados_arr, true ) ) {
						$deshabilitados_pyme++;
					}
				}
				$habilitados_pyme = $total_pyme - $deshabilitados_pyme;
			?>
			<div class="andreani-settings-card andreani-settings-card--contratos andreani-settings-card--collapsible andreani-settings-card--collapsed" data-card="contratos-pyme">
				<div class="andreani-settings-card__header">
					<div class="andreani-settings-card__icon">
						<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M14 2H6c-1.1 0-1.99.9-1.99 2L4 20c0 1.1.89 2 1.99 2H18c1.1 0 2-.9 2-2V8l-6-6zm2 16H8v-2h8v2zm0-4H8v-2h8v2zm-3-5V3.5L18.5 9H13z"/></svg>
					</div>
					<h3 class="andreani-settings-card__title"><?php esc_html_e( 'Modos de Entrega Disponibles', 'andreani-shipping' ); ?></h3>
					<span class="andreani-contratos-stats" data-total="<?php echo esc_attr( $total_pyme ); ?>">Habilitados <span class="andreani-contratos-stats__count"><?php echo esc_html( $habilitados_pyme ); ?>/<?php echo esc_html( $total_pyme ); ?></span></span>
					<button type="button" class="andreani-settings-card__toggle" aria-label="<?php esc_attr_e( 'Expandir/colapsar sección', 'andreani-shipping' ); ?>">
						<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M7.41 8.59L12 13.17l4.59-4.58L18 10l-6 6-6-6 1.41-1.41z"/></svg>
					</button>
				</div>
				<div class="andreani-settings-card__body">
					<p class="andreani-contratos-description"><?php esc_html_e( 'Desmarque los modos de entrega que no desea ofrecer a sus clientes.', 'andreani-shipping' ); ?></p>
					<div class="andreani-contratos-list andreani-contratos-list--toggleable andreani-contratos-list--pyme">
						<?php foreach ( $contratos_pyme as $contrato ) :
							$contrato_id = $contrato['modoDeEntregaNombre'];
							$is_disabled = in_array( $contrato_id, $contratos_deshabilitados_arr, true );
						?>
							<label class="andreani-contrato-item andreani-contrato-item--toggleable andreani-contrato-item--pyme <?php echo $is_disabled ? 'andreani-contrato-item--disabled' : ''; ?>">
								<div class="andreani-contrato-item__toggle">
									<input type="checkbox"
										class="andreani-contrato-checkbox"
										data-contrato="<?php echo esc_attr( $contrato_id ); ?>"
										<?php checked( ! $is_disabled ); ?> />
									<span class="andreani-contrato-item__toggle-slider"></span>
								</div>
								<div class="andreani-contrato-item__content">
									<span class="andreani-contrato-item__mode-name"><?php echo esc_html( ucfirst( $contrato['modoDeEntregaNombre'] ) ); ?></span>
								</div>
							</label>
						<?php endforeach; ?>
					</div>
				</div>
			</div>
			<?php
				endif;
			endif;
			?>

			<div class="andreani-settings-footer">
				<div class="andreani-settings-footer__icon">
					<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M11 7h2v2h-2zm0 4h2v6h-2zm1-9C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm0 18c-4.41 0-8-3.59-8-8s3.59-8 8-8 8 3.59 8 8-3.59 8-8 8z"/></svg>
				</div>
				<p class="andreani-settings-footer__text">
					<?php
					printf(
						/* translators: %s: link to Andreani support */
						esc_html__( '¿Necesitás ayuda? Visitá %s o contactanos a través del centro de soporte.', 'andreani-shipping' ),
						'<a href="https://www.andreani.com" target="_blank" rel="noopener noreferrer">andreani.com</a>'
					);
					?>
				</p>
			</div>
		</div>
		<?php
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

		$errors = $this->validate_required_fields( $post_data, $prefix );

		if ( ! empty( $errors ) ) {
			foreach ( $errors as $error ) {
				Andreani_Utils::show_error_message( $error, 'error' );
			}
			return false;
		}

		$hash_andreani = $this->get_post_field( $post_data, $prefix . 'hash_andreani' );
		$tipo_cliente = Andreani_Utils::detect_client_type_from_hash( $hash_andreani );

		if ( $tipo_cliente ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verificado por WooCommerce en el formulario de configuración
			$_POST[ $prefix . 'tipo_cliente' ] = $tipo_cliente;
		}

		Andreani_Api_Manager::clear_settings_cache();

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

		if ( empty( $hash_andreani ) ) {
			$errors[] = __( 'Error: El campo Credencial ID (*) es obligatorio.', 'andreani-shipping' );
		} else {
			$tipo_cliente = Andreani_Utils::detect_client_type_from_hash( $hash_andreani );

			if ( null === $tipo_cliente ) {
				$errors[] = __( 'Error: La Credencial ID no tiene un formato válido. No se pudo detectar el tipo de cliente.', 'andreani-shipping' );
			} else {
				$hash_guardado = $this->get_option( 'hash_andreani', '' );
				$hash_cambio = $hash_andreani !== $hash_guardado;

				if ( $hash_cambio && ! Andreani_Api_Manager::validate_hash( $hash_andreani, $tipo_cliente ) ) {
					$errors[] = __( 'Error: la Credencial ID ingresada no es válida.', 'andreani-shipping' );
				}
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
			$cp_destino = isset( $package['destination']['postcode'] ) ? $package['destination']['postcode'] : 'N/A';
			Andreani_Utils::andreani_log( "[COTIZACION] Error para CP destino {$cp_destino}: " . $result->get_error_message(), 'error' );
		}

		if ( empty( $result['rates'] ) && empty( $result['errors'] ) ) {
			return;
		}

		foreach ( $result['rates'] as $rate ) {
			$this->add_rate( $rate );
		}

		foreach ( $result['errors'] as $error ) {
			Andreani_Utils::andreani_log( '[COTIZACION] ' . $error, 'warning' );
		}
	}
}