<?php

declare(strict_types=1);

// Static paths come before `/:id`, which would otherwise take them.
return [
    'type' => 'admin',
    'routes' => [
        [
            'method' => 'GET',
            'path' => '/',
            'handler' => 'release.findMany',
            'config' => [
                'policies' => [
                    'admin::isAuthenticatedAdmin',
                    ['name' => 'admin::hasPermissions', 'config' => ['actions' => ['plugin::releases.read']]],
                ],
            ],
        ],
        [
            'method' => 'POST',
            'path' => '/',
            'handler' => 'release.create',
            'config' => [
                'policies' => [
                    'admin::isAuthenticatedAdmin',
                    ['name' => 'admin::hasPermissions', 'config' => ['actions' => ['plugin::releases.create']]],
                ],
            ],
        ],
        [
            'method' => 'GET',
            'path' => '/settings',
            'handler' => 'settings.find',
            'config' => [
                'policies' => [
                    'admin::isAuthenticatedAdmin',
                    ['name' => 'admin::hasPermissions', 'config' => ['actions' => ['plugin::releases.settings.read']]],
                ],
            ],
        ],
        [
            'method' => 'PUT',
            'path' => '/settings',
            'handler' => 'settings.update',
            'config' => [
                'policies' => [
                    'admin::isAuthenticatedAdmin',
                    ['name' => 'admin::hasPermissions', 'config' => ['actions' => ['plugin::releases.settings.update']]],
                ],
            ],
        ],
        [
            'method' => 'GET',
            'path' => '/entries',
            'handler' => 'release-entry.findByDocument',
            'config' => [
                'policies' => [
                    'admin::isAuthenticatedAdmin',
                    ['name' => 'admin::hasPermissions', 'config' => ['actions' => ['plugin::releases.read']]],
                ],
            ],
        ],
        [
            'method' => 'GET',
            'path' => '/:id',
            'handler' => 'release.findOne',
            'config' => [
                'policies' => [
                    'admin::isAuthenticatedAdmin',
                    ['name' => 'admin::hasPermissions', 'config' => ['actions' => ['plugin::releases.read']]],
                ],
            ],
        ],
        [
            'method' => 'PUT',
            'path' => '/:id',
            'handler' => 'release.update',
            'config' => [
                'policies' => [
                    'admin::isAuthenticatedAdmin',
                    ['name' => 'admin::hasPermissions', 'config' => ['actions' => ['plugin::releases.update']]],
                ],
            ],
        ],
        [
            'method' => 'DELETE',
            'path' => '/:id',
            'handler' => 'release.delete',
            'config' => [
                'policies' => [
                    'admin::isAuthenticatedAdmin',
                    ['name' => 'admin::hasPermissions', 'config' => ['actions' => ['plugin::releases.delete']]],
                ],
            ],
        ],
        [
            'method' => 'POST',
            'path' => '/:id/refresh',
            'handler' => 'release.refresh',
            'config' => [
                'policies' => [
                    'admin::isAuthenticatedAdmin',
                    ['name' => 'admin::hasPermissions', 'config' => ['actions' => ['plugin::releases.read']]],
                ],
            ],
        ],
        [
            'method' => 'GET',
            'path' => '/:id/entries',
            'handler' => 'release-entry.findMany',
            'config' => [
                'policies' => [
                    'admin::isAuthenticatedAdmin',
                    ['name' => 'admin::hasPermissions', 'config' => ['actions' => ['plugin::releases.read']]],
                ],
            ],
        ],
        [
            'method' => 'POST',
            'path' => '/:id/entries',
            'handler' => 'release-entry.create',
            'config' => [
                'policies' => [
                    'admin::isAuthenticatedAdmin',
                    ['name' => 'admin::hasPermissions', 'config' => ['actions' => ['plugin::releases.update']]],
                ],
            ],
        ],
        [
            'method' => 'PUT',
            'path' => '/:id/entries/:entryId',
            'handler' => 'release-entry.update',
            'config' => [
                'policies' => [
                    'admin::isAuthenticatedAdmin',
                    ['name' => 'admin::hasPermissions', 'config' => ['actions' => ['plugin::releases.update']]],
                ],
            ],
        ],
        [
            'method' => 'DELETE',
            'path' => '/:id/entries/:entryId',
            'handler' => 'release-entry.delete',
            'config' => [
                'policies' => [
                    'admin::isAuthenticatedAdmin',
                    ['name' => 'admin::hasPermissions', 'config' => ['actions' => ['plugin::releases.update']]],
                ],
            ],
        ],
        [
            'method' => 'POST',
            'path' => '/:id/publish',
            'handler' => 'release.publish',
            'config' => [
                'policies' => [
                    'admin::isAuthenticatedAdmin',
                    ['name' => 'admin::hasPermissions', 'config' => ['actions' => ['plugin::releases.publish']]],
                ],
            ],
        ],
        [
            'method' => 'POST',
            'path' => '/:id/skipped-release',
            'handler' => 'release.createFromSkipped',
            'config' => [
                'policies' => [
                    'admin::isAuthenticatedAdmin',
                    ['name' => 'admin::hasPermissions', 'config' => ['actions' => ['plugin::releases.create']]],
                ],
            ],
        ],
    ],
];
