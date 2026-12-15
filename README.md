# Open WordPress MCP

**Open MCP** is a WordPress plugin that turns a WordPress site into a [Model Context Protocol](https://modelcontextprotocol.io) server, so AI clients such as Claude, Gemini, Cursor, and LM Studio can read and manage the site.

- 173 tools in 14 modules (content, Gutenberg blocks, Elementor, Slider Revolution, media, taxonomies, users, comments, menus, themes/plugins, settings, SEO, workspaces, playground)
- Auth: master token, per-client tokens (Full / Approval / Read-Only), Application Passwords, OAuth 2.1 with PKCE and Dynamic Client Registration
- Web Editor approval queue with undo, workspace snapshots, audit log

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
