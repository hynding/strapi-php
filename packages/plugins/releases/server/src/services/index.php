<?php

declare(strict_types=1);

use Strapi\Core\Strapi;
use Strapi\Plugin\Releases\Services;

return [
    'release' => static fn (Strapi $strapi): object => new Services\Release($strapi),
    'release-entry' => static fn (Strapi $strapi): object => new Services\ReleaseEntry($strapi),
    'readiness' => static fn (Strapi $strapi): object => new Services\Readiness($strapi),
    'publisher' => static fn (Strapi $strapi): object => new Services\Publisher($strapi),
    'settings' => static fn (Strapi $strapi): object => new Services\Settings($strapi),
];
