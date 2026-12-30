<?php

declare(strict_types=1);

namespace Strapi\Plugin\Releases\Tests;

require_once __DIR__ . '/ReleasesTestApp.php';

use Doctrine\DBAL\Driver\Exception as DriverException;
use Doctrine\DBAL\Exception\DeadlockException;
use PHPUnit\Framework\TestCase;
use Strapi\Core\Strapi;
use Strapi\Database\Lifecycles\Event;
use Strapi\Plugin\Releases\Utils\Utils;

/** Publishing a release, now or on its schedule, in both modes, and the `releases.publish` event. */
final class PublishingTest extends TestCase
{
    private static ?Strapi $strapi = null;

    private static string $token = '';

    /** @var list<array{0: string, 1: mixed}> */
    private static array $events = [];

    public static function setUpBeforeClass(): void
    {
        self::$strapi = ReleasesTestApp::boot();
        self::$token = ReleasesTestApp::admin(self::$strapi, 'releases-publishing@strapi.io')['token'];
        foreach (['entry.publish', 'entry.unpublish', 'releases.publish'] as $event) {
            self::$strapi->eventHub()->on($event, static function (mixed $payload = null) use ($event): void {
                self::$events[] = [$event, $payload];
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
    private static function article(array $data): string
    {
        return (string) self::strapi()->documents('api::article.article')->create(['data' => $data, 'locale' => 'en'])['documentId'];
    }

    private static function publishedTag(string $name): string
    {
        $documentId = (string) self::strapi()->documents('api::tag.tag')->create(['data' => ['name' => $name]])['documentId'];
        self::strapi()->documents('api::tag.tag')->publish(['documentId' => $documentId]);

        return $documentId;
    }

    /**
     * @param list<array{0: string, 1: string, 2: string}> $entries [uid, documentId, action]
     * @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    private static function releaseWith(array $entries, array $fields = []): array
    {
        [$status, $json] = self::call('POST', '/releases', ['name' => 'Release', ...$fields]);
        self::assertSame(201, $status, json_encode($json) ?: '');
        $release = $json['data'];
        foreach ($entries as [$uid, $documentId, $action]) {
            [$status, $json] = self::call('POST', "/releases/{$release['id']}/entries", [
                'contentType' => $uid, 'entryDocumentId' => $documentId, 'action' => $action,
                ...($uid === 'api::article.article' ? ['locale' => 'en'] : []),
            ]);
            self::assertSame(201, $status, json_encode($json) ?: '');
        }
        self::$events = [];

        return self::call('GET', "/releases/{$release['id']}")[1]['data'];
    }

    private static function isPublished(string $uid, string $documentId): bool
    {
        return self::strapi()->documents($uid)->findOne([
            'documentId' => $documentId,
            'status' => 'published',
            ...($uid === 'api::article.article' ? ['locale' => 'en'] : []),
        ]) !== null;
    }

    /** @return list<array<string, mixed>> */
    private static function entries(int|string $releaseId): array
    {
        return self::call('GET', "/releases/{$releaseId}/entries")[1]['data'];
    }

    /** @return list<string> */
    private static function eventNames(): array
    {
        return array_column(self::$events, 0);
    }

    /** @param int|string $releaseId */
    private static function schedule(int|string $releaseId, string $relative): void
    {
        self::strapi()->db()->query('plugin::releases.release')->update([
            'where' => ['id' => $releaseId],
            'data' => ['scheduledAt' => (new \DateTimeImmutable($relative))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z'), 'timezone' => 'UTC'],
        ]);
    }

    public function testPublishingAReadyReleaseAppliesEveryEntryAndAnnouncesIt(): void
    {
        $article = self::article(['title' => 'Launch day']);
        $tag = self::publishedTag('old news');
        $release = self::releaseWith([['api::article.article', $article, 'publish'], ['api::tag.tag', $tag, 'unpublish']]);

        [$status, $json] = self::call('POST', "/releases/{$release['id']}/publish");
        self::assertSame(200, $status, json_encode($json) ?: '');
        self::assertSame('done', $json['data']['status']);
        self::assertNotNull($json['data']['releasedAt']);
        self::assertSame(['total' => 2, 'ready' => 2, 'published' => 1, 'unpublished' => 1, 'skipped' => 0], $json['data']['entries']);
        self::assertTrue(self::isPublished('api::article.article', $article));
        self::assertFalse(self::isPublished('api::tag.tag', $tag));
        self::assertSame(['published', 'unpublished'], array_column(self::entries($release['id']), 'outcome'));

        self::assertSame(['entry.publish', 'entry.unpublish', 'releases.publish'], self::eventNames());
        $announced = self::$events[2][1];
        self::assertSame('admin', $announced['origin']);
        self::assertSame('done', $announced['release']['status']);
        self::assertSame(1, $announced['release']['entries']['published']);

        [$status, $json] = self::call('POST', "/releases/{$release['id']}/publish");
        self::assertSame(400, $status);
        self::assertSame('A release that was published or failed cannot be published', $json['error']['message']);
    }

    public function testAReleaseThatWouldPublishNothingIsRefused(): void
    {
        $untitled = self::article(['authorName' => 'no title']);
        $titled = self::article(['title' => 'Fine']);
        $release = self::releaseWith([['api::article.article', $titled, 'publish'], ['api::article.article', $untitled, 'publish']]);
        self::assertSame('blocked', $release['status']);

        [$status, $json] = self::call('POST', "/releases/{$release['id']}/publish");
        self::assertSame(400, $status);
        self::assertSame('This release is not ready to be published: check its entries, then refresh', $json['error']['message']);
        self::assertFalse(self::isPublished('api::article.article', $titled), 'all required: nothing is published');
        self::assertSame([], self::eventNames());
        $read = self::call('GET', "/releases/{$release['id']}")[1]['data'];
        self::assertSame('blocked', $read['status']);
        self::assertNull($read['releasedAt']);

        $empty = self::releaseWith([]);
        [$status, $json] = self::call('POST', "/releases/{$empty['id']}/publish");
        self::assertSame(400, $status);
        self::assertSame('A release without entries cannot be published', $json['error']['message']);
    }

    public function testAllowPartialSkipsWhatFailsAndSkippedEntriesMakeANewRelease(): void
    {
        $titled = self::article(['title' => 'Goes out']);
        $untitled = self::article(['authorName' => 'stays behind']);
        $release = self::releaseWith(
            [['api::article.article', $titled, 'publish'], ['api::article.article', $untitled, 'publish']],
            ['name' => 'Partial', 'mode' => 'allow-partial'],
        );
        self::assertSame('ready', $release['status']);

        [$status, $json] = self::call('POST', "/releases/{$release['id']}/publish");
        self::assertSame(200, $status, json_encode($json) ?: '');
        self::assertSame('partial', $json['data']['status']);
        self::assertSame(['published' => 1, 'unpublished' => 0, 'skipped' => 1], array_intersect_key($json['data']['entries'], ['published' => 0, 'unpublished' => 0, 'skipped' => 0]));
        self::assertTrue(self::isPublished('api::article.article', $titled));
        self::assertFalse(self::isPublished('api::article.article', $untitled));
        $entries = self::entries($release['id']);
        self::assertSame(['published', 'skipped'], array_column($entries, 'outcome'));
        self::assertSame('validation-error', $entries[1]['reason']);
        self::assertSame(['entry.publish', 'releases.publish'], self::eventNames(), 'the skipped entry announced nothing');

        [$status, $json] = self::call('POST', "/releases/{$release['id']}/skipped-release");
        self::assertSame(201, $status, json_encode($json) ?: '');
        self::assertSame('Partial - skipped entries', $json['data']['name']);
        self::assertSame('allow-partial', $json['data']['mode']);
        self::assertSame('blocked', $json['data']['status']);
        self::assertSame([$untitled], array_column(self::entries($json['data']['id']), 'entryDocumentId'));
        self::assertSame('partial', self::call('GET', "/releases/{$release['id']}")[1]['data']['status'], 'the original is unchanged');

        $pending = self::releaseWith([]);
        self::assertSame(400, self::call('POST', "/releases/{$pending['id']}/skipped-release")[0], 'only a partial or failed release has skipped entries');
    }

    public function testTheSchedulerPublishesDueReleasesOnceAndFailsAllRequiredOnes(): void
    {
        $ready = self::article(['title' => 'On schedule']);
        $due = self::releaseWith([['api::article.article', $ready, 'publish']], ['name' => 'Due']);
        self::schedule($due['id'], '-1 minute');
        $later = self::releaseWith([['api::article.article', self::article(['title' => 'Later']), 'publish']], ['name' => 'Later']);
        self::schedule($later['id'], '+1 hour');

        $titled = self::article(['title' => 'Would go']);
        $untitled = self::article(['authorName' => 'never titled']);
        $blocked = self::releaseWith([['api::article.article', $titled, 'publish'], ['api::article.article', $untitled, 'publish']], ['name' => 'Blocked']);
        self::schedule($blocked['id'], '-2 minutes');

        $handled = Utils::publisher(self::strapi())->publishDue(new \DateTimeImmutable());
        self::assertEqualsCanonicalizing([$due['id'], $blocked['id']], $handled);
        self::assertSame([], Utils::publisher(self::strapi())->publishDue(new \DateTimeImmutable()), 'a release is published once');

        self::assertSame('done', self::call('GET', "/releases/{$due['id']}")[1]['data']['status']);
        self::assertTrue(self::isPublished('api::article.article', $ready));
        self::assertSame('ready', self::call('GET', "/releases/{$later['id']}")[1]['data']['status']);

        $failed = self::call('GET', "/releases/{$blocked['id']}")[1]['data'];
        self::assertSame('failed', $failed['status']);
        self::assertFalse(self::isPublished('api::article.article', $titled), 'all required: one failure cancels everything');
        self::assertSame(['waiting', 'validation-error'], array_column(self::entries($blocked['id']), 'reason'));
        $announced = array_values(array_filter(self::$events, static fn (array $event): bool => $event[0] === 'releases.publish'));
        self::assertSame(['failed', 'done'], array_map(static fn (array $event): string => $event[1]['release']['status'], $announced), 'earliest schedule first');
        self::assertSame(['scheduler', 'scheduler'], array_map(static fn (array $event): string => $event[1]['origin'], $announced));
    }

    public function testAScheduleMissedByMoreThanFiveMinutesFails(): void
    {
        $article = self::article(['title' => 'Missed']);
        $missed = self::releaseWith([['api::article.article', $article, 'publish']], ['name' => 'Missed']);
        self::schedule($missed['id'], '-10 minutes');
        $emptyMissed = self::releaseWith([], ['name' => 'Empty and missed']);
        self::schedule($emptyMissed['id'], '-10 minutes');

        Utils::publisher(self::strapi())->publishDue(new \DateTimeImmutable());

        self::assertSame('failed', self::call('GET', "/releases/{$missed['id']}")[1]['data']['status']);
        self::assertSame(['server-unavailable'], array_column(self::entries($missed['id']), 'reason'));
        self::assertFalse(self::isPublished('api::article.article', $article));
        self::assertSame('done', self::call('GET', "/releases/{$emptyMissed['id']}")[1]['data']['status'], 'an empty release ends done');

        $late = self::releaseWith([['api::article.article', self::article(['title' => 'Too late by hand']), 'publish']], ['name' => 'Late by hand']);
        self::schedule($late['id'], '-6 minutes');
        [$status, $json] = self::call('POST', "/releases/{$late['id']}/publish");
        self::assertSame(200, $status);
        self::assertSame('failed', $json['data']['status'], 'past the five minutes, publishing by hand fails it too');
    }

    public function testACheckThatStartedBeforeAPublishDoesNotReopenTheRelease(): void
    {
        $article = self::article(['title' => 'Two clicks']);
        $release = self::releaseWith([['api::article.article', $article, 'publish']]);
        // what a second request read just before the first one published
        $stale = Utils::release(self::strapi())->findOneOrFail($release['id']);

        self::assertSame('done', self::call('POST', "/releases/{$release['id']}/publish")[1]['data']['status']);
        self::assertSame('done', Utils::release(self::strapi())->refreshStatus($stale)['status']);

        $read = self::call('GET', "/releases/{$release['id']}")[1]['data'];
        self::assertSame('done', $read['status']);
        self::assertNotNull($read['releasedAt']);
        self::assertSame(['published'], array_column(self::entries($release['id']), 'outcome'));
    }

    public function testAnInterruptedPublishChangesNothingAndCanBeTriedAgain(): void
    {
        foreach (['admin', 'scheduler'] as $origin) {
            $article = self::article(['title' => "Interrupted by {$origin}"]);
            $release = self::releaseWith([['api::article.article', $article, 'publish']]);
            if ($origin === 'scheduler') {
                self::schedule($release['id'], '-1 minute');
            }
            $publish = static fn () => $origin === 'admin'
                ? Utils::publisher(self::strapi())->publishNow($release['id'])
                : Utils::publisher(self::strapi())->publishDue(new \DateTimeImmutable());

            // the server goes away after the entries were published, before the outcome is stored
            $restart = self::strapi()->db()->lifecycles->subscribe([
                'models' => ['plugin::releases.release'],
                'beforeUpdate' => static function (Event $event): void {
                    if (($event->params['data']['status'] ?? null) === 'done') {
                        throw new \RuntimeException('the server stopped');
                    }
                },
            ]);
            try {
                $publish();
                self::fail('the publish is interrupted');
            } catch (\RuntimeException $error) {
                self::assertSame('the server stopped', $error->getMessage());
            } finally {
                $restart();
            }

            $read = self::call('GET', "/releases/{$release['id']}")[1]['data'];
            self::assertSame('ready', $read['status'], $origin);
            self::assertNull($read['releasedAt'], $origin);
            self::assertFalse(self::isPublished('api::article.article', $article), $origin);
            self::assertSame([], self::eventNames(), $origin);

            $publish();
            self::assertSame('done', self::call('GET', "/releases/{$release['id']}")[1]['data']['status'], $origin);
            self::assertTrue(self::isPublished('api::article.article', $article), $origin);
        }
    }

    public function testADatabaseConflictPublishesNothingInEitherMode(): void
    {
        foreach (['all-required', 'allow-partial'] as $mode) {
            $first = self::article(['title' => "Before the conflict, {$mode}"]);
            $second = self::article(['title' => "Conflict, {$mode}"]);
            $release = self::releaseWith([['api::article.article', $first, 'publish'], ['api::article.article', $second, 'publish']], ['mode' => $mode]);
            self::schedule($release['id'], '-1 minute');

            $stop = self::strapi()->db()->lifecycles->subscribe([
                'models' => ['api::article.article'],
                'beforeCreate' => static function (Event $event) use ($mode): void {
                    if (($event->params['data']['title'] ?? null) === "Conflict, {$mode}") {
                        throw new DeadlockException(new class ('deadlock') extends \Exception implements DriverException {
                            public function getSQLState(): ?string
                            {
                                return '40001';
                            }
                        }, null);
                    }
                },
            ]);
            try {
                self::assertSame([$release['id']], Utils::publisher(self::strapi())->publishDue(new \DateTimeImmutable()));
            } finally {
                $stop();
            }

            self::assertSame('failed', self::call('GET', "/releases/{$release['id']}")[1]['data']['status'], $mode);
            self::assertSame(['error', 'error'], array_column(self::entries($release['id']), 'reason'), $mode);
            self::assertFalse(self::isPublished('api::article.article', $first), $mode);
            self::assertSame(['releases.publish'], self::eventNames(), $mode);
            self::$events = [];
        }
    }

    public function testCheckingAReleaseRunsNoSaveHooksAndPublishingRunsThemOnce(): void
    {
        $article = self::article(['title' => 'Watched']);
        $ran = [];
        $record = static function (Event $event) use (&$ran): void {
            $ran[] = $event->action;
        };
        $stop = self::strapi()->db()->lifecycles->subscribe([
            'models' => ['api::article.article'],
            ...array_fill_keys(['beforeCreate', 'afterCreate', 'beforeUpdate', 'afterUpdate', 'beforeDelete', 'afterDelete'], $record),
        ]);
        try {
            $release = self::releaseWith([['api::article.article', $article, 'publish']]);
            self::assertSame('ready', self::call('POST', "/releases/{$release['id']}/refresh")[1]['data']['status']);
            self::assertSame([], $ran, 'adding an entry and checking the release save nothing');

            self::assertSame('done', self::call('POST', "/releases/{$release['id']}/publish")[1]['data']['status']);
            self::assertSame(1, array_count_values($ran)['beforeCreate'] ?? 0, 'the Publish button checks again, then publishes once');
        } finally {
            $stop();
        }
    }

    public function testAUniqueValueIsCheckedAgainstWhatIsPublished(): void
    {
        $out = self::article(['title' => 'Out already', 'slug' => 'taken-slug']);
        self::strapi()->documents('api::article.article')->publish(['documentId' => $out, 'locale' => 'en']);
        self::strapi()->documents('api::article.article')->update(['documentId' => $out, 'locale' => 'en', 'data' => ['title' => 'Out again']]);

        $again = self::releaseWith([['api::article.article', $out, 'publish']]);
        self::assertSame('ready', $again['status'], 'its own published version does not count');

        $other = self::releaseWith([['api::article.article', self::article(['title' => 'Same slug', 'slug' => 'taken-slug']), 'publish']]);
        self::assertSame('blocked', $other['status']);
        self::assertSame('slug: This attribute must be unique', self::entries($other['id'])[0]['detail']);

        self::assertSame('done', self::call('POST', "/releases/{$again['id']}/publish")[1]['data']['status']);
    }

    public function testEntriesOfOneReleaseSharingAUniqueValueFailWhenPublished(): void
    {
        $first = self::article(['title' => 'First', 'slug' => 'shared-slug']);
        $second = self::article(['title' => 'Second', 'slug' => 'shared-slug']);
        $release = self::releaseWith([['api::article.article', $first, 'publish'], ['api::article.article', $second, 'publish']]);
        self::assertSame('ready', $release['status'], 'each is fine on its own');

        self::assertSame('failed', self::call('POST', "/releases/{$release['id']}/publish")[1]['data']['status']);
        self::assertSame(['waiting', 'validation-error'], array_column(self::entries($release['id']), 'reason'));
        self::assertFalse(self::isPublished('api::article.article', $first), 'all required: nothing is published');
    }

    public function testPublishingNeedsThePublishPermission(): void
    {
        $release = self::releaseWith([['api::article.article', self::article(['title' => 'Guarded']), 'publish']]);
        $editorOfReleases = ReleasesTestApp::admin(self::strapi(), 'releases-no-publish@strapi.io', ReleasesTestApp::role(self::strapi(), 'releases-no-publish', [
            'plugin::releases.read', 'plugin::releases.create', 'plugin::releases.update', 'plugin::releases.delete',
        ]))['token'];

        self::assertSame(403, self::call('POST', "/releases/{$release['id']}/publish", null, $editorOfReleases)[0]);
        self::assertSame('ready', self::call('GET', "/releases/{$release['id']}")[1]['data']['status']);
    }

    public function testWebhooksCanSubscribeAndTheSchedulerRunsEveryMinute(): void
    {
        [$status, $json] = self::call('POST', '/admin/webhooks', [
            'name' => 'Rebuild the site', 'url' => 'https://example.com/rebuild', 'headers' => [], 'events' => ['releases.publish'],
        ]);
        self::assertSame(201, $status, json_encode($json) ?: '');

        $jobs = array_column(self::strapi()->cron()->jobs(), 'expression', 'name');
        self::assertSame('* * * * *', $jobs['releases.publishScheduled'] ?? null);
    }
}
