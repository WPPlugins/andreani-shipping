<?php
/**
 * Andreani API Configuration
 *
 * @package Andreani_Shipping
 */

defined( 'ABSPATH' ) || exit;

class Andreani_Api_Config {
    private static $api_base_url = 'https://woocommerce-api-acom.andreani.com';
    // private static $api_base_url = 'http://host.docker.internal:5000';

    public static function get_api_base_url() {
        return self::$api_base_url;
    }

    public static function get_endpoints( $client_type ) {
        $base_url = self::get_api_base_url();

        $common_endpoints = array(
            'sucursales' => $base_url . '/api/v1/Branch',
            'login'      => $base_url . '/api/v1/Login',
        );

        if ( $client_type === 'pyme' ) {
            return array_merge( $common_endpoints, array(
                'cotizacion' => $base_url . '/api/v1/Pyme/rates',
                'orden'      => $base_url . '/api/v1/Pyme/ShippingRegistration',
            ));
        } else {
            return array_merge( $common_endpoints, array(
                'cotizacion' => $base_url . '/api/v1/Corporative/rates',
                'orden'      => $base_url . '/api/v1/Corporative/ShippingRegistration',
                'etiqueta'   => $base_url . '/api/v1/Corporative/ticket',
            ));
        }
    }
}
