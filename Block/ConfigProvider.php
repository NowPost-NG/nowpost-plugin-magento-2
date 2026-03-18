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

namespace NowPost\ClickCollect\Block;

use Magento\Checkout\Model\ConfigProviderInterface;
use Magento\Framework\UrlInterface;
use NowPost\ClickCollect\Model\Config;

/**
 * Checkout config provider for NowPost Click & Collect.
 *
 * Injects widget configuration into window.checkoutConfig.nowpost so the
 * KnockoutJS component can initialise the map widget without additional
 * AJAX calls.
 */
class ConfigProvider implements ConfigProviderInterface
{
    /**
     * @var Config
     */
    private Config $config;

    /**
     * @var UrlInterface
     */
    private UrlInterface $urlBuilder;

    /**
     * @param Config       $config
     * @param UrlInterface $urlBuilder
     */
    public function __construct(
        Config $config,
        UrlInterface $urlBuilder
    ) {
        $this->config     = $config;
        $this->urlBuilder = $urlBuilder;
    }

    /**
     * {@inheritdoc}
     */
    public function getConfig(): array
    {
        return [
            'nowpost' => [
                'token'            => $this->config->getToken(),
                'mapsUrl'          => $this->config->getMapsUrl(),
                'accentColor'      => $this->config->getAccentColor(),
                'logoUrl'          => $this->config->getLogoUrl(),
                'markerUrl'        => $this->config->getMarkerUrl(),
                'initialZoom'      => $this->config->getInitialZoom(),
                'requireSelection' => $this->config->isRequireSelection(),
                'ajaxUrl'          => $this->urlBuilder->getUrl('nowpost/ajax/updatefee'),
            ]
        ];
    }
}
