<?php
/**
 * Andreani_Api_Utils
 *
 * @package Andreani_Shipping
 */

defined( 'ABSPATH' ) || exit;

class Andreani_Api_Utils {
    /**
     * Separa una dirección argentina en calle y número (altura)
     *
     * @param string $address Dirección completa
     * @return array Array con 'street' y 'number'
     */
    public static function parse_address_street_number( $address ) {
        $address = trim( $address );

        if ( empty( $address ) ) {
            return array(
                'street' => '',
                'number' => 'S/N',
            );
        }

        // Buscar el último número de 2+ dígitos (la altura típicamente es el último número grande)
        // Soporta sufijos como "1234-A", "1234bis", "1234/2"
        if ( preg_match( '/^(.+)\s+(\d{2,}(?:[-\/]?\w*)?)\s*(?:piso|depto|dto|dpto|pb|pa|of|oficina|local|casa|lote|mza?|uf)?.*$/iu', $address, $matches ) ) {
            $street = trim( $matches[1] );
            $number = trim( $matches[2] );

            if ( ! empty( $street ) && ! empty( $number ) ) {
                return array(
                    'street' => $street,
                    'number' => $number,
                );
            }
        }

        return array(
            'street' => $address,
            'number' => 'S/N',
        );
    }

    /**
     * Normaliza el nombre de un modo de entrega a una key ascii-safe.
     *
     * El API de Andreani devuelve nombres como "A domicilio", "Estándar", "Llega hoy",
     * que luego corpo normaliza a lowercase con acentos ("estándar", "llega hoy")
     * y pyme usa tal cual vengan. Los acentos y espacios generan problemas al usarlos
     * como keys JSON (encoding, matching estricto), por eso acá las pasamos todas
     * por el mismo filtro ascii-safe y así corpo y pyme quedan alineados.
     *
     * Ejemplos:
     *   "Estándar"      → "estandar"
     *   "A sucursal"    → "a-sucursal"
     *   "Llega hoy"     → "llega-hoy"
     *   "bigger"        → "bigger"
     *
     * @param string $modo_nombre Nombre del modo (puede venir con acentos/espacios/mayúsculas).
     * @return string Slug ascii-safe. Vacío si el input es vacío.
     */
    public static function normalize_modo_key( $modo_nombre ) {
        if ( ! is_string( $modo_nombre ) || '' === $modo_nombre ) {
            return '';
        }
        return sanitize_title( remove_accents( $modo_nombre ) );
    }

    /**
     * Normaliza un código postal argentino extrayendo los 4 dígitos
     * Soporta formato CPA (C1292ABC) y numérico (1292)
     *
     * @param string $postcode Código postal en cualquier formato
     * @return string Código postal de 4 dígitos o el original si no matchea
     */
    public static function normalize_postcode( $postcode ) {
        $postcode = trim( $postcode );

        if ( preg_match( '/^\d{4}$/', $postcode ) ) {
            return $postcode;
        }

        if ( preg_match( '/^[A-Za-z](\d{4})[A-Za-z]{0,3}$/', $postcode, $matches ) ) {
            return $matches[1];
        }

        return $postcode;
    }

    /**
     * Validar que el package de WooCommerce tenga productos válidos para envío
     *
     * @param array $package Datos del paquete de WooCommerce
     * @return bool
     */
    public static function validate_package( $package ) {
        if ( ! isset( $package['contents'] ) || empty( $package['contents'] ) ) {
            Andreani_Utils::andreani_log( '[COTIZACION] Paquete vacío - no hay productos en el carrito', 'warning' );
            return false;
        }

        $has_shipping_products = false;

        foreach ( $package['contents'] as $item_id => $values ) {
            if ( ! $values['data']->needs_shipping() ) {
                continue;
            }

            $has_shipping_products = true;
            $product = $values['data'];
            $peso = $product->get_weight();

            if ( ! $peso ) {
                $product_name = $product->get_name();
                $product_id = $product->get_id();
                Andreani_Utils::andreani_log( "[COTIZACION] Producto sin peso: \"{$product_name}\" (ID: {$product_id}) - configure el peso en WooCommerce > Productos", 'error' );
                return false;
            }
        }

        if ( ! $has_shipping_products ) {
            return false;
        }

        return true;
    }

    /**
     * Convierte el peso a la unidad especificada según la unidad configurada en WooCommerce
     *
     * @param float  $weight Peso del producto
     * @param string $unit   Unidad destino: 'kg' o 'gr'
     * @return float Peso en la unidad especificada
     */
    public static function convert_weight_to_unit( $weight, $unit = 'kg' ) {
        $weight = floatval( $weight );
        $wc_unit = get_option( 'woocommerce_weight_unit', 'kg' );

        if ( $wc_unit === $unit ) {
            return $weight;
        }

        $weight_in_kg = $weight;
        switch ( $wc_unit ) {
            case 'g':
                $weight_in_kg = $weight / 1000;
                break;
            case 'lbs':
                $weight_in_kg = $weight * 0.453592;
                break;
            case 'oz':
                $weight_in_kg = $weight * 0.0283495;
                break;
            case 'kg':
            default:
                $weight_in_kg = $weight;
                break;
        }

        if ( 'gr' === $unit || 'g' === $unit ) {
            return $weight_in_kg * 1000;
        }

        return $weight_in_kg;
    }

    /**
     * Crea las tarifas de envío a partir de la respuesta de la API
     *
     * @param array $rates Tarifas de la API
     * @param string $prefix Prefijo del método de envío
     * @param float $cart_total Total del carrito
     * @return array Tarifas de envío formateadas
     */
    public static function create_shipping_rate_from_response( $rates, $prefix, $cart_total = 0 ) {
        $shipping_rates = array();
        $codes_used = array();

        $config_json = Andreani_Settings_Service::get( 'config_por_modo', '{}' );
        $config_por_modo = json_decode( $config_json, true ) ?: array();

        foreach ( $rates as $rate ) {
            $code = $rate['code'];

            if ( in_array( $code, $codes_used, true ) ) {
                continue;
            }

            // Buscar primero por slug normalizado (nuevo formato a partir de 1.5.0),
            // con fallback a la key cruda para configuraciones viejas.
            $code_key = self::normalize_modo_key( $code );
            if ( '' !== $code_key && isset( $config_por_modo[ $code_key ] ) ) {
                $modo_config = $config_por_modo[ $code_key ];
            } elseif ( isset( $config_por_modo[ $code ] ) ) {
                $modo_config = $config_por_modo[ $code ];
            } else {
                $modo_config = array();
            }
            $is_enabled = isset( $modo_config['enabled'] ) ? $modo_config['enabled'] : true;

            if ( ! $is_enabled ) {
                continue;
            }

            $envio_gratis = isset( $modo_config['envio_gratis'] ) ? $modo_config['envio_gratis'] : false;
            $envio_gratis_monto = isset( $modo_config['envio_gratis_monto'] ) ? floatval( $modo_config['envio_gratis_monto'] ) : 0;

            $aplicar_gratis = false;
            if ( $envio_gratis ) {
                $aplicar_gratis = ( $envio_gratis_monto <= 0 ) || ( $cart_total >= $envio_gratis_monto );
            }

            $cost = $aplicar_gratis ? 0 : $rate['total'];

            $label = 'Andreani (' . $rate['code'] . ')';

            if ( $aplicar_gratis ) {
                $label .= ' - ¡Envío gratis!';
            }

            $shipping_rates[] = array(
                'id'       => $prefix . $code,
                'label'    => $label,
                'cost'     => $cost,
                'calc_tax' => 'per_item',
                'sort'     => 0,
            );
            $codes_used[] = $code;
        }

        return $shipping_rates;
    }

    /**
     * Obtiene los bultos adicionales de un producto
     *
     * @param int $product_id ID del producto
     * @return array Array de bultos adicionales o vacío
     */
    public static function get_bultos_adicionales( $product_id ) {
        $json = get_post_meta( $product_id, '_andreani_bultos_adicionales', true );

        if ( empty( $json ) ) {
            return array();
        }

        $bultos = json_decode( $json, true );

        if ( ! is_array( $bultos ) ) {
            return array();
        }

        return $bultos;
    }

    /**
     * Prepara los productos para la cotización
     *
     * @param array $package Datos del paquete
     * @return array Productos formateados para la cotización
     */
    public static function prepare_products_for_cotizacion($package, $mostrar_sin_decimales = false) {
        $products = array();

        foreach ($package['contents'] as $values) {
            $product_data = $values['data'];

            if (!$product_data->needs_shipping()) {
                continue;
            }

            $weight = floatval($product_data->get_weight());
            $width = (int) round(floatval($product_data->get_width()));
            $height = (int) round(floatval($product_data->get_height()));
            $depth = (int) round(floatval($product_data->get_length()));

            if (!$weight || !($width && $height && $depth)) {
                return array();
            }

            $price = $mostrar_sin_decimales ? round(floatval($product_data->get_price())) : floatval($product_data->get_price());

            // Obtener bultos adicionales del producto
            $product_id = $product_data->get_id();
            $bultos_adicionales = self::get_bultos_adicionales( $product_id );

            // Si es variación, buscar también en el producto padre
            if ( empty( $bultos_adicionales ) && $product_data->is_type( 'variation' ) ) {
                $bultos_adicionales = self::get_bultos_adicionales( $product_data->get_parent_id() );
            }

            $total_bultos = 1 + count( $bultos_adicionales );
            $price_per_bulto = (int) ( $price / $total_bultos );

            // Bulto principal
            $products[] = array(
                'quantity' => (int) $values['quantity'],
                'price' => $price_per_bulto,
                'dimensions' => array(
                    'width' => $width,
                    'height' => $height,
                    'depth' => $depth,
                    'grams' => self::convert_weight_to_unit($product_data->get_weight(), "gr"),
                ),
            );

            // Bultos adicionales
            foreach ( $bultos_adicionales as $bulto ) {
                $b_width  = (int) round( floatval( $bulto['width'] ) );
                $b_height = (int) round( floatval( $bulto['height'] ) );
                $b_depth  = (int) round( floatval( $bulto['length'] ) );
                $b_weight = floatval( $bulto['weight'] );

                if ( ! ( $b_width && $b_height && $b_depth && $b_weight ) ) {
                    continue;
                }

                $products[] = array(
                    'quantity' => (int) $values['quantity'],
                    'price' => $price_per_bulto,
                    'dimensions' => array(
                        'width' => $b_width,
                        'height' => $b_height,
                        'depth' => $b_depth,
                        'grams' => self::convert_weight_to_unit( $b_weight, "gr" ),
                    ),
                );
            }
        }

        return $products;
    }

    /**
     * Decodifica y valida la respuesta JSON
     *
     * @param string|WP_Error $response Respuesta raw de la API
     * @return array|WP_Error Array con la respuesta decodificada o WP_Error
     */
    public static function decode_api_response($response) {
        if (is_wp_error($response)) {
            return $response;
        }

        $decoded_response = json_decode($response, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            Andreani_Utils::andreani_log('[API] Respuesta no es JSON válido: ' . json_last_error_msg() . ' - Respuesta: ' . substr($response, 0, 200), 'error');
            return new WP_Error('invalid_json', 'Respuesta de API no válida');
        }

        return $decoded_response;
    }

    /**
     * Extrae el modo de entrega del método de envío
     *
     * @param string $shipping_method Método de envío
     * @param string $prefix Prefijo del método de envío
     * @return string Modo de entrega
     */
    public static function get_delivery_mode_from_shipping_method($shipping_method, $prefix) {
        $delivery_mode = str_replace($prefix, '', $shipping_method);
        $delivery_mode = str_replace('-', ' ', $delivery_mode);
        return $delivery_mode;
    }

    /**
     * Obtiene los datos de destino de una orden
     *
     * @param WC_Order $order Orden de WooCommerce
     * @return array|WP_Error Array con datos de destino o WP_Error con detalle
     *                        de los campos faltantes (`data` con `missing`, `use_shipping`).
     */
    public static function get_order_destination_data($order) {
        $order_id = $order->get_id();

        $use_shipping = !empty($order->get_shipping_address_1()) && (
            $order->get_shipping_address_1() !== $order->get_billing_address_1() ||
            $order->get_shipping_postcode() !== $order->get_billing_postcode()
        );

        $destination_address = $use_shipping ? $order->get_shipping_address_1() : $order->get_billing_address_1();
        $destination_address_2 = $use_shipping ? $order->get_shipping_address_2() : $order->get_billing_address_2();
        $destination_postcode = $use_shipping ? $order->get_shipping_postcode() : $order->get_billing_postcode();
        $destination_city = $use_shipping ? $order->get_shipping_city() : $order->get_billing_city();
        $destination_state_code = $use_shipping ? $order->get_shipping_state() : $order->get_billing_state();

        if (empty($destination_address) || empty($destination_postcode) || empty($destination_city)) {
            $missing = array();
            if (empty($destination_address)) $missing[] = 'dirección';
            if (empty($destination_postcode)) $missing[] = 'código postal';
            if (empty($destination_city)) $missing[] = 'ciudad';
            Andreani_Utils::andreani_log("[ORDEN #{$order_id}] Datos de destino incompletos - Faltan: " . implode(', ', $missing), 'error');
            return new WP_Error(
                'andreani_destination_incomplete',
                sprintf( 'Datos de destino incompletos: faltan %s', implode( ', ', $missing ) ),
                array(
                    'missing'      => $missing,
                    'use_shipping' => $use_shipping,
                )
            );
        }

        $parsed_address = self::parse_address_street_number( $destination_address );

        $ar_states = WC()->countries->get_states( 'AR' );
        $destination_state_name = ! empty( $destination_state_code ) && isset( $ar_states[ $destination_state_code ] )
            ? $ar_states[ $destination_state_code ]
            : '';

        return array(
            'use_shipping' => $use_shipping,
            'address'      => $destination_address,
            'street'       => $parsed_address['street'],
            'number'       => $parsed_address['number'],
            'address_2'    => $destination_address_2,
            'postcode'     => self::normalize_postcode( $destination_postcode ),
            'city'         => $destination_city,
            'state'        => $destination_state_name,
        );
    }

    /**
     * Obtiene los datos del destinatario de una orden
     *
     * @param WC_Order $order Orden de WooCommerce
     * @param bool $use_shipping Si usar dirección de envío o facturación
     * @return array Datos del destinatario
     */
    public static function get_order_recipient_data($order, $use_shipping = false) {
        $recipient_name = $use_shipping ? $order->get_shipping_first_name() : $order->get_billing_first_name();
        $recipient_lastname = $use_shipping ? $order->get_shipping_last_name() : $order->get_billing_last_name();
        
        $dni = $use_shipping ? $order->get_meta('_shipping_dni') : '';
        if (empty($dni)) {
            $dni = $order->get_meta('_billing_dni');
        }

        return array(
            'name' => $recipient_name,
            'last_name' => $recipient_lastname,
            'phone_number' => $order->get_billing_phone(),
            'dni' => $dni,
            'email' => $order->get_billing_email()
        );
    }

    /**
     * Obtiene el código de sucursal para una orden
     *
     * @param int $order_id ID de la orden
     * @return string Código de sucursal
     */
    public static function get_branch_code_for_order($order_id) {
        $order = wc_get_order($order_id);
        $code_branch = $order ? $order->get_meta('_shipping_branch_code', true) : '';

        if (empty($code_branch)) {
            $code_branch = Andreani_Utils::get_session_data('codigo_sucursal', '');
        }

        return $code_branch;
    }

    /**
     * Prepara los productos para la orden de envío
     *
     * @param WC_Order $order Orden de WooCommerce
     * @param bool     $mostrar_sin_decimales Si mostrar precios sin decimales
     * @return array|WP_Error Productos formateados para la orden, o WP_Error con
     *                        detalle (skipped, missing_dimensions) si no quedó
     *                        ningún producto shippeable después de filtrar.
     */
    public static function prepare_products_for_orden($order, $mostrar_sin_decimales = false) {
        $products              = array();
        $skipped               = array();
        $missing_dimensions    = array();

        foreach ($order->get_items() as $item_id => $item) {
            $product_id = $item->get_variation_id() ? $item->get_variation_id() : $item->get_product_id();
            $product = wc_get_product( $product_id );
            if (!$product) {
                $skipped[] = array(
                    'item_id' => (int) $item_id,
                    'name'    => $item->get_name(),
                    'reason'  => 'product_not_found',
                );
                continue;
            }
            if (!$product->needs_shipping()) {
                $skipped[] = array(
                    'product_id' => (int) $product->get_id(),
                    'name'       => $product->get_name(),
                    'reason'     => 'needs_shipping_false',
                );
                continue;
            }

            $quantity = $item->get_quantity();
            $width = $product->get_width() ?: 1;
            $height = $product->get_height() ?: 1;
            $depth = $product->get_length() ?: 1;
            $weight = $product->get_weight() ?: 1;
            $price = $mostrar_sin_decimales ? round(floatval($product->get_price())) : floatval($product->get_price());

            if (!$product->get_weight()) {
                Andreani_Utils::andreani_log("[ORDEN] Producto sin peso: \"{$product->get_name()}\" (ID: {$product->get_id()}) - usando peso por defecto", 'warning');
            }

            // Recolectar dimensiones faltantes (peso/largo/ancho/alto) — sirve para
            // diagnóstico aunque el producto se incluya con default 1.
            $missing_fields = array();
            if (!$product->get_weight()) $missing_fields[] = 'peso';
            if (!$product->get_width())  $missing_fields[] = 'ancho';
            if (!$product->get_height()) $missing_fields[] = 'alto';
            if (!$product->get_length()) $missing_fields[] = 'largo';
            if (!empty($missing_fields)) {
                $missing_dimensions[] = array(
                    'product_id' => (int) $product->get_id(),
                    'name'       => $product->get_name(),
                    'missing'    => $missing_fields,
                );
            }

            // Obtener bultos adicionales
            $bultos_adicionales = self::get_bultos_adicionales( $product_id );

            // Si es variación, buscar también en el producto padre
            if ( empty( $bultos_adicionales ) && $product->is_type( 'variation' ) ) {
                $bultos_adicionales = self::get_bultos_adicionales( $product->get_parent_id() );
            }

            $total_bultos = 1 + count( $bultos_adicionales );
            $price_per_bulto = floatval( $price ) / $total_bultos;

            // Bulto principal
            $products[] = array(
                'price' => floatval( $price_per_bulto ),
                'quantity' => intval($quantity),
                'kgrams' => floatval(self::convert_weight_to_unit($weight, "kg")),
                'width' => floatval($width),
                'depth' => floatval($depth),
                'height' => floatval($height)
            );

            // Bultos adicionales
            foreach ( $bultos_adicionales as $bulto ) {
                $b_width  = floatval( $bulto['width'] ) ?: 1;
                $b_height = floatval( $bulto['height'] ) ?: 1;
                $b_depth  = floatval( $bulto['length'] ) ?: 1;
                $b_weight = floatval( $bulto['weight'] ) ?: 1;

                $products[] = array(
                    'price' => floatval( $price_per_bulto ),
                    'quantity' => intval( $quantity ),
                    'kgrams' => floatval( self::convert_weight_to_unit( $b_weight, "kg" ) ),
                    'width' => $b_width,
                    'depth' => $b_depth,
                    'height' => $b_height,
                );
            }
        }

        if (empty($products)) {
            $order_id = $order->get_id();
            Andreani_Utils::andreani_log(
                "[ORDEN #{$order_id}] Sin productos válidos para envío - todos los items no requieren envío o no se pudieron resolver",
                'error'
            );
            return new WP_Error(
                'andreani_no_shippable_products',
                'No hay productos válidos para envío en la orden',
                array(
                    'skipped'            => $skipped,
                    'missing_dimensions' => $missing_dimensions,
                )
            );
        }

        return $products;
    }

    /**
     * Valida una orden para envío con Andreani
     *
     * @param int $order_id ID de la orden
     * @param string $shipping_prefix Prefijo del método de envío
     * @param string $client_type Tipo de cliente (para logs)
     * @return bool True si es válida
     */
    public static function validate_order_for_shipping($order_id, $shipping_prefix, $client_type = '') {
        $order = wc_get_order($order_id);

        if (!$order) {
            Andreani_Utils::andreani_log("[ORDEN #{$order_id}] No encontrada en WooCommerce", 'error');
            return false;
        }

        $chosen_shipping = $order->get_meta('_chosen_shipping', true);
        if (strpos($chosen_shipping, $shipping_prefix) === false) {
            return false;
        }

        return true;
    }

    /**
     * Procesar respuesta de sucursales (Branch)
     * @param array|WP_Error $response Respuesta de la API o error
     * @return array|WP_Error
     */
    public static function process_sucursales_response( $response ) {
        if ( is_wp_error( $response ) ) {
            Andreani_Utils::andreani_log( '[SUCURSALES] Error al obtener listado: ' . $response->get_error_message(), 'error' );
            return new WP_Error( 'sucursales_error', 'Error al obtener las sucursales, por favor intente nuevamente.' );
        }

        if ( ! is_array( $response ) || ! isset( $response['response'] ) || ! isset( $response['response']['data'] ) ) {
            $debug_info = is_array( $response ) ? array_keys( $response ) : gettype( $response );
            Andreani_Utils::andreani_log( '[SUCURSALES] Respuesta con formato inesperado - Estructura: ' . wp_json_encode( $debug_info ), 'error' );
            return new WP_Error( 'sucursales_invalid_response', 'Respuesta de sucursales no válida.' );
        }

        $branches = $response['response']['data'];
        if ( empty( $branches ) ) {
            Andreani_Utils::andreani_log( '[SUCURSALES] La API retornó lista de sucursales vacía', 'warning' );
            return new WP_Error( 'sucursales_no_branches', 'No se encontraron sucursales.' );
        }

        if ( ! is_array( $branches ) ) {
            Andreani_Utils::andreani_log( '[SUCURSALES] Formato de datos inválido - Tipo: ' . gettype( $branches ), 'error' );
            return new WP_Error( 'invalid_response', 'Respuesta de API no es un array válido' );
        }

        $options = array();
        $details = array();

        foreach ( $branches as $sucursal ) {
            $key = isset( $sucursal['Codigo'] ) ? $sucursal['Codigo'] : '';
            if ( $key === '' ) {
                continue;
            }

            $descripcion = isset( $sucursal['Descripcion'] ) ? $sucursal['Descripcion'] : '';
            $localidad = isset( $sucursal['Direccion']['Localidad'] ) ? $sucursal['Direccion']['Localidad'] : '';
            $provincia = isset( $sucursal['Direccion']['Provincia'] ) ? $sucursal['Direccion']['Provincia'] : '';
            $calle = isset( $sucursal['Direccion']['Calle'] ) ? $sucursal['Direccion']['Calle'] : '';
            $numero = isset( $sucursal['Direccion']['Numero'] ) ? $sucursal['Direccion']['Numero'] : '';
            $cp = isset( $sucursal['Direccion']['CodigoPostal'] ) ? $sucursal['Direccion']['CodigoPostal'] : '';

            $options[ $key ] = $descripcion;

            $address_parts = array();
            if ( ! empty( $calle ) && ! empty( $numero ) ) {
                $address_parts[] = $calle . ' ' . $numero;
            } elseif ( ! empty( $calle ) ) {
                $address_parts[] = $calle;
            }

            if ( ! empty( $localidad ) ) {
                $address_parts[] = $localidad;
            } elseif ( ! empty( $provincia ) ) {
                $address_parts[] = $provincia;
            }

            if ( ! empty( $cp ) ) {
                $address_parts[] = 'CP ' . $cp;
            }

            $details[ $key ] = array(
                'descripcion' => $descripcion,
                'direccion'   => implode( ', ', $address_parts ),
            );
        }

        if ( empty( $options ) ) {
            Andreani_Utils::andreani_log( '[SUCURSALES] No se encontraron sucursales disponibles para el código postal', 'warning' );
            return new WP_Error( 'sucursales_no_branches', 'No se encontraron sucursales.' );
        }

        Andreani_Utils::andreani_log( '[SUCURSALES] ' . count( $options ) . ' sucursales encontradas', 'debug' );

        return array(
            'options' => $options,
            'details' => $details,
        );
    }

    /**
     * Procesar respuesta de cotización
     *
     * @param array|WP_Error $response Respuesta de la API o error
     * @return array|WP_Error
     */
    public static function process_cotizacion_response( $response ) {
        if ( is_wp_error( $response ) ) {
            Andreani_Utils::andreani_log( '[COTIZACION] Error al obtener tarifas: ' . $response->get_error_message(), 'error' );
            return new WP_Error( 'cotizacion_error', 'Error al obtener la cotizacion, por favor intente nuevamente.' );
        }

        if ( !is_array( $response ) || !isset( $response['response'] ) || !isset( $response['response']['rates'] ) ) {
            Andreani_Utils::andreani_log( '[COTIZACION] Respuesta con formato inválido de la API', 'error' );
            return new WP_Error( 'cotizacion_invalid_response', 'Respuesta de cotización no válida.' );
        }

        $rates = isset( $response['response']['rates'] ) ? $response['response']['rates'] : array();
        if ( empty( $rates ) ) {
            Andreani_Utils::andreani_log( '[COTIZACION] No hay tarifas disponibles para esta combinación origen/destino', 'warning' );
            return new WP_Error( 'cotizacion_no_rates', 'No se encontraron tarifas para la cotización.' );
        }

        $rate_summary = array_map( function( $r ) { return $r['code'] . ': $' . $r['total']; }, $rates );
        Andreani_Utils::andreani_log( '[COTIZACION] Tarifas obtenidas: ' . implode( ', ', $rate_summary ), 'info' );

        return $rates;
    }

    /**
     * Valida el formato de un código postal argentino
     *
     * Formatos válidos:
     * - 4 dígitos numéricos (ej: 1425)
     * - CPA: letra + 4 dígitos + 3 letras (ej: C1425ABC)
     *
     * @param string $postcode Código postal a validar
     * @return bool True si el formato es válido
     */
    public static function validate_postcode( $postcode ) {
        $postcode = trim( $postcode );

        if ( preg_match( '/^\d{4}$/', $postcode ) ) {
            return true;
        }

        if ( preg_match( '/^[A-Z]\d{4}[A-Z]{3}$/i', $postcode ) ) {
            return true;
        }

        return false;
    }
}
