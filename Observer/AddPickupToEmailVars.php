<?php

declare(strict_types=1);

namespace NowPost\ClickCollect\Observer;

use Magento\Framework\DataObject;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Psr\Log\LoggerInterface;

/**
 * Adds NowPost pickup information to order confirmation email template variables.
 *
 * Observes 'email_order_set_template_vars_before' to inject:
 *  - nowpost_pickup_name    (pickup point display name)
 *  - nowpost_pickup_address (pickup point street address)
 *
 * Values default to empty strings when the order has no NowPost pickup data,
 * ensuring backward-compatibility for non-NowPost orders.
 */
class AddPickupToEmailVars implements ObserverInterface
{
    /**
     * @var LoggerInterface
     */
    private LoggerInterface $logger;

    /**
     * @param LoggerInterface $logger
     */
    public function __construct(LoggerInterface $logger)
    {
        $this->logger = $logger;
    }

    /**
     * Add NowPost pickup template variables to order email transport.
     *
     * @param Observer $observer
     * @return void
     */
    public function execute(Observer $observer): void
    {
        try {
            // Use getData() — magic getter converts camelCase to snake_case
            // which won't match the 'transportObject' key set by Sender::prepareTemplate()
            /** @var DataObject|null $transportObject */
            $transportObject = $observer->getEvent()->getData('transportObject');
            if ($transportObject === null) {
                return;
            }

            $order = $transportObject->getData('order');
            if ($order === null) {
                return;
            }

            $pickupName = '';
            $pickupAddress = '';

            $extensionAttributes = $order->getExtensionAttributes();
            if ($extensionAttributes !== null) {
                $pickupName = (string) ($extensionAttributes->getNowpostPickupName() ?? '');
                $pickupAddress = (string) ($extensionAttributes->getNowpostPickupAddress() ?? '');
            }

            // Fallback to persisted order data columns when extension attributes
            // are not hydrated (e.g. order loaded fresh during email rendering)
            if ($pickupName === '') {
                $pickupName = (string) ($order->getData('nowpost_pickup_name') ?? '');
            }
            if ($pickupAddress === '') {
                $pickupAddress = (string) ($order->getData('nowpost_pickup_address') ?? '');
            }

            $transportObject->setData('nowpost_pickup_name', $pickupName);
            $transportObject->setData('nowpost_pickup_address', $pickupAddress);
        } catch (\Throwable $e) {
            $this->logger->error(
                'NowPost: Failed to add pickup data to email template vars',
                ['exception' => $e->getMessage()]
            );
        }
    }
}
