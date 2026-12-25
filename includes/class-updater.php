<?php
/**
 * Updates for this plugin from its GitHub releases (until it is on wordpress.org, which updates plugins itself).
 * This plugin's own copy: it answers for this plugin only and shares nothing with any other plugin.
 *
 * The main file declares `Update URI: https://github.com/webpresencecare/<slug>`. WordPress then asks the
 * `update_plugins_github.com` filter about it, and never sends it to wordpress.org. This class answers from the latest
 * GitHub release of that public repository, and only when the release is usable:
 *
 * - not a draft or prerelease, tag `vX.Y.Z`;
 * - an asset named `<slug>.zip` in state `uploaded`, with the sha256 `digest` GitHub publishes for it;
 * - asset addresses inside the same repository.
 *
 * A release may start its notes with the lines `Requires at least: X.Y` and `Requires PHP: X.Y` (the release workflow
 * writes them from the plugin's headers). They go into the update offer as `requires` and `requires_php`, the fields
 * WordPress itself reads to refuse an update the site cannot run. Nothing else of the notes is trusted. WordPress
 * checks them on some update paths only (automatic updates look at the PHP version alone, the update link without
 * JavaScript at neither), so the download is refused here as well when the site is older than the release needs, and
 * no automatic update is started for such a release (`auto_update_plugin`).
 *
 * Before WordPress unpacks anything (`upgrader_pre_download`), the package is downloaded here, its size and sha256 are
 * compared with the release, and every file in the zip must sit in a `<slug>/` folder. Anything else stops the update.
 *
 * Requests: GitHub's API and its download host only, the plugin's name as User-Agent, no site data. Results are cached
 * 12 hours (1 hour when nothing usable was found). A plugin folder that is a git working copy (has a `.git` folder) is
 * never checked or updated: an update would replace the code being worked on. Filter: `flotille_manifest_update_checks`.
 *
 * @package Flotille\Manifest
 */

declare( strict_types=1 );

namespace Flotille\Manifest;

use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * This plugin's update channel.
 *
 * @phpstan-type Release array{status: string, code: int, checked: int, version: string, tag: string, package: string, digest: string, size: int, notes: string, requires: string, requires_php: string}
 */
final class Updater {

	/** GitHub owner of the repository. */
	public const OWNER = 'webpresencecare';

	/** Site transient holding the cached release. */
	public const CACHE = 'flotille_manifest_release';

	/** Hosts GitHub redirects release downloads to. */
	private const DOWNLOAD_HOSTS = array(
		'objects.githubusercontent.com',
		'release-assets.githubusercontent.com',
		'github-releases.githubusercontent.com',
	);

	/**
	 * Adds the hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_filter( 'update_plugins_github.com', array( __CLASS__, 'filter_update' ), 10, 3 );
		add_filter( 'upgrader_pre_download', array( __CLASS__, 'pre_download' ), 10, 4 );
		add_filter( 'auto_update_plugin', array( __CLASS__, 'filter_auto_update' ), 10, 2 );
		add_filter( 'plugins_api', array( __CLASS__, 'plugin_information' ), 10, 3 );
	}

	/**
	 * The plugin's file, relative to the plugins folder (`<slug>/<slug>.php`).
	 *
	 * @return string
	 */
	public static function plugin_file(): string {
		return plugin_basename( FLOTILLE_MANIFEST_FILE );
	}

	/**
	 * The plugin's folder name, which is also its repository's name.
	 *
	 * @return string
	 */
	public static function slug(): string {
		return dirname( self::plugin_file() );
	}

	/**
	 * The repository address (the plugin's Update URI).
	 *
	 * @return string
	 */
	public static function repository_url(): string {
		return 'https://github.com/' . self::OWNER . '/' . self::slug();
	}

	/**
	 * Whether this site checks GitHub for this plugin.
	 *
	 * @return bool
	 */
	public static function checks_enabled(): bool {
		$enabled = ! is_dir( FLOTILLE_MANIFEST_DIR . '/.git' );

		/**
		 * Filters whether the plugin is checked for updates on GitHub.
		 *
		 * @param bool $enabled False when the plugin folder is a git working copy, true otherwise.
		 */
		return (bool) apply_filters( 'flotille_manifest_update_checks', $enabled );
	}

	/**
	 * Answers WordPress's update check (`update_plugins_github.com`) for this plugin only.
	 *
	 * @param mixed $update      The update data so far (false when none).
	 * @param mixed $plugin_data Plugin headers.
	 * @param mixed $plugin_file Plugin file, relative to the plugins folder.
	 * @return mixed
	 */
	public static function filter_update( $update, $plugin_data, $plugin_file ) {
		if ( self::plugin_file() !== $plugin_file || ! is_array( $plugin_data ) || ( $plugin_data['UpdateURI'] ?? '' ) !== self::repository_url() || ! self::checks_enabled() ) {
			return $update;
		}
		$release = self::release();
		if ( 'ok' !== $release['status'] ) {
			return $update;
		}
		return array(
			'id'           => self::repository_url(),
			'slug'         => self::slug(),
			'version'      => $release['version'],
			'url'          => self::repository_url(),
			'package'      => $release['package'],
			// Where WordPress checks these, it refuses the update by itself; empty means no minimum.
			'requires'     => $release['requires'],
			'requires_php' => $release['requires_php'],
		);
	}

	/**
	 * Keeps WordPress from starting an automatic update of this plugin to a release the site cannot run
	 * (`auto_update_plugin`). WordPress looks at the PHP version alone before it starts one: for a release that needs a
	 * newer WordPress it would put the site in maintenance mode, have the download refused, and try again on every
	 * background run. Never switches automatic updates on, and never answers for another plugin.
	 *
	 * @param mixed $update Whether WordPress updates the item by itself (null when it only asks whether a filter decides).
	 * @param mixed $item   The update offer; `plugin` is the plugin's file.
	 * @return mixed False for a release this site cannot run, otherwise $update untouched.
	 */
	public static function filter_auto_update( $update, $item ) {
		// Null is WordPress asking whether code forces the setting (Plugins screen, Site Health): no answer there, so
		// the owner's own switch stays in sight. The automatic updater itself always asks with true or false.
		if ( null === $update || ! is_object( $item ) || ! isset( $item->plugin ) || self::plugin_file() !== $item->plugin ) {
			return $update;
		}
		$requires     = isset( $item->requires ) && is_string( $item->requires ) ? $item->requires : '';
		$requires_php = isset( $item->requires_php ) && is_string( $item->requires_php ) ? $item->requires_php : '';
		if ( ( '' !== $requires && ! is_wp_version_compatible( $requires ) ) || ( '' !== $requires_php && ! is_php_version_compatible( $requires_php ) ) ) {
			return false;
		}
		return $update;
	}

	/**
	 * The latest usable release, from the cache unless forced.
	 *
	 * @param bool $force Skip the cache.
	 * @return array<string, int|string>
	 * @phpstan-return Release
	 */
	public static function release( bool $force = false ): array {
		if ( ! $force ) {
			$cached = get_site_transient( self::CACHE );
			if ( is_array( $cached ) && isset( $cached['status'] ) ) {
				return self::normalize( $cached );
			}
		}
		$release = self::fetch();
		set_site_transient( self::CACHE, $release, 'ok' === $release['status'] ? 12 * HOUR_IN_SECONDS : HOUR_IN_SECONDS );
		return $release;
	}

	/**
	 * Asks GitHub for the latest release.
	 *
	 * @return array<string, int|string>
	 * @phpstan-return Release
	 */
	private static function fetch(): array {
		$result   = self::empty_release( 'error' );
		$response = wp_safe_remote_get(
			'https://api.github.com/repos/' . self::OWNER . '/' . self::slug() . '/releases/latest',
			array(
				'timeout'     => 10,
				'redirection' => 0,
				'user-agent'  => 'Flotille Manifest',
				'headers'     => array( 'Accept' => 'application/vnd.github+json' ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return $result;
		}
		$code           = (int) wp_remote_retrieve_response_code( $response );
		$result['code'] = $code;
		if ( 404 === $code ) {
			// No published release yet, or the repository cannot be read.
			$result['status'] = 'none';
			return $result;
		}
		$data = 200 === $code ? json_decode( wp_remote_retrieve_body( $response ), true ) : null;
		return is_array( $data ) ? self::parse_release( $data ) : $result;
	}

	/**
	 * Turns GitHub's release answer into a usable release, or says why it is not usable.
	 *
	 * @param array<string, mixed> $data Decoded answer of GET /repos/{owner}/{repo}/releases/latest.
	 * @return array<string, int|string>
	 * @phpstan-return Release
	 */
	public static function parse_release( array $data ): array {
		$result         = self::empty_release( 'invalid' );
		$result['code'] = 200;
		if ( ! empty( $data['draft'] ) || ! empty( $data['prerelease'] ) ) {
			return $result;
		}
		$tag = is_string( $data['tag_name'] ?? null ) ? $data['tag_name'] : '';
		if ( ! preg_match( '/^v(\d+\.\d+\.\d+)$/', $tag, $version ) ) {
			return $result;
		}
		$repository = self::OWNER . '/' . self::slug();
		foreach ( is_array( $data['assets'] ?? null ) ? $data['assets'] : array() as $asset ) {
			if ( ! is_array( $asset ) || ( $asset['name'] ?? '' ) !== self::slug() . '.zip' || 'uploaded' !== ( $asset['state'] ?? '' ) ) {
				continue;
			}
			$digest  = is_string( $asset['digest'] ?? null ) ? $asset['digest'] : '';
			$api_url = is_string( $asset['url'] ?? null ) ? $asset['url'] : '';
			$browser = is_string( $asset['browser_download_url'] ?? null ) ? $asset['browser_download_url'] : '';
			$size    = is_int( $asset['size'] ?? null ) ? $asset['size'] : 0;
			if (
				! preg_match( '/^sha256:([0-9a-f]{64})$/', $digest, $sha256 )
				|| ! preg_match( '#^https://api\.github\.com/repos/' . preg_quote( $repository, '#' ) . '/releases/assets/\d+$#', $api_url )
				|| ! str_starts_with( $browser, 'https://github.com/' . $repository . '/releases/download/' . $tag . '/' )
				|| $size <= 0
			) {
				continue;
			}
			$notes = is_string( $data['body'] ?? null ) ? $data['body'] : '';
			return array(
				'status'       => 'ok',
				'code'         => 200,
				'checked'      => time(),
				'version'      => $version[1],
				'tag'          => $tag,
				'package'      => $api_url,
				'digest'       => $sha256[1],
				'size'         => $size,
				'notes'        => mb_substr( $notes, 0, 20000 ),
				'requires'     => self::requirement( $notes, 'Requires at least' ),
				'requires_php' => self::requirement( $notes, 'Requires PHP' ),
			);
		}//end foreach
		return $result;
	}

	/**
	 * A minimum version written in the release notes, on a line of its own: `<label>: X.Y` or `<label>: X.Y.Z`.
	 *
	 * @param string $notes Release notes (plain text).
	 * @param string $label `Requires at least` or `Requires PHP`.
	 * @return string The version, or an empty string when the line is missing or is not a version.
	 */
	private static function requirement( string $notes, string $label ): string {
		return preg_match( '/^' . preg_quote( $label, '/' ) . ':\s*([0-9]+(?:\.[0-9]+){1,2})\s*$/m', $notes, $match ) ? $match[1] : '';
	}

	/**
	 * Downloads and verifies this plugin's package before WordPress unpacks it (`upgrader_pre_download`).
	 *
	 * @param mixed $reply      False, or what an earlier filter returned.
	 * @param mixed $package    The package address from the update data.
	 * @param mixed $upgrader   The upgrader (unused).
	 * @param mixed $hook_extra Extra arguments: `plugin` is the plugin being updated.
	 * @return mixed Path of the verified file, a WP_Error, or $reply untouched for other packages.
	 */
	public static function pre_download( $reply, $package, $upgrader = null, $hook_extra = array() ) {
		unset( $upgrader );
		$prefix = 'https://api.github.com/repos/' . self::OWNER . '/' . self::slug() . '/releases/assets/';
		if ( false !== $reply || ! is_string( $package ) || ! str_starts_with( $package, $prefix ) ) {
			return $reply;
		}
		if ( is_array( $hook_extra ) && isset( $hook_extra['plugin'] ) && self::plugin_file() !== $hook_extra['plugin'] ) {
			return new WP_Error( 'flotille_manifest_wrong_package', __( 'This update package belongs to another plugin. Update stopped.', 'flotille-manifest' ) );
		}
		$release = self::release();
		if ( 'ok' !== $release['status'] || $release['package'] !== $package ) {
			// The cache expired and a newer release replaced the one WordPress offered.
			$release = self::release( true );
		}
		if ( 'ok' !== $release['status'] || $release['package'] !== $package ) {
			return new WP_Error( 'flotille_manifest_unknown_package', __( 'This update package is not the latest release of the plugin. Check for updates again.', 'flotille-manifest' ) );
		}
		$refusal = self::requirements_refusal( $release );
		if ( null !== $refusal ) {
			return $refusal;
		}
		$file = self::fetch_asset( $release['package'] );
		if ( null === $file ) {
			return new WP_Error( 'flotille_manifest_download_failed', __( 'The update package could not be downloaded from GitHub.', 'flotille-manifest' ) );
		}
		$verified = self::verify_package( $file, $release );
		if ( is_wp_error( $verified ) ) {
			wp_delete_file( $file );
			return $verified;
		}
		return $file;
	}

	/**
	 * Refuses a release that needs a newer WordPress or PHP than the site has. WordPress checks this itself on some
	 * update paths only, so the download stops here on every path.
	 *
	 * @param array<string, int|string> $release The release.
	 * @phpstan-param Release $release
	 * @return WP_Error|null The refusal, or null when the site can run the release.
	 */
	private static function requirements_refusal( array $release ): ?WP_Error {
		if ( '' !== $release['requires'] && ! is_wp_version_compatible( $release['requires'] ) ) {
			return new WP_Error(
				'flotille_manifest_update_requirements',
				sprintf(
					/* translators: 1: plugin name, 2: WordPress version the new version needs, 3: WordPress version of the site. */
					__( '%1$s was not updated: the new version needs WordPress %2$s, and this site runs WordPress %3$s.', 'flotille-manifest' ),
					'Flotille Manifest',
					$release['requires'],
					wp_get_wp_version()
				)
			);
		}
		if ( '' !== $release['requires_php'] && ! is_php_version_compatible( $release['requires_php'] ) ) {
			return new WP_Error(
				'flotille_manifest_update_requirements',
				sprintf(
					/* translators: 1: plugin name, 2: PHP version the new version needs, 3: PHP version of the server. */
					__( '%1$s was not updated: the new version needs PHP %2$s, and this server runs PHP %3$s.', 'flotille-manifest' ),
					'Flotille Manifest',
					$release['requires_php'],
					PHP_VERSION
				)
			);
		}
		return null;
	}

	/**
	 * Downloads a release asset (its api.github.com address) to a temporary file, without checking it.
	 *
	 * @param string $api_url Asset address on api.github.com.
	 * @return string|null Path, or null when the download failed.
	 */
	private static function fetch_asset( string $api_url ): ?string {
		// The API answers with a redirect to a signed download address on one of GitHub's download hosts.
		$first = wp_safe_remote_get(
			$api_url,
			array(
				'timeout'     => 30,
				'redirection' => 0,
				'user-agent'  => 'Flotille Manifest',
				'headers'     => array( 'Accept' => 'application/octet-stream' ),
			)
		);
		if ( is_wp_error( $first ) || ! in_array( (int) wp_remote_retrieve_response_code( $first ), array( 301, 302, 303, 307, 308 ), true ) ) {
			return null;
		}
		$location = wp_remote_retrieve_header( $first, 'location' );
		$location = is_array( $location ) ? (string) reset( $location ) : (string) $location;
		$host     = strtolower( (string) wp_parse_url( $location, PHP_URL_HOST ) );
		if ( 'https' !== wp_parse_url( $location, PHP_URL_SCHEME ) || ! in_array( $host, self::DOWNLOAD_HOSTS, true ) ) {
			return null;
		}
		if ( ! function_exists( 'wp_tempnam' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$file   = wp_tempnam( self::slug() . '.zip' );
		$second = wp_safe_remote_get(
			$location,
			array(
				'timeout'     => 300,
				'redirection' => 0,
				'user-agent'  => 'Flotille Manifest',
				'stream'      => true,
				'filename'    => $file,
			)
		);
		if ( is_wp_error( $second ) || 200 !== (int) wp_remote_retrieve_response_code( $second ) ) {
			wp_delete_file( $file );
			return null;
		}
		return $file;
	}

	/**
	 * Checks a downloaded package against its release: size, sha256, and a `<slug>/` root folder.
	 *
	 * @param string                    $file    Path of the downloaded file.
	 * @param array<string, int|string> $release The release.
	 * @phpstan-param Release $release
	 * @return true|WP_Error
	 */
	public static function verify_package( string $file, array $release ) {
		if ( ! is_readable( $file ) || filesize( $file ) !== $release['size'] || ! hash_equals( $release['digest'], (string) hash_file( 'sha256', $file ) ) ) {
			return new WP_Error( 'flotille_manifest_checksum', __( 'The update package does not match its published checksum. Update stopped.', 'flotille-manifest' ) );
		}
		if ( ! self::zip_has_root( $file ) ) {
			return new WP_Error( 'flotille_manifest_layout', __( 'The update package does not have the expected folder. Update stopped.', 'flotille-manifest' ) );
		}
		return true;
	}

	/**
	 * Whether every entry of a zip sits inside `<slug>/`.
	 *
	 * @param string $file Zip file path.
	 * @return bool
	 */
	public static function zip_has_root( string $file ): bool {
		if ( ! class_exists( 'ZipArchive' ) ) {
			// The checksum already proved the file is the published one.
			return true;
		}
		$zip = new \ZipArchive();
		if ( true !== $zip->open( $file ) ) {
			return false;
		}
		$count = $zip->count();
		$valid = $count > 0;
		for ( $i = 0; $valid && $i < $count; $i++ ) {
			$name  = (string) $zip->getNameIndex( $i );
			$valid = str_starts_with( $name, self::slug() . '/' ) && ! str_contains( $name, '..' ) && ! str_contains( $name, '\\' );
		}
		$zip->close();
		return $valid;
	}

	/**
	 * Plugin details for the "View details" window, so it never asks wordpress.org about this plugin.
	 *
	 * @param mixed $result Result so far.
	 * @param mixed $action The plugins_api action.
	 * @param mixed $args   Request arguments.
	 * @return mixed
	 */
	public static function plugin_information( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || ! is_object( $args ) || ! isset( $args->slug ) || self::slug() !== $args->slug ) {
			return $result;
		}
		if ( ! function_exists( 'get_plugin_data' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$headers = get_plugin_data( FLOTILLE_MANIFEST_FILE, false, false );
		$release = self::checks_enabled() ? self::release() : self::empty_release( 'none' );
		return (object) array(
			'name'          => $headers['Name'],
			'slug'          => self::slug(),
			'version'       => 'ok' === $release['status'] ? $release['version'] : $headers['Version'],
			'author'        => esc_html( $headers['AuthorName'] ),
			'homepage'      => self::repository_url(),
			'requires'      => '' !== $release['requires'] ? $release['requires'] : $headers['RequiresWP'],
			'requires_php'  => '' !== $release['requires_php'] ? $release['requires_php'] : $headers['RequiresPHP'],
			'download_link' => 'ok' === $release['status'] ? $release['package'] : '',
			'external'      => true,
			'sections'      => array(
				'description' => '<p>' . esc_html( $headers['Description'] ) . '</p>',
				'changelog'   => '' !== $release['notes'] ? '<pre>' . esc_html( $release['notes'] ) . '</pre>' : '',
			),
		);
	}

	/**
	 * A release with no data.
	 *
	 * @param string $status Status.
	 * @return array<string, int|string>
	 * @phpstan-return Release
	 */
	private static function empty_release( string $status ): array {
		return array(
			'status'       => $status,
			'code'         => 0,
			'checked'      => time(),
			'version'      => '',
			'tag'          => '',
			'package'      => '',
			'digest'       => '',
			'size'         => 0,
			'notes'        => '',
			'requires'     => '',
			'requires_php' => '',
		);
	}

	/**
	 * A cached release with every key and type in place.
	 *
	 * @param array<mixed> $cached Cached value.
	 * @return array<string, int|string>
	 * @phpstan-return Release
	 */
	private static function normalize( array $cached ): array {
		$release = self::empty_release( 'error' );
		foreach ( $release as $key => $default ) {
			if ( isset( $cached[ $key ] ) && is_scalar( $cached[ $key ] ) ) {
				$release[ $key ] = is_int( $default ) ? (int) $cached[ $key ] : (string) $cached[ $key ];
			}
		}
		return $release;
	}
}
