<?php

declare(strict_types=1);

namespace Strapi\Plugin\Releases\Utils;

use Strapi\Core\Strapi;
use Strapi\Plugin\Releases\Services\Publisher;
use Strapi\Plugin\Releases\Services\Readiness;
use Strapi\Plugin\Releases\Services\Release;
use Strapi\Plugin\Releases\Services\ReleaseEntry;
use Strapi\Plugin\Releases\Services\Settings;

/** Typed access to this plugin's services. */
final class Utils
{
    public static function release(Strapi $strapi): Release
    {
        $service = $strapi->plugin('releases')->service('release');
        assert($service instanceof Release);

        return $service;
    }

    public static function releaseEntry(Strapi $strapi): ReleaseEntry
    {
        $service = $strapi->plugin('releases')->service('release-entry');
        assert($service instanceof ReleaseEntry);

        return $service;
    }

    public static function readiness(Strapi $strapi): Readiness
    {
        $service = $strapi->plugin('releases')->service('readiness');
        assert($service instanceof Readiness);

        return $service;
    }

    public static function publisher(Strapi $strapi): Publisher
    {
        $service = $strapi->plugin('releases')->service('publisher');
        assert($service instanceof Publisher);

        return $service;
    }

    public static function settings(Strapi $strapi): Settings
    {
        $service = $strapi->plugin('releases')->service('settings');
        assert($service instanceof Settings);

        return $service;
    }
}
