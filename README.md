# strapi-php

A PHP 8.3+ port of [Strapi](https://github.com/strapi/strapi) that tracks upstream
release for release. Version **5.56.0** mirrors Strapi 5.56.0: same package layout, same
file names, same REST and admin API, same database schema. The React admin panel is not
rewritten — a project installs the upstream `@strapi/admin` npm bundle and this backend
serves it.

## Install

strapi-php is one Composer package, `hynding/strapi-php`. It holds every package in this
repository and `replace`s their `strapi/*` names, so a plugin that requires `strapi/core` is
satisfied by it:

```sh
composer create-project hynding/create-strapi-app my-project   # a new project (vanilla or --example)
composer require hynding/strapi-php                            # or add it to an existing one
```

During a beta add `--stability=beta` to `create-project` (see `VERSIONING.md`).

## Status

The package column is each part's name inside `hynding/strapi-php` (the directory under
`packages/` it lives in mirrors upstream's).

| Area | Package | State |
| --- | --- | --- |
| Shared contracts | `strapi/types` | ported |
| Utilities (errors, `qs`, query-param conversion, sanitize/validate, pagination) | `strapi/utils` | ported, 622 tests |
| Logger (Monolog) | `strapi/logger` | ported |
| Permission engine (CASL + sift semantics) | `strapi/permissions` | ported, 88 tests |
| Database (Doctrine DBAL): metadata, schema sync, query builder, entity manager, migrations | `strapi/database` | ported, 166 tests; schema and hash byte-identical to Node |
| Runtime: container, registries, loaders, PSR-7 server, core API, document service, entity validator | `strapi/core` | ported (MCP server with content-manager/upload tools; AI providers stubbed); MCP API 140/144 |
| CLI: `strapi start / develop / build / console / generate / routes:list / *:list / report / cron:run / migrations:run / admin:* / configuration:* / openapi:generate / bundle / requirements:check` | `strapi/strapi` | ported |
| Admin API: users, roles, permissions, sessions, API/admin/transfer tokens, webhooks, project settings | `strapi/admin` | ported (non-EE); 331/333 |
| Content Manager | `strapi/content-manager` | ported (history/preview are EE-licensed, not ported); 759/781 |
| Content-Type Builder | `strapi/content-type-builder` | ported; 61/63 |
| Upload + local, AWS S3, Cloudinary providers (GD instead of sharp; no vendor SDKs) | `strapi/upload`, `strapi/provider-upload-*` | ported; 191/193 |
| Email + sendmail, nodemailer, Amazon SES, Mailgun, SendGrid providers | `strapi/email`, `strapi/provider-email-*` | ported |
| Internationalization | `strapi/i18n` | ported; 57/64 |
| Users & Permissions: end users, roles, JWT / refresh sessions, OAuth providers | `strapi/plugin-users-permissions` | ported; 125/125 |
| GraphQL (webonyx/graphql-php; nexus, Apollo Server 4 behaviour ported) | `strapi/plugin-graphql` | ported; 128/128 |
| Data transfer: `strapi export / import / transfer` (archives byte-compatible with Node Strapi; remote transfers through `strapi transfer:serve`) | `strapi/data-transfer` | ported; 3/3 (+ admin push security 3/3) |
| OpenAPI generator and the documentation plugin (Swagger UI) | `strapi/openapi`, `strapi/plugin-documentation` | ported; documents identical to Node's for the same app |
| `strapi generate`, sentry, color-picker | `strapi/generators`, `strapi/plugin-sentry`, `strapi/plugin-color-picker` | ported |
| Project generator: `composer create-project hynding/create-strapi-app my-project` (same prompts and flags as `npx create-strapi-app`, vanilla and example templates in PHP, fresh `.env` secrets, `composer install` + npm install of the pinned admin bundle) | `hynding/create-strapi-app` (published on its own) | ported (Strapi Cloud login not ported); 44 tests |
| Upgrade tool `strapi-upgrade` (upstream's `npx @strapi/upgrade` commands; composer.json and package.json upgraded in lockstep; PHP codemods, upstream's JS codemods via npx) | `strapi/upgrade` | ported; 186 tests |
| content-releases, review-workflows | | not ported: the whole packages are Enterprise-licensed |
| Releases: publish and unpublish entries together (strapi-php's own plugin, written from Strapi's public docs, not a port of content-releases) | `strapi/plugin-releases` | releases, entries, readiness, publishing in both modes, schedule (cron), `releases.publish` webhook, admin API, admin pages (Releases, Settings › Releases, Content Manager "Add to release" and panel); 17 tests |
| Dual-runtime projects: `strapi-runtime-sync status / generate / db:check / handoff`, migration-log reconciliation, boot markers, admin page (a plugin for Strapi and strapi-php, `examples/plugins/runtime-sync`) | `strapi-plugin/runtime-sync` + `strapi-plugin-runtime-sync` | 13 PHP tests + 8 Node tests on shared goldens |

`parity.json` lists every upstream server file and whether it is ported. `php
scripts/parity-map.php` regenerates it.

The numbers are upstream's own Jest API suite (`tests/api`, see its README) run unmodified
against the PHP app, one package directory at a time, each test file on a fresh database:
3,358 of 3,403 across all directories (`cd tests/api && npm test`), `tests/api/core/strapi` (core's REST, document
service, relations, validation) at 1492/1498. What still fails is mostly Enterprise
features, and tests that rely on state of the Jest process the bridge can't share with the
PHP worker (docs/README.md, "Open work").

## Try it

```sh
git clone https://github.com/hynding/strapi-php && cd strapi-php
composer install
cp examples/getstarted/.env.example examples/getstarted/.env
php examples/getstarted/bin/strapi routes:list
php examples/getstarted/bin/strapi start          # http://localhost:1337/api/articles
```

Like upstream, the content API is closed by default: grant the Public role access in the
admin panel (Settings → Users & Permissions → Roles), or call it with an API token
(Settings → API Tokens), e.g. `curl -H "Authorization: Bearer <token>" localhost:1337/api/articles`.

To serve the admin panel, install the pinned upstream bundle and build it:

```sh
cd examples/getstarted && npm install && php bin/strapi build   # needs Node 20+
```

## Deploying

`strapi start` uses PHP's built-in server for development. For production, point
PHP-FPM or [FrankenPHP](https://frankenphp.dev) (worker mode, `public/index.php` boots
once per worker; without `worker` it boots per request, as under PHP-FPM) at
`examples/getstarted/public`. Turn off `enable_post_data_reading` there
(`public/.user.ini` does it for PHP-FPM and CGI; the built-in server and the Docker image already
do): PHP's own multipart parser keeps only the last of several files uploaded under one name,
while strapi::body keeps them all, as Strapi does.

Set `NODE_ENV=production` in `.env` for every deployment: without it the app runs in development,
where every request runs the whole bootstrap under a lock (PHP-FPM usually clears the server's
environment, so `.env` is the place). PHP 8.3's function JIT (`opcache.jit=1235`) segfaults on
some fresh boots; where the host lets you choose, use `opcache.jit=tracing`, `function` or
`disable` (docs/README.md, "Runtime model").

### Shared hosting

A settled boot under PHP-FPM takes ~25 ms, rate limits and cron work without a long-lived
process (`php bin/strapi cron:run` from the host's crontab), and logs go to PHP's error log
(docs/README.md, "Runtime model").

On Apache, make `public/` the document root: `public/.htaccess` routes requests to `index.php`,
passes the `Authorization` header Apache drops for PHP-FPM and CGI, and never runs an uploaded
file as PHP. `strapi build` also copies the admin bundle to `public/<admin.path>/` (`public/admin/`
by default), so the web server serves its assets without booting PHP for each (the admin's pages
and API still go to `index.php`). On nginx use `try_files $uri /index.php$is_args$args`, without
`$uri/`: with it, `/admin/` matches the asset directory and answers 403.

For a host without Composer or Node, build locally and upload one archive:

```sh
composer install --no-dev --optimize-autoloader && npm install && php bin/strapi build
php bin/strapi bundle                # dist/<name>.zip: the project with vendor/, build/ and public/admin/
```

Extract it on the host, point the document root at its `public/`, and create `.env` from
`.env.example` (`NODE_ENV=production`, the database, new secrets). The archive leaves out `.env`,
`.tmp` (the SQLite database) and uploaded media, so uploading a new one keeps the host's data.
Each GitHub release also carries `strapi-php-starter-<tag>.zip`, a new project bundled the
same way (`.github/workflows/release-bundle.yml`). `php bin/strapi requirements:check` checks
PHP's version and extensions, the database driver, writable directories and the settings Strapi
needs; the web server's PHP can differ from the command line's, so its first request after a
deploy logs the same check to PHP's error log, and a boot that fails logs it with the error (and
answers Strapi's 500 error body).

## Docker

`docker-compose.dev.yml` runs `examples/getstarted` on [FrankenPHP](https://frankenphp.dev)
in worker mode (Strapi boots once per worker, PHP files are watched and workers restart on
change) with the repository bind-mounted, plus optional database services:

```sh
docker compose -f docker-compose.dev.yml up                                         # SQLite, http://localhost:1337
DATABASE_CLIENT=postgres docker compose -f docker-compose.dev.yml --profile postgres up
DATABASE_CLIENT=mysql    docker compose -f docker-compose.dev.yml --profile mysql up
DATABASE_CLIENT=mariadb  docker compose -f docker-compose.dev.yml --profile mariadb up

docker compose -f docker-compose.dev.yml exec app composer test
docker compose -f docker-compose.dev.yml exec app php examples/getstarted/bin/strapi routes:list
docker compose -f docker-compose.dev.yml exec app sh -c 'cd examples/getstarted && npm install && php bin/strapi build'
```

The container runs `composer install` on first start, creates the example's `.env` from
`.env.example` when missing, points `DATABASE_HOST`/`DATABASE_PORT` at the chosen service
and waits for it. The image (`docker/Dockerfile`) is PHP 8.3 with `pdo_mysql`, `pdo_pgsql`,
`intl`, `gd`, `zip`, Composer, and Node 20 for the admin build (`--build-arg WITH_NODE=0`
to skip). `docker-compose.test.yml` mirrors upstream's and only starts Postgres and MySQL
for running the test suites against a real server.

## Layout

```
packages/core/*        ↔ strapi/strapi packages/core/*      (each a strapi/* package; published together)
packages/cli/*         ↔ packages/cli/*                     (create-strapi-app, published on its own; create-strapi)
packages/plugins/*     ↔ packages/plugins/*
packages/providers/*   ↔ packages/providers/*
packages/generators/*  ↔ packages/generators/*
packages/utils/*       ↔ packages/utils/*                   (logger, upgrade, api-tests, phpstan-config)
examples/getstarted    ↔ examples/getstarted (PHP edition)
examples/plugins/*     plugins that run on both Strapi and strapi-php (announcements: the pattern;
                       runtime-sync: moves a project between the two runtimes on one database)
tests/php              integration suite: boots the example, hits the content API over PSR-7
tests/api              upstream's Jest API suite, run against this backend (see its README)
scripts/               version and bundle sync, parity map, upstream release watch, offline dev manifest
docker/                the FrankenPHP image used by docker-compose.dev.yml
.github/workflows/     CI, release watch, create-strapi-app split, release bundle
```

Every PHP file sits at the path of the TypeScript file it ports, with `.php` for `.ts`
(`packages/core/core/src/middlewares/cors.ts` → `.../cors.php`). See `AGENTS.md` for the
naming rules and `VERSIONING.md` for how releases track upstream.

## Development

```sh
composer test            # phpunit, all suites
composer analyse         # phpstan level 8 (src/ of every package)
composer lint            # php-cs-fixer, PSR-12 (dry run; lint:fix applies it)
composer version:check   # every package at the same version
composer bundle:check    # root composer.json (hynding/strapi-php) in sync with packages/*
composer parity          # regenerate parity.json (needs ../strapi checkout)
cd tests/api && npm test # upstream's API suite against this backend (tests/api/README.md)
```

Move `examples/getstarted/.env` aside before `composer test`, as CI has none: some tests read the
example's environment. Running as root skips one test (it needs a directory root can't be denied).
`PerRequestSapiTest` runs only where `php-cgi` is installed. CI (`.github/workflows/ci.yml`)
runs `version:check`, `bundle:check`, `analyse` and `test` on PHP 8.3 and 8.4, boots the example
on SQLite and MySQL (`tests/php/smoke.php`), and checks the announcements plugin on Node.

If Packagist is unreachable but GitHub is (sandboxes), `php scripts/dev-offline-manifest.php`
writes `composer.dev.json` that resolves every dependency from its GitHub mirror; run Composer
with `COMPOSER=composer.dev.json`.

## Licence

MIT, as upstream's Community Edition. Nothing under an upstream `ee/` directory is ported.
