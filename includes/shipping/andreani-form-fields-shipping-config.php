<?php

/**
 * Andreani Shipping Form Fields
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'tipo_cliente' => array(
		'type'    => 'hidden',
		'default' => '',
	),

	// Config unificada por modo/contrato (JSON)
	// Estructura: {"modo": {"enabled": true, "costo_adicional": 0, "motivo": "", "envio_gratis": false, "envio_gratis_monto": 0}}
	'config_por_modo' => array(
		'type'    => 'hidden',
		'default' => '{}',
	),

	'hash_andreani' => array(
		'title'       => __( 'Credencial ID (*)', 'andreani-shipping' ),
		'type'        => 'password',
		'description' => __( 'Ingresa la Credencial ID proporcionada por Andreani.', 'andreani-shipping' ),
		'desc_tip'    => true,
	),

	'cp_origen' => array(
		'title'       => __( 'Código Postal Origen (*)', 'andreani-shipping' ),
		'type'        => 'text',
		'description' => __( 'Código postal de donde salen los envíos.', 'andreani-shipping' ),
		'desc_tip'    => true,
		'default'     => get_option( 'woocommerce_store_postcode', '' ),
	),

	'mostrar_sin_decimales' => array(
		'title'       => __( 'Mostrar sin decimales', 'andreani-shipping' ),
		'label'       => __( 'Redondear costos al entero más cercano', 'andreani-shipping' ),
		'type'        => 'checkbox',
		'default'     => 'no',
		'description' => __( 'Ejemplo: $2000,99 se mostrará como $2001', 'andreani-shipping' ),
		'desc_tip'    => true,
	),

	'modo_debug' => array(
		'title'       => __( 'Modo Debug', 'andreani-shipping' ),
		'label'       => __( 'Activar registro de eventos (logs)', 'andreani-shipping' ),
		'type'        => 'checkbox',
		'default'     => 'no',
		'description' => __( '<strong>Importante:</strong> los logs contienen datos personales de tus clientes (DNI, email, teléfono). Dejalo activo solo mientras diagnosticás un problema y desactivalo al terminar. Si los compartís con el soporte de Andreani, usá un canal privado. Los registros se ven en WooCommerce &gt; Estado &gt; Registros.', 'andreani-shipping' ),
		'desc_tip'    => true,
	),

	'cotizador_producto' => array(
		'title'       => __( 'Cotizador en producto', 'andreani-shipping' ),
		'type'        => 'cotizador_config',
		'default'     => 'no',
	),

	// Estos campos se renderizan dentro de cotizador_config, no como campos separados
	'cotizador_tema' => array(
		'type'    => 'cotizador_subfield',
		'default' => 'light',
	),

	'cotizador_modo' => array(
		'type'    => 'cotizador_subfield',
		'default' => 'auto',
	),

	'cotizador_posicion' => array(
		'type'    => 'cotizador_subfield',
		'default' => 'after_add_to_cart',
	),
);
