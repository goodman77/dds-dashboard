<?php
/** @var bool|null $exists */
$exists = $exists ?? null;
/** @var array<string, mixed>|null $location */
$location = $location ?? null;
/** @var string $wrapperClass */
$wrapperClass = $wrapperClass ?? '';
/** @var array<string, string> $dataAttributes */
$dataAttributes = $dataAttributes ?? [];

$shopifyQty = null;

if (is_array($location) && array_key_exists('shopify_qty', $location) && $location['shopify_qty'] !== null && $location['shopify_qty'] !== '') {
    $shopifyQty = (int) $location['shopify_qty'];
}

$updateUrl = is_array($location) && ! empty($location['id'])
    ? site_url('inventory/' . (int) $location['id'] . '/shopify-override')
    : '';

$attrString = '';

foreach ($dataAttributes as $name => $value) {
    $attrString .= ' ' . esc($name, 'attr') . '="' . esc($value, 'attr') . '"';
}
?>
<span
    class="shopify-badge-wrap d-flex flex-column gap-1 <?= esc($wrapperClass) ?>"
    <?= $attrString ?>
    <?php if (is_array($location) && ! empty($location['id'])) : ?>
        data-inventory-id="<?= esc((string) (int) $location['id']) ?>"
    <?php endif ?>
    <?php if ($updateUrl !== '') : ?>
        data-shopify-qty-update-url="<?= esc($updateUrl) ?>"
    <?php endif ?>
>
<?php if ($exists === null) : ?>
    <span class="badge text-bg-secondary">Not checked</span>
<?php elseif ($exists) : ?>
    <span class="badge text-bg-success">In Shopify</span>
    <button
        type="button"
        class="shopify-qty-chip shopify-qty-chip-editable"
        data-shopify-qty-action="edit"
        data-current-qty="<?= $shopifyQty !== null ? esc((string) $shopifyQty) : '' ?>"
        title="Shopify available qty — click to edit"
    >
        <span class="shopify-qty-label">Qty</span>
        <strong class="shopify-qty-value"><?= $shopifyQty !== null ? esc(number_format($shopifyQty)) : '—' ?></strong>
    </button>
<?php else : ?>
    <span class="badge text-bg-danger">Not in Shopify</span>
<?php endif ?>
</span>
