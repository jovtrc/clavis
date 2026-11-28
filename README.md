# Clavis – REST API Docs

Documentation for your WordPress site's REST API, built from the routes the site really has: an OpenAPI 3.1 document, a docs screen in wp-admin, a request runner and exports for Postman and cURL.

> **Status:** in development. The first release (0.1) isn't out yet.

## What it does (0.1)

- An **OpenAPI 3.1** document of every route your site registers (core, plugins and theme), built in PHP from WordPress's own route data and cached.
- A **docs screen** in Tools → API Docs: search and filter routes, read parameters, request bodies and responses, and see which plugin registered each route.
- **Try it:** send requests from the docs as yourself or as a logged-out visitor. Every write asks for confirmation first.
- **Exports:** the OpenAPI document, a Postman collection and cURL commands, with placeholders instead of credentials.
- **Hide routes** by namespace or path pattern.
- **Private by default:** only people with the `clavis_view_docs` capability (administrators, to start with) see anything.

## Requirements

WordPress 7.0 or later and PHP 8.2 or later.

## Privacy

Clavis stores its settings and cached documents in your own WordPress database, sends no data anywhere and loads nothing from other servers. Requests you send with Try it go from your browser to your own site.

## Development

You need Node 24 with pnpm, PHP 8.2 with Composer, and Docker for the PHP tests. [CONTRIBUTING.md](docs/CONTRIBUTING.md) covers setup, checks and pull requests; AI coding agents read [AGENTS.md](AGENTS.md).

[PLAN.md](docs/PLAN.md) describes what Clavis does and why, and [ARCHITECTURE.md](docs/ARCHITECTURE.md) how it's built.

## Contributing

Bug reports and fixes are welcome: see [CONTRIBUTING.md](docs/CONTRIBUTING.md). Report security problems privately, as [SECURITY.md](docs/SECURITY.md) explains.

## License

[GPL-2.0-or-later](LICENSE).
