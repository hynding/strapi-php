<?php

declare(strict_types=1);

namespace Strapi\Plugin\Releases\Services;

use Strapi\ContentManager\Services\ContentTypes as ContentManagerContentTypes;
use Strapi\Core\Strapi;
use Strapi\Plugin\Releases\Constants;
use Strapi\Plugin\Releases\Utils\Utils;
use Strapi\Plugin\Releases\Validation\Values;
use Strapi\Utils\ContentTypes;
use Strapi\Utils\Errors\ForbiddenError;
use Strapi\Utils\Errors\NotFoundError;
use Strapi\Utils\Errors\ValidationError;

/**
 * The entries of a release: a reference to a document in one locale and what to do with it. A
 * release keeps the reference, not a copy: it publishes the draft as it is when the release goes.
 *
 * @phpstan-type EntryInput array{contentType: string, entryDocumentId: string, locale: string|null, action: string}
 */
final class ReleaseEntry
{
    public function __construct(private readonly Strapi $strapi)
    {
    }

    /**
     * Adds one or more entries, then checks the release again.
     *
     * @param list<array<string, mixed>> $inputs
     * @param callable(string $contentType, string $action, array<string, mixed> $document): bool $canPublish
     * @return list<array<string, mixed>> the created entries
     */
    public function add(int|string $releaseId, array $inputs, callable $canPublish): array
    {
        $releases = Utils::release($this->strapi);
        $created = $releases->whilePending($releaseId, 'changed', function (array $release) use ($inputs, $canPublish, $releases): array {
            if ($inputs === []) {
                throw Values::invalid('entries', 'entries must hold one entry at least');
            }
            $entries = array_map(
                fn (mixed $input, int $index): array => $this->readEntry(is_array($input) ? $input : [], count($inputs) > 1 ? "entries.{$index}" : '', $canPublish),
                $inputs,
                array_keys($inputs),
            );
            $this->assertNotInRelease($release['id'], $entries);
            $created = array_map(
                fn (array $entry): array => $this->strapi->db()->query(Constants::ENTRY_MODEL)->create([
                    'data' => [...$entry, 'release' => $release['id'], 'isReady' => false],
                ]),
                $entries,
            );
            $releases->refreshStatus($release);

            return $created;
        });

        return array_values(array_map(fn (array $entry): array => $this->format($this->findOneOrFail($releaseId, $entry['id'])), $created));
    }

    /** @return array<string, mixed> */
    public function updateAction(int|string $releaseId, int|string $entryId, string $action): array
    {
        $releases = Utils::release($this->strapi);
        $releases->whilePending($releaseId, 'changed', function (array $release) use ($entryId, $action, $releases): void {
            $entry = $this->findOneOrFail($release['id'], $entryId);
            $this->strapi->db()->query(Constants::ENTRY_MODEL)->update(['where' => ['id' => $entry['id']], 'data' => ['action' => $action]]);
            $releases->refreshStatus($release);
        });

        return $this->format($this->findOneOrFail($releaseId, $entryId));
    }

    /** @return array<string, mixed> */
    public function remove(int|string $releaseId, int|string $entryId): array
    {
        $releases = Utils::release($this->strapi);
        $removed = $releases->whilePending($releaseId, 'changed', function (array $release) use ($entryId, $releases): array {
            $entry = $this->findOneOrFail($release['id'], $entryId);
            $this->strapi->db()->query(Constants::ENTRY_MODEL)->delete(['where' => ['id' => $entry['id']]]);
            $releases->refreshStatus($release);

            return $entry;
        });

        return $this->format($removed);
    }

    /** @return list<array<string, mixed>> */
    public function listForRelease(int|string $releaseId): array
    {
        $release = Utils::release($this->strapi)->findOneOrFail($releaseId);

        return array_map($this->format(...), Utils::release($this->strapi)->entries($release['id']));
    }

    /**
     * The pending releases a document (in a locale) is part of, with the entry it has in each.
     *
     * @return list<array{release: array<string, mixed>, entry: array<string, mixed>}>
     */
    public function releasesOfDocument(string $contentType, string $documentId, ?string $locale): array
    {
        $rows = $this->strapi->db()->query(Constants::ENTRY_MODEL)->findMany([
            'where' => [
                'contentType' => $contentType,
                'entryDocumentId' => $documentId,
                'locale' => $locale,
                'release' => ['status' => ['$in' => Constants::PENDING_STATUSES]],
            ],
            'populate' => ['release' => true],
            'orderBy' => [['id' => 'asc']],
        ]);
        $releases = Utils::release($this->strapi);

        return array_map(fn (array $row): array => [
            'release' => $releases->format($row['release']),
            'entry' => $this->format($row),
        ], $rows);
    }

    /** @return array<string, mixed> */
    public function findOneOrFail(int|string $releaseId, int|string $entryId): array
    {
        $entry = $this->strapi->db()->query(Constants::ENTRY_MODEL)->findOne([
            'where' => ['id' => $entryId, 'release' => ['id' => $releaseId]],
        ]);
        if ($entry === null) {
            throw new NotFoundError("No entry {$entryId} in release {$releaseId}");
        }

        return $entry;
    }

    /**
     * The entry and what the admin shows of its document: its title, its publication state, or
     * that it was deleted.
     *
     * @param array<string, mixed> $entry
     * @return array<string, mixed>
     */
    public function format(array $entry): array
    {
        return [
            'id' => $entry['id'],
            'contentType' => $entry['contentType'],
            'entryDocumentId' => $entry['entryDocumentId'],
            'locale' => $entry['locale'] ?? null,
            'action' => $entry['action'],
            'isReady' => (bool) ($entry['isReady'] ?? false),
            'reason' => $entry['reason'] ?? null,
            'detail' => $entry['detail'] ?? null,
            'outcome' => $entry['outcome'] ?? null,
            'document' => $this->documentSummary($entry),
        ];
    }

    /**
     * @param array<string, mixed> $entry
     * @return array{title: string|null, status: string|null, deleted: bool}
     */
    private function documentSummary(array $entry): array
    {
        $uid = (string) $entry['contentType'];
        $contentType = $this->strapi->contentTypes()[$uid] ?? null;
        if ($contentType === null || !ContentTypes::hasDraftAndPublish($contentType)) {
            return ['title' => null, 'status' => null, 'deleted' => true];
        }
        $params = ['documentId' => (string) $entry['entryDocumentId']];
        if (is_string($entry['locale'] ?? null)) {
            $params['locale'] = $entry['locale'];
        }
        $documents = $this->strapi->documents($uid);
        $draft = $documents->findOne($params);
        if ($draft === null) {
            return ['title' => null, 'status' => null, 'deleted' => true];
        }
        $published = $documents->findOne([...$params, 'status' => 'published']);
        $status = match (true) {
            $published === null => 'draft',
            ($draft['updatedAt'] ?? null) !== ($published['updatedAt'] ?? null) => 'modified',
            default => 'published',
        };
        $mainField = $this->mainField($uid);
        $title = $mainField === null ? null : ($draft[$mainField] ?? null);

        return ['title' => is_scalar($title) ? (string) $title : null, 'status' => $status, 'deleted' => false];
    }

    /** The field the Content Manager shows as the entry's title (Configure the view › Entry title). */
    private function mainField(string $uid): ?string
    {
        try {
            $contentTypes = $this->strapi->plugin('content-manager')->service('content-types');
            $mainField = $contentTypes instanceof ContentManagerContentTypes
                ? ($contentTypes->findConfiguration(['uid' => $uid])['settings']['mainField'] ?? null)
                : null;
        } catch (\Throwable) {
            $mainField = null;
        }

        return is_string($mainField) && $mainField !== '' ? $mainField : null;
    }

    /**
     * @param array<string, mixed> $input
     * @param callable(string, string, array<string, mixed>): bool $canPublish
     * @return EntryInput
     */
    private function readEntry(array $input, string $path, callable $canPublish): array
    {
        $at = static fn (string $field): string => $path === '' ? $field : "{$path}.{$field}";
        $uid = Values::requiredString($input, 'contentType', $at('contentType'));
        $documentId = Values::requiredString($input, 'entryDocumentId', $at('entryDocumentId'));
        $action = Values::action($input, $at('action'));
        $contentType = $this->strapi->contentTypes()[$uid] ?? null;
        if ($contentType === null || !str_starts_with($uid, 'api::') && !str_starts_with($uid, 'plugin::')) {
            throw Values::invalid($at('contentType'), "{$uid} is not a content type");
        }
        if (!ContentTypes::hasDraftAndPublish($contentType)) {
            throw Values::invalid($at('contentType'), "{$uid} does not use Draft & Publish, which releases need");
        }
        $localized = ($contentType->pluginOptions['i18n']['localized'] ?? false) === true;
        $locale = $input['locale'] ?? null;
        if ($localized && (!is_string($locale) || $locale === '')) {
            throw Values::invalid($at('locale'), "{$uid} is localized: locale is a required field");
        }
        $locale = $localized ? (string) $locale : null;

        $params = ['documentId' => $documentId, ...($locale === null ? [] : ['locale' => $locale])];
        $document = $this->strapi->documents($uid)->findOne($params);
        if ($document === null) {
            throw new NotFoundError("No {$uid} document {$documentId}" . ($locale === null ? '' : " in locale {$locale}"));
        }
        if (!$canPublish($uid, $action, $document)) {
            throw new ForbiddenError("You cannot {$action} {$uid} entries");
        }

        return ['contentType' => $uid, 'entryDocumentId' => $documentId, 'locale' => $locale, 'action' => $action];
    }

    /** @param list<EntryInput> $entries */
    private function assertNotInRelease(int|string $releaseId, array $entries): void
    {
        $seen = [];
        foreach ($entries as $index => $entry) {
            $key = "{$entry['contentType']}|{$entry['entryDocumentId']}|{$entry['locale']}";
            $exists = isset($seen[$key]) || $this->strapi->db()->query(Constants::ENTRY_MODEL)->count(['where' => [
                'release' => ['id' => $releaseId],
                'contentType' => $entry['contentType'],
                'entryDocumentId' => $entry['entryDocumentId'],
                'locale' => $entry['locale'],
            ]]) > 0;
            if ($exists) {
                throw new ValidationError('This entry is already in the release', ['errors' => [[
                    'path' => count($entries) > 1 ? ['entries', (string) $index] : ['entryDocumentId'],
                    'message' => 'This entry is already in the release',
                    'name' => 'ValidationError',
                ]]]);
            }
            $seen[$key] = true;
        }
    }
}
