<?php

declare(strict_types=1);

return [
    'routes' => [
        // Dedicated Archive Search App Page
        ['name' => 'page#index', 'url' => '/', 'verb' => 'GET'],

        // Archive Provisioning, Search & CSV Export API (Web UI)
        ['name' => 'archive#context', 'url' => '/api/context', 'verb' => 'GET'],
        ['name' => 'archive#catalog', 'url' => '/api/catalog', 'verb' => 'GET'],
        ['name' => 'archive#check', 'url' => '/api/check', 'verb' => 'POST'],
        ['name' => 'archive#commit', 'url' => '/api/commit', 'verb' => 'POST'],
        ['name' => 'archive#search', 'url' => '/api/search', 'verb' => 'GET'],
        ['name' => 'archive#sync', 'url' => '/api/sync', 'verb' => 'POST'],
        ['name' => 'archive#export', 'url' => '/api/export', 'verb' => 'GET'],

        // Administrator-Only Reference Catalog Management API
        ['name' => 'admin_catalog#addZone', 'url' => '/api/admin/catalog/zone', 'verb' => 'POST'],
        ['name' => 'admin_catalog#addCircle', 'url' => '/api/admin/catalog/circle', 'verb' => 'POST'],
        ['name' => 'admin_catalog#addDivision', 'url' => '/api/admin/catalog/division', 'verb' => 'POST'],
        ['name' => 'admin_catalog#addRoad', 'url' => '/api/admin/catalog/road', 'verb' => 'POST'],
        ['name' => 'admin_catalog#addDropdown', 'url' => '/api/admin/catalog/dropdown', 'verb' => 'POST'],
        ['name' => 'admin_catalog#deleteItem', 'url' => '/api/admin/catalog/{type}/{id}', 'verb' => 'DELETE'],
    ],
    'ocs' => [
        // External Integration OCS API for acqform.rhdbridge.com
        ['name' => 'ocs_archive#check', 'url' => '/api/v1/check', 'verb' => 'POST'],
        ['name' => 'ocs_archive#commit', 'url' => '/api/v1/commit', 'verb' => 'POST'],
        ['name' => 'ocs_archive#search', 'url' => '/api/v1/search', 'verb' => 'GET'],
    ],
];
