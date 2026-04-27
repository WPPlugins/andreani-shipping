<?php
/**
 * Template: Pagina de envios Andreani
 *
 * @package AndreaniPlugin
 * @var Andreani_Shipments_List $list_table
 */

defined( 'ABSPATH' ) || exit;

$historial_url = 'corporativo' === Andreani_Api_Manager::get_client_type()
	? ANDREANI_CORPO_HISTORIAL_URL
	: ANDREANI_PYME_HISTORIAL_URL;

$andreani_stats       = Andreani_Shipments_List::get_shipment_stats();
$andreani_is_pyme_cfg = 'pyme' === Andreani_Api_Manager::get_client_type();
$andreani_awaiting_label = $andreani_is_pyme_cfg
	? __( 'Por pagar', 'andreani-shipping' )
	: __( 'Listos', 'andreani-shipping' );
$andreani_awaiting_count = $andreani_is_pyme_cfg ? $andreani_stats['awaiting'] : $andreani_stats['ready'];
?>
<div class="wrap andreani-shipments-wrap" data-async-load="true">

	<hr class="wp-header-end">

	<?php if ( 'pyme' === Andreani_Api_Manager::get_client_type() ) : ?>
	<div class="andreani-notice andreani-notice--warning andreani-notice--collapsible andreani-notice--collapsed" data-collapse-key="pyme-notice">
		<button type="button" class="andreani-notice__header">
			<div class="andreani-notice__icon">
				<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
			</div>
			<strong class="andreani-notice__title"><?php esc_html_e( '¿Cómo completar un envío PYME?', 'andreani-shipping' ); ?></strong>
			<span class="andreani-notice__toggle">
				<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg>
			</span>
		</button>
		<div class="andreani-notice__body">
			<p>
				<strong>1.</strong> <?php esc_html_e( 'Pagá el envío en', 'andreani-shipping' ); ?>
				<a href="<?php echo esc_url( ANDREANI_PYME_HISTORIAL_URL ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Andreani', 'andreani-shipping' ); ?></a>
				→ <strong><?php esc_html_e( 'Integraciones', 'andreani-shipping' ); ?></strong>
				&nbsp;&nbsp;<strong>2.</strong> <?php esc_html_e( 'Copiá el número de seguimiento', 'andreani-shipping' ); ?>
				&nbsp;&nbsp;<strong>3.</strong> <?php esc_html_e( 'Usá "Marcar como enviado" para que tu cliente pueda rastrearlo', 'andreani-shipping' ); ?>
			</p>
		</div>
	</div>
	<?php endif; ?>

	<form method="get" id="andreani-shipments-form">
		<input type="hidden" name="page" value="<?php echo esc_attr( Andreani_Admin_Menu::MENU_SLUG ); ?>" />
		<input type="hidden" name="andreani_date_from" value="" />
		<input type="hidden" name="andreani_date_to" value="" />

		<div class="andreani-search-row">
			<div class="andreani-quick-filters" role="group" aria-label="<?php esc_attr_e( 'Filtros rápidos', 'andreani-shipping' ); ?>">
				<div class="andreani-quick-filters__group" role="radiogroup" aria-label="<?php esc_attr_e( 'Rango de fecha', 'andreani-shipping' ); ?>">
					<button type="button" class="andreani-chip" data-quick-filter="today" data-filter-group="date" role="radio" aria-checked="false">
						<?php esc_html_e( 'Hoy', 'andreani-shipping' ); ?>
					</button>
					<button type="button" class="andreani-chip" data-quick-filter="week" data-filter-group="date" role="radio" aria-checked="false">
						<?php esc_html_e( 'Esta semana', 'andreani-shipping' ); ?>
					</button>
					<button type="button" class="andreani-chip" data-quick-filter="last-15" data-filter-group="date" role="radio" aria-checked="false">
						<?php esc_html_e( 'Últimos 15 días', 'andreani-shipping' ); ?>
					</button>
				</div>
				<span class="andreani-quick-filters__divider" aria-hidden="true"></span>
				<div class="andreani-quick-filters__group" role="group" aria-label="<?php esc_attr_e( 'Estado del envío', 'andreani-shipping' ); ?>">
					<button type="button" class="andreani-chip" data-quick-filter="ready" data-filter-group="status" aria-pressed="false">
						<?php esc_html_e( 'Listos', 'andreani-shipping' ); ?>
					</button>
					<button type="button" class="andreani-chip" data-quick-filter="pending" data-filter-group="status" aria-pressed="false">
						<?php esc_html_e( 'Pendientes', 'andreani-shipping' ); ?>
					</button>
					<button type="button" class="andreani-chip" data-quick-filter="errors" data-filter-group="status" aria-pressed="false">
						<?php esc_html_e( 'Errores', 'andreani-shipping' ); ?>
					</button>
				</div>
				<button type="button" class="andreani-chip andreani-chip--reset" data-quick-filter="reset" title="<?php esc_attr_e( 'Limpiar todos los filtros', 'andreani-shipping' ); ?>">
					<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
					<?php esc_html_e( 'Limpiar filtros', 'andreani-shipping' ); ?>
				</button>
			</div>
			<?php $list_table->search_box( __( 'Buscar envío', 'andreani-shipping' ), 'andreani-search' ); ?>
			<a href="<?php echo esc_url( $historial_url ); ?>"
			   class="button andreani-historial-btn"
			   target="_blank"
			   rel="noopener noreferrer"
			   title="<?php esc_attr_e( 'Ver historial en Andreani', 'andreani-shipping' ); ?>">
				<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 341 341"><g transform="translate(0,341) scale(0.1,-0.1)" fill="currentColor"><path d="M1852 2575 c-35 -8 -75 -16 -90 -18 -87 -14 -331 -87 -407 -122 -190 -87 -263 -126 -368 -197 -318 -214 -521 -466 -571 -711 -29 -137 -18 -233 40 -352 73 -154 253 -283 470 -340 150 -39 469 -43 674 -9 459 77 963 364 1209 687 244 321 252 631 22 854 -41 40 -78 73 -83 73 -5 0 -26 11 -47 25 -48 32 -176 82 -261 101 -96 22 -504 29 -588 9z m498 -95 c215 -32 400 -150 477 -308 36 -73 38 -80 38 -176 0 -56 -6 -123 -14 -151 -37 -132 -133 -277 -274 -411 -87 -84 -127 -110 -150 -101 -16 6 -37 71 -92 282 -111 431 -180 661 -204 689 -21 24 -59 43 -101 51 -46 8 -56 -3 -161 -180 -180 -306 -670 -1077 -712 -1122 -27 -30 -81 -30 -150 -1 -186 78 -299 217 -320 393 -9 70 -7 91 11 163 62 243 254 463 567 647 52 30 96 55 99 55 2 0 34 14 69 30 36 17 69 30 74 30 4 0 20 6 35 14 42 22 201 66 333 92 104 21 140 23 265 19 80 -3 174 -9 210 -15z m-428 -573 c29 -118 76 -320 82 -354 l6 -33 -195 0 c-107 0 -195 3 -195 7 0 14 274 462 280 457 3 -3 13 -38 22 -77z m-26 -516 l150 -1 17 -72 c38 -172 33 -193 -56 -233 -67 -29 -248 -74 -362 -91 -22 -3 -51 -7 -64 -9 -61 -10 -192 -17 -215 -11 -51 13 -51 38 -1 134 25 48 72 130 103 182 l57 95 65 5 c36 3 85 4 110 4 25 -1 113 -2 196 -3z"/></g></svg>
			</a>
			<button type="button"
				class="button andreani-export-btn"
				id="andreani-export-excel"
				title="<?php esc_attr_e( 'Exportar a Excel', 'andreani-shipping' ); ?>">
				<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="8" y1="13" x2="16" y2="13"/><line x1="8" y1="17" x2="16" y2="17"/><polyline points="10 9 9 9 8 9"/></svg>
			</button>
			<?php if ( Andreani_Settings_Service::is_debug_enabled() ) : ?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=wc-status&tab=logs&source=andreani-shipping' ) ); ?>"
				   class="button andreani-logs-btn"
				   target="_blank"
				   title="<?php esc_attr_e( 'Ver logs', 'andreani-shipping' ); ?>">
					<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><polyline points="7 10 10 13 7 16"/><line x1="14" y1="16" x2="17" y2="16"/></svg>
				</a>
			<?php endif; ?>
			<button type="button"
				class="button andreani-refresh-btn"
				id="andreani-refresh-table"
				title="<?php esc_attr_e( 'Refrescar', 'andreani-shipping' ); ?>">
				<span class="dashicons dashicons-update"></span>
			</button>
		</div>

		<div id="andreani-table-container">
			<div class="andreani-table-loader">
				<div class="andreani-table-loader__spinner">
					<svg class="andreani-table-loader__logo andreani-table-loader__logo--bg" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 341 341" style="color: var(--andr-color-border-strong);">
						<g transform="translate(0,341) scale(0.1,-0.1)" fill="currentColor">
							<path d="M1852 2575 c-35 -8 -75 -16 -90 -18 -87 -14 -331 -87 -407 -122 -190 -87 -263 -126 -368 -197 -318 -214 -521 -466 -571 -711 -29 -137 -18 -233 40 -352 73 -154 253 -283 470 -340 150 -39 469 -43 674 -9 459 77 963 364 1209 687 244 321 252 631 22 854 -41 40 -78 73 -83 73 -5 0 -26 11 -47 25 -48 32 -176 82 -261 101 -96 22 -504 29 -588 9z m498 -95 c215 -32 400 -150 477 -308 36 -73 38 -80 38 -176 0 -56 -6 -123 -14 -151 -37 -132 -133 -277 -274 -411 -87 -84 -127 -110 -150 -101 -16 6 -37 71 -92 282 -111 431 -180 661 -204 689 -21 24 -59 43 -101 51 -46 8 -56 -3 -161 -180 -180 -306 -670 -1077 -712 -1122 -27 -30 -81 -30 -150 -1 -186 78 -299 217 -320 393 -9 70 -7 91 11 163 62 243 254 463 567 647 52 30 96 55 99 55 2 0 34 14 69 30 36 17 69 30 74 30 4 0 20 6 35 14 42 22 201 66 333 92 104 21 140 23 265 19 80 -3 174 -9 210 -15z m-428 -573 c29 -118 76 -320 82 -354 l6 -33 -195 0 c-107 0 -195 3 -195 7 0 14 274 462 280 457 3 -3 13 -38 22 -77z m-26 -516 l150 -1 17 -72 c38 -172 33 -193 -56 -233 -67 -29 -248 -74 -362 -91 -22 -3 -51 -7 -64 -9 -61 -10 -192 -17 -215 -11 -51 13 -51 38 -1 134 25 48 72 130 103 182 l57 95 65 5 c36 3 85 4 110 4 25 -1 113 -2 196 -3z"/>
						</g>
					</svg>
					<svg class="andreani-table-loader__logo andreani-table-loader__logo--fill" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 341 341" style="color: var(--andr-color-brand);">
						<g transform="translate(0,341) scale(0.1,-0.1)" fill="currentColor">
							<path d="M1852 2575 c-35 -8 -75 -16 -90 -18 -87 -14 -331 -87 -407 -122 -190 -87 -263 -126 -368 -197 -318 -214 -521 -466 -571 -711 -29 -137 -18 -233 40 -352 73 -154 253 -283 470 -340 150 -39 469 -43 674 -9 459 77 963 364 1209 687 244 321 252 631 22 854 -41 40 -78 73 -83 73 -5 0 -26 11 -47 25 -48 32 -176 82 -261 101 -96 22 -504 29 -588 9z m498 -95 c215 -32 400 -150 477 -308 36 -73 38 -80 38 -176 0 -56 -6 -123 -14 -151 -37 -132 -133 -277 -274 -411 -87 -84 -127 -110 -150 -101 -16 6 -37 71 -92 282 -111 431 -180 661 -204 689 -21 24 -59 43 -101 51 -46 8 -56 -3 -161 -180 -180 -306 -670 -1077 -712 -1122 -27 -30 -81 -30 -150 -1 -186 78 -299 217 -320 393 -9 70 -7 91 11 163 62 243 254 463 567 647 52 30 96 55 99 55 2 0 34 14 69 30 36 17 69 30 74 30 4 0 20 6 35 14 42 22 201 66 333 92 104 21 140 23 265 19 80 -3 174 -9 210 -15z m-428 -573 c29 -118 76 -320 82 -354 l6 -33 -195 0 c-107 0 -195 3 -195 7 0 14 274 462 280 457 3 -3 13 -38 22 -77z m-26 -516 l150 -1 17 -72 c38 -172 33 -193 -56 -233 -67 -29 -248 -74 -362 -91 -22 -3 -51 -7 -64 -9 -61 -10 -192 -17 -215 -11 -51 13 -51 38 -1 134 25 48 72 130 103 182 l57 95 65 5 c36 3 85 4 110 4 25 -1 113 -2 196 -3z"/>
						</g>
					</svg>
				</div>
			</div>
		</div>
	</form>
</div>

<!-- Modal Marcar como Enviados -->
<div id="andreani-bulk-shipped-modal" class="andr-modal andreani-modal" style="display: none;" role="dialog" aria-modal="true" aria-labelledby="andreani-bulk-shipped-title">
	<div class="andr-modal__backdrop andreani-modal__backdrop"></div>
	<div class="andr-modal__container andr-modal__container--wide andreani-modal__container andreani-modal__container--wide andreani-modal__container--draggable">
		<div class="andr-modal__header andreani-modal__header" data-draggable="true">
			<svg class="andr-modal__logo andreani-modal__logo" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 341 341"><g transform="translate(0,341) scale(0.1,-0.1)" fill="currentColor"><path d="M1852 2575 c-35 -8 -75 -16 -90 -18 -87 -14 -331 -87 -407 -122 -190 -87 -263 -126 -368 -197 -318 -214 -521 -466 -571 -711 -29 -137 -18 -233 40 -352 73 -154 253 -283 470 -340 150 -39 469 -43 674 -9 459 77 963 364 1209 687 244 321 252 631 22 854 -41 40 -78 73 -83 73 -5 0 -26 11 -47 25 -48 32 -176 82 -261 101 -96 22 -504 29 -588 9z m498 -95 c215 -32 400 -150 477 -308 36 -73 38 -80 38 -176 0 -56 -6 -123 -14 -151 -37 -132 -133 -277 -274 -411 -87 -84 -127 -110 -150 -101 -16 6 -37 71 -92 282 -111 431 -180 661 -204 689 -21 24 -59 43 -101 51 -46 8 -56 -3 -161 -180 -180 -306 -670 -1077 -712 -1122 -27 -30 -81 -30 -150 -1 -186 78 -299 217 -320 393 -9 70 -7 91 11 163 62 243 254 463 567 647 52 30 96 55 99 55 2 0 34 14 69 30 36 17 69 30 74 30 4 0 20 6 35 14 42 22 201 66 333 92 104 21 140 23 265 19 80 -3 174 -9 210 -15z m-428 -573 c29 -118 76 -320 82 -354 l6 -33 -195 0 c-107 0 -195 3 -195 7 0 14 274 462 280 457 3 -3 13 -38 22 -77z m-26 -516 l150 -1 17 -72 c38 -172 33 -193 -56 -233 -67 -29 -248 -74 -362 -91 -22 -3 -51 -7 -64 -9 -61 -10 -192 -17 -215 -11 -51 13 -51 38 -1 134 25 48 72 130 103 182 l57 95 65 5 c36 3 85 4 110 4 25 -1 113 -2 196 -3z"/></g></svg>
			<h3 id="andreani-bulk-shipped-title" class="andr-modal__title"><?php esc_html_e( 'Marcar como enviados', 'andreani-shipping' ); ?></h3>
			<button type="button" class="andr-modal__close andreani-modal__close">&times;</button>
		</div>
		<div class="andr-modal__body andreani-modal__body">
			<p class="andreani-bulk-shipped__intro">
				<?php esc_html_e( 'Las órdenes seleccionadas se marcarán como enviadas.', 'andreani-shipping' ); ?>
				<span id="andreani-bulk-shipped-pyme-hint" style="display: none;">
					<?php esc_html_e( 'Si cargás el número de seguimiento, tu cliente podrá verlo en su pedido para rastrear el envío.', 'andreani-shipping' ); ?>
				</span>
			</p>
			<div id="andreani-bulk-shipped-list" class="andreani-bulk-shipped__list">
				<div class="andreani-bulk-shipped__loading">
					<span class="spinner is-active"></span>
					<?php esc_html_e( 'Cargando órdenes...', 'andreani-shipping' ); ?>
				</div>
			</div>
		</div>
		<div class="andr-modal__footer andreani-modal__footer">
			<button type="button" class="andr-btn andr-btn--ghost andreani-modal__cancel"><?php esc_html_e( 'Cancelar', 'andreani-shipping' ); ?></button>
			<button type="button" id="andreani-bulk-shipped-save" class="andr-btn andr-btn--primary" disabled><?php esc_html_e( 'Confirmar', 'andreani-shipping' ); ?></button>
		</div>
	</div>
</div>

<!-- Modal Marcar como Enviado / Editar Seguimiento -->
<div id="andreani-shipped-modal" class="andr-modal andreani-modal" style="display: none;" role="dialog" aria-modal="true" aria-labelledby="andreani-modal-title">
	<div class="andr-modal__backdrop andreani-modal__backdrop"></div>
	<div class="andr-modal__container andr-modal__container--wide andreani-modal__container andreani-modal__container--single andreani-modal__container--draggable">
		<div class="andr-modal__header andreani-modal__header" data-draggable="true">
			<svg class="andr-modal__logo andreani-modal__logo" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 341 341"><g transform="translate(0,341) scale(0.1,-0.1)" fill="currentColor"><path d="M1852 2575 c-35 -8 -75 -16 -90 -18 -87 -14 -331 -87 -407 -122 -190 -87 -263 -126 -368 -197 -318 -214 -521 -466 -571 -711 -29 -137 -18 -233 40 -352 73 -154 253 -283 470 -340 150 -39 469 -43 674 -9 459 77 963 364 1209 687 244 321 252 631 22 854 -41 40 -78 73 -83 73 -5 0 -26 11 -47 25 -48 32 -176 82 -261 101 -96 22 -504 29 -588 9z m498 -95 c215 -32 400 -150 477 -308 36 -73 38 -80 38 -176 0 -56 -6 -123 -14 -151 -37 -132 -133 -277 -274 -411 -87 -84 -127 -110 -150 -101 -16 6 -37 71 -92 282 -111 431 -180 661 -204 689 -21 24 -59 43 -101 51 -46 8 -56 -3 -161 -180 -180 -306 -670 -1077 -712 -1122 -27 -30 -81 -30 -150 -1 -186 78 -299 217 -320 393 -9 70 -7 91 11 163 62 243 254 463 567 647 52 30 96 55 99 55 2 0 34 14 69 30 36 17 69 30 74 30 4 0 20 6 35 14 42 22 201 66 333 92 104 21 140 23 265 19 80 -3 174 -9 210 -15z m-428 -573 c29 -118 76 -320 82 -354 l6 -33 -195 0 c-107 0 -195 3 -195 7 0 14 274 462 280 457 3 -3 13 -38 22 -77z m-26 -516 l150 -1 17 -72 c38 -172 33 -193 -56 -233 -67 -29 -248 -74 -362 -91 -22 -3 -51 -7 -64 -9 -61 -10 -192 -17 -215 -11 -51 13 -51 38 -1 134 25 48 72 130 103 182 l57 95 65 5 c36 3 85 4 110 4 25 -1 113 -2 196 -3z"/></g></svg>
			<h3 id="andreani-modal-title" class="andr-modal__title"><?php esc_html_e( 'Editar seguimiento', 'andreani-shipping' ); ?></h3>
			<button type="button" class="andr-modal__close andreani-modal__close">&times;</button>
		</div>
		<div class="andr-modal__body andreani-modal__body">
			<div id="andreani-shipped-item" class="andreani-bulk-shipped__item andreani-bulk-shipped__item--pyme">
				<code class="andreani-bulk-shipped__order andreani-copy-click" id="andreani-modal-order-display" title="<?php esc_attr_e( 'Click para copiar', 'andreani-shipping' ); ?>" role="button" tabindex="0"></code>
				<span class="andreani-bulk-shipped__tracking-label"><?php esc_html_e( 'Nro seguimiento:', 'andreani-shipping' ); ?></span>
				<input type="text" class="andreani-bulk-shipped__input" id="andreani-tracking-input" placeholder="(opcional)" />
			</div>
			<p class="andr-modal__hint andreani-modal__hint"><?php esc_html_e( 'Si cargás el número de seguimiento, tu cliente podrá verlo en su pedido para rastrear el envío.', 'andreani-shipping' ); ?></p>

			<div id="andreani-corpo-info" class="andreani-modal__corpo-info" style="display: none;">
				<div class="andreani-corpo-info__header">
					<span class="andreani-corpo-info__order" id="andreani-corpo-order-display"></span>
					<span class="andr-badge andr-badge--corpo">Corpo</span>
				</div>
				<div class="andreani-corpo-info__details">
					<div class="andreani-corpo-info__row">
						<span class="andreani-corpo-info__label"><?php esc_html_e( 'Nro de seguimiento', 'andreani-shipping' ); ?></span>
						<span class="andreani-corpo-info__value">
							<code id="andreani-corpo-tracking" class="andreani-tracking-code andreani-copy-click" title="<?php esc_attr_e( 'Click para copiar', 'andreani-shipping' ); ?>"></code>
							<a id="andreani-corpo-tracking-link" href="#" target="_blank" rel="noopener" class="andreani-corpo-info__track-link" title="<?php esc_attr_e( 'Ver seguimiento en Andreani', 'andreani-shipping' ); ?>">
								<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
							</a>
						</span>
					</div>
					<div class="andreani-corpo-info__row">
						<span class="andreani-corpo-info__label"><?php esc_html_e( 'Tipo de entrega', 'andreani-shipping' ); ?></span>
						<span class="andreani-corpo-info__value" id="andreani-corpo-delivery-mode"></span>
					</div>
					<div class="andreani-corpo-info__row">
						<span class="andreani-corpo-info__label"><?php esc_html_e( 'Estado', 'andreani-shipping' ); ?></span>
						<span class="andreani-corpo-info__value">
							<span class="andr-status andr-status--shipped"><?php esc_html_e( 'Enviado', 'andreani-shipping' ); ?></span>
						</span>
					</div>
				</div>
			</div>

			<div id="andreani-unmark-section" class="andreani-modal__unmark-section" style="display: none;">
				<button type="button" id="andreani-unmark-btn" class="andreani-modal__unmark-link">
					<span class="dashicons dashicons-undo"></span>
					<?php esc_html_e( 'Volver a pendiente', 'andreani-shipping' ); ?>
				</button>
				<span id="andreani-unmark-confirm" class="andreani-modal__unmark-confirm" style="display: none;">
					<span class="andreani-modal__unmark-confirm-text"><?php esc_html_e( '¿Confirmar?', 'andreani-shipping' ); ?></span>
					<button type="button" class="andreani-confirm-unmark-yes" title="<?php esc_attr_e( 'Sí', 'andreani-shipping' ); ?>">
						<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round">
							<polyline points="20 6 9 17 4 12"></polyline>
						</svg>
					</button>
					<button type="button" class="andreani-confirm-unmark-no" title="<?php esc_attr_e( 'No', 'andreani-shipping' ); ?>">
						<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round">
							<line x1="18" y1="6" x2="6" y2="18"></line>
							<line x1="6" y1="6" x2="18" y2="18"></line>
						</svg>
					</button>
				</span>
			</div>
		</div>
		<div class="andr-modal__footer andreani-modal__footer">
			<button type="button" class="andr-btn andr-btn--ghost andreani-modal__cancel"><?php esc_html_e( 'Cancelar', 'andreani-shipping' ); ?></button>
			<button type="button" id="andreani-confirm-shipped" class="andr-btn andr-btn--primary"><?php esc_html_e( 'Confirmar', 'andreani-shipping' ); ?></button>
		</div>
		<input type="hidden" id="andreani-modal-order-id" value="" />
		<input type="hidden" id="andreani-modal-edit-mode" value="false" />
	</div>
</div>

<!-- Modal: Detalle de error (mismo formato que aside del detalle expandido) -->
<div id="andreani-error-modal" class="andr-modal andreani-modal" style="display: none;" role="dialog" aria-modal="true" aria-labelledby="andreani-error-modal-title">
	<div class="andr-modal__backdrop andreani-modal__backdrop"></div>
	<div class="andr-modal__container andr-modal__container--wide andreani-modal__container andreani-modal__container--draggable">
		<div class="andr-modal__header andreani-modal__header" data-draggable="true">
			<svg class="andr-modal__logo andreani-detail__error-modal-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
			<h3 id="andreani-error-modal-title" class="andr-modal__title"><?php esc_html_e( 'Error al crear envío', 'andreani-shipping' ); ?></h3>
			<button type="button" id="andreani-error-modal-copy" class="andreani-detail__error-card-copy andreani-copy-click" data-copy-text="" title="<?php esc_attr_e( 'Copiar reporte para soporte (mensaje + request)', 'andreani-shipping' ); ?>" aria-label="<?php esc_attr_e( 'Copiar reporte para soporte', 'andreani-shipping' ); ?>">
				<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
				<span><?php esc_html_e( 'Copiar', 'andreani-shipping' ); ?></span>
			</button>
			<button type="button" class="andr-modal__close andreani-modal__close">&times;</button>
		</div>
		<div class="andr-modal__body andreani-modal__body andreani-error-modal__body">
			<div class="andr-tabs andreani-detail__error-tabs">
				<nav class="andr-tabs__list" role="tablist">
					<button type="button" class="andr-tabs__item andr-tabs__item--active" data-tab="mensaje" role="tab" aria-selected="true"><?php esc_html_e( 'Mensaje', 'andreani-shipping' ); ?></button>
					<button type="button" class="andr-tabs__item" data-tab="request" role="tab" aria-selected="false"><?php esc_html_e( 'Request', 'andreani-shipping' ); ?></button>
				</nav>
				<div class="andr-tabs__panel andr-tabs__panel--active andreani-detail__error-tab-content" data-panel="mensaje" role="tabpanel">
					<pre id="andreani-error-modal-message" class="andreani-detail__error-tab-text andreani-detail__error-tab-text--message"></pre>
				</div>
				<div class="andr-tabs__panel andreani-detail__error-tab-content" data-panel="request" role="tabpanel">
					<pre id="andreani-error-modal-body" class="andreani-detail__error-tab-text andreani-detail__error-tab-text--code"></pre>
				</div>
			</div>
		</div>
	</div>
</div>
