<?php

declare(strict_types=1);

/** The releases plugin module (strapi-php's own: written from Strapi's public Releases documentation). */

use Strapi\Core\Strapi;
use Strapi\Plugin\Releases\Bootstrap;

return [
    'bootstrap' => static function (Strapi $strapi): void {
        (new Bootstrap())($strapi);
    },
    'routes' => require __DIR__ . '/routes/index.php',
    'controllers' => require __DIR__ . '/controllers/index.php',
    'contentTypes' => require __DIR__ . '/content-types/index.php',
    'services' => require __DIR__ . '/services/index.php',
];
