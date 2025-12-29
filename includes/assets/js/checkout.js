/**
 * Andreani Checkout Handler
 */
(function ($) {
  "use strict";

  const AndreaniCheckout = {
    loadedPostcodes: {},
    isLoading: false,

    init() {
      this.bindEvents();
      this.setupPostcodeValidation();

      // Verificar inmediatamente al cargar y también con delay para asegurar que el DOM esté listo
      this.checkSucursalesVisibility();
      setTimeout(() => this.checkSucursalesVisibility(), 500);
      setTimeout(() => this.checkSucursalesVisibility(), 1000);
    },

    bindEvents() {
      $(document).on("change", 'input[name="shipping_method[0]"]', () => {
        setTimeout(() => this.checkSucursalesVisibility(), 200);
      });

      $(document).on(
        "change blur",
        "#billing_postcode, #shipping_postcode",
        () => {
          setTimeout(() => this.checkSucursalesVisibility(), 200);
        }
      );

      $(document).on("change", "#ship-to-different-address-checkbox", () => {
        setTimeout(() => this.checkSucursalesVisibility(), 300);
      });

      $(document.body).on("updated_checkout", () => {
        setTimeout(() => this.checkSucursalesVisibility(), 200);
        setTimeout(() => this.checkSucursalesVisibility(), 500);
        this.bindCheckoutValidation();
      });

      $(document).on("click focus", "#sucursales_andreani", () => {
        this.loadSucursalesOnDemand();
      });

      $(document).on("change", "#sucursales_andreani", () => {
        this.clearErrors();
      });

      $("form.checkout").on("checkout_place_order.andreani", () => {
        return this.validateSucursalUX();
      });
    },

    needsSucursales() {
      const checkedMethod =
        $('input[name="shipping_method[0]"]:checked').val() || "";
      if (checkedMethod && checkedMethod.toLowerCase().includes("sucursal")) {
        return true;
      }

      const availableMethods = $('input[name="shipping_method[0]"]');
      if (availableMethods.length === 1) {
        const singleMethod = availableMethods.val() || "";
        return singleMethod.toLowerCase().includes("sucursal");
      }

      return false;
    },

    getCurrentPostcode() {
      const shipToDifferent = $("#ship-to-different-address-checkbox").is(
        ":checked"
      );
      if (shipToDifferent) {
        return $("#shipping_postcode").val() || "";
      }
      return $("#billing_postcode").val() || "";
    },

    checkSucursalesVisibility() {
      const needsSucursales = this.needsSucursales();
      const $row = $(".andreani-sucursales-row");
      const $select = $("#sucursales_andreani");

      if (!needsSucursales) {
        $row.hide();
        return;
      }

      $row.show();

      const postcode = this.getCurrentPostcode();

      if (!postcode || postcode.length < 4) {
        this.showMessage("Ingrese un código postal");
        return;
      }

      if (postcode && postcode.length >= 4) {
        const currentCacheKey = Object.keys(this.loadedPostcodes)[0];
        if (currentCacheKey && currentCacheKey !== postcode) {
          this.loadedPostcodes = {};
        }

        this.showMessage("Seleccione una sucursal");
      }
    },

    loadSucursalesOnDemand() {
      if (this.isLoading) return;

      const postcode = this.getCurrentPostcode();

      if (!postcode || postcode.length < 4) {
        this.showMessage("Ingrese un código postal válido");
        return;
      }

      if (this.loadedPostcodes[postcode]) {
        return;
      }

      const $select = $("#sucursales_andreani");
      const optionsCount = $select.find("option").length;

      if (optionsCount <= 1) {
        this.loadSucursales(postcode);
      }
    },

    loadSucursales(postcode) {
      if (this.isLoading) return;

      this.isLoading = true;
      const $select = $("#sucursales_andreani");

      this.showMessage("Cargando sucursales...");
      $select.prop("disabled", true);

      $.ajax({
        url: wc_checkout_params.ajax_url,
        type: "POST",
        data: {
          action: "andreani_get_sucursales",
          postcode: postcode,
          nonce: wc_checkout_params.update_order_review_nonce,
        },
        success: (response) => {
          if (response.success && response.data.options) {
            $select.empty();

            $select.append(
              '<option value="0">Seleccione una sucursal</option>'
            );

            $.each(response.data.options, (value, text) => {
              if (value !== "0") {
                $select.append($("<option>", { value: value, text: text }));
              }
            });

            this.loadedPostcodes[postcode] = true;
          } else {
            this.showMessage("No hay sucursales disponibles");
          }
        },
        error: () => {
          this.showMessage("Error al cargar sucursales");
        },
        complete: () => {
          setTimeout(() => {
            $select.prop("disabled", false);
            this.isLoading = false;
          }, 100);
        },
      });
    },

    showMessage(message) {
      const $select = $("#sucursales_andreani");
      $select.empty().append(`<option value="0">${message}</option>`);
    },

    validateSucursalUX() {
      if (!this.needsSucursales()) {
        this.clearErrors();
        return true;
      }

      const selectedValue = $("#sucursales_andreani").val();

      if (!selectedValue || selectedValue === "0") {
        this.showError("Por favor seleccione una sucursal para el envío.");
        
        $("html, body").animate({
          scrollTop: $("#sucursales_andreani").offset().top - 100
        }, 400);
        
        return false;
      }

      this.clearErrors();
      return true;
    },

    showError(message) {
      const $select = $("#sucursales_andreani");
      const $field = $(".andreani-sucursales-row");

      $select.addClass("woocommerce-invalid");
      $field.addClass("woocommerce-invalid");

      if ($field.find(".error-message").length === 0) {
        $field
          .find("td")
          .append(
            `<div class="error-message" style="color: #e2401c; font-size: 0.875em; margin-top: 5px;">${message}</div>`
          );
      }

      $("html, body").animate(
        {
          scrollTop: $select.offset().top - 100,
        },
        300
      );

      $select.focus();
    },

    clearErrors() {
      const $select = $("#sucursales_andreani");
      const $field = $(".andreani-sucursales-row");

      $select.removeClass("woocommerce-invalid");
      $field.removeClass("woocommerce-invalid");
      $field.find(".error-message").remove();
    },

    setupPostcodeValidation() {
      $("#billing_postcode, #shipping_postcode").attr("maxlength", 4);

      $(document).on(
        "keypress",
        "#billing_postcode, #shipping_postcode",
        (e) => {
          const allowedKeys = [8, 9, 27, 13, 46];
          const isNumber = e.which >= 48 && e.which <= 57;

          if (
            allowedKeys.includes(e.which) ||
            (e.ctrlKey && [65, 67, 86, 88].includes(e.which))
          ) {
            return;
          }

          if (!isNumber) {
            e.preventDefault();
          }
        }
      );
    },
  };

  $(document).ready(() => {
    AndreaniCheckout.init();
  });

  window.AndreaniCheckout = AndreaniCheckout;
})(jQuery);
