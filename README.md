<!--
  - SPDX-FileCopyrightText: 2024 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
# SCIM Client

[![REUSE status](https://api.reuse.software/badge/github.com/nextcloud/scim_client)](https://api.reuse.software/info/github.com/nextcloud/scim_client)

Use Nextcloud as an identity provider for external services
using the [SCIM] standard.

With this app,
you can sync Nextcloud users and groups to any number of SCIM servers
(specified in the administration settings).
Once an SCIM server is registered,
the app will contonuously sync all Nextcloud users and groups to that server.
Any changes in user or group information
(e.g. new or deleted users and groups, changes in personal information)
will be pushed to all registered servers automatically.

## Usage

Install the app from the [App Store],
then head to **Identity Management** under the administration settings.
Click on **+ Register** and fill in the server details in the form provided.
Alternatively, you can use the `occ` command:

```sh
./occ scim_client:server:register <name> <url> <api_key>
```

Once submitted and the server details have been validated, that's it!
The app will automatically start performing a full sync for that server
in the background,
as well as push any future changes to user/group information to that server.

### Other useful commands

Clicking on **Sync** next to the desired server
also sends a background job request to Nextcloud
requesting to sync all Nextcloud users and groups to that server.
To initiate the sync immediately
without waiting for the background (cron) job to start,
use the `occ` command:

```sh
./occ scim_client:server:sync <name>
```

To list all registered servers:

```sh
./occ scim_client:server:list
```

To update one or more attributes for a registered server,
click on **Edit** next to the desired server or:

```sh
./occ scim_client:server:update [--name NAME] [--url URL] [--api-key API-KEY] [--] <name>
```

To unregister an SCIM server,
click on **Delete** next to the desired server or:

```sh
./occ scim_client:server:unregister <name>
```

## Audit log

With the Auditing / Logging app (`admin_audit`) enabled, the following actions are written to the audit log. API keys are never logged. On Nextcloud 36 and later each entry carries its operation id.

| Operation | Logged when |
| --- | --- |
| `scim_client.server.created` | An SCIM server was registered (server id, name, URL) |
| `scim_client.server.updated` | An SCIM server was updated (server id, name, URL) |
| `scim_client.server.deleted` | An SCIM server was unregistered (server id, name) |
| `scim_client.server_sync.requested` | An admin requested a sync of all users and groups to a server from the settings page |
| `scim_client.server.synced` | All users and groups were pushed to a server by the background job or `occ scim_client:server:sync` (server id, succeeded and failed operation counts) |

## Development

To build the app from source,
clone the repository into your Nextcloud `apps` directory and run:

```sh
npm ci && npm run dev
```

From there, you can enable the app from the **Apps > Your apps** page
or by using the `occ` command:

```sh
./occ app:enable --force scim_client
```

## Screenshot

![Admin settings](img/screenshot-settings-dark.png)

<!-- Links -->

[SCIM]: https://scim.cloud/
[App Store]: https://apps.nextcloud.com/apps/scim_client
