=== Open MCP ===
Contributors: hunterboone
Tags: mcp, model-context-protocol, ai, oauth, elementor
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 2.5.6
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Turn WordPress into a Model Context Protocol server: 174 tools, OAuth 2.1, approval queue with undo, Elementor editing, and workspace snapshots.

== Description ==

Open MCP turns your WordPress site into a Model Context Protocol (MCP) server at `/wp-json/open-mcp/v1/rpc` (JSON-RPC 2.0 over Streamable HTTP), so AI clients such as Claude, Gemini, Cursor, and LM Studio can read and manage your site.

**Features**

* 174 tools in 14 modules you can switch on and off: content, Gutenberg blocks, Elementor, Slider Revolution, media, taxonomies, users, comments, menus, themes and plugins, settings, SEO, workspaces, and a playground.
* Authentication by master token, per-client tokens (Full, Approval Required, or Read-Only), WordPress Application Passwords, or OAuth 2.1 with PKCE and Dynamic Client Registration.
* Web Editor approval queue: clients in Approval mode can only propose post and block edits; an administrator reviews a before/after diff and approves or rejects.
* Undo history for post title, content, excerpt, and status changes made through MCP.
* Workspaces and snapshots of posts, pages, Elementor layouts, and custom CSS, with one-click restore.
* Usage limits: see how many tool calls each connection (the master token, each client token, each OAuth app) makes, and cap any of them at a number of calls per hour, day, or month. Usage bars appear under Models & Clients and in a wp-admin Dashboard widget that also shows pending approvals and recent activity.
* Audit log of every tool call (arguments are redacted and truncated), with automatic retention.
* Playground in wp-admin for running any tool or raw JSON-RPC request.

**Security model**

* Every MCP request runs with administrator capabilities. Only give tokens to clients you trust with your whole site.
* Tokens and client secrets are stored as hashes and shown once, when created or rotated.
* Read-Only and Approval modes are enforced for every tool, not just content tools. Approval-mode clients cannot approve their own edits.
* OAuth redirect URIs must match exactly; PKCE (S256) is required; refresh tokens rotate on every use; the consent screen cannot be framed.
* "Advanced tools" (SQL SELECT, option writes, user meta writes, cron scheduling, plugin activation) are off until an administrator enables them. Even then, credential tables and core options such as `siteurl`, `active_plugins`, and user roles are blocked.
* CORS is off by default. Add specific origins only if you use a browser-based MCP client.

**Advanced tools and the SQL SELECT tool**

Eight tools are "advanced": db_query_select, options_set, options_delete, users_set_meta, cron_schedule_single, cron_unschedule, plugins_activate, and plugins_deactivate. They are off by default. They only run after an administrator ticks **Advanced (dangerous) tools** on the Open MCP dashboard, and only for a WordPress account with the `manage_options` capability. Read-Only clients, Approval-mode clients, and OAuth tokens with only the `mcp:read` scope cannot use them even then.

db_query_select runs one SQL query against your site's database and returns at most 500 rows. It is meant for reading plugin data that has no other tool:

* The query must start with SELECT and be a single statement. Semicolons, SQL comments, `@` variables, and keywords that write, read files, lock, or stall (such as INSERT, UPDATE, DELETE, DROP, INTO OUTFILE, LOAD_FILE, SLEEP) are refused.
* Tables that hold credentials or secrets are refused: users, usermeta, options, sitemeta, and signups (on every site of a network), Open MCP's own tables, and any table whose name contains api_keys, sessions, tokens, password, secret, credential, or license. Open MCP's tokens and WordPress password hashes live in these tables. The database's system schemas (information_schema, mysql, performance_schema, sys) are refused too.
* On MySQL and MariaDB the query runs inside a READ ONLY transaction that is rolled back afterwards, so the database server itself refuses any write, even one made by a stored function. If the server cannot start a read-only transaction, the query is not run.
* Every call, including refused ones, is recorded in the audit log while audit logging is on (the default).

**What undo covers**

Undo and the approval queue cover post and page title, content, excerpt, and status. Elementor, Slider Revolution, media, menus, settings, users, and plugin changes are applied directly and are not in the undo history. Take a workspace snapshot first if you want to roll those back (snapshots include Elementor layouts and custom CSS).

== Installation ==

1. Install Open MCP from **Plugins → Add New** (search for "Open MCP"), or upload `open-mcp.zip` under **Plugins → Add New → Upload Plugin**, and activate it.
2. Open **Open MCP** in the admin menu.
3. Click **Rotate** next to Master Bearer Token and copy the token (it is shown only once), or create a per-client token under **Models & Clients**.
4. Point your MCP client at the endpoint URL shown on the dashboard with the header `Authorization: Bearer <token>`.
5. For OAuth clients, paste the endpoint URL into the client. Clients that support Dynamic Client Registration need nothing else. To use the static Client ID and Secret, first add the client's redirect URI under **OAuth allowed redirect URIs**.

== External services ==

Open MCP is a server: AI clients connect to your site, and the plugin does not contact any outside service on its own. It sends no usage data, telemetry, or update checks anywhere.

The one exception is the **Test** button under **Models & Clients**. When an administrator saves a model entry and clicks Test, the plugin sends one small request ("ping", with the model ID and the API key you entered) to the endpoint URL saved in that entry, and shows whether it answered. Nothing is sent until you click Test, and nothing is sent to any service you have not configured. Model entries are only labels and test targets; the plugin does not send your site content to them.

The endpoint presets in that form point to these services:

* Google Gemini API (generativelanguage.googleapis.com): [Terms](https://ai.google.dev/gemini-api/terms), [Privacy Policy](https://policies.google.com/privacy)
* OpenAI API (api.openai.com): [Terms of Use](https://openai.com/policies/terms-of-use/), [Privacy Policy](https://openai.com/policies/privacy-policy/)
* Anthropic API (api.anthropic.com): [Commercial Terms](https://www.anthropic.com/legal/commercial-terms), [Privacy Policy](https://www.anthropic.com/legal/privacy)
* OpenRouter (openrouter.ai): [Terms of Service](https://openrouter.ai/terms), [Privacy Policy](https://openrouter.ai/privacy)
* LM Studio and Ollama presets point to software running on your own computer (localhost), not to an outside service.
* Custom: any endpoint you enter; that provider's own terms apply.

== Privacy ==

Open MCP stores, in your own database: an audit log of tool calls (tool name, client, redacted and truncated arguments, and a result summary), a list of connected clients (name, user agent, last IP address, call count, first and last seen), per-connection call counters and usage limits, pending and past Web Editor edits, workspace snapshots, and OAuth client registrations. Audit log entries are deleted automatically after the log retention period (30 days by default), and call counters after 40 days. Deleting the plugin removes all of this data.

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

= 2.5.6 =
WordPress.org Plugin Directory readiness.

* Readme: new External services section describing the model Test button (the only outbound request) and linking each preset provider's terms and privacy policy, and a Privacy section listing what the plugin stores.
* The widgets_list_sidebars tool no longer calls wp_get_sidebars_widgets(), which core marks as private; it reads the sidebars_widgets option instead. Output is unchanged.
* db_query_select now runs inside a READ ONLY transaction on MySQL and MariaDB and is rolled back afterwards, so the database refuses writes made through stored functions, which the keyword checks could not see. The readme describes the advanced tools and their limits.
* The Open MCP Dashboard widget now appears at the top of the wp-admin Dashboard instead of under the other widgets. A position you set by dragging it is kept. You can still hide it under Screen Options.
* Removed the hidden languages/.gitkeep file and the Domain Path header. Translations come from translate.wordpress.org.
* Usage and limits now cover every connection, not just client tokens: the master token and each OAuth app (such as Claude or Gemini) are listed with their own usage bar and can be given a limit. New Usage & Limits section at the top of Models & Clients; the Dashboard widget lists every connection, with a link to set a limit where there is none.
* On upgrade, this month's usage is filled in once from the audit log, so the counters don't start at zero.
* Plugin Check (2.2.0) reports no errors.

= 2.5.5 =
* New: per-client usage limits. Give a client token a maximum number of tool calls per hour, day, or month under Models & Clients. Calls over the limit are refused with a message saying when the limit resets, and are recorded in the audit log as blocked. 0 means no limit.
* New: usage bar for every client token (used, limit, time until reset), with Save Limit and Reset Usage buttons.
* New: "Open MCP" widget on the wp-admin Dashboard for administrators: server status, calls this hour, today and this month, usage bars for the clients closest to their limit, pending approvals, and the latest tool calls.
* Tool calls are now counted per connection in a new table (open_mcp_usage). Counters older than 40 days are pruned daily and removed on uninstall.
* Limits apply to client tokens. The master token, OAuth apps, and Application Passwords are counted but not limited.

= 2.5.4 =
Tested against Elementor 4.4.3 on a live local site, and every remaining module was exercised with normal and hostile input.

Elementor
* Edits made through the tools now show on the live page. Elementor's cached page HTML was not cleared, so visitors kept seeing the old layout.
* Elementor 4 atomic layouts (e-flexbox, e-div-block, e-grid) are accepted at the top level, and elements can be added inside nested widgets such as tabs and accordions.
* Widget types the site's Elementor does not have are reported with a warning instead of silently not rendering.
* elementor_update_page_settings returns an error when nothing was passed instead of reporting success.

Security
* wp_get_post_meta redacts credential-looking meta values (payment keys, API keys, tokens, passwords), which read-only clients could read.
* HTML written by the Elementor and Slider Revolution tools is filtered for accounts without the unfiltered_html capability (site administrators on multisite).

Fixes
* comments_create refused for missing posts and empty content; a comment posted under another name is no longer attributed to the acting administrator. Comment tools return an error for missing comments, and approving an approved comment succeeds.
* seo_set_post_meta no longer writes meta for posts that do not exist.
* wp_restore_post reports the status the post was restored to.
* Integration suite grown to 326 checks, including real Elementor rendering.

= 2.5.3 =
Security
* CORS: WordPress core's own headers were overriding the plugin's, so any website origin was reflected with credentials allowed. Open MCP routes now send CORS headers only for allow-listed origins and never allow credentials.
* Every tool now checks a WordPress capability of the acting account, and tools/list only shows tools the client can actually call.
* Users: creating, promoting, changing the email or role of, or deleting administrator-level accounts requires "Advanced tools". A client cannot change its own role or delete its own account. Credential, session and role user meta can no longer be read or written, and an empty meta key no longer dumps all meta.
* Options and transients: secret values inside option arrays are redacted, more credential options are protected, and cron_unschedule is an advanced tool.
* db_query_select: quoted schema names (`information_schema`.`tables`), user variables, and credential or token tables of other plugins are blocked.
* OAuth: redirect URIs with user info, backslashes or control characters are refused; the consent nonce is bound to the request; authorization codes are single-use even under concurrent requests; a replayed refresh token revokes the whole token chain; tokens of deleted clients stop working; unused registrations are evicted when the client table is full.
* The Application Passwords switch now also covers the admin REST routes. The anonymous discovery response no longer reveals the plugin version or tool count.
* menus_delete_item can only delete menu items (it could delete any post). Attachment file-pointer meta is protected. Custom CSS rejects markup. Base64 uploads are checked against the real file type. playground_run_wp_query can no longer bypass its result limit.

Fixes
* wp_schedule_post published drafts immediately instead of scheduling them; it now schedules correctly and refuses past dates.
* Post status and post type are validated on create, update, bulk update and proposed edits.
* Elementor: corrupt stored data is never overwritten, find and replace only touches widget settings, widgets cannot be parents or top-level, page templates are validated, and the site-wide CSS cache is no longer flushed on every edit.
* Slider Revolution: JSON objects keep their shape on save, set_slider_mode only changes what you pass, set_slide_bg_image needs slide_id or all_slides, replace_slide_text has a dry_run option, and failed encodes are never written.
* Workspaces: restoring a snapshot first takes an automatic backup snapshot, restores Elementor state exactly (including removing it), and reports posts it could not restore. Snapshot diff includes Elementor layout and template. New tool workspace_delete_snapshot.
* Duplicated posts no longer copy stale Elementor CSS, edit locks or old slugs, and keep their terms. menus_update_item keeps the existing link. taxonomies_merge_terms refuses to merge a term into itself.
* 174 tools. Integration test suite added to the repository (tests/integration).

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

= 2.5.6 =
Readme and packaging updates for the WordPress.org Plugin Directory, and a stricter read-only guard for the advanced SQL SELECT tool.

= 2.5.5 =
Adds per-client usage limits with a usage bar, and a wp-admin Dashboard widget. No action needed; existing clients stay unlimited.

= 2.5.4 =
Fixes Elementor edits not appearing on the live page, adds Elementor 4 layout support, and redacts credential-looking post meta.

= 2.5.3 =
Security release: fixes cross-origin (CORS) exposure and several privilege and data-leak issues. Administrator-level user changes and cron_unschedule now need Advanced tools; revslider_set_slide_bg_image needs slide_id or all_slides.

= 2.5.2 =
Important security release. Tokens become hidden after upgrade (they keep working). OAuth sign-ins with the static client need an allowed redirect URI. Advanced tools such as SQL are off until you enable them.
