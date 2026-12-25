<?php
/**
 * The Pixel Wall part: starts its classes when the part runs on the site (Settings::part_on()). Its privacy tools
 * always run, so requests kept while the part is off can still be exported or erased.
 *
 * @package Flotille\Manifest\Wall
 */

declare( strict_types=1 );

namespace Flotille\Manifest\Wall;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Boots the Pixel Wall.
 */
final class Part {

	/**
	 * Hooks every class of the part (on plugins_loaded).
	 *
	 * @return void
	 */
	public static function boot(): void {
		Post_Types::init();
		Sponsor_List::init();
		Requests::init();
		Admin::init();
	}

	/**
	 * The wall's server-rendered blocks and their render callbacks, by block name (used by the plugin's Blocks).
	 *
	 * @return array<string, callable>
	 */
	public static function render_callbacks(): array {
		$callbacks = array( 'flotille-manifest/pixel-wall' => array( Block::class, 'render' ) );
		foreach ( Sponsor_List::BLOCKS as $folder => $method ) {
			$name               = 'sponsors' === $folder ? 'flotille-manifest/pixel-wall-sponsors' : 'flotille-manifest/pixel-wall-' . $folder;
			$callbacks[ $name ] = array( Sponsor_List::class, $method );
		}
		return $callbacks;
	}
}
