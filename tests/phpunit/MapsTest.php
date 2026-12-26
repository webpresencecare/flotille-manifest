<?php
/**
 * Maps: the "Maps" setting (after a click by default, or at once), what the two map blocks put in the page in each
 * mode (nothing from the map service before the click), the service named in the box, and the privacy text.
 *
 * @package Flotille\Manifest
 */

use Flotille\Manifest\Directory\Address;
use Flotille\Manifest\Directory\Meta;
use Flotille\Manifest\Directory\Post_Types;
use Flotille\Manifest\Directory\Schema;
use Flotille\Manifest\Directory\Settings;

/**
 * @covers \Flotille\Manifest\Directory\Address
 * @covers \Flotille\Manifest\Directory\Settings
 */
class MapsTest extends Manifest_TestCase {

	/** An entry with a position. */
	private int $entry = 0;

	public function set_up(): void {
		parent::set_up();
		Schema::flush_cache();
		Settings::flush_cache();
		Schema::save(
			array(
				'types' => array(
					'place' => array(
						'label'  => 'Place',
						'fields' => array(
							array(
								'key'   => 'where',
								'label' => 'Where',
								'type'  => 'address',
							),
						),
					),
				),
			)
		);
		Meta::register();
		$this->entry = self::factory()->post->create(
			array(
				'post_type'   => Post_Types::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => 'Lake',
			)
		);
		wp_set_object_terms( $this->entry, 'place', Post_Types::TAXONOMY );
		update_post_meta(
			$this->entry,
			Schema::meta_key( 'place', 'where' ),
			array(
				'formatted' => 'Quai du Mont-Blanc, Geneva',
				'country'   => 'CH',
				'lat'       => '46.21',
				'lng'       => '6.15',
			)
		);
	}

	public function tear_down(): void {
		remove_all_filters( 'flotille_manifest_map_provider' );
		Schema::flush_cache();
		Settings::flush_cache();
		parent::tear_down();
	}

	/**
	 * Saves directory settings over the current ones.
	 *
	 * @param array<string, mixed> $changes Changes.
	 */
	private function settings( array $changes ): void {
		Settings::save( array_merge( Settings::get(), $changes ) );
	}

	/**
	 * Renders a map block for the test entry.
	 *
	 * @param string $name Block name.
	 * @return string
	 */
	private function render( string $name ): string {
		$block = new WP_Block(
			array(
				'blockName'    => $name,
				'attrs'        => array(),
				'innerBlocks'  => array(),
				'innerHTML'    => '',
				'innerContent' => array(),
			),
			array( 'postId' => $this->entry )
		);
		return $block->render();
	}

	/**
	 * Every value of an attribute on the page's tags.
	 *
	 * @param string $html      HTML.
	 * @param string $attribute Attribute.
	 * @return string[]
	 */
	private static function attributes( string $html, string $attribute ): array {
		$tags   = new WP_HTML_Tag_Processor( $html );
		$values = array();
		while ( $tags->next_tag() ) {
			$value = $tags->get_attribute( $attribute );
			if ( is_string( $value ) ) {
				$values[] = $value;
			}
		}
		return $values;
	}

	/**
	 * The context of the block's interactive region.
	 *
	 * @param string $html HTML.
	 * @return array<string, mixed>
	 */
	private static function context( string $html ): array {
		$tags = new WP_HTML_Tag_Processor( $html );
		while ( $tags->next_tag() ) {
			$value = $tags->get_attribute( 'data-wp-context' );
			if ( is_string( $value ) ) {
				return (array) json_decode( $value, true );
			}
		}
		return array();
	}

	/**
	 * Whether a tag with a class is there, and whether it is hidden.
	 *
	 * @param string $html       HTML.
	 * @param string $class_name Class.
	 * @return bool|null Null when missing, else whether it carries `hidden`.
	 */
	private static function hidden( string $html, string $class_name ): ?bool {
		$tags = new WP_HTML_Tag_Processor( $html );
		if ( ! $tags->next_tag( array( 'class_name' => $class_name ) ) ) {
			return null;
		}
		return null !== $tags->get_attribute( 'hidden' );
	}

	public function test_maps_load_after_a_click_unless_the_owner_chooses_at_once(): void {
		delete_option( Settings::OPTION );
		Settings::flush_cache();
		$this->assertSame( 'click', Settings::get()['map_loading'], 'The default, also for sites saved before the setting.' );
		$this->assertTrue( Address::load_after_click() );

		$this->settings( array( 'map_loading' => 'load' ) );
		$this->assertSame( 'load', Settings::get()['map_loading'] );
		$this->assertFalse( Address::load_after_click() );

		$this->settings( array( 'map_loading' => 'whenever' ) );
		$this->assertSame( 'click', Settings::get()['map_loading'], 'An unknown value is the default.' );
	}

	public function test_an_entry_map_loads_nothing_from_the_map_service_before_the_click(): void {
		$html = $this->render( 'flotille-manifest/map' );

		$this->assertSame( array(), self::attributes( $html, 'src' ), 'No frame and no picture.' );
		$this->assertStringNotContainsString( '<iframe', $html );
		$this->assertFalse( self::hidden( $html, 'flotille-manifest-map-consent' ), 'The box is shown.' );
		$this->assertTrue( self::hidden( $html, 'flotille-manifest-map-consent__controls' ), 'The button needs JavaScript: hidden without it.' );
		$this->assertStringContainsString( 'Showing the map loads its pictures from OpenStreetMap.', $html, 'No tiles set up: the plain map.' );
		$this->assertStringContainsString( 'Show the map', $html );
		$this->assertStringContainsString( 'Remember for this site', $html );
		$this->assertContains( 'https://www.openstreetmap.org/?mlat=46.21&mlon=6.15#map=15/46.21/6.15', self::attributes( $html, 'href' ), 'The "View larger map" link stays.' );

		$context = self::context( $html );
		$this->assertTrue( $context['consent'] );
		$this->assertFalse( $context['shown'] );
		$this->assertStringStartsWith( 'https://www.openstreetmap.org/export/embed.html?', $context['embedUrl'], 'Loaded by the script after the click.' );
		$this->assertStringStartsWith( 'flotille-manifest-maps:', $context['rememberKey'] );
	}

	public function test_an_entry_map_loads_at_once_when_asked(): void {
		$this->settings( array( 'map_loading' => 'load' ) );
		$html = $this->render( 'flotille-manifest/map' );

		$sources = self::attributes( $html, 'src' );
		$this->assertCount( 1, $sources );
		$this->assertStringStartsWith( 'https://www.openstreetmap.org/export/embed.html?', $sources[0] );
		$this->assertNull( self::hidden( $html, 'flotille-manifest-map-consent' ), 'No box.' );
		$this->assertFalse( self::context( $html )['consent'] );
	}

	public function test_the_entries_map_asks_only_when_it_has_tiles(): void {
		$html = $this->render( 'flotille-manifest/list-map' );
		$this->assertNull( self::hidden( $html, 'flotille-manifest-map-consent' ), 'Without tiles the list is the only view: nothing to ask.' );
		$this->assertStringContainsString( 'flotille-manifest-list-map__fallback', $html );

		$this->settings( array( 'carto_api_key' => 'test-key' ) );
		$html = $this->render( 'flotille-manifest/list-map' );
		$this->assertFalse( self::hidden( $html, 'flotille-manifest-map-consent' ) );
		$this->assertStringContainsString( 'Showing the map loads its pictures from CARTO.', $html );
		$this->assertStringContainsString( 'flotille-manifest-list-map__fallback', $html, 'The list stays until the map is shown.' );
		$this->assertSame( array(), self::attributes( $html, 'src' ) );
		$this->assertTrue( self::context( $html )['consent'] );

		$this->settings( array( 'map_loading' => 'load' ) );
		$html = $this->render( 'flotille-manifest/list-map' );
		$this->assertNull( self::hidden( $html, 'flotille-manifest-map-consent' ) );
		$this->assertFalse( self::context( $html )['consent'] );
	}

	public function test_the_box_names_the_map_service(): void {
		$this->assertSame( 'OpenStreetMap', Address::provider(), 'No tiles: the plain OpenStreetMap map.' );

		$this->settings( array( 'carto_api_key' => 'test-key' ) );
		$this->assertSame( 'CARTO', Address::provider() );

		$this->settings( array( 'map_tile_url' => 'https://{s}.tiles.example.org/{z}/{x}/{y}.png' ) );
		$this->assertSame( 'tiles.example.org', Address::provider(), 'A custom tile server: its host name.' );

		add_filter( 'flotille_manifest_map_provider', static fn(): string => 'Example Maps' );
		$this->assertSame( 'Example Maps', Address::provider() );
		$this->assertStringContainsString( 'Showing the map loads its pictures from Example Maps.', $this->render( 'flotille-manifest/map' ) );
	}

	public function test_the_privacy_text_follows_the_setting(): void {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-privacy-policy-content.php';
		set_current_screen( 'dashboard' );
		$GLOBALS['wp_actions']['admin_init'] = ( $GLOBALS['wp_actions']['admin_init'] ?? 0 ) + 1; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the test pretends admin_init ran.
		$content                             = new ReflectionProperty( WP_Privacy_Policy_Content::class, 'policy_content' );
		$text                                = static function () use ( $content ): string {
			$content->setValue( null, array() );
			\Flotille\Manifest\Directory\Privacy::policy_text();
			return (string) wp_json_encode( $content->getValue() );
		};

		$this->assertStringContainsString( 'only when you click', $text() );
		$this->settings( array( 'map_loading' => 'load' ) );
		$this->assertStringNotContainsString( 'only when you click', $text() );
		$this->assertStringContainsString( 'when your browser shows them', $text() );
		set_current_screen( 'front' );
	}

	/**
	 * The address search tells Photon which site asks (its User-Agent), and the suggested privacy text says so.
	 */
	public function test_the_address_search_names_the_site_and_the_privacy_text_says_so(): void {
		$sent = array();
		add_filter(
			'pre_http_request',
			static function ( $pre, $args, $url ) use ( &$sent ) {
				$sent[] = array(
					'url'        => (string) $url,
					'user_agent' => (string) ( $args['headers']['User-Agent'] ?? '' ),
				);
				return array(
					'response' => array(
						'code'    => 200,
						'message' => 'OK',
					),
					'body'     => '{"features":[]}',
					'headers'  => array(),
					'cookies'  => array(),
				);
			},
			10,
			3
		);
		\Flotille\Manifest\Directory\Geocoding::search( 'Quai du Mont-Blanc ' . wp_generate_password( 8, false ) );

		$this->assertCount( 1, $sent, 'One request, to Photon.' );
		$this->assertStringStartsWith( \Flotille\Manifest\Directory\Geocoding::endpoint(), $sent[0]['url'] );
		$this->assertStringContainsString( home_url(), $sent[0]['user_agent'], 'The request names the site.' );

		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-privacy-policy-content.php';
		set_current_screen( 'dashboard' );
		$GLOBALS['wp_actions']['admin_init'] = ( $GLOBALS['wp_actions']['admin_init'] ?? 0 ) + 1; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the test pretends admin_init ran.
		$content                             = new ReflectionProperty( WP_Privacy_Policy_Content::class, 'policy_content' );
		$content->setValue( null, array() );
		\Flotille\Manifest\Directory\Privacy::policy_text();
		$text = (string) wp_json_encode( $content->getValue() );
		set_current_screen( 'front' );

		$this->assertStringContainsString( 'Addresses typed in a listing, by you or by our team, are looked up with the Photon service, which receives the address typed, the language and the web address of this site', $text );
	}
}
