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

    bindEvents() {
      $(document).on("submit", "form", function (e) {
        return AndreaniAdmin.validateForm(e);
      });

      $(document).on("input", 'input[id*="hash_andreani"]', function () {
        const currentVal = $(this).val();
        const hasChanged = currentVal !== AndreaniAdmin.originalCredential;

        $(".andreani-cancel-edit").toggle(hasChanged);
        $(".andreani-badge").toggleClass("andreani-badge--hidden", hasChanged);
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
