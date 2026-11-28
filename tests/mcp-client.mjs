// Run against a disposable local install, using the official MCP client and PHP CGI.
import assert from "node:assert/strict";
import http from "node:http";
import { once } from "node:events";
import { execFileSync, spawn } from "node:child_process";
import { createRequire } from "node:module";
import { dirname, join } from "node:path";
import { randomBytes } from "node:crypto";

const { SITEVIBE_TEST_WP: root, SITEVIBE_TEST_PHP: php, SITEVIBE_SDK_ROOT: packages } = process.env;
const requireSdk = createRequire(join(packages, "package.json"));
const { Client } = requireSdk("@modelcontextprotocol/sdk/client/index.js");
const { StreamableHTTPClientTransport } = requireSdk("@modelcontextprotocol/sdk/client/streamableHttp.js");
const token = "svc." + randomBytes(32).toString("hex");
function wp(command) {
  return execFileSync(php, ["-r", "require 'wp-load.php'; if (home_url() !== 'https://sitevibe.example') exit(2); " + command],
    { cwd: root, env: { ...process.env, SV_QA_TOKEN: token }, stdio: ["ignore", "pipe", "pipe"] });
}
const server = http.createServer(async (incoming, outgoing) => {
  try {
    assert.equal(incoming.url, "/mcp");
    const chunks = [];
    for await (const chunk of incoming) chunks.push(chunk);
    const body = Buffer.concat(chunks);
    const env = { ...process.env, REDIRECT_STATUS: "200", SCRIPT_FILENAME: join(root, "index.php"),
      SCRIPT_NAME: "/index.php", HTTP_HOST: "sitevibe.example", SERVER_NAME: "sitevibe.example",
      REQUEST_URI: "/?rest_route=/sitevibe/v1/mcp", QUERY_STRING: "rest_route=/sitevibe/v1/mcp",
      REQUEST_METHOD: incoming.method, HTTPS: "on", SERVER_PORT: "443", REMOTE_ADDR: "127.0.0.1",
      SERVER_PROTOCOL: "HTTP/1.1", GATEWAY_INTERFACE: "CGI/1.1", DOCUMENT_ROOT: root,
      CONTENT_TYPE: incoming.headers["content-type"] || "", CONTENT_LENGTH: String(body.length) };
    for (const [name, value] of Object.entries(incoming.headers)) {
      if (["accept", "authorization", "mcp-protocol-version"].includes(name)) env["HTTP_" + name.toUpperCase().replaceAll("-", "_")] = value;
    }
    const cgi = spawn(join(dirname(php), process.platform === "win32" ? "php-cgi.exe" : "php-cgi"), [], { cwd: root, env });
    const done = once(cgi, "close");
    cgi.stdin.end(body);
    const output = [];
    for await (const part of cgi.stdout) output.push(part);
    assert.equal((await done)[0], 0);
    const raw = Buffer.concat(output).toString("utf8").replaceAll("\r\n", "\n");
    const split = raw.indexOf("\n\n");
    for (const line of raw.slice(0, split).split("\n")) {
      const i = line.indexOf(":");
      const k = line.slice(0, i), v = line.slice(i + 1).trim();
      if (k === "Status") outgoing.statusCode = parseInt(v, 10);
      if (["content-type", "www-authenticate", "allow"].includes(k.toLowerCase())) outgoing.setHeader(k, v);
    }
    outgoing.end(raw.slice(split + 2));
  } catch {
    outgoing.writeHead(500).end();
  }
});

wp("update_option('sitevibe_access', ['owner'=>1,'client_id'=>'qa-sdk','key_hash'=>hash('sha256',random_bytes(32))]);" +
   "add_user_meta(1,SiteVibe\\client_meta_key(),['id'=>'qa-sdk','generation'=>'qa-sdk','resource'=>SiteVibe\\endpoint()," +
   "'hash'=>hash('sha256',getenv('SV_QA_TOKEN')),'scope'=>'operate','label'=>'QA']);");
server.listen(0, "127.0.0.1");
await once(server, "listening");
const client = new Client({ name: "sitevibe-qa", version: "1" });
try {
  const url = new URL("http://127.0.0.1:" + server.address().port + "/mcp");
  await client.connect(new StreamableHTTPClientTransport(url, { requestInit: { headers: { Authorization: "Bearer " + token } } }));
  const { tools } = await client.listTools();
  const prefix = client.getServerVersion().name;
  const create = tools.find(tool => tool.name === prefix + "_pages_create");
  assert(create.inputSchema.required.includes("target_site"));
  const wrongTarget = {name: create.name, arguments: {target_site:"https://another.example", title:"Wrong target",request_key:"cross-site-test"}};
  await assert.rejects(() => client.callTool(wrongTarget), /Target site does not match/);
  await assert.rejects(() => client.callTool({name:"sv_other_0123456789_site_info",arguments:{}}), /Unknown tool/);
  assert(tools.every(tool => tool.name.startsWith(prefix + "_") && tool.name.length <= 64));
  const result = await client.callTool({ name: prefix + "_site_info", arguments: {} });
  assert.equal(JSON.parse(result.content[0].text).url, "https://sitevibe.example");
  if (process.env.SITEVIBE_CLAUDE_BIN || process.env.SITEVIBE_GEMINI_JS) {
    const {checkClients} = await import("./client-discovery.mjs");
    await checkClients(url.href, token);
  }
  console.log("Official MCP SDK negotiated HTTP, listed " + tools.length + " tools and read site_info.");
} finally {
  await client.close();
  server.close();
  wp("delete_option('sitevibe_access'); foreach(get_user_meta(1,SiteVibe\\client_meta_key()) as $c) " +
     "if (($c['id'] ?? '') === 'qa-sdk') delete_user_meta(1,SiteVibe\\client_meta_key(),$c);");
}

