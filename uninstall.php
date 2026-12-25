<?php
/**
 * Uninstall: keeps the data unless the owner opted in (Settings, "Delete data on uninstall"; see
 * includes/class-uninstall.php).
 *
 * @package Flotille\Manifest
 */

declare( strict_types=1 );

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/includes/class-settings.php';
require_once __DIR__ . '/includes/class-uninstall.php';

Flotille\Manifest\Uninstall::run();
