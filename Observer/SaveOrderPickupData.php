<?php

declare(strict_types=1);

namespace NowPost\ClickCollect\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Psr\Log\LoggerInterface;

/**
 * Copies NowPost pickup extension attributes from the quote shipping address
 * to the order extension attributes after successful order placement.
 *
 * Sets nowpost_sync_status to 'pending' so the order is picked up
 * by the API sync cron job (handled separately).
 */
class SaveOrderPickupData implements ObserverInterface
{
    /**
     * @var OrderRepositoryInterface
     */
    private OrderRepositoryInterface $orderRepository;

    private CartRepositoryInterface $cartRepository;

    /**
     * @var LoggerInterface
     */
    private LoggerInterface $logger;

    public function __construct(
        OrderRepositoryInterface $orderRepository,
        CartRepositoryInterface $cartRepository,
        LoggerInterface $logger
    ) {
        $this->orderRepository = $orderRepository;
        $this->cartRepository = $cartRepository;
        $this->logger = $logger;
    }

    /**
     * Copy NowPost pickup data from quote shipping address to order.
     *
     * @param Observer $observer
     * @return void
     */
    public function execute(Observer $observer): void
    {
        try {
            $order = $observer->getEvent()->getOrder();
            if ($order === null) {
                return;
            }

            // Try to get the quote from the order (set by QuoteManagement during placement)
            $quote = $order->getQuote();
            if ($quote === null) {
                // Fallback: some event dispatchers pass the quote directly
                $quote = $observer->getEvent()->getQuote();
            }

            if ($quote === null) {
                $quoteId = (int) $order->getQuoteId();
                if ($quoteId > 0) {
                    try {
                        $quote = $this->cartRepository->get($quoteId);
                        if ($quote !== null) {
                            $this->logger->info(
                                'NowPost: Loaded quote via repository fallback',
                                [
                                    'order_id' => $order->getEntityId(),
                                    'quote_id' => $quoteId,
                                ]
                            );
                        }
                    } catch (\Throwable $e) {
                        $this->logger->debug(
                            'NowPost: Failed to load quote via repository fallback',
                            [
                                'order_id' => $order->getEntityId(),
                                'quote_id' => $quoteId,
                                'exception' => $e->getMessage(),
                            ]
                        );
                    }
                }
            }

            if ($quote === null) {
                return;
            }

            $quoteShippingAddress = $quote->getShippingAddress();
            if ($quoteShippingAddress === null) {
                return;
            }

            $quoteExt = $quoteShippingAddress->getExtensionAttributes();
            $pickupId = ($quoteExt && $quoteExt->getNowpostPickupId()) ?: (string) $quoteShippingAddress->getData('nowpost_pickup_id');

            // Check if this order uses NowPost (pickup_id is required)
            if (empty($pickupId)) {
                return;
            }

            $pickupName = ($quoteExt && $quoteExt->getNowpostPickupName()) ?: $quoteShippingAddress->getData('nowpost_pickup_name');
            $pickupAddress = ($quoteExt && $quoteExt->getNowpostPickupAddress()) ?: $quoteShippingAddress->getData('nowpost_pickup_address');
            $pickupFee = ($quoteExt && $quoteExt->getNowpostPickupFee()) ?: $quoteShippingAddress->getData('nowpost_pickup_fee');
            $pickupCurrency = ($quoteExt && $quoteExt->getNowpostPickupCurrency()) ?: $quoteShippingAddress->getData('nowpost_pickup_currency');
            $pickupEta = ($quoteExt && $quoteExt->getNowpostPickupEta()) ?: $quoteShippingAddress->getData('nowpost_pickup_eta');
            $pickupData = ($quoteExt && $quoteExt->getNowpostPickupData()) ?: $quoteShippingAddress->getData('nowpost_pickup_data');

            $orderExtAttrs = $order->getExtensionAttributes();
            if ($orderExtAttrs !== null) {
                // Copy 7 pickup attributes from quote shipping address to order
                $orderExtAttrs->setNowpostPickupId($pickupId);
                $orderExtAttrs->setNowpostPickupName($pickupName);
                $orderExtAttrs->setNowpostPickupAddress($pickupAddress);
                $orderExtAttrs->setNowpostPickupFee($pickupFee);
                $orderExtAttrs->setNowpostPickupCurrency($pickupCurrency);
                $orderExtAttrs->setNowpostPickupEta($pickupEta);
                $orderExtAttrs->setNowpostPickupData($pickupData);

                // Mark order for API sync (cron job will process this)
                $orderExtAttrs->setNowpostSyncStatus('pending');
                $order->setExtensionAttributes($orderExtAttrs);
            }

            $order->setData('nowpost_pickup_id', $pickupId);
            $order->setData('nowpost_pickup_name', $pickupName);
            $order->setData('nowpost_pickup_address', $pickupAddress);
            $order->setData('nowpost_pickup_fee', $pickupFee);
            $order->setData('nowpost_pickup_currency', $pickupCurrency);
            $order->setData('nowpost_pickup_eta', $pickupEta);
            $order->setData('nowpost_pickup_data', $pickupData);
            $order->setData('nowpost_sync_status', 'pending');

            $this->orderRepository->save($order);

            $this->logger->info(
                'NowPost: Saved pickup data to order',
                [
                    'order_id' => $order->getEntityId(),
                    'pickup_id' => $pickupId,
                ]
            );
        } catch (\Throwable $e) {
            $this->logger->error(
                'NowPost: Failed to save pickup data to order',
                ['exception' => $e->getMessage()]
            );
        }
    }
}
