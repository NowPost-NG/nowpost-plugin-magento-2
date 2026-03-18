<?php

declare(strict_types=1);

namespace NowPost\ClickCollect\Controller\Ajax;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\CsrfAwareActionInterface;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\Request\InvalidRequestException;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Data\Form\FormKey\Validator as FormKeyValidator;
use Psr\Log\LoggerInterface;

/**
 * AJAX endpoint for updating the NowPost pickup fee on the quote.
 *
 * URL: nowpost/ajax/updatefee (POST only, CSRF-protected).
 *
 * Receives pickup-point data from the checkout widget, stores it on the
 * quote shipping address extension attributes, and triggers a totals
 * recalculation so the new fee is reflected immediately.
 */
class UpdateFee implements HttpPostActionInterface, CsrfAwareActionInterface
{
    /**
     * @var RequestInterface
     */
    private RequestInterface $request;

    /**
     * @var JsonFactory
     */
    private JsonFactory $jsonFactory;

    /**
     * @var FormKeyValidator
     */
    private FormKeyValidator $formKeyValidator;

    /**
     * @var CheckoutSession
     */
    private CheckoutSession $checkoutSession;

    /**
     * @var LoggerInterface
     */
    private LoggerInterface $logger;

    private DirectoryList $directoryList;

    /**
     * @param RequestInterface $request
     * @param JsonFactory      $jsonFactory
     * @param FormKeyValidator $formKeyValidator
     * @param CheckoutSession  $checkoutSession
     * @param LoggerInterface  $logger
     */
    public function __construct(
        RequestInterface $request,
        JsonFactory $jsonFactory,
        FormKeyValidator $formKeyValidator,
        CheckoutSession $checkoutSession,
        LoggerInterface $logger,
        DirectoryList $directoryList
    ) {
        $this->request = $request;
        $this->jsonFactory = $jsonFactory;
        $this->formKeyValidator = $formKeyValidator;
        $this->checkoutSession = $checkoutSession;
        $this->logger = $logger;
        $this->directoryList = $directoryList;
    }

    /**
     * @inheritDoc
     */
    public function createCsrfValidationException(RequestInterface $request): ?InvalidRequestException
    {
        /** @var Json $result */
        $result = $this->jsonFactory->create();
        $result->setData(['success' => false, 'message' => 'Invalid form key']);

        return new InvalidRequestException($result);
    }

    /**
     * @inheritDoc
     */
    public function validateForCsrf(RequestInterface $request): ?bool
    {
        return $this->formKeyValidator->validate($request);
    }

    /**
     * Store pickup data on the quote and recalculate totals.
     *
     * Expected POST params:
     *   - fee           (float)  Shipping cost from the widget
     *   - currency      (string) Currency code (e.g. NGN)
     *   - pickup_id     (string) NowPost pickup-point identifier
     *   - pickup_name   (string) Human-readable pickup-point name
     *   - pickup_address (string) Full address of the pickup point
     *   - pickup_eta    (string) Estimated time of availability
     *
     * @return Json
     */
    public function execute(): Json
    {
        /** @var Json $result */
        $result = $this->jsonFactory->create();

        try {
            $fee = (float) $this->request->getParam('fee', 0);
            $currency = (string) $this->request->getParam('currency', '');
            $pickupId = (string) $this->request->getParam('pickup_id', '');
            $pickupName = (string) $this->request->getParam('pickup_name', '');
            $pickupAddress = (string) $this->request->getParam('pickup_address', '');
            $pickupEta = (string) $this->request->getParam('pickup_eta', '');

            $quote = $this->checkoutSession->getQuote();
            $shippingAddress = $quote->getShippingAddress();
            $extensionAttributes = $shippingAddress->getExtensionAttributes();

            if ($extensionAttributes === null) {
                $this->logger->warning('NowPost: Extension attributes unavailable on shipping address');
                $result->setData([
                    'success' => false,
                    'message' => 'Shipping address extension attributes are unavailable. Please refresh and try again.',
                ]);
                return $result;
            }

            $extensionAttributes->setNowpostPickupId($pickupId);
            $extensionAttributes->setNowpostPickupFee($fee);
            $extensionAttributes->setNowpostPickupCurrency($currency);
            $extensionAttributes->setNowpostPickupName($pickupName);
            $extensionAttributes->setNowpostPickupAddress($pickupAddress);
            $extensionAttributes->setNowpostPickupEta($pickupEta);

            $shippingAddress->setExtensionAttributes($extensionAttributes);
            $shippingAddress->setData('nowpost_pickup_id', $pickupId);
            $shippingAddress->setData('nowpost_pickup_fee', $fee);
            $shippingAddress->setData('nowpost_pickup_currency', $currency);
            $shippingAddress->setData('nowpost_pickup_name', $pickupName);
            $shippingAddress->setData('nowpost_pickup_address', $pickupAddress);
            $shippingAddress->setData('nowpost_pickup_eta', $pickupEta);

            // Force shipping rate recalculation with the new fee
            $shippingAddress->setCollectShippingRates(true);
            $quote->collectTotals()->save();

            $this->logger->info('NowPost: Updated pickup fee', [
                'fee'       => $fee,
                'currency'  => $currency,
                'pickup_id' => $pickupId,
            ]);

            $this->appendEphemeralLog('set', [
                'quote_id' => (int) $quote->getId(),
                'pickup_id' => $pickupId,
                'fee' => $fee,
                'currency' => $currency,
            ]);

            $result->setData([
                'success'   => true,
                'fee'       => $fee,
                'currency'  => $currency,
                'pickup_id' => $pickupId,
            ]);
        } catch (\Exception $e) {
            $this->logger->error('NowPost: Failed to update pickup fee', [
                'error' => $e->getMessage(),
            ]);

            $this->appendEphemeralLog('set_error', [
                'message' => $e->getMessage(),
            ]);

            $result->setData([
                'success' => false,
                'message' => $e->getMessage(),
            ]);
        }

        return $result;
    }

    private function appendEphemeralLog(string $event, array $context): void
    {
        try {
            $line = json_encode([
                'timestamp' => gmdate('c'),
                'event' => $event,
                'source' => 'update_fee',
                'context' => $context,
            ], JSON_UNESCAPED_SLASHES);

            if ($line === false) {
                return;
            }

            $logFile = rtrim($this->directoryList->getPath(DirectoryList::LOG), '/') . '/nowpost-ephemeral.log';
            file_put_contents($logFile, $line . PHP_EOL, FILE_APPEND);
        } catch (\Throwable $e) {
            $this->logger->debug('NowPost: Failed to append ephemeral log in UpdateFee: ' . $e->getMessage());
        }
    }
}
