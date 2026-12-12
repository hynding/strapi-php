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
| Readiness | Each publish entry is published for real inside a transaction that is then rolled back, so the check is the one publishing makes: field validation, and unique values clashing, also between two entries of the release. Unpublish entries are always ready |
| Status | `empty`, `ready`, `blocked` (publishing would publish nothing) while pending; `done`, `partial`, `failed` once released. Statuses are checked again when entries change and on Refresh, not when a document is edited |
| Locking | A released or failed release cannot be edited or refreshed, and its entries cannot change. Pending and failed releases can be deleted; deleting one never touches its documents |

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
| `GET /releases/entries?contentType=&entryDocumentId=&locale=` | `.read` | The pending releases holding a document |
| `GET`, `PUT /releases/settings` | `.settings.read`, `.settings.update` | `{ defaultTimezone }` |

Responses are `{ data }` (lists add `meta.pagination`); errors use Strapi's error body.

## Not yet

Publishing a release, its schedule and the `releases.publish` webhook come next, then the admin
pages. Audit logs and review-workflow stages are Enterprise features strapi-php does not have.
