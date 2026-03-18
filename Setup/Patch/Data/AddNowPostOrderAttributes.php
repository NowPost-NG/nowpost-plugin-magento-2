<?php

declare(strict_types=1);

namespace NowPost\ClickCollect\Setup\Patch\Data;

use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;
use Magento\Framework\Setup\Patch\PatchVersionInterface;
use Magento\Sales\Setup\SalesSetupFactory;

/**
 * Data patch to add NowPost pickup and sync columns to the sales_order flat table.
 *
 * Uses SalesSetupFactory (flat-table pattern) instead of EAV — sales entities
 * in Magento 2 store attributes directly on the sales_order table.
 */
class AddNowPostOrderAttributes implements DataPatchInterface, PatchVersionInterface
{
    /**
     * @var ModuleDataSetupInterface
     */
    private ModuleDataSetupInterface $moduleDataSetup;

    /**
     * @var SalesSetupFactory
     */
    private SalesSetupFactory $salesSetupFactory;

    /**
     * @param ModuleDataSetupInterface $moduleDataSetup
     * @param SalesSetupFactory        $salesSetupFactory
     */
    public function __construct(
        ModuleDataSetupInterface $moduleDataSetup,
        SalesSetupFactory $salesSetupFactory
    ) {
        $this->moduleDataSetup = $moduleDataSetup;
        $this->salesSetupFactory = $salesSetupFactory;
    }

    /**
     * {@inheritdoc}
     */
    public function apply(): self
    {
        $this->moduleDataSetup->startSetup();

        $salesSetup = $this->salesSetupFactory->create(['setup' => $this->moduleDataSetup]);

        $attributes = [
            'nowpost_pickup_id' => [
                'type' => 'varchar',
                'length' => 255,
                'grid' => false,
            ],
            'nowpost_pickup_name' => [
                'type' => 'varchar',
                'length' => 255,
                'grid' => false,
            ],
            'nowpost_pickup_address' => [
                'type' => 'varchar',
                'length' => 512,
                'grid' => false,
            ],
            'nowpost_pickup_fee' => [
                'type' => 'varchar',
                'length' => 32,
                'grid' => false,
            ],
            'nowpost_pickup_currency' => [
                'type' => 'varchar',
                'length' => 3,
                'grid' => false,
            ],
            'nowpost_pickup_eta' => [
                'type' => 'varchar',
                'length' => 255,
                'grid' => false,
            ],
            'nowpost_pickup_data' => [
                'type' => 'text',
                'length' => null,
                'grid' => false,
            ],
            'nowpost_sync_status' => [
                'type' => 'varchar',
                'length' => 32,
                'grid' => false,
            ],
            'nowpost_sync_error' => [
                'type' => 'text',
                'length' => null,
                'grid' => false,
            ],
            'nowpost_order_id' => [
                'type' => 'varchar',
                'length' => 255,
                'grid' => false,
            ],
            'nowpost_order_number' => [
                'type' => 'varchar',
                'length' => 255,
                'grid' => false,
            ],
        ];

        foreach ($attributes as $code => $options) {
            $salesSetup->addAttribute('order', $code, $options);
        }

        $this->moduleDataSetup->endSetup();

        return $this;
    }

    /**
     * {@inheritdoc}
     */
    public static function getDependencies(): array
    {
        return [];
    }

    /**
     * {@inheritdoc}
     */
    public static function getVersion(): string
    {
        return '0.0.1';
    }

    /**
     * {@inheritdoc}
     */
    public function getAliases(): array
    {
        return [];
    }
}
