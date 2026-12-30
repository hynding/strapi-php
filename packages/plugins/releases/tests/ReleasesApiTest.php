<?php

declare(strict_types=1);

namespace Strapi\Plugin\Releases\Tests;

require_once __DIR__ . '/ReleasesTestApp.php';

use PHPUnit\Framework\TestCase;
use Strapi\Core\Strapi;

/** The `/releases` admin API: releases, entries, readiness, settings and who may do what. */
final class ReleasesApiTest extends TestCase
{
    private static ?Strapi $strapi = null;

    private static string $token = '';

    /** @var list<string> */
    private static array $events = [];

    public static function setUpBeforeClass(): void
    {
        self::$strapi = ReleasesTestApp::boot();
        self::$token = ReleasesTestApp::admin(self::$strapi, 'releases-admin@strapi.io')['token'];
        foreach (['entry.publish', 'entry.unpublish'] as $event) {
            self::$strapi->eventHub()->on($event, static function () use ($event): void {
                self::$events[] = $event;
            });
        }
    }

    public static function tearDownAfterClass(): void
    {
        self::$strapi?->destroy();
        self::$strapi = null;
    }

    protected function setUp(): void
    {
        self::$events = [];
    }

    private static function strapi(): Strapi
    {
        return self::$strapi ?? throw new \LogicException('not booted');
    }

    /**
     * @param array<string, mixed>|null $json
     * @return array{0: int, 1: array<string, mixed>}
     */
    private static function call(string $method, string $uri, ?array $json = null, ?string $token = null): array
    {
        return ReleasesTestApp::call(self::strapi(), $token ?? self::$token, $method, $uri, $json);
    }

    /** @param array<string, mixed> $data */
    private static function article(array $data, string $locale = 'en'): string
    {
        return (string) self::strapi()->documents('api::article.article')->create(['data' => $data, 'locale' => $locale])['documentId'];
    }

    private static function publishedTag(string $name): string
    {
        $documentId = (string) self::strapi()->documents('api::tag.tag')->create(['data' => ['name' => $name]])['documentId'];
        self::strapi()->documents('api::tag.tag')->publish(['documentId' => $documentId]);

        return $documentId;
    }

    /** @param array<string, mixed> $body @return array<string, mixed> */
    private static function release(array $body = ['name' => 'Winter launch']): array
    {
        [$status, $json] = self::call('POST', '/releases', $body);
        self::assertSame(201, $status, json_encode($json) ?: '');

        return $json['data'];
    }

    private static function isPublished(string $uid, string $documentId, ?string $locale = null): bool
    {
        return self::strapi()->documents($uid)->findOne([
            'documentId' => $documentId,
            'status' => 'published',
            ...($locale === null ? [] : ['locale' => $locale]),
        ]) !== null;
    }

    public function testCreateAndReadARelease(): void
    {
        $release = self::release(['name' => '  Spring sale  ', 'mode' => 'allow-partial']);

        self::assertSame('Spring sale', $release['name']);
        self::assertSame('allow-partial', $release['mode']);
        self::assertSame('empty', $release['status']);
        self::assertNull($release['scheduledAt']);
        self::assertNull($release['timezone']);
        self::assertSame(['total' => 0, 'ready' => 0, 'published' => null, 'unpublished' => null, 'skipped' => null], $release['entries']);

        [$status, $json] = self::call('GET', "/releases/{$release['id']}");
        self::assertSame(200, $status);
        self::assertSame($release['name'], $json['data']['name']);

        [$status] = self::call('GET', '/releases/999999');
        self::assertSame(404, $status);
    }

    public function testCreateValidatesItsFieldsWithLocatedErrors(): void
    {
        foreach ([
            [['name' => ''], 'name', 'name is a required field'],
            [['name' => 'x', 'mode' => 'sometimes'], 'mode', 'mode must be one of: all-required, allow-partial'],
            [['name' => 'x', 'timezone' => 'Mars/Olympus'], 'timezone', 'timezone must be an IANA time zone, such as Europe/Paris'],
            [['name' => 'x', 'timezone' => 'localtime'], 'timezone', 'timezone must be an IANA time zone, such as Europe/Paris'],
            [['name' => 'x', 'scheduledAt' => 'tomorrow'], 'scheduledAt', 'scheduledAt must be a date and time, such as 2026-12-24T09:00:00.000Z'],
            [['name' => 'x', 'scheduledAt' => '2020-01-01T00:00:00.000Z'], 'scheduledAt', 'scheduledAt must be in the future'],
        ] as [$body, $path, $message]) {
            [$status, $json] = self::call('POST', '/releases', $body);
            self::assertSame(400, $status, $path);
            self::assertSame('ValidationError', $json['error']['name']);
            self::assertSame($message, $json['error']['message']);
            self::assertSame([$path], $json['error']['details']['errors'][0]['path']);
        }
    }

    public function testAScheduleTakesItsTimezoneOrTheDefaultOne(): void
    {
        $at = (new \DateTimeImmutable('+2 days'))->format('Y-m-d\TH:i:sP');
        $utc = (new \DateTimeImmutable($at))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z');

        $release = self::release(['name' => 'Scheduled', 'scheduledAt' => $at, 'timezone' => 'Europe/Paris']);
        self::assertSame($utc, $release['scheduledAt']);
        self::assertSame('Europe/Paris', $release['timezone']);

        // browsers still report some zones by their older name
        foreach (['Asia/Calcutta', 'Europe/Kiev', 'America/Buenos_Aires', 'Asia/Saigon'] as $timezone) {
            self::assertSame($timezone, self::release(['name' => 'Older zone name', 'scheduledAt' => $at, 'timezone' => $timezone])['timezone']);
        }

        self::assertSame(200, self::call('PUT', '/releases/settings', ['defaultTimezone' => 'America/New_York'])[0]);
        self::assertSame('America/New_York', self::release(['name' => 'Default zone', 'scheduledAt' => $at])['timezone']);
        self::assertSame(['defaultTimezone' => 'America/New_York'], self::call('GET', '/releases/settings')[1]['data']);

        [$status, $json] = self::call('PUT', '/releases/settings', ['defaultTimezone' => 'Nowhere']);
        self::assertSame(400, $status);
        self::assertSame(['defaultTimezone'], $json['error']['details']['errors'][0]['path']);
        self::call('PUT', '/releases/settings', ['defaultTimezone' => null]);
    }

    public function testEntriesDecideTheStatusAndNothingIsPublishedWhileChecking(): void
    {
        $release = self::release(['name' => 'Readiness']);
        $complete = self::article(['title' => 'Ready to go']);
        $incomplete = self::article(['authorName' => 'No title yet']);
        $tag = self::publishedTag('retiring');

        [$status, $json] = self::call('POST', "/releases/{$release['id']}/entries", [
            'contentType' => 'api::article.article', 'entryDocumentId' => $complete, 'locale' => 'en', 'action' => 'publish',
        ]);
        self::assertSame(201, $status, json_encode($json) ?: '');
        self::assertTrue($json['data']['isReady']);
        self::assertSame(['title' => 'Ready to go', 'status' => 'draft', 'deleted' => false], $json['data']['document']);
        self::assertSame('ready', self::call('GET', "/releases/{$release['id']}")[1]['data']['status']);

        [$status, $json] = self::call('POST', "/releases/{$release['id']}/entries", ['entries' => [
            ['contentType' => 'api::article.article', 'entryDocumentId' => $incomplete, 'locale' => 'en', 'action' => 'publish'],
            ['contentType' => 'api::tag.tag', 'entryDocumentId' => $tag, 'action' => 'unpublish'],
        ]]);
        self::assertSame(201, $status, json_encode($json) ?: '');
        self::assertCount(2, $json['data']);
        self::assertFalse($json['data'][0]['isReady']);
        self::assertSame('validation-error', $json['data'][0]['reason']);
        self::assertStringContainsString('title', (string) $json['data'][0]['detail']);
        self::assertTrue($json['data'][1]['isReady'], 'unpublish entries are always ready');
        self::assertNull($json['data'][1]['locale'], 'a type without i18n has no locale');

        $read = self::call('GET', "/releases/{$release['id']}")[1]['data'];
        self::assertSame('blocked', $read['status'], 'all required: one entry not ready blocks the release');
        self::assertSame(3, $read['entries']['total']);
        self::assertSame(2, $read['entries']['ready']);

        self::call('PUT', "/releases/{$release['id']}", ['name' => 'Readiness', 'mode' => 'allow-partial']);
        self::assertSame('ready', self::call('GET', "/releases/{$release['id']}")[1]['data']['status'], 'allow partial: one ready entry is enough');

        self::assertFalse(self::isPublished('api::article.article', $complete, 'en'), 'checking readiness published nothing');
        self::assertTrue(self::isPublished('api::tag.tag', $tag), 'checking readiness unpublished nothing');
        self::assertSame(['entry.publish'], self::$events, 'only the tag publish made by this test emitted an event');
    }

    public function testRefreshSeesADraftFixedSinceAndActionsCanChange(): void
    {
        $release = self::release(['name' => 'Fix and refresh']);
        $documentId = self::article(['authorName' => 'Untitled']);
        $entry = self::call('POST', "/releases/{$release['id']}/entries", [
            'contentType' => 'api::article.article', 'entryDocumentId' => $documentId, 'locale' => 'en', 'action' => 'publish',
        ])[1]['data'];
        self::assertSame('blocked', self::call('GET', "/releases/{$release['id']}")[1]['data']['status']);

        self::strapi()->documents('api::article.article')->update(['documentId' => $documentId, 'locale' => 'en', 'data' => ['title' => 'Now titled']]);
        self::assertSame('blocked', self::call('GET', "/releases/{$release['id']}")[1]['data']['status'], 'a status is only checked again on refresh');
        [$status, $json] = self::call('POST', "/releases/{$release['id']}/refresh");
        self::assertSame(200, $status);
        self::assertSame('ready', $json['data']['status']);

        [$status, $json] = self::call('PUT', "/releases/{$release['id']}/entries/{$entry['id']}", ['action' => 'unpublish']);
        self::assertSame(200, $status);
        self::assertSame('unpublish', $json['data']['action']);
        self::assertSame(400, self::call('PUT', "/releases/{$release['id']}/entries/{$entry['id']}", ['action' => 'archive'])[0]);

        [$status, $json] = self::call('GET', "/releases/entries?contentType=api::article.article&entryDocumentId={$documentId}&locale=en");
        self::assertSame(200, $status);
        self::assertSame([$release['id']], array_map(static fn (array $item): mixed => $item['release']['id'], $json['data']));
        self::assertSame($entry['id'], $json['data'][0]['entry']['id']);

        self::assertSame(200, self::call('DELETE', "/releases/{$release['id']}/entries/{$entry['id']}")[0]);
        self::assertSame('empty', self::call('GET', "/releases/{$release['id']}")[1]['data']['status']);
        self::assertSame(404, self::call('DELETE', "/releases/{$release['id']}/entries/{$entry['id']}")[0]);
    }

    public function testEntriesAreRefusedWhenTheyCannotBeReleased(): void
    {
        $release = self::release(['name' => 'Refusals']);
        $article = self::article(['title' => 'Once only']);
        $url = "/releases/{$release['id']}/entries";
        self::call('POST', $url, ['contentType' => 'api::article.article', 'entryDocumentId' => $article, 'locale' => 'en', 'action' => 'publish']);
        $country = (string) self::strapi()->documents('api::country.country')->create(['data' => ['name' => 'France', 'code' => 'FR'], 'locale' => 'en'])['documentId'];

        foreach ([
            [['contentType' => 'api::article.article', 'entryDocumentId' => $article, 'locale' => 'en', 'action' => 'unpublish'], 400, 'This entry is already in the release'],
            [['contentType' => 'api::country.country', 'entryDocumentId' => $country, 'locale' => 'en', 'action' => 'publish'], 400, 'api::country.country does not use Draft & Publish, which releases need'],
            [['contentType' => 'api::article.article', 'entryDocumentId' => $article, 'action' => 'publish'], 400, 'api::article.article is localized: locale is a required field'],
            [['contentType' => 'api::nope.nope', 'entryDocumentId' => $article, 'action' => 'publish'], 400, 'api::nope.nope is not a content type'],
            [['contentType' => 'api::article.article', 'entryDocumentId' => 'missing', 'locale' => 'en', 'action' => 'publish'], 404, 'No api::article.article document missing in locale en'],
            [['contentType' => 'api::article.article', 'entryDocumentId' => $article, 'locale' => 'en'], 400, 'action must be one of: publish, unpublish'],
        ] as [$body, $expected, $message]) {
            [$status, $json] = self::call('POST', $url, $body);
            self::assertSame($expected, $status, $message);
            self::assertSame($message, $json['error']['message']);
        }
        self::assertSame(1, self::call('GET', "/releases/{$release['id']}")[1]['data']['entries']['total']);
    }

    public function testAReleasedReleaseIsLockedAndAPublishedOneIsKept(): void
    {
        $release = self::release(['name' => 'Already out']);
        self::strapi()->db()->query('plugin::releases.release')->update(['where' => ['id' => $release['id']], 'data' => ['status' => 'done']]);
        $tag = self::publishedTag('locked');

        [$status, $json] = self::call('PUT', "/releases/{$release['id']}", ['name' => 'Renamed']);
        self::assertSame(400, $status);
        self::assertSame('A release that was published or failed cannot be edited', $json['error']['message']);
        self::assertSame(400, self::call('POST', "/releases/{$release['id']}/entries", ['contentType' => 'api::tag.tag', 'entryDocumentId' => $tag, 'action' => 'unpublish'])[0]);
        self::assertSame(400, self::call('POST', "/releases/{$release['id']}/refresh")[0]);
        [$status, $json] = self::call('DELETE', "/releases/{$release['id']}");
        self::assertSame(400, $status);
        self::assertSame('A published release cannot be deleted', $json['error']['message']);

        self::strapi()->db()->query('plugin::releases.release')->update(['where' => ['id' => $release['id']], 'data' => ['status' => 'failed']]);
        self::assertSame(200, self::call('DELETE', "/releases/{$release['id']}")[0], 'a failed release can be deleted');
    }

    public function testDeletingAReleaseKeepsItsDocuments(): void
    {
        $release = self::release(['name' => 'Short lived']);
        $tag = self::publishedTag('stays');
        self::call('POST', "/releases/{$release['id']}/entries", ['contentType' => 'api::tag.tag', 'entryDocumentId' => $tag, 'action' => 'unpublish']);

        self::assertSame(200, self::call('DELETE', "/releases/{$release['id']}")[0]);
        self::assertSame(404, self::call('GET', "/releases/{$release['id']}")[0]);
        self::assertSame(0, self::strapi()->db()->query('plugin::releases.release-entry')->count(['where' => ['entryDocumentId' => $tag]]));
        self::assertTrue(self::isPublished('api::tag.tag', $tag));
    }

    public function testTheListFiltersSortsAndPages(): void
    {
        foreach (self::strapi()->db()->query('plugin::releases.release')->findMany() as $old) {
            self::strapi()->db()->query('plugin::releases.release')->delete(['where' => ['id' => $old['id']]]);
        }
        $alpha = self::release(['name' => 'Alpha']);
        $beta = self::release(['name' => 'Beta', 'mode' => 'allow-partial']);
        $gamma = self::release(['name' => 'Gamma']);
        self::strapi()->db()->query('plugin::releases.release')->update(['where' => ['id' => $gamma['id']], 'data' => ['status' => 'done', 'releasedAt' => '2026-01-02T03:04:05.000Z']]);

        $names = static fn (array $json): array => array_column($json['data'], 'name');
        self::assertSame(['Alpha', 'Beta', 'Gamma'], $names(self::call('GET', '/releases?sort=name:asc')[1]));
        self::assertSame(['Gamma', 'Beta', 'Alpha'], $names(self::call('GET', '/releases?sort=name:desc')[1]));
        self::assertSame(['Alpha', 'Beta'], $names(self::call('GET', '/releases?status=pending&sort=name:asc')[1]));
        self::assertSame(['Gamma'], $names(self::call('GET', '/releases?status=released')[1]));
        self::assertSame(['Beta'], $names(self::call('GET', '/releases?mode=allow-partial')[1]));
        self::assertSame(['Gamma'], $names(self::call('GET', '/releases?releasedFrom=2026-01-01T00:00:00.000Z&releasedTo=2026-01-03T00:00:00.000Z')[1]));

        [, $json] = self::call('GET', '/releases?sort=name:asc&page=2&pageSize=2');
        self::assertSame(['Gamma'], $names($json));
        self::assertSame(['page' => 2, 'pageSize' => 2, 'pageCount' => 2, 'total' => 3], $json['meta']['pagination']);
        self::assertNotNull($alpha['id']);
        self::assertNotNull($beta['id']);
    }

    public function testWhoMayDoWhat(): void
    {
        $strapi = self::strapi();
        $release = self::release(['name' => 'Guarded']);
        $article = self::article(['title' => 'Guarded article']);
        $entry = ['contentType' => 'api::article.article', 'entryDocumentId' => $article, 'locale' => 'en', 'action' => 'publish'];

        $editor = ReleasesTestApp::admin($strapi, 'releases-editor@strapi.io', 'strapi-editor')['token'];
        foreach ([['GET', '/releases'], ['POST', '/releases'], ['GET', '/releases/settings'], ['DELETE', "/releases/{$release['id']}"]] as [$method, $path]) {
            self::assertSame(403, self::call($method, $path, $method === 'POST' ? ['name' => 'x'] : null, $editor)[0], "{$method} {$path} needs a releases permission");
        }
        self::assertSame(401, ReleasesTestApp::call($strapi, 'not-a-token', 'GET', '/releases')[0]);

        $readOnly = ReleasesTestApp::admin($strapi, 'releases-reader@strapi.io', ReleasesTestApp::role($strapi, 'releases-reader', ['plugin::releases.read']))['token'];
        self::assertSame(200, self::call('GET', '/releases', null, $readOnly)[0]);
        self::assertSame(403, self::call('POST', "/releases/{$release['id']}/entries", $entry, $readOnly)[0]);
        self::assertSame(403, self::call('PUT', "/releases/{$release['id']}", ['name' => 'x'], $readOnly)[0]);

        $releaseManager = ReleasesTestApp::admin($strapi, 'releases-manager@strapi.io', ReleasesTestApp::role($strapi, 'releases-manager', [
            'plugin::releases.read', 'plugin::releases.update',
        ]))['token'];
        [$status, $json] = self::call('POST', "/releases/{$release['id']}/entries", $entry, $releaseManager);
        self::assertSame(403, $status, 'adding an entry also needs the Content Manager publish permission on its type');
        self::assertSame('ForbiddenError', $json['error']['name']);

        $publisher = ReleasesTestApp::admin($strapi, 'releases-publisher@strapi.io', ReleasesTestApp::role($strapi, 'releases-publisher', [
            'plugin::releases.read', 'plugin::releases.update',
            ['action' => 'plugin::content-manager.explorer.publish', 'subject' => 'api::article.article', 'properties' => ['locales' => ['en']]],
        ]))['token'];
        self::assertSame(201, self::call('POST', "/releases/{$release['id']}/entries", $entry, $publisher)[0]);
        if ($strapi->db()->query('plugin::i18n.locale')->findOne(['where' => ['code' => 'fr']]) === null) {
            $strapi->db()->query('plugin::i18n.locale')->create(['data' => ['code' => 'fr', 'name' => 'French (fr)']]);
        }
        $french = self::article(['title' => 'Article français'], 'fr');
        self::assertSame(403, self::call('POST', "/releases/{$release['id']}/entries", [...$entry, 'entryDocumentId' => $french, 'locale' => 'fr'], $publisher)[0], 'a locale the role cannot publish');
    }
}
