// Optional CLI discovery checks. The child environment contains only local QA credentials.
import { execFile } from "node:child_process";
import { promisify } from "node:util";
import { mkdtemp, mkdir, writeFile } from "node:fs/promises";
import { join } from "node:path";
import { tmpdir } from "node:os";
import assert from "node:assert/strict";

const run = promisify(execFile);

export async function checkClients(url, token) {
  const work = await mkdtemp(join(tmpdir(), "sitevibe-client-test-"));
  const env = { SITEVIBE_QA_KEY: token, CLAUDE_CONFIG_DIR: join(work, "claude"),
    GEMINI_CLI_HOME: work, GEMINI_CLI_TRUST_WORKSPACE: "true", USERPROFILE: work, CLAUDE_CODE_DISABLE_NONESSENTIAL_TRAFFIC: "1" };
  for (const name of ["PATH", "SystemRoot", "ComSpec", "TEMP", "TMP", "LANG"]) {
    if (process.env[name]) env[name] = process.env[name];
  }
  const headers = { Authorization: "Bearer ${SITEVIBE_QA_KEY}" };
  const config = (server) => JSON.stringify({ mcpServers: { "sitevibe-qa": server } });
  const options = { cwd: work, env, timeout: 60000, windowsHide: true };
  if (process.env.SITEVIBE_CLAUDE_BIN) {
    await mkdir(env.CLAUDE_CONFIG_DIR, { recursive: true });
    await writeFile(join(env.CLAUDE_CONFIG_DIR, "settings.json"), JSON.stringify({ enabledMcpjsonServers: ["sitevibe-qa"] }));
    await writeFile(join(work, ".mcp.json"), config({ type: "http", url, headers }));
    const { stdout } = await run(process.env.SITEVIBE_CLAUDE_BIN, ["mcp", "list"], options);
    assert.match(stdout, /sitevibe-qa[^\n]*Connected/i, "Claude Code did not connect");
    console.log("Claude Code connected with a named key.");
  }
  if (process.env.SITEVIBE_GEMINI_JS) {
    await mkdir(join(work, ".gemini"), { recursive: true });
    await writeFile(join(work, ".gemini", "settings.json"), config({ httpUrl: url, headers }));
    const { stdout, stderr } = await run(process.execPath, [process.env.SITEVIBE_GEMINI_JS, "mcp", "list"], options);
    assert.match(stdout + stderr, /sitevibe-qa[^\n]*\bConnected\b/i, "Gemini CLI did not connect");
    console.log("Gemini CLI connected with a named key.");
  }
}
