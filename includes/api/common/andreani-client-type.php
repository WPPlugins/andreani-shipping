<?php
/**
 * @package Andreani_Shipping
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'ANDREANI_PYME_HISTORIAL_URL' ) ) {
	define( 'ANDREANI_PYME_HISTORIAL_URL', 'https://pymes.andreani.com/ver-envios?tab=integraciones' );
}
if ( ! defined( 'ANDREANI_PYME_HACER_ENVIO_URL' ) ) {
	define( 'ANDREANI_PYME_HACER_ENVIO_URL', 'https://pymes.andreani.com/hacer-envio/' );
}
if ( ! defined( 'ANDREANI_CORPO_HISTORIAL_URL' ) ) {
	define( 'ANDREANI_CORPO_HISTORIAL_URL', 'https://corporativo.andreani.com/historial' );
}

class Andreani_Client_Type {

	const PYME         = 'pyme';
	const CORPORATIVO  = 'corporativo';

	private static $registry = null;

	private $id;
	private $label;
	private $short_label;
	private $prefix;
	private $info_option;
	private $tracking_meta_key;
	private $tracking_response_key;
	private $tracking_log_label;
	private $shipped_meta_key;
	private $shipped_date_meta_key;
	private $manual_tracking_meta_key;
	private $supports_label_pdf;
	private $supports_manual_tracking;
	private $has_payment_step;
	private $supports_contract_refresh;
	private $shows_contract_details;
	private $badge_css_class;
	private $historial_url;
	private $contract_filter_types;
	private $contract_display_order;

	private function __construct( array $config ) {
		$this->id                       = $config['id'];
		$this->label                    = $config['label'];
		$this->short_label              = $config['short_label'];
		$this->prefix                   = $config['prefix'];
		$this->info_option              = $config['info_option'];
		$this->tracking_meta_key        = $config['tracking_meta_key'];
		$this->tracking_response_key    = $config['tracking_response_key'];
		$this->tracking_log_label       = $config['tracking_log_label'];
		$this->shipped_meta_key         = $config['shipped_meta_key'];
		$this->shipped_date_meta_key    = $config['shipped_date_meta_key'];
		$this->manual_tracking_meta_key = $config['manual_tracking_meta_key'];
		$this->supports_label_pdf        = $config['supports_label_pdf'];
		$this->supports_manual_tracking  = $config['supports_manual_tracking'];
		$this->has_payment_step          = $config['has_payment_step'];
		$this->supports_contract_refresh = $config['supports_contract_refresh'];
		$this->shows_contract_details    = $config['shows_contract_details'];
		$this->badge_css_class           = $config['badge_css_class'];
		$this->historial_url             = $config['historial_url'];
		$this->contract_filter_types     = $config['contract_filter_types'];
		$this->contract_display_order    = $config['contract_display_order'];
	}

	private static function registry() {
		if ( null !== self::$registry ) {
			return self::$registry;
		}

		self::$registry = array(
			self::PYME => new self( array(
				'id'                       => self::PYME,
				'label'                    => 'Pyme',
				'short_label'              => 'Pyme',
				'prefix'                   => 'andreani_pyme_',
				'info_option'              => 'andreani_pyme_info',
				'tracking_meta_key'        => '_order_andreani_pedido_id',
				'tracking_response_key'    => 'pedidoId',
				'tracking_log_label'       => 'Pedido ID',
				'shipped_meta_key'         => '_andreani_pyme_shipped',
				'shipped_date_meta_key'    => '_andreani_pyme_shipped_date',
				'manual_tracking_meta_key' => '_andreani_pyme_manual_tracking',
				'supports_label_pdf'        => false,
				'supports_manual_tracking'  => true,
				'has_payment_step'          => true,
				'supports_contract_refresh' => false,
				'shows_contract_details'    => false,
				'badge_css_class'           => 'andr-badge--pyme',
				'historial_url'             => ANDREANI_PYME_HISTORIAL_URL,
				'contract_filter_types'     => array(),
				'contract_display_order'    => array( 'llega hoy', 'estándar', 'sucursal', 'bigger' ),
			) ),
			self::CORPORATIVO => new self( array(
				'id'                       => self::CORPORATIVO,
				'label'                    => 'Corporativo',
				'short_label'              => 'Corpo',
				'prefix'                   => 'andreani_corporativo_',
				'info_option'              => 'andreani_corporativo_info',
				'tracking_meta_key'        => '_order_andreani_tracking_number',
				'tracking_response_key'    => 'trackingNumber',
				'tracking_log_label'       => 'Tracking',
				'shipped_meta_key'         => '_andreani_corpo_shipped',
				'shipped_date_meta_key'    => '_andreani_corpo_shipped_date',
				'manual_tracking_meta_key' => null,
				'supports_label_pdf'        => true,
				'supports_manual_tracking'  => false,
				'has_payment_step'          => false,
				'supports_contract_refresh' => true,
				'shows_contract_details'    => true,
				'badge_css_class'           => 'andr-badge--corpo',
				'historial_url'             => ANDREANI_CORPO_HISTORIAL_URL,
				'contract_filter_types'     => array( 'paquetes', 'encomienda', 'bigger' ),
				'contract_display_order'    => array(),
			) ),
		);

		return self::$registry;
	}

	public static function pyme() {
		$registry = self::registry();
		return $registry[ self::PYME ];
	}

	public static function corporativo() {
		$registry = self::registry();
		return $registry[ self::CORPORATIVO ];
	}

	public static function from_id( $id ) {
		$registry = self::registry();
		return isset( $registry[ $id ] ) ? $registry[ $id ] : null;
	}

	public static function from_order( $order ) {
		if ( ! $order instanceof WC_Order ) {
			return null;
		}
		$id = (string) $order->get_meta( '_order_andreani_client_type', true );
		return self::from_id( $id );
	}

	public static function from_shipping_method( $shipping_method ) {
		if ( ! is_string( $shipping_method ) || '' === $shipping_method ) {
			return null;
		}
		foreach ( self::registry() as $type ) {
			if ( 0 === strpos( $shipping_method, $type->prefix() ) ) {
				return $type;
			}
		}
		return null;
	}

	public static function all() {
		return array_values( self::registry() );
	}

	public static function all_prefixes() {
		$prefixes = array();
		foreach ( self::registry() as $type ) {
			$prefixes[] = $type->prefix();
		}
		return $prefixes;
	}

	public static function all_shipped_meta_keys() {
		$keys = array();
		foreach ( self::registry() as $type ) {
			$keys[] = $type->shipped_meta_key();
		}
		return $keys;
	}

	public static function all_info_option_names() {
		$names = array();
		foreach ( self::registry() as $type ) {
			$names[] = $type->info_option_name();
		}
		return $names;
	}

	public function id() {
		return $this->id;
	}

	public function label() {
		return $this->label;
	}

	public function short_label() {
		return $this->short_label;
	}

	public function prefix() {
		return $this->prefix;
	}

	public function info_option_name() {
		return $this->info_option;
	}

	public function tracking_meta_key() {
		return $this->tracking_meta_key;
	}

	public function tracking_response_key() {
		return $this->tracking_response_key;
	}

	public function tracking_log_label() {
		return $this->tracking_log_label;
	}

	public function shipped_meta_key() {
		return $this->shipped_meta_key;
	}

	public function shipped_date_meta_key() {
		return $this->shipped_date_meta_key;
	}

	public function manual_tracking_meta_key() {
		return $this->manual_tracking_meta_key;
	}

	public function supports_label_pdf() {
		return $this->supports_label_pdf;
	}

	public function supports_manual_tracking() {
		return $this->supports_manual_tracking;
	}

	public function has_payment_step() {
		return $this->has_payment_step;
	}

	public function historial_url() {
		return $this->historial_url;
	}

	public function supports_contract_refresh() {
		return $this->supports_contract_refresh;
	}

	public function shows_contract_details() {
		return $this->shows_contract_details;
	}

	public function badge_css_class() {
		return $this->badge_css_class;
	}

	public function contract_filter_types() {
		return $this->contract_filter_types;
	}

	public function contract_display_order() {
		return $this->contract_display_order;
	}

	public function is( $id ) {
		return $this->id === $id;
	}

	public function equals( Andreani_Client_Type $other ) {
		return $this->id === $other->id;
	}
}
