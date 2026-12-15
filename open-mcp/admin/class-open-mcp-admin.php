<?php
/**
 * Open MCP wp-admin Interface
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Open_MCP_Admin {

	/** @var Open_MCP_Core */
	private $core;

	public function __construct( Open_MCP_Core $core ) {
		$this->core = $core;
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	public function add_menu() {
		add_menu_page(
			'Open MCP',
			'Open MCP',
			'manage_options',
			'open-mcp',
			array( $this, 'render_page' ),
			'dashicons-rest-api',
			58
		);
	}

	public function enqueue_assets( $hook ) {
		if ( 'toplevel_page_open-mcp' !== $hook ) {
			return;
		}
		wp_enqueue_style(
			'open-mcp-admin',
			OPEN_MCP_URL . 'admin/assets/admin.css',
			array(),
			OPEN_MCP_VERSION
		);
		wp_enqueue_script(
			'open-mcp-admin',
			OPEN_MCP_URL . 'admin/assets/admin.js',
			array(),
			OPEN_MCP_VERSION,
			true
		);
		wp_localize_script(
			'open-mcp-admin',
			'OpenMCPConfig',
			array(
				'restRoot' => esc_url_raw( rest_url( OPEN_MCP_NAMESPACE ) ),
				'rpcUrl'   => esc_url_raw( rest_url( OPEN_MCP_NAMESPACE . '/rpc' ) ),
				'nonce'    => wp_create_nonce( 'wp_rest' ),
				'version'  => OPEN_MCP_VERSION,
			)
		);
	}

	public function render_page() {
		?>
		<div class="wrap open-mcp-wrap">
			<div class="omcp-header">
				<div>
					<h1>Open MCP <span class="omcp-badge">v<?php echo esc_html( OPEN_MCP_VERSION ); ?></span></h1>
					<p class="omcp-subtitle">Modular Model Context Protocol Server &bull; Elementor &amp; Web Editor &bull; Multi-Model &amp; Clients &bull; Workspaces &bull; Playground</p>
				</div>
				<div class="omcp-header-right">
					<div class="omcp-status-pill" id="omcp-conn-pill" title="Active MCP Clients &amp; Models"><span class="omcp-dot"></span><span id="omcp-conn-pill-text">0 Connected</span></div>
					<div class="omcp-stats-bar" id="omcp-stats-bar">Loading...</div>
				</div>
			</div>

			<nav class="omcp-tabs" id="omcp-tabs">
				<button class="omcp-tab active" data-tab="dashboard">Dashboard &amp; Auth</button>
				<button class="omcp-tab" data-tab="clients">Models &amp; Clients <span class="omcp-pill omcp-pill-blue" id="omcp-clients-count">0</span></button>
				<button class="omcp-tab" data-tab="modules">Labs Modules</button>
				<button class="omcp-tab" data-tab="editor">Web Editor <span class="omcp-pill" id="omcp-pending-count">0</span></button>
				<button class="omcp-tab" data-tab="workspace">Workspace &amp; Snapshots</button>
				<button class="omcp-tab" data-tab="playground">Playground</button>
				<button class="omcp-tab" data-tab="logs">Audit Log</button>
			</nav>

			<div id="omcp-toast" class="omcp-toast" aria-live="polite"></div>

			<!-- TAB 1: DASHBOARD -->
			<section class="omcp-panel active" id="tab-dashboard">
				<div class="omcp-card omcp-access-card" id="omcp-access-card" style="margin-bottom:16px;">
					<div class="omcp-row-between">
						<div>
							<h2 style="margin-bottom:4px;">Connected Clients &amp; Active Access</h2>
							<p class="description" style="margin:0;">Live overview of every AI client, OAuth 2.1 app, and model with access to your WordPress MCP server.</p>
						</div>
						<button class="button" id="omcp-refresh-connections">Refresh Status</button>
					</div>
					<div class="omcp-metrics-row" id="omcp-metrics-row">
						<div class="omcp-metric"><span class="omcp-metric-num" id="m-active-conns">0</span><span class="omcp-metric-lbl">Connected Clients</span></div>
						<div class="omcp-metric"><span class="omcp-metric-num" id="m-oauth-grants">0</span><span class="omcp-metric-lbl">OAuth 2.1 Apps</span></div>
						<div class="omcp-metric"><span class="omcp-metric-num" id="m-client-tokens">0</span><span class="omcp-metric-lbl">Issued Client Tokens</span></div>
						<div class="omcp-metric"><span class="omcp-metric-num" id="m-models-count">0</span><span class="omcp-metric-lbl">Configured Models</span></div>
					</div>
					<div id="omcp-connections-list" class="omcp-list"></div>
				</div>
				<div class="omcp-grid-2">
					<div class="omcp-card">
						<h2>MCP Server Endpoint</h2>
						<label class="omcp-label">Streamable HTTP / JSON-RPC 2.0 URL</label>
						<div class="omcp-input-row">
							<input type="text" id="omcp-endpoint" readonly class="omcp-input" />
							<button class="button button-primary" id="omcp-copy-endpoint">Copy</button>
						</div>

						<label class="omcp-label" style="margin-top:16px;">Master Bearer Token (<code>Authorization: Bearer &lt;token&gt;</code>)</label>
						<div class="omcp-input-row">
							<input type="text" id="omcp-token" readonly class="omcp-input omcp-mono" />
							<button class="button" id="omcp-copy-token">Copy</button>
							<button class="button" id="omcp-rotate-token">Rotate</button>
						</div>


						<h3 style="margin-top:20px;">Gemini Custom Connected Apps (OAuth 2.1)</h3>
						<p class="description" style="margin-top:0;">Paste your MCP Server URL above into Gemini. Dynamic Client Registration is supported automatically, or expand <strong>Additional settings</strong> and paste these credentials:</p>
						<label class="omcp-label" style="margin-top:10px;">OAuth Client ID</label>
						<div class="omcp-input-row">
							<input type="text" id="omcp-oauth-client-id" readonly class="omcp-input omcp-mono" />
							<button class="button" id="omcp-copy-oauth-id">Copy</button>
						</div>
						<label class="omcp-label" style="margin-top:10px;">OAuth Client Secret</label>
						<div class="omcp-input-row">
							<input type="text" id="omcp-oauth-client-secret" readonly class="omcp-input omcp-mono" />
							<button class="button" id="omcp-copy-oauth-secret">Copy</button>
							<button class="button" id="omcp-rotate-oauth-secret">Rotate</button>
						</div>

						<h3 style="margin-top:20px;">Client Config Snippet (LM Studio / MCP Clients)</h3>
						<pre id="omcp-client-snippet" class="omcp-pre"></pre>
					</div>

					<div class="omcp-card">
						<h2>Safety &amp; Workflow Controls</h2>
						<div class="omcp-toggle-list">
							<label class="omcp-toggle-item">
								<input type="checkbox" id="set-enabled" />
								<div>
									<strong>Enable Open MCP Server</strong>
									<span>Accept incoming MCP JSON-RPC 2.0 requests at <code>/wp-json/open-mcp/v1/rpc</code>.</span>
								</div>
							</label>
							<label class="omcp-toggle-item">
								<input type="checkbox" id="set-require-approval" />
								<div>
									<strong>Web Editor Approval Mode</strong>
									<span>Stage post/page &amp; block edits into the Web Editor queue for diff review before publishing live.</span>
								</div>
							</label>
							<label class="omcp-toggle-item">
								<input type="checkbox" id="set-read-only" />
								<div>
									<strong>Read-Only Mode</strong>
									<span>Block all write/mutation tools globally while keeping all inspection &amp; audit tools active.</span>
								</div>
							</label>
							<label class="omcp-toggle-item">
								<input type="checkbox" id="set-audit-logging" />
								<div>
									<strong>Audit Logging</strong>
									<span>Record every MCP tool call, duration, and status in the Audit Log.</span>
								</div>
							</label>
							<label class="omcp-toggle-item">
								<input type="checkbox" id="set-query-token" />
								<div>
									<strong>Allow <code>?token=</code> Query Fallback</strong>
									<span>Optional fallback for clients that cannot send custom HTTP headers.</span>
								</div>
							</label>
						</div>
						<button class="button button-primary" id="omcp-save-settings" style="margin-top:16px;">Save Settings</button>
					</div>
				</div>
			</section>

			<!-- TAB 2: MODELS & CLIENTS -->
			<section class="omcp-panel" id="tab-clients">
				<div class="omcp-grid-2">
					<!-- LEFT: CONNECTED MCP CLIENTS -->
					<div class="omcp-card">
						<div class="omcp-row-between">
							<h2>Connected MCP Clients (Inbound)</h2>
							<button class="button" id="omcp-refresh-connections-tab">Refresh</button>
						</div>
						<h3 style="margin:10px 0 6px;font-size:13px;color:#374151;">Active Connected Sessions &amp; OAuth 2.1 Apps</h3>
						<div id="omcp-clients-active-connections" class="omcp-list" style="margin-bottom:18px;"></div>

						<h3 style="margin:16px 0 4px;font-size:13px;color:#374151;">Issue Per-Client Bearer Tokens (Optional)</h3>
						<p class="description">Create dedicated Bearer tokens with custom permission policies (Full Access, Approval Required, or Read-Only) for non-OAuth clients.</p>

						<div class="omcp-form-box">
							<div class="omcp-form-row">
								<div>
									<label class="omcp-label">Client Name</label>
									<input type="text" id="cli-name" class="omcp-input" placeholder="e.g. LM Studio (Mac Studio)" />
								</div>
								<div>
									<label class="omcp-label">Client Type</label>
									<select id="cli-type" class="omcp-input">
										<option value="gemini">Google Gemini (Connected Apps)</option>
										<option value="lmstudio">LM Studio / Local LLM</option>
										<option value="claude">Claude Desktop / Code</option>
										<option value="cursor">Cursor / VS Code</option>
										<option value="openai">ChatGPT / OpenAI</option>
										<option value="custom">Custom MCP Client</option>
									</select>
								</div>
							</div>
							<div class="omcp-form-row" style="margin-top:10px;">
								<div>
									<label class="omcp-label">Permission Mode</label>
									<select id="cli-mode" class="omcp-input">
										<option value="full">Full Access (Read &amp; Write)</option>
										<option value="approval">Approval Required (Queue Edits)</option>
										<option value="read_only">Read-Only (Inspection Only)</option>
									</select>
								</div>
								<div style="display:flex;align-items:flex-end;">
									<button class="button button-primary" id="cli-add-btn" style="width:100%;">+ Add MCP Client</button>
								</div>
							</div>
						</div>

						<div id="omcp-clients-list" class="omcp-list"></div>
					</div>

					<!-- RIGHT: AI MODELS & PROVIDERS -->
					<div class="omcp-card">
						<h2>AI Models &amp; Providers (Outbound)</h2>
						<p class="description">Register multiple cloud or local AI models (Gemini, LM Studio Qwen, OpenAI, Claude, Ollama, OpenRouter) and test connectivity directly from WordPress.</p>

						<div class="omcp-form-box">
							<div class="omcp-form-row">
								<div>
									<label class="omcp-label">Display Name</label>
									<input type="text" id="mod-label" class="omcp-input" placeholder="e.g. Gemini 2.5 Pro or Qwen MLX" />
								</div>
								<div>
									<label class="omcp-label">Provider Preset</label>
									<select id="mod-provider" class="omcp-input">
										<option value="gemini">Google Gemini</option>
										<option value="lmstudio">LM Studio (Local)</option>
										<option value="openai">OpenAI</option>
										<option value="anthropic">Anthropic Claude</option>
										<option value="ollama">Ollama (Local)</option>
										<option value="openrouter">OpenRouter</option>
										<option value="custom">Custom OpenAI-Compatible</option>
									</select>
								</div>
							</div>
							<div class="omcp-form-row" style="margin-top:10px;">
								<div>
									<label class="omcp-label">Model ID</label>
									<input type="text" id="mod-model-id" class="omcp-input omcp-mono" placeholder="e.g. gemini-2.5-pro" />
								</div>
								<div>
									<label class="omcp-label">API Key (optional for local)</label>
									<input type="password" id="mod-api-key" class="omcp-input omcp-mono" placeholder="AIza... / sk-... / leave blank" />
								</div>
							</div>
							<div style="margin-top:10px;">
								<label class="omcp-label">API Endpoint URL</label>
								<input type="text" id="mod-endpoint" class="omcp-input omcp-mono" value="https://generativelanguage.googleapis.com/v1beta/openai/chat/completions" />
							</div>
							<div class="omcp-row-between" style="margin-top:12px;">
								<label style="font-size:12px;font-weight:600;">
									<input type="checkbox" id="mod-is-default" /> Set as default model
								</label>
								<button class="button button-primary" id="mod-add-btn">+ Add Model</button>
							</div>
						</div>

						<div id="omcp-models-list" class="omcp-list"></div>
					</div>
				</div>
			</section>

			<!-- TAB 3: MODULES -->
			<section class="omcp-panel" id="tab-modules">
				<div class="omcp-card">
					<div class="omcp-row-between">
						<div>
							<h2>Labs Modules</h2>
							<p class="description">Toggle individual tool groups on or off to keep your MCP tool surface focused.</p>
						</div>
						<button class="button button-primary" id="omcp-save-modules">Save Module Selection</button>
					</div>
					<div class="omcp-modules-grid" id="omcp-modules-grid"></div>
				</div>
			</section>

			<!-- TAB 4: WEB EDITOR -->
			<section class="omcp-panel" id="tab-editor">
				<div class="omcp-card">
					<div class="omcp-row-between">
						<div>
							<h2>Web Editor &mdash; Approval Queue &amp; Undo History</h2>
							<p class="description">Review MCP-proposed content edits side-by-side, approve or reject them, or roll back any applied edit.</p>
						</div>
						<button class="button" id="omcp-refresh-edits">Refresh</button>
					</div>
					<div id="omcp-edits-list" class="omcp-list"></div>
				</div>
			</section>

			<!-- TAB 5: WORKSPACE -->
			<section class="omcp-panel" id="tab-workspace">
				<div class="omcp-grid-2">
					<div class="omcp-card">
						<h2>Create Workspace</h2>
						<label class="omcp-label">Workspace Name</label>
						<input type="text" id="ws-name" class="omcp-input" placeholder="e.g. Portfolio Redesign" />
						<label class="omcp-label" style="margin-top:10px;">Description</label>
						<textarea id="ws-desc" class="omcp-textarea" rows="2" placeholder="Pages, assets, and snapshots for this sprint..."></textarea>
						<button class="button button-primary" id="ws-create-btn" style="margin-top:10px;">Create Workspace</button>

						<h3 style="margin-top:20px;">Saved Workspaces</h3>
						<div id="omcp-workspaces-list" class="omcp-list"></div>
					</div>
					<div class="omcp-card">
						<div class="omcp-row-between">
							<h2>Snapshots &amp; Rollback</h2>
							<button class="button button-primary" id="ws-quick-snapshot">Take Site Snapshot</button>
						</div>
						<p class="description">Restore posts, pages, Elementor layouts, and custom CSS to any captured snapshot in one click.</p>
						<div id="omcp-snapshots-list" class="omcp-list"></div>
					</div>
				</div>
			</section>

			<!-- TAB 6: PLAYGROUND -->
			<section class="omcp-panel" id="tab-playground">
				<div class="omcp-grid-playground">
					<div class="omcp-card">
						<h2>Tools Catalog</h2>
						<input type="text" id="pg-search" class="omcp-input" placeholder="Filter 166+ tools..." />
						<div id="pg-tools-list" class="omcp-tools-list"></div>
					</div>
					<div class="omcp-card">
						<div class="omcp-row-between">
							<h2 id="pg-selected-title">Select a Tool or Run JSON-RPC</h2>
							<span id="pg-meta-badge" class="omcp-badge"></span>
						</div>
						<p id="pg-selected-desc" class="description">Pick any tool on the left to inspect its JSON Schema and execute it live.</p>

						<label class="omcp-label">Arguments (JSON)</label>
						<textarea id="pg-args" class="omcp-textarea omcp-mono" rows="7">{}</textarea>
						<div class="omcp-btn-row" style="margin-top:10px;">
							<button class="button button-primary" id="pg-run-tool">Run Tool</button>
							<button class="button" id="pg-rpc-init">Test RPC: initialize</button>
							<button class="button" id="pg-rpc-list">Test RPC: tools/list</button>
						</div>

						<label class="omcp-label" style="margin-top:16px;">Output <span id="pg-timing"></span></label>
						<pre id="pg-output" class="omcp-pre omcp-output">Ready.</pre>
					</div>
				</div>
			</section>

			<!-- TAB 7: AUDIT LOG -->
			<section class="omcp-panel" id="tab-logs">
				<div class="omcp-card">
					<div class="omcp-row-between">
						<h2>Audit Log</h2>
						<div>
							<button class="button" id="omcp-refresh-logs">Refresh</button>
							<button class="button" id="omcp-clear-logs">Clear Logs</button>
						</div>
					</div>
					<table class="widefat striped" id="omcp-logs-table">
						<thead>
							<tr>
								<th>Time</th>
								<th>Tool</th>
								<th>Status</th>
								<th>Duration</th>
								<th>Args</th>
							</tr>
						</thead>
						<tbody id="omcp-logs-body"></tbody>
					</table>
				</div>
			</section>
		</div>
		<?php
	}
}
