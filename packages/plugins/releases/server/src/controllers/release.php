<?php

declare(strict_types=1);

namespace Strapi\Plugin\Releases\Controllers;

use Strapi\Core\Strapi;
use Strapi\Plugin\Releases\Utils\Utils;
use Strapi\Types\Core\Context;

/** `/releases` admin routes for releases themselves. */
final class Release
{
    public function __construct(private readonly Strapi $strapi)
    {
    }

    public function findMany(Context $ctx): void
    {
        $ctx->setBody(Utils::release($this->strapi)->findPage($ctx->query()));
    }

    public function findOne(Context $ctx): void
    {
        $service = Utils::release($this->strapi);
        $ctx->setBody(['data' => $service->format($service->findOneOrFail(self::id($ctx)))]);
    }

    public function create(Context $ctx): void
    {
        $ctx->setStatus(201);
        $ctx->setBody(['data' => Utils::release($this->strapi)->create(self::body($ctx), self::user($ctx))]);
    }

    public function update(Context $ctx): void
    {
        $ctx->setBody(['data' => Utils::release($this->strapi)->update(self::id($ctx), self::body($ctx), self::user($ctx))]);
    }

    public function delete(Context $ctx): void
    {
        $ctx->setBody(['data' => Utils::release($this->strapi)->delete(self::id($ctx))]);
    }

    public function refresh(Context $ctx): void
    {
        $ctx->setBody(['data' => Utils::release($this->strapi)->refresh(self::id($ctx))]);
    }

    public function publish(Context $ctx): void
    {
        $ctx->setBody(['data' => Utils::publisher($this->strapi)->publishNow(self::id($ctx))]);
    }

    /** A new release holding the entries a partial or failed release skipped. */
    public function createFromSkipped(Context $ctx): void
    {
        $ctx->setStatus(201);
        $ctx->setBody(['data' => Utils::release($this->strapi)->createFromSkipped(self::id($ctx), self::user($ctx))]);
    }

    public static function id(Context $ctx, string $name = 'id'): string
    {
        return (string) $ctx->param($name);
    }

    /** @return array<string, mixed> */
    public static function body(Context $ctx): array
    {
        $body = $ctx->requestBody();

        return is_array($body) ? $body : [];
    }

    /** @return array<string, mixed>|null */
    private static function user(Context $ctx): ?array
    {
        $user = $ctx->state()->get('user');

        return is_array($user) ? $user : null;
    }
}
