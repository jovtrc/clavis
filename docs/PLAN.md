# Clavis — Project Plan

> **Clavis – REST API Docs** (slug and text domain `clavis`). "Clavis" is Latin for "key".
>
> A free, GPL WordPress plugin that documents the site's own REST API: an OpenAPI 3.1 document built in PHP, a docs screen in wp-admin, a request runner and exports for HTTP clients.
>
> **Status:** planning done; 0.1 starting. Last reviewed **2026-11-28**. Decision log in §7.

## 1. Positioning

- **What it is:** the documentation of a WordPress site's REST API, generated from the routes the site really registers (core, plugins, theme), kept current without anyone writing docs by hand.
- **What it isn't:** a REST API debugger or profiler, a security scanner, an API gateway, a way to document other sites, or a tool that changes how the REST API behaves.
- **Who it's for:** developers who build on a WordPress site's REST API (headless front ends, apps, integrations) and the people who run those sites.
- **Distribution:** free on wordpress.org, GPL-2.0-or-later. No paid tier, no upsells.

## 2. Principles

1. **Core first.** The REST server already describes every route (`get_data_for_route()`, the `help` context, schemas). Clavis converts that description; it doesn't ask plugin authors to annotate anything. UI comes from `@wordpress/components` and DataViews, data access from `@wordpress/api-fetch`.
2. **Private by default.** The docs, the OpenAPI document and the exports need a capability. A public page is an explicit opt-in (0.2). Routes hidden from the REST index stay hidden.
3. **The browser does the requests.** "Try it" runs in the browser, on the same origin, as the signed-in user, with core's REST nonce. It can only do what that user can already do. No user switching, no server-side proxy, nothing sent from a URL.
4. **Valid output.** The OpenAPI document must validate against the OpenAPI 3.1 schema, on core and on real plugins' routes. When a route can't be described exactly, Clavis says so in the document instead of guessing.
5. **Stable over shiny.** Public WordPress APIs only. No private or `__experimental*` APIs.
6. **All WordPress coding standards.** WPCS (Core, Docs, Extra) plus WordPress VIP, unmodified.
7. **Familiar tools.** Composer, `@wordpress/scripts`, wp-env, Playground, core's PHPUnit suite.
8. **Nothing leaves the site.** No external requests, no CDN assets, no tracking.

## 3. Requirements

- **WordPress:** **7.0+**: the last three major versions once 7.2 ships. Re-check with each major release.
- **PHP:** **8.2+**. Re-check once a year.
- **Object cache:** optional.
- **Single site and multisite** (activated per site; network activation supported).
- **Permalinks:** pretty and plain (`?rest_route=`).

## 4. MVP (0.1) feature spec

### 4.1 OpenAPI document

- Built in PHP from the routes the site registers, collected the way the REST index sees them (some plugins register routes only for the index or their own namespace; ARCHITECTURE §2.1).
- OpenAPI **3.1** with JSON Schema 2020-12. WordPress's draft-04 dialect is converted: property `required`, `readonly`, boolean exclusive bounds, WordPress formats, `context`, tuples and so on (ARCHITECTURE §2.3).
- One operation per method. Query parameters for GET and DELETE; a JSON request body for POST, PUT and PATCH; `multipart/form-data` for media uploads.
- Responses:
  - from the route schema;
  - lists as arrays with the `X-WP-Total` and `X-WP-TotalPages` headers;
  - 201 on create;
  - `WP_Error` responses for 400, 401, 403 and 404.
- Security schemes for cookie + `X-WP-Nonce` and Application Passwords. Routes that are open to everyone (`__return_true`) are marked as such.
- Each operation records where it came from: the plugin or theme that registered it (`x-wp-source`) and the original route regex (`x-wp-route`).
- Generated per audience. The private document is built for the signed-in user; the public one (0.2) as a logged-out visitor. Each is cached, compressed, and cleared when plugins, the theme or WordPress change.
- Served by `GET clavis/v1/openapi`, whole or for one namespace (`?namespace=`).

### 4.2 Docs screen (Tools → API Docs)

- **Routes list (DataViews):** search (route, summary, field names), filters by namespace, method and source, paged.
- **Operation view:**
  - summary, method and path;
  - parameters and the request body from the schema;
  - responses and their schemas;
  - auth;
  - source plugin;
  - notes when the route has no schema or can't be described exactly.
- **Deep links:** `tools.php?page=clavis&route=…&method=…`, with back and forward working (`history.pushState`).
- Loads a light index first and each namespace's details when opened: sites with WooCommerce have 900+ routes and 1,700+ operations.

### 4.3 Try it

- **Request form** built from the schema: path and query parameters, a JSON body or form fields, headers. Path parameters that may contain `/` are sent unencoded.
- **Sending:**
  - as the signed-in user, with `apiFetch`;
  - or as a logged-out visitor, with a plain `fetch` that sends no cookie and no nonce.
- **Explicit confirmation before every POST, PUT, PATCH and DELETE,** showing the exact request.
- **Response:** status, time, headers, pagination, the WordPress error code and message, a JSON tree with search, and a table for lists.
- **Safety:** a URL can open an operation with its form filled in, never send it. History stays in memory only.

### 4.4 Exports

- **OpenAPI JSON:** the whole document or one namespace.
- **Postman Collection v2.1,** generated in the browser from the OpenAPI document, with `baseUrl`, `username` and `applicationPassword` variables.
- **cURL** for any request in Try it.
- **No credentials ever:** placeholders only, never a nonce, cookie or password.

### 4.5 Hiding routes

- Settings → hide or show by namespace, and allow/deny patterns on the OpenAPI path (`wp/v2/users*`).
- A `clavis_include_route` filter for developers.
- Routes hidden from the REST index (`show_in_index => false`) are never listed.

### 4.6 Access and settings

- **Capability** `clavis_view_docs`, given to administrators on install. Other roles get it through any role editor.
- **Settings:**
  - one option, `clavis_settings`, with a sanitize callback on every field;
  - edited in the docs screen through `wp/v2/settings`.

### 4.7 Internationalization

- English source strings, text domain `clavis`.
- Translations come from translate.wordpress.org; no bundled `.mo` files, no `load_plugin_textdomain()`.
- JS strings via `wp_set_script_translations()`.

### 4.8 Accessibility

- Everything works with a keyboard and has a name screen readers can read.
- axe-core checks in the e2e tests.

## 5. Later, and out of scope

**Next milestones** (each is a GitHub milestone with its issues):
- **0.2 — Public page:**
  - an optional `/api-docs` page, off by default, with the docs in read-only mode and no Try it;
  - branding from settings (title, logo, accent color as CSS variables);
  - the public document generated as a logged-out visitor;
  - Brazilian Portuguese.
- **0.3 — Abilities:** abilities registered with the Abilities API, documented as operations with their input and output schemas, and tried like routes.
- **0.4 — Developer tools:**
  - WP-CLI export (`wp clavis export`);
  - a schema health report as JSON, for CI;
  - a `clavis` key in `register_rest_route()` for plugin authors;
  - OpenAPI 3.2 output;
  - more inferred auth details.

**Out of scope** (push back if these creep in):
- Documenting other sites.
- Proxying requests through the server.
- Switching users on the server.
- Recording other screens' requests.
- Security severity reports.
- Loading assets from a CDN.
- Paid features.

## 6. Open questions

None right now. Questions about a feature go on its issue.

## 7. Decision log

### 2026-11-28 — rewrite plan

The plugin was rewritten from scratch; the earlier code (a React app at `/api-docs` reading `/wp-json`) was removed.

| Topic | Before | Now | Why |
|---|---|---|---|
| Name | Restpress | Clavis – REST API Docs, slug `clavis` | A short Latin word ("key"); "-press" names risk being read as a WordPress trademark reference |
| Scope | Any site's `/wp-json` | Only the site Clavis runs on | Full route data, same-origin auth, no CORS or SSRF |
| Where the spec is built | In the browser, from `/wp-json` | In PHP, from the REST server's route data | One source for docs, Try it and exports; usable by external tools; cacheable |
| Spec format | None | OpenAPI 3.1 | The standard every HTTP client imports; JSON Schema 2020-12 |
| Route collection | — | Collected as for the REST index | Some plugins register routes only for the index or their own namespace (found in the spike: 89 routes missing otherwise) |
| Who sees the docs | Everyone at `/api-docs` | Capability `clavis_view_docs`; public page opt-in (0.2) | The docs describe the site's attack surface |
| Try it | — | In the browser, as the signed-in user or a logged-out visitor; confirm every write | Can only do what the user can already do; no server-side impersonation |
| Exports | — | OpenAPI JSON, Postman v2.1, cURL, generated from the OpenAPI document | One source; Postman's v2.1 runs in Newman |
| React | React 18 bundled, React Router 6 | WordPress's React (`wp-element`); query-string routing | Plugin Check 2.2 flags bundled React; React Router 8 needs React 19 |
| Build | Vite | `@wordpress/scripts` | Dependency extraction, `.asset.php`, translations, WordPress lint configs |
| Styles | Tailwind | `@wordpress/components`, DataViews, admin color scheme | One style system, native look |
| Coding standards | — | WPCS + VIP + PHPCompatibilityWP, PHPStan 6 | Pass every WordPress standard |
| Design | — | Services (path and schema conversion, document building) apart from WordPress adapters (REST controllers, hooks, screens) | Pure conversion code is easy to test first; no repositories or interfaces with one implementation |
| Tests | — | PHPUnit 9.6 on core's suite in wp-env; Playwright on Playground; spec validated against OpenAPI 3.1 | The tools core and most plugins use |
| Minimum versions | WP 6.3 | WP 7.0, PHP 8.2 | The last three majors after 7.2; PHP 8.2+ is about 69% of sites |
| MVP | — | Spec + docs screen + hiding routes + Try it + exports in 0.1; public page 0.2; abilities 0.3 | — |
| Git | `main` | `trunk`; one `release/X.Y.Z` branch per version after the first release | — |
