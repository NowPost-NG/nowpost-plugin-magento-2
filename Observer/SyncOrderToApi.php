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

namespace NowPost\ClickCollect\Observer;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use NowPost\ClickCollect\Api\NowPostApiClient;
use NowPost\ClickCollect\Helper\PhoneNormalizer;
use NowPost\ClickCollect\Model\Config;
use Psr\Log\LoggerInterface;

class SyncOrderToApi implements ObserverInterface
{
    private readonly CheckoutSession $checkoutSession;
    private readonly OrderRepositoryInterface $orderRepository;
    private readonly NowPostApiClient $apiClient;
    private readonly PhoneNormalizer $phoneNormalizer;
    private readonly Config $config;
    private readonly CacheInterface $cache;
    private readonly LoggerInterface $logger;

    /**
     * @param CheckoutSession          $checkoutSession
     * @param OrderRepositoryInterface $orderRepository
     * @param NowPostApiClient         $apiClient
     * @param PhoneNormalizer          $phoneNormalizer
     * @param Config                   $config
     * @param CacheInterface           $cache
     * @param LoggerInterface          $logger
     */
    public function __construct(
        CheckoutSession $checkoutSession,
        OrderRepositoryInterface $orderRepository,
        NowPostApiClient $apiClient,
        PhoneNormalizer $phoneNormalizer,
        Config $config,
        CacheInterface $cache,
        LoggerInterface $logger
    ) {
        $this->checkoutSession = $checkoutSession;
        $this->orderRepository = $orderRepository;
        $this->apiClient = $apiClient;
        $this->phoneNormalizer = $phoneNormalizer;
        $this->config = $config;
        $this->cache = $cache;
        $this->logger = $logger;
    }

    /**
     * Sync the last placed order to the NowPost API.
     *
     * @param Observer $observer
     * @return void
     */
    public function execute(Observer $observer): void
    {
        try {
            $order = $observer->getEvent()->getOrder();
            if ($order === null || !$order->getId()) {
                $order = $this->checkoutSession->getLastRealOrder();
            }

            if ($order === null || !$order->getId()) {
                $this->logger->info('NowPost: Sync skipped - no order resolved from event/session');
                return;
            }

            $orderId = (string) $order->getId();
            $lockKey = 'nowpost_processing_' . $orderId;

            // Dedupe lock — another request may already be syncing this order
            if ($this->cache->load($lockKey) !== false) {
                $this->logger->info('NowPost: Sync skipped - lock exists', [
                    'order_id' => $orderId,
                ]);
                return;
            }

            $this->cache->save('1', $lockKey, [], 60);

            try {
                $this->processOrder($order, $orderId);
            } finally {
                $this->cache->remove($lockKey);
            }
        } catch (\Throwable $e) {
            $this->logger->error('NowPost: SyncOrderToApi unexpected error', [
                'exception' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Process a single order for NowPost API sync.
     *
     * @param \Magento\Sales\Model\Order $order
     * @param string                     $orderId
     * @return void
     */
    private function processOrder($order, string $orderId): void
    {
        $existingStatus = (string) ($order->getData('nowpost_sync_status') ?? '');
        $existingNowPostOrderId = (string) ($order->getData('nowpost_order_id') ?? '');
        if ($existingStatus === 'success' || $existingNowPostOrderId !== '') {
            $this->logger->info('NowPost: Sync skipped - already synced', [
                'order_id' => $orderId,
                'increment_id' => $order->getIncrementId(),
                'status' => $existingStatus,
                'nowpost_order_id' => $existingNowPostOrderId,
            ]);

            return;
        }

        $extensionAttributes = $order->getExtensionAttributes();

        // No pickup ID means this order is not a NowPost order
        $pickupId = null;
        if ($extensionAttributes !== null) {
            $pickupId = $extensionAttributes->getNowpostPickupId();
        }
        if (empty($pickupId)) {
            $pickupId = $order->getData('nowpost_pickup_id');
        }

        if (empty($pickupId)) {
            if ($extensionAttributes !== null) {
                $extensionAttributes->setNowpostSyncStatus('skipped');
                $extensionAttributes->setNowpostSyncError('NowPost pickup ID missing');
                $extensionAttributes->setNowpostOrderId('');
                $extensionAttributes->setNowpostOrderNumber('');
                $order->setExtensionAttributes($extensionAttributes);
            }

            $order->setData('nowpost_sync_status', 'skipped');
            $order->setData('nowpost_sync_error', 'NowPost pickup ID missing');
            $order->setData('nowpost_order_id', '');
            $order->setData('nowpost_order_number', '');
            $this->orderRepository->save($order);

            $this->logger->info('NowPost: Sync skipped - missing pickup id', [
                'order_id'     => $orderId,
                'increment_id' => $order->getIncrementId(),
            ]);

            return;
        }

        // Guard: module must be active and token must be configured
        if (!$this->config->isActive() || $this->config->getToken() === '') {
            $reason = !$this->config->isActive()
                ? 'module inactive'
                : 'token not configured';

            if ($extensionAttributes !== null) {
                $extensionAttributes->setNowpostSyncStatus('skipped');
                $extensionAttributes->setNowpostSyncError('NowPost module inactive or token not configured');
                $extensionAttributes->setNowpostOrderId('');
                $extensionAttributes->setNowpostOrderNumber('');
                $order->setExtensionAttributes($extensionAttributes);
            }

            $order->setData('nowpost_sync_status', 'skipped');
            $order->setData('nowpost_sync_error', 'NowPost module inactive or token not configured');
            $order->setData('nowpost_order_id', '');
            $order->setData('nowpost_order_number', '');
            $this->orderRepository->save($order);

            $this->logger->info('NowPost: Sync skipped - inactive/missing token', [
                'order_id'     => $orderId,
                'increment_id' => $order->getIncrementId(),
                'reason'       => $reason,
            ]);

            return;
        }

        // Build payload
        $billingAddress = $order->getBillingAddress();
        $rawPhone = $billingAddress !== null ? (string) $billingAddress->getTelephone() : '';
        $normalizedPhone = $this->phoneNormalizer->toE164($rawPhone);
        $receiverPhone = $normalizedPhone ?? $rawPhone;

        $payload = [
            'pickupPudoId'      => (string) $pickupId,
            'receiverEmail'     => (string) $order->getCustomerEmail(),
            'receiverFirstName' => (string) $order->getCustomerFirstname(),
            'receiverLastName'  => (string) $order->getCustomerLastname(),
            'receiverPhone'     => $receiverPhone,
            'externalOrderId'   => (string) $order->getIncrementId(),
            'note'              => (string) ($order->getCustomerNote() ?? ''),
            'items'             => $this->buildItems($order),
        ];

        $this->logger->info('NowPost: Syncing order to API', [
            'order_id'     => $orderId,
            'increment_id' => $order->getIncrementId(),
            'pickup_id'    => $pickupId,
        ]);

        $result = $this->apiClient->createOrder($payload);

        if ($result['success']) {
            if ($extensionAttributes !== null) {
                $extensionAttributes->setNowpostSyncStatus('success');
                $extensionAttributes->setNowpostOrderId((string) $result['order_id']);
                $extensionAttributes->setNowpostOrderNumber((string) $result['order_number']);
                $extensionAttributes->setNowpostSyncError('');
            }

            $order->setData('nowpost_sync_status', 'success');
            $order->setData('nowpost_sync_error', '');
            $order->setData('nowpost_order_id', (string) $result['order_id']);
            $order->setData('nowpost_order_number', (string) $result['order_number']);

            $this->logger->info('NowPost: Order synced successfully', [
                'order_id'            => $orderId,
                'nowpost_order_id'    => $result['order_id'],
                'nowpost_order_number' => $result['order_number'],
            ]);
        } else {
            if ($extensionAttributes !== null) {
                $extensionAttributes->setNowpostSyncStatus('failed');
                $extensionAttributes->setNowpostSyncError((string) $result['error']);
                $extensionAttributes->setNowpostOrderId('');
                $extensionAttributes->setNowpostOrderNumber('');
            }

            $order->setData('nowpost_sync_status', 'failed');
            $order->setData('nowpost_sync_error', (string) $result['error']);
            $order->setData('nowpost_order_id', '');
            $order->setData('nowpost_order_number', '');

            $this->logger->error('NowPost: Order sync failed', [
                'order_id' => $orderId,
                'error'    => $result['error'],
            ]);
        }

        if ($extensionAttributes !== null) {
            $order->setExtensionAttributes($extensionAttributes);
        }
        $this->orderRepository->save($order);
    }

    /**
     * Build the items array from visible order items.
     *
     * @param \Magento\Sales\Model\Order $order
     * @return array<int, array{description: string, quantity: int, value: float}>
     */
    private function buildItems($order): array
    {
        $items = [];

        foreach ($order->getAllVisibleItems() as $item) {
            $items[] = [
                'description' => (string) $item->getName(),
                'quantity'    => (int) $item->getQtyOrdered(),
                'value'       => (float) $item->getPrice(),
            ];
        }

        return $items;
    }
}
