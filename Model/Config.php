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

namespace NowPost\ClickCollect\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * Config accessor for NowPost Click & Collect carrier settings.
 *
 * Provides typed getters for all carrier configuration values with support
 * for store-scoped reads. Derived URLs (maps_url, api_base_url) are computed
 * based on production_mode flag.
 */
class Config
{
    /**
     * Config path prefix for NowPost carrier settings.
     */
    const XML_PATH_PREFIX = 'carriers/nowpost_pudo/';

    /**
     * Config path for active flag.
     */
    const XML_PATH_ACTIVE = 'carriers/nowpost_pudo/active';

    /**
     * Config path for carrier title.
     */
    const XML_PATH_TITLE = 'carriers/nowpost_pudo/title';

    /**
     * Config path for API token.
     */
    const XML_PATH_TOKEN = 'carriers/nowpost_pudo/token';

    /**
     * Config path for production mode flag.
     */
    const XML_PATH_PRODUCTION_MODE = 'carriers/nowpost_pudo/production_mode';

    /**
     * Config path for require selection flag.
     */
    const XML_PATH_REQUIRE_SELECTION = 'carriers/nowpost_pudo/require_selection';

    /**
     * Config path for accent color.
     */
    const XML_PATH_ACCENT_COLOR = 'carriers/nowpost_pudo/accent_color';

    /**
     * Config path for logo URL.
     */
    const XML_PATH_LOGO_URL = 'carriers/nowpost_pudo/logo_url';

    /**
     * Config path for marker URL.
     */
    const XML_PATH_MARKER_URL = 'carriers/nowpost_pudo/marker_url';

    /**
     * Config path for initial zoom level.
     */
    const XML_PATH_INITIAL_ZOOM = 'carriers/nowpost_pudo/initial_zoom';

    /**
     * @var ScopeConfigInterface
     */
    private ScopeConfigInterface $scopeConfig;

    /**
     * Constructor.
     *
     * @param ScopeConfigInterface $scopeConfig
     */
    public function __construct(ScopeConfigInterface $scopeConfig)
    {
        $this->scopeConfig = $scopeConfig;
    }

    /**
     * Check if the carrier is active.
     *
     * @param int|null $storeId
     * @return bool
     */
    public function isActive(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_ACTIVE,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Get the carrier title.
     *
     * @param int|null $storeId
     * @return string
     */
    public function getTitle(?int $storeId = null): string
    {
        $value = $this->scopeConfig->getValue(
            self::XML_PATH_TITLE,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
        return (string)($value ?? '');
    }

    /**
     * Get the API token.
     *
     * @param int|null $storeId
     * @return string
     */
    public function getToken(?int $storeId = null): string
    {
        $value = $this->scopeConfig->getValue(
            self::XML_PATH_TOKEN,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
        return (string)($value ?? '');
    }

    /**
     * Check if production mode is enabled.
     *
     * @param int|null $storeId
     * @return bool
     */
    public function isProductionMode(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_PRODUCTION_MODE,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Check if pickup point selection is required.
     *
     * @param int|null $storeId
     * @return bool
     */
    public function isRequireSelection(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_REQUIRE_SELECTION,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Get the accent color for branding.
     *
     * @param int|null $storeId
     * @return string
     */
    public function getAccentColor(?int $storeId = null): string
    {
        $value = $this->scopeConfig->getValue(
            self::XML_PATH_ACCENT_COLOR,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
        return (string)($value ?? '');
    }

    /**
     * Get the logo URL.
     *
     * @param int|null $storeId
     * @return string
     */
    public function getLogoUrl(?int $storeId = null): string
    {
        $value = $this->scopeConfig->getValue(
            self::XML_PATH_LOGO_URL,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
        return (string)($value ?? '');
    }

    /**
     * Get the marker URL.
     *
     * @param int|null $storeId
     * @return string
     */
    public function getMarkerUrl(?int $storeId = null): string
    {
        $value = $this->scopeConfig->getValue(
            self::XML_PATH_MARKER_URL,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
        return (string)($value ?? '');
    }

    /**
     * Get the initial zoom level for the map.
     *
     * @param int|null $storeId
     * @return int|null
     */
    public function getInitialZoom(?int $storeId = null): ?int
    {
        $value = $this->scopeConfig->getValue(
            self::XML_PATH_INITIAL_ZOOM,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
        return $value !== null && $value !== '' ? (int)$value : null;
    }

    /**
     * Get the maps URL (derived from production_mode).
     *
     * @param int|null $storeId
     * @return string
     */
    public function getMapsUrl(?int $storeId = null): string
    {
        return $this->isProductionMode($storeId)
            ? 'https://maps.nowpost.com'
            : 'https://maps.staging.nowpost.com';
    }

    /**
     * Get the API base URL (derived from production_mode).
     *
     * @param int|null $storeId
     * @return string
     */
    public function getApiBaseUrl(?int $storeId = null): string
    {
        return $this->isProductionMode($storeId)
            ? 'https://api.nowpost.com/api/v1'
            : 'https://api.staging.nowpost.com/api/v1';
    }
}
