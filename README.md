# Open WordPress MCP

**Open MCP** is a WordPress plugin that turns a WordPress site into a [Model Context Protocol](https://modelcontextprotocol.io) server, so AI clients such as Claude, Gemini, Cursor, and LM Studio can read and manage the site.

- 174 tools in 14 modules (content, Gutenberg blocks, Elementor, Slider Revolution, media, taxonomies, users, comments, menus, themes/plugins, settings, SEO, workspaces, playground)
- Auth: master token, per-client tokens (Full / Approval / Read-Only), Application Passwords, OAuth 2.1 with PKCE and Dynamic Client Registration
- Web Editor approval queue with undo, workspace snapshots, audit log
- Per-client usage limits (tool calls per hour, day, or month) with usage bars, and a wp-admin Dashboard widget

The plugin lives in [`open-mcp/`](open-mcp). See [`open-mcp/readme.txt`](open-mcp/readme.txt) for features, the security model, FAQ, and changelog.

## Install

Zip the `open-mcp` folder (or download a release zip) and upload it under **Plugins → Add New → Upload Plugin**.

```sh
zip -r open-mcp.zip open-mcp -x '*.DS_Store'
```

## Development

Coding standards (WordPress-Extra + PHP 7.4 compatibility):

```sh
composer global require wp-coding-standards/wpcs phpcompatibility/phpcompatibility-wp
phpcs --standard=phpcs.xml.dist
```

## License

GPL-2.0-or-later

## Tests

`tests/integration/run.py` runs about 360 end-to-end checks (auth, client modes, usage limits, capabilities, OAuth, CORS, and every module, plus real Elementor rendering when Elementor is active) against a disposable local WordPress site with WP-CLI. It creates and deletes content, so never point it at a live site.

```
WP_CLI="wp --path=/path/to/site" BASE=http://localhost:8089 ADMIN_USER=admin ADMIN_PASS=... python3 tests/integration/run.py
```
