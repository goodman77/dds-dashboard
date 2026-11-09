<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\ActivityLogModel;
use App\Models\InventoryModel;

class Dashboard extends BaseController
{
    public function index()
    {
        $inventory = model(InventoryModel::class);
        $logs      = model(ActivityLogModel::class);
        $threshold = service('appSettings')->lowStockThreshold();

        $shopifyStats = $inventory->getShopifyInStats();

        return view('dashboard/index', [
            'title'             => 'Dashboard',
            'totalRows'         => $inventory->countAllResults(),
            'zeroQuantityCount' => $inventory->countZeroQuantity(),
            'lowStockCount'     => $inventory->countLowStock($threshold),
            'lowStockThreshold' => $threshold,
            'lastSyncedAt'      => $inventory->getLastSyncedAt(),
            'net32Stats'        => $inventory->getNet32Stats(),
            'shopifyInStats'    => $shopifyStats,
            'lastNet32Check'    => $inventory->getLastNet32CheckedAt(),
            'lastShipStationCheck' => $inventory->getLastShipStationCheckedAt(),
            'lastShopifyCheck'  => $inventory->getLastShopifyCheckedAt(),
            'lastShopifyQtySync'=> $inventory->getLastShopifyQtySyncedAt(),
            'recentLogs'        => $logs->getRecent(5),
            'actionLabels'      => $logs->actionLabels(),
        ]);
    }
}
