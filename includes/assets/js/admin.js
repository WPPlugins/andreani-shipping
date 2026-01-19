/**
 * Andreani Admin JavaScript
 * Maneja la funcionalidad del área de administración
 */
(function ($) {
  "use strict";

  const AndreaniAdmin = {
    originalCredential: "",

    init() {
      this.bindEvents();
      this.addTooltipSpacing();
      this.initCollapsibleCards();
      this.initCredentialVisibility();
      this.initCredentialEdit();
      this.initRefreshContratos();
      this.initConfigPorModo();
      this.initEmailToggle();
      this.initCotizadorConfig();
    },

    initEmailToggle() {
      const $toggle = $('.andreani-email-toggle');
      if ($toggle.length === 0) return;

      $toggle.on('click', function(e) {
        e.preventDefault();
        const $btn = $(this);
        const $value = $btn.siblings('.andreani-email-field__value');
        const isVisible = $btn.hasClass('andreani-email-toggle--visible');

        if (isVisible) {
          $value.text($value.data('masked'));
          $btn.removeClass('andreani-email-toggle--visible');
        } else {
          $value.text($value.data('email'));
          $btn.addClass('andreani-email-toggle--visible');
        }
      });
    },

    initCotizadorConfig() {
      const $checkbox = $('.andreani-cotizador-enabled');
      if ($checkbox.length === 0) return;

      const $config = $checkbox.closest('.andreani-cotizador-config');
      const $optionsSection = $config.find('.andreani-cotizador-config__options');
      const $modoSelect = $config.find('.andreani-cotizador-modo');
      const $posicionRow = $config.find('.andreani-cotizador-config__posicion');
      const $shortcodeInfo = $config.find('.andreani-cotizador-config__shortcode');

      $checkbox.on('change', function() {
        if ($(this).is(':checked')) {
          $optionsSection.removeClass('andreani-hidden');
        } else {
          $optionsSection.addClass('andreani-hidden');
        }
      });

      $modoSelect.on('change', function() {
        const modo = $(this).val();

        if (modo === 'auto') {
          $posicionRow.removeClass('andreani-hidden');
          $shortcodeInfo.addClass('andreani-hidden');
        } else {
          $posicionRow.addClass('andreani-hidden');
          $shortcodeInfo.removeClass('andreani-hidden');
        }
      });
    },

    initCollapsibleCards() {
      const $cards = $('.andreani-settings-card--collapsible');
      if ($cards.length === 0) return;

      $cards.each(function() {
        const $card = $(this);
        const $header = $card.find('.andreani-settings-card__header');

        $header.on('click', function(e) {
          if ($(e.target).closest('.andreani-refresh-contratos, .andreani-badge, input, button:not(.andreani-settings-card__toggle)').length) {
            return;
          }
          AndreaniAdmin.toggleCard($card);
        });
      });
    },

    toggleCard($card) {
      const isCollapsed = $card.hasClass('andreani-settings-card--collapsed');

      if (isCollapsed) {
        $card.removeClass('andreani-settings-card--collapsed').addClass('andreani-settings-card--expanded');
      } else {
        $card.removeClass('andreani-settings-card--expanded').addClass('andreani-settings-card--collapsed');
      }
    },

    initCredentialVisibility() {
      const $credentialField = $('input[id*="hash_andreani"]');
      if ($credentialField.length === 0) return;

      const $parent = $credentialField.parent();
      const $wrapper = $('<div class="andreani-credential-wrapper"></div>');

      $credentialField.wrap($wrapper);

      $credentialField.attr('type', 'password');

      const $toggleBtn = $(
        '<button type="button" class="andreani-credential-toggle" title="Mostrar/ocultar credencial">' +
          '<svg class="eye-closed" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M12 7c2.76 0 5 2.24 5 5 0 .65-.13 1.26-.36 1.83l2.92 2.92c1.51-1.26 2.7-2.89 3.43-4.75-1.73-4.39-6-7.5-11-7.5-1.4 0-2.74.25-3.98.7l2.16 2.16C10.74 7.13 11.35 7 12 7zM2 4.27l2.28 2.28.46.46C3.08 8.3 1.78 10.02 1 12c1.73 4.39 6 7.5 11 7.5 1.55 0 3.03-.3 4.38-.84l.42.42L19.73 22 21 20.73 3.27 3 2 4.27zM7.53 9.8l1.55 1.55c-.05.21-.08.43-.08.65 0 1.66 1.34 3 3 3 .22 0 .44-.03.65-.08l1.55 1.55c-.67.33-1.41.53-2.2.53-2.76 0-5-2.24-5-5 0-.79.2-1.53.53-2.2zm4.31-.78l3.15 3.15.02-.16c0-1.66-1.34-3-3-3l-.17.01z"/></svg>' +
          '<svg class="eye-open" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M12 4.5C7 4.5 2.73 7.61 1 12c1.73 4.39 6 7.5 11 7.5s9.27-3.11 11-7.5c-1.73-4.39-6-7.5-11-7.5zM12 17c-2.76 0-5-2.24-5-5s2.24-5 5-5 5 2.24 5 5-2.24 5-5 5zm0-8c-1.66 0-3 1.34-3 3s1.34 3 3 3 3-1.34 3-3-1.34-3-3-3z"/></svg>' +
        '</button>'
      );

      $credentialField.after($toggleBtn);

      $toggleBtn.on('click', function(e) {
        e.preventDefault();
        e.stopPropagation();
        const $btn = $(this);
        const $input = $btn.siblings('input');
        const isVisible = $btn.hasClass('andreani-credential-toggle--visible');

        if (isVisible) {
          $input.attr('type', 'password');
          $btn.removeClass('andreani-credential-toggle--visible');
        } else {
          $input.attr('type', 'text');
          $btn.addClass('andreani-credential-toggle--visible');
        }
      });
    },

    addTooltipSpacing() {
      $(".andreani-settings-card .woocommerce-help-tip").each(function () {
        $(this).css("margin-right", "12px");
      });
    },

    initCredentialEdit() {
      const $credentialField = $('input[id*="hash_andreani"]');
      if ($credentialField.length === 0) return;

      this.originalCredential = $credentialField.val();

      const $cancelBtn = $(
        '<button type="button" class="andreani-cancel-edit">Cancelar</button>'
      );

      const $wrapper = $credentialField.closest('.andreani-credential-wrapper');
      if ($wrapper.length) {
        $wrapper.after($cancelBtn);
      } else {
        $credentialField.after($cancelBtn);
      }
      $cancelBtn.hide();
    },

    initRefreshContratos() {
      const $refreshBtn = $('.andreani-refresh-contratos');
      if ($refreshBtn.length === 0) return;

      $refreshBtn.on('click', function(e) {
        e.preventDefault();
        const $btn = $(this);
        const nonce = $btn.data('nonce');
        const originalText = $btn.html();

        $btn.prop('disabled', true).addClass('andreani-refresh-contratos--loading');
        $btn.html('<svg class="andreani-spinner" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M17.65 6.35C16.2 4.9 14.21 4 12 4c-4.42 0-7.99 3.58-7.99 8s3.57 8 7.99 8c3.73 0 6.84-2.55 7.73-6h-2.08c-.82 2.33-3.04 4-5.65 4-3.31 0-6-2.69-6-6s2.69-6 6-6c1.66 0 3.14.69 4.22 1.78L13 11h7V4l-2.35 2.35z"/></svg> Actualizando...');

        $.ajax({
          url: ajaxurl,
          type: 'POST',
          data: {
            action: 'andreani_refresh_contratos',
            nonce: nonce
          },
          success: function(response) {
            if (response.success) {
              AndreaniAdmin.showNotice(response.data.message, 'success');
              setTimeout(() => location.reload(), 1000);
            } else {
              AndreaniAdmin.showNotice(response.data.message || 'Error al actualizar contratos.', 'error');
              $btn.prop('disabled', false).removeClass('andreani-refresh-contratos--loading');
              $btn.html(originalText);
            }
          },
          error: function() {
            AndreaniAdmin.showNotice('Error de conexión. Intenta nuevamente.', 'error');
            $btn.prop('disabled', false).removeClass('andreani-refresh-contratos--loading');
            $btn.html(originalText);
          }
        });
      });
    },

    initConfigPorModo() {
      const $cards = $('.andreani-modo-card');
      const $hiddenField = $('input[id*="config_por_modo"]');

      if ($cards.length === 0 || $hiddenField.length === 0) return;

      const self = this;

      const syncConfig = () => {
        const config = {};

        $cards.each(function() {
          const $card = $(this);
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

        $hiddenField.val(JSON.stringify(config));
      };

      $cards.on('click', '.andreani-modo-card__header', function(e) {
        if ($(e.target).closest('.andreani-modo-card__toggle').length) return;

        const $card = $(this).closest('.andreani-modo-card');
        $card.toggleClass('andreani-modo-card--collapsed andreani-modo-card--expanded');
      });

      $cards.on('change', '.andreani-modo-enabled', function() {
        const $card = $(this).closest('.andreani-modo-card');
        const $settingsCard = $card.closest('.andreani-settings-card');

        if ($(this).is(':checked')) {
          $card.removeClass('andreani-modo-card--disabled');
        } else {
          $card.addClass('andreani-modo-card--disabled');
        }

        self.updateModoStats($settingsCard);
        syncConfig();
      });

      $cards.on('change', '.andreani-modo-costo-enabled', function() {
        const $card = $(this).closest('.andreani-modo-card');
        const $costoField = $card.find('.andreani-modo-card__field--costo');

        if ($(this).is(':checked')) {
          $costoField.removeClass('andreani-hidden');
        } else {
          $costoField.addClass('andreani-hidden');
        }

        syncConfig();
      });

      $cards.on('change', '.andreani-modo-gratis', function() {
        const $card = $(this).closest('.andreani-modo-card');
        const $montoField = $card.find('.andreani-modo-card__field--monto');

        if ($(this).is(':checked')) {
          $montoField.removeClass('andreani-hidden');
        } else {
          $montoField.addClass('andreani-hidden');
        }

        syncConfig();
      });

      $cards.on('input change', '.andreani-modo-costo, .andreani-modo-monto, .andreani-modo-motivo', syncConfig);
    },

    updateModoStats($card) {
      const $modoCards = $card.find('.andreani-modo-card');
      const total = $modoCards.length;
      const enabled = $modoCards.find('.andreani-modo-enabled:checked').length;

      const $stats = $card.find('.andreani-contratos-stats');
      $stats.find('.andreani-contratos-stats__count').text(enabled + '/' + total);
    },

    bindEvents() {
      $(document).on("submit", "form", function (e) {
        return AndreaniAdmin.validateForm(e);
      });

      $(document).on("input", 'input[id*="hash_andreani"]', function () {
        const currentVal = $(this).val();
        const hasChanged = currentVal !== AndreaniAdmin.originalCredential;

        $(".andreani-cancel-edit").toggle(hasChanged);
        $(".andreani-cliente-info").toggleClass("andreani-cliente-info--hidden", hasChanged);
        $(".andreani-settings-card--contratos").toggleClass("andreani-settings-card--hidden", hasChanged);
      });

      $(document).on("click", ".andreani-cancel-edit", function (e) {
        e.preventDefault();
        AndreaniAdmin.cancelCredentialEdit();
      });
    },

    cancelCredentialEdit() {
      const $credentialField = $('input[id*="hash_andreani"]');
      $credentialField.val(this.originalCredential);
      $(".andreani-cancel-edit").hide();
      $(".andreani-cliente-info").removeClass("andreani-cliente-info--hidden");
      $(".andreani-settings-card--contratos").removeClass("andreani-settings-card--hidden");
      $credentialField.blur();
    },

    validateForm(e) {
      const $cpOrigenField = $('input[id*="cp_origen"]');
      if ($cpOrigenField.length === 0) {
        return true;
      }

      let hasErrors = false;
      const errors = [];

      if (!$cpOrigenField.val().trim()) {
        hasErrors = true;
        errors.push('El campo "Código Postal Origen" es obligatorio.');
        this.highlightField($cpOrigenField);
      }

      const $credentialField = $('input[id*="hash_andreani"]');
      if ($credentialField.length > 0 && !$credentialField.val().trim()) {
        hasErrors = true;
        errors.push('El campo "Credencial ID" es obligatorio.');
        this.highlightField($credentialField);
      }

      if (hasErrors) {
        e.preventDefault();
        this.showNotice(
          "Por favor complete los siguientes campos obligatorios:<br>• " +
            errors.join("<br>• "),
          "error"
        );

        const $firstErrorField = $(".andreani-field-error").first();
        if ($firstErrorField.length > 0) {
          $("html, body").animate(
            {
              scrollTop: $firstErrorField.offset().top - 100,
            },
            500
          );
        }

        return false;
      }

      return true;
    },

    highlightField($field) {
      $field.addClass("andreani-field-error");
      $field.css({
        "border-color": "#dc3232",
        "box-shadow": "0 0 2px rgba(220, 50, 50, 0.8)",
      });

      $field.one("focus", function () {
        $(this).removeClass("andreani-field-error");
        $(this).css({
          "border-color": "",
          "box-shadow": "",
        });
      });
    },

    showNotice(message, type = "info") {
      $(".andreani-admin-notice").remove();

      const noticeClass = `notice notice-${type} is-dismissible andreani-admin-notice`;
      const noticeHtml = `
        <div class="${noticeClass}">
          <p>${message}</p>
          <button type="button" class="notice-dismiss">
            <span class="screen-reader-text">Descartar este aviso.</span>
          </button>
        </div>
      `;

      const $settingsTable = $("table.form-table").first();

      if ($settingsTable.length > 0) {
        $settingsTable.before(noticeHtml);
      } else {
        $("form").first().prepend(noticeHtml);
      }

      $(".andreani-admin-notice .notice-dismiss").on("click", function () {
        $(this).closest(".andreani-admin-notice").remove();
      });

      if (type !== "error") {
        setTimeout(() => {
          $(".andreani-admin-notice").fadeOut(400, function () {
            $(this).remove();
          });
        }, 5000);
      }
    },
  };

  $(document).ready(() => {
    AndreaniAdmin.init();
  });

  window.AndreaniAdmin = AndreaniAdmin;
})(jQuery);

/**
 * Andreani Shipments & Order Admin
 * Maneja la funcionalidad de envios y pedidos
 */
(function($) {
  'use strict';

  const AndreaniShipments = {
    config: window.andreani_admin || {},

    init: function() {
      this.bindRetryButtons();
      this.bindDownloadButtons();
      this.bindCopyNumbers();
    },

    bindRetryButtons: function() {
      $(document).on('click', '.andreani-retry:not([disabled])', function(e) {
        e.preventDefault();
        const $btn = $(this);

        if ($btn.data('loading')) return;

        AndreaniShipments.handleAjaxAction($btn, {
          action: $btn.data('action') || 'andreani_retry_order',
          nonce: $btn.data('nonce') || AndreaniShipments.config.nonce_retry,
          loadingText: AndreaniShipments.config.i18n?.retry_loading || 'Reintentando...',
          successMessage: AndreaniShipments.config.i18n?.retry_success || 'Envio reintentado correctamente.',
          errorMessage: AndreaniShipments.config.i18n?.retry_error || 'Error al reintentar.',
          onSuccess: function() {
            $btn.html('<span class="dashicons dashicons-yes-alt"></span>');
            setTimeout(function() {
              location.reload();
            }, 800);
          }
        });
      });
    },

    bindDownloadButtons: function() {
      $(document).on('click', '.andreani-download-label:not([disabled])', function(e) {
        e.preventDefault();
        const $btn = $(this);

        if ($btn.data('loading')) return;

        AndreaniShipments.handleAjaxAction($btn, {
          action: $btn.data('action') || 'andreani_get_etiqueta',
          nonce: $btn.data('nonce') || AndreaniShipments.config.nonce_etiqueta,
          loadingText: AndreaniShipments.config.i18n?.label_loading || 'Generando...',
          successMessage: AndreaniShipments.config.i18n?.label_success || 'Etiqueta descargada.',
          errorMessage: AndreaniShipments.config.i18n?.label_error || 'Error al obtener etiqueta.',
          onSuccess: function(response) {
            if (response.data && response.data.pdf) {
              AndreaniShipments.downloadPdf(response.data.pdf, response.data.filename);
            }
          }
        });
      });
    },

    bindCopyNumbers: function() {
      $(document).on('click', '.andreani-copy-number, .andreani-tracking-copy', function() {
        const $el = $(this);
        const text = $el.data('tracking') || $el.data('copy-text') || $el.text().trim();

        if (!text) return;

        AndreaniShipments.copyToClipboard(text).then(function() {
          AndreaniShipments.showCopySuccess($el);
        });
      });
    },

    handleAjaxAction: function($btn, options) {
      const orderId = $btn.data('order-id');
      const ajaxUrl = $btn.data('ajax-url') || AndreaniShipments.config.ajax_url || window.ajaxurl;

      if (!orderId || !ajaxUrl) {
        console.error('Andreani: Missing order ID or AJAX URL');
        return;
      }

      const originalHtml = $btn.html();
      $btn.data('loading', true);
      $btn.prop('disabled', true);
      $btn.html('<span class="dashicons dashicons-update-alt andreani-spin"></span>');
      $btn.attr('title', options.loadingText);

      $.ajax({
        url: ajaxUrl,
        type: 'POST',
        data: {
          action: options.action,
          nonce: options.nonce,
          order_id: orderId
        },
        success: function(response) {
          if (response.success) {
            AndreaniShipments.showNotice($btn, response.data?.message || options.successMessage, 'success');
            if (options.onSuccess) {
              options.onSuccess(response);
            }
            $btn.html(originalHtml);
            $btn.prop('disabled', false);
          } else {
            const msg = response.data?.message || options.errorMessage;
            const type = response.data?.type || 'error';
            AndreaniShipments.showNotice($btn, msg, type);
            $btn.html(originalHtml);
            $btn.prop('disabled', false);
          }
          $btn.data('loading', false);
        },
        error: function() {
          AndreaniShipments.showNotice($btn, AndreaniShipments.config.i18n?.network_error || 'Error de red.', 'error');
          $btn.html(originalHtml);
          $btn.prop('disabled', false);
          $btn.data('loading', false);
        }
      });
    },

    downloadPdf: function(base64, filename) {
      try {
        const byteCharacters = atob(base64.replace(/^data:application\/pdf;base64,/, ''));
        const byteNumbers = new Array(byteCharacters.length);

        for (let i = 0; i < byteCharacters.length; i++) {
          byteNumbers[i] = byteCharacters.charCodeAt(i);
        }

        const byteArray = new Uint8Array(byteNumbers);
        const blob = new Blob([byteArray], { type: 'application/pdf' });
        const url = URL.createObjectURL(blob);

        const a = document.createElement('a');
        a.href = url;
        a.download = (filename || 'etiqueta.pdf').replace(/[^a-zA-Z0-9_.-]/g, '_');
        document.body.appendChild(a);
        a.click();

        setTimeout(function() {
          URL.revokeObjectURL(url);
          a.remove();
        }, 500);
      } catch (err) {
        console.error('Andreani: Error downloading PDF', err);
      }
    },

    copyToClipboard: function(text) {
      return new Promise(function(resolve, reject) {
        if (navigator.clipboard && window.isSecureContext) {
          navigator.clipboard.writeText(text).then(resolve).catch(function() {
            AndreaniShipments.fallbackCopy(text) ? resolve() : reject();
          });
        } else {
          AndreaniShipments.fallbackCopy(text) ? resolve() : reject();
        }
      });
    },

    fallbackCopy: function(text) {
      try {
        const textarea = document.createElement('textarea');
        textarea.value = text;
        textarea.style.cssText = 'position:fixed;left:-9999px;top:-9999px';
        document.body.appendChild(textarea);
        textarea.focus();
        textarea.select();
        const result = document.execCommand('copy');
        textarea.remove();
        return result;
      } catch (err) {
        return false;
      }
    },

    showCopySuccess: function($el) {
      $el.addClass('copied');

      setTimeout(function() {
        $el.removeClass('copied');
      }, 1500);
    },

    showNotice: function($el, message, type) {
      const $container = $el.closest('.andreani-metabox, .andreani-shipments-wrap, .woocommerce-column--andreani');

      if ($container.length === 0) {
        if (typeof AndreaniAdmin !== 'undefined' && AndreaniAdmin.showNotice) {
          AndreaniAdmin.showNotice(message, type);
          return;
        }
      }

      $container.find('.andreani-temp-notice').remove();

      const $notice = $('<div class="notice andreani-temp-notice is-dismissible"></div>')
        .addClass('notice-' + (type || 'info'))
        .html('<p>' + this.escapeHtml(message) + '</p>');

      const $dismiss = $('<button type="button" class="notice-dismiss"></button>')
        .on('click', function() {
          $notice.fadeOut(function() { $(this).remove(); });
        });

      $notice.append($dismiss);
      $container.prepend($notice);

      setTimeout(function() {
        $notice.fadeOut(function() { $(this).remove(); });
      }, 5000);
    },

    escapeHtml: function(str) {
      const div = document.createElement('div');
      div.textContent = str;
      return div.innerHTML;
    }
  };

  if ($('#andreani-spin-style').length === 0) {
    $('<style id="andreani-spin-style">')
      .text('.andreani-spin { animation: andreani-icon-spin 1s linear infinite; } @keyframes andreani-icon-spin { from { transform: rotate(0deg); } to { transform: rotate(360deg); } }')
      .appendTo('head');
  }

  $(document).ready(function() {
    AndreaniShipments.init();
  });

  window.AndreaniShipments = AndreaniShipments;
})(jQuery);
