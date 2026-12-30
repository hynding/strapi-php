<?php

declare(strict_types=1);

namespace Strapi\Plugin\Releases\Tests;

use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Message\ResponseInterface;
use Strapi\Core\Core;
use Strapi\Core\Strapi;

/**
 * `examples/getstarted` booted on in-memory SQLite, with requests sent through `server.handle()`
 * as an admin signed in with a real access token. Loaded with `require_once` (the package's
 * autoload-dev is not part of the root autoloader).
 */
final class ReleasesTestApp
{
    private static ?Psr17Factory $factory = null;

    public static function boot(): Strapi
    {
        putenv('DATABASE_CLIENT=sqlite');
        putenv('DATABASE_FILENAME=:memory:');
        putenv('STRAPI_NO_EXIT=1');
        putenv('LOG_LEVEL=error');
        $_ENV['DATABASE_CLIENT'] = 'sqlite';
        $_ENV['DATABASE_FILENAME'] = ':memory:';
        $_ENV['LOG_LEVEL'] = 'error';

        return Core::createStrapi(['appDir' => dirname(__DIR__, 4) . '/examples/getstarted'])->load();
    }

    /**
     * An active admin holding the given role (`strapi-super-admin`, `strapi-editor`, `strapi-author`)
     * and an access token for it.
     *
     * @return array{user: array<string, mixed>, token: string}
     */
    public static function admin(Strapi $strapi, string $email, string $roleCode = 'strapi-super-admin'): array
    {
        $role = $strapi->db()->query('admin::role')->findOne(['where' => ['code' => $roleCode]]);
        $user = $strapi->service('admin::user')->create([
            'firstname' => 'Kai',
            'lastname' => 'Doe',
            'email' => $email,
            'isActive' => true,
            'roles' => [$role['id'] ?? null],
        ]);
        $manager = $strapi->sessionManager()('admin');
        $refresh = $manager->generateRefreshToken((string) $user['id'], 'device-1');
        $access = $manager->generateAccessToken($refresh['token']);

        return ['user' => $user, 'token' => (string) ($access['token'] ?? '')];
    }

    /**
     * A role holding only the given admin actions (`['plugin::releases.read', ...]`).
     *
     * @param list<string|array<string, mixed>> $actions
     */
    public static function role(Strapi $strapi, string $code, array $actions): string
    {
        $role = $strapi->service('admin::role')->create(['name' => $code, 'code' => $code, 'description' => $code]);
        $strapi->service('admin::role')->assignPermissions($role['id'], array_map(
            static fn (string|array $action): array => is_string($action) ? ['action' => $action] : $action,
            $actions,
        ));

        return $code;
    }

    /**
     * @param array<string, mixed>|null $json
     * @return array{0: int, 1: array<string, mixed>}
     */
    public static function call(Strapi $strapi, string $token, string $method, string $uri, ?array $json = null): array
    {
        $factory = self::$factory ??= new Psr17Factory();
        $request = $factory->createServerRequest($method, 'http://localhost:1337' . $uri)
            ->withHeader('Authorization', "Bearer {$token}");
        if ($json !== null) {
            $request = $request
                ->withHeader('Content-Type', 'application/json')
                ->withBody($factory->createStream((string) json_encode($json)));
        }
        $response = $strapi->server()->handle($request);

        return [$response->getStatusCode(), self::json($response)];
    }

    /** @return array<string, mixed> */
    private static function json(ResponseInterface $response): array
    {
        $decoded = json_decode((string) $response->getBody(), true);

        return is_array($decoded) ? $decoded : [];
    }
}
