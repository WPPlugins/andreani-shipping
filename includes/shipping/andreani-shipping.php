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

	public function generate_hidden_html( $key, $data ) {
		$field_key = $this->get_field_key( $key );
		$value = $this->get_option( $key );

		return '<input type="hidden" name="' . esc_attr( $field_key ) . '" id="' . esc_attr( $field_key ) . '" value="' . esc_attr( $value ) . '" />';
	}

	public function generate_cotizador_subfield_html( $key, $data ) {
		return '';
	}

	public function validate_cotizador_subfield_field( $key, $value ) {
		return sanitize_text_field( $value );
	}

	public function generate_cotizador_config_html( $key, $data ) {
		$field_key = $this->get_field_key( $key );
		$tema_field_key = $this->get_field_key( 'cotizador_tema' );
		$modo_field_key = $this->get_field_key( 'cotizador_modo' );
		$posicion_field_key = $this->get_field_key( 'cotizador_posicion' );

		$is_enabled = $this->get_option( $key, 'no' ) === 'yes';
		$tema_actual = $this->get_option( 'cotizador_tema', 'light' );
		$modo_actual = $this->get_option( 'cotizador_modo', 'auto' );
		$posicion_actual = $this->get_option( 'cotizador_posicion', 'after_add_to_cart' );

		ob_start();
		?>
		<tr valign="top">
			<th scope="row" class="titledesc">
				<label for="<?php echo esc_attr( $field_key ); ?>"><?php esc_html_e( 'Cotizador en producto', 'andreani-shipping' ); ?></label>
				<?php echo wc_help_tip( __( 'Muestra un widget para cotizar el costo de envío en cada página de producto.', 'andreani-shipping' ) ); ?>
			</th>
			<td class="forminp">
				<div class="andreani-cotizador-config">
					<label class="andreani-cotizador-config__toggle">
						<input type="checkbox"
							name="<?php echo esc_attr( $field_key ); ?>"
							id="<?php echo esc_attr( $field_key ); ?>"
							value="yes"
							<?php checked( $is_enabled ); ?>
							class="andreani-cotizador-enabled" />
						<span><?php esc_html_e( 'Activar cotizador de envío en páginas de producto', 'andreani-shipping' ); ?></span>
					</label>

					<div class="andreani-cotizador-config__options <?php echo ! $is_enabled ? 'andreani-hidden' : ''; ?>">
						<div class="andreani-cotizador-config__row">
							<div class="andreani-cotizador-config__field">
								<label for="<?php echo esc_attr( $modo_field_key ); ?>"><?php esc_html_e( 'Modo de inserción:', 'andreani-shipping' ); ?></label>
								<select name="<?php echo esc_attr( $modo_field_key ); ?>" id="<?php echo esc_attr( $modo_field_key ); ?>" class="andreani-cotizador-modo">
									<option value="auto" <?php selected( $modo_actual, 'auto' ); ?>><?php esc_html_e( 'Automático', 'andreani-shipping' ); ?></option>
									<option value="shortcode" <?php selected( $modo_actual, 'shortcode' ); ?>><?php esc_html_e( 'Solo shortcode', 'andreani-shipping' ); ?></option>
								</select>
							</div>

							<div class="andreani-cotizador-config__field">
								<label for="<?php echo esc_attr( $tema_field_key ); ?>"><?php esc_html_e( 'Tema:', 'andreani-shipping' ); ?></label>
								<select name="<?php echo esc_attr( $tema_field_key ); ?>" id="<?php echo esc_attr( $tema_field_key ); ?>" class="andreani-cotizador-tema">
									<option value="auto" <?php selected( $tema_actual, 'auto' ); ?>><?php esc_html_e( 'Automático', 'andreani-shipping' ); ?></option>
									<option value="light" <?php selected( $tema_actual, 'light' ); ?>><?php esc_html_e( 'Claro', 'andreani-shipping' ); ?></option>
									<option value="dark" <?php selected( $tema_actual, 'dark' ); ?>><?php esc_html_e( 'Oscuro', 'andreani-shipping' ); ?></option>
								</select>
							</div>
						</div>

						<div class="andreani-cotizador-config__row andreani-cotizador-config__posicion <?php echo 'auto' !== $modo_actual ? 'andreani-hidden' : ''; ?>">
							<div class="andreani-cotizador-config__field">
								<label for="<?php echo esc_attr( $posicion_field_key ); ?>"><?php esc_html_e( 'Posición:', 'andreani-shipping' ); ?></label>
								<select name="<?php echo esc_attr( $posicion_field_key ); ?>" id="<?php echo esc_attr( $posicion_field_key ); ?>" class="andreani-cotizador-posicion">
									<option value="after_add_to_cart" <?php selected( $posicion_actual, 'after_add_to_cart' ); ?>><?php esc_html_e( 'Después del botón agregar al carrito', 'andreani-shipping' ); ?></option>
									<option value="before_add_to_cart" <?php selected( $posicion_actual, 'before_add_to_cart' ); ?>><?php esc_html_e( 'Antes del botón agregar al carrito', 'andreani-shipping' ); ?></option>
									<option value="after_price" <?php selected( $posicion_actual, 'after_price' ); ?>><?php esc_html_e( 'Después del precio', 'andreani-shipping' ); ?></option>
									<option value="floating" <?php selected( $posicion_actual, 'floating' ); ?>><?php esc_html_e( 'Flotante (esquina inferior derecha)', 'andreani-shipping' ); ?></option>
								</select>
							</div>
						</div>

						<div class="andreani-cotizador-config__shortcode <?php echo 'shortcode' !== $modo_actual ? 'andreani-hidden' : ''; ?>">
							<span class="andreani-cotizador-config__shortcode-label"><?php esc_html_e( 'Shortcode:', 'andreani-shipping' ); ?></span>
							<code class="andreani-cotizador-config__shortcode-code">[andreani_cotizador]</code>
						</div>
					</div>
				</div>
			</td>
		</tr>
		<?php
		return ob_get_clean();
	}

	public function admin_options() {
		$logo_url = ANDREANI_PLUGIN_URL . 'includes/assets/img/andreani.png';
		$tipo_cliente = $this->get_option( 'tipo_cliente', '' );
		$hash_andreani = $this->get_option( 'hash_andreani', '' );
		$tipo_label = '';
		$tipo_class = '';
		$cliente_email = '';

		if ( ! empty( $hash_andreani ) && 'pyme' === $tipo_cliente ) {
			$tipo_label = __( 'Pyme', 'andreani-shipping' );
			$tipo_class = 'andreani-badge--pyme';
			$info_pyme = get_option( 'andreani_pyme_info', array() );
			$cliente_email = isset( $info_pyme['email'] ) ? $info_pyme['email'] : '';
		} elseif ( ! empty( $hash_andreani ) && 'corporativo' === $tipo_cliente ) {
			$tipo_label = __( 'Corporativo', 'andreani-shipping' );
			$tipo_class = 'andreani-badge--corpo';
			$info_corpo = get_option( 'andreani_corporativo_info', array() );
			$cliente_email = isset( $info_corpo['email'] ) ? $info_corpo['email'] : '';
		}
		?>
		<?php
		// Consultar productos sin peso o dimensiones
		$all_products = wc_get_products( array(
			'status' => 'publish',
			'limit'  => -1,
			'return' => 'objects',
		) );

		$productos_sin_datos = array();
		foreach ( $all_products as $prod ) {
			$weight = $prod->get_weight();
			$length = $prod->get_length();
			$width  = $prod->get_width();
			$height = $prod->get_height();

			if ( '' === $weight || '' === $length || '' === $width || '' === $height ) {
				$productos_sin_datos[] = $prod->get_id();
			}
		}

		if ( ! empty( $productos_sin_datos ) ) :
			$total_productos   = count( $productos_sin_datos );
			$productos_mostrar = array_slice( $productos_sin_datos, 0, 20 );
		?>
		<div class="andreani-products-warning andreani-products-warning--collapsed">
			<div class="andreani-products-warning__header">
				<div class="andreani-products-warning__icon">
					<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M1 21h22L12 2 1 21zm12-3h-2v-2h2v2zm0-4h-2v-4h2v4z"/></svg>
				</div>
				<div class="andreani-products-warning__title">
					<?php
					printf(
						/* translators: %d: number of products */
						esc_html__( 'Productos sin peso o dimensiones (%d)', 'andreani-shipping' ),
						$total_productos
					);
					?>
				</div>
				<button type="button" class="andreani-products-warning__toggle">
					<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M7.41 8.59L12 13.17l4.59-4.58L18 10l-6 6-6-6z"/></svg>
				</button>
			</div>
			<div class="andreani-products-warning__body">
				<p class="andreani-products-warning__desc">
					<?php esc_html_e( 'Los siguientes productos no tienen peso o dimensiones configuradas. Sin estos datos, Andreani no puede cotizar el envío correctamente.', 'andreani-shipping' ); ?>
				</p>
				<ul class="andreani-products-warning__list">
					<?php foreach ( $productos_mostrar as $product_id ) :
						$product = wc_get_product( $product_id );
						if ( ! $product ) {
							continue;
						}
					?>
						<li class="andreani-products-warning__item">
							<span class="andreani-products-warning__product-name"><?php echo esc_html( $product->get_name() ); ?></span>
							<a href="<?php echo esc_url( get_edit_post_link( $product_id ) ); ?>" class="andreani-products-warning__edit-link" target="_blank" rel="noopener noreferrer">
								<?php esc_html_e( 'Editar', 'andreani-shipping' ); ?>
							</a>
						</li>
					<?php endforeach; ?>
				</ul>
				<?php if ( $total_productos > 20 ) : ?>
					<p class="andreani-products-warning__more">
						<?php
						printf(
							/* translators: %d: number of additional products */
							esc_html__( 'y %d más...', 'andreani-shipping' ),
							$total_productos - 20
						);
						?>
					</p>
				<?php endif; ?>
			</div>
		</div>
		<?php endif; ?>

		<div class="andreani-settings-wrapper">
			<div class="andreani-settings-header">
				<h2 class="andreani-settings-header__title"><?php esc_html_e( 'Configuración de envíos', 'andreani-shipping' ); ?></h2>
				<img class="andreani-settings-header__logo" src="<?php echo esc_url( $logo_url ); ?>" alt="Andreani" />
			</div>

			<div class="andreani-settings-card andreani-settings-card--collapsible andreani-settings-card--expanded" data-card="credentials">
				<div class="andreani-settings-card__header">
					<div class="andreani-settings-card__icon">
						<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M12 1L3 5v6c0 5.55 3.84 10.74 9 12 5.16-1.26 9-6.45 9-12V5l-9-4zm0 10.99h7c-.53 4.12-3.28 7.79-7 8.94V12H5V6.3l7-3.11v8.8z"/></svg>
					</div>
					<h3 class="andreani-settings-card__title"><?php esc_html_e( 'Credencial y opciones', 'andreani-shipping' ); ?></h3>
					<?php if ( ! empty( $cliente_email ) || ! empty( $tipo_label ) ) : ?>
						<div class="andreani-cliente-info">
							<?php if ( ! empty( $cliente_email ) ) : ?>
								<div class="andreani-email-field">
									<svg class="andreani-email-field__icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="16" height="16"><path d="M12 12c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm0 2c-2.67 0-8 1.34-8 4v2h16v-2c0-2.66-5.33-4-8-4z"/></svg>
									<span class="andreani-email-field__value"><?php echo esc_html( $cliente_email ); ?></span>
																	</div>
							<?php endif; ?>
							<?php if ( ! empty( $tipo_label ) ) : ?>
								<span class="andreani-badge <?php echo esc_attr( $tipo_class ); ?>">
									<?php echo esc_html( $tipo_label ); ?>
								</span>
							<?php endif; ?>
						</div>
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
			$config_por_modo_json = $this->get_option( 'config_por_modo', '{}' );
			$config_por_modo = json_decode( $config_por_modo_json, true ) ?: array();

			if ( 'corporativo' === $tipo_cliente && ! empty( $hash_andreani ) ) :
				$info_corporativo = get_option( 'andreani_corporativo_info', array() );
				$contratos_raw = isset( $info_corporativo['contratos'] ) ? $info_corporativo['contratos'] : array();

				$tipos_permitidos = array( 'paquetes', 'encomienda', 'bigger');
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
				$habilitados_corpo = 0;
				foreach ( $contratos as $c ) {
					$modo_id = $c['modoDeEntregaNombre'];
					$modo_config = isset( $config_por_modo[ $modo_id ] ) ? $config_por_modo[ $modo_id ] : array();
					$is_enabled = isset( $modo_config['enabled'] ) ? $modo_config['enabled'] : true;
					if ( $is_enabled ) {
						$habilitados_corpo++;
					}
				}
			?>
			<div class="andreani-settings-card andreani-settings-card--contratos andreani-settings-card--collapsible andreani-settings-card--collapsed" data-card="contratos-corpo">
				<div class="andreani-settings-card__header">
					<div class="andreani-settings-card__icon">
						<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M14 2H6c-1.1 0-1.99.9-1.99 2L4 20c0 1.1.89 2 1.99 2H18c1.1 0 2-.9 2-2V8l-6-6zm2 16H8v-2h8v2zm0-4H8v-2h8v2zm-3-5V3.5L18.5 9H13z"/></svg>
					</div>
					<h3 class="andreani-settings-card__title"><?php esc_html_e( 'Contratos disponibles', 'andreani-shipping' ); ?></h3>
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
					<p class="andreani-contratos-description"><?php esc_html_e( 'Configure cada modo de entrega según sus necesidades.', 'andreani-shipping' ); ?></p>
					<div class="andreani-modos-list">
						<?php foreach ( $contratos as $contrato ) :
							$modo_id = $contrato['modoDeEntregaNombre'];
							$modo_config = isset( $config_por_modo[ $modo_id ] ) ? $config_por_modo[ $modo_id ] : array();
							$is_enabled = isset( $modo_config['enabled'] ) ? $modo_config['enabled'] : true;
							$costo_adicional_enabled = isset( $modo_config['costo_adicional_enabled'] ) ? $modo_config['costo_adicional_enabled'] : false;
							$costo_adicional = isset( $modo_config['costo_adicional'] ) ? $modo_config['costo_adicional'] : '';
							$motivo = isset( $modo_config['motivo'] ) ? $modo_config['motivo'] : '';
							$envio_gratis = isset( $modo_config['envio_gratis'] ) ? $modo_config['envio_gratis'] : false;
							$envio_gratis_monto = isset( $modo_config['envio_gratis_monto'] ) ? $modo_config['envio_gratis_monto'] : '0';
						?>
							<div class="andreani-modo-card andreani-modo-card--collapsed <?php echo ! $is_enabled ? 'andreani-modo-card--disabled' : ''; ?>" data-modo="<?php echo esc_attr( $modo_id ); ?>">
								<div class="andreani-modo-card__header">
									<label class="andreani-modo-card__toggle" onclick="event.stopPropagation();">
										<input type="checkbox" class="andreani-modo-enabled" <?php checked( $is_enabled ); ?> />
										<span class="andreani-modo-card__slider"></span>
									</label>
									<div class="andreani-modo-card__info">
										<span class="andreani-modo-card__name"><?php echo esc_html( ucfirst( $contrato['modoDeEntregaNombre'] ) ); ?></span>
										<span class="andreani-modo-card__detail"><?php echo esc_html( $contrato['tipoDeEnvioNombre'] ); ?> - <?php echo esc_html( $contrato['numeroDeContrato'] ); ?></span>
									</div>
									<button type="button" class="andreani-modo-card__expand" aria-label="<?php esc_attr_e( 'Expandir/colapsar', 'andreani-shipping' ); ?>">
										<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M7.41 8.59L12 13.17l4.59-4.58L18 10l-6 6-6-6 1.41-1.41z"/></svg>
									</button>
								</div>
								<div class="andreani-modo-card__body">
									<div class="andreani-modo-card__form">
										<div class="andreani-modo-card__field andreani-modo-card__field--checkbox">
											<label>
												<input type="checkbox" class="andreani-modo-costo-enabled" <?php checked( $costo_adicional_enabled ); ?> />
												<?php esc_html_e( 'Agregar costo adicional', 'andreani-shipping' ); ?>
											</label>
										</div>
										<div class="andreani-modo-card__field andreani-modo-card__field--costo <?php echo ! $costo_adicional_enabled ? 'andreani-hidden' : ''; ?>">
											<label><?php esc_html_e( 'Costo adicional', 'andreani-shipping' ); ?> <span class="andreani-modo-card__label-hint">(<?php esc_html_e( 'Motivo', 'andreani-shipping' ); ?>)</span></label>
											<div class="andreani-modo-card__inputs-row">
												<div class="andreani-input-prefix">
													<span>$</span>
													<input type="number" class="andreani-modo-costo" value="<?php echo esc_attr( $costo_adicional ); ?>" min="0" step="1" placeholder="0" />
												</div>
												<input type="text" class="andreani-modo-motivo" value="<?php echo esc_attr( $motivo ); ?>" placeholder="<?php esc_attr_e( 'Ej: Embalaje especial', 'andreani-shipping' ); ?>" />
											</div>
										</div>
										<div class="andreani-modo-card__field andreani-modo-card__field--checkbox">
											<label>
												<input type="checkbox" class="andreani-modo-gratis" <?php checked( $envio_gratis ); ?> />
												<?php esc_html_e( 'Envío gratis para el cliente', 'andreani-shipping' ); ?>
											</label>
										</div>
										<div class="andreani-modo-card__field andreani-modo-card__field--monto <?php echo ! $envio_gratis ? 'andreani-hidden' : ''; ?>">
											<label><?php esc_html_e( 'Monto mínimo para envío gratis', 'andreani-shipping' ); ?></label>
											<div class="andreani-input-prefix">
												<span>$</span>
												<input type="number" class="andreani-modo-monto" value="<?php echo esc_attr( $envio_gratis_monto ); ?>" min="0" step="1" placeholder="0" />
											</div>
											<span class="andreani-modo-card__hint"><?php esc_html_e( 'Dejar en 0 para que siempre sea gratis', 'andreani-shipping' ); ?></span>
										</div>
									</div>
								</div>
							</div>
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
				$habilitados_pyme = 0;
				foreach ( $contratos_pyme as $c ) {
					$modo_id = $c['modoDeEntregaNombre'];
					$modo_config = isset( $config_por_modo[ $modo_id ] ) ? $config_por_modo[ $modo_id ] : array();
					$is_enabled = isset( $modo_config['enabled'] ) ? $modo_config['enabled'] : true;
					if ( $is_enabled ) {
						$habilitados_pyme++;
					}
				}
			?>
			<div class="andreani-settings-card andreani-settings-card--contratos andreani-settings-card--collapsible andreani-settings-card--collapsed" data-card="contratos-pyme">
				<div class="andreani-settings-card__header">
					<div class="andreani-settings-card__icon">
						<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M14 2H6c-1.1 0-1.99.9-1.99 2L4 20c0 1.1.89 2 1.99 2H18c1.1 0 2-.9 2-2V8l-6-6zm2 16H8v-2h8v2zm0-4H8v-2h8v2zm-3-5V3.5L18.5 9H13z"/></svg>
					</div>
					<h3 class="andreani-settings-card__title"><?php esc_html_e( 'Modos de entrega', 'andreani-shipping' ); ?></h3>
					<span class="andreani-contratos-stats" data-total="<?php echo esc_attr( $total_pyme ); ?>">Habilitados <span class="andreani-contratos-stats__count"><?php echo esc_html( $habilitados_pyme ); ?>/<?php echo esc_html( $total_pyme ); ?></span></span>
					<button type="button" class="andreani-settings-card__toggle" aria-label="<?php esc_attr_e( 'Expandir/colapsar sección', 'andreani-shipping' ); ?>">
						<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M7.41 8.59L12 13.17l4.59-4.58L18 10l-6 6-6-6 1.41-1.41z"/></svg>
					</button>
				</div>
				<div class="andreani-settings-card__body">
					<p class="andreani-contratos-description"><?php esc_html_e( 'Configure cada modo de entrega según sus necesidades.', 'andreani-shipping' ); ?></p>
					<div class="andreani-modos-list">
						<?php foreach ( $contratos_pyme as $contrato ) :
							$modo_id = $contrato['modoDeEntregaNombre'];
							$modo_config = isset( $config_por_modo[ $modo_id ] ) ? $config_por_modo[ $modo_id ] : array();
							$is_enabled = isset( $modo_config['enabled'] ) ? $modo_config['enabled'] : true;
							$costo_adicional_enabled = isset( $modo_config['costo_adicional_enabled'] ) ? $modo_config['costo_adicional_enabled'] : false;
							$costo_adicional = isset( $modo_config['costo_adicional'] ) ? $modo_config['costo_adicional'] : '';
							$motivo = isset( $modo_config['motivo'] ) ? $modo_config['motivo'] : '';
							$envio_gratis = isset( $modo_config['envio_gratis'] ) ? $modo_config['envio_gratis'] : false;
							$envio_gratis_monto = isset( $modo_config['envio_gratis_monto'] ) ? $modo_config['envio_gratis_monto'] : '0';
						?>
							<div class="andreani-modo-card andreani-modo-card--collapsed <?php echo ! $is_enabled ? 'andreani-modo-card--disabled' : ''; ?>" data-modo="<?php echo esc_attr( $modo_id ); ?>">
								<div class="andreani-modo-card__header">
									<label class="andreani-modo-card__toggle" onclick="event.stopPropagation();">
										<input type="checkbox" class="andreani-modo-enabled" <?php checked( $is_enabled ); ?> />
										<span class="andreani-modo-card__slider"></span>
									</label>
									<div class="andreani-modo-card__info">
										<span class="andreani-modo-card__name"><?php echo esc_html( ucfirst( $contrato['modoDeEntregaNombre'] ) ); ?></span>
									</div>
									<button type="button" class="andreani-modo-card__expand" aria-label="<?php esc_attr_e( 'Expandir/colapsar', 'andreani-shipping' ); ?>">
										<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M7.41 8.59L12 13.17l4.59-4.58L18 10l-6 6-6-6 1.41-1.41z"/></svg>
									</button>
								</div>
								<div class="andreani-modo-card__body">
									<div class="andreani-modo-card__form">
										<div class="andreani-modo-card__field andreani-modo-card__field--checkbox">
											<label>
												<input type="checkbox" class="andreani-modo-costo-enabled" <?php checked( $costo_adicional_enabled ); ?> />
												<?php esc_html_e( 'Agregar costo adicional', 'andreani-shipping' ); ?>
											</label>
										</div>
										<div class="andreani-modo-card__field andreani-modo-card__field--costo <?php echo ! $costo_adicional_enabled ? 'andreani-hidden' : ''; ?>">
											<label><?php esc_html_e( 'Costo adicional', 'andreani-shipping' ); ?> <span class="andreani-modo-card__label-hint">(<?php esc_html_e( 'Motivo', 'andreani-shipping' ); ?>)</span></label>
											<div class="andreani-modo-card__inputs-row">
												<div class="andreani-input-prefix">
													<span>$</span>
													<input type="number" class="andreani-modo-costo" value="<?php echo esc_attr( $costo_adicional ); ?>" min="0" step="1" placeholder="0" />
												</div>
												<input type="text" class="andreani-modo-motivo" value="<?php echo esc_attr( $motivo ); ?>" placeholder="<?php esc_attr_e( 'Ej: Embalaje especial', 'andreani-shipping' ); ?>" />
											</div>
										</div>
										<div class="andreani-modo-card__field andreani-modo-card__field--checkbox">
											<label>
												<input type="checkbox" class="andreani-modo-gratis" <?php checked( $envio_gratis ); ?> />
												<?php esc_html_e( 'Envío gratis para el cliente', 'andreani-shipping' ); ?>
											</label>
										</div>
										<div class="andreani-modo-card__field andreani-modo-card__field--monto <?php echo ! $envio_gratis ? 'andreani-hidden' : ''; ?>">
											<label><?php esc_html_e( 'Monto mínimo para envío gratis', 'andreani-shipping' ); ?></label>
											<div class="andreani-input-prefix">
												<span>$</span>
												<input type="number" class="andreani-modo-monto" value="<?php echo esc_attr( $envio_gratis_monto ); ?>" min="0" step="1" placeholder="0" />
											</div>
											<span class="andreani-modo-card__hint"><?php esc_html_e( 'Dejar en 0 para que siempre sea gratis', 'andreani-shipping' ); ?></span>
										</div>
									</div>
								</div>
							</div>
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

	public function process_admin_options() {
		$post_data = $this->get_post_data();
		$prefix = 'woocommerce_' . $this->id . '_';

		$errors = $this->validate_settings( $post_data, $prefix );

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

		$this->sanitize_config_por_modo( $post_data, $prefix );

		Andreani_Api_Manager::clear_settings_cache();

		$saved = parent::process_admin_options();

		if ( $saved ) {
			$cp_origen = $this->get_post_field( $post_data, $prefix . 'cp_origen' );
			$this->validate_cp_origen_post_save( $cp_origen );
		}

		return $saved;
	}

	/**
	 * Validar CP origen contra la API después de guardar.
	 * No bloquea el guardado — solo marca el estado para que el front muestre el aviso.
	 */
	private function validate_cp_origen_post_save( $cp_origen ) {
		if ( empty( $cp_origen ) || ! Andreani_Api_Utils::validate_postcode( $cp_origen ) ) {
			update_option( 'andreani_cp_origen_valid', 'no', false );
			return;
		}

		if ( ! Andreani_Api_Manager::is_api_available() ) {
			// Primera configuración — todavía no hay API. Dejamos sin validar, se chequeará en el próximo guardado.
			delete_option( 'andreani_cp_origen_valid' );
			return;
		}

		$sucursales = Andreani_Api_Manager::get_sucursales( $cp_origen );

		// null = la instancia de API no se pudo crear (problema transitorio). No marcamos estado.
		if ( null === $sucursales ) {
			delete_option( 'andreani_cp_origen_valid' );
		} elseif ( is_wp_error( $sucursales ) || empty( $sucursales['options'] ) ) {
			update_option( 'andreani_cp_origen_valid', 'no', false );
		} else {
			update_option( 'andreani_cp_origen_valid', 'yes', false );
		}
	}

	/**
	 * Sanitizar y validar el JSON de config_por_modo antes de guardarlo.
	 */
	private function sanitize_config_por_modo( $post_data, $prefix ) {
		$raw_json = $this->get_post_field( $post_data, $prefix . 'config_por_modo', '{}' );
		$config = json_decode( $raw_json, true );

		if ( ! is_array( $config ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			$_POST[ $prefix . 'config_por_modo' ] = '{}';
			return;
		}

		$sanitized = array();
		$allowed_keys = array( 'enabled', 'costo_adicional_enabled', 'costo_adicional', 'motivo', 'envio_gratis', 'envio_gratis_monto' );

		foreach ( $config as $modo => $modo_config ) {
			$modo = sanitize_text_field( $modo );
			if ( empty( $modo ) || ! is_array( $modo_config ) ) {
				continue;
			}

			$entry = array();
			foreach ( $allowed_keys as $key ) {
				if ( ! isset( $modo_config[ $key ] ) ) {
					continue;
				}

				switch ( $key ) {
					case 'enabled':
					case 'costo_adicional_enabled':
					case 'envio_gratis':
						$entry[ $key ] = (bool) $modo_config[ $key ];
						break;

					case 'costo_adicional':
					case 'envio_gratis_monto':
						$entry[ $key ] = max( 0, floatval( $modo_config[ $key ] ) );
						break;

					case 'motivo':
						$entry[ $key ] = sanitize_text_field( $modo_config[ $key ] );
						break;
				}
			}

			$sanitized[ $modo ] = $entry;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$_POST[ $prefix . 'config_por_modo' ] = wp_json_encode( $sanitized );
	}

	/**
	 * Validar todos los campos del formulario de configuración.
	 */
	private function validate_settings( $post_data, $prefix ) {
		$errors = array();

		$hash_andreani = $this->get_post_field( $post_data, $prefix . 'hash_andreani' );
		$cp_origen = $this->get_post_field( $post_data, $prefix . 'cp_origen' );

		// --- Credencial ID ---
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

		// --- Código Postal Origen ---
		if ( empty( $cp_origen ) ) {
			$errors[] = __( 'Error: El campo Código Postal Origen (*) es obligatorio.', 'andreani-shipping' );
		} elseif ( ! Andreani_Api_Utils::validate_postcode( $cp_origen ) ) {
			$errors[] = __( 'Error: El Código Postal Origen no tiene un formato válido. Debe ser 4 dígitos (ej: 1425) o formato CPA (ej: C1425ABC).', 'andreani-shipping' );
		}

		return $errors;
	}

	private function get_post_field( $post_data, $field_name, $default = '' ) {
		return isset( $post_data[ $field_name ] )
			? trim( sanitize_text_field( wp_unslash( $post_data[ $field_name ] ) ) )
			: $default;
	}

	public function calculate_shipping( $package = array() ) {
		if ( isset( $package['destination']['postcode'] ) ) {
			$package['destination']['postcode'] = Andreani_Api_Utils::normalize_postcode( $package['destination']['postcode'] );
		}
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