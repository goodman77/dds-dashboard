<?php

namespace Config;

use CodeIgniter\Config\BaseService;

/**
 * Services Configuration file.
 */
class Services extends BaseService
{
    public static function net32(bool $getShared = true): \App\Libraries\Net32\Net32
    {
        return static::net32Store('lv', $getShared);
    }

    public static function net32Store(string $store = 'lv', bool $getShared = true): \App\Libraries\Net32\Net32
    {
        $store = strtolower(trim($store));

        if ($store === '') {
            $store = 'lv';
        }

        $cacheKey = 'net32store_' . $store;

        if ($getShared && isset(static::$instances[$cacheKey])) {
            return static::$instances[$cacheKey];
        }

        $config = config('Net32');
        $instance = new \App\Libraries\Net32\Net32(
            new \App\Libraries\Net32\Net32Client($config, $config->subscriptionKeyFor($store)),
            $config,
        );

        if ($getShared) {
            static::$instances[$cacheKey] = $instance;
        }

        return $instance;
    }

    public static function googleSheets(bool $getShared = true): \App\Libraries\GoogleSheets\GoogleSheetsClient
    {
        if ($getShared) {
            return static::getSharedInstance('googleSheets');
        }

        return new \App\Libraries\GoogleSheets\GoogleSheetsClient(config('GoogleSheets'));
    }

    public static function inventoryImport(bool $getShared = true): \App\Services\InventoryImportService
    {
        if ($getShared) {
            return static::getSharedInstance('inventoryImport');
        }

        return new \App\Services\InventoryImportService(
            static::googleSheets(false),
            model(\App\Models\InventoryModel::class),
            static::net32(false)->products(),
            new \App\Services\InventorySheetParser(),
        );
    }

    public static function inventoryReconcile(bool $getShared = true): \App\Services\InventoryReconcileFromSheetsService
    {
        if ($getShared) {
            return static::getSharedInstance('inventoryReconcile');
        }

        return new \App\Services\InventoryReconcileFromSheetsService(
            static::googleSheets(false),
            model(\App\Models\InventoryModel::class),
            static::net32(false)->products(),
            new \App\Services\InventorySheetParser(),
        );
    }

    public static function inventoryFullSync(bool $getShared = true): \App\Services\InventoryFullSyncService
    {
        if ($getShared) {
            return static::getSharedInstance('inventoryFullSync');
        }

        return new \App\Services\InventoryFullSyncService(
            static::inventoryReconcile(false),
            static::inventoryQtySync(false),
            static::inventoryShipStationCheck(false),
        );
    }

    public static function binLocationSync(bool $getShared = true): \App\Services\BinLocationSyncService
    {
        if ($getShared) {
            return static::getSharedInstance('binLocationSync');
        }

        return new \App\Services\BinLocationSyncService(
            static::inventoryReconcile(false),
        );
    }

    public static function inventoryImportJob(bool $getShared = true): \App\Services\InventoryImportJobService
    {
        if ($getShared) {
            return static::getSharedInstance('inventoryImportJob');
        }

        return new \App\Services\InventoryImportJobService(
            model(\App\Models\InventoryImportJobModel::class),
            static::inventoryImport(false),
        );
    }

    public static function shipStation(bool $getShared = true): \App\Libraries\ShipStation\ShipStation
    {
        if ($getShared) {
            return static::getSharedInstance('shipStation');
        }

        $config = config('ShipStation');

        return new \App\Libraries\ShipStation\ShipStation(
            new \App\Libraries\ShipStation\ShipStationClient($config),
            $config,
        );
    }

    public static function shopify(bool $getShared = true): \App\Libraries\Shopify\Shopify
    {
        if ($getShared) {
            return static::getSharedInstance('shopify');
        }

        $config = config('Shopify');

        return new \App\Libraries\Shopify\Shopify(
            new \App\Libraries\Shopify\ShopifyClient($config),
            $config,
        );
    }

    public static function inventoryShopifyMatch(bool $getShared = true): \App\Services\InventoryShopifyMatchService
    {
        if ($getShared) {
            return static::getSharedInstance('inventoryShopifyMatch');
        }

        return new \App\Services\InventoryShopifyMatchService(
            model(\App\Models\InventoryModel::class),
            static::shopify(false),
        );
    }

    public static function inventoryShopifyMatchJob(bool $getShared = true): \App\Services\InventoryShopifyMatchJobService
    {
        if ($getShared) {
            return static::getSharedInstance('inventoryShopifyMatchJob');
        }

        return new \App\Services\InventoryShopifyMatchJobService(
            model(\App\Models\InventoryShopifyMatchJobModel::class),
            static::inventoryShopifyMatch(false),
        );
    }

    public static function inventoryShopifyQtySync(bool $getShared = true): \App\Services\InventoryShopifyQtySyncService
    {
        if ($getShared) {
            return static::getSharedInstance('inventoryShopifyQtySync');
        }

        return new \App\Services\InventoryShopifyQtySyncService(
            model(\App\Models\InventoryModel::class),
            static::shopify(false),
        );
    }

    public static function inventoryShopifyQtySyncJob(bool $getShared = true): \App\Services\InventoryShopifyQtySyncJobService
    {
        if ($getShared) {
            return static::getSharedInstance('inventoryShopifyQtySyncJob');
        }

        return new \App\Services\InventoryShopifyQtySyncJobService(
            model(\App\Models\InventoryShopifyQtySyncJobModel::class),
            static::inventoryShopifyQtySync(false),
        );
    }

    public static function inventoryShopifyOrderSync(bool $getShared = true): \App\Services\InventoryShopifyOrderSyncService
    {
        if ($getShared) {
            return static::getSharedInstance('inventoryShopifyOrderSync');
        }

        return new \App\Services\InventoryShopifyOrderSyncService(
            model(\App\Models\InventoryModel::class),
            model(\App\Models\ShopifyOrderEventModel::class),
            static::inventoryQuantityCheck(false),
            static::inventoryShopifyQtySync(false),
            static::shopify(false),
        );
    }

    public static function shipStationLocationCheck(bool $getShared = true): \App\Services\ShipStationLocationCheckService
    {
        if ($getShared) {
            return static::getSharedInstance('shipStationLocationCheck');
        }

        return new \App\Services\ShipStationLocationCheckService(
            model(\App\Models\InventoryModel::class),
            static::shipStation()->inventory(),
        );
    }

    public static function shipStationLocationSync(bool $getShared = true): \App\Services\ShipStationLocationSyncService
    {
        if ($getShared) {
            return static::getSharedInstance('shipStationLocationSync');
        }

        return new \App\Services\ShipStationLocationSyncService(
            model(\App\Models\InventoryModel::class),
            static::shipStation()->inventory(),
            static::shipStationLocationCheck(false),
        );
    }

    public static function inventoryQuantityCheck(bool $getShared = true): \App\Services\InventoryQuantityCheckService
    {
        if ($getShared) {
            return static::getSharedInstance('inventoryQuantityCheck');
        }

        return new \App\Services\InventoryQuantityCheckService(
            model(\App\Models\InventoryModel::class),
        );
    }

    public static function inventoryQtySync(bool $getShared = true): \App\Services\InventoryQuantitySyncService
    {
        if ($getShared) {
            return static::getSharedInstance('inventoryQtySync');
        }

        return new \App\Services\InventoryQuantitySyncService(
            model(\App\Models\InventoryModel::class),
            static::inventoryQuantityCheck(false),
        );
    }

    public static function inventoryShipStationCheck(bool $getShared = true): \App\Services\InventoryShipStationCheckService
    {
        if ($getShared) {
            return static::getSharedInstance('inventoryShipStationCheck');
        }

        return new \App\Services\InventoryShipStationCheckService(
            model(\App\Models\InventoryModel::class),
            static::shipStationLocationSync(false),
        );
    }

    public static function inventoryShipStationCheckJob(bool $getShared = true): \App\Services\InventoryShipStationCheckJobService
    {
        if ($getShared) {
            return static::getSharedInstance('inventoryShipStationCheckJob');
        }

        return new \App\Services\InventoryShipStationCheckJobService(
            model(\App\Models\InventoryShipStationCheckJobModel::class),
            static::inventoryShipStationCheck(false),
        );
    }

    public static function inventoryQtySyncJob(bool $getShared = true): \App\Services\InventoryQuantitySyncJobService
    {
        if ($getShared) {
            return static::getSharedInstance('inventoryQtySyncJob');
        }

        return new \App\Services\InventoryQuantitySyncJobService(
            model(\App\Models\InventoryQuantitySyncJobModel::class),
            static::inventoryQtySync(false),
        );
    }

    public static function activityLog(bool $getShared = true): \App\Services\ActivityLogService
    {
        if ($getShared) {
            return static::getSharedInstance('activityLog');
        }

        return new \App\Services\ActivityLogService(
            model(\App\Models\ActivityLogModel::class),
        );
    }

    public static function appSettings(bool $getShared = true): \App\Services\AppSettingsService
    {
        if ($getShared) {
            return static::getSharedInstance('appSettings');
        }

        return new \App\Services\AppSettingsService(
            model(\App\Models\AppSettingModel::class),
        );
    }

    public static function userManagement(bool $getShared = true): \App\Services\UserManagementService
    {
        if ($getShared) {
            return static::getSharedInstance('userManagement');
        }

        return new \App\Services\UserManagementService(
            model(\App\Models\UserModel::class),
        );
    }

    public static function userProfile(bool $getShared = true): \App\Services\UserProfileService
    {
        if ($getShared) {
            return static::getSharedInstance('userProfile');
        }

        return new \App\Services\UserProfileService(
            model(\App\Models\UserModel::class),
        );
    }
}
