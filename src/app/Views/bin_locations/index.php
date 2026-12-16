<?= $this->extend('layouts/master') ?>

<?= $this->section('content') ?>

<div class="content-header">
    <div class="container-fluid">
        <div class="row mb-2 align-items-center">
            <div class="col-sm-6">
                <h1 class="m-0">Inventory</h1>
                <p class="text-muted small mb-0">One row per SKU — rack, bin, and Net32 product details</p>
            </div>
            <div class="col-sm-6 text-sm-end mt-2 mt-sm-0">
                <div class="d-inline-flex flex-wrap justify-content-sm-end align-items-center gap-2">
                    <button type="button" class="btn btn-success btn-sm" id="inventory-add-btn">
                        <i class="bi bi-plus-lg"></i> Add Main SKU
                    </button>

                    <div class="btn-group">
                        <button
                            type="button"
                            class="btn btn-outline-secondary btn-sm dropdown-toggle"
                            data-bs-toggle="dropdown"
                            aria-expanded="false"
                            id="google-sheets-menu-btn"
                        >
                            <i class="bi bi-table"></i> Google Sheets
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                            <li>
                                <a
                                    class="dropdown-item"
                                    href="<?= esc($spreadsheetUrl) ?>"
                                    target="_blank"
                                    rel="noopener"
                                >
                                    <i class="bi bi-box-arrow-up-right me-2 text-muted"></i>Open Bins spreadsheet
                                </a>
                            </li>
                            <?php if (! empty($warehouseSpreadsheetUrl)) : ?>
                            <li>
                                <a
                                    class="dropdown-item"
                                    href="<?= esc($warehouseSpreadsheetUrl) ?>"
                                    target="_blank"
                                    rel="noopener"
                                >
                                    <i class="bi bi-box-arrow-up-right me-2 text-muted"></i>Open Warehouse (WH) spreadsheet
                                </a>
                            </li>
                            <?php endif ?>
                            <li><hr class="dropdown-divider"></li>
                            <li>
                                <button
                                    type="button"
                                    class="dropdown-item"
                                    id="sheets-sync-btn"
                                    data-bs-toggle="modal"
                                    data-bs-target="#import-sheets-modal"
                                >
                                    <i class="bi bi-arrow-repeat me-2 text-primary"></i>Sync from Google Sheets
                                </button>
                            </li>
                        </ul>
                    </div>

                    <div class="btn-group">
                        <button
                            type="button"
                            class="btn btn-primary btn-sm dropdown-toggle"
                            data-bs-toggle="dropdown"
                            aria-expanded="false"
                            id="sync-check-menu-btn"
                        >
                            <i class="bi bi-cloud-check"></i> Sync &amp; Check
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                            <li>
                                <button
                                    type="button"
                                    class="dropdown-item"
                                    id="qty-sync-btn"
                                    data-bs-toggle="modal"
                                    data-bs-target="#qty-sync-modal"
                                >
                                    <i class="bi bi-cloud-download me-2 text-warning"></i>Net32 Qty Sync
                                </button>
                            </li>
                            <li>
                                <button
                                    type="button"
                                    class="dropdown-item"
                                    id="shipstation-check-btn"
                                    data-bs-toggle="modal"
                                    data-bs-target="#shipstation-check-modal"
                                >
                                    <i class="bi bi-geo-alt me-2 text-info"></i>ShipStation Location Sync
                                </button>
                            </li>
                            <li>
                                <button
                                    type="button"
                                    class="dropdown-item"
                                    id="shopify-match-btn"
                                    data-bs-toggle="modal"
                                    data-bs-target="#shopify-match-modal"
                                >
                                    <i class="bi bi-bag-check me-2 text-success"></i>Match Shopify Products
                                </button>
                            </li>
                            <li>
                                <button
                                    type="button"
                                    class="dropdown-item"
                                    id="shopify-qty-sync-btn"
                                    data-bs-toggle="modal"
                                    data-bs-target="#shopify-qty-sync-modal"
                                >
                                    <i class="bi bi-bag-plus me-2 text-info"></i>Sync Shopify Qty
                                </button>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<section class="content">
    <div class="container-fluid">

        <?php if (! empty($flashSuccess)) : ?>
            <div class="alert alert-success alert-dismissible fade show auto-dismiss-alert" role="alert">
                <?= esc($flashSuccess) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif ?>
        <?php if (! empty($flashError)) : ?>
            <div class="alert alert-danger alert-dismissible fade show auto-dismiss-alert" role="alert">
                <?= esc($flashError) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif ?>

        <div id="import-status-panel" class="alert alert-info d-none">
            <div class="d-flex justify-content-between align-items-center mb-2 gap-2">
                <div class="d-flex align-items-center gap-2">
                    <strong id="import-status-title">Google Sheets sync running...</strong>
                    <span id="import-status-badge" class="badge text-bg-info">running</span>
                </div>
                <button type="button" class="btn btn-outline-danger btn-sm d-none" id="import-cancel-btn">
                    <i class="bi bi-x-circle"></i> Cancel Import
                </button>
            </div>
            <div class="d-flex justify-content-between align-items-center mb-1">
                <span id="import-progress-label" class="small fw-semibold">0%</span>
                <span id="import-progress-remaining" class="small text-muted"></span>
            </div>
            <div class="progress mb-2" style="height: 1.25rem;" aria-label="Inventory import progress">
                <div
                    id="import-progress-bar"
                    class="progress-bar progress-bar-striped progress-bar-animated bg-primary"
                    role="progressbar"
                    aria-valuemin="0"
                    aria-valuemax="100"
                    aria-valuenow="0"
                    style="width: 0%"
                ></div>
            </div>
            <div id="import-status-counts" class="small fw-semibold mb-1"></div>
            <div id="import-status-message" class="small mb-0 text-muted"></div>
        </div>

        <div id="import-complete-panel" class="alert alert-success alert-dismissible fade show d-none" role="alert">
            <strong id="import-complete-title">Sync finished.</strong>
            <div id="import-complete-message" class="mb-0"></div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>

        <div id="qty-sync-status-panel" class="alert alert-warning d-none">
            <div class="d-flex justify-content-between align-items-center mb-2 gap-2">
                <div class="d-flex align-items-center gap-2">
                    <strong id="qty-sync-status-title">Net32 quantity sync running...</strong>
                    <span id="qty-sync-status-badge" class="badge text-bg-warning">running</span>
                </div>
                <button type="button" class="btn btn-outline-danger btn-sm d-none" id="qty-sync-cancel-btn">
                    <i class="bi bi-x-circle"></i> Cancel Sync
                </button>
            </div>
            <div class="d-flex justify-content-between align-items-center mb-1">
                <span id="qty-sync-progress-label" class="small fw-semibold">0%</span>
                <span id="qty-sync-progress-remaining" class="small text-muted"></span>
            </div>
            <div class="progress mb-2" style="height: 1.25rem;" aria-label="Net32 quantity sync progress">
                <div
                    id="qty-sync-progress-bar"
                    class="progress-bar progress-bar-striped progress-bar-animated bg-warning"
                    role="progressbar"
                    aria-valuemin="0"
                    aria-valuemax="100"
                    aria-valuenow="0"
                    style="width: 0%"
                ></div>
            </div>
            <div id="qty-sync-status-counts" class="small fw-semibold mb-1"></div>
            <div id="qty-sync-status-message" class="small mb-0 text-muted"></div>
        </div>

        <div id="qty-sync-complete-panel" class="alert alert-success alert-dismissible fade show d-none" role="alert">
            <strong id="qty-sync-complete-title">Quantity sync finished.</strong>
            <div id="qty-sync-complete-message" class="mb-0"></div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>

        <div id="shipstation-check-status-panel" class="alert alert-info d-none">
            <div class="d-flex justify-content-between align-items-center mb-2 gap-2">
                <div class="d-flex align-items-center gap-2">
                    <strong id="shipstation-check-status-title">ShipStation location sync running...</strong>
                    <span id="shipstation-check-status-badge" class="badge text-bg-info">running</span>
                </div>
                <button type="button" class="btn btn-outline-danger btn-sm d-none" id="shipstation-check-cancel-btn">
                    <i class="bi bi-x-circle"></i> Cancel Check
                </button>
            </div>
            <div class="d-flex justify-content-between align-items-center mb-1">
                <span id="shipstation-check-progress-label" class="small fw-semibold">0%</span>
                <span id="shipstation-check-progress-remaining" class="small text-muted"></span>
            </div>
            <div class="progress mb-2" style="height: 1.25rem;" aria-label="ShipStation location check progress">
                <div
                    id="shipstation-check-progress-bar"
                    class="progress-bar progress-bar-striped progress-bar-animated bg-info"
                    role="progressbar"
                    aria-valuemin="0"
                    aria-valuemax="100"
                    aria-valuenow="0"
                    style="width: 0%"
                ></div>
            </div>
            <div id="shipstation-check-status-counts" class="small fw-semibold mb-1"></div>
            <div id="shipstation-check-status-message" class="small mb-0 text-muted"></div>
        </div>

        <div id="shipstation-check-complete-panel" class="alert alert-success alert-dismissible fade show d-none" role="alert">
            <strong id="shipstation-check-complete-title">ShipStation location sync finished.</strong>
            <div id="shipstation-check-complete-message" class="mb-0"></div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>

        <div id="shopify-match-status-panel" class="alert alert-success d-none">
            <div class="d-flex justify-content-between align-items-center mb-2 gap-2">
                <div class="d-flex align-items-center gap-2">
                    <strong id="shopify-match-status-title">Shopify match running...</strong>
                    <span id="shopify-match-status-badge" class="badge text-bg-success">running</span>
                </div>
            </div>
            <div class="d-flex justify-content-between align-items-center mb-1">
                <span id="shopify-match-progress-label" class="small fw-semibold">0%</span>
            </div>
            <div class="progress mb-2" style="height: 1.25rem;" aria-label="Shopify match progress">
                <div
                    id="shopify-match-progress-bar"
                    class="progress-bar progress-bar-striped progress-bar-animated bg-success"
                    role="progressbar"
                    aria-valuemin="0"
                    aria-valuemax="100"
                    aria-valuenow="0"
                    style="width: 0%"
                ></div>
            </div>
            <div id="shopify-match-status-counts" class="small fw-semibold mb-1"></div>
            <div id="shopify-match-status-message" class="small mb-0 text-muted"></div>
        </div>

        <div id="shopify-match-complete-panel" class="alert alert-success alert-dismissible fade show d-none" role="alert">
            <strong id="shopify-match-complete-title">Shopify match finished.</strong>
            <div id="shopify-match-complete-message" class="mb-0"></div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>

        <div id="shopify-qty-sync-status-panel" class="alert alert-info d-none">
            <div class="d-flex justify-content-between align-items-center mb-2 gap-2">
                <div class="d-flex align-items-center gap-2">
                    <strong id="shopify-qty-sync-status-title">Shopify qty sync running...</strong>
                    <span id="shopify-qty-sync-status-badge" class="badge text-bg-info">running</span>
                </div>
            </div>
            <div class="d-flex justify-content-between align-items-center mb-1">
                <span id="shopify-qty-sync-progress-label" class="small fw-semibold">0%</span>
            </div>
            <div class="progress mb-2" style="height: 1.25rem;" aria-label="Shopify qty sync progress">
                <div
                    id="shopify-qty-sync-progress-bar"
                    class="progress-bar progress-bar-striped progress-bar-animated bg-info"
                    role="progressbar"
                    aria-valuemin="0"
                    aria-valuemax="100"
                    aria-valuenow="0"
                    style="width: 0%"
                ></div>
            </div>
            <div id="shopify-qty-sync-status-counts" class="small fw-semibold mb-1"></div>
            <div id="shopify-qty-sync-status-message" class="small mb-0 text-muted"></div>
        </div>

        <div id="shopify-qty-sync-complete-panel" class="alert alert-success alert-dismissible fade show d-none" role="alert">
            <strong id="shopify-qty-sync-complete-title">Shopify qty sync finished.</strong>
            <div id="shopify-qty-sync-complete-message" class="mb-0"></div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>

        <?= view('partials/sync_status', [
            'totalRows'              => $totalLocations,
            'lastNet32QtySyncAt'     => $lastNet32QtySyncAt ?? null,
            'lastShipStationCheckAt' => $lastShipStationCheckAt ?? null,
            'lastShopifyCheckAt'     => $lastShopifyCheckAt ?? null,
            'lastShopifyQtySyncAt'   => $lastShopifyQtySyncAt ?? null,
            'showInventoryCount'     => true,
            'showSheetsSync'         => false,
        ]) ?>

        <div class="card">
            <div class="card-header">
                <form method="get" action="<?= site_url('inventory') ?>" class="row g-2 align-items-end">
                    <div class="col-lg-2 col-md-4">
                        <label for="q" class="form-label small text-muted mb-1">Search</label>
                        <input
                            type="search"
                            id="q"
                            name="q"
                            class="form-control"
                            placeholder="Search SKU, name, rack, bin, or sheet..."
                            value="<?= esc($search) ?>"
                        >
                    </div>
                    <div class="col-lg-2 col-md-4">
                        <label for="sheet" class="form-label small text-muted mb-1">Sheet tab</label>
                        <select name="sheet" id="sheet" class="form-select">
                            <option value="">All sheets</option>
                            <?php foreach ($sheetNames as $name) : ?>
                                <option value="<?= esc($name) ?>" <?= $sheetFilter === $name ? 'selected' : '' ?>>
                                    <?= esc($name) ?>
                                </option>
                            <?php endforeach ?>
                        </select>
                    </div>
                    <div class="col-lg-2 col-md-4">
                        <label for="net32" class="form-label small text-muted mb-1">Net32 status</label>
                        <select name="net32" id="net32" class="form-select">
                            <option value="">All rows</option>
                            <option value="missing" <?= $net32Filter === 'missing' ? 'selected' : '' ?>>Missing in any store</option>
                            <option value="ok" <?= $net32Filter === 'ok' ? 'selected' : '' ?>>In Net32</option>
                            <option value="unchecked" <?= $net32Filter === 'unchecked' ? 'selected' : '' ?>>Not checked yet</option>
                        </select>
                    </div>
                    <div class="col-lg-2 col-md-4">
                        <label for="shipstation" class="form-label small text-muted mb-1">ShipStation status</label>
                        <select name="shipstation" id="shipstation" class="form-select">
                            <option value="">All rows</option>
                            <option value="missing" <?= ($shipStationFilter ?? '') === 'missing' ? 'selected' : '' ?>>Not in ShipStation</option>
                            <option value="ok" <?= ($shipStationFilter ?? '') === 'ok' ? 'selected' : '' ?>>In ShipStation</option>
                            <option value="wrong_warehouse" <?= ($shipStationFilter ?? '') === 'wrong_warehouse' ? 'selected' : '' ?>>Wrong warehouse</option>
                            <option value="mismatch" <?= ($shipStationFilter ?? '') === 'mismatch' ? 'selected' : '' ?>>Location mismatch</option>
                            <option value="unchecked" <?= ($shipStationFilter ?? '') === 'unchecked' ? 'selected' : '' ?>>Not checked</option>
                        </select>
                    </div>
                    <div class="col-lg-2 col-md-4">
                        <label for="shopify" class="form-label small text-muted mb-1">Shopify status</label>
                        <select name="shopify" id="shopify" class="form-select">
                            <option value="">All rows</option>
                            <option value="missing" <?= ($shopifyFilter ?? '') === 'missing' ? 'selected' : '' ?>>Not in Shopify</option>
                            <option value="ok" <?= ($shopifyFilter ?? '') === 'ok' ? 'selected' : '' ?>>In Shopify</option>
                            <option value="unchecked" <?= ($shopifyFilter ?? '') === 'unchecked' ? 'selected' : '' ?>>Not checked</option>
                        </select>
                    </div>
                    <div class="col-lg-2 col-md-4">
                        <label for="qty" class="form-label small text-muted mb-1">Quantity</label>
                        <select name="qty" id="qty" class="form-select">
                            <option value="">All rows</option>
                            <option value="zero" <?= ($quantityFilter ?? '') === 'zero' ? 'selected' : '' ?>>Quantity 0</option>
                            <option value="low" <?= ($quantityFilter ?? '') === 'low' ? 'selected' : '' ?>>
                                Low stock (≤<?= esc((string) ($lowStockThreshold ?? 10)) ?> any store)
                            </option>
                        </select>
                    </div>
                    <div class="col-lg-2 col-md-4">
                        <label for="duplicates" class="form-label small text-muted mb-1">Duplicates</label>
                        <select name="duplicates" id="duplicates" class="form-select">
                            <option value="">All rows</option>
                            <option value="multi" <?= ($duplicatesFilter ?? '') === 'multi' ? 'selected' : '' ?>>
                                Multi-location (same SKU, different bins)
                            </option>
                        </select>
                    </div>
                    <div class="col-lg-2 col-md-4">
                        <?php if ($perPage !== $defaultPerPage) : ?>
                            <input type="hidden" name="per_page" value="<?= esc($perPage) ?>">
                        <?php endif ?>
                        <button type="submit" class="btn btn-outline-primary">
                            <i class="bi bi-search"></i> Filter
                        </button>
                        <?php if ($search !== '' || $sheetFilter !== '' || $net32Filter !== '' || ($quantityFilter ?? '') !== '' || ($shipStationFilter ?? '') !== '' || ($shopifyFilter ?? '') !== '' || ($duplicatesFilter ?? '') !== '') : ?>
                            <a href="<?= site_url('inventory') ?>" class="btn btn-outline-secondary">Clear</a>
                        <?php endif ?>
                    </div>
                </form>
            </div>

            <div class="card-body p-0">
                <div class="px-3 py-2 border-bottom">
                <?= view('bin_locations/_pagination', [
                    'pager'          => $pager,
                    'pagerGroup'     => $pagerGroup,
                    'search'         => $search,
                    'sheetFilter'    => $sheetFilter,
                    'net32Filter'    => $net32Filter,
                    'quantityFilter' => $quantityFilter ?? '',
                    'shipStationFilter' => $shipStationFilter ?? '',
                    'shopifyFilter'  => $shopifyFilter ?? '',
                    'duplicatesFilter' => $duplicatesFilter ?? '',
                    'perPage'        => $perPage,
                    'perPageOptions' => $perPageOptions,
                ]) ?>
                </div>

                <div class="table-responsive">
                    <style>
                        .inventory-table {
                            font-size: 1rem;
                        }
                        .inventory-table > :not(caption) > * > * {
                            padding: 0.45rem 0.65rem;
                        }
                        .inventory-table thead th {
                            white-space: nowrap;
                            font-size: 1rem !important;
                            font-weight: bold !important;
                            font-family: Arial, Helvetica, sans-serif !important;
                            text-transform: none;
                            letter-spacing: 0;
                            color: #000 !important;
                            background-color: var(--bs-tertiary-bg, #f8f9fa);
                        }
                        .inventory-table thead th strong {
                            font-size: inherit !important;
                            font-weight: bold !important;
                            font-family: inherit !important;
                            color: inherit !important;
                        }
                        .inventory-table .badge {
                            font-size: 0.78rem;
                            font-weight: 600;
                            padding: 0.25em 0.5em;
                        }
                        .inventory-sku-alt td {
                            background-color: rgba(13, 110, 253, 0.03);
                            border-top: none;
                        }
                        .inventory-sku-alt .inventory-sku-indent {
                            display: inline-block;
                            width: 0.85rem;
                        }
                        .inventory-sku-alt td:first-child {
                            padding-left: 1.75rem;
                        }
                        .inventory-has-alts.inventory-sku-main > td {
                            background-color: rgba(13, 110, 253, 0.04);
                        }
                        .inventory-has-alts .inventory-group-meta {
                            background-color: rgba(13, 110, 253, 0.04);
                        }
                        .inventory-has-alts .inventory-group-rail {
                            border-left: 3px solid #0d6efd;
                        }
                        .inventory-group-start td {
                            border-bottom: none;
                        }
                        .inventory-has-alts.inventory-group-start > td {
                            border-top: 2px solid rgba(13, 110, 253, 0.35);
                        }
                        .inventory-sku-alt td {
                            border-top: none;
                            border-bottom: none;
                        }
                        .inventory-group-end td,
                        .inventory-sku-main.inventory-group-start:last-child td,
                        tr.inventory-sku-main.inventory-group-start:only-of-type td {
                            border-bottom-width: 1px;
                        }
                        .inventory-has-alts.inventory-group-end > td {
                            border-bottom: 2px solid rgba(13, 110, 253, 0.35);
                        }
                        .inventory-description {
                            max-width: 9rem;
                        }
                        .inventory-description-text {
                            display: block;
                            overflow: hidden;
                            text-overflow: ellipsis;
                            white-space: nowrap;
                            cursor: help;
                        }
                        .tooltip.inventory-description-tooltip .tooltip-inner {
                            max-width: 22rem;
                            text-align: left;
                        }
                        .net32-store-chips {
                            display: inline-flex;
                            flex-direction: column;
                            flex-wrap: nowrap;
                            align-items: stretch;
                            gap: 0.2rem;
                            max-width: 100%;
                            min-width: 7.25rem;
                        }
                        .net32-chip {
                            display: inline-flex;
                            flex-direction: row;
                            align-items: center;
                            justify-content: space-between;
                            gap: 0.35rem;
                            width: 100%;
                            min-width: 0;
                            min-height: 1.65rem;
                            padding: 0.18rem 0.45rem;
                            border: 1px solid transparent;
                            border-radius: 0.35rem;
                            line-height: 1.2;
                            white-space: nowrap;
                            background: transparent;
                            font: inherit;
                            color: inherit;
                            text-align: left;
                            box-sizing: border-box;
                        }
                        .net32-chip-editable {
                            cursor: pointer;
                        }
                        .net32-chip-editable:hover,
                        .net32-chip-editable:focus-visible {
                            border-color: currentColor;
                            outline: none;
                            box-shadow: 0 0 0 0.1rem rgba(13, 110, 253, 0.18);
                        }
                        .net32-chip-editable:disabled {
                            cursor: wait;
                            opacity: 0.7;
                        }
                        .net32-chip.is-editing {
                            padding-top: 0.1rem;
                            padding-bottom: 0.1rem;
                        }
                        .net32-chip-label {
                            font-size: 0.78rem;
                            font-weight: 700;
                            letter-spacing: 0.01em;
                            text-transform: none;
                            opacity: 0.8;
                        }
                        .net32-chip strong {
                            font-size: 0.95rem;
                            font-weight: 700;
                        }
                        .net32-chip-input {
                            width: 3.75rem;
                            max-width: 100%;
                            padding: 0 0.25rem;
                            border: 1px solid rgba(0, 0, 0, 0.2);
                            border-radius: 0.25rem;
                            font-size: 0.95rem;
                            font-weight: 700;
                            line-height: 1.2;
                        }
                        .net32-chip.is-in {
                            background: rgba(25, 135, 84, 0.12);
                            color: #146c43;
                        }
                        .net32-chip.is-zero {
                            background: #fff3cd;
                            color: #664d03;
                        }
                        .net32-chip.is-out {
                            background: rgba(220, 53, 69, 0.1);
                            color: #842029;
                        }
                        .net32-chip.is-unknown {
                            background: rgba(108, 117, 125, 0.12);
                            color: #495057;
                        }
                        .net32-chip.is-split {
                            background: rgba(13, 110, 253, 0.1);
                            color: #084298;
                        }
                        .net32-chip.is-split .net32-chip-label {
                            opacity: 1;
                            font-size: 0.95rem;
                        }
                        .net32-chip.is-split.is-editing .net32-chip-label {
                            display: none;
                        }
                        .net32-badge-wrap {
                            display: flex;
                            flex-direction: column;
                            align-items: flex-start;
                            gap: 0.3rem;
                            min-width: 11rem;
                        }
                        .net32-checked-at {
                            line-height: 1.2;
                            font-size: 0.72rem;
                            white-space: nowrap;
                        }
                        .net32-checked-at.is-unchecked {
                            font-style: italic;
                        }
                        .net32-checked-at.is-busy {
                            color: #9a6700;
                            font-style: normal;
                            font-weight: 600;
                        }
                        tr.is-net32-busy {
                            background-color: rgba(255, 193, 7, 0.12);
                        }
                        tr.is-net32-busy td.inventory-net32 {
                            position: relative;
                        }
                        td.inventory-net32 {
                            max-width: 16rem;
                            white-space: normal;
                        }
                        .inventory-name {
                            max-width: 8rem;
                        }
                        .inventory-name-text {
                            display: block;
                            overflow: hidden;
                            text-overflow: ellipsis;
                            white-space: nowrap;
                        }
                        .shipstation-badge-wrap,
                        .shopify-badge-wrap {
                            gap: 0.15rem !important;
                        }
                        .shopify-qty-chip {
                            display: inline-flex;
                            align-items: center;
                            justify-content: space-between;
                            gap: 0.35rem;
                            width: 100%;
                            min-width: 7.25rem;
                            min-height: 1.65rem;
                            padding: 0.18rem 0.45rem;
                            border: 1px solid rgba(25, 135, 84, 0.35);
                            border-radius: 0.35rem;
                            background: rgba(25, 135, 84, 0.1);
                            color: #146c43;
                            font: inherit;
                            line-height: 1.2;
                            text-align: left;
                            cursor: pointer;
                        }
                        .shopify-qty-chip:hover,
                        .shopify-qty-chip:focus-visible {
                            outline: none;
                            box-shadow: 0 0 0 0.1rem rgba(25, 135, 84, 0.25);
                        }
                        .shopify-qty-chip:disabled {
                            cursor: wait;
                            opacity: 0.7;
                        }
                        .shopify-qty-chip.is-editing {
                            padding-top: 0.1rem;
                            padding-bottom: 0.1rem;
                        }
                        .shopify-qty-label {
                            font-size: 0.78rem;
                            font-weight: 700;
                            opacity: 0.85;
                        }
                        .shopify-qty-value {
                            font-size: 0.95rem;
                            font-weight: 700;
                        }
                        .shopify-qty-input {
                            width: 3.75rem;
                            max-width: 100%;
                            padding: 0 0.25rem;
                            border: 1px solid rgba(0, 0, 0, 0.2);
                            border-radius: 0.25rem;
                            font-size: 0.95rem;
                            font-weight: 700;
                            line-height: 1.2;
                        }
                        .inventory-actions .btn-group-sm > .btn {
                            padding: 0.2rem 0.4rem;
                            font-size: 0.85rem;
                        }
                        th.inventory-actions,
                        td.inventory-actions {
                            width: 11rem;
                            min-width: 11rem;
                        }
                    </style>
                    <table class="table table-hover mb-0 align-middle inventory-table">
                        <thead>
                            <tr>
                                <th><strong>Sheet</strong></th>
                                <th><strong>Rack</strong></th>
                                <th><strong>Bin</strong></th>
                                <th><strong>SKU</strong></th>
                                <th><strong>Name</strong></th>
                                <th><strong>Description</strong></th>
                                <th><strong>Net32</strong></th>
                                <th><strong>ShipStation</strong></th>
                                <th><strong>Shopify</strong></th>
                                <th class="text-end inventory-actions"><strong>Actions</strong></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($locationGroups === []) : ?>
                                <tr>
                                    <td colspan="10" class="text-center text-muted py-4">
                                        No inventory rows yet. Click <strong>Import from Google Sheets</strong> or <strong>Add Row</strong>.
                                    </td>
                                </tr>
                            <?php else : ?>
                                <?php foreach ($locationGroups as $group) : ?>
                                    <?= view('bin_locations/_inventory_group', ['group' => $group]) ?>
                                <?php endforeach ?>
                            <?php endif ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <?php if ($pager->getTotal($pagerGroup) > 0) : ?>
                <div class="card-footer">
                    <?= view('bin_locations/_pagination', [
                        'pager'          => $pager,
                        'pagerGroup'     => $pagerGroup,
                        'search'         => $search,
                        'sheetFilter'    => $sheetFilter,
                        'net32Filter'    => $net32Filter,
                        'quantityFilter' => $quantityFilter ?? '',
                        'shipStationFilter' => $shipStationFilter ?? '',
                        'shopifyFilter'  => $shopifyFilter ?? '',
                        'duplicatesFilter' => $duplicatesFilter ?? '',
                        'perPage'        => $perPage,
                        'perPageOptions' => $perPageOptions,
                    ]) ?>
                </div>
            <?php endif ?>
        </div>
    </div>
</section>

<div class="modal fade" id="import-sheets-modal" tabindex="-1" aria-labelledby="import-sheets-modal-label" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form action="<?= site_url('inventory/sync') ?>" method="post" id="sheets-sync-form">
                <?= csrf_field() ?>
                <div class="modal-header">
                    <h5 class="modal-title" id="import-sheets-modal-label">Sync from Google Sheets</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="text-muted small">Runs in the background (usually within a minute). Progress appears below and on the <a href="<?= site_url('logs') ?>">Logs</a> page.</p>
                    <div class="mb-3">
                        <label class="form-label">Sync mode</label>
                        <div class="vstack gap-2">
                            <div class="form-check">
                                <input
                                    class="form-check-input"
                                    type="radio"
                                    name="import_mode"
                                    id="import-mode-reconcile"
                                    value="reconcile"
                                    checked
                                >
                                <label class="form-check-label" for="import-mode-reconcile">
                                    <strong>Reconcile</strong>
                                    <span class="text-muted d-block small">Match inventory to the sheet — adds new SKUs, updates moved bins, and <strong>removes SKUs no longer on the sheet</strong>.</span>
                                </label>
                            </div>
                            <div class="form-check">
                                <input
                                    class="form-check-input"
                                    type="radio"
                                    name="import_mode"
                                    id="import-mode-import"
                                    value="import"
                                >
                                <label class="form-check-label" for="import-mode-import">
                                    <strong>Add new only</strong>
                                    <span class="text-muted d-block small">Only import SKUs that are not already in inventory. Does not update or remove existing rows.</span>
                                </label>
                            </div>
                        </div>
                    </div>
                    <div class="mb-3" id="import-pipeline-options">
                        <label class="form-label">After reconcile</label>
                        <div class="vstack gap-2">
                            <div class="form-check">
                                <input
                                    class="form-check-input"
                                    type="checkbox"
                                    name="with_net32"
                                    id="import-with-net32"
                                    value="1"
                                    checked
                                >
                                <label class="form-check-label" for="import-with-net32">
                                    Also sync Net32 quantities
                                    <span class="text-muted d-block small">Pull current stock levels from Net32 for every SKU in scope.</span>
                                </label>
                            </div>
                            <div class="form-check">
                                <input
                                    class="form-check-input"
                                    type="checkbox"
                                    name="with_shopify"
                                    id="import-with-shopify"
                                    value="1"
                                    checked
                                >
                                <label class="form-check-label" for="import-with-shopify">
                                    Also sync Shopify qty
                                    <span class="text-muted d-block small">After Net32, push LV qty to Shopify for SKUs already marked In Shopify.</span>
                                </label>
                            </div>
                            <div class="form-check">
                                <input
                                    class="form-check-input"
                                    type="checkbox"
                                    name="with_shipstation"
                                    id="import-with-shipstation"
                                    value="1"
                                    checked
                                >
                                <label class="form-check-label" for="import-with-shipstation">
                                    Also sync ShipStation locations
                                    <span class="text-muted d-block small">Move each SKU to its sheet bin in ShipStation (same as the row pin button).</span>
                                </label>
                            </div>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label for="import-sheet-name" class="form-label">Sheet tab</label>
                        <select class="form-select" name="sheet_name" id="import-sheet-name" required>
                            <option value="">Choose a sheet...</option>
                            <option value="*">All sheets</option>
                            <?php foreach ($sheetNames as $name) : ?>
                                <option value="<?= esc($name) ?>"><?= esc($name) ?></option>
                            <?php endforeach ?>
                        </select>
                    </div>
                    <div class="form-check mb-0">
                        <input class="form-check-input" type="checkbox" name="with_report" id="import-with-report" value="1">
                        <label class="form-check-label" for="import-with-report">
                            Generate CSV report
                            <span class="text-muted d-block small">Optional. Download from Logs when finished. Off by default (cron never writes reports).</span>
                        </label>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary" id="sheets-sync-submit">
                        <i class="bi bi-arrow-repeat"></i> Start Sync
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="qty-sync-modal" tabindex="-1" aria-labelledby="qty-sync-modal-label" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form action="<?= site_url('inventory/qty-sync') ?>" method="post" id="qty-sync-form">
                <?= csrf_field() ?>
                <div class="modal-header">
                    <h5 class="modal-title" id="qty-sync-modal-label">Net32 QTY Sync</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="text-muted small">Pulls live quantities from <strong>LV, Brook, and Coral</strong> and updates the chips on each SKU. Choose one sheet or all sheets. Runs in the background — progress appears below and on the <a href="<?= site_url('logs') ?>">Logs</a> page.</p>
                    <div class="mb-3">
                        <label for="qty-sync-sheet-name" class="form-label">Sheet tab</label>
                        <select class="form-select" name="sheet_name" id="qty-sync-sheet-name" required>
                            <option value="">Choose a sheet...</option>
                            <option value="*">All sheets</option>
                            <?php foreach ($sheetNames as $name) : ?>
                                <option value="<?= esc($name) ?>"><?= esc($name) ?></option>
                            <?php endforeach ?>
                        </select>
                    </div>
                    <div class="form-check mb-0">
                        <input class="form-check-input" type="checkbox" name="with_report" id="qty-sync-with-report" value="1">
                        <label class="form-check-label" for="qty-sync-with-report">
                            Generate CSV report
                            <span class="text-muted d-block small">Optional. Download from Logs when finished. Off by default.</span>
                        </label>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-warning" id="qty-sync-submit">
                        <i class="bi bi-cloud-download"></i> Start QTY Sync
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="shipstation-check-modal" tabindex="-1" aria-labelledby="shipstation-check-modal-label" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form action="<?= site_url('inventory/shipstation-check') ?>" method="post" id="shipstation-check-form">
                <?= csrf_field() ?>
                <div class="modal-header">
                    <h5 class="modal-title" id="shipstation-check-modal-label">ShipStation Location Sync</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="text-muted small">Syncs every SKU on the selected sheet with ShipStation — same as the row pin button. Moves existing SKUs to the correct bin location (does not create new SKUs). Runs in the background; progress appears below.</p>
                    <div class="mb-3">
                        <label for="shipstation-check-sheet-name" class="form-label">Sheet tab</label>
                        <select class="form-select" name="sheet_name" id="shipstation-check-sheet-name" required>
                            <option value="">Choose a sheet...</option>
                            <option value="*">All sheets</option>
                            <?php foreach ($sheetNames as $name) : ?>
                                <option value="<?= esc($name) ?>"><?= esc($name) ?></option>
                            <?php endforeach ?>
                        </select>
                    </div>
                    <div class="form-check mb-0">
                        <input class="form-check-input" type="checkbox" name="with_report" id="shipstation-check-with-report" value="1">
                        <label class="form-check-label" for="shipstation-check-with-report">
                            Generate CSV report
                            <span class="text-muted d-block small">Optional. Download from Logs when finished. Off by default.</span>
                        </label>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-info" id="shipstation-check-submit">
                        <i class="bi bi-geo-alt"></i> Start Location Sync
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="shopify-match-modal" tabindex="-1" aria-labelledby="shopify-match-modal-label" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form action="<?= site_url('inventory/shopify-match') ?>" method="post" id="shopify-match-form">
                <?= csrf_field() ?>
                <div class="modal-header">
                    <h5 class="modal-title" id="shopify-match-modal-label">Match Shopify Products</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-2">This will pull <strong>active</strong> Shopify products/SKUs and mark each inventory row as in Shopify or not.</p>
                    <ul class="text-muted small mb-3">
                        <li>Only <strong>active</strong> products (draft/archived are skipped)</li>
                        <li>SKU match is <strong>case-insensitive</strong> (HB5213 = hb5213)</li>
                        <li>Shows product count vs SKU count, and which Shopify SKUs are missing from inventory</li>
                        <li>Does not change Shopify quantities (use Sync Shopify Qty for that)</li>
                    </ul>
                    <div class="form-check mb-0">
                        <input class="form-check-input" type="checkbox" name="with_report" id="shopify-match-with-report" value="1">
                        <label class="form-check-label" for="shopify-match-with-report">
                            Generate CSV report
                            <span class="text-muted d-block small">Optional. Download from Logs when finished. Off by default.</span>
                        </label>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-success" id="shopify-match-submit">
                        <i class="bi bi-bag-check"></i> Start Match
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="shopify-qty-sync-modal" tabindex="-1" aria-labelledby="shopify-qty-sync-modal-label" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form action="<?= site_url('inventory/shopify-qty-sync') ?>" method="post" id="shopify-qty-sync-form">
                <?= csrf_field() ?>
                <div class="modal-header">
                    <h5 class="modal-title" id="shopify-qty-sync-modal-label">Sync Shopify Qty</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-2">This will push quantities from the dashboard to Shopify for matched products only.</p>
                    <ul class="text-muted small mb-3">
                        <li>Only rows already marked <strong>In Shopify</strong></li>
                        <li>Pushes <strong>LV qty</strong> from the dashboard</li>
                        <li>Skips SKUs already matching the last pushed qty</li>
                    </ul>
                    <div class="form-check mb-0">
                        <input class="form-check-input" type="checkbox" name="with_report" id="shopify-qty-sync-with-report" value="1">
                        <label class="form-check-label" for="shopify-qty-sync-with-report">
                            Generate CSV report
                            <span class="text-muted d-block small">Optional. Download from Logs when finished. Off by default.</span>
                        </label>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-info" id="shopify-qty-sync-submit">
                        <i class="bi bi-bag-plus"></i> Start Shopify Qty Sync
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="inventory-form-modal" tabindex="-1" aria-labelledby="inventory-form-modal-label" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form id="inventory-form" method="post" action="<?= site_url('inventory') ?>">
                <?= csrf_field() ?>
                <div class="modal-header">
                    <h5 class="modal-title" id="inventory-form-modal-label">Add Inventory Row</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div id="inventory-form-error" class="alert alert-danger d-none" role="alert"></div>
                    <div id="inventory-form-warnings" class="alert alert-warning d-none" role="alert">
                        <strong>Please review before saving:</strong>
                        <ul id="inventory-form-warnings-list" class="mb-2 mt-2"></ul>
                        <p class="mb-0 small">Go back to edit the row, or choose Save anyway to continue.</p>
                    </div>
                    <div id="inventory-alternate-context" class="alert alert-light border small d-none" role="status"></div>
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label for="inventory-sheet-name" class="form-label">Sheet</label>
                            <input
                                type="text"
                                class="form-control"
                                id="inventory-sheet-name"
                                name="sheet_name"
                                list="inventory-sheet-options"
                                required
                                value="<?= esc($sheetNames[0] ?? '') ?>"
                            >
                            <datalist id="inventory-sheet-options">
                                <?php foreach ($sheetNames as $name) : ?>
                                    <option value="<?= esc($name) ?>"></option>
                                <?php endforeach ?>
                            </datalist>
                        </div>
                        <div class="col-md-4">
                            <label for="inventory-rack" class="form-label">Rack</label>
                            <input type="text" class="form-control" id="inventory-rack" name="rack" required>
                        </div>
                        <div class="col-md-4">
                            <label for="inventory-bin" class="form-label">Bin</label>
                            <input type="text" class="form-control" id="inventory-bin" name="bin" required>
                        </div>
                        <div class="col-md-4">
                            <label for="inventory-sku" class="form-label">SKU</label>
                            <input type="text" class="form-control" id="inventory-sku" name="sku" required>
                        </div>
                        <div class="col-md-4">
                            <label for="inventory-name" class="form-label">Name</label>
                            <input type="text" class="form-control" id="inventory-name" name="name">
                        </div>
                        <div class="col-md-12">
                            <label for="inventory-quantity" class="form-label">Quantity (optional — splits 60/20/20)</label>
                            <input
                                type="number"
                                min="0"
                                class="form-control"
                                id="inventory-quantity"
                                name="quantity"
                                value="0"
                                placeholder="Leave blank to edit stores below"
                            >
                            <div id="inventory-current-store-qtys" class="form-text" hidden></div>
                            <div class="small text-muted mt-2 mb-1">Or set each store separately:</div>
                            <div class="row g-2" id="inventory-store-qty-fields">
                                <div class="col-md-4">
                                    <label for="inventory-qty-lv" class="form-label small mb-1">LV</label>
                                    <input type="number" min="0" class="form-control" id="inventory-qty-lv" name="qty_lv" placeholder="—">
                                </div>
                                <div class="col-md-4">
                                    <label for="inventory-qty-brook" class="form-label small mb-1">Brook</label>
                                    <input type="number" min="0" class="form-control" id="inventory-qty-brook" name="qty_brook" placeholder="—">
                                </div>
                                <div class="col-md-4">
                                    <label for="inventory-qty-coral" class="form-label small mb-1">Coral</label>
                                    <input type="number" min="0" class="form-control" id="inventory-qty-coral" name="qty_coral" placeholder="—">
                                </div>
                            </div>
                            <div class="row g-2 mt-2 d-none" id="inventory-shopify-qty-field">
                                <div class="col-md-4">
                                    <label for="inventory-shopify-qty" class="form-label small mb-1">Shopify qty</label>
                                    <input
                                        type="number"
                                        min="0"
                                        class="form-control"
                                        id="inventory-shopify-qty"
                                        name="shopify_qty"
                                        placeholder="—"
                                    >
                                    <div class="form-text mb-0">Updates Shopify immediately on save.</div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-12">
                            <label for="inventory-description" class="form-label">Description</label>
                            <textarea class="form-control" id="inventory-description" name="description" rows="3"></textarea>
                        </div>
                        <div class="col-md-12" id="inventory-main-sku-field">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" value="1" id="inventory-is-main-sku" name="is_main_sku">
                                <label class="form-check-label" for="inventory-is-main-sku">Main SKU for this rack/bin</label>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary" id="inventory-form-submit">Save</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
const importInitialStatus = <?= json_encode($importJobStatus, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
const qtySyncInitialStatus = <?= json_encode($qtySyncJobStatus, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
const shipStationCheckInitialStatus = <?= json_encode($shipStationCheckJobStatus, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
const shopifyMatchInitialStatus = <?= json_encode($shopifyMatchJobStatus ?? null, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
const shopifyQtySyncInitialStatus = <?= json_encode($shopifyQtySyncJobStatus ?? null, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
const importStatusUrl = <?= json_encode(site_url('inventory/import-status')) ?>;
const qtySyncStatusUrl = <?= json_encode(site_url('inventory/qty-sync-status')) ?>;
const shipStationCheckStatusUrl = <?= json_encode(site_url('inventory/shipstation-check-status')) ?>;
const shopifyMatchStatusUrl = <?= json_encode(site_url('inventory/shopify-match-status')) ?>;
const shopifyQtySyncStatusUrl = <?= json_encode(site_url('inventory/shopify-qty-sync-status')) ?>;
const importCancelUrl = <?= json_encode(site_url('inventory/import/cancel')) ?>;
const qtySyncCancelUrl = <?= json_encode(site_url('inventory/qty-sync/cancel')) ?>;
const shipStationCheckCancelUrl = <?= json_encode(site_url('inventory/shipstation-check/cancel')) ?>;
const importCsrfName = <?= json_encode(csrf_token()) ?>;
const importCsrfHash = <?= json_encode(csrf_hash()) ?>;
const importJobIdFromUrl = <?= json_encode((int) ($importJobId ?? 0)) ?>;
const qtySyncJobIdFromUrl = <?= json_encode((int) ($qtySyncJobId ?? 0)) ?>;
const shipStationCheckJobIdFromUrl = <?= json_encode((int) ($shipStationCheckJobId ?? 0)) ?>;
const shopifyMatchJobIdFromUrl = <?= json_encode((int) ($shopifyMatchJobId ?? 0)) ?>;
const shopifyQtySyncJobIdFromUrl = <?= json_encode((int) ($shopifyQtySyncJobId ?? 0)) ?>;
const inventoryStoreUrl = <?= json_encode(site_url('inventory')) ?>;
const inventorySheetNames = <?= json_encode(array_values($sheetNames), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
const ALERT_DISMISS_MS = 20000;

document.addEventListener('DOMContentLoaded', function () {
    if (typeof bootstrap === 'undefined' || !bootstrap.Tooltip) {
        return;
    }

    document.querySelectorAll('.inventory-description-text[data-bs-title]').forEach(function (el) {
        bootstrap.Tooltip.getOrCreateInstance(el, {
            container: 'body',
            placement: 'top',
            trigger: 'hover focus',
            customClass: 'inventory-description-tooltip',
        });
    });
});

function dismissAlertElement(el) {
    if (!el || !el.isConnected) {
        return;
    }

    if (typeof bootstrap !== 'undefined' && bootstrap.Alert) {
        bootstrap.Alert.getOrCreateInstance(el).close();

        return;
    }

    el.remove();
}

function scheduleAlertDismiss(el, delayMs) {
    if (!el) {
        return;
    }

    setTimeout(function () {
        dismissAlertElement(el);
    }, delayMs);
}

document.querySelectorAll('.auto-dismiss-alert').forEach(function (el) {
    scheduleAlertDismiss(el, ALERT_DISMISS_MS);
});

window.addEventListener('pageshow', function (event) {
    if (!event.persisted) {
        return;
    }

    document.querySelectorAll('.auto-dismiss-alert, #import-complete-panel').forEach(function (el) {
        dismissAlertElement(el);
    });
});

(function () {
    const modalEl = document.getElementById('inventory-form-modal');
    const form = document.getElementById('inventory-form');
    const modalTitle = document.getElementById('inventory-form-modal-label');
    const addBtn = document.getElementById('inventory-add-btn');
    const sheetInput = document.getElementById('inventory-sheet-name');
    const rackInput = document.getElementById('inventory-rack');
    const binInput = document.getElementById('inventory-bin');
    const skuInput = document.getElementById('inventory-sku');
    const nameInput = document.getElementById('inventory-name');
    const descriptionInput = document.getElementById('inventory-description');
    const quantityInput = document.getElementById('inventory-quantity');
    const qtyLvInput = document.getElementById('inventory-qty-lv');
    const qtyBrookInput = document.getElementById('inventory-qty-brook');
    const qtyCoralInput = document.getElementById('inventory-qty-coral');
    const shopifyQtyField = document.getElementById('inventory-shopify-qty-field');
    const shopifyQtyInput = document.getElementById('inventory-shopify-qty');
    const storeQtyInputs = [qtyLvInput, qtyBrookInput, qtyCoralInput].filter(Boolean);
    const currentStoreQtys = document.getElementById('inventory-current-store-qtys');
    const isMainInput = document.getElementById('inventory-is-main-sku');
    let applyingSplit = false;
    const mainSkuField = document.getElementById('inventory-main-sku-field');
    const alternateContext = document.getElementById('inventory-alternate-context');
    const submitBtn = document.getElementById('inventory-form-submit');
    const errorBox = document.getElementById('inventory-form-error');
    const warningsBox = document.getElementById('inventory-form-warnings');
    const warningsList = document.getElementById('inventory-form-warnings-list');
    const locationInputs = [sheetInput, rackInput, binInput].filter(Boolean);
    const defaultSheet = sheetInput?.value || '';
    const defaultSubmitLabel = submitBtn?.textContent || 'Save';

    if (!modalEl || !form) {
        return;
    }

    function showInventoryModal() {
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }

    function formatStoreQty(value) {
        if (value === null || value === undefined || value === '') {
            return '—';
        }

        return Number(value).toLocaleString();
    }

    function splitQuantity(total) {
        const n = Math.max(0, parseInt(total, 10) || 0);
        const brook = Math.round(n * 0.2);
        const coral = Math.round(n * 0.2);

        return { lv: n - brook - coral, brook, coral };
    }

    function setStoreQtyInputs(lv, brook, coral) {
        applyingSplit = true;

        if (qtyLvInput) qtyLvInput.value = lv === null || lv === undefined || lv === '' ? '' : String(lv);
        if (qtyBrookInput) qtyBrookInput.value = brook === null || brook === undefined || brook === '' ? '' : String(brook);
        if (qtyCoralInput) qtyCoralInput.value = coral === null || coral === undefined || coral === '' ? '' : String(coral);

        applyingSplit = false;
    }

    function setShopifyQtyField(exists, qty) {
        if (!shopifyQtyField || !shopifyQtyInput) {
            return;
        }

        const inShopify = exists === true || exists === 1 || exists === '1';
        shopifyQtyField.classList.toggle('d-none', !inShopify);
        shopifyQtyInput.disabled = !inShopify;
        shopifyQtyInput.value = inShopify && qty !== null && qty !== undefined && qty !== ''
            ? String(qty)
            : '';
    }

    function setCurrentStoreQtys(data) {
        if (!currentStoreQtys) {
            return;
        }

        if (!data) {
            currentStoreQtys.hidden = true;
            currentStoreQtys.textContent = '';
            return;
        }

        currentStoreQtys.hidden = false;
        currentStoreQtys.textContent = 'Current: LV '
            + formatStoreQty(data.qty_lv)
            + ' · Brook '
            + formatStoreQty(data.qty_brook)
            + ' · Coral '
            + formatStoreQty(data.qty_coral);
    }

    if (quantityInput) {
        quantityInput.addEventListener('input', function () {
            const raw = String(quantityInput.value || '').trim();

            if (raw === '') {
                return;
            }

            const split = splitQuantity(raw);
            setStoreQtyInputs(split.lv, split.brook, split.coral);
        });
    }

    storeQtyInputs.forEach(function (input) {
        input.addEventListener('input', function () {
            if (applyingSplit) {
                return;
            }

            if (quantityInput && String(quantityInput.value || '').trim() !== '') {
                quantityInput.value = '';
            }
        });
    });

    function setLocationFieldsLocked(locked) {
        locationInputs.forEach(function (input) {
            input.readOnly = locked;
            input.classList.toggle('bg-body-secondary', locked);
        });
    }

    function setFormModeEdit() {
        form.dataset.formMode = 'edit';
        setLocationFieldsLocked(false);

        if (mainSkuField) {
            mainSkuField.classList.remove('d-none');
        }

        if (alternateContext) {
            alternateContext.classList.add('d-none');
            alternateContext.textContent = '';
        }

        if (submitBtn) {
            submitBtn.textContent = defaultSubmitLabel;
        }
    }

    function configureMainAddForm() {
        clearFormFeedback();
        form.action = inventoryStoreUrl;
        form.dataset.formMode = 'main';
        modalTitle.textContent = 'Add Main SKU';
        setLocationFieldsLocked(false);

        if (sheetInput) sheetInput.value = defaultSheet;
        if (rackInput) rackInput.value = '';
        if (binInput) binInput.value = '';
        if (skuInput) skuInput.value = '';
        if (nameInput) nameInput.value = '';
        if (descriptionInput) descriptionInput.value = '';
        if (quantityInput) quantityInput.value = '0';
        setStoreQtyInputs(0, 0, 0);
        setCurrentStoreQtys(null);
        setShopifyQtyField(false, null);

        if (isMainInput) {
            isMainInput.checked = true;
        }

        if (mainSkuField) {
            mainSkuField.classList.add('d-none');
        }

        if (alternateContext) {
            alternateContext.classList.add('d-none');
            alternateContext.textContent = '';
        }

        if (submitBtn) {
            submitBtn.textContent = 'Add Main SKU';
        }

        showInventoryModal();
    }

    function configureAlternateAddForm(sheetName, rack, bin, mainSku) {
        clearFormFeedback();
        form.action = inventoryStoreUrl;
        form.dataset.formMode = 'alternate';
        modalTitle.textContent = 'Add Alternate SKU';
        setLocationFieldsLocked(true);

        if (sheetInput) sheetInput.value = sheetName;
        if (rackInput) rackInput.value = rack;
        if (binInput) binInput.value = bin;
        if (skuInput) skuInput.value = '';
        if (nameInput) nameInput.value = '';
        if (descriptionInput) descriptionInput.value = '';
        if (quantityInput) quantityInput.value = '0';
        setStoreQtyInputs(0, 0, 0);
        setCurrentStoreQtys(null);
        setShopifyQtyField(false, null);

        if (isMainInput) {
            isMainInput.checked = false;
        }

        if (mainSkuField) {
            mainSkuField.classList.add('d-none');
        }

        if (alternateContext) {
            alternateContext.textContent = 'Alternate SKU for main SKU '
                + mainSku
                + ' at Sheet '
                + sheetName
                + ', Rack '
                + rack
                + ', Bin '
                + bin
                + '.';
            alternateContext.classList.remove('d-none');
        }

        if (submitBtn) {
            submitBtn.textContent = 'Add Alternate SKU';
        }

        showInventoryModal();
    }

    function clearFormFeedback() {
        form.dataset.awaitingConfirm = '';

        if (errorBox) {
            errorBox.classList.add('d-none');
            errorBox.textContent = '';
        }

        if (warningsBox) {
            warningsBox.classList.add('d-none');
        }

        if (warningsList) {
            warningsList.innerHTML = '';
        }

        if (submitBtn) {
            submitBtn.disabled = false;
            submitBtn.textContent = form.dataset.formMode === 'main'
                ? 'Add Main SKU'
                : form.dataset.formMode === 'alternate'
                    ? 'Add Alternate SKU'
                    : defaultSubmitLabel;
        }
    }

    function showFormError(message) {
        form.dataset.awaitingConfirm = '';

        if (warningsBox) {
            warningsBox.classList.add('d-none');
        }

        if (warningsList) {
            warningsList.innerHTML = '';
        }

        if (submitBtn) {
            submitBtn.disabled = false;
            submitBtn.textContent = form.dataset.formMode === 'main'
                ? 'Add Main SKU'
                : form.dataset.formMode === 'alternate'
                    ? 'Add Alternate SKU'
                    : defaultSubmitLabel;
        }

        if (!errorBox) {
            window.alert(message);
            return;
        }

        errorBox.textContent = message;
        errorBox.classList.remove('d-none');
    }

    function showFormWarnings(warnings) {
        if (errorBox) {
            errorBox.classList.add('d-none');
            errorBox.textContent = '';
        }

        if (!warningsBox || !warningsList) {
            return;
        }

        warningsList.innerHTML = '';
        warnings.forEach(function (warning) {
            const item = document.createElement('li');
            item.textContent = warning;
            warningsList.appendChild(item);
        });

        warningsBox.classList.remove('d-none');
        form.dataset.awaitingConfirm = '1';

        if (submitBtn) {
            submitBtn.textContent = 'Save anyway';
        }
    }

    function getEditIdFromFormAction() {
        const match = String(form.action || '').match(/inventory\/(\d+)(?:\/|$|\?)/);

        return match ? match[1] : '';
    }

    addBtn?.addEventListener('click', configureMainAddForm);

    document.addEventListener('click', function (event) {
        const button = event.target.closest('.add-alternate-sku');

        if (!button) {
            return;
        }

        configureAlternateAddForm(
            button.dataset.sheetName || '',
            button.dataset.rack || '',
            button.dataset.bin || '',
            button.dataset.mainSku || '',
        );
    });

    modalEl.addEventListener('hidden.bs.modal', function () {
        clearFormFeedback();
        setFormModeEdit();
    });

    form.querySelectorAll('input, textarea, select').forEach(function (field) {
        field.addEventListener('input', function () {
            if (form.dataset.awaitingConfirm === '1' || (errorBox && !errorBox.classList.contains('d-none'))) {
                clearFormFeedback();
            }
        });
    });

    function setSubmitButtonBusy(label) {
        if (!submitBtn) {
            return;
        }

        submitBtn.disabled = true;
        submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> '
            + label;
    }

    function resetSubmitButtonLabel() {
        if (!submitBtn) {
            return;
        }

        submitBtn.disabled = false;

        if (form.dataset.awaitingConfirm === '1') {
            submitBtn.textContent = 'Save anyway';
            return;
        }

        if (form.dataset.formMode === 'main') {
            submitBtn.textContent = 'Add Main SKU';
        } else if (form.dataset.formMode === 'alternate') {
            submitBtn.textContent = 'Add Alternate SKU';
        } else {
            submitBtn.textContent = defaultSubmitLabel;
        }
    }

    function submitInventoryForm(forceConfirm) {
        if (!form.reportValidity()) {
            return;
        }

        const formData = new FormData(form);
        const editId = getEditIdFromFormAction();

        if (editId !== '') {
            formData.set('id', editId);
        }

        if (forceConfirm) {
            formData.set('confirm_warnings', '1');
        }

        setSubmitButtonBusy('Saving...');

        fetch(form.action, {
            method: 'POST',
            body: formData,
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json',
            },
        })
            .then(function (response) {
                return response.json().then(function (data) {
                    return { ok: response.ok, data: data };
                });
            })
            .then(function (result) {
                const data = result.data || {};

                if (data.needs_confirm && Array.isArray(data.warnings) && data.warnings.length > 0) {
                    showFormWarnings(data.warnings);
                    return;
                }

                if (!result.ok || !data.ok) {
                    showFormError(data.message || 'Could not save this inventory row.');
                    return;
                }

                bootstrap.Modal.getInstance(modalEl)?.hide();
                window.location.reload();
            })
            .catch(function () {
                showFormError('Could not save this inventory row. Please try again.');
            })
            .finally(function () {
                if (submitBtn?.disabled) {
                    resetSubmitButtonLabel();
                }
            });
    }

    form.addEventListener('submit', function (event) {
        event.preventDefault();

        const forceConfirm = form.dataset.awaitingConfirm === '1';

        if (forceConfirm) {
            form.dataset.awaitingConfirm = '';
        }

        submitInventoryForm(forceConfirm);
    });

    document.querySelectorAll('.edit-inventory-row').forEach(function (button) {
        button.addEventListener('click', function () {
            const editUrl = button.dataset.editUrl;

            if (!editUrl) {
                return;
            }

            clearFormFeedback();

            fetch(editUrl, {
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                },
            })
                .then(function (response) {
                    return response.json().then(function (data) {
                        return { ok: response.ok, data: data };
                    });
                })
                .then(function (result) {
                    if (!result.ok || !result.data.ok) {
                        window.alert(result.data.message || 'Could not load row for editing.');
                        return;
                    }

                    const data = result.data;
                    form.action = editUrl;
                    setFormModeEdit();
                    modalTitle.textContent = 'Edit Inventory Row';
                    if (sheetInput) sheetInput.value = data.sheet_name || '';
                    if (rackInput) rackInput.value = data.rack || '';
                    if (binInput) binInput.value = data.bin || '';
                    if (skuInput) skuInput.value = data.sku || '';
                    if (nameInput) nameInput.value = data.name || '';
                    if (descriptionInput) descriptionInput.value = data.description || '';
                    if (quantityInput) quantityInput.value = '';
                    setStoreQtyInputs(
                        data.qty_lv,
                        data.qty_brook,
                        data.qty_coral
                    );
                    setCurrentStoreQtys(data);
                    setShopifyQtyField(data.shopify_exists, data.shopify_qty);
                    if (isMainInput) isMainInput.checked = !!data.is_main_sku;

                    showInventoryModal();
                })
                .catch(function () {
                    window.alert('Could not load row for editing.');
                });
        });
    });
})();

(function () {
    function formatQuantity(value) {
        return Number(value || 0).toLocaleString();
    }

    function formatStoreQty(value) {
        if (value === null || value === undefined || value === '') {
            return '—';
        }

        return Number(value).toLocaleString();
    }

    function net32ExistsClass(exists, qty) {
        if (exists === false) {
            return 'is-out';
        }

        if (qty !== null && qty !== undefined && qty !== '' && Number(qty) === 0) {
            return 'is-zero';
        }

        if (exists === true) {
            return 'is-in';
        }

        return 'is-unknown';
    }

    function net32ExistsLabel(exists, qty) {
        if (exists === false) {
            return 'not in Net32';
        }

        if (qty !== null && qty !== undefined && qty !== '' && Number(qty) === 0) {
            return 'in Net32, qty 0';
        }

        if (exists === true) {
            return 'in Net32';
        }

        return 'not checked';
    }

    function updateNet32StoreChip(row, store, qty, exists) {
        const chip = row.querySelector('[data-net32-store="' + store + '"]');

        if (!chip) {
            return;
        }

        chip.classList.remove('is-in', 'is-out', 'is-unknown', 'is-zero');
        chip.classList.add(net32ExistsClass(exists, qty));

        const qtyEl = chip.querySelector('.inventory-qty-' + store);
        const label = (chip.querySelector('.net32-chip-label')?.textContent || store).trim();
        const shownQty = exists === false ? null : qty;

        if (qtyEl) {
            qtyEl.textContent = formatStoreQty(shownQty);
        }

        if (chip.dataset) {
            chip.dataset.currentQty = exists === false || shownQty === null || shownQty === undefined || shownQty === ''
                ? ''
                : String(Number(shownQty) || 0);
        }

        chip.title = label + ': ' + net32ExistsLabel(exists, shownQty)
            + (exists === false || Number(shownQty) === 0 ? '' : ', qty ' + formatStoreQty(shownQty))
            + ' — click to edit';
    }

    function updateNet32Badges(row, data) {
        updateNet32StoreChip(row, 'lv', data.qty_lv, data.net32_exists_lv);
        updateNet32StoreChip(row, 'brook', data.qty_brook, data.net32_exists_brook);
        updateNet32StoreChip(row, 'coral', data.qty_coral, data.net32_exists_coral);
        updateNet32CheckedAt(row, data.net32_checked_at || null, false);
    }

    function formatNet32CheckedAt(value) {
        const raw = String(value || '').trim();

        if (!raw) {
            return { label: 'Not checked yet', title: 'Net32 qty has not been checked for this row yet', unchecked: true };
        }

        // DB timestamps are UTC; always show Pacific.
        const normalized = raw.includes('T') ? raw : raw.replace(' ', 'T');
        const utcIso = /Z$|[+-]\d{2}:?\d{2}$/.test(normalized) ? normalized : (normalized + 'Z');
        const date = new Date(utcIso);

        if (Number.isNaN(date.getTime())) {
            return { label: 'Checked ' + raw, title: 'Last Net32 qty check (UTC): ' + raw, unchecked: false };
        }

        const label = 'Checked ' + date.toLocaleString('en-US', {
            timeZone: 'America/Los_Angeles',
            month: 'short',
            day: 'numeric',
            hour: 'numeric',
            minute: '2-digit',
            timeZoneName: 'short',
        });

        return {
            label: label,
            title: 'Last Net32 qty check: ' + label + ' (stored UTC ' + raw + ')',
            unchecked: false,
        };
    }

    function updateNet32CheckedAt(row, checkedAt, busy) {
        const el = row?.querySelector?.('[data-net32-checked-at]');

        if (!el) {
            return;
        }

        if (busy) {
            el.classList.add('is-busy');
            el.classList.remove('is-unchecked');
            el.textContent = 'Checking Net32…';
            el.title = 'Net32 quantity check in progress for this row';

            return;
        }

        el.classList.remove('is-busy');
        const formatted = formatNet32CheckedAt(checkedAt);
        el.textContent = formatted.label;
        el.title = formatted.title;
        el.classList.toggle('is-unchecked', !!formatted.unchecked);

        if (checkedAt) {
            el.dataset.checkedAt = String(checkedAt);
        }
    }

    function setNet32RowBusy(row, busy) {
        if (!row) {
            return;
        }

        row.classList.toggle('is-net32-busy', !!busy);
        updateNet32CheckedAt(row, row.querySelector('[data-net32-checked-at]')?.dataset?.checkedAt || '', !!busy);
        setRowChipsDisabled(row, !!busy);
    }

    function showCheckQtyFeedback(button, message, isError) {
        const row = button?.closest?.('tr') || (button?.nodeType === 1 && button.matches?.('tr') ? button : null);
        const feedback = row?.querySelector('.check-qty-feedback')
            || button?.closest?.('td')?.querySelector('.check-qty-feedback');

        if (!feedback) {
            return;
        }

        feedback.hidden = false;
        feedback.className = 'check-qty-feedback small text-end ' + (isError ? 'text-danger' : 'text-success');
        feedback.textContent = message;
    }

    function showRowProcessing(row, message) {
        const feedback = row?.querySelector('.check-qty-feedback');

        if (!feedback) {
            return;
        }

        feedback.hidden = false;
        feedback.className = 'check-qty-feedback small text-end text-muted d-inline-flex align-items-center gap-1';
        feedback.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>'
            + '<span>' + escapeHtml(message || 'Processing...') + '</span>';
    }

    function setRowChipsDisabled(row, disabled) {
        row?.querySelectorAll?.('.net32-chip-editable, .shopify-qty-chip-editable').forEach(function (chip) {
            chip.disabled = disabled;
        });
    }

    function updateShipStationBadge(row, data) {
        const wrap = row.querySelector('[data-shipstation-badge="sku"]');

        if (!wrap) {
            return;
        }

        const exists = data.shipstation_exists;
        const warehouse = (data.shipstation_warehouse || '').trim();
        const location = (data.shipstation_location || '').trim();
        const locationMatches = data.location_matches;
        const inConfiguredWarehouse = data.in_configured_warehouse;
        const detailParts = [];

        if (warehouse) {
            detailParts.push(warehouse);
        }

        if (location) {
            detailParts.push(location);
        }

        const detailText = detailParts.join(' · ');
        let html = '';

        if (exists === true) {
            html += '<span class="badge text-bg-success">In ShipStation</span>';
        } else if (exists === false) {
            html += '<span class="badge text-bg-danger">Not in ShipStation</span>';
        } else {
            html += '<span class="badge text-bg-secondary">Not checked</span>';
        }

        if (detailText) {
            html += '<span class="small text-muted" data-shipstation-detail-text>' + escapeHtml(detailText) + '</span>';

            if (inConfiguredWarehouse === false) {
                html += '<span class="badge text-bg-warning">Wrong warehouse</span>';
            } else if (locationMatches === false) {
                html += '<span class="badge text-bg-warning">Location mismatch</span>';
            } else if (locationMatches === true) {
                html += '<span class="badge text-bg-light border text-success">Location match</span>';
            }
        } else {
            html += '<span class="small text-muted" data-shipstation-detail-text hidden>—</span>';
        }

        wrap.innerHTML = html;
    }

    function escapeHtml(value) {
        return String(value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    document.querySelectorAll('.sync-shipstation-location').forEach(function (button) {
        button.addEventListener('click', function () {
            const syncUrl = button.dataset.syncUrl;
            const row = button.closest('tr');

            if (!syncUrl || !row) {
                return;
            }

            const originalHtml = button.innerHTML;
            button.disabled = true;
            button.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>';

            fetch(syncUrl, {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                },
            })
                .then(function (response) {
                    return response.json().then(function (data) {
                        return { ok: response.ok, data: data };
                    });
                })
                .then(function (result) {
                    const data = result.data || {};

                    if (typeof data.shipstation_exists === 'boolean') {
                        updateShipStationBadge(row, data);
                    }

                    showCheckQtyFeedback(button, data.message || 'ShipStation sync finished.', !result.ok);
                })
                .catch(function () {
                    showCheckQtyFeedback(button, 'Could not sync ShipStation location. Try again.', true);
                })
                .finally(function () {
                    button.disabled = false;
                    button.innerHTML = originalHtml;
                });
        });
    });

    document.querySelectorAll('.delete-inventory-row').forEach(function (button) {
        button.addEventListener('click', function () {
            const deleteUrl = button.dataset.deleteUrl;
            const sku = button.dataset.sku || 'this SKU';
            const row = button.closest('tr');

            if (!deleteUrl || !row) {
                return;
            }

            const confirmed = window.confirm(
                'Remove ' + sku + ' from inventory?\n\n'
                + 'This only deletes the row from inventory — the Google Sheet is not changed. '
                + 'If the SKU is still on the sheet, reconcile may add it back.',
            );

            if (!confirmed) {
                return;
            }

            const originalHtml = button.innerHTML;
            button.disabled = true;
            button.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>';

            fetch(deleteUrl, {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                },
            })
                .then(function (response) {
                    return response.json().then(function (data) {
                        return { ok: response.ok, data: data };
                    });
                })
                .then(function (result) {
                    const data = result.data || {};

                    if (!result.ok) {
                        showCheckQtyFeedback(button, data.message || 'Could not delete this row.', true);

                        return;
                    }

                    window.location.reload();
                })
                .catch(function () {
                    showCheckQtyFeedback(button, 'Could not delete this row. Try again.', true);
                })
                .finally(function () {
                    button.disabled = false;
                    button.innerHTML = originalHtml;
                });
        });
    });

    document.querySelectorAll('.check-inventory-qty').forEach(function (button) {
        button.addEventListener('click', function () {
            const checkUrl = button.dataset.checkUrl;
            const row = button.closest('tr');

            if (!checkUrl || !row) {
                return;
            }

            const originalHtml = button.innerHTML;
            button.disabled = true;
            button.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>';
            setNet32RowBusy(row, true);
            showRowProcessing(row, 'Checking Net32…');

            fetch(checkUrl, {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                },
            })
                .then(function (response) {
                    return response.json().then(function (data) {
                        return { ok: response.ok, data: data };
                    });
                })
                .then(function (result) {
                    const data = result.data || {};
                    updateNet32Badges(row, data);

                    if (Object.prototype.hasOwnProperty.call(data, 'shopify_qty') && data.shopify_qty !== null && data.shopify_qty !== undefined) {
                        let shopifyIds = (data.shopify_updated_ids && data.shopify_updated_ids.length)
                            ? data.shopify_updated_ids.slice()
                            : (data.id ? [data.id] : []);
                        if (!shopifyIds.length) {
                            const rowIdMatch = String(button.dataset.checkUrl || '').match(/\/inventory\/(\d+)\/check-qty/);
                            if (rowIdMatch) {
                                shopifyIds = [Number(rowIdMatch[1])];
                            }
                        }
                        refreshShopifyQtyChips(shopifyIds, data.shopify_qty);
                    }

                    showCheckQtyFeedback(button, data.message || 'Quantity check finished.', !result.ok);
                })
                .catch(function () {
                    showCheckQtyFeedback(button, 'Could not check quantity. Try again.', true);
                })
                .finally(function () {
                    setNet32RowBusy(row, false);
                    button.disabled = false;
                    button.innerHTML = originalHtml;
                });
        });
    });

    let activeChipEdit = null;

    function cancelChipEdit() {
        if (!activeChipEdit) {
            return;
        }

        const { chip, qtyEl, previousText, inputMount, createdQtyEl } = activeChipEdit;

        if (inputMount) {
            inputMount.remove();
        }

        if (createdQtyEl && qtyEl) {
            qtyEl.remove();
        } else if (qtyEl) {
            qtyEl.textContent = previousText;
        }

        chip.classList.remove('is-editing');
        chip.disabled = false;
        activeChipEdit = null;
    }

    function startChipEdit(chip) {
        if (!chip || chip.disabled || chip.classList.contains('is-editing')) {
            return;
        }

        cancelChipEdit();
        if (typeof cancelShopifyQtyEdit === 'function') {
            cancelShopifyQtyEdit();
        }

        const action = chip.dataset.net32Action || 'store';
        const store = chip.dataset.net32Store || '';
        const chipsWrap = chip.closest('.net32-store-chips');
        const updateUrl = chipsWrap?.dataset.qtyUpdateUrl;
        const row = chip.closest('tr');

        if (!updateUrl || !row) {
            return;
        }

        let qtyEl = chip.querySelector('strong');
        let createdQtyEl = false;
        let previousText = '';

        if (!qtyEl) {
            qtyEl = document.createElement('strong');
            qtyEl.className = action === 'split' ? 'inventory-qty-split' : 'inventory-qty-' + store;
            chip.appendChild(qtyEl);
            createdQtyEl = true;
        } else {
            previousText = qtyEl.textContent || '';
        }

        const input = document.createElement('input');
        input.type = 'number';
        input.min = '0';
        input.step = '1';
        input.className = 'net32-chip-input';
        input.setAttribute('aria-label', action === 'split'
            ? 'Total quantity to split 60/20/20'
            : 'Quantity for ' + ((chip.querySelector('.net32-chip-label')?.textContent || store).trim()));

        if (action === 'split') {
            input.placeholder = 'Total';
            input.value = '';
        } else {
            const current = chip.dataset.currentQty;
            input.value = current === undefined || current === null ? '' : String(current);
        }

        qtyEl.textContent = '';
        qtyEl.appendChild(input);
        chip.classList.add('is-editing');
        activeChipEdit = { chip, qtyEl, previousText, action, store, updateUrl, row, createdQtyEl, inputMount: null };
        input.focus();
        input.select();

        function restoreChip() {
            if (createdQtyEl && qtyEl) {
                qtyEl.remove();
            } else if (qtyEl) {
                qtyEl.textContent = previousText;
            }

            chip.classList.remove('is-editing');
            chip.disabled = false;
        }

        function finish(save) {
            if (!activeChipEdit || activeChipEdit.chip !== chip) {
                return;
            }

            const raw = String(input.value || '').trim();
            activeChipEdit = null;

            if (!save || raw === '') {
                restoreChip();
                return;
            }

            const qty = Math.max(0, parseInt(raw, 10) || 0);
            const body = new URLSearchParams();

            if (action === 'split') {
                body.set('quantity', String(qty));
            } else {
                body.set('store', store);
                body.set('qty', String(qty));
            }

            chip.disabled = true;
            input.disabled = true;
            setRowChipsDisabled(row, true);
            showRowProcessing(row, 'Processing...');

            fetch(updateUrl, {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: body.toString(),
            })
                .then(function (response) {
                    return response.json().then(function (data) {
                        return { ok: response.ok, data: data };
                    });
                })
                .then(function (result) {
                    const data = result.data || {};
                    restoreChip();
                    setRowChipsDisabled(row, false);

                    if (result.ok) {
                        updateNet32Badges(row, data);

                        if (Object.prototype.hasOwnProperty.call(data, 'shopify_qty') && data.shopify_qty !== null && data.shopify_qty !== undefined) {
                            const shopifyIds = (data.shopify_updated_ids && data.shopify_updated_ids.length)
                                ? data.shopify_updated_ids
                                : (data.id ? [data.id] : []);
                            refreshShopifyQtyChips(shopifyIds, data.shopify_qty);
                        }
                    }

                    const feedbackAnchor = row.querySelector('.check-inventory-qty') || chip;
                    showCheckQtyFeedback(feedbackAnchor, data.message || (result.ok ? 'Quantity updated.' : 'Could not update quantity.'), !result.ok);
                })
                .catch(function () {
                    restoreChip();
                    setRowChipsDisabled(row, false);

                    const feedbackAnchor = row.querySelector('.check-inventory-qty') || chip;
                    showCheckQtyFeedback(feedbackAnchor, 'Could not update quantity. Try again.', true);
                });
        }

        input.addEventListener('keydown', function (event) {
            if (event.key === 'Enter') {
                event.preventDefault();
                finish(true);
            } else if (event.key === 'Escape') {
                event.preventDefault();
                finish(false);
            }
        });

        input.addEventListener('blur', function () {
            window.setTimeout(function () {
                if (activeChipEdit && activeChipEdit.chip === chip) {
                    finish(false);
                }
            }, 120);
        });
    }

    document.querySelectorAll('.net32-chip-editable').forEach(function (chip) {
        chip.addEventListener('click', function (event) {
            if (event.target.closest('.net32-chip-input')) {
                return;
            }

            startChipEdit(chip);
        });
    });

    let activeShopifyQtyEdit = null;

    function cancelShopifyQtyEdit() {
        if (!activeShopifyQtyEdit) {
            return;
        }

        const { chip, valueEl, previousText, input } = activeShopifyQtyEdit;

        if (input && input.parentNode) {
            input.remove();
        }

        if (valueEl) {
            valueEl.textContent = previousText;
        }

        chip.classList.remove('is-editing');
        chip.disabled = false;
        activeShopifyQtyEdit = null;
    }

    function shopifyBadgeWrapId(wrap) {
        if (wrap.dataset.inventoryId) {
            return String(wrap.dataset.inventoryId);
        }

        const fromOverride = String(wrap.dataset.shopifyQtyUpdateUrl || '').match(/\/inventory\/(\d+)\/shopify-override/);
        return fromOverride ? fromOverride[1] : null;
    }

    function refreshShopifyQtyChips(updatedIds, shopifyQty) {
        const idSet = {};
        (updatedIds || []).forEach(function (id) {
            idSet[String(id)] = true;
        });

        document.querySelectorAll('.shopify-badge-wrap').forEach(function (wrap) {
            const wrapId = shopifyBadgeWrapId(wrap);
            if (!wrapId || !idSet[wrapId]) {
                return;
            }

            const chip = wrap.querySelector('.shopify-qty-chip-editable');
            const valueEl = wrap.querySelector('.shopify-qty-value');
            const hasQty = shopifyQty !== null && shopifyQty !== undefined && shopifyQty !== '';

            if (chip) {
                chip.dataset.currentQty = hasQty ? String(shopifyQty) : '';
                chip.title = 'Shopify available qty — click to edit';
            }

            if (valueEl) {
                valueEl.textContent = hasQty ? formatStoreQty(shopifyQty) : '—';
            }
        });
    }

    function updateShopifyBadges(updatedIds, data) {
        const idSet = {};
        (updatedIds || []).forEach(function (id) {
            idSet[String(id)] = true;
        });

        const exists = data.shopify_exists === true;
        const shopifyQty = Object.prototype.hasOwnProperty.call(data, 'shopify_qty') ? data.shopify_qty : null;
        const hasQty = exists && shopifyQty !== null && shopifyQty !== undefined && shopifyQty !== '';
        const displayQty = hasQty ? formatStoreQty(shopifyQty) : '—';

        document.querySelectorAll('.shopify-badge-wrap').forEach(function (wrap) {
            const wrapId = shopifyBadgeWrapId(wrap);
            if (!wrapId || !idSet[wrapId]) {
                return;
            }

            const overrideUrl = '/inventory/' + wrapId + '/shopify-override';

            if (exists) {
                wrap.setAttribute('data-shopify-qty-update-url', overrideUrl);
                wrap.dataset.shopifyQtyUpdateUrl = overrideUrl;
                wrap.innerHTML = ''
                    + '<span class="badge text-bg-success">In Shopify</span>'
                    + '<button type="button" class="shopify-qty-chip shopify-qty-chip-editable"'
                    + ' data-shopify-qty-action="edit"'
                    + ' data-current-qty="' + (hasQty ? String(Number(shopifyQty)) : '') + '"'
                    + ' title="Shopify available qty — click to edit">'
                    + '<span class="shopify-qty-label">Qty</span>'
                    + '<strong class="shopify-qty-value">' + displayQty + '</strong>'
                    + '</button>';
            } else {
                wrap.removeAttribute('data-shopify-qty-update-url');
                delete wrap.dataset.shopifyQtyUpdateUrl;
                wrap.innerHTML = '<span class="badge text-bg-danger">Not in Shopify</span>';
            }
        });
    }

    function postShopifyQty(url, qty, row, chip) {
        if (chip) {
            chip.disabled = true;
        }

        setRowChipsDisabled(row, true);
        showRowProcessing(row, 'Updating Shopify qty...');

        const body = new URLSearchParams();
        body.set('qty', String(qty));

        return fetch(url, {
            method: 'POST',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json',
                'Content-Type': 'application/x-www-form-urlencoded',
            },
            body: body.toString(),
        })
            .then(function (response) {
                return response.json().then(function (data) {
                    return { ok: response.ok, data: data };
                }).catch(function () {
                    return {
                        ok: false,
                        data: { message: 'Unexpected response while updating Shopify qty.' },
                    };
                });
            })
            .then(function (result) {
                const data = result.data || {};

                if (chip) {
                    chip.disabled = false;
                    chip.classList.remove('is-editing');
                }

                setRowChipsDisabled(row, false);

                if (result.ok) {
                    const shopifyQty = Object.prototype.hasOwnProperty.call(data, 'shopify_qty')
                        ? data.shopify_qty
                        : qty;
                    refreshShopifyQtyChips(data.updated_ids || [], shopifyQty);
                }

                const feedbackAnchor = row.querySelector('.check-inventory-qty') || chip || row;
                showCheckQtyFeedback(
                    feedbackAnchor,
                    data.message || (result.ok ? 'Shopify qty updated.' : 'Could not update Shopify qty.'),
                    !result.ok,
                );

                return result;
            })
            .catch(function () {
                if (chip) {
                    chip.disabled = false;
                    chip.classList.remove('is-editing');
                }

                setRowChipsDisabled(row, false);

                const feedbackAnchor = row.querySelector('.check-inventory-qty') || chip || row;
                showCheckQtyFeedback(feedbackAnchor, 'Could not update Shopify qty. Try again.', true);
            });
    }

    function startShopifyQtyEdit(chip) {
        if (!chip || chip.disabled || chip.classList.contains('is-editing')) {
            return;
        }

        cancelShopifyQtyEdit();
        cancelChipEdit();

        const wrap = chip.closest('.shopify-badge-wrap');
        const url = wrap?.dataset.shopifyQtyUpdateUrl;
        const row = chip.closest('tr');
        const valueEl = chip.querySelector('.shopify-qty-value');

        if (!url || !row || !valueEl) {
            return;
        }

        const previousText = valueEl.textContent || '—';
        const input = document.createElement('input');
        input.type = 'number';
        input.min = '0';
        input.step = '1';
        input.className = 'shopify-qty-input';
        input.setAttribute('aria-label', 'Shopify quantity');
        input.value = chip.dataset.currentQty || '';
        input.placeholder = 'Qty';

        valueEl.textContent = '';
        valueEl.appendChild(input);
        chip.classList.add('is-editing');
        activeShopifyQtyEdit = { chip, valueEl, previousText, input, url, row };
        input.focus();
        input.select();

        function restore() {
            valueEl.textContent = previousText;
            chip.classList.remove('is-editing');
            chip.disabled = false;
            activeShopifyQtyEdit = null;
        }

        function finish(save) {
            if (!activeShopifyQtyEdit || activeShopifyQtyEdit.chip !== chip) {
                return;
            }

            const raw = String(input.value || '').trim();
            activeShopifyQtyEdit = null;

            if (!save || raw === '') {
                restore();
                return;
            }

            const qty = Math.max(0, parseInt(raw, 10) || 0);
            valueEl.textContent = String(qty);
            chip.classList.remove('is-editing');
            chip.disabled = true;

            postShopifyQty(url, qty, row, chip);
        }

        input.addEventListener('keydown', function (event) {
            if (event.key === 'Enter') {
                event.preventDefault();
                event.stopPropagation();
                finish(true);
            } else if (event.key === 'Escape') {
                event.preventDefault();
                finish(false);
            }
        });

        input.addEventListener('blur', function () {
            window.setTimeout(function () {
                if (activeShopifyQtyEdit && activeShopifyQtyEdit.chip === chip) {
                    finish(false);
                }
            }, 120);
        });
    }

    document.addEventListener('click', function (event) {
        const chip = event.target.closest('.shopify-qty-chip-editable');

        if (!chip || event.target.closest('.shopify-qty-input')) {
            return;
        }

        startShopifyQtyEdit(chip);
    });

    document.querySelectorAll('.check-shopify-sku').forEach(function (button) {
        button.addEventListener('click', function () {
            const checkUrl = button.dataset.checkShopifyUrl;
            const row = button.closest('tr');

            if (!checkUrl || !row) {
                return;
            }

            const originalHtml = button.innerHTML;
            button.disabled = true;
            button.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>';

            fetch(checkUrl, {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                },
            })
                .then(function (response) {
                    return response.json().then(function (data) {
                        return { ok: response.ok, data: data };
                    }).catch(function () {
                        return {
                            ok: false,
                            data: { message: 'Unexpected response while checking Shopify.' },
                        };
                    });
                })
                .then(function (result) {
                    const data = result.data || {};
                    let updatedIds = (data.updated_ids && data.updated_ids.length)
                        ? data.updated_ids.slice()
                        : (data.id ? [data.id] : []);

                    if (!updatedIds.length) {
                        const rowIdMatch = String(checkUrl).match(/\/inventory\/(\d+)\/check-shopify/);
                        if (rowIdMatch) {
                            updatedIds = [Number(rowIdMatch[1])];
                        }
                    }

                    if (result.ok && Object.prototype.hasOwnProperty.call(data, 'shopify_exists')) {
                        updateShopifyBadges(updatedIds, data);
                    }

                    showCheckQtyFeedback(
                        button,
                        data.message || (result.ok ? 'Shopify check finished.' : 'Could not check Shopify.'),
                        !result.ok,
                    );
                })
                .catch(function () {
                    showCheckQtyFeedback(button, 'Could not check Shopify. Try again.', true);
                })
                .finally(function () {
                    button.disabled = false;
                    button.innerHTML = originalHtml;
                });
        });
    });
})();

(function () {
    const pipelineOptions = document.getElementById('import-pipeline-options');
    const reconcileMode = document.getElementById('import-mode-reconcile');
    const importMode = document.getElementById('import-mode-import');
    const net32Checkbox = document.getElementById('import-with-net32');
    const shopifyCheckbox = document.getElementById('import-with-shopify');
    const shipstationCheckbox = document.getElementById('import-with-shipstation');

    function syncShopifyWithNet32(forceCheck) {
        if (!shopifyCheckbox || !net32Checkbox) {
            return;
        }

        const net32On = !!net32Checkbox.checked && !net32Checkbox.disabled;
        shopifyCheckbox.disabled = !net32On;

        if (!net32On) {
            shopifyCheckbox.checked = false;
            return;
        }

        if (forceCheck) {
            shopifyCheckbox.checked = true;
        }
    }

    function syncPipelineOptionsVisibility() {
        const show = reconcileMode?.checked ?? true;

        if (pipelineOptions) {
            pipelineOptions.classList.toggle('d-none', !show);
        }

        if (net32Checkbox) {
            net32Checkbox.disabled = !show;
        }

        if (shipstationCheckbox) {
            shipstationCheckbox.disabled = !show;
        }

        syncShopifyWithNet32(show && !!net32Checkbox?.checked);
    }

    net32Checkbox?.addEventListener('change', function () {
        syncShopifyWithNet32(!!net32Checkbox.checked);
    });

    reconcileMode?.addEventListener('change', syncPipelineOptionsVisibility);
    importMode?.addEventListener('change', syncPipelineOptionsVisibility);
    syncPipelineOptionsVisibility();
})();

document.getElementById('sheets-sync-form')?.addEventListener('submit', function () {
    const btn = document.getElementById('sheets-sync-submit');
    if (!btn) return;
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span> Starting...';
});

document.getElementById('qty-sync-form')?.addEventListener('submit', function () {
    const btn = document.getElementById('qty-sync-submit');
    if (!btn) return;
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span> Starting...';
});

document.getElementById('shipstation-check-form')?.addEventListener('submit', function () {
    const btn = document.getElementById('shipstation-check-submit');
    if (!btn) return;
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span> Starting...';
});

(function () {
    const panel = document.getElementById('import-status-panel');
    const completePanel = document.getElementById('import-complete-panel');
    const progressBar = document.getElementById('import-progress-bar');
    const progressLabel = document.getElementById('import-progress-label');
    const progressRemaining = document.getElementById('import-progress-remaining');
    const statusBadge = document.getElementById('import-status-badge');
    const statusCounts = document.getElementById('import-status-counts');
    const statusMessage = document.getElementById('import-status-message');
    const completeMessage = document.getElementById('import-complete-message');
    const completeTitle = document.getElementById('import-complete-title');
    const importBtn = document.getElementById('sheets-sync-btn');
    const importSubmit = document.getElementById('sheets-sync-submit');
    const importCancelBtn = document.getElementById('import-cancel-btn');
    let pollTimer = null;
    let cancelRequested = false;
    let activeJobId = importJobIdFromUrl > 0
        ? importJobIdFromUrl
        : (importInitialStatus?.job_id ?? null);

    function setImportControlsDisabled(disabled) {
        if (importBtn) importBtn.disabled = disabled;
        if (importSubmit) importSubmit.disabled = disabled;

        const menuBtn = document.getElementById('google-sheets-menu-btn');

        if (menuBtn) {
            menuBtn.disabled = disabled;
        }
    }

    function setCancelButtonState(status) {
        if (!importCancelBtn) {
            return;
        }

        const canCancel = !!status?.can_cancel && !cancelRequested;
        importCancelBtn.classList.toggle('d-none', !status?.is_active);
        importCancelBtn.disabled = !canCancel;

        if (status?.cancel_requested || cancelRequested) {
            importCancelBtn.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Stopping...';
        } else {
            importCancelBtn.innerHTML = '<i class="bi bi-x-circle"></i> Cancel Import';
        }
    }

    function resolveImportAlertClass(status) {
        if (status === 'completed') {
            return 'success';
        }

        if (status === 'cancelled') {
            return 'warning';
        }

        return 'danger';
    }

    function resolveImportBadgeClass(status) {
        if (status === 'failed') {
            return 'danger';
        }

        if (status === 'completed') {
            return 'success';
        }

        if (status === 'cancelled') {
            return 'secondary';
        }

        if (status === 'queued') {
            return 'info';
        }

        return 'warning';
    }

    function resolveImportProgress(status) {
        const pipelinePhase = status.pipeline_phase || '';
        const isPipelinePhase = pipelinePhase === 'net32'
            || pipelinePhase === 'net32_download'
            || pipelinePhase === 'shipstation';
        const total = Number(status.total) || 0;
        const scanned = Number(status.scanned) || 0;
        const isReconcile = status.import_mode === 'reconcile';
        const phase = status.phase || '';
        const catalog = status.catalog || {};
        const downloadPercent = status.download_percent;
        const hasDownloadProgress = downloadPercent !== null && downloadPercent !== undefined
            && (pipelinePhase === 'net32_download'
                || pipelinePhase === 'net32'
                || phase === 'download');

        if (total <= 0 && !hasDownloadProgress) {
            let preparingLabel = status.status === 'queued'
                ? 'Preparing sync...'
                : 'Reading Google Sheets...';

            if (pipelinePhase === 'net32_download') {
                preparingLabel = 'Downloading Net32 catalogs...';
            } else if (pipelinePhase === 'net32') {
                preparingLabel = 'Starting Net32 quantity sync...';
            } else if (pipelinePhase === 'shipstation') {
                preparingLabel = 'Starting ShipStation location sync...';
            }

            return {
                completePercent: 0,
                remainingPercent: 100,
                remainingCount: 0,
                label: preparingLabel,
            };
        }

        let completePercent = status.percent;

        if (completePercent === null || completePercent === undefined) {
            if (hasDownloadProgress) {
                completePercent = Number(downloadPercent) || 0;
            } else if (total > 0) {
                completePercent = Math.floor((scanned / total) * 100);
            } else {
                completePercent = 0;
            }
        }

        if (total > 0 && scanned >= total && phase !== 'download' && pipelinePhase !== 'net32_download') {
            completePercent = 100;
        } else if ((scanned > 0 || (hasDownloadProgress && Number(downloadPercent) > 0)) && completePercent === 0) {
            completePercent = 1;
        }

        completePercent = Math.max(0, Math.min(100, completePercent));
        const remainingPercent = Math.max(0, 100 - completePercent);
        const remainingCount = Math.max(0, total - scanned);
        let statsSuffix = '';
        let phasePrefix = '';

        if (isPipelinePhase) {
            if (pipelinePhase === 'net32_download') {
                phasePrefix = 'Net32 catalogs — ';
            } else if (pipelinePhase === 'net32') {
                phasePrefix = 'Net32 quantities — ';
            } else {
                phasePrefix = 'ShipStation locations — ';
            }
        }

        if (hasDownloadProgress && (phase === 'download' || pipelinePhase === 'net32_download' || scanned <= 0)) {
            const page = Number(catalog.page) || 0;
            const totalPages = Number(catalog.total_pages) || 0;
            const mapped = Number(catalog.mapped) || 0;
            const store = catalog.store ? String(catalog.store).toUpperCase() : 'Net32';
            statsSuffix = ' — downloading ' + store + ' catalog';
            if (page > 0) {
                statsSuffix += totalPages > 0
                    ? (' page ' + page + '/' + totalPages)
                    : (' page ' + page);
            }
            if (mapped > 0) {
                statsSuffix += ' · ' + mapped + ' offers';
            }
        } else if (isReconcile && !isPipelinePhase) {
            statsSuffix = ' — added ' + (Number(status.added) || 0)
                + ', updated ' + (Number(status.updated) || 0)
                + ', removed ' + (Number(status.removed) || 0)
                + ', unchanged ' + (Number(status.unchanged) || 0)
                + ', skipped (new, not in Net32) ' + (Number(status.ignored) || 0);
        } else if (pipelinePhase === 'net32') {
            statsSuffix = ' — updated ' + (Number(status.net32_updated) || 0)
                + ', not found in Net32 ' + (Number(status.net32_missing) || 0);
        } else if (pipelinePhase === 'shipstation') {
            statsSuffix = ' — moved ' + (Number(status.shipstation_synced) || 0);
        } else if (!isReconcile) {
            statsSuffix = ' — imported ' + (Number(status.imported) || 0);
        }

        const skuPart = total > 0
            ? (' (' + scanned + ' of ' + total + ' SKUs, ' + remainingCount + ' left)')
            : '';

        return {
            completePercent: completePercent,
            remainingPercent: remainingPercent,
            remainingCount: remainingCount,
            label: phasePrefix + completePercent + '% complete · ' + remainingPercent + '% remaining'
                + skuPart
                + statsSuffix,
        };
    }

    function setProgress(status) {
        if (!status || !panel || status.status === 'none') {
            return;
        }

        const progress = resolveImportProgress(status);
        const hasDownloadProgress = status.download_percent !== null
            && status.download_percent !== undefined
            && (
                status.pipeline_phase === 'net32_download'
                || status.pipeline_phase === 'net32'
                || status.phase === 'download'
            );
        const isPreparing = (Number(status.total) || 0) <= 0
            && status.is_active
            && !hasDownloadProgress;

        if (progressBar) {
            if (isPreparing) {
                progressBar.style.width = '0%';
                progressBar.classList.add('progress-bar-animated', 'progress-bar-striped');
                progressBar.parentElement?.setAttribute('aria-valuenow', '0');
            } else {
                progressBar.style.width = progress.completePercent + '%';
                progressBar.classList.add('progress-bar-animated', 'progress-bar-striped');
                progressBar.parentElement?.setAttribute('aria-valuenow', String(progress.completePercent));
            }
        }

        if (progressLabel) {
            progressLabel.textContent = isPreparing
                ? 'Preparing...'
                : progress.completePercent + '% complete';
        }

        if (progressRemaining) {
            progressRemaining.textContent = isPreparing
                ? ''
                : progress.remainingPercent + '% remaining';
        }

        statusBadge.textContent = status.status;
        statusBadge.className = 'badge text-bg-' + resolveImportBadgeClass(status.status);

        if (statusCounts) {
            statusCounts.textContent = progress.label;
        }

        statusMessage.textContent = status.progress_message || 'Working...';
        setCancelButtonState(status);

        if (status.is_active) {
            panel.classList.remove('d-none');
            completePanel.classList.add('d-none');
            setImportControlsDisabled(true);
        }
    }

    function showComplete(status) {
        if (!completePanel || !panel) {
            return;
        }

        panel.classList.add('d-none');
        completePanel.classList.remove('d-none');
        completePanel.className = 'alert alert-' + resolveImportAlertClass(status.status)
            + ' alert-dismissible fade show';

        let message = status.progress_message || (
            status.status === 'cancelled'
                ? (status.import_mode === 'reconcile' ? 'Reconcile cancelled.' : 'Import cancelled.')
                : (status.import_mode === 'reconcile' ? 'Reconcile finished.' : 'Import finished.')
        );

        if (completeTitle) {
            if (status.status === 'cancelled') {
                completeTitle.textContent = status.import_mode === 'reconcile' ? 'Sync cancelled.' : 'Import cancelled.';
            } else if (status.status === 'completed') {
                completeTitle.textContent = status.import_mode === 'reconcile'
                    ? ((status.with_net32 || status.with_shopify || status.with_shipstation) ? 'Full sync finished.' : 'Reconcile finished.')
                    : 'Import finished.';
            } else {
                completeTitle.textContent = status.import_mode === 'reconcile' ? 'Sync failed.' : 'Import failed.';
            }
        }

        if (Array.isArray(status.discovered_sheets) && status.discovered_sheets.length > 0) {
            message += ' New sheet tab(s) added to the dropdown: ' + status.discovered_sheets.join(', ') + '.';
        }

        completeMessage.textContent = message;
        updateSheetNameSelects(status.sheet_names || inventorySheetNames);
        setImportControlsDisabled(false);
        setCancelButtonState(status);
        cancelRequested = false;
        scheduleAlertDismiss(completePanel, ALERT_DISMISS_MS);

        if (status.job_id) {
            sessionStorage.setItem('inventory-import-complete-' + status.job_id, '1');
        }
    }

    function updateSheetNameSelects(names) {
        if (!Array.isArray(names) || names.length === 0) {
            return;
        }

        const filterSelect = document.getElementById('sheet');
        const currentFilterNames = filterSelect
            ? Array.from(filterSelect.options)
                .map(function (option) { return option.value; })
                .filter(Boolean)
            : [];

        // Skip DOM rebuild when nothing changed (avoids closing an open select).
        if (
            currentFilterNames.length === names.length
            && currentFilterNames.every(function (name, index) { return name === names[index]; })
        ) {
            return;
        }

        const selectedFilter = filterSelect?.value || '';
        const importSelect = document.getElementById('import-sheet-name');
        const selectedImport = importSelect?.value || '';
        const qtySyncSelect = document.getElementById('qty-sync-sheet-name');
        const selectedQtySync = qtySyncSelect?.value || '';
        const shipStationCheckSelect = document.getElementById('shipstation-check-sheet-name');
        const selectedShipStationCheck = shipStationCheckSelect?.value || '';
        const datalist = document.getElementById('inventory-sheet-options');

        if (filterSelect) {
            filterSelect.innerHTML = '<option value="">All sheets</option>';
            names.forEach(function (name) {
                const option = document.createElement('option');
                option.value = name;
                option.textContent = name;
                if (name === selectedFilter) {
                    option.selected = true;
                }
                filterSelect.appendChild(option);
            });
        }

        if (importSelect) {
            importSelect.innerHTML = '<option value="">Choose a sheet...</option><option value="*">All sheets</option>';
            names.forEach(function (name) {
                const option = document.createElement('option');
                option.value = name;
                option.textContent = name;
                if (name === selectedImport) {
                    option.selected = true;
                }
                importSelect.appendChild(option);
            });
        }

        if (qtySyncSelect) {
            qtySyncSelect.innerHTML = '<option value="">Choose a sheet...</option><option value="*">All sheets</option>';
            names.forEach(function (name) {
                const option = document.createElement('option');
                option.value = name;
                option.textContent = name;
                if (name === selectedQtySync) {
                    option.selected = true;
                }
                qtySyncSelect.appendChild(option);
            });

            if (selectedQtySync === '*') {
                qtySyncSelect.value = '*';
            }
        }

        if (shipStationCheckSelect) {
            shipStationCheckSelect.innerHTML = '<option value="">Choose a sheet...</option><option value="*">All sheets</option>';
            names.forEach(function (name) {
                const option = document.createElement('option');
                option.value = name;
                option.textContent = name;
                if (name === selectedShipStationCheck) {
                    option.selected = true;
                }
                shipStationCheckSelect.appendChild(option);
            });
        }

        if (datalist) {
            datalist.innerHTML = '';
            names.forEach(function (name) {
                const option = document.createElement('option');
                option.value = name;
                datalist.appendChild(option);
            });
        }
    }

    function cancelImportJob() {
        if (!activeJobId || cancelRequested) {
            return;
        }

        if (!window.confirm('Cancel this inventory import? SKUs already imported will stay in the database.')) {
            return;
        }

        cancelRequested = true;
        setCancelButtonState({ is_active: true, can_cancel: false, cancel_requested: true });

        const body = new URLSearchParams();
        body.set(importCsrfName, importCsrfHash);
        body.set('job_id', String(activeJobId));

        fetch(importCancelUrl, {
            method: 'POST',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json',
                'Content-Type': 'application/x-www-form-urlencoded',
            },
            body: body.toString(),
        })
            .then(function (response) {
                return response.json().then(function (data) {
                    return { ok: response.ok, data: data };
                });
            })
            .then(function (result) {
                const data = result.data || {};

                if (!result.ok || !data.ok) {
                    cancelRequested = false;
                    window.alert(data.message || 'Could not cancel the import.');
                    setCancelButtonState({ is_active: true, can_cancel: true, cancel_requested: false });
                    return;
                }

                if (data.status === 'cancelled') {
                    cancelRequested = false;
                    poll();
                    return;
                }

                if (statusMessage) {
                    statusMessage.textContent = data.message || 'Stopping import...';
                }

                poll();
            })
            .catch(function () {
                cancelRequested = false;
                window.alert('Could not cancel the import. Please try again.');
                setCancelButtonState({ is_active: true, can_cancel: true, cancel_requested: false });
            });
    }

    importCancelBtn?.addEventListener('click', cancelImportJob);

    function poll() {
        const url = activeJobId ? importStatusUrl + '?job_id=' + activeJobId : importStatusUrl;

        fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (response) { return response.json(); })
            .then(function (status) {
                if (!status || status.status === 'none') {
                    clearInterval(pollTimer);
                    setImportControlsDisabled(false);
                    setCancelButtonState(null);
                    cancelRequested = false;
                    return;
                }

                activeJobId = status.job_id;
                setProgress(status);

                // Don't rebuild filter dropdowns while the job is running — that
                // closes an open "Sheet tab" select every poll tick (~2s).
                if (!status.is_active) {
                    clearInterval(pollTimer);
                    showComplete(status);
                }
            })
            .catch(function () {
                clearInterval(pollTimer);
                setImportControlsDisabled(false);
                setCancelButtonState(null);
                cancelRequested = false;
            });
    }

    if ((importInitialStatus && importInitialStatus.is_active) || importJobIdFromUrl > 0) {
        if (importInitialStatus) {
            setProgress(importInitialStatus);
        } else if (panel) {
            panel.classList.remove('d-none');
            if (progressLabel) {
                progressLabel.textContent = 'Preparing...';
            }
            if (statusCounts) {
                statusCounts.textContent = 'Starting import...';
            }
            setImportControlsDisabled(true);
        }

        poll();
        pollTimer = setInterval(poll, 2000);
    } else if (
        importInitialStatus
        && !importInitialStatus.is_active
        && importInitialStatus.finished_at
        && importInitialStatus.job_id
        && !sessionStorage.getItem('inventory-import-complete-' + importInitialStatus.job_id)
    ) {
        const finishedAt = new Date(String(importInitialStatus.finished_at).replace(' ', 'T'));
        if (!Number.isNaN(finishedAt.getTime()) && (Date.now() - finishedAt.getTime()) < 15000) {
            showComplete(importInitialStatus);
        }
    }
})();
</script>

<script>
(function () {
    const panel = document.getElementById('qty-sync-status-panel');
    const completePanel = document.getElementById('qty-sync-complete-panel');
    const progressBar = document.getElementById('qty-sync-progress-bar');
    const progressLabel = document.getElementById('qty-sync-progress-label');
    const progressRemaining = document.getElementById('qty-sync-progress-remaining');
    const statusBadge = document.getElementById('qty-sync-status-badge');
    const statusCounts = document.getElementById('qty-sync-status-counts');
    const statusMessage = document.getElementById('qty-sync-status-message');
    const completeMessage = document.getElementById('qty-sync-complete-message');
    const completeTitle = document.getElementById('qty-sync-complete-title');
    const qtySyncBtn = document.getElementById('qty-sync-btn');
    const qtySyncSubmit = document.getElementById('qty-sync-submit');
    const qtySyncCancelBtn = document.getElementById('qty-sync-cancel-btn');
    let pollTimer = null;
    let cancelRequested = false;
    let activeJobId = qtySyncJobIdFromUrl > 0
        ? qtySyncJobIdFromUrl
        : (qtySyncInitialStatus?.job_id ?? null);

    function setQtySyncControlsDisabled(disabled) {
        if (qtySyncBtn) qtySyncBtn.disabled = disabled;
        if (qtySyncSubmit) qtySyncSubmit.disabled = disabled;

        const menuBtn = document.getElementById('sync-check-menu-btn');
        const checkDisabled = document.getElementById('shipstation-check-btn')?.disabled ?? false;

        if (menuBtn) {
            menuBtn.disabled = disabled && checkDisabled;
        }
    }

    function updateLastNet32QtySyncDisplay(status) {
        const element = document.getElementById('last-net32-qty-sync-at');

        if (!element || !status?.last_net32_qty_sync_at_display) {
            return;
        }

        element.textContent = status.last_net32_qty_sync_at_display;
    }

    function setCancelButtonState(status) {
        if (!qtySyncCancelBtn) {
            return;
        }

        const canCancel = !!status?.can_cancel && !cancelRequested;
        const forceStop = !!status?.cancel_requested || cancelRequested;
        qtySyncCancelBtn.classList.toggle('d-none', !status?.is_active);
        qtySyncCancelBtn.disabled = !status?.is_active || (!canCancel && !forceStop);
        qtySyncCancelBtn.dataset.forceStop = forceStop ? '1' : '0';

        if (forceStop) {
            qtySyncCancelBtn.innerHTML = '<i class="bi bi-x-octagon"></i> Force Stop Sync';
        } else {
            qtySyncCancelBtn.innerHTML = '<i class="bi bi-x-circle"></i> Cancel Sync';
        }
    }

    function resolveQtySyncAlertClass(status) {
        if (status === 'completed') {
            return 'success';
        }

        if (status === 'cancelled') {
            return 'warning';
        }

        return 'danger';
    }

    function resolveQtySyncBadgeClass(status) {
        if (status === 'failed') {
            return 'danger';
        }

        if (status === 'completed') {
            return 'success';
        }

        if (status === 'cancelled') {
            return 'secondary';
        }

        if (status === 'queued') {
            return 'info';
        }

        return 'warning';
    }

    function resolveQtySyncProgress(status) {
        const total = Number(status.total) || 0;
        const processed = Number(status.processed) || 0;
        const phase = status.phase || '';
        const catalog = status.catalog || {};
        const downloadPercent = status.download_percent;

        if (total <= 0 && (downloadPercent === null || downloadPercent === undefined)) {
            return {
                completePercent: 0,
                remainingPercent: 100,
                label: status.status === 'queued' ? 'Preparing quantity sync...' : 'Starting Net32 checks...',
            };
        }

        let completePercent = status.percent;

        if (completePercent === null || completePercent === undefined) {
            if (downloadPercent !== null && downloadPercent !== undefined) {
                completePercent = Number(downloadPercent) || 0;
            } else {
                completePercent = total > 0 ? Math.floor((processed / total) * 100) : 0;
            }
        }

        if (status.status === 'completed' || (processed >= total && total > 0 && phase !== 'download')) {
            completePercent = 100;
        } else if ((processed > 0 || (downloadPercent !== null && downloadPercent !== undefined && Number(downloadPercent) > 0))
            && completePercent === 0) {
            completePercent = 1;
        }

        completePercent = Math.max(0, Math.min(100, completePercent));
        const remainingPercent = Math.max(0, 100 - completePercent);

        let label = completePercent + '% complete · ' + remainingPercent + '% remaining';

        if (phase === 'download' || (processed <= 0 && downloadPercent !== null && downloadPercent !== undefined)) {
            const page = Number(catalog.page) || 0;
            const totalPages = Number(catalog.total_pages) || 0;
            const mapped = Number(catalog.mapped) || 0;
            const store = catalog.store ? String(catalog.store).toUpperCase() : 'Net32';
            label += ' — downloading ' + store + ' catalog';
            if (page > 0) {
                label += totalPages > 0
                    ? (' page ' + page + '/' + totalPages)
                    : (' page ' + page);
            }
            if (mapped > 0) {
                label += ' · ' + mapped + ' offers';
            }
        } else {
            label += ' (' + processed + ' of ' + total + ' SKUs)'
                + ' — updated ' + (Number(status.updated) || 0)
                + ', unchanged ' + (Number(status.unchanged) || 0)
                + ', not in Net32 ' + (Number(status.missing) || 0);
        }

        return {
            completePercent: completePercent,
            remainingPercent: remainingPercent,
            label: label,
        };
    }

    function setProgress(status) {
        if (!status || !panel || status.status === 'none') {
            return;
        }

        const progress = resolveQtySyncProgress(status);
        const hasDownloadProgress = status.download_percent !== null
            && status.download_percent !== undefined;
        const isPreparing = (Number(status.total) || 0) <= 0
            && status.is_active
            && !hasDownloadProgress;

        if (progressBar) {
            if (isPreparing) {
                progressBar.style.width = '0%';
                progressBar.classList.add('progress-bar-animated', 'progress-bar-striped');
                progressBar.parentElement?.setAttribute('aria-valuenow', '0');
            } else {
                progressBar.style.width = progress.completePercent + '%';
                progressBar.classList.add('progress-bar-animated', 'progress-bar-striped');
                progressBar.parentElement?.setAttribute('aria-valuenow', String(progress.completePercent));
            }
        }

        if (progressLabel) {
            progressLabel.textContent = isPreparing
                ? 'Preparing...'
                : progress.completePercent + '% complete';
        }

        if (progressRemaining) {
            progressRemaining.textContent = isPreparing
                ? ''
                : progress.remainingPercent + '% remaining';
        }

        statusBadge.textContent = status.status;
        statusBadge.className = 'badge text-bg-' + resolveQtySyncBadgeClass(status.status);

        if (statusCounts) {
            statusCounts.textContent = progress.label;
        }

        statusMessage.textContent = status.progress_message || 'Checking Net32 quantities...';
        setCancelButtonState(status);
        updateLastNet32QtySyncDisplay(status);

        if (status.is_active) {
            panel.classList.remove('d-none');
            completePanel.classList.add('d-none');
            setQtySyncControlsDisabled(true);
        }
    }

    function showComplete(status) {
        if (!completePanel || !panel) {
            return;
        }

        panel.classList.add('d-none');
        completePanel.classList.remove('d-none');
        completePanel.className = 'alert alert-' + resolveQtySyncAlertClass(status.status)
            + ' alert-dismissible fade show';

        const message = status.progress_message || (
            status.status === 'cancelled' ? 'Quantity sync cancelled.' : 'Quantity sync finished.'
        );

        if (completeTitle) {
            completeTitle.textContent = status.status === 'cancelled'
                ? 'Quantity sync cancelled.'
                : 'Quantity sync finished.';
        }

        completeMessage.textContent = message;
        updateLastNet32QtySyncDisplay(status);
        setQtySyncControlsDisabled(false);
        setCancelButtonState(null);
        cancelRequested = false;

        if (status.job_id) {
            sessionStorage.setItem('inventory-qty-sync-complete-' + status.job_id, '1');
        }
    }

    function cancelQtySyncJob() {
        if (!activeJobId) {
            return;
        }

        const isForceStop = qtySyncCancelBtn?.dataset.forceStop === '1';

        const confirmMessage = isForceStop
            ? 'Force stop this quantity sync now? It will be marked cancelled immediately.'
            : 'Cancel this Net32 quantity sync? Quantities already updated will stay as they are.';

        if (!window.confirm(confirmMessage)) {
            return;
        }

        if (!isForceStop) {
            cancelRequested = true;
        }

        setCancelButtonState({ is_active: true, can_cancel: false, cancel_requested: true });

        const body = new URLSearchParams();
        body.set(importCsrfName, importCsrfHash);
        body.set('job_id', String(activeJobId));

        fetch(qtySyncCancelUrl, {
            method: 'POST',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json',
                'Content-Type': 'application/x-www-form-urlencoded',
            },
            body: body.toString(),
        })
            .then(function (response) {
                return response.json().then(function (data) {
                    return { ok: response.ok, data: data };
                });
            })
            .then(function (result) {
                const data = result.data || {};

                if (!result.ok || !data.ok) {
                    cancelRequested = false;
                    window.alert(data.message || 'Could not cancel the quantity sync.');
                    setCancelButtonState({ is_active: true, can_cancel: true, cancel_requested: false });
                    return;
                }

                if (data.status === 'cancelled') {
                    cancelRequested = false;
                    poll();
                    return;
                }

                setCancelButtonState({ is_active: true, can_cancel: false, cancel_requested: true });
                poll();
            })
            .catch(function () {
                cancelRequested = false;
                window.alert('Could not cancel the quantity sync. Please try again.');
                setCancelButtonState({ is_active: true, can_cancel: true, cancel_requested: false });
            });
    }

    qtySyncCancelBtn?.addEventListener('click', cancelQtySyncJob);

    function poll() {
        const url = activeJobId ? qtySyncStatusUrl + '?job_id=' + activeJobId : qtySyncStatusUrl;

        fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (response) { return response.json(); })
            .then(function (status) {
                if (!status || status.status === 'none') {
                    clearInterval(pollTimer);
                    setQtySyncControlsDisabled(false);
                    setCancelButtonState(null);
                    cancelRequested = false;
                    return;
                }

                activeJobId = status.job_id;
                setProgress(status);

                if (!status.is_active) {
                    clearInterval(pollTimer);
                    showComplete(status);
                }
            })
            .catch(function () {
                clearInterval(pollTimer);
                setQtySyncControlsDisabled(false);
                setCancelButtonState(null);
                cancelRequested = false;
            });
    }

    if ((qtySyncInitialStatus && qtySyncInitialStatus.is_active) || qtySyncJobIdFromUrl > 0) {
        if (qtySyncInitialStatus) {
            setProgress(qtySyncInitialStatus);
        } else if (panel) {
            panel.classList.remove('d-none');
            if (progressLabel) {
                progressLabel.textContent = 'Preparing...';
            }
            if (statusCounts) {
                statusCounts.textContent = 'Starting quantity sync...';
            }
            setQtySyncControlsDisabled(true);
        }

        poll();
        pollTimer = setInterval(poll, 2000);
    } else if (
        qtySyncInitialStatus
        && !qtySyncInitialStatus.is_active
        && qtySyncInitialStatus.finished_at
        && qtySyncInitialStatus.job_id
        && !sessionStorage.getItem('inventory-qty-sync-complete-' + qtySyncInitialStatus.job_id)
    ) {
        const finishedAt = new Date(String(qtySyncInitialStatus.finished_at).replace(' ', 'T'));
        if (!Number.isNaN(finishedAt.getTime()) && (Date.now() - finishedAt.getTime()) < 15000) {
            showComplete(qtySyncInitialStatus);
        }
    }
})();
</script>

<script>
(function () {
    const panel = document.getElementById('shipstation-check-status-panel');
    const completePanel = document.getElementById('shipstation-check-complete-panel');
    const progressBar = document.getElementById('shipstation-check-progress-bar');
    const progressLabel = document.getElementById('shipstation-check-progress-label');
    const progressRemaining = document.getElementById('shipstation-check-progress-remaining');
    const statusBadge = document.getElementById('shipstation-check-status-badge');
    const statusCounts = document.getElementById('shipstation-check-status-counts');
    const statusMessage = document.getElementById('shipstation-check-status-message');
    const completeMessage = document.getElementById('shipstation-check-complete-message');
    const completeTitle = document.getElementById('shipstation-check-complete-title');
    const checkBtn = document.getElementById('shipstation-check-btn');
    const checkSubmit = document.getElementById('shipstation-check-submit');
    const checkCancelBtn = document.getElementById('shipstation-check-cancel-btn');
    let pollTimer = null;
    let cancelRequested = false;
    let activeJobId = shipStationCheckJobIdFromUrl > 0
        ? shipStationCheckJobIdFromUrl
        : (shipStationCheckInitialStatus?.job_id ?? null);

    function setCheckControlsDisabled(disabled) {
        if (checkBtn) checkBtn.disabled = disabled;
        if (checkSubmit) checkSubmit.disabled = disabled;

        const menuBtn = document.getElementById('sync-check-menu-btn');
        const qtyDisabled = document.getElementById('qty-sync-btn')?.disabled ?? false;

        if (menuBtn) {
            menuBtn.disabled = disabled && qtyDisabled;
        }
    }

    function updateLastShipStationCheckDisplay(status) {
        const element = document.getElementById('last-shipstation-check-at');

        if (!element || !status?.last_shipstation_check_at_display) {
            return;
        }

        element.textContent = status.last_shipstation_check_at_display;
    }

    function setCancelButtonState(status) {
        if (!checkCancelBtn) {
            return;
        }

        const canCancel = !!status?.can_cancel && !cancelRequested;
        const forceStop = !!status?.cancel_requested || cancelRequested;
        checkCancelBtn.classList.toggle('d-none', !status?.is_active);
        checkCancelBtn.disabled = !status?.is_active || (!canCancel && !forceStop);
        checkCancelBtn.dataset.forceStop = forceStop ? '1' : '0';
        checkCancelBtn.innerHTML = forceStop
            ? '<i class="bi bi-x-octagon"></i> Force Stop Sync'
            : '<i class="bi bi-x-circle"></i> Cancel Sync';
    }

    function resolveProgress(status) {
        const total = Number(status.total) || 0;
        const processed = Number(status.processed) || 0;

        if (total <= 0) {
            return {
                completePercent: 0,
                remainingPercent: 100,
                label: status.status === 'queued' ? 'Preparing location sync...' : 'Starting ShipStation sync...',
            };
        }

        let completePercent = status.percent;

        if (completePercent === null || completePercent === undefined) {
            completePercent = Math.floor((processed / total) * 100);
        }

        if (processed >= total) {
            completePercent = 100;
        } else if (processed > 0 && completePercent === 0) {
            completePercent = 1;
        }

        completePercent = Math.max(0, Math.min(100, completePercent));

        return {
            completePercent: completePercent,
            remainingPercent: Math.max(0, 100 - completePercent),
            label: completePercent + '% complete · ' + Math.max(0, 100 - completePercent) + '% remaining'
                + ' (' + processed + ' of ' + total + ' SKUs)'
                + ' — moved ' + (Number(status.synced) || 0)
                + ', match ' + (Number(status.matched) || 0)
                + ', mismatch ' + (Number(status.mismatched) || 0)
                + ', missing ' + (Number(status.missing) || 0)
                + ', empty ' + (Number(status.empty_location) || 0),
        };
    }

    function resolveAlertClass(status) {
        if (status === 'completed') return 'success';
        if (status === 'cancelled') return 'warning';
        return 'danger';
    }

    function resolveBadgeClass(status) {
        if (status === 'failed') return 'danger';
        if (status === 'completed') return 'success';
        if (status === 'cancelled') return 'secondary';
        if (status === 'queued') return 'info';
        return 'info';
    }

    function setProgress(status) {
        if (!status || !panel || status.status === 'none') {
            return;
        }

        const progress = resolveProgress(status);
        const isPreparing = (Number(status.total) || 0) <= 0 && status.is_active;

        if (progressBar) {
            progressBar.style.width = isPreparing ? '0%' : progress.completePercent + '%';
            progressBar.classList.add('progress-bar-animated', 'progress-bar-striped');
            progressBar.parentElement?.setAttribute('aria-valuenow', isPreparing ? '0' : String(progress.completePercent));
        }

        if (progressLabel) {
            progressLabel.textContent = isPreparing ? 'Preparing...' : progress.completePercent + '% complete';
        }

        if (progressRemaining) {
            progressRemaining.textContent = isPreparing ? '' : progress.remainingPercent + '% remaining';
        }

        statusBadge.textContent = status.status;
        statusBadge.className = 'badge text-bg-' + resolveBadgeClass(status.status);

        if (statusCounts) {
            statusCounts.textContent = progress.label;
        }

        statusMessage.textContent = status.progress_message || 'Syncing ShipStation locations...';
        setCancelButtonState(status);
        updateLastShipStationCheckDisplay(status);

        if (status.is_active) {
            panel.classList.remove('d-none');
            completePanel.classList.add('d-none');
            setCheckControlsDisabled(true);
        }
    }

    function showComplete(status) {
        if (!completePanel || !panel) {
            return;
        }

        panel.classList.add('d-none');
        completePanel.classList.remove('d-none');
        completePanel.className = 'alert alert-' + resolveAlertClass(status.status) + ' alert-dismissible fade show';

        if (completeTitle) {
            completeTitle.textContent = status.status === 'cancelled'
                ? 'ShipStation location sync cancelled.'
                : 'ShipStation location sync finished.';
        }

        completeMessage.textContent = status.progress_message || completeTitle.textContent;
        updateLastShipStationCheckDisplay(status);
        setCheckControlsDisabled(false);
        setCancelButtonState(null);
        cancelRequested = false;

        if (status.job_id) {
            sessionStorage.setItem('inventory-shipstation-check-complete-' + status.job_id, '1');
        }

        if (status.status === 'completed') {
            window.setTimeout(function () {
                window.location.reload();
            }, 1500);
        }
    }

    function cancelCheckJob() {
        if (!activeJobId) {
            return;
        }

        const isForceStop = checkCancelBtn?.dataset.forceStop === '1';
        const confirmMessage = isForceStop
            ? 'Force stop this ShipStation location sync now?'
            : 'Cancel this ShipStation location sync? Rows already synced will stay updated.';

        if (!window.confirm(confirmMessage)) {
            return;
        }

        if (!isForceStop) {
            cancelRequested = true;
        }

        setCancelButtonState({ is_active: true, can_cancel: false, cancel_requested: true });

        const body = new URLSearchParams();
        body.set(importCsrfName, importCsrfHash);
        body.set('job_id', String(activeJobId));

        fetch(shipStationCheckCancelUrl, {
            method: 'POST',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json',
                'Content-Type': 'application/x-www-form-urlencoded',
            },
            body: body.toString(),
        })
            .then(function (response) {
                return response.json().then(function (data) {
                    return { ok: response.ok, data: data };
                });
            })
            .then(function (result) {
                const data = result.data || {};

                if (!result.ok || !data.ok) {
                    cancelRequested = false;
                    window.alert(data.message || 'Could not cancel the location check.');
                    setCancelButtonState({ is_active: true, can_cancel: true, cancel_requested: false });
                    return;
                }

                if (data.status === 'cancelled') {
                    cancelRequested = false;
                    poll();
                    return;
                }

                setCancelButtonState({ is_active: true, can_cancel: false, cancel_requested: true });
                poll();
            })
            .catch(function () {
                cancelRequested = false;
                window.alert('Could not cancel the location check. Please try again.');
                setCancelButtonState({ is_active: true, can_cancel: true, cancel_requested: false });
            });
    }

    checkCancelBtn?.addEventListener('click', cancelCheckJob);

    function poll() {
        const url = activeJobId ? shipStationCheckStatusUrl + '?job_id=' + activeJobId : shipStationCheckStatusUrl;

        fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (response) { return response.json(); })
            .then(function (status) {
                if (!status || status.status === 'none') {
                    clearInterval(pollTimer);
                    setCheckControlsDisabled(false);
                    setCancelButtonState(null);
                    cancelRequested = false;
                    return;
                }

                activeJobId = status.job_id;
                setProgress(status);

                if (!status.is_active) {
                    clearInterval(pollTimer);
                    showComplete(status);
                }
            })
            .catch(function () {
                clearInterval(pollTimer);
                setCheckControlsDisabled(false);
                setCancelButtonState(null);
                cancelRequested = false;
            });
    }

    if ((shipStationCheckInitialStatus && shipStationCheckInitialStatus.is_active) || shipStationCheckJobIdFromUrl > 0) {
        if (shipStationCheckInitialStatus) {
            setProgress(shipStationCheckInitialStatus);
        } else if (panel) {
            panel.classList.remove('d-none');
            if (progressLabel) progressLabel.textContent = 'Preparing...';
            if (statusCounts) statusCounts.textContent = 'Starting location check...';
            setCheckControlsDisabled(true);
        }

        poll();
        pollTimer = setInterval(poll, 2000);
    } else if (
        shipStationCheckInitialStatus
        && !shipStationCheckInitialStatus.is_active
        && shipStationCheckInitialStatus.finished_at
        && shipStationCheckInitialStatus.job_id
        && !sessionStorage.getItem('inventory-shipstation-check-complete-' + shipStationCheckInitialStatus.job_id)
    ) {
        const finishedAt = new Date(String(shipStationCheckInitialStatus.finished_at).replace(' ', 'T'));
        if (!Number.isNaN(finishedAt.getTime()) && (Date.now() - finishedAt.getTime()) < 15000) {
            showComplete(shipStationCheckInitialStatus);
        }
    }
})();
</script>

<script>
(function () {
    const panel = document.getElementById('shopify-match-status-panel');
    const completePanel = document.getElementById('shopify-match-complete-panel');
    const progressBar = document.getElementById('shopify-match-progress-bar');
    const progressLabel = document.getElementById('shopify-match-progress-label');
    const statusBadge = document.getElementById('shopify-match-status-badge');
    const statusCounts = document.getElementById('shopify-match-status-counts');
    const statusMessage = document.getElementById('shopify-match-status-message');
    const completeMessage = document.getElementById('shopify-match-complete-message');
    const completeTitle = document.getElementById('shopify-match-complete-title');
    const shopifyMatchBtn = document.getElementById('shopify-match-btn');
    const shopifyMatchSubmit = document.getElementById('shopify-match-submit');
    let pollTimer = null;
    let activeJobId = shopifyMatchJobIdFromUrl > 0
        ? shopifyMatchJobIdFromUrl
        : (shopifyMatchInitialStatus?.job_id ?? null);

    function setShopifyMatchControlsDisabled(disabled) {
        if (shopifyMatchBtn) shopifyMatchBtn.disabled = disabled;
        if (shopifyMatchSubmit) shopifyMatchSubmit.disabled = disabled;
    }

    function updateLastShopifyDisplay(status) {
        const element = document.getElementById('last-shopify-check-at');
        if (!element || !status?.last_shopify_check_at_display) {
            return;
        }
        element.textContent = status.last_shopify_check_at_display;
    }

    function formatBreakdown(result) {
        if (!result || typeof result !== 'object') {
            return '';
        }

        const parts = [
            'Active products: ' + (result.active_products ?? '—'),
            'Active SKUs: ' + (result.active_skus ?? result.shopify_skus ?? '—'),
            'Inventory rows in Shopify: ' + (result.matched ?? '—')
                + ' (' + (result.matched_unique_skus ?? '—') + ' unique SKUs)',
            'Inventory rows not in Shopify: ' + (result.missing ?? '—'),
            'Shopify SKUs not in inventory: ' + (result.shopify_skus_not_in_inventory ?? '—'),
            'SKU match: case-insensitive',
        ];

        const sample = Array.isArray(result.shopify_skus_not_in_inventory_sample)
            ? result.shopify_skus_not_in_inventory_sample
            : [];

        if (sample.length > 0) {
            parts.push('Examples not in inventory: ' + sample.slice(0, 10).join(', ')
                + (sample.length > 10 ? '…' : ''));
        }

        return parts.join('<br>');
    }

    function setProgress(status) {
        if (!panel || !status) {
            return;
        }

        panel.classList.remove('d-none');
        const percent = Math.max(0, Math.min(100, Number(status.progress_percent || 0)));

        if (progressBar) {
            progressBar.style.width = percent + '%';
            progressBar.setAttribute('aria-valuenow', String(percent));
        }
        if (progressLabel) {
            progressLabel.textContent = percent + '%';
        }
        if (statusBadge) {
            statusBadge.textContent = status.status || 'running';
            statusBadge.className = 'badge text-bg-' + (status.status === 'failed' ? 'danger' : 'success');
        }
        if (statusMessage) {
            statusMessage.textContent = status.progress_message || status.message || '';
        }
        if (statusCounts) {
            const result = status.result || {};
            const bits = [];
            if (result.active_products != null) bits.push('Products ' + result.active_products);
            if (result.active_skus != null || result.shopify_skus != null) {
                bits.push('SKUs ' + (result.active_skus ?? result.shopify_skus));
            }
            if (result.matched != null) bits.push('Matched rows ' + result.matched);
            if (result.missing != null) bits.push('Not in Shopify ' + result.missing);
            statusCounts.textContent = bits.join(' · ');
        }

        setShopifyMatchControlsDisabled(!!status.is_active);
    }

    function cleanShopifyMatchJobFromUrl() {
        try {
            const url = new URL(window.location.href);
            if (!url.searchParams.has('shopify_match_job')) {
                return;
            }
            url.searchParams.delete('shopify_match_job');
            const next = url.pathname + (url.search ? url.search : '') + url.hash;
            window.history.replaceState({}, '', next);
        } catch (e) {
            // ignore
        }
    }

    function completeStorageKey(jobId) {
        return jobId ? 'inventory-shopify-match-complete-' + jobId : null;
    }

    function showComplete(status) {
        if (panel) panel.classList.add('d-none');
        setShopifyMatchControlsDisabled(false);
        updateLastShopifyDisplay(status);
        cleanShopifyMatchJobFromUrl();

        const storageKey = completeStorageKey(status.job_id);
        if (storageKey && sessionStorage.getItem(storageKey) === '1') {
            return;
        }

        if (!completePanel) {
            return;
        }

        const ok = status.status === 'completed';
        completePanel.classList.remove('d-none', 'alert-success', 'alert-danger');
        completePanel.classList.add(ok ? 'alert-success' : 'alert-danger');

        if (completeTitle) {
            completeTitle.textContent = ok ? 'Shopify match finished.' : 'Shopify match failed.';
        }
        if (completeMessage) {
            completeMessage.innerHTML = ok
                ? formatBreakdown(status.result || {})
                : (status.message || status.progress_message || 'Match failed.');
        }

        if (storageKey) {
            sessionStorage.setItem(storageKey, '1');
        }
    }

    function poll() {
        if (!shopifyMatchStatusUrl) {
            return;
        }

        const url = new URL(shopifyMatchStatusUrl, window.location.origin);
        if (activeJobId) {
            url.searchParams.set('job_id', String(activeJobId));
        }

        fetch(url.toString(), { headers: { 'Accept': 'application/json' } })
            .then(function (response) { return response.json(); })
            .then(function (status) {
                if (!status || status.status === 'none') {
                    return;
                }

                if (status.job_id) {
                    activeJobId = status.job_id;
                }

                if (status.is_active) {
                    setProgress(status);
                    return;
                }

                clearInterval(pollTimer);
                showComplete(status);
            })
            .catch(function () {
                clearInterval(pollTimer);
                setShopifyMatchControlsDisabled(false);
            });
    }

    const initialActive = !!(shopifyMatchInitialStatus && shopifyMatchInitialStatus.is_active);
    const initialCompleted = !!(
        shopifyMatchInitialStatus
        && !shopifyMatchInitialStatus.is_active
        && (shopifyMatchInitialStatus.status === 'completed' || shopifyMatchInitialStatus.status === 'failed')
    );

    if (initialActive) {
        setProgress(shopifyMatchInitialStatus);
        poll();
        pollTimer = setInterval(poll, 1500);
    } else if (shopifyMatchJobIdFromUrl > 0 && !initialCompleted) {
        // Job id in URL but status not loaded yet — poll until done.
        if (panel) {
            panel.classList.remove('d-none');
            if (progressLabel) progressLabel.textContent = 'Preparing...';
            if (statusCounts) statusCounts.textContent = 'Starting Shopify match...';
            setShopifyMatchControlsDisabled(true);
        }
        poll();
        pollTimer = setInterval(poll, 1500);
    } else if (initialCompleted) {
        // Already finished: show summary once, strip job id from URL, no reload loop.
        cleanShopifyMatchJobFromUrl();
        const key = completeStorageKey(shopifyMatchInitialStatus.job_id);
        if (!key || sessionStorage.getItem(key) !== '1') {
            showComplete(shopifyMatchInitialStatus);
        }
    }
})();
</script>

<script>
(function () {
    const panel = document.getElementById('shopify-qty-sync-status-panel');
    const completePanel = document.getElementById('shopify-qty-sync-complete-panel');
    const progressBar = document.getElementById('shopify-qty-sync-progress-bar');
    const progressLabel = document.getElementById('shopify-qty-sync-progress-label');
    const statusBadge = document.getElementById('shopify-qty-sync-status-badge');
    const statusCounts = document.getElementById('shopify-qty-sync-status-counts');
    const statusMessage = document.getElementById('shopify-qty-sync-status-message');
    const completeMessage = document.getElementById('shopify-qty-sync-complete-message');
    const completeTitle = document.getElementById('shopify-qty-sync-complete-title');
    const shopifyQtySyncBtn = document.getElementById('shopify-qty-sync-btn');
    const shopifyQtySyncSubmit = document.getElementById('shopify-qty-sync-submit');
    let pollTimer = null;
    let activeJobId = shopifyQtySyncJobIdFromUrl > 0
        ? shopifyQtySyncJobIdFromUrl
        : (shopifyQtySyncInitialStatus?.job_id ?? null);

    function setShopifyQtySyncControlsDisabled(disabled) {
        if (shopifyQtySyncBtn) shopifyQtySyncBtn.disabled = disabled;
        if (shopifyQtySyncSubmit) shopifyQtySyncSubmit.disabled = disabled;
    }

    function updateLastShopifyQtyDisplay(status) {
        const element = document.getElementById('last-shopify-qty-sync-at');
        if (!element || !status?.last_shopify_qty_sync_at_display) {
            return;
        }
        element.textContent = status.last_shopify_qty_sync_at_display;
    }

    function formatBreakdown(result) {
        if (!result || typeof result !== 'object') {
            return '';
        }

        return [
            'Matched SKUs: ' + (result.candidates ?? result.unique_skus ?? '—'),
            'Updated: ' + (result.updated ?? '—'),
            'Unchanged: ' + (result.unchanged ?? '—'),
            'Skipped (no LV qty): ' + (result.skipped_null_lv ?? '—'),
            'Failed: ' + (result.failed ?? '—'),
        ].join('<br>');
    }

    function setProgress(status) {
        if (!panel || !status) {
            return;
        }

        panel.classList.remove('d-none');
        const percent = Math.max(0, Math.min(100, Number(status.progress_percent || 0)));

        if (progressBar) {
            progressBar.style.width = percent + '%';
            progressBar.setAttribute('aria-valuenow', String(percent));
        }
        if (progressLabel) {
            progressLabel.textContent = percent + '%';
        }
        if (statusBadge) {
            statusBadge.textContent = status.status || 'running';
            statusBadge.className = 'badge text-bg-' + (status.status === 'failed' ? 'danger' : 'info');
        }
        if (statusMessage) {
            statusMessage.textContent = status.progress_message || status.message || '';
        }
        if (statusCounts) {
            const result = status.result || {};
            const bits = [];
            if (result.candidates != null || result.unique_skus != null) {
                bits.push('SKUs ' + (result.candidates ?? result.unique_skus));
            }
            if (result.updated != null) bits.push('Updated ' + result.updated);
            if (result.unchanged != null) bits.push('Unchanged ' + result.unchanged);
            if (result.failed != null) bits.push('Failed ' + result.failed);
            statusCounts.textContent = bits.join(' · ');
        }

        setShopifyQtySyncControlsDisabled(!!status.is_active);
    }

    function cleanShopifyQtySyncJobFromUrl() {
        try {
            const url = new URL(window.location.href);
            if (!url.searchParams.has('shopify_qty_sync_job')) {
                return;
            }
            url.searchParams.delete('shopify_qty_sync_job');
            const next = url.pathname + (url.search ? url.search : '') + url.hash;
            window.history.replaceState({}, '', next);
        } catch (e) {
            // ignore
        }
    }

    function completeStorageKey(jobId) {
        return jobId ? 'inventory-shopify-qty-sync-complete-' + jobId : null;
    }

    function showComplete(status) {
        if (panel) panel.classList.add('d-none');
        setShopifyQtySyncControlsDisabled(false);
        updateLastShopifyQtyDisplay(status);
        cleanShopifyQtySyncJobFromUrl();

        const storageKey = completeStorageKey(status.job_id);
        if (storageKey && sessionStorage.getItem(storageKey) === '1') {
            return;
        }

        if (!completePanel) {
            return;
        }

        const ok = status.status === 'completed';
        completePanel.classList.remove('d-none', 'alert-success', 'alert-danger', 'alert-info');
        completePanel.classList.add(ok ? 'alert-success' : 'alert-danger');

        if (completeTitle) {
            completeTitle.textContent = ok ? 'Shopify qty sync finished.' : 'Shopify qty sync failed.';
        }
        if (completeMessage) {
            completeMessage.innerHTML = ok
                ? formatBreakdown(status.result || {})
                : (status.message || status.progress_message || 'Qty sync failed.');
        }

        if (storageKey) {
            sessionStorage.setItem(storageKey, '1');
        }
    }

    function poll() {
        if (!shopifyQtySyncStatusUrl) {
            return;
        }

        const url = new URL(shopifyQtySyncStatusUrl, window.location.origin);
        if (activeJobId) {
            url.searchParams.set('job_id', String(activeJobId));
        }

        fetch(url.toString(), { headers: { 'Accept': 'application/json' } })
            .then(function (response) { return response.json(); })
            .then(function (status) {
                if (!status || status.status === 'none') {
                    return;
                }

                if (status.job_id) {
                    activeJobId = status.job_id;
                }

                if (status.is_active) {
                    setProgress(status);
                    return;
                }

                clearInterval(pollTimer);
                showComplete(status);
            })
            .catch(function () {
                clearInterval(pollTimer);
                setShopifyQtySyncControlsDisabled(false);
            });
    }

    const initialActive = !!(shopifyQtySyncInitialStatus && shopifyQtySyncInitialStatus.is_active);
    const initialCompleted = !!(
        shopifyQtySyncInitialStatus
        && !shopifyQtySyncInitialStatus.is_active
        && (shopifyQtySyncInitialStatus.status === 'completed' || shopifyQtySyncInitialStatus.status === 'failed')
    );

    if (initialActive) {
        setProgress(shopifyQtySyncInitialStatus);
        poll();
        pollTimer = setInterval(poll, 1500);
    } else if (shopifyQtySyncJobIdFromUrl > 0 && !initialCompleted) {
        if (panel) {
            panel.classList.remove('d-none');
            if (progressLabel) progressLabel.textContent = 'Preparing...';
            if (statusCounts) statusCounts.textContent = 'Starting Shopify qty sync...';
            setShopifyQtySyncControlsDisabled(true);
        }
        poll();
        pollTimer = setInterval(poll, 1500);
    } else if (initialCompleted) {
        cleanShopifyQtySyncJobFromUrl();
        const key = completeStorageKey(shopifyQtySyncInitialStatus.job_id);
        if (!key || sessionStorage.getItem(key) !== '1') {
            showComplete(shopifyQtySyncInitialStatus);
        }
    }
})();
</script>

<?= $this->endSection() ?>
