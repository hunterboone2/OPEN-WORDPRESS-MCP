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
		add_action( 'wp_dashboard_setup', array( $this, 'add_dashboard_widget' ) );
	}

	/**
	 * Register the wp-admin Dashboard widget (administrators only).
	 */
	public function add_dashboard_widget() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		wp_add_dashboard_widget( 'open_mcp_dashboard_widget', __( 'Open MCP', 'open-mcp' ), array( $this, 'render_dashboard_widget' ), null, null, 'normal', 'high' );
	}

	/**
	 * One usage bar: "used / limit" with a colored track, or a plain count when there is no limit.
	 *
	 * @param string $label Client name.
	 * @param array  $usage Usage summary from Open_MCP_Core::client_usage_summary().
	 */
	private function render_usage_bar( $label, $usage, $kind = 'client' ) {
		$kinds   = array(
			'master' => '',
			'client' => __( 'client token', 'open-mcp' ),
			'oauth'  => __( 'OAuth app', 'open-mcp' ),
		);
		$periods = array(
			'hour'  => __( 'this hour', 'open-mcp' ),
			'day'   => __( 'today', 'open-mcp' ),
			'month' => __( 'this month', 'open-mcp' ),
		);
		$level   = $usage['percent'] >= 90 ? 'high' : ( $usage['percent'] >= 75 ? 'mid' : 'low' );
		echo '<div class="omcp-w-usage">';
		echo '<div class="omcp-w-usage-head"><span><strong>' . esc_html( $label ) . '</strong> <span class="omcp-w-kind">' . esc_html( isset( $kinds[ $kind ] ) ? $kinds[ $kind ] : '' ) . '</span></span><span>';
		if ( $usage['limit'] > 0 ) {
			/* translators: 1: calls used, 2: call limit, 3: period, for example "today". */
			echo esc_html( sprintf( __( '%1$s / %2$s calls %3$s', 'open-mcp' ), number_format_i18n( $usage['used'] ), number_format_i18n( $usage['limit'] ), $periods[ $usage['period'] ] ) );
		} else {
			/* translators: %s: number of calls. */
			echo esc_html( sprintf( __( '%1$s today · %2$s this month', 'open-mcp' ), number_format_i18n( $usage['day'] ), number_format_i18n( $usage['month'] ) ) );
		}
		echo '</span></div>';
		if ( $usage['limit'] > 0 ) {
			printf(
				'<div class="omcp-w-track" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="%1$d" aria-label="%2$s"><div class="omcp-w-fill omcp-w-fill-%3$s" style="width:%1$d%%"></div></div>',
				(int) $usage['percent'],
				esc_attr( $label ),
				esc_attr( $level )
			);
			echo '<div class="omcp-w-usage-foot">';
			if ( $usage['used'] >= $usage['limit'] ) {
				/* translators: %s: time until reset, for example "5 hours". */
				echo esc_html( sprintf( __( 'Limit reached. Resets in %s.', 'open-mcp' ), $usage['resets_in'] ) );
			} else {
				/* translators: %s: time until reset, for example "5 hours". */
				echo esc_html( sprintf( __( 'Resets in %s', 'open-mcp' ), $usage['resets_in'] ) );
			}
			echo '</div>';
		} else {
			echo '<div class="omcp-w-usage-foot">' . esc_html__( 'No limit.', 'open-mcp' ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=open-mcp#clients' ) ) . '">' . esc_html__( 'Set one', 'open-mcp' ) . '</a></div>';
		}
		echo '</div>';
	}

	/**
	 * Dashboard widget: server status, call volume, per-client usage bars, pending approvals, recent activity.
	 */
	public function render_dashboard_widget() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$data = $this->core->get_dashboard_summary();
		$url  = admin_url( 'admin.php?page=open-mcp' );

		echo '<div class="omcp-widget">';

		echo '<p class="omcp-w-status">';
		if ( $data['enabled'] ) {
			echo '<span class="omcp-w-pill omcp-w-pill-on">' . esc_html__( 'Server on', 'open-mcp' ) . '</span>';
		} else {
			echo '<span class="omcp-w-pill omcp-w-pill-off">' . esc_html__( 'Server off', 'open-mcp' ) . '</span>';
		}
		if ( $data['read_only'] ) {
			echo ' <span class="omcp-w-pill">' . esc_html__( 'Read-only', 'open-mcp' ) . '</span>';
		}
		if ( $data['approval'] ) {
			echo ' <span class="omcp-w-pill">' . esc_html__( 'Approval mode', 'open-mcp' ) . '</span>';
		}
		echo '</p>';

		echo '<div class="omcp-w-stats">';
		$stats = array(
			array( $data['calls']['hour'], __( 'Calls this hour', 'open-mcp' ) ),
			array( $data['calls']['day'], __( 'Calls today', 'open-mcp' ) ),
			array( $data['calls']['month'], __( 'Calls this month', 'open-mcp' ) ),
			array( $data['pending'], __( 'Pending approvals', 'open-mcp' ) ),
		);
		foreach ( $stats as $stat ) {
			echo '<div class="omcp-w-stat"><span class="omcp-w-num">' . esc_html( number_format_i18n( $stat[0] ) ) . '</span><span class="omcp-w-lbl">' . esc_html( $stat[1] ) . '</span></div>';
		}
		echo '</div>';

		if ( $data['pending'] > 0 ) {
			echo '<p class="omcp-w-notice">';
			/* translators: %s: number of edits. */
			echo esc_html( sprintf( _n( '%s edit is waiting for your review.', '%s edits are waiting for your review.', $data['pending'], 'open-mcp' ), number_format_i18n( $data['pending'] ) ) );
			echo ' <a href="' . esc_url( $url . '#editor' ) . '">' . esc_html__( 'Review', 'open-mcp' ) . '</a></p>';
		}

		echo '<h3>' . esc_html__( 'Usage by connection', 'open-mcp' ) . '</h3>';
		if ( empty( $data['clients'] ) ) {
			echo '<p class="description">' . esc_html__( 'Nothing connected yet. Once an AI client signs in or uses a token, its usage appears here.', 'open-mcp' ) . '</p>';
		} else {
			foreach ( array_slice( $data['clients'], 0, 5 ) as $client ) {
				$this->render_usage_bar( $client['name'], $client['usage'], $client['kind'] );
			}
			if ( count( $data['clients'] ) > 5 ) {
				/* translators: %s: number of connections not shown. */
				echo '<p class="description">' . esc_html( sprintf( __( 'And %s more.', 'open-mcp' ), number_format_i18n( count( $data['clients'] ) - 5 ) ) ) . '</p>';
			}
		}

		echo '<h3>' . esc_html__( 'Recent activity', 'open-mcp' ) . '</h3>';
		if ( ! $data['audit_logging'] ) {
			echo '<p class="description">' . esc_html__( 'Audit logging is off.', 'open-mcp' ) . '</p>';
		} elseif ( empty( $data['recent'] ) ) {
			echo '<p class="description">' . esc_html__( 'No tool calls recorded yet.', 'open-mcp' ) . '</p>';
		} else {
			echo '<ul class="omcp-w-recent">';
			foreach ( $data['recent'] as $row ) {
				$stamp = strtotime( get_gmt_from_date( $row['time'] ) . ' UTC' );
				echo '<li><code>' . esc_html( $row['tool'] ) . '</code> ';
				echo '<span class="omcp-w-st omcp-w-st-' . esc_attr( 'ok' === $row['status'] ? 'ok' : 'bad' ) . '">' . esc_html( $row['status'] ) . '</span> ';
				echo '<span class="omcp-w-meta">' . esc_html( $row['client'] ) . ' · ';
				/* translators: %s: time span, for example "5 mins". */
				echo esc_html( sprintf( __( '%s ago', 'open-mcp' ), human_time_diff( $stamp ? $stamp : time(), time() ) ) );
				echo '</span></li>';
			}
			echo '</ul>';
		}

		echo '<p class="omcp-w-links"><a class="button button-primary" href="' . esc_url( $url ) . '">' . esc_html__( 'Open MCP dashboard', 'open-mcp' ) . '</a> <a class="button" href="' . esc_url( $url . '#clients' ) . '">' . esc_html__( 'Manage limits', 'open-mcp' ) . '</a></p>';
		echo '</div>';
	}

	public function add_menu() {
		add_menu_page(
			__( 'Open MCP', 'open-mcp' ),
			__( 'Open MCP', 'open-mcp' ),
			'manage_options',
			'open-mcp',
			array( $this, 'render_page' ),
			'dashicons-rest-api',
			58
		);
	}

	public function enqueue_assets( $hook ) {
		if ( 'index.php' === $hook && current_user_can( 'manage_options' ) ) {
			wp_enqueue_style( 'open-mcp-widget', OPEN_MCP_URL . 'admin/assets/widget.css', array(), OPEN_MCP_VERSION );
			return;
		}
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
			array( 'wp-i18n' ),
			OPEN_MCP_VERSION,
			true
		);
		wp_set_script_translations( 'open-mcp-admin', 'open-mcp', OPEN_MCP_PATH . 'languages' );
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
					<h1><?php esc_html_e( 'Open MCP', 'open-mcp' ); ?> <span class="omcp-badge">v<?php echo esc_html( OPEN_MCP_VERSION ); ?></span></h1>
					<p class="omcp-subtitle"><?php esc_html_e( 'Modular Model Context Protocol Server • Elementor & Web Editor • Multi-Model & Clients • Workspaces • Playground', 'open-mcp' ); ?></p>
				</div>
				<div class="omcp-header-right">
					<div class="omcp-status-pill" id="omcp-conn-pill" title="<?php esc_attr_e( 'Active MCP Clients & Models', 'open-mcp' ); ?>"><span class="omcp-dot"></span><span id="omcp-conn-pill-text"><?php esc_html_e( '0 Connected', 'open-mcp' ); ?></span></div>
					<div class="omcp-stats-bar" id="omcp-stats-bar"><?php esc_html_e( 'Loading...', 'open-mcp' ); ?></div>
				</div>
			</div>

			<nav class="omcp-tabs" id="omcp-tabs">
				<button class="omcp-tab active" data-tab="dashboard"><?php esc_html_e( 'Dashboard & Auth', 'open-mcp' ); ?></button>
				<button class="omcp-tab" data-tab="clients"><?php esc_html_e( 'Models & Clients', 'open-mcp' ); ?> <span class="omcp-pill omcp-pill-blue" id="omcp-clients-count">0</span></button>
				<button class="omcp-tab" data-tab="modules"><?php esc_html_e( 'Labs Modules', 'open-mcp' ); ?></button>
				<button class="omcp-tab" data-tab="editor"><?php esc_html_e( 'Web Editor', 'open-mcp' ); ?> <span class="omcp-pill" id="omcp-pending-count">0</span></button>
				<button class="omcp-tab" data-tab="workspace"><?php esc_html_e( 'Workspace & Snapshots', 'open-mcp' ); ?></button>
				<button class="omcp-tab" data-tab="playground"><?php esc_html_e( 'Playground', 'open-mcp' ); ?></button>
				<button class="omcp-tab" data-tab="logs"><?php esc_html_e( 'Audit Log', 'open-mcp' ); ?></button>
			</nav>

			<div id="omcp-toast" class="omcp-toast" aria-live="polite"></div>

			<!-- TAB 1: DASHBOARD -->
			<section class="omcp-panel active" id="tab-dashboard">
				<div class="omcp-card omcp-access-card" id="omcp-access-card" style="margin-bottom:16px;">
					<div class="omcp-row-between">
						<div>
							<h2 style="margin-bottom:4px;"><?php esc_html_e( 'Connected Clients & Active Access', 'open-mcp' ); ?></h2>
							<p class="description" style="margin:0;"><?php esc_html_e( 'Live overview of every AI client, OAuth 2.1 app, and model with access to your WordPress MCP server.', 'open-mcp' ); ?></p>
						</div>
						<button class="button" id="omcp-refresh-connections"><?php esc_html_e( 'Refresh Status', 'open-mcp' ); ?></button>
					</div>
					<div class="omcp-metrics-row" id="omcp-metrics-row">
						<div class="omcp-metric"><span class="omcp-metric-num" id="m-active-conns">0</span><span class="omcp-metric-lbl"><?php esc_html_e( 'Connected Clients', 'open-mcp' ); ?></span></div>
						<div class="omcp-metric"><span class="omcp-metric-num" id="m-oauth-grants">0</span><span class="omcp-metric-lbl"><?php esc_html_e( 'OAuth 2.1 Apps', 'open-mcp' ); ?></span></div>
						<div class="omcp-metric"><span class="omcp-metric-num" id="m-client-tokens">0</span><span class="omcp-metric-lbl"><?php esc_html_e( 'Issued Client Tokens', 'open-mcp' ); ?></span></div>
						<div class="omcp-metric"><span class="omcp-metric-num" id="m-models-count">0</span><span class="omcp-metric-lbl"><?php esc_html_e( 'Configured Models', 'open-mcp' ); ?></span></div>
					</div>
					<div id="omcp-connections-list" class="omcp-list"></div>
				</div>
				<div class="omcp-grid-2">
					<div class="omcp-card">
						<h2><?php esc_html_e( 'MCP Server Endpoint', 'open-mcp' ); ?></h2>
						<label class="omcp-label"><?php esc_html_e( 'Streamable HTTP / JSON-RPC 2.0 URL', 'open-mcp' ); ?></label>
						<div class="omcp-input-row">
							<input type="text" id="omcp-endpoint" readonly class="omcp-input" />
							<button class="button button-primary" id="omcp-copy-endpoint"><?php esc_html_e( 'Copy', 'open-mcp' ); ?></button>
						</div>

						<label class="omcp-label" style="margin-top:16px;"><?php esc_html_e( 'Master Bearer Token (', 'open-mcp' ); ?><code><?php esc_html_e( 'Authorization: Bearer <token>', 'open-mcp' ); ?></code>)</label>
						<p class="description" style="margin:0 0 6px;"><?php esc_html_e( 'Tokens are stored hashed. They are shown once, right after you create or rotate them.', 'open-mcp' ); ?></p>
						<div class="omcp-input-row">
							<input type="text" id="omcp-token" readonly class="omcp-input omcp-mono" />
							<button class="button" id="omcp-copy-token"><?php esc_html_e( 'Copy', 'open-mcp' ); ?></button>
							<button class="button" id="omcp-rotate-token"><?php esc_html_e( 'Rotate', 'open-mcp' ); ?></button>
						</div>


						<h3 style="margin-top:20px;"><?php esc_html_e( 'Gemini Custom Connected Apps (OAuth 2.1)', 'open-mcp' ); ?></h3>
						<p class="description" style="margin-top:0;"><?php esc_html_e( 'Paste your MCP Server URL above into Gemini. Dynamic Client Registration is supported automatically, or expand', 'open-mcp' ); ?> <strong><?php esc_html_e( 'Additional settings', 'open-mcp' ); ?></strong> <?php esc_html_e( 'and paste these credentials:', 'open-mcp' ); ?></p>
						<label class="omcp-label" style="margin-top:10px;"><?php esc_html_e( 'OAuth Client ID', 'open-mcp' ); ?></label>
						<div class="omcp-input-row">
							<input type="text" id="omcp-oauth-client-id" readonly class="omcp-input omcp-mono" />
							<button class="button" id="omcp-copy-oauth-id"><?php esc_html_e( 'Copy', 'open-mcp' ); ?></button>
						</div>
						<label class="omcp-label" style="margin-top:10px;"><?php esc_html_e( 'OAuth Client Secret', 'open-mcp' ); ?></label>
						<div class="omcp-input-row">
							<input type="text" id="omcp-oauth-client-secret" readonly class="omcp-input omcp-mono" />
							<button class="button" id="omcp-copy-oauth-secret"><?php esc_html_e( 'Copy', 'open-mcp' ); ?></button>
							<button class="button" id="omcp-rotate-oauth-secret"><?php esc_html_e( 'Rotate', 'open-mcp' ); ?></button>
						</div>

						<h3 style="margin-top:20px;"><?php esc_html_e( 'Client Config Snippet (LM Studio / MCP Clients)', 'open-mcp' ); ?></h3>
						<pre id="omcp-client-snippet" class="omcp-pre"></pre>
					</div>

					<div class="omcp-card">
						<h2><?php esc_html_e( 'Safety & Workflow Controls', 'open-mcp' ); ?></h2>
						<div class="omcp-toggle-list">
							<label class="omcp-toggle-item">
								<input type="checkbox" id="set-enabled" />
								<div>
									<strong><?php esc_html_e( 'Enable Open MCP Server', 'open-mcp' ); ?></strong>
									<span><?php esc_html_e( 'Accept incoming MCP JSON-RPC 2.0 requests at', 'open-mcp' ); ?> <code><?php esc_html_e( '/wp-json/open-mcp/v1/rpc', 'open-mcp' ); ?></code>.</span>
								</div>
							</label>
							<label class="omcp-toggle-item">
								<input type="checkbox" id="set-require-approval" />
								<div>
									<strong><?php esc_html_e( 'Web Editor Approval Mode', 'open-mcp' ); ?></strong>
									<span><?php esc_html_e( 'Stage post/page & block edits into the Web Editor queue for diff review before publishing live.', 'open-mcp' ); ?></span>
								</div>
							</label>
							<label class="omcp-toggle-item">
								<input type="checkbox" id="set-read-only" />
								<div>
									<strong><?php esc_html_e( 'Read-Only Mode', 'open-mcp' ); ?></strong>
									<span><?php esc_html_e( 'Block all write/mutation tools globally while keeping all inspection & audit tools active.', 'open-mcp' ); ?></span>
								</div>
							</label>
							<label class="omcp-toggle-item">
								<input type="checkbox" id="set-audit-logging" />
								<div>
									<strong><?php esc_html_e( 'Audit Logging', 'open-mcp' ); ?></strong>
									<span><?php esc_html_e( 'Record every MCP tool call, duration, and status in the Audit Log.', 'open-mcp' ); ?></span>
								</div>
							</label>
							<label class="omcp-toggle-item">
								<input type="checkbox" id="set-query-token" />
								<div>
									<strong><?php esc_html_e( 'Allow', 'open-mcp' ); ?> <code><?php esc_html_e( '?token=', 'open-mcp' ); ?></code> <?php esc_html_e( 'Query Fallback', 'open-mcp' ); ?></strong>
									<span><?php esc_html_e( 'Optional fallback for clients that cannot send custom HTTP headers. Tokens in URLs can end up in server logs.', 'open-mcp' ); ?></span>
								</div>
							</label>
							<label class="omcp-toggle-item">
								<input type="checkbox" id="set-app-password" />
								<div>
									<strong><?php esc_html_e( 'Allow Application Passwords', 'open-mcp' ); ?></strong>
									<span><?php esc_html_e( 'Let administrators authenticate MCP requests with a WordPress Application Password.', 'open-mcp' ); ?></span>
								</div>
							</label>
							<label class="omcp-toggle-item">
								<input type="checkbox" id="set-dangerous" />
								<div>
									<strong><?php esc_html_e( 'Advanced (dangerous) tools', 'open-mcp' ); ?></strong>
									<span><?php esc_html_e( 'Enables db_query_select, options_set/delete, users_set_meta, cron_schedule_single, and plugin activate/deactivate. Off by default.', 'open-mcp' ); ?></span>
								</div>
							</label>
						</div>
						<label class="omcp-label" style="margin-top:16px;" for="set-cors"><?php esc_html_e( 'Allowed CORS origins (one per line, or', 'open-mcp' ); ?> <code>*</code> <?php esc_html_e( 'for any)', 'open-mcp' ); ?></label>
						<textarea id="set-cors" class="omcp-textarea omcp-mono" rows="2" placeholder="<?php esc_attr_e( 'https://app.example.com', 'open-mcp' ); ?>"></textarea>
						<p class="description" style="margin-top:4px;"><?php esc_html_e( 'Only needed for browser-based MCP clients. Desktop and server-side clients don\'t send an Origin. Your own site is always allowed.', 'open-mcp' ); ?></p>
						<label class="omcp-label" style="margin-top:12px;" for="set-oauth-redirects"><?php esc_html_e( 'OAuth allowed redirect URIs for the static client (one per line)', 'open-mcp' ); ?></label>
						<textarea id="set-oauth-redirects" class="omcp-textarea omcp-mono" rows="2" placeholder="<?php esc_attr_e( 'https://example.com/oauth/callback', 'open-mcp' ); ?>"></textarea>
						<p class="description" style="margin-top:4px;"><?php esc_html_e( 'Required before an app can sign in with the static Client ID above. Apps using Dynamic Client Registration register their own URIs.', 'open-mcp' ); ?></p>
						<label class="omcp-label" style="margin-top:12px;" for="set-log-days"><?php esc_html_e( 'Keep audit logs for (days)', 'open-mcp' ); ?></label>
						<input type="number" id="set-log-days" class="omcp-input" min="1" max="365" style="max-width:120px;" />
						<button class="button button-primary" id="omcp-save-settings" style="margin-top:16px;"><?php esc_html_e( 'Save Settings', 'open-mcp' ); ?></button>
					</div>
				</div>
			</section>

			<!-- TAB 2: MODELS & CLIENTS -->
			<section class="omcp-panel" id="tab-clients">
				<div class="omcp-card" id="omcp-usage-card" style="margin-bottom:16px;">
					<div class="omcp-row-between">
						<div>
							<h2 style="margin-bottom:4px;"><?php esc_html_e( 'Usage & Limits', 'open-mcp' ); ?></h2>
							<p class="description" style="margin:0;"><?php esc_html_e( 'Tool calls made by each connection: the master token, every client token, and every OAuth app (such as Claude or Gemini). Set a limit to cap calls per hour, day, or month; calls over the limit are refused until it resets. 0 means no limit.', 'open-mcp' ); ?></p>
						</div>
						<button class="button" id="omcp-refresh-usage"><?php esc_html_e( 'Refresh', 'open-mcp' ); ?></button>
					</div>
					<div id="omcp-usage-list" class="omcp-list"></div>
				</div>
				<div class="omcp-grid-2">
					<!-- LEFT: CONNECTED MCP CLIENTS -->
					<div class="omcp-card">
						<div class="omcp-row-between">
							<h2><?php esc_html_e( 'Connected MCP Clients (Inbound)', 'open-mcp' ); ?></h2>
							<button class="button" id="omcp-refresh-connections-tab"><?php esc_html_e( 'Refresh', 'open-mcp' ); ?></button>
						</div>
						<h3 style="margin:10px 0 6px;font-size:13px;color:#374151;"><?php esc_html_e( 'Active Connected Sessions & OAuth 2.1 Apps', 'open-mcp' ); ?></h3>
						<div id="omcp-clients-active-connections" class="omcp-list" style="margin-bottom:18px;"></div>

						<h3 style="margin:16px 0 4px;font-size:13px;color:#374151;"><?php esc_html_e( 'Issue Per-Client Bearer Tokens (Optional)', 'open-mcp' ); ?></h3>
						<p class="description"><?php esc_html_e( 'Create dedicated Bearer tokens with custom permission policies (Full Access, Approval Required, or Read-Only) for non-OAuth clients.', 'open-mcp' ); ?></p>

						<div class="omcp-form-box">
							<div class="omcp-form-row">
								<div>
									<label class="omcp-label"><?php esc_html_e( 'Client Name', 'open-mcp' ); ?></label>
									<input type="text" id="cli-name" class="omcp-input" placeholder="<?php esc_attr_e( 'e.g. LM Studio (Mac Studio)', 'open-mcp' ); ?>" />
								</div>
								<div>
									<label class="omcp-label"><?php esc_html_e( 'Client Type', 'open-mcp' ); ?></label>
									<select id="cli-type" class="omcp-input">
										<option value="gemini"><?php esc_html_e( 'Google Gemini (Connected Apps)', 'open-mcp' ); ?></option>
										<option value="lmstudio"><?php esc_html_e( 'LM Studio / Local LLM', 'open-mcp' ); ?></option>
										<option value="claude"><?php esc_html_e( 'Claude Desktop / Code', 'open-mcp' ); ?></option>
										<option value="cursor"><?php esc_html_e( 'Cursor / VS Code', 'open-mcp' ); ?></option>
										<option value="openai"><?php esc_html_e( 'ChatGPT / OpenAI', 'open-mcp' ); ?></option>
										<option value="custom"><?php esc_html_e( 'Custom MCP Client', 'open-mcp' ); ?></option>
									</select>
								</div>
							</div>
							<div class="omcp-form-row" style="margin-top:10px;">
								<div>
									<label class="omcp-label"><?php esc_html_e( 'Permission Mode', 'open-mcp' ); ?></label>
									<select id="cli-mode" class="omcp-input">
										<option value="full"><?php esc_html_e( 'Full Access (Read & Write)', 'open-mcp' ); ?></option>
										<option value="approval"><?php esc_html_e( 'Approval Required (Queue Edits)', 'open-mcp' ); ?></option>
										<option value="read_only"><?php esc_html_e( 'Read-Only (Inspection Only)', 'open-mcp' ); ?></option>
									</select>
								</div>
								<div>
									<label class="omcp-label" for="cli-limit"><?php esc_html_e( 'Usage Limit (tool calls, 0 = no limit)', 'open-mcp' ); ?></label>
									<div class="omcp-input-row">
										<input type="number" id="cli-limit" class="omcp-input" min="0" max="1000000" step="1" value="0" />
										<select id="cli-period" class="omcp-input" aria-label="<?php esc_attr_e( 'Limit period', 'open-mcp' ); ?>">
											<option value="hour"><?php esc_html_e( 'per hour', 'open-mcp' ); ?></option>
											<option value="day" selected><?php esc_html_e( 'per day', 'open-mcp' ); ?></option>
											<option value="month"><?php esc_html_e( 'per month', 'open-mcp' ); ?></option>
										</select>
									</div>
								</div>
							</div>
							<button class="button button-primary" id="cli-add-btn" style="margin-top:10px;"><?php esc_html_e( '+ Add MCP Client', 'open-mcp' ); ?></button>
						</div>

						<div id="omcp-clients-list" class="omcp-list"></div>
					</div>

					<!-- RIGHT: AI MODELS & PROVIDERS -->
					<div class="omcp-card">
						<h2><?php esc_html_e( 'AI Models & Providers (Outbound)', 'open-mcp' ); ?></h2>
						<p class="description"><?php esc_html_e( 'Register multiple cloud or local AI models (Gemini, LM Studio Qwen, OpenAI, Claude, Ollama, OpenRouter) and test connectivity directly from WordPress.', 'open-mcp' ); ?></p>

						<div class="omcp-form-box">
							<div class="omcp-form-row">
								<div>
									<label class="omcp-label"><?php esc_html_e( 'Display Name', 'open-mcp' ); ?></label>
									<input type="text" id="mod-label" class="omcp-input" placeholder="<?php esc_attr_e( 'e.g. Gemini 2.5 Pro or Qwen MLX', 'open-mcp' ); ?>" />
								</div>
								<div>
									<label class="omcp-label"><?php esc_html_e( 'Provider Preset', 'open-mcp' ); ?></label>
									<select id="mod-provider" class="omcp-input">
										<option value="gemini"><?php esc_html_e( 'Google Gemini', 'open-mcp' ); ?></option>
										<option value="lmstudio"><?php esc_html_e( 'LM Studio (Local)', 'open-mcp' ); ?></option>
										<option value="openai"><?php esc_html_e( 'OpenAI', 'open-mcp' ); ?></option>
										<option value="anthropic"><?php esc_html_e( 'Anthropic Claude', 'open-mcp' ); ?></option>
										<option value="ollama"><?php esc_html_e( 'Ollama (Local)', 'open-mcp' ); ?></option>
										<option value="openrouter"><?php esc_html_e( 'OpenRouter', 'open-mcp' ); ?></option>
										<option value="custom"><?php esc_html_e( 'Custom OpenAI-Compatible', 'open-mcp' ); ?></option>
									</select>
								</div>
							</div>
							<div class="omcp-form-row" style="margin-top:10px;">
								<div>
									<label class="omcp-label"><?php esc_html_e( 'Model ID', 'open-mcp' ); ?></label>
									<input type="text" id="mod-model-id" class="omcp-input omcp-mono" placeholder="<?php esc_attr_e( 'e.g. gemini-2.5-pro', 'open-mcp' ); ?>" />
								</div>
								<div>
									<label class="omcp-label"><?php esc_html_e( 'API Key (optional for local)', 'open-mcp' ); ?></label>
									<input type="password" id="mod-api-key" class="omcp-input omcp-mono" placeholder="<?php esc_attr_e( 'AIza... / sk-... / leave blank', 'open-mcp' ); ?>" />
								</div>
							</div>
							<div style="margin-top:10px;">
								<label class="omcp-label"><?php esc_html_e( 'API Endpoint URL', 'open-mcp' ); ?></label>
								<input type="text" id="mod-endpoint" class="omcp-input omcp-mono" value="https://generativelanguage.googleapis.com/v1beta/openai/chat/completions" />
							</div>
							<div class="omcp-row-between" style="margin-top:12px;">
								<label style="font-size:12px;font-weight:600;">
									<input type="checkbox" id="mod-is-default" /> <?php esc_html_e( 'Set as default model', 'open-mcp' ); ?>
								</label>
								<button class="button button-primary" id="mod-add-btn"><?php esc_html_e( '+ Add Model', 'open-mcp' ); ?></button>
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
							<h2><?php esc_html_e( 'Labs Modules', 'open-mcp' ); ?></h2>
							<p class="description"><?php esc_html_e( 'Toggle individual tool groups on or off to keep your MCP tool surface focused.', 'open-mcp' ); ?></p>
						</div>
						<button class="button button-primary" id="omcp-save-modules"><?php esc_html_e( 'Save Module Selection', 'open-mcp' ); ?></button>
					</div>
					<div class="omcp-modules-grid" id="omcp-modules-grid"></div>
				</div>
			</section>

			<!-- TAB 4: WEB EDITOR -->
			<section class="omcp-panel" id="tab-editor">
				<div class="omcp-card">
					<div class="omcp-row-between">
						<div>
							<h2><?php esc_html_e( 'Web Editor — Approval Queue & Undo History', 'open-mcp' ); ?></h2>
							<p class="description"><?php esc_html_e( 'Review MCP-proposed content edits side-by-side, approve or reject them, or roll back any applied edit.', 'open-mcp' ); ?></p>
						</div>
						<button class="button" id="omcp-refresh-edits"><?php esc_html_e( 'Refresh', 'open-mcp' ); ?></button>
					</div>
					<div id="omcp-edits-list" class="omcp-list"></div>
				</div>
			</section>

			<!-- TAB 5: WORKSPACE -->
			<section class="omcp-panel" id="tab-workspace">
				<div class="omcp-grid-2">
					<div class="omcp-card">
						<h2><?php esc_html_e( 'Create Workspace', 'open-mcp' ); ?></h2>
						<label class="omcp-label"><?php esc_html_e( 'Workspace Name', 'open-mcp' ); ?></label>
						<input type="text" id="ws-name" class="omcp-input" placeholder="<?php esc_attr_e( 'e.g. Portfolio Redesign', 'open-mcp' ); ?>" />
						<label class="omcp-label" style="margin-top:10px;"><?php esc_html_e( 'Description', 'open-mcp' ); ?></label>
						<textarea id="ws-desc" class="omcp-textarea" rows="2" placeholder="<?php esc_attr_e( 'Pages, assets, and snapshots for this sprint...', 'open-mcp' ); ?>"></textarea>
						<button class="button button-primary" id="ws-create-btn" style="margin-top:10px;"><?php esc_html_e( 'Create Workspace', 'open-mcp' ); ?></button>

						<h3 style="margin-top:20px;"><?php esc_html_e( 'Saved Workspaces', 'open-mcp' ); ?></h3>
						<div id="omcp-workspaces-list" class="omcp-list"></div>
					</div>
					<div class="omcp-card">
						<div class="omcp-row-between">
							<h2><?php esc_html_e( 'Snapshots & Rollback', 'open-mcp' ); ?></h2>
							<button class="button button-primary" id="ws-quick-snapshot"><?php esc_html_e( 'Take Site Snapshot', 'open-mcp' ); ?></button>
						</div>
						<p class="description"><?php esc_html_e( 'Restore posts, pages, Elementor layouts, and custom CSS to any captured snapshot in one click.', 'open-mcp' ); ?></p>
						<div id="omcp-snapshots-list" class="omcp-list"></div>
					</div>
				</div>
			</section>

			<!-- TAB 6: PLAYGROUND -->
			<section class="omcp-panel" id="tab-playground">
				<div class="omcp-grid-playground">
					<div class="omcp-card">
						<h2><?php esc_html_e( 'Tools Catalog', 'open-mcp' ); ?></h2>
						<input type="text" id="pg-search" class="omcp-input" placeholder="<?php esc_attr_e( 'Filter tools...', 'open-mcp' ); ?>" />
						<div id="pg-tools-list" class="omcp-tools-list"></div>
					</div>
					<div class="omcp-card">
						<div class="omcp-row-between">
							<h2 id="pg-selected-title"><?php esc_html_e( 'Select a Tool or Run JSON-RPC', 'open-mcp' ); ?></h2>
							<span id="pg-meta-badge" class="omcp-badge"></span>
						</div>
						<p id="pg-selected-desc" class="description"><?php esc_html_e( 'Pick any tool on the left to inspect its JSON Schema and execute it live.', 'open-mcp' ); ?></p>

						<label class="omcp-label"><?php esc_html_e( 'Arguments (JSON)', 'open-mcp' ); ?></label>
						<textarea id="pg-args" class="omcp-textarea omcp-mono" rows="7">{}</textarea>
						<div class="omcp-btn-row" style="margin-top:10px;">
							<button class="button button-primary" id="pg-run-tool"><?php esc_html_e( 'Run Tool', 'open-mcp' ); ?></button>
							<button class="button" id="pg-rpc-init"><?php esc_html_e( 'Test RPC: initialize', 'open-mcp' ); ?></button>
							<button class="button" id="pg-rpc-list"><?php esc_html_e( 'Test RPC: tools/list', 'open-mcp' ); ?></button>
						</div>

						<label class="omcp-label" style="margin-top:16px;"><?php esc_html_e( 'Output', 'open-mcp' ); ?> <span id="pg-timing"></span></label>
						<pre id="pg-output" class="omcp-pre omcp-output"><?php esc_html_e( 'Ready.', 'open-mcp' ); ?></pre>
					</div>
				</div>
			</section>

			<!-- TAB 7: AUDIT LOG -->
			<section class="omcp-panel" id="tab-logs">
				<div class="omcp-card">
					<div class="omcp-row-between">
						<h2><?php esc_html_e( 'Audit Log', 'open-mcp' ); ?></h2>
						<div>
							<button class="button" id="omcp-refresh-logs"><?php esc_html_e( 'Refresh', 'open-mcp' ); ?></button>
							<button class="button" id="omcp-clear-logs"><?php esc_html_e( 'Clear Logs', 'open-mcp' ); ?></button>
						</div>
					</div>
					<table class="widefat striped" id="omcp-logs-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Time', 'open-mcp' ); ?></th>
								<th><?php esc_html_e( 'Tool', 'open-mcp' ); ?></th>
								<th><?php esc_html_e( 'Status', 'open-mcp' ); ?></th>
								<th><?php esc_html_e( 'Client', 'open-mcp' ); ?></th>
								<th><?php esc_html_e( 'Duration', 'open-mcp' ); ?></th>
								<th><?php esc_html_e( 'Args', 'open-mcp' ); ?></th>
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
