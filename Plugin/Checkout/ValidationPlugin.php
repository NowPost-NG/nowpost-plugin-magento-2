<?php
/**
 * NowPost Click & Collect Magento 2 Module
 *
 * @category    NowPost
 * @package     NowPost_ClickCollect
 * @author      NowPost
 * @license     Proprietary
 */

declare(strict_types=1);

namespace NowPost\ClickCollect\Plugin\Checkout;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\Exception\LocalizedException;
use NowPost\ClickCollect\Model\Config;

/**
 * Server-side validation plugin for NowPost pickup point selection.
 *
 * Intercepts payment placement to ensure a pickup point has been selected
 * when NowPost shipping is active and require_selection is enabled.
 * Registered on both PaymentInformationManagement (authenticated) and
 * GuestPaymentInformationManagement (guest) via di.xml — uses variadic
 * args to handle the differing method signatures transparently.
 */
class ValidationPlugin
{
    /**
     * @var Config
     */
    private Config $config;

    /**
     * @var CheckoutSession
     */
    private CheckoutSession $checkoutSession;

    /**
     * Constructor.
     *
     * @param Config $config
     * @param CheckoutSession $checkoutSession
     */
    public function __construct(
        Config $config,
        CheckoutSession $checkoutSession
    ) {
        $this->config = $config;
        $this->checkoutSession = $checkoutSession;
    }

    /**
     * Validate pickup point selection before placing order.
     *
     * Works for both authenticated and guest checkout:
     * - PaymentInformationManagement::savePaymentInformationAndPlaceOrder($cartId, $paymentMethod, $billingAddress)
     * - GuestPaymentInformationManagement::savePaymentInformationAndPlaceOrder($cartId, $email, $paymentMethod, $billingAddress)
     *
     * Uses variadic args since the two target methods have different signatures
     * but the validation logic is identical (reads from checkout session quote).
     *
     * @param mixed $subject PaymentInformationManagement|GuestPaymentInformationManagement
     * @param mixed ...$args Original method arguments (passed through unchanged)
     * @return array
     * @throws LocalizedException
     */
    public function beforeSavePaymentInformationAndPlaceOrder($subject, ...$args): array
    {
        $this->validatePickupSelection();
        return $args;
    }

    /**
     * Validate that a NowPost pickup point has been selected when required.
     *
     * Checks three conditions in order:
     * 1. Shipping method contains 'nowpost_pudo' (is a NowPost shipment)
     * 2. require_selection config flag is enabled
     * 3. No pickup point ID set in quote extension attributes
     *
     * Only throws if ALL three conditions are true (NowPost selected + required + missing).
     *
     * @return void
     * @throws LocalizedException
     */
    private function validatePickupSelection(): void
    {
        $quote = $this->checkoutSession->getQuote();
        $shippingMethod = $quote->getShippingAddress()->getShippingMethod();

        // Not a NowPost shipment — skip validation
        if (strpos($shippingMethod, 'nowpost_pudo') === false) {
            return;
        }

        // Require selection is disabled — skip validation
        if (!$this->config->isRequireSelection()) {
            return;
        }

        // Check for pickup point ID in extension attributes
        $shippingAddress = $quote->getShippingAddress();
        $extensionAttributes = $shippingAddress->getExtensionAttributes();
        $pickupId = $extensionAttributes ? $extensionAttributes->getNowpostPickupId() : null;

        if (empty($pickupId)) {
            $pickupId = $shippingAddress->getData('nowpost_pickup_id');
        }

        if (empty($pickupId)) {
            throw new LocalizedException(
                __('Please choose a pickup point for NowPost Click & Collect before proceeding with your order.')
            );
        }
    }
}
