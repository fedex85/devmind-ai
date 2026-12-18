<?php

declare(strict_types=1);

/**
 * Devuelve el mapa de importaciones de JavaScript para AssetMapper (sin Node ni bundler).
 *
 * Las entradas con `version` se descargan a assets/vendor con `php bin/console importmap:install`.
 */
return [
    'app' => [
        'path' => './assets/app.js',
        'entrypoint' => true,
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
    '@symfony/ux-turbo' => [
        'path' => './vendor/symfony/ux-turbo/assets/dist/turbo_controller.js',
    ],
];
