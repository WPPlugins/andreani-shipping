(function ($) {
  "use strict";

  const AndreaniCheckout = {
    loadedPostcodes: {},
    sucursalesDetails: {},
    isLoading: false,
    debounceTimer: null,
    lastPostcode: null,
    savedSucursalCode: null,
    savedSucursalNombre: null,
    savedSucursalDireccion: null,

    debounce(func, wait) {
      return (...args) => {
        clearTimeout(this.debounceTimer);
        this.debounceTimer = setTimeout(() => func.apply(this, args), wait);
      };
    },

    init() {
      this.ensureSyncFields();
      this.bindEvents();
      this.setupPostcodeValidation();
      this.checkSucursalesVisibility();
      this.observeShippingChanges();
      this.updateSucursalDetails();
    },

    ensureSyncFields() {
      const $form = $("form.checkout");
      if ($form.length === 0) return;

      if ($("#sucursales_andreani_sync").length === 0) {
        $form.append(
          '<input type="hidden" name="sucursales_andreani_sync" id="sucursales_andreani_sync" value="">' +
          '<input type="hidden" name="sucursal_nombre_sync" id="sucursal_nombre_sync" value="">' +
          '<input type="hidden" name="sucursal_direccion_sync" id="sucursal_direccion_sync" value="">'
        );
      }
    },

    saveCurrentSelection() {
      const val = $("#sucursales_andreani").val();
      if (val && val !== "0") {
        this.savedSucursalCode = val;
        this.savedSucursalNombre = $("#sucursal_nombre").val() || "";
        this.savedSucursalDireccion = $("#sucursal_direccion").val() || "";
        $("#sucursales_andreani_sync").val(this.savedSucursalCode);
        $("#sucursal_nombre_sync").val(this.savedSucursalNombre);
        $("#sucursal_direccion_sync").val(this.savedSucursalDireccion);
      }
    },

    restoreSavedSelection() {
      if (!this.savedSucursalCode) return;

      const $select = $("#sucursales_andreani");
      const $option = $select.find(`option[value="${this.savedSucursalCode}"]`);
      if ($option.length) {
        $select.val(this.savedSucursalCode);
        this.updateSucursalDetails();
      }
    },

    observeShippingChanges() {
      const shippingContainer = document.querySelector('.woocommerce-shipping-methods, #shipping_method');
      if (shippingContainer && window.MutationObserver) {
        const observer = new MutationObserver(this.debounce(() => {
          this.checkSucursalesVisibility();
          this.preloadSucursalesIfNeeded();
        }, 150));
        observer.observe(shippingContainer, { childList: true, subtree: true });
      }
    },

    bindEvents() {
      const debouncedCheck = this.debounce(() => {
        this.checkSucursalesVisibility();
        this.preloadSucursalesIfNeeded();
      }, 200);

      $(document).on("change", 'input[name="shipping_method[0]"]', debouncedCheck);
      $(document).on("change blur", "#billing_postcode, #shipping_postcode", debouncedCheck);
      $(document).on("change", "#ship-to-different-address-checkbox", debouncedCheck);

      $(document.body).on("update_checkout", () => {
        this.saveCurrentSelection();
      });

      $(document.body).on("updated_checkout", () => {
        this.ensureSyncFields();
        debouncedCheck();
      });

      $(document).on("click focus", "#sucursales_andreani", () => {
        this.loadSucursalesOnDemand();
      });

      $(document).on("change", "#sucursales_andreani", () => {
        this.clearErrors();
        this.updateSucursalDetails();
      });

      $("form.checkout").on("checkout_place_order.andreani", () => {
        return this.validateSucursalUX();
      });
    },

    preloadSucursalesIfNeeded() {
      if (!this.needsSucursales()) return;

      const postcode = this.getCurrentPostcode();
      if (!postcode || postcode.length < 4) return;

      const $select = $("#sucursales_andreani");
      if ($select.length === 0) return;

      const optionsCount = $select.find("option").length;
      if (optionsCount <= 1) {
        delete this.loadedPostcodes[postcode];
        this.sucursalesDetails = {};
      }

      if (postcode === this.lastPostcode && this.loadedPostcodes[postcode]) return;

      this.lastPostcode = postcode;
      this.loadSucursales(postcode);
    },

    isAndreaniSucursalMethod(method) {
      const methodLower = (method || "").toLowerCase();
      return methodLower.includes("andreani") && methodLower.includes("sucursal");
    },

    needsSucursales() {
      const checkedMethod = $('input[name="shipping_method[0]"]:checked').val() || "";
      if (checkedMethod && this.isAndreaniSucursalMethod(checkedMethod)) {
        return true;
      }

      const availableMethods = $('input[name="shipping_method[0]"]');
      if (availableMethods.length === 1) {
        const singleMethod = availableMethods.val() || "";
        return this.isAndreaniSucursalMethod(singleMethod);
      }

      return false;
    },

    getCurrentPostcode() {
      const shipToDifferent = $("#ship-to-different-address-checkbox").is(":checked");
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
        $("#andreani-sucursal-details").hide().empty();
        return;
      }

      $row.show();

      const postcode = this.getCurrentPostcode();

      if (!postcode || postcode.length < 4) {
        this.showMessage("Ingrese un código postal");
        return;
      }

      if (this.lastPostcode && this.lastPostcode !== postcode) {
        this.loadedPostcodes = {};
        this.sucursalesDetails = {};
        this.showMessage("Seleccione una sucursal");
        return;
      }

      const hasOnlyPlaceholder = $select.find("option").length <= 1;
      if (hasOnlyPlaceholder && !this.loadedPostcodes[postcode]) {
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

      const $select = $("#sucursales_andreani");
      if ($select.length === 0) return;

      this.isLoading = true;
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
            $select.append('<option value="0">Seleccione una sucursal</option>');

            $.each(response.data.options, (value, text) => {
              if (value !== "0") {
                $select.append($("<option>", { value: value, text: text }));
              }
            });

            if (response.data.details) {
              this.sucursalesDetails = response.data.details;
            }

            this.loadedPostcodes[postcode] = true;

            if (this.savedSucursalCode) {
              const $savedOption = $select.find(`option[value="${this.savedSucursalCode}"]`);
              if ($savedOption.length) {
                $select.val(this.savedSucursalCode);
              }
            }

            this.updateSucursalDetails();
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
      $("#andreani-sucursal-details").hide().empty();
    },

    validateSucursalUX() {
      if (!this.needsSucursales()) {
        this.clearErrors();
        return true;
      }

      let selectedValue = $("#sucursales_andreani").val();

      if ((!selectedValue || selectedValue === "0") && this.savedSucursalCode) {
        selectedValue = this.savedSucursalCode;
        const $select = $("#sucursales_andreani");
        const $option = $select.find(`option[value="${this.savedSucursalCode}"]`);
        if ($option.length) {
          $select.val(this.savedSucursalCode);
          this.updateSucursalDetails();
        }
      }

      if (!selectedValue || selectedValue === "0") {
        this.showError("Por favor seleccione una sucursal para el envío.");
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

      if ($field.find(".woocommerce-error").length === 0) {
        $field.find("td").append(
          `<div class="woocommerce-error" role="alert">${message}</div>`
        );
      }

      if ($select.length && $select.is(":visible")) {
        $("html, body").animate({
          scrollTop: $select.offset().top - 100,
        }, 300);
        $select.focus();
      }
    },

    clearErrors() {
      const $select = $("#sucursales_andreani");
      const $field = $(".andreani-sucursales-row");

      $select.removeClass("woocommerce-invalid");
      $field.removeClass("woocommerce-invalid");
      $field.find(".woocommerce-error").remove();
    },

    updateSucursalDetails() {
      const $details = $("#andreani-sucursal-details");
      const $select = $("#sucursales_andreani");
      const selectedValue = $select.val();

      if (!selectedValue || selectedValue === "0") {
        $details.hide().empty();
        $("#sucursal_nombre").val("");
        $("#sucursal_direccion").val("");
        return;
      }

      let descripcion = "";
      let direccion = "";

      if (this.sucursalesDetails[selectedValue]) {
        const details = this.sucursalesDetails[selectedValue];
        descripcion = details.descripcion;
        direccion = details.direccion;
      } else {
        const selectedText = $select.find("option:selected").text();
        const parts = selectedText.split(" - ");
        if (parts.length >= 2) {
          descripcion = parts.slice(0, 2).join(" - ");
          direccion = parts.slice(2).join(" - ");
        } else {
          descripcion = selectedText;
        }
      }

      if (!descripcion) {
        $details.hide().empty();
        return;
      }

      $("#sucursal_nombre").val(descripcion);
      $("#sucursal_direccion").val(direccion);

      this.savedSucursalCode = selectedValue;
      this.savedSucursalNombre = descripcion;
      this.savedSucursalDireccion = direccion;
      $("#sucursales_andreani_sync").val(selectedValue);
      $("#sucursal_nombre_sync").val(descripcion);
      $("#sucursal_direccion_sync").val(direccion);

      let html = `<div class="andreani-sucursal-info"><strong>${descripcion}</strong>`;
      if (direccion) {
        html += `<div class="andreani-sucursal-direccion">${direccion}</div>`;
      }
      html += `</div>`;

      $details.html(html).fadeIn(200);
    },

    setupPostcodeValidation() {},
  };

  $(document).ready(() => {
    AndreaniCheckout.init();
  });

  window.AndreaniCheckout = AndreaniCheckout;
})(jQuery);
