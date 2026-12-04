<?php
/** Per-install connection instructions. @package SiteVibe */
namespace SiteVibe;
defined( 'ABSPATH' ) || exit;

function connection_guide() {
	$prefix = site_tool_prefix();
	echo '<h2>' . esc_html__( 'Connection guide', 'sitevibe' ) . '</h2>';
	echo '<p>' . esc_html__( 'Create a separate connection for each site in the same AI account. Use the site domain in its name.', 'sitevibe' ) . '</p>';
	echo '<details open><summary>ChatGPT</summary><ol><li>' . esc_html__( 'Open ChatGPT apps using the button below. In app settings, create a custom MCP app and paste the HTTPS address shown above. Availability depends on your workspace.', 'sitevibe' ) . '</li><li>' . esc_html__( 'Choose OAuth and automatic registration (DCR). Leave the client ID and secret empty. Sign in to this WordPress site as the connection owner, approve access and finish adding the app.', 'sitevibe' ) . '</li></ol></details>';
	echo '<details><summary>Gemini (Web)</summary><ol><li>' . esc_html__( 'Enable site access. In Gemini Connected Apps, add a custom app, paste the MCP URL above and select Next.', 'sitevibe' ) . '</li><li>' . esc_html__( 'If automatic registration fails, select Copy redirect URI in Gemini. Paste it into Manual OAuth client below, then copy the generated Client ID and secret into Additional settings in Gemini.', 'sitevibe' ) . '</li><li>' . esc_html__( 'Approve on this WordPress site. Select the app with @ in Gemini and ask it to read the site name and URL.', 'sitevibe' ) . '</li></ol></details>';
	echo '<details><summary>Claude (Web)</summary><ol><li>' . esc_html__( 'Enable site access below. In Claude, open Customize → Connectors and add a custom web connector. Enter this site’s name and MCP address.', 'sitevibe' ) . '</li><li>' . esc_html__( 'Choose OAuth, Sign in now and Register automatically. Approve in WordPress, then enable this connector in the conversation.', 'sitevibe' ) . '</li></ol></details>';
	foreach ( array( 'Claude Code' => '.mcp.json', 'Gemini CLI' => '~/.gemini/settings.json' ) as $client => $file ) {
		$claude = 'Claude Code' === $client;
		$variable = strtoupper( $prefix ) . ( $claude ? '_CLAUDE_KEY' : '_GEMINI_KEY' );
		$server = $claude ? array( 'type' => 'http', 'url' => endpoint() ) : array( 'httpUrl' => endpoint() );
		$server['headers'] = array( 'Authorization' => 'Bearer ${' . $variable . '}' );
		$example = array( 'mcpServers' => array( $prefix => $server ) );
		echo '<details><summary>' . esc_html( $client ) . '</summary><ol><li>' . esc_html__( 'Enable site access. Under Assistant keys, enter a label for this client, choose Read only for your first test, and create the key.', 'sitevibe' ) . '</li>';
		echo '<li>' . esc_html__( 'Save the key in the environment variable below on the computer running the client. Keep its value out of chats and source control.', 'sitevibe' ) . ' <code dir="ltr">' . esc_html( $variable ) . '</code></li>';
		echo '<li>' . esc_html__( 'Merge this server entry into your settings file, preserving existing connections.', 'sitevibe' ) . ' <code dir="ltr">' . esc_html( $file ) . '</code>';
		echo '<pre class="sitevibe-client-config" dir="ltr" style="overflow:auto">' . esc_html( wp_json_encode( $example, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) ) . '</pre></li>';
		echo '<li>' . esc_html__( 'Restart the client from that environment and run /mcp to inspect the available tools.', 'sitevibe' ) . '</li></ol></details>';
	}
	echo '<p>' . esc_html__( 'In Claude Code, approve the project server when prompted. In Gemini CLI, open the project from a folder you trust and confirm folder trust when prompted.', 'sitevibe' ) . '</p>';
	echo '<h3>' . esc_html__( 'Verify the destination', 'sitevibe' ) . '</h3><p>' . esc_html__( 'Select this connector in a new chat. Ask it to run the tool below and return the site name and URL. Compare the returned URL with the one below before requesting changes.', 'sitevibe' ) . '</p>';
	echo '<p><code dir="ltr">' . esc_html( qualified_tool( $prefix, 'site_info' ) ) . '</code> · <code dir="ltr">' . esc_html( home_url() ) . '</code></p>';
	echo '<p>' . esc_html__( 'If a different site answers, refresh the tool list and select only the intended connector. If a change is pending, open its entry in the history below to review it.', 'sitevibe' ) . '</p>';
}
