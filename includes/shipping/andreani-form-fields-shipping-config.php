<?php

/**
 * Andreani Shipping Form Fields
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Configuracion de usuario de andreani
 */
return array(
	// Activo
	'activo' => array(
		'title'       => __( 'Andreani Envios', 'andreani-shipping' ),
		'type'        => 'checkbox',
		'label'       => __( 'Activar', 'andreani-shipping' ),
		'default'     => 'yes'
	),

	// Tipo de cliente
	'tipo_cliente' => array(
		'title'       => __( 'Tipo de Cliente', 'andreani-shipping' ),
		'type'        => 'select',
		'description' => __( 'Seleccione el tipo de configuración según su contrato con Andreani.', 'andreani-shipping' ),
		'default'     => 'pyme',
		'options'     => array(
			'pyme'        => __( 'Pyme', 'andreani-shipping' ),
			'corporativo' => __( 'Corporativo', 'andreani-shipping' ),
		),
		'desc_tip'    => true
	),

	// Título
	'titulo' => array(
		'title'       => __( 'Título', 'andreani-shipping' ),
		'type'        => 'text',
		'description' => __( 'Controla el título que el usuario ve durante el pago.', 'andreani-shipping' ),
		'default'     => __( 'Andreani', 'andreani-shipping' ),
	),

	// Código Postal de origen
	'cp_origen' => array(
		'title'       => __( 'Código Postal Origen (*)', 'andreani-shipping' ),
		'type'        => 'text',
		'description' => __( 'Ingrese el código postal de origen que se utilizará para la cotizacion y generacion de envíos.', 'andreani-shipping' )
	),

	// Mostrar sin decimales
	'mostrar_sin_decimales' => array(
		'title'       => __( 'Mostrar sin decimales', 'andreani-shipping' ),
		'label'       => __( 'Redondear los costos totales al número entero más cercano.', 'andreani-shipping' ),
		'type'        => 'checkbox',
		'default'     => 'no',
		'desc_tip'    => true,
		'description' => __( 'Ejemplo: $2000,99 se mostrará como $2001', 'andreani-shipping' )
	),

	// Hash Andreani
	'hash_andreani' => array(
		'title'       => __( 'Credencial ID (*)', 'andreani-shipping' ),
		'type'        => 'text',
		'description' => __( 'Ingresa la Credencial ID proporcionada por Andreani para configurar la integración con WooCommerce.', 'andreani-shipping' ),
	),
);