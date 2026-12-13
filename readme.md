# Git Theme Deploy

Git Theme Deploy is a WordPress plugin that updates a theme automatically when you push to a configured Git provider. It supports GitHub, GitLab, Bitbucket Cloud, and Gitea.

## Requirements

- WordPress 6.0 or later
- PHP 7.4 or later
- A WordPress theme repository
- Direct WordPress filesystem access with write permissions for `wp-content/themes`
- A push webhook that can reach the WordPress site's REST API

## Installation

1. Download or clone this repository.
2. Place the `github-theme-deploy` folder in `wp-content/plugins/`.
3. Activate **Git Theme Deploy** in WordPress under **Plugins**.
4. Open **Git Deploy** in the WordPress admin menu.

## Configuration

Configure the plugin at **Git Deploy** in the WordPress admin.

| Setting | Description |
| --- | --- |
| Service | GitHub, GitLab, Bitbucket Cloud, or Gitea |
| Server address | Required for Gitea. Required for self-hosted GitLab. |
| Repository | Repository in `owner/repo` format. GitLab also supports nested groups such as `group/subgroup/repo`. |
| Branch | The branch to deploy, such as `main` |
| Theme folder | Destination folder name inside `wp-content/themes` |
| Subfolder in repo | Repository subfolder containing `style.css`; leave empty when `style.css` is at the repository root |
| Atlassian email | Bitbucket account email, required for private repositories |
| Access token | Authentication token for a private repository |
| GitLab signing token | Optional GitLab webhook signing token beginning with `whsec_` |

The plugin generates a webhook secret automatically. Save credentials before configuring the provider webhook.

## Webhook setup

Use the provider-specific instructions shown in the plugin page. The webhook endpoint is:

```text
https://your-wordpress-site.com/wp-json/gtd/v1/deploy
```

Use JSON content for the webhook where supported, and configure it to send push events only.

### GitHub

1. Open **Repository > Settings > Webhooks**.
2. Set **Content type** to `application/json`.
3. Set **Which events** to push events.
4. Add the endpoint URL and the generated secret.

### GitLab

1. Open **Project > Settings > Webhooks**.
2. Set **Trigger** to **Push events**.
3. Add the endpoint URL.
4. Generate a signing token beginning with `whsec_`, save it in the plugin, and enter the same token in GitLab.

For a basic secret-token setup, save the generated plugin secret in GitLab as the secret token.

### Bitbucket Cloud

1. Open **Repository settings > Webhooks**.
2. Set the trigger to **Repository push**.
3. Add the endpoint URL and the generated secret.

### Gitea

1. Open **Repository > Settings > Webhooks > Gitea**.
2. Set **Content type** to `application/json`.
3. Set the event to push.
4. Add the endpoint URL and the generated secret.

## Private repositories

Provide an access token for private repositories.

- **GitHub:** personal access token with read access to repository contents
- **GitLab:** personal, project, or deploy token with read access to repository archives
- **Bitbucket Cloud:** app password or repository-access token
- **Gitea:** access token with read access to repository contents

For Bitbucket Cloud private repositories, also enter the Atlassian account email in **Atlassian email**.

The token can instead be supplied through WordPress configuration:

```php
define( 'GTD_TOKEN', 'your-access-token' );
```

When `GTD_TOKEN` is defined, it takes precedence over the token saved in the admin page.

## Manual deployment

Open **Git Deploy** and select **Deploy now**. A deploy must be completed successfully before WordPress updates the theme.

The plugin:

1. Downloads the configured branch as a ZIP archive.
2. Extracts it into a temporary upgrade directory.
3. Finds `style.css` in the configured repository root or subfolder.
4. Verifies that `style.css` contains a `Theme Name:` header.
5. Moves the current theme to a backup location.
6. Moves the downloaded theme into `wp-content/themes/<theme-folder>`.
7. Restores the backup if installing the new theme fails.

Only one deploy can run at a time. The plugin status panel reports the latest deploy time and result.

## Security notes

- Keep the webhook secret private.
- GitHub, Gitea, and Bitbucket webhook requests are verified with HMAC signatures.
- GitLab requests can be verified with a signing token or the webhook secret token.
- Deploys are accepted only for the configured repository and branch.
- A repository is not installed unless a valid `Theme Name:` header is found in `style.css`.
- The plugin requires the `update_themes` capability for admin actions.
- Credentials should be stored only in the WordPress options database or through `GTD_TOKEN`.
