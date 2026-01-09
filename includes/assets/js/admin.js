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
      this.initCredentialEdit();
      this.initEnvioGratisToggle();
      this.initRefreshContratos();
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
        '<button type="button" class="andreani-cancel-edit">' +
          '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M19 6.41L17.59 5 12 10.59 6.41 5 5 6.41 10.59 12 5 17.59 6.41 19 12 13.41 17.59 19 19 17.59 13.41 12z"/></svg>' +
          "Cancelar" +
          "</button>"
      );

      $credentialField.after($cancelBtn);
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

    initEnvioGratisToggle() {
      const $envioGratisCheckbox = $('input[id*="envio_gratis"]').not('[id*="monto_minimo"]');
      const $montoMinimoInput = $('input[id*="envio_gratis_monto_minimo"]');
      const $montoMinimoRow = $montoMinimoInput.closest('tr');

      if ($envioGratisCheckbox.length === 0 || $montoMinimoInput.length === 0) return;

      // Ocultar la fila original
      $montoMinimoRow.hide();

      // Crear el contenedor inline debajo del checkbox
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

      // Clonar el input y configurarlo
      const $newInput = $montoMinimoInput.clone();
      $newInput.css({
        'width': '120px',
        'margin': '0'
      });

      // Sincronizar valores entre inputs
      $newInput.on('input', function() {
        $montoMinimoInput.val($(this).val());
      });

      $inlineWrapper.append($label).append($newInput);
      $container.append($inlineWrapper);

      // Estado inicial
      if (!$envioGratisCheckbox.is(':checked')) {
        $inlineWrapper.hide();
      }

      // Escuchar cambios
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
      // Solo validar si estamos en la página de configuración de Andreani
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
