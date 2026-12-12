<?php

declare(strict_types=1);

namespace Strapi\Plugin\Releases;

use Strapi\Admin\Services\Permission;
use Strapi\Core\Strapi;

/** Registers the admin permission actions and the `releases.publish` webhook event. */
final class Bootstrap
{
    public function __invoke(Strapi $strapi): void
    {
        $permissionService = $strapi->service('admin::permission');
        if (!$permissionService instanceof Permission) {
            throw new \RuntimeException('The admin::permission service is not available');
        }
        $actions = array_map(static fn (array $permission): array => [
            'section' => 'plugins',
            'displayName' => $permission['displayName'],
            'uid' => $permission['uid'],
            'pluginName' => 'releases',
        ], Constants::PERMISSIONS);
        $actions[] = [
            'section' => 'settings',
            'displayName' => 'Read',
            'uid' => 'settings.read',
            'category' => 'releases',
            'subCategory' => 'options',
            'pluginName' => 'releases',
        ];
        $actions[] = [
            'section' => 'settings',
            'displayName' => 'Edit',
            'uid' => 'settings.update',
            'category' => 'releases',
            'subCategory' => 'options',
            'pluginName' => 'releases',
        ];
        $permissionService->actionProvider->registerMany($actions);

        $strapi->get('webhookStore')->addAllowedEvent('RELEASES_PUBLISH', Constants::WEBHOOK_EVENT);
    }
}
