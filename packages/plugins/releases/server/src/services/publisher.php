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
 * Publishes a release: one transaction holds the release, applies every entry (each in a
 * savepoint) and stores the outcome. In all-required mode the first failure undoes every entry; in
 * allow-partial mode it skips that entry only. A database conflict (deadlock, lock timeout)
 * publishes nothing in either mode.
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
        $release = $this->publish($id, 'admin', new \DateTimeImmutable());
        if ($release['status'] === Constants::STATUS_EMPTY) {
            throw new ApplicationError('A release without entries cannot be published');
        }
        if ($release['status'] === Constants::STATUS_BLOCKED) {
            throw new ApplicationError('This release is not ready to be published: check its entries, then refresh');
        }

        return Utils::release($this->strapi)->format($release);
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
                'scheduledAt' => ['$notNull' => true, '$lte' => self::instant($now)],
            ],
            'orderBy' => [['scheduledAt' => 'asc'], ['id' => 'asc']],
        ]);
        $handled = [];
        foreach ($due as $release) {
            try {
                if (self::isReleased($this->publish($release['id'], 'scheduler', $now))) {
                    $handled[] = $release['id'];
                }
            } catch (ApplicationError) {
                // published or deleted since it was listed
            }
        }

        return $handled;
    }

    /**
     * Publishes a release and stores its outcome in one transaction that holds the release, so it
     * is published once, and a server that stops midway leaves it as it was, to be published again.
     *
     * @return array<string, mixed> the release as stored; still pending when it was left alone (not
     *                              ready for the Publish button, or no longer due for the scheduler)
     */
    private function publish(int|string $id, string $origin, \DateTimeImmutable $now): array
    {
        $releases = Utils::release($this->strapi);
        $held = false;
        try {
            $stored = $releases->whilePending($id, 'published', function (array $release) use ($releases, &$origin, $now, &$held): array {
                $held = true;
                if (self::isOverdue($release, $now)) {
                    $origin = 'scheduler';

                    return $this->finishSkipped($release, Constants::REASON_SERVER_UNAVAILABLE, 'The server was unavailable at the scheduled time');
                }
                if ($origin === 'admin') {
                    $release = $releases->refreshStatus($release);
                    if ($release['status'] !== Constants::STATUS_READY) {
                        return $release;
                    }
                } elseif (!self::isDue($release, $now)) {
                    return $release;
                }
                $entries = $releases->entries($release['id']);

                return $this->finish($release, $entries, $this->apply($entries, (string) $release['mode']));
            });
        } catch (RetryableException $conflict) {
            if (!$held) {
                throw $conflict;
            }
            $stored = $releases->whilePending($id, 'published', fn (array $release): array => $this->finishSkipped(
                $release,
                Constants::REASON_ERROR,
                'Database conflict, nothing was published: ' . $conflict->getMessage(),
            ));
        }
        if (self::isReleased($stored)) {
            $this->strapi->eventHub()->emit(Constants::WEBHOOK_EVENT, [
                'release' => $releases->format($stored),
                'origin' => $origin,
            ]);
        }

        return $stored;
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
            // undone as a whole when one entry fails and all are required; the outcome is still stored
            $this->strapi->db()->savepoint(function () use ($entries, $mode, $readiness, &$outcomes): void {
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
     * Ends a release with every entry skipped for the same reason: a schedule more than five
     * minutes past, or a database conflict. A release without entries is simply done.
     *
     * @param array<string, mixed> $release
     * @return array<string, mixed>
     */
    private function finishSkipped(array $release, string $reason, string $detail): array
    {
        $entries = Utils::release($this->strapi)->entries($release['id']);

        return $this->finish($release, $entries, array_fill_keys(array_column($entries, 'id'), self::skipped($reason, $detail)));
    }

    /**
     * @param array<string, mixed> $release
     * @param list<array<string, mixed>> $entries
     * @param array<array-key, Outcome> $outcomes
     * @return array<string, mixed>
     */
    private function finish(array $release, array $entries, array $outcomes): array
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

        return $this->strapi->db()->query(Constants::RELEASE_MODEL)->update([
            'where' => ['id' => $release['id']],
            'data' => [
                'status' => $status,
                'releasedAt' => self::instant(new \DateTimeImmutable()),
                'publishedCount' => $counts[Constants::OUTCOME_PUBLISHED],
                'unpublishedCount' => $counts[Constants::OUTCOME_UNPUBLISHED],
                'skippedCount' => $counts[Constants::OUTCOME_SKIPPED],
            ],
        ]) ?? $release;
    }

    /** @param array<string, mixed> $release */
    private static function isReleased(array $release): bool
    {
        return in_array($release['status'], Constants::RELEASED_STATUSES, true);
    }

    /** @param array<string, mixed> $release */
    private static function isOverdue(array $release, \DateTimeImmutable $now): bool
    {
        return (self::secondsLate($release, $now) ?? 0) > Constants::SCHEDULE_GRACE_SECONDS;
    }

    /** @param array<string, mixed> $release */
    private static function isDue(array $release, \DateTimeImmutable $now): bool
    {
        return (self::secondsLate($release, $now) ?? -1) >= 0;
    }

    /**
     * @param array<string, mixed> $release
     * @return int|null seconds past its schedule, negative before it, null without one
     */
    private static function secondsLate(array $release, \DateTimeImmutable $now): ?int
    {
        $scheduledAt = $release['scheduledAt'] ?? null;
        if (!is_string($scheduledAt) || $scheduledAt === '') {
            return null;
        }

        return $now->getTimestamp() - (new \DateTimeImmutable($scheduledAt))->getTimestamp();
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
