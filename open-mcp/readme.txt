=== Open MCP ===
Contributors: hunterboone
Tags: mcp, model-context-protocol, ai, oauth, elementor
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 2.5.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Turn WordPress into a Model Context Protocol server: 173 tools, OAuth 2.1, approval queue with undo, Elementor editing, and workspace snapshots.

== Description ==

Open MCP turns your WordPress site into a Model Context Protocol (MCP) server at `/wp-json/open-mcp/v1/rpc` (JSON-RPC 2.0 over Streamable HTTP), so AI clients such as Claude, Gemini, Cursor, and LM Studio can read and manage your site.

**Features**

* 173 tools in 14 modules you can switch on and off: content, Gutenberg blocks, Elementor, Slider Revolution, media, taxonomies, users, comments, menus, themes and plugins, settings, SEO, workspaces, and a playground.
* Authentication by master token, per-client tokens (Full, Approval Required, or Read-Only), WordPress Application Passwords, or OAuth 2.1 with PKCE and Dynamic Client Registration.
* Web Editor approval queue: clients in Approval mode can only propose post and block edits; an administrator reviews a before/after diff and approves or rejects.
* Undo history for post title, content, excerpt, and status changes made through MCP.
* Workspaces and snapshots of posts, pages, Elementor layouts, and custom CSS, with one-click restore.
* Audit log of every tool call (arguments are redacted and truncated), with automatic retention.
* Playground in wp-admin for running any tool or raw JSON-RPC request.

**Security model**

* Every MCP request runs with administrator capabilities. Only give tokens to clients you trust with your whole site.
* Tokens and client secrets are stored as hashes and shown once, when created or rotated.
* Read-Only and Approval modes are enforced for every tool, not just content tools. Approval-mode clients cannot approve their own edits.
* OAuth redirect URIs must match exactly; PKCE (S256) is required; refresh tokens rotate on every use; the consent screen cannot be framed.
* "Advanced tools" (SQL SELECT, option writes, user meta writes, cron scheduling, plugin activation) are off until an administrator enables them. Even then, credential tables and core options such as `siteurl`, `active_plugins`, and user roles are blocked.
* CORS is off by default. Add specific origins only if you use a browser-based MCP client.

**What undo covers**

Undo and the approval queue cover post and page title, content, excerpt, and status. Elementor, Slider Revolution, media, menus, settings, users, and plugin changes are applied directly and are not in the undo history. Take a workspace snapshot first if you want to roll those back (snapshots include Elementor layouts and custom CSS).

== Installation ==

1. Upload `open-mcp.zip` under **Plugins → Add New → Upload Plugin** and activate it.
2. Open **Open MCP** in the admin menu.
3. Click **Rotate** next to Master Bearer Token and copy the token (it is shown only once), or create a per-client token under **Models & Clients**.
4. Point your MCP client at the endpoint URL shown on the dashboard with the header `Authorization: Bearer <token>`.
5. For OAuth clients, paste the endpoint URL into the client. Clients that support Dynamic Client Registration need nothing else. To use the static Client ID and Secret, first add the client's redirect URI under **OAuth allowed redirect URIs**.

== Frequently Asked Questions ==

= Which MCP protocol versions are supported? =

2024-11-05, 2025-03-26, 2025-06-18, and 2025-11-25. The server answers with the version the client asks for, or the newest one it supports.

= I upgraded and my old token still works, but I can't see it anymore. =

That's expected. Since 2.5.2, tokens are stored as hashes. Existing tokens keep working. To see a token again, rotate it and update your client.

= My Gemini or other OAuth app now says the redirect URI isn't allowed. =

Sign-ins with the static Client ID now require the app's exact redirect URI. The error page shows the URI; add it under **Dashboard → OAuth allowed redirect URIs**. Existing connections keep working.

= A tool says it is an advanced tool and is disabled. =

Enable **Advanced (dangerous) tools** on the dashboard. Only do this if you trust every connected client.

= Does uninstalling remove my data? =

Yes. Deleting the plugin from the Plugins screen drops the Open MCP tables and options on every site of a network.

== Screenshots ==

1. Dashboard with endpoint, tokens, and safety controls.
2. Models & Clients with per-client permission modes.
3. Web Editor approval queue with before/after diff.
4. Playground for running tools and JSON-RPC requests.

== Changelog ==

= 2.5.2 =
Security
* OAuth: exact redirect URI matching (static client needs an allowlist), mandatory PKCE S256, required client authentication for confidential clients, consent screen protected against clickjacking and shows where access is sent.
* OAuth: scopes enforced (mcp:read tokens are read-only), tokens stop working when the user is no longer an administrator, refresh tokens rotate and are bound to their client, revocation also revokes derived access tokens.
* OAuth: Dynamic Client Registration is rate limited, validates redirect URIs, caps stored clients, and prunes unused ones.
* Approval mode now blocks every write tool except proposals; clients can no longer approve their own edits.
* db_query_select is no longer read-only, is an advanced tool, and cannot read credential or plugin tables.
* Master token, client tokens, and OAuth client secrets are stored hashed.
* CORS defaults to off and reflects only allow-listed origins; requests from unknown browser origins are rejected.
* Audit log redacts secrets and truncates large arguments, and records which client made each call.
* The Application Passwords setting is now enforced. Same-site check for site_check_url_status fixed. options_set blocks core identity, role, and plugin options.

Fixes
* Backslashes are no longer stripped when saving posts, approving, undoing, restoring snapshots, or duplicating posts. Duplicating Elementor pages no longer corrupts their layout.
* Approve, reject, and undo now follow a proper state machine and refuse to overwrite content that changed since the edit (with an explicit force option).
* JSON-RPC batches are capped and malformed items return errors instead of fatals. Tool arguments are validated against their schema.

Improvements
* MCP protocol 2025-06-18 and 2025-11-25, tool titles and destructive hints, accurate capabilities.
* Daily cleanup of old logs and expired OAuth data; frequently written options are no longer autoloaded.
* Translation-ready admin screens, uninstall cleanup, multisite activation.

= 2.5.1 =
* Added revslider_set_slider_mode.

== Upgrade Notice ==

= 2.5.2 =
Important security release. Tokens become hidden after upgrade (they keep working). OAuth sign-ins with the static client need an allowed redirect URI. Advanced tools such as SQL are off until you enable them.
