<?php
/**
 * Tabla de envios Andreani usando WP_List_Table
 *
 * @package AndreaniPlugin
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

class Andreani_Shipments_List extends WP_List_Table {

	const PER_PAGE = 20;

	public function __construct() {
		parent::__construct( array(
			'singular' => __( 'Envío', 'andreani-shipping' ),
			'plural'   => __( 'Envíos', 'andreani-shipping' ),
			'ajax'     => true,
		) );
	}

	/**
	 * Columnas de la tabla
	 */
	public function get_columns() {
		$columns = array(
			'cb'            => '<input type="checkbox" />',
			'order_number'  => __( 'Pedido', 'andreani-shipping' ),
			'customer'      => __( 'Cliente', 'andreani-shipping' ),
			'destination'   => __( 'Destino', 'andreani-shipping' ),
			'products'      => __( 'Productos', 'andreani-shipping' ),
			'client_type'   => __( 'Tipo', 'andreani-shipping' ),
			'delivery_mode' => __( 'Servicio', 'andreani-shipping' ),
			'status'        => __( 'Estado', 'andreani-shipping' ),
		);

		// Solo mostrar columna ID Orden para clientes Pyme
		if ( 'pyme' === Andreani_Api_Manager::get_client_type() ) {
			$columns['andreani_id'] = __( 'ID Orden', 'andreani-shipping' );
		}

		$columns['tracking'] = __( 'Seguimiento', 'andreani-shipping' );
		$columns['date']     = __( 'Fecha', 'andreani-shipping' );
		$columns['actions']  = __( 'Acciones', 'andreani-shipping' );

		return $columns;
	}

	/**
	 * Columnas ordenables
	 */
	public function get_sortable_columns() {
		return array(
			'order_number'  => array( 'order_id', false ),
			'date'          => array( 'date', true ),
			'client_type'   => array( 'client_type', false ),
			'delivery_mode' => array( 'delivery_mode', false ),
			'status'        => array( 'status', false ),
		);
	}

	/**
	 * Checkbox para bulk actions
	 */
	public function column_cb( $item ) {
		return sprintf(
			'<input type="checkbox" name="order_ids[]" value="%s" />',
			esc_attr( $item['order_id'] )
		);
	}

	/**
	 * Columna pedido
	 */
	public function column_order_number( $item ) {
		$order_url = $this->get_order_edit_url( $item['order_id'] );
		return sprintf(
			'<a href="%s" target="_blank" rel="noopener"><strong>#%s</strong></a>',
			esc_url( $order_url ),
			esc_html( $item['order_number'] )
		);
	}

	/**
	 * Columna cliente
	 */
	public function column_customer( $item ) {
		$name = esc_html( $item['customer_name'] );
		$dni  = ! empty( $item['dni'] ) ? '<br><small>DNI: ' . esc_html( $item['dni'] ) . '</small>' : '';
		return $name . $dni;
	}

	/**
	 * Columna destino
	 */
	public function column_destination( $item ) {
		$city = $item['shipping_city'];
		$cp   = $item['shipping_postcode'];

		if ( empty( $city ) && empty( $cp ) ) {
			return '<span class="andreani-destination--empty">-</span>';
		}

		$parts = array_filter( array( $city, $cp ) );
		return '<span class="andreani-destination">' . esc_html( implode( ', ', $parts ) ) . '</span>';
	}

	/**
	 * Columna productos
	 */
	public function column_products( $item ) {
		$products = $item['products'];

		if ( empty( $products ) ) {
			return '<span class="andreani-products--empty">-</span>';
		}

		$first = $products[0];
		$text  = sprintf( '%d× %s', $first['qty'], esc_html( $first['name'] ) );
		$count = count( $products );

		if ( $count > 1 ) {
			$extra = $count - 1;
			$text .= sprintf( ' <span class="andreani-products-more">+%d más</span>', $extra );
		}

		return '<span class="andreani-products">' . $text . '</span>';
	}

	/**
	 * Columna tipo de cliente
	 */
	public function column_client_type( $item ) {
		$type = $item['client_type'];
		$label = 'corporativo' === $type ? 'Corpo' : 'Pyme';
		$class = 'corporativo' === $type ? 'andreani-badge--corpo' : 'andreani-badge--pyme';

		return sprintf(
			'<span class="andreani-badge %s">%s</span>',
			esc_attr( $class ),
			esc_html( $label )
		);
	}

	/**
	 * Columna estado
	 */
	public function column_status( $item ) {
		$status = $item['andreani_status'];
		$is_pyme = ! empty( $item['is_pyme'] );

		$configs = array(
			'success_corpo' => array(
				'label' => __( 'Listo', 'andreani-shipping' ),
				'hint'  => __( 'Creado en Andreani. Listo para despachar.', 'andreani-shipping' ),
				'class' => 'andreani-status--ready',
			),
			'success_pyme' => array(
				'label' => __( 'Por pagar', 'andreani-shipping' ),
				'hint'  => __( 'Creado en Andreani. Falta pagar en el portal para obtener el tracking.', 'andreani-shipping' ),
				'class' => 'andreani-status--awaiting',
			),
			'shipped' => array(
				'label' => __( 'Enviado', 'andreani-shipping' ),
				'hint'  => __( 'Despachado y en camino.', 'andreani-shipping' ),
				'class' => 'andreani-status--shipped',
			),
			'error' => array(
				'label' => __( 'Fallido', 'andreani-shipping' ),
				'hint'  => __( 'Error al crear. Podés reintentar.', 'andreani-shipping' ),
				'class' => 'andreani-status--error',
			),
			'not_created' => array(
				'label' => __( 'Pendiente', 'andreani-shipping' ),
				'hint'  => __( 'Aún no se procesó.', 'andreani-shipping' ),
				'class' => 'andreani-status--pending',
			),
		);

		if ( 'success' === $status ) {
			$config_key = $is_pyme ? 'success_pyme' : 'success_corpo';
		} else {
			$config_key = $status;
		}

		$config = isset( $configs[ $config_key ] ) ? $configs[ $config_key ] : $configs['not_created'];

		$output = sprintf(
			'<span class="andreani-status %s" title="%s">%s</span>',
			esc_attr( $config['class'] ),
			esc_attr( $config['hint'] ),
			esc_html( $config['label'] )
		);

		if ( 'error' === $status && ! empty( $item['last_error'] ) ) {
			$body_html = '';
			if ( ! empty( $item['last_error_body'] ) ) {
				$body_html = sprintf(
					'<div class="andreani-error-tooltip__body-section">
						<strong>%s</strong>
						<pre class="andreani-error-tooltip__body-json">%s</pre>
						<button type="button" class="andreani-error-tooltip__copy" data-copy-text="%s">%s</button>
					</div>',
					esc_html__( 'Body enviado:', 'andreani-shipping' ),
					esc_html( $item['last_error_body'] ),
					esc_attr( $item['last_error_body'] ),
					esc_html__( 'Copiar body', 'andreani-shipping' )
				);
			}

			$output .= sprintf(
				'<button type="button" class="andreani-error-trigger" data-error="%s" title="%s">
					<span class="dashicons dashicons-warning"></span>
				</button>
				<div class="andreani-error-tooltip" style="display:none;">
					<div class="andreani-error-tooltip__content">
						<code>%s</code>
						<button type="button" class="andreani-error-tooltip__copy" data-copy-text="%s">%s</button>
						%s
					</div>
				</div>',
				esc_attr( $item['last_error'] ),
				esc_attr__( 'Ver error', 'andreani-shipping' ),
				esc_html( $item['last_error'] ),
				esc_attr( $item['last_error'] ),
				esc_html__( 'Copiar error', 'andreani-shipping' ),
				$body_html
			);
		}

		return $output;
	}

	/**
	 * Columna servicio de entrega
	 */
	public function column_delivery_mode( $item ) {
		$mode = $item['delivery_mode'];

		if ( empty( $mode ) ) {
			return '<span class="andreani-delivery-mode--empty">-</span>';
		}

		return '<span class="andreani-delivery-mode">' . esc_html( ucfirst( $mode ) ) . '</span>';
	}

	public function column_andreani_id( $item ) {
		if ( empty( $item['andreani_pedido_id'] ) ) {
			return '<span class="andreani-tracking--empty">-</span>';
		}

		$display_id = '#' . $item['order_number'] . '-' . $item['andreani_pedido_id'];

		return sprintf(
			'<code class="andreani-tracking-code andreani-copy-click" data-tracking="%s" title="%s">%s</code>',
			esc_attr( $display_id ),
			esc_attr__( 'Click para copiar', 'andreani-shipping' ),
			esc_html( $display_id )
		);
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

	/**
	 * Columna fecha
	 */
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

	/**
	 * Columna acciones
	 */
	public function column_actions( $item ) {
		$actions = array();

		if ( ! empty( $item['display_tracking'] ) ) {
			$tracking_url = 'https://www.andreani.com/envio/' . rawurlencode( $item['display_tracking'] );
			$actions[] = sprintf(
				'<a href="%s" target="_blank" rel="noopener" class="andreani-action-btn" title="%s">
					<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
				</a>',
				esc_url( $tracking_url ),
				esc_attr__( 'Ver seguimiento', 'andreani-shipping' )
			);
		}

		if ( 'corporativo' === $item['client_type'] && ! empty( $item['display_tracking'] ) ) {
			$actions[] = sprintf(
				'<button type="button" class="button button-small andreani-download-label"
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
				'<button type="button" class="button button-small andreani-mark-shipped"
					data-order-id="%s"
					data-order-number="%s"
					data-client-type="%s"
					data-andreani-id="%s"
					title="%s">
					<svg class="andreani-action-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 3h15v13H1z"/><path d="M16 8h4l3 3v5h-7V8z"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg>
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
				'<button type="button" class="andreani-action-btn andreani-edit-tracking"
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
				'<button type="button" class="button button-small andreani-retry"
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

	/**
	 * Mensaje cuando no hay items
	 */
	public function no_items() {
		esc_html_e( 'No se encontraron envios de Andreani.', 'andreani-shipping' );
	}

	/**
	 * Filtros extra (dropdowns)
	 */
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
				<option value="success" <?php selected( $status, 'success' ); ?>><?php echo esc_html( $success_label ); ?></option>
				<option value="shipped" <?php selected( $status, 'shipped' ); ?>><?php esc_html_e( 'Enviado', 'andreani-shipping' ); ?></option>
				<option value="error" <?php selected( $status, 'error' ); ?>><?php esc_html_e( 'Fallido', 'andreani-shipping' ); ?></option>
			</select>

			<?php submit_button( __( 'Filtrar', 'andreani-shipping' ), '', 'filter_action', false ); ?>
		</div>
		<?php
	}

	/**
	 * Acciones en lote
	 */
	public function get_bulk_actions() {
		return array(
			'bulk_mark_shipped' => __( 'Marcar como enviados', 'andreani-shipping' ),
		);
	}

	/**
	 * Generar fila con data-order-id para updates parciales
	 */
	public function single_row( $item ) {
		echo '<tr data-order-id="' . esc_attr( $item['order_id'] ) . '">';
		$this->single_row_columns( $item );
		echo '</tr>';
	}

	/**
	 * Preparar items para la tabla
	 */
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

	/**
	 * Construir argumentos de query
	 */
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

		return $args;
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

	/**
	 * Obtener datos de envios desde pedidos WooCommerce
	 */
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
		$filter_conditions = self::build_filter_meta_query( $client_type, $andreani_status );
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

		$db_sortable_fields = array(
			'date'     => 'date',
			'order_id' => 'ID',
		);

		$sort_field = isset( $args['orderby'] ) ? $args['orderby'] : 'date';
		$sort_order = isset( $args['order'] ) ? $args['order'] : 'DESC';
		$can_db_sort = isset( $db_sortable_fields[ $sort_field ] );

		if ( $can_db_sort ) {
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

		$items = $this->sort_items( $items, $sort_field, $sort_order );

		$total = count( $items );

		$items = array_slice( $items, $args['offset'], $args['limit'] );

		return array(
			'items' => $items,
			'total' => $total,
		);
	}

	/**
	 * Ordenar items por campo especificado
	 */
	private function sort_items( $items, $orderby, $order ) {
		if ( empty( $items ) || empty( $orderby ) ) {
			return $items;
		}

		$field_map = array(
			'order_id'      => 'order_id',
			'date'          => 'date_created',
			'status'        => 'andreani_status',
			'client_type'   => 'client_type',
			'delivery_mode' => 'delivery_mode',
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
			'display_tracking' => $display_tracking,
			'date_created'     => $order->get_date_created() ? $order->get_date_created()->date( 'Y-m-d H:i:s' ) : '',
		);
	}

	/**
	 * Construir item desde orden WC
	 */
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
	 * Obtener URL de edicion del pedido (compatible HPOS)
	 */
	private function get_order_edit_url( $order_id ) {
		if ( class_exists( 'Automattic\WooCommerce\Utilities\OrderUtil' )
			&& Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() ) {
			return admin_url( 'admin.php?page=wc-orders&action=edit&id=' . $order_id );
		}
		return admin_url( 'post.php?post=' . $order_id . '&action=edit' );
	}

	/**
	 * Generar HTML de una fila para un order_id específico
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
