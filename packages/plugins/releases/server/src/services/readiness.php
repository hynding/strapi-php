<?php

declare(strict_types=1);

namespace Strapi\Plugin\Releases\Services;

use Doctrine\DBAL\Exception as DatabaseException;
use Strapi\Core\Services\DocumentService\Transform\Data;
use Strapi\Core\Services\DocumentService\Utils\Populate;
use Strapi\Core\Strapi;
use Strapi\Plugin\Releases\Constants;
use Strapi\Types\Schema\Schema;
use Strapi\Utils\ContentTypes;
use Strapi\Utils\Errors\ValidationError;

/**
 * Whether each entry of a release would go through: every publish entry's draft is put through the
 * validation that publishing runs (required fields, lengths, relations, values already taken by
 * another published entry). Nothing is written, so a project's own save hooks (database
 * lifecycles, document middlewares) do not run. What only publishing can find is left to it: two
 * entries of the release sharing a unique value, or a hook that refuses. Unpublish entries are
 * always ready.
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
        foreach ($entries as $entry) {
            $checks[$entry['id']] = $entry['action'] === Constants::ACTION_UNPUBLISH ? self::ready() : $this->checkPublish($entry);
        }

        return $checks;
    }

    /**
     * @param array<string, mixed> $entry
     * @return Check
     */
    private function checkPublish(array $entry): array
    {
        try {
            $this->validate($entry);

            return self::ready();
        } catch (DatabaseException $error) {
            // the database's trouble, not the entry's
            throw $error;
        } catch (ValidationError $error) {
            return ['isReady' => false, 'reason' => Constants::REASON_VALIDATION_ERROR, 'detail' => self::describe($error)];
        } catch (\Throwable $error) {
            return ['isReady' => false, 'reason' => Constants::REASON_ERROR, 'detail' => $error->getMessage()];
        }
    }

    /**
     * Validates the draft as `Entries::publish()` and `Entries::create()` do in the Document Service.
     * Publishing first deletes the version that is out now; here it is still there, so it is passed
     * as the entity the unique checks leave out.
     *
     * @param array<string, mixed> $entry
     */
    private function validate(array $entry): void
    {
        $contentType = $this->contentType($entry);
        $uid = (string) $entry['contentType'];
        $where = ['documentId' => (string) $entry['entryDocumentId'], ...self::locale($entry)];
        $rows = $this->strapi->db()->query($uid);
        $draft = $rows->findOne([
            'where' => [...$where, 'publishedAt' => null],
            'populate' => Populate::getDeepPopulate($this->strapi, $uid, ['relationalFields' => ['documentId', 'locale']]),
        ]);
        if ($draft === null) {
            throw new ValidationError('The entry no longer exists');
        }
        $published = $rows->findOne(['where' => [...$where, 'publishedAt' => ['$notNull' => true]], 'select' => ['id']]);

        $locale = $draft['locale'] ?? null;
        unset($draft['id']);
        $draft['publishedAt'] = (new \DateTimeImmutable())->format('Y-m-d\TH:i:s.v\Z');
        $data = Data::transformData($this->strapi, $draft, [
            'uid' => $uid,
            'locale' => $locale,
            'status' => 'published',
            'allowMissingId' => true,
            'useRequestCache' => false,
        ]);
        $this->strapi->entityValidator()->validateEntityCreation($contentType, $data, [
            'isDraft' => false,
            'locale' => $locale,
            'strictRelations' => $this->strapi->config()->get('api.documents.strictRelations') === true,
        ], $published);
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
        $this->contentType($entry);
        $params = ['documentId' => (string) $entry['entryDocumentId'], ...self::locale($entry)];
        $documents = $this->strapi->documents((string) $entry['contentType']);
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

    /** @param array<string, mixed> $entry */
    private function contentType(array $entry): Schema
    {
        $uid = (string) $entry['contentType'];
        $contentType = $this->strapi->contentTypes()[$uid] ?? null;
        if ($contentType === null) {
            throw new ValidationError("The content type {$uid} no longer exists");
        }
        if (!ContentTypes::hasDraftAndPublish($contentType)) {
            throw new ValidationError("The content type {$uid} no longer uses Draft & Publish");
        }

        return $contentType;
    }

    /**
     * @param array<string, mixed> $entry
     * @return array{locale?: string}
     */
    private static function locale(array $entry): array
    {
        $locale = $entry['locale'] ?? null;

        return is_string($locale) && $locale !== '' ? ['locale' => $locale] : [];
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
