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

namespace NowPost\ClickCollect\Api;

use Magento\Framework\HTTP\Client\Curl;
use NowPost\ClickCollect\Model\Config;
use Psr\Log\LoggerInterface;

/**
 * HTTP client for posting orders to the NowPost API.
 *
 * Posts order payloads to the NowPost orders endpoint and returns
 * a normalised result array. Never throws exceptions to the caller;
 * all errors are caught internally and returned as failure arrays.
 */
class NowPostApiClient
{
    private readonly Curl $curl;
    private readonly Config $config;
    private readonly LoggerInterface $logger;

    /**
     * @param Curl            $curl   Magento HTTP client (injected via DI)
     * @param Config          $config NowPost module configuration
     * @param LoggerInterface $logger PSR logger
     */
    public function __construct(
        Curl $curl,
        Config $config,
        LoggerInterface $logger
    ) {
        $this->curl = $curl;
        $this->config = $config;
        $this->logger = $logger;
    }

    /**
     * Create an order in the NowPost API.
     *
     * @param  array $payload CreateOrderInput body (see ecommerce-plugin-blueprint)
     * @return array{success: bool, order_id: string, order_number: string, error: string}
     */
    public function createOrder(array $payload): array
    {
        try {
            if (!$this->config->isActive() || $this->config->getToken() === '') {
                return [
                    'success' => false,
                    'order_id' => '',
                    'order_number' => '',
                    'error' => 'NowPost not configured',
                ];
            }

            $baseUrl = rtrim($this->config->getApiBaseUrl(), '/');
            $url = $baseUrl . '/orders';
            $token = $this->config->getToken();

            $this->curl->setOption(CURLOPT_TIMEOUT, 30);
            $this->curl->setOption(CURLOPT_CONNECTTIMEOUT, 10);
            $this->curl->addHeader('Content-Type', 'application/json');
            $this->curl->addHeader('Authorization', 'Bearer ' . $token);

            $body = json_encode($payload, JSON_THROW_ON_ERROR);

            $this->logger->info('NowPostApiClient: Posting order to ' . $url);

            $this->curl->post($url, $body);

            $statusCode = $this->curl->getStatus();
            $responseBody = $this->curl->getBody();

            if ($statusCode >= 200 && $statusCode < 300) {
                $data = json_decode($responseBody, true) ?? [];
                $inner = $data['data'] ?? $data;

                $orderId = (string) ($inner['id'] ?? '');
                $orderNumber = (string) ($inner['orderNumber'] ?? $inner['order_number'] ?? '');

                $this->logger->debug('NowPost: Order created successfully', [
                    'url' => $url,
                    'status' => $statusCode,
                    'order_id' => $orderId,
                    'order_number' => $orderNumber,
                ]);

                return [
                    'success' => true,
                    'order_id' => $orderId,
                    'order_number' => $orderNumber,
                    'error' => '',
                ];
            }

            $errorMessage = sprintf(
                'NowPost API returned HTTP %d: %s',
                $statusCode,
                $responseBody
            );

            $this->logger->error('NowPost: Order creation failed', [
                'url' => $url,
                'status' => $statusCode,
                'response' => $responseBody,
            ]);

            return [
                'success' => false,
                'order_id' => '',
                'order_number' => '',
                'error' => $errorMessage,
            ];
        } catch (\Throwable $e) {
            $this->logger->error('NowPost: Order creation exception', [
                'url' => $url ?? '',
                'message' => $e->getMessage(),
            ]);

            return [
                'success' => false,
                'order_id' => '',
                'order_number' => '',
                'error' => $e->getMessage(),
            ];
        }
    }
}
