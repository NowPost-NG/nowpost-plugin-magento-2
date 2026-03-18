<?php
/**
 * NowPost Click & Collect for Magento 2
 *
 * @category    NowPost
 * @package     NowPost_ClickCollect
 * @author      NowPost
 * @license     Proprietary
 */

declare(strict_types=1);

namespace NowPost\ClickCollect\Plugin\Payment;

use Magento\Payment\Model\MethodList;
use Magento\Quote\Api\Data\CartInterface;

/**
 * Plugin to filter out pay-later payment methods when NowPost shipping is active
 */
class MethodListPlugin
{
    /**
     * After plugin on MethodList::getAvailableMethods
     *
     * Filters out pay-later payment methods (checkmo, banktransfer, cashondelivery, purchaseorder)
     * when NowPost PUDO shipping method is selected.
     *
     * @param MethodList $subject
     * @param array $result
     * @param CartInterface $quote
     * @return array
     */
    public function afterGetAvailableMethods(
        MethodList $subject,
        array $result,
        CartInterface $quote
    ): array {
        try {
            // Get the shipping method from the quote
            $shippingMethod = $quote->getShippingAddress()->getShippingMethod();

            // Only filter if NowPost PUDO shipping is selected
            if (strpos($shippingMethod, 'nowpost_pudo') === false) {
                return $result;
            }

            // Define pay-later payment methods to filter out
            $payLaterMethods = ['checkmo', 'banktransfer', 'cashondelivery', 'purchaseorder'];

            // Filter out pay-later methods
            return array_values(array_filter($result, function ($method) use ($payLaterMethods) {
                return !in_array($method->getCode(), $payLaterMethods);
            }));
        } catch (\Exception $e) {
            // On any exception, return the original result
            return $result;
        }
    }
}
