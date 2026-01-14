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
			'singular' => __( 'Envio', 'andreani-shipping' ),
			'plural'   => __( 'Envios', 'andreani-shipping' ),
			'ajax'     => false,
		) );
	}

	/**
	 * Columnas de la tabla
	 */
	public function get_columns() {

		$client_type = Andreani_Api_Manager::get_client_type();

		$tracking_label = 'corporativo' === $client_type
			? __( 'Nro Seguimiento', 'andreani-shipping' )
			: __( 'ID Orden', 'andreani-shipping' );

		return array(
			'cb'            => '<input type="checkbox" />',
			'order_number'  => __( 'Pedido', 'andreani-shipping' ),
			'customer'      => __( 'Cliente', 'andreani-shipping' ),
			'destination'   => __( 'Destino', 'andreani-shipping' ),
			'products'      => __( 'Productos', 'andreani-shipping' ),
			'client_type'   => __( 'Tipo', 'andreani-shipping' ),
			'delivery_mode' => __( 'Servicio', 'andreani-shipping' ),
			'status'        => __( 'Estado', 'andreani-shipping' ),
			'tracking'      => $tracking_label,
			'date'          => __( 'Fecha', 'andreani-shipping' ),
			'actions'       => __( 'Acciones', 'andreani-shipping' ),
		);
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
			'<a href="%s"><strong>#%s</strong></a>',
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
		$configs = array(
			'success'     => array( 'label' => __( 'Generado', 'andreani-shipping' ), 'class' => 'andreani-status--success' ),
			'error'       => array( 'label' => __( 'Error', 'andreani-shipping' ), 'class' => 'andreani-status--error' ),
			'not_created' => array( 'label' => __( 'No creado', 'andreani-shipping' ), 'class' => 'andreani-status--none' ),
		);

		$config = isset( $configs[ $status ] ) ? $configs[ $status ] : $configs['not_created'];

		return sprintf(
			'<span class="andreani-status %s">%s</span>',
			esc_attr( $config['class'] ),
			esc_html( $config['label'] )
		);
	}

	/**
	 * Columna servicio de entrega
	 */
	public function column_delivery_mode( $item ) {
		$mode = $item['delivery_mode'];

		if ( empty( $mode ) ) {
			return '<span class="andreani-delivery-mode--empty">-</span>';
		}

		return sprintf(
			'<span class="andreani-badge andreani-badge--delivery">%s</span>',
			esc_html( ucfirst( $mode ) )
		);
	}

	/**
	 * Columna tracking
	 */
	public function column_tracking( $item ) {
		if ( empty( $item['tracking_number'] ) ) {
			return '<span class="andreani-tracking--empty">-</span>';
		}

		$tracking = esc_html( $item['tracking_number'] );

		$output = '<div class="andreani-tracking-wrapper">';
		$output .= sprintf(
			'<code class="andreani-tracking-code" data-tracking="%s" title="%s">%s</code>',
			esc_attr( $item['tracking_number'] ),
			esc_attr( $item['tracking_number'] ),
			$tracking
		);
		$output .= sprintf(
			'<button type="button" class="andreani-tracking-copy" data-tracking="%s" title="%s"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 01-2-2V4a2 2 0 012-2h9a2 2 0 012 2v1"/></svg></button>',
			esc_attr( $item['tracking_number'] ),
			esc_attr__( 'Copiar', 'andreani-shipping' )
		);

		if ( 'corporativo' === $item['client_type'] ) {
			$tracking_url = 'https://www.andreani.com/envio/' . rawurlencode( $item['tracking_number'] );
			$output .= sprintf(
				'<a href="%s" target="_blank" rel="noopener" class="andreani-tracking-link" title="%s"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 3h15v13H1z"/><path d="M16 8h4l3 3v5h-7V8z"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg></a>',
				esc_url( $tracking_url ),
				esc_attr__( 'Ver seguimiento', 'andreani-shipping' )
			);
		}

		$output .= '</div>';

		return $output;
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

		$order_url = $this->get_order_edit_url( $item['order_id'] );
		$actions[] = sprintf(
			'<a href="%s" target="_blank" rel="noopener" class="button button-small" title="%s">
				<span class="dashicons dashicons-visibility"></span>
			</a>',
			esc_url( $order_url ),
			esc_attr__( 'Ver pedido', 'andreani-shipping' )
		);

		if ( 'corporativo' === $item['client_type'] && ! empty( $item['tracking_number'] ) ) {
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

		$client_type = isset( $_GET['client_type'] ) ? sanitize_text_field( wp_unslash( $_GET['client_type'] ) ) : '';
		$status      = isset( $_GET['andreani_status'] ) ? sanitize_text_field( wp_unslash( $_GET['andreani_status'] ) ) : '';
		?>
		<div class="alignleft actions">
			<select name="client_type">
				<option value=""><?php esc_html_e( 'Todos los tipos', 'andreani-shipping' ); ?></option>
				<option value="pyme" <?php selected( $client_type, 'pyme' ); ?>><?php esc_html_e( 'Pyme', 'andreani-shipping' ); ?></option>
				<option value="corporativo" <?php selected( $client_type, 'corporativo' ); ?>><?php esc_html_e( 'Corporativo', 'andreani-shipping' ); ?></option>
			</select>

			<select name="andreani_status">
				<option value=""><?php esc_html_e( 'Todos los estados', 'andreani-shipping' ); ?></option>
				<option value="success" <?php selected( $status, 'success' ); ?>><?php esc_html_e( 'Generado', 'andreani-shipping' ); ?></option>
				<option value="error" <?php selected( $status, 'error' ); ?>><?php esc_html_e( 'Error', 'andreani-shipping' ); ?></option>
			</select>

			<?php submit_button( __( 'Filtrar', 'andreani-shipping' ), '', 'filter_action', false ); ?>
		</div>
		<?php
	}

	/**
	 * Acciones en lote
	 */
	public function get_bulk_actions() {
		$actions = array();

		$client_type = Andreani_Api_Manager::get_client_type();

		if ( 'corporativo' === $client_type ) {
			// $actions['download_labels'] = __( 'Descargar etiquetas', 'andreani-shipping' );
		}

		return $actions;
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

		if ( ! empty( $_GET['orderby'] ) ) {
			$args['orderby'] = sanitize_text_field( wp_unslash( $_GET['orderby'] ) );
		}
		if ( ! empty( $_GET['order'] ) ) {
			$args['order'] = strtoupper( sanitize_text_field( wp_unslash( $_GET['order'] ) ) ) === 'ASC' ? 'ASC' : 'DESC';
		}
		if ( ! empty( $_GET['client_type'] ) ) {
			$args['client_type'] = sanitize_text_field( wp_unslash( $_GET['client_type'] ) );
		}
		if ( ! empty( $_GET['andreani_status'] ) ) {
			$args['andreani_status'] = sanitize_text_field( wp_unslash( $_GET['andreani_status'] ) );
		}
		if ( ! empty( $_GET['s'] ) ) {
			$args['search'] = sanitize_text_field( wp_unslash( $_GET['s'] ) );
		}

		return $args;
	}

	/**
	 * Obtener datos de envios desde pedidos WooCommerce
	 */
	private function get_shipments_data( $args ) {
		$orders_args = array(
			'type'           => 'shop_order',
			'limit'          => $args['limit'],
			'offset'         => $args['offset'],
			'orderby'        => 'date' === $args['orderby'] ? 'date' : 'id',
			'order'          => $args['order'],
			'shipping_method' => ANDREANI_SHIPPING_METHOD_ID,
		);

		if ( ! empty( $args['search'] ) ) {
			$search = $args['search'];
			if ( is_numeric( $search ) ) {
				$orders_args['id'] = absint( $search );
			} else {
				$orders_args['meta_query'] = array(
					'relation' => 'OR',
					array(
						'key'     => '_order_andreani_tracking_number',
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

		$orders = wc_get_orders( $orders_args );

		$orders_for_count = wc_get_orders( array_merge( $orders_args, array(
			'limit'  => -1,
			'offset' => 0,
			'return' => 'ids',
		) ) );

		$items = array();
		foreach ( $orders as $order ) {
			$item = $this->build_item_from_order( $order );

			if ( ! empty( $args['client_type'] ) && $item['client_type'] !== $args['client_type'] ) {
				continue;
			}
			if ( ! empty( $args['andreani_status'] ) && $item['andreani_status'] !== $args['andreani_status'] ) {
				continue;
			}

			$items[] = $item;
		}

		$items = $this->sort_items( $items, $args['orderby'], $args['order'] );

		return array(
			'items' => $items,
			'total' => count( $orders_for_count ),
		);
	}

	/**
	 * Ordenar items por campo especificado
	 */
	private function sort_items( $items, $orderby, $order ) {
		$sortable_in_php = array( 'delivery_mode', 'status', 'client_type' );

		if ( ! in_array( $orderby, $sortable_in_php, true ) ) {
			return $items;
		}

		$field = 'status' === $orderby ? 'andreani_status' : $orderby;

		usort( $items, function( $a, $b ) use ( $field, $order ) {
			$val_a = isset( $a[ $field ] ) ? strtolower( (string) $a[ $field ] ) : '';
			$val_b = isset( $b[ $field ] ) ? strtolower( (string) $b[ $field ] ) : '';

			$result = strcmp( $val_a, $val_b );

			return 'DESC' === $order ? -$result : $result;
		} );

		return $items;
	}

	/**
	 * Construir item desde orden WC
	 */
	private function build_item_from_order( $order ) {
		$order_id      = $order->get_id();
		$created       = (bool) $order->get_meta( '_order_andreani_created', true );
		$client_type   = $order->get_meta( '_order_andreani_client_type', true );
		$tracking      = $order->get_meta( '_order_andreani_tracking_number', true );
		$pedido_id     = $order->get_meta( '_order_andreani_pedido_id', true );
		$delivery_mode = $order->get_meta( '_order_andreani_delivery_mode', true );
		$retry_count   = (int) $order->get_meta( '_andreani_retry_count', true );
		$max_retries   = 3;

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

		$status = 'not_created';
		if ( $created ) {
			if ( 'corporativo' === $client_type && ! empty( $tracking ) ) {
				$status = 'success';
			} elseif ( 'pyme' === $client_type && ! empty( $pedido_id ) ) {
				$status = 'success';
			} else {
				$status = 'success';
			}
		} else {
			$status = 'error';
		}

		$display_tracking = $tracking;
		if ( 'pyme' === $client_type && ! empty( $pedido_id ) ) {
			$display_tracking = '#' . $order->get_order_number() . '-' . $pedido_id;
		} elseif ( empty( $display_tracking ) ) {
			$display_tracking = $pedido_id;
		}

		$products = array();
		foreach ( $order->get_items() as $item ) {
			$products[] = array(
				'name' => $item->get_name(),
				'qty'  => $item->get_quantity(),
			);
		}

		return array(
			'order_id'          => $order_id,
			'order_number'      => $order->get_order_number(),
			'customer_name'     => $order->get_formatted_billing_full_name(),
			'dni'               => $order->get_meta( '_billing_dni', true ),
			'shipping_city'     => $order->get_shipping_city(),
			'shipping_state'    => $order->get_shipping_state(),
			'shipping_postcode' => $order->get_shipping_postcode(),
			'products'          => $products,
			'client_type'       => $client_type,
			'andreani_status'   => $status,
			'delivery_mode'     => $delivery_mode,
			'tracking_number'   => $display_tracking,
			'date_created'      => $order->get_date_created() ? $order->get_date_created()->date( 'Y-m-d H:i:s' ) : '',
			'can_retry'         => ! $created && $retry_count < $max_retries,
		);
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
}
