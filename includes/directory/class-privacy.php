<?php
/**
 * Privacy: WordPress's personal data export and erase tools (Tools → Export / Erase Personal Data), and a suggested text
 * for the privacy policy guide.
 *
 * What the plugin holds about a person (by account e-mail): their claims (entry, note, decision), the directory entries
 * they manage, and their edits waiting for review.
 * - Export: all three.
 * - Erase: claims are deleted, pending edits are thrown away, managed entries are handed back to the directory owner
 *   (their content is kept: it is the directory's, not the person's).
 *
 * @package Flotille\Manifest\Directory
 */

declare( strict_types=1 );

namespace Flotille\Manifest\Directory;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Personal data exporter, eraser and policy text.
 *
 * @phpstan-import-type ClaimRow from Claims
 */
class Privacy {

	/**
	 * Wire hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
		add_action( 'admin_init', array( __CLASS__, 'policy_text' ) );
	}

	/**
	 * Register the exporter.
	 *
	 * @param array<string, array<string, mixed>> $exporters Exporters.
	 * @return array<string, array<string, mixed>>
	 */
	public static function register_exporter( array $exporters ): array {
		$exporters['flotille-manifest-directory'] = array(
			'exporter_friendly_name' => __( 'Directory claims, listings and edits', 'flotille-manifest' ),
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Register the eraser.
	 *
	 * @param array<string, array<string, mixed>> $erasers Erasers.
	 * @return array<string, array<string, mixed>>
	 */
	public static function register_eraser( array $erasers ): array {
		$erasers['flotille-manifest-directory'] = array(
			'eraser_friendly_name' => __( 'Directory claims, listings and edits', 'flotille-manifest' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Export a person's directory data.
	 *
	 * @param string $email Account e-mail.
	 * @param int    $page  Page (everything fits on one).
	 * @return array{data: list<array<string, mixed>>, done: bool}
	 */
	public static function export( $email, $page = 1 ): array {
		unset( $page );
		$user = get_user_by( 'email', (string) $email );
		if ( ! $user ) {
			return array(
				'data' => array(),
				'done' => true,
			);
		}
		$data = array();

		foreach ( Install::installed() ? Claims::for_user( (int) $user->ID ) : array() as $claim ) {
			$sponsor = Sponsors::is_sponsor_row( $claim );
			$pay     = $sponsor ? Sponsors::pay( (int) $claim->entry_id ) : null;
			$extra   = array();
			if ( null !== $pay && $pay['row'] === (int) $claim->id ) {
				$extra[] = array(
					'name'  => __( 'Amount due', 'flotille-manifest' ),
					'value' => (string) $pay['amount'],
				);
				if ( $pay['order'] > 0 ) {
					$extra[] = array(
						'name'  => __( 'Order', 'flotille-manifest' ),
						'value' => (string) $pay['order'],
					);
				}
			}
			$data[] = array(
				'group_id'    => 'flotille-manifest-claims',
				'group_label' => __( 'Directory claims', 'flotille-manifest' ),
				'item_id'     => 'flotille-manifest-claim-' . (int) $claim->id,
				'data'        => array(
					array(
						'name'  => __( 'Listing', 'flotille-manifest' ),
						'value' => Joins::is_join( $claim ) ? __( '(request to join the directory)', 'flotille-manifest' ) : get_the_title( (int) $claim->entry_id ),
					),
					array(
						'name'  => __( 'Request', 'flotille-manifest' ),
						'value' => $sponsor ? __( 'Sponsor status', 'flotille-manifest' ) : ( Joins::is_join( $claim ) ? __( 'Join', 'flotille-manifest' ) : __( 'Claim', 'flotille-manifest' ) ),
					),
					array(
						'name'  => __( 'Status', 'flotille-manifest' ),
						'value' => (string) $claim->status,
					),
					array(
						'name'  => __( 'Note', 'flotille-manifest' ),
						'value' => (string) $claim->note,
					),
					array(
						'name'  => __( 'Requested', 'flotille-manifest' ),
						'value' => (string) $claim->created,
					),
					array(
						'name'  => __( 'Decided', 'flotille-manifest' ),
						'value' => (string) $claim->decided,
					),
					...$extra,
				),
			);
		}//end foreach

		foreach ( self::managed_entries( (int) $user->ID ) as $entry_id ) {
			$data[] = array(
				'group_id'    => 'flotille-manifest-listings',
				'group_label' => __( 'Directory listings you manage', 'flotille-manifest' ),
				'item_id'     => 'flotille-manifest-listing-' . $entry_id,
				'data'        => array(
					array(
						'name'  => __( 'Listing', 'flotille-manifest' ),
						'value' => get_the_title( $entry_id ),
					),
					array(
						'name'  => __( 'Address', 'flotille-manifest' ),
						'value' => (string) get_permalink( $entry_id ),
					),
				),
			);
		}

		foreach ( self::pending_edits_by( (int) $user->ID ) as $entry_id ) {
			$changes = array();
			foreach ( Member_Edits::diff( $entry_id ) as $row ) {
				$changes[] = $row['label'] . ': ' . wp_strip_all_tags( (string) $row['new'] );
			}
			$blob   = Member_Edits::pending( $entry_id );
			$data[] = array(
				'group_id'    => 'flotille-manifest-edits',
				'group_label' => __( 'Directory edits awaiting review', 'flotille-manifest' ),
				'item_id'     => 'flotille-manifest-edit-' . $entry_id,
				'data'        => array(
					array(
						'name'  => __( 'Listing', 'flotille-manifest' ),
						'value' => get_the_title( $entry_id ),
					),
					array(
						'name'  => __( 'Submitted', 'flotille-manifest' ),
						'value' => (string) ( $blob['submitted_at'] ?? '' ),
					),
					array(
						'name'  => __( 'Proposed changes', 'flotille-manifest' ),
						'value' => implode( "\n", $changes ),
					),
				),
			);
		}//end foreach

		return array(
			'data' => $data,
			'done' => true,
		);
	}

	/**
	 * Erase a person's directory data.
	 *
	 * @param string $email Account e-mail.
	 * @param int    $page  Page (everything fits on one).
	 * @return array{items_removed:bool,items_retained:bool,messages:string[],done:bool}
	 */
	public static function erase( $email, $page = 1 ): array {
		unset( $page );
		$result = array(
			'items_removed'  => false,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
		$user   = get_user_by( 'email', (string) $email );
		if ( ! $user ) {
			return $result;
		}
		$user_id = (int) $user->ID;

		global $wpdb;
		$table = Install::claims_table();
		// A sponsor request's payment details (amount, order) go with it; the sponsorship itself stays with the entry.
		foreach ( Install::installed() ? Claims::for_user( $user_id, null, 'sponsor' ) : array() as $row ) {
			$entry_id = (int) $row->entry_id;
			if ( $entry_id < 1 ) {
				continue;
			}
			if ( Sponsors::pay( $entry_id )['row'] === (int) $row->id ) {
				delete_post_meta( $entry_id, Sponsors::PAY_META );
			}
			$record = Sponsors::paid_meta_value( $entry_id, (int) $row->id );
			if ( null !== $record ) {
				delete_post_meta( $entry_id, Sponsors::PAID_META, $record );
			}
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own table; $wpdb->delete() prepares the values.
		$claims = Install::installed() ? (int) $wpdb->delete( $table, array( 'user_id' => $user_id ), array( '%d' ) ) : 0;
		if ( $claims > 0 ) {
			$result['items_removed'] = true;
			$result['messages'][]    = sprintf(
				/* translators: %d: number of claims. */
				_n( '%d directory claim deleted.', '%d directory claims deleted.', $claims, 'flotille-manifest' ),
				$claims
			);
		}

		foreach ( self::pending_edits_by( $user_id ) as $entry_id ) {
			if ( $entry_id < 1 ) {
				continue;
			}
			delete_post_meta( $entry_id, Member_Edits::PENDING_META );
			$result['items_removed'] = true;
		}

		$owner   = (int) ( Settings::get()['main_user_id'] ?? 0 );
		$owner   = ( $owner > 0 && $owner !== $user_id ) ? $owner : 0;
		$managed = self::managed_entries( $user_id );
		foreach ( $managed as $entry_id ) {
			Ownership::set_owner( $entry_id, $owner );
		}
		if ( ! empty( $managed ) ) {
			$result['items_removed']  = true;
			$result['items_retained'] = true;
			$result['messages'][]     = sprintf(
				/* translators: %d: number of listings. */
				_n( '%d directory listing was handed back to the directory owner; its content was kept.', '%d directory listings were handed back to the directory owner; their content was kept.', count( $managed ), 'flotille-manifest' ),
				count( $managed )
			);
		}

		return $result;
	}

	/**
	 * Directory entries a person manages (they are the author, and not the directory owner).
	 *
	 * @param int $user_id Account id.
	 * @return int[]
	 */
	private static function managed_entries( int $user_id ): array {
		if ( (int) ( Settings::get()['main_user_id'] ?? 0 ) === $user_id ) {
			return array();
		}
		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'      => Post_Types::POST_TYPE,
					'post_status'    => 'any',
					'author'         => $user_id,
					'fields'         => 'ids',
					'posts_per_page' => -1, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- one person's entries.
				)
			)
		);
	}

	/**
	 * Entries with an edit by this person waiting for review.
	 *
	 * @param int $user_id Account id.
	 * @return int[]
	 */
	private static function pending_edits_by( int $user_id ): array {
		$ids = array();
		foreach ( Member_Edits::entries_with_pending() as $entry_id ) {
			$blob = Member_Edits::pending( (int) $entry_id );
			if ( $blob && (int) ( $blob['submitted_by'] ?? 0 ) === $user_id ) {
				$ids[] = (int) $entry_id;
			}
		}
		return $ids;
	}

	/**
	 * A suggested text for Settings → Privacy → Policy guide.
	 *
	 * @return void
	 */
	public static function policy_text(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text  = '<p class="privacy-policy-tutorial">' . esc_html__( 'Suggested text for the parts of your directory you use. Adapt it to your site.', 'flotille-manifest' ) . '</p>';
		$text .= '<p>' . esc_html__( 'The directory\'s listings are public. Information in a listing (its fields, address and links) can be read by anyone, including through the site\'s programming interface.', 'flotille-manifest' ) . '</p>';
		$text .= '<p>' . esc_html__( 'When you claim a listing, we keep your account, the note you wrote and our decision, and we may send you an e-mail about it. When you manage a listing, your changes are kept for review before they are published.', 'flotille-manifest' ) . '</p>';
		$text .= '<p>' . ( Address::load_after_click()
			? esc_html__( 'Maps on our pages are loaded from OpenStreetMap or CARTO only when you click "Show the map"; these services then receive your IP address. If you tick "Remember for this site", your browser keeps that choice (in its local storage, not a cookie) and shows our maps at once on your next visits.', 'flotille-manifest' )
			: esc_html__( 'Maps on our pages are loaded from OpenStreetMap or CARTO, which receive your IP address when your browser shows them.', 'flotille-manifest' ) ) . ' ' . esc_html__( 'Addresses typed in a listing, by you or by our team, are looked up with the Photon service, which receives the address typed, the language and the web address of this site.', 'flotille-manifest' ) . '</p>';
		$text .= '<p>' . esc_html__( 'You can ask for an export or the deletion of your claims and pending edits; listings you manage are then handed back to us, and their content is kept.', 'flotille-manifest' ) . '</p>';

		wp_add_privacy_policy_content(
			/* translators: %s: plugin name. */
			sprintf( __( '%s: Directory', 'flotille-manifest' ), 'Flotille Manifest' ),
			wp_kses_post( $text )
		);
	}
}
