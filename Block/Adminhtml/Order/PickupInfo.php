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

namespace NowPost\ClickCollect\Block\Adminhtml\Order;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Framework\Registry;
use Magento\Sales\Api\Data\OrderInterface;

/**
 * Displays NowPost pickup details and sync status on the admin order view page.
 *
 * Renders nothing if the order has no NowPost pickup data (non-NowPost orders).
 */
class PickupInfo extends Template
{
    /**
     * @var Registry
     */
    private readonly Registry $registry;

    /**
     * @param Context  $context
     * @param Registry $registry
     * @param array    $data
     */
    public function __construct(
        Context $context,
        Registry $registry,
        array $data = []
    ) {
        $this->registry = $registry;
        parent::__construct($context, $data);
    }

    /**
     * Get the current order from the registry.
     *
     * @return OrderInterface|null
     */
    public function getOrder(): ?OrderInterface
    {
        return $this->registry->registry('current_order');
    }

    /**
     * Whether this order has NowPost pickup data.
     *
     * @return bool
     */
    public function hasPickupData(): bool
    {
        return $this->getPickupId() !== '';
    }

    /**
     * @return string
     */
    public function getPickupId(): string
    {
        return (string) $this->getExtAttrOrOrderData('getNowpostPickupId', 'nowpost_pickup_id');
    }

    /**
     * @return string
     */
    public function getPickupName(): string
    {
        return (string) $this->getExtAttrOrOrderData('getNowpostPickupName', 'nowpost_pickup_name');
    }

    /**
     * @return string
     */
    public function getPickupAddress(): string
    {
        return (string) $this->getExtAttrOrOrderData('getNowpostPickupAddress', 'nowpost_pickup_address');
    }

    /**
     * @return string
     */
    public function getPickupFee(): string
    {
        return (string) $this->getExtAttrOrOrderData('getNowpostPickupFee', 'nowpost_pickup_fee');
    }

    /**
     * @return string
     */
    public function getPickupCurrency(): string
    {
        return (string) $this->getExtAttrOrOrderData('getNowpostPickupCurrency', 'nowpost_pickup_currency');
    }

    /**
     * @return string
     */
    public function getPickupEta(): string
    {
        return (string) $this->getExtAttrOrOrderData('getNowpostPickupEta', 'nowpost_pickup_eta');
    }

    /**
     * @return string
     */
    public function getSyncStatus(): string
    {
        return (string) $this->getExtAttrOrOrderData('getNowpostSyncStatus', 'nowpost_sync_status');
    }

    /**
     * @return string
     */
    public function getSyncError(): string
    {
        return (string) $this->getExtAttrOrOrderData('getNowpostSyncError', 'nowpost_sync_error');
    }

    /**
     * @return string
     */
    public function getNowpostOrderId(): string
    {
        return (string) $this->getExtAttrOrOrderData('getNowpostOrderId', 'nowpost_order_id');
    }

    /**
     * @return string
     */
    public function getNowpostOrderNumber(): string
    {
        return (string) $this->getExtAttrOrOrderData('getNowpostOrderNumber', 'nowpost_order_number');
    }

    /**
     * Get a formatted pickup fee string (e.g. "500.00 NGN").
     *
     * @return string
     */
    public function getFormattedPickupFee(): string
    {
        $fee = $this->getPickupFee();
        $currency = $this->getPickupCurrency();

        if ($fee === '' && $currency === '') {
            return '';
        }

        if ($currency !== '') {
            return $fee . ' ' . $currency;
        }

        return $fee;
    }

    /**
     * Read a value from order extension attributes by getter method name.
     *
     * @param string $method
     * @return mixed
     */
    private function getExtAttr(string $method): mixed
    {
        $order = $this->getOrder();
        if ($order === null) {
            return null;
        }

        $extensionAttributes = $order->getExtensionAttributes();
        if ($extensionAttributes === null) {
            return null;
        }

        if (!method_exists($extensionAttributes, $method)) {
            return null;
        }

        return $extensionAttributes->$method();
    }

    private function getExtAttrOrOrderData(string $method, string $dataKey): mixed
    {
        $value = $this->getExtAttr($method);
        if ($value !== null && $value !== '') {
            return $value;
        }

        $order = $this->getOrder();
        if ($order === null || !method_exists($order, 'getData')) {
            return null;
        }

        return $order->getData($dataKey);
    }
}
