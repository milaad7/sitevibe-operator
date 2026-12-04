"""Exercise the wp-admin consent page and REST token exchange on a disposable local WordPress site."""
import base64
import hashlib
from html import unescape
import json
import os
import re
from pathlib import Path
import secrets
import subprocess
from html.parser import HTMLParser
from urllib.parse import parse_qs, urlencode, urlsplit

wp = Path(os.environ["SITEVIBE_TEST_WP"])
php = Path(os.environ["SITEVIBE_TEST_PHP"])
cgi = php.with_name("php-cgi" + php.suffix)
host = "sitevibe.example"
callback = "https://client.example/callback"
bootstrap = """
require 'wp-load.php';
if (home_url() !== 'https://sitevibe.example') { exit(2); }
wp_set_current_user(1);
delete_option('sitevibe_access');
$t=WP_Session_Tokens::get_instance(1)->create(time()+300);
echo json_encode([SECURE_AUTH_COOKIE=>wp_generate_auth_cookie(1,time()+300,'secure_auth',$t),
LOGGED_IN_COOKIE=>wp_generate_auth_cookie(1,time()+300,'logged_in',$t), 'resource'=>SiteVibe\\endpoint()]);
"""
session = json.loads(subprocess.check_output([php, "-r", bootstrap], cwd=wp))
resource = session.pop("resource")
cookie = "; ".join(f"{k}={v}" for k, v in session.items())


def dispatch(script, query="", body=None, authenticated=False, content_type="application/x-www-form-urlencoded", bearer=None, basic=None, request_path=None):
    data = (body or "").encode()
    environ = dict(os.environ, REDIRECT_STATUS="200", SCRIPT_FILENAME=str(wp / script),
                   SCRIPT_NAME="/" + script, HTTP_HOST=host, SERVER_NAME=host, HTTPS="on",
                   SERVER_PORT="443", SERVER_PROTOCOL="HTTP/1.1", GATEWAY_INTERFACE="CGI/1.1",
                   REMOTE_ADDR="127.0.0.1", REQUEST_METHOD="POST" if body is not None else "GET",
                   REQUEST_URI=request_path or ("/" + script + "?" + query), QUERY_STRING=query,
                   CONTENT_LENGTH=str(len(data)), CONTENT_TYPE=content_type, DOCUMENT_ROOT=str(wp))
    if authenticated:
        environ["HTTP_COOKIE"] = cookie
    if basic:
        environ["HTTP_AUTHORIZATION"] = "Basic " + base64.b64encode((":".join(basic)).encode()).decode()
    if bearer:
        environ["HTTP_AUTHORIZATION"] = "Bearer " + bearer
    raw = subprocess.check_output([cgi], env=environ, input=data, cwd=wp)
    headers, document = raw.replace(b"\r\n", b"\n").split(b"\n\n", 1)
    parsed = dict(line.decode().split(": ", 1) for line in headers.splitlines() if b": " in line)
    return parsed, document.decode()


class Inputs(HTMLParser):
    def __init__(self):
        super().__init__()
        self.values = {}

    def handle_starttag(self, tag, attrs):
        data = dict(attrs)
        if tag == "input" and "name" in data:
            self.values[data["name"]] = data.get("value", "")


try:
    _, dashboard = dispatch("wp-admin/admin.php", "page=sitevibe", authenticated=True)
    assert "toplevel_page_sitevibe" in dashboard
    examples = [json.loads(unescape(block))["mcpServers"] for block in
                re.findall(r'<pre class="sitevibe-client-config" dir="ltr"[^>]*>(.*?)</pre>', dashboard, flags=re.S)]
    assert len(examples) == 2
    claude, gemini = (next(iter(config.values())) for config in examples)
    assert claude["url"] == gemini["httpUrl"] == resource and claude["type"] == "http"
    assert "_CLAUDE_KEY}" in claude["headers"]["Authorization"] and "_GEMINI_KEY}" in gemini["headers"]["Authorization"]
    old_headers, _ = dispatch("wp-admin/tools.php", "page=sitevibe", authenticated=True)
    assert "admin.php?" in old_headers.get("Location", ""), "Legacy dashboard URL"
    forms = re.findall(r"<form\b[^>]*>.*?</form>", dashboard, flags=re.S | re.I)
    issue = None
    for html in forms:
        fields = Inputs()
        fields.feed(html)
        if fields.values.get("op") == "start_chat":
            issue = fields.values
            break
    assert issue and "_wpnonce" in issue, "Missing issue form in site dashboard"
    headers, _ = dispatch("wp-admin/admin-post.php", body=urlencode(issue), authenticated=True)
    assert headers["Location"] == "https://chatgpt.com/plugins"
    variant = os.environ.get("SITEVIBE_TEST_CLIENT", "chatgpt")
    google = variant.startswith("gemini")
    manual = variant.startswith("gemini-manual")
    use_basic = variant in {"gemini-basic", "gemini-manual-basic"}
    callback = ("https://oauth-redirect.googleusercontent.com/r/sitevibe-qa" if google else
                "https://claude.ai/api/mcp/auth_callback" if variant == "claude" else
                "https://chatgpt.com/connector/oauth/qa-client")
    _, metadata = dispatch("index.php", request_path="/sitevibe-auth/.well-known/oauth-authorization-server")
    metadata = json.loads(metadata)
    assert "S256" in metadata["code_challenge_methods_supported"]
    assert "client_secret_basic" in metadata["token_endpoint_auth_methods_supported"]
    assert metadata["registration_endpoint"] and metadata["token_endpoint"]
    reg = urlencode({"rest_route": "/sitevibe/v1/register"})
    _, invalid = dispatch("index.php", reg, json.dumps({"redirect_uris": ["https://other.example/cb"]}), content_type="application/json")
    assert json.loads(invalid)["error"] == "invalid_redirect_uri"
    alternate = "https://oauth-redirect-test.googleusercontent.com/a/sitevibe-qa"
    if manual:
        _, dashboard = dispatch("wp-admin/admin.php", "page=sitevibe", authenticated=True)
        for html in re.findall(r"<form\b[^>]*>.*?</form>", dashboard, flags=re.S | re.I):
            fields = Inputs()
            fields.feed(html)
            if fields.values.get("op") == "issue_oauth":
                break
        assert fields.values.get("op") == "issue_oauth"
        fields.values["redirect_uri"] = callback
        _, page = dispatch("wp-admin/admin-post.php", body=urlencode(fields.values), authenticated=True)
        client_id, secret = re.findall(r'<code dir="ltr">([^<]+)</code>', page)
    else:
        method = ("client_secret_basic" if use_basic else "client_secret_post") if google else "none"
        registration_body = {"redirect_uris": [callback, alternate] if google else [callback]}
        if not use_basic:
            registration_body["token_endpoint_auth_method"] = method
        _, result = dispatch("index.php", reg, json.dumps(registration_body), content_type="application/json")
        registration = json.loads(result)
        assert registration["token_endpoint_auth_method"] == method
        client_id, secret = registration["client_id"], registration.get("client_secret", "")
    verifier = secrets.token_urlsafe(48)
    challenge = base64.urlsafe_b64encode(hashlib.sha256(verifier.encode()).digest()).decode().rstrip("=")
    auth = dict(action="sitevibe_authorize", client_id=client_id, resource=resource,
                response_type="code", scope="site:operate offline_access", state="state+round/test",
                code_challenge_method="S256", code_challenge=challenge, redirect_uri=callback)
    if google:
        del auth["resource"]
    _, denied = dispatch("wp-admin/admin-post.php", urlencode(dict(auth, redirect_uri=callback + "-other")), authenticated=True)
    assert "sitevibe_consent_" not in denied and 'name="code_challenge"' not in denied
    _, page = dispatch("wp-admin/admin-post.php", urlencode(auth), authenticated=True)
    form = Inputs()
    form.feed(page)
    assert "_wpnonce" in form.values, "Consent form missing"
    headers, _ = dispatch("wp-admin/admin-post.php", body=urlencode(form.values), authenticated=True)
    dest = headers["Location"]
    assert dest.startswith(callback + "?")
    values = parse_qs(urlsplit(dest).query)
    assert values["state"] == [auth["state"]]
    token_payload = dict(client_id=client_id, code=values["code"][0],
                         redirect_uri=callback, resource=resource, grant_type="authorization_code",
                         code_verifier=verifier)
    query = urlencode({"rest_route": "/sitevibe/v1/token"})
    if google:
        del token_payload["resource"]

    def token_request(fields, credential=secret):
        fields = dict(fields)
        basic = None
        if use_basic:
            basic = (fields.pop("client_id"), credential)
        elif credential:
            fields["client_secret"] = credential
        return json.loads(dispatch("index.php", query, urlencode(fields), basic=basic)[1])

    assert "error" in token_request(dict(token_payload, code_verifier="Z" * 64))
    assert "error" in token_request(dict(token_payload, resource="https://other.example/mcp"))
    if google:
        assert "error" in token_request(token_payload, "wrong-secret")
        assert "error" in token_request(dict(token_payload, redirect_uri=alternate))
    tokens = token_request(token_payload)
    refresh = tokens["refresh_token"]
    assert "error" in token_request(token_payload)
    renewal = dict(client_id=client_id, grant_type="refresh_token", refresh_token=refresh)
    renewed = token_request(renewal)
    token = renewed["access_token"]
    if google:
        assert renewed["refresh_token"] == refresh and "access_token" in token_request(renewal)
    else:
        assert token_request(renewal)["error"] == "invalid_grant"
    query = urlencode({"rest_route": "/sitevibe/v1/mcp"})
    rpc = dict(jsonrpc="2.0", id=1, method="tools/call", params=dict(name="site_info", arguments={}))
    _, payload = dispatch("index.php", query, json.dumps(rpc), content_type="application/json", bearer=token)
    assert json.loads(json.loads(payload)["result"]["content"][0]["text"])["name"] == "QA"
    _, dashboard = dispatch("wp-admin/admin.php", "page=sitevibe", authenticated=True)
    assert "Last OAuth identity check" in dashboard
    print(f"{variant}: discovery, consent, code exchange, refresh and site identity passed.")
finally:
    subprocess.run([php, "-r", "require 'wp-load.php'; delete_option('sitevibe_access');"], cwd=wp, check=True)

