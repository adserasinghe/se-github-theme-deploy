<?php
/**
 * Plugin Name: Git Theme Deploy
 * Description: Updates a theme automatically when you push to GitHub, GitLab, Bitbucket Cloud or Gitea.
 * Version: 1.2.1
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author: Aditha
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class GitHub_Theme_Deploy {

	const OPTION = 'gtd_settings';
	const STATUS = 'gtd_status';
	const LOCK   = 'gtd_lock';

	const PROVIDERS = array(
		'github'    => 'GitHub',
		'gitlab'    => 'GitLab',
		'bitbucket' => 'Bitbucket Cloud',
		'gitea'     => 'Gitea',
	);

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_route' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_gtd_save', array( __CLASS__, 'save' ) );
		add_action( 'admin_post_gtd_deploy', array( __CLASS__, 'manual_deploy' ) );
	}

	private static function settings() {
		$s = wp_parse_args(
			get_option( self::OPTION, array() ),
			array( 'provider' => 'github', 'host' => '', 'repo' => '', 'branch' => 'main', 'theme' => '', 'subdir' => '', 'user' => '', 'token' => '', 'signing' => '', 'secret' => '' )
		);
		if ( '' === $s['secret'] ) {
			$s['secret'] = wp_generate_password( 40, false );
			update_option( self::OPTION, $s, false );
		}
		return $s;
	}

	/* ---------- Webhook ---------- */

	public static function register_route() {
		register_rest_route(
			'gtd/v1',
			'/deploy',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'webhook' ),
				'permission_callback' => array( __CLASS__, 'verify_signature' ),
			)
		);
	}

	public static function verify_signature( WP_REST_Request $request ) {
		$s    = self::settings();
		$body = $request->get_body();
		$hmac = hash_hmac( 'sha256', $body, $s['secret'] );

		switch ( $s['provider'] ) {
			case 'gitlab':
				if ( '' !== $s['signing'] ) {
					return self::verify_gitlab_signature( $request, $s['signing'] );
				}
				return hash_equals( $s['secret'], (string) $request->get_header( 'x_gitlab_token' ) );
			case 'gitea':
				return hash_equals( $hmac, (string) $request->get_header( 'x_gitea_signature' ) );
			case 'bitbucket':
				return hash_equals( "sha256=$hmac", (string) $request->get_header( 'x_hub_signature' ) );
			default:
				return hash_equals( "sha256=$hmac", (string) $request->get_header( 'x_hub_signature_256' ) );
		}
	}

	private static function verify_gitlab_signature( WP_REST_Request $request, $token ) {
		$id   = (string) $request->get_header( 'webhook_id' );
		$time = (string) $request->get_header( 'webhook_timestamp' );
		if ( '' === $id || abs( time() - (int) $time ) > 5 * MINUTE_IN_SECONDS ) {
			return false;
		}
		$key      = base64_decode( preg_replace( '/^whsec_/', '', $token ) );
		$expected = 'v1,' . base64_encode( hash_hmac( 'sha256', "$id.$time." . $request->get_body(), $key, true ) );
		foreach ( explode( ' ', (string) $request->get_header( 'webhook_signature' ) ) as $signature ) {
			if ( hash_equals( $expected, $signature ) ) {
				return true;
			}
		}
		return false;
	}

	/** Returns true if this request is a push to the configured repo and branch. */
	private static function is_wanted_push( WP_REST_Request $request, array $s ) {
		$headers = array(
			'github'    => array( 'x_github_event', 'push' ),
			'gitlab'    => array( 'x_gitlab_event', 'Push Hook' ),
			'bitbucket' => array( 'x_event_key', 'repo:push' ),
			'gitea'     => array( 'x_gitea_event', 'push' ),
		);
		list( $header, $expected ) = $headers[ $s['provider'] ];
		if ( $request->get_header( $header ) !== $expected ) {
			return false;
		}

		// GitHub and Gitea can also send a form field called "payload".
		$data = $request->get_json_params();
		if ( empty( $data ) ) {
			$data = json_decode( (string) $request->get_param( 'payload' ), true );
		}

		$repo = 'gitlab' === $s['provider']
			? ( $data['project']['path_with_namespace'] ?? '' )
			: ( $data['repository']['full_name'] ?? '' );
		if ( 0 !== strcasecmp( $repo, $s['repo'] ) ) {
			return false;
		}

		if ( 'bitbucket' === $s['provider'] ) {
			foreach ( $data['push']['changes'] ?? array() as $change ) {
				if ( 'branch' === ( $change['new']['type'] ?? '' ) && $s['branch'] === $change['new']['name'] ) {
					return true;
				}
			}
			return false;
		}
		return ( $data['ref'] ?? '' ) === 'refs/heads/' . $s['branch'];
	}

	public static function webhook( WP_REST_Request $request ) {
		if ( ! self::is_wanted_push( $request, self::settings() ) ) {
			return array( 'message' => 'Ignored: not a push to the configured repository and branch.' );
		}

		ignore_user_abort( true );
		$result = self::deploy();
		if ( is_wp_error( $result ) ) {
			return new WP_Error( $result->get_error_code(), $result->get_error_message(), array( 'status' => 500 ) );
		}
		return array( 'message' => $result );
	}

	/* ---------- Deploy ---------- */

	public static function deploy() {
		if ( get_transient( self::LOCK ) ) {
			return new WP_Error( 'gtd_busy', 'A deploy is already running. Redeliver in a minute.' );
		}
		set_transient( self::LOCK, 1, 5 * MINUTE_IN_SECONDS );

		$result = self::run_deploy();

		delete_transient( self::LOCK );
		update_option(
			self::STATUS,
			array(
				'time'    => current_time( 'mysql' ),
				'ok'      => ! is_wp_error( $result ),
				'message' => is_wp_error( $result ) ? $result->get_error_message() : $result,
			),
			false
		);
		return $result;
	}

	/** Zip URL and auth headers for the chosen service. */
	private static function archive_request( array $s, $token ) {
		$branch  = str_replace( '%2F', '/', rawurlencode( $s['branch'] ) );
		$headers = array();

		switch ( $s['provider'] ) {
			case 'gitlab':
				$host = $s['host'] ?: 'https://gitlab.com';
				$url  = "$host/api/v4/projects/" . rawurlencode( $s['repo'] ) . '/repository/archive.zip?sha=' . rawurlencode( $s['branch'] );
				if ( $token ) {
					$headers['PRIVATE-TOKEN'] = $token;
				}
				break;
			case 'bitbucket':
				$url = "https://bitbucket.org/{$s['repo']}/get/{$branch}.zip";
				if ( $token ) {
					$headers['Authorization'] = 'Basic ' . base64_encode( $s['user'] . ':' . $token );
				}
				break;
			case 'gitea':
				$url = "{$s['host']}/api/v1/repos/{$s['repo']}/archive/{$branch}.zip";
				if ( $token ) {
					$headers['Authorization'] = "token $token";
				}
				break;
			default:
				$url     = "https://api.github.com/repos/{$s['repo']}/zipball/{$branch}";
				$headers = array( 'Accept' => 'application/vnd.github+json' );
				if ( $token ) {
					$headers['Authorization'] = "Bearer $token";
				}
		}
		return array( $url, $headers );
	}

	private static function run_deploy() {
		require_once ABSPATH . 'wp-admin/includes/file.php';

		$s     = self::settings();
		$token = defined( 'GTD_TOKEN' ) ? GTD_TOKEN : $s['token'];

		if ( '' === $s['repo'] || '' === $s['theme'] ) {
			return new WP_Error( 'gtd_config', 'Set the repository and theme folder first.' );
		}
		if ( 'gitea' === $s['provider'] && '' === $s['host'] ) {
			return new WP_Error( 'gtd_config', 'Enter your Gitea server address.' );
		}
		if ( 'direct' !== get_filesystem_method() || ! WP_Filesystem() ) {
			return new WP_Error( 'gtd_fs', 'WordPress cannot write files directly. Check file ownership on the server.' );
		}
		global $wp_filesystem;

		// 1. Download the branch as a zip.
		$zip = wp_tempnam( 'gtd.zip' );
		list( $url, $headers ) = self::archive_request( $s, $token );
		$response = wp_remote_get(
			$url,
			array( 'headers' => $headers, 'timeout' => 60, 'stream' => true, 'filename' => $zip )
		);
		$code = wp_remote_retrieve_response_code( $response );
		if ( is_wp_error( $response ) || 200 !== $code ) {
			wp_delete_file( $zip );
			$why = is_wp_error( $response ) ? $response->get_error_message() : "HTTP $code (check repo, branch and token)";
			return new WP_Error( 'gtd_download', "Download failed: $why" );
		}

		// 2. Unzip into a temporary folder.
		$work     = WP_CONTENT_DIR . '/upgrade/gtd-' . wp_generate_password( 8, false );
		wp_mkdir_p( $work );
		$unzipped = unzip_file( $zip, $work );
		wp_delete_file( $zip );
		if ( is_wp_error( $unzipped ) ) {
			$wp_filesystem->delete( $work, true );
			return $unzipped;
		}

		// Each service wraps everything in one top-level folder.
		$roots  = glob( $work . '/*', GLOB_ONLYDIR );
		$source = $roots ? $roots[0] : '';
		if ( $source && '' !== $s['subdir'] ) {
			$source .= '/' . $s['subdir'];
		}

		// 3. Refuse anything that is not a theme, so the live site stays safe.
		$style = $source . '/style.css';
		if ( ! $source || ! is_file( $style ) || false === stripos( file_get_contents( $style, false, null, 0, 8192 ), 'Theme Name:' ) ) {
			$wp_filesystem->delete( $work, true );
			return new WP_Error( 'gtd_invalid', 'No style.css with a "Theme Name:" header found. Check the subfolder setting.' );
		}

		// 4. Swap folders, keeping one backup of the previous version.
		$target = get_theme_root() . '/' . $s['theme'];
		// Not in wp-content/upgrade: WordPress empties that folder on every update.
		$backups = WP_CONTENT_DIR . '/gtd-backups';
		wp_mkdir_p( $backups );
		if ( ! is_file( "$backups/index.php" ) ) {
			$wp_filesystem->put_contents( "$backups/index.php", "<?php // Silence is golden.\n" );
		}
		$backup = "$backups/{$s['theme']}";
		$wp_filesystem->delete( $backup, true );

		if ( is_dir( $target ) && ! @rename( $target, $backup ) ) {
			$wp_filesystem->delete( $work, true );
			return new WP_Error( 'gtd_swap', 'Could not move the current theme. Check file permissions.' );
		}
		if ( ! @rename( $source, $target ) ) {
			if ( is_dir( $backup ) ) {
				rename( $backup, $target );
			}
			$wp_filesystem->delete( $work, true );
			return new WP_Error( 'gtd_swap', 'Could not install the new version. The old theme was restored.' );
		}

		$wp_filesystem->delete( $work, true );
		wp_clean_themes_cache();
		if ( function_exists( 'opcache_reset' ) ) {
			@opcache_reset();
		}
		return "Theme '{$s['theme']}' updated from {$s['repo']} ({$s['branch']}).";
	}

	/* ---------- Admin ---------- */

	public static function menu() {
		add_menu_page( 'Git Deploy', 'Git Deploy', 'update_themes', 'gtd', array( __CLASS__, 'page' ), 'dashicons-cloud-upload', 61 );
	}

	private static function guard( $action ) {
		if ( ! current_user_can( 'update_themes' ) ) {
			wp_die( 'Not allowed.' );
		}
		check_admin_referer( $action );
	}

	private static function back() {
		wp_safe_redirect( admin_url( 'admin.php?page=gtd' ) );
		exit;
	}

	public static function save() {
		self::guard( 'gtd_save' );
		$s  = self::settings();
		$in = wp_unslash( $_POST );

		$provider = sanitize_key( $in['provider'] ?? '' );
		$provider = isset( self::PROVIDERS[ $provider ] ) ? $provider : 'github';
		$host     = in_array( $provider, array( 'gitlab', 'gitea' ), true )
			? untrailingslashit( esc_url_raw( trim( $in['host'] ?? '' ), array( 'https', 'http' ) ) )
			: '';

		// Never send a saved credential to a different service or server.
		if ( $provider !== $s['provider'] || $host !== $s['host'] ) {
			$s['token']   = '';
			$s['signing'] = '';
		}
		$s['provider'] = $provider;
		$s['host']     = $host;
		$s['user']     = sanitize_text_field( $in['user'] ?? '' );

		$repo = trim( sanitize_text_field( $in['repo'] ?? '' ) );
		if ( '' !== $host && 0 === stripos( $repo, "$host/" ) ) {
			$repo = substr( $repo, strlen( $host ) );
		}
		$repo    = preg_replace( '~^https?://[^/]+|\.git$~', '', $repo );
		$repo    = trim( $repo, '/' );
		$pattern = 'gitlab' === $provider ? '~^[\w.-]+(/[\w.-]+)+$~' : '~^[\w.-]+/[\w.-]+$~';

		$s['repo']   = preg_match( $pattern, $repo ) ? $repo : '';
		$s['branch'] = sanitize_text_field( $in['branch'] ?? '' ) ?: 'main';
		$s['theme']  = sanitize_file_name( $in['theme'] ?? '' );
		$subdir      = trim( sanitize_text_field( $in['subdir'] ?? '' ), '/' );
		$s['subdir'] = false === strpos( $subdir, '..' ) ? $subdir : '';
		if ( ! empty( $in['token'] ) ) {
			$s['token'] = sanitize_text_field( $in['token'] );
		}
		if ( 'gitlab' === $provider && ! empty( $in['signing'] ) ) {
			$s['signing'] = sanitize_text_field( $in['signing'] );
		}
		update_option( self::OPTION, $s, false );
		self::back();
	}

	public static function manual_deploy() {
		self::guard( 'gtd_deploy' );
		self::deploy();
		self::back();
	}

	private static function field( $name, $label, $value, $help, $type = 'text' ) {
		printf(
			'<tr><th><label for="%1$s">%2$s</label></th><td><input type="%5$s" class="regular-text" id="%1$s" name="%1$s" value="%3$s" autocomplete="off"><p class="description">%4$s</p></td></tr>',
			esc_attr( $name ),
			esc_html( $label ),
			esc_attr( $value ),
			esc_html( $help ),
			esc_attr( $type )
		);
	}

	public static function page() {
		if ( ! current_user_can( 'update_themes' ) ) {
			return;
		}
		$s      = self::settings();
		$status = get_option( self::STATUS );
		$action = esc_url( admin_url( 'admin-post.php' ) );

		echo '<div class="wrap"><h1>Git Theme Deploy</h1>';
		if ( $status ) {
			printf(
				'<div class="notice notice-%s"><p><strong>%s</strong> — %s</p></div>',
				$status['ok'] ? 'success' : 'error',
				esc_html( $status['time'] ),
				esc_html( $status['message'] )
			);
		}

		echo "<form method='post' action='$action'><input type='hidden' name='action' value='gtd_save'>";
		wp_nonce_field( 'gtd_save' );
		echo '<table class="form-table">';
		echo '<tr><th><label for="provider">Service</label></th><td><select id="provider" name="provider">';
		foreach ( self::PROVIDERS as $key => $label ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $key ), selected( $s['provider'], $key, false ), esc_html( $label ) );
		}
		echo '</select><p class="description">Save after changing this to see the matching webhook steps.</p></td></tr>';
		self::field( 'host', 'Server address', $s['host'], 'Gitea: required. GitLab: only if self-hosted. Example: https://git.example.com', 'url' );
		self::field( 'repo', 'Repository', $s['repo'], 'owner/repo (GitLab also allows group/subgroup/repo)' );
		self::field( 'branch', 'Branch', $s['branch'], 'Usually main' );
		self::field( 'theme', 'Theme folder', $s['theme'], 'Folder name inside wp-content/themes' );
		self::field( 'subdir', 'Subfolder in repo', $s['subdir'], 'Leave empty if style.css is at the top of the repo' );
		self::field( 'user', 'Atlassian email', $s['user'], 'Bitbucket private repos only' );
		self::field( 'token', 'Access token', '', $s['token'] ? 'Saved. Leave empty to keep it.' : 'Only needed for private repos', 'password' );
		self::field( 'signing', 'GitLab signing token', '', $s['signing'] ? 'Saved. Leave empty to keep it.' : 'GitLab only, recommended. Starts with whsec_', 'password' );
		echo '</table>';
		submit_button( 'Save settings' );

		$steps = array(
			'github'    => 'Repository → Settings → Webhooks. Content type: application/json. Event: push. Paste the secret below.',
			'gitlab'    => 'Project → Settings → Webhooks. Trigger: Push events. Generate a signing token and save it above, or paste the secret below as the secret token.',
			'bitbucket' => 'Repository settings → Webhooks. Trigger: Repository push. Paste the secret below.',
			'gitea'     => 'Repository → Settings → Webhooks → Gitea. Content type: application/json. Event: push. Paste the secret below.',
		);
		echo '</form><h2>' . esc_html( self::PROVIDERS[ $s['provider'] ] ) . ' webhook</h2>';
		echo '<p>' . esc_html( $steps[ $s['provider'] ] ) . '</p>';
		echo '<p>URL: <code>' . esc_html( rest_url( 'gtd/v1/deploy' ) ) . '</code></p>';
		echo '<p>Secret: <code>' . esc_html( $s['secret'] ) . '</code></p>';

		echo "<form method='post' action='$action'><input type='hidden' name='action' value='gtd_deploy'>";
		wp_nonce_field( 'gtd_deploy' );
		submit_button( 'Deploy now', 'secondary' );
		echo '</form></div>';
	}
}

GitHub_Theme_Deploy::init();
