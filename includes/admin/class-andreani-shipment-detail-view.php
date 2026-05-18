<?php
/**
 * @package Andreani_Shipping
 */

defined( 'ABSPATH' ) || exit;

class Andreani_Shipment_Detail_View {

	public static function render( $order_id ) {
		$order_id = absint( $order_id );
		if ( ! $order_id ) {
			return '';
		}

		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return '';
		}

		$data             = Andreani_Shipments_List::get_order_shipment_data( $order );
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

		$weight_unit  = (string) get_option( 'woocommerce_weight_unit', 'kg' );
		$total_weight = 0.0;
		$dim_unit     = (string) get_option( 'woocommerce_dimension_unit', 'cm' );
		$items_data   = array();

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

			$l = (float) $product->get_length();
			$w = (float) $product->get_width();
			$h = (float) $product->get_height();
			$dims = ( $l > 0 && $w > 0 && $h > 0 )
				? sprintf( '%s×%s×%s %s', self::format_number( $l ), self::format_number( $w ), self::format_number( $h ), $dim_unit )
				: '';

			$line_total = (float) $item->get_total();
			$unit_price = $qty > 0 ? $line_total / $qty : $line_total;

			$items_data[] = array(
				'qty'        => $qty,
				'name'       => $item->get_name(),
				'dims'       => $dims,
				'unit_price' => $unit_price,
			);
		}

		$dimensions_str = '—';
		$first_with_dims_index = null;
		foreach ( $items_data as $idx => $d ) {
			if ( '' !== $d['dims'] ) {
				$first_with_dims_index = $idx;
				break;
			}
		}
		if ( null !== $first_with_dims_index ) {
			$first = $items_data[ $first_with_dims_index ];
			$dimensions_str = $first['dims'];
			if ( $first['qty'] > 1 ) {
				$dimensions_str .= ' ×' . $first['qty'];
			}
			$other_items_count = count( $items_data ) - 1;
			if ( $other_items_count > 0 ) {
				$dimensions_str .= sprintf(
					/* translators: %d: cantidad de productos adicionales en el envío */
					_n( ' + %d más', ' + %d más', $other_items_count, 'andreani-shipping' ),
					$other_items_count
				);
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

		// Número interno persistido al crear el envío. Para órdenes viejas sin ese meta,
		// fallback al formato "#{order_number}-{pedido_id}" cuando es Pyme.
		$numero_interno_display = (string) $order->get_meta( '_order_andreani_numero_interno', true );
		if ( '' === $numero_interno_display && $is_pyme && ! empty( $data['pedido_id'] ) ) {
			$numero_interno_display = '#' . $data['order_number'] . '-' . $data['pedido_id'];
		}

		// Número de contrato: leemos el meta persistido al momento de crear el envío
		// (Pyme/Corpo `save_order_response` lo guarda). Para órdenes viejas que no tienen
		// el meta, caemos a inferencia cruzando $delivery_mode con la option de contratos
		// del cliente actual.
		$contract_number = (string) $order->get_meta( '_order_andreani_contract_number', true );
		$type_info       = Andreani_Client_Type::from_id( $client_type );
		if ( '' === $contract_number && ! empty( $delivery_mode ) && $type_info ) {
			$info_data = get_option( $type_info->info_option_name(), array() );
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
		$tipo_label     = $type_info ? $type_info->label() : 'Pyme';
		$tipo_class     = $type_info && $type_info->is( Andreani_Client_Type::CORPORATIVO ) ? 'corpo' : 'pyme';

		$andreani_id_display = '';
		if ( $is_pyme && ! empty( $data['pedido_id'] ) ) {
			$andreani_id_display = $numero_interno_display;
		} elseif ( ! empty( $display_tracking ) ) {
			$andreani_id_display = (string) $display_tracking;
		}

		$shipping_status  = Andreani_Shipments_List::compute_shipping_status( $order, (bool) $data['created'], (bool) $data['shipped'] );
		$has_payment_step = $type_info ? $type_info->has_payment_step() : false;
		$status_config    = Andreani_Shipments_List::get_shipping_status_config( $shipping_status, $has_payment_step );
		$status_label    = $status_config['label'];
		$status_class    = str_replace( 'andr-status--', '', $status_config['class'] );

		$date_created = $order->get_date_created();
		$created_at   = $date_created ? $date_created->date_i18n( 'd/m/Y H:i' ) : '';

		$has_shipping_error = Andreani_Shipments_List::SHIPPING_STATUS_ERROR === $shipping_status;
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
			foreach ( $items_data as $row ) {
				$dims_display = '' !== $row['dims'] ? $row['dims'] : '—';
				$html .= '<li>';
				$html .=   '<span class="andreani-detail__shipment-product-qty">' . esc_html( $row['qty'] ) . '×</span>';
				$html .=   '<span class="andreani-detail__shipment-product-name">' . esc_html( $row['name'] ) . '</span>';
				$html .=   '<span class="andreani-detail__shipment-product-price">' . wp_kses_post( wc_price( $row['unit_price'] ) ) . '</span>';
				$html .=   '<span class="andreani-detail__shipment-product-dims">' . esc_html( $dims_display ) . '</span>';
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
			$payment_config = Andreani_Shipments_List::get_payment_status_config( $data['payment_status'] );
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

}
