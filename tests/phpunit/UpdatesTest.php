<?php
/**
 * Updates from GitHub (this plugin's own updater): only its own release, checked; never a git working copy.
 *
 * @package Flotille\Manifest
 */

use Flotille\Manifest\Updater;

/**
 * @covers \Flotille\Manifest\Updater
 */
class UpdatesTest extends Manifest_TestCase {

	/**
	 * A release as GitHub's API returns it.
	 *
	 * @param array<string, mixed> $changes Fields to change.
	 * @return array<string, mixed>
	 */
	private function release( array $changes = array() ): array {
		$slug = Updater::slug();
		$repo = Updater::OWNER . '/' . $slug;
		return array_merge(
			array(
				'tag_name'   => 'v9.8.7',
				'draft'      => false,
				'prerelease' => false,
				'body'       => 'Notes',
				'assets'     => array(
					array(
						'name'                 => $slug . '.zip',
						'state'                => 'uploaded',
						'size'                 => 1234,
						'digest'               => 'sha256:' . str_repeat( 'a', 64 ),
						'url'                  => 'https://api.github.com/repos/' . $repo . '/releases/assets/42',
						'browser_download_url' => 'https://github.com/' . $repo . '/releases/download/v9.8.7/' . $slug . '.zip',
					),
				),
			),
			$changes
		);
	}

	public function set_up(): void {
		parent::set_up();
		delete_site_transient( Updater::CACHE );
	}

	public function test_parses_a_usable_release_and_refuses_others(): void {
		$ok = Updater::parse_release( $this->release() );
		$this->assertSame( 'ok', $ok['status'] );
		$this->assertSame( '9.8.7', $ok['version'] );
		$this->assertSame( str_repeat( 'a', 64 ), $ok['digest'] );
		$this->assertSame( 'invalid', Updater::parse_release( $this->release( array( 'prerelease' => true ) ) )['status'] );
		$this->assertSame( 'invalid', Updater::parse_release( $this->release( array( 'tag_name' => 'latest' ) ) )['status'] );
		$other                     = $this->release();
		$other['assets'][0]['url'] = 'https://api.github.com/repos/someone/else/releases/assets/42';
		$this->assertSame( 'invalid', Updater::parse_release( $other )['status'], 'Assets must be in the same repository.' );
	}

	public function test_offers_its_own_update_only(): void {
		add_filter( 'flotille_manifest_update_checks', '__return_true' );
		$asked = array();
		add_filter(
			'pre_http_request',
			function ( $reply, $args, $url ) use ( &$asked ) {
				$asked[] = $url;
				return array(
					'headers'  => array(),
					'body'     => (string) wp_json_encode( $this->release() ),
					'response' => array(
						'code'    => 200,
						'message' => 'OK',
					),
					'cookies'  => array(),
				);
			},
			10,
			3
		);
		$headers = array( 'UpdateURI' => Updater::repository_url() );
		$update  = Updater::filter_update( false, $headers, Updater::plugin_file() );
		$this->assertIsArray( $update );
		$this->assertSame( '9.8.7', $update['version'] );
		$this->assertSame( array( 'https://api.github.com/repos/' . Updater::OWNER . '/' . Updater::slug() . '/releases/latest' ), $asked );

		$this->assertFalse( Updater::filter_update( false, array( 'UpdateURI' => 'https://github.com/webpresencecare/other' ), 'other/other.php' ), 'Another plugin: not its business.' );
		$this->assertFalse( Updater::filter_update( false, array( 'UpdateURI' => 'https://github.com/someone/else' ), Updater::plugin_file() ) );
	}

	/**
	 * Answers every HTTP request with a release, and switches the update checks on.
	 *
	 * @param string $body The release notes.
	 */
	private function serve_release( string $body ): void {
		add_filter( 'flotille_manifest_update_checks', '__return_true' );
		add_filter(
			'pre_http_request',
			function () use ( $body ) {
				return array(
					'headers'  => array(),
					'body'     => (string) wp_json_encode( $this->release( array( 'body' => $body ) ) ),
					'response' => array(
						'code'    => 200,
						'message' => 'OK',
					),
					'cookies'  => array(),
				);
			}
		);
	}

	/**
	 * The update offer WordPress gets for this plugin.
	 *
	 * @return mixed
	 */
	private function offer() {
		return Updater::filter_update( false, array( 'UpdateURI' => Updater::repository_url() ), Updater::plugin_file() );
	}

	public function test_offer_carries_the_minimum_versions_of_the_release(): void {
		$this->serve_release( "Requires at least: 9.1\r\nRequires PHP: 9.5.2\r\n\r\n## What's Changed\r\n* Something" );
		$offer = $this->offer();
		$this->assertIsArray( $offer );
		$this->assertSame( '9.1', $offer['requires'] );
		$this->assertSame( '9.5.2', $offer['requires_php'] );
		$this->assertSame( '9.8.7', $offer['version'] );

		// What WordPress does with the offer: the same checks as in Plugin_Upgrader::bulk_upgrade().
		$this->assertFalse( is_wp_version_compatible( $offer['requires'] ) );
		$this->assertFalse( is_php_version_compatible( $offer['requires_php'] ) );
	}

	public function test_offer_without_the_lines_has_no_minimum_versions(): void {
		$this->serve_release( "## What's Changed\n* Something" );
		$offer = $this->offer();
		$this->assertIsArray( $offer );
		$this->assertSame( array( 'id', 'slug', 'version', 'url', 'package', 'requires', 'requires_php' ), array_keys( $offer ) );
		// Empty is "no minimum" for WordPress.
		$this->assertSame( '', $offer['requires'] );
		$this->assertSame( '', $offer['requires_php'] );
		$this->assertTrue( is_wp_version_compatible( $offer['requires'] ) );
		$this->assertTrue( is_php_version_compatible( $offer['requires_php'] ) );
	}

	/**
	 * @dataProvider data_malformed_minimum_versions
	 *
	 * @param string $body Release notes.
	 */
	public function test_malformed_minimum_versions_are_ignored( string $body ): void {
		$this->serve_release( $body );
		$offer = $this->offer();
		$this->assertIsArray( $offer );
		$this->assertSame( '', $offer['requires'] );
		$this->assertSame( '', $offer['requires_php'] );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public function data_malformed_minimum_versions(): array {
		return array(
			'words'              => array( "Requires at least: latest\nRequires PHP: any" ),
			'one number'         => array( "Requires at least: 9\nRequires PHP: 9" ),
			'four numbers'       => array( "Requires at least: 9.1.2.3\nRequires PHP: 9.5.2.1" ),
			'suffix'             => array( "Requires at least: 9.1-RC1\nRequires PHP: 9.5 or newer" ),
			'markup'             => array( "Requires at least: <b>9.1</b>\nRequires PHP: 9.5<script>" ),
			'inside a sentence'  => array( "Note. Requires at least: 9.1\n* Requires PHP: 9.5" ),
			'another label case' => array( "requires at least: 9.1\nRequires php: 9.5" ),
		);
	}

	public function test_details_use_the_minimum_versions_of_the_release(): void {
		$this->serve_release( "Requires at least: 9.1\nRequires PHP: 9.5\n\nNotes" );
		$details = Updater::plugin_information( false, 'plugin_information', (object) array( 'slug' => Updater::slug() ) );
		$this->assertIsObject( $details );
		$this->assertSame( '9.1', $details->requires );
		$this->assertSame( '9.5', $details->requires_php );
	}

	public function test_details_fall_back_to_the_installed_headers(): void {
		$this->serve_release( 'Notes' );
		$headers = get_plugin_data( FLOTILLE_MANIFEST_FILE, false, false );
		$details = Updater::plugin_information( false, 'plugin_information', (object) array( 'slug' => Updater::slug() ) );
		$this->assertIsObject( $details );
		$this->assertNotSame( '', $headers['RequiresWP'] );
		$this->assertSame( $headers['RequiresWP'], $details->requires );
		$this->assertSame( $headers['RequiresPHP'], $details->requires_php );
	}

	public function test_release_cached_before_the_minimum_versions_still_reads(): void {
		add_filter( 'flotille_manifest_update_checks', '__return_true' );
		$cached = Updater::parse_release( $this->release() );
		unset( $cached['requires'], $cached['requires_php'] );
		set_site_transient( Updater::CACHE, $cached, HOUR_IN_SECONDS );

		$release = Updater::release();
		$this->assertSame( 'ok', $release['status'] );
		$this->assertSame( '', $release['requires'] );
		$this->assertSame( '', $release['requires_php'] );
		$offer = $this->offer();
		$this->assertIsArray( $offer );
		$this->assertSame( '9.8.7', $offer['version'] );
		$this->assertSame( '', $offer['requires'] );
		$this->assertSame( '', $offer['requires_php'] );
	}

	/**
	 * Puts a release with a real package in the cache and answers the package's two requests (GitHub's redirect, then
	 * the file), noting every address asked.
	 *
	 * @param array<string, string> $needs `requires` and `requires_php` of the release, when it says them.
	 * @param string[]              $asked Filled with the addresses asked.
	 * @return string The package address of the update offer.
	 */
	private function cache_release_with_package( array $needs, array &$asked ): string {
		$zip     = wp_tempnam( 'package.zip' );
		$archive = new ZipArchive();
		$archive->open( $zip, ZipArchive::OVERWRITE );
		$archive->addFromString( Updater::slug() . '/readme.txt', 'x' );
		$archive->close();
		$bytes = (string) file_get_contents( $zip );
		unlink( $zip );

		$release           = Updater::parse_release( $this->release() );
		$release['size']   = strlen( $bytes );
		$release['digest'] = hash( 'sha256', $bytes );
		set_site_transient( Updater::CACHE, array_merge( $release, $needs ), HOUR_IN_SECONDS );

		add_filter(
			'pre_http_request',
			static function ( $reply, $args, $url ) use ( &$asked, $release, $bytes ) {
				$asked[] = $url;
				if ( $release['package'] === $url ) {
					return array(
						'headers'  => array( 'location' => 'https://release-assets.githubusercontent.com/package' ),
						'body'     => '',
						'response' => array(
							'code'    => 302,
							'message' => 'Found',
						),
						'cookies'  => array(),
					);
				}
				file_put_contents( $args['filename'], $bytes );
				return array(
					'headers'  => array(),
					'body'     => '',
					'response' => array(
						'code'    => 200,
						'message' => 'OK',
					),
					'cookies'  => array(),
				);
			},
			10,
			3
		);
		return (string) $release['package'];
	}

	/**
	 * @dataProvider data_releases_the_site_cannot_run
	 *
	 * @param array<string, string> $needs    What the release needs.
	 * @param string                $expected Text the message must hold.
	 */
	public function test_download_is_refused_when_the_site_is_too_old( array $needs, string $expected ): void {
		$asked   = array();
		$package = $this->cache_release_with_package( $needs, $asked );

		$reply = Updater::pre_download( false, $package, null, array( 'plugin' => Updater::plugin_file() ) );
		$this->assertWPError( $reply );
		$this->assertSame( 'flotille_manifest_update_requirements', $reply->get_error_code() );
		$this->assertStringContainsString( 'Flotille Manifest', $reply->get_error_message() );
		$this->assertStringContainsString( $expected, $reply->get_error_message() );
		$this->assertSame( array(), $asked, 'Nothing is fetched for a release the site cannot run.' );
	}

	/**
	 * @return array<string, array{array<string, string>, string}>
	 */
	public function data_releases_the_site_cannot_run(): array {
		return array(
			'WordPress'         => array(
				array( 'requires' => '99.1' ),
				'needs WordPress 99.1, and this site runs WordPress ' . wp_get_wp_version(),
			),
			'PHP'               => array(
				array( 'requires_php' => '99.2' ),
				'needs PHP 99.2, and this server runs PHP ' . PHP_VERSION,
			),
			'WordPress and PHP' => array(
				array(
					'requires'     => '99.1',
					'requires_php' => '99.2',
				),
				'needs WordPress 99.1',
			),
		);
	}

	/**
	 * @dataProvider data_releases_the_site_can_run
	 *
	 * @param array<string, string> $needs What the release needs.
	 */
	public function test_download_goes_on_when_the_site_can_run_the_release( array $needs ): void {
		$asked   = array();
		$package = $this->cache_release_with_package( $needs, $asked );

		$file = Updater::pre_download( false, $package, null, array( 'plugin' => Updater::plugin_file() ) );
		$this->assertIsString( $file, 'The checked package is handed to WordPress.' );
		$this->assertFileExists( $file );
		unlink( $file );
		$this->assertSame( array( $package, 'https://release-assets.githubusercontent.com/package' ), $asked );
	}

	/**
	 * @return array<string, array{array<string, string>}>
	 */
	public function data_releases_the_site_can_run(): array {
		return array(
			'older versions needed'    => array(
				array(
					'requires'     => '6.0',
					'requires_php' => '7.4',
				),
			),
			'the site\'s own versions' => array(
				array(
					'requires'     => implode( '.', array_slice( explode( '.', (string) preg_replace( '/[^0-9.].*$/', '', wp_get_wp_version() ) ), 0, 2 ) ),
					'requires_php' => PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION,
				),
			),
			'no lines in the notes'    => array( array() ),
		);
	}

	/**
	 * An update offer as WordPress keeps it and hands it to the `auto_update_plugin` filter.
	 *
	 * @param array<string, string> $fields Fields to add or change.
	 * @return stdClass
	 */
	private function offered_item( array $fields = array() ): stdClass {
		return (object) array_merge(
			array(
				'id'          => Updater::repository_url(),
				'slug'        => Updater::slug(),
				'plugin'      => Updater::plugin_file(),
				'new_version' => '9.8.7',
			),
			$fields
		);
	}

	public function test_no_automatic_update_to_a_release_the_site_cannot_run(): void {
		$wordpress = $this->offered_item( array( 'requires' => '99.1' ) );
		$php       = $this->offered_item( array( 'requires_php' => '99.2' ) );
		$this->assertFalse( Updater::filter_auto_update( true, $wordpress ) );
		$this->assertNull( Updater::filter_auto_update( null, $wordpress ), 'No answer when WordPress only asks whether code forces the setting.' );
		$this->assertFalse( Updater::filter_auto_update( true, $php ) );
		// As WordPress asks: the plugin's hook is in place.
		$this->assertFalse( apply_filters( 'auto_update_plugin', true, $wordpress ) );
	}

	public function test_automatic_updates_are_left_alone_otherwise(): void {
		$items = array(
			'a release the site can run'  => $this->offered_item(
				array(
					'requires'     => '6.0',
					'requires_php' => '7.4',
				)
			),
			'an offer without the fields' => $this->offered_item(),
			'empty fields'                => $this->offered_item(
				array(
					'requires'     => '',
					'requires_php' => '',
				)
			),
			'another plugin'              => $this->offered_item(
				array(
					'plugin'       => 'other/other.php',
					'requires'     => '99.1',
					'requires_php' => '99.2',
				)
			),
		);
		foreach ( $items as $case => $item ) {
			$this->assertTrue( Updater::filter_auto_update( true, $item ), $case . ': on stays on.' );
			$this->assertFalse( Updater::filter_auto_update( false, $item ), $case . ': off stays off, never switched on.' );
			$this->assertNull( Updater::filter_auto_update( null, $item ), $case . ': no answer stays no answer.' );
		}
		$this->assertTrue( Updater::filter_auto_update( true, null ), 'No item: not this plugin\'s business.' );
	}

	public function test_git_working_copy_is_never_checked(): void {
		add_filter( 'flotille_manifest_update_checks', '__return_false' );
		$this->assertFalse( Updater::filter_update( false, array( 'UpdateURI' => Updater::repository_url() ), Updater::plugin_file() ) );
	}

	public function test_package_checks(): void {
		$zip     = wp_tempnam( 'package.zip' );
		$archive = new ZipArchive();
		$archive->open( $zip, ZipArchive::OVERWRITE );
		$archive->addFromString( Updater::slug() . '/readme.txt', 'x' );
		$archive->close();
		$this->assertTrue( Updater::zip_has_root( $zip ) );
		$release = Updater::parse_release( $this->release() );
		$this->assertWPError( Updater::verify_package( $zip, $release ), 'Wrong size and checksum.' );
		$release['size']   = (int) filesize( $zip );
		$release['digest'] = (string) hash_file( 'sha256', $zip );
		$this->assertTrue( Updater::verify_package( $zip, $release ) );

		$archive->open( $zip, ZipArchive::OVERWRITE );
		$archive->addFromString( 'elsewhere/evil.php', 'x' );
		$archive->close();
		$this->assertFalse( Updater::zip_has_root( $zip ) );
		unlink( $zip );
	}
}
