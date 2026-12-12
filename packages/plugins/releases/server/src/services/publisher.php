<?php

declare(strict_types=1);

namespace Strapi\Plugin\Releases\Services;

use Doctrine\DBAL\Exception\RetryableException;
use Strapi\Core\Strapi;
use Strapi\Plugin\Releases\Constants;
use Strapi\Plugin\Releases\Utils\AllRequiredFailed;
use Strapi\Plugin\Releases\Utils\Utils;
use Strapi\Utils\Errors\ApplicationError;
use Strapi\Utils\Errors\ValidationError;

/**
 * Publishes a release: every entry is applied in one transaction, each in a savepoint. In
 * all-required mode the first failure undoes everything; in allow-partial mode it skips that entry
 * only. A database conflict (deadlock, lock timeout) publishes nothing in either mode.
 *
 * @phpstan-type Outcome array{outcome: string, reason: string|null, detail: string|null}
 */
final class Publisher
{
    public function __construct(private readonly Strapi $strapi)
    {
    }

    /**
     * The Publish button: checks every entry again and refuses a release that would publish
     * nothing under its mode (it is then Blocked); a scheduled release more than five minutes late
     * has failed instead.
     *
     * @return array<string, mixed>
     */
    public function publishNow(int|string $id): array
    {
        $releases = Utils::release($this->strapi);
        $release = $releases->findOneOrFail($id);
        Release::assertPending($release, 'published');
        if (self::isOverdue($release, new \DateTimeImmutable())) {
            return $releases->format($this->markMissed($release));
        }
        $release = $releases->refreshStatus($release);
        if ($release['status'] === Constants::STATUS_EMPTY) {
            throw new ApplicationError('A release without entries cannot be published');
        }
        if ($release['status'] === Constants::STATUS_BLOCKED) {
            throw new ApplicationError('This release is not ready to be published: check its entries, then refresh');
        }

        return $releases->format($this->run($release, 'admin'));
    }

    /**
     * The scheduler: releases whose time has come are published, those more than five minutes late
     * fail with every entry skipped as "server unavailable".
     *
     * @return list<int|string> the ids of the releases it handled
     */
    public function publishDue(\DateTimeImmutable $now): array
    {
        $due = $this->strapi->db()->query(Constants::RELEASE_MODEL)->findMany([
            'where' => [
                'status' => ['$in' => Constants::PENDING_STATUSES],
                'releasedAt' => null,
                'scheduledAt' => ['$notNull' => true, '$lte' => self::instant($now)],
            ],
            'orderBy' => [['scheduledAt' => 'asc'], ['id' => 'asc']],
        ]);
        $handled = [];
        foreach ($due as $release) {
            try {
                self::isOverdue($release, $now) ? $this->markMissed($release) : $this->run($release, 'scheduler');
                $handled[] = $release['id'];
            } catch (ApplicationError) {
                // another process claimed it first
            }
        }

        return $handled;
    }

    /**
     * @param array<string, mixed> $release
     * @return array<string, mixed> the release as stored after publishing
     */
    private function run(array $release, string $origin): array
    {
        $this->claim($release);
        $entries = Utils::release($this->strapi)->entries($release['id']);
        $outcomes = $this->apply($entries, (string) $release['mode']);

        return $this->finish($release, $entries, $outcomes, $origin);
    }

    /**
     * @param list<array<string, mixed>> $entries
     * @return array<array-key, Outcome> keyed by entry id
     */
    private function apply(array $entries, string $mode): array
    {
        $outcomes = [];
        $readiness = Utils::readiness($this->strapi);
        try {
            $this->strapi->db()->transaction(function () use ($entries, $mode, $readiness, &$outcomes): void {
                foreach ($entries as $entry) {
                    $outcomes[$entry['id']] = $this->applyOne($entry, $readiness);
                    if ($mode === Constants::MODE_ALL_REQUIRED && $outcomes[$entry['id']]['outcome'] === Constants::OUTCOME_SKIPPED) {
                        throw new AllRequiredFailed();
                    }
                }
            });
        } catch (AllRequiredFailed) {
            foreach ($entries as $entry) {
                $outcomes[$entry['id']] = ($outcomes[$entry['id']]['outcome'] ?? null) === Constants::OUTCOME_SKIPPED
                    ? $outcomes[$entry['id']]
                    : self::skipped(Constants::REASON_WAITING, 'Not published: another entry of this release failed');
            }
        } catch (RetryableException $conflict) {
            foreach ($entries as $entry) {
                $outcomes[$entry['id']] = self::skipped(Constants::REASON_ERROR, 'Database conflict, nothing was published: ' . $conflict->getMessage());
            }
        }

        return $outcomes;
    }

    /**
     * @param array<string, mixed> $entry
     * @return Outcome
     */
    private function applyOne(array $entry, Readiness $readiness): array
    {
        try {
            $done = $this->strapi->db()->savepoint(static fn (): string => $readiness->apply($entry));

            return ['outcome' => $done, 'reason' => null, 'detail' => null];
        } catch (RetryableException $conflict) {
            throw $conflict;
        } catch (ValidationError $error) {
            return self::skipped(Constants::REASON_VALIDATION_ERROR, Readiness::describe($error));
        } catch (\Throwable $error) {
            return self::skipped(Constants::REASON_ERROR, $error->getMessage());
        }
    }

    /**
     * A schedule more than five minutes past: nothing is published and every entry is skipped. A
     * release without entries is simply done.
     *
     * @param array<string, mixed> $release
     * @return array<string, mixed>
     */
    private function markMissed(array $release): array
    {
        $this->claim($release);
        $entries = Utils::release($this->strapi)->entries($release['id']);
        $outcomes = [];
        foreach ($entries as $entry) {
            $outcomes[$entry['id']] = self::skipped(Constants::REASON_SERVER_UNAVAILABLE, 'The server was unavailable at the scheduled time');
        }

        return $this->finish($release, $entries, $outcomes, 'scheduler');
    }

    /**
     * Only one process publishes a release: the one that sets its `releasedAt`.
     *
     * @param array<string, mixed> $release
     */
    private function claim(array $release): void
    {
        $claimed = $this->strapi->db()->query(Constants::RELEASE_MODEL)->updateMany([
            'where' => ['id' => $release['id'], 'releasedAt' => null],
            'data' => ['releasedAt' => self::instant(new \DateTimeImmutable())],
        ]);
        if (($claimed['count'] ?? 0) < 1) {
            throw new ApplicationError('This release is already being published');
        }
    }

    /**
     * @param array<string, mixed> $release
     * @param list<array<string, mixed>> $entries
     * @param array<array-key, Outcome> $outcomes
     * @return array<string, mixed>
     */
    private function finish(array $release, array $entries, array $outcomes, string $origin): array
    {
        $counts = [Constants::OUTCOME_PUBLISHED => 0, Constants::OUTCOME_UNPUBLISHED => 0, Constants::OUTCOME_SKIPPED => 0];
        foreach ($entries as $entry) {
            $outcome = $outcomes[$entry['id']];
            ++$counts[$outcome['outcome']];
            $this->strapi->db()->query(Constants::ENTRY_MODEL)->update(['where' => ['id' => $entry['id']], 'data' => [
                ...$outcome,
                'isReady' => $outcome['outcome'] !== Constants::OUTCOME_SKIPPED,
            ]]);
        }
        $done = $counts[Constants::OUTCOME_PUBLISHED] + $counts[Constants::OUTCOME_UNPUBLISHED];
        $status = match (true) {
            $entries !== [] && $done === 0 => Constants::STATUS_FAILED,
            $counts[Constants::OUTCOME_SKIPPED] > 0 => Constants::STATUS_PARTIAL,
            default => Constants::STATUS_DONE,
        };
        $stored = $this->strapi->db()->query(Constants::RELEASE_MODEL)->update([
            'where' => ['id' => $release['id']],
            'data' => [
                'status' => $status,
                'publishedCount' => $counts[Constants::OUTCOME_PUBLISHED],
                'unpublishedCount' => $counts[Constants::OUTCOME_UNPUBLISHED],
                'skippedCount' => $counts[Constants::OUTCOME_SKIPPED],
            ],
        ]) ?? $release;

        $this->strapi->eventHub()->emit(Constants::WEBHOOK_EVENT, [
            'release' => Utils::release($this->strapi)->format($stored),
            'origin' => $origin,
        ]);

        return $stored;
    }

    /** @param array<string, mixed> $release */
    private static function isOverdue(array $release, \DateTimeImmutable $now): bool
    {
        $scheduledAt = $release['scheduledAt'] ?? null;
        if (!is_string($scheduledAt) || $scheduledAt === '') {
            return false;
        }

        return $now->getTimestamp() - (new \DateTimeImmutable($scheduledAt))->getTimestamp() > Constants::SCHEDULE_GRACE_SECONDS;
    }

    /** @return Outcome */
    private static function skipped(string $reason, string $detail): array
    {
        return ['outcome' => Constants::OUTCOME_SKIPPED, 'reason' => $reason, 'detail' => $detail];
    }

    private static function instant(\DateTimeImmutable $at): string
    {
        return $at->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z');
    }
}
