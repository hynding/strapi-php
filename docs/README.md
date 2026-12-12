# Porting notes

Each package's `README.md` carries its own ported / stubbed / skipped tables and the
deviations from upstream. This folder is for cross-cutting notes.

- [`../AGENTS.md`](../AGENTS.md) (`CLAUDE.md` links to it) — naming conventions, code style,
  what to check before calling work done.
- [`../VERSIONING.md`](../VERSIONING.md) — how releases track Strapi's weekly releases.
- [`../parity.json`](../parity.json) — upstream file → PHP file map; regenerate with
  `php scripts/parity-map.php --upstream=<strapi checkout>`.
- [`porting-feature-packages.md`](porting-feature-packages.md) — how a feature package's server
  half (services, controllers, routes, content types) maps to PHP.
- [`empty-json-objects.md`](empty-json-objects.md) — how a JSON `{}` survives decoding.

## Runtime model

Strapi (Node) boots once and keeps registries, metadata, cron, webhooks and the event hub
in memory. The PHP port keeps that model: `Strapi\Core\Strapi::load()` builds everything,
`public/index.php` boots once per FrankenPHP worker and reuses it across requests, and
under PHP-FPM (and FrankenPHP's classic mode, `php_server` without `worker`) it boots per
request. Cron under FPM runs via `php bin/strapi cron:run` from
system cron; under FrankenPHP `cron:run --loop` keeps a scheduler alive.

What keeps a per-request boot (PHP-FPM, shared hosting) cheap and safe:

- **The steady state is read-only and concurrent.** Bootstrap writes to the database (schema
  sync, migrations, default roles, permission syncs), so it runs under a lock
  (`.tmp/bootstrap.lock`). Once a bootstrap has completed, `.tmp/bootstrap.settled` records a
  hash of its inputs (Strapi version, installed packages and the time of the last
  `composer install`, config except `server.cron` (task dates are often computed at load),
  content types, components, models, `database/migrations`, and the
  size and time of every PHP file under `src/` and `config/`) and the database's latest schema
  row.
  A boot with the same inputs on the same database skips the lock: its writes would change
  nothing, and `CoreStore::set` skips updates that change nothing. A settled boot writes no row.
  A new deploy, a config change or another database (its schema row differs) takes the lock again
  once; boots that waited on it then find the new record and settle. Development never
  settles: code changes there in ways these inputs do not see (a package under development, the
  body of a closure in config), so every boot runs the whole bootstrap. `NODE_ENV` defaults to
  `development`: a deployment sets `NODE_ENV=production` in `.env` (PHP-FPM's `clear_env` drops
  the server's environment).
- **GraphQL builds on first use in production.** With artifacts off (`generateArtifacts`, off
  outside development) the schema and the Apollo server are built on the first request to the
  GraphQL endpoint; development keeps upstream's eager build.
- **A settled boot skips the re-syncs.** `Strapi::bootstrapSettled()` tells bootstrap code that
  a completed bootstrap already ran for the same inputs on the same database (upstream syncs once
  per process start). The admin's super admin permissions reset and permissions cleanup, and the
  content-manager's configuration syncs, are skipped then: they read every permission and
  configuration to find nothing to change. An orphaned permission (a role deleted by hand) waits
  for the next unsettled boot, as it waits for a restart upstream. `configuration:restore`,
  `import` and `transfer` call `Strapi::unsettle()`, so the next boot re-syncs what they changed,
  and so does runtime-sync when Node Strapi booted on the database since PHP's last bootstrap;
  after restoring a database backup by hand, delete `.tmp/bootstrap.settled`: the per-request
  equivalent of upstream's restart.
- **Rate limits count across requests.** koa2-ratelimit's memory store lives as long as the
  process: the CLI and FrankenPHP worker mode keep it, but PHP-FPM, CGI, mod_php, LiteSpeed,
  the built-in server and FrankenPHP's classic mode start each request afresh, where it never
  limited (six bad admin logins in a row all answered 400). Those count in `.tmp/rate-limit/`
  instead (`FileStore`, one file per key under `flock`, spread over 256 subdirectories), so the
  sixth answers 429. One server only, like the memory store. Where `.tmp/rate-limit` cannot be
  written, Strapi warns and the limits are not enforced, rather than failing every login.
- **Cron catches up.** `cron:run` from the system crontab is a new process every time; with the
  last runs in memory it looked back one minute, so a crontab every 5 or 15 minutes (shared hosts
  often allow no less) missed most jobs, two calls in a minute ran a job twice and a one-shot job
  ran at every call. `cron:run` keeps each job's last run in `.tmp/cron` (`Cron::persistState()`):
  a job runs once if its schedule matched since its last run (missed runs coalesce), and a job
  still running in another call is skipped (`flock`).
- **Logs go to PHP's error log, once.** Under PHP-FPM, CGI, mod_php and LiteSpeed stdout is no
  console: `/dev/null`, or under CGI the response itself (the log lines came before the headers,
  so a CGI server failed every request). Without configured `transports`, Strapi logs there
  through `error_log()` (`strapi.WARNING: message`), which shared hosts keep per account. And
  where every request boots, a settled boot's startup and shutdown messages repeat what the
  bootstrap that settled logged: `Utils\BootLogBuffer` holds them and drops them (errors log at
  once), so a settled request logs only the request line. The trade-off: a warning a settled
  boot finds in the database (`Some users don't have any role`) is dropped too. The boot that
  settled logged it, and the next unsettled boot (a deploy, a config change) logs it again.
- **Apache.** `public/.htaccess` (example app and both create-strapi-app templates) routes
  every request that is not a file to `index.php`, passes the `Authorization` header (Apache
  drops it for PHP-FPM, FastCGI and CGI: every admin and API token answered 401), never runs
  PHP under `uploads/` (uploads keep their extension: an uploaded `.php` file ran, also as
  `/uploads/x.php/anything`, in any case), and refuses `.user.ini`. `public/uploads/.htaccess`
  denies the same files by name, in any case (`AddHandler` matches `.PHP` too), where the parent
  rules are not read first; restoring assets (`strapi import`) keeps it. Checked on
  Apache 2.4 with PHP-FPM; `HttpServer::requestFromGlobals()` also restores the header from
  `REDIRECT_HTTP_AUTHORIZATION` and `PHP_AUTH_*`.
- **The web server serves the admin's assets.** `build/` (the upstream admin bundle, ~290 hashed
  files) is outside the document root, so PHP served each asset with a boot: opening the admin
  under PHP-FPM booted Strapi for every chunk it loads. `strapi build` and `strapi develop` now
  also copy the bundle, without `index.html`, to `public/<admin.path>/`
  (`Strapi\Cli\Node\Core\PublicAdminAssets`), where Apache, LiteSpeed, nginx's
  `try_files $uri`, Caddy and PHP's built-in server serve them as files: 40 assets took 250 ms on
  Apache + PHP-FPM instead of 1.5 s. The shell keeps going to `index.php`, because the admin's
  pages and its API share the path (`/admin/content-manager/...`, `/admin/login`) and the shell
  is sent with `no-cache`. The copy's `.htaccess` gives the assets upstream's
  `public, max-age=31536000, immutable` and marks the directory as the build's: a build replaces
  only a directory it wrote, swapping the new copy in whole (a copy that fails leaves nothing
  behind and PHP keeps serving `build/`) and carries a `.gitignore` of `*`. `/admin/` is now a
  directory without an index, which every server checked still hands to the front controller:
  Apache + PHP-FPM (`/admin` gets `mod_dir`'s 301 to `/admin/` first; the admin works the same from
  either), nginx + PHP-FPM with the documented `try_files $uri /index.php$is_args$args`, and
  FrankenPHP's `php_server`, to its worker in worker mode (an `index.php` in the copy would run
  outside the worker, a boot per load). nginx's common `try_files $uri $uri/ ...` takes `/admin/`
  for that directory and answers 403: leave `$uri/` out (the front controller's comment says so).
- **A bundle for hosts without Composer or Node.** `strapi bundle` packs the project as it runs
  locally (`vendor/`, `build/`, `public/admin/`) into a `.zip` or `.tar.gz`, without `.env`, `.tmp`,
  `.strapi`, `node_modules`, `dist`, `.git` and uploaded media, symlinks archived as their files.
  `.github/workflows/release-bundle.yml` attaches a bundled starter project
  (create-strapi-app's vanilla template, no dev packages) to each release. Rehearsed end to end:
  the starter extracted on Apache + PHP-FPM, `.env` written, admin registered and signed in.
- **Requirements are checked where they bite.** A shared host's PHP is not the one that ran
  `composer install`. `Utils\Requirements` checks the PHP version, the required extensions
  (`ctype`, `json`, `mbstring`, `openssl`, `pdo`) and the database client's PDO driver, a writable
  `.tmp` (errors), and the recommended extensions (`intl`, `gd`, `fileinfo`, `zlib`), writable
  `public/uploads` and `.strapi`, opcache off or its JIT on, `enable_post_data_reading` on (the
  `.user.ini` not read), `NODE_ENV` unset, and the `.env.example` secrets kept in production
  (warnings). `strapi requirements:check` runs it from the command line; every boot logs it once
  per server API and deployment (`.tmp/requirements.<sapi>` holds the settled inputs it was
  logged for), so the web server's PHP is checked on its first request even when a deploy
  script's CLI command settled the deployment; in development, only under a per-request web server
  (a deployment without `NODE_ENV`), once an hour. The front controller catches a boot that
  throws under a per-request web server (`HttpServer::bootFailed()`): the error and the findings
  go to PHP's error log, the client gets Strapi's 500 error body instead of a bare 500 or, where
  the host leaves `display_errors` on, a stack trace. The body carries the error and the findings
  only with `NODE_ENV=development` set explicitly: a boot can fail before `.env` is read, and a
  host without `NODE_ENV` runs in a development it never chose (`Configuration::nodeEnvDefaulted()`).
  A missing `vendor/` is logged and answered 500 too. Found while writing the warnings: without
  GD every JPEG or PNG upload was refused as a faulty image (`GdImage::canProcess()` now says no,
  and the file is stored as uploaded), and `strapi::compression` without zlib was a fatal error
  (it now leaves the response uncompressed).
- **Tested per request.** Upstream's suite cannot run under PHP-FPM (its bridge keeps spies and
  callbacks in the worker between requests), so `PerRequestLaneTest` (core) serves the example
  app from PHP's built-in server in production, one boot per request: admin auth, API tokens,
  the content API and GraphQL on settled boots, rate limits across requests, and one boot's logs
  only. `PerRequestSapiTest` does the same through `php-cgi` (error log, CGI response) when it is
  installed.

- **Hot spots found with a profiler** (excimer, `php -d extension=excimer`), each a no-op for
  the result: a settled boot skips `schema->sync()` (the settled check already matched the
  database's latest schema row and the inputs it is computed from); `Strings::transliterate()`
  returns ASCII as is and builds its ICU transliterator once (it built one per call, ~0.1 ms, for
  every snake/kebab/camel case: ~30 ms of a boot); the core routes of a content type share their
  document, data and query-parameter schemas instead of building each five times; the admin's
  action schema is built once and `registerMany()` validates a list once instead of once more per
  action; the documentation plugin caches the parsed users-permissions YAML in `.tmp/cache`.

Known PHP bug: PHP 8.3's function JIT (`opcache.jit=1235`) segfaults on some fresh boots of
`examples/getstarted` (php-cgi exit code 139: no response, nothing logged), with or without the
per-request work: 4 fresh boots in 10 on it, 1 in 15 before it, locally on 8.3.6 and on CI's
8.3.36. `opcache.jit=disable`, `tracing` or `function` showed none in 15 boots each. Where the
host lets you choose, use one of those.

On `examples/getstarted` (SQLite, opcache), the work above took a settled production boot from
~620 ms to ~65 ms, 1,024 to 795 included files, 24 to 10 MB. That was measured
before, and differently from, the boot cache work below, whose numbers are per request.

- **A settled boot defers what no request needs, and caches what it computes the same way every
  time.** Profiled per request (PHP's built-in server, opcache in shared memory, as under FPM),
  a settled boot and request of `examples/getstarted` took ~44–50 ms: loading config, plugins and
  schemas was ~5 ms of it, the rest was CPU in bootstrap. Now ~24 ms (`/_health`) to ~28 ms
  (`/api/articles`) on the same machine:
  - Endpoints are composed when their route first matches (`ComposeEndpoint`): composing all of
    them (resolving and validating every route's policies, instantiating every controller) was
    ~5 ms. Route middlewares are still resolved at bootstrap (a factory may extend the app), and
    actions are still bound to their route type for the content-API permission map.
  - The core routes' response schemas and each query param's schema are `z.lazy()` stand-ins
    (`CoreApi\Routes\Routes`), ~6 ms. They describe routes for OpenAPI documents; query params
    keep their names, so `contentAPI.addQueryParams` joins them as before, and body schemas stay
    eager because `addInputParams` merges into them. The OpenAPI route collector builds the
    stand-ins first, in registration order, so the schema registry fills as on an unsettled boot
    and the document is the same (`SettledRoutesTest`).
  - Admin actions are not validated again (`Domain\Action\Provider`), ~6 ms: the bootstrap that
    settled validated the same actions from the same code.
  - The boot cache, `.strapi/cache/<name>.<key hash>.php` (`Utils\BootCache`): `var_export`ed
    arrays that opcache serves from shared memory as immutable arrays. `db-metadata` (~4 ms) is
    keyed on the settled fingerprint, which holds every model; its callables (the `documentId`
    and `publishedAt` defaults, the `localizations` join condition) are shared instances of
    `SchemaFactory::callable()` that the entry names, and models' lifecycles are put back from
    the models; metadata holding another closure is built every time. `routes` (the compiled
    FastRoute table, ~1.5 ms) is keyed on the settled fingerprint and every route's method and path. The key is in the file
    name because production opcache often runs with `validate_timestamps=0`, where a file
    rewritten in place keeps its old contents; writing an entry removes its other files. The
    first settled boot writes the entries; an unwritable `.strapi` leaves the cache empty. Used
    only where opcache keeps scripts in shared memory (`BootCache::supported()`): without it, or
    with `opcache.file_cache_only`, including the 450 KB metadata entry costs what building it
    does, so the CLI (`opcache.enable_cli` off by default) builds as before.

  Config, the plugin list and the API and component schemas are not cached: they are the inputs
  the settled check hashes, they load in ~5 ms with opcache, and config and plugins hold closures.
  What remains of a settled boot: the settled check itself (fingerprint and the database's latest
  schema row, ~4 ms), the plugins' bootstraps (~4 ms, mostly reads of the core store), register
  (~5 ms) and the request (~3 ms).

## Status

Every non-Enterprise upstream package is ported (see the root README's table and
`parity.json`). Upstream's API suite, run with `cd tests/api && npm test` (tests/api/README.md):
3,358 of 3,403 tests pass (98.7%) at 5.56.0 (3,183 of 3,389 before the 2026-10 fixes below; three
suites that could not load now count).

`strapi/plugin-releases` is strapi-php's own Releases plugin, written only from Strapi's public
documentation because `@strapi/content-releases` is Enterprise-licensed (see its README). Its
routes, tables and permission actions (`plugin::releases.*`) are its own, so upstream's suite
does not cover it. Its admin pages are shipped built inside the Composer package: `bin/strapi build`
bundles the admin of any enabled Composer plugin whose `package.json` exports a built
`./strapi-admin` file, and imports that file's dependencies from the project's `node_modules`.

## Open work

Ordered by tests unlocked per effort. Counts are from a full `npm test` run; rerun it before
starting and after finishing (`/api-tests` in Claude Code).

**Release**
- Tag `v5.56.0-beta.1`. The tag runs `split.yml` (pushes `packages/cli/create-strapi-app` to the
  `strapi-php-create-strapi-app` repository; needs the `SPLIT_TOKEN` secret and that repository)
  and `release-bundle.yml` (attaches `strapi-php-starter-v5.56.0-beta.1.zip` to the release).
- Submit both repositories on packagist.org with their GitHub hooks: `hynding/strapi-php` (this
  repository) and `hynding/create-strapi-app` (the split repository), so README "Install" works.
  Delete these items once done.

**API suite failures (45), by cause**
1. **Test-process state the bridge cannot share (8).** The bridge now carries functions,
   zod schemas, transaction callbacks, synchronous calls from inside callbacks, knex, jest mocks
   on non-service objects and `withMockedFetch` (tests/api/README.md). What is left:
   - `api/validate/validate-query` (2) and `validate-with-exported-zod` (2):
     `contentAPI.applyExtraParamsToRoutes([route])` mutates the test's route object in place and is
     not awaited; `Object.keys(strapi.apis)` enumerates a registry synchronously.
   - `document-service/clone` "non existing document" (1) expects `documentId: undefined` inside a
     result (JSON has no `undefined`); `dp/basic-no-dp` (1) expects `strapi.documents(uid).publish`
     to be `undefined` for a type without draft & publish.
   - `admin-webhooks` (1) sets `process.env.NODE_ENV` in the test process;
     `content-type-builder/content-structure` (1) spies on `strapi.log.error` at runtime (only the
     warnings logged while bootstrapping reach a `strapi.log` spy).
2. **A synchronous runtime (2):** `upload-concurrency` counts the provider uploads running at once;
   here they run one after the other.
3. **Enterprise features (32), not ported:** content history (18), audit logs (`i18n` 7,
   `mcp` 4), preview (2; its URL handler now reaches the worker, the feature itself is
   Enterprise) and the Content Releases actions in the admin permissions snapshot
   (`admin-permission`, 1). Leave unless the licensing decision changes.
4. **Flaky, not bugs (3 in the last run):** `content-manager/api/basic-pagination` (2) creates its
   rows with parallel requests, so their order varies; `content-type-builder/schema` (1)
   occasionally hits a socket hang-up in a full run and passes alone.

**Other gaps**
- A JSON `{}` is read back as `{}` only for content `json` attributes (`api::` content types,
  components). Internal JSON columns (admin permissions, history versions...) still read it as `[]`.
- v4 → v5 data migrations run as no-ops under their upstream names:
  `5.0.0-discard-drafts`, `serialize-json-columns`, database internal migrations `5.0.0-01…06`.
  Needed only to upgrade a Strapi v4 database.
- Strapi Cloud login in create-strapi-app (`--skip-cloud` is always on).
- PHP-FPM and shared hosting: done ("Runtime model": settled boots ~24–28 ms, admin assets served
  by the web server, `strapi bundle`, requirements check); FrankenPHP worker mode stays the fast
  path. Left: AI metadata jobs (`POST /upload/ai-metadata-jobs`) run in a shutdown function, after
  `destroy()` and before the response is finished; unreachable without an Enterprise licence (no
  AI metadata provider), so left as is until AI is.

## Moving a project between the runtimes

`examples/plugins/runtime-sync` is the plugin for that: `strapi-runtime-sync status` lists what a
project has for each runtime, `generate` writes the other runtime's files (config translated through
a shared intermediate form, core-factory one-liners and data files translated, the rest stubbed with
the original attached), `db:check` boots up to the schema sync and reports what a boot would alter
without writing, `handoff --to <runtime>` is the go / no-go. Its server half reconciles the migration
log between the two spellings of a migration and records each boot in the core store, so the admin
page shows whether both runtimes agree on the schema. Found and fixed while building it:

- `Schema\Storage::hashSchema()` sorted tables with `strcmp` where upstream uses `localeCompare`
  (ICU: `_` before digits before letters), so the same schema could hash differently on the two
  runtimes and each switch re-synced. Now ICU order (ext-intl, with an ASCII fallback), with
  Node-generated vectors in `packages/core/database/tests/Schema/StorageTest.php`.
- A user migration run by Node (`name.js`) ran again on PHP (`name.php`) on a shared database:
  `Migrations\Runner` now treats the runtimes' spellings as one migration.
- `scripts/dev-offline-manifest.php` failed on a root composer.json without `repositories` and lacked
  the `symfony/mailer`, `webonyx/graphql-php` and `phpstan/phpstan` mirrors.
- The announcements conformance test skipped its admin fixture as "admin auth not ported"; it runs it now.

## Fixed gaps

- create-strapi-app: `--dbclient sqlite` without `--dbfile` writes an empty `DATABASE_FILENAME`
  (as upstream does), which joined onto the project root made a path SQLite cannot open. The
  templates' `config/database.php` now treat an empty value as `.tmp/data.db`.
- The upload plugin's URL import fetched with its own stream-wrapper code; it now goes through
  `strapi.fetch()->open()` like upstream's `strapi.fetch`, so `Fetch::intercept()` (tests) and the
  proxy settings apply to it.

- Found while working through the API suite failures (2026-10):
  - Document-service events never reached `strapi.eventHub` listeners or webhooks: a nested
    transaction's `onCommit` callbacks were dropped (`TransactionContext` copied the parent's
    callback list where upstream shares it).
  - A transaction callback that rolled the connection back itself failed on the automatic commit
    (upstream's `isTransactorComplete` port).
  - `publish()` / `unpublish()` / `discardDraft()` rejected a missing `documentId`; upstream looks
    it up as `''` (no row), as every document-service method now does.
  - `clone()` replaced the original data instead of deep-merging the submitted data over it, and
    dropped relations sent as empty `{ connect: [], disconnect: [] }` (the duplicate form).
  - Extra route params (`addQueryParams` / `addInputParams`) ignored Zod schemas' `safeParse`.
  - A populate list longer than 100 was rejected even with a higher `strapi::query` `arrayLimit`.
  - A config warning was a fatal error under FrankenPHP or FPM (`STDERR` exists only in the CLI).

- Request bodies: JSON `{}` and `[]` used to both decode to a PHP `[]`, so validation could not
  tell an object from an array (components). A `{}` is now kept as a `Strapi\Utils\EmptyObject`
  for the readers that ask for it. See [`empty-json-objects.md`](empty-json-objects.md).
- Yup array validation on `min`/`max` component sets: profiled, and it scales linearly
  (entity validator, 1280 repeatable items with nested components ≈ 0.55 s, 2560 ≈ 1.1 s).
  Each request in the `*-min-max` component suites takes under 100 ms. `max_execution_time = 0`
  in tests/api is there for worker startup (php/strapi.ini), not for validation.
