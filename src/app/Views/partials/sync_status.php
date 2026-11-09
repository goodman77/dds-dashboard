<?php
/**
 * Compact inventory/sync status strip used on Dashboard + Inventory.
 *
 * @var int|null    $totalRows
 * @var string|null $lastSheetsSyncAt
 * @var string|null $lastNet32QtySyncAt
 * @var string|null $lastShipStationCheckAt
 * @var string|null $lastShopifyCheckAt
 * @var string|null $lastShopifyQtySyncAt
 * @var bool        $showInventoryCount
 * @var bool        $showSheetsSync
 */
$totalRows               = $totalRows ?? null;
$lastSheetsSyncAt        = $lastSheetsSyncAt ?? null;
$lastNet32QtySyncAt      = $lastNet32QtySyncAt ?? null;
$lastShipStationCheckAt  = $lastShipStationCheckAt ?? null;
$lastShopifyCheckAt      = $lastShopifyCheckAt ?? null;
$lastShopifyQtySyncAt    = $lastShopifyQtySyncAt ?? null;
$showInventoryCount      = $showInventoryCount ?? ($totalRows !== null);
$showSheetsSync          = $showSheetsSync ?? false;

$items = [];

if ($showInventoryCount) {
    $items[] = [
        'label'   => 'Inventory rows',
        'value'   => number_format((int) $totalRows),
        'icon'    => 'bi-grid-3x3-gap',
        'tone'    => 'primary',
        'id'      => null,
        'isCount' => true,
    ];
}

$formatSyncTime = static function (?string $value): string {
    return $value ? format_log_datetime($value) : 'Not run yet';
};

if ($showSheetsSync) {
    $items[] = [
        'label'   => 'Google Sheets',
        'value'   => $formatSyncTime($lastSheetsSyncAt),
        'icon'    => 'bi-file-earmark-spreadsheet',
        'tone'    => 'success',
        'id'      => null,
        'isCount' => false,
    ];
}

$items[] = [
    'label'   => 'Net32 qty',
    'value'   => $formatSyncTime($lastNet32QtySyncAt),
    'icon'    => 'bi-cloud-check',
    'tone'    => 'warning',
    'id'      => 'last-net32-qty-sync-at',
    'isCount' => false,
];

$items[] = [
    'label'   => 'ShipStation',
    'value'   => $formatSyncTime($lastShipStationCheckAt),
    'icon'    => 'bi-geo-alt',
    'tone'    => 'info',
    'id'      => 'last-shipstation-check-at',
    'isCount' => false,
];

$items[] = [
    'label'   => 'Shopify match',
    'value'   => $formatSyncTime($lastShopifyCheckAt),
    'icon'    => 'bi-bag-check',
    'tone'    => 'secondary',
    'id'      => 'last-shopify-check-at',
    'isCount' => false,
];

$items[] = [
    'label'   => 'Shopify qty',
    'value'   => $formatSyncTime($lastShopifyQtySyncAt),
    'icon'    => 'bi-bag-plus',
    'tone'    => 'info',
    'id'      => 'last-shopify-qty-sync-at',
    'isCount' => false,
];

$colClass = count($items) >= 5 ? 'col-xl col-md-4 col-sm-6' : 'col-md';
?>
<div class="card mb-3 sync-status-card">
    <div class="card-header py-2">
        <strong class="sync-status-title">Sync status</strong>
    </div>
    <div class="card-body py-3">
        <div class="row g-3">
            <?php foreach ($items as $item) : ?>
                <div class="<?= esc($colClass) ?>">
                    <div class="d-flex align-items-start gap-2 h-100">
                        <span class="sync-status-icon text-bg-<?= esc($item['tone']) ?>">
                            <i class="bi <?= esc($item['icon']) ?>"></i>
                        </span>
                        <div class="min-w-0">
                            <div class="sync-status-label mb-0"><strong><?= esc($item['label']) ?></strong></div>
                            <div
                                class="sync-status-value text-break <?= $item['isCount'] ? 'fs-5' : 'small' ?>"
                                <?php if ($item['id'] !== null) : ?>id="<?= esc($item['id']) ?>"<?php endif ?>
                            >
                                <?= esc($item['value']) ?>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach ?>
        </div>
    </div>
</div>
<style>
    .sync-status-card .sync-status-title {
        font-size: 1rem !important;
        font-weight: bold !important;
        font-family: Arial, Helvetica, sans-serif !important;
        color: #000 !important;
        text-transform: none;
        letter-spacing: 0;
    }
    .sync-status-card .sync-status-label,
    .sync-status-card .sync-status-label strong {
        font-size: 0.95rem !important;
        font-weight: bold !important;
        font-family: Arial, Helvetica, sans-serif !important;
        color: #000 !important;
    }
    .sync-status-card .sync-status-value {
        font-weight: 600;
        color: var(--bs-body-color, #212529);
    }
    .sync-status-card .sync-status-icon {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 2rem;
        height: 2rem;
        border-radius: 0.5rem;
        flex-shrink: 0;
        font-size: 0.95rem;
    }
</style>
