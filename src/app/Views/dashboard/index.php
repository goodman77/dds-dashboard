<?= $this->extend('layouts/master') ?>

<?= $this->section('content') ?>

<div class="content-header">
    <div class="container-fluid">
        <div class="row mb-2 align-items-center">
            <div class="col-sm-6">
                <h1 class="m-0"><strong>Dashboard</strong></h1>
            </div>
            <div class="col-sm-6 text-sm-end mt-2 mt-sm-0">
                <a href="<?= site_url('inventory') ?>" class="btn btn-primary btn-sm">
                    <i class="bi bi-grid-3x3-gap"></i> Open Inventory
                </a>
            </div>
        </div>
    </div>
</div>

<section class="content">
    <div class="container-fluid">

        <?php if (session('success')) : ?>
            <div class="alert alert-success"><?= esc(session('success')) ?></div>
        <?php endif ?>
        <?php if (session('error')) : ?>
            <div class="alert alert-danger"><?= esc(session('error')) ?></div>
        <?php endif ?>

        <style>
            .dashboard-section-title {
                font-size: 1rem !important;
                font-weight: bold !important;
                font-family: Arial, Helvetica, sans-serif !important;
                color: #000 !important;
                margin: 0 0 0.75rem;
            }
            .dashboard-overview-card {
                display: block;
                text-decoration: none;
                color: inherit;
                border: 1px solid rgba(0, 0, 0, 0.08);
                border-radius: 0.5rem;
                background: var(--bs-body-bg, #fff);
                padding: 0.85rem 1rem;
                height: 100%;
            }
            .dashboard-overview-card:hover {
                border-color: rgba(13, 110, 253, 0.35);
                box-shadow: 0 0.25rem 0.75rem rgba(0, 0, 0, 0.06);
            }
            .dashboard-overview-card .overview-label {
                font-size: 0.95rem !important;
                font-weight: bold !important;
                font-family: Arial, Helvetica, sans-serif !important;
                color: #000 !important;
                margin-bottom: 0.15rem;
            }
            .dashboard-overview-card .overview-value {
                font-size: 1.5rem;
                font-weight: 700;
                line-height: 1.2;
            }
            .dashboard-overview-card .overview-meta {
                font-size: 0.85rem;
                color: var(--bs-secondary-color, #6c757d);
            }
            .dashboard-logs .card-header {
                display: flex;
                align-items: center;
                width: 100%;
            }
            .dashboard-logs .card-header .dashboard-logs-title {
                font-size: 1rem !important;
                font-weight: bold !important;
                font-family: Arial, Helvetica, sans-serif !important;
                color: #000 !important;
            }
            .dashboard-logs .card-header .btn {
                margin-left: auto;
            }
            .dashboard-logs thead th {
                font-size: 0.95rem !important;
                font-weight: bold !important;
                font-family: Arial, Helvetica, sans-serif !important;
                color: #000 !important;
                background-color: var(--bs-tertiary-bg, #f8f9fa);
                white-space: nowrap;
            }
            .dashboard-logs tr.log-failed {
                background-color: rgba(220, 53, 69, 0.06);
            }
        </style>

        <div class="mb-2">
            <h2 class="dashboard-section-title">Overview</h2>
        </div>
        <div class="row mb-3 g-3">
            <div class="col-md-6">
                <a href="<?= site_url('inventory') ?>" class="dashboard-overview-card">
                    <div class="overview-label"><i class="bi bi-boxes me-1"></i> Inventory rows</div>
                    <div class="overview-value text-primary"><?= esc(number_format($totalRows)) ?></div>
                </a>
            </div>
            <div class="col-md-6">
                <a href="<?= site_url('inventory?shopify=ok') ?>" class="dashboard-overview-card">
                    <div class="overview-label"><i class="bi bi-bag-check me-1"></i> In Shopify</div>
                    <div class="overview-value text-info"><?= esc(number_format($shopifyInStats['unique_skus'] ?? 0)) ?></div>
                    <div class="overview-meta"><?= esc(number_format($shopifyInStats['rows'] ?? 0)) ?> inventory rows</div>
                </a>
            </div>
        </div>

        <div class="mb-2">
            <h2 class="dashboard-section-title">Needs attention</h2>
        </div>
        <div class="row">
            <div class="col-lg-3 col-md-6">
                <a href="<?= site_url('inventory?net32=missing') ?>" class="small-box text-bg-danger text-decoration-none">
                    <div class="inner">
                        <h3><?= esc(number_format($net32Stats['missing'])) ?></h3>
                        <p>Net32 Missing in any store</p>
                    </div>
                    <i class="small-box-icon bi bi-cloud-slash"></i>
                    <span class="small-box-footer link-light">
                        View missing <i class="bi bi-arrow-right-circle"></i>
                    </span>
                </a>
            </div>

            <div class="col-lg-3 col-md-6">
                <a href="<?= site_url('inventory?qty=low') ?>" class="small-box text-bg-secondary text-decoration-none">
                    <div class="inner">
                        <h3><?= esc(number_format($lowStockCount)) ?></h3>
                        <p>Net32 Low stock (≤<?= esc((string) $lowStockThreshold) ?>)</p>
                    </div>
                    <i class="small-box-icon bi bi-graph-down-arrow"></i>
                    <span class="small-box-footer link-light">
                        View low stock <i class="bi bi-arrow-right-circle"></i>
                    </span>
                </a>
            </div>

            <div class="col-lg-3 col-md-6">
                <a href="<?= site_url('inventory?qty=zero') ?>" class="small-box text-bg-warning text-decoration-none">
                    <div class="inner">
                        <h3><?= esc(number_format($zeroQuantityCount)) ?></h3>
                        <p>Net32 Quantity 0</p>
                    </div>
                    <i class="small-box-icon bi bi-inbox"></i>
                    <span class="small-box-footer link-dark">
                        View rows <i class="bi bi-arrow-right-circle"></i>
                    </span>
                </a>
            </div>

            <div class="col-lg-3 col-md-6">
                <a href="<?= site_url('inventory?shopify=missing') ?>" class="small-box text-bg-info text-decoration-none">
                    <div class="inner">
                        <h3><?= esc(number_format($shopifyInStats['not_in_shopify'] ?? 0)) ?></h3>
                        <p>Not in Shopify</p>
                    </div>
                    <i class="small-box-icon bi bi-bag-x"></i>
                    <span class="small-box-footer link-dark">
                        View unmatched <i class="bi bi-arrow-right-circle"></i>
                    </span>
                </a>
            </div>
        </div>

        <div class="mb-2">
            <h2 class="dashboard-section-title">Last syncs</h2>
        </div>
        <?= view('partials/sync_status', [
            'totalRows'              => null,
            'lastSheetsSyncAt'       => $lastSyncedAt ?? null,
            'lastNet32QtySyncAt'     => $lastNet32Check ?? null,
            'lastShipStationCheckAt' => $lastShipStationCheck ?? null,
            'lastShopifyCheckAt'     => $lastShopifyCheck ?? null,
            'lastShopifyQtySyncAt'   => $lastShopifyQtySync ?? null,
            'showInventoryCount'     => false,
            'showSheetsSync'         => true,
        ]) ?>

        <div class="card dashboard-logs">
            <div class="card-header">
                <span class="dashboard-logs-title">Activity · Recent Logs</span>
                <a href="<?= site_url('logs') ?>" class="btn btn-sm btn-outline-secondary">View all</a>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-striped table-hover mb-0">
                        <thead>
                            <tr>
                                <th>Date (Pacific)</th>
                                <th>Action</th>
                                <th>Status</th>
                                <th>Message</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($recentLogs === []) : ?>
                                <tr>
                                    <td colspan="4" class="text-center text-muted py-4">
                                        No activity logged yet.
                                    </td>
                                </tr>
                            <?php else : ?>
                                <?php foreach ($recentLogs as $entry) : ?>
                                    <?php
                                    $status = (string) ($entry['status'] ?? '');
                                    $statusClass = match ($status) {
                                        'completed' => 'success',
                                        'failed'    => 'danger',
                                        'running'   => 'warning',
                                        'queued'    => 'info',
                                        default     => 'secondary',
                                    };
                                    $displayDate = format_log_datetime(
                                        isset($entry['created_at']) ? (string) $entry['created_at'] : null,
                                    );
                                    $message = (string) ($entry['message'] ?? '');
                                    $messageShort = mb_strlen($message) > 140
                                        ? (mb_substr($message, 0, 140) . '…')
                                        : $message;
                                    ?>
                                    <tr class="<?= $status === 'failed' ? 'log-failed' : '' ?>">
                                        <td class="small text-nowrap"><?= esc($displayDate) ?></td>
                                        <td><strong><?= esc($actionLabels[$entry['action']] ?? ucwords(str_replace('_', ' ', $entry['action']))) ?></strong></td>
                                        <td><span class="badge text-bg-<?= esc($statusClass) ?>"><?= esc(ucfirst($status)) ?></span></td>
                                        <td title="<?= esc($message) ?>"><?= esc($messageShort) ?></td>
                                    </tr>
                                <?php endforeach ?>
                            <?php endif ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

    </div>
</section>

<?= $this->endSection() ?>
