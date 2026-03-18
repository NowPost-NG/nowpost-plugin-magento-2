<?php

declare(strict_types=1);

namespace NowPost\ClickCollect\Model\Carrier;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Quote\Model\Quote\Address\RateRequest;
use Magento\Quote\Model\Quote\Address\RateResult\ErrorFactory;
use Magento\Quote\Model\Quote\Address\RateResult\MethodFactory;
use Magento\Shipping\Model\Carrier\AbstractCarrier;
use Magento\Shipping\Model\Carrier\CarrierInterface;
use Magento\Shipping\Model\Rate\ResultFactory;
use Psr\Log\LoggerInterface;

/**
 * NowPost Click & Collect shipping carrier.
 *
 * Returns a single flat-rate shipping method whose fee comes from the
 * pickup-point widget (stored as an extension attribute on the quote
 * shipping address). Falls back to the configured default price.
 */
class NowPostPudo extends AbstractCarrier implements CarrierInterface
{
    /**
     * Carrier code — must match config.xml path carriers/nowpost_pudo.
     *
     * @var string
     */
    protected $_code = 'nowpost_pudo';

    /**
     * Fixed-rate carrier (no per-item/per-weight calculation).
     *
     * @var bool
     */
    protected $_isFixed = true;

    /**
     * @var ResultFactory
     */
    private ResultFactory $rateResultFactory;

    /**
     * @var MethodFactory
     */
    private MethodFactory $rateMethodFactory;

    /**
     * @var CheckoutSession
     */
    private CheckoutSession $checkoutSession;

    /**
     * @param ScopeConfigInterface $scopeConfig
     * @param ErrorFactory         $rateErrorFactory
     * @param LoggerInterface      $logger
     * @param ResultFactory        $rateResultFactory
     * @param MethodFactory        $rateMethodFactory
     * @param CheckoutSession      $checkoutSession
     * @param array<mixed>         $data
     */
    public function __construct(
        ScopeConfigInterface $scopeConfig,
        ErrorFactory $rateErrorFactory,
        LoggerInterface $logger,
        ResultFactory $rateResultFactory,
        MethodFactory $rateMethodFactory,
        CheckoutSession $checkoutSession,
        array $data = []
    ) {
        parent::__construct($scopeConfig, $rateErrorFactory, $logger, $data);
        $this->rateResultFactory = $rateResultFactory;
        $this->rateMethodFactory = $rateMethodFactory;
        $this->checkoutSession = $checkoutSession;
    }

    /**
     * Check whether the carrier is active and has a valid token.
     *
     * @return bool
     */
    public function isActive(): bool
    {
        if (!$this->getConfigFlag('active')) {
            return false;
        }

        if (empty($this->getConfigData('token'))) {
            return false;
        }

        return true;
    }

    /**
     * Collect shipping rates.
     *
     * Returns a single method whose cost is read from the quote shipping
     * address extension attribute `nowpost_pickup_fee`. If no fee has been
     * set yet (the customer hasn't chosen a pickup point), the configured
     * default price is used.
     *
     * @param RateRequest $request
     * @return \Magento\Shipping\Model\Rate\Result|false
     */
    public function collectRates(RateRequest $request)
    {
        if (!$this->isActive()) {
            return false;
        }

        $fee = null;

        try {
            $quote = $this->checkoutSession->getQuote();
            $shippingAddress = $quote->getShippingAddress();
            $fee = $shippingAddress->getData('nowpost_pickup_fee');

            if ($fee === null || $fee === '') {
                $extensionAttributes = $shippingAddress->getExtensionAttributes();

                if ($extensionAttributes !== null) {
                    $fee = $extensionAttributes->getNowpostPickupFee();
                }
            }
        } catch (\Exception $e) {
            $this->_logger->debug('NowPost: Could not read pickup fee from quote: ' . $e->getMessage());
        }

        $hasSelectedPickupFee = $fee !== null && $fee !== '';

        $cost = $hasSelectedPickupFee
            ? (float)$fee
            : (float)$this->getConfigData('price');

        $methodTitle = (string)$this->getConfigData('name');

        /** @var \Magento\Shipping\Model\Rate\Result $result */
        $result = $this->rateResultFactory->create();

        /** @var \Magento\Quote\Model\Quote\Address\RateResult\Method $method */
        $method = $this->rateMethodFactory->create();
        $method->setCarrier($this->_code);
        $method->setCarrierTitle($this->getConfigData('title'));
        $method->setMethod($this->_code);
        $method->setMethodTitle($methodTitle);
        $method->setPrice($cost);
        $method->setCost($cost);

        $result->append($method);

        return $result;
    }

    /**
     * Return allowed shipping methods.
     *
     * @return array<string, string>
     */
    public function getAllowedMethods(): array
    {
        return ['nowpost_pudo' => $this->getConfigData('name')];
    }
}
