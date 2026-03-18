<?php

declare(strict_types=1);

namespace NowPost\ClickCollect\Observer;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Psr\Log\LoggerInterface;

/**
 * Clears NowPost pickup extension attributes from the quote shipping address
 * when the cart is modified (item removed or updated).
 *
 * This ensures stale PUDO point selections are not carried over after
 * the customer changes their cart contents.
 */
class ClearQuotePickupOnCartChange implements ObserverInterface
{
    /**
     * @var CheckoutSession
     */
    private CheckoutSession $checkoutSession;

    /**
     * @var LoggerInterface
     */
    private LoggerInterface $logger;

    private DirectoryList $directoryList;

    public function __construct(
        CheckoutSession $checkoutSession,
        LoggerInterface $logger,
        DirectoryList $directoryList
    ) {
        $this->checkoutSession = $checkoutSession;
        $this->logger = $logger;
        $this->directoryList = $directoryList;
    }

    /**
     * Clear NowPost pickup data from the quote shipping address.
     *
     * @param Observer $observer
     * @return void
     */
    public function execute(Observer $observer): void
    {
        try {
            $eventRequest = $observer->getEvent()->getData('request');
            if ($eventRequest instanceof HttpRequest && !$this->shouldClearForRequest($eventRequest)) {
                $this->appendEphemeralLog('skip', [
                    'full_action' => (string) $eventRequest->getFullActionName(),
                    'method' => (string) $eventRequest->getMethod(),
                    'uri' => (string) $eventRequest->getRequestUri(),
                ]);
                return;
            }

            $quote = $this->checkoutSession->getQuote();
            $shippingAddress = $quote->getShippingAddress();

            if (!$shippingAddress->getData('nowpost_pickup_id')
                && !$shippingAddress->getData('nowpost_pickup_fee')
                && !$shippingAddress->getData('nowpost_pickup_name')
            ) {
                $extensionAttributes = $shippingAddress->getExtensionAttributes();
                if ($extensionAttributes === null || !$extensionAttributes->getNowpostPickupId()) {
                    $this->appendEphemeralLog('noop', [
                        'reason' => 'no_pickup_data_present',
                        'quote_id' => (int) $quote->getId(),
                    ]);
                    return;
                }
            }

            $extensionAttributes = $shippingAddress->getExtensionAttributes();

            $pickupIdBefore = (string) ($shippingAddress->getData('nowpost_pickup_id') ?? '');
            $pickupFeeBefore = (string) ($shippingAddress->getData('nowpost_pickup_fee') ?? '');

            if ($extensionAttributes !== null) {
                $extensionAttributes->setNowpostPickupId(null);
                $extensionAttributes->setNowpostPickupFee(null);
                $extensionAttributes->setNowpostPickupCurrency(null);
                $extensionAttributes->setNowpostPickupName(null);
                $extensionAttributes->setNowpostPickupAddress(null);
                $extensionAttributes->setNowpostPickupEta(null);
                $shippingAddress->setExtensionAttributes($extensionAttributes);
            }

            $shippingAddress->setData('nowpost_pickup_id', null);
            $shippingAddress->setData('nowpost_pickup_fee', null);
            $shippingAddress->setData('nowpost_pickup_currency', null);
            $shippingAddress->setData('nowpost_pickup_name', null);
            $shippingAddress->setData('nowpost_pickup_address', null);
            $shippingAddress->setData('nowpost_pickup_eta', null);
            $shippingAddress->setData('nowpost_pickup_data', null);
            $shippingAddress->setCollectShippingRates(true);

            $quote->setTotalsCollectedFlag(false);
            $quote->collectTotals();
            $quote->save();

            $this->appendEphemeralLog('cleared', [
                'quote_id' => (int) $quote->getId(),
                'pickup_id_before' => $pickupIdBefore,
                'pickup_fee_before' => $pickupFeeBefore,
            ]);
        } catch (\Exception $e) {
            $this->logger->error(
                'NowPost: Failed to clear pickup data on cart change',
                ['exception' => $e->getMessage()]
            );

            $this->appendEphemeralLog('error', [
                'message' => $e->getMessage(),
            ]);
        }
    }

    private function shouldClearForRequest(HttpRequest $request): bool
    {
        if ($request->isXmlHttpRequest()) {
            return false;
        }

        if (strtoupper((string) $request->getMethod()) !== 'GET') {
            return false;
        }

        $fullActionName = (string) $request->getFullActionName();
        if ($fullActionName === '') {
            return false;
        }

        if ($fullActionName === 'checkout_index_index') {
            return true;
        }

        if (str_starts_with($fullActionName, 'checkout_')) {
            return false;
        }

        if (str_starts_with($fullActionName, 'nowpost_ajax_')) {
            return false;
        }

        return true;
    }

    private function appendEphemeralLog(string $event, array $context): void
    {
        try {
            $line = json_encode([
                'timestamp' => gmdate('c'),
                'event' => $event,
                'context' => $context,
            ], JSON_UNESCAPED_SLASHES);

            if ($line === false) {
                return;
            }

            $logFile = rtrim($this->directoryList->getPath(DirectoryList::LOG), '/') . '/nowpost-ephemeral.log';
            file_put_contents($logFile, $line . PHP_EOL, FILE_APPEND);
        } catch (\Throwable $e) {
            $this->logger->debug('NowPost: Failed to append ephemeral log: ' . $e->getMessage());
        }
    }
}
