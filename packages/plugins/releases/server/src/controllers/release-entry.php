<?php

declare(strict_types=1);

namespace Strapi\Plugin\Releases\Controllers;

use Strapi\ContentManager\Services\PermissionChecker;
use Strapi\Core\Strapi;
use Strapi\Permissions\Engine\Abilities\Ability;
use Strapi\Plugin\Releases\Utils\Utils;
use Strapi\Plugin\Releases\Validation\Values;
use Strapi\Types\Core\Context;

/** `/releases/:id/entries` and `/releases/entries`: what a release does to which documents. */
final class ReleaseEntry
{
    public function __construct(private readonly Strapi $strapi)
    {
    }

    public function findMany(Context $ctx): void
    {
        $ctx->setBody(['data' => Utils::releaseEntry($this->strapi)->listForRelease(Release::id($ctx))]);
    }

    /** One entry (`{ contentType, entryDocumentId, locale?, action }`) or several (`{ entries: [...] }`). */
    public function create(Context $ctx): void
    {
        $body = Release::body($ctx);
        $inputs = is_array($body['entries'] ?? null) ? array_values($body['entries']) : [$body];
        $created = Utils::releaseEntry($this->strapi)->add(Release::id($ctx), $inputs, $this->canPublish($ctx));
        $ctx->setStatus(201);
        $ctx->setBody(['data' => isset($body['entries']) ? $created : $created[0]]);
    }

    public function update(Context $ctx): void
    {
        $action = Values::action(Release::body($ctx));
        $ctx->setBody(['data' => Utils::releaseEntry($this->strapi)->updateAction(Release::id($ctx), Release::id($ctx, 'entryId'), $action)]);
    }

    public function delete(Context $ctx): void
    {
        $ctx->setBody(['data' => Utils::releaseEntry($this->strapi)->remove(Release::id($ctx), Release::id($ctx, 'entryId'))]);
    }

    /** `GET /releases/entries?contentType=&entryDocumentId=&locale=`: the pending releases holding a document. */
    public function findByDocument(Context $ctx): void
    {
        $query = $ctx->query();
        $contentType = Values::requiredString($query, 'contentType', 'contentType');
        $documentId = Values::requiredString($query, 'entryDocumentId', 'entryDocumentId');
        $locale = is_string($query['locale'] ?? null) && $query['locale'] !== '' ? $query['locale'] : null;
        $ctx->setBody(['data' => Utils::releaseEntry($this->strapi)->releasesOfDocument($contentType, $documentId, $locale)]);
    }

    /**
     * Adding an entry needs the Content Manager's publish permission on its content type (and
     * locale), checked as the Content Manager checks it.
     *
     * @return callable(string, string, array<string, mixed>): bool
     */
    private function canPublish(Context $ctx): callable
    {
        $ability = $ctx->state()->get('userAbility');

        return function (string $uid, string $action, array $document) use ($ability): bool {
            if ($ability === null) {
                return false;
            }
            $factory = $this->strapi->plugin('content-manager')->service('permission-checker');
            if (!$factory instanceof PermissionChecker || !$ability instanceof Ability) {
                return false;
            }

            return $factory->create(['userAbility' => $ability, 'model' => $uid])->can($action, $document);
        };
    }
}
