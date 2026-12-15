#!/usr/bin/env python3
"""
Open MCP integration tests.

Runs against a real, disposable WordPress site with the plugin active. It creates and deletes content,
users and tokens, so never point it at a site you care about.

    WP_CLI="wp --path=/path/to/site" BASE=http://localhost:8089 ADMIN_USER=admin ADMIN_PASS=... \
        python3 tests/integration/run.py

Requires: Python 3.8+, WP-CLI, pretty permalinks, and a web server with at least 2 workers.
"""
import base64
import hashlib
import http.cookiejar as cookiejar
import json
import os
import re
import secrets
import shlex
import subprocess
import sys
import urllib.error
import urllib.parse
import urllib.request

BASE = os.environ.get("BASE", "http://localhost:8089").rstrip("/")
WP_CLI = shlex.split(os.environ.get("WP_CLI", "wp"))
ADMIN_USER = os.environ.get("ADMIN_USER", "admin")
ADMIN_PASS = os.environ.get("ADMIN_PASS", "")
API = BASE + "/wp-json/open-mcp/v1"
AUTHZ = BASE + "/open-mcp-oauth/authorize"

passed, failed = 0, []


def check(name, cond, detail=""):
    global passed
    if cond:
        passed += 1
    else:
        failed.append(name)
        print("FAIL  %s  %s" % (name, str(detail)[:400]))


def wp(code, user=None):
    cmd = WP_CLI + ["eval", code]
    if user:
        cmd.append("--user=" + user)
    out = subprocess.run(cmd, capture_output=True, text=True)
    if out.returncode != 0:
        raise RuntimeError("wp eval failed: " + out.stderr + out.stdout)
    return out.stdout.strip()


def settings(**kw):
    wp("Open_MCP_Core::instance()->update_settings(json_decode(%s, true));" % json.dumps(json.dumps(kw)))


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *a, **k):
        return None


def http(method, url, data=None, headers=None, jar=None, form=False):
    """Return (status, body_text, headers). Never follows redirects."""
    handlers = [NoRedirect()]
    if jar is not None:
        handlers.append(urllib.request.HTTPCookieProcessor(jar))
    opener = urllib.request.build_opener(*handlers)
    hdrs = dict(headers or {})
    body = None
    if data is not None:
        if form:
            body = urllib.parse.urlencode(data).encode()
            hdrs.setdefault("Content-Type", "application/x-www-form-urlencoded")
        elif isinstance(data, (bytes, str)):
            body = data.encode() if isinstance(data, str) else data
            hdrs.setdefault("Content-Type", "application/json")
        else:
            body = json.dumps(data).encode()
            hdrs.setdefault("Content-Type", "application/json")
    req = urllib.request.Request(url, data=body, headers=hdrs, method=method)
    try:
        with opener.open(req, timeout=60) as r:
            return r.status, r.read().decode("utf-8", "replace"), r.headers
    except urllib.error.HTTPError as e:
        return e.code, e.read().decode("utf-8", "replace"), e.headers


def rpc(token, payload, headers=None):
    h = dict(headers or {})
    if token:
        h["Authorization"] = "Bearer " + token
    st, body, hd = http("POST", API + "/rpc", payload, h)
    try:
        return st, json.loads(body) if body else None, hd
    except ValueError:
        return st, body, hd


def call(token, tool, args=None):
    """Return (ok, data, raw). ok is False for isError results and JSON-RPC errors."""
    st, j, _ = rpc(token, {"jsonrpc": "2.0", "id": 1, "method": "tools/call", "params": {"name": tool, "arguments": args or {}}})
    if not isinstance(j, dict):
        return False, None, j
    if "error" in j:
        return False, j["error"].get("message"), j
    res = j.get("result", {})
    text = res.get("content", [{}])[0].get("text", "")
    try:
        data = json.loads(text)
    except ValueError:
        data = text
    return (not res.get("isError")), data, j


def tool_names(token):
    _, j, _ = rpc(token, {"jsonrpc": "2.0", "id": 1, "method": "tools/list"})
    return {t["name"]: t for t in j["result"]["tools"]}


def pkce():
    verifier = secrets.token_urlsafe(48)
    challenge = base64.urlsafe_b64encode(hashlib.sha256(verifier.encode()).digest()).rstrip(b"=").decode()
    return verifier, challenge


def login(user, password):
    jar = cookiejar.CookieJar()
    http("GET", BASE + "/wp-login.php", jar=jar)
    st, _, _ = http("POST", BASE + "/wp-login.php", {"log": user, "pwd": password, "wp-submit": "Log In", "testcookie": "1"}, jar=jar, form=True)
    assert st in (302, 200), "login failed"
    return jar


def reset_dcr_limit():
    wp("global $wpdb; $wpdb->query( \"DELETE FROM {$wpdb->options} WHERE option_name LIKE '%omcp_dcr_rl_%'\" ); wp_cache_flush();")


def register(**meta):
    meta.setdefault("redirect_uris", ["https://client.example/cb"])
    st, body, _ = http("POST", API + "/oauth/register", meta)
    return st, json.loads(body)


def authorize_params(client_id, redirect, challenge, **extra):
    p = {"client_id": client_id, "redirect_uri": redirect, "response_type": "code", "state": "st8", "code_challenge": challenge, "code_challenge_method": "S256"}
    p.update(extra)
    return p


def get_code(jar, client_id, redirect, challenge, read_only=False, scope=None):
    p = authorize_params(client_id, redirect, challenge)
    if scope:
        p["scope"] = scope
    st, html, _ = http("GET", AUTHZ + "?" + urllib.parse.urlencode(p), jar=jar)
    m = re.search(r'name="omcp_oauth_nonce" value="([^"]+)"', html)
    if not m:
        return None, st, html
    form = dict(p, omcp_oauth_nonce=m.group(1), decision="approve")
    if read_only:
        form["read_only"] = "1"
    st, _, hd = http("POST", AUTHZ, form, jar=jar, form=True)
    loc = hd.get("Location", "")
    q = urllib.parse.parse_qs(urllib.parse.urlparse(loc).query)
    return q.get("code", [None])[0], st, loc


def token_req(**form):
    st, body, _ = http("POST", API + "/oauth/token", form, form=True)
    try:
        return st, json.loads(body)
    except ValueError:
        return st, body


# --------------------------------------------------------------------------------------------------------------
print("Setting up...")
wp("""
global $wpdb;
foreach ( array( 'open_mcp_oauth_clients', 'open_mcp_oauth_tokens', 'open_mcp_clients', 'open_mcp_connections' ) as $o ) { delete_option( $o ); }
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient%omcp\\_%'" );
$wpdb->query( "TRUNCATE {$wpdb->prefix}open_mcp_edits" );
$wpdb->query( "TRUNCATE {$wpdb->prefix}open_mcp_snapshots" );
$wpdb->query( "TRUNCATE {$wpdb->prefix}open_mcp_workspaces" );
$wpdb->query( "TRUNCATE {$wpdb->prefix}open_mcp_usage" );
delete_transient( 'elementor_activation_redirect' );
""")
settings(enabled=True, read_only_mode=False, require_approval=False, allow_dangerous_tools=False, cors_origins="", allow_query_token=False, allow_app_password=True, oauth_static_redirect_uris="", audit_logging=True)
MASTER = wp("echo Open_MCP_Core::instance()->rotate_token();")
toks = json.loads(wp("""
$c = Open_MCP_Core::instance(); $o = array();
foreach ( array( 'ro' => 'read_only', 'ap' => 'approval', 'fu' => 'full' ) as $n => $m ) { $r = $c->save_client( array( 'name' => "t-$n", 'permission_mode' => $m ) ); $o[ $n ] = $r['token']; }
echo wp_json_encode( $o );
"""))
RO, AP, FU = toks["ro"], toks["ap"], toks["fu"]
MU = wp("echo WPMU_PLUGIN_DIR;")
os.makedirs(MU, exist_ok=True)
with open(os.path.join(MU, "omcp-test-helper.php"), "w") as f:
    f.write("<?php\nadd_filter( 'open_mcp_token_user_id', function ( $id ) { $o = (int) get_option( 'omcp_test_token_user', 0 ); return $o ? $o : $id; } );\n")
wp("delete_option( 'omcp_test_token_user' );")

# ---------------------------------------------------------------------------------------------------- AUTH
st, j, hd = rpc(None, {"jsonrpc": "2.0", "id": 1, "method": "ping"})
check("auth: no token is 401", st == 401 and "resource_metadata" in (hd.get("WWW-Authenticate") or ""), (st, j))
check("auth: bad token is 401", rpc("omcp_nope", {"jsonrpc": "2.0", "id": 1, "method": "ping"})[0] == 401)
check("auth: master token works", rpc(MASTER, {"jsonrpc": "2.0", "id": 1, "method": "ping"})[0] == 200)
for name, t in toks.items():
    check("auth: client token %s works" % name, rpc(t, {"jsonrpc": "2.0", "id": 1, "method": "ping"})[0] == 200)
st, _, _ = http("POST", API + "/rpc", {"jsonrpc": "2.0", "id": 1, "method": "ping"}, {"X-Open-MCP-Token": MASTER})
check("auth: X-Open-MCP-Token header works", st == 200)
st, _, _ = http("POST", API + "/rpc?token=" + MASTER, {"jsonrpc": "2.0", "id": 1, "method": "ping"})
check("auth: query-string token is off by default", st == 401)
stored = wp("echo wp_json_encode( array( get_option( 'open_mcp_settings' ), get_option( 'open_mcp_clients' ), get_option( 'open_mcp_oauth_static' ) ) );")
check("auth: no plaintext tokens stored", MASTER not in stored and RO not in stored and FU not in stored and "client_secret\"" not in stored)
settings(enabled=False)
check("auth: disabled server is 503", rpc(MASTER, {"jsonrpc": "2.0", "id": 1, "method": "ping"})[0] == 503)
settings(enabled=True)
st, body, _ = http("GET", API + "/admin/state", headers={"Authorization": "Bearer " + MASTER})
check("auth: bearer tokens do not open wp-admin routes", st in (401, 403), st)
st, body, _ = http("POST", API + "/admin/rotate-token")
check("auth: admin routes need a login", st in (401, 403), st)
st, body, _ = http("GET", API + "/rpc")
check("discovery: no version or tool inventory for anonymous callers", st == 200 and "version" not in body and "active_tools" not in body, body)

# ---------------------------------------------------------------------------------------------------- MODES
post_id = int(wp("echo wp_insert_post( array( 'post_title' => 'Mode test', 'post_content' => 'original', 'post_status' => 'publish' ) );"))
ok, d, _ = call(RO, "wp_list_posts", {})
check("read-only: reads work", ok)
ok, d, _ = call(RO, "wp_create_post", {"title": "x"})
check("read-only: writes blocked", not ok and "Read-Only" in str(d), d)
ro_tools = tool_names(RO)
check("read-only: tools/list only has read-only tools", ro_tools and all(t["annotations"]["readOnlyHint"] for t in ro_tools.values()), [n for n, t in ro_tools.items() if not t["annotations"]["readOnlyHint"]][:5])
for tool, args in (("elementor_set_data", {"post_id": post_id, "elements": []}), ("users_create", {"username": "x1", "email": "x1@example.test"}), ("editor_approve_edit", {"edit_id": 1}), ("editor_reject_edit", {"edit_id": 1}), ("editor_undo_last_edit", {"post_id": post_id}), ("wp_set_post_meta", {"post_id": post_id, "key": "k", "value": "v"}), ("workspace_restore_snapshot", {"snapshot_id": 1}), ("media_delete", {"attachment_id": 1}), ("wp_delete_post", {"post_id": post_id}), ("themes_update_custom_css", {"css": "a{}"})):
    ok, d, _ = call(AP, tool, args)
    check("approval: %s blocked" % tool, not ok and "Approval Mode" in str(d), d)
ok, d, _ = call(AP, "wp_update_post", {"post_id": post_id, "content": "proposed by approval client"})
check("approval: wp_update_post is queued", ok and d.get("queued") is True, d)
edit_id = d.get("edit_id") if ok else 0
check("approval: post unchanged until approved", wp("echo get_post(%d)->post_content;" % post_id) == "original")
ok, d, _ = call(AP, "editor_replace_block_text", {"post_id": post_id, "search": "original", "replace": "changed"})
check("approval: block tools are queued", ok and d.get("queued") is True, d)
ap_tools = tool_names(AP)
writes = sorted(n for n, t in ap_tools.items() if not t["annotations"]["readOnlyHint"])
check("approval: tools/list only offers queueing write tools", writes == sorted(["wp_update_post", "editor_insert_block", "editor_update_block", "editor_delete_block", "editor_move_block", "editor_replace_block_text", "editor_propose_edit"]), writes)
ok, d, _ = call(AP, "editor_propose_edit", {"post_id": post_id, "post_status": "bogus"})
check("approval: invalid post_status rejected at proposal", not ok, d)
ok, d, _ = call(FU, "wp_update_post", {"post_id": post_id, "content": "direct \\\\ back\\slash \"q\""})
check("full: wp_update_post applies", ok and d.get("updated"), d)
check("full: backslashes survive", wp("echo get_post(%d)->post_content;" % post_id) == 'direct \\\\ back\\slash "q"')
ok, d, _ = call(FU, "editor_undo_last_edit", {"post_id": post_id})
check("full: undo restores previous content", ok and wp("echo get_post(%d)->post_content;" % post_id) == "original", d)
ok, d, _ = call(FU, "editor_undo_last_edit", {"post_id": post_id})
check("full: undo twice refused", not ok, d)
settings(read_only_mode=True)
ok, d, _ = call(MASTER, "wp_create_post", {"title": "x"})
check("global read-only blocks the master token", not ok, d)
settings(read_only_mode=False)
for tool in ("db_query_select", "options_set", "options_delete", "cron_schedule_single", "cron_unschedule", "plugins_activate", "plugins_deactivate", "users_set_meta"):
    ok, d, _ = call(MASTER, tool, {"sql": "SELECT 1", "option": "x", "value": "y", "hook": "h", "delay_seconds": 60, "plugin_file": "x", "user_id": 1, "key": "k"})
    check("advanced off: %s blocked" % tool, not ok and "advanced" in str(d).lower(), d)
check("advanced off: advanced tools not listed", "db_query_select" not in tool_names(MASTER))

# Approving through wp-admin (cookie + REST nonce).
jar = login(ADMIN_USER, ADMIN_PASS)
st, html, _ = http("GET", BASE + "/wp-admin/admin.php?page=open-mcp", jar=jar)
m = re.search(r'OpenMCPConfig = \{.*?"nonce":"([a-f0-9]+)"', html)
check("admin: page loads for administrator", st == 200 and m is not None, st)
NONCE = m.group(1) if m else ""
st, body, _ = http("POST", API + "/admin/edits/%d/approve" % edit_id, {}, jar=jar)
check("admin: cookie without REST nonce is refused", st in (401, 403), st)
st, body, _ = http("POST", API + "/admin/edits/%d/approve" % edit_id, {}, {"X-WP-Nonce": NONCE}, jar=jar)
check("admin: approve applies the queued edit", st == 200 and wp("echo get_post(%d)->post_content;" % post_id) == "proposed by approval client", (st, body))
st, body, _ = http("POST", API + "/admin/edits/%d/approve" % edit_id, {}, {"X-WP-Nonce": NONCE}, jar=jar)
check("admin: approving twice is refused", st == 400, (st, body))
st, body, _ = http("POST", API + "/admin/edits/%d/approve" % (edit_id + 1), {}, {"X-WP-Nonce": NONCE}, jar=jar)
check("admin: stale proposal reports a conflict", st == 409, (st, body))

# Capability mapping: tokens mapped to a low-privilege account.
sub_id = int(wp("$u = get_user_by( 'login', 'omcpsub' ); echo $u ? $u->ID : wp_insert_user( array( 'user_login' => 'omcpsub', 'user_email' => 'omcpsub@example.test', 'user_pass' => wp_generate_password(), 'role' => 'subscriber' ) );"))
wp("update_option( 'omcp_test_token_user', %d );" % sub_id)
ok, d, _ = call(MASTER, "wp_create_post", {"title": "x"})
check("capabilities: subscriber-mapped token cannot write", not ok and "capability" in str(d), d)
ok, d, _ = call(MASTER, "users_list", {})
check("capabilities: subscriber-mapped token cannot list users", not ok and "capability" in str(d), d)
wp("delete_option( 'omcp_test_token_user' );")

# ---------------------------------------------------------------------------------------------------- USERS
ok, d, _ = call(FU, "users_create", {"username": "evil_admin", "email": "evil@example.test", "role": "administrator", "password": "Sup3r-secret-pw!"})
check("users: creating an administrator needs advanced tools", not ok and "advanced" in str(d).lower(), d)
ok, d, _ = call(FU, "users_create", {"username": "omcp_editor", "email": "omcp_editor@example.test", "role": "editor"})
check("users: creating an editor works", ok and d.get("user_id"), d)
ed_id = d.get("user_id") if ok else 0
ok, d, _ = call(FU, "users_create", {"username": "omcp_x", "email": "omcp_x@example.test", "role": "nonexistent"})
check("users: unknown role rejected", not ok, d)
ok, d, _ = call(FU, "users_update", {"user_id": 1, "email": "attacker@example.test"})
check("users: changing an administrator's e-mail needs advanced tools", not ok and wp("echo get_userdata(1)->user_email;") != "attacker@example.test", d)
ok, d, _ = call(FU, "users_update", {"user_id": ed_id, "role": "administrator"})
check("users: promoting to administrator needs advanced tools", not ok, d)
ok, d, _ = call(FU, "users_update", {"user_id": ed_id, "display_name": "Ed Itor"})
check("users: harmless profile update works", ok, d)
ok, d, _ = call(FU, "users_delete", {"user_id": 1})
check("users: the connection's own account cannot be deleted", not ok and wp("echo get_userdata(1) ? 'y' : 'n';") == "y", d)
for key in ("", "session_tokens", "_two_factor_totp_key", "_application_passwords", "wp_capabilities"):
    ok, d, _ = call(RO, "users_get_meta", {"user_id": 1, "key": key})
    check("users: get_meta '%s' refused" % key, not ok, d)
ok, d, _ = call(RO, "users_get_meta", {"user_id": 1, "key": "nickname"})
check("users: get_meta nickname works", ok and d.get("value") == ADMIN_USER, d)
call(FU, "users_delete", {"user_id": ed_id})

# ---------------------------------------------------------------------------------------------------- OPTIONS + SQL
wp("""update_option( 'wp_mail_smtp', array( 'smtp' => array( 'host' => 'smtp.example', 'user' => 'u', 'pass' => 'SMTP-PASSWORD-123' ), 'stripe' => array( 'secret_key' => 'sk_live_abc', 'publishable_key' => 'pk_live_abc', 'enabled' => true ) ) );""")
ok, d, raw = call(RO, "options_get", {"option": "wp_mail_smtp"})
txt = json.dumps(d)
check("options: nested secrets are redacted", ok and "SMTP-PASSWORD-123" not in txt and "sk_live_abc" not in txt and "smtp.example" in txt, d)
ok, d, _ = call(RO, "options_get", {"option": "blogname"})
check("options: ordinary options readable", ok and d.get("value"), d)
for opt in ("open_mcp_settings", "open_mcp_oauth_tokens", "_transient_omcp_oauth_code_abc", "auth_salt", "mailserver_pass", "recovery_keys"):
    ok, d, _ = call(RO, "options_get", {"option": opt})
    check("options: %s blocked" % opt, not ok, d)
settings(allow_dangerous_tools=True)
prefix = wp("global $wpdb; echo $wpdb->prefix;")
ok, d, _ = call(MASTER, "db_query_select", {"sql": "SELECT ID, post_title FROM %sposts ORDER BY ID DESC" % prefix, "limit": 3})
check("sql: ordinary SELECT works", ok and d.get("count", 0) >= 1 and d.get("count") <= 3, d)
bad_sql = [
    "SELECT * FROM %susers" % prefix,
    "SELECT * FROM `%susers`" % prefix,
    "SELECT * FROM %susermeta" % prefix,
    "SELECT option_value FROM %soptions" % prefix,
    "SELECT * FROM %s2_options" % prefix,
    "SELECT * FROM %sopen_mcp_logs" % prefix,
    "SELECT * FROM %swoocommerce_api_keys" % prefix,
    "SELECT table_name FROM information_schema.tables",
    "SELECT table_name FROM `information_schema`.`tables`",
    "SELECT User FROM `mysql`.`user`",
    "SELECT @@version",
    "SELECT 1; DROP TABLE x",
    "SELECT 1 INTO OUTFILE '/tmp/x'",
    "SELECT LOAD_FILE('/etc/passwd')",
    "SELECT SLEEP(5)",
    "SELECT 1 /* c */ FROM %sposts" % prefix,
    "UPDATE %sposts SET post_title='x'" % prefix,
    "SELECT ID FROM %sposts LIMIT 100000" % prefix,
    "SELECT (SELECT user_pass FROM %susers LIMIT 1)" % prefix,
]
for q in bad_sql:
    ok, d, _ = call(MASTER, "db_query_select", {"sql": q})
    check("sql: blocked: %s" % q[:48], not ok, d)
ok, d, _ = call(RO, "db_query_select", {"sql": "SELECT 1"})
check("sql: read-only clients cannot use it", not ok, d)
for opt in ("siteurl", "admin_email", "default_role", "users_can_register", "active_plugins", prefix + "user_roles", "open_mcp_settings", "_transient_omcp_oauth_code_x"):
    ok, d, _ = call(MASTER, "options_set", {"option": opt, "value": "x"})
    check("options_set: %s protected" % opt, not ok, d)
settings(allow_dangerous_tools=False)

# ---------------------------------------------------------------------------------------------------- CORS
st, body, hd = http("GET", API + "/rpc", headers={"Origin": "https://evil.example"})
check("cors: unknown origin gets no CORS headers", hd.get("Access-Control-Allow-Origin") is None and hd.get("Access-Control-Allow-Credentials") is None, dict(hd))
st, body, hd = http("OPTIONS", API + "/rpc", headers={"Origin": "https://evil.example", "Access-Control-Request-Method": "POST"})
check("cors: unknown origin preflight gets no CORS headers", hd.get("Access-Control-Allow-Origin") is None, dict(hd))
st, j, hd = rpc(MASTER, {"jsonrpc": "2.0", "id": 1, "method": "ping"}, {"Origin": "https://evil.example"})
check("cors: unknown origin with a valid token is 403", st == 403 and hd.get("Access-Control-Allow-Origin") is None, (st, j))
st, body, hd = http("POST", API + "/oauth/token", {"grant_type": "x"}, {"Origin": "https://evil.example"}, form=True)
check("cors: token endpoint not readable from unknown origins", hd.get("Access-Control-Allow-Origin") is None, dict(hd))
settings(cors_origins="https://app.example\nhttps://other.example")
st, j, hd = rpc(MASTER, {"jsonrpc": "2.0", "id": 1, "method": "ping"}, {"Origin": "https://app.example"})
check("cors: allow-listed origin is reflected exactly", st == 200 and hd.get("Access-Control-Allow-Origin") == "https://app.example", (st, dict(hd)))
check("cors: credentials are never allowed cross-origin", hd.get("Access-Control-Allow-Credentials") is None)
st, body, hd = http("OPTIONS", API + "/rpc", headers={"Origin": "https://app.example", "Access-Control-Request-Method": "POST", "Access-Control-Request-Headers": "authorization,mcp-protocol-version"})
check("cors: preflight allows MCP headers", "MCP-Protocol-Version" in (hd.get("Access-Control-Allow-Headers") or "") and hd.get("Access-Control-Allow-Origin") == "https://app.example", dict(hd))
st, j, hd = rpc(MASTER, {"jsonrpc": "2.0", "id": 1, "method": "ping"}, {"Origin": "https://app.example.evil.example"})
check("cors: look-alike origin rejected", st == 403)
settings(cors_origins="")

# ---------------------------------------------------------------------------------------------------- JSON-RPC
st, j, _ = rpc(MASTER, "{not json")
check("rpc: invalid JSON is rejected", st == 400 or (isinstance(j, dict) and j.get("error", {}).get("code") == -32700), (st, j))
st, j, _ = rpc(MASTER, [1, "x", {"jsonrpc": "2.0", "id": 5, "method": "ping"}])
check("rpc: malformed batch items return errors", st == 200 and len(j) == 3 and j[0]["error"]["code"] == -32600 and "result" in j[2], j)
st, j, _ = rpc(MASTER, [{"jsonrpc": "2.0", "id": i, "method": "ping"} for i in range(26)])
check("rpc: oversized batch rejected", isinstance(j, dict) and j["error"]["code"] == -32600, j)
st, j, _ = rpc(MASTER, [{"jsonrpc": "2.0", "method": "notifications/initialized"}])
check("rpc: batch of notifications is 202", st == 202, (st, j))
st, j, _ = rpc(MASTER, {"jsonrpc": "2.0", "id": 1, "method": "nope/nope"})
check("rpc: unknown method", j["error"]["code"] == -32601, j)
ok, d, raw = call(MASTER, "no_such_tool")
check("rpc: unknown tool is -32602", raw.get("error", {}).get("code") == -32602, raw)
ok, d, raw = call(MASTER, "wp_get_revision", {})
check("rpc: missing required argument is -32602", raw.get("error", {}).get("code") == -32602, raw)
ok, d, raw = call(MASTER, "wp_list_posts", {"posts_per_page": {"a": 1}})
check("rpc: wrong argument type is -32602", raw.get("error", {}).get("code") == -32602, raw)
st, j, _ = rpc(MASTER, {"jsonrpc": "2.0", "id": 1, "method": "initialize", "params": {"protocolVersion": "2025-06-18", "clientInfo": {"name": "t", "version": "1"}}})
check("rpc: initialize negotiates protocol", j["result"]["protocolVersion"] == "2025-06-18" and j["result"]["serverInfo"]["version"], j)

# ---------------------------------------------------------------------------------------------------- OAUTH
reset_dcr_limit()
st, body, _ = http("GET", BASE + "/.well-known/oauth-authorization-server")
meta = json.loads(body)
check("oauth: metadata advertises S256 only", meta.get("code_challenge_methods_supported") == ["S256"] and meta.get("authorization_endpoint") == AUTHZ, meta)
st, body, _ = http("GET", BASE + "/.well-known/oauth-protected-resource")
check("oauth: protected resource metadata", st == 200 and json.loads(body).get("resource", "").endswith("/open-mcp/v1/rpc"), body)

for uri in ("https://evil.example\\@client.example/cb", "https://user:pw@client.example/cb", "https://user@client.example/cb", "javascript:alert(1)", "data:text/html,x", "http://client.example/cb", "http://127.0.0.1.evil.example/cb", "https://client.example/cb#frag", "https://client.example/c b", "https://client.example/cb\r\nX: y", "ftp://client.example/cb", "/relative", "https://client.example/cb'x", ""):
    reset_dcr_limit()
    st, d = register(redirect_uris=[uri])
    check("oauth: DCR rejects %r" % uri, st == 400, (st, d))
reset_dcr_limit()
st, d = register(redirect_uris=[])
check("oauth: DCR needs a redirect URI", st == 400)
st, pub = register(client_name="Public <b>App</b>", token_endpoint_auth_method="none", redirect_uris=["https://client.example/cb", "http://127.0.0.1:9999/callback", "com.example.app:/cb"])
check("oauth: public client registers without secret", st == 201 and "client_secret" not in pub, pub)
st, conf = register(client_name="Confidential App")
check("oauth: confidential client gets a secret", st == 201 and conf.get("client_secret", "").startswith("omcp_sec_"), conf)
wp("global $wpdb; $wpdb->query( \"DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient%omcp\\_dcr%'\" );")
PUB, RED = pub["client_id"], "https://client.example/cb"
ver, chal = pkce()

st, body, hd = http("GET", AUTHZ + "?" + urllib.parse.urlencode(authorize_params("omcp_dcr_unknown", RED, chal)))
check("oauth: unknown client is an error page, no redirect", st == 400 and not hd.get("Location"), st)
st, body, hd = http("GET", AUTHZ + "?" + urllib.parse.urlencode(authorize_params(PUB, "https://evil.example/cb", chal)))
check("oauth: unregistered redirect URI is an error page, no redirect", st == 400 and not hd.get("Location"), (st, hd.get("Location")))
st, body, hd = http("GET", AUTHZ + "?" + urllib.parse.urlencode(authorize_params(PUB, RED + "/extra", chal)))
check("oauth: redirect URI must match exactly", st == 400 and not hd.get("Location"), st)
p = authorize_params(PUB, RED, chal); del p["code_challenge"]; del p["code_challenge_method"]
st, body, hd = http("GET", AUTHZ + "?" + urllib.parse.urlencode(p), jar=jar)
check("oauth: PKCE is mandatory", st == 302 and "error=invalid_request" in hd.get("Location", "") and hd.get("Location", "").startswith(RED), (st, hd.get("Location")))
st, body, hd = http("GET", AUTHZ + "?" + urllib.parse.urlencode(authorize_params(PUB, RED, chal, code_challenge_method="plain")), jar=jar)
check("oauth: plain PKCE refused", st == 302 and "error=invalid_request" in hd.get("Location", ""))
st, body, hd = http("GET", AUTHZ + "?" + urllib.parse.urlencode(authorize_params(PUB, RED, chal, scope="mcp:admin")), jar=jar)
check("oauth: unknown scope refused", st == 302 and "error=invalid_scope" in hd.get("Location", ""))
st, body, hd = http("GET", AUTHZ + "?" + urllib.parse.urlencode(authorize_params(PUB, RED, chal)))
check("oauth: logged-out users go to wp-login", st == 302 and "wp-login.php" in hd.get("Location", ""), (st, hd.get("Location")))
st, html, hd = http("GET", AUTHZ + "?" + urllib.parse.urlencode(authorize_params(PUB, RED, chal)), jar=jar)
check("oauth: consent page cannot be framed", st == 200 and hd.get("X-Frame-Options") == "DENY" and "frame-ancestors 'none'" in (hd.get("Content-Security-Policy") or ""), dict(hd))
check("oauth: consent page shows the destination host", "<strong>client.example</strong>" in html)
check("oauth: client name is escaped", "<b>App</b>" not in html and "Public App" in html)
form = dict(authorize_params(PUB, RED, chal), omcp_oauth_nonce="deadbeef00", decision="approve")
st, body, hd = http("POST", AUTHZ, form, jar=jar, form=True)
check("oauth: consent with a bad nonce is refused", st == 403 and not hd.get("Location"), st)
# A nonce issued for one consent request must not approve another.
st, html2, _ = http("GET", AUTHZ + "?" + urllib.parse.urlencode(authorize_params(conf["client_id"], RED, chal)), jar=jar)
other_nonce = re.search(r'name="omcp_oauth_nonce" value="([^"]+)"', html2).group(1)
form = dict(authorize_params(PUB, RED, chal), omcp_oauth_nonce=other_nonce, decision="approve")
st, body, hd = http("POST", AUTHZ, form, jar=jar, form=True)
check("oauth: consent nonce is bound to the request", st == 403 and not hd.get("Location"), (st, hd.get("Location")))
form = dict(authorize_params(PUB, RED, chal), omcp_oauth_nonce=re.search(r'name="omcp_oauth_nonce" value="([^"]+)"', html).group(1), decision="deny")
st, body, hd = http("POST", AUTHZ, form, jar=jar, form=True)
check("oauth: deny returns access_denied to the client", st == 302 and "error=access_denied" in hd.get("Location", "") and "code=" not in hd.get("Location", ""))

code, st, loc = get_code(jar, PUB, RED, chal)
check("oauth: approve returns a code with state and iss", bool(code) and "state=st8" in loc and "iss=" in loc, loc)
st, d = token_req(grant_type="authorization_code", client_id=PUB, code=code, redirect_uri=RED)
check("oauth: token without code_verifier fails", st == 400 and d.get("error") == "invalid_grant", d)
st, d = token_req(grant_type="authorization_code", client_id=PUB, code=code, redirect_uri=RED, code_verifier=ver)
check("oauth: a failed attempt burns the code", st == 400, d)
code, _, _ = get_code(jar, PUB, RED, chal)
st, d = token_req(grant_type="authorization_code", client_id=PUB, code=code, redirect_uri=RED, code_verifier=pkce()[0])
check("oauth: wrong code_verifier fails", st == 400, d)
code, _, _ = get_code(jar, PUB, RED, chal)
st, d = token_req(grant_type="authorization_code", client_id=PUB, code=code, redirect_uri="https://client.example/other", code_verifier=ver)
check("oauth: redirect_uri mismatch at token endpoint fails", st == 400, d)
code, _, _ = get_code(jar, PUB, RED, chal)
st, d = token_req(grant_type="authorization_code", client_id=conf["client_id"], client_secret=conf["client_secret"], code=code, redirect_uri=RED, code_verifier=ver)
check("oauth: code is bound to its client", st == 400, d)
code, _, _ = get_code(jar, PUB, RED, chal)
st, tok = token_req(grant_type="authorization_code", client_id=PUB, code=code, redirect_uri=RED, code_verifier=ver)
check("oauth: full PKCE flow issues tokens", st == 200 and tok.get("access_token", "").startswith("omcp_at_") and tok.get("refresh_token") and tok.get("scope") == "mcp:read mcp:write", tok)
st, d = token_req(grant_type="authorization_code", client_id=PUB, code=code, redirect_uri=RED, code_verifier=ver)
check("oauth: code cannot be reused", st == 400, d)
AT, RT = tok["access_token"], tok["refresh_token"]
check("oauth: access token works on /rpc", rpc(AT, {"jsonrpc": "2.0", "id": 1, "method": "ping"})[0] == 200)
check("oauth: refresh token is not an access token", rpc(RT, {"jsonrpc": "2.0", "id": 1, "method": "ping"})[0] == 401)
stored = wp("echo wp_json_encode( get_option( 'open_mcp_oauth_tokens' ) );")
check("oauth: tokens are stored hashed", AT not in stored and RT not in stored)
ok, d, _ = call(AT, "wp_create_post", {"title": "oauth write"})
check("oauth: mcp:write token can write", ok, d)

st, d = token_req(grant_type="refresh_token", client_id=conf["client_id"], client_secret=conf["client_secret"], refresh_token=RT)
check("oauth: refresh token is bound to its client", st == 400, d)
st, tok2 = token_req(grant_type="refresh_token", client_id=PUB, refresh_token=RT, scope="mcp:read mcp:write mcp:admin")
check("oauth: refresh cannot widen scope", st == 400, tok2)
st, tok2 = token_req(grant_type="refresh_token", client_id=PUB, refresh_token=RT)
check("oauth: refresh rotates tokens", st == 200 and tok2["refresh_token"] != RT and tok2["access_token"] != AT, tok2)
check("oauth: old access token dies on rotation", rpc(AT, {"jsonrpc": "2.0", "id": 1, "method": "ping"})[0] == 401)
check("oauth: new access token works", rpc(tok2["access_token"], {"jsonrpc": "2.0", "id": 1, "method": "ping"})[0] == 200)
st, tok3 = token_req(grant_type="refresh_token", client_id=PUB, refresh_token=tok2["refresh_token"])
check("oauth: second rotation works", st == 200, tok3)
st, d = token_req(grant_type="refresh_token", client_id=PUB, refresh_token=RT)
check("oauth: replayed refresh token is refused", st == 400, d)
check("oauth: replay revokes the whole chain", rpc(tok3["access_token"], {"jsonrpc": "2.0", "id": 1, "method": "ping"})[0] == 401)
st, d = token_req(grant_type="refresh_token", client_id=PUB, refresh_token=tok3["refresh_token"])
check("oauth: chain's live refresh token is dead too", st == 400, d)

# Read-only consent and scopes.
code, _, _ = get_code(jar, PUB, RED, chal, read_only=True)
st, rtok = token_req(grant_type="authorization_code", client_id=PUB, code=code, redirect_uri=RED, code_verifier=ver)
check("oauth: read-only consent yields mcp:read", st == 200 and rtok.get("scope") == "mcp:read", rtok)
ok, d, _ = call(rtok["access_token"], "wp_create_post", {"title": "x"})
check("oauth: mcp:read token cannot write", not ok and "mcp:read" in str(d), d)
ok, d, _ = call(rtok["access_token"], "wp_list_posts", {})
check("oauth: mcp:read token can read", ok)
st, d = token_req(grant_type="refresh_token", client_id=PUB, refresh_token=rtok["refresh_token"], scope="mcp:write")
check("oauth: refresh cannot upgrade read to write", st == 400, d)

# Confidential client + loopback + revocation.
CRED = "http://127.0.0.1:9999/callback"
code, _, loc = get_code(jar, PUB, "http://127.0.0.1:53211/callback", chal)
check("oauth: loopback redirect may use any port", bool(code) and loc.startswith("http://127.0.0.1:53211/callback"), loc)
code, _, loc = get_code(jar, PUB, "http://127.0.0.1:53211/other", chal)
check("oauth: loopback path must still match", code is None, loc)
code, _, _ = get_code(jar, conf["client_id"], RED, chal)
st, d = token_req(grant_type="authorization_code", client_id=conf["client_id"], code=code, redirect_uri=RED, code_verifier=ver)
check("oauth: confidential client must send its secret", st == 401 and d.get("error") == "invalid_client", d)
code, _, _ = get_code(jar, conf["client_id"], RED, chal)
st, d = token_req(grant_type="authorization_code", client_id=conf["client_id"], client_secret="omcp_sec_wrong", code=code, redirect_uri=RED, code_verifier=ver)
check("oauth: wrong client secret refused", st == 401, d)
code, _, _ = get_code(jar, conf["client_id"], RED, chal)
basic = base64.b64encode((conf["client_id"] + ":" + conf["client_secret"]).encode()).decode()
st, body, _ = http("POST", API + "/oauth/token", {"grant_type": "authorization_code", "code": code, "redirect_uri": RED, "code_verifier": ver}, {"Authorization": "Basic " + basic}, form=True)
ctok = json.loads(body)
check("oauth: client_secret_basic works", st == 200 and ctok.get("access_token"), ctok)
st, body, _ = http("POST", API + "/oauth/revoke", {"token": ctok["refresh_token"]}, form=True)
check("oauth: revoking the refresh token kills its access token", st == 200 and rpc(ctok["access_token"], {"jsonrpc": "2.0", "id": 1, "method": "ping"})[0] == 401)
st, d = token_req(grant_type="password", client_id=PUB, username="admin", password="x")
check("oauth: other grant types refused", st == 400 and d.get("error") == "unsupported_grant_type", d)
st, d = token_req(grant_type="authorization_code", client_id=PUB, code=["a"], redirect_uri=RED, code_verifier=ver)
check("oauth: array parameters handled", st == 400, d)

# Static client needs an allowlist.
static_id = wp("echo Open_MCP_Core::instance()->oauth->ensure_static_credentials()['client_id'];")
st, body, hd = http("GET", AUTHZ + "?" + urllib.parse.urlencode(authorize_params(static_id, RED, chal)), jar=jar)
check("oauth: static client refuses unlisted redirect URIs", st == 400 and not hd.get("Location"), st)
settings(oauth_static_redirect_uris=RED)
st, body, hd = http("GET", AUTHZ + "?" + urllib.parse.urlencode(authorize_params(static_id, RED, chal)), jar=jar)
check("oauth: static client accepts an allow-listed URI", st == 200, st)
code, _, _ = get_code(jar, static_id, RED, chal)
st, d = token_req(grant_type="authorization_code", client_id=static_id, code=code, redirect_uri=RED, code_verifier=ver)
check("oauth: static client must send its secret", st == 401, d)
settings(oauth_static_redirect_uris="")

# Tokens die when the authorizing user stops being an administrator.
wp("$u = get_user_by( 'login', 'omcpadmin2' ); if ( ! $u ) { wp_insert_user( array( 'user_login' => 'omcpadmin2', 'user_email' => 'omcpadmin2@example.test', 'user_pass' => 'Adm1n2-pass-xyz', 'role' => 'administrator' ) ); } else { $u->set_role( 'administrator' ); wp_set_password( 'Adm1n2-pass-xyz', $u->ID ); }")
jar2 = login("omcpadmin2", "Adm1n2-pass-xyz")
code, _, _ = get_code(jar2, PUB, RED, chal)
st, t2 = token_req(grant_type="authorization_code", client_id=PUB, code=code, redirect_uri=RED, code_verifier=ver)
check("oauth: second administrator can authorize", st == 200, t2)
wp("get_user_by( 'login', 'omcpadmin2' )->set_role( 'editor' );")
check("oauth: token stops working when the user is demoted", rpc(t2["access_token"], {"jsonrpc": "2.0", "id": 1, "method": "ping"})[0] == 401)
st, d = token_req(grant_type="refresh_token", client_id=PUB, refresh_token=t2["refresh_token"])
check("oauth: demoted user's refresh token refused", st == 400, d)
st, html, hd = http("GET", AUTHZ + "?" + urllib.parse.urlencode(authorize_params(PUB, RED, chal)), jar=jar2)
check("oauth: non-administrators cannot authorize", st == 403, st)
wp("require_once ABSPATH . 'wp-admin/includes/user.php'; wp_delete_user( get_user_by( 'login', 'omcpadmin2' )->ID );")

# Registration rate limit.
codes = [register()[0] for _ in range(12)]
check("oauth: registration is rate limited per address", codes.count(201) == 10 and codes[-1] == 429, codes)
wp("global $wpdb; $wpdb->query( \"DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient%omcp\\_dcr%'\" );")

# ---------------------------------------------------------------------------------------------------- CONTENT
ok, d, _ = call(FU, "wp_create_post", {"title": "Bad status", "post_status": "bogus"})
check("content: invalid status rejected on create", not ok, d)
ok, d, _ = call(FU, "wp_create_post", {"title": "Bad type", "post_type": "nonexistent_type"})
check("content: unknown post type rejected", not ok, d)
block = '<!-- wp:paragraph {"className":"a\\u0026b","x":"c:\\\\dir"} --><p>Hi \\ there</p><!-- /wp:paragraph -->'
ok, d, _ = call(FU, "wp_create_post", {"title": "Slash test", "content": block, "post_status": "publish", "post_type": "post"})
src = d.get("id") if ok else 0
check("content: create preserves backslashes", ok and wp("echo get_post(%d)->post_content;" % src) == block, d)
edata = '[{"id":"abc1234","elType":"container","settings":{"html":"<a href=\\"x\\">q<\\/a> \\\\ back \\u00e9"},"elements":[]}]'
wp("update_post_meta( %d, '_elementor_data', wp_slash( %s ) ); update_post_meta( %d, '_elementor_css', array( 'stale' => 1 ) ); update_post_meta( %d, '_wp_old_slug', 'old' ); wp_set_object_terms( %d, array( 'omcp-tag-a', 'omcp-tag-b' ), 'post_tag' );" % (src, json.dumps(edata), src, src, src))
ok, d, _ = call(FU, "wp_duplicate_post", {"post_id": src})
dup = d.get("new_id") if ok else 0
check("content: duplicate keeps Elementor JSON byte-for-byte", ok and wp("echo get_post_meta(%d, '_elementor_data', true);" % dup) == edata, d)
check("content: duplicate skips compiled CSS and old slugs", wp("echo metadata_exists('post', %d, '_elementor_css') || metadata_exists('post', %d, '_wp_old_slug') ? 'y' : 'n';" % (dup, dup)) == "n")
check("content: duplicate copies terms", wp("echo count( wp_get_object_terms( %d, 'post_tag' ) );" % dup) == "2")
check("content: duplicate is a draft", wp("echo get_post(%d)->post_status;" % dup) == "draft")
ok, d, _ = call(FU, "wp_set_post_meta", {"post_id": src, "key": "_wp_attached_file", "value": "../../wp-config.php"})
check("content: file-pointer meta is protected", not ok, d)
ok, d, _ = call(FU, "wp_set_post_meta", {"post_id": 99999999, "key": "k", "value": "v"})
check("content: meta on a missing post refused", not ok, d)
ok, d, _ = call(FU, "wp_bulk_update_status", {"post_ids": [src], "post_status": "nonsense"})
check("content: bulk status validated", not ok and wp("echo get_post(%d)->post_status;" % src) == "publish", d)
ok, d, _ = call(FU, "wp_schedule_post", {"post_id": dup, "publish_date": "not a date"})
check("content: schedule validates the date", not ok, d)
ok, d, _ = call(FU, "wp_schedule_post", {"post_id": dup, "publish_date": "2001-01-02 03:04:05"})
check("content: schedule refuses past dates", not ok and wp("echo get_post(%d)->post_status;" % dup) == "draft", d)
ok, d, _ = call(FU, "wp_schedule_post", {"post_id": dup, "publish_date": "2099-01-02 03:04:05"})
check("content: scheduling a draft does not publish it", ok and wp("$p = get_post(%d); echo $p->post_status . ' ' . $p->post_date;" % dup) == "future 2099-01-02 03:04:05", d)
ok, d, _ = call(RO, "playground_run_wp_query", {"query_args": {"post_type": "any", "nopaging": True, "fields": "ids", "posts_per_page": 500}})
check("playground: WP_Query cap cannot be bypassed", ok and len(d.get("posts", [])) <= 50 and all(isinstance(p, dict) and p.get("id") for p in d.get("posts", [])), d)

# ---------------------------------------------------------------------------------------------------- ELEMENTOR
page = int(wp("echo wp_insert_post( array( 'post_title' => 'El page', 'post_type' => 'page', 'post_status' => 'publish', 'post_content' => 'classic' ) );"))
ok, d, _ = call(FU, "elementor_set_data", {"post_id": page, "elements": [{"elType": "widget", "widgetType": "heading", "settings": {"title": "x"}}]})
check("elementor: widgets cannot be top-level", not ok, d)
tricky = 'He said "hi" \\ c:\\dir <b>é</b> \u2603 </script>'
ok, d, _ = call(FU, "elementor_set_data", {"post_id": page, "template": "elementor_canvas", "elements": [{"id": "c000001", "elType": "container", "settings": {"content_width": "boxed"}, "elements": [{"id": "w000001", "elType": "widget", "widgetType": "heading", "settings": {"title": tricky, "align": "center"}}]}]})
check("elementor: set_data saves", ok, d)
ok, d, _ = call(RO, "elementor_get_element", {"post_id": page, "element_id": "w000001"})
check("elementor: tricky strings round-trip", ok and d["settings"]["title"] == tricky, d)
check("elementor: stored meta is valid JSON", wp("echo is_array( json_decode( get_post_meta( %d, '_elementor_data', true ), true ) ) ? 'y' : 'n';" % page) == "y")
check("elementor: template stored", wp("echo get_post_meta( %d, '_wp_page_template', true );" % page) == "elementor_canvas")
ok, d, _ = call(FU, "elementor_set_data", {"post_id": page, "template": "../../../wp-config.php", "elements": []})
check("elementor: template path traversal rejected", not ok, d)
ok, d, _ = call(FU, "elementor_update_page_settings", {"post_id": page, "wp_template": "../x.php"})
check("elementor: page settings template validated", not ok, d)
ok, d, _ = call(FU, "elementor_update_page_settings", {"post_id": 99999999, "page_settings": {"hide_title": "yes"}})
check("elementor: page settings on a missing post refused", not ok and wp("global $wpdb; echo (int) $wpdb->get_var( \"SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE post_id = 99999999\" );") == "0", d)
ok, d, _ = call(FU, "elementor_update_page_settings", {"post_id": page, "page_settings": {"custom_css": "a{content:\"\\201C\"}"}})
check("elementor: page settings keep backslashes", ok and wp("echo get_post_meta( %d, '_elementor_page_settings', true )['custom_css'];" % page) == 'a{content:"\\201C"}', d)
ok, d, _ = call(FU, "elementor_add_widget", {"post_id": page, "parent_id": "w000001", "widget_type": "button"})
check("elementor: a widget cannot be a parent", not ok, d)
ok, d, _ = call(FU, "elementor_add_container", {"post_id": page, "settings": {"flex_direction": "row"}})
c2 = d.get("container_id") if ok else ""
check("elementor: add_container", ok and c2, d)
ok, d, _ = call(FU, "elementor_add_widget", {"post_id": page, "parent_id": c2, "widget_type": "text-editor", "settings": {"editor": "<p>Hello heading world</p>"}})
w2 = d.get("widget_id") if ok else ""
check("elementor: add_widget", ok and w2, d)
ok, d, _ = call(FU, "elementor_move_element", {"post_id": page, "element_id": w2})
check("elementor: a widget cannot move to the top level", not ok, d)
ok, d, _ = call(FU, "elementor_move_element", {"post_id": page, "element_id": "c000001", "target_parent_id": "w000001"})
check("elementor: an element cannot move into itself", not ok, d)
ok, d, _ = call(RO, "elementor_get_tree", {"post_id": page})
check("elementor: failed moves leave the tree intact", ok and [n["id"] for n in d["tree"]] == ["c000001", c2] and d["tree"][0]["children"][0]["id"] == "w000001", d)
ok, d, _ = call(FU, "elementor_move_element", {"post_id": page, "element_id": w2, "target_parent_id": "c000001", "position": 0})
ok2, t, _ = call(RO, "elementor_get_tree", {"post_id": page})
check("elementor: move works", ok and [c["id"] for c in t["tree"][0]["children"]] == [w2, "w000001"], t)
ok, d, _ = call(FU, "elementor_duplicate_element", {"post_id": page, "element_id": "c000001"})
ok2, t, _ = call(RO, "elementor_get_data", {"post_id": page})
ids = re.findall(r'"id": ?"([^"]+)"', json.dumps(t.get("elements")))
check("elementor: duplicate gives fresh unique IDs", ok and len(ids) == len(set(ids)) == 7, ids)
ok, d, _ = call(FU, "elementor_find_and_replace_text", {"post_id": page, "search": "heading", "replace": "TITLE"})
ok2, t, _ = call(RO, "elementor_get_data", {"post_id": page})
dump = json.dumps(t.get("elements"))
check("elementor: replace changes text but not widget types", ok and d.get("replacements") == 2 and '"widgetType": "heading"' in dump and "Hello TITLE world" in dump, (d, dump[:300]))
ok, d, _ = call(FU, "elementor_find_and_replace_text", {"post_id": page, "search": "container", "replace": "BROKEN"})
ok2, t, _ = call(RO, "elementor_get_data", {"post_id": page})
check("elementor: replace never touches structure", "BROKEN" not in json.dumps(t.get("elements")), d)
ok, d, _ = call(FU, "elementor_find_and_replace_text", {"post_id": page, "search": "", "replace": "x"})
check("elementor: empty search refused", not ok, d)
ok, d, _ = call(FU, "elementor_delete_element", {"post_id": page, "element_id": c2})
check("elementor: delete works", ok, d)
wp("update_post_meta( %d, '_elementor_data', '[{\"id\":\"broken' );" % dup)
ok, d, _ = call(FU, "elementor_add_container", {"post_id": dup})
check("elementor: corrupt layouts are never overwritten", not ok and wp("echo get_post_meta( %d, '_elementor_data', true );" % dup) == '[{"id":"broken', d)
rev = wp("$r = wp_get_post_revisions( %d ); echo $r ? (int) key( $r ) : 0;" % post_id)
if rev != "0":
    ok, d, _ = call(FU, "elementor_set_data", {"post_id": int(rev), "elements": []})
    check("elementor: revisions cannot be written to", not ok, d)

# ---------------------------------------------------------------------------------------------------- REVSLIDER
layers = '{"0":{"text":"Old headline","type":"text","empty":{},"list":[],"n":1.5},"1":{"type":"image","media":{"src":"http://x/Old headline.jpg"}},"top":{"content":{"text":"Old headline v7"}}}'
params = '{"bg":{"type":"solid","color":"#fff"},"slide":{"bg":{"image":{"src":"a.jpg"}}},"e":{}}'
wp("""
global $wpdb; $p = $wpdb->prefix;
foreach ( array( '', '7' ) as $v ) {
	$wpdb->query( "DROP TABLE IF EXISTS {$p}revslider_sliders$v" ); $wpdb->query( "DROP TABLE IF EXISTS {$p}revslider_slides$v" );
	$wpdb->query( "CREATE TABLE {$p}revslider_sliders$v ( id INT AUTO_INCREMENT PRIMARY KEY, title TINYTEXT, alias TINYTEXT, params LONGTEXT, settings TEXT, type VARCHAR(191) DEFAULT '' )" );
	$wpdb->query( "CREATE TABLE {$p}revslider_slides$v ( id INT AUTO_INCREMENT PRIMARY KEY, slider_id INT, slide_order INT, params LONGTEXT, layers LONGTEXT, settings TEXT )" );
	$wpdb->insert( "{$p}revslider_sliders$v", array( 'title' => 'Home', 'alias' => 'home', 'params' => '{"type":"carousel","general":{"slideshow":{"slideShow":true}},"x":{}}' ) );
	$wpdb->insert( "{$p}revslider_sliders$v", array( 'title' => 'Other', 'alias' => 'other', 'params' => '[]' ) );
	$wpdb->insert( "{$p}revslider_slides$v", array( 'slider_id' => 1, 'slide_order' => 1, 'params' => %s, 'layers' => %s ) );
	$wpdb->insert( "{$p}revslider_slides$v", array( 'slider_id' => 2, 'slide_order' => 1, 'params' => 'not json', 'layers' => %s ) );
}
""" % (json.dumps(params), json.dumps(layers), json.dumps(layers)))
raw_layers = lambda sid, v="": wp("global $wpdb; echo $wpdb->get_var( \"SELECT layers FROM {$wpdb->prefix}revslider_slides%s WHERE id = %d\" );" % (v, sid))
raw_params = lambda sid, v="": wp("global $wpdb; echo $wpdb->get_var( \"SELECT params FROM {$wpdb->prefix}revslider_slides%s WHERE id = %d\" );" % (v, sid))
slider_params = lambda sid, v="": json.loads(wp("global $wpdb; echo $wpdb->get_var( \"SELECT params FROM {$wpdb->prefix}revslider_sliders%s WHERE id = %d\" );" % (v, sid)))
ok, d, _ = call(RO, "revslider_list_sliders", {})
check("revslider: list", ok and len(d) == 2, d)
ok, d, _ = call(RO, "revslider_get_slides", {"alias": "home"})
check("revslider: get_slides by alias", ok and len(d) == 1 and d[0]["layers"]["0"]["text"] == "Old headline", d)
ok, d, _ = call(FU, "revslider_replace_slide_text", {"slider_id": 1, "replacements": ["a", "b"]})
check("revslider: a list of replacements is refused", not ok and raw_layers(1) == layers, d)
ok, d, _ = call(FU, "revslider_replace_slide_text", {"slider_id": 1, "replacements": {"": "x"}})
check("revslider: empty search refused", not ok, d)
ok, d, _ = call(FU, "revslider_replace_slide_text", {"slider_id": 1, "replacements": {"Old headline": "New headline"}, "dry_run": True})
check("revslider: dry run counts without saving", ok and d.get("replacements") == 6 and raw_layers(1) == layers, d)
ok, d, _ = call(FU, "revslider_replace_slide_text", {"slider_id": 1, "slide_id": 2, "replacements": {"Old headline": "X"}})
check("revslider: a slide of another slider is not touched", ok and d.get("rows_updated") == 0 and raw_layers(2) == layers, d)
ok, d, _ = call(FU, "revslider_replace_slide_text", {"slider_id": 1, "replacements": {"Old headline": "New \"headline\""}})
after = raw_layers(1)
check("revslider: replace works in v6 and v7", ok and d.get("rows_updated") == 2 and json.loads(after)["0"]["text"] == 'New "headline"' and json.loads(raw_layers(1, "7"))["top"]["content"]["text"] == 'New "headline" v7', d)
check("revslider: JSON shape is preserved ({} stays {}, keyed layers stay an object)", after.startswith('{"0":{') and '"empty":{}' in after and '"list":[]' in after and '"n":1.5' in after, after)
ok, d, _ = call(FU, "revslider_set_slide_bg_image", {"slider_id": 1, "image_url": "https://example.test/new.jpg"})
check("revslider: background change needs slide_id or all_slides", not ok and raw_params(1) == params, d)
ok, d, _ = call(FU, "revslider_set_slide_bg_image", {"slider_id": 1, "slide_id": 1, "image_url": "javascript:alert(1)"})
check("revslider: non-http image URL refused", not ok, d)
ok, d, _ = call(FU, "revslider_set_slide_bg_image", {"slider_id": 2, "all_slides": True, "image_url": "https://example.test/new.jpg"})
check("revslider: unreadable params are skipped, not replaced", ok and d.get("rows_updated") == 0 and raw_params(2) == "not json", d)
ok, d, _ = call(FU, "revslider_set_slide_bg_image", {"slider_id": 1, "slide_id": 1, "image_url": "https://example.test/new.jpg"})
pj = raw_params(1)
check("revslider: background set, other params kept", ok and json.loads(pj)["bg"] == {"type": "image", "color": "#fff", "image": "https://example.test/new.jpg"} and json.loads(pj)["slide"]["bg"]["image"]["src"] == "https://example.test/new.jpg" and '"e":{}' in pj, pj)
ok, d, _ = call(FU, "revslider_update_slide_layer", {"slide_id": 1, "layer_key": "0", "text": "Layer text"})
check("revslider: update layer text", ok and json.loads(raw_layers(1))["0"]["text"] == "Layer text", d)
before = raw_layers(1)
ok, d, _ = call(FU, "revslider_update_slide_layer", {"slide_id": 1, "layer_key": "1", "text": "x"})
check("revslider: non-text layer is refused and untouched", not ok and raw_layers(1) == before, d)
ok, d, _ = call(FU, "revslider_update_slide_layer", {"slide_id": 1, "layer_key": "nope", "text": "x"})
check("revslider: unknown layer refused", not ok, d)
ok, d, _ = call(FU, "revslider_set_slider_mode", {"slider_id": 1, "slide_show": False})
sp = slider_params(1)
check("revslider: slide_show alone keeps the slider type", ok and sp["type"] == "carousel" and sp["general"]["slideshow"]["slideShow"] is False and sp["x"] == {}, sp)
check("revslider: v7 row updated too", slider_params(1, "7")["slideshow"]["autoRotate"] is False and slider_params(1, "7")["type"] == "carousel")
ok, d, _ = call(FU, "revslider_set_slider_mode", {"slider_id": 1, "type": "bogus"})
check("revslider: invalid type refused", not ok, d)
ok, d, _ = call(FU, "revslider_set_slider_mode", {"slider_id": 1})
check("revslider: nothing to change is an error", not ok, d)
ok, d, _ = call(FU, "revslider_set_slider_mode", {"slider_id": 2, "type": "hero"})
check("revslider: empty [] params become an object", ok and slider_params(2)["type"] == "hero", d)
ok, d, _ = call(FU, "revslider_set_slider_mode", {"slider_id": 999, "type": "hero"})
check("revslider: missing slider reported", not ok, d)
wp("global $wpdb; $p = $wpdb->prefix; foreach ( array( 'sliders', 'slides', 'sliders7', 'slides7' ) as $t ) { $wpdb->query( \"DROP TABLE IF EXISTS {$p}revslider_$t\" ); }")
ok, d, _ = call(RO, "revslider_list_sliders", {})
check("revslider: clean error when not installed", not ok, d)

# ---------------------------------------------------------------------------------------------------- WORKSPACE
plain = int(wp("echo wp_insert_post( array( 'post_title' => 'Plain page', 'post_type' => 'page', 'post_status' => 'publish', 'post_content' => 'plain \\\\\\\\ original' ) );"))
plain_content = wp("echo get_post(%d)->post_content;" % plain)
ok, d, _ = call(FU, "workspace_create", {"name": "Test WS"})
ws = d.get("id") if ok else 0
check("workspace: create", ok and ws, d)
ok, d, _ = call(FU, "workspace_add_item", {"workspace_id": ws, "post_id": 99999999})
check("workspace: missing posts cannot be pinned", not ok, d)
for pid in (page, plain):
    call(FU, "workspace_add_item", {"workspace_id": ws, "post_id": pid})
ok, d, _ = call(FU, "workspace_create_snapshot", {"workspace_id": 99999, "label": "x"})
check("workspace: snapshot of a missing workspace is an error", not ok, d)
ok, d, _ = call(FU, "workspace_create_snapshot", {"post_ids": [99999998, 99999999]})
check("workspace: snapshot of nothing is an error", not ok, d)
el_before = wp("echo get_post_meta( %d, '_elementor_data', true );" % page)
ok, d, _ = call(FU, "workspace_create_snapshot", {"workspace_id": ws, "label": "Before"})
snap = d.get("snapshot_id") if ok else 0
check("workspace: snapshot", ok and d.get("posts_saved") == 2, d)
ok, d, _ = call(RO, "workspace_diff_snapshot", {"snapshot_id": snap})
check("workspace: fresh snapshot shows no changes", ok and d.get("changes") == [] and d.get("css_changed") is False, d)
call(FU, "elementor_update_element", {"post_id": page, "element_id": "w000001", "settings": {"title": "Changed"}})
call(FU, "elementor_set_data", {"post_id": plain, "template": "elementor_canvas", "elements": [{"elType": "container", "elements": []}]})
call(FU, "wp_update_post", {"post_id": plain, "content": "changed", "excerpt": "new excerpt"})
ok, d, _ = call(RO, "workspace_diff_snapshot", {"snapshot_id": snap})
by = {c["post_id"]: c.get("changed_fields") for c in d.get("changes", [])} if ok else {}
check("workspace: diff sees Elementor-only changes", "elementor_layout" in (by.get(page) or []), d)
check("workspace: diff sees content, excerpt, builder mode and template", set(by.get(plain) or []) >= {"content", "excerpt", "elementor_layout", "elementor_mode", "page_template"}, d)
ok, d, _ = call(FU, "workspace_restore_snapshot", {"snapshot_id": snap})
backup = d.get("backup_snapshot_id") if ok else 0
check("workspace: restore reports a backup snapshot", ok and backup and sorted(d.get("restored_posts")) == sorted([page, plain]), d)
check("workspace: restore brings Elementor layout back byte-for-byte", wp("echo get_post_meta( %d, '_elementor_data', true );" % page) == el_before)
check("workspace: restore brings content back with backslashes", wp("echo get_post(%d)->post_content;" % plain) == plain_content)
check("workspace: restore removes builder state added after the snapshot", wp("echo wp_json_encode( array( get_post_meta( %d, '_elementor_edit_mode', true ), get_post_meta( %d, '_elementor_data', true ), get_post_meta( %d, '_wp_page_template', true ) ) );" % (plain, plain, plain)) == '["","",""]')
ok, d, _ = call(RO, "workspace_diff_snapshot", {"snapshot_id": snap})
check("workspace: nothing differs after restore", ok and d.get("changes") == [], d)
ok, d, _ = call(RO, "workspace_diff_snapshot", {"snapshot_id": backup})
check("workspace: the backup holds the overwritten state", ok and len(d.get("changes", [])) == 2, d)
ok, d, _ = call(FU, "workspace_delete_snapshot", {"snapshot_id": backup})
check("workspace: delete snapshot", ok, d)
ok, d, _ = call(FU, "workspace_delete_snapshot", {"snapshot_id": backup})
check("workspace: deleting a missing snapshot is an error", not ok, d)
ok, d, _ = call(FU, "workspace_delete", {"workspace_id": 99999})
check("workspace: deleting a missing workspace is an error", not ok, d)

# ---------------------------------------------------------------------------------------------------- MENUS, TERMS, MEDIA, CSS
ok, d, _ = call(FU, "menus_create", {"name": "Test menu " + secrets.token_hex(3)})
menu = d.get("menu_id") if ok else 0
ok, d, _ = call(FU, "menus_add_item", {"menu_id": menu, "title": "El", "object_id": page})
item = d.get("item_id") if ok else 0
check("menus: add page item", ok and item, d)
ok, d, _ = call(FU, "menus_update_item", {"menu_id": menu, "item_id": item, "title": "Renamed"})
ok2, items, _ = call(RO, "menus_get_items", {"menu": menu})
check("menus: renaming keeps the page link", ok and items and items[0]["title"] == "Renamed" and items[0]["object"] == "page" and "/el-page" in items[0]["url"], items)
ok, d, _ = call(FU, "menus_delete_item", {"item_id": page})
check("menus: delete_item cannot delete a page", not ok and wp("echo get_post(%d) ? 'y' : 'n';" % page) == "y", d)
ok, d, _ = call(FU, "menus_delete_item", {"item_id": item})
check("menus: delete_item deletes menu items", ok, d)
ok, d, _ = call(FU, "menus_add_item", {"menu_id": 99999, "title": "x", "url": "https://example.test"})
check("menus: missing menu refused", not ok, d)
ok, d, _ = call(FU, "tax_create_term", {"name": "omcp-merge-" + secrets.token_hex(3), "taxonomy": "category"})
term = d.get("term_id") if ok else 0
ok, d, _ = call(FU, "tax_merge_terms", {"taxonomy": "category", "source_term_id": term, "target_term_id": term})
check("terms: merging a term into itself is refused", not ok and wp("echo term_exists( %d, 'category' ) ? 'y' : 'n';" % term) == "y", d)
ok, d, _ = call(FU, "tax_merge_terms", {"taxonomy": "category", "source_term_id": term, "target_term_id": 99999999})
check("terms: merging into a missing term is refused", not ok and wp("echo term_exists( %d, 'category' ) ? 'y' : 'n';" % term) == "y", d)
png = base64.b64decode("iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==")
ok, d, _ = call(FU, "media_upload_base64", {"filename": "omcp-pixel.png", "base64_data": base64.b64encode(png).decode()})
att = d.get("attachment_id") if ok else 0
check("media: real PNG uploads", ok and att, d)
ok, d, _ = call(FU, "media_upload_base64", {"filename": "omcp-shell.php", "base64_data": base64.b64encode(b"<?php echo 1;").decode()})
check("media: .php upload refused", not ok, d)
ok, d, _ = call(FU, "media_upload_base64", {"filename": "omcp-fake.jpg", "base64_data": base64.b64encode(b"<?php echo 1; ?>").decode()})
check("media: script disguised as an image refused", not ok, d)
uploads = wp("echo wp_upload_dir()['path'];")
check("media: refused files are not left on disk", not os.path.exists(os.path.join(uploads, "omcp-fake.jpg")) and not os.path.exists(os.path.join(uploads, "omcp-shell.php")))
ok, d, _ = call(FU, "media_update", {"attachment_id": page, "title": "Hijacked"})
check("media: media_update cannot edit pages", not ok and wp("echo get_post(%d)->post_title;" % page) == "El page", d)
if att:
    call(FU, "media_delete", {"attachment_id": att})
ok, d, _ = call(FU, "themes_update_custom_css", {"css": "body{color:red}</style><script>alert(1)</script>"})
check("css: markup in custom CSS refused", not ok, d)

# ---------------------------------------------------------------------------------------------------- COMMENTS, SEO, META, MISC
cpost = int(wp("echo wp_insert_post( array( 'post_title' => 'Comment target', 'post_status' => 'publish', 'post_content' => 'body' ) );"))
ok, d, _ = call(FU, "comments_create", {"post_id": 99999999, "content": "orphan"})
check("comments: no comments on missing posts", not ok, d)
ok, d, _ = call(FU, "comments_create", {"post_id": cpost, "content": "   <p> </p> "})
check("comments: empty content refused", not ok, d)
ok, d, _ = call(FU, "comments_create", {"post_id": cpost, "content": "Hello <b>there</b><script>x()</script>", "author": "Guest Person"})
cid = d.get("comment_id") if ok else 0
row = json.loads(wp("echo wp_json_encode( get_comment( %d ) );" % cid)) if cid else {}
check("comments: guest comment is filtered and not attributed to the admin", ok and "<script" not in row.get("comment_content", "<script") and row.get("user_id") == "0" and row.get("comment_author") == "Guest Person", row)
ok, d, _ = call(FU, "comments_approve", {"comment_id": cid})
check("comments: approving an approved comment succeeds", ok and d.get("approved") is True, d)
ok, d, _ = call(FU, "comments_reply", {"comment_id": cid, "content": "A reply"})
check("comments: reply attaches to the same post", ok and wp("echo get_comment( %d )->comment_post_ID;" % d.get("reply_id", 0)) == str(cpost), d)
for tool in ("comments_update", "comments_approve", "comments_spam", "comments_trash", "comments_delete"):
    ok, d, _ = call(FU, tool, {"comment_id": 99999999, "content": "x"})
    check("comments: %s on a missing comment is an error" % tool, not ok, d)
ok, d, _ = call(RO, "comments_delete", {"comment_id": cid})
check("comments: read-only client cannot delete", not ok and wp("echo get_comment( %d ) ? 'y' : 'n';" % cid) == "y", d)
ok, d, _ = call(FU, "comments_delete", {"comment_id": cid})
check("comments: delete works", ok and d.get("deleted") is True, d)

ok, d, _ = call(FU, "seo_set_post_meta", {"post_id": 99999999, "title": "x"})
check("seo: no meta on missing posts", not ok, d)
ok, d, _ = call(FU, "seo_set_post_meta", {"post_id": cpost, "title": "SEO <script>T</script> title", "description": "Desc"})
ok2, d2, _ = call(RO, "seo_get_post_meta", {"post_id": cpost})
check("seo: title is stored without markup", ok and ok2 and "<" not in d2["open_mcp"]["title"] and d2["open_mcp"]["description"] == "Desc", d2)

wp("update_post_meta( %d, '_stripe_secret_key', 'sk_live_SHOULDNOTLEAK' ); update_post_meta( %d, 'gateway_api_key', 'AK-SHOULDNOTLEAK' ); update_post_meta( %d, 'subtitle', 'fine' ); update_post_meta( %d, 'author_note', 'also fine' );" % (cpost, cpost, cpost, cpost))
ok, d, raw = call(RO, "wp_get_post_meta", {"post_id": cpost})
check("meta: credential-looking post meta is redacted", ok and "SHOULDNOTLEAK" not in json.dumps(raw) and d.get("subtitle") == ["fine"] and d.get("author_note") == ["also fine"], d)
ok, d, raw = call(RO, "wp_get_post_meta", {"post_id": cpost, "key": "_stripe_secret_key"})
check("meta: redacted when asked for by key", ok and "SHOULDNOTLEAK" not in json.dumps(raw), d)
ok, d, _ = call(RO, "wp_get_post_meta", {"post_id": 99999999})
check("meta: missing post is an error", not ok, d)

ok, d, _ = call(FU, "wp_trash_post", {"post_id": cpost})
ok2, d2, _ = call(FU, "wp_restore_post", {"post_id": cpost})
check("content: restore reports the resulting status", ok and ok2 and d2.get("status") == wp("echo get_post_status( %d );" % cpost), d2)
ok, d, _ = call(FU, "wp_restore_revision", {"revision_id": cpost})
check("content: a non-revision cannot be 'restored'", not ok, d)

for url in ("http://169.254.169.254/latest/x.png", "http://127.0.0.1:22/x.png", "http://10.0.0.1/x.png", "file:///etc/passwd", BASE + "/wp-config.php?x=.png"):
    ok, d, _ = call(FU, "media_upload_from_url", {"url": url})
    check("media: upload_from_url refuses %s" % url, not ok, d)
for url in ("http://localhost:22/", "http://169.254.169.254/", BASE.replace("://", "://x@") + "@evil.example/"):
    ok, d, _ = call(RO, "site_check_url_status", {"url": url})
    check("site: url check refuses %s" % url, not ok, d)
ok, d, _ = call(RO, "site_get_debug_log", {"lines": 5})
check("site: debug log is not readable by read-only clients", not ok, d)
ok, d, _ = call(RO, "playground_test_regex", {"pattern": "/(a+)+$/", "text": "a" * 40 + "b"})
check("playground: catastrophic regex is stopped", not ok, d)
ok, d, _ = call(RO, "plugins_get_info", {"plugin_file": "../../wp-config.php"})
check("plugins: path traversal refused", not ok, d)
for name in ("omcp_dcr_rl_x", "omcp_oauth_code_x"):
    ok, d, _ = call(FU, "transients_set", {"name": name, "value": "0"})
    ok2, d2, _ = call(RO, "transients_get", {"name": name})
    check("transients: internal transient %s is off limits" % name, not ok and not ok2, (d, d2))
settings(allow_dangerous_tools=True)
ok, d, _ = call(FU, "db_describe_table", {"table": "wp_posts; DROP TABLE x"})
check("db: describe_table rejects injected names", not ok, d)
settings(allow_dangerous_tools=False)
out = wp("add_filter( 'user_has_cap', function ( $c ) { $c['unfiltered_html'] = false; return $c; } ); wp_set_current_user( 1 ); echo wp_json_encode( Open_MCP_Core::filter_untrusted_html( array( 'a' => '<b>ok</b><script>x()</script>', 'n' => 5 ) ) );")
check("html: builder HTML is filtered for accounts without unfiltered_html", "<script" not in out and "<b>ok" in out and '"n":5' in out, out)
wp("wp_delete_post( %d, true );" % cpost)

# ---------------------------------------------------------------------------------------------------- REAL ELEMENTOR
# Only runs when the Elementor plugin is active on the test site.
if wp("echo defined( 'ELEMENTOR_VERSION' ) ? 'y' : 'n';") == "y":
    def front(post_id):
        return http("GET", wp("echo get_permalink( %d );" % post_id))[1]

    rp = int(wp("echo wp_insert_post( array( 'post_title' => 'Real Elementor', 'post_type' => 'page', 'post_status' => 'publish' ) );"))
    ok, d, _ = call(FU, "elementor_set_data", {"post_id": rp, "template": "elementor_canvas", "elements": [{"elType": "container", "elements": [
        {"elType": "widget", "widgetType": "heading", "settings": {"title": "RE-FIRST-TITLE", "title_color": "#ff0000"}},
        {"elType": "widget", "widgetType": "text-editor", "settings": {"editor": "<p>RE-PARA é</p>"}}]}]})
    check("real elementor: set_data saves without warnings", ok and "warning" not in d, d)
    html = front(rp)
    check("real elementor: page renders through Elementor on the canvas template", "RE-FIRST-TITLE" in html and "RE-PARA" in html and "elementor-template-canvas" in html)
    check("real elementor: version meta is the real version", wp("echo get_post_meta( %d, '_elementor_version', true ) === ELEMENTOR_VERSION ? 'y' : 'n';" % rp) == "y")
    ok, tree, _ = call(RO, "elementor_get_tree", {"post_id": rp})
    cont_id = tree["tree"][0]["id"]
    head_id = tree["tree"][0]["children"][0]["id"]
    ok, d, _ = call(FU, "elementor_update_element", {"post_id": rp, "element_id": head_id, "settings": {"title": "RE-SECOND-TITLE"}})
    html = front(rp)
    check("real elementor: edits show on the live page (render cache cleared)", ok and "RE-SECOND-TITLE" in html and "RE-FIRST-TITLE" not in html)
    ok, d, _ = call(FU, "elementor_add_widget", {"post_id": rp, "parent_id": cont_id, "widget_type": "button", "settings": {"text": "RE-BUTTON"}})
    ok2, d2, _ = call(FU, "elementor_find_and_replace_text", {"post_id": rp, "search": "RE-SECOND-TITLE", "replace": "RE-THIRD-TITLE"})
    html = front(rp)
    check("real elementor: added widget and replaced text render", ok and ok2 and "RE-BUTTON" in html and "RE-THIRD-TITLE" in html, (d, d2))
    ok, d, _ = call(FU, "elementor_add_widget", {"post_id": rp, "parent_id": cont_id, "widget_type": "no-such-widget"})
    check("real elementor: unknown widget types are flagged", ok and "no-such-widget" in d.get("warning", ""), d)
    call(FU, "elementor_delete_element", {"post_id": rp, "element_id": d.get("widget_id", "")})
    ok, d, _ = call(FU, "elementor_set_data", {"post_id": rp, "elements": [{"elType": "widget", "widgetType": "heading"}]})
    check("real elementor: widgets still cannot be top-level", not ok, d)
    ok, d, _ = call(FU, "elementor_update_page_settings", {"post_id": rp})
    check("real elementor: empty page-settings update is an error", not ok, d)
    native = wp("wp_set_current_user( 1 ); $d = \\Elementor\\Plugin::$instance->documents->get( %d ); echo $d && $d->is_built_with_elementor() && $d->save( array( 'elements' => $d->get_elements_data() ) ) ? 'y' : 'n';" % rp)
    check("real elementor: Elementor itself can load and re-save the layout", native == "y", native)
    if "e-flexbox" in wp("echo implode( ',', array_keys( \\Elementor\\Plugin::$instance->elements_manager->get_element_types() ) );"):
        ap = int(wp("echo wp_insert_post( array( 'post_title' => 'Atomic Elementor', 'post_type' => 'page', 'post_status' => 'publish' ) );"))
        ok, d, _ = call(FU, "elementor_set_data", {"post_id": ap, "elements": [{"elType": "e-flexbox", "elements": [{"elType": "widget", "widgetType": "e-heading"}]}]})
        check("real elementor: atomic (version 4) layouts are accepted", ok and "warning" not in d, d)
        wp("wp_delete_post( %d, true );" % ap)
    wp("wp_delete_post( %d, true );" % rp)
else:
    print("skip  real Elementor checks (Elementor is not active on the test site)")

# ---------------------------------------------------------------------------------------------------- USAGE LIMITS
def usage_of(cid):
    return json.loads(wp("$c = Open_MCP_Core::instance(); $all = $c->get_clients(); echo wp_json_encode( $c->client_usage_summary( $all['%s'] ) );" % cid))


def new_client(name, **fields):
    fields["name"] = name
    return json.loads(wp("echo wp_json_encode( Open_MCP_Core::instance()->save_client( json_decode( %s, true ) ) );" % json.dumps(json.dumps(fields))))


wp("global $wpdb; $wpdb->query( \"TRUNCATE {$wpdb->prefix}open_mcp_usage\" );")
lim = new_client("t-limited", limit_calls=3, limit_period="hour")
LT, LID = lim["token"], lim["id"]
check("usage: limit is stored on the client", lim.get("limit_calls") == 3 and lim.get("limit_period") == "hour", lim)
results = [call(LT, "wp_list_posts", {"per_page": 1})[0] for _ in range(3)]
check("usage: calls under the limit work", all(results), results)
ok, d, raw = call(LT, "wp_list_posts", {"per_page": 1})
check("usage: the call over the limit is refused with a clear message", not ok and "Usage limit reached" in str(d) and "3 tool calls per hour" in str(d), d)
check("usage: a refused call is a tool error, not a transport error", isinstance(raw, dict) and raw.get("result", {}).get("isError") is True, raw)
u = usage_of(LID)
check("usage: bar figures are right at the limit", u["used"] == 3 and u["limit"] == 3 and u["percent"] == 100 and u["remaining"] == 0, u)
check("usage: refused calls do not inflate the counter", usage_of(LID)["used"] == 3)
check("usage: tools/list and ping still work at the limit", len(tool_names(LT)) > 0 and rpc(LT, {"jsonrpc": "2.0", "id": 1, "method": "ping"})[0] == 200)
check("usage: other clients are not affected", call(FU, "wp_list_posts", {"per_page": 1})[0])
last = wp("global $wpdb; echo wp_json_encode( $wpdb->get_row( \"SELECT status, client, response_summary FROM {$wpdb->prefix}open_mcp_logs ORDER BY id DESC LIMIT 1 OFFSET 1\" ) );")
check("usage: refused calls are in the audit log as blocked", '"blocked"' in last and "Usage limit reached" in last, last)

NONCE_U = wp("echo wp_create_nonce( 'wp_rest' );", user=ADMIN_USER)
jar_u = login(ADMIN_USER, ADMIN_PASS)
st, body, _ = http("GET", BASE + "/wp-admin/admin-ajax.php?action=rest-nonce", jar=jar_u)
NONCE_U = body.strip() if st == 200 and re.fullmatch(r"[0-9a-f]{10}", body.strip()) else NONCE_U
st, body, _ = http("POST", API + "/admin/clients", {"id": LID, "name": "t-limited", "limit_calls": 5, "limit_period": "hour"}, {"X-WP-Nonce": NONCE_U}, jar=jar_u)
j = json.loads(body)
mine = [c for c in j.get("clients", []) if c["id"] == LID]
check("usage: an administrator can raise the limit from wp-admin", st == 200 and mine and mine[0]["usage"]["limit"] == 5 and mine[0]["usage"]["used"] == 3, body[:300])
check("usage: token hashes never reach the browser", "token_hash" not in body)
check("usage: raising the limit lets the client call again", call(LT, "wp_list_posts", {"per_page": 1})[0])
st, j, _ = rpc(LT, [{"jsonrpc": "2.0", "id": i, "method": "tools/call", "params": {"name": "wp_list_posts", "arguments": {"per_page": 1}}} for i in range(4)])
errs = [bool(x.get("result", {}).get("isError")) for x in j] if isinstance(j, list) else []
check("usage: every call in a batch is counted", errs == [False, True, True, True], errs)
st, body, _ = http("POST", API + "/admin/clients/%s/reset-usage" % LID, {}, {"X-WP-Nonce": NONCE_U}, jar=jar_u)
check("usage: reset clears the counter", st == 200 and usage_of(LID)["used"] == 0, body[:200])
check("usage: reset needs a login", http("POST", API + "/admin/clients/%s/reset-usage" % LID, {})[0] in (401, 403))
check("usage: a client token cannot reset its own usage", http("POST", API + "/admin/clients/%s/reset-usage" % LID, {}, {"Authorization": "Bearer " + LT})[0] in (401, 403))
check("usage: reset of an unknown client is a 404", http("POST", API + "/admin/clients/cli_nope/reset-usage", {}, {"X-WP-Nonce": NONCE_U}, jar=jar_u)[0] == 404)

# Parallel requests must not slip past the limit.
import concurrent.futures

with concurrent.futures.ThreadPoolExecutor(max_workers=8) as pool:
    par = list(pool.map(lambda _: call(LT, "wp_list_posts", {"per_page": 1})[0], range(16)))
check("usage: parallel calls cannot exceed the limit", par.count(True) == 5 and usage_of(LID)["used"] == 5, (par.count(True), usage_of(LID)))

# A new window starts from zero: age the counters as if they belonged to the previous hour.
wp("global $wpdb; $wpdb->query( $wpdb->prepare( \"UPDATE {$wpdb->prefix}open_mcp_usage SET window_key = CONCAT( window_key, 'x' ) WHERE client_key = %s AND window_key LIKE %s\", 'client_" + LID + "', 'h%' ) );")
check("usage: the limit resets when the window rolls over", call(LT, "wp_list_posts", {"per_page": 1})[0] and usage_of(LID)["used"] == 1)
wins = json.loads(wp("$t = strtotime( '2026-03-15 10:30:00 UTC' ); echo wp_json_encode( array( Open_MCP_Core::usage_window_keys( $t ), Open_MCP_Core::usage_window_reset( 'hour', $t ) - $t, Open_MCP_Core::usage_window_reset( 'day', $t ) - $t, gmdate( 'Y-m-d', Open_MCP_Core::usage_window_reset( 'month', $t ) + DAY_IN_SECONDS ) ) );"))
check("usage: window keys and reset times are computed correctly", wins[0]["hour"].startswith("h2026031") and wins[0]["month"] == "m202603" and wins[1] in (1800, 3600 - 1800) and 0 < wins[2] <= 86400 and wins[3].startswith("2026-04-0"), wins)

before = usage_of(LID)["used"]
wp("Open_MCP_Core::instance()->execute_tool( 'wp_list_posts', array( 'per_page' => 1 ) );", user=ADMIN_USER)
check("usage: wp-admin and WP-CLI calls are not counted", usage_of(LID)["used"] == before)
wp("Open_MCP_Core::instance()->save_client( array( 'id' => '%s', 'name' => 't-limited', 'permission_mode' => 'read_only' ) );" % LID)
u = usage_of(LID)
check("usage: updating a client without limit fields keeps its limit", u["limit"] == 5 and u["period"] == "hour", u)
for bad in (-1, 1000001, "lots"):
    r = wp("$r = Open_MCP_Core::instance()->save_client( array( 'id' => '%s', 'name' => 't-limited', 'limit_calls' => %s ) ); echo is_wp_error( $r ) ? 'err' : 'ok';" % (LID, json.dumps(bad)))
    check("usage: limit %r is rejected" % (bad,), r == "err", r)
r = new_client("t-badperiod", limit_calls=2, limit_period="century")
check("usage: an unknown period falls back to per day", r.get("limit_period") == "day", r)

unl = new_client("t-unlimited")
for _ in range(4):
    call(unl["token"], "wp_list_posts", {"per_page": 1})
u = usage_of(unl["id"])
check("usage: clients without a limit are still counted", u["limit"] == 0 and u["day"] == 4 and u["hour"] == 4 and u["month"] == 4 and u["percent"] == 0, u)
call(MASTER, "wp_list_posts", {"per_page": 1})
summ = json.loads(wp("echo wp_json_encode( Open_MCP_Core::instance()->get_dashboard_summary() );"))
names = [c["name"] for c in summ["clients"]]
check("widget data: totals, clients and recent activity are present", summ["calls"]["day"] >= 5 and "t-limited" in names and "t-unlimited" in names and len(summ["recent"]) == 5 and summ["enabled"] is True, summ)
check("widget data: no secrets", not any(t in json.dumps(summ) for t in (MASTER, FU, RO, AP, LT)) and "token_hash" not in json.dumps(summ), summ)

st, body, _ = http("GET", BASE + "/wp-admin/index.php", jar=jar_u)
check("widget: shown on the wp-admin Dashboard for administrators", st == 200 and "open_mcp_dashboard_widget" in body and "t-limited" in body and "omcp-w-track" in body and "widget.css" in body, st)
check("widget: links to the plugin screen", "admin.php?page=open-mcp" in body)
wp("$u = get_user_by( 'login', 'omcped' ); if ( ! $u ) { wp_insert_user( array( 'user_login' => 'omcped', 'user_email' => 'omcped@example.test', 'user_pass' => 'Ed1tor-pass-xyz', 'role' => 'editor' ) ); }")
st, body, _ = http("GET", BASE + "/wp-admin/index.php", jar=login("omcped", "Ed1tor-pass-xyz"))
check("widget: hidden from non-administrators", st == 200 and "open_mcp_dashboard_widget" not in body and "t-limited" not in body and "widget.css" not in body, st)
st, body, _ = http("GET", BASE + "/wp-admin/admin.php?page=open-mcp", jar=jar_u)
check("admin screen: has the usage limit fields", st == 200 and 'id="cli-limit"' in body and 'id="cli-period"' in body, st)

wp("global $wpdb; $wpdb->query( \"UPDATE {$wpdb->prefix}open_mcp_usage SET updated_at = '2020-01-01 00:00:00' WHERE client_key = 'client_" + unl["id"] + "'\" ); Open_MCP_Core::instance()->daily_cleanup();")
left = wp("global $wpdb; echo $wpdb->get_var( \"SELECT COUNT(*) FROM {$wpdb->prefix}open_mcp_usage WHERE client_key = 'client_" + unl["id"] + "'\" ) . '/' . $wpdb->get_var( \"SELECT COUNT(*) FROM {$wpdb->prefix}open_mcp_usage WHERE client_key = 'client_" + LID + "'\" );")
check("usage: daily cleanup prunes old counters only", left.startswith("0/") and not left.endswith("/0"), left)
wp("Open_MCP_Core::instance()->delete_client( '%s' );" % LID)
check("usage: deleting a client deletes its counters", wp("global $wpdb; echo $wpdb->get_var( \"SELECT COUNT(*) FROM {$wpdb->prefix}open_mcp_usage WHERE client_key = 'client_" + LID + "'\" );") == "0")
check("usage: a deleted client's token stops working", rpc(LT, {"jsonrpc": "2.0", "id": 1, "method": "ping"})[0] == 401)
wp("require_once ABSPATH . 'wp-admin/includes/user.php'; $u = get_user_by( 'login', 'omcped' ); if ( $u ) { wp_delete_user( $u->ID ); }")

# ---------------------------------------------------------------------------------------------------- USAGE: ALL CONNECTIONS
def usage_rows():
    st, body, _ = http("GET", API + "/admin/usage", headers={"X-WP-Nonce": NONCE_U}, jar=jar_u)
    return {r["key"]: r for r in json.loads(body)["usage"]} if st == 200 else {}


def set_limit(key, limit, period="hour"):
    return http("POST", API + "/admin/usage/limit", {"key": key, "limit_calls": limit, "limit_period": period}, {"X-WP-Nonce": NONCE_U}, jar=jar_u)


wp("global $wpdb; $wpdb->query( \"DELETE FROM {$wpdb->prefix}open_mcp_usage WHERE client_key = 'master'\" ); delete_option( 'open_mcp_usage_limits' );")
call(MASTER, "wp_list_posts", {"per_page": 1})
http("POST", API + "/rpc", {"jsonrpc": "2.0", "id": 1, "method": "tools/call", "params": {"name": "wp_list_posts", "arguments": {"per_page": 1}}}, {"Authorization": "Bearer " + MASTER, "User-Agent": "OtherAgent/1.0"})
rows = usage_rows()
check("usage rows: the master token is listed and counted across user agents", "master" in rows and rows["master"]["kind"] == "master" and rows["master"]["usage"]["day"] == 2, rows.get("master"))
check("usage rows: client tokens are listed", any(r["kind"] == "client" for r in rows.values()))
st, body, _ = set_limit("master", 3)
check("usage: a limit can be set on the master token", st == 200 and usage_rows()["master"]["usage"]["limit"] == 3, body[:200])
ok1 = call(MASTER, "wp_list_posts", {"per_page": 1})[0]
ok2, d, _ = call(MASTER, "wp_list_posts", {"per_page": 1})
check("usage: the master token limit is enforced", ok1 and not ok2 and "Usage limit reached" in str(d), d)
st, _, _ = http("POST", API + "/admin/usage/reset", {"key": "master"}, {"X-WP-Nonce": NONCE_U}, jar=jar_u)
check("usage: master usage can be reset", st == 200 and usage_rows()["master"]["usage"]["used"] == 0 and call(MASTER, "wp_list_posts", {"per_page": 1})[0])
set_limit("master", 0)
check("usage: limit 0 removes the master limit", usage_rows()["master"]["usage"]["limit"] == 0 and wp("echo wp_json_encode( get_option( 'open_mcp_usage_limits', array() ) );") in ("[]", "{}"))
check("usage: unknown connections are refused", set_limit("oauth_nope", 5)[0] == 404 and set_limit("client_nope", 5)[0] == 404)
check("usage: invalid limits are refused", set_limit("master", -2)[0] == 400 and set_limit("master", "abc")[0] == 400 and set_limit("master", 2.5)[0] == 400)
check("usage: limit routes need a login", http("POST", API + "/admin/usage/limit", {"key": "master", "limit_calls": 1})[0] in (401, 403) and http("POST", API + "/admin/usage/limit", {"key": "master", "limit_calls": 1}, {"Authorization": "Bearer " + MASTER})[0] in (401, 403))

try:
    v2, c2 = pkce()
    code, _, _ = get_code(jar_u, PUB, RED, c2)
    st, otok = token_req(grant_type="authorization_code", client_id=PUB, code=code, redirect_uri=RED, code_verifier=v2)
    OAT = otok.get("access_token", "")
except Exception as e:  # noqa: BLE001
    OAT, otok = "", str(e)
check("usage oauth: got an OAuth access token", OAT.startswith("omcp_at_"), otok)
if OAT:
    okey = "oauth_" + re.sub(r"[^a-z0-9_\-]", "", PUB.lower())
    call(OAT, "wp_list_posts", {"per_page": 1})
    rows = usage_rows()
    check("usage oauth: OAuth apps are listed and counted", okey in rows and rows[okey]["kind"] == "oauth" and rows[okey]["usage"]["day"] >= 1, list(rows))
    used = rows.get(okey, {}).get("usage", {}).get("day", 0)
    set_limit(okey, used + 1, "day")
    ok1 = call(OAT, "wp_list_posts", {"per_page": 1})[0]
    ok2, d, _ = call(OAT, "wp_list_posts", {"per_page": 1})
    check("usage oauth: OAuth app limits are enforced", ok1 and not ok2 and "Usage limit reached" in str(d), d)
    set_limit(okey, 0)
    check("usage oauth: removing the limit lets it call again", call(OAT, "wp_list_posts", {"per_page": 1})[0])
st, body, _ = http("GET", BASE + "/wp-admin/index.php", jar=jar_u)
check("widget: lists the master token and OAuth apps", "Master token" in body and "OAuth app" in body and "Usage by connection" in body, st)
st, body, _ = http("GET", BASE + "/wp-admin/admin.php?page=open-mcp", jar=jar_u)
check("admin screen: has the Usage & Limits card", 'id="omcp-usage-list"' in body)

# Backfill from the audit log runs once on upgrade.
BF = "client_bf" + secrets.token_hex(4)
bf = wp("""global $wpdb; $u = $wpdb->prefix . 'open_mcp_usage'; $l = $wpdb->prefix . 'open_mcp_logs';
$wpdb->query( "TRUNCATE $u" ); delete_option( 'open_mcp_usage_backfilled' );
$now = current_time( 'mysql' );
foreach ( array( 'CLIENTBF', 'CLIENTBF', 'master_abc', 'master_def', '', 'wp-admin' ) as $c ) { $wpdb->insert( $l, array( 'tool_name' => 'x', 'method' => 'tools/call', 'status' => 'ok', 'client' => $c, 'created_at' => $now ) ); }
$wpdb->insert( $l, array( 'tool_name' => 'x', 'method' => 'tools/call', 'status' => 'blocked', 'client' => 'CLIENTBF', 'created_at' => $now ) );
$wpdb->insert( $u, array( 'client_key' => 'master_old', 'window_key' => 'm190001', 'calls' => 4, 'updated_at' => $now ) );
update_option( 'open_mcp_db_version', '0' ); Open_MCP_Core::install_site(); $w = Open_MCP_Core::usage_window_keys();
echo wp_json_encode( array( $wpdb->get_results( $wpdb->prepare( "SELECT client_key, window_key, calls FROM $u WHERE window_key IN (%s,%s,%s) OR window_key = 'm190001' ORDER BY client_key, window_key", $w['hour'], $w['day'], $w['month'] ), ARRAY_A ), get_option( 'open_mcp_usage_backfilled' ) ) );""".replace("CLIENTBF", BF))
bfj = json.loads(bf)
got = {(r["client_key"], r["window_key"][0]): int(r["calls"]) for r in bfj[0]}
check("backfill: audit-log calls fill this hour, day and month", got.get((BF, "h")) == 2 and got.get((BF, "d")) == 2 and got.get((BF, "m")) == 2, got)
check("backfill: master sessions merge, blocked and unknown calls are skipped", got.get(("master", "d"), 0) >= 2 and ("", "d") not in got and ("wp-admin", "d") not in got and not any(k.startswith("master_") for k, _ in got), got)
check("backfill: old per-agent master counters are merged", any(r["client_key"] == "master" and r["window_key"] == "m190001" and int(r["calls"]) == 4 for r in bfj[0]) and bfj[1], bfj)
again = wp("global $wpdb; update_option( 'open_mcp_db_version', '0' ); Open_MCP_Core::install_site(); $w = Open_MCP_Core::usage_window_keys(); echo $wpdb->get_var( $wpdb->prepare( \"SELECT calls FROM {$wpdb->prefix}open_mcp_usage WHERE client_key = '" + BF + "' AND window_key = %s\", $w['day'] ) );")
check("backfill: runs only once", again == "2", again)

# ---------------------------------------------------------------------------------------------------- AUDIT LOG
ok, d, _ = call(FU, "users_create", {"username": "omcp_logtest", "email": "omcp_logtest@example.test", "password": "Very-Secret-Pw-123"})
logs = wp("global $wpdb; echo wp_json_encode( $wpdb->get_results( \"SELECT client, request_args FROM {$wpdb->prefix}open_mcp_logs ORDER BY id DESC LIMIT 5\" ) );")
check("audit: passwords are redacted and the client is recorded", "Very-Secret-Pw-123" not in logs and "client_cli_" in logs, logs)
wp("require_once ABSPATH . 'wp-admin/includes/user.php'; $u = get_user_by( 'login', 'omcp_logtest' ); if ( $u ) { wp_delete_user( $u->ID ); } $u = get_user_by( 'login', 'omcpsub' ); if ( $u ) { wp_delete_user( $u->ID ); }")
os.remove(os.path.join(MU, "omcp-test-helper.php"))

print("\n%d passed, %d failed" % (passed, len(failed)))
sys.exit(1 if failed else 0)
