<?php
/**
 * Admin surface: the "Pixel Wall" top-level menu (a preview mini-map + stats),
 * and the Approve / Release / Mark as paid actions on the Requests list.
 *
 * @package Flotille\Manifest\Wall
 */

declare( strict_types=1 );

namespace Flotille\Manifest\Wall;

use Flotille\Manifest\Menu;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin controller.
 */
class Admin {

	const APPROVE_ACTION = 'flotille_manifest_wall_approve';
	const RELEASE_ACTION = 'flotille_manifest_wall_release';
	const PAID_ACTION    = 'flotille_manifest_wall_paid';
	const NOTICE_KEY     = 'flotille_manifest_wall_notice';

	/**
	 * Wire hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 9 );
		// After core has attached the Placements / Requests submenus (priority 10).
		add_action( 'admin_menu', array( __CLASS__, 'menu_late' ), 11 );

		add_filter( 'post_row_actions', array( __CLASS__, 'row_actions' ), 10, 2 );
		add_action( 'admin_post_' . self::APPROVE_ACTION, array( __CLASS__, 'handle_action' ) );
		add_action( 'admin_post_' . self::RELEASE_ACTION, array( __CLASS__, 'handle_action' ) );
		add_action( 'admin_post_' . self::PAID_ACTION, array( __CLASS__, 'handle_action' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_action( 'add_meta_boxes_' . Post_Types::REQUEST, array( __CLASS__, 'add_request_box' ) );

		// Keep the plugin's menu open and "Wall categories" highlighted on the category screens.
		add_filter( 'parent_file', array( __CLASS__, 'taxonomy_parent_file' ) );
		add_filter( 'submenu_file', array( __CLASS__, 'taxonomy_submenu_file' ) );
	}

	/**
	 * Submenu slug for the Categories screen (must match the add_submenu_page
	 * slug and the submenu_file value exactly).
	 *
	 * @return non-falsy-string
	 */
	private static function category_screen(): string {
		return 'edit-tags.php?taxonomy=' . Post_Types::TAX_CATEGORY . '&post_type=' . Post_Types::PLACEMENT;
	}

	/**
	 * Register the menu and its screens.
	 *
	 * @return void
	 */
	public static function menu(): void {
		$parent = Menu::parent();
		// Without the Directory, the wall's overview is the plugin's menu.
		if ( Post_Types::MENU_SLUG === $parent ) {
			add_menu_page(
				Menu::TITLE,
				Menu::TITLE,
				'manage_options',
				$parent,
				array( __CLASS__, 'render_overview' ),
				Menu::ICON,
				Menu::POSITION
			);
		}
		add_submenu_page(
			$parent,
			__( 'Pixel Wall', 'flotille-manifest' ),
			__( 'Pixel Wall', 'flotille-manifest' ),
			'manage_options',
			Post_Types::MENU_SLUG,
			array( __CLASS__, 'render_overview' )
		);
	}

	/**
	 * Submenu items that should sit after the Placements / Requests links that
	 * core adds at priority 10.
	 *
	 * @return void
	 */
	public static function menu_late(): void {
		$tax = get_taxonomy( Post_Types::TAX_CATEGORY );
		add_submenu_page(
			Menu::parent(),
			__( 'Wall categories', 'flotille-manifest' ),
			__( 'Wall categories', 'flotille-manifest' ),
			$tax ? $tax->cap->manage_terms : 'manage_categories',
			self::category_screen()
		);
	}

	/**
	 * Keep the plugin's menu open on the
	 * category list / edit screens.
	 *
	 * @param string $parent_file Current parent file.
	 * @return string
	 */
	public static function taxonomy_parent_file( $parent_file ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && Post_Types::TAX_CATEGORY === $screen->taxonomy
			&& in_array( $screen->base, array( 'edit-tags', 'term' ), true ) ) {
			return Menu::parent();
		}
		return $parent_file;
	}

	/**
	 * Highlight the Categories submenu item on the category screens.
	 *
	 * @param string|null $submenu_file Current submenu file.
	 * @return string|null
	 */
	public static function taxonomy_submenu_file( $submenu_file ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && Post_Types::TAX_CATEGORY === $screen->taxonomy
			&& in_array( $screen->base, array( 'edit-tags', 'term' ), true ) ) {
			return self::category_screen();
		}
		return $submenu_file;
	}

	// ---- Overview / preview ----

	/**
	 * Render the overview screen: a scaled preview and occupancy stats.
	 *
	 * @return void
	 */
	public static function render_overview(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$s          = Settings::all();
		$canvas_w   = (int) $s['canvas_w'];
		$canvas_h   = (int) $s['canvas_h'];
		$placements = Post_Types::get_placements();
		$reserved   = Post_Types::get_reserved_requests();

		$scale   = $canvas_w > 0 ? min( 0.5, 480 / $canvas_w ) : 0.5;
		$live_px = 0;
		$counts  = array(
			Post_Types::STATE_LIVE      => 0,
			Post_Types::STATE_RESERVED  => 0,
			Post_Types::STATE_SCHEDULED => 0,
			Post_Types::STATE_EXPIRED   => 0,
		);
		foreach ( $placements as $p ) {
			if ( isset( $counts[ $p['state'] ] ) ) {
				++$counts[ $p['state'] ];
			}
			if ( Post_Types::STATE_LIVE === $p['state'] ) {
				$live_px += max( 0, $p['w'] ) * max( 0, $p['h'] );
			}
		}
		$total_px = $canvas_w * $canvas_h;
		$pct      = $total_px > 0 ? round( 100 * $live_px / $total_px, 1 ) : 0;

		echo '<div class="wrap">';
		echo '<h1>' . esc_html__( 'Pixel Wall Overview', 'flotille-manifest' ) . '</h1>';

		echo '<p>';
		printf(
			/* translators: 1: live, 2: reserved placements, 3: scheduled, 4: expired, 5: reserved requests, 6: pixels used, 7: total, 8: percent. */
			esc_html__( '%1$d live · %2$d reserved · %3$d scheduled · %4$d expired · %5$d requests waiting · %6$s / %7$s px used (%8$s%%)', 'flotille-manifest' ),
			(int) $counts[ Post_Types::STATE_LIVE ],
			(int) $counts[ Post_Types::STATE_RESERVED ],
			(int) $counts[ Post_Types::STATE_SCHEDULED ],
			(int) $counts[ Post_Types::STATE_EXPIRED ],
			count( $reserved ),
			esc_html( number_format_i18n( $live_px ) ),
			esc_html( number_format_i18n( $total_px ) ),
			esc_html( (string) $pct )
		);
		echo '</p>';

		printf(
			'<div style="position:relative;width:%1$dpx;height:%2$dpx;border:1px solid #c3c4c7;background:#fff;background-image:linear-gradient(to right,#eee 1px,transparent 1px),linear-gradient(to bottom,#eee 1px,transparent 1px);background-size:%3$dpx %3$dpx">',
			(int) round( $canvas_w * $scale ),
			(int) round( $canvas_h * $scale ),
			(int) max( 4, round( 50 * $scale ) )
		);

		$state_colour = array(
			Post_Types::STATE_LIVE      => '#1a7f37',
			Post_Types::STATE_RESERVED  => '#e0a500',
			Post_Types::STATE_SCHEDULED => '#2271b1',
			Post_Types::STATE_EXPIRED   => '#d18e8e',
		);
		foreach ( $placements as $p ) {
			$colour = $state_colour[ $p['state'] ] ?? '#c3c4c7';
			printf(
				'<span title="%5$s" style="position:absolute;left:%1$dpx;top:%2$dpx;width:%3$dpx;height:%4$dpx;background:%6$s;border:1px solid rgba(0,0,0,.25)"></span>',
				(int) round( $p['x'] * $scale ),
				(int) round( $p['y'] * $scale ),
				(int) round( $p['w'] * $scale ),
				(int) round( $p['h'] * $scale ),
				esc_attr( '' !== $p['link_name'] ? $p['link_name'] : get_the_title( $p['id'] ) ),
				esc_attr( $colour )
			);
		}
		foreach ( $reserved as $r ) {
			printf(
				'<span style="position:absolute;left:%1$dpx;top:%2$dpx;width:%3$dpx;height:%4$dpx;background:rgba(240,198,116,.6);border:1px dashed #9a6b00"></span>',
				(int) round( $r['x'] * $scale ),
				(int) round( $r['y'] * $scale ),
				(int) round( $r['w'] * $scale ),
				(int) round( $r['h'] * $scale )
			);
		}
		echo '</div>';

		printf(
			'<p style="margin-top:16px"><a class="button" href="%s">%s</a> <a class="button" href="%s">%s</a> <a class="button button-primary" href="%s">%s</a></p>',
			esc_url( admin_url( 'edit.php?post_type=' . Post_Types::REQUEST ) ),
			esc_html__( 'Review requests', 'flotille-manifest' ),
			esc_url( admin_url( 'edit.php?post_type=' . Post_Types::PLACEMENT ) ),
			esc_html__( 'Manage placements', 'flotille-manifest' ),
			esc_url( admin_url( 'post-new.php?post_type=' . Post_Types::PLACEMENT ) ),
			esc_html__( 'Add placement', 'flotille-manifest' )
		);
		echo '</div>';
	}

	// ---- Settings screen ----

	// ---- Row actions + handlers ----

	/**
	 * Add Approve / Release / Mark as paid links to request rows.
	 *
	 * @param array<string, string> $actions Existing row actions.
	 * @param \WP_Post              $post    Row post.
	 * @return array<string, string>
	 */
	public static function row_actions( array $actions, \WP_Post $post ): array {
		if ( Post_Types::REQUEST !== $post->post_type ) {
			return $actions;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return $actions;
		}

		foreach ( self::actions_for( $post->ID ) as $action => $label ) {
			$style              = self::RELEASE_ACTION === $action ? ' style="color:#b32d2e"' : '';
			$actions[ $action ] = '<a href="' . esc_url( self::action_url( $action, $post->ID ) ) . '"' . $style . '>' . esc_html( $label ) . '</a>';
		}

		return $actions;
	}

	// ---- Request details ----

	/**
	 * The actions a request offers now, by admin-post action: Approve and Release while it waits for review; Mark as
	 * paid and Release while it waits for payment.
	 *
	 * @param int $request_id Request id.
	 * @return array<string, string>
	 */
	public static function actions_for( int $request_id ): array {
		switch ( Requests::status( $request_id ) ) {
			case Post_Types::STATUS_RESERVED:
				return array(
					self::APPROVE_ACTION => __( 'Approve', 'flotille-manifest' ),
					self::RELEASE_ACTION => __( 'Release', 'flotille-manifest' ),
				);
			case Post_Types::STATUS_APPROVED:
				return array(
					self::PAID_ACTION    => __( 'Mark as paid', 'flotille-manifest' ),
					self::RELEASE_ACTION => __( 'Release', 'flotille-manifest' ),
				);
			default:
				return array();
		}
	}

	/**
	 * Handles Approve, Release and Mark as paid (admin-post, nonce, the site's administrators).
	 *
	 * @return never
	 */
	public static function handle_action(): never {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- checked by check_admin_referer() below.
		$action     = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
		$request_id = isset( $_GET['request'] ) ? absint( $_GET['request'] ) : 0;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( ! current_user_can( Post_Types::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'flotille-manifest' ) );
		}
		check_admin_referer( $action . '_' . $request_id );

		$back = $request_id ? (string) get_edit_post_link( $request_id, 'raw' ) : '';
		$list = admin_url( 'edit.php?post_type=' . Post_Types::REQUEST );
		if ( Post_Types::REQUEST !== get_post_type( $request_id ) || ! array_key_exists( $action, self::actions_for( $request_id ) ) ) {
			self::redirect_with_notice( 'error', __( 'This request cannot do that now.', 'flotille-manifest' ), $list );
		}

		if ( self::APPROVE_ACTION === $action ) {
			$placement = Requests::approve( $request_id );
			if ( is_wp_error( $placement ) ) {
				self::redirect_with_notice( 'error', $placement->get_error_message(), '' !== $back ? $back : $list );
			}
			$message = Post_Types::STATUS_PAID === Requests::status( $request_id )
				? __( 'Approved. Nothing to pay: the logo is live.', 'flotille-manifest' )
				: __( 'Approved. The area is held for the member, who was sent the payment link. The logo goes live once paid (or when you mark it paid).', 'flotille-manifest' );
			self::redirect_with_notice( 'success', $message, '' !== $back ? $back : $list );
		}
		if ( self::PAID_ACTION === $action ) {
			Requests::mark_paid( $request_id, 0 );
			self::redirect_with_notice( 'success', __( 'Marked as paid: the logo is live.', 'flotille-manifest' ), '' !== $back ? $back : $list );
		}
		Requests::release( $request_id );
		self::redirect_with_notice( 'success', __( 'Request released: the area is free again.', 'flotille-manifest' ), $list );
	}

	/**
	 * Register the details box on the request screen.
	 *
	 * @return void
	 */
	public static function add_request_box(): void {
		add_meta_box(
			'flotille-manifest-wall-request-details',
			__( 'Request details', 'flotille-manifest' ),
			array( __CLASS__, 'render_request_box' ),
			Post_Types::REQUEST,
			'normal',
			'high'
		);
	}

	/**
	 * The request: who, which entry, the area, the status and payment, and the next actions.
	 *
	 * @param \WP_Post $post Request.
	 * @return void
	 */
	public static function render_request_box( \WP_Post $post ): void {
		$id    = $post->ID;
		$meta  = static fn( string $key ): string => (string) get_post_meta( $id, $key, true );
		$rows  = array();
		$entry = (int) $meta( Post_Types::META_ENTRY );
		$user  = get_userdata( (int) $meta( Post_Types::META_USER ) );

		$state = esc_html( Post_Types::request_status_label( $meta( Post_Types::META_STATUS ) ) );
		$pid   = (int) $meta( Post_Types::META_PLACEMENT );
		if ( $pid && get_post( $pid ) ) {
			$state .= ' → <a href="' . esc_url( (string) get_edit_post_link( $pid ) ) . '">' . esc_html( get_the_title( $pid ) ) . '</a>';
		}
		$rows[] = array( __( 'Status', 'flotille-manifest' ), $state );
		if ( $entry > 0 ) {
			$rows[] = array( __( 'Directory entry', 'flotille-manifest' ), '<a href="' . esc_url( (string) get_permalink( $entry ) ) . '">' . esc_html( get_the_title( $entry ) ) . '</a>' );
		}
		if ( $user ) {
			$rows[] = array( __( 'Member', 'flotille-manifest' ), esc_html( $user->display_name ) . ' &lt;<a href="' . esc_url( 'mailto:' . $user->user_email ) . '">' . esc_html( $user->user_email ) . '</a>&gt;' );
		}
		$rows[] = array(
			__( 'Area', 'flotille-manifest' ),
			esc_html(
				sprintf(
					/* translators: 1: x, 2: y, 3: width, 4: height (pixels). */
					__( 'x %1$d, y %2$d · %3$d × %4$d px', 'flotille-manifest' ),
					(int) $meta( Post_Types::META_X ),
					(int) $meta( Post_Types::META_Y ),
					(int) $meta( Post_Types::META_W ),
					(int) $meta( Post_Types::META_H )
				)
			),
		);
		if ( '' !== $meta( Post_Types::META_PRICE_QUOTE ) ) {
			$rows[] = array( __( 'Price when asked', 'flotille-manifest' ), esc_html( $meta( Post_Types::META_PRICE_QUOTE ) ) );
		}
		if ( '' !== $meta( Post_Types::META_AMOUNT ) ) {
			$rows[] = array( __( 'Amount due', 'flotille-manifest' ), esc_html( \Flotille\Manifest\Payments::amount_text( (float) $meta( Post_Types::META_AMOUNT ) ) ) );
		}
		$pay_by = (int) $meta( Post_Types::META_PAY_BY );
		if ( $pay_by > 0 && Post_Types::STATUS_APPROVED === $meta( Post_Types::META_STATUS ) ) {
			$rows[] = array( __( 'To pay by', 'flotille-manifest' ), esc_html( (string) wp_date( (string) get_option( 'date_format' ), $pay_by ) ) );
		}
		if ( (int) $meta( Post_Types::META_ORDER ) > 0 ) {
			$order_label = __( 'Order', 'flotille-manifest' );
			/* translators: %d: FluentCart order number. */
			$rows[] = array( $order_label, esc_html( sprintf( __( 'FluentCart order #%d', 'flotille-manifest' ), (int) $meta( Post_Types::META_ORDER ) ) ) );
		}
		foreach ( \Flotille\Manifest\Payments::unmatched( 'wall', (int) $post->ID ) as $unmatched ) {
			$rows[] = array(
				__( 'Payment to check', 'flotille-manifest' ),
				esc_html(
					sprintf(
						/* translators: %d: FluentCart order number. */
						__( 'FluentCart order #%d paid after this request stopped waiting for payment: give the area by hand, or refund the order.', 'flotille-manifest' ),
						$unmatched
					)
				),
			);
		}

		echo '<table class="widefat striped" style="border:0;box-shadow:none"><tbody>';
		foreach ( $rows as $row ) {
			printf( '<tr><th scope="row" style="width:30%%">%1$s</th><td>%2$s</td></tr>', esc_html( $row[0] ), wp_kses_post( $row[1] ) );
		}
		echo '</tbody></table>';

		$buttons = array();
		foreach ( self::actions_for( $id ) as $action => $label ) {
			$class     = self::RELEASE_ACTION === $action ? 'button' : 'button button-primary';
			$buttons[] = '<a class="' . esc_attr( $class ) . '" href="' . esc_url( self::action_url( $action, $id ) ) . '">' . esc_html( $label ) . '</a>';
		}
		if ( $buttons && current_user_can( Post_Types::CAPABILITY ) ) {
			echo '<p style="margin-top:16px">' . implode( ' ', $buttons ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
		}
	}

	/**
	 * Nonced admin-post URL of an action on a request.
	 *
	 * @param string $action     APPROVE_ACTION, RELEASE_ACTION or PAID_ACTION.
	 * @param int    $request_id Request ID.
	 * @return string
	 */
	private static function action_url( string $action, int $request_id ): string {
		return wp_nonce_url(
			admin_url( 'admin-post.php?action=' . $action . '&request=' . $request_id ),
			$action . '_' . $request_id
		);
	}

	// ---- Notices ----

	/**
	 * Stash a notice and redirect.
	 *
	 * @param string $type    'success' | 'error'.
	 * @param string $message Message text.
	 * @param string $to      Redirect URL.
	 * @return never
	 */
	private static function redirect_with_notice( string $type, string $message, string $to ): never {
		set_transient(
			self::NOTICE_KEY . '_' . get_current_user_id(),
			array(
				'type'    => $type,
				'message' => $message,
			),
			60
		);
		wp_safe_redirect( $to ? $to : admin_url() );
		exit;
	}

	/**
	 * The stashed notice of the current user, removed once taken (the placement
	 * block editor shows it as an editor notice; classic screens print it).
	 *
	 * @return array{type:string, message:string}|null
	 */
	public static function take_notice(): ?array {
		$key    = self::NOTICE_KEY . '_' . get_current_user_id();
		$notice = get_transient( $key );
		if ( ! $notice || ! is_array( $notice ) ) {
			return null;
		}
		delete_transient( $key );
		return array(
			'type'    => 'error' === ( $notice['type'] ?? '' ) ? 'error' : 'success',
			'message' => (string) ( $notice['message'] ?? '' ),
		);
	}

	/**
	 * Print a stashed notice.
	 *
	 * @return void
	 */
	public static function notices(): void {
		$notice = self::take_notice();
		if ( ! $notice ) {
			return;
		}

		wp_admin_notice(
			esc_html( (string) ( $notice['message'] ?? '' ) ),
			array(
				'type'        => 'error' === ( $notice['type'] ?? '' ) ? 'error' : 'success',
				'dismissible' => true,
			)
		);
	}
}
