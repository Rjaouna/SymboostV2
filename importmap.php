<?php

/**
 * Returns the importmap for this application.
 *
 * - "path" is a path inside the asset mapper system. Use the
 *     "debug:asset-map" command to see the full list of paths.
 *
 * - "entrypoint" (JavaScript only) set to true for any module that will
 *     be used as an "entrypoint" (and passed to the importmap() Twig function).
 *
 * The "importmap:require" command can be used to add new entries to this file.
 */
return [
    'app' => [
        'path' => './assets/app.js',
        'entrypoint' => true,
    ],
    'symboost-sim-type-order' => [
        'path' => './assets/controllers/sim_type_order_controller.js',
    ],
    'symboost-sim-type-order-css' => [
        'path' => './assets/styles/sim_type_order.css',
        'type' => 'css',
    ],
    'symboost-android-release' => [
        'path' => './assets/controllers/android_release_controller.js',
    ],
    'symboost-commercial-home-progress' => [
        'path' => './assets/controllers/commercial_home_progress_controller.js',
    ],
    'symboost-commercial-order-scan' => [
        'path' => './assets/controllers/commercial_order_scan_controller.js',
    ],
    'symboost-commercial-order-picking' => [
        'path' => './assets/controllers/commercial_order_picking_controller.js',
    ],
    'symboost-account-detail-css' => [
        'path' => './assets/styles/account_detail.css',
        'type' => 'css',
    ],
    'symboost-commercial-client-card-css' => [
        'path' => './assets/styles/commercial_client_card.css',
        'type' => 'css',
    ],
    'symboost-commercial-today-css' => [
        'path' => './assets/styles/commercial_today.css',
        'type' => 'css',
    ],
    'symboost-spacing-css' => [
        'path' => './assets/styles/design-system/spacing.css',
        'type' => 'css',
    ],
    'symboost-invoice-channels-css' => [
        'path' => './assets/styles/invoice_channels.css',
        'type' => 'css',
    ],
    '@hotwired/stimulus' => [
        'version' => '3.2.2',
    ],
    '@symfony/stimulus-bundle' => [
        'path' => './vendor/symfony/stimulus-bundle/assets/dist/loader.js',
    ],
    '@hotwired/turbo' => [
        'version' => '7.3.0',
    ],
    'swup' => [
        'version' => '4.9.2',
    ],
    'canvas-confetti' => [
        'version' => '1.9.4',
    ],
    'delegate-it' => [
        'version' => '6.4.0',
    ],
    'path-to-regexp' => [
        'version' => '6.3.0',
    ],
];
