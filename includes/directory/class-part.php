<?php
/**
 * The Directory part: starts its classes when the part runs on the site (Settings::part_on()). Its privacy tools
 * always run, so data kept while the part is off can still be exported or erased.
 *
 * @package Flotille\Manifest\Directory
 */

declare( strict_types=1 );

namespace Flotille\Manifest\Directory;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Boots the Directory.
 */
final class Part {

	/**
	 * Hooks every class of the part (on plugins_loaded).
	 *
	 * @return void
	 */
	public static function boot(): void {
		Install::maybe_upgrade();
		// On init: the role's name is translated, and translations may not load earlier.
		add_action( 'init', array( Roles::class, 'maybe_sync' ), 1 );
		Ownership::init();
		Post_Types::init();
		Meta::init();
		Geocoding::init();
		Relations::init();
		Entitlement::init();
		Claims::init();
		Levels::init();
		Notifications::init();
		Rest::init();
		Bindings::init();
		Blocks::init();
		Query_Filters::init();
		Facet_Index::init();
		Patterns::init();
		Templates::init();
		Admin::init();
		Entry_Editor::init();
		Member_Edits::init();
		Member_Admin::init();
		Moderation::init();
		Featured_Screen::init();
		Sponsors::init();
	}
}
