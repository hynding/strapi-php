<?php

declare(strict_types=1);

use Strapi\Core\Strapi;
use Strapi\Plugin\Releases\Controllers;

return [
    'release' => static fn (Strapi $strapi): object => new Controllers\Release($strapi),
    'release-entry' => static fn (Strapi $strapi): object => new Controllers\ReleaseEntry($strapi),
    'settings' => static fn (Strapi $strapi): object => new Controllers\Settings($strapi),
];
