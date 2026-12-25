<?php
/**
 * Server render for `flotille-manifest/my-listings`.
 *
 * For a signed-in visitor: the directory entries they own (`post_author`), each
 * with an edit link, a "changes awaiting review" flag and its sponsor status
 * (ask for it: Interactivity API store `flotille-manifest/my-listings`; pay for
 * it once approved), their Pixel Wall areas with what is due, followed by any
 * claims they have filed that are still pending.
 *
 * Renders nothing for logged-out visitors. Core `require`s this inside its own
 * buffer, so echo; an early `return` just aborts.
 *
 * @package Flotille\Manifest\Directory
 *
 * @var array    $attributes Block attributes.
 * @var string   $content    Inner content (unused).
 * @var WP_Block $block      Block instance.
 */

declare( strict_types=1 );

use Flotille\Manifest\Directory\Post_Types;
use Flotille\Manifest\Directory\Claims;
use Flotille\Manifest\Directory\Member_Edits;
use Flotille\Manifest\Directory\Sponsors;
use Flotille\Manifest\Payments;
use Flotille\Manifest\Settings as Manifest_Settings;
use Flotille\Manifest\Wall\Post_Types as Wall_Types;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$flotille_manifest_ml_user = get_current_user_id();
if ( $flotille_manifest_ml_user < 1 ) {
	return;
}

$flotille_manifest_ml_level     = max( 2, min( 6, (int) ( $attributes['headingLevel'] ?? 2 ) ) );
$flotille_manifest_ml_heading   = isset( $attributes['headingText'] ) ? trim( (string) $attributes['headingText'] ) : '';
$flotille_manifest_ml_show_pend = ! isset( $attributes['showPendingClaims'] ) || ! empty( $attributes['showPendingClaims'] );
$flotille_manifest_ml_empty     = isset( $attributes['emptyText'] ) ? trim( (string) $attributes['emptyText'] ) : '';
if ( '' === $flotille_manifest_ml_heading ) {
	$flotille_manifest_ml_heading = __( 'Listings you manage', 'flotille-manifest' );
}
if ( '' === $flotille_manifest_ml_empty ) {
	$flotille_manifest_ml_empty = __( 'You don’t manage any listings yet.', 'flotille-manifest' );
}

$flotille_manifest_ml_owned = get_posts(
	array(
		'post_type'      => Post_Types::POST_TYPE,
		'author'         => $flotille_manifest_ml_user,
		'post_status'    => array( 'publish', 'pending', 'draft', 'future' ),
		'posts_per_page' => 100,
		'orderby'        => 'title',
		'order'          => 'ASC',
	)
);

$flotille_manifest_ml_claims = $flotille_manifest_ml_show_pend ? Claims::for_user( $flotille_manifest_ml_user, Claims::STATUS_PENDING, 'claim' ) : array();

// The member's wall areas that still matter: waiting for review or payment, or live.
$flotille_manifest_ml_areas = Manifest_Settings::part_on( 'wall' ) ? get_posts(
	array(
		'post_type'      => Wall_Types::REQUEST,
		'post_status'    => 'publish',
		'posts_per_page' => 50,
		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- a member's own few requests.
		'meta_query'     => array(
			array(
				'key'   => Wall_Types::META_USER,
				'value' => (string) $flotille_manifest_ml_user,
			),
			array(
				'key'     => Wall_Types::META_STATUS,
				'value'   => array( Wall_Types::STATUS_RESERVED, Wall_Types::STATUS_APPROVED, Wall_Types::STATUS_PAID ),
				'compare' => 'IN',
			),
		),
	)
) : array();

/**
 * What to pay and how: the amount and deadline, the pay link (FluentCart), or that the site arranges it.
 *
 * @param string $kind   wall or sponsor.
 * @param int    $id     Request id.
 * @param float  $amount Amount due.
 * @param int    $pay_by Deadline (UTC timestamp).
 * @param bool   $ordered Whether a payment was started.
 * @return string HTML.
 */
$flotille_manifest_ml_due = static function ( string $kind, int $id, float $amount, int $pay_by, bool $ordered ): string {
	$text = sprintf(
		/* translators: 1: amount, 2: date. */
		__( '%1$s due by %2$s', 'flotille-manifest' ),
		Payments::amount_text( $amount ),
		wp_date( (string) get_option( 'date_format' ), $pay_by )
	);
	$url  = $ordered ? '' : Payments::pay_url( $kind, $id );
	$html = '<span class="flotille-manifest-my-listings__due">' . esc_html( $text ) . '</span> ';
	if ( '' !== $url ) {
		return $html . '<a class="flotille-manifest-my-listings__pay wp-element-button" href="' . esc_url( $url ) . '">' . esc_html__( 'Pay now', 'flotille-manifest' ) . '</a>';
	}
	return $html . '<span class="flotille-manifest-my-listings__flag">' . esc_html( $ordered ? __( 'payment started: see your order email', 'flotille-manifest' ) : __( 'payment arranged with the site', 'flotille-manifest' ) ) . '</span>';
};

wp_interactivity_state(
	'flotille-manifest/my-listings',
	array(
		'restUrl'   => rest_url( 'flotille-manifest/v1/sponsor-requests' ),
		'restNonce' => wp_create_nonce( 'wp_rest' ),
		'failed'    => __( 'Your request could not be sent. Please try again.', 'flotille-manifest' ),
	)
);

$flotille_manifest_ml_wrapper = get_block_wrapper_attributes(
	array(
		'class'               => 'flotille-manifest-my-listings',
		'data-wp-interactive' => 'flotille-manifest/my-listings',
	)
);
?>
<div <?php echo $flotille_manifest_ml_wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- pre-escaped by core. ?>>
	<?php printf( '<h%1$d class="flotille-manifest-my-listings__heading">%2$s</h%1$d>', (int) $flotille_manifest_ml_level, esc_html( $flotille_manifest_ml_heading ) ); ?>

	<?php if ( empty( $flotille_manifest_ml_owned ) ) : ?>
		<p class="flotille-manifest-my-listings__empty"><?php echo esc_html( $flotille_manifest_ml_empty ); ?></p>
	<?php else : ?>
		<ul class="flotille-manifest-my-listings__list">
			<?php foreach ( $flotille_manifest_ml_owned as $flotille_manifest_ml_post ) : ?>
				<?php
				$flotille_manifest_ml_edit    = get_edit_post_link( $flotille_manifest_ml_post->ID );
				$flotille_manifest_ml_pending = null !== Member_Edits::pending( (int) $flotille_manifest_ml_post->ID );
				?>
				<li class="flotille-manifest-my-listings__item">
					<a class="flotille-manifest-my-listings__title" href="<?php echo esc_url( (string) get_permalink( $flotille_manifest_ml_post ) ); ?>">
						<?php echo esc_html( get_the_title( $flotille_manifest_ml_post ) ); ?>
					</a>
					<span class="flotille-manifest-my-listings__status is-<?php echo esc_attr( $flotille_manifest_ml_post->post_status ); ?>">
						<?php echo esc_html( $flotille_manifest_ml_post->post_status ); ?>
					</span>
					<?php if ( $flotille_manifest_ml_pending ) : ?>
						<span class="flotille-manifest-my-listings__flag">
							<?php esc_html_e( 'changes awaiting review', 'flotille-manifest' ); ?>
						</span>
					<?php endif; ?>
					<?php if ( $flotille_manifest_ml_edit ) : ?>
						<a class="flotille-manifest-my-listings__edit" href="<?php echo esc_url( $flotille_manifest_ml_edit ); ?>">
							<?php esc_html_e( 'Edit', 'flotille-manifest' ); ?>
						</a>
					<?php endif; ?>
					<?php
					if ( 'publish' === $flotille_manifest_ml_post->post_status ) :
						$flotille_manifest_ml_id    = (int) $flotille_manifest_ml_post->ID;
						$flotille_manifest_ml_row   = Sponsors::open_row( $flotille_manifest_ml_id );
						$flotille_manifest_ml_until = Sponsors::until( $flotille_manifest_ml_id );
						?>
						<span class="flotille-manifest-my-listings__sponsor">
							<?php if ( null !== $flotille_manifest_ml_row && Claims::STATUS_APPROVED === (string) $flotille_manifest_ml_row->status ) : ?>
								<?php
								$flotille_manifest_ml_pay = Sponsors::pay( $flotille_manifest_ml_id );
								esc_html_e( 'Sponsor approved:', 'flotille-manifest' );
								echo ' ' . $flotille_manifest_ml_due( 'sponsor', (int) $flotille_manifest_ml_row->id, $flotille_manifest_ml_pay['amount'], $flotille_manifest_ml_pay['pay_by'], $flotille_manifest_ml_pay['order'] > 0 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
								?>
							<?php elseif ( null !== $flotille_manifest_ml_row ) : ?>
								<span class="flotille-manifest-my-listings__flag"><?php esc_html_e( 'sponsor request awaiting review', 'flotille-manifest' ); ?></span>
							<?php else : ?>
								<?php if ( $flotille_manifest_ml_until > time() ) : ?>
									<span class="flotille-manifest-my-listings__flag is-sponsor">
										<?php
										echo esc_html(
											sprintf(
												/* translators: %s: date. */
												__( 'sponsor until %s', 'flotille-manifest' ),
												wp_date( (string) get_option( 'date_format' ), $flotille_manifest_ml_until )
											)
										);
										?>
									</span>
								<?php endif; ?>
								<?php
								// Asking again is offered when the entry is not a sponsor, or from a week before the end (renewal).
								if ( $flotille_manifest_ml_until - time() <= WEEK_IN_SECONDS ) :
									$flotille_manifest_ml_ctx = wp_interactivity_data_wp_context(
										array(
											'entry'   => $flotille_manifest_ml_id,
											'message' => '',
											'sent'    => false,
											'sending' => false,
										)
									);
									?>
									<span <?php echo $flotille_manifest_ml_ctx; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core escapes the attribute. ?>>
										<button type="button" class="flotille-manifest-my-listings__ask wp-element-button" data-wp-on--click="actions.ask" data-wp-bind--hidden="context.sent" data-wp-bind--disabled="context.sending">
											<?php echo esc_html( $flotille_manifest_ml_until > time() ? __( 'Renew the sponsor status', 'flotille-manifest' ) : __( 'Become a sponsor', 'flotille-manifest' ) ); ?>
										</button>
										<span class="flotille-manifest-my-listings__message" role="status" data-wp-text="context.message"></span>
									</span>
								<?php endif; ?>
							<?php endif; ?>
						</span>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>

	<?php if ( ! empty( $flotille_manifest_ml_areas ) ) : ?>
		<?php printf( '<h%1$d class="flotille-manifest-my-listings__heading">%2$s</h%1$d>', (int) $flotille_manifest_ml_level, esc_html__( 'Your Pixel Wall areas', 'flotille-manifest' ) ); ?>
		<ul class="flotille-manifest-my-listings__list is-areas">
			<?php foreach ( $flotille_manifest_ml_areas as $flotille_manifest_ml_area ) : ?>
				<?php
				$flotille_manifest_ml_aid    = (int) $flotille_manifest_ml_area->ID;
				$flotille_manifest_ml_status = (string) get_post_meta( $flotille_manifest_ml_aid, Wall_Types::META_STATUS, true );
				$flotille_manifest_ml_entry  = (int) get_post_meta( $flotille_manifest_ml_aid, Wall_Types::META_ENTRY, true );
				?>
				<li class="flotille-manifest-my-listings__item">
					<span class="flotille-manifest-my-listings__title"><?php echo esc_html( get_the_title( $flotille_manifest_ml_entry ) ); ?></span>
					<span class="flotille-manifest-my-listings__status is-<?php echo esc_attr( $flotille_manifest_ml_status ); ?>"><?php echo esc_html( Wall_Types::request_status_label( $flotille_manifest_ml_status ) ); ?></span>
					<?php
					if ( Wall_Types::STATUS_APPROVED === $flotille_manifest_ml_status ) {
						$flotille_manifest_ml_html = $flotille_manifest_ml_due(
							'wall',
							$flotille_manifest_ml_aid,
							(float) get_post_meta( $flotille_manifest_ml_aid, Wall_Types::META_AMOUNT, true ),
							(int) get_post_meta( $flotille_manifest_ml_aid, Wall_Types::META_PAY_BY, true ),
							(int) get_post_meta( $flotille_manifest_ml_aid, Wall_Types::META_ORDER, true ) > 0
						);
						echo $flotille_manifest_ml_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
					}
					?>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>

	<?php if ( ! empty( $flotille_manifest_ml_claims ) ) : ?>
		<?php printf( '<h%1$d class="flotille-manifest-my-listings__heading">%2$s</h%1$d>', (int) $flotille_manifest_ml_level, esc_html__( 'Claims awaiting review', 'flotille-manifest' ) ); ?>
		<ul class="flotille-manifest-my-listings__list is-claims">
			<?php foreach ( $flotille_manifest_ml_claims as $flotille_manifest_ml_claim ) : ?>
				<?php
				$flotille_manifest_ml_claim_post = get_post( (int) $flotille_manifest_ml_claim->entry_id );
				if ( ! $flotille_manifest_ml_claim_post instanceof WP_Post ) {
					continue;
				}
				?>
				<li class="flotille-manifest-my-listings__item">
					<a class="flotille-manifest-my-listings__title" href="<?php echo esc_url( (string) get_permalink( $flotille_manifest_ml_claim_post ) ); ?>">
						<?php echo esc_html( get_the_title( $flotille_manifest_ml_claim_post ) ); ?>
					</a>
					<span class="flotille-manifest-my-listings__status is-pending">
						<?php esc_html_e( 'pending', 'flotille-manifest' ); ?>
					</span>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
</div>
<?php
