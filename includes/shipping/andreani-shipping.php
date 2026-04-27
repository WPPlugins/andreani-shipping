<?php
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

		$current_value   = $this->get_option( $key, 'no' );
		$is_enabled      = 'yes' === $current_value;
		$tema_actual     = $this->get_option( 'cotizador_tema', 'light' );
		$modo_actual     = $this->get_option( 'cotizador_modo', 'auto' );
		$posicion_actual = $this->get_option( 'cotizador_posicion', 'after_add_to_cart' );

		$info_svg    = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm1 15h-2v-6h2v6zm0-8h-2V7h2v2z"/></svg>';
		$chevron_svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor"><path d="M7.41 8.59L12 13.17l4.59-4.58L18 10l-6 6-6-6 1.41-1.41z"/></svg>';

		ob_start();
		?>
		<tr valign="top">
			<th scope="row" class="titledesc">
				<label for="<?php echo esc_attr( $field_key ); ?>"><?php esc_html_e( 'Cotizador en producto', 'andreani-shipping' ); ?></label>
				<?php echo wc_help_tip( __( 'Muestra un widget para cotizar el costo de envío en cada página de producto.', 'andreani-shipping' ) ); ?>
			</th>
			<td class="forminp">
				<select name="<?php echo esc_attr( $field_key ); ?>" id="<?php echo esc_attr( $field_key ); ?>" class="andreani-cotizador-enabled">
					<option value="no" <?php selected( $current_value, 'no' ); ?>><?php esc_html_e( 'Desactivado', 'andreani-shipping' ); ?></option>
					<option value="yes" <?php selected( $current_value, 'yes' ); ?>><?php esc_html_e( 'Activado', 'andreani-shipping' ); ?></option>
				</select>
			</td>
		</tr>
		<?php
		// El info box va como <tr> dentro de la misma form-table, con <th> vacío para alinearlo
		// con el select/input del field de arriba (queda en la misma columna, no ocupa ancho completo).
		// Por UX: siempre arranca colapsado — el user lo abre si quiere ver la config.
		$hidden_attr = $is_enabled ? '' : ' data-hidden="true"';
		?>
		<tr class="andreani-info-box-wrapper andreani-info-box-wrapper--attached" data-show-when-field="cotizador_producto" data-show-when-value="yes"<?php echo esc_attr( $hidden_attr ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
			<th scope="row" class="andreani-info-box-wrapper__spacer"></th>
			<td class="forminp">
				<div class="andreani-info-box" data-open="false" data-initial-open="false">
					<button type="button" class="andreani-info-box__header" aria-expanded="false">
					<span class="andreani-info-box__icon"><?php echo $info_svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
					<span class="andreani-info-box__title"><?php esc_html_e( 'Configuración del cotizador', 'andreani-shipping' ); ?></span>
					<span class="andreani-info-box__chevron"><?php echo $chevron_svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				</button>
				<div class="andreani-info-box__body">
					<div class="andreani-info-box__fields">
						<div class="andreani-info-box__field">
							<label for="<?php echo esc_attr( $modo_field_key ); ?>"><?php esc_html_e( 'Modo de inserción', 'andreani-shipping' ); ?></label>
							<select name="<?php echo esc_attr( $modo_field_key ); ?>" id="<?php echo esc_attr( $modo_field_key ); ?>" class="andreani-cotizador-modo">
								<option value="auto" <?php selected( $modo_actual, 'auto' ); ?>><?php esc_html_e( 'Automático', 'andreani-shipping' ); ?></option>
								<option value="shortcode" <?php selected( $modo_actual, 'shortcode' ); ?>><?php esc_html_e( 'Solo shortcode', 'andreani-shipping' ); ?></option>
							</select>
						</div>

						<div class="andreani-info-box__field">
							<label for="<?php echo esc_attr( $tema_field_key ); ?>"><?php esc_html_e( 'Tema', 'andreani-shipping' ); ?></label>
							<select name="<?php echo esc_attr( $tema_field_key ); ?>" id="<?php echo esc_attr( $tema_field_key ); ?>" class="andreani-cotizador-tema">
								<option value="auto" <?php selected( $tema_actual, 'auto' ); ?>><?php esc_html_e( 'Automático', 'andreani-shipping' ); ?></option>
								<option value="light" <?php selected( $tema_actual, 'light' ); ?>><?php esc_html_e( 'Claro', 'andreani-shipping' ); ?></option>
								<option value="dark" <?php selected( $tema_actual, 'dark' ); ?>><?php esc_html_e( 'Oscuro', 'andreani-shipping' ); ?></option>
							</select>
						</div>

						<div class="andreani-info-box__field andreani-cotizador-config__posicion <?php echo 'auto' !== $modo_actual ? 'andreani-hidden' : ''; ?>">
							<label for="<?php echo esc_attr( $posicion_field_key ); ?>"><?php esc_html_e( 'Posición', 'andreani-shipping' ); ?></label>
							<select name="<?php echo esc_attr( $posicion_field_key ); ?>" id="<?php echo esc_attr( $posicion_field_key ); ?>" class="andreani-cotizador-posicion">
								<option value="after_add_to_cart" <?php selected( $posicion_actual, 'after_add_to_cart' ); ?>><?php esc_html_e( 'Después del botón agregar al carrito', 'andreani-shipping' ); ?></option>
								<option value="before_add_to_cart" <?php selected( $posicion_actual, 'before_add_to_cart' ); ?>><?php esc_html_e( 'Antes del botón agregar al carrito', 'andreani-shipping' ); ?></option>
								<option value="after_price" <?php selected( $posicion_actual, 'after_price' ); ?>><?php esc_html_e( 'Después del precio', 'andreani-shipping' ); ?></option>
								<option value="floating" <?php selected( $posicion_actual, 'floating' ); ?>><?php esc_html_e( 'Flotante (esquina inferior derecha)', 'andreani-shipping' ); ?></option>
							</select>
						</div>
					</div>

					<div class="andreani-info-box__divider"></div>

					<p class="andreani-shortcodes-intro"><?php esc_html_e( 'Si elegís el modo "Solo shortcode" insertá esto en cualquier página. Hacé click para copiarlo.', 'andreani-shipping' ); ?></p>

					<div class="andreani-shortcodes-list">
						<div class="andreani-code-card andreani-copy-click" role="button" tabindex="0" data-copy-text="[andreani_cotizador]" aria-label="<?php esc_attr_e( 'Copiar shortcode [andreani_cotizador]', 'andreani-shipping' ); ?>">
							<div class="andreani-code-card__main">
								<code class="andreani-code-card__code">[andreani_cotizador]</code>
								<span class="andreani-code-card__desc"><?php esc_html_e( 'Widget de cotización en cualquier página', 'andreani-shipping' ); ?></span>
							</div>
							<div class="andreani-code-card__copy">
								<span class="andreani-code-card__copy-icon andreani-code-card__copy-icon--default" title="<?php esc_attr_e( 'Copiar', 'andreani-shipping' ); ?>">
									<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
								</span>
								<span class="andreani-code-card__copy-label andreani-code-card__copy-label--default"><?php esc_html_e( 'Copiar', 'andreani-shipping' ); ?></span>
								<span class="andreani-code-card__copy-label andreani-code-card__copy-label--success"><?php esc_html_e( 'Copiado', 'andreani-shipping' ); ?></span>
							</div>
						</div>
					</div>

					<details class="andreani-info-box__advanced andreani-code-reference">
						<summary><?php esc_html_e( 'Personalización con CSS', 'andreani-shipping' ); ?></summary>
						<div class="andreani-code-reference__inner">
							<div class="andreani-code-reference__table" role="table">
								<div class="andreani-code-reference__head" role="row">
									<span class="andreani-code-reference__cell andreani-code-reference__cell--selector" role="columnheader"><?php esc_html_e( 'Selector', 'andreani-shipping' ); ?></span>
									<span class="andreani-code-reference__cell andreani-code-reference__cell--desc" role="columnheader"><?php esc_html_e( 'Descripción', 'andreani-shipping' ); ?></span>
								</div>
								<div class="andreani-code-reference__row" role="row">
									<span class="andreani-code-reference__cell andreani-code-reference__cell--selector" role="cell"><code>.andreani-calc-widget</code></span>
									<span class="andreani-code-reference__cell andreani-code-reference__cell--desc" role="cell"><?php esc_html_e( 'Contenedor del widget', 'andreani-shipping' ); ?></span>
								</div>
								<div class="andreani-code-reference__row" role="row">
									<span class="andreani-code-reference__cell andreani-code-reference__cell--selector" role="cell"><code>.andreani-calc-postcode</code></span>
									<span class="andreani-code-reference__cell andreani-code-reference__cell--desc" role="cell"><?php esc_html_e( 'Input de código postal', 'andreani-shipping' ); ?></span>
								</div>
								<div class="andreani-code-reference__row" role="row">
									<span class="andreani-code-reference__cell andreani-code-reference__cell--selector" role="cell"><code>.andreani-calc-results</code></span>
									<span class="andreani-code-reference__cell andreani-code-reference__cell--desc" role="cell"><?php esc_html_e( 'Bloque de resultados', 'andreani-shipping' ); ?></span>
								</div>
								<div class="andreani-code-reference__row" role="row">
									<span class="andreani-code-reference__cell andreani-code-reference__cell--selector" role="cell"><code>.andreani-calc-rate</code></span>
									<span class="andreani-code-reference__cell andreani-code-reference__cell--desc" role="cell"><?php esc_html_e( 'Fila individual de tarifa', 'andreani-shipping' ); ?></span>
								</div>
							</div>
							<p class="andreani-code-reference__footer">
								<span class="andreani-code-reference__footer-icon" aria-hidden="true">
									<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm1 15h-2v-6h2v6zm0-8h-2V7h2v2z"/></svg>
								</span>
								<?php echo wp_kses( sprintf(
									/* translators: %s: ruta de personalización en WP admin */
									__( 'Editá desde %s. Los colores y tipografía se heredan de tu tema.', 'andreani-shipping' ),
									'<strong>' . esc_html__( 'Apariencia → Personalizar → CSS adicional', 'andreani-shipping' ) . '</strong>'
								), array( 'strong' => array() ) ); ?>
							</p>
						</div>
					</details>
				</div>
			</div>
			</td>
		</tr>
		<?php
		return ob_get_clean();
	}

	/**
	 * Renderiza un campo tipo "info box" expandible/colapsable.
	 *
	 * Acepta los siguientes keys en $data:
	 *  - title             (string)  Título del header del box.
	 *  - content           (string)  HTML del cuerpo (se pasa por wp_kses_post).
	 *  - show_when_field   (string)  Nombre del field WC a observar (e.g. "checkout_modo").
	 *  - show_when_value   (string)  Valor que activa la visibilidad.
	 *  - show_when_checkbox (string) Clase CSS del checkbox a observar (alternativa a show_when_field para inputs custom).
	 *  - default_open      (bool)    Si el box comienza expandido.
	 *  - icon              (string)  "info" | "code" | "bulb" | "warning".
	 *
	 * @param string $key  Clave del campo (no persiste — solo sirve para identificación).
	 * @param array  $data Configuración del campo.
	 * @return string HTML del <tr>.
	 */
	public function generate_andreani_info_box_html( $key, $data ) {
		$title            = isset( $data['title'] ) ? $data['title'] : '';
		$content          = isset( $data['content'] ) ? $data['content'] : '';
		$show_when_field  = isset( $data['show_when_field'] ) ? $data['show_when_field'] : '';
		$show_when_value  = isset( $data['show_when_value'] ) ? $data['show_when_value'] : '';
		$show_when_cb     = isset( $data['show_when_checkbox'] ) ? $data['show_when_checkbox'] : '';
		$default_open     = ! empty( $data['default_open'] );
		$icon_key         = isset( $data['icon'] ) ? $data['icon'] : 'info';
		// Modifier visual: cuando es true, el box se muestra "pegado" al field de arriba
		// (con border-left coloreado para indicar que es continuación, no opción separada).
		$attached         = ! empty( $data['attached'] );

		// SVGs de íconos
		$icons = array(
			'info'    => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm1 15h-2v-6h2v6zm0-8h-2V7h2v2z"/></svg>',
			'code'    => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor"><path d="M9.4 16.6L4.8 12l4.6-4.6L8 6l-6 6 6 6 1.4-1.4zm5.2 0l4.6-4.6-4.6-4.6L16 6l6 6-6 6-1.4-1.4z"/></svg>',
			'bulb'    => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor"><path d="M9 21c0 .55.45 1 1 1h4c.55 0 1-.45 1-1v-1H9v1zm3-19C8.14 2 5 5.14 5 9c0 2.38 1.19 4.47 3 5.74V17c0 .55.45 1 1 1h6c.55 0 1-.45 1-1v-2.26c1.81-1.27 3-3.36 3-5.74 0-3.86-3.14-7-7-7z"/></svg>',
			'warning' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor"><path d="M1 21h22L12 2 1 21zm12-3h-2v-2h2v2zm0-4h-2v-4h2v4z"/></svg>',
		);
		$chevron_svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor"><path d="M7.41 8.59L12 13.17l4.59-4.58L18 10l-6 6-6-6 1.41-1.41z"/></svg>';

		$icon_svg     = isset( $icons[ $icon_key ] ) ? $icons[ $icon_key ] : $icons['info'];
		$open_attr    = $default_open ? 'true' : 'false';
		$aria_expanded = $default_open ? 'true' : 'false';

		// Atributos de visibilidad condicional en el <tr>
		$row_data_attrs = '';
		if ( $show_when_field ) {
			$row_data_attrs .= ' data-show-when-field="' . esc_attr( $show_when_field ) . '"';
			$row_data_attrs .= ' data-show-when-value="' . esc_attr( $show_when_value ) . '"';
		}
		if ( $show_when_cb ) {
			$row_data_attrs .= ' data-show-when-checkbox="' . esc_attr( $show_when_cb ) . '"';
		}

		// Cuando la visibilidad depende de algo, la fila empieza oculta hasta que JS evalúe.
		// Para show_when_checkbox (cotizador), el PHP conoce el estado actual.
		$row_hidden = '';
		if ( $show_when_field ) {
			// JS evaluará al cargar; empezar oculto es más seguro (evita flash).
			$row_hidden = ' data-hidden="true"';
		} elseif ( $show_when_cb ) {
			// Para el cotizador, el PHP conoce el estado actual del checkbox.
			$cotizador_activo = $this->get_option( 'cotizador_producto', 'no' ) === 'yes';
			$row_hidden = $cotizador_activo ? '' : ' data-hidden="true"';
		}

		// Emitimos como <tr> dentro de la form-table con <th> vacío y el info box en la columna <td>.
		// Esto lo deja ALINEADO con el select/input del field de arriba (misma columna), en vez de
		// ocupar todo el ancho del card (que se veía inconsistente).
		//
		// El content se sanitiza con un allowed-html extendido (no wp_kses_post): el body de los
		// info boxes acepta SVGs inline, <details>, <code>, data-* attrs (para copy-clipboard) y
		// algunos roles ARIA. Todo el contenido viene de PHP del plugin (no de input de usuario),
		// así que es seguro permitir esos tags.
		$content_html = $this->kses_info_box_content( $content );

		ob_start();
		?>
		<tr class="andreani-info-box-wrapper<?php echo $attached ? ' andreani-info-box-wrapper--attached' : ''; ?>"<?php echo $row_data_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php echo $row_hidden; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
			<th scope="row" class="andreani-info-box-wrapper__spacer"></th>
			<td class="forminp">
				<div class="andreani-info-box" data-open="<?php echo esc_attr( $open_attr ); ?>" data-initial-open="<?php echo esc_attr( $open_attr ); ?>">
					<button type="button" class="andreani-info-box__header" aria-expanded="<?php echo esc_attr( $aria_expanded ); ?>">
						<span class="andreani-info-box__icon"><?php echo $icon_svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						<span class="andreani-info-box__title"><?php echo esc_html( $title ); ?></span>
						<span class="andreani-info-box__chevron"><?php echo $chevron_svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
					</button>
					<div class="andreani-info-box__body">
						<?php echo $content_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- sanitized by kses_info_box_content() above. ?>
					</div>
				</div>
			</td>
		</tr>
		<?php
		return ob_get_clean();
	}

	/**
	 * Sanitización ampliada para el contenido de info boxes.
	 *
	 * `wp_kses_post()` no permite <svg>, ni data-* arbitrarios, ni roles ARIA, ni tabindex.
	 * Pero los info boxes de este plugin usan todo eso para los "code cards" copiables y para
	 * la tabla de referencia CSS. Como el contenido viene siempre de PHP del propio plugin
	 * (no de input de usuario), es seguro permitir esos tags y attrs.
	 *
	 * @param string $content HTML a sanitizar.
	 * @return string HTML filtrado.
	 */
	protected function kses_info_box_content( $content ) {
		$base = wp_kses_allowed_html( 'post' );

		$global_attrs = array(
			'class'         => true,
			'id'            => true,
			'style'         => true,
			'title'         => true,
			'role'          => true,
			'tabindex'      => true,
			'aria-hidden'   => true,
			'aria-label'    => true,
			'aria-expanded' => true,
			'data-copy-text' => true,
			'data-open'     => true,
		);

		// Reabrimos ciertos tags útiles para el plugin (con sus attrs).
		$base['div']     = isset( $base['div'] ) ? array_merge( $base['div'], $global_attrs ) : $global_attrs;
		$base['span']    = isset( $base['span'] ) ? array_merge( $base['span'], $global_attrs ) : $global_attrs;
		$base['p']       = isset( $base['p'] ) ? array_merge( $base['p'], $global_attrs ) : $global_attrs;
		$base['code']    = isset( $base['code'] ) ? array_merge( $base['code'], $global_attrs ) : $global_attrs;
		$base['strong']  = isset( $base['strong'] ) ? array_merge( $base['strong'], $global_attrs ) : $global_attrs;
		$base['em']      = isset( $base['em'] ) ? array_merge( $base['em'], $global_attrs ) : $global_attrs;
		$base['ul']      = isset( $base['ul'] ) ? array_merge( $base['ul'], $global_attrs ) : $global_attrs;
		$base['li']      = isset( $base['li'] ) ? array_merge( $base['li'], $global_attrs ) : $global_attrs;
		$base['details'] = array_merge( $global_attrs, array( 'open' => true ) );
		$base['summary'] = $global_attrs;

		// SVG inline para íconos.
		$svg_attrs = array_merge(
			$global_attrs,
			array(
				'xmlns'              => true,
				'viewbox'            => true,
				'fill'               => true,
				'stroke'             => true,
				'stroke-width'       => true,
				'stroke-linecap'     => true,
				'stroke-linejoin'    => true,
				'width'              => true,
				'height'             => true,
				'focusable'          => true,
			)
		);
		$base['svg']      = $svg_attrs;
		$base['path']     = array( 'd' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true, 'stroke-linecap' => true, 'stroke-linejoin' => true );
		$base['circle']   = array( 'cx' => true, 'cy' => true, 'r' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true );
		$base['rect']     = array( 'x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true, 'ry' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true );
		$base['line']     = array( 'x1' => true, 'y1' => true, 'x2' => true, 'y2' => true, 'stroke' => true, 'stroke-width' => true );
		$base['polyline'] = array( 'points' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true );
		$base['polygon']  = array( 'points' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true );

		return wp_kses( $content, $base );
	}

	/**
	 * Validación del campo info box — display-only, no persiste ningún valor.
	 *
	 * @param string $key   Clave del campo.
	 * @param mixed  $value Valor recibido del POST.
	 * @return mixed Valor sin modificar.
	 */
	public function validate_andreani_info_box_field( $key, $value ) {
		// El info box es solo display, no guarda nada.
		return $value;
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
			$tipo_class = 'andr-badge--pyme';
			$info_pyme = get_option( 'andreani_pyme_info', array() );
			$cliente_email = isset( $info_pyme['email'] ) ? $info_pyme['email'] : '';
		} elseif ( ! empty( $hash_andreani ) && 'corporativo' === $tipo_cliente ) {
			$tipo_label = __( 'Corporativo', 'andreani-shipping' );
			$tipo_class = 'andr-badge--corpo';
			$info_corpo = get_option( 'andreani_corporativo_info', array() );
			$cliente_email = isset( $info_corpo['email'] ) ? $info_corpo['email'] : '';
		}

		$config_por_modo_json = $this->get_option( 'config_por_modo', '{}' );
		$config_por_modo = json_decode( $config_por_modo_json, true ) ?: array();

		$this->render_products_warning();

		// Subsets de form_fields por tab. Mantenemos el orden del array — WC respeta orden.
		$all_fields = $this->get_instance_form_fields();
		$hidden_fields = array_intersect_key( $all_fields, array_flip( array( 'tipo_cliente', 'config_por_modo' ) ) );
		$cuenta_fields = array_intersect_key( $all_fields, array_flip( array( 'hash_andreani', 'cp_origen' ) ) );
		$checkout_fields = array_intersect_key( $all_fields, array_flip( array( 'checkout_modo', 'checkout_shortcodes_info', 'checkout_force_enqueue' ) ) );
		$cotizador_fields = array_intersect_key( $all_fields, array_flip( array( 'cotizador_producto', 'cotizador_tema', 'cotizador_modo', 'cotizador_posicion' ) ) );
		$avanzado_fields = array_intersect_key( $all_fields, array_flip( array( 'mostrar_sin_decimales', 'modo_debug' ) ) );
		?>

		<div class="andreani-settings-wrapper">
			<div class="andreani-settings-loader" aria-hidden="true">
				<div class="andreani-settings-loader__spinner">
					<svg class="andreani-settings-loader__logo andreani-settings-loader__logo--bg" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 341 341">
						<g transform="translate(0,341) scale(0.1,-0.1)" fill="currentColor">
							<path d="M1852 2575 c-35 -8 -75 -16 -90 -18 -87 -14 -331 -87 -407 -122 -190 -87 -263 -126 -368 -197 -318 -214 -521 -466 -571 -711 -29 -137 -18 -233 40 -352 73 -154 253 -283 470 -340 150 -39 469 -43 674 -9 459 77 963 364 1209 687 244 321 252 631 22 854 -41 40 -78 73 -83 73 -5 0 -26 11 -47 25 -48 32 -176 82 -261 101 -96 22 -504 29 -588 9z m498 -95 c215 -32 400 -150 477 -308 36 -73 38 -80 38 -176 0 -56 -6 -123 -14 -151 -37 -132 -133 -277 -274 -411 -87 -84 -127 -110 -150 -101 -16 6 -37 71 -92 282 -111 431 -180 661 -204 689 -21 24 -59 43 -101 51 -46 8 -56 -3 -161 -180 -180 -306 -670 -1077 -712 -1122 -27 -30 -81 -30 -150 -1 -186 78 -299 217 -320 393 -9 70 -7 91 11 163 62 243 254 463 567 647 52 30 96 55 99 55 2 0 34 14 69 30 36 17 69 30 74 30 4 0 20 6 35 14 42 22 201 66 333 92 104 21 140 23 265 19 80 -3 174 -9 210 -15z m-428 -573 c29 -118 76 -320 82 -354 l6 -33 -195 0 c-107 0 -195 3 -195 7 0 14 274 462 280 457 3 -3 13 -38 22 -77z m-26 -516 l150 -1 17 -72 c38 -172 33 -193 -56 -233 -67 -29 -248 -74 -362 -91 -22 -3 -51 -7 -64 -9 -61 -10 -192 -17 -215 -11 -51 13 -51 38 -1 134 25 48 72 130 103 182 l57 95 65 5 c36 3 85 4 110 4 25 -1 113 -2 196 -3z"/>
						</g>
					</svg>
					<svg class="andreani-settings-loader__logo andreani-settings-loader__logo--fill" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 341 341">
						<g transform="translate(0,341) scale(0.1,-0.1)" fill="currentColor">
							<path d="M1852 2575 c-35 -8 -75 -16 -90 -18 -87 -14 -331 -87 -407 -122 -190 -87 -263 -126 -368 -197 -318 -214 -521 -466 -571 -711 -29 -137 -18 -233 40 -352 73 -154 253 -283 470 -340 150 -39 469 -43 674 -9 459 77 963 364 1209 687 244 321 252 631 22 854 -41 40 -78 73 -83 73 -5 0 -26 11 -47 25 -48 32 -176 82 -261 101 -96 22 -504 29 -588 9z m498 -95 c215 -32 400 -150 477 -308 36 -73 38 -80 38 -176 0 -56 -6 -123 -14 -151 -37 -132 -133 -277 -274 -411 -87 -84 -127 -110 -150 -101 -16 6 -37 71 -92 282 -111 431 -180 661 -204 689 -21 24 -59 43 -101 51 -46 8 -56 -3 -161 -180 -180 -306 -670 -1077 -712 -1122 -27 -30 -81 -30 -150 -1 -186 78 -299 217 -320 393 -9 70 -7 91 11 163 62 243 254 463 567 647 52 30 96 55 99 55 2 0 34 14 69 30 36 17 69 30 74 30 4 0 20 6 35 14 42 22 201 66 333 92 104 21 140 23 265 19 80 -3 174 -9 210 -15z m-428 -573 c29 -118 76 -320 82 -354 l6 -33 -195 0 c-107 0 -195 3 -195 7 0 14 274 462 280 457 3 -3 13 -38 22 -77z m-26 -516 l150 -1 17 -72 c38 -172 33 -193 -56 -233 -67 -29 -248 -74 -362 -91 -22 -3 -51 -7 -64 -9 -61 -10 -192 -17 -215 -11 -51 13 -51 38 -1 134 25 48 72 130 103 182 l57 95 65 5 c36 3 85 4 110 4 25 -1 113 -2 196 -3z"/>
						</g>
					</svg>
				</div>
			</div>
			<div class="andreani-settings-header">
				<h2 class="andreani-settings-header__title"><?php esc_html_e( 'Configuración de envíos', 'andreani-shipping' ); ?></h2>
				<img class="andreani-settings-header__logo" src="<?php echo esc_url( $logo_url ); ?>" alt="Andreani" />
			</div>

			<?php // Hidden fields (tipo_cliente, config_por_modo) van fuera de los tabs para que se posten igual. ?>
			<table class="form-table andreani-settings-hidden-fields" aria-hidden="true">
				<?php $this->generate_settings_html( $hidden_fields ); ?>
			</table>

			<div class="andr-tabs" data-tabs="andreani-settings">
				<nav class="andr-tabs__list" role="tablist">
					<button type="button" class="andr-tabs__item andr-tabs__item--active" data-tab="cuenta" role="tab" aria-controls="andr-panel-cuenta" aria-selected="true">
						<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor"><path d="M12 1L3 5v6c0 5.55 3.84 10.74 9 12 5.16-1.26 9-6.45 9-12V5l-9-4z"/></svg>
						<span><?php esc_html_e( 'Cuenta', 'andreani-shipping' ); ?></span>
					</button>
					<button type="button" class="andr-tabs__item" data-tab="modos" role="tab" aria-controls="andr-panel-modos" aria-selected="false">
						<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 8l-9 4-9-4 9-4 9 4z"/><path d="M3 8v8l9 4 9-4V8"/></svg>
						<span><?php esc_html_e( 'Modos de entrega', 'andreani-shipping' ); ?></span>
					</button>
					<button type="button" class="andr-tabs__item" data-tab="visualizacion" role="tab" aria-controls="andr-panel-visualizacion" aria-selected="false">
						<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="3" width="20" height="14" rx="2" ry="2"/><line x1="8" y1="21" x2="16" y2="21"/><line x1="12" y1="17" x2="12" y2="21"/></svg>
						<span><?php esc_html_e( 'Visualización', 'andreani-shipping' ); ?></span>
					</button>
					<button type="button" class="andr-tabs__item" data-tab="avanzado" role="tab" aria-controls="andr-panel-avanzado" aria-selected="false">
						<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 00.33 1.82l.06.06a2 2 0 010 2.83 2 2 0 01-2.83 0l-.06-.06a1.65 1.65 0 00-1.82-.33 1.65 1.65 0 00-1 1.51V21a2 2 0 01-2 2 2 2 0 01-2-2v-.09A1.65 1.65 0 009 19.4a1.65 1.65 0 00-1.82.33l-.06.06a2 2 0 01-2.83 0 2 2 0 010-2.83l.06-.06a1.65 1.65 0 00.33-1.82 1.65 1.65 0 00-1.51-1H3a2 2 0 01-2-2 2 2 0 012-2h.09A1.65 1.65 0 004.6 9a1.65 1.65 0 00-.33-1.82l-.06-.06a2 2 0 010-2.83 2 2 0 012.83 0l.06.06a1.65 1.65 0 001.82.33H9a1.65 1.65 0 001-1.51V3a2 2 0 012-2 2 2 0 012 2v.09a1.65 1.65 0 001 1.51 1.65 1.65 0 001.82-.33l.06-.06a2 2 0 012.83 0 2 2 0 010 2.83l-.06.06a1.65 1.65 0 00-.33 1.82V9a1.65 1.65 0 001.51 1H21a2 2 0 012 2 2 2 0 01-2 2h-.09a1.65 1.65 0 00-1.51 1z"/></svg>
						<span><?php esc_html_e( 'Avanzado', 'andreani-shipping' ); ?></span>
					</button>
				</nav>

				<div class="andr-tabs__panel andr-tabs__panel--active" data-panel="cuenta" role="tabpanel" id="andr-panel-cuenta">
					<?php if ( ! empty( $cliente_email ) || ! empty( $tipo_label ) ) : ?>
						<div class="andreani-cliente-summary andreani-cliente-info" role="status">
							<div class="andreani-cliente-summary__check" aria-hidden="true">
								<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
							</div>
							<div class="andreani-cliente-summary__content">
								<span class="andreani-cliente-summary__label"><?php esc_html_e( 'Cuenta vinculada', 'andreani-shipping' ); ?></span>
								<?php if ( ! empty( $cliente_email ) ) : ?>
									<span class="andreani-cliente-summary__email"><?php echo esc_html( $cliente_email ); ?></span>
								<?php endif; ?>
							</div>
							<?php if ( ! empty( $tipo_label ) ) : ?>
								<span class="andr-badge <?php echo esc_attr( $tipo_class ); ?>">
									<?php echo esc_html( $tipo_label ); ?>
								</span>
							<?php endif; ?>
						</div>
					<?php endif; ?>
					<div class="andreani-section">
						<h3 class="andreani-section-heading andreani-section-heading--with-icon">
							<span class="andreani-section-heading__icon" aria-hidden="true">
								<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
							</span>
							<span class="andreani-section-heading__title"><?php esc_html_e( 'Identidad y origen', 'andreani-shipping' ); ?></span>
						</h3>
						<p class="andreani-section-description"><?php esc_html_e( 'Tu credencial de Andreani y el código postal desde donde despachás los envíos.', 'andreani-shipping' ); ?></p>
						<table class="form-table">
							<?php $this->generate_settings_html( $cuenta_fields ); ?>
						</table>
					</div>
				</div>

				<div class="andr-tabs__panel" data-panel="modos" role="tabpanel" id="andr-panel-modos">
					<?php
					if ( empty( $hash_andreani ) ) :
					?>
						<div class="andreani-empty-state">
							<div class="andreani-empty-state__icon" aria-hidden="true">
								<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M32 6L8 16v14c0 13.3 10.2 24.6 24 28 13.8-3.4 24-14.7 24-28V16L32 6z"/><path d="M22 32l8 8 14-14"/></svg>
							</div>
							<h3 class="andreani-empty-state__title"><?php esc_html_e( 'Configurá tu credencial primero', 'andreani-shipping' ); ?></h3>
							<p class="andreani-empty-state__desc"><?php echo wp_kses( __( 'Para ver tus modos de entrega, primero ingresá tu Credencial ID en la pestaña <strong>Cuenta</strong>.', 'andreani-shipping' ), array( 'strong' => array() ) ); ?></p>
							<button type="button" class="andr-btn andr-btn--primary andr-btn--sm andreani-empty-state__cta" data-goto-tab="cuenta"><?php esc_html_e( 'Ir a Cuenta', 'andreani-shipping' ); ?></button>
						</div>
					<?php
					elseif ( 'corporativo' === $tipo_cliente ) :
						$info_corporativo = get_option( 'andreani_corporativo_info', array() );
						$contratos_raw = isset( $info_corporativo['contratos'] ) ? $info_corporativo['contratos'] : array();
						$contratos = $this->filter_unique_contratos( $contratos_raw, array( 'paquetes', 'encomienda', 'bigger' ) );

						if ( ! empty( $contratos ) ) :
							$total_contratos = count( $contratos );
							$habilitados_corpo = $this->count_enabled_modos( $contratos, $config_por_modo );
							$stats_state_corpo = $habilitados_corpo === $total_contratos ? 'all' : ( $habilitados_corpo > 0 ? 'partial' : 'none' );
					?>
						<h3 class="andreani-section-heading andreani-section-heading--with-action andreani-section-heading--with-icon">
							<span class="andreani-section-heading__icon" aria-hidden="true">
								<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 8l-9 4-9-4 9-4 9 4z"/><path d="M3 8v8l9 4 9-4V8"/></svg>
							</span>
							<span class="andreani-section-heading__title"><?php esc_html_e( 'Contratos disponibles', 'andreani-shipping' ); ?></span>
							<span class="andreani-contratos-stats andreani-contratos-stats--<?php echo esc_attr( $stats_state_corpo ); ?>" data-total="<?php echo esc_attr( $total_contratos ); ?>"><?php esc_html_e( 'Habilitados', 'andreani-shipping' ); ?> <span class="andreani-contratos-stats__count"><?php echo esc_html( $habilitados_corpo ); ?>/<?php echo esc_html( $total_contratos ); ?></span></span>
							<button type="button" class="andr-btn andr-btn--ghost andr-btn--sm andreani-refresh-contratos" data-nonce="<?php echo esc_attr( wp_create_nonce( 'andreani_refresh_contratos' ) ); ?>">
								<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M17.65 6.35C16.2 4.9 14.21 4 12 4c-4.42 0-7.99 3.58-7.99 8s3.57 8 7.99 8c3.73 0 6.84-2.55 7.73-6h-2.08c-.82 2.33-3.04 4-5.65 4-3.31 0-6-2.69-6-6s2.69-6 6-6c1.66 0 3.14.69 4.22 1.78L13 11h7V4l-2.35 2.35z"/></svg>
								<?php esc_html_e( 'Actualizar', 'andreani-shipping' ); ?>
							</button>
						</h3>
						<p class="andreani-section-description"><?php esc_html_e( 'Habilitá los servicios de Andreani que querés ofrecer y configurá costos adicionales o envío gratis por modo.', 'andreani-shipping' ); ?></p>
						<div class="andreani-modos-panel andreani-modos-panel--contratos andreani-modos-panel--seamless" data-card="contratos-corpo">
							<div class="andreani-modos-panel__body">
								<p class="andreani-contratos-description"><?php esc_html_e( 'Configurá cada modo de entrega según tus necesidades.', 'andreani-shipping' ); ?></p>
								<div class="andreani-modos-list">
									<?php foreach ( $contratos as $contrato ) :
										$this->render_modo_card( $contrato, $config_por_modo, true );
									endforeach; ?>
								</div>
							</div>
						</div>
					<?php
						else :
					?>
						<div class="andreani-empty-state">
							<div class="andreani-empty-state__icon" aria-hidden="true">
								<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M8 18l24-12 24 12-24 12L8 18z"/><path d="M8 18v22l24 12 24-12V18"/><line x1="32" y1="30" x2="32" y2="52"/></svg>
							</div>
							<h3 class="andreani-empty-state__title"><?php esc_html_e( 'No hay contratos cargados todavía', 'andreani-shipping' ); ?></h3>
							<p class="andreani-empty-state__desc"><?php esc_html_e( 'Probá presionar Actualizar o revisá tu credencial en la pestaña Cuenta.', 'andreani-shipping' ); ?></p>
							<button type="button" class="andr-btn andr-btn--primary andr-btn--sm andreani-refresh-contratos andreani-empty-state__cta" data-nonce="<?php echo esc_attr( wp_create_nonce( 'andreani_refresh_contratos' ) ); ?>">
								<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M17.65 6.35C16.2 4.9 14.21 4 12 4c-4.42 0-7.99 3.58-7.99 8s3.57 8 7.99 8c3.73 0 6.84-2.55 7.73-6h-2.08c-.82 2.33-3.04 4-5.65 4-3.31 0-6-2.69-6-6s2.69-6 6-6c1.66 0 3.14.69 4.22 1.78L13 11h7V4l-2.35 2.35z"/></svg>
								<?php esc_html_e( 'Actualizar', 'andreani-shipping' ); ?>
							</button>
						</div>
					<?php
						endif;
					elseif ( 'pyme' === $tipo_cliente ) :
						$info_pyme = get_option( 'andreani_pyme_info', array() );
						$contratos_pyme_raw = isset( $info_pyme['contratos'] ) ? $info_pyme['contratos'] : array();

						$orden_modos = array( 'llega hoy', 'estándar', 'sucursal', 'bigger' );
						$contratos_pyme = $this->filter_unique_contratos( $contratos_pyme_raw );
						usort( $contratos_pyme, function( $a, $b ) use ( $orden_modos ) {
							$pos_a = array_search( strtolower( $a['modoDeEntregaNombre'] ), $orden_modos );
							$pos_b = array_search( strtolower( $b['modoDeEntregaNombre'] ), $orden_modos );
							$pos_a = $pos_a === false ? 999 : $pos_a;
							$pos_b = $pos_b === false ? 999 : $pos_b;
							return $pos_a - $pos_b;
						} );

						if ( ! empty( $contratos_pyme ) ) :
							$total_pyme = count( $contratos_pyme );
							$habilitados_pyme = $this->count_enabled_modos( $contratos_pyme, $config_por_modo );
							$stats_state_pyme = $habilitados_pyme === $total_pyme ? 'all' : ( $habilitados_pyme > 0 ? 'partial' : 'none' );
					?>
						<h3 class="andreani-section-heading andreani-section-heading--with-action andreani-section-heading--with-icon">
							<span class="andreani-section-heading__icon" aria-hidden="true">
								<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 8l-9 4-9-4 9-4 9 4z"/><path d="M3 8v8l9 4 9-4V8"/></svg>
							</span>
							<span class="andreani-section-heading__title"><?php esc_html_e( 'Modos de entrega', 'andreani-shipping' ); ?></span>
							<span class="andreani-contratos-stats andreani-contratos-stats--<?php echo esc_attr( $stats_state_pyme ); ?>" data-total="<?php echo esc_attr( $total_pyme ); ?>"><?php esc_html_e( 'Habilitados', 'andreani-shipping' ); ?> <span class="andreani-contratos-stats__count"><?php echo esc_html( $habilitados_pyme ); ?>/<?php echo esc_html( $total_pyme ); ?></span></span>
						</h3>
						<p class="andreani-section-description"><?php esc_html_e( 'Habilitá los servicios de Andreani que querés ofrecer y configurá costos adicionales o envío gratis por modo.', 'andreani-shipping' ); ?></p>
						<div class="andreani-modos-panel andreani-modos-panel--contratos andreani-modos-panel--seamless" data-card="contratos-pyme">
							<div class="andreani-modos-panel__body">
								<p class="andreani-contratos-description"><?php esc_html_e( 'Configurá cada modo de entrega según tus necesidades.', 'andreani-shipping' ); ?></p>
								<div class="andreani-modos-list">
									<?php foreach ( $contratos_pyme as $contrato ) :
										$this->render_modo_card( $contrato, $config_por_modo );
									endforeach; ?>
								</div>
							</div>
						</div>
					<?php
						else :
					?>
						<div class="andreani-empty-state">
							<div class="andreani-empty-state__icon" aria-hidden="true">
								<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M8 18l24-12 24 12-24 12L8 18z"/><path d="M8 18v22l24 12 24-12V18"/><line x1="32" y1="30" x2="32" y2="52"/></svg>
							</div>
							<h3 class="andreani-empty-state__title"><?php esc_html_e( 'No hay modos de entrega cargados', 'andreani-shipping' ); ?></h3>
							<p class="andreani-empty-state__desc"><?php esc_html_e( 'Revisá tu credencial en la pestaña Cuenta.', 'andreani-shipping' ); ?></p>
						</div>
					<?php
						endif;
					endif;
					?>
				</div>

				<div class="andr-tabs__panel" data-panel="visualizacion" role="tabpanel" id="andr-panel-visualizacion">
					<div class="andreani-section">
						<h3 class="andreani-section-heading andreani-section-heading--with-icon">
							<span class="andreani-section-heading__icon" aria-hidden="true">
								<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 002 1.61h9.72a2 2 0 002-1.61L23 6H6"/></svg>
							</span>
							<span class="andreani-section-heading__title"><?php esc_html_e( 'Renderizado del checkout', 'andreani-shipping' ); ?></span>
						</h3>
						<p class="andreani-section-description"><?php esc_html_e( 'Cómo aparecen los campos de Andreani en el checkout. Usá el modo Manual con shortcodes si tu tema o page builder no muestra los campos automáticamente.', 'andreani-shipping' ); ?></p>
						<table class="form-table">
							<?php $this->generate_settings_html( $checkout_fields ); ?>
						</table>
					</div>

					<div class="andreani-section">
						<h3 class="andreani-section-heading andreani-section-heading--with-icon">
							<span class="andreani-section-heading__icon" aria-hidden="true">
								<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="2" width="16" height="20" rx="2"/><line x1="8" y1="6" x2="16" y2="6"/><line x1="8" y1="10" x2="16" y2="10"/><line x1="8" y1="14" x2="12" y2="14"/></svg>
							</span>
							<span class="andreani-section-heading__title"><?php esc_html_e( 'Cotizador en producto', 'andreani-shipping' ); ?></span>
						</h3>
						<p class="andreani-section-description"><?php esc_html_e( 'Widget que permite a tus clientes calcular el costo de envío directo desde la página de producto, sin tener que llegar al checkout.', 'andreani-shipping' ); ?></p>
						<table class="form-table">
							<?php $this->generate_settings_html( $cotizador_fields ); ?>
						</table>
					</div>
				</div>

				<div class="andr-tabs__panel" data-panel="avanzado" role="tabpanel" id="andr-panel-avanzado">
					<div class="andreani-section">
						<h3 class="andreani-section-heading andreani-section-heading--with-icon">
							<span class="andreani-section-heading__icon" aria-hidden="true">
								<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/></svg>
							</span>
							<span class="andreani-section-heading__title"><?php esc_html_e( 'Opciones técnicas', 'andreani-shipping' ); ?></span>
						</h3>
						<p class="andreani-section-description"><?php esc_html_e( 'Configuración para diagnóstico y formato de costos. Solo activá el modo debug si estás resolviendo un problema concreto.', 'andreani-shipping' ); ?></p>
						<table class="form-table">
							<?php $this->generate_settings_html( $avanzado_fields ); ?>
						</table>
					</div>
				</div>
			</div>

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

			// Si el admin guardó una credencial nueva (no vacía), remover el flag
			// de "expirada" — el notice va a dejar de aparecer para esta instancia.
			$hash_saved = $this->get_post_field( $post_data, $prefix . 'hash_andreani' );
			if ( ! empty( $hash_saved ) && class_exists( 'Andreani_Upgrader' ) ) {
				$option_name = 'woocommerce_' . $this->id . '_' . $this->instance_id . '_settings';
				Andreani_Upgrader::clear_expired_credential_flag( $option_name );
			}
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
			// Normalizar la key a slug ascii-safe. Así corpo/pyme quedan alineados
			// y evitamos problemas de matching por acentos o espacios.
			$modo_key = Andreani_Api_Utils::normalize_modo_key( $modo );
			if ( '' === $modo_key || ! is_array( $modo_config ) ) {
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

			// Si el mismo slug ya se escribió, fusionar — gana el primero (ya tiene datos),
			// el segundo completa campos ausentes. Evita que una key vieja sin acento pise una nueva.
			if ( isset( $sanitized[ $modo_key ] ) ) {
				$sanitized[ $modo_key ] = array_merge( $entry, $sanitized[ $modo_key ] );
			} else {
				$sanitized[ $modo_key ] = $entry;
			}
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

	private function get_productos_sin_datos() {
		global $wpdb;

		return $wpdb->get_col(
			"SELECT DISTINCT p.ID
			FROM {$wpdb->posts} p
			WHERE p.post_type = 'product'
			AND p.post_status = 'publish'
			AND (
				NOT EXISTS (SELECT 1 FROM {$wpdb->postmeta} pm WHERE pm.post_id = p.ID AND pm.meta_key = '_weight' AND pm.meta_value != '')
				OR NOT EXISTS (SELECT 1 FROM {$wpdb->postmeta} pm WHERE pm.post_id = p.ID AND pm.meta_key = '_length' AND pm.meta_value != '')
				OR NOT EXISTS (SELECT 1 FROM {$wpdb->postmeta} pm WHERE pm.post_id = p.ID AND pm.meta_key = '_width' AND pm.meta_value != '')
				OR NOT EXISTS (SELECT 1 FROM {$wpdb->postmeta} pm WHERE pm.post_id = p.ID AND pm.meta_key = '_height' AND pm.meta_value != '')
			)"
		);
	}

	private function render_products_warning() {
		$productos_sin_datos = $this->get_productos_sin_datos();

		if ( empty( $productos_sin_datos ) ) {
			return;
		}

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
		<?php
	}

	private function filter_unique_contratos( $contratos_raw, $tipos_permitidos = null ) {
		$contratos_filtrados = $contratos_raw;

		if ( null !== $tipos_permitidos ) {
			$contratos_filtrados = array_filter( $contratos_raw, function( $contrato ) use ( $tipos_permitidos ) {
				$tipo = isset( $contrato['tipoDeEnvioNombre'] ) ? strtolower( $contrato['tipoDeEnvioNombre'] ) : '';
				return in_array( $tipo, $tipos_permitidos, true );
			} );
		}

		$contratos = array();
		$modos_vistos = array();
		foreach ( $contratos_filtrados as $contrato ) {
			$modo = $contrato['modoDeEntregaNombre'];
			if ( ! in_array( $modo, $modos_vistos, true ) ) {
				$modos_vistos[] = $modo;
				$contratos[] = $contrato;
			}
		}

		return $contratos;
	}

	/**
	 * Busca la config de un modo en el JSON de config_por_modo.
	 * Primero intenta con la key normalizada (slug ascii) y, si no encuentra,
	 * hace fallback a la key cruda para compatibilidad con configuraciones
	 * guardadas antes de la normalización (1.4.10 y previas).
	 *
	 * @param array  $config_por_modo Array decodificado de config_por_modo.
	 * @param string $modo_id         Nombre del modo tal como viene del API.
	 * @return array
	 */
	private function get_modo_config( $config_por_modo, $modo_id ) {
		$modo_key = Andreani_Api_Utils::normalize_modo_key( $modo_id );
		if ( '' !== $modo_key && isset( $config_por_modo[ $modo_key ] ) ) {
			return $config_por_modo[ $modo_key ];
		}
		if ( isset( $config_por_modo[ $modo_id ] ) ) {
			return $config_por_modo[ $modo_id ];
		}
		return array();
	}

	private function count_enabled_modos( $contratos, $config_por_modo ) {
		$habilitados = 0;
		foreach ( $contratos as $c ) {
			$modo_config = $this->get_modo_config( $config_por_modo, $c['modoDeEntregaNombre'] );
			$is_enabled = isset( $modo_config['enabled'] ) ? $modo_config['enabled'] : true;
			if ( $is_enabled ) {
				$habilitados++;
			}
		}
		return $habilitados;
	}

	private function render_modo_card( $contrato, $config_por_modo, $show_detail = false ) {
		$modo_id = $contrato['modoDeEntregaNombre'];
		$modo_key = Andreani_Api_Utils::normalize_modo_key( $modo_id );
		$modo_config = $this->get_modo_config( $config_por_modo, $modo_id );
		$is_enabled = isset( $modo_config['enabled'] ) ? $modo_config['enabled'] : true;
		$costo_adicional_enabled = isset( $modo_config['costo_adicional_enabled'] ) ? $modo_config['costo_adicional_enabled'] : false;
		$costo_adicional = isset( $modo_config['costo_adicional'] ) ? $modo_config['costo_adicional'] : '';
		$motivo = isset( $modo_config['motivo'] ) ? $modo_config['motivo'] : '';
		$envio_gratis = isset( $modo_config['envio_gratis'] ) ? $modo_config['envio_gratis'] : false;
		$envio_gratis_monto = isset( $modo_config['envio_gratis_monto'] ) ? $modo_config['envio_gratis_monto'] : '0';
		?>
							<div class="andreani-modo-card andreani-modo-card--collapsed <?php echo ! $is_enabled ? 'andreani-modo-card--disabled' : ''; ?>" data-modo="<?php echo esc_attr( $modo_key ); ?>">
								<div class="andreani-modo-card__header">
									<label class="andreani-modo-card__toggle" onclick="event.stopPropagation();">
										<input type="checkbox" class="andreani-modo-enabled" <?php checked( $is_enabled ); ?> />
										<span class="andreani-modo-card__slider"></span>
									</label>
									<div class="andreani-modo-card__info">
										<span class="andreani-modo-card__name"><?php echo esc_html( ucfirst( $contrato['modoDeEntregaNombre'] ) ); ?></span>
										<?php if ( $show_detail ) : ?>
										<span class="andreani-modo-card__detail"><?php echo esc_html( $contrato['tipoDeEnvioNombre'] ); ?> - <?php echo esc_html( $contrato['numeroDeContrato'] ); ?></span>
										<?php endif; ?>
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
		<?php
	}

	private function is_mixed_cart( $package ) {
		if ( empty( $package['contents'] ) ) {
			return false;
		}

		$has_bigger   = false;
		$has_standard = false;

		foreach ( $package['contents'] as $values ) {
			$product = $values['data'];

			if ( ! $product->needs_shipping() ) {
				continue;
			}

			$product_id = $product->get_id();
			if ( Andreani_Product_Bultos::is_bigger_product( $product_id ) ) {
				$has_bigger = true;
			} else {
				$has_standard = true;
			}

			if ( $has_bigger && $has_standard ) {
				return true;
			}
		}

		return false;
	}

	public function calculate_shipping( $package = array() ) {
		if ( $this->is_mixed_cart( $package ) ) {
			Andreani_Utils::andreani_log( '[COTIZACION] Carrito mixto (Bigger + paquetería estándar) — no se cotiza.', 'warning' );
			return;
		}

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
