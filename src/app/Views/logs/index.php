<?= $this->extend('layouts/master') ?>

<?= $this->section('content') ?>

<div class="content-header">
    <div class="container-fluid">
        <div class="row mb-2 align-items-center">
            <div class="col-sm-6">
                <h1 class="m-0">Logs</h1>
                <p class="text-muted small mb-0">Activity history logs (times shown in Pacific)</p>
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
            .log-summary-chips {
                display: flex;
                flex-wrap: wrap;
                gap: 0.35rem;
                margin-top: 0.25rem;
            }
            .log-summary-chips .badge {
                font-weight: 600;
                font-size: 0.78rem;
            }
            .log-scope {
                font-size: 0.85rem;
                color: var(--bs-secondary-color, #6c757d);
            }
            .log-summary-text {
                font-size: 0.9rem;
            }
            .log-detail-panel {
                background: var(--bs-tertiary-bg, #f8f9fa);
                border-top: 1px solid rgba(0, 0, 0, 0.06);
            }
            .log-detail-panel dl {
                display: grid;
                grid-template-columns: minmax(90px, 140px) 1fr;
                gap: 0.35rem 0.75rem;
                margin: 0;
            }
            .log-detail-panel dt {
                font-weight: 600;
                color: #495057;
            }
            .log-detail-panel dd {
                margin: 0;
                word-break: break-word;
            }
            .log-detail-errors {
                margin: 0.75rem 0 0;
                padding-left: 1.1rem;
            }
            .log-row-failed {
                background-color: rgba(220, 53, 69, 0.05);
            }
            .log-actions {
                display: flex;
                flex-wrap: wrap;
                gap: 0.35rem;
                justify-content: flex-end;
            }
        </style>

        <div class="card">
            <div class="card-header">
                <form method="get" action="<?= site_url('logs') ?>" class="row g-2 align-items-end">
                    <div class="col-md-3">
                        <label for="action" class="form-label small text-muted mb-1">Action type</label>
                        <select name="action" id="action" class="form-select">
                            <option value="">All actions</option>
                            <?php foreach ($actionLabels as $value => $label) : ?>
                                <option value="<?= esc($value) ?>" <?= $actionFilter === $value ? 'selected' : '' ?>>
                                    <?= esc($label) ?>
                                </option>
                            <?php endforeach ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label for="status" class="form-label small text-muted mb-1">Status</label>
                        <select name="status" id="status" class="form-select">
                            <option value="">All statuses</option>
                            <?php foreach ($statusOptions as $option) : ?>
                                <option value="<?= esc($option) ?>" <?= $statusFilter === $option ? 'selected' : '' ?>>
                                    <?= esc(ucfirst($option)) ?>
                                </option>
                            <?php endforeach ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label for="per_page" class="form-label small text-muted mb-1">Per page</label>
                        <select name="per_page" id="per_page" class="form-select">
                            <?php foreach ($perPageOptions as $option) : ?>
                                <option value="<?= esc($option) ?>" <?= $perPage === $option ? 'selected' : '' ?>>
                                    <?= esc($option) ?>
                                </option>
                            <?php endforeach ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <button type="submit" class="btn btn-outline-primary">
                            <i class="bi bi-funnel"></i> Filter
                        </button>
                        <?php if ($actionFilter !== '' || $statusFilter !== '' || $perPage !== $defaultPerPage) : ?>
                            <a href="<?= site_url('logs') ?>" class="btn btn-outline-secondary">Clear</a>
                        <?php endif ?>
                    </div>
                </form>
            </div>

            <div class="card-body p-0">
                <?php if ($pager->getTotal($pagerGroup) > 0) : ?>
                    <div class="px-3 py-2 border-bottom text-muted small">
                        Page <?= esc($pager->getCurrentPage($pagerGroup)) ?> of <?= esc($pager->getPageCount($pagerGroup)) ?>
                        &middot; <?= esc(number_format($pager->getTotal($pagerGroup))) ?> entries
                    </div>
                <?php endif ?>

                <div class="table-responsive">
                    <table class="table table-striped table-hover mb-0 align-middle">
                        <thead>
                            <tr>
                                <th style="width: 160px;">Started (Pacific)</th>
                                <th style="width: 160px;">Ended (Pacific)</th>
                                <th style="width: 150px;">Action</th>
                                <th style="width: 100px;">Status</th>
                                <th>Summary</th>
                                <th style="width: 180px;" class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($entries === []) : ?>
                                <tr>
                                    <td colspan="6" class="text-center text-muted py-4">
                                        No activity logged yet. Inventory imports and quantity edits will appear here.
                                    </td>
                                </tr>
                            <?php else : ?>
                                <?php foreach ($entries as $entry) : ?>
                                    <?php
                                    $status = (string) ($entry['status'] ?? '');
                                    $statusClass = match ($status) {
                                        'completed' => 'success',
                                        'failed'    => 'danger',
                                        'cancelled' => 'secondary',
                                        'running'   => 'warning',
                                        'queued'    => 'info',
                                        default     => 'secondary',
                                    };
                                    $displayStarted = format_log_datetime(
                                        isset($entry['created_at']) ? (string) $entry['created_at'] : null,
                                    );
                                    $isActive = in_array($status, ['queued', 'running'], true);
                                    $updatedAt = isset($entry['updated_at']) ? (string) $entry['updated_at'] : '';
                                    $displayEnded = $isActive
                                        ? 'In progress'
                                        : format_log_datetime(
                                            $updatedAt !== ''
                                                ? $updatedAt
                                                : (isset($entry['created_at']) ? (string) $entry['created_at'] : null),
                                        );
                                    $canCancel = ! empty($entry['can_cancel']);
                                    $cancelRequested = ! empty($entry['cancel_requested']);
                                    $showCancelControl = $canCancel || $cancelRequested;
                                    $cancelLabel = match ($entry['action'] ?? '') {
                                        'inventory_import' => 'Cancel Import',
                                        'inventory_reconcile' => 'Cancel Reconcile',
                                        'inventory_qty_sync' => 'Cancel Sync',
                                        'inventory_shipstation_check' => 'Cancel Check',
                                        default            => 'Cancel',
                                    };
                                    $forceStopLabel = match ($entry['action'] ?? '') {
                                        'inventory_import' => 'Force Stop Import',
                                        'inventory_reconcile' => 'Force Stop Reconcile',
                                        'inventory_qty_sync' => 'Force Stop Sync',
                                        'inventory_shipstation_check' => 'Force Stop Check',
                                        default            => 'Force Stop',
                                    };
                                    $presentation = is_array($entry['presentation'] ?? null) ? $entry['presentation'] : [];
                                    $chips = is_array($presentation['chips'] ?? null) ? $presentation['chips'] : [];
                                    $summaryText = (string) ($presentation['summary_text'] ?? $entry['message'] ?? '');
                                    $detailMessage = (string) ($presentation['detail_message'] ?? $entry['message'] ?? '');
                                    $errors = is_array($presentation['errors'] ?? null) ? $presentation['errors'] : [];
                                    $meta = is_array($presentation['meta'] ?? null) ? $presentation['meta'] : [];
                                    $hasDetails = ! empty($presentation['has_details']);
                                    $detailId = 'log-detail-' . (int) ($entry['id'] ?? 0);
                                    ?>
                                    <tr
                                        data-log-id="<?= esc((string) ($entry['id'] ?? '')) ?>"
                                        class="<?= $status === 'failed' ? 'log-row-failed' : '' ?>"
                                        <?= ! empty($entry['is_active']) ? 'data-log-active="1"' : '' ?>
                                    >
                                        <td class="small text-nowrap"><?= esc($displayStarted) ?></td>
                                        <td class="small text-nowrap"><?= esc($displayEnded) ?></td>
                                        <td>
                                            <strong><?= esc($actionLabels[$entry['action']] ?? ucwords(str_replace('_', ' ', (string) ($entry['action'] ?? '')))) ?></strong>
                                        </td>
                                        <td>
                                            <span class="badge text-bg-<?= esc($statusClass) ?> log-status-badge"><?= esc(ucfirst($status)) ?></span>
                                        </td>
                                        <td class="log-message">
                                            <?php if ($summaryText !== '') : ?>
                                                <div class="log-summary-text <?= $chips !== [] ? 'log-scope' : '' ?>"><?= esc($summaryText) ?></div>
                                            <?php endif ?>
                                            <?php if ($chips !== []) : ?>
                                                <div class="log-summary-chips">
                                                    <?php foreach ($chips as $chip) : ?>
                                                        <span class="badge text-bg-<?= esc((string) ($chip['tone'] ?? 'secondary')) ?>">
                                                            <?= esc((string) ($chip['label'] ?? '')) ?>:
                                                            <?= esc((string) ($chip['value'] ?? '')) ?>
                                                        </span>
                                                    <?php endforeach ?>
                                                </div>
                                            <?php elseif ($summaryText === '') : ?>
                                                <span class="text-muted">—</span>
                                            <?php endif ?>
                                        </td>
                                        <td class="text-nowrap">
                                            <div class="log-actions">
                                                <?php if (! empty($entry['csv_report_url'])) : ?>
                                                    <a
                                                        href="<?= esc($entry['csv_report_url']) ?>"
                                                        class="btn btn-outline-success btn-sm"
                                                        title="Download CSV report"
                                                    >
                                                        <i class="bi bi-download"></i> CSV
                                                    </a>
                                                <?php endif ?>
                                                <?php if ($hasDetails) : ?>
                                                    <button
                                                        type="button"
                                                        class="btn btn-outline-secondary btn-sm"
                                                        data-bs-toggle="collapse"
                                                        data-bs-target="#<?= esc($detailId) ?>"
                                                        aria-expanded="false"
                                                        aria-controls="<?= esc($detailId) ?>"
                                                    >
                                                        <i class="bi bi-chevron-down"></i> Details
                                                    </button>
                                                <?php endif ?>
                                                <?php if ($showCancelControl) : ?>
                                                    <button
                                                        type="button"
                                                        class="btn btn-outline-danger btn-sm log-cancel-btn"
                                                        data-action="<?= esc((string) ($entry['action'] ?? '')) ?>"
                                                        data-job-id="<?= esc((string) ($entry['job_id'] ?? '')) ?>"
                                                        data-cancel-label="<?= esc($cancelLabel) ?>"
                                                        data-force-label="<?= esc($forceStopLabel) ?>"
                                                        data-force-stop="<?= $cancelRequested ? '1' : '0' ?>"
                                                    >
                                                        <?php if ($cancelRequested) : ?>
                                                            <i class="bi bi-x-octagon"></i> <?= esc($forceStopLabel) ?>
                                                        <?php else : ?>
                                                            <i class="bi bi-x-circle"></i> <?= esc($cancelLabel) ?>
                                                        <?php endif ?>
                                                    </button>
                                                <?php endif ?>
                                                <?php if (! empty($entry['can_replay_shopify_sale'])) : ?>
                                                    <button
                                                        type="button"
                                                        class="btn btn-outline-primary btn-sm log-replay-shopify-sale-btn"
                                                        data-log-id="<?= esc((string) ($entry['id'] ?? '')) ?>"
                                                    >
                                                        <i class="bi bi-arrow-repeat"></i> Rerun
                                                    </button>
                                                <?php endif ?>
                                                <?php if (
                                                    empty($entry['csv_report_url'])
                                                    && ! $hasDetails
                                                    && ! $showCancelControl
                                                    && empty($entry['can_replay_shopify_sale'])
                                                ) : ?>
                                                    <span class="text-muted small">—</span>
                                                <?php endif ?>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php if ($hasDetails) : ?>
                                        <tr class="log-detail-row">
                                            <td colspan="6" class="p-0 border-0">
                                                <div class="collapse log-detail-panel" id="<?= esc($detailId) ?>">
                                                    <div class="p-3">
                                                        <?php if ($detailMessage !== '') : ?>
                                                            <div class="mb-2">
                                                                <div class="small text-muted mb-1">Full message</div>
                                                                <div><?= esc($detailMessage) ?></div>
                                                            </div>
                                                        <?php endif ?>

                                                        <?php if ($meta !== []) : ?>
                                                            <dl class="mb-0">
                                                                <?php foreach ($meta as $item) : ?>
                                                                    <dt><?= esc((string) ($item['label'] ?? '')) ?></dt>
                                                                    <dd><?= esc((string) ($item['value'] ?? '')) ?></dd>
                                                                <?php endforeach ?>
                                                            </dl>
                                                        <?php endif ?>

                                                        <?php if ($errors !== []) : ?>
                                                            <div class="small text-muted mt-3 mb-1">Errors / warnings</div>
                                                            <ul class="log-detail-errors text-danger">
                                                                <?php foreach (array_slice($errors, 0, 20) as $error) : ?>
                                                                    <li><?= esc((string) $error) ?></li>
                                                                <?php endforeach ?>
                                                                <?php if (count($errors) > 20) : ?>
                                                                    <li class="text-muted">…and <?= esc((string) (count($errors) - 20)) ?> more</li>
                                                                <?php endif ?>
                                                            </ul>
                                                        <?php endif ?>

                                                        <?php if (! empty($entry['csv_report_url'])) : ?>
                                                            <div class="mt-3">
                                                                <a href="<?= esc($entry['csv_report_url']) ?>" class="btn btn-sm btn-success">
                                                                    <i class="bi bi-download"></i> Download CSV report
                                                                </a>
                                                            </div>
                                                        <?php endif ?>
                                                    </div>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endif ?>
                                <?php endforeach ?>
                            <?php endif ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <?php if ($pager->getTotal($pagerGroup) > 0) : ?>
                <div class="card-footer">
                    <?= $pager->links($pagerGroup, 'bootstrap') ?>
                </div>
            <?php endif ?>
        </div>
    </div>
</section>

<script>
(function () {
    const cancelUrl = <?= json_encode(site_url('logs/cancel-job')) ?>;
    const replayShopifySaleUrl = <?= json_encode(site_url('logs/replay-shopify-sale')) ?>;
    const csrfName = <?= json_encode(csrf_token()) ?>;
    let csrfHash = <?= json_encode(csrf_hash()) ?>;
    let pollTimer = null;

    function resolveCancelMessage(button) {
        const action = button.dataset.action || '';
        const isForceStop = button.dataset.forceStop === '1';

        if (isForceStop) {
            return 'Force stop this job now? It will be marked cancelled immediately.';
        }

        if (action === 'inventory_import') {
            return 'Cancel this inventory import? SKUs already imported will stay in the database.';
        }

        if (action === 'inventory_reconcile') {
            return 'Cancel this sheet reconcile? Changes already applied (including removals) will stay in the database.';
        }

        if (action === 'inventory_qty_sync') {
            return 'Cancel this Net32 quantity sync? Quantities already updated will stay as they are.';
        }

        if (action === 'inventory_shipstation_check') {
            return 'Cancel this ShipStation location check? Locations already checked will stay as they are.';
        }

        return 'Cancel this job?';
    }

    function setButtonPending(button) {
        button.disabled = true;
        button.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Working...';
    }

    function setButtonForceStop(button) {
        button.disabled = false;
        button.dataset.forceStop = '1';
        button.innerHTML = '<i class="bi bi-x-octagon"></i> ' + (button.dataset.forceLabel || 'Force Stop');
    }

    function resetButton(button) {
        button.disabled = false;
        button.innerHTML = '<i class="bi bi-x-circle"></i> ' + (button.dataset.cancelLabel || 'Cancel');
    }

    const openDetailsKey = 'logsOpenDetails';

    function getOpenDetailIds() {
        return Array.prototype.slice
            .call(document.querySelectorAll('.log-detail-panel.show'))
            .map(function (el) { return el.id; })
            .filter(Boolean);
    }

    function rememberOpenDetailsBeforeReload() {
        try {
            sessionStorage.setItem(openDetailsKey, JSON.stringify(getOpenDetailIds()));
        } catch (e) {
            // ignore storage failures
        }
    }

    function restoreOpenDetails() {
        let ids = [];

        try {
            ids = JSON.parse(sessionStorage.getItem(openDetailsKey) || '[]');
        } catch (e) {
            ids = [];
        }

        if (!Array.isArray(ids) || ids.length === 0) {
            return;
        }

        ids.forEach(function (id) {
            const panel = document.getElementById(id);

            if (!panel) {
                return;
            }

            panel.classList.add('show');

            document.querySelectorAll('[data-bs-target="#' + id + '"]').forEach(function (btn) {
                btn.setAttribute('aria-expanded', 'true');
            });
        });
    }

    function startPolling() {
        if (pollTimer !== null) {
            return;
        }

        pollTimer = window.setInterval(function () {
            if (document.querySelector('[data-log-active="1"]')) {
                rememberOpenDetailsBeforeReload();
                window.location.reload();
            } else {
                window.clearInterval(pollTimer);
                pollTimer = null;
            }
        }, 3000);
    }

    restoreOpenDetails();

    document.querySelectorAll('.log-cancel-btn').forEach(function (button) {
        button.addEventListener('click', function () {
            if (button.disabled) {
                return;
            }

            const action = button.dataset.action || '';
            const jobId = button.dataset.jobId || '';

            if (!action || !jobId) {
                return;
            }

            if (!window.confirm(resolveCancelMessage(button))) {
                return;
            }

            setButtonPending(button);

            const body = new URLSearchParams();
            body.set(csrfName, csrfHash);
            body.set('action', action);
            body.set('job_id', jobId);

            fetch(cancelUrl, {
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
                        window.alert(data.message || 'Could not cancel this job.');
                        if (button.dataset.forceStop === '1') {
                            setButtonForceStop(button);
                        } else {
                            resetButton(button);
                        }
                        return;
                    }

                    if (data.status === 'cancelled') {
                        rememberOpenDetailsBeforeReload();
                        window.location.reload();
                        return;
                    }

                    setButtonForceStop(button);
                    startPolling();
                })
                .catch(function () {
                    window.alert('Could not cancel this job. Please try again.');
                    if (button.dataset.forceStop === '1') {
                        setButtonForceStop(button);
                    } else {
                        resetButton(button);
                    }
                });
        });
    });

    document.querySelectorAll('.log-replay-shopify-sale-btn').forEach(function (button) {
        button.addEventListener('click', function () {
            if (button.disabled) {
                return;
            }

            const logId = button.dataset.logId || '';

            if (!logId) {
                return;
            }

            if (!window.confirm('Rerun this failed Shopify sale? It will fetch the order again and deduct LV / update Net32 + Shopify if needed.')) {
                return;
            }

            const originalHtml = button.innerHTML;
            button.disabled = true;
            button.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Rerunning...';

            const body = new URLSearchParams();
            body.set(csrfName, csrfHash);
            body.set('log_id', logId);

            const controller = new AbortController();
            const timeoutId = window.setTimeout(function () {
                controller.abort();
            }, 90000);

            fetch(replayShopifySaleUrl, {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: body.toString(),
                signal: controller.signal,
            })
                .then(function (response) {
                    return response.text().then(function (text) {
                        let data = null;

                        try {
                            data = text ? JSON.parse(text) : null;
                        } catch (e) {
                            data = null;
                        }

                        return {
                            ok: response.ok,
                            status: response.status,
                            data: data,
                            raw: text,
                        };
                    });
                })
                .then(function (result) {
                    window.clearTimeout(timeoutId);
                    const data = result.data || {};

                    if (!result.ok || !data.ok) {
                        const message = (data && data.message)
                            ? data.message
                            : ('Could not rerun this Shopify sale'
                                + (result.status ? ' (HTTP ' + result.status + ')' : '')
                                + '.');
                        window.alert(message);
                        button.disabled = false;
                        button.innerHTML = originalHtml;
                        return;
                    }

                    window.location.reload();
                })
                .catch(function (error) {
                    window.clearTimeout(timeoutId);
                    const aborted = error && error.name === 'AbortError';
                    window.alert(
                        aborted
                            ? 'Rerun timed out after 90 seconds. Check Shopify scopes/token and try again.'
                            : 'Could not rerun this Shopify sale. Please try again.',
                    );
                    button.disabled = false;
                    button.innerHTML = originalHtml;
                });
        });
    });

    if (document.querySelector('[data-log-active="1"]')) {
        startPolling();
    }
})();
</script>

<?= $this->endSection() ?>
