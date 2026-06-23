<?php
/**
 * Andreani_Tracking_Sync
 * Sincronizacion de fondo del estado de tracking, sobre Action Scheduler. Mantiene
 * al dia los envios que NADIE esta mirando (el caso "cliente mirando" lo cubre el
 * Heartbeat de [[class-andreani-tracking-poll]]).
 *
 * @package Andreani_Shipping
 */

defined( 'ABSPATH' ) || exit;

class Andreani_Tracking_Sync {

	const HOOK          = 'andreani_tracking_sync';
	const GROUP         = 'andreani';
	const TICK          = 600;
	const BATCH         = 100;       // tope del endpoint bulk ByOrderNumbers.
	const BASE_INTERVAL = 600;       // intervalo de arranque del backoff.
	const MAX_INTERVAL   = 7200;     // tope del backoff (1 chequeo cada 2h) para detectar cambios mas rapido.
	const ABANDON_AFTER  = 2592000;  // sin cambios en 30 dias -> se cierra.

	const NEXT_META     = '_andreani_poll_next';
	const INTERVAL_META = '_andreani_poll_interval';
	const CHANGE_META   = '_andreani_poll_last_change';
	const DONE_META     = '_andreani_poll_done';
	const TRACKING_META = '_order_andreani_tracking_number';
	const STATUS_META   = '_order_andreani_tracking_status';

	// "No entregado" NO es terminal: la API puede revisitarlo a "Entregado"; lo cierra
	// el abandono por inactividad, no este array.
	const TERMINAL = array( 'entregado' );

	private static $instance = null;

	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( self::HOOK, array( $this, 'run' ) );
		add_action( 'init', array( $this, 'maybe_schedule' ) );

		if ( defined( 'ANDREANI_PLUGIN_FILE' ) ) {
			register_deactivation_hook( ANDREANI_PLUGIN_FILE, array( __CLASS__, 'unschedule' ) );
		}
	}

	/**
	 * Limpieza al desactivar el plugin: saca el tick recurrente para no dejar jobs huerfanos.
	 */
	public static function unschedule() {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::HOOK, array(), self::GROUP );
		}
	}

	/**
	 * Agenda el tick recurrente una sola vez (idempotente). Si Action Scheduler no esta
	 * disponible (WooCommerce a medio cargar), no hace nada: se reintenta en el proximo init.
	 */
	public function maybe_schedule() {
		if ( ! function_exists( 'as_has_scheduled_action' ) || ! function_exists( 'as_schedule_recurring_action' ) ) {
			return;
		}
		if ( as_has_scheduled_action( self::HOOK, array(), self::GROUP ) ) {
			return;
		}
		as_schedule_recurring_action( time() + self::TICK, self::TICK, self::HOOK, array(), self::GROUP );
	}

	/**
	 * Procesa UN lote de hasta BATCH ordenes vencidas. Si el lote vino lleno (puede haber
	 * mas pendientes), se auto-encadena una accion async para drenar sin esperar al proximo tick.
	 */
	public function run() {
		$order_ids = $this->due_order_ids();
		if ( empty( $order_ids ) ) {
			return;
		}

		$shipments = Andreani_Shipments_Api::get_instance()->lookup_shipments( $order_ids );
		if ( is_wp_error( $shipments ) ) {
			Andreani_Utils::andreani_log( '[TRACKING_SYNC] lookup fallo: ' . $shipments->get_error_message(), 'warning' );
			return;
		}

		$by_order = array();
		if ( is_array( $shipments ) ) {
			foreach ( $shipments as $s ) {
				if ( isset( $s['salesOrderNumber'] ) ) {
					$by_order[ (string) $s['salesOrderNumber'] ] = $s;
				}
			}
		}

		foreach ( $order_ids as $order_id ) {
			$order = wc_get_order( $order_id );
			if ( ! $order ) {
				continue;
			}
			$this->apply( $order, isset( $by_order[ (string) $order_id ] ) ? $by_order[ (string) $order_id ] : null );
		}

		// Lote lleno => probablemente queda mas cola: drenar ya con un loopback en vez de
		// esperar al proximo tick.
		if ( count( $order_ids ) >= self::BATCH && function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( self::HOOK, array(), self::GROUP );
		}
	}

	/**
	 * Ordenes a chequear: envio creado, no cerradas, y con el proximo chequeo vencido
	 * (o sin agendar todavia). Se ordena por fecha y NO por _andreani_poll_next: ordenar
	 * por esa meta forzaria un INNER JOIN que excluiria justo a las ordenes que aun no la
	 * tienen (las nuevas). El loopback drena la cola entera, asi que ningun envio queda sin chequear.
	 *
	 * @return int[]
	 */
	private function due_order_ids() {
		return wc_get_orders( array(
			'type'            => 'shop_order',
			'limit'           => self::BATCH,
			'return'          => 'ids',
			'orderby'         => 'date',
			'order'           => 'ASC',
			'meta_query'      => array(
				'relation' => 'AND',
				array( 'key' => '_order_andreani_created', 'value' => '1' ),
				array( 'key' => self::DONE_META, 'compare' => 'NOT EXISTS' ),
				array(
					'relation' => 'OR',
					array( 'key' => self::NEXT_META, 'compare' => 'NOT EXISTS' ),
					array( 'key' => self::NEXT_META, 'value' => time(), 'compare' => '<=', 'type' => 'NUMERIC' ),
				),
			),
		) );
	}

	/**
	 * Aplica el resultado de la API a una orden y reprograma su proximo chequeo (backoff).
	 *
	 * @param WC_Order   $order
	 * @param array|null $shipment ShipmentDto de la API, o null si no vino en el bulk.
	 */
	private function apply( $order, $shipment ) {
		$now        = time();
		$prev_track = (string) $order->get_meta( self::TRACKING_META, true );
		$prev_state = (string) $order->get_meta( self::STATUS_META, true );

		$track = ( $shipment && isset( $shipment['trackingNumber'] ) ) ? trim( (string) $shipment['trackingNumber'] ) : '';
		$state = ( $shipment && isset( $shipment['trackingStatus'] ) ) ? trim( (string) $shipment['trackingStatus'] ) : '';

		$changed = false;
		if ( '' !== $track && $track !== $prev_track ) {
			$order->update_meta_data( self::TRACKING_META, $track );
			$changed = true;
		}
		if ( '' !== $state && $state !== $prev_state ) {
			$order->update_meta_data( self::STATUS_META, $state );
			$changed = true;
		}

		if ( $changed ) {
			$interval = self::BASE_INTERVAL;
			$order->update_meta_data( self::CHANGE_META, $now );
		} else {
			$prev_interval = (int) $order->get_meta( self::INTERVAL_META, true );
			$interval      = $prev_interval > 0 ? min( $prev_interval * 2, self::MAX_INTERVAL ) : self::BASE_INTERVAL;
		}

		$last_change = (int) $order->get_meta( self::CHANGE_META, true );
		if ( $last_change <= 0 ) {
			$created     = $order->get_date_created();
			$last_change = $created ? $created->getTimestamp() : $now;
			$order->update_meta_data( self::CHANGE_META, $last_change );
		}

		$done = $this->is_terminal( '' !== $state ? $state : $prev_state )
			|| ( $now - $last_change ) > self::ABANDON_AFTER;

		if ( $done ) {
			$order->update_meta_data( self::DONE_META, 1 );
			$order->delete_meta_data( self::NEXT_META );
		} else {
			$order->update_meta_data( self::INTERVAL_META, $interval );
			$order->update_meta_data( self::NEXT_META, $this->next_run( $now, $interval ) );
		}

		$order->save();
	}

	/**
	 * Proximo chequeo con jitter +-15% para des-sincronizar lotes que se crearon juntos.
	 */
	private function next_run( $now, $interval ) {
		$spread = (int) round( $interval * 0.15 );
		$jitter = $spread > 0 ? wp_rand( -$spread, $spread ) : 0;
		return $now + max( 60, $interval + $jitter );
	}

	private function is_terminal( $state ) {
		return in_array( strtolower( trim( (string) $state ) ), self::TERMINAL, true );
	}
}
