<?php
/**
 * Privacy: the suggested privacy-policy text (members' requests and their
 * payment) and the personal-data exporter / eraser of a member's requests,
 * found by their account (Tools → Export / Erase Personal Data).
 *
 * @package Flotille\Manifest\Wall
 */

declare( strict_types=1 );

namespace Flotille\Manifest\Wall;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Privacy tools integration.
 */
class Privacy {

	/**
	 * Requests handled per exporter / eraser page.
	 */
	const PER_PAGE = 50;

	/**
	 * Wire hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'admin_init', array( __CLASS__, 'policy_content' ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
	}

	/**
	 * Suggested text for the site's privacy policy.
	 *
	 * @return void
	 */
	public static function policy_content(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text  = '<p>' . esc_html__( 'Members who choose an area on our sponsor wall send a request linked to their account and to their directory entry: we keep the area, the entry, who asked, the date, the amount due and, once paid, the order number of the payment. We use them to review the request, to show the logo of the entry on the wall for the period paid, and for our records.', 'flotille-manifest' ) . '</p>';
		$text .= '<p>' . esc_html__( 'Payments go through our shop (FluentCart), which keeps its own order records, or are arranged with us directly. The wall sets no cookie; it remembers the view you chose (whole wall, actual size or list) in your own browser only.', 'flotille-manifest' ) . '</p>';
		wp_add_privacy_policy_content( __( 'Flotille Manifest: Pixel Wall', 'flotille-manifest' ), wp_kses_post( $text ) );
	}

	/**
	 * Register the exporter.
	 *
	 * @param array<string, array<string, mixed>> $exporters Exporters.
	 * @return array<string, array<string, mixed>>
	 */
	public static function register_exporter( array $exporters ): array {
		$exporters['flotille-manifest-wall'] = array(
			'exporter_friendly_name' => __( 'Pixel Wall requests', 'flotille-manifest' ),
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
		$erasers['flotille-manifest-wall'] = array(
			'eraser_friendly_name' => __( 'Pixel Wall requests', 'flotille-manifest' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Requests sent by the account with this email address, one page of them.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page, from 1.
	 * @return int[] Request IDs.
	 */
	private static function request_ids( string $email, int $page ): array {
		$user = get_user_by( 'email', $email );
		if ( ! $user ) {
			return array();
		}
		$query = new \WP_Query(
			array(
				'post_type'      => Post_Types::REQUEST,
				'post_status'    => 'any',
				'fields'         => 'ids',
				'posts_per_page' => self::PER_PAGE,
				'paged'          => max( 1, $page ),
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'no_found_rows'  => true,
				// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- privacy request, run on demand.
				'meta_key'       => Post_Types::META_USER,
				'meta_value'     => (string) $user->ID,
				// phpcs:enable
			)
		);
		return array_map( static fn( $post ): int => $post instanceof \WP_Post ? $post->ID : (int) $post, (array) $query->posts );
	}

	/**
	 * Personal-data exporter callback.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page, from 1.
	 * @return array{data: array<int, array<string, mixed>>, done: bool}
	 */
	public static function export( $email, $page = 1 ): array {
		$email = sanitize_email( (string) $email );
		$ids   = '' !== $email ? self::request_ids( $email, (int) $page ) : array();
		$items = array();

		foreach ( $ids as $id ) {
			$data  = array(
				array(
					'name'  => __( 'Sent on', 'flotille-manifest' ),
					'value' => get_the_date( 'Y-m-d H:i', $id ),
				),
				array(
					'name'  => __( 'Area', 'flotille-manifest' ),
					'value' => sprintf(
						'%d, %d · %d × %d px',
						(int) get_post_meta( $id, Post_Types::META_X, true ),
						(int) get_post_meta( $id, Post_Types::META_Y, true ),
						(int) get_post_meta( $id, Post_Types::META_W, true ),
						(int) get_post_meta( $id, Post_Types::META_H, true )
					),
				),
				array(
					'name'  => __( 'Status', 'flotille-manifest' ),
					'value' => Post_Types::request_status_label( (string) get_post_meta( $id, Post_Types::META_STATUS, true ) ),
				),
			);
			$entry = (int) get_post_meta( $id, Post_Types::META_ENTRY, true );
			if ( $entry > 0 ) {
				$data[] = array(
					'name'  => __( 'Directory entry', 'flotille-manifest' ),
					'value' => get_the_title( $entry ),
				);
			}
			foreach ( array(
				Post_Types::META_AMOUNT => __( 'Amount due', 'flotille-manifest' ),
				Post_Types::META_ORDER  => __( 'Order', 'flotille-manifest' ),
			) as $key => $label ) {
				$value = (string) get_post_meta( $id, $key, true );
				if ( '' !== $value ) {
					$data[] = array(
						'name'  => $label,
						'value' => $value,
					);
				}
			}
			$items[] = array(
				'group_id'    => 'flotille-manifest-wall-requests',
				'group_label' => __( 'Pixel Wall requests', 'flotille-manifest' ),
				'item_id'     => 'flotille-manifest-wall-request-' . $id,
				'data'        => $data,
			);
		}//end foreach

		return array(
			'data' => $items,
			'done' => count( $ids ) < self::PER_PAGE,
		);
	}

	/**
	 * Personal-data eraser callback: the request keeps its area, entry, status
	 * and amounts (the wall's records) but loses who asked and the order.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page, from 1 (always the first: erased requests no
	 *                      longer match the person).
	 * @return array{items_removed: bool, items_retained: bool, messages: string[], done: bool}
	 */
	public static function erase( $email, $page = 1 ): array {
		unset( $page );
		$email = sanitize_email( (string) $email );
		$ids   = '' !== $email ? self::request_ids( $email, 1 ) : array();

		foreach ( $ids as $id ) {
			if ( $id < 1 ) {
				continue;
			}
			// The area, the entry and the amounts stay (the wall's records); who asked, and the order, go.
			foreach ( array( Post_Types::META_USER, Post_Types::META_ORDER ) as $key ) {
				delete_post_meta( $id, $key );
			}
			wp_update_post(
				array(
					'ID'         => $id,
					'post_title' => sprintf(
						/* translators: 1: x, 2: y, 3: width, 4: height (pixels). */
						__( 'Erased request: %1$d, %2$d (%3$d×%4$d)', 'flotille-manifest' ),
						(int) get_post_meta( $id, Post_Types::META_X, true ),
						(int) get_post_meta( $id, Post_Types::META_Y, true ),
						(int) get_post_meta( $id, Post_Types::META_W, true ),
						(int) get_post_meta( $id, Post_Types::META_H, true )
					),
				)
			);
		}//end foreach

		return array(
			'items_removed'  => ! empty( $ids ),
			'items_retained' => false,
			'messages'       => array(),
			'done'           => count( $ids ) < self::PER_PAGE,
		);
	}
}
