(function () {
	'use strict';

	const cfg = window.OpenMCPConfig || {};
	const { __, sprintf } = wp.i18n;
	let state = { settings: {}, modules: [], tools: [], clients: [], models: [], connections: [], endpoint: '' };
	let selectedTool = null;

	// Secrets are stored hashed on the server, so they are only known right after creation/rotation.
	let freshMasterToken = '';
	let freshOauthSecret = '';
	const freshClientTokens = {};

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
					renderUsage();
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
		document.getElementById('omcp-token').value = freshMasterToken || s.bearer_token_masked || '';
		const oa = state.oauth || {};
		const oaId = document.getElementById('omcp-oauth-client-id');
		const oaSec = document.getElementById('omcp-oauth-client-secret');
		if (oaId) oaId.value = oa.client_id || '';
		if (oaSec) oaSec.value = freshOauthSecret || oa.client_secret_masked || '';
		document.getElementById('set-enabled').checked = !!s.enabled;
		document.getElementById('set-app-password').checked = !!s.allow_app_password;
		document.getElementById('set-dangerous').checked = !!s.allow_dangerous_tools;
		document.getElementById('set-cors').value = s.cors_origins || '';
		document.getElementById('set-oauth-redirects').value = s.oauth_static_redirect_uris || '';
		document.getElementById('set-log-days').value = s.log_retention_days || 30;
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
						Authorization: 'Bearer ' + (freshMasterToken || __('<YOUR_MASTER_TOKEN>', 'open-mcp')),
					},
				},
			},
		};
		document.getElementById('omcp-client-snippet').textContent = JSON.stringify(snippet, null, 2);
	}

	function buildClientConfig(client) {
		const url = state.endpoint || cfg.rpcUrl;
		const token = freshClientTokens[client.id] || '<YOUR_CLIENT_TOKEN>';
		if (client.type === 'gemini') {
			return `MCP Server URL: ${url}\nHeader: Authorization: Bearer ${token}`;
		}
		return JSON.stringify(
			{
				mcpServers: {
					[client.slug || 'open-mcp-wordpress']: {
						url,
						headers: {
							Authorization: 'Bearer ' + token,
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
			pillText.textContent = sprintf(__('%1$d Connected • %2$d Models', 'open-mcp'), conns.length, models.length);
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
			? '<p class="description">' + esc(__('No active client requests recorded yet. Once Gemini or LM Studio calls any tool, it will appear here automatically.', 'open-mcp')) + '</p>'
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
							Calls: <strong>${c.call_count || 0}</strong> &bull; Last seen: ${esc(c.last_seen || __('Just now', 'open-mcp'))}${c.ip ? ' &bull; IP: ' + esc(c.ip) : ''}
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
					const next = prompt(__('Rename connected client:', 'open-mcp'), btn.dataset.name || '');
					if (!next || !next.trim()) return;
					const res = await api('/admin/connections/rename', 'POST', { key: btn.dataset.key, name: next.trim() });
					if (res.ok) {
						state.connections = res.connections || [];
						renderConnections();
						renderDashboard();
						toast(__('Client renamed.', 'open-mcp'));
					} else {
						toast(res.error || __('Rename failed.', 'open-mcp'));
					}
				});
			});
			list.querySelectorAll('.omcp-conn-revoke').forEach((btn) => {
				btn.addEventListener('click', async () => {
					const note = btn.dataset.method === 'Master Token'
						? __('Remove this session record? (To block Master Token access completely, also click Rotate on Master Bearer Token.)', 'open-mcp')
						: __('Revoke access for this connected client?', 'open-mcp');
					if (!confirm(note)) return;
					const res = await api('/admin/connections/revoke', 'POST', { key: btn.dataset.key });
					if (res.ok) {
						state.connections = res.connections || [];
						state.clients = res.clients || state.clients;
						renderConnections();
						renderClients();
						renderDashboard();
						toast(__('Access revoked.', 'open-mcp'));
					}
				});
			});
		});
	}

	function usageBar(c) {
		const u = c.usage || {};
		const limit = Number(u.limit) || 0;
		const periodText = { hour: __('this hour', 'open-mcp'), day: __('today', 'open-mcp'), month: __('this month', 'open-mcp') };
		if (!limit) {
			return `<div class="omcp-usage"><div class="omcp-usage-head"><span>${esc(sprintf(__('%1$d calls today • %2$d this month', 'open-mcp'), Number(u.day) || 0, Number(u.month) || 0))}</span><span>${esc(__('No limit', 'open-mcp'))}</span></div></div>`;
		}
		const used = Number(u.used) || 0;
		const pct = Math.max(0, Math.min(100, Number(u.percent) || 0));
		const level = pct >= 90 ? 'high' : pct >= 75 ? 'mid' : 'low';
		const foot = used >= limit
			? sprintf(__('Limit reached. Calls are refused until it resets in %s.', 'open-mcp'), u.resets_in || '')
			: sprintf(__('%1$d left • resets in %2$s', 'open-mcp'), Math.max(0, limit - used), u.resets_in || '');
		return `
				<div class="omcp-usage">
					<div class="omcp-usage-head"><span>${esc(sprintf(__('%1$d / %2$d calls %3$s', 'open-mcp'), used, limit, periodText[u.period] || ''))}</span><span>${pct}%</span></div>
					<div class="omcp-usage-track" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="${pct}" aria-label="${esc(sprintf(__('Usage for %s', 'open-mcp'), c.name))}"><div class="omcp-usage-fill omcp-usage-${level}" style="width:${pct}%"></div></div>
					<div class="omcp-usage-foot">${esc(foot)}</div>
				</div>`;
	}

	const kindLabel = { master: __('Master token', 'open-mcp'), client: __('Client token', 'open-mcp'), oauth: __('OAuth app', 'open-mcp') };
	let usageTimer = null;

	function scheduleUsageRefresh() {
		clearTimeout(usageTimer);
		usageTimer = setTimeout(async () => {
			const res = await api('/admin/usage');
			if (res && Array.isArray(res.usage)) {
				state.usage = res.usage;
				renderUsage();
			}
		}, 300);
	}

	function renderUsage() {
		const list = document.getElementById('omcp-usage-list');
		if (!list) return;
		const rows = state.usage || [];
		if (!rows.length) {
			list.innerHTML = '<p class="description">' + esc(__('Nothing connected yet. Once an AI client signs in or uses a token, its usage appears here.', 'open-mcp')) + '</p>';
			return;
		}
		const periodLabel = { hour: __('per hour', 'open-mcp'), day: __('per day', 'open-mcp'), month: __('per month', 'open-mcp') };
		list.innerHTML = rows
			.map((r) => {
				const u = r.usage || {};
				return `
			<div class="omcp-list-card">
				<div class="omcp-row-between">
					<div><strong>${esc(r.name)}</strong>${r.kind === 'master' ? '' : ` <span class="omcp-tag omcp-tag-gray">${esc(kindLabel[r.kind] || r.kind)}</span>`}</div>
				</div>
				${usageBar(r)}
				<div class="omcp-input-row omcp-limit-row">
					<label class="omcp-limit-label" for="ulim-${esc(r.key)}">${esc(__('Usage limit', 'open-mcp'))}</label>
					<input type="number" id="ulim-${esc(r.key)}" class="omcp-input omcp-u-limit" min="0" max="1000000" step="1" value="${Number(u.limit) || 0}" />
					<select class="omcp-input omcp-u-period" aria-label="${esc(__('Limit period', 'open-mcp'))}">
						${['hour', 'day', 'month'].map((p) => `<option value="${p}"${u.period === p ? ' selected' : ''}>${esc(periodLabel[p])}</option>`).join('')}
					</select>
					<button class="button omcp-u-save" data-key="${esc(r.key)}">${esc(__('Save Limit', 'open-mcp'))}</button>
					<button class="button omcp-u-reset" data-key="${esc(r.key)}">${esc(__('Reset Usage', 'open-mcp'))}</button>
				</div>
			</div>`;
			})
			.join('');

		list.querySelectorAll('.omcp-u-save').forEach((btn) => {
			btn.addEventListener('click', async () => {
				const row = btn.closest('.omcp-limit-row');
				const limit = parseInt(row.querySelector('.omcp-u-limit').value, 10);
				if (!Number.isInteger(limit) || limit < 0) return toast(__('Enter a whole number, or 0 for no limit.', 'open-mcp'));
				const res = await api('/admin/usage/limit', 'POST', { key: btn.dataset.key, limit_calls: limit, limit_period: row.querySelector('.omcp-u-period').value });
				if (res.ok) {
					state.usage = res.usage;
					state.clients = res.clients;
					renderUsage();
					renderClients();
					toast(limit > 0 ? __('Usage limit saved.', 'open-mcp') : __('Usage limit removed.', 'open-mcp'));
				} else {
					toast(res.error || __('The limit could not be saved.', 'open-mcp'));
				}
			});
		});
		list.querySelectorAll('.omcp-u-reset').forEach((btn) => {
			btn.addEventListener('click', async () => {
				if (!confirm(__('Reset the usage counters for this connection? It can make calls again right away.', 'open-mcp'))) return;
				const res = await api('/admin/usage/reset', 'POST', { key: btn.dataset.key });
				if (res.ok) {
					state.usage = res.usage;
					state.clients = res.clients;
					renderUsage();
					renderClients();
					toast(__('Usage reset.', 'open-mcp'));
				} else {
					toast(res.error || __('Usage could not be reset.', 'open-mcp'));
				}
			});
		});
	}

	function renderClients() {
		scheduleUsageRefresh();
		const list = document.getElementById('omcp-clients-list');
		const clients = state.clients || [];
		if (!clients.length) {
			list.innerHTML = '<p class="description">' + esc(__('No individual clients added yet. Add Gemini, LM Studio, Claude, or Cursor above to issue per-client tokens.', 'open-mcp')) + '</p>';
			return;
		}
		const modeLabel = { full: 'Full Access', approval: 'Approval Required', read_only: 'Read-Only' };
		const periodLabel = { hour: __('per hour', 'open-mcp'), day: __('per day', 'open-mcp'), month: __('per month', 'open-mcp') };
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
				${usageBar(c)}
				<div class="omcp-input-row omcp-limit-row">
					<label class="omcp-limit-label" for="lim-${esc(c.id)}">${esc(__('Usage limit', 'open-mcp'))}</label>
					<input type="number" id="lim-${esc(c.id)}" class="omcp-input omcp-cli-limit" min="0" max="1000000" step="1" value="${Number(c.limit_calls) || 0}" />
					<select class="omcp-input omcp-cli-period" aria-label="${esc(__('Limit period', 'open-mcp'))}">
						${['hour', 'day', 'month'].map((p) => `<option value="${p}"${c.limit_period === p ? ' selected' : ''}>${esc(periodLabel[p])}</option>`).join('')}
					</select>
					<button class="button omcp-cli-save-limit" data-id="${esc(c.id)}">${esc(__('Save Limit', 'open-mcp'))}</button>
					<button class="button omcp-cli-reset-usage" data-id="${esc(c.id)}">${esc(__('Reset Usage', 'open-mcp'))}</button>
				</div>
				<div class="omcp-input-row" style="margin-top:8px;">
					<input type="text" readonly class="omcp-input omcp-mono" value="${esc(freshClientTokens[c.id] || c.token_masked || '')}" />
					<button class="button omcp-cli-copy-cfg" data-id="${esc(c.id)}">Copy Config</button>
					<button class="button omcp-cli-rotate" data-id="${esc(c.id)}">Rotate</button>
					<button class="button omcp-cli-toggle" data-id="${esc(c.id)}">${c.enabled ? 'Disable' : 'Enable'}</button>
					<button class="button omcp-cli-del" data-id="${esc(c.id)}">Delete</button>
				</div>
			</div>`
			)
			.join('');

		list.querySelectorAll('.omcp-cli-save-limit').forEach((btn) => {
			btn.addEventListener('click', async () => {
				const c = (state.clients || []).find((x) => x.id === btn.dataset.id);
				if (!c) return;
				const row = btn.closest('.omcp-limit-row');
				const limit = parseInt(row.querySelector('.omcp-cli-limit').value, 10);
				if (!Number.isInteger(limit) || limit < 0) return toast(__('Enter a whole number, or 0 for no limit.', 'open-mcp'));
				const res = await api('/admin/clients', 'POST', {
					id: c.id,
					name: c.name,
					type: c.type,
					permission_mode: c.permission_mode,
					enabled: c.enabled,
					limit_calls: limit,
					limit_period: row.querySelector('.omcp-cli-period').value,
				});
				if (res.ok) {
					state.clients = res.clients;
					renderClients();
					toast(limit > 0 ? __('Usage limit saved.', 'open-mcp') : __('Usage limit removed.', 'open-mcp'));
				} else {
					toast(res.error || __('The limit could not be saved.', 'open-mcp'));
				}
			});
		});

		list.querySelectorAll('.omcp-cli-reset-usage').forEach((btn) => {
			btn.addEventListener('click', async () => {
				if (!confirm(__('Reset the usage counters for this client? It can make calls again right away.', 'open-mcp'))) return;
				const res = await api(`/admin/clients/${btn.dataset.id}/reset-usage`, 'POST');
				if (res.ok) {
					state.clients = res.clients;
					renderClients();
					toast(__('Usage reset.', 'open-mcp'));
				} else {
					toast(res.error || __('Usage could not be reset.', 'open-mcp'));
				}
			});
		});

		list.querySelectorAll('.omcp-cli-copy-cfg').forEach((btn) => {
			btn.addEventListener('click', () => {
				const c = (state.clients || []).find((x) => x.id === btn.dataset.id);
				if (!c) return;
				navigator.clipboard.writeText(buildClientConfig(c));
				toast(
					freshClientTokens[c.id]
						? sprintf(__('Copied config for %s.', 'open-mcp'), c.name)
						: sprintf(__('Copied config for %s. The token is hidden after creation, so replace <YOUR_CLIENT_TOKEN> or click Rotate to get a new one.', 'open-mcp'), c.name)
				);
			});
		});

		list.querySelectorAll('.omcp-cli-rotate').forEach((btn) => {
			btn.addEventListener('click', async () => {
				if (!confirm(__('Rotate token for this client? The old token stops working immediately.', 'open-mcp'))) return;
				const res = await api(`/admin/clients/${btn.dataset.id}/rotate`, 'POST');
				if (res.ok) {
					if (res.client && res.client.token) freshClientTokens[res.client.id] = res.client.token;
					state.clients = res.clients;
					renderClients();
					toast(__('Client token rotated. Copy it now: it will be hidden after you leave this page.', 'open-mcp'));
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
					toast(c.enabled ? __('Client disabled.', 'open-mcp') : __('Client enabled.', 'open-mcp'));
				}
			});
		});

		list.querySelectorAll('.omcp-cli-del').forEach((btn) => {
			btn.addEventListener('click', async () => {
				if (!confirm(__('Delete this MCP client and revoke its token?', 'open-mcp'))) return;
				const res = await api(`/admin/clients/${btn.dataset.id}`, 'DELETE');
				if (res.ok) {
					state.clients = res.clients;
					renderClients();
					renderDashboard();
					toast(__('Client deleted.', 'open-mcp'));
				}
			});
		});
	}

	function renderModels() {
		const list = document.getElementById('omcp-models-list');
		const models = state.models || [];
		if (!models.length) {
			list.innerHTML = '<p class="description">' + esc(__('No AI models configured yet. Add Gemini, LM Studio, OpenAI, Claude, or Ollama above.', 'open-mcp')) + '</p>';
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
					Model: <code>${esc(m.model_id)}</code> &bull; Key: <code>${esc(m.api_key_masked || __('None', 'open-mcp'))}</code>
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
				toast(res.ok ? sprintf(__('Connected (%1$s, %2$s ms)', 'open-mcp'), res.http_code, res.duration_ms) : sprintf(__('Test failed: %s', 'open-mcp'), res.error || __('Unknown error', 'open-mcp')));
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
					toast(sprintf(__('Default model set to %s.', 'open-mcp'), m.label));
				}
			});
		});

		list.querySelectorAll('.omcp-mod-del').forEach((btn) => {
			btn.addEventListener('click', async () => {
				if (!confirm(__('Remove this AI model configuration?', 'open-mcp'))) return;
				const res = await api(`/admin/models/${btn.dataset.id}`, 'DELETE');
				if (res.ok) {
					state.models = res.models;
					renderModels();
					renderDashboard();
					toast(__('Model removed.', 'open-mcp'));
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
			container.innerHTML = '<p class="description">' + esc(__('No proposed or applied MCP edits recorded yet.', 'open-mcp')) + '</p>';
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
				let res = await api(`/admin/edits/${btn.dataset.id}/${btn.dataset.act}`, 'POST');
				if (!res.ok && res.conflict) {
					if (confirm(res.error + '\n\n' + __('Overwrite the current content anyway?', 'open-mcp'))) {
						res = await api(`/admin/edits/${btn.dataset.id}/${btn.dataset.act}`, 'POST', { force: true });
					}
				}
				toast(res.ok ? sprintf(__('Edit #%1$s: %2$s succeeded.', 'open-mcp'), btn.dataset.id, btn.dataset.act) : res.error || __('Action failed', 'open-mcp'));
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
							<div style="font-size:12px;color:#6b7280;">${esc(w.description || __('No description', 'open-mcp'))} &bull; ${(w.items || []).length} pinned items &bull; ${(w.notes || []).length} notes</div>
						</div>
						<button class="button omcp-ws-snap" data-id="${w.id}">Snapshot</button>
					</div>
				</div>`
					)
					.join('')
			: '<p class="description">' + esc(__('No workspaces created yet.', 'open-mcp')) + '</p>';

		wsEl.querySelectorAll('.omcp-ws-snap').forEach((btn) => {
			btn.addEventListener('click', async () => {
				const res = await api(`/admin/workspaces/${btn.dataset.id}/snapshot`, 'POST', { label: 'Workspace Snapshot' });
				toast(res.ok ? __('Snapshot created.', 'open-mcp') : res.error || __('Failed', 'open-mcp'));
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
			: '<p class="description">' + esc(__('No snapshots yet.', 'open-mcp')) + '</p>';

		snapEl.querySelectorAll('.omcp-snap-restore').forEach((btn) => {
			btn.addEventListener('click', async () => {
				if (!confirm(sprintf(__('Restore posts, Elementor layouts, and custom CSS from snapshot #%s? Current content will be overwritten.', 'open-mcp'), btn.dataset.id))) return;
				const res = await api(`/admin/snapshots/${btn.dataset.id}/restore`, 'POST');
				toast(res.ok ? __('Snapshot restored.', 'open-mcp') : res.error || __('Restore failed', 'open-mcp'));
				if (res.ok) loadWorkspaces();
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
					<td><code>${esc(r.client || '')}</code></td>
					<td>${esc(r.duration_ms)} ms</td>
					<td><code>${esc((r.request_args || '').slice(0, 120))}</code></td>
				</tr>`
					)
					.join('')
			: '<tr><td colspan="6">' + esc(__('No audit logs recorded yet.', 'open-mcp')) + '</td></tr>';
	}

	async function boot() {
		initTabs();
		state = await api('/admin/state');
		renderDashboard();
		renderConnections();
		renderUsage();
		renderClients();
		renderModels();
		renderModules();
		renderPlaygroundTools();
		loadEdits();

		// Deep links such as admin.php?page=open-mcp#clients (used by the Dashboard widget).
		const wanted = document.querySelector('.omcp-tab[data-tab="' + window.location.hash.replace(/[^a-z]/g, '') + '"]');
		if (wanted) wanted.click();

		document.getElementById('omcp-refresh-usage').addEventListener('click', scheduleUsageRefresh);
		document.getElementById('omcp-copy-endpoint').addEventListener('click', () => {
			navigator.clipboard.writeText(document.getElementById('omcp-endpoint').value);
			toast(__('Endpoint URL copied.', 'open-mcp'));
		});
		document.getElementById('omcp-copy-token').addEventListener('click', () => {
			if (!freshMasterToken) {
				toast(__('The master token is stored hashed and cannot be shown again. Click Rotate to create a new one.', 'open-mcp'));
				return;
			}
			navigator.clipboard.writeText(freshMasterToken);
			toast(__('Master Bearer token copied.', 'open-mcp'));
		});
		document.getElementById('omcp-copy-oauth-id').addEventListener('click', () => {
			navigator.clipboard.writeText(document.getElementById('omcp-oauth-client-id').value);
			toast(__('OAuth Client ID copied.', 'open-mcp'));
		});
		document.getElementById('omcp-copy-oauth-secret').addEventListener('click', () => {
			if (!freshOauthSecret) {
				toast(__('The OAuth Client Secret is stored hashed and cannot be shown again. Click Rotate to create a new one.', 'open-mcp'));
				return;
			}
			navigator.clipboard.writeText(freshOauthSecret);
			toast(__('OAuth Client Secret copied.', 'open-mcp'));
		});
		document.getElementById('omcp-rotate-oauth-secret').addEventListener('click', async () => {
			if (!confirm(__('Rotate the OAuth Client Secret? Apps using the old secret must be updated.', 'open-mcp'))) return;
			const res = await api('/admin/rotate-oauth-secret', 'POST');
			state.oauth = res.oauth || {};
			freshOauthSecret = state.oauth.client_secret || '';
			renderDashboard();
			toast(__('OAuth Client Secret rotated. Copy it now: it will be hidden after you leave this page.', 'open-mcp'));
		});
		document.getElementById('omcp-rotate-token').addEventListener('click', async () => {
			if (!confirm(__('Rotate the master Bearer token? The old token stops working immediately.', 'open-mcp'))) return;
			const res = await api('/admin/rotate-token', 'POST');
			freshMasterToken = res.bearer_token || '';
			if (res.settings) state.settings = res.settings;
			renderDashboard();
			toast(__('Master Bearer token rotated. Copy it now: it will be hidden after you leave this page.', 'open-mcp'));
		});

		document.getElementById('omcp-save-settings').addEventListener('click', async () => {
			const dangerous = document.getElementById('set-dangerous').checked;
			if (dangerous && !state.settings.allow_dangerous_tools && !confirm(__('Advanced tools let MCP clients run SQL SELECTs, change options and user meta, schedule cron hooks, and activate or deactivate plugins. Enable them?', 'open-mcp'))) {
				return;
			}
			const res = await api('/admin/settings', 'POST', {
				enabled: document.getElementById('set-enabled').checked,
				require_approval: document.getElementById('set-require-approval').checked,
				read_only_mode: document.getElementById('set-read-only').checked,
				audit_logging: document.getElementById('set-audit-logging').checked,
				allow_query_token: document.getElementById('set-query-token').checked,
				allow_app_password: document.getElementById('set-app-password').checked,
				allow_dangerous_tools: dangerous,
				cors_origins: document.getElementById('set-cors').value,
				oauth_static_redirect_uris: document.getElementById('set-oauth-redirects').value,
				log_retention_days: parseInt(document.getElementById('set-log-days').value, 10) || 30,
			});
			if (!res.settings) {
				toast(res.error || __('Settings could not be saved.', 'open-mcp'));
				return;
			}
			state.settings = res.settings;
			renderDashboard();
			toast(__('Settings saved.', 'open-mcp'));
		});

		// Add MCP Client
		document.getElementById('cli-add-btn').addEventListener('click', async () => {
			const name = document.getElementById('cli-name').value.trim();
			if (!name) return toast(__('Enter a client name.', 'open-mcp'));
			const res = await api('/admin/clients', 'POST', {
				name,
				type: document.getElementById('cli-type').value,
				permission_mode: document.getElementById('cli-mode').value,
				limit_calls: parseInt(document.getElementById('cli-limit').value, 10) || 0,
				limit_period: document.getElementById('cli-period').value,
				enabled: true,
			});
			if (res.ok) {
				if (res.client && res.client.token) freshClientTokens[res.client.id] = res.client.token;
				state.clients = res.clients;
				document.getElementById('cli-name').value = '';
				renderClients();
				renderDashboard();
				toast(sprintf(__('Added client "%s". Copy its token now: it will be hidden after you leave this page.', 'open-mcp'), name));
			} else {
				toast(res.error || __('Failed to add client.', 'open-mcp'));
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
			if (!label) return toast(__('Enter a display name for the model.', 'open-mcp'));
			const res = await api('/admin/models', 'POST', { label, provider, model_id, endpoint, api_key, is_default });
			if (res.ok) {
				state.models = res.models;
				document.getElementById('mod-label').value = '';
				document.getElementById('mod-model-id').value = '';
				document.getElementById('mod-api-key').value = '';
				document.getElementById('mod-is-default').checked = false;
				renderModels();
				renderDashboard();
				toast(sprintf(__('Added model "%s".', 'open-mcp'), label));
			} else {
				toast(res.error || __('Failed to add model.', 'open-mcp'));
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
			toast(__('Module settings saved.', 'open-mcp'));
		});

		document.getElementById('pg-search').addEventListener('input', (e) => {
			renderPlaygroundTools(e.target.value);
		});

		document.getElementById('pg-run-tool').addEventListener('click', async () => {
			if (!selectedTool) {
				toast(__('Select a tool first.', 'open-mcp'));
				return;
			}
			let parsed = {};
			try {
				parsed = JSON.parse(document.getElementById('pg-args').value || '{}');
			} catch (err) {
				toast(__('Invalid JSON arguments.', 'open-mcp'));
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
			runRawRpc({ jsonrpc: '2.0', id: 1, method: 'initialize', params: { protocolVersion: '2025-11-25', capabilities: {}, clientInfo: { name: 'Open MCP Playground', version: cfg.version || '' } } });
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
				toast(__('Connection status refreshed.', 'open-mcp'));
			});
		}
		document.getElementById('omcp-refresh-connections').addEventListener('click', async () => {
			const res = await api('/admin/connections');
			state.connections = res.connections || [];
			renderConnections();
			renderDashboard();
			toast(__('Connection status refreshed.', 'open-mcp'));
		});
		document.getElementById('omcp-refresh-edits').addEventListener('click', loadEdits);
		document.getElementById('omcp-refresh-logs').addEventListener('click', loadLogs);
		document.getElementById('omcp-clear-logs').addEventListener('click', async () => {
			if (!confirm(__('Delete all audit log entries? This cannot be undone.', 'open-mcp'))) return;
			await api('/admin/logs', 'DELETE');
			loadLogs();
			toast(__('Audit logs cleared.', 'open-mcp'));
		});

		document.getElementById('ws-create-btn').addEventListener('click', async () => {
			const name = document.getElementById('ws-name').value.trim();
			const description = document.getElementById('ws-desc').value.trim();
			if (!name) return toast(__('Enter a workspace name.', 'open-mcp'));
			const res = await api('/admin/workspaces', 'POST', { name, description });
			if (res.ok) {
				document.getElementById('ws-name').value = '';
				document.getElementById('ws-desc').value = '';
				toast(__('Workspace created.', 'open-mcp'));
				loadWorkspaces();
			} else {
				toast(res.error || __('Error creating workspace.', 'open-mcp'));
			}
		});

		document.getElementById('ws-quick-snapshot').addEventListener('click', async () => {
			const res = await api('/admin/workspaces/0/snapshot', 'POST', { label: 'Quick Site Snapshot' });
			toast(res.ok ? __('Site snapshot saved.', 'open-mcp') : res.error || __('Snapshot failed', 'open-mcp'));
			loadWorkspaces();
		});
	}

	document.addEventListener('DOMContentLoaded', boot);
})();
