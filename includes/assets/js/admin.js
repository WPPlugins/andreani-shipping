/**
 * Andreani Admin JavaScript
 * Maneja la funcionalidad del área de administración
 */
(function ($) {
  "use strict";

  const AndreaniAdmin = {
    init() {
      this.bindEvents();
    },

    bindEvents() {
      $(document).on("change", 'select[id*="tipo_cliente"]', function () {
        AndreaniAdmin.clearCredentialField();
      });

      $(document).on("submit", "form", function (e) {
        return AndreaniAdmin.validateForm(e);
      });
    },

    clearCredentialField() {
      const $credentialField = $('input[id*="hash_andreani"]');

      if ($credentialField.length > 0) {
        $credentialField.val("");
      }
    },

    validateForm(e) {
      const $activoField = $('input[id*="activo"]');
      if ($activoField.length === 0) {
        return true;
      }

      const isAndreaniActive = $activoField.is(":checked");

      if (!isAndreaniActive) {
        return true;
      }

      let hasErrors = false;
      const errors = [];

      const $cpOrigenField = $('input[id*="cp_origen"]');
      if ($cpOrigenField.length > 0 && !$cpOrigenField.val().trim()) {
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
