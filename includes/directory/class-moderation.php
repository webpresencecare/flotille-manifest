<?php
/**
 * The "Claims & edits" review screen: approve/reject listing claims and
 * apply/discard members' pending edits.
 *
 * Server-rendered (no React) — it is a short moderation queue, not an authoring
 * surface. Actions post to `admin-post.php` with nonces and the
 * `edit_others_flotille_mani_entries` capability.
 *
 * @package Flotille\Manifest\Directory
 */

declare( strict_types=1 );

namespace Flotille\Manifest\Directory;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and renders the claim / pending-edit review screen.
 *
 * @phpstan-import-type ClaimRow from Claims
 */
class Moderation {

	/**
	 * Submenu slug.
	 */
	public const SLUG = 'flotille-manifest-review';

	/**
	 * Capability required to review.
	 */
	private const CAP = 'edit_others_flotille_mani_entries';

	/**
	 * Wire hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 20 );
		add_action( 'admin_post_flotille_manifest_claim_decide', array( __CLASS__, 'handle_claim' ) );
		add_action( 'admin_post_flotille_manifest_edit_decide', array( __CLASS__, 'handle_edit' ) );
	}

	/**
	 * How many items are waiting (claims + pending edits).
	 *
	 * @return int
	 */
	public static function queue_count(): int {
		return count( Claims::pending() ) + count( Claims::pending( 200, 'join' ) ) + count( Claims::pending( 200, 'sponsor' ) ) + count( Member_Edits::entries_with_pending() );
	}

	/**
	 * Add the submenu with a count bubble.
	 *
	 * @return void
	 */
	public static function menu(): void {
		$count = self::queue_count();
		$title = __( 'Claims &amp; edits', 'flotille-manifest' );
		if ( $count > 0 ) {
			$title .= ' <span class="awaiting-mod"><span class="pending-count">' . (int) $count . '</span></span>';
		}

		add_submenu_page(
			'edit.php?post_type=' . Post_Types::POST_TYPE,
			__( 'Claims & edits', 'flotille-manifest' ),
			$title,
			self::CAP,
			self::SLUG,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Render the review screen.
	 *
	 * @return void
	 */
	public static function render(): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You cannot review directory claims.', 'flotille-manifest' ) );
		}

		echo '<div class="wrap"><h1>' . esc_html__( 'Directory claims & edits', 'flotille-manifest' ) . '</h1>';

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only status flash.
		$done = isset( $_GET['done'] ) ? sanitize_key( wp_unslash( $_GET['done'] ) ) : '';
		if ( $done ) {
			wp_admin_notice(
				esc_html( self::flash_text( $done ) ),
				array(
					'type'        => 'success',
					'dismissible' => true,
				)
			);
		}

		self::render_joins();
		self::render_sponsors();
		self::render_claims();
		self::render_pending_edits();

		echo '</div>';
	}

	/**
	 * Requests to join the directory: who, when, their note; Approve (they become Directory Members) or Reject.
	 *
	 * @return void
	 */
	private static function render_joins(): void {
		$joins = Claims::pending( 200, 'join' );

		echo '<h2>' . esc_html__( 'Requests to join', 'flotille-manifest' ) . '</h2>';
		if ( empty( $joins ) ) {
			echo '<p>' . esc_html__( 'No requests to join awaiting review.', 'flotille-manifest' ) . '</p>';
			return;
		}

		echo '<table class="widefat striped"><thead><tr>';
		echo '<th>' . esc_html__( 'Requested by', 'flotille-manifest' ) . '</th>';
		echo '<th>' . esc_html__( 'When', 'flotille-manifest' ) . '</th>';
		echo '<th>' . esc_html__( 'Note', 'flotille-manifest' ) . '</th>';
		echo '<th>' . esc_html__( 'Action', 'flotille-manifest' ) . '</th>';
		echo '</tr></thead><tbody>';
		foreach ( $joins as $join ) {
			$user = get_userdata( (int) $join->user_id );
			echo '<tr><td>';
			echo $user ? esc_html( $user->display_name . ' <' . $user->user_email . '>' ) : esc_html__( '(deleted user)', 'flotille-manifest' );
			echo '</td><td>' . esc_html( self::ago( (string) $join->created ) ) . '</td>';
			echo '<td>' . esc_html( (string) $join->note ) . '</td><td>';
			self::decision_button( 'flotille_manifest_claim_decide', (int) $join->id, 'approve', __( 'Approve', 'flotille-manifest' ), true );
			self::reject_form( (int) $join->id );
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * Sponsor requests: waiting for review (Approve, Reject), then waiting for payment (Mark as paid, for a payment
	 * arranged with the site; FluentCart payments mark themselves).
	 *
	 * @return void
	 */
	private static function render_sponsors(): void {
		$rows = array_merge( Claims::pending( 200, 'sponsor' ), Claims::by_status( Claims::STATUS_APPROVED, 200, 'sponsor' ) );

		echo '<h2>' . esc_html__( 'Sponsor requests', 'flotille-manifest' ) . '</h2>';
		if ( empty( $rows ) ) {
			echo '<p>' . esc_html__( 'No sponsor requests awaiting review or payment.', 'flotille-manifest' ) . '</p>';
			return;
		}

		echo '<table class="widefat striped"><thead><tr>';
		echo '<th>' . esc_html__( 'Listing', 'flotille-manifest' ) . '</th>';
		echo '<th>' . esc_html__( 'Requested by', 'flotille-manifest' ) . '</th>';
		echo '<th>' . esc_html__( 'Status', 'flotille-manifest' ) . '</th>';
		echo '<th>' . esc_html__( 'Note', 'flotille-manifest' ) . '</th>';
		echo '<th>' . esc_html__( 'Action', 'flotille-manifest' ) . '</th>';
		echo '</tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$user = get_userdata( (int) $row->user_id );
			$pay  = Sponsors::pay( (int) $row->entry_id );
			echo '<tr><td><a href="' . esc_url( (string) get_permalink( (int) $row->entry_id ) ) . '">' . esc_html( get_the_title( (int) $row->entry_id ) ) . '</a></td><td>';
			echo $user ? esc_html( $user->display_name . ' <' . $user->user_email . '>' ) : esc_html__( '(deleted user)', 'flotille-manifest' );
			echo '</td><td>';
			if ( Claims::STATUS_PENDING === (string) $row->status ) {
				echo esc_html( self::ago( (string) $row->created ) );
			} else {
				echo esc_html(
					sprintf(
						/* translators: 1: amount, 2: date. */
						__( 'Approved: %1$s due by %2$s', 'flotille-manifest' ),
						\Flotille\Manifest\Payments::amount_text( $pay['amount'] ),
						wp_date( (string) get_option( 'date_format' ), $pay['pay_by'] )
					)
				);
				if ( $pay['order'] > 0 ) {
					/* translators: %d: FluentCart order number. */
					echo '<br>' . esc_html( sprintf( __( 'FluentCart order #%d', 'flotille-manifest' ), $pay['order'] ) );
				}
			}
			foreach ( \Flotille\Manifest\Payments::unmatched( 'sponsor', (int) $row->id ) as $unmatched ) {
				echo '<br><strong>' . esc_html(
					sprintf(
						/* translators: %d: FluentCart order number. */
						__( 'FluentCart order #%d paid after this request stopped waiting for payment: give the sponsor status by hand, or refund the order.', 'flotille-manifest' ),
						$unmatched
					)
				) . '</strong>';
			}
			echo '</td><td>' . esc_html( (string) $row->note ) . '</td><td>';
			if ( Claims::STATUS_PENDING === (string) $row->status ) {
				self::decision_button( 'flotille_manifest_claim_decide', (int) $row->id, 'approve', __( 'Approve', 'flotille-manifest' ), true );
				self::reject_form( (int) $row->id );
			} elseif ( current_user_can( 'manage_options' ) ) {
				// Money: the site's administrators only, as on the wall's requests.
				self::decision_button( 'flotille_manifest_claim_decide', (int) $row->id, 'paid', __( 'Mark as paid', 'flotille-manifest' ), true );
			}
			echo '</td></tr>';
		}//end foreach
		echo '</tbody></table>';
	}

	/**
	 * The Reject form of a claim or join request: an optional reason, emailed.
	 *
	 * @param int $id Claim or join request id.
	 * @return void
	 */
	private static function reject_form( int $id ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin-top:6px">';
		wp_nonce_field( 'flotille_manifest_claim_decide_' . $id );
		echo '<input type="hidden" name="action" value="flotille_manifest_claim_decide">';
		printf( '<input type="hidden" name="id" value="%d">', (int) $id );
		echo '<input type="hidden" name="verb" value="reject">';
		printf(
			'<label><span class="screen-reader-text">%1$s</span><input type="text" name="note" class="regular-text" style="max-width:190px" placeholder="%1$s"></label> ',
			esc_attr__( 'Reason (optional, emailed)', 'flotille-manifest' )
		);
		echo '<button type="submit" class="button button-link-delete">' . esc_html__( 'Reject', 'flotille-manifest' ) . '</button>';
		echo '</form>';
	}

	/**
	 * Claim queue table.
	 *
	 * @return void
	 */
	private static function render_claims(): void {
		$claims = Claims::pending();

		echo '<h2>' . esc_html__( 'Listing claims', 'flotille-manifest' ) . '</h2>';

		if ( empty( $claims ) ) {
			echo '<p>' . esc_html__( 'No claims awaiting review.', 'flotille-manifest' ) . '</p>';
			return;
		}

		echo '<table class="widefat striped"><thead><tr>';
		echo '<th>' . esc_html__( 'Listing', 'flotille-manifest' ) . '</th>';
		echo '<th>' . esc_html__( 'Requested by', 'flotille-manifest' ) . '</th>';
		echo '<th>' . esc_html__( 'When', 'flotille-manifest' ) . '</th>';
		echo '<th>' . esc_html__( 'Note', 'flotille-manifest' ) . '</th>';
		echo '<th>' . esc_html__( 'Action', 'flotille-manifest' ) . '</th>';
		echo '</tr></thead><tbody>';

		foreach ( $claims as $claim ) {
			$entry = get_post( (int) $claim->entry_id );
			$user  = get_userdata( (int) $claim->user_id );

			echo '<tr><td>';
			if ( $entry ) {
				printf(
					'<a href="%s">%s</a>',
					esc_url( (string) get_edit_post_link( $entry->ID ) ),
					esc_html( get_the_title( $entry ) )
				);
			} else {
				echo esc_html__( '(deleted entry)', 'flotille-manifest' );
			}
			echo '</td><td>';
			echo $user ? esc_html( $user->display_name . ' <' . $user->user_email . '>' ) : esc_html__( '(deleted user)', 'flotille-manifest' );
			echo '</td><td>' . esc_html( self::ago( (string) $claim->created ) ) . '</td>';
			echo '<td>' . esc_html( (string) $claim->note ) . '</td>';
			echo '<td>';
			$grant_extra = '';
			if ( Entitlement::grant_tag_available() ) {
				foreach ( Entitlement::edit_tag_options() as $tag ) {
					$grant_extra .= '<label style="display:block;margin:4px 0;font-weight:normal">'
						. '<input type="checkbox" name="grant_tags[]" value="' . (int) $tag['id'] . '" checked>'
						. ' '
						. sprintf(
							/* translators: %s: FluentCRM tag name. */
							esc_html__( 'Add the "%s" tag to this contact in FluentCRM', 'flotille-manifest' ),
							esc_html( $tag['label'] )
						)
						. '</label>';
				}
			}
			self::decision_button( 'flotille_manifest_claim_decide', (int) $claim->id, 'approve', __( 'Approve', 'flotille-manifest' ), true, $grant_extra );
			self::reject_form( (int) $claim->id );
			echo '</td></tr>';
		}//end foreach

		echo '</tbody></table>';
	}

	/**
	 * Pending member-edit review, with a per-field diff.
	 *
	 * @return void
	 */
	private static function render_pending_edits(): void {
		$entries = Member_Edits::entries_with_pending();

		echo '<h2 style="margin-top:2em">' . esc_html__( 'Pending listing edits', 'flotille-manifest' ) . '</h2>';

		if ( empty( $entries ) ) {
			echo '<p>' . esc_html__( 'No edits awaiting review.', 'flotille-manifest' ) . '</p>';
			return;
		}

		foreach ( $entries as $entry_id ) {
			$blob = Member_Edits::pending( $entry_id );
			if ( null === $blob ) {
				continue;
			}
			$editor = get_userdata( (int) ( $blob['submitted_by'] ?? 0 ) );

			echo '<div style="margin:1em 0;padding:1em;border:1px solid #dcdcde;background:#fff">';
			printf(
				'<h3 style="margin-top:0"><a href="%s">%s</a></h3>',
				esc_url( (string) get_edit_post_link( $entry_id ) ),
				esc_html( get_the_title( $entry_id ) )
			);
			printf(
				'<p class="description">%s</p>',
				esc_html(
					sprintf(
						/* translators: 1: user name, 2: relative time. */
						__( 'Submitted by %1$s, %2$s.', 'flotille-manifest' ),
						$editor ? $editor->display_name : __( 'a member', 'flotille-manifest' ),
						self::ago( (string) ( $blob['submitted_at'] ?? '' ) )
					)
				)
			);

			// Fixed layout + wrapping anywhere: long values (URLs, addresses) stay inside the box.
			echo '<table class="widefat striped" style="table-layout:fixed;overflow-wrap:anywhere"><thead><tr>';
			echo '<th style="width:14%">' . esc_html__( 'Field', 'flotille-manifest' ) . '</th>';
			echo '<th>' . esc_html__( 'Current', 'flotille-manifest' ) . '</th>';
			echo '<th>' . esc_html__( 'Proposed', 'flotille-manifest' ) . '</th>';
			echo '</tr></thead><tbody>';

			foreach ( Member_Edits::diff( $entry_id ) as $row ) {
				echo '<tr><td><strong>' . esc_html( $row['label'] ) . '</strong></td>';
				echo '<td><del>' . wp_kses_post( self::snippet( $row['old'] ) ) . '</del></td>';
				echo '<td><ins>' . wp_kses_post( self::snippet( $row['new'] ) ) . '</ins></td></tr>';
			}

			echo '</tbody></table><p>';
			self::decision_button( 'flotille_manifest_edit_decide', $entry_id, 'apply', __( 'Apply changes', 'flotille-manifest' ), true );
			echo ' ';
			self::decision_button( 'flotille_manifest_edit_decide', $entry_id, 'discard', __( 'Discard', 'flotille-manifest' ), false );
			echo '</p></div>';
		}//end foreach
	}

	/**
	 * A one-button mini-form posting to admin-post.php.
	 *
	 * @param string $action  admin_post action.
	 * @param int    $id      Claim id or entry id.
	 * @param string $verb    approve|reject|apply|discard.
	 * @param string $label   Button label.
	 * @param bool   $primary Style as primary.
	 * @param string $extra   Extra pre-escaped markup (e.g. a checkbox) rendered
	 *                        between the nonce field and the submit button.
	 * @return void
	 */
	private static function decision_button( string $action, int $id, string $verb, string $label, bool $primary, string $extra = '' ): void {
		printf(
			'<form method="post" action="%s" style="display:inline">',
			esc_url( admin_url( 'admin-post.php' ) )
		);
		wp_nonce_field( $action . '_' . $id );
		printf( '<input type="hidden" name="action" value="%s">', esc_attr( $action ) );
		printf( '<input type="hidden" name="id" value="%d">', (int) $id );
		printf( '<input type="hidden" name="verb" value="%s">', esc_attr( $verb ) );
		echo $extra; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- caller pre-escapes.
		printf(
			'<button type="submit" class="button %s">%s</button>',
			$primary ? 'button-primary' : 'button-link-delete',
			esc_html( $label )
		);
		echo '</form>';
	}

	/**
	 * Handle an approve/reject claim decision.
	 *
	 * @return void
	 */
	public static function handle_claim(): void {
		$id   = isset( $_POST['id'] ) ? (int) $_POST['id'] : 0;
		$verb = isset( $_POST['verb'] ) ? sanitize_key( wp_unslash( $_POST['verb'] ) ) : '';

		check_admin_referer( 'flotille_manifest_claim_decide_' . $id );
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You cannot review directory claims.', 'flotille-manifest' ) );
		}

		$reason     = isset( $_POST['note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['note'] ) ) : '';
		$grant_tags = isset( $_POST['grant_tags'] ) && is_array( $_POST['grant_tags'] )
			? array_map( 'absint', wp_unslash( $_POST['grant_tags'] ) )
			: array();

		$claim = Claims::get( $id );
		$kind  = $claim && Joins::is_join( $claim ) ? 'join' : 'claim';
		$kind  = $claim && Sponsors::is_sponsor_row( $claim ) ? 'sponsor' : $kind;
		if ( 'paid' === $verb ) {
			$done = 'sponsor' === $kind && current_user_can( 'manage_options' ) && Sponsors::mark_paid( $id, 0 );
			self::redirect_back( $done ? 'sponsor_paid' : 'error' );
		}
		if ( 'approve' === $verb ) {
			$result = Claims::approve( $id, get_current_user_id() );
			if ( ! is_wp_error( $result ) && $claim ) {
				foreach ( $grant_tags as $tag_id ) {
					Entitlement::set_edit_tag( (int) $claim->user_id, (int) $tag_id, true );
				}
			}
		} else {
			$result = Claims::reject( $id, get_current_user_id(), $reason );
		}

		self::redirect_back( is_wp_error( $result ) ? 'error' : $kind . ( 'approve' === $verb ? '_approved' : '_rejected' ) );
	}

	/**
	 * Handle an apply/discard pending-edit decision.
	 *
	 * @return void
	 */
	public static function handle_edit(): void {
		$id   = isset( $_POST['id'] ) ? (int) $_POST['id'] : 0;
		$verb = isset( $_POST['verb'] ) ? sanitize_key( wp_unslash( $_POST['verb'] ) ) : '';

		check_admin_referer( 'flotille_manifest_edit_decide_' . $id );
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You cannot review directory edits.', 'flotille-manifest' ) );
		}

		if ( 'apply' === $verb ) {
			Member_Edits::apply( $id, get_current_user_id() );
			self::redirect_back( 'edit_applied' );
		}

		Member_Edits::discard( $id, get_current_user_id() );
		self::redirect_back( 'edit_discarded' );
	}

	/**
	 * Redirect back to the review screen with a status flag.
	 *
	 * @param string $done Status key.
	 * @return void
	 */
	private static function redirect_back( string $done ): void {
		wp_safe_redirect(
			add_query_arg(
				array(
					'post_type' => Post_Types::POST_TYPE,
					'page'      => self::SLUG,
					'done'      => $done,
				),
				admin_url( 'edit.php' )
			)
		);
		exit;
	}

	/**
	 * Human text for a status flag.
	 *
	 * @param string $done Status key.
	 * @return string
	 */
	private static function flash_text( string $done ): string {
		switch ( $done ) {
			case 'claim_approved':
				return __( 'Claim approved — the member now manages that listing.', 'flotille-manifest' );
			case 'claim_rejected':
				return __( 'Claim rejected.', 'flotille-manifest' );
			case 'join_approved':
				return __( 'Request approved: the person is now a Directory Member and can add or claim entries.', 'flotille-manifest' );
			case 'join_rejected':
				return __( 'Request to join rejected.', 'flotille-manifest' );
			case 'sponsor_approved':
				return __( 'Sponsor request approved: the member was sent what to pay (nothing due: the entry is a sponsor now).', 'flotille-manifest' );
			case 'sponsor_rejected':
				return __( 'Sponsor request rejected.', 'flotille-manifest' );
			case 'sponsor_paid':
				return __( 'Marked as paid: the entry is a sponsor for the period.', 'flotille-manifest' );
			case 'edit_applied':
				return __( 'Changes applied to the listing.', 'flotille-manifest' );
			case 'edit_discarded':
				return __( 'Pending changes discarded.', 'flotille-manifest' );
			case 'error':
				return __( 'That action could not be completed.', 'flotille-manifest' );
			default:
				return '';
		}//end switch
	}

	/**
	 * Short "x ago" from a GMT datetime string.
	 *
	 * @param string $mysql_gmt GMT datetime.
	 * @return string
	 */
	private static function ago( string $mysql_gmt ): string {
		$ts = strtotime( $mysql_gmt . ' UTC' );
		if ( ! $ts ) {
			return '';
		}

		return sprintf(
			/* translators: %s: human time diff. */
			__( '%s ago', 'flotille-manifest' ),
			human_time_diff( $ts, time() )
		);
	}

	/**
	 * Trim a value for the diff cells.
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	private static function snippet( string $value ): string {
		$value = trim( wp_strip_all_tags( $value ) );
		if ( '' === $value ) {
			return '<em>' . esc_html__( '(empty)', 'flotille-manifest' ) . '</em>';
		}

		return esc_html( mb_strimwidth( $value, 0, 300, '…' ) );
	}
}
