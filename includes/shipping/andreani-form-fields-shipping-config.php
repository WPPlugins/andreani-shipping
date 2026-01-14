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

	'contratos_deshabilitados' => array(
		'type'    => 'hidden',
		'default' => '',
	),

	'hash_andreani' => array(
		'title'       => __( 'Credencial ID (*)', 'andreani-shipping' ),
		'type'        => 'text',
		'description' => __( 'Ingresa la Credencial ID proporcionada por Andreani.', 'andreani-shipping' ),
		'desc_tip'    => true,
	),

	'cp_origen' => array(
		'title'       => __( 'Código Postal Origen (*)', 'andreani-shipping' ),
		'type'        => 'text',
		'description' => __( 'Código postal de donde salen los envíos.', 'andreani-shipping' ),
		'desc_tip'    => true,
	),

	'envio_gratis' => array(
		'title'       => __( 'Envío sin cargo al cliente', 'andreani-shipping' ),
		'label'       => __( 'El cliente no paga el costo de envío', 'andreani-shipping' ),
		'type'        => 'checkbox',
		'default'     => 'no',
		'description' => __( 'La orden se crea normalmente en Andreani pero el cliente ve $0.', 'andreani-shipping' ),
		'desc_tip'    => true,
	),

	'envio_gratis_monto_minimo' => array(
		'title'       => __( 'Monto mínimo para envío gratis', 'andreani-shipping' ),
		'type'        => 'number',
		'default'     => '',
		'placeholder' => __( 'Sin mínimo', 'andreani-shipping' ),
		'description' => __( 'Monto mínimo de compra para aplicar envío gratis. Dejar vacío para que siempre sea gratis.', 'andreani-shipping' ),
		'desc_tip'    => true,
		'custom_attributes' => array(
			'min'  => '0',
			'step' => '1',
		),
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
		'description' => __( 'Los logs se ven en WooCommerce > Estado > Registros.', 'andreani-shipping' ),
		'desc_tip'    => true,
	),
);
