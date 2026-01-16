<?php
/**
 * Template: Pagina de envios Andreani
 *
 * @package AndreaniPlugin
 * @var Andreani_Shipments_List $list_table
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap andreani-shipments-wrap">

	<hr class="wp-header-end">

	<?php if ( 'pyme' === Andreani_Api_Manager::get_client_type() ) : ?>
	<div class="andreani-pyme-notice">
		<div class="andreani-pyme-notice__icon">
			<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
		</div>
		<div class="andreani-pyme-notice__content">
			<strong><?php esc_html_e( 'Recordatorio para clientes PYME', 'andreani-shipping' ); ?></strong>
			<p>
				<?php esc_html_e( 'Los envíos generados desde aquí deben ser finalizados en Andreani.', 'andreani-shipping' ); ?>
				<?php esc_html_e( 'Ingresá a', 'andreani-shipping' ); ?>
				<a href="<?php echo esc_url( ANDREANI_PYME_HISTORIAL_URL ); ?>" target="_blank" rel="noopener noreferrer">
					<?php esc_html_e( 'Ver mis envíos', 'andreani-shipping' ); ?>
				</a>
				→ <strong><?php esc_html_e( 'Integraciones', 'andreani-shipping' ); ?></strong>
				<?php esc_html_e( 'para pagar y descargar las etiquetas.', 'andreani-shipping' ); ?>
			</p>
		</div>
	</div>
	<?php endif; ?>

	<h1 class="wp-heading-inline">
		<img src="<?php echo esc_url( ANDREANI_PLUGIN_URL . 'includes/assets/img/andreani.png' ); ?>"
			 alt="Andreani"
			 class="andreani-header-logo" />
	</h1>

	<form method="get">
		<input type="hidden" name="page" value="<?php echo esc_attr( Andreani_Admin_Menu::MENU_SLUG ); ?>" />

		<div class="andreani-search-row">
			<?php $list_table->search_box( __( 'Buscar envio', 'andreani-shipping' ), 'andreani-search' ); ?>
			<?php
			$historial_url = 'corporativo' === Andreani_Api_Manager::get_client_type()
				? ANDREANI_CORPO_HISTORIAL_URL
				: ANDREANI_PYME_HISTORIAL_URL;
			?>
			<a href="<?php echo esc_url( $historial_url ); ?>"
			   class="button andreani-historial-btn"
			   target="_blank"
			   rel="noopener noreferrer"
			   title="<?php esc_attr_e( 'Ver historial en Andreani', 'andreani-shipping' ); ?>">
				<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 341 341"><g transform="translate(0,341) scale(0.1,-0.1)" fill="currentColor"><path d="M1852 2575 c-35 -8 -75 -16 -90 -18 -87 -14 -331 -87 -407 -122 -190 -87 -263 -126 -368 -197 -318 -214 -521 -466 -571 -711 -29 -137 -18 -233 40 -352 73 -154 253 -283 470 -340 150 -39 469 -43 674 -9 459 77 963 364 1209 687 244 321 252 631 22 854 -41 40 -78 73 -83 73 -5 0 -26 11 -47 25 -48 32 -176 82 -261 101 -96 22 -504 29 -588 9z m498 -95 c215 -32 400 -150 477 -308 36 -73 38 -80 38 -176 0 -56 -6 -123 -14 -151 -37 -132 -133 -277 -274 -411 -87 -84 -127 -110 -150 -101 -16 6 -37 71 -92 282 -111 431 -180 661 -204 689 -21 24 -59 43 -101 51 -46 8 -56 -3 -161 -180 -180 -306 -670 -1077 -712 -1122 -27 -30 -81 -30 -150 -1 -186 78 -299 217 -320 393 -9 70 -7 91 11 163 62 243 254 463 567 647 52 30 96 55 99 55 2 0 34 14 69 30 36 17 69 30 74 30 4 0 20 6 35 14 42 22 201 66 333 92 104 21 140 23 265 19 80 -3 174 -9 210 -15z m-428 -573 c29 -118 76 -320 82 -354 l6 -33 -195 0 c-107 0 -195 3 -195 7 0 14 274 462 280 457 3 -3 13 -38 22 -77z m-26 -516 l150 -1 17 -72 c38 -172 33 -193 -56 -233 -67 -29 -248 -74 -362 -91 -22 -3 -51 -7 -64 -9 -61 -10 -192 -17 -215 -11 -51 13 -51 38 -1 134 25 48 72 130 103 182 l57 95 65 5 c36 3 85 4 110 4 25 -1 113 -2 196 -3z"/></g></svg>
			</a>
			<?php if ( Andreani_Settings_Service::is_debug_enabled() ) : ?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=wc-status&tab=logs&source=andreani-shipping' ) ); ?>"
				   class="button andreani-logs-btn"
				   target="_blank"
				   title="<?php esc_attr_e( 'Ver logs', 'andreani-shipping' ); ?>">
					<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><polyline points="7 10 10 13 7 16"/><line x1="14" y1="16" x2="17" y2="16"/></svg>
				</a>
			<?php endif; ?>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . Andreani_Admin_Menu::MENU_SLUG ) ); ?>"
			   class="button andreani-refresh-btn"
			   title="<?php esc_attr_e( 'Refrescar', 'andreani-shipping' ); ?>">
				<span class="dashicons dashicons-update"></span>
			</a>
		</div>

		<?php $list_table->display(); ?>
	</form>
</div>

<style>
.andreani-shipments-wrap {
	max-width: 1400px;
}

.andreani-pyme-notice {
	display: flex;
	align-items: flex-start;
	gap: 12px;
	background: linear-gradient(135deg, #fff8e6 0%, #fff3cd 100%);
	border: 1px solid #ffc107;
	border-left: 4px solid #ff9800;
	border-radius: 8px;
	padding: 14px 18px;
	margin: 16px 0;
	box-shadow: 0 2px 8px rgba(255, 152, 0, 0.15);
}

.andreani-pyme-notice__icon {
	flex-shrink: 0;
	width: 24px;
	height: 24px;
	color: #e65100;
}

.andreani-pyme-notice__icon svg {
	width: 100%;
	height: 100%;
}

.andreani-pyme-notice__content {
	flex: 1;
}

.andreani-pyme-notice__content strong {
	color: #e65100;
	font-size: 13px;
}

.andreani-pyme-notice__content p {
	margin: 6px 0 0 0;
	color: #5d4037;
	font-size: 13px;
	line-height: 1.5;
}

.andreani-pyme-notice__content a {
	color: #e65100;
	font-weight: 600;
	text-decoration: underline;
}

.andreani-pyme-notice__content a:hover {
	color: #bf360c;
}

.andreani-header-logo {
	height: 28px;
	vertical-align: middle;
	margin-right: 10px;
}

.andreani-search-row {
	display: flex;
	justify-content: flex-end;
	align-items: center;
	gap: 8px;
	margin-bottom: 8px;
}

.andreani-search-row .search-box {
	margin: 0;
}

.andreani-refresh-btn.button {
	display: inline-flex;
	align-items: center;
	justify-content: center;
	width: 32px !important;
	height: 32px !important;
	min-height: 32px;
	min-width: 32px;
	padding: 0 !important;
	border-radius: 50% !important;
	transition: all 0.2s ease;
	border: 1px solid #c3c4c7;
	background: #fff;
}

.andreani-refresh-btn.button:hover {
	background: #f0f0f1;
	border-color: #0073aa;
	transform: rotate(90deg);
	box-shadow: 0 2px 8px rgba(0,115,170,0.2);
}

.andreani-refresh-btn .dashicons {
	font-size: 18px;
	width: 18px;
	height: 18px;
	line-height: 18px;
	color: #646970;
	transition: color 0.2s ease;
}

.andreani-refresh-btn .dashicons::before {
	line-height: 18px;
}

.andreani-refresh-btn:hover .dashicons {
	color: #0073aa;
}

.andreani-historial-btn.button {
	display: inline-flex;
	align-items: center;
	justify-content: center;
	width: 32px !important;
	height: 32px !important;
	min-height: 32px;
	min-width: 32px;
	padding: 0 !important;
	border-radius: 50% !important;
	transition: all 0.2s ease;
	border: 1px solid #e31e24;
	background: #fff;
}

.andreani-historial-btn.button:hover {
	background: #fff5f5;
	border-color: #c41a1f;
	box-shadow: 0 2px 8px rgba(227, 30, 36, 0.3);
}

.andreani-historial-btn svg {
	width: 22px;
	height: 22px;
	color: #e31e24;
	transition: color 0.2s ease;
}

.andreani-historial-btn:hover svg {
	color: #c41a1f;
}

.andreani-logs-btn.button {
	display: inline-flex;
	align-items: center;
	justify-content: center;
	width: 32px !important;
	height: 32px !important;
	min-height: 32px;
	min-width: 32px;
	padding: 0 !important;
	border-radius: 50% !important;
	transition: all 0.2s ease;
	border: 1px solid #c3c4c7;
	background: #fff;
}

.andreani-logs-btn.button:hover {
	background: #f0f0f1;
	border-color: #0073aa;
	box-shadow: 0 2px 8px rgba(0,115,170,0.2);
}

.andreani-logs-btn svg {
	width: 18px;
	height: 18px;
	color: #646970;
	transition: color 0.2s ease;
}

.andreani-logs-btn:hover svg {
	color: #0073aa;
}

.andreani-stats-bar {
	background: linear-gradient(135deg, #fff 0%, #f8f9fa 100%);
	border: 1px solid #e0e0e0;
	border-radius: 12px;
	padding: 14px 20px;
	margin: 16px 0;
	display: flex;
	gap: 24px;
	align-items: center;
	box-shadow: 0 2px 8px rgba(0,0,0,0.04);
}

.andreani-stat__label {
	color: #646970;
	margin-right: 8px;
	font-size: 13px;
}

.andreani-badge {
	display: inline-flex;
	align-items: center;
	gap: 4px;
	padding: 4px 12px;
	border-radius: 50px;
	font-size: 10px;
	font-weight: 600;
	text-transform: uppercase;
	letter-spacing: 0.5px;
	transition: all 0.2s ease;
	box-shadow: 0 1px 3px rgba(0,0,0,0.1);
}

.andreani-badge:hover {
	transform: translateY(-1px);
	box-shadow: 0 2px 6px rgba(0,0,0,0.15);
}

.andreani-badge--corpo {
	background: linear-gradient(135deg, #e7f3ff 0%, #d4e8fc 100%);
	color: #0066a1;
	border: 1px solid rgba(0, 115, 170, 0.2);
}

.andreani-badge--pyme {
	background: linear-gradient(135deg, #fff3e0 0%, #ffe4c4 100%);
	color: #c2410c;
	border: 1px solid rgba(227, 30, 36, 0.15);
}

.andreani-status {
	display: inline-flex;
	align-items: center;
	gap: 5px;
	padding: 5px 14px;
	border-radius: 50px;
	font-size: 11px;
	font-weight: 600;
	letter-spacing: 0.3px;
	transition: all 0.2s ease;
	box-shadow: 0 1px 3px rgba(0,0,0,0.08);
}

.andreani-status:hover {
	transform: translateY(-1px);
	box-shadow: 0 2px 6px rgba(0,0,0,0.12);
}

.andreani-status--success {
	background: linear-gradient(135deg, #d4edda 0%, #c3e6cb 100%);
	color: #0f5132;
	border: 1px solid rgba(40, 167, 69, 0.25);
}

.andreani-status--success::before {
	content: "";
	width: 6px;
	height: 6px;
	background: #28a745;
	border-radius: 50%;
	box-shadow: 0 0 4px rgba(40, 167, 69, 0.5);
}

.andreani-status--pending {
	background: linear-gradient(135deg, #fff3cd 0%, #ffe8a1 100%);
	color: #664d03;
	border: 1px solid rgba(255, 193, 7, 0.35);
}

.andreani-status--pending::before {
	content: "";
	width: 6px;
	height: 6px;
	background: #ffc107;
	border-radius: 50%;
	animation: pulse-pending 1.5s ease-in-out infinite;
}

@keyframes pulse-pending {
	0%, 100% { opacity: 1; transform: scale(1); }
	50% { opacity: 0.6; transform: scale(0.85); }
}

.andreani-status--error {
	background: linear-gradient(135deg, #f8d7da 0%, #f5c2c7 100%);
	color: #842029;
	border: 1px solid rgba(220, 53, 69, 0.25);
}

.andreani-status--error::before {
	content: "";
	width: 6px;
	height: 6px;
	background: #dc3545;
	border-radius: 50%;
}

.andreani-status--none {
	background: linear-gradient(135deg, #f0f1f2 0%, #e2e3e5 100%);
	color: #5c636a;
	border: 1px solid rgba(108, 117, 125, 0.2);
}

.andreani-tracking-code {
	font-size: 12px;
	font-family: 'SF Mono', 'Monaco', 'Consolas', monospace;
	max-width: 140px;
	overflow: hidden;
	text-overflow: ellipsis;
	white-space: nowrap;
	display: inline-block;
	vertical-align: middle;
}

.andreani-tracking--empty {
	color: #adb5bd;
	font-style: italic;
}

.andreani-actions {
	display: flex;
	gap: 6px;
}

.andreani-actions .button {
	display: inline-flex;
	align-items: center;
	justify-content: center;
	width: 30px;
	height: 30px;
	min-height: 30px;
	padding: 0;
	border-radius: 50%;
	transition: all 0.2s ease;
	border: 1px solid #c3c4c7;
	background: #fff;
}

.andreani-actions .button:hover {
	transform: translateY(-1px);
	box-shadow: 0 2px 6px rgba(0,0,0,0.1);
}

.andreani-actions .button-primary {
	border-color: transparent;
}

.andreani-actions .dashicons {
	font-size: 16px;
	width: 16px;
	height: 16px;
	line-height: 1;
}

.column-cb {
	width: 30px;
}

.column-order_number {
	width: 80px;
}

/* Fix sorting arrows alignment */
.andreani-shipments-wrap .wp-list-table th.sortable a,
.andreani-shipments-wrap .wp-list-table th.sorted a {
	display: inline-flex;
	align-items: center;
	gap: 4px;
	white-space: nowrap;
}

.andreani-shipments-wrap .wp-list-table th.sortable a span,
.andreani-shipments-wrap .wp-list-table th.sorted a span {
	float: none !important;
}

.column-customer {
	width: 120px;
}

.column-destination {
	min-width: 130px;
}

.column-products {
	min-width: 110px;
}

.column-client_type {
	width: 65px;
}

.column-status {
	width: 90px;
}

.column-tracking {
	min-width: 180px;
}

.column-date {
	width: 70px;
}

.column-actions {
	width: 90px;
}

.tablenav .actions select {
	margin-right: 6px;
}

/* Destination column */
.andreani-destination {
	font-size: 12px;
}

.andreani-destination--empty {
	color: #adb5bd;
}

/* Products column */
.andreani-products {
	font-size: 12px;
}

.andreani-products--empty {
	color: #adb5bd;
}

.andreani-products-more {
	color: #646970;
	font-size: 11px;
}
</style>
