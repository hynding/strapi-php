<?php

declare(strict_types=1);

namespace Strapi\Plugin\Releases;

/** Model uids, release modes and statuses, entry actions and reasons. */
final class Constants
{
    public const RELEASE_MODEL = 'plugin::releases.release';
    public const ENTRY_MODEL = 'plugin::releases.release-entry';

    public const MODE_ALL_REQUIRED = 'all-required';
    public const MODE_ALLOW_PARTIAL = 'allow-partial';
    public const MODES = [self::MODE_ALL_REQUIRED, self::MODE_ALLOW_PARTIAL];

    public const STATUS_EMPTY = 'empty';
    public const STATUS_READY = 'ready';
    public const STATUS_BLOCKED = 'blocked';
    public const STATUS_DONE = 'done';
    public const STATUS_PARTIAL = 'partial';
    public const STATUS_FAILED = 'failed';
    public const PENDING_STATUSES = [self::STATUS_EMPTY, self::STATUS_READY, self::STATUS_BLOCKED];
    public const RELEASED_STATUSES = [self::STATUS_DONE, self::STATUS_PARTIAL, self::STATUS_FAILED];

    public const ACTION_PUBLISH = 'publish';
    public const ACTION_UNPUBLISH = 'unpublish';
    public const ACTIONS = [self::ACTION_PUBLISH, self::ACTION_UNPUBLISH];

    public const OUTCOME_PUBLISHED = 'published';
    public const OUTCOME_UNPUBLISHED = 'unpublished';
    public const OUTCOME_SKIPPED = 'skipped';

    /** A scheduled release still goes this long after its time (a server that was down, a late cron). */
    public const SCHEDULE_GRACE_SECONDS = 300;

    public const REASON_VALIDATION_ERROR = 'validation-error';
    public const REASON_ERROR = 'error';
    public const REASON_WAITING = 'waiting';
    public const REASON_SERVER_UNAVAILABLE = 'server-unavailable';

    /** Admin permission actions (`plugin::releases.<uid>`). */
    public const PERMISSIONS = [
        ['uid' => 'read', 'displayName' => 'Read'],
        ['uid' => 'create', 'displayName' => 'Create'],
        ['uid' => 'update', 'displayName' => 'Edit'],
        ['uid' => 'delete', 'displayName' => 'Delete'],
        ['uid' => 'publish', 'displayName' => 'Publish'],
    ];

    public const WEBHOOK_EVENT = 'releases.publish';
}
