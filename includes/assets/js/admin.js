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
      this.initEnvioGratisToggle();
      this.initRefreshContratos();
      this.initContratosToggle();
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

    initContratosToggle() {
      const $checkboxes = $('.andreani-contrato-checkbox');
      const $hiddenField = $('input[id*="contratos_deshabilitados"]');

      if ($checkboxes.length === 0 || $hiddenField.length === 0) return;

      $checkboxes.on('change', function() {
        const $checkbox = $(this);
        const $item = $checkbox.closest('.andreani-contrato-item');
        const $card = $checkbox.closest('.andreani-settings-card');

        if ($checkbox.is(':checked')) {
          $item.removeClass('andreani-contrato-item--disabled');
        } else {
          $item.addClass('andreani-contrato-item--disabled');
        }

        AndreaniAdmin.updateContratosDeshabilitados();
        AndreaniAdmin.updateContratosStats($card);
      });
    },

    updateContratosStats($card) {
      const $checkboxes = $card.find('.andreani-contrato-checkbox');
      const total = $checkboxes.length;
      const enabled = $checkboxes.filter(':checked').length;

      const $stats = $card.find('.andreani-contratos-stats');
      $stats.find('.andreani-contratos-stats__count').text(enabled + '/' + total);
    },

    updateContratosDeshabilitados() {
      const $hiddenField = $('input[id*="contratos_deshabilitados"]');
      const deshabilitados = [];

      $('.andreani-contrato-checkbox').each(function() {
        if (!$(this).is(':checked')) {
          deshabilitados.push($(this).data('contrato'));
        }
      });

      $hiddenField.val(deshabilitados.join(','));
    },

    initEnvioGratisToggle() {
      const $envioGratisCheckbox = $('input[id*="envio_gratis"]').not('[id*="monto_minimo"]');
      const $montoMinimoInput = $('input[id*="envio_gratis_monto_minimo"]');
      const $montoMinimoRow = $montoMinimoInput.closest('tr');

      if ($envioGratisCheckbox.length === 0 || $montoMinimoInput.length === 0) return;

      $montoMinimoRow.hide();

      const $checkboxLabel = $envioGratisCheckbox.closest('label');
      const $fieldset = $checkboxLabel.closest('fieldset');
      const $container = $fieldset.length > 0 ? $fieldset : $checkboxLabel.parent();

      const $inlineWrapper = $('<div class="andreani-monto-minimo-wrapper"></div>');
      $inlineWrapper.css({
        'margin-top': '10px',
        'padding-left': '24px',
        'display': 'flex',
        'align-items': 'center',
        'gap': '8px'
      });

      const $label = $('<label></label>').css({
        'font-weight': 'normal',
        'color': '#50575e',
        'white-space': 'nowrap'
      }).text('Aplicar solo en compras mayores a $');

      const $newInput = $montoMinimoInput.clone();
      $newInput.css({
        'width': '120px',
        'margin': '0'
      });

      $newInput.on('input', function() {
        $montoMinimoInput.val($(this).val());
      });

      $inlineWrapper.append($label).append($newInput);
      $container.append($inlineWrapper);

      if (!$envioGratisCheckbox.is(':checked')) {
        $inlineWrapper.hide();
      }

      $envioGratisCheckbox.on('change', () => {
        if ($envioGratisCheckbox.is(':checked')) {
          $inlineWrapper.slideDown(200);
        } else {
          $inlineWrapper.slideUp(200);
        }
      });
    },

    bindEvents() {
      $(document).on("submit", "form", function (e) {
        return AndreaniAdmin.validateForm(e);
      });

      $(document).on("input", 'input[id*="hash_andreani"]', function () {
        const currentVal = $(this).val();
        const hasChanged = currentVal !== AndreaniAdmin.originalCredential;

        $(".andreani-cancel-edit").toggle(hasChanged);
        $(".andreani-badge").toggleClass("andreani-badge--hidden", hasChanged);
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
      $(".andreani-badge").removeClass("andreani-badge--hidden");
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

    /**
     * Bind retry order buttons
     */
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

    /**
     * Bind download label buttons
     */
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

    /**
     * Bind copy to clipboard
     */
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

    /**
     * Handle AJAX action
     */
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

    /**
     * Download PDF from base64
     */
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

    /**
     * Copy text to clipboard
     */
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

    /**
     * Fallback copy method
     */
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

    /**
     * Show copy success feedback
     */
    showCopySuccess: function($el) {
      $el.addClass('copied');

      setTimeout(function() {
        $el.removeClass('copied');
      }, 1500);
    },

    /**
     * Show notice near element
     */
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

    /**
     * Escape HTML
     */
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
