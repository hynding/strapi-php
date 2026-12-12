<?php

declare(strict_types=1);

namespace Strapi\Plugin\Releases\Controllers;

use Strapi\Core\Strapi;
use Strapi\Plugin\Releases\Utils\Utils;
use Strapi\Types\Core\Context;

/** `/releases/settings`. */
final class Settings
{
    public function __construct(private readonly Strapi $strapi)
    {
    }

    public function find(Context $ctx): void
    {
        $ctx->setBody(['data' => Utils::settings($this->strapi)->find()]);
    }

    public function update(Context $ctx): void
    {
        $ctx->setBody(['data' => Utils::settings($this->strapi)->update(Release::body($ctx))]);
    }
}
