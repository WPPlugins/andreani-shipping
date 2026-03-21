/**
 * Andreani Admin JavaScript
 */
(function($) {
  'use strict';

  /* --- Shared utility --- */
  function escapeHtml(str) {
    const div = document.createElement('div');
    div.textContent = str;
    return div.innerHTML;
  }

  /* ========================================
   * SETTINGS PAGE (AndreaniAdmin)
   * ======================================== */
  const AndreaniAdmin = {
    originalCredential: '',

    config: window.andreani_admin || {},

    init() {
      this.bindFormEvents();
      this.initCollapsibleCards();
      this.initCredentialField();
      this.initCpOrigenValidation();
      this.initRefreshContratos();
      this.initConfigPorModo();
      this.initToggles();
    },

    /* --- Event Bindings --- */
    bindFormEvents() {
      $(document).on('submit', 'form', (e) => this.validateForm(e));
      $(document).on('click', '.andreani-cancel-edit', (e) => {
        e.preventDefault();
        this.cancelCredentialEdit();
      });
    },

    /* --- Collapsible Cards --- */
    initCollapsibleCards() {
      $('.andreani-settings-card--collapsible').on('click', '.andreani-settings-card__header', (e) => {
        if ($(e.target).closest('.andreani-refresh-contratos, .andreani-badge, input, button:not(.andreani-settings-card__toggle)').length) return;
        const $card = $(e.currentTarget).closest('.andreani-settings-card');
        $card.toggleClass('andreani-settings-card--collapsed andreani-settings-card--expanded');
      });

      $('.andreani-products-warning').on('click', '.andreani-products-warning__header', (e) => {
        const $warning = $(e.currentTarget).closest('.andreani-products-warning');
        $warning.toggleClass('andreani-products-warning--collapsed andreani-products-warning--expanded');
      });
    },

    /* --- Credential Field --- */
    initCredentialField() {
      const $field = $('input[id*="hash_andreani"]');
      if (!$field.length) return;

      this.originalCredential = $field.val();

      // Wrap field
      $field.wrap('<div class="andreani-credential-wrapper"></div>');

      // Add visibility toggle
      const $toggle = $('<span class="andreani-credential-toggle dashicons dashicons-visibility" title="Mostrar/ocultar credencial"></span>');
      $field.after($toggle);
      $toggle.on('click', function() {
        const isPassword = $field.attr('type') === 'password';
        $field.attr('type', isPassword ? 'text' : 'password');
        $toggle.toggleClass('dashicons-visibility dashicons-hidden');
      });

      // Add cancel button
      const $cancel = $('<button type="button" class="andreani-cancel-edit">Cancelar</button>').hide();
      $field.closest('.andreani-credential-wrapper').after($cancel);

      // Track changes
      $field.on('input', () => {
        const hasChanged = $field.val() !== this.originalCredential;
        $('.andreani-cancel-edit').toggle(hasChanged);
        $('.andreani-cliente-info').toggleClass('andreani-cliente-info--hidden', hasChanged);
        $('.andreani-settings-card--contratos').toggleClass('andreani-settings-card--hidden', hasChanged);
      });
    },

    cancelCredentialEdit() {
      const $field = $('input[id*="hash_andreani"]');
      $field.val(this.originalCredential).blur();
      $('.andreani-cancel-edit').hide();
      $('.andreani-cliente-info, .andreani-settings-card--contratos').removeClass('andreani-cliente-info--hidden andreani-settings-card--hidden');
    },

    /* --- CP Origen Status --- */
    initCpOrigenValidation() {
      const $cp = $('input[id*="cp_origen"]');
      if (!$cp.length) return;

      const $status = $('<div class="andreani-cp-status"></div>');
      $cp.closest('td, fieldset').append($status);

      // Si el back marcó el CP como inválido, mostrar warning al cargar (solo si hay un CP guardado)
      if (this.config.cp_origen_saved && this.config.cp_origen_valid === 'no') {
        $status.text('No se encontró ninguna sucursal de Andreani que atienda este código postal.')
          .addClass('andreani-cp-status--error').show();
        $cp.addClass('andreani-field-error');
      }

      // Limpiar estado al editar
      $cp.on('input', () => {
        $status.removeClass('andreani-cp-status--success andreani-cp-status--error').text('').hide();
        $cp.removeClass('andreani-field-error andreani-field-success');
      });
    },

    /* --- Refresh Contratos --- */
    initRefreshContratos() {
      $('.andreani-refresh-contratos').on('click', (e) => {
        e.preventDefault();
        const $btn = $(e.currentTarget);
        const originalHtml = $btn.html();

        $btn.prop('disabled', true).addClass('andreani-refresh-contratos--loading')
          .html('<svg class="andreani-spinner" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M17.65 6.35C16.2 4.9 14.21 4 12 4c-4.42 0-7.99 3.58-7.99 8s3.57 8 7.99 8c3.73 0 6.84-2.55 7.73-6h-2.08c-.82 2.33-3.04 4-5.65 4-3.31 0-6-2.69-6-6s2.69-6 6-6c1.66 0 3.14.69 4.22 1.78L13 11h7V4l-2.35 2.35z"/></svg> Actualizando...');

        $.post(ajaxurl, { action: 'andreani_refresh_contratos', nonce: $btn.data('nonce') })
          .done((res) => {
            if (res.success) {
              this.showNotice(res.data.message, 'success');
              setTimeout(() => location.reload(), 1000);
            } else {
              this.showNotice(res.data?.message || 'Error al actualizar contratos.', 'error');
              $btn.prop('disabled', false).removeClass('andreani-refresh-contratos--loading').html(originalHtml);
            }
          })
          .fail(() => {
            this.showNotice('Error de conexión.', 'error');
            $btn.prop('disabled', false).removeClass('andreani-refresh-contratos--loading').html(originalHtml);
          });
      });
    },

    /* --- Config por Modo --- */
    initConfigPorModo() {
      const $cards = $('.andreani-modo-card');
      const $hidden = $('input[id*="config_por_modo"]');
      if (!$cards.length || !$hidden.length) return;

      const syncConfig = () => {
        const config = {};
        $cards.each((_, el) => {
          const $card = $(el);
          const modo = $card.data('modo');
          config[modo] = {
            enabled: $card.find('.andreani-modo-enabled').is(':checked'),
            costo_adicional_enabled: $card.find('.andreani-modo-costo-enabled').is(':checked'),
            costo_adicional: parseFloat($card.find('.andreani-modo-costo').val()) || 0,
            motivo: $card.find('.andreani-modo-motivo').val() || '',
            envio_gratis: $card.find('.andreani-modo-gratis').is(':checked'),
            envio_gratis_monto: parseFloat($card.find('.andreani-modo-monto').val()) || 0
          };
        });
        $hidden.val(JSON.stringify(config));
      };

      const updateStats = ($card) => {
        const $modoCards = $card.find('.andreani-modo-card');
        const total = $modoCards.length;
        const enabled = $modoCards.find('.andreani-modo-enabled:checked').length;
        $card.find('.andreani-contratos-stats__count').text(`${enabled}/${total}`);
      };

      $cards
        .on('click', '.andreani-modo-card__header', (e) => {
          if (!$(e.target).closest('.andreani-modo-card__toggle').length) {
            $(e.currentTarget).closest('.andreani-modo-card').toggleClass('andreani-modo-card--collapsed andreani-modo-card--expanded');
          }
        })
        .on('change', '.andreani-modo-enabled', (e) => {
          const $card = $(e.target).closest('.andreani-modo-card');
          $card.toggleClass('andreani-modo-card--disabled', !e.target.checked);
          updateStats($card.closest('.andreani-settings-card'));
          syncConfig();
        })
        .on('change', '.andreani-modo-costo-enabled', (e) => {
          $(e.target).closest('.andreani-modo-card').find('.andreani-modo-card__field--costo').toggleClass('andreani-hidden', !e.target.checked);
          syncConfig();
        })
        .on('change', '.andreani-modo-gratis', (e) => {
          $(e.target).closest('.andreani-modo-card').find('.andreani-modo-card__field--monto').toggleClass('andreani-hidden', !e.target.checked);
          syncConfig();
        })
        .on('input change', '.andreani-modo-costo, .andreani-modo-monto, .andreani-modo-motivo', syncConfig);
    },

    /* --- Simple Toggles (Cotizador) --- */
    initToggles() {
      // Cotizador config
      const $cotizador = $('.andreani-cotizador-config');
      if ($cotizador.length) {
        $cotizador.find('.andreani-cotizador-enabled').on('change', function() {
          $cotizador.find('.andreani-cotizador-config__options').toggleClass('andreani-hidden', !this.checked);
        });
        $cotizador.find('.andreani-cotizador-modo').on('change', function() {
          const isAuto = $(this).val() === 'auto';
          $cotizador.find('.andreani-cotizador-config__posicion').toggleClass('andreani-hidden', !isAuto);
          $cotizador.find('.andreani-cotizador-config__shortcode').toggleClass('andreani-hidden', isAuto);
        });
      }

      // Tooltip spacing
      $('.andreani-settings-card .woocommerce-help-tip').css('margin-right', '12px');
    },

    /* --- Form Validation --- */
    validateForm(e) {
      const $cp = $('input[id*="cp_origen"]');
      if (!$cp.length) return true;

      const errors = [];
      const cpValue = $cp.val().trim();

      if (!cpValue) {
        errors.push('El campo "Código Postal Origen" es obligatorio.');
        this.highlightField($cp);
      } else if (!/^\d{4}$/.test(cpValue) && !/^[A-Za-z]\d{4}[A-Za-z]{3}$/.test(cpValue)) {
        errors.push('El "Código Postal Origen" no tiene un formato válido (ej: 1425 o C1425ABC).');
        this.highlightField($cp);
      }

      const $cred = $('input[id*="hash_andreani"]');
      if ($cred.length && !$cred.val().trim()) {
        errors.push('El campo "Credencial ID" es obligatorio.');
        this.highlightField($cred);
      }

      if (errors.length) {
        e.preventDefault();
        this.showNotice('Por favor revise los siguientes campos:<br>• ' + errors.join('<br>• '), 'error');
        const $first = $('.andreani-field-error').first();
        if ($first.length) {
          $('html, body').animate({ scrollTop: $first.offset().top - 100 }, 500);
        }
        return false;
      }
      return true;
    },

    highlightField($field) {
      $field.addClass('andreani-field-error');
      $field.one('focus', function() {
        $(this).removeClass('andreani-field-error');
      });
    },

    showNotice(message, type = 'info') {
      $('.andreani-admin-notice').remove();
      const $notice = $(`<div class="notice notice-${type} is-dismissible andreani-admin-notice"><p>${message}</p><button type="button" class="notice-dismiss"></button></div>`);
      ($('table.form-table').first().length ? $('table.form-table').first() : $('form').first()).before($notice);
      $notice.find('.notice-dismiss').on('click', () => $notice.remove());
      if (type !== 'error') setTimeout(() => $notice.fadeOut(400, function() { $(this).remove(); }), 5000);
    }
  };

  /* ========================================
   * ASYNC TABLE LOADER (AndreaniTableLoader)
   * ======================================== */
  const AndreaniTableLoader = {
    config: window.andreani_admin || {},
    $container: null,
    $refreshBtn: null,
    isLoading: false,
    currentParams: {},

    init() {
      this.$container = $('#andreani-table-container');
      this.$refreshBtn = $('#andreani-refresh-table');

      if (!this.$container.length || !$('.andreani-shipments-wrap').data('async-load')) {
        return;
      }

      // Leer parámetros iniciales de la URL
      this.currentParams = this.getUrlParams();
      this.loadTable();
      this.bindEvents();
    },

    getUrlParams() {
      const params = new URLSearchParams(window.location.search);
      return {
        paged: params.get('paged') || 1,
        orderby: params.get('orderby') || '',
        order: params.get('order') || '',
        client_type: params.get('client_type') || '',
        andreani_status: params.get('andreani_status') || '',
        s: params.get('s') || ''
      };
    },

    bindEvents() {
      const self = this;

      // Refresh button
      this.$refreshBtn.on('click', (e) => {
        e.preventDefault();
        if (!self.isLoading) {
          self.loadTable();
        }
      });

      // Intercept form submit for filters/search/pagination
      $(document).on('submit', '#andreani-shipments-form', (e) => {
        if (self.isLoading) {
          e.preventDefault();
          return;
        }
        // Permitir que los filtros funcionen via AJAX
        const action = $(e.target).find('select[name="action"], select[name="action2"]').filter(function() {
          return $(this).val();
        }).first().val();

        // Si es una bulk action, dejar que el handler normal lo maneje
        if (action === 'bulk_mark_shipped') {
          return;
        }

        e.preventDefault();
        self.loadTable();
      });

      // Pagination links (delegated para links cargados dinámicamente)
      $(document).on('click', '#andreani-table-container .tablenav-pages a', (e) => {
        e.preventDefault();
        if (self.isLoading) return;

        const href = $(e.currentTarget).attr('href');
        const params = new URLSearchParams(href.split('?')[1] || '');
        const paged = params.get('paged') || 1;

        self.loadTable({ paged: paged });
      });

      // Sortable columns (delegated)
      $(document).on('click', '#andreani-table-container th.sortable a, #andreani-table-container th.sorted a', (e) => {
        e.preventDefault();
        if (self.isLoading) return;

        const href = $(e.currentTarget).attr('href');
        const params = new URLSearchParams(href.split('?')[1] || '');

        self.loadTable({
          orderby: params.get('orderby') || '',
          order: params.get('order') || ''
        });
      });

      // Filter button
      $(document).on('click', '#andreani-table-container #filter_action, #andreani-shipments-form #filter_action', (e) => {
        e.preventDefault();
        if (self.isLoading) return;
        self.loadTable();
      });
    },

    getFormParams() {
      const $form = $('#andreani-shipments-form');
      const $container = this.$container;

      // Priorizar valores del form/container sobre los actuales
      const s = $form.find('input[name="s"]').val();
      const containerClientType = $container.find('select[name="client_type"]').val();
      const formClientType = $form.find('select[name="client_type"]').val();
      const clientType = containerClientType !== undefined ? containerClientType :
                         (formClientType !== undefined ? formClientType : this.currentParams.client_type);

      const containerStatus = $container.find('select[name="andreani_status"]').val();
      const formStatus = $form.find('select[name="andreani_status"]').val();
      const status = containerStatus !== undefined ? containerStatus :
                     (formStatus !== undefined ? formStatus : this.currentParams.andreani_status);

      return {
        s: s !== undefined ? s : this.currentParams.s,
        client_type: clientType || '',
        andreani_status: status || ''
      };
    },

    loadTable(extraParams = {}) {
      const self = this;

      if (this.isLoading) return;
      this.isLoading = true;

      // Obtener parámetros ANTES de mostrar el loader (que borra los selectores)
      const formParams = this.getFormParams();

      // Mostrar loader
      this.showLoader();

      // Merge: currentParams <- formParams <- extraParams
      // Si cambian filtros, resetear página a 1
      const isFilterChange = extraParams.client_type !== undefined ||
                             extraParams.andreani_status !== undefined ||
                             extraParams.s !== undefined ||
                             (formParams.s !== this.currentParams.s) ||
                             (formParams.client_type !== this.currentParams.client_type) ||
                             (formParams.andreani_status !== this.currentParams.andreani_status);

      let mergedParams = $.extend({}, this.currentParams, formParams, extraParams);

      // Si es un cambio de filtro, volver a página 1
      if (isFilterChange && !extraParams.paged) {
        mergedParams.paged = 1;
      }

      // Actualizar params actuales
      this.currentParams = $.extend({}, mergedParams);

      const params = $.extend({}, mergedParams, {
        action: 'andreani_load_shipments_table',
        nonce: this.config.nonce_load_table
      });

      $.post(this.config.ajax_url || ajaxurl, params)
        .done((res) => {
          if (res.success && res.data.html) {
            self.$container.html(res.data.html);
            AndreaniShipments.bindCopyEvents();
            self.updateUrl();
          } else {
            self.showError(res.data?.message || self.t('table_error'));
          }
        })
        .fail(() => {
          self.showError(self.t('table_error'));
        })
        .always(() => {
          self.isLoading = false;
          self.$refreshBtn.removeClass('andreani-refresh-btn--loading');
        });
    },

    showLoader() {
      this.$refreshBtn.addClass('andreani-refresh-btn--loading');

      const logoPath = this.config.logo_path || 'M1852 2575 c-35 -8 -75 -16 -90 -18 -87 -14 -331 -87 -407 -122 -190 -87 -263 -126 -368 -197 -318 -214 -521 -466 -571 -711 -29 -137 -18 -233 40 -352 73 -154 253 -283 470 -340 150 -39 469 -43 674 -9 459 77 963 364 1209 687 244 321 252 631 22 854 -41 40 -78 73 -83 73 -5 0 -26 11 -47 25 -48 32 -176 82 -261 101 -96 22 -504 29 -588 9z m498 -95 c215 -32 400 -150 477 -308 36 -73 38 -80 38 -176 0 -56 -6 -123 -14 -151 -37 -132 -133 -277 -274 -411 -87 -84 -127 -110 -150 -101 -16 6 -37 71 -92 282 -111 431 -180 661 -204 689 -21 24 -59 43 -101 51 -46 8 -56 -3 -161 -180 -180 -306 -670 -1077 -712 -1122 -27 -30 -81 -30 -150 -1 -186 78 -299 217 -320 393 -9 70 -7 91 11 163 62 243 254 463 567 647 52 30 96 55 99 55 2 0 34 14 69 30 36 17 69 30 74 30 4 0 20 6 35 14 42 22 201 66 333 92 104 21 140 23 265 19 80 -3 174 -9 210 -15z m-428 -573 c29 -118 76 -320 82 -354 l6 -33 -195 0 c-107 0 -195 3 -195 7 0 14 274 462 280 457 3 -3 13 -38 22 -77z m-26 -516 l150 -1 17 -72 c38 -172 33 -193 -56 -233 -67 -29 -248 -74 -362 -91 -22 -3 -51 -7 -64 -9 -61 -10 -192 -17 -215 -11 -51 13 -51 38 -1 134 25 48 72 130 103 182 l57 95 65 5 c36 3 85 4 110 4 25 -1 113 -2 196 -3z';
      const loaderHtml = `
        <div class="andreani-table-loader">
          <div class="andreani-table-loader__spinner">
            <svg class="andreani-table-loader__logo andreani-table-loader__logo--bg" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 341 341">
              <g transform="translate(0,341) scale(0.1,-0.1)" fill="#e0e0e0"><path d="${logoPath}"/></g>
            </svg>
            <svg class="andreani-table-loader__logo andreani-table-loader__logo--fill" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 341 341">
              <g transform="translate(0,341) scale(0.1,-0.1)" fill="#e31e24"><path d="${logoPath}"/></g>
            </svg>
          </div>
        </div>
      `;

      this.$container.html(loaderHtml);
    },

    updateUrl() {
      const params = new URLSearchParams();
      params.set('page', 'andreani-shipping');

      const paged = parseInt(this.currentParams.paged, 10) || 1;
      if (paged > 1) params.set('paged', paged);
      if (this.currentParams.orderby) params.set('orderby', this.currentParams.orderby);
      if (this.currentParams.order) params.set('order', this.currentParams.order);
      if (this.currentParams.client_type) params.set('client_type', this.currentParams.client_type);
      if (this.currentParams.andreani_status) params.set('andreani_status', this.currentParams.andreani_status);
      if (this.currentParams.s) params.set('s', this.currentParams.s);

      const newUrl = window.location.pathname + '?' + params.toString();
      window.history.replaceState({}, '', newUrl);
    },

    showError(message) {
      const retryText = this.t('table_retry') !== 'table_retry' ? this.t('table_retry') : 'Reintentar';
      const errorHtml = `
        <div class="andreani-table-error">
          <svg class="andreani-table-error__icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <circle cx="12" cy="12" r="10"/>
            <line x1="12" y1="8" x2="12" y2="12"/>
            <line x1="12" y1="16" x2="12.01" y2="16"/>
          </svg>
          <p class="andreani-table-error__message">${escapeHtml(message)}</p>
          <button type="button" class="andreani-table-error__retry">${retryText}</button>
        </div>
      `;
      this.$container.html(errorHtml);

      // Bind retry button
      this.$container.find('.andreani-table-error__retry').on('click', () => this.loadTable());
    },

    escapeHtml: escapeHtml,

    t(key) {
      return this.config.i18n?.[key] || key;
    }
  };

  /* ========================================
   * SHIPMENTS & ORDERS (AndreaniShipments)
   * ======================================== */
  const AndreaniShipments = {
    config: window.andreani_admin || {},

    init() {
      this.bindActionButtons();
      this.bindCopyEvents();
      this.bindModalEvents();
      this.bindBulkActions();
      this.bindExportButton();
      this.initMobileToggle();
      this.initCollapsibleNotices();
      this.bindErrorTooltips();
    },

    /* --- Collapsible Notices --- */
    initCollapsibleNotices() {
      const STORAGE_KEY = 'andreani_notice_expanded';

      const getExpandedState = () => {
        try {
          return JSON.parse(localStorage.getItem(STORAGE_KEY)) || {};
        } catch { return {}; }
      };

      const saveExpandedState = (state) => {
        try {
          localStorage.setItem(STORAGE_KEY, JSON.stringify(state));
        } catch {}
      };

      // Restaurar estado: si el usuario lo expandió antes, expandir
      const expanded = getExpandedState();
      $('.andreani-notice--collapsible').each(function() {
        const key = $(this).data('collapse-key');
        if (key && expanded[key]) {
          $(this).removeClass('andreani-notice--collapsed');
        }
      });

      // Manejar click en header
      $(document).on('click', '.andreani-notice--collapsible .andreani-notice__header', function(e) {
        e.preventDefault();
        const $notice = $(this).closest('.andreani-notice');
        const key = $notice.data('collapse-key');
        const isExpanded = $notice.toggleClass('andreani-notice--collapsed').hasClass('andreani-notice--collapsed') === false;

        if (key) {
          const state = getExpandedState();
          state[key] = isExpanded;
          saveExpandedState(state);
        }
      });
    },

    /* --- Mobile Toggle for responsive table --- */
    initMobileToggle() {
      $(document).on('click', '.andreani-shipments-wrap .toggle-row', function(e) {
        e.preventDefault();
        const $btn = $(this);
        const $row = $btn.closest('tr');
        $row.toggleClass('is-expanded');
      });
    },

    /* --- Action Buttons (Retry, Download, Mark Shipped) --- */
    bindActionButtons() {
      const self = this;

      // Retry order
      $(document).on('click', '.andreani-retry:not([disabled])', function(e) {
        e.preventDefault();
        const $btn = $(this);
        if ($btn.data('loading')) return;

        self.ajaxAction($btn, {
          action: $btn.data('action') || 'andreani_retry_order',
          nonce: $btn.data('nonce') || self.config.nonce_retry,
          loading: self.t('retry_loading'),
          success: self.t('retry_success'),
          error: self.t('retry_error'),
          onSuccess: (res) => self.reloadAfterSuccess($btn, res.data?.row_html)
        });
      });

      // Download label
      $(document).on('click', '.andreani-download-label:not([disabled])', function(e) {
        e.preventDefault();
        const $btn = $(this);
        if ($btn.data('loading')) return;

        self.ajaxAction($btn, {
          action: $btn.data('action') || 'andreani_get_etiqueta',
          nonce: $btn.data('nonce') || self.config.nonce_etiqueta,
          loading: self.t('label_loading'),
          success: self.t('label_success'),
          error: self.t('label_error'),
          onSuccess: (res) => res.data?.pdf && self.downloadFile(res.data.pdf, res.data.filename, 'pdf')
        });
      });

      // Mark shipped
      $(document).on('click', '.andreani-mark-shipped', function(e) {
        e.preventDefault();
        const $btn = $(this);
        if ($btn.data('client-type') === 'corporativo') {
          self.showInlineConfirm($btn);
        } else {
          self.openModal('shipped', {
            orderId: $btn.data('order-id'),
            orderNumber: $btn.data('order-number'),
            andreaniId: $btn.data('andreani-id') || '',
            isEdit: false
          });
        }
      });

      // Inline confirm - accept
      $(document).on('click', '.andreani-confirm-yes', function(e) {
        e.preventDefault();
        e.stopPropagation();
        const $wrap = $(this).closest('.andreani-inline-confirm');
        const $btn = $wrap.data('original-btn');
        const timeoutId = $wrap.data('timeout-id');
        if (timeoutId) clearTimeout(timeoutId);
        $wrap.remove();
        $btn.show();
        self.ajaxAction($btn, {
          action: 'andreani_mark_shipped',
          nonce: self.config.nonce_shipped,
          loading: self.t('shipped_loading'),
          success: self.t('shipped_success'),
          error: self.t('shipped_error'),
          onSuccess: (res) => self.reloadAfterSuccess($btn, res.data?.row_html)
        });
      });

      // Inline confirm - cancel
      $(document).on('click', '.andreani-confirm-no', function(e) {
        e.preventDefault();
        e.stopPropagation();
        const $wrap = $(this).closest('.andreani-inline-confirm');
        const $btn = $wrap.data('original-btn');
        const timeoutId = $wrap.data('timeout-id');
        if (timeoutId) clearTimeout(timeoutId);
        $wrap.remove();
        $btn.show();
      });

      // Edit tracking
      $(document).on('click', '.andreani-edit-tracking', function(e) {
        e.preventDefault();
        const $btn = $(this);
        self.openModal('shipped', {
          orderId: $btn.data('order-id'),
          orderNumber: $btn.data('order-number'),
          andreaniId: $btn.data('andreani-id') || '',
          isEdit: true,
          tracking: $btn.data('tracking') || '',
          corpoTracking: $btn.data('corpo-tracking') || '',
          deliveryMode: $btn.data('delivery-mode') || '',
          isPyme: $btn.data('is-pyme') === true || $btn.data('is-pyme') === 'true'
        });
      });

    },

    /* --- Copy Events --- */
    bindCopyEvents() {
      $(document).on('click', '.andreani-copy-number, .andreani-copy-click', function() {
        const $el = $(this);
        const text = $el.data('tracking') || $el.data('copy-text') || $el.text().trim();
        if (!text) return;

        const copy = (txt) => {
          if (navigator.clipboard && window.isSecureContext) {
            return navigator.clipboard.writeText(txt);
          }
          const ta = document.createElement('textarea');
          ta.value = txt;
          ta.style.cssText = 'position:fixed;left:-9999px';
          document.body.appendChild(ta);
          ta.select();
          document.execCommand('copy');
          ta.remove();
          return Promise.resolve();
        };

        copy(text).then(() => {
          $el.addClass('copied');
          setTimeout(() => $el.removeClass('copied'), 1500);
        });
      });
    },

    /* --- Error Tooltips & Copy --- */
    bindErrorTooltips() {
      const copyText = (txt, $btn) => {
        const doCopy = () => {
          if (navigator.clipboard && window.isSecureContext) {
            return navigator.clipboard.writeText(txt);
          }
          const ta = document.createElement('textarea');
          ta.value = txt;
          ta.style.cssText = 'position:fixed;left:-9999px';
          document.body.appendChild(ta);
          ta.select();
          document.execCommand('copy');
          ta.remove();
          return Promise.resolve();
        };
        doCopy().then(() => {
          $btn.addClass('copied');
          const orig = $btn.text();
          $btn.text('Copiado');
          setTimeout(() => {
            $btn.removeClass('copied');
            $btn.text(orig);
          }, 1500);
        });
      };

      // Metabox error toggle
      $(document).on('click', '.andreani-metabox__error-toggle', function(e) {
        e.preventDefault();
        $(this).closest('.andreani-metabox__error').toggleClass('andreani-metabox__error--collapsed andreani-metabox__error--expanded');
      });

      // Metabox error copy
      $(document).on('click', '.andreani-metabox__error-copy', function(e) {
        e.preventDefault();
        const $btn = $(this);
        copyText($btn.attr('data-copy-text'), $btn);
      });

      // Grid tooltip toggle
      $(document).on('click', '.andreani-error-trigger', function(e) {
        e.stopPropagation();
        const $tooltip = $(this).siblings('.andreani-error-tooltip');
        const wasVisible = $tooltip.is(':visible');
        $('.andreani-error-tooltip').hide();
        if (!wasVisible) {
          $tooltip.show();
        }
      });

      // Grid tooltip copy
      $(document).on('click', '.andreani-error-tooltip__copy', function(e) {
        e.stopPropagation();
        const $btn = $(this);
        copyText($btn.attr('data-copy-text'), $btn);
      });

      // Close tooltip on outside click
      $(document).on('click', function() {
        $('.andreani-error-tooltip').hide();
      });

      // Prevent tooltip close when clicking inside
      $(document).on('click', '.andreani-error-tooltip', function(e) {
        e.stopPropagation();
      });
    },

    /* --- Modal Events --- */
    bindModalEvents() {
      const self = this;

      // Init draggable modals
      this.initDraggableModals();

      // Shipped modal
      const $shippedModal = $('#andreani-shipped-modal');
      if ($shippedModal.length) {
        $shippedModal.on('click', '.andreani-modal__backdrop, .andreani-modal__close, .andreani-modal__cancel', () => self.closeModal('shipped'));
        $shippedModal.on('click', '#andreani-confirm-shipped', () => self.confirmShipped());

        // Unmark: show inline confirm
        $shippedModal.on('click', '#andreani-unmark-btn', function() {
          $(this).hide();
          $('#andreani-unmark-confirm').show();
        });

        // Unmark: confirm
        $shippedModal.on('click', '.andreani-confirm-unmark-yes', () => self.unmarkShipped());

        // Unmark: cancel
        $shippedModal.on('click', '.andreani-confirm-unmark-no', function() {
          $('#andreani-unmark-confirm').hide();
          $('#andreani-unmark-btn').show();
        });
        // Use delegation for keypress to handle Enter key
        $shippedModal.on('keypress', '#andreani-tracking-input', function(e) {
          if (e.which === 13) {
            e.preventDefault();
            self.confirmShipped();
          }
        });
      }

      // Bulk modal
      const $bulkModal = $('#andreani-bulk-shipped-modal');
      if ($bulkModal.length) {
        $bulkModal.on('click', '.andreani-modal__backdrop, .andreani-modal__close, .andreani-modal__cancel', () => self.closeModal('bulk'));
        $bulkModal.on('click', '#andreani-bulk-shipped-save', () => self.saveBulkShipped());
      }

      // Escape key
      $(document).on('keydown', (e) => {
        if (e.key === 'Escape') {
          if ($shippedModal.is(':visible')) self.closeModal('shipped');
          if ($bulkModal.is(':visible')) self.closeModal('bulk');
        }
      });
    },

    /* --- Bulk Actions --- */
    bindBulkActions() {
      const self = this;

      $('.andreani-shipments-wrap form').on('submit', function(e) {
        const action = $(this).find('select[name="action"], select[name="action2"]').filter(function() { return $(this).val(); }).first().val();
        if (action !== 'bulk_mark_shipped') return;

        e.preventDefault();
        const ids = $('input[name="order_ids[]"]:checked').map(function() { return $(this).val(); }).get();

        if (!ids.length) {
          self.showNotice($('.andreani-shipments-wrap'), self.t('bulk_shipped_no_selected'), 'warning');
          return;
        }

        self.openModal('bulk', { orderIds: ids });
      });
    },

    /* --- Export Button --- */
    bindExportButton() {
      const self = this;
      const $btn = $('#andreani-export-excel');
      if (!$btn.length) return;

      $btn.on('click', function(e) {
        e.preventDefault();
        if ($btn.prop('disabled')) return;

        const params = new URLSearchParams(window.location.search);
        const originalHtml = $btn.html();

        $btn.prop('disabled', true).html('<span class="dashicons dashicons-update-alt andreani-spin"></span>');

        $.post(self.config.ajax_url || ajaxurl, {
          action: 'andreani_export_shipments',
          nonce: self.config.nonce_export,
          client_type: params.get('client_type') || '',
          andreani_status: params.get('andreani_status') || '',
          search: params.get('s') || ''
        })
        .done((res) => {
          if (res.success && res.data.csv) {
            self.downloadFile(res.data.csv, res.data.filename, 'csv');
            self.showNotice($btn, `${self.t('export_success')} (${res.data.count} envíos)`, 'success');
          } else {
            self.showNotice($btn, res.data?.message || self.t('export_error'), 'error');
          }
        })
        .fail(() => self.showNotice($btn, self.t('network_error'), 'error'))
        .always(() => $btn.prop('disabled', false).html(originalHtml));
      });
    },

    /* --- Draggable Modals --- */
    initDraggableModals() {
      const self = this;

      $('.andreani-modal__header[data-draggable="true"]').each(function() {
        const $header = $(this);
        const $container = $header.closest('.andreani-modal__container');

        let isDragging = false;
        let startX, startY, startLeft, startTop;

        $header.on('mousedown', function(e) {
          // Ignorar si se hace click en el botón de cerrar
          if ($(e.target).closest('.andreani-modal__close').length) return;

          isDragging = true;
          $container.addClass('andreani-modal__container--dragging');

          const rect = $container[0].getBoundingClientRect();
          startX = e.clientX;
          startY = e.clientY;
          startLeft = rect.left;
          startTop = rect.top;

          e.preventDefault();
        });

        $(document).off('mousemove.andreaniDrag mouseup.andreaniDrag');

        $(document).on('mousemove.andreaniDrag', function(e) {
          if (!isDragging) return;

          const deltaX = e.clientX - startX;
          const deltaY = e.clientY - startY;

          let newLeft = startLeft + deltaX;
          let newTop = startTop + deltaY;

          // Limitar dentro de la ventana
          const maxLeft = window.innerWidth - $container.outerWidth();
          const maxTop = window.innerHeight - $container.outerHeight();

          newLeft = Math.max(0, Math.min(newLeft, maxLeft));
          newTop = Math.max(0, Math.min(newTop, maxTop));

          $container.css({
            left: newLeft + 'px',
            top: newTop + 'px',
            transform: 'none',
            position: 'fixed'
          });
        });

        $(document).on('mouseup.andreaniDrag', function() {
          if (isDragging) {
            isDragging = false;
            $container.removeClass('andreani-modal__container--dragging');
          }
        });
      });
    },

    centerModal($modal) {
      const $container = $modal.find('.andreani-modal__container');
      const windowWidth = window.innerWidth;
      const windowHeight = window.innerHeight;
      const modalWidth = $container.outerWidth();
      const modalHeight = $container.outerHeight();

      const left = Math.max(0, (windowWidth - modalWidth) / 2);
      const top = Math.max(40, (windowHeight - modalHeight) / 2 - 50);

      $container.css({
        position: 'fixed',
        left: left + 'px',
        top: top + 'px',
        transform: 'none'
      });
    },

    /* --- Modal Operations --- */
    openModal(type, data) {
      if (type === 'shipped') {
        const $modal = $('#andreani-shipped-modal');
        const $input = $modal.find('#andreani-tracking-input');
        const $trackingRow = $('#andreani-shipped-item');
        const $hint = $modal.find('.andreani-modal__hint');
        const $corpoInfo = $('#andreani-corpo-info');
        const isEdit = data.isEdit;
        const isPyme = data.isPyme !== false; // Default true for mark shipped

        $('#andreani-modal-order-id').val(data.orderId);
        $('#andreani-modal-edit-mode').val(isEdit ? 'true' : 'false');

        // Format order display like bulk: "#51 - abc123" or just "#51"
        const andreaniId = data.andreaniId || '';
        const orderDisplay = andreaniId ? `#${data.orderNumber} - ${andreaniId}` : `#${data.orderNumber}`;
        $('#andreani-modal-order-display').text(orderDisplay);

        // Reset input state
        $input.val(data.tracking || '').prop('disabled', false);

        // Show/hide sections based on Pyme vs Corpo
        if (isPyme) {
          // Pyme: show tracking input, hide corpo info
          $trackingRow.show();
          $trackingRow.find('.andreani-bulk-shipped__tracking-label, .andreani-bulk-shipped__input').show();
          $hint.show();
          $corpoInfo.hide();
        } else {
          // Corpo: hide tracking input, show corpo info (only in edit mode)
          $trackingRow.hide();
          $hint.hide();

          if (isEdit) {
            // Populate corpo info
            const corpoTracking = data.corpoTracking || '';
            const deliveryMode = data.deliveryMode || '';
            const deliveryModeLabels = {
              'domicilio': 'Envío a domicilio',
              'sucursal': 'Retiro en sucursal'
            };

            $('#andreani-corpo-order-display').text(`#${data.orderNumber}`);
            $('#andreani-corpo-tracking').text(corpoTracking).attr('data-tracking', corpoTracking);
            $('#andreani-corpo-tracking-link').attr('href', corpoTracking ? `https://www.andreani.com/envio/${encodeURIComponent(corpoTracking)}` : '#');
            $('#andreani-corpo-delivery-mode').text(deliveryModeLabels[deliveryMode] || deliveryMode || '-');

            $corpoInfo.show();
          } else {
            $corpoInfo.hide();
          }
        }

        // Update modal title
        const title = isEdit
          ? (isPyme ? this.t('edit_tracking_title') : this.t('edit_status_title'))
          : this.t('mark_shipped_title');
        $('#andreani-modal-title').text(title);

        // Show/hide unmark section (only in edit mode)
        $('#andreani-unmark-section').toggle(isEdit);

        // Show/hide confirm button (hide for Corpo in edit mode, only unmark available)
        $('#andreani-confirm-shipped').toggle(isPyme || !isEdit);

        $modal.show();
        this.centerModal($modal);
        if (isPyme) {
          setTimeout(() => $input.focus(), 100);
        }
      } else if (type === 'bulk') {
        this.loadBulkOrders(data.orderIds);
      }
    },

    closeModal(type) {
      if (type === 'shipped') {
        const $modal = $('#andreani-shipped-modal');
        $modal.hide();
        // Reset position for next open
        $modal.find('.andreani-modal__container').css({ left: '', top: '', transform: '', position: '' });
        $('#andreani-modal-order-id, #andreani-tracking-input').val('');
        $('#andreani-modal-edit-mode').val('false');
        $('#andreani-modal-order-display').text('');
        $('#andreani-tracking-input').prop('disabled', false);
        $('#andreani-confirm-shipped').prop('disabled', false).text('Confirmar').show();
        $('#andreani-unmark-section').hide();
        $('#andreani-unmark-btn').show();
        $('#andreani-unmark-confirm').hide();
        // Reset visibility
        $('#andreani-shipped-item').show();
        $('#andreani-shipped-item .andreani-bulk-shipped__tracking-label, #andreani-shipped-item .andreani-bulk-shipped__input').show();
        $('.andreani-modal__hint').show();
        // Reset corpo info
        $('#andreani-corpo-info').hide();
        $('#andreani-corpo-tracking').text('').attr('data-tracking', '');
        $('#andreani-corpo-order-display').text('');
        $('#andreani-corpo-delivery-mode').text('');
      } else if (type === 'bulk') {
        const $modal = $('#andreani-bulk-shipped-modal');
        $modal.hide();
        // Reset position for next open
        $modal.find('.andreani-modal__container').css({ left: '', top: '', transform: '', position: '' });
        $('#andreani-bulk-shipped-list').empty();
        $('#andreani-bulk-shipped-save').prop('disabled', false).text('Confirmar');
        $('#andreani-bulk-shipped-pyme-hint').hide();
      }
    },

    confirmShipped() {
      const orderId = $('#andreani-modal-order-id').val();
      if (!orderId) return;

      const isEdit = $('#andreani-modal-edit-mode').val() === 'true';
      const $btn = $('#andreani-confirm-shipped');
      const originalText = $btn.text();

      $btn.prop('disabled', true).text(this.t('shipped_loading'));

      $.post(this.config.ajax_url || ajaxurl, {
        action: 'andreani_mark_shipped',
        nonce: this.config.nonce_shipped,
        order_id: orderId,
        tracking_number: $('#andreani-tracking-input').val().trim(),
        edit_mode: isEdit ? 'true' : 'false'
      })
      .done((res) => {
        if (res.success) {
          this.closeModal('shipped');
          this.showNotice($('.andreani-shipments-wrap'), this.t(isEdit ? 'tracking_updated' : 'shipped_success'), 'success');
          if (res.data?.row_html) {
            this.updateRow(orderId, res.data.row_html);
          }
        } else {
          this.showNotice($('#andreani-shipped-modal .andreani-modal__body'), res.data?.message || this.t('shipped_error'), 'error');
        }
      })
      .fail(() => {
        this.showNotice($('#andreani-shipped-modal .andreani-modal__body'), this.t('network_error'), 'error');
      })
      .always(() => {
        $btn.prop('disabled', false).text(originalText);
      });
    },

    unmarkShipped() {
      const orderId = $('#andreani-modal-order-id').val();
      if (!orderId) return;

      const $confirmBtn = $('.andreani-confirm-unmark-yes');
      const $cancelBtn = $('.andreani-confirm-unmark-no');

      $confirmBtn.prop('disabled', true).html('<span class="dashicons dashicons-update andreani-spin"></span>');
      $cancelBtn.prop('disabled', true);

      $.post(this.config.ajax_url || ajaxurl, {
        action: 'andreani_unmark_shipped',
        nonce: this.config.nonce_unmark_shipped,
        order_id: orderId
      })
      .done((res) => {
        if (res.success) {
          this.closeModal('shipped');
          this.showNotice($('.andreani-shipments-wrap'), res.data?.message || this.t('unmark_success'), 'success');
          if (res.data?.row_html) {
            this.updateRow(orderId, res.data.row_html);
          }
        } else {
          this.showNotice($('#andreani-shipped-modal .andreani-modal__body'), res.data?.message || this.t('unmark_error'), 'error');
          $('#andreani-unmark-confirm').hide();
          $('#andreani-unmark-btn').show();
        }
      })
      .fail(() => {
        this.showNotice($('#andreani-shipped-modal .andreani-modal__body'), this.t('network_error'), 'error');
        $('#andreani-unmark-confirm').hide();
        $('#andreani-unmark-btn').show();
      })
      .always(() => {
        $confirmBtn.prop('disabled', false).html('<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg>');
        $cancelBtn.prop('disabled', false);
      });
    },

    loadBulkOrders(ids) {
      const $modal = $('#andreani-bulk-shipped-modal');
      const $list = $('#andreani-bulk-shipped-list');
      const self = this;

      $list.html(`<div class="andreani-bulk-shipped__loading"><span class="spinner is-active"></span> ${this.t('bulk_shipped_loading')}</div>`);
      $modal.show();
      this.centerModal($modal);

      $.post(this.config.ajax_url || ajaxurl, {
        action: 'andreani_get_orders_for_bulk_shipped',
        nonce: this.config.nonce_bulk_shipped,
        order_ids: ids
      })
      .done((res) => {
        if (res.success && res.data.orders && res.data.orders.length) {
          self.renderBulkList(res.data.orders, res.data.has_pyme);
        } else {
          const message = res.data?.message || 'No hay órdenes elegibles.';
          $list.html(`<div class="andreani-bulk-shipped__empty">${escapeHtml(message)}</div>`);
          $('#andreani-bulk-shipped-save').prop('disabled', true);
        }
      })
      .fail(() => $list.html(`<div class="andreani-bulk-shipped__empty">${this.t('bulk_shipped_error')}</div>`));
    },

    renderBulkList(orders, hasPyme) {
      const $list = $('#andreani-bulk-shipped-list');
      $('#andreani-bulk-shipped-pyme-hint').toggle(hasPyme);

      const html = orders.map((o) => {
        const isPyme = o.client_type === 'pyme';
        const type = isPyme ? 'pyme' : 'corpo';
        const andreaniId = o.andreani_id || '';
        const orderDisplay = andreaniId ? `#${o.order_number} - ${andreaniId}` : `#${o.order_number}`;
        return `
          <div class="andreani-bulk-shipped__item andreani-bulk-shipped__item--${type}" data-order-id="${o.order_id}" data-client-type="${o.client_type}">
            <span class="andreani-bulk-shipped__order">${orderDisplay}</span>
            ${isPyme ? `
              <span class="andreani-bulk-shipped__tracking-label">Nro seguimiento:</span>
              <input type="text" class="andreani-bulk-shipped__input" placeholder="(opcional)" data-order-id="${o.order_id}"/>
            ` : ''}
          </div>
        `;
      }).join('');

      $list.html(html);
      $('#andreani-bulk-shipped-save').prop('disabled', false);
      $list.find('.andreani-bulk-shipped__input').first().focus();
    },

    saveBulkShipped() {
      const $btn = $('#andreani-bulk-shipped-save');
      const self = this;
      const originalText = $btn.text();

      const ordersData = $('.andreani-bulk-shipped__item').map(function() {
        const $item = $(this);
        const $input = $item.find('.andreani-bulk-shipped__input');
        return { order_id: $item.data('order-id'), tracking: $input.length ? $input.val().trim() : '' };
      }).get();

      $btn.prop('disabled', true).text(this.t('bulk_shipped_processing'));

      $.post(this.config.ajax_url || ajaxurl, {
        action: 'andreani_bulk_mark_shipped',
        nonce: this.config.nonce_bulk_shipped,
        orders_data: ordersData
      })
      .done((res) => {
        if (res.success) {
          self.closeModal('bulk');
          self.showNotice($('.andreani-shipments-wrap'), res.data?.message || 'Órdenes marcadas como enviadas.', 'success');
          if (res.data?.rows_html) {
            Object.keys(res.data.rows_html).forEach((orderId) => {
              self.updateRow(orderId, res.data.rows_html[orderId]);
            });
          }
        } else {
          self.showNotice($('#andreani-bulk-shipped-modal .andreani-modal__body'), res.data?.message || self.t('bulk_shipped_error'), 'error');
        }
      })
      .fail(() => {
        self.showNotice($('#andreani-bulk-shipped-modal .andreani-modal__body'), self.t('network_error'), 'error');
      })
      .always(() => {
        $btn.prop('disabled', false).text(originalText);
      });
    },

    /* --- Utilities --- */
    showInlineConfirm($btn) {
      // Ocultar botón original
      $btn.hide();

      // Crear confirmación inline
      const $confirm = $(`
        <span class="andreani-inline-confirm">
          <span class="andreani-inline-confirm__text">¿Confirmar?</span>
          <button type="button" class="andreani-confirm-yes" title="Sí">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round">
              <polyline points="20 6 9 17 4 12"></polyline>
            </svg>
          </button>
          <button type="button" class="andreani-confirm-no" title="No">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round">
              <line x1="18" y1="6" x2="6" y2="18"></line>
              <line x1="6" y1="6" x2="18" y2="18"></line>
            </svg>
          </button>
        </span>
      `);

      $confirm.data('original-btn', $btn);
      $btn.after($confirm);

      const timeoutId = setTimeout(() => {
        if ($confirm.length && $confirm.parent().length) {
          $confirm.remove();
          $btn.show();
        }
      }, 5000);
      $confirm.data('timeout-id', timeoutId);
    },

    ajaxAction($btn, opts) {
      const orderId = $btn.data('order-id');
      const url = $btn.data('ajax-url') || this.config.ajax_url || ajaxurl;
      if (!orderId) return;

      const originalHtml = $btn.html();
      $btn.data('loading', true).prop('disabled', true)
        .html('<span class="dashicons dashicons-update-alt andreani-spin"></span>')
        .attr('title', opts.loading);

      $.post(url, { action: opts.action, nonce: opts.nonce, order_id: orderId })
        .done((res) => {
          if (res.success) {
            this.showNotice($btn, res.data?.message || opts.success, 'success');
            opts.onSuccess?.(res);
          } else {
            this.showNotice($btn, res.data?.message || opts.error, res.data?.type || 'error');
          }
        })
        .fail(() => this.showNotice($btn, this.t('network_error'), 'error'))
        .always(() => {
          $btn.data('loading', false).prop('disabled', false).html(originalHtml);
        });
    },

    reloadAfterSuccess($btn, rowHtml) {
      $btn.html('<span class="dashicons dashicons-yes-alt"></span>');
      setTimeout(() => {
        if (rowHtml) {
          this.updateRow($btn.data('order-id'), rowHtml);
        } else if (typeof AndreaniTableLoader !== 'undefined' && AndreaniTableLoader.loadTable) {
          AndreaniTableLoader.loadTable();
        } else {
          location.reload();
        }
      }, 500);
    },

    updateRow(orderId, rowHtml) {
      const $row = $(`tr[data-order-id="${orderId}"]`);
      if ($row.length && rowHtml) {
        $row.replaceWith(rowHtml);
        this.bindCopyEvents();
      }
    },

    downloadFile(data, filename, type) {
      try {
        let blob;
        if (type === 'pdf') {
          const binary = atob(data.replace(/^data:application\/pdf;base64,/, ''));
          const bytes = new Uint8Array(binary.length);
          for (let i = 0; i < binary.length; i++) bytes[i] = binary.charCodeAt(i);
          blob = new Blob([bytes], { type: 'application/pdf' });
          filename = (filename || 'etiqueta.pdf').replace(/[^a-zA-Z0-9_.-]/g, '_');
        } else {
          blob = new Blob([data], { type: 'text/csv;charset=utf-8;' });
          filename = filename || 'andreani-envios.csv';
        }

        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = filename;
        document.body.appendChild(a);
        a.click();
        setTimeout(() => { URL.revokeObjectURL(url); a.remove(); }, 500);
      } catch (e) {
        console.error('Andreani: Download error', e);
      }
    },

    showNotice($el, message, type) {
      const $container = $el.closest('.andreani-metabox, .andreani-shipments-wrap, .woocommerce-column--andreani, .andreani-modal__body');

      if (!$container.length && typeof AndreaniAdmin !== 'undefined') {
        AndreaniAdmin.showNotice(message, type);
        return;
      }

      $container.find('.andreani-temp-notice').remove();
      const $notice = $(`<div class="notice notice-${type || 'info'} andreani-temp-notice is-dismissible"><p>${escapeHtml(message)}</p></div>`);
      $notice.append($('<button type="button" class="notice-dismiss">').on('click', () => $notice.fadeOut(function() { $(this).remove(); })));
      $container.prepend($notice);
      setTimeout(() => $notice.fadeOut(function() { $(this).remove(); }), 5000);
    },

    escapeHtml: escapeHtml,

    t(key) {
      return this.config.i18n?.[key] || key;
    }
  };

  /* ========================================
   * INITIALIZATION
   * ======================================== */
  $(function() {
    AndreaniAdmin.init();
    AndreaniShipments.init();
    AndreaniTableLoader.init();
  });

  window.AndreaniAdmin = AndreaniAdmin;
  window.AndreaniShipments = AndreaniShipments;
  window.AndreaniTableLoader = AndreaniTableLoader;
})(jQuery);
