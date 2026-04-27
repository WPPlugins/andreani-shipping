<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

class Andreani_Shipments_List extends WP_List_Table {

	const PER_PAGE = 20;

	// Estados del envío en el modelo nuevo. La fuente de verdad es el meta
	// `_order_andreani_shipping_status` que la API va a setear vía webhooks
	// (eventos: empaquetado / en camino / entregado). Para órdenes que aún no
	// tienen ese meta, `compute_shipping_status()` lo deriva de los meta viejos
	// (`_order_andreani_created`, `_andreani_*_shipped`).
	const SHIPPING_STATUS_NOT_PACKAGED = 'not_packaged';
	const SHIPPING_STATUS_PACKAGED     = 'packaged';
	const SHIPPING_STATUS_READY        = 'ready';
	const SHIPPING_STATUS_IN_TRANSIT   = 'in_transit';
	const SHIPPING_STATUS_DELIVERED    = 'delivered';
	const SHIPPING_STATUS_ERROR        = 'error';

	// Estado de pago — solo aplica a Pyme. Pasa de pending a paid cuando el
	// merchant carga el `_andreani_pyme_manual_tracking` (señal de que pagó
	// el envío desde el portal de Pymes Andreani).
	const PAYMENT_STATUS_PENDING = 'pending';
	const PAYMENT_STATUS_PAID    = 'paid';

	const META_SHIPPING_STATUS = '_order_andreani_shipping_status';

	public function __construct() {
		parent::__construct( array(
			'singular' => __( 'Envío', 'andreani-shipping' ),
			'plural'   => __( 'Envíos', 'andreani-shipping' ),
			'ajax'     => true,
		) );
	}

	public function get_columns() {
		$columns = array(
			'cb'           => '<input type="checkbox" />',
			'order_number' => __( 'Pedido', 'andreani-shipping' ),
			'customer'     => __( 'Cliente', 'andreani-shipping' ),
			'destination'  => __( 'Destino', 'andreani-shipping' ),
			'client_type'  => __( 'Tipo', 'andreani-shipping' ),
			'payment'      => __( 'Pago', 'andreani-shipping' ),
			'status'       => __( 'Estado', 'andreani-shipping' ),
			'tracking'     => __( 'Nro Seguimiento', 'andreani-shipping' ),
			'date'         => __( 'Fecha', 'andreani-shipping' ),
			'actions'      => __( 'Acciones', 'andreani-shipping' ),
		);

		return $columns;
	}

	public function get_sortable_columns() {
		return array(
			'order_number' => array( 'order_id', false ),
			'date'         => array( 'date', true ),
			'client_type'  => array( 'client_type', false ),
			'status'       => array( 'status', false ),
		);
	}

	public function column_cb( $item ) {
		return sprintf(
			'<input type="checkbox" name="order_ids[]" value="%s" />',
			esc_attr( $item['order_id'] )
		);
	}

	public function column_order_number( $item ) {
		$order_url = $this->get_order_edit_url( $item['order_id'] );
		return sprintf(
			'<a href="%s" target="_blank" rel="noopener" class="andreani-order-number"><span class="andreani-order-number__hash">#</span><span class="andreani-order-number__num">%s</span></a>',
			esc_url( $order_url ),
			esc_html( $item['order_number'] )
		);
	}

	public function column_customer( $item ) {
		$name = esc_html( $item['customer_name'] );
		$dni  = ! empty( $item['dni'] ) ? '<br><small>DNI: ' . esc_html( $item['dni'] ) . '</small>' : '';
		return $name . $dni;
	}

	public function column_destination( $item ) {
		$city = $item['shipping_city'];
		$cp   = $item['shipping_postcode'];

		if ( empty( $city ) && empty( $cp ) ) {
			return '<span class="andreani-destination--empty">-</span>';
		}

		$parts = array_filter( array( $city, $cp ) );
		return '<span class="andreani-destination">' . esc_html( implode( ', ', $parts ) ) . '</span>';
	}

	public function column_client_type( $item ) {
		$type = $item['client_type'];
		$label = 'corporativo' === $type ? 'Corpo' : 'Pyme';
		$class = 'corporativo' === $type ? 'andr-badge--corpo' : 'andr-badge--pyme';

		return sprintf(
			'<span class="andr-badge %s">%s</span>',
			esc_attr( $class ),
			esc_html( $label )
		);
	}

	public function column_payment( $item ) {
		$payment = isset( $item['payment_status'] ) ? $item['payment_status'] : '';

		if ( '' === $payment ) {
			return '<span class="andreani-payment--na">—</span>';
		}

		$config = self::get_payment_status_config( $payment );

		return sprintf(
			'<span class="andr-badge %s" title="%s">%s</span>',
			esc_attr( $config['class'] ),
			esc_attr( $config['hint'] ),
			esc_html( $config['label'] )
		);
	}

	public function column_status( $item ) {
		$shipping_status = isset( $item['shipping_status'] ) ? $item['shipping_status'] : self::SHIPPING_STATUS_ERROR;
		$is_pyme         = ! empty( $item['is_pyme'] );

		$config = self::get_shipping_status_config( $shipping_status, $is_pyme );

		$output = sprintf(
			'<span class="andr-status %s" title="%s">%s%s</span>',
			esc_attr( $config['class'] ),
			esc_attr( $config['hint'] ),
			$config['icon'], // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG estatico interno.
			esc_html( $config['label'] )
		);

		return $output;
	}

	public function column_tracking( $item ) {
		$tracking = $item['display_tracking'];

		if ( empty( $tracking ) ) {
			return '<span class="andreani-tracking--empty">-</span>';
		}

		return sprintf(
			'<code class="andreani-tracking-code andreani-copy-click" data-tracking="%s" title="%s">%s</code>',
			esc_attr( $tracking ),
			esc_attr__( 'Click para copiar', 'andreani-shipping' ),
			esc_html( $tracking )
		);
	}

	public function column_date( $item ) {
		$date = $item['date_created'];
		if ( empty( $date ) ) {
			return '-';
		}

		$timestamp = strtotime( $date );
		return sprintf(
			'<span title="%s">%s</span>',
			esc_attr( date_i18n( 'Y-m-d H:i:s', $timestamp ) ),
			esc_html( date_i18n( 'd/m/Y', $timestamp ) )
		);
	}

	public function column_actions( $item ) {
		$actions = array();

		if ( ! empty( $item['display_tracking'] ) ) {
			$tracking_url = 'https://www.andreani.com/envio/' . rawurlencode( $item['display_tracking'] );
			$actions[] = sprintf(
				'<a href="%s" target="_blank" rel="noopener" class="andr-btn andr-btn--icon andr-btn--ghost andr-btn--sm" title="%s">
					<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
				</a>',
				esc_url( $tracking_url ),
				esc_attr__( 'Ver seguimiento', 'andreani-shipping' )
			);
		}

		if ( 'corporativo' === $item['client_type'] && ! empty( $item['display_tracking'] ) ) {
			$actions[] = sprintf(
				'<button type="button" class="andr-btn andr-btn--icon andr-btn--ghost andr-btn--sm andreani-download-label"
					data-order-id="%s"
					data-ajax-url="%s"
					data-action="andreani_get_etiqueta"
					data-nonce="%s"
					title="%s">
					<span class="dashicons dashicons-media-document"></span>
				</button>',
				esc_attr( $item['order_id'] ),
				esc_url( admin_url( 'admin-ajax.php' ) ),
				esc_attr( wp_create_nonce( 'andreani_get_etiqueta' ) ),
				esc_attr__( 'Descargar etiqueta', 'andreani-shipping' )
			);
		}

		if ( ! empty( $item['can_mark_shipped'] ) ) {
			$actions[] = sprintf(
				'<button type="button" class="andr-btn andr-btn--icon andr-btn--ghost andr-btn--sm andreani-mark-shipped"
					data-order-id="%s"
					data-order-number="%s"
					data-client-type="%s"
					data-andreani-id="%s"
					title="%s">
					<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 3h15v13H1z"/><path d="M16 8h4l3 3v5h-7V8z"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg>
				</button>',
				esc_attr( $item['order_id'] ),
				esc_attr( $item['order_number'] ),
				esc_attr( $item['client_type'] ),
				esc_attr( $item['andreani_pedido_id'] ),
				esc_attr__( 'Marcar como enviado', 'andreani-shipping' )
			);
		}

		if ( ! empty( $item['can_edit_tracking'] ) ) {
			$title = $item['is_pyme']
				? __( 'Editar seguimiento', 'andreani-shipping' )
				: __( 'Estado del envío', 'andreani-shipping' );
			$actions[] = sprintf(
				'<button type="button" class="andr-btn andr-btn--icon andr-btn--ghost andr-btn--sm andreani-edit-tracking"
					data-order-id="%s"
					data-order-number="%s"
					data-andreani-id="%s"
					data-tracking="%s"
					data-corpo-tracking="%s"
					data-delivery-mode="%s"
					data-is-pyme="%s"
					title="%s">
					<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg>
				</button>',
				esc_attr( $item['order_id'] ),
				esc_attr( $item['order_number'] ),
				esc_attr( $item['andreani_pedido_id'] ),
				esc_attr( $item['manual_tracking'] ),
				esc_attr( $item['display_tracking'] ),
				esc_attr( $item['delivery_mode'] ),
				esc_attr( $item['is_pyme'] ? 'true' : 'false' ),
				esc_attr( $title )
			);
		}

		if ( 'error' === $item['andreani_status'] && $item['can_retry'] ) {
			$actions[] = sprintf(
				'<button type="button" class="andr-btn andr-btn--icon andr-btn--ghost andr-btn--sm andreani-retry"
					data-order-id="%s"
					data-ajax-url="%s"
					data-action="andreani_retry_order"
					data-nonce="%s"
					title="%s">
					<span class="dashicons dashicons-update"></span>
				</button>',
				esc_attr( $item['order_id'] ),
				esc_url( admin_url( 'admin-ajax.php' ) ),
				esc_attr( wp_create_nonce( 'andreani_retry_order' ) ),
				esc_attr__( 'Reintentar', 'andreani-shipping' )
			);
		}

		if ( empty( $actions ) ) {
			return '<span class="andreani-actions--empty">-</span>';
		}

		return '<div class="andreani-actions">' . implode( '', $actions ) . '</div>';
	}

	public function no_items() {
		esc_html_e( 'No se encontraron envios de Andreani.', 'andreani-shipping' );
	}

	protected function extra_tablenav( $which ) {
		if ( 'top' !== $which ) {
			return;
		}

		$client_type    = isset( $_REQUEST['client_type'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['client_type'] ) ) : '';
		$status         = isset( $_REQUEST['andreani_status'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['andreani_status'] ) ) : '';
		$is_pyme_config = 'pyme' === Andreani_Api_Manager::get_client_type();

		$success_label = $is_pyme_config
			? __( 'Por pagar', 'andreani-shipping' )
			: __( 'Listo', 'andreani-shipping' );
		?>
		<div class="alignleft actions">
			<select name="client_type">
				<option value=""><?php esc_html_e( 'Todos los tipos', 'andreani-shipping' ); ?></option>
				<option value="pyme" <?php selected( $client_type, 'pyme' ); ?>><?php esc_html_e( 'Pyme', 'andreani-shipping' ); ?></option>
				<option value="corporativo" <?php selected( $client_type, 'corporativo' ); ?>><?php esc_html_e( 'Corporativo', 'andreani-shipping' ); ?></option>
			</select>

			<select name="andreani_status">
				<option value=""><?php esc_html_e( 'Todos los estados', 'andreani-shipping' ); ?></option>
				<option value="pending" <?php selected( $status, 'pending' ); ?>><?php esc_html_e( 'Pendiente', 'andreani-shipping' ); ?></option>
				<option value="success" <?php selected( $status, 'success' ); ?>><?php echo esc_html( $success_label ); ?></option>
				<option value="shipped" <?php selected( $status, 'shipped' ); ?>><?php esc_html_e( 'Enviado', 'andreani-shipping' ); ?></option>
				<option value="error" <?php selected( $status, 'error' ); ?>><?php esc_html_e( 'Error', 'andreani-shipping' ); ?></option>
			</select>

			<?php submit_button( __( 'Filtrar', 'andreani-shipping' ), '', 'filter_action', false ); ?>
		</div>
		<?php
	}

	public function get_bulk_actions() {
		return array(
			'bulk_mark_shipped' => __( 'Marcar como enviados', 'andreani-shipping' ),
		);
	}

	/**
	 * Imprime el `<tr>` principal y un `<tr.andreani-detail-row>` adyacente con el
	 * detalle eager-loaded — el toggle es 100% client-side, sin AJAX al expandir.
	 *
	 * `tabindex="0"` habilita Tab + Enter/Space sobre el row para accesibilidad.
	 */
	public function single_row( $item ) {
		$order_id = $item['order_id'];
		echo '<tr data-order-id="' . esc_attr( $order_id ) . '" tabindex="0">';
		$this->single_row_columns( $item );
		echo '</tr>';

		$detail_html = self::render_shipment_detail( $order_id );
		if ( '' === $detail_html ) {
			// Si la orden desapareció entre la query y el render, evitamos emitir el
			// detail row para no dejar un `<tr>` huérfano que rompa el layout.
			return;
		}

		$col_count = count( $this->get_columns() );
		echo '<tr class="andreani-detail-row" data-detail-for="' . esc_attr( $order_id ) . '">';
		echo '<td colspan="' . absint( $col_count ) . '" class="andreani-detail-row__cell">';
		echo '<div class="andreani-detail-row__content">';
		echo $detail_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML interno escapado en render_shipment_detail
		echo '</div>';
		echo '</td>';
		echo '</tr>';
	}

	public function prepare_items() {
		$columns  = $this->get_columns();
		$hidden   = array();
		$sortable = $this->get_sortable_columns();

		$this->_column_headers = array( $columns, $hidden, $sortable );

		$per_page     = self::PER_PAGE;
		$current_page = $this->get_pagenum();

		$args = $this->build_query_args( $current_page, $per_page );
		$data = $this->get_shipments_data( $args );

		$this->items = $data['items'];

		$this->set_pagination_args( array(
			'total_items' => $data['total'],
			'per_page'    => $per_page,
			'total_pages' => ceil( $data['total'] / $per_page ),
		) );
	}

	private function build_query_args( $current_page, $per_page ) {
		$args = array(
			'limit'   => $per_page,
			'offset'  => ( $current_page - 1 ) * $per_page,
			'orderby' => 'date',
			'order'   => 'DESC',
		);

		if ( ! empty( $_REQUEST['orderby'] ) ) {
			$args['orderby'] = sanitize_text_field( wp_unslash( $_REQUEST['orderby'] ) );
		}
		if ( ! empty( $_REQUEST['order'] ) ) {
			$args['order'] = strtoupper( sanitize_text_field( wp_unslash( $_REQUEST['order'] ) ) ) === 'ASC' ? 'ASC' : 'DESC';
		}
		if ( ! empty( $_REQUEST['client_type'] ) ) {
			$args['client_type'] = sanitize_text_field( wp_unslash( $_REQUEST['client_type'] ) );
		}
		if ( ! empty( $_REQUEST['andreani_status'] ) ) {
			$args['andreani_status'] = sanitize_text_field( wp_unslash( $_REQUEST['andreani_status'] ) );
		}
		if ( ! empty( $_REQUEST['s'] ) ) {
			$args['search'] = sanitize_text_field( wp_unslash( $_REQUEST['s'] ) );
		}
		if ( ! empty( $_REQUEST['andreani_date_from'] ) ) {
			$args['date_from'] = sanitize_text_field( wp_unslash( $_REQUEST['andreani_date_from'] ) );
		}
		if ( ! empty( $_REQUEST['andreani_date_to'] ) ) {
			$args['date_to'] = sanitize_text_field( wp_unslash( $_REQUEST['andreani_date_to'] ) );
		}

		return $args;
	}

	/**
	 * Conteo agregado de envios por estado para la stats bar.
	 *
	 * Cachea el resultado en un transient (5 min) para evitar 5 queries por cada
	 * render de la pagina. La invalidacion se centraliza en `invalidate_stats_cache()`
	 * (hookeada a `updated_post_meta`/`added_post_meta`/`deleted_post_meta` para las
	 * meta keys relevantes), de modo que cualquier cambio sobre el estado de un
	 * envio purga el transient automaticamente sin requerir purgas explicitas en
	 * cada handler AJAX.
	 *
	 * @return array{
	 *     pending:int, awaiting:int, ready:int, shipped:int, failed:int, total:int
	 * }
	 */
	public static function get_shipment_stats() {
		$cache_key = 'andreani_shipment_stats';
		$cached    = get_transient( $cache_key );

		if ( is_array( $cached ) && isset( $cached['total'] ) ) {
			return $cached;
		}

		$stats = array(
			'pending'  => 0,
			'awaiting' => 0,
			'ready'    => 0,
			'shipped'  => 0,
			'failed'   => 0,
			'total'    => 0,
		);

		$base_args = array(
			'type'            => 'shop_order',
			'limit'           => -1,
			'shipping_method' => ANDREANI_SHIPPING_METHOD_ID,
			'return'          => 'ids',
		);

		$total_ids      = wc_get_orders( $base_args );
		$stats['total'] = count( $total_ids );

		$shipped_args = array_merge( $base_args, array(
			'meta_query' => array(
				'relation' => 'OR',
				array(
					'key'   => '_andreani_pyme_shipped',
					'value' => '1',
				),
				array(
					'key'   => '_andreani_corpo_shipped',
					'value' => '1',
				),
			),
		) );
		$stats['shipped'] = count( wc_get_orders( $shipped_args ) );

		$awaiting_args = array_merge( $base_args, array(
			'meta_query' => array(
				'relation' => 'AND',
				array(
					'key'   => '_order_andreani_created',
					'value' => '1',
				),
				array(
					'key'   => '_order_andreani_client_type',
					'value' => 'pyme',
				),
				array(
					'key'     => '_andreani_pyme_shipped',
					'compare' => 'NOT EXISTS',
				),
			),
		) );
		$stats['awaiting'] = count( wc_get_orders( $awaiting_args ) );

		$ready_args = array_merge( $base_args, array(
			'meta_query' => array(
				'relation' => 'AND',
				array(
					'key'   => '_order_andreani_created',
					'value' => '1',
				),
				array(
					'key'   => '_order_andreani_client_type',
					'value' => 'corporativo',
				),
				array(
					'key'     => '_andreani_corpo_shipped',
					'compare' => 'NOT EXISTS',
				),
			),
		) );
		$stats['ready'] = count( wc_get_orders( $ready_args ) );

		// `wc_get_orders` no soporta NOT EXISTS combinado con value='1' en una sola clave,
		// así que filtramos client-side los IDs con `_andreani_last_error` para excluir los
		// que ya tienen `_order_andreani_created=1`.
		$with_error_args = array_merge( $base_args, array(
			'meta_query' => array(
				array(
					'key'     => '_andreani_last_error',
					'compare' => 'EXISTS',
				),
				array(
					'key'     => '_andreani_last_error',
					'value'   => '',
					'compare' => '!=',
				),
			),
		) );
		$with_error_ids = wc_get_orders( $with_error_args );

		$failed = 0;
		foreach ( $with_error_ids as $oid ) {
			$created = get_post_meta( $oid, '_order_andreani_created', true );
			if ( empty( $created ) ) {
				$failed++;
			}
		}
		// Nota HPOS: los IDs vienen de wc_get_orders (HPOS-aware). get_post_meta sigue
		// devolviendo lo correcto en HPOS mediante el compatibility layer de WC; aun asi,
		// si el conteo se vuelve critico, conviene migrar a $order->get_meta() en bulk.
		$stats['failed'] = $failed;

		$pending = $stats['total'] - ( $stats['awaiting'] + $stats['ready'] + $stats['shipped'] + $stats['failed'] );
		$stats['pending'] = max( 0, $pending );

		set_transient( $cache_key, $stats, 5 * MINUTE_IN_SECONDS );

		return $stats;
	}

	/**
	 * Invalidar cache de stats. Hookeable a meta updates.
	 *
	 * @param int    $meta_id   ID del meta (no usado).
	 * @param int    $object_id ID de la orden (no usado).
	 * @param string $meta_key  Clave del meta cambiado.
	 */
	public static function invalidate_stats_cache( $meta_id = 0, $object_id = 0, $meta_key = '' ) {
		static $relevant_keys = array(
			'_order_andreani_created'   => true,
			'_order_andreani_client_type' => true,
			'_andreani_pyme_shipped'    => true,
			'_andreani_corpo_shipped'   => true,
			'_andreani_last_error'      => true,
		);

		// Si nos llaman sin meta_key (purgas manuales) borramos directamente.
		if ( empty( $meta_key ) || isset( $relevant_keys[ $meta_key ] ) ) {
			delete_transient( 'andreani_shipment_stats' );
		}
	}

	/**
	 * Invalidar cache del detalle del envío.
	 *
	 * Inerte: el detalle ahora se renderiza eager-loaded en `single_row()` y no usa
	 * transient. La función queda registrada para mantener el hook en
	 * `Andreani_Plugin::includes()` y purgar transients legacy si todavía existen.
	 */
	public static function invalidate_detail_cache( $meta_id = 0, $object_id = 0, $meta_key = '' ) {
		if ( empty( $object_id ) ) {
			return;
		}
		delete_transient( 'andreani_detail_' . absint( $object_id ) );
	}

	/**
	 * Renderiza el HTML del detalle expandido de un envío.
	 *
	 * @param int $order_id ID del pedido WooCommerce.
	 * @return string HTML del detalle o cadena vacía si no se encuentra la orden.
	 */
	public static function render_shipment_detail( $order_id ) {
		$order_id = absint( $order_id );
		if ( ! $order_id ) {
			return '';
		}

		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return '';
		}

		$data             = self::get_order_shipment_data( $order );
		$is_pyme          = ! empty( $data['is_pyme'] );
		$client_type      = $data['client_type'];
		$display_tracking = $data['display_tracking'];
		$delivery_mode    = $data['delivery_mode'];
		$status           = $data['andreani_status'];

		$customer_name  = $order->get_formatted_billing_full_name();
		$dni            = $order->get_meta( '_billing_dni', true );
		$order_total    = (float) $order->get_total();
		$header_city    = $order->get_shipping_city();
		if ( '' === $header_city ) {
			$header_city = $order->get_billing_city();
		}
		$header_postcode = $order->get_shipping_postcode();
		if ( '' === $header_postcode ) {
			$header_postcode = $order->get_billing_postcode();
		}

		$cp_origen     = '';
		if ( class_exists( 'Andreani_Settings_Service' ) ) {
			$cp_origen = (string) Andreani_Settings_Service::get( 'cp_origen', '' );
		}
		$store_address = trim( get_option( 'woocommerce_store_address', '' ) . ' ' . get_option( 'woocommerce_store_address_2', '' ) );
		$store_city    = (string) get_option( 'woocommerce_store_city', '' );
		$origen_parts  = array_filter( array(
			$store_address !== '' ? $store_address : null,
			$store_city !== '' ? $store_city : null,
		) );
		$origen_text = ! empty( $origen_parts ) ? implode( ', ', $origen_parts ) : '';
		if ( '' !== $cp_origen ) {
			$origen_text = $origen_text !== ''
				? sprintf( '%s — CP %s', $origen_text, $cp_origen )
				: 'CP ' . $cp_origen;
		}
		if ( '' === $origen_text ) {
			$origen_text = '—';
		}

		$phone = method_exists( $order, 'get_shipping_phone' ) ? $order->get_shipping_phone() : '';
		if ( empty( $phone ) ) {
			$phone = $order->get_billing_phone();
		}
		$email = $order->get_billing_email();

		// `$product->get_weight()` viene en la unidad configurada en WC (en general kg).
		// Lo mostramos en gramos para alinear con el portal de Andreani (700g, etc.).
		$weight_unit  = (string) get_option( 'woocommerce_weight_unit', 'kg' );
		$total_weight = 0.0;
		$dimensions_str = '';
		$dim_unit       = (string) get_option( 'woocommerce_dimension_unit', 'cm' );

		foreach ( $order->get_items() as $item ) {
			$product = method_exists( $item, 'get_product' ) ? $item->get_product() : null;
			if ( ! $product ) {
				continue;
			}
			$qty    = (int) $item->get_quantity();
			$weight = (float) $product->get_weight();
			if ( $weight > 0 && $qty > 0 ) {
				$total_weight += $weight * $qty;
			}
			// Tomamos las dimensiones del primer producto que las tenga completas.
			// Decisión: mostrar las dimensiones del producto, no las del bulto agregado;
			// el bulto definitivo lo arma el flujo de cotización/Andreani.
			if ( '' === $dimensions_str ) {
				$l = (float) $product->get_length();
				$w = (float) $product->get_width();
				$h = (float) $product->get_height();
				if ( $l > 0 && $w > 0 && $h > 0 ) {
					$dimensions_str = sprintf( '%s×%s×%s %s', self::format_number( $l ), self::format_number( $w ), self::format_number( $h ), $dim_unit );
				}
			}
		}

		// Peso: si la unidad de WC es kg lo pasamos a gramos; si es g ya viene listo.
		// Caso "weight = 0" o productos sin peso → mostramos un "—" en lugar de "0g"
		// para no inducir al operador a creer que el bulto pesa cero.
		if ( $total_weight > 0 ) {
			$weight_in_grams = ( 'kg' === strtolower( $weight_unit ) )
				? $total_weight * 1000
				: $total_weight;
			$weight_str = sprintf( '%sg', number_format( $weight_in_grams, 0, ',', '.' ) );
		} else {
			$weight_str = '—';
		}

		if ( '' === $dimensions_str ) {
			$dimensions_str = '—';
		}

		$valor_declarado_raw = (float) $order->get_subtotal();

		$ship_addr1 = $order->get_shipping_address_1();
		if ( empty( $ship_addr1 ) ) {
			$ship_addr1 = $order->get_billing_address_1();
			$addr_parts = array_filter( array(
				trim( $ship_addr1 . ' ' . $order->get_billing_address_2() ),
				$order->get_billing_city(),
				$order->get_billing_state(),
				$order->get_billing_postcode(),
				$order->get_billing_country(),
			) );
		} else {
			$addr_parts = array_filter( array(
				trim( $ship_addr1 . ' ' . $order->get_shipping_address_2() ),
				$order->get_shipping_city(),
				$order->get_shipping_state(),
				$order->get_shipping_postcode(),
				$order->get_shipping_country(),
			) );
		}
		$destino_full = ! empty( $addr_parts ) ? implode( ', ', $addr_parts ) : '—';

		$sucursal_nombre    = (string) $order->get_meta( '_andreani_sucursal_nombre', true );
		$sucursal_direccion = (string) $order->get_meta( '_andreani_sucursal_direccion', true );

		// Numero interno: lo persiste Pyme/Corpo `save_order_response` desde el response
		// de la API intermedia (formato "#{order_id}-{shipmentId}", con shipmentId = Mongo
		// ObjectId del documento). Para órdenes Pyme pre-cambio de API, fallback al formato
		// "#{order_number}-{pedido_id}". Para Corpo pre-cambio sin meta, queda vacío.
		$numero_interno_display = (string) $order->get_meta( '_order_andreani_numero_interno', true );
		if ( '' === $numero_interno_display && $is_pyme && ! empty( $data['pedido_id'] ) ) {
			$numero_interno_display = '#' . $data['order_number'] . '-' . $data['pedido_id'];
		}

		// Número de contrato: leemos el meta persistido al momento de crear el envío
		// (Pyme/Corpo `save_order_response` lo guarda). Para órdenes viejas que no tienen
		// el meta, caemos a inferencia cruzando $delivery_mode con la option de contratos
		// del cliente actual.
		$contract_number = (string) $order->get_meta( '_order_andreani_contract_number', true );
		if ( '' === $contract_number && ! empty( $delivery_mode ) ) {
			$info_option = 'corporativo' === $client_type ? 'andreani_corporativo_info' : 'andreani_pyme_info';
			$info_data   = get_option( $info_option, array() );
			if ( ! empty( $info_data['contratos'] ) && is_array( $info_data['contratos'] ) ) {
				foreach ( $info_data['contratos'] as $contrato ) {
					if ( isset( $contrato['modoDeEntregaNombre'] ) && $contrato['modoDeEntregaNombre'] === $delivery_mode ) {
						$contract_number = isset( $contrato['numeroDeContrato'] ) ? (string) $contrato['numeroDeContrato'] : '';
						break;
					}
				}
			}
		}

		$servicio_label = ! empty( $delivery_mode ) ? ucfirst( $delivery_mode ) : '—';
		$tipo_label     = 'corporativo' === $client_type ? 'Corporativo' : 'Pyme';
		$tipo_class     = 'corporativo' === $client_type ? 'corpo' : 'pyme';

		$andreani_id_display = '';
		if ( $is_pyme && ! empty( $data['pedido_id'] ) ) {
			$andreani_id_display = $numero_interno_display;
		} elseif ( ! empty( $display_tracking ) ) {
			$andreani_id_display = (string) $display_tracking;
		}

		$shipping_status = self::compute_shipping_status( $order, (bool) $data['created'], (bool) $data['shipped'] );
		$status_config   = self::get_shipping_status_config( $shipping_status, $is_pyme );
		$status_label    = $status_config['label'];
		$status_class    = str_replace( 'andr-status--', '', $status_config['class'] );

		$date_created = $order->get_date_created();
		$created_at   = $date_created ? $date_created->date_i18n( 'd/m/Y H:i' ) : '';

		$has_shipping_error = self::SHIPPING_STATUS_ERROR === $shipping_status;
		$last_error         = $has_shipping_error ? (string) $order->get_meta( '_andreani_last_error', true ) : '';
		$last_error_body    = $has_shipping_error ? (string) $order->get_meta( '_andreani_last_error_body', true ) : '';

		$items       = $order->get_items();
		$items_count = 0;
		foreach ( $items as $it ) {
			$items_count += (int) $it->get_quantity();
		}
		$subtotal       = (float) $order->get_subtotal();
		$shipping_total = (float) $order->get_shipping_total();

		$icon_pin      = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>';
		$icon_user     = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="7" r="4"/><path d="M5.5 21a8 8 0 0 1 13 0"/></svg>';
		$icon_idcard   = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="9" cy="11" r="2"/><line x1="15" y1="9" x2="19" y2="9"/><line x1="15" y1="13" x2="19" y2="13"/></svg>';
		$icon_dollar   = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 1v22"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>';
		$icon_building = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="9" width="18" height="12" rx="1"/><path d="M3 9l3-6h12l3 6"/><line x1="9" y1="14" x2="9" y2="21"/></svg>';
		$icon_phone    = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/></svg>';
		$icon_mail     = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><polyline points="3 7 12 13 21 7"/></svg>';
		$icon_package  = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="16.5" y1="9.4" x2="7.5" y2="4.21"/><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/></svg>';
		$icon_scale    = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m16 16 3-8 3 8c-.87.65-1.92 1-3 1s-2.13-.35-3-1Z"/><path d="m2 16 3-8 3 8c-.87.65-1.92 1-3 1s-2.13-.35-3-1Z"/><path d="M7 21h10"/><path d="M12 3v18"/><path d="M3 7h2c2 0 5-1 7-2 2 1 5 2 7 2h2"/></svg>';
		$icon_file     = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/></svg>';
		$icon_hash     = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="4" y1="9" x2="20" y2="9"/><line x1="4" y1="15" x2="20" y2="15"/><line x1="10" y1="3" x2="8" y2="21"/><line x1="16" y1="3" x2="14" y2="21"/></svg>';
		$icon_barcode  = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 5v14"/><path d="M8 5v14"/><path d="M12 5v14"/><path d="M17 5v14"/><path d="M21 5v14"/></svg>';
		$icon_calendar = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>';
		$icon_chevron  = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 12 15 18 9"/></svg>';

		$html  = '<div class="andreani-detail" data-order-id="' . esc_attr( $order_id ) . '">';

		$html .= '<header class="andreani-detail__header">';
		$html .=   '<h3 class="andreani-detail__order">' . sprintf(
			/* translators: %s: número del pedido */
			esc_html__( 'Pedido #%s', 'andreani-shipping' ),
			esc_html( $data['order_number'] )
		) . '</h3>';
		$html .= '</header>';

		// Pre-calculamos el body de error: define si el layout va con aside o sin él.
		$body_pretty = '';
		if ( ! empty( $last_error_body ) ) {
			$decoded = json_decode( $last_error_body, true );
			$body_pretty = ( null !== $decoded )
				? wp_json_encode( $decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES )
				: $last_error_body;
		}
		$has_error = ! empty( $last_error );
		$layout_class = $has_error ? ' andreani-detail__layout--has-error' : '';

		$html .= '<div class="andreani-detail__layout' . $layout_class . '">';
		$html .= '<div class="andreani-detail__main">';

		$html .= '<dl class="andreani-detail__rows">';

		$html .= '<div class="andreani-detail__row">'
			. '<dt>' . esc_html__( 'Origen', 'andreani-shipping' ) . '</dt>'
			. '<dd>' . $icon_pin . '<span>' . esc_html( $origen_text ) . '</span></dd>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			. '</div>';

		$html .= '<div class="andreani-detail__row">'
			. '<dt>' . esc_html__( 'Destinatario', 'andreani-shipping' ) . '</dt>'
			. '<dd>';
		if ( ! empty( $phone ) ) {
			$tel_href = 'tel:' . preg_replace( '/[^+\d]/', '', $phone );
			$html .= $icon_phone . '<a href="' . esc_url( $tel_href ) . '">' . esc_html( $phone ) . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		if ( ! empty( $email ) ) {
			$html .= $icon_mail . '<a href="' . esc_url( 'mailto:' . $email ) . '">' . esc_html( $email ) . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		if ( ! empty( $dni ) ) {
			$html .= $icon_idcard . '<span>' . esc_html( $dni ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		if ( empty( $phone ) && empty( $email ) && empty( $dni ) ) {
			$html .= '<span>—</span>';
		}
		$html .= '</dd></div>';

		$has_items = ! empty( $items );
		$count_label = $has_items
			? sprintf( /* translators: %d: cantidad de items */ _n( '%d item', '%d items', $items_count, 'andreani-shipping' ), $items_count )
			: '';

		$html .= '<div class="andreani-detail__row">';
		$html .=   '<dt>' . esc_html__( 'Vas a enviar', 'andreani-shipping' ) . '</dt>';
		$html .=   '<dd>';
		if ( $has_items ) {
			$html .= '<details class="andreani-detail__shipment-toggle">';
			$html .=   '<summary class="andreani-detail__shipment-summary">';
			$html .=     $icon_package . '<span>' . esc_html( $dimensions_str ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			$html .=     ' <span class="andreani-detail__row-separator">·</span> ';
			$html .=     '<span class="andreani-detail__shipment-weight">' . $icon_scale . '<span>' . esc_html( $weight_str ) . '</span></span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			$html .=     ' <span class="andreani-detail__row-separator">·</span> ';
			$html .=     '<span class="andreani-detail__shipment-value">' . $icon_dollar . '<span>' . esc_html( number_format( $valor_declarado_raw, wc_get_price_decimals(), wc_get_price_decimal_separator(), wc_get_price_thousand_separator() ) ) . '</span></span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			$html .=     ' <span class="andreani-detail__row-separator">·</span> ';
			$html .=     '<span class="andreani-detail__shipment-count">' . esc_html( $count_label ) . '<span class="andreani-detail__shipment-chevron">' . $icon_chevron . '</span></span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			$html .=   '</summary>';
			$html .=   '<ul class="andreani-detail__shipment-products">';
			foreach ( $items as $item ) {
				$qty  = (int) $item->get_quantity();
				$name = $item->get_name();
				$line = (float) $item->get_total();
				$html .= '<li>';
				$html .=   '<span class="andreani-detail__shipment-product-qty">' . esc_html( $qty ) . '×</span> ';
				$html .=   '<span class="andreani-detail__shipment-product-name">' . esc_html( $name ) . '</span>';
				$html .=   '<span class="andreani-detail__shipment-product-price">' . wp_kses_post( wc_price( $line ) ) . '</span>';
				$html .= '</li>';
			}
			$html .=   '</ul>';
			$html .= '</details>';
		} else {
			$html .= $icon_package // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				. '<span>' . esc_html( $dimensions_str ) . '</span>'
				. ' <span class="andreani-detail__row-separator">·</span> '
				. '<span class="andreani-detail__shipment-weight">' . $icon_scale . '<span>' . esc_html( $weight_str ) . '</span></span>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				. ' <span class="andreani-detail__row-separator">·</span> '
				. '<span class="andreani-detail__shipment-value">' . $icon_dollar . '<span>' . esc_html( number_format( $valor_declarado_raw, wc_get_price_decimals(), wc_get_price_decimal_separator(), wc_get_price_thousand_separator() ) ) . '</span></span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		$html .= '</dd></div>';

		$html .= '<div class="andreani-detail__row">'
			. '<dt>' . esc_html__( 'Destino', 'andreani-shipping' ) . '</dt>'
			. '<dd>'
			. $icon_pin // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			. '<span>' . esc_html( $destino_full ) . '</span>';
		if ( ! empty( $sucursal_nombre ) ) {
			$sucursal_text = $sucursal_nombre;
			if ( ! empty( $sucursal_direccion ) ) {
				$sucursal_text .= ' · ' . $sucursal_direccion;
			}
			$html .= ' <span class="andreani-detail__row-separator">·</span> '
				. '<span>' . esc_html( $sucursal_text ) . '</span>';
		}
		$html .= '</dd></div>';

		$html .= '<div class="andreani-detail__row">'
			. '<dt>' . esc_html__( 'Andreani', 'andreani-shipping' ) . '</dt>'
			. '<dd>'
			. $icon_file; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG estatico interno.
		if ( ! empty( $contract_number ) ) {
			$html .= '<span>' . esc_html( $contract_number ) . '</span>';
		} else {
			$html .= '<span>—</span>';
		}
		$html .= ' <span class="andreani-detail__row-separator">·</span> '
			. '<span>' . esc_html( $servicio_label ) . '</span>'
			. ' <span class="andreani-detail__row-separator">·</span> '
			. '<span>' . esc_html( $tipo_label ) . '</span>';
		$html .= '</dd></div>';

		// Mostramos siempre el costo del envío, incluso si es 0 (shipping gratis).
		$shipping_total_formatted = number_format( $shipping_total, wc_get_price_decimals(), wc_get_price_decimal_separator(), wc_get_price_thousand_separator() );
		$html .= '<div class="andreani-detail__row">'
			. '<dt>' . esc_html__( 'Costo envío', 'andreani-shipping' ) . '</dt>'
			. '<dd>'
			. $icon_dollar // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG estatico interno.
			. '<span>' . esc_html( $shipping_total_formatted ) . '</span>'
			. '</dd></div>';

		// Mismo concepto pero distinto naming según portal: "ID Orden" en Pyme (es lo que
		// ve el merchant) y "Número Interno" en Corpo.
		if ( ! empty( $numero_interno_display ) ) {
			$numero_interno_label = $is_pyme
				? __( 'ID Orden', 'andreani-shipping' )
				: __( 'Número Interno', 'andreani-shipping' );
			$html .= '<div class="andreani-detail__row">'
				. '<dt>' . esc_html( $numero_interno_label ) . '</dt>'
				. '<dd>'
				. $icon_hash // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG estatico interno.
				. '<span class="andreani-detail__copyable andreani-copy-click" data-copy-text="' . esc_attr( $numero_interno_display ) . '" title="' . esc_attr__( 'Click para copiar', 'andreani-shipping' ) . '" role="button" tabindex="0">'
				. esc_html( $numero_interno_display )
				. '</span>'
				. '</dd></div>';
		}

		if ( ! empty( $display_tracking ) ) {
			$html .= '<div class="andreani-detail__row">'
				. '<dt>' . esc_html__( 'Nro Seguimiento', 'andreani-shipping' ) . '</dt>'
				. '<dd>'
				. $icon_barcode // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG estatico interno.
				. '<span class="andreani-detail__copyable andreani-copy-click" data-copy-text="' . esc_attr( $display_tracking ) . '" title="' . esc_attr__( 'Click para copiar', 'andreani-shipping' ) . '" role="button" tabindex="0">'
				. esc_html( $display_tracking )
				. '</span>'
				. '</dd></div>';
		}

		// Pyme paga el envío aparte en el portal Andreani Pymes; por eso a su lado del
		// estado se muestra el estado de pago como info paralela. Corpo no aplica.
		$icon_card = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>';

		$html .= '<div class="andreani-detail__row">'
			. '<dt>' . esc_html__( 'Estado', 'andreani-shipping' ) . '</dt>'
			. '<dd>';

		$html .= '<div class="andreani-detail__status-line">'
			. '<span class="andreani-detail__status-text">'
			. $status_config['icon'] // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG estatico interno.
			. '<span>' . esc_html( $status_label ) . '</span>'
			. '</span>';

		if ( $is_pyme && ! empty( $data['payment_status'] ) ) {
			$payment_config = self::get_payment_status_config( $data['payment_status'] );
			$html .= ' <span class="andreani-detail__row-separator">·</span> '
				. '<span class="andreani-detail__status-text andreani-detail__status-text--payment andreani-detail__status-text--payment-' . esc_attr( $data['payment_status'] ) . '">'
				. $icon_card // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG estatico interno.
				. '<span>' . esc_html( $payment_config['label'] ) . '</span>'
				. '</span>';
		}

		$html .= '</div>'; // .andreani-detail__status-line
		$html .= '</dd></div>';

		if ( ! empty( $created_at ) ) {
			$html .= '<div class="andreani-detail__row">'
				. '<dt>' . esc_html__( 'Creado', 'andreani-shipping' ) . '</dt>'
				. '<dd>'
				. $icon_calendar // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG estatico interno.
				. '<span>' . esc_html( $created_at ) . '</span>'
				. '</dd></div>';
		}

		$html .= '</dl>';
		$html .= '</div>'; // .andreani-detail__main

		if ( $has_error ) {
			$icon_alert   = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>';
			$icon_copy    = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>';
			$has_body_tab = ! empty( $body_pretty );
			$tabs_id      = 'andreani-error-' . absint( $order_id );

			$support_data = array( 'message' => $last_error );
			if ( ! empty( $last_error_body ) ) {
				$decoded_body            = json_decode( $last_error_body, true );
				$support_data['request'] = ( null !== $decoded_body ) ? $decoded_body : $last_error_body;
			}
			$support_payload = wp_json_encode( $support_data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );

			$html .= '<aside class="andreani-detail__aside">';
			$html .= '<div class="andreani-detail__error-card" role="alert">';
			$html .=   '<div class="andreani-detail__error-card-header">';
			$html .=     '<span class="andreani-detail__error-card-icon" aria-hidden="true">' . $icon_alert . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			$html .=     '<span class="andreani-detail__error-card-title">' . esc_html__( 'Error al crear envío', 'andreani-shipping' ) . '</span>';
			$html .=     '<button type="button" class="andreani-detail__error-card-copy andreani-copy-click" data-copy-text="' . esc_attr( $support_payload ) . '" title="' . esc_attr__( 'Copiar reporte para soporte (mensaje + request)', 'andreani-shipping' ) . '" aria-label="' . esc_attr__( 'Copiar reporte para soporte', 'andreani-shipping' ) . '">';
			$html .=       $icon_copy . '<span>' . esc_html__( 'Copiar', 'andreani-shipping' ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			$html .=     '</button>';
			$html .=   '</div>';

			$html .=   '<div class="andr-tabs andreani-detail__error-tabs" data-tabs="' . esc_attr( $tabs_id ) . '">';
			$html .=     '<nav class="andr-tabs__list" role="tablist">';
			$html .=       '<button type="button" class="andr-tabs__item andr-tabs__item--active" data-tab="mensaje" role="tab" aria-selected="true">' . esc_html__( 'Mensaje', 'andreani-shipping' ) . '</button>';
			if ( $has_body_tab ) {
				$html .=     '<button type="button" class="andr-tabs__item" data-tab="request" role="tab" aria-selected="false">' . esc_html__( 'Request', 'andreani-shipping' ) . '</button>';
			}
			$html .=     '</nav>';

			$html .=     '<div class="andr-tabs__panel andr-tabs__panel--active andreani-detail__error-tab-content" data-panel="mensaje" role="tabpanel">';
			$html .=       '<pre class="andreani-detail__error-tab-text andreani-detail__error-tab-text--message">' . esc_html( $last_error ) . '</pre>';
			$html .=     '</div>';

			if ( $has_body_tab ) {
				$html .=   '<div class="andr-tabs__panel andreani-detail__error-tab-content" data-panel="request" role="tabpanel">';
				$html .=     '<pre class="andreani-detail__error-tab-text andreani-detail__error-tab-text--code">' . esc_html( $body_pretty ) . '</pre>';
				$html .=   '</div>';
			}

			$html .=   '</div>'; // .andr-tabs
			$html .= '</div>'; // .andreani-detail__error-card
			$html .= '</aside>';
		}

		$html .= '</div>'; // .andreani-detail__layout

		$html .= '</div>'; // .andreani-detail

		return $html;
	}

	/**
	 * Formatea un número decimal sin ceros innecesarios a la derecha.
	 * Ej: 1.0 → "1", 1.50 → "1.5", 250.00 → "250".
	 * Util para dimensiones del producto donde "1×1×250" lee mejor que "1.00×1.00×250.00".
	 */
	private static function format_number( $value ) {
		$value = (float) $value;
		if ( floor( $value ) === $value ) {
			return (string) (int) $value;
		}
		return rtrim( rtrim( number_format( $value, 2, '.', '' ), '0' ), '.' );
	}

	/**
	 * Versión estática del cálculo del URL de edición del pedido (HPOS-aware).
	 * Necesario para usar desde `render_shipment_detail()` (estático).
	 */
	private static function get_order_edit_url_static( $order_id ) {
		if ( class_exists( 'Automattic\WooCommerce\Utilities\OrderUtil' )
			&& Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() ) {
			return admin_url( 'admin.php?page=wc-orders&action=edit&id=' . $order_id );
		}
		return admin_url( 'post.php?post=' . $order_id . '&action=edit' );
	}

	public static function build_filter_meta_query( $client_type = '', $andreani_status = '' ) {
		$conditions = array();

		if ( ! empty( $client_type ) ) {
			$conditions[] = array(
				'key'   => '_order_andreani_client_type',
				'value' => $client_type,
			);
		}

		if ( 'error' === $andreani_status ) {
			$conditions[] = array(
				'relation' => 'OR',
				array( 'key' => '_order_andreani_created', 'compare' => 'NOT EXISTS' ),
				array( 'key' => '_order_andreani_created', 'value' => '' ),
			);
		} elseif ( 'shipped' === $andreani_status ) {
			$conditions[] = array( 'key' => '_order_andreani_created', 'value' => '1' );
			$conditions[] = array(
				'relation' => 'OR',
				array( 'key' => '_andreani_pyme_shipped', 'value' => '1' ),
				array( 'key' => '_andreani_corpo_shipped', 'value' => '1' ),
			);
		} elseif ( 'success' === $andreani_status ) {
			$conditions[] = array( 'key' => '_order_andreani_created', 'value' => '1' );
			$conditions[] = array( 'key' => '_andreani_pyme_shipped', 'compare' => 'NOT EXISTS' );
			$conditions[] = array( 'key' => '_andreani_corpo_shipped', 'compare' => 'NOT EXISTS' );
		}

		return $conditions;
	}

	private function get_shipments_data( $args ) {
		$orders_args = array(
			'type'            => 'shop_order',
			'orderby'         => 'date',
			'order'           => 'DESC',
			'shipping_method' => ANDREANI_SHIPPING_METHOD_ID,
		);

		$meta_conditions = array();

		if ( ! empty( $args['search'] ) ) {
			$search = trim( $args['search'] );

			if ( preg_match( '/^#?(\d+)-/', $search, $matches ) ) {
				$orders_args['id'] = absint( $matches[1] );
			} elseif ( ctype_digit( $search ) && strlen( $search ) <= 8 ) {
				$orders_args['id'] = absint( $search );
			} elseif ( ctype_digit( $search ) && strlen( $search ) > 8 ) {
				$meta_conditions[] = array(
					'relation' => 'OR',
					array(
						'key'     => '_order_andreani_tracking_number',
						'value'   => $search,
						'compare' => 'LIKE',
					),
					array(
						'key'     => '_andreani_pyme_manual_tracking',
						'value'   => $search,
						'compare' => 'LIKE',
					),
				);
			} else {
				$meta_conditions[] = array(
					'relation' => 'OR',
					array(
						'key'     => '_billing_first_name',
						'value'   => $search,
						'compare' => 'LIKE',
					),
					array(
						'key'     => '_billing_last_name',
						'value'   => $search,
						'compare' => 'LIKE',
					),
					array(
						'key'     => '_order_andreani_pedido_id',
						'value'   => $search,
						'compare' => 'LIKE',
					),
				);
			}
		}

		$client_type     = isset( $args['client_type'] ) ? $args['client_type'] : '';
		$andreani_status = isset( $args['andreani_status'] ) ? $args['andreani_status'] : '';

		// Parseo CSV: los chips multi-select envían "errors,pending,ready". El select
		// dropdown legacy envía un único valor en {error, shipped, success}.
		$status_tokens = array_values( array_filter( array_map( 'trim', explode( ',', $andreani_status ) ) ) );

		$runtime_status_map = array(
			'pending' => self::SHIPPING_STATUS_PACKAGED,
			'ready'   => self::SHIPPING_STATUS_READY,
			'errors'  => self::SHIPPING_STATUS_ERROR,
		);

		$runtime_targets = array();
		foreach ( $status_tokens as $token ) {
			if ( isset( $runtime_status_map[ $token ] ) ) {
				$runtime_targets[] = $runtime_status_map[ $token ];
			}
		}
		$runtime_targets = array_values( array_unique( $runtime_targets ) );

		// Modo legacy del select dropdown: 1 valor en {error, shipped, success} y SIN
		// chip runtime → meta_query optimizado con paginado en DB.
		$legacy_status = ( empty( $runtime_targets ) && 1 === count( $status_tokens ) )
			? $status_tokens[0]
			: '';

		$filter_conditions = self::build_filter_meta_query( $client_type, $legacy_status );
		foreach ( $filter_conditions as $condition ) {
			$meta_conditions[] = $condition;
		}

		if ( 1 === count( $meta_conditions ) ) {
			$orders_args['meta_query'] = $meta_conditions[0];
		} elseif ( count( $meta_conditions ) > 1 ) {
			$orders_args['meta_query'] = array_merge(
				array( 'relation' => 'AND' ),
				$meta_conditions
			);
		}

		// Filtros de fecha (quick chips Hoy / Esta semana / Últimos 15 días). Formato
		// Y-m-d H:i:s (UTC ya normalizado en el JS). wc_get_orders acepta date_after / date_before.
		if ( ! empty( $args['date_from'] ) ) {
			$orders_args['date_after'] = $args['date_from'];
		}
		if ( ! empty( $args['date_to'] ) ) {
			$orders_args['date_before'] = $args['date_to'];
		}

		$db_sortable_fields = array(
			'date'     => 'date',
			'order_id' => 'ID',
		);

		$sort_field = isset( $args['orderby'] ) ? $args['orderby'] : 'date';
		$sort_order = isset( $args['order'] ) ? $args['order'] : 'DESC';
		$can_db_sort = isset( $db_sortable_fields[ $sort_field ] );

		// Filtros runtime (chips Listos/Pendientes/Errores) requieren post-fetch porque
		// dependen del client_type y los meta resueltos en build_item_from_order.
		$needs_runtime_filter = ! empty( $runtime_targets );

		if ( $can_db_sort && ! $needs_runtime_filter ) {
			$orders_args['orderby'] = $db_sortable_fields[ $sort_field ];
			$orders_args['order']   = $sort_order;

			$count_args           = $orders_args;
			$count_args['limit']  = -1;
			$count_args['return'] = 'ids';
			$total_ids            = wc_get_orders( $count_args );
			$total                = count( $total_ids );

			$orders_args['limit']  = $args['limit'];
			$orders_args['offset'] = $args['offset'];
			$orders = wc_get_orders( $orders_args );

			$items = array();
			foreach ( $orders as $order ) {
				$items[] = $this->build_item_from_order( $order );
			}

			return array(
				'items' => $items,
				'total' => $total,
			);
		}

		$orders_args['limit'] = -1;
		$orders = wc_get_orders( $orders_args );

		$items = array();
		foreach ( $orders as $order ) {
			$items[] = $this->build_item_from_order( $order );
		}

		if ( $needs_runtime_filter ) {
			$items = array_values( array_filter( $items, function ( $i ) use ( $runtime_targets ) {
				$s = isset( $i['shipping_status'] ) ? $i['shipping_status'] : '';
				return in_array( $s, $runtime_targets, true );
			} ) );
		}

		$items = $this->sort_items( $items, $sort_field, $sort_order );

		$total = count( $items );

		$items = array_slice( $items, $args['offset'], $args['limit'] );

		return array(
			'items' => $items,
			'total' => $total,
		);
	}

	private function sort_items( $items, $orderby, $order ) {
		if ( empty( $items ) || empty( $orderby ) ) {
			return $items;
		}

		$field_map = array(
			'order_id'    => 'order_id',
			'date'        => 'date_created',
			'status'      => 'andreani_status',
			'client_type' => 'client_type',
		);

		$field = isset( $field_map[ $orderby ] ) ? $field_map[ $orderby ] : 'date_created';

		usort( $items, function( $a, $b ) use ( $field, $order ) {
			$val_a = isset( $a[ $field ] ) ? $a[ $field ] : '';
			$val_b = isset( $b[ $field ] ) ? $b[ $field ] : '';

			if ( 'order_id' === $field ) {
				$result = (int) $val_a - (int) $val_b;
			} elseif ( 'date_created' === $field ) {
				$result = strcmp( (string) $val_a, (string) $val_b );
			} else {
				$result = strcmp( strtolower( (string) $val_a ), strtolower( (string) $val_b ) );
			}

			return 'DESC' === $order ? -$result : $result;
		} );

		return $items;
	}

	public static function get_order_shipment_data( $order ) {
		$order_id        = $order->get_id();
		$created         = (bool) $order->get_meta( '_order_andreani_created', true );
		$client_type     = $order->get_meta( '_order_andreani_client_type', true );
		$tracking        = $order->get_meta( '_order_andreani_tracking_number', true );
		$pedido_id       = $order->get_meta( '_order_andreani_pedido_id', true );
		$delivery_mode   = $order->get_meta( '_order_andreani_delivery_mode', true );
		$pyme_shipped    = (bool) $order->get_meta( '_andreani_pyme_shipped', true );
		$corpo_shipped   = (bool) $order->get_meta( '_andreani_corpo_shipped', true );
		$manual_tracking = $order->get_meta( '_andreani_pyme_manual_tracking', true );

		if ( empty( $client_type ) ) {
			$client_type = Andreani_Api_Manager::get_client_type();
		}

		if ( empty( $delivery_mode ) ) {
			$shipping_method = $order->get_meta( '_chosen_shipping', true );
			if ( ! empty( $shipping_method ) ) {
				$prefix        = 'corporativo' === $client_type ? 'andreani_corporativo_' : 'andreani_pyme_';
				$delivery_mode = Andreani_Api_Utils::get_delivery_mode_from_shipping_method( $shipping_method, $prefix );
			}
		}

		$is_pyme          = 'pyme' === $client_type;
		$shipped          = $is_pyme ? $pyme_shipped : $corpo_shipped;
		$display_tracking = $is_pyme ? $manual_tracking : $tracking;

		if ( $created && $shipped ) {
			$status = 'shipped';
		} elseif ( $created ) {
			$status = 'success';
		} else {
			$status = 'error';
		}

		$shipping_status = self::compute_shipping_status( $order, $created, $shipped );
		$payment_status  = self::compute_payment_status( $client_type, $manual_tracking );

		return array(
			'order_id'         => $order_id,
			'order_number'     => $order->get_order_number(),
			'created'          => $created,
			'client_type'      => $client_type,
			'tracking'         => $tracking,
			'pedido_id'        => $pedido_id,
			'delivery_mode'    => $delivery_mode,
			'manual_tracking'  => $manual_tracking,
			'is_pyme'          => $is_pyme,
			'shipped'          => $shipped,
			'andreani_status'  => $status,
			'shipping_status'  => $shipping_status,
			'payment_status'   => $payment_status,
			'display_tracking' => $display_tracking,
			'date_created'     => $order->get_date_created() ? $order->get_date_created()->date( 'Y-m-d H:i:s' ) : '',
		);
	}

	/**
	 * Resuelve el estado del envío. Lee el meta `_order_andreani_shipping_status`
	 * (la fuente de verdad cuando lleguen los eventos Kafka desde la API); si no
	 * existe, deriva del flag `created` + `shipped` + `last_error`.
	 *
	 * Modelo del negocio:
	 *  - "Empaquetar" = generar el envío en Andreani.
	 *  - Pyme creado (con pedidoId) = ya está empaquetado. Falta que el cliente
	 *    pague desde el portal Pymes para despachar.
	 *  - Corpo creado (con trackingNumber) = ya está empaquetado. Falta que el
	 *    merchant lo despache.
	 *  - "Listo" = el merchant cargó manualmente el tracking (Pyme) o marcó
	 *    enviado (Corpo). Estado transicional: cuando Kafka esté conectado, los
	 *    eventos in_transit/delivered van a reemplazar este flujo manual.
	 */
	public static function compute_shipping_status( $order, $created, $shipped ) {
		$explicit = (string) $order->get_meta( self::META_SHIPPING_STATUS, true );
		if ( '' !== $explicit ) {
			return $explicit;
		}

		if ( $shipped ) {
			return self::SHIPPING_STATUS_READY;
		}
		if ( $created ) {
			return self::SHIPPING_STATUS_PACKAGED;
		}

		$last_error = (string) $order->get_meta( '_andreani_last_error', true );
		if ( '' !== $last_error ) {
			return self::SHIPPING_STATUS_ERROR;
		}

		return self::SHIPPING_STATUS_NOT_PACKAGED;
	}

	/**
	 * Estado de pago — solo aplica a Pyme. Pasa a 'paid' cuando el merchant
	 * cargó manualmente el número de seguimiento (señal de que el cliente pagó
	 * el envío en el portal de Pymes Andreani). Devuelve '' para Corpo.
	 */
	public static function compute_payment_status( $client_type, $manual_tracking ) {
		if ( 'pyme' !== $client_type ) {
			return '';
		}
		return ! empty( $manual_tracking )
			? self::PAYMENT_STATUS_PAID
			: self::PAYMENT_STATUS_PENDING;
	}

	/**
	 * Devuelve la configuración de display (label / hint / class / icono) para un
	 * estado de envío. El `is_pyme` solo cambia el hint de NOT_PACKAGED (Pyme
	 * necesita pagar antes de empaquetarse, Corpo no).
	 */
	public static function get_shipping_status_config( $status, $is_pyme = false ) {
		$icon_package_open  = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22V12"/><path d="m3.3 7 8.7 5 8.7-5"/><path d="M20.5 7.27 12 12 3.5 7.27"/><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/></svg>';
		$icon_package       = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="16.5" y1="9.4" x2="7.5" y2="4.21"/><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/></svg>';
		$icon_truck         = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 3h15v13H1z"/><path d="M16 8h4l3 3v5h-7V8z"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg>';
		$icon_check         = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>';
		$icon_check_circle  = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/></svg>';
		$icon_alert         = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>';

		$configs = array(
			self::SHIPPING_STATUS_NOT_PACKAGED => array(
				'label' => __( 'Por Empaquetar', 'andreani-shipping' ),
				'hint'  => __( 'El envío todavía no se generó en Andreani. Reintentá desde la columna de acciones.', 'andreani-shipping' ),
				'class' => 'andr-status--not-packaged',
				'icon'  => $icon_package_open,
			),
			self::SHIPPING_STATUS_PACKAGED => array(
				'label' => __( 'Empaquetado', 'andreani-shipping' ),
				'hint'  => $is_pyme
					? __( 'Generado en Andreani. Esperando que el cliente pague el envío en el portal de Andreani Pymes.', 'andreani-shipping' )
					: __( 'Generado en Andreani. Listo para despachar.', 'andreani-shipping' ),
				'class' => 'andr-status--packaged',
				'icon'  => $icon_package,
			),
			self::SHIPPING_STATUS_READY => array(
				'label' => __( 'Listo', 'andreani-shipping' ),
				'hint'  => $is_pyme
					? __( 'El cliente pagó el envío y está listo para despacharse.', 'andreani-shipping' )
					: __( 'Marcado como enviado. Listo para que Andreani lo retire.', 'andreani-shipping' ),
				'class' => 'andr-status--ready',
				'icon'  => $icon_check,
			),
			self::SHIPPING_STATUS_IN_TRANSIT => array(
				'label' => __( 'En camino', 'andreani-shipping' ),
				'hint'  => __( 'Despachado y en camino al destino.', 'andreani-shipping' ),
				'class' => 'andr-status--in-transit',
				'icon'  => $icon_truck,
			),
			self::SHIPPING_STATUS_DELIVERED => array(
				'label' => __( 'Entregado', 'andreani-shipping' ),
				'hint'  => __( 'Entregado al destinatario.', 'andreani-shipping' ),
				'class' => 'andr-status--delivered',
				'icon'  => $icon_check_circle,
			),
			self::SHIPPING_STATUS_ERROR => array(
				'label' => __( 'Error', 'andreani-shipping' ),
				'hint'  => __( 'Error al crear el envío. Podés reintentar.', 'andreani-shipping' ),
				'class' => 'andr-status--error',
				'icon'  => $icon_alert,
			),
		);

		return isset( $configs[ $status ] ) ? $configs[ $status ] : $configs[ self::SHIPPING_STATUS_ERROR ];
	}

	public static function get_payment_status_config( $status ) {
		$configs = array(
			self::PAYMENT_STATUS_PENDING => array(
				'label' => __( 'Pendiente', 'andreani-shipping' ),
				'hint'  => __( 'Esperando confirmación de pago en Andreani Pymes.', 'andreani-shipping' ),
				'class' => 'andr-badge--warning',
			),
			self::PAYMENT_STATUS_PAID => array(
				'label' => __( 'Pagado', 'andreani-shipping' ),
				'hint'  => __( 'Pago confirmado.', 'andreani-shipping' ),
				'class' => 'andr-badge--success',
			),
		);

		return isset( $configs[ $status ] ) ? $configs[ $status ] : $configs[ self::PAYMENT_STATUS_PENDING ];
	}

	private function build_item_from_order( $order ) {
		$data = self::get_order_shipment_data( $order );

		$products = array();
		foreach ( $order->get_items() as $item ) {
			$products[] = array(
				'name' => $item->get_name(),
				'qty'  => $item->get_quantity(),
			);
		}

		return array_merge( $data, array(
			'customer_name'      => $order->get_formatted_billing_full_name(),
			'dni'                => $order->get_meta( '_billing_dni', true ),
			'shipping_city'      => $order->get_shipping_city(),
			'shipping_state'     => $order->get_shipping_state(),
			'shipping_postcode'  => $order->get_shipping_postcode(),
			'products'           => $products,
			'andreani_pedido_id' => $data['is_pyme'] ? $data['pedido_id'] : '',
			'can_retry'          => ! $data['created'],
			'can_mark_shipped'   => $data['created'] && ! $data['shipped'],
			'can_edit_tracking'  => $data['created'] && $data['shipped'],
			'last_error'         => $order->get_meta( '_andreani_last_error', true ),
			'last_error_body'    => $order->get_meta( '_andreani_last_error_body', true ),
		) );
	}

	/**
	 * URL de edición del pedido, ramificando entre HPOS y posts legacy.
	 */
	private function get_order_edit_url( $order_id ) {
		if ( class_exists( 'Automattic\WooCommerce\Utilities\OrderUtil' )
			&& Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() ) {
			return admin_url( 'admin.php?page=wc-orders&action=edit&id=' . $order_id );
		}
		return admin_url( 'post.php?post=' . $order_id . '&action=edit' );
	}

	/**
	 * Renderizar el HTML de una sola fila (usado por AJAX para refrescar una orden puntual).
	 */
	public function get_row_html( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return '';
		}

		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns() );

		$item = $this->build_item_from_order( $order );

		ob_start();
		$this->single_row( $item );
		return ob_get_clean();
	}
}
