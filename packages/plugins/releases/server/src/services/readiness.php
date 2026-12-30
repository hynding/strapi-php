<?php

declare(strict_types=1);

namespace Strapi\Plugin\Releases\Services;

use Doctrine\DBAL\Exception\RetryableException;
use Strapi\Core\Strapi;
use Strapi\Plugin\Releases\Constants;
use Strapi\Plugin\Releases\Utils\DryRunRollback;
use Strapi\Utils\Errors\ValidationError;

/**
 * Whether each entry of a release would go through: every publish entry is actually published, one
 * after the other inside one savepoint that is then rolled back, so the check is exactly the one
 * publishing makes (field validation, required relations, unique values, including two entries of
 * the same release clashing with each other). Unpublish entries are always ready.
 *
 * @phpstan-type Check array{isReady: bool, reason: string|null, detail: string|null}
 */
final class Readiness
{
    public function __construct(private readonly Strapi $strapi)
    {
    }

    /**
     * @param list<array<string, mixed>> $entries release entry rows
     * @return array<array-key, Check> keyed by entry id
     */
    public function check(array $entries): array
    {
        $checks = [];
        // a savepoint, not the transaction alone: the caller may be in one that goes on to commit
        $this->strapi->db()->transaction(function () use ($entries, &$checks): void {
            try {
                $this->strapi->db()->savepoint(function () use ($entries, &$checks): void {
                    foreach ($entries as $entry) {
                        $checks[$entry['id']] = $entry['action'] === Constants::ACTION_UNPUBLISH
                            ? self::ready()
                            : $this->attempt($entry);
                    }
                    throw new DryRunRollback();
                });
            } catch (DryRunRollback) {
            }
        });

        return $checks;
    }

    /**
     * Applies one entry in a savepoint: a failure undoes only that entry.
     *
     * @param array<string, mixed> $entry
     * @return Check
     */
    public function attempt(array $entry): array
    {
        try {
            $this->strapi->db()->savepoint(fn (): string => $this->apply($entry));

            return self::ready();
        } catch (RetryableException $conflict) {
            // the database may have ended the transaction: nothing after this would be undone
            throw $conflict;
        } catch (ValidationError $error) {
            return ['isReady' => false, 'reason' => Constants::REASON_VALIDATION_ERROR, 'detail' => self::describe($error)];
        } catch (\Throwable $error) {
            return ['isReady' => false, 'reason' => Constants::REASON_ERROR, 'detail' => $error->getMessage()];
        }
    }

    /**
     * Publishes or unpublishes the entry's document in its locale, through the Document Service so
     * lifecycles, events and webhooks behave as a manual publish.
     *
     * @param array<string, mixed> $entry
     * @return string `published` or `unpublished`
     */
    public function apply(array $entry): string
    {
        $uid = (string) $entry['contentType'];
        $contentType = $this->strapi->contentTypes()[$uid] ?? null;
        if ($contentType === null) {
            throw new ValidationError("The content type {$uid} no longer exists");
        }
        if (!\Strapi\Utils\ContentTypes::hasDraftAndPublish($contentType)) {
            throw new ValidationError("The content type {$uid} no longer uses Draft & Publish");
        }
        $params = ['documentId' => (string) $entry['entryDocumentId']];
        if (is_string($entry['locale'] ?? null) && $entry['locale'] !== '') {
            $params['locale'] = $entry['locale'];
        }
        $documents = $this->strapi->documents($uid);
        if ($documents->findOne($params) === null) {
            throw new ValidationError('The entry no longer exists');
        }
        if ($entry['action'] === Constants::ACTION_UNPUBLISH) {
            $documents->unpublish($params);

            return 'unpublished';
        }
        $documents->publish($params);

        return 'published';
    }

    /** @return Check */
    private static function ready(): array
    {
        return ['isReady' => true, 'reason' => null, 'detail' => null];
    }

    public static function describe(ValidationError $error): string
    {
        $errors = $error->details['errors'] ?? null;
        if (!is_array($errors) || $errors === []) {
            return $error->getMessage();
        }

        return implode('; ', array_map(static function (mixed $item): string {
            $path = is_array($item) && is_array($item['path'] ?? null) ? implode('.', $item['path']) : '';
            $message = is_array($item) && is_string($item['message'] ?? null) ? $item['message'] : '';

            return $path === '' ? $message : "{$path}: {$message}";
        }, $errors));
    }
}
