=== Git Theme Deploy ===
Tags: git, deploy, github, gitlab, theme
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.2.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Update your theme automatically when you push to GitHub, GitLab, Bitbucket Cloud or Gitea.

== Description ==

Git Theme Deploy updates a WordPress theme from a Git repository. Push to your chosen branch, the Git service sends a webhook to your site, and the plugin downloads the branch and replaces the theme folder.

* Works with GitHub, GitLab, Bitbucket Cloud and Gitea
* Supports public and private repositories
* Checks every webhook against a secret or signing token
* Keeps one backup of the previous theme version
* Includes a "Deploy now" button

The plugin deploys themes only, not plugins. Bitbucket Server / Data Center is not supported.

== External services ==

To download your theme, the plugin contacts only the service you select: GitHub (api.github.com), GitLab (gitlab.com or your own server), Bitbucket Cloud (bitbucket.org) or your Gitea server. On each deploy it sends the repository name, the branch and, if you saved them, your access token and (Bitbucket) Atlassian email.

* GitHub: [terms](https://docs.github.com/en/site-policy/github-terms/github-terms-of-service), [privacy](https://docs.github.com/en/site-policy/privacy-policies/github-general-privacy-statement)
* GitLab: [terms](https://about.gitlab.com/terms/), [privacy](https://about.gitlab.com/privacy/)
* Bitbucket: [terms](https://www.atlassian.com/legal/atlassian-customer-agreement), [privacy](https://www.atlassian.com/legal/privacy-policy)
* Gitea: the terms of whoever runs your server

== Installation ==

1. Go to Plugins > Add New > Upload Plugin, upload the zip and activate it.
2. Open Git Deploy in the admin sidebar.
3. Select your service, enter the repository, branch and theme folder, then save.
4. Add the webhook in your repository using the URL and secret shown on the page.
5. Click "Deploy now" to test.

== Frequently Asked Questions ==

= Will changes made on the server be kept? =

No. Each deploy replaces the whole theme folder.

= Where is the backup? =

In wp-content/gtd-backups, in a folder named after your theme.

= Does it work on localhost? =

Webhooks cannot reach localhost, but "Deploy now" works.

= Which token permission do I need? =

GitHub: Contents read-only. GitLab: read_api. Bitbucket: an API token with read:repository:bitbucket. Gitea: repository read access.

== Changelog ==

= 1.2.1 =
* Moved theme backups out of wp-content/upgrade, which WordPress empties during updates.
* Added readme files and licence.

= 1.2.0 =
* Added GitLab, Bitbucket Cloud and Gitea.

= 1.1.0 =
* Added a sidebar menu.

= 1.0.0 =
* First release, with GitHub support.
