<?php
/**
 * Flotille Manifest → Featured entries: the order of featured entries, and bulk actions on the entry list to feature entries.
 *
 * The screen lists every featured entry in its current order. Editors move rows with the arrow buttons (or type
 * positions, which also works without JavaScript), untick entries to remove them from the featured ones, and save: the
 * entries are numbered 1, 2, 3… in that order ({@see Levels::save_featured_order()}).
 *
 * @package Flotille\Manifest\Directory
 */

declare( strict_types=1 );

namespace Flotille\Manifest\Directory;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Featured entries screen and bulk actions.
 */
class Featured_Screen {

	/** Admin page slug. */
	public const SLUG = 'flotille-manifest-featured';

	/** The admin-post action. */
	public const ACTION = 'flotille_manifest_featured_order';

	/**
	 * Wire hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 20 );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'save' ) );
		add_filter( 'bulk_actions-edit-' . Post_Types::POST_TYPE, array( __CLASS__, 'bulk_actions' ) );
		add_filter( 'handle_bulk_actions-edit-' . Post_Types::POST_TYPE, array( __CLASS__, 'handle_bulk' ), 10, 3 );
		add_action( 'admin_notices', array( __CLASS__, 'bulk_notice' ) );
	}

	/**
	 * Capability needed to feature entries and order them (people who review entries).
	 *
	 * @return string
	 */
	public static function cap(): string {
		return 'edit_others_' . Roles::CAP_PLURAL;
	}

	/**
	 * The screen's address.
	 *
	 * @return string
	 */
	public static function url(): string {
		return admin_url( 'edit.php?post_type=' . Post_Types::POST_TYPE . '&page=' . self::SLUG );
	}

	/**
	 * Add the submenu.
	 *
	 * @return void
	 */
	public static function menu(): void {
		add_submenu_page(
			'edit.php?post_type=' . Post_Types::POST_TYPE,
			__( 'Featured entries', 'flotille-manifest' ),
			__( 'Featured entries', 'flotille-manifest' ),
			self::cap(),
			self::SLUG,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Render the screen.
	 *
	 * @return void
	 */
	public static function render(): void {
		if ( ! current_user_can( self::cap() ) ) {
			wp_die( esc_html__( 'You cannot change the featured entries.', 'flotille-manifest' ) );
		}
		$entries = Levels::featured_entries();

		echo '<div class="wrap flotille-manifest-featured"><h1>' . esc_html__( 'Featured entries', 'flotille-manifest' ) . '</h1>';

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only status flash.
		if ( isset( $_GET['updated'] ) ) {
			wp_admin_notice(
				esc_html__( 'Featured order saved.', 'flotille-manifest' ),
				array(
					'type'        => 'success',
					'dismissible' => true,
				)
			);
		}

		echo '<p>' . esc_html__( 'Featured entries come first in directory lists, in this order; the other entries follow in each list\'s own order. Use featured entries for sponsors and paid listings, or for any entry you want to highlight.', 'flotille-manifest' ) . '</p>';
		echo '<p>' . esc_html__( 'To feature an entry, tick "Featured entry" in its editor (Directory type panel), or select entries in the entry list and choose "Mark as featured".', 'flotille-manifest' ) . '</p>';

		if ( ! $entries ) {
			echo '<p><em>' . esc_html__( 'No entry is featured yet.', 'flotille-manifest' ) . '</em></p></div>';
			return;
		}

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">';
		wp_nonce_field( self::ACTION );

		echo '<table class="widefat striped flotille-manifest-featured__table" style="max-width:900px"><thead><tr>';
		echo '<th scope="col" style="width:7em">' . esc_html__( 'Position', 'flotille-manifest' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Entry', 'flotille-manifest' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Type', 'flotille-manifest' ) . '</th>';
		echo '<th scope="col" style="width:7em">' . esc_html__( 'Move', 'flotille-manifest' ) . '</th>';
		echo '<th scope="col" style="width:11em">' . esc_html__( 'Remove from featured', 'flotille-manifest' ) . '</th>';
		echo '</tr></thead><tbody>';

		$schema = Schema::get();
		foreach ( $entries as $i => $post ) {
			$type_slug  = Post_Types::entry_type( (int) $post->ID );
			$type_label = (string) ( $schema['types'][ $type_slug ]['label'] ?? $type_slug );
			$status_obj = get_post_status_object( $post->post_status );
			$status     = 'publish' === $post->post_status || ! $status_obj ? '' : ' — ' . $status_obj->label;
			$title      = '' !== $post->post_title ? $post->post_title : __( '(no title)', 'flotille-manifest' );
			echo '<tr class="flotille-manifest-featured__row">';
			printf(
				'<td><label class="screen-reader-text" for="flotille-manifest-feat-%1$d">%2$s</label><input type="number" min="1" step="1" class="small-text flotille-manifest-featured__pos" id="flotille-manifest-feat-%1$d" name="order[%1$d]" value="%3$d"></td>',
				(int) $post->ID,
				/* translators: %s: entry title. */
				esc_html( sprintf( __( 'Position of %s', 'flotille-manifest' ), $title ) ),
				(int) $i + 1
			);
			printf(
				'<td><a href="%1$s"><strong>%2$s</strong></a>%3$s</td><td>%4$s</td>',
				esc_url( (string) get_edit_post_link( (int) $post->ID ) ),
				esc_html( $title ),
				esc_html( $status ),
				esc_html( $type_label )
			);
			printf(
				'<td><button type="button" class="button button-small flotille-manifest-featured__up" aria-label="%1$s">↑</button> <button type="button" class="button button-small flotille-manifest-featured__down" aria-label="%2$s">↓</button></td>',
				/* translators: %s: entry title. */
				esc_attr( sprintf( __( 'Move %s up', 'flotille-manifest' ), $title ) ),
				/* translators: %s: entry title. */
				esc_attr( sprintf( __( 'Move %s down', 'flotille-manifest' ), $title ) )
			);
			printf(
				'<td><label><input type="checkbox" name="remove[]" value="%1$d"> %2$s</label></td>',
				(int) $post->ID,
				esc_html__( 'Remove', 'flotille-manifest' )
			);
			echo '</tr>';
		}//end foreach
		echo '</tbody></table>';
		submit_button( __( 'Save order', 'flotille-manifest' ) );
		echo '</form></div>';

		self::print_script();
	}

	/**
	 * Arrow buttons: move the row, then renumber every position from 1.
	 *
	 * @return void
	 */
	private static function print_script(): void {
		$js = <<<'JS'
( function () {
	var table = document.querySelector( '.flotille-manifest-featured__table tbody' );
	if ( ! table ) {
		return;
	}
	function renumber() {
		table.querySelectorAll( '.flotille-manifest-featured__pos' ).forEach( function ( input, i ) {
			input.value = i + 1;
		} );
	}
	table.addEventListener( 'click', function ( event ) {
		var button = event.target.closest( 'button' );
		if ( ! button ) {
			return;
		}
		var row = button.closest( 'tr' );
		if ( button.classList.contains( 'flotille-manifest-featured__up' ) && row.previousElementSibling ) {
			table.insertBefore( row, row.previousElementSibling );
		} else if ( button.classList.contains( 'flotille-manifest-featured__down' ) && row.nextElementSibling ) {
			table.insertBefore( row.nextElementSibling, row );
		} else {
			return;
		}
		renumber();
		button.focus();
	} );
} )();
JS;
		wp_print_inline_script_tag( $js );
	}

	/**
	 * Save the order (and removals) posted by the screen.
	 *
	 * @return void
	 */
	public static function save(): void {
		if ( ! current_user_can( self::cap() ) ) {
			wp_die( esc_html__( 'You cannot change the featured entries.', 'flotille-manifest' ) );
		}
		check_admin_referer( self::ACTION );

		$remove = array_map( 'intval', (array) wp_unslash( $_POST['remove'] ?? array() ) );
		$posted = array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['order'] ?? array() ) );

		foreach ( $remove as $entry_id ) {
			if ( $entry_id > 0 && Levels::is_featured( $entry_id ) && current_user_can( 'edit_post', $entry_id ) ) {
				Levels::set( $entry_id, 'normal' );
				Levels::set_order( $entry_id, 0 );
			}
		}

		// Sort by the typed positions; rows keep their screen order on ties or empty positions.
		$rows  = array();
		$index = 0;
		foreach ( $posted as $entry_id => $position ) {
			$entry_id = (int) $entry_id;
			if ( $entry_id <= 0 || in_array( $entry_id, $remove, true ) || ! current_user_can( 'edit_post', $entry_id ) ) {
				continue;
			}
			$position = is_numeric( $position ) && (int) $position > 0 ? (int) $position : PHP_INT_MAX;
			$rows[]   = array( $position, $index++, $entry_id );
		}
		sort( $rows );
		Levels::save_featured_order( array_column( $rows, 2 ) );

		wp_safe_redirect( add_query_arg( 'updated', '1', self::url() ) );
		exit;
	}

	/**
	 * "Mark as featured" / "Remove from featured" in the entry list's bulk actions.
	 *
	 * @param array<string,string> $actions Bulk actions.
	 * @return array<string,string>
	 */
	public static function bulk_actions( $actions ) {
		if ( current_user_can( self::cap() ) ) {
			$actions['flotille_manifest_feature']   = __( 'Mark as featured', 'flotille-manifest' );
			$actions['flotille_manifest_unfeature'] = __( 'Remove from featured', 'flotille-manifest' );
		}
		return $actions;
	}

	/**
	 * Apply a featured bulk action. Newly featured entries go to the end of the featured order.
	 *
	 * @param string $redirect Redirect URL.
	 * @param string $action   Bulk action.
	 * @param int[]  $ids      Entry ids.
	 * @return string
	 */
	public static function handle_bulk( $redirect, $action, $ids ) {
		if ( ! in_array( $action, array( 'flotille_manifest_feature', 'flotille_manifest_unfeature' ), true ) || ! current_user_can( self::cap() ) ) {
			return $redirect;
		}
		$done = 0;
		if ( 'flotille_manifest_feature' === $action ) {
			$order = array_map( static fn( $p ) => (int) $p->ID, Levels::featured_entries() );
			foreach ( (array) $ids as $entry_id ) {
				$entry_id = (int) $entry_id;
				if ( ! current_user_can( 'edit_post', $entry_id ) || Levels::is_featured( $entry_id ) ) {
					continue;
				}
				Levels::set( $entry_id, Levels::FEATURED );
				$order[] = $entry_id;
				++$done;
			}
			Levels::save_featured_order( $order );
		} else {
			foreach ( (array) $ids as $entry_id ) {
				$entry_id = (int) $entry_id;
				if ( ! current_user_can( 'edit_post', $entry_id ) || ! Levels::is_featured( $entry_id ) ) {
					continue;
				}
				Levels::set( $entry_id, 'normal' );
				Levels::set_order( $entry_id, 0 );
				++$done;
			}
		}//end if
		return add_query_arg(
			array(
				'flotille_manifest_featured' => $done,
				'flotille_manifest_fmode'    => 'flotille_manifest_feature' === $action ? 'on' : 'off',
			),
			remove_query_arg( array( 'flotille_manifest_featured', 'flotille_manifest_fmode' ), $redirect )
		);
	}

	/**
	 * Result notice after a bulk action.
	 *
	 * @return void
	 */
	public static function bulk_notice(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only status flash.
		if ( ! isset( $_GET['flotille_manifest_featured'], $_GET['flotille_manifest_fmode'] ) ) {
			return;
		}
		$count = absint( $_GET['flotille_manifest_featured'] );
		$on    = 'on' === sanitize_key( wp_unslash( $_GET['flotille_manifest_fmode'] ) );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( $on ) {
			/* translators: %d: number of entries. */
			$text = _n( '%d entry marked as featured.', '%d entries marked as featured.', $count, 'flotille-manifest' );
		} else {
			/* translators: %d: number of entries. */
			$text = _n( '%d entry removed from featured.', '%d entries removed from featured.', $count, 'flotille-manifest' );
		}
		wp_admin_notice(
			sprintf(
				'%1$s <a href="%2$s">%3$s</a>',
				esc_html( sprintf( $text, $count ) ),
				esc_url( self::url() ),
				esc_html__( 'Change the featured order', 'flotille-manifest' )
			),
			array(
				'type'        => 'success',
				'dismissible' => true,
			)
		);
	}
}
