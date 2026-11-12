<?php

use CodeIgniter\Router\RouteCollection;


/** @var RouteCollection $routes */
$routes->get('/', function () {
    return redirect()->to('/login');
});

service('auth')->routes($routes);

// Emergency migrate for hosts without SSH (protected by setup.migrateKey in .env).
$routes->get('setup/migrate', 'Setup::migrate');
$routes->post('setup/migrate', 'Setup::migrate');

// Shopify webhooks (HMAC verified in controller; no login).
$routes->post('webhooks/shopify/orders', 'ShopifyWebhooks::orders');

$routes->group('', ['filter' => 'session'], static function ($routes) {
    $routes->get('dashboard', 'Dashboard::index');
    $routes->get('inventory', 'BinLocations::index');
    $routes->post('inventory', 'BinLocations::store');
    $routes->post('inventory/validate', 'BinLocations::validateSave');
    $routes->get('inventory/(:num)', 'BinLocations::show/$1');
    $routes->post('inventory/(:num)', 'BinLocations::update/$1');
    $routes->post('inventory/(:num)/check-qty', 'BinLocations::checkQuantity/$1');
    $routes->post('inventory/(:num)/check-shopify', 'BinLocations::checkShopify/$1');
    $routes->post('inventory/(:num)/update-qty', 'BinLocations::updateQuantity/$1');
    $routes->post('inventory/(:num)/shopify-override', 'BinLocations::updateShopifyOverride/$1');
    $routes->post('inventory/(:num)/check-shipstation', 'BinLocations::checkShipStationLocation/$1');
    $routes->post('inventory/(:num)/sync-shipstation', 'BinLocations::syncShipStationLocation/$1');
    $routes->post('inventory/(:num)/delete', 'BinLocations::destroy/$1');
    $routes->post('inventory/sync', 'BinLocations::sync');
    $routes->post('inventory/qty-sync', 'BinLocations::qtySync');
    $routes->post('inventory/shipstation-check', 'BinLocations::shipStationCheck');
    $routes->post('inventory/shopify-match', 'BinLocations::matchShopify');
    $routes->post('inventory/shopify-qty-sync', 'BinLocations::shopifyQtySync');
    $routes->post('inventory/import/cancel', 'BinLocations::cancelImport');
    $routes->post('inventory/qty-sync/cancel', 'BinLocations::cancelQtySync');
    $routes->post('inventory/shipstation-check/cancel', 'BinLocations::cancelShipStationCheck');
    $routes->get('inventory/import-status', 'BinLocations::importStatus');
    $routes->get('inventory/qty-sync-status', 'BinLocations::qtySyncStatus');
    $routes->get('inventory/shipstation-check-status', 'BinLocations::shipStationCheckStatus');
    $routes->get('inventory/shopify-match-status', 'BinLocations::shopifyMatchStatus');
    $routes->get('inventory/shopify-qty-sync-status', 'BinLocations::shopifyQtySyncStatus');
    $routes->get('logs', 'Logs::index');
    $routes->post('logs/cancel-job', 'Logs::cancelJob');
    $routes->post('logs/replay-shopify-sale', 'Logs::replayShopifySale');
    $routes->get('logs/(:num)/csv-report', 'Logs::downloadCsvReport/$1');
    $routes->get('logs/(:num)/shopify-match-report', 'Logs::downloadShopifyMatchReport/$1');
    $routes->get('logs/(:num)/shopify-qty-sync-report', 'Logs::downloadShopifyQtySyncReport/$1');
    $routes->get('profile', 'Profile::index');
    $routes->post('profile', 'Profile::update');
    $routes->post('profile/password', 'Profile::updatePassword');
    $routes->get('reports', static fn () => redirect()->to('/logs'));
    $routes->get('settings', 'Settings::index');
    $routes->post('settings', 'Settings::update');
    $routes->post('settings/migrate', 'Settings::migrate', ['filter' => 'group:admin']);
    $routes->post('settings/clear-cache', 'Settings::clearCache', ['filter' => 'group:admin']);
    $routes->get('users', 'Users::index', ['filter' => 'group:admin']);
    $routes->post('users', 'Users::store', ['filter' => 'group:admin']);
    $routes->get('users/(:num)', 'Users::show/$1', ['filter' => 'group:admin']);
    $routes->post('users/(:num)', 'Users::update/$1', ['filter' => 'group:admin']);
    $routes->get('bin-locations', static fn () => redirect()->to('/inventory'));
    $routes->get('bin-locations/(:any)', static fn () => redirect()->to('/inventory'));
    $routes->get('products', static fn () => redirect()->to('/inventory'));
    $routes->get('products/(:any)', static fn () => redirect()->to('/inventory'));
});
