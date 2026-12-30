<?php

declare(strict_types=1);

namespace Strapi\Plugin\Releases\Services;

use Strapi\Core\Strapi;
use Strapi\Plugin\Releases\Constants;
use Strapi\Plugin\Releases\Utils\Utils;
use Strapi\Plugin\Releases\Validation\Values;
use Strapi\Utils\Errors\ApplicationError;
use Strapi\Utils\Errors\NotFoundError;

/**
 * Releases: create, edit, list, delete, and refresh the readiness of their entries.
 *
 * @phpstan-type ReleaseRow array<string, mixed>
 */
final class Release
{
    /** sort keys the list accepts, and their column */
    private const SORTS = [
        'scheduledAt' => 'scheduledAt',
        'updatedAt' => 'updatedAt',
        'createdAt' => 'createdAt',
        'name' => 'name',
        'releasedAt' => 'releasedAt',
    ];

    public function __construct(private readonly Strapi $strapi)
    {
    }

    /**
     * Filters (`status`, `mode`, `scheduledFrom`/`scheduledTo`, `releasedFrom`/`releasedTo`), a sort
     * (`scheduledAt:desc` by default) and a page.
     *
     * @param array<string, mixed> $query
     * @return array{data: list<array<string, mixed>>, meta: array{pagination: array{page: int, pageSize: int, pageCount: int, total: int}}}
     */
    public function findPage(array $query): array
    {
        $page = $this->strapi->db()->query(Constants::RELEASE_MODEL)->findPage([
            'where' => self::listWhere($query),
            'orderBy' => self::listOrder($query['sort'] ?? null),
            'page' => max(1, (int) ($query['page'] ?? 1)),
            'pageSize' => min(100, max(1, (int) ($query['pageSize'] ?? 10))),
        ]);

        return [
            'data' => array_map($this->format(...), $page['results']),
            'meta' => ['pagination' => $page['pagination']],
        ];
    }

    /** @return ReleaseRow */
    public function findOneOrFail(int|string $id): array
    {
        $release = $this->strapi->db()->query(Constants::RELEASE_MODEL)->findOne(['where' => ['id' => $id]]);
        if ($release === null) {
            throw new NotFoundError("No release found for id {$id}");
        }

        return $release;
    }

    /**
     * Runs `$work` on a pending release, in one transaction that holds the release's row. Whatever
     * changes a release goes through here, so two requests on the same one (or a request and the
     * scheduler) take turns: the second sees what the first did, and is refused if that released it.
     * When `$work` throws, or the server stops, nothing of it is kept.
     *
     * @template T
     * @param callable(ReleaseRow): T $work given the release as it is once its row is held
     * @return T
     */
    public function whilePending(int|string $id, string $verb, callable $work): mixed
    {
        return $this->strapi->db()->transaction(function () use ($id, $verb, $work): mixed {
            $release = $this->hold($id);
            self::assertPending($release, $verb);

            return $work($release);
        });
    }

    /**
     * Takes the release's row for the rest of the transaction, then reads it. The write comes first:
     * it is what waits for another transaction, on SQLite (which has no `FOR UPDATE`) too.
     *
     * @return ReleaseRow
     */
    private function hold(int|string $id): array
    {
        $this->strapi->db()->query(Constants::RELEASE_MODEL)->updateMany([
            'where' => ['id' => $id],
            'data' => ['updatedAt' => new \DateTimeImmutable()],
        ]);

        return $this->findOneOrFail($id);
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed>|null $user the admin creating it
     * @return array<string, mixed>
     */
    public function create(array $input, ?array $user): array
    {
        $release = $this->strapi->db()->query(Constants::RELEASE_MODEL)->create(['data' => [
            ...$this->scheduleAndFields($input),
            'status' => Constants::STATUS_EMPTY,
            'createdBy' => $user['id'] ?? null,
            'updatedBy' => $user['id'] ?? null,
        ]]);

        return $this->format($release);
    }

    /**
     * Name, schedule, timezone and mode can change until the release is published or has failed.
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed>|null $user
     * @return array<string, mixed>
     */
    public function update(int|string $id, array $input, ?array $user): array
    {
        return $this->format($this->whilePending($id, 'edited', function (array $release) use ($input, $user): array {
            $this->strapi->db()->query(Constants::RELEASE_MODEL)->update([
                'where' => ['id' => $release['id']],
                'data' => [...$this->scheduleAndFields($input), 'updatedBy' => $user['id'] ?? null],
            ]);

            return $this->refreshStatus($release);
        }));
    }

    /**
     * Pending and failed releases can be deleted; their entries stay as they are.
     *
     * @return array<string, mixed>
     */
    public function delete(int|string $id): array
    {
        $release = $this->strapi->db()->transaction(function () use ($id): array {
            $release = $this->hold($id);
            if (in_array($release['status'], [Constants::STATUS_DONE, Constants::STATUS_PARTIAL], true)) {
                throw new ApplicationError('A published release cannot be deleted');
            }
            $this->strapi->db()->query(Constants::ENTRY_MODEL)->deleteMany(['where' => ['release' => ['id' => $release['id']]]]);
            $this->strapi->db()->query(Constants::RELEASE_MODEL)->delete(['where' => ['id' => $release['id']]]);

            return $release;
        });

        return $this->format($release);
    }

    /**
     * A new release, named after the original and allowing partial publishing, holding the entries
     * a partial or failed release skipped, except those whose document or content type is gone or
     * no longer uses Draft & Publish. The original stays as it is.
     *
     * @param array<string, mixed>|null $user
     * @return array<string, mixed>
     */
    public function createFromSkipped(int|string $id, ?array $user): array
    {
        $original = $this->findOneOrFail($id);
        if (!in_array($original['status'], [Constants::STATUS_PARTIAL, Constants::STATUS_FAILED], true)) {
            throw new ApplicationError('Only a partial or failed release has skipped entries');
        }
        $skipped = array_values(array_filter(
            $this->entries($original['id']),
            fn (array $entry): bool => $entry['outcome'] === Constants::OUTCOME_SKIPPED && $this->documentExists($entry),
        ));
        $release = $this->strapi->db()->transaction(function () use ($original, $skipped, $user): array {
            $release = $this->strapi->db()->query(Constants::RELEASE_MODEL)->create(['data' => [
                'name' => mb_substr($original['name'] . ' - skipped entries', 0, 255),
                'mode' => Constants::MODE_ALLOW_PARTIAL,
                'status' => Constants::STATUS_EMPTY,
                'createdBy' => $user['id'] ?? null,
                'updatedBy' => $user['id'] ?? null,
            ]]);
            foreach ($skipped as $entry) {
                $this->strapi->db()->query(Constants::ENTRY_MODEL)->create(['data' => [
                    'contentType' => $entry['contentType'],
                    'entryDocumentId' => $entry['entryDocumentId'],
                    'locale' => $entry['locale'],
                    'action' => $entry['action'],
                    'isReady' => false,
                    'release' => $release['id'],
                ]]);
            }

            return $release;
        });

        return $this->format($this->refreshStatus($release));
    }

    /** @param array<string, mixed> $entry */
    private function documentExists(array $entry): bool
    {
        $contentType = $this->strapi->contentTypes()[(string) $entry['contentType']] ?? null;
        if ($contentType === null || !\Strapi\Utils\ContentTypes::hasDraftAndPublish($contentType)) {
            return false;
        }
        $params = ['documentId' => (string) $entry['entryDocumentId']];
        if (is_string($entry['locale'] ?? null)) {
            $params['locale'] = $entry['locale'];
        }

        return $this->strapi->documents((string) $entry['contentType'])->findOne($params) !== null;
    }

    /**
     * Checks every entry again and stores what it found, then the release's status.
     *
     * @return array<string, mixed>
     */
    public function refresh(int|string $id): array
    {
        return $this->format($this->whilePending($id, 'refreshed', $this->refreshStatus(...)));
    }

    /**
     * Checks the entries of the release as it is stored now, whatever `$release` was read as: one
     * that was released since is returned untouched.
     *
     * @param ReleaseRow $release
     * @return ReleaseRow
     */
    public function refreshStatus(array $release): array
    {
        return $this->strapi->db()->transaction(function () use ($release): array {
            $release = $this->hold($release['id']);
            if (!in_array($release['status'], Constants::PENDING_STATUSES, true)) {
                return $release;
            }
            $entries = $this->entries($release['id']);
            $checks = Utils::readiness($this->strapi)->check($entries);
            foreach ($entries as $entry) {
                $check = $checks[$entry['id']] ?? null;
                if ($check !== null) {
                    $this->strapi->db()->query(Constants::ENTRY_MODEL)->update(['where' => ['id' => $entry['id']], 'data' => $check]);
                }
            }
            $status = self::statusOf((string) $release['mode'], array_values($checks));

            return $this->strapi->db()->query(Constants::RELEASE_MODEL)->update([
                'where' => ['id' => $release['id']],
                'data' => ['status' => $status],
            ]) ?? $release;
        });
    }

    /**
     * Empty without entries; otherwise Ready when publishing would publish something under the
     * release's mode (every entry when all are required, one at least when partial is allowed).
     *
     * @param list<array{isReady: bool}> $checks
     */
    public static function statusOf(string $mode, array $checks): string
    {
        if ($checks === []) {
            return Constants::STATUS_EMPTY;
        }
        $ready = count(array_filter($checks, static fn (array $check): bool => $check['isReady']));
        $publishable = $mode === Constants::MODE_ALLOW_PARTIAL ? $ready > 0 : $ready === count($checks);

        return $publishable ? Constants::STATUS_READY : Constants::STATUS_BLOCKED;
    }

    /** @return list<array<string, mixed>> */
    public function entries(int|string $releaseId): array
    {
        return $this->strapi->db()->query(Constants::ENTRY_MODEL)->findMany([
            'where' => ['release' => ['id' => $releaseId]],
            'orderBy' => [['id' => 'asc']],
        ]);
    }

    /** @param ReleaseRow $release */
    public static function assertPending(array $release, string $verb): void
    {
        if (!in_array($release['status'], Constants::PENDING_STATUSES, true)) {
            throw new ApplicationError("A release that was published or failed cannot be {$verb}");
        }
    }

    /**
     * @param ReleaseRow $release
     * @return array<string, mixed>
     */
    public function format(array $release): array
    {
        $entries = $this->strapi->db()->query(Constants::ENTRY_MODEL);
        $where = ['release' => ['id' => $release['id']]];

        return [
            'id' => $release['id'],
            'documentId' => $release['documentId'] ?? null,
            'name' => $release['name'],
            'scheduledAt' => $release['scheduledAt'] ?? null,
            'timezone' => $release['timezone'] ?? null,
            'mode' => $release['mode'],
            'status' => $release['status'],
            'releasedAt' => $release['releasedAt'] ?? null,
            'createdAt' => $release['createdAt'] ?? null,
            'updatedAt' => $release['updatedAt'] ?? null,
            'entries' => [
                'total' => $entries->count(['where' => $where]),
                'ready' => $entries->count(['where' => [...$where, 'isReady' => true]]),
                'published' => $release['publishedCount'] ?? null,
                'unpublished' => $release['unpublishedCount'] ?? null,
                'skipped' => $release['skippedCount'] ?? null,
            ],
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function scheduleAndFields(array $input): array
    {
        $scheduledAt = Values::scheduledAt($input, new \DateTimeImmutable());
        $timezone = Values::timezone($input);
        if ($scheduledAt !== null && $timezone === null) {
            $timezone = Utils::settings($this->strapi)->find()['defaultTimezone'] ?? 'UTC';
        }

        return [
            'name' => Values::name($input),
            'scheduledAt' => $scheduledAt,
            'timezone' => $scheduledAt === null ? null : $timezone,
            'mode' => Values::mode($input),
        ];
    }

    /**
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    private static function listWhere(array $query): array
    {
        $where = [];
        $status = $query['status'] ?? null;
        if (is_string($status) && $status !== '') {
            $where['status'] = ['$in' => match ($status) {
                'pending' => Constants::PENDING_STATUSES,
                'released' => Constants::RELEASED_STATUSES,
                default => explode(',', $status),
            }];
        }
        if (is_string($query['mode'] ?? null) && $query['mode'] !== '') {
            $where['mode'] = $query['mode'];
        }
        foreach (['scheduled' => 'scheduledAt', 'released' => 'releasedAt'] as $prefix => $column) {
            $range = array_filter([
                '$gte' => is_string($query["{$prefix}From"] ?? null) ? $query["{$prefix}From"] : null,
                '$lte' => is_string($query["{$prefix}To"] ?? null) ? $query["{$prefix}To"] : null,
            ]);
            if ($range !== []) {
                $where[$column] = $range;
            }
        }

        return $where;
    }

    /** @return list<array<string, string>> */
    private static function listOrder(mixed $sort): array
    {
        [$field, $direction] = array_pad(explode(':', is_string($sort) ? $sort : 'scheduledAt:desc'), 2, 'asc');
        $column = self::SORTS[$field] ?? 'scheduledAt';
        $direction = strtolower($direction) === 'desc' ? 'desc' : 'asc';

        return [[$column => $direction], ['id' => 'desc']];
    }
}
