# AGENTS.md

Instructions for AI coding agents working on Clavis. People contributing by hand: see [docs/CONTRIBUTING.md](docs/CONTRIBUTING.md).

## The project

Clavis – REST API Docs is a WordPress plugin (WordPress 7.0+, PHP 8.2+). It documents the site's own REST API: an OpenAPI 3.1 document built in PHP, a docs screen in wp-admin, a request runner ("Try it") and Postman and cURL exports.

- PHP in `includes/` (namespace `Clavis\`, `class-*.php`, Composer classmap). TypeScript in `src/` (React through `@wordpress/element`).
- [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) has the modules, the spec pipeline, data, REST routes, security rules, caching, CI and release. Read it before changing any of them.
- [docs/PLAN.md](docs/PLAN.md) has the product scope, what's deliberately left out, and the decision log.
- Work is tracked in GitHub issues, one milestone per version.

## Commands

```sh
composer install && pnpm install
pnpm build                                   # pnpm start to watch
composer run phpcs && composer run phpstan   # composer run phpcbf fixes formatting
pnpm typecheck && pnpm lint:js && pnpm lint:css
pnpm wp-env:test start && pnpm test:php && pnpm test:php:multisite && pnpm validate:openapi && pnpm wp-env:test stop
pnpm test:e2e --project=chromium             # Playground at the oldest supported versions; no Docker
```

## Rules

- **Scope.** Do what the issue asks. Features follow the milestones; don't add others.
- **Native WordPress first.** Use what WordPress already has (the REST server and its route data, `@wordpress/components`, `@wordpress/api-fetch`, core screens, settings and capabilities) and build something new only when WordPress can't do it; say why in the change. Public APIs only: no private or `__experimental` ones.
- **Look.** UI uses `@wordpress/components`, DataViews and the admin color scheme. No Tailwind, no other CSS framework, no iframes of WordPress screens.
- **Private by default.** The docs, the OpenAPI document and the exports need the `clavis_view_docs` capability. Nothing is public unless an administrator turns it on. Never list a route hidden from the REST index (`show_in_index`).
- **Try it runs in the browser.** Same origin, the signed-in user's cookie and REST nonce, through `apiFetch`. Never switch users on the server, never proxy requests, never send a request because of a URL parameter, and ask for explicit confirmation before every POST, PUT, PATCH or DELETE.
- **No credentials in exports.** cURL and Postman exports use placeholders; never the nonce, a cookie or an Application Password.
- **Standards.** WordPress coding standards with WordPress VIP's (`phpcs.xml.dist`) and PHPStan level 6; errors and warnings both fail. An exception is a `phpcs:ignore` on that line with the reason. The pre-commit hook runs PHPCS on staged files.
- **Style.** Small functions and classes with clear names, simple over clever. A short header docblock on each class and method; no comments inside methods unless the logic needs one.
- **Strings.** English, sentence case, `clavis` text domain, translator comments where placeholders need them.
- **Tests.** Test first for the spec pipeline (path and schema conversion, document building, route filtering) and for access rules. PHP tests for PHP behaviour, e2e tests for flows in the docs screen. Run the checks for what you changed before you finish.
- **Docker.** The wp-env sites are off by default. Start only the one you need (`pnpm wp-env:test start` for PHP tests, `pnpm wp-env start` for the dev site) and stop it when you're done. Check `docker ps` before finishing.
- **Docs.** A change to modules, the spec pipeline, data, REST routes, security rules, CI or the release updates [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) in the same commit.
- **Public repo.** Code and its docs only: no private notes, plans or strategy.
- **Free plugin.** No plans, upsells, billing screens or tracking; Clavis sends no data anywhere and loads nothing from a CDN.
- **Commits.** Conventional Commits, small and focused; `Fixes #N` closes an issue. No AI co-author trailers or AI attribution in commits or pull requests.
- **Branches.** Until the first release is approved on wordpress.org, work goes on `trunk`. After that, each version has its own `release/X.Y.Z` branch, and `trunk` gets it only when it ships.
- **Releases.** Don't change versions, push tags or deploy unless asked: a `v*` tag publishes the release on GitHub and wordpress.org. Versions stay at 0.x until 1.0.0.
- **Never commit** `build/`, `vendor/`, `dist/`, `node_modules/` or secrets.
