/**
 * NowPost Click & Collect — PUDO Checkout Component
 *
 * KnockoutJS UI component that renders the pickup-point selector inside
 * Magento 2 checkout (shippingAdditional). Manages widget lifecycle,
 * handles both flat and nested onSelect payload shapes, and posts the
 * selected pickup data back to the Magento AJAX controller.
 *
 * @category  NowPost
 * @package   NowPost_ClickCollect
 * @author    NowPost
 * @license   Proprietary
 */
define([
  "uiComponent",
  "ko",
  "Magento_Checkout/js/model/quote",
  "Magento_Checkout/js/model/shipping-rate-service",
  "Magento_Checkout/js/model/shipping-service",
  "uiRegistry",
  "jquery",
  "mage/url",
  "Magento_Customer/js/customer-data",
  "nowpostWidget",
], function (
  Component,
  ko,
  quote,
  shippingRateService,
  shippingService,
  uiRegistry,
  $,
  urlBuilder,
  customerData,
  nowpostWidget,
) {
  "use strict";

  return Component.extend({
    defaults: {
      template: "NowPost_ClickCollect/shipping/nowpost-pudo",
    },

    /** @type {ko.observable<boolean>} */
    isNowPostSelected: ko.observable(false),

    /** @type {ko.observable<string>} */
    selectedPointName: ko.observable(""),

    /** @type {ko.observable<string>} */
    selectedPointAddress: ko.observable(""),

    /** @type {ko.observable<number>} */
    selectedFee: ko.observable(0),

    /** @type {ko.observable<string>} */
    selectedCurrency: ko.observable("NGN"),

    /** @type {ko.observable<string>} */
    selectedEta: ko.observable(""),

    /** @type {ko.observable<boolean>} */
    isWidgetOpen: ko.observable(false),

    /** @type {ko.observable<boolean>} */
    requiresSelection: ko.observable(false),

    /** @type {Object|null} Checkout config read from window.checkoutConfig.nowpost */
    nowpostConfig: null,

    widgetApi: null,

    hasAutoOpenedSelection: false,

    enableDebugLogs: true,

    safeStringifyMeta: function (meta) {
      var seen = typeof WeakSet === "function" ? new WeakSet() : [];

      try {
        return JSON.stringify(
          meta,
          function (key, value) {
            if (typeof value === "object" && value !== null) {
              if (seen instanceof WeakSet) {
                if (seen.has(value)) {
                  return "[Circular]";
                }
                seen.add(value);
              } else {
                if (seen.indexOf(value) !== -1) {
                  return "[Circular]";
                }
                seen.push(value);
              }
            }

            if (typeof value === "function") {
              return "[Function]";
            }

            if (value instanceof Error) {
              return {
                name: value.name,
                message: value.message,
                stack: value.stack,
              };
            }

            return value;
          },
          2,
        );
      } catch (e) {
        return (
          "[Unserializable meta: " + (e && e.message ? e.message : e) + "]"
        );
      }
    },

    formatLogMeta: function (meta) {
      if (typeof meta === "undefined") {
        return "";
      }

      if (meta === null) {
        return "null";
      }

      if (typeof meta === "object") {
        return this.safeStringifyMeta(meta);
      }

      return String(meta);
    },

    log: function (level, message, meta) {
      if (!this.enableDebugLogs || !window.console) {
        return;
      }
      var prefix = "[NowPost]";
      var detail = this.formatLogMeta(meta);
      var logger = console.log;

      if (level === "error" && console.error) {
        logger = console.error;
      } else if (level === "warn" && console.warn) {
        logger = console.warn;
      }

      if (level === "error" && console.error) {
        logger(prefix + " " + message, typeof meta === "undefined" ? "" : meta);
      } else if (level === "warn" && console.warn) {
        logger(prefix + " " + message, typeof meta === "undefined" ? "" : meta);
      } else if (console.log) {
        logger(prefix + " " + message, typeof meta === "undefined" ? "" : meta);
      }

      if (detail) {
        logger(prefix + " " + message + " (details)\n" + detail);
      }
    },

    /**
     * Component initialisation.
     *
     * Subscribes to quote.shippingMethod so the PUDO selector only
     * appears when the NowPost carrier is active.
     *
     * @returns {Object} this
     */
    initialize: function () {
      this._super();

      var self = this;

      this.log("info", "initialize start");

      // Read config injected by ConfigProvider
      this.nowpostConfig =
        (window.checkoutConfig && window.checkoutConfig.nowpost) || {};
      this.enableDebugLogs =
        typeof this.nowpostConfig.enableDebugLogs === "boolean"
          ? this.nowpostConfig.enableDebugLogs
          : this.enableDebugLogs;
      this.log("info", "config loaded", {
        requireSelection: !!this.nowpostConfig.requireSelection,
        hasToken: !!this.nowpostConfig.token,
        hasMapsUrl: !!this.nowpostConfig.mapsUrl,
        debugLogsEnabled: this.enableDebugLogs,
      });
      this.requiresSelection(!!this.nowpostConfig.requireSelection);

      // Computed observables
      this.buttonLabel = ko.computed(function () {
        return self.selectedPointName()
          ? "Change pickup point"
          : "Choose pickup point";
      });

      this.isVisible = ko.computed(function () {
        return self.isNowPostSelected();
      });

      this.hasSelection = ko.computed(function () {
        return self.selectedPointName() !== "";
      });

      this.selectedFeeDisplay = ko.computed(function () {
        var fee = Number(self.selectedFee());
        var currency = self.selectedCurrency() || "NGN";

        if (!Number.isFinite(fee)) {
          fee = 0;
        }

        return (
          fee.toLocaleString(undefined, {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2,
          }) +
          " " +
          currency
        );
      });

      // React to shipping-method changes
      quote.shippingMethod.subscribe(function (method) {
        self.log("info", "shipping method changed", {
          carrier: method && method.carrier_code,
          method: method && method.method_code,
        });

        if (method && method.carrier_code === "nowpost_pudo") {
          self.log("info", "nowpost carrier selected", {
            carrier: method.carrier_code,
            method: method.method_code,
          });
          self.isNowPostSelected(true);
          self.initWidget();

          if (!self.hasAutoOpenedSelection && !self.selectedPointName()) {
            self.hasAutoOpenedSelection = true;
            self.openWidget();
          }
        } else {
          self.isNowPostSelected(false);
          self.hasAutoOpenedSelection = false;
          self.clearSelection();
        }
      });

      // Check current method on load
      var currentMethod = quote.shippingMethod();
      this.log("info", "initial shipping method check", {
        carrier: currentMethod && currentMethod.carrier_code,
        method: currentMethod && currentMethod.method_code,
      });
      if (currentMethod && currentMethod.carrier_code === "nowpost_pudo") {
        this.isNowPostSelected(true);
        this.initWidget();

        if (!this.hasAutoOpenedSelection && !this.selectedPointName()) {
          this.hasAutoOpenedSelection = true;
          this.openWidget();
        }
      }

      return this;
    },

    /**
     * Clear all selection observables.
     */
    clearSelection: function () {
      this.selectedPointName("");
      this.selectedPointAddress("");
      this.selectedFee(0);
      this.selectedCurrency("NGN");
      this.selectedEta("");
    },

    /**
     * Initialise the NowPost map widget.
     *
     * Reads token, baseUrl, and optional branding from checkoutConfig.
     * Binds onSelect and onClose callbacks.
     */
    initWidget: function () {
      if (this.widgetApi) {
        this.log("info", "widget init skipped: existing instance reused", {
          hasApi: !!this.widgetApi,
        });
        return;
      }

      this.log("info", "widget init start", {
        hasToken: !!(this.nowpostConfig && this.nowpostConfig.token),
        baseUrl: this.nowpostConfig && this.nowpostConfig.mapsUrl,
      });

      if (!window.NowPostWidget) {
        this.log("warn", "widget init failed: script not loaded");
        return;
      }

      var self = this,
        config = this.nowpostConfig,
        initOpts = {
          token: config.token || "",
          baseUrl: config.mapsUrl || "",
          country: "NG",
        };

      if (config.accentColor) {
        initOpts.accentColor = config.accentColor;
      }
      if (config.logoUrl) {
        initOpts.logo = config.logoUrl;
      }
      if (config.markerUrl) {
        initOpts.marker = config.markerUrl;
      }
      if (config.initialZoom) {
        initOpts.initialZoom = config.initialZoom;
      }

      initOpts.onSelect = function (data) {
        self.handleSelect(data);
      };

      initOpts.onClose = function () {
        self.isWidgetOpen(false);
      };

      this.widgetApi = window.NowPostWidget.init(initOpts);
      this.log("info", "widget init success", {
        hasApi: !!this.widgetApi,
      });
    },

    /**
     * Handle the onSelect callback from the widget.
     *
     * Supports BOTH payload shapes:
     *   - Flat:   data.feeAmount, data.currency
     *   - Nested: data.fee.amount, data.fee.currency
     *
     * @param {Object} data - Pickup point data from widget
     */
    handleSelect: function (data) {
      this.log("info", "onSelect payload received", data);

      // Fee — flat or nested
      var fee = data.feeAmount || (data.fee && data.fee.amount) || 0;
      var currency = data.currency || (data.fee && data.fee.currency) || "NGN";

      // Point identification — flat or nested
      var pickupId = (data.point && data.point.id) || data.pickupPointId || "";
      var pickupName =
        (data.point && data.point.name) || data.pickupPointName || "";
      var pickupAddress =
        (data.point && data.point.address) || data.pickupPointAddress || "";

      // ETA
      var eta = data.etaDays || data.eta || "";

      // Update observables
      this.selectedPointName(pickupName);
      this.selectedPointAddress(pickupAddress);
      this.selectedFee(fee);
      this.selectedCurrency(currency);
      this.selectedEta(eta);

      this.log("info", "applying pickup data to shipping address");
      this.applyPickupToShippingAddress(data);

      this.log("info", "closing widget after selection", {
        hasWidgetApi: !!this.widgetApi,
        hasClose: !!(this.widgetApi && this.widgetApi.close),
      });
      if (this.widgetApi && typeof this.widgetApi.close === "function") {
        this.widgetApi.close();
      }
      this.isWidgetOpen(false);
      this.log("info", "widget closed after selection");

      // Persist to backend
      this.updateFee({
        fee: fee,
        currency: currency,
        pickup_id: pickupId,
        pickup_name: pickupName,
        pickup_address: pickupAddress,
        pickup_eta: eta,
      });
    },

    applyPickupToShippingAddress: function (data) {
      var shippingAddress =
        typeof quote.shippingAddress === "function"
          ? quote.shippingAddress()
          : null;
      var checkoutProvider = uiRegistry.get("checkoutProvider");

      if (!shippingAddress) {
        this.log("warn", "shipping address missing, skipping prefill");
        return;
      }

      var fullAddress = (data && data.point && data.point.fullAddress) || {};
      var pickupName =
        (data && data.point && data.point.name) || data.pickupPointName || "";
      var pickupAddress =
        (data && data.point && data.point.address) ||
        data.pickupPointAddress ||
        "";

      var existingStreet = shippingAddress.street;
      var street = [];

      if (Array.isArray(existingStreet)) {
        street = existingStreet.slice(0);
      } else if (typeof existingStreet === "string" && existingStreet !== "") {
        street = [existingStreet];
      }

      var existingStreet0 = street[0] || "";
      var existingStreet1 = street[1] || "";

      street[0] = pickupName || existingStreet0;
      street[1] = fullAddress.address || pickupAddress || existingStreet1;

      shippingAddress.street = street;
      shippingAddress.city = fullAddress.city || shippingAddress.city || "";
      shippingAddress.postcode =
        fullAddress.zip ||
        fullAddress.postcode ||
        shippingAddress.postcode ||
        "";
      shippingAddress.countryId =
        fullAddress.country || shippingAddress.countryId || "NG";

      var regionValue = shippingAddress.region || "";
      var regionCodeValue = shippingAddress.regionCode || "";
      var regionIdValue =
        shippingAddress.regionId || shippingAddress.region_id || null;

      if (fullAddress.state) {
        if (typeof fullAddress.state === "object") {
          shippingAddress.region =
            fullAddress.state.name ||
            fullAddress.state.region ||
            shippingAddress.region ||
            "";
          shippingAddress.regionCode =
            fullAddress.state.code ||
            fullAddress.state.regionCode ||
            shippingAddress.regionCode ||
            "";
          shippingAddress.regionId =
            fullAddress.state.id ||
            fullAddress.state.regionId ||
            fullAddress.state.region_id ||
            shippingAddress.regionId ||
            shippingAddress.region_id ||
            null;
        } else if (typeof fullAddress.state === "string") {
          shippingAddress.region = fullAddress.state;
          shippingAddress.regionCode =
            shippingAddress.regionCode || fullAddress.state;
        }
      }

      regionValue = shippingAddress.region || "";
      regionCodeValue = shippingAddress.regionCode || "";
      regionIdValue =
        shippingAddress.regionId || shippingAddress.region_id || null;

      shippingAddress.country_id = shippingAddress.countryId;
      shippingAddress.region_code = regionCodeValue;
      shippingAddress.region_id = regionIdValue;

      if (typeof quote.shippingAddress === "function") {
        quote.shippingAddress(shippingAddress);
      }

      if (checkoutProvider && typeof checkoutProvider.set === "function") {
        this.log("info", "updating checkout provider shipping fields", {
          street0: street[0] || "",
          street1: street[1] || "",
          city: shippingAddress.city,
          postcode: shippingAddress.postcode,
          country_id: shippingAddress.countryId,
          region: regionValue,
          region_id: regionIdValue,
          region_code: regionCodeValue,
        });
        checkoutProvider.set("shippingAddress.street.0", street[0] || "");
        checkoutProvider.set("shippingAddress.street.1", street[1] || "");
        checkoutProvider.set(
          "shippingAddress.city",
          shippingAddress.city || "",
        );
        checkoutProvider.set(
          "shippingAddress.postcode",
          shippingAddress.postcode || "",
        );
        checkoutProvider.set(
          "shippingAddress.country_id",
          shippingAddress.countryId || "NG",
        );
        checkoutProvider.set("shippingAddress.region", regionValue);
        checkoutProvider.set("shippingAddress.region_id", regionIdValue);
        checkoutProvider.set("shippingAddress.region_code", regionCodeValue);
      } else {
        this.log("warn", "checkout provider unavailable for prefill");
      }

      this.triggerShippingAddressUpdate();

      this.log("info", "shipping address refresh trigger executed", {
        hasObservable: typeof quote.shippingAddress === "function",
        hasProvider: !!checkoutProvider,
      });

      this.log("info", "shipping address prefilled from pickup", {
        street: shippingAddress.street,
        city: shippingAddress.city,
        postcode: shippingAddress.postcode,
        countryId: shippingAddress.countryId,
        region: shippingAddress.region,
        regionCode: shippingAddress.regionCode,
      });
    },

    triggerShippingAddressUpdate: function () {
      if (typeof quote.shippingAddress !== "function") {
        return;
      }

      var current = quote.shippingAddress();
      if (!current) {
        return;
      }

      var next = $.extend({}, current);
      if (Array.isArray(current.street)) {
        next.street = current.street.slice(0);
      }

      quote.shippingAddress(next);

      if (typeof quote.shippingAddress.valueHasMutated === "function") {
        quote.shippingAddress.valueHasMutated();
      }
    },

    logNowPostRates: function (context) {
      var shippingAddress =
        typeof quote.shippingAddress === "function"
          ? quote.shippingAddress()
          : null;
      var availableRates =
        (shippingAddress &&
          (shippingAddress.available_shipping_methods ||
            shippingAddress.availableShippingMethods ||
            shippingAddress.shippingRates ||
            shippingAddress.rates)) ||
        [];

      if (!Array.isArray(availableRates)) {
        availableRates = [];
      }

      var nowpostRates = availableRates
        .filter(function (rate) {
          return rate && rate.carrier_code === "nowpost_pudo";
        })
        .map(function (rate) {
          return {
            carrier_code: rate.carrier_code || "",
            method_code: rate.method_code || "",
            amount: rate.amount,
            price: rate.price,
            base_amount: rate.base_amount,
            base_price: rate.base_price,
            method_amount: rate.method_amount,
            method_price: rate.method_price,
          };
        });

      this.log("info", "nowpost rates snapshot: " + context, {
        totalRates: availableRates.length,
        nowpostRates: nowpostRates,
      });
    },

    refreshShippingRates: function () {
      var shippingAddress =
        typeof quote.shippingAddress === "function"
          ? quote.shippingAddress()
          : null;

      if (!shippingAddress) {
        this.log("warn", "shipping rate refresh skipped: address unavailable");
        return;
      }

      this.log("info", "shipping rate refresh start", {
        countryId:
          shippingAddress.countryId || shippingAddress.country_id || "",
        postcode: shippingAddress.postcode || "",
        city: shippingAddress.city || "",
        region: shippingAddress.region || shippingAddress.region_code || "",
      });
      this.logNowPostRates("before refresh");

      if (
        !shippingRateService ||
        typeof shippingRateService.estimateShippingMethod !== "function"
      ) {
        this.log("warn", "shipping rate refresh skipped: service unavailable");
        return;
      }

      shippingRateService.estimateShippingMethod(shippingAddress);
      this.log("info", "shipping rate refresh requested");

      window.setTimeout(
        function () {
          this.logNowPostRates("after refresh");
          this.log("info", "shipping rate refresh completion logged");
        }.bind(this),
        600,
      );
    },

    applyFeeToNowPostRate: function (fee, currency) {
      var amount = Number(fee || 0);
      var feeFields = [
        "amount",
        "price",
        "base_amount",
        "base_price",
        "method_amount",
        "method_price",
        "price_incl_tax",
        "price_excl_tax",
      ];
      var ratesSource =
        shippingService &&
        typeof shippingService.getShippingRates === "function"
          ? shippingService.getShippingRates()
          : null;
      var ratesObservable =
        typeof ratesSource === "function" ? ratesSource : null;
      var rates = ratesObservable
        ? ratesObservable() || []
        : Array.isArray(ratesSource)
          ? ratesSource
          : [];
      var clonedRates = [];
      var updatedRates = 0;
      var currentMethod =
        typeof quote.shippingMethod === "function"
          ? quote.shippingMethod()
          : null;
      var nextMethod = null;
      var selectedBeforeAmount = null;

      if (!Array.isArray(rates)) {
        rates = [];
      }

      clonedRates = rates.map(function (rate) {
        var nextRate = rate ? $.extend({}, rate) : rate;
        var beforeAmount = rate ? rate.amount : undefined;

        if (nextRate && nextRate.carrier_code === "nowpost_pudo") {
          feeFields.forEach(function (field) {
            if (Object.prototype.hasOwnProperty.call(nextRate, field)) {
              nextRate[field] = amount;
            }
          });

          if (
            Object.prototype.hasOwnProperty.call(nextRate, "currency") &&
            currency
          ) {
            nextRate.currency = currency;
          }

          updatedRates += 1;
          this.log("info", "applyFeeToNowPostRate shipping rate updated", {
            method: nextRate.method_code,
            beforeAmount: beforeAmount,
            newAmount: nextRate.amount,
            currency: currency || nextRate.currency,
          });
        }

        return nextRate;
      }, this);

      if (typeof ratesObservable === "function") {
        ratesObservable(clonedRates);
        if (typeof ratesObservable.valueHasMutated === "function") {
          ratesObservable.valueHasMutated();
        }
      } else if (Array.isArray(ratesSource)) {
        ratesSource.length = 0;
        Array.prototype.push.apply(ratesSource, clonedRates);
      }

      if (currentMethod && currentMethod.carrier_code === "nowpost_pudo") {
        nextMethod = $.extend({}, currentMethod);
        selectedBeforeAmount = currentMethod.amount;

        feeFields.forEach(function (field) {
          if (Object.prototype.hasOwnProperty.call(nextMethod, field)) {
            nextMethod[field] = amount;
          }
        });

        if (
          Object.prototype.hasOwnProperty.call(nextMethod, "currency") &&
          currency
        ) {
          nextMethod.currency = currency;
        }

        quote.shippingMethod(nextMethod);
        if (typeof quote.shippingMethod.valueHasMutated === "function") {
          quote.shippingMethod.valueHasMutated();
        }

        this.log("info", "applyFeeToNowPostRate selected method updated", {
          method: nextMethod.method_code,
          beforeAmount: selectedBeforeAmount,
          newAmount: nextMethod.amount,
          currency: currency || nextMethod.currency,
        });
      } else {
        this.log("info", "applyFeeToNowPostRate selected method skipped", {
          carrier: currentMethod && currentMethod.carrier_code,
          method: currentMethod && currentMethod.method_code,
        });
      }

      this.log("info", "applyFeeToNowPostRate completed", {
        fee: amount,
        currency: currency,
        updatedRates: updatedRates,
      });
    },

    /**
     * Open the NowPost widget overlay.
     */
    openWidget: function () {
      this.log("info", "widget open invoked", {
        hasWidgetApi: !!this.widgetApi,
      });

      this.isWidgetOpen(true);

      if (!this.widgetApi) {
        this.initWidget();
      }

      if (this.widgetApi && typeof this.widgetApi.open === "function") {
        this.widgetApi.open();
        this.log("info", "widget open success");
      } else {
        this.log("warn", "widget open failure: open() unavailable");
      }
    },

    /**
     * POST selected pickup data to the Magento AJAX controller.
     *
     * On success the quote shipping rates are recollected so the
     * updated fee is reflected in the totals.
     *
     * @param {Object} pickupData
     */
    updateFee: function (pickupData) {
      var ajaxUrl =
        this.nowpostConfig.ajaxUrl ||
        urlBuilder.build("nowpost/ajax/updatefee");

      var payload = $.extend({}, pickupData);
      payload.form_key = this.getFormKey();

      this.log("info", "updateFee request", {
        url: ajaxUrl,
        payload: pickupData,
      });

      $.ajax({
        url: ajaxUrl,
        type: "POST",
        dataType: "json",
        data: payload,
        success: function (response) {
          var currentMethod = null;
          var refreshedMethod = null;

          if (response && response.success) {
            this.log("info", "updateFee success", response);
            // Trigger Magento to re-fetch shipping rates
            this.triggerShippingAddressUpdate();
            this.log(
              "info",
              "shipping address update triggered after fee update",
            );

            this.applyFeeToNowPostRate(
              response.fee || pickupData.fee,
              response.currency || pickupData.currency,
            );

            currentMethod =
              typeof quote.shippingMethod === "function"
                ? quote.shippingMethod()
                : null;
            if (
              currentMethod &&
              currentMethod.carrier_code === "nowpost_pudo"
            ) {
              refreshedMethod = $.extend({}, currentMethod);
              quote.shippingMethod(refreshedMethod);
              if (typeof quote.shippingMethod.valueHasMutated === "function") {
                quote.shippingMethod.valueHasMutated();
              }
              this.log(
                "info",
                "shipping method reselected for totals refresh",
                {
                  carrier: refreshedMethod.carrier_code,
                  method: refreshedMethod.method_code,
                },
              );
            } else {
              this.log(
                "info",
                "shipping method reselect skipped after fee update",
                currentMethod,
              );
            }

            this.refreshShippingRates();
          } else {
            this.log("warn", "updateFee responded without success", response);
          }
        }.bind(this),
        error: function (xhr, status, error) {
          this.log("error", "updateFee error", {
            status: status,
            error: error,
            responseText: xhr && xhr.responseText,
          });
        }.bind(this),
      });
    },

    /**
     * Read the CSRF form key from cookie or hidden input.
     *
     * @returns {string}
     */
    getFormKey: function () {
      return $.cookie("form_key") || $('[name="form_key"]').val() || "";
    },
  });
});
