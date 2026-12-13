# Git Theme Deploy

A WordPress plugin that updates your theme automatically when you push to GitHub, GitLab, Bitbucket Cloud or Gitea.

## How it works

1. You push to the configured branch.
2. The service sends a webhook to your site.
3. The plugin checks the webhook, downloads the branch as a zip and replaces the theme folder.

## Requirements

- WordPress 6.0 or later
- PHP 7.4 or later
- WordPress must be able to write to `wp-content` directly
- A site the Git service can reach (webhooks cannot reach `localhost`)

## Installation

1. In WordPress, go to **Plugins → Add New → Upload Plugin**.
2. Upload `github-theme-deploy.zip` and activate it.
3. Open **Git Deploy** in the admin sidebar.

To upgrade, upload the new zip and choose **Replace current with uploaded**.

## Put your theme in a repository

Create an empty repository, then run this inside your theme folder:

```bash
git init
git add .
git commit -m "First commit"
git branch -M main
git remote add origin REPOSITORY_URL
git push -u origin main
```

## Settings

| Setting | What to enter |
|---|---|
| Service | GitHub, GitLab, Bitbucket Cloud or Gitea |
| Server address | Required for Gitea. For GitLab, only if self-hosted |
| Repository | `owner/repo` (GitLab also allows `group/subgroup/repo`) |
| Branch | The branch to deploy, usually `main` |
| Theme folder | Folder name inside `wp-content/themes` |
| Subfolder in repo | Leave empty if `style.css` is at the top of the repository |
| Atlassian email | Private Bitbucket repositories only |
| Access token | Private repositories only |
| GitLab signing token | GitLab only, recommended |

Changing the service or server address clears the saved tokens.

### Access tokens

| Service | Token and permission |
|---|---|
| GitHub | Fine-grained token with **Contents: Read-only** |
| GitLab | Access token with `read_api` |
| Bitbucket Cloud | Atlassian API token with `read:repository:bitbucket` |
| Gitea | Access token with repository read access |

Instead of saving the token in the database, you can add it to `wp-config.php`:

```php
define( 'GTD_TOKEN', 'your-token' );
```

This token is sent to whichever service is selected, so update it when you switch.

## Webhook

Copy the **URL** and **Secret** from the Git Deploy page. Save your settings first.

| Service | Where to add it | Settings |
|---|---|---|
| GitHub | Repository → Settings → Webhooks | Content type `application/json`, push event |
| GitLab | Project → Settings → Webhooks | Push events, plus a signing token or the secret token |
| Bitbucket Cloud | Repository settings → Webhooks | Repository push |
| Gitea | Repository → Settings → Webhooks → Gitea | Content type `application/json`, push event |

For a GitLab signing token, generate it in GitLab and save it in the plugin.

## Deploying

```bash
git add .
git commit -m "Change header"
git push
```

A commit alone does nothing until you push. Use **Deploy now** to deploy without a push.

## Backup and restore

The previous version of the theme is kept in `wp-content/gtd-backups/THEME-FOLDER`. Only one version is kept.

To restore it, delete the theme folder in `wp-content/themes` and move the backup there.

## Warnings

- Each deploy replaces the whole theme folder. Changes made on the server are lost.
- The plugin checks for a `style.css` with a `Theme Name:` header. It does not check your PHP for errors, so test on a staging site first.

## Troubleshooting

| Problem | What to check |
|---|---|
| `401` in the webhook log | The secret or GitLab signing token does not match. For signing tokens, also check the server clock |
| Download failed: `HTTP 401`, `403` or `404` | Repository, branch and token permission |
| WordPress cannot write files directly | File ownership in `wp-content` |
| No `style.css` found | The **Subfolder in repo** setting |
| Push ignored | Repository and branch match the settings |
| Webhook timed out | Check the status on the Git Deploy page; the deploy may still have finished |

## Limitations

- Deploys themes only, not plugins.
- Bitbucket Server / Data Center is not supported.

## License

Copyright (C) 2026 Aditha.

GPL v2 or later. See [LICENSE](LICENSE).
