(function () {
	'use strict';

	const cfg = window.OpenMCPConfig || {};
	let state = { settings: {}, modules: [], tools: [], clients: [], models: [], connections: [], endpoint: '' };
	let selectedTool = null;

	const PROVIDER_PRESETS = {
		gemini: {
			endpoint: 'https://generativelanguage.googleapis.com/v1beta/openai/chat/completions',
			model: 'gemini-2.5-pro',
		},
		lmstudio: {
			endpoint: 'http://localhost:1234/v1/chat/completions',
			model: 'qwen2.5-coder-32b-instruct',
		},
		openai: {
			endpoint: 'https://api.openai.com/v1/chat/completions',
			model: 'gpt-4.1',
		},
		anthropic: {
			endpoint: 'https://api.anthropic.com/v1/messages',
			model: 'claude-sonnet-4-20250514',
		},
		ollama: {
			endpoint: 'http://localhost:11434/v1/chat/completions',
			model: 'qwen2.5:14b',
		},
		openrouter: {
			endpoint: 'https://openrouter.ai/api/v1/chat/completions',
			model: 'google/gemini-2.5-pro',
		},
		custom: {
			endpoint: '',
			model: '',
		},
	};

	function toast(msg) {
		const el = document.getElementById('omcp-toast');
		if (!el) return;
		el.textContent = msg;
		el.classList.add('show');
		setTimeout(() => el.classList.remove('show'), 2800);
	}

	async function api(path, method = 'GET', body = null) {
		const opts = {
			method,
			headers: {
				'X-WP-Nonce': cfg.nonce,
				'Content-Type': 'application/json',
			},
		};
		if (body !== null) {
			opts.body = JSON.stringify(body);
		}
		const res = await fetch(cfg.restRoot + path, opts);
		return res.json();
	}

	function esc(str) {
		const div = document.createElement('div');
		div.textContent = str == null ? '' : String(str);
		return div.innerHTML;
	}

	function initTabs() {
		document.querySelectorAll('.omcp-tab').forEach((btn) => {
			btn.addEventListener('click', () => {
				document.querySelectorAll('.omcp-tab').forEach((b) => b.classList.remove('active'));
				document.querySelectorAll('.omcp-panel').forEach((p) => p.classList.remove('active'));
				btn.classList.add('active');
				const target = document.getElementById('tab-' + btn.dataset.tab);
				if (target) target.classList.add('active');

				if (btn.dataset.tab === 'clients') {
					renderConnections();
					renderClients();
					renderModels();
				}
				if (btn.dataset.tab === 'editor') loadEdits();
				if (btn.dataset.tab === 'workspace') loadWorkspaces();
				if (btn.dataset.tab === 'logs') loadLogs();
			});
		});
	}

	function renderDashboard() {
		const s = state.settings;
		document.getElementById('omcp-endpoint').value = state.endpoint || cfg.rpcUrl;
		document.getElementById('omcp-token').value = s.bearer_token || '';
		const oa = state.oauth || {};
		const oaId = document.getElementById('omcp-oauth-client-id');
		const oaSec = document.getElementById('omcp-oauth-client-secret');
		if (oaId) oaId.value = oa.client_id || '';
		if (oaSec) oaSec.value = oa.client_secret || '';
		document.getElementById('set-enabled').checked = !!s.enabled;
		document.getElementById('set-require-approval').checked = !!s.require_approval;
		document.getElementById('set-read-only').checked = !!s.read_only_mode;
		document.getElementById('set-audit-logging').checked = !!s.audit_logging;
		document.getElementById('set-query-token').checked = !!s.allow_query_token;

		const activeTools = state.tools.filter((t) => t.enabled).length;
		const activeMods = state.modules.filter((m) => m.enabled).length;
		document.getElementById('omcp-stats-bar').textContent =
			`${activeTools} Active Tools • ${activeMods}/${state.modules.length} Labs Modules`;

		const totalCC = (state.connections || []).length + (state.clients || []).length + (state.models || []).length;
		const badge = document.getElementById('omcp-clients-count');
		if (badge) badge.textContent = String(totalCC);

		const snippet = {
			mcpServers: {
				'open-mcp-wordpress': {
					url: state.endpoint || cfg.rpcUrl,
					headers: {
						Authorization: 'Bearer ' + (s.bearer_token || ''),
					},
				},
			},
		};
		document.getElementById('omcp-client-snippet').textContent = JSON.stringify(snippet, null, 2);
	}

	function buildClientConfig(client) {
		const url = state.endpoint || cfg.rpcUrl;
		if (client.type === 'gemini') {
			return `MCP Server URL: ${url}\nHeader: Authorization: Bearer ${client.token}`;
		}
		return JSON.stringify(
			{
				mcpServers: {
					[client.slug || 'open-mcp-wordpress']: {
						url,
						headers: {
							Authorization: 'Bearer ' + client.token,
						},
					},
				},
			},
			null,
			2
		);
	}


	function renderConnections() {
		const conns = state.connections || [];
		const clients = state.clients || [];
		const models = state.models || [];
		const oauthCount = conns.filter((c) => c.auth_method === 'OAuth 2.1').length;

		const pillText = document.getElementById('omcp-conn-pill-text');
		if (pillText) {
			pillText.textContent = `${conns.length} Connected • ${models.length} Models`;
		}
		const m1 = document.getElementById('m-active-conns');
		const m2 = document.getElementById('m-oauth-grants');
		const m3 = document.getElementById('m-client-tokens');
		const m4 = document.getElementById('m-models-count');
		if (m1) m1.textContent = String(conns.length);
		if (m2) m2.textContent = String(oauthCount);
		if (m3) m3.textContent = String(clients.filter((c) => c.enabled).length);
		if (m4) m4.textContent = String(models.length);

		const targets = [
			document.getElementById('omcp-connections-list'),
			document.getElementById('omcp-clients-active-connections'),
		].filter(Boolean);

		const html = !conns.length
			? '<p class="description">No active client requests recorded yet. Once Gemini or LM Studio calls any tool, it will appear here automatically.</p>'
			: conns
					.map(
						(c) => `
			<div class="omcp-list-card">
				<div class="omcp-row-between">
					<div>
						<span class="omcp-dot" style="margin-right:8px;"></span>
						<strong>${esc(c.name)}</strong>
						<span class="omcp-tag">${esc(c.auth_method)}</span>
						<div style="font-size:12px;color:#6b7280;margin-top:4px;">
							Calls: <strong>${c.call_count || 0}</strong> &bull; Last seen: ${esc(c.last_seen || 'Just now')}${c.ip ? ' &bull; IP: ' + esc(c.ip) : ''}
						</div>
					</div>
					<div class="omcp-btn-row">
						<button class="button omcp-conn-rename" data-key="${esc(c.key)}" data-name="${esc(c.name)}">Rename</button>
						<button class="button omcp-conn-revoke" data-key="${esc(c.key)}" data-method="${esc(c.auth_method)}">Revoke Access</button>
					</div>
				</div>
			</div>`
					)
					.join('');

		targets.forEach((list) => {
			list.innerHTML = html;
			list.querySelectorAll('.omcp-conn-rename').forEach((btn) => {
				btn.addEventListener('click', async () => {
					const next = prompt('Rename connected client:', btn.dataset.name || '');
					if (!next || !next.trim()) return;
					const res = await api('/admin/connections/rename', 'POST', { key: btn.dataset.key, name: next.trim() });
					if (res.ok) {
						state.connections = res.connections || [];
						renderConnections();
						renderDashboard();
						toast('Client renamed.');
					} else {
						toast(res.error || 'Rename failed.');
					}
				});
			});
			list.querySelectorAll('.omcp-conn-revoke').forEach((btn) => {
				btn.addEventListener('click', async () => {
					const note = btn.dataset.method === 'Master Token'
						? 'Remove this session record? (To block Master Token access completely, also click Rotate on Master Bearer Token.)'
						: 'Revoke access for this connected client?';
					if (!confirm(note)) return;
					const res = await api('/admin/connections/revoke', 'POST', { key: btn.dataset.key });
					if (res.ok) {
						state.connections = res.connections || [];
						state.clients = res.clients || state.clients;
						renderConnections();
						renderClients();
						renderDashboard();
						toast('Access revoked.');
					}
				});
			});
		});
	}

	function renderClients() {
		const list = document.getElementById('omcp-clients-list');
		const clients = state.clients || [];
		if (!clients.length) {
			list.innerHTML = '<p class="description">No individual clients added yet. Add Gemini, LM Studio, Claude, or Cursor above to issue per-client tokens.</p>';
			return;
		}
		const modeLabel = { full: 'Full Access', approval: 'Approval Required', read_only: 'Read-Only' };
		list.innerHTML = clients
			.map(
				(c) => `
			<div class="omcp-list-card">
				<div class="omcp-row-between">
					<div>
						<strong>${esc(c.name)}</strong>
						<span class="omcp-tag">${esc(c.type)}</span>
						<span class="omcp-tag omcp-tag-gray">${esc(modeLabel[c.permission_mode] || c.permission_mode)}</span>
						${c.enabled ? '' : '<span class="omcp-tag omcp-tag-red">Disabled</span>'}
					</div>
					<div style="font-size:11px;color:#6b7280;">Calls: ${c.call_count || 0}${c.last_seen ? ' • Last: ' + esc(c.last_seen) : ''}</div>
				</div>
				<div class="omcp-input-row" style="margin-top:8px;">
					<input type="text" readonly class="omcp-input omcp-mono" value="${esc(c.token)}" />
					<button class="button omcp-cli-copy-cfg" data-id="${esc(c.id)}">Copy Config</button>
					<button class="button omcp-cli-rotate" data-id="${esc(c.id)}">Rotate</button>
					<button class="button omcp-cli-toggle" data-id="${esc(c.id)}">${c.enabled ? 'Disable' : 'Enable'}</button>
					<button class="button omcp-cli-del" data-id="${esc(c.id)}">Delete</button>
				</div>
			</div>`
			)
			.join('');

		list.querySelectorAll('.omcp-cli-copy-cfg').forEach((btn) => {
			btn.addEventListener('click', () => {
				const c = (state.clients || []).find((x) => x.id === btn.dataset.id);
				if (!c) return;
				navigator.clipboard.writeText(buildClientConfig(c));
				toast(`Copied config for ${c.name}.`);
			});
		});

		list.querySelectorAll('.omcp-cli-rotate').forEach((btn) => {
			btn.addEventListener('click', async () => {
				if (!confirm('Rotate token for this client?')) return;
				const res = await api(`/admin/clients/${btn.dataset.id}/rotate`, 'POST');
				if (res.ok) {
					state.clients = res.clients;
					renderClients();
					toast('Client token rotated.');
				}
			});
		});

		list.querySelectorAll('.omcp-cli-toggle').forEach((btn) => {
			btn.addEventListener('click', async () => {
				const c = (state.clients || []).find((x) => x.id === btn.dataset.id);
				if (!c) return;
				const res = await api('/admin/clients', 'POST', Object.assign({}, c, { enabled: !c.enabled }));
				if (res.ok) {
					state.clients = res.clients;
					renderClients();
					renderDashboard();
					toast(c.enabled ? 'Client disabled.' : 'Client enabled.');
				}
			});
		});

		list.querySelectorAll('.omcp-cli-del').forEach((btn) => {
			btn.addEventListener('click', async () => {
				if (!confirm('Delete this MCP client and revoke its token?')) return;
				const res = await api(`/admin/clients/${btn.dataset.id}`, 'DELETE');
				if (res.ok) {
					state.clients = res.clients;
					renderClients();
					renderDashboard();
					toast('Client deleted.');
				}
			});
		});
	}

	function renderModels() {
		const list = document.getElementById('omcp-models-list');
		const models = state.models || [];
		if (!models.length) {
			list.innerHTML = '<p class="description">No AI models configured yet. Add Gemini, LM Studio, OpenAI, Claude, or Ollama above.</p>';
			return;
		}
		list.innerHTML = models
			.map(
				(m) => `
			<div class="omcp-list-card">
				<div class="omcp-row-between">
					<div>
						<strong>${esc(m.label)}</strong>
						<span class="omcp-tag">${esc(m.provider)}</span>
						${m.is_default ? '<span class="omcp-tag omcp-tag-green">Default</span>' : ''}
					</div>
					<div class="omcp-btn-row">
						<button class="button omcp-mod-test" data-id="${esc(m.id)}">Test</button>
						${m.is_default ? '' : `<button class="button omcp-mod-def" data-id="${esc(m.id)}">Set Default</button>`}
						<button class="button omcp-mod-del" data-id="${esc(m.id)}">Delete</button>
					</div>
				</div>
				<div style="font-size:12px;color:#4b5563;margin-top:6px;">
					Model: <code>${esc(m.model_id)}</code> &bull; Key: <code>${esc(m.api_key_masked || 'None')}</code>
					<div style="margin-top:2px;word-break:break-all;color:#6b7280;">${esc(m.endpoint)}</div>
				</div>
			</div>`
			)
			.join('');

		list.querySelectorAll('.omcp-mod-test').forEach((btn) => {
			btn.addEventListener('click', async () => {
				btn.disabled = true;
				btn.textContent = 'Testing...';
				const res = await api(`/admin/models/${btn.dataset.id}/test`, 'POST');
				btn.disabled = false;
				btn.textContent = 'Test';
				toast(res.ok ? `Connected (${res.http_code}, ${res.duration_ms} ms)` : `Test failed: ${res.error || 'Unknown error'}`);
			});
		});

		list.querySelectorAll('.omcp-mod-def').forEach((btn) => {
			btn.addEventListener('click', async () => {
				const m = (state.models || []).find((x) => x.id === btn.dataset.id);
				if (!m) return;
				const res = await api('/admin/models', 'POST', { id: m.id, label: m.label, provider: m.provider, model_id: m.model_id, endpoint: m.endpoint, is_default: true });
				if (res.ok) {
					state.models = res.models;
					renderModels();
					toast(`Default model set to ${m.label}.`);
				}
			});
		});

		list.querySelectorAll('.omcp-mod-del').forEach((btn) => {
			btn.addEventListener('click', async () => {
				if (!confirm('Remove this AI model configuration?')) return;
				const res = await api(`/admin/models/${btn.dataset.id}`, 'DELETE');
				if (res.ok) {
					state.models = res.models;
					renderModels();
					renderDashboard();
					toast('Model removed.');
				}
			});
		});
	}

	function renderModules() {
		const grid = document.getElementById('omcp-modules-grid');
		grid.innerHTML = state.modules
			.map(
				(m) => `
			<div class="omcp-module-card">
				<div class="omcp-row-between">
					<strong>${esc(m.name)}</strong>
					<span class="omcp-badge">${m.tool_count} tools</span>
				</div>
				<div style="font-size:12px;color:#4b5563;">${esc(m.description)}</div>
				<label style="font-size:12px;font-weight:600;">
					<input type="checkbox" class="omcp-mod-toggle" data-mod="${esc(m.id)}" ${m.enabled ? 'checked' : ''} />
					Enabled (${esc(m.category)})
				</label>
			</div>`
			)
			.join('');
	}

	function buildSampleArgs(schema) {
		const out = {};
		if (!schema || !schema.properties) return out;
		Object.keys(schema.properties).forEach((k) => {
			const prop = schema.properties[k];
			if (prop.default !== undefined) {
				out[k] = prop.default;
			} else if (prop.type === 'integer') {
				out[k] = 1;
			} else if (prop.type === 'boolean') {
				out[k] = false;
			} else if (prop.type === 'array') {
				out[k] = [];
			} else if (prop.type === 'object') {
				out[k] = {};
			} else {
				out[k] = '';
			}
		});
		return out;
	}

	function renderPlaygroundTools(filter = '') {
		const list = document.getElementById('pg-tools-list');
		const q = filter.trim().toLowerCase();
		const filtered = state.tools.filter(
			(t) =>
				t.enabled &&
				(!q ||
					t.name.toLowerCase().includes(q) ||
					t.module.toLowerCase().includes(q) ||
					t.description.toLowerCase().includes(q))
		);

		list.innerHTML = filtered
			.map(
				(t) => `
			<div class="omcp-tool-item ${selectedTool && selectedTool.name === t.name ? 'active' : ''}" data-tool="${esc(t.name)}">
				<div class="omcp-tool-name">${esc(t.name)}</div>
				<div class="omcp-tool-mod">${esc(t.module)} &bull; ${t.read_only ? 'read-only' : 'write'}</div>
			</div>`
			)
			.join('');

		list.querySelectorAll('.omcp-tool-item').forEach((el) => {
			el.addEventListener('click', () => {
				const found = state.tools.find((t) => t.name === el.dataset.tool);
				if (!found) return;
				selectedTool = found;
				document.getElementById('pg-selected-title').textContent = found.name;
				document.getElementById('pg-selected-desc').textContent = found.description;
				document.getElementById('pg-meta-badge').textContent = found.read_only ? 'READ-ONLY' : 'WRITE';
				document.getElementById('pg-args').value = JSON.stringify(buildSampleArgs(found.inputSchema), null, 2);
				renderPlaygroundTools(document.getElementById('pg-search').value);
			});
		});
	}

	async function loadEdits() {
		const data = await api('/admin/edits');
		const edits = data.edits || [];
		const pendingCount = edits.filter((e) => e.status === 'pending').length;
		document.getElementById('omcp-pending-count').textContent = String(pendingCount);

		const container = document.getElementById('omcp-edits-list');
		if (!edits.length) {
			container.innerHTML = '<p class="description">No proposed or applied MCP edits recorded yet.</p>';
			return;
		}

		container.innerHTML = edits
			.map((e) => {
				const beforeTxt = (e.before_data && e.before_data.content) || '';
				const afterTxt = (e.after_data && e.after_data.content) || '';
				let actions = '';
				if (e.status === 'pending') {
					actions = `
						<button class="button button-primary omcp-edit-act" data-id="${e.id}" data-act="approve">Approve &amp; Apply</button>
						<button class="button omcp-edit-act" data-id="${e.id}" data-act="reject">Reject</button>`;
				} else if (e.status === 'applied') {
					actions = `<button class="button omcp-edit-act" data-id="${e.id}" data-act="undo">Undo / Rollback</button>`;
				}
				return `
				<div class="omcp-list-card">
					<div class="omcp-row-between">
						<div>
							<strong>#${e.id} &mdash; ${esc(e.post_title)} (Post #${e.post_id})</strong>
							<div style="font-size:12px;color:#6b7280;">${esc(e.summary)} &bull; Status: <strong>${esc(e.status)}</strong> &bull; ${esc(e.created_at)}</div>
						</div>
						<div class="omcp-btn-row">${actions}</div>
					</div>
					<div class="omcp-diff-grid">
						<div><div class="omcp-label">Before</div><div class="omcp-diff-box">${esc(beforeTxt.slice(0, 800))}</div></div>
						<div><div class="omcp-label">After</div><div class="omcp-diff-box">${esc(afterTxt.slice(0, 800))}</div></div>
					</div>
				</div>`;
			})
			.join('');

		container.querySelectorAll('.omcp-edit-act').forEach((btn) => {
			btn.addEventListener('click', async () => {
				const res = await api(`/admin/edits/${btn.dataset.id}/${btn.dataset.act}`, 'POST');
				toast(res.ok ? `Edit #${btn.dataset.id}: ${btn.dataset.act} succeeded.` : res.error || 'Action failed');
				loadEdits();
			});
		});
	}

	async function loadWorkspaces() {
		const data = await api('/admin/workspaces');
		const wsList = data.workspaces || [];
		const snapList = data.snapshots || [];

		const wsEl = document.getElementById('omcp-workspaces-list');
		wsEl.innerHTML = wsList.length
			? wsList
					.map(
						(w) => `
				<div class="omcp-list-card">
					<div class="omcp-row-between">
						<div>
							<strong>${esc(w.name)}</strong>
							<div style="font-size:12px;color:#6b7280;">${esc(w.description || 'No description')} &bull; ${(w.items || []).length} pinned items &bull; ${(w.notes || []).length} notes</div>
						</div>
						<button class="button omcp-ws-snap" data-id="${w.id}">Snapshot</button>
					</div>
				</div>`
					)
					.join('')
			: '<p class="description">No workspaces created yet.</p>';

		wsEl.querySelectorAll('.omcp-ws-snap').forEach((btn) => {
			btn.addEventListener('click', async () => {
				const res = await api(`/admin/workspaces/${btn.dataset.id}/snapshot`, 'POST', { label: 'Workspace Snapshot' });
				toast(res.ok ? 'Snapshot created.' : res.error || 'Failed');
				loadWorkspaces();
			});
		});

		const snapEl = document.getElementById('omcp-snapshots-list');
		snapEl.innerHTML = snapList.length
			? snapList
					.map(
						(s) => `
				<div class="omcp-list-card">
					<div class="omcp-row-between">
						<div>
							<strong>#${s.id} &mdash; ${esc(s.label)}</strong>
							<div style="font-size:12px;color:#6b7280;">Workspace #${s.workspace_id} &bull; ${esc(s.created_at)}</div>
						</div>
						<button class="button omcp-snap-restore" data-id="${s.id}">Restore</button>
					</div>
				</div>`
					)
					.join('')
			: '<p class="description">No snapshots yet.</p>';

		snapEl.querySelectorAll('.omcp-snap-restore').forEach((btn) => {
			btn.addEventListener('click', async () => {
				if (!confirm('Restore posts, Elementor layouts, and custom CSS from snapshot #' + btn.dataset.id + '?')) return;
				const res = await api(`/admin/snapshots/${btn.dataset.id}/restore`, 'POST');
				toast(res.ok ? 'Snapshot restored.' : res.error || 'Restore failed');
			});
		});
	}

	async function loadLogs() {
		const data = await api('/admin/logs');
		const tbody = document.getElementById('omcp-logs-body');
		const rows = data.logs || [];
		tbody.innerHTML = rows.length
			? rows
					.map(
						(r) => `
				<tr>
					<td>${esc(r.created_at)}</td>
					<td><code>${esc(r.tool_name)}</code></td>
					<td><strong>${esc(r.status)}</strong></td>
					<td>${esc(r.duration_ms)} ms</td>
					<td><code>${esc((r.request_args || '').slice(0, 120))}</code></td>
				</tr>`
					)
					.join('')
			: '<tr><td colspan="5">No audit logs recorded yet.</td></tr>';
	}

	async function boot() {
		initTabs();
		state = await api('/admin/state');
		renderDashboard();
		renderConnections();
		renderClients();
		renderModels();
		renderModules();
		renderPlaygroundTools();
		loadEdits();

		document.getElementById('omcp-copy-endpoint').addEventListener('click', () => {
			navigator.clipboard.writeText(document.getElementById('omcp-endpoint').value);
			toast('Endpoint URL copied.');
		});
		document.getElementById('omcp-copy-token').addEventListener('click', () => {
			navigator.clipboard.writeText(document.getElementById('omcp-token').value);
			toast('Master Bearer token copied.');
		});
		document.getElementById('omcp-copy-oauth-id').addEventListener('click', () => {
			navigator.clipboard.writeText(document.getElementById('omcp-oauth-client-id').value);
			toast('OAuth Client ID copied.');
		});
		document.getElementById('omcp-copy-oauth-secret').addEventListener('click', () => {
			navigator.clipboard.writeText(document.getElementById('omcp-oauth-client-secret').value);
			toast('OAuth Client Secret copied.');
		});
		document.getElementById('omcp-rotate-oauth-secret').addEventListener('click', async () => {
			if (!confirm('Rotate the OAuth Client Secret?')) return;
			const res = await api('/admin/rotate-oauth-secret', 'POST');
			state.oauth = res.oauth || {};
			renderDashboard();
			toast('OAuth Client Secret rotated.');
		});
		document.getElementById('omcp-rotate-token').addEventListener('click', async () => {
			if (!confirm('Rotate the master Bearer token?')) return;
			const res = await api('/admin/rotate-token', 'POST');
			state.settings.bearer_token = res.bearer_token;
			renderDashboard();
			toast('Master Bearer token rotated.');
		});

		document.getElementById('omcp-save-settings').addEventListener('click', async () => {
			const res = await api('/admin/settings', 'POST', {
				enabled: document.getElementById('set-enabled').checked,
				require_approval: document.getElementById('set-require-approval').checked,
				read_only_mode: document.getElementById('set-read-only').checked,
				audit_logging: document.getElementById('set-audit-logging').checked,
				allow_query_token: document.getElementById('set-query-token').checked,
			});
			state.settings = res.settings;
			renderDashboard();
			toast('Settings saved.');
		});

		// Add MCP Client
		document.getElementById('cli-add-btn').addEventListener('click', async () => {
			const name = document.getElementById('cli-name').value.trim();
			if (!name) return toast('Enter a client name.');
			const res = await api('/admin/clients', 'POST', {
				name,
				type: document.getElementById('cli-type').value,
				permission_mode: document.getElementById('cli-mode').value,
				enabled: true,
			});
			if (res.ok) {
				state.clients = res.clients;
				document.getElementById('cli-name').value = '';
				renderClients();
				renderDashboard();
				toast(`Added client "${name}".`);
			} else {
				toast(res.error || 'Failed to add client.');
			}
		});

		// Provider preset auto-fill
		document.getElementById('mod-provider').addEventListener('change', (e) => {
			const preset = PROVIDER_PRESETS[e.target.value];
			if (preset) {
				document.getElementById('mod-endpoint').value = preset.endpoint;
				if (!document.getElementById('mod-model-id').value) {
					document.getElementById('mod-model-id').placeholder = preset.model || 'model-id';
				}
			}
		});

		// Add AI Model
		document.getElementById('mod-add-btn').addEventListener('click', async () => {
			const label = document.getElementById('mod-label').value.trim();
			const provider = document.getElementById('mod-provider').value;
			const model_id = document.getElementById('mod-model-id').value.trim() || (PROVIDER_PRESETS[provider] && PROVIDER_PRESETS[provider].model) || '';
			const endpoint = document.getElementById('mod-endpoint').value.trim();
			const api_key = document.getElementById('mod-api-key').value.trim();
			const is_default = document.getElementById('mod-is-default').checked;
			if (!label) return toast('Enter a display name for the model.');
			const res = await api('/admin/models', 'POST', { label, provider, model_id, endpoint, api_key, is_default });
			if (res.ok) {
				state.models = res.models;
				document.getElementById('mod-label').value = '';
				document.getElementById('mod-model-id').value = '';
				document.getElementById('mod-api-key').value = '';
				document.getElementById('mod-is-default').checked = false;
				renderModels();
				renderDashboard();
				toast(`Added model "${label}".`);
			} else {
				toast(res.error || 'Failed to add model.');
			}
		});

		document.getElementById('omcp-save-modules').addEventListener('click', async () => {
			const mods = {};
			document.querySelectorAll('.omcp-mod-toggle').forEach((el) => {
				mods[el.dataset.mod] = el.checked;
			});
			await api('/admin/settings', 'POST', { enabled_modules: mods });
			state = await api('/admin/state');
			renderDashboard();
			renderModules();
			renderPlaygroundTools(document.getElementById('pg-search').value);
			toast('Module settings saved.');
		});

		document.getElementById('pg-search').addEventListener('input', (e) => {
			renderPlaygroundTools(e.target.value);
		});

		document.getElementById('pg-run-tool').addEventListener('click', async () => {
			if (!selectedTool) {
				toast('Select a tool first.');
				return;
			}
			let parsed = {};
			try {
				parsed = JSON.parse(document.getElementById('pg-args').value || '{}');
			} catch (err) {
				toast('Invalid JSON arguments.');
				return;
			}
			document.getElementById('pg-output').textContent = 'Running...';
			const res = await api('/admin/run-tool', 'POST', { name: selectedTool.name, arguments: parsed });
			document.getElementById('pg-timing').textContent = `(${res.duration_ms || 0} ms)`;
			document.getElementById('pg-output').textContent = JSON.stringify(res, null, 2);
		});

		async function runRawRpc(payload) {
			document.getElementById('pg-output').textContent = 'Sending JSON-RPC...';
			const t0 = performance.now();
			const res = await fetch(cfg.rpcUrl, {
				method: 'POST',
				headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.nonce },
				body: JSON.stringify(payload),
			});
			const json = await res.json();
			document.getElementById('pg-timing').textContent = `(${Math.round(performance.now() - t0)} ms)`;
			document.getElementById('pg-output').textContent = JSON.stringify(json, null, 2);
		}

		document.getElementById('pg-rpc-init').addEventListener('click', () => {
			runRawRpc({ jsonrpc: '2.0', id: 1, method: 'initialize', params: { protocolVersion: '2025-03-26' } });
		});

		document.getElementById('pg-rpc-list').addEventListener('click', () => {
			runRawRpc({ jsonrpc: '2.0', id: 2, method: 'tools/list', params: {} });
		});

		const refTabBtn = document.getElementById('omcp-refresh-connections-tab');
		if (refTabBtn) {
			refTabBtn.addEventListener('click', async () => {
				const res = await api('/admin/connections');
				state.connections = res.connections || [];
				renderConnections();
				renderDashboard();
				toast('Connection status refreshed.');
			});
		}
		document.getElementById('omcp-refresh-connections').addEventListener('click', async () => {
			const res = await api('/admin/connections');
			state.connections = res.connections || [];
			renderConnections();
			renderDashboard();
			toast('Connection status refreshed.');
		});
		document.getElementById('omcp-refresh-edits').addEventListener('click', loadEdits);
		document.getElementById('omcp-refresh-logs').addEventListener('click', loadLogs);
		document.getElementById('omcp-clear-logs').addEventListener('click', async () => {
			await api('/admin/logs', 'DELETE');
			loadLogs();
			toast('Audit logs cleared.');
		});

		document.getElementById('ws-create-btn').addEventListener('click', async () => {
			const name = document.getElementById('ws-name').value.trim();
			const description = document.getElementById('ws-desc').value.trim();
			if (!name) return toast('Enter a workspace name.');
			const res = await api('/admin/workspaces', 'POST', { name, description });
			if (res.ok) {
				document.getElementById('ws-name').value = '';
				document.getElementById('ws-desc').value = '';
				toast('Workspace created.');
				loadWorkspaces();
			} else {
				toast(res.error || 'Error creating workspace.');
			}
		});

		document.getElementById('ws-quick-snapshot').addEventListener('click', async () => {
			const res = await api('/admin/workspaces/0/snapshot', 'POST', { label: 'Quick Site Snapshot' });
			toast(res.ok ? 'Site snapshot saved.' : res.error || 'Snapshot failed');
			loadWorkspaces();
		});
	}

	document.addEventListener('DOMContentLoaded', boot);
})();
