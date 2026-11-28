=== Clavis – REST API Docs ===
Contributors: jcarvalho
Tags: rest api, openapi, api documentation, developer, postman
Requires at least: 7.0
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Docs for your site's REST API: an OpenAPI 3.1 document, a docs screen, a request runner, and Postman and cURL exports.

== Description ==

Clavis documents the REST API of the site it runs on, from the routes WordPress, your plugins and your theme really register. Nothing to write by hand, and the docs stay current as plugins come and go.

= Features =

* An OpenAPI 3.1 document of every route, built from WordPress's own route data.
* A docs screen in Tools → API Docs: search and filter routes, and read their parameters, request bodies and responses.
* See which plugin or theme registered each route.
* Try it: send a request from the docs as yourself or as a logged-out visitor. Every write asks for confirmation first.
* Export the OpenAPI document, a Postman collection, or a cURL command, with placeholders instead of credentials.
* Hide routes by namespace or path pattern.
* Private by default: only administrators, or people you give the "clavis_view_docs" capability, see the docs.

= Privacy =

Clavis stores its settings and cached documents in your own WordPress database, sends no data anywhere and loads nothing from other servers. Requests you send with Try it go from your browser to your own site, as you.

= Source code and how to build it =

The JavaScript and CSS in `build/` are compiled from the TypeScript and SCSS sources in Clavis's public repository, in the `src/` folder: https://github.com/jovtrc/clavis/tree/trunk/src

To build them yourself:

1. Install Node.js 24 with pnpm, and PHP 8.2 with Composer.
2. In a clone of the repository, run `composer install` and `pnpm install`.
3. Run `pnpm build`. It compiles `src/` into `build/` with `@wordpress/scripts` (webpack).

`bin/build-zip.sh` builds the same zip as a release. Issues and contributions are welcome on GitHub.

== Installation ==

1. Install and activate Clavis.
2. Go to **Tools → API Docs**.

== Frequently Asked Questions ==

= Who can see the docs? =

Administrators, and anyone you give the "clavis_view_docs" capability with a role editor. Nobody else, and not logged-out visitors.

= Can Try it change my site? =

Only if you send a write request (POST, PUT, PATCH or DELETE) and confirm it. Requests run as you, so they can only do what you can already do.

= Does it document routes hidden from the REST index? =

No. Routes registered with "show_in_index" set to false stay out of the docs.

== Changelog ==

= 0.1.0 =
First release.
