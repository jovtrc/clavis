# Security policy

## Supported versions

Security fixes go into the latest release. Update to it before reporting.

## Reporting a vulnerability

Report it privately through GitHub: [report a vulnerability](https://github.com/jovtrc/clavis/security/advisories/new) (Security tab → Report a vulnerability). Please don't open a public issue, post in the support forum or share details elsewhere until a fix is released.

Include the Clavis, WordPress and PHP versions, single site or multisite, the steps that show the problem, and what someone could do with it. We'll confirm we got the report, work on a fix, and credit you in the release notes unless you'd rather not be named.

## Scope

Clavis's own code. Above all:
- anything that shows the docs, the OpenAPI document or the exports to someone without the `clavis_view_docs` capability;
- anything that lists routes hidden from the REST index;
- anything that makes a request without the user asking for it, or with someone else's permissions;
- anything that puts credentials in an export.

Not in scope:
- What a site's REST API allows. Clavis documents routes; it doesn't change who may call them. Report problems in a route to its plugin's authors, or to [WordPress](https://hackerone.com/wordpress) for core routes.
- The REST index (`/wp-json/`) itself, which WordPress makes public by default.
