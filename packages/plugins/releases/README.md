# strapi/plugin-releases

Releases for strapi-php: group draft entries, then publish or unpublish them together, now or on a
schedule. It is strapi-php's own plugin, not a port. Strapi's `@strapi/content-releases` is under
the Strapi Enterprise License, so this plugin was written only from Strapi's public
[Releases documentation](https://docs.strapi.io/cms/features/releases) and keeps its own plugin
name (`releases`), tables and routes. `packages/core/content-releases` stays an empty placeholder.

It is on in every project and works with every content type that has Draft & Publish. Turn it off
with `'releases' => ['enabled' => false]` in `config/plugins.php`.

## What it does

| | |
| --- | --- |
| Release | A name, an optional schedule (stored in UTC, with the time zone it was picked in) and a mode: `all-required` (the default: everything or nothing) or `allow-partial` (ready entries go, the rest are skipped) |
| Entry | A document in one locale and an action, `publish` or `unpublish`. A release keeps the reference, not a copy: it publishes the draft as it is when the release goes |
| Readiness | Each publish entry's draft goes through the validation publishing runs: required fields, lengths, relations, and unique values another published entry already has. Nothing is written, so a project's own save hooks do not run. Two entries of the release sharing a unique value, or a hook that refuses, only show when the release is published. Unpublish entries are always ready |
| Status | `empty`, `ready`, `blocked` (publishing would publish nothing) while pending; `done`, `partial`, `failed` once released. Statuses are checked again when entries change and on Refresh, not when a document is edited |
| Publishing | Every entry is applied in one transaction, each in a savepoint, through the Document Service (lifecycles, `entry.publish` events and webhooks as a manual publish). All required: the first failure undoes everything and the other entries are skipped as `waiting`. Allow partial: a failing entry is skipped with its reason, the rest go. A database conflict publishes nothing. The outcome is stored in the same transaction, so a server that stops midway leaves the release pending, to be published again. The result is `done`, `partial` or `failed` (nothing published), with counts and each entry's outcome |
| Publish button | Checks every entry again first and refuses a release that is empty or would publish nothing (it stays `blocked`) |
| Schedule | A cron task every minute (`php bin/strapi cron:run` from the system crontab, or `cron:run --loop`) publishes releases whose time has come, earliest first; a release is published once, even when the scheduler and the Publish button meet. More than 5 minutes late (server down, no cron), the release fails with every entry skipped as `server-unavailable`; an empty one is `done`. Publishing by hand past those 5 minutes fails it the same way |
| Skipped entries | `POST /releases/:id/skipped-release` on a `partial` or `failed` release makes `<name> - skipped entries`, in allow-partial mode, without entries whose document or content type is gone |
| Webhook | `releases.publish` (Settings › Webhooks) when a release is published or fails: `{ release: { ...status, entries: { published, unpublished, skipped } }, origin: 'admin' | 'scheduler' }` |
| Locking | Changes to a release take turns, a publish included: the second request waits, then sees what the first did. A released or failed release cannot be edited or refreshed, and its entries cannot change. Pending and failed releases can be deleted; deleting one never touches its documents |

## Admin API

Every route needs an admin and the permission shown.

| Route | Permission | Does |
| --- | --- | --- |
| `GET /releases` | `plugin::releases.read` | List. Filters `status` (`pending`, `released` or a list), `mode`, `scheduledFrom`/`scheduledTo`, `releasedFrom`/`releasedTo`; `sort` (`scheduledAt`, `updatedAt`, `createdAt`, `name`, `releasedAt`, `:asc`/`:desc`, default `scheduledAt:desc`); `page`, `pageSize` (at most 100) |
| `POST /releases` | `.create` | `{ name, scheduledAt?, timezone?, mode? }`; a schedule without a time zone takes the default one |
| `GET /releases/:id` | `.read` | The release with its entry counts |
| `PUT /releases/:id` | `.update` | Same body as create |
| `DELETE /releases/:id` | `.delete` | |
| `POST /releases/:id/refresh` | `.read` | Check every entry again |
| `GET /releases/:id/entries` | `.read` | Entries with their document's title, state (`draft`, `published`, `modified`) or `deleted` |
| `POST /releases/:id/entries` | `.update` | `{ contentType, entryDocumentId, locale?, action }` or `{ entries: [...] }`. Also needs the Content Manager publish permission on the type and locale |
| `PUT /releases/:id/entries/:entryId` | `.update` | `{ action }` |
| `DELETE /releases/:id/entries/:entryId` | `.update` | |
| `POST /releases/:id/publish` | `.publish` | Publish now |
| `POST /releases/:id/skipped-release` | `.create` | A new release from the skipped entries |
| `GET /releases/entries?contentType=&entryDocumentId=&locale=` | `.read` | The pending releases holding a document |
| `GET`, `PUT /releases/settings` | `.settings.read`, `.settings.update` | `{ defaultTimezone }` |

Responses are `{ data }` (lists add `meta.pagination`); errors use Strapi's error body.

## Admin pages

The plugin ships its admin already built: `admin/dist/index.mjs`, committed, declared by
`exports['./strapi-admin']` in `package.json`. A project gets it with the Composer package, and
`bin/strapi build` bundles it with the rest of the admin (no npm package to install). It adds:

- **Releases** in the main menu: pending releases by schedule and released ones, in two tabs;
  New release (name, optional date, time and time zone, mode); a release's page with its entries,
  each entry's action, readiness or outcome, Check entries again, Edit, Delete, Publish now, and
  "New release with the skipped entries" after a partial or failed release.
- **Settings › Releases**: the default time zone of new releases.
- **Content Manager**: "Add to release" in an entry's actions menu and in the list view's bulk
  actions (content types with Draft & Publish, admins with `plugin::releases.update`), and a
  Releases panel in the edit view listing the pending releases that hold the entry.

The sources are in `admin/src` (React, Strapi's public admin plugin API, `@strapi/design-system`).
After changing them, run `npm install` and `npm run build` here and commit `admin/dist`; CI's
`releases-admin` job runs `npm run check`, which fails when the committed file is out of date.

The upstream admin still shows its own Enterprise upsell entry "Releases" (with a lightning icon)
in Settings; it is not this plugin's.

## Not yet

Audit logs and review-workflow stages are Enterprise features strapi-php does not have.
