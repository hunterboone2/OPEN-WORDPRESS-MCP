=== Open MCP ===
Contributors: hunterboone
Tags: mcp, model-context-protocol, ai, wordpress-api, developer-tools
Requires at least: 6.0
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 2.5.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Open-source Model Context Protocol (MCP) server for WordPress featuring 173 modular tools, multi-client & multi-model management, full Elementor Website Builder read/write design tools, Web Editor approval & undo, Workspaces & Snapshots, and an interactive Playground.

== Description ==

Open MCP turns your WordPress site into a standards-compliant Model Context Protocol (MCP) JSON-RPC 2.0 server at `/wp-json/open-mcp/v1/rpc`.

Key features:
* Single Core Engine + 14 toggleable Labs Modules (173 tools total)
* Elementor Website Builder module: read/write `_elementor_data` layouts, add Flexbox containers & widgets, update styles, inspect Global Kit tokens, list templates, and flush Elementor CSS cache
* Web Editor with Gutenberg block-level editing, Approval Queue (before/after diff), and one-click Undo
* Advanced Workspaces with pinned items, project notes, full Snapshots (including Elementor layouts), diffing, and one-click Restore
* Interactive Playground for testing all 173 tools, JSON-RPC 2.0 requests, WP_Query, blocks, and shortcodes
* Built-in Audit Log, Read-Only Mode, and Bearer Token authentication

== Installation ==

1. Upload `open-mcp.zip` via **Plugins -> Add New -> Upload Plugin** in WordPress.
2. Activate **Open MCP**.
3. Open **Open MCP** in the WordPress admin sidebar to copy your RPC endpoint URL and Bearer token.
