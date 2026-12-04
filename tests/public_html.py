"""Verify the HTML audit over loopback TLS and a real anonymous WordPress front controller.

Requires a disposable site, PHP CGI, curl, DOM, and Python's cryptography package.
"""
import datetime
import http.server
import ipaddress
import json
import os
from pathlib import Path
import ssl
import subprocess
import tempfile
import threading
from urllib.parse import urlsplit

from cryptography import x509
from cryptography.hazmat.primitives import hashes, serialization
from cryptography.hazmat.primitives.asymmetric import rsa
from cryptography.x509.oid import NameOID

WP = Path(os.environ["SITEVIBE_TEST_WP"]).resolve()
PHP = Path(os.environ["SITEVIBE_TEST_PHP"])
CGI = PHP.with_name("php-cgi" + PHP.suffix)
BOOT = """define('WP_HOME',getenv('SV_HTML_ORIGIN')); define('WP_SITEURL',WP_HOME);
define('DISABLE_WP_CRON',true); $_SERVER['HTTPS']='on'; """


def certificate(directory):
    key = rsa.generate_private_key(public_exponent=65537, key_size=2048)
    name = x509.Name([x509.NameAttribute(NameOID.COMMON_NAME, "SiteVibe local test")])
    now = datetime.datetime.now(datetime.timezone.utc)
    cert = (x509.CertificateBuilder().subject_name(name).issuer_name(name)
            .public_key(key.public_key()).serial_number(x509.random_serial_number())
            .not_valid_before(now - datetime.timedelta(minutes=1))
            .not_valid_after(now + datetime.timedelta(hours=1))
            .add_extension(x509.BasicConstraints(ca=True, path_length=None), critical=True)
            .add_extension(x509.SubjectAlternativeName([x509.IPAddress(ipaddress.ip_address("127.0.0.1"))]), critical=False)
            .sign(key, hashes.SHA256()))
    pem = directory / "cert.pem"
    secret = directory / "key.pem"
    pem.write_bytes(cert.public_bytes(serialization.Encoding.PEM))
    secret.write_bytes(key.private_bytes(serialization.Encoding.PEM, serialization.PrivateFormat.PKCS8, serialization.NoEncryption()))
    context = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
    context.load_cert_chain(pem, secret)
    return pem, context


def main():
    actual = subprocess.check_output([PHP, "-r", "require 'wp-load.php'; echo home_url();"], cwd=WP, text=True)
    assert actual.strip() == "https://sitevibe.example", "Requires disposable QA installation"
    with tempfile.TemporaryDirectory() as work:
        work = Path(work)
        pem, context = certificate(work)
        front = work / "public.php"
        front.write_text("<?php " + BOOT + "define('WP_USE_THEMES',true); require getenv('SITEVIBE_TEST_WP').'/wp-blog-header.php';", encoding="utf-8")
        visits = []

        class Public(http.server.BaseHTTPRequestHandler):
            def do_GET(self):
                visits.append(self.path)
                assert not self.headers.get("Authorization") and not self.headers.get("Cookie")
                query = urlsplit(self.path).query
                env = dict(os.environ, SV_HTML_ORIGIN=origin, REDIRECT_STATUS="200", SCRIPT_FILENAME=str(front),
                           SCRIPT_NAME="/index.php", REQUEST_METHOD="GET", REQUEST_URI=self.path, QUERY_STRING=query,
                           HTTP_HOST=self.headers["Host"], HTTPS="on", SERVER_NAME="127.0.0.1", SERVER_PORT=str(port),
                           SERVER_PROTOCOL="HTTP/1.1", REMOTE_ADDR="127.0.0.1", DOCUMENT_ROOT=str(WP))
                data = subprocess.check_output([CGI], cwd=WP, env=env, timeout=25)
                headers, body = data.split(b"\r\n\r\n", 1)
                fields = dict(line.decode().split(": ", 1) for line in headers.splitlines() if b": " in line)
                self.send_response(int(fields.get("Status", "200").split()[0]))
                self.send_header("Content-Type", fields.get("Content-Type", "text/html;charset=UTF-8"))
                self.send_header("Content-Length", str(len(body)))
                self.end_headers()
                self.wfile.write(body)

            def log_message(self, *_):
                pass

        with http.server.ThreadingHTTPServer(("127.0.0.1", 0), Public) as server:
            port = server.server_port
            origin = f"https://127.0.0.1:{port}"
            server.socket = context.wrap_socket(server.socket, server_side=True)
            threading.Thread(target=server.serve_forever, daemon=True).start()
            test = BOOT + r"""
require 'wp-load.php'; wp_set_current_user(1);
add_action('http_api_debug',static function($response,$context,$class,$args,$url){
 if(is_wp_error($response)){fwrite(STDERR,$url.' '.$response->get_error_message().PHP_EOL);}
},10,5);
add_filter('http_request_args',static function($args,$url){
 if (str_starts_with($url, WP_HOME.'/')) { $args['sslcertificates']=getenv('SV_HTML_CA'); }
 return $args;
},10,2);
foreach(['post','page'] as $type){
 $id=wp_insert_post(['post_type'=>$type,'post_status'=>'publish','post_title'=>'QA article',
 'post_content'=>'<p>سرزمین واژه</p><a href="/qa-destination/">پیوند</a>']);
 $data=SiteVibe\perform('html_audit',['id'=>$id,'texts'=>['سرزمین واژه','never-in-html-qa'],
 'links'=>['/qa-destination/','/absent-destination/']]);
 echo json_encode([$type,array_column($data['text_checks'],'present'),array_column($data['link_checks'],'present')]),PHP_EOL;
}
"""
            try:
                env = dict(os.environ, SV_HTML_ORIGIN=origin, SV_HTML_CA=str(pem))
                script = work / "audit.php"
                script.write_text("<?php " + test, encoding="utf-8")
                run = subprocess.run([PHP, script], cwd=WP, env=env, capture_output=True, encoding="utf-8", errors="replace", timeout=65)
                assert run.returncode == 0, run.stdout + run.stderr
                output = run.stdout
                assert [json.loads(line) for line in output.splitlines()] == [
                    [kind, [True, False], [True, False]] for kind in ("post", "page")
                ], output
                assert len(visits) == 2, visits
            finally:
                server.shutdown()
    print("Public post and page HTML verified over local HTTPS before interaction.")


if __name__ == "__main__":
    main()
