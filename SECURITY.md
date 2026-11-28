# Security

Report security issues privately through the repository’s **Security → Report a vulnerability** option once the maintainer enables private vulnerability reporting. If unavailable, request a private contact from the maintainer before sharing details. Include the affected plugin, PHP and WordPress versions, the access policy, expected behavior and a redacted description. Keep production URLs, secrets and customer records out of public reports.

## Trust and access

A WordPress administrator enables access for one site. HTTPS, scoped bearer credentials, an exact OAuth redirect, a resource-bound PKCE exchange and WordPress capability checks protect the MCP endpoint. The site checks every write against its configured home URL. The site owner controls OAuth policy, key issuance and revocation. Read permission can expose private content accessible to that administrator through enabled tools.

The default policy queues writes. Direct access executes supported writes immediately and can trigger WordPress hooks, including WooCommerce notifications. Review the proposed arguments and source material when granting access. Locally installed PHP extensions can add tools and are trusted code. Nonces protect administrator actions. A connector receiving site content processes it under its own service terms.

Proposal payloads live in the site database while pending. Completed records retain status and a compact result. A stopped PHP worker can leave a request in processing. Inspect the target before retrying. Revoke a leaked named key in **Assistant keys**. For a compromised OAuth session use **Disconnect all clients**, then reauthorize the intended clients. This also invalidates other current credentials for that installation.

Tested behavior and integration limits are documented in the development notes. The project has not undergone an independent security audit.
