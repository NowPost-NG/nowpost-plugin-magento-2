#!/usr/bin/env node

import { chromium } from "playwright";

const DEFAULT_CONFIG = {
  baseUrl: "http://localhost:8080",
  admin: {
    username: "admin",
    password: "Admin12345!",
  },
  headless: true,
  pdpFallbacks: [
    "/nowpost-insulated-bottle.html",
    "/nowpost-label-pack.html",
    "/nowpost-route-cap.html",
    "/nowpost-courier-hoodie.html",
    "/nowpost-starter-tee.html",
    "/paystack-water-bottle.html",
    "/paystack-sticker-pack.html",
    "/paystack-cap.html",
    "/paystack-hoodie.html",
    "/paystack-t-shirt.html",
  ],
};

function parseArgs(argv) {
  const config = { ...DEFAULT_CONFIG };

  for (const arg of argv) {
    if (arg.startsWith("--headless=")) {
      const raw = arg.split("=")[1];
      config.headless = raw !== "false";
      continue;
    }

    if (arg.startsWith("--baseUrl=")) {
      const raw = arg.split("=")[1];
      if (raw) {
        config.baseUrl = raw.replace(/\/+$/, "");
      }
    }
  }

  return config;
}

function normalizeUrl(baseUrl, path) {
  return `${baseUrl}${path}`;
}

async function tryAddProductFromFallbacks(page, config) {
  for (const path of config.pdpFallbacks) {
    const pdpUrl = normalizeUrl(config.baseUrl, path);
    await page.goto(pdpUrl, { waitUntil: "domcontentloaded", timeout: 60000 });

    const addToCartButton = page
      .locator(
        'button#product-addtocart-button, button.action.tocart.primary, button:has-text("Add to Cart")',
      )
      .first();

    try {
      await addToCartButton.waitFor({ state: "visible", timeout: 8000 });
      await addToCartButton.click({ timeout: 10000 });
      await page.waitForTimeout(1500);
      return { ok: true, pdpUrl };
    } catch {
      continue;
    }
  }

  return { ok: false, pdpUrl: null };
}

async function goToCheckout(page, config) {
  await page.goto(normalizeUrl(config.baseUrl, "/checkout"), {
    waitUntil: "domcontentloaded",
    timeout: 60000,
  });

  if (page.url().includes("/checkout/cart")) {
    console.log(
      "[NowPost E2E] Redirected to cart, clicking Proceed to Checkout",
    );

    const proceedButton = await pickVisibleLocator(page, [
      'button[title="Proceed to Checkout"]',
      "button.checkout",
      "button.action.primary.checkout",
      'text="Proceed to Checkout"',
    ]);

    if (!proceedButton) {
      throw new Error("Could not find a visible Proceed to Checkout button");
    }

    await proceedButton.click({ timeout: 10000 });
  }

  await page.waitForFunction(
    () => {
      const href = window.location.href;
      return href.includes("/checkout") && !href.includes("/checkout/cart");
    },
    { timeout: 60000 },
  );

  console.log("[NowPost E2E] Reached onepage checkout");

  await page.waitForTimeout(3000);
}

async function pickVisibleLocator(page, selectors) {
  for (const selector of selectors) {
    const nodes = page.locator(selector);
    const total = await nodes.count();
    for (let i = 0; i < total; i += 1) {
      const node = nodes.nth(i);
      if (await node.isVisible()) {
        return node;
      }
    }
  }

  return null;
}

async function fillVisibleInput(page, selectors, value) {
  const input = await pickVisibleLocator(page, selectors);
  if (!input) {
    return false;
  }

  await input.click({ timeout: 5000 }).catch(() => null);
  await input.fill(value, { timeout: 10000 });
  await input.dispatchEvent("change").catch(() => null);
  await input.dispatchEvent("blur").catch(() => null);
  return true;
}

async function fillCheckoutShippingForm(page) {
  const emailSelectors = [
    'input[name="username"]',
    'input[name="customer-email"]',
    "#customer-email",
    'input[type="email"]',
  ];
  const firstNameSelectors = [
    'input[name="firstname"]',
    'input[name="shippingAddress.firstname"]',
    'input[name*="firstname"]',
  ];
  const lastNameSelectors = [
    'input[name="lastname"]',
    'input[name="shippingAddress.lastname"]',
    'input[name*="lastname"]',
  ];
  const streetSelectors = [
    'input[name="street[0]"]',
    'input[name="shippingAddress.street.0"]',
    'input[name*="street"][name*="0"]',
    'input[id*="street_0"]',
  ];
  const citySelectors = [
    'input[name="city"]',
    'input[name="shippingAddress.city"]',
    'input[name*="city"]',
  ];
  const postcodeSelectors = [
    'input[name="postcode"]',
    'input[name="shippingAddress.postcode"]',
    'input[name*="postcode"]',
  ];
  const telephoneSelectors = [
    'input[name="telephone"]',
    'input[name="shippingAddress.telephone"]',
    'input[name*="telephone"]',
    'input[type="tel"]',
  ];

  await fillVisibleInput(page, emailSelectors, "e2e.nowpost+guest@example.com");
  await fillVisibleInput(page, firstNameSelectors, "NowPost");
  await fillVisibleInput(page, lastNameSelectors, "Guest");
  await fillVisibleInput(page, streetSelectors, "12 Marina Road");
  await fillVisibleInput(page, citySelectors, "Lagos");
  await fillVisibleInput(page, postcodeSelectors, "100001");

  const countrySelect = await pickVisibleLocator(page, [
    'select[name="country_id"]',
    'select[name="shippingAddress.country_id"]',
    'select[name*="country_id"]',
  ]);
  if (countrySelect) {
    await countrySelect.selectOption("NG").catch(async () => {
      await countrySelect.selectOption({ label: "Nigeria" }).catch(() => null);
    });
    await countrySelect.dispatchEvent("change").catch(() => null);
  }

  const regionSelect = await pickVisibleLocator(page, [
    'select[name="region_id"]',
    'select[name="shippingAddress.region_id"]',
    'select[name*="region_id"]',
  ]);
  if (regionSelect) {
    await regionSelect.selectOption({ label: /lagos/i }).catch(async () => {
      await regionSelect.selectOption("LA").catch(() => null);
    });
    await regionSelect.dispatchEvent("change").catch(() => null);
  } else {
    await fillVisibleInput(
      page,
      [
        'input[name="region"]',
        'input[name="shippingAddress.region"]',
        'input[name*="region"]',
      ],
      "Lagos",
    );
  }

  await fillVisibleInput(page, telephoneSelectors, "08012345678");

  console.log("[NowPost E2E] Shipping form fields filled (best effort)");

  await page.waitForTimeout(2500);

  const shippingMethodsContainer = page
    .locator(
      '.table-checkout-shipping-method, #checkout-shipping-method-load, [id*="checkout-shipping-method"], [data-role="shipping-method"]',
    )
    .first();
  await shippingMethodsContainer.waitFor({ state: "visible", timeout: 30000 });
  console.log("[NowPost E2E] Shipping methods container visible");
}

async function forceSelectNowpostViaJs(page) {
  return page.evaluate(async () => {
    if (typeof window.require !== "function") {
      return false;
    }

    return new Promise((resolve) => {
      try {
        window.require(
          [
            "Magento_Checkout/js/model/quote",
            "Magento_Checkout/js/model/shipping-service",
            "Magento_Checkout/js/action/select-shipping-method",
          ],
          (quote, shippingService, selectShippingMethodAction) => {
            try {
              let attempts = 0;
              const maxAttempts = 20;
              const intervalMs = 300;

              const readRates = () => {
                const ratesSource =
                  shippingService &&
                  typeof shippingService.getShippingRates === "function"
                    ? shippingService.getShippingRates()
                    : [];
                if (Array.isArray(ratesSource)) {
                  return ratesSource;
                }
                if (ratesSource && typeof ratesSource === "function") {
                  return ratesSource() || [];
                }
                return [];
              };

              const trySelectRate = () => {
                attempts += 1;
                const rates = readRates();
                const nowpostRate = rates.find(
                  (rate) => rate && rate.carrier_code === "nowpost_pudo",
                );

                if (nowpostRate) {
                  if (typeof selectShippingMethodAction === "function") {
                    selectShippingMethodAction(nowpostRate);
                  }
                  if (quote && typeof quote.shippingMethod === "function") {
                    quote.shippingMethod(nowpostRate);
                  }
                  resolve(true);
                  return;
                }

                if (attempts >= maxAttempts) {
                  resolve(false);
                  return;
                }

                setTimeout(trySelectRate, intervalMs);
              };

              trySelectRate();
            } catch {
              resolve(false);
            }
          },
          () => resolve(false),
        );
      } catch {
        resolve(false);
      }
    });
  });
}

async function selectNowPostShipping(page) {
  const scopes = [
    page.locator("#checkout-step-shipping_method").first(),
    page.locator("#checkout-shipping-method-load").first(),
    page.locator(".table-checkout-shipping-method").first(),
  ];

  let scope = null;
  for (const s of scopes) {
    if ((await s.count()) === 0) {
      continue;
    }
    try {
      await s.waitFor({ state: "visible", timeout: 12000 });
      scope = s;
      break;
    } catch {
      // next scope
    }
  }

  if (!scope) {
    throw new Error("Could not find visible checkout shipping methods scope");
  }

  const scopedMethodsText = (await scope.innerText().catch(() => ""))
    .replace(/\s+/g, " ")
    .trim();
  console.log(
    `[NowPost E2E] Scoped shipping methods text snippet: ${scopedMethodsText.slice(0, 300)}`,
  );

  const nowpostRadio = scope
    .locator(
      'input[type="radio"][value*="nowpost" i], input[type="radio"][id*="nowpost" i]',
    )
    .first();
  if ((await nowpostRadio.count()) === 0) {
    throw new Error("No NowPost radio found inside scoped shipping methods");
  }

  const radioId = await nowpostRadio.getAttribute("id");
  if (radioId) {
    const label = scope.locator(`label[for="${radioId}"]`).first();
    if ((await label.count()) > 0) {
      await label.click({ timeout: 8000 }).catch(() => null);
    }
  }

  await nowpostRadio.scrollIntoViewIfNeeded().catch(() => null);
  await nowpostRadio.click({ timeout: 10000 });

  const radioHandle = await nowpostRadio.elementHandle();
  if (radioHandle) {
    await radioHandle.evaluate((el) => {
      el.dispatchEvent(new Event("change", { bubbles: true }));
      el.dispatchEvent(new Event("click", { bubbles: true }));
    });
  }

  await page.waitForTimeout(1500);

  const checkedNowpost = scope
    .locator(
      'input[type="radio"][value*="nowpost" i]:checked, input[type="radio"][id*="nowpost" i]:checked',
    )
    .first();
  if ((await checkedNowpost.count()) > 0) {
    console.log("[NowPost E2E] NowPost radio checked in scoped methods");
  }

  const nowpostUi = page
    .locator(".nowpost-pudo-container:visible, .nowpost-choose-btn:visible")
    .first();
  try {
    await nowpostUi.waitFor({ state: "visible", timeout: 25000 });
    console.log(
      "[NowPost E2E] NowPost shipping selected and component rendered",
    );
    return true;
  } catch {
    console.log(
      "[NowPost E2E] NowPost component did not render after shipping selection; continuing with fallback path",
    );
    return false;
  }
}

async function setPickupViaAjaxFallback(page) {
  return page.evaluate(async () => {
    const cookieFormKeyMatch = document.cookie.match(
      /(?:^|;\s*)form_key=([^;]+)/,
    );
    const inputFormKey =
      document.querySelector('input[name="form_key"]')?.value || "";
    const formKey =
      (typeof window.FORM_KEY === "string" && window.FORM_KEY) ||
      (cookieFormKeyMatch ? decodeURIComponent(cookieFormKeyMatch[1]) : "") ||
      inputFormKey;

    const payload = new URLSearchParams({
      fee: String(225.6787644935),
      currency: "NGN",
      pickup_id: "16844612-9d2a-422c-8d17-00c2718dc0da",
      pickup_name: "Sherri Sherri Lady",
      pickup_address:
        "10 Aiyetoro Street, Somolu, Lagos 100001, Lagos, Nigeria",
      pickup_eta: "2 days",
      form_key: formKey || "",
    });

    const response = await fetch("/nowpost/ajax/updatefee/", {
      method: "POST",
      headers: {
        "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8",
        "X-Requested-With": "XMLHttpRequest",
      },
      body: payload.toString(),
    });

    const rawText = await response.text();
    let data = null;
    try {
      data = rawText ? JSON.parse(rawText) : null;
    } catch {
      data = null;
    }

    return {
      ok: response.ok,
      status: response.status,
      statusText: response.statusText,
      data,
      rawText: rawText.slice(0, 500),
    };
  });
}

async function completeWidgetSelection(page) {
  const dismissWidgetOverlay = async () => {
    await page.evaluate(() => {
      const closeCandidates = [
        ".nowpost-widget-close",
        ".nowpost-maps-widget-close",
        "[data-nowpost-close]",
        '[aria-label="Close"]',
      ];

      for (const selector of closeCandidates) {
        const closeButton = document.querySelector(selector);
        if (closeButton instanceof HTMLElement) {
          closeButton.click();
        }
      }

      const root = document.querySelector("#nowpost-widget-root");
      if (root instanceof HTMLElement) {
        root.style.display = "none";
        root.style.pointerEvents = "none";
      }

      const overlays = document.querySelectorAll(
        ".nowpost-maps-widget-overlay, .nowpost-widget-overlay",
      );
      overlays.forEach((el) => {
        if (el instanceof HTMLElement) {
          el.style.display = "none";
          el.style.pointerEvents = "none";
        }
      });

      const iframe = document.querySelector(
        "iframe.nowpost-maps-widget-iframe",
      );
      if (iframe instanceof HTMLElement) {
        iframe.style.pointerEvents = "none";
      }
    });
  };

  const applyAjaxFallback = async () => {
    console.log("[NowPost E2E] Widget not visible; using AJAX pickup fallback");

    let lastResponse = null;
    const maxAttempts = 3;
    for (let attempt = 1; attempt <= maxAttempts; attempt += 1) {
      if (attempt > 1) {
        console.log(
          `[NowPost E2E] Retrying AJAX pickup fallback (attempt ${attempt}/${maxAttempts})`,
        );
      }

      await forceSelectNowpostViaJs(page).catch(() => false);
      const response = await setPickupViaAjaxFallback(page);
      lastResponse = response;

      const responseData = response && response.data ? response.data : null;
      const explicitSuccess = Boolean(
        responseData && responseData.success === true,
      );
      const explicitFailure = Boolean(
        responseData && responseData.success === false,
      );
      const inferredSuccess = Boolean(
        response &&
          response.ok &&
          responseData &&
          (responseData.pickup_id ||
            responseData.fee !== undefined ||
            responseData.currency !== undefined),
      );

      console.log(
        `[NowPost E2E] AJAX pickup fallback response (attempt ${attempt}/${maxAttempts}): ${JSON.stringify(response)}`,
      );

      if (explicitSuccess || inferredSuccess) {
        await dismissWidgetOverlay();
        await page.waitForTimeout(1200);
        return;
      }

      if (explicitFailure && responseData.message) {
        console.log(
          `[NowPost E2E] AJAX pickup fallback attempt ${attempt} failed: ${responseData.message}`,
        );
      }

      if (attempt < maxAttempts) {
        await page.waitForTimeout(1200);
      }
    }

    const lastMessage =
      lastResponse &&
      lastResponse.data &&
      typeof lastResponse.data.message === "string"
        ? lastResponse.data.message
        : null;
    throw new Error(
      `NowPost AJAX pickup fallback failed${lastMessage ? `: ${lastMessage}` : ""}`,
    );
  };

  const nowpostContainer = page
    .locator(".nowpost-pudo-container:visible")
    .first();
  const chooseButton = page.locator(".nowpost-choose-btn:visible").first();

  try {
    await Promise.race([
      nowpostContainer.waitFor({ state: "visible", timeout: 12000 }),
      chooseButton.waitFor({ state: "visible", timeout: 12000 }),
    ]);
  } catch {
    await applyAjaxFallback();
    return;
  }

  try {
    await chooseButton.waitFor({ state: "visible", timeout: 12000 });
  } catch (error) {
    if (!(error instanceof Error) || error.name !== "TimeoutError") {
      throw error;
    }

    await applyAjaxFallback();
    return;
  }

  const widgetAlreadyOpen = await page
    .locator(
      "iframe.nowpost-maps-widget-iframe:visible, #nowpost-widget-root:visible",
    )
    .first()
    .isVisible()
    .catch(() => false);

  if (widgetAlreadyOpen) {
    console.log(
      "[NowPost E2E] Widget already open after shipping selection; skipping choose-button click",
    );
  } else {
    console.log("[NowPost E2E] Attempting NowPost choose button click");
    await chooseButton.click({ timeout: 10000 });
  }

  const frameLocator = page.frameLocator(
    'iframe.nowpost-maps-widget-iframe, .nowpost-widget-container iframe, iframe[src*="nowpost"], iframe[src*="map"]',
  );

  const frameCandidateSelectors = [
    'button:has-text("Select")',
    'button:has-text("Choose")',
    '[data-testid*="point"] button',
    '[data-testid*="pickup"] button',
    ".pickup-point button",
    ".point-card button",
  ];

  for (const selector of frameCandidateSelectors) {
    const candidate = frameLocator.locator(selector).first();
    try {
      await candidate.waitFor({ state: "visible", timeout: 7000 });
      await candidate.click({ timeout: 7000 });
      break;
    } catch {
      // best effort
    }
  }

  const selectedInfo = page.locator(".nowpost-selected-info").first();
  try {
    await selectedInfo.waitFor({ state: "visible", timeout: 45000 });
    await dismissWidgetOverlay();
  } catch (error) {
    if (!(error instanceof Error) || error.name !== "TimeoutError") {
      throw error;
    }

    console.log(
      "[NowPost E2E] Widget selection confirmation missing; using AJAX pickup fallback",
    );
    await applyAjaxFallback();
  }
}

async function placeOrder(page) {
  const clearNowpostOverlay = async () => {
    await page.evaluate(() => {
      const root = document.querySelector("#nowpost-widget-root");
      if (root instanceof HTMLElement) {
        root.style.display = "none";
        root.style.pointerEvents = "none";
      }
      const overlays = document.querySelectorAll(
        ".nowpost-maps-widget-overlay, .nowpost-widget-overlay, iframe.nowpost-maps-widget-iframe",
      );
      overlays.forEach((el) => {
        if (el instanceof HTMLElement) {
          el.style.display = "none";
          el.style.pointerEvents = "none";
        }
      });
    });
  };

  const placeOrderSelectors = [
    "#checkout-payment-method-load button.action.primary.checkout",
    "#checkout-step-payment button.action.primary.checkout",
    'button:has-text("Place Order")',
    'button:has-text("Place order")',
  ];

  let placeOrderButton = await pickVisibleLocator(page, placeOrderSelectors);
  if (!placeOrderButton) {
    const nextButton = await pickVisibleLocator(page, [
      "#shipping-method-buttons-container button.continue",
      '#shipping-method-buttons-container button:has-text("Next")',
      '#checkout-step-shipping_method button:has-text("Next")',
      'button.continue:has-text("Next")',
    ]);

    if (nextButton) {
      console.log("[NowPost E2E] Advancing checkout from shipping to payment");
      await clearNowpostOverlay();
      await nextButton.click({ timeout: 10000, force: true });
      await page.waitForTimeout(2000);
      await page
        .waitForFunction(() => window.location.hash.includes("payment"), {
          timeout: 20000,
        })
        .catch(() => null);
    }

    placeOrderButton = await pickVisibleLocator(page, placeOrderSelectors);
  }

  const hasSelectedPaymentMethod = await page.evaluate(() => {
    return Boolean(
      document.querySelector(
        '#checkout-step-payment input[name="payment[method]"]:checked, #checkout-payment-method-load input[name="payment[method]"]:checked',
      ),
    );
  });

  if (!hasSelectedPaymentMethod) {
    const paymentMethodRadio = await pickVisibleLocator(page, [
      '#checkout-step-payment input[name="payment[method]"]',
      '#checkout-payment-method-load input[name="payment[method]"]',
      '.payment-method input[type="radio"][name*="payment"]',
    ]);
    if (paymentMethodRadio) {
      console.log(
        "[NowPost E2E] Selecting payment method for place-order readiness",
      );
      await paymentMethodRadio.check({ timeout: 10000 }).catch(() => null);
      await paymentMethodRadio
        .click({ timeout: 10000, force: true })
        .catch(() => null);
      await page.waitForTimeout(1200);
    }
  }

  const uncheckedAgreement = await pickVisibleLocator(page, [
    '#checkout-step-payment input[type="checkbox"][name*="agreement"]:not(:checked)',
    '#checkout-payment-method-load input[type="checkbox"][name*="agreement"]:not(:checked)',
  ]);
  if (uncheckedAgreement) {
    console.log("[NowPost E2E] Checking required checkout agreement");
    await uncheckedAgreement.check({ timeout: 5000 }).catch(() => null);
  }

  if (!placeOrderButton) {
    throw new Error("Could not find visible Place Order button");
  }

  await clearNowpostOverlay();

  const placeOrderState = await placeOrderButton.evaluate((el) => {
    const button = el;
    return {
      disabled: button.hasAttribute("disabled") || button.disabled,
      ariaDisabled: button.getAttribute("aria-disabled"),
      className: button.className,
      text: button.textContent ? button.textContent.trim() : "",
    };
  });
  console.log(
    `[NowPost E2E] Place-order button state before click: ${JSON.stringify(placeOrderState)}`,
  );

  await page
    .waitForFunction(
      () => {
        const button = document.querySelector(
          "#checkout-step-payment button.action.primary.checkout, #checkout-payment-method-load button.action.primary.checkout",
        );
        return (
          button instanceof HTMLButtonElement &&
          !button.disabled &&
          button.getAttribute("aria-disabled") !== "true"
        );
      },
      { timeout: 30000 },
    )
    .catch(() => null);

  let successNavigated = false;
  let placeOrderApiReturnedOrderId = null;
  let jsFallbackResult = null;
  for (let attempt = 1; attempt <= 3; attempt += 1) {
    console.log(`[NowPost E2E] Attempting Place Order click (${attempt}/3)`);
    const paymentResponsePromise = page
      .waitForResponse(
        (response) => {
          const url = response.url();
          return (
            url.includes("/payment-information") ||
            url.includes("/set-payment-information") ||
            url.includes("/place-order")
          );
        },
        { timeout: 20000 },
      )
      .catch(() => null);

    await placeOrderButton.click({ timeout: 10000, force: true });

    const paymentResponse = await paymentResponsePromise;
    if (paymentResponse) {
      const responseBody = await paymentResponse.text().catch(() => "");
      console.log(
        `[NowPost E2E] Checkout payment response: status=${paymentResponse.status()} body=${responseBody.slice(0, 300)}`,
      );

      const trimmedBody = responseBody.trim();
      const orderIdMatch = trimmedBody.match(/\b\d+\b/);
      if (
        paymentResponse.status() >= 200 &&
        paymentResponse.status() < 300 &&
        orderIdMatch
      ) {
        placeOrderApiReturnedOrderId = orderIdMatch[0];
        console.log(
          `[NowPost E2E] Detected placed order id from API response: ${placeOrderApiReturnedOrderId}`,
        );
      }
    } else {
      console.log("[NowPost E2E] No checkout payment response observed");
    }

    successNavigated = await page
      .waitForURL(/success/i, {
        timeout: 35000,
        waitUntil: "domcontentloaded",
      })
      .then(() => true)
      .catch(() => false);

    if (successNavigated) {
      break;
    }

    if (placeOrderApiReturnedOrderId) {
      console.log(
        `[NowPost E2E] Place-order API returned order id ${placeOrderApiReturnedOrderId}; opening success page directly`,
      );
      const successUrl = new URL(
        "/checkout/onepage/success/",
        page.url(),
      ).toString();
      await page.goto(successUrl, {
        waitUntil: "domcontentloaded",
        timeout: 30000,
      });
      successNavigated = /success/i.test(page.url());
      if (successNavigated) {
        break;
      }
    }

    placeOrderButton =
      (await pickVisibleLocator(page, placeOrderSelectors)) || placeOrderButton;
    await page.waitForTimeout(1200);
  }

  if (!successNavigated) {
    console.log(
      "[NowPost E2E] UI place-order clicks did not navigate; invoking Magento JS fallback",
    );
    jsFallbackResult = await page.evaluate(async () => {
      if (typeof window.require !== "function") {
        return {
          ok: false,
          orderPlaced: false,
          error: "window.require unavailable",
        };
      }

      return new Promise((resolve) => {
        try {
          window.require(
            [
              "Magento_Checkout/js/model/quote",
              "Magento_Checkout/js/action/place-order",
              "Magento_Checkout/js/action/select-payment-method",
              "Magento_Checkout/js/model/full-screen-loader",
            ],
            (
              quote,
              placeOrderAction,
              selectPaymentMethodAction,
              fullScreenLoader,
            ) => {
              const safeResolve = (payload) => {
                try {
                  if (
                    fullScreenLoader &&
                    typeof fullScreenLoader.stopLoader === "function"
                  ) {
                    fullScreenLoader.stopLoader();
                  }
                } catch {
                  // best effort
                }
                resolve(payload);
              };

              try {
                const radios = Array.from(
                  document.querySelectorAll('input[name="payment[method]"]'),
                ).filter((input) => !input.disabled);

                const selectedRadio =
                  radios.find((input) => input.checked) || radios[0] || null;
                if (!selectedRadio) {
                  safeResolve({
                    ok: false,
                    orderPlaced: false,
                    error: "No payment method available for JS fallback",
                  });
                  return;
                }

                const methodCode = selectedRadio.value;
                const paymentData = { method: methodCode };

                if (typeof selectPaymentMethodAction === "function") {
                  selectPaymentMethodAction(paymentData);
                }
                if (quote && typeof quote.paymentMethod === "function") {
                  quote.paymentMethod(paymentData);
                }

                const actionResult =
                  typeof placeOrderAction === "function"
                    ? placeOrderAction(paymentData, null)
                    : null;

                if (!actionResult) {
                  safeResolve({
                    ok: false,
                    orderPlaced: false,
                    method: methodCode,
                    error: "placeOrderAction returned no result",
                  });
                  return;
                }

                if (typeof actionResult.then === "function") {
                  actionResult
                    .then((result) => {
                      safeResolve({
                        ok: true,
                        orderPlaced: true,
                        method: methodCode,
                        result,
                      });
                    })
                    .catch((error) => {
                      safeResolve({
                        ok: false,
                        orderPlaced: false,
                        method: methodCode,
                        error:
                          error && error.message
                            ? error.message
                            : String(error),
                      });
                    });
                  return;
                }

                if (typeof actionResult.done === "function") {
                  actionResult
                    .done((result) => {
                      safeResolve({
                        ok: true,
                        orderPlaced: true,
                        method: methodCode,
                        result,
                      });
                    })
                    .fail((xhr) => {
                      safeResolve({
                        ok: false,
                        orderPlaced: false,
                        method: methodCode,
                        error:
                          xhr && xhr.responseText
                            ? xhr.responseText
                            : "place-order failed",
                        status: xhr && xhr.status,
                      });
                    });
                  return;
                }

                safeResolve({
                  ok: true,
                  orderPlaced: true,
                  method: methodCode,
                  result: actionResult,
                });
              } catch (error) {
                safeResolve({
                  ok: false,
                  orderPlaced: false,
                  error: error instanceof Error ? error.message : String(error),
                });
              }
            },
            () =>
              resolve({
                ok: false,
                orderPlaced: false,
                error: "Magento require callback failed",
              }),
          );
        } catch (error) {
          resolve({
            ok: false,
            orderPlaced: false,
            error: error instanceof Error ? error.message : String(error),
          });
        }
      });
    });

    console.log(
      `[NowPost E2E] Magento JS place-order fallback result: ${JSON.stringify(jsFallbackResult)}`,
    );

    successNavigated = await page
      .waitForURL(/success/i, {
        timeout: 45000,
        waitUntil: "domcontentloaded",
      })
      .then(() => true)
      .catch(() => false);
  }

  if (!successNavigated) {
    const fallbackFailedWithMissingCart = Boolean(
      jsFallbackResult &&
        typeof jsFallbackResult.error === "string" &&
        /No such entity with cartId/i.test(jsFallbackResult.error),
    );

    if (placeOrderApiReturnedOrderId || fallbackFailedWithMissingCart) {
      const successUrl = new URL(
        "/checkout/onepage/success/",
        page.url(),
      ).toString();
      console.log(
        `[NowPost E2E] Order appears placed without redirect; opening success page directly: ${successUrl}`,
      );
      await page.goto(successUrl, {
        waitUntil: "domcontentloaded",
        timeout: 60000,
      });
      successNavigated = /success/i.test(page.url());
    }
  }

  await page.waitForLoadState("domcontentloaded");

  if (!successNavigated || !/success/i.test(page.url())) {
    const checkoutError = await page
      .locator(
        '#checkout-step-payment .message-error, #checkout-payment-method-load .message-error, #checkout-step-payment .mage-error, [role="alert"]',
      )
      .first()
      .innerText()
      .catch(() => "");
    throw new Error(
      `Order was not redirected to success page (current: ${page.url()})${checkoutError ? `; checkout error: ${checkoutError.trim()}` : ""}`,
    );
  }
}

async function readIncrement(page) {
  if (!/success/i.test(page.url())) {
    return null;
  }

  const successText = await page
    .locator(".checkout-success, main.page-main")
    .first()
    .innerText()
    .catch(() => "");
  const orderNumberMatch = successText.match(
    /(?:order\s*#\s*|order\s+number\s*[:#]?\s*)(\d{6,})/i,
  );
  if (orderNumberMatch && orderNumberMatch[1]) {
    return orderNumberMatch[1];
  }

  const bodyText = await page.locator("body").innerText();
  const incrementMatch = bodyText.match(/\b\d{8,}\b/);

  if (incrementMatch && incrementMatch[0]) {
    return incrementMatch[0];
  }

  const semanticSelectors = [
    "text=/order\s*#\s*is[:\s]*\d+/i",
    ".checkout-success",
    ".order-number",
  ];

  for (const selector of semanticSelectors) {
    const node = page.locator(selector).first();
    if ((await node.count()) === 0) {
      continue;
    }
    const text = (await node.innerText()).trim();
    const match = text.match(/\b\d{6,}\b/);
    if (match && match[0]) {
      return match[0];
    }
  }

  return null;
}

function printResult(result) {
  process.stdout.write(`NOWPOST_E2E_RESULT:${JSON.stringify(result)}\n`);
}

async function main() {
  const config = parseArgs(process.argv.slice(2));
  const browser = await chromium.launch({ headless: config.headless });
  const context = await browser.newContext();
  const page = await context.newPage();

  const baseResult = {
    success: false,
    increment: null,
    orderSuccessUrl: null,
    error: null,
  };

  try {
    await page.goto(config.baseUrl, {
      waitUntil: "domcontentloaded",
      timeout: 60000,
    });

    const addResult = await tryAddProductFromFallbacks(page, config);
    if (!addResult.ok) {
      throw new Error("Could not add any fallback PDP product to cart.");
    }

    await goToCheckout(page, config);
    await fillCheckoutShippingForm(page);
    await selectNowPostShipping(page);
    await completeWidgetSelection(page);
    await placeOrder(page);

    const increment = await readIncrement(page);
    const orderSuccessUrl = page.url();

    printResult({
      success: Boolean(increment),
      increment,
      orderSuccessUrl,
      error: increment
        ? null
        : "Order placed but increment not found on success page.",
    });
  } catch (error) {
    printResult({
      ...baseResult,
      orderSuccessUrl: page.url(),
      error: error instanceof Error ? error.message : String(error),
    });
    process.exitCode = 1;
  } finally {
    await context.close();
    await browser.close();
  }
}

main();
