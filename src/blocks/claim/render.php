<?php
/**
 * Server render for `flotille-manifest/claim`.
 *
 * Renders one of a few states for the current entry + viewer:
 * - nothing            — type is not claimable, or no entry context
 * - "sign in to claim" — visitor is logged out
 * - "claim" button     — entry is unclaimed and the viewer is eligible
 * - "awaiting review"  — the viewer already has a pending claim
 * - "you manage this"  — the viewer owns it (+ edit link, + release button)
 *
 * Independently of the state above, an optional "This entry is managed by
 * <name>" line (Settings → `show_managed_by`) can render too — for the
 * genuine claimed-by-a-member case always, and for the still-unclaimed
 * (directory-owner-authored) case only when `managed_by_include_main_user`
 * is also on. It never shows to the owner viewing their own listing (the
 * "you manage this" message already covers that) and is the ONE thing that
 * can still render when the claim workflow itself is otherwise
 * "unavailable" for this viewer/entry.
 *
 * Core `require`s this inside its own buffer, so echo; an early `return` aborts.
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
use Flotille\Manifest\Directory\Entitlement;
use Flotille\Manifest\Directory\Ownership;
use Flotille\Manifest\Directory\Schema;
use Flotille\Manifest\Directory\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$flotille_manifest_claim_post_id = isset( $block->context['postId'] ) ? (int) $block->context['postId'] : (int) get_the_ID();
if ( ! $flotille_manifest_claim_post_id || get_post_type( $flotille_manifest_claim_post_id ) !== Post_Types::POST_TYPE ) {
	return;
}

$flotille_manifest_claim_user  = get_current_user_id();
$flotille_manifest_claim_state = Claims::state_for( $flotille_manifest_claim_post_id, $flotille_manifest_claim_user );

$flotille_manifest_claim_managed_name = '';
$flotille_manifest_claim_managed_link = '';

if ( 'owner' !== $flotille_manifest_claim_state ) {
	$flotille_manifest_claim_settings = Settings::get();
	$flotille_manifest_claim_type     = Post_Types::entry_type( $flotille_manifest_claim_post_id );

	if ( ! empty( $flotille_manifest_claim_settings['show_managed_by'] ) && Schema::type_is_claimable( $flotille_manifest_claim_type ) ) {
		$flotille_manifest_claim_owner_id = Ownership::owner_id( $flotille_manifest_claim_post_id );

		if ( $flotille_manifest_claim_owner_id > 0 ) {
			$flotille_manifest_claim_is_main_user = $flotille_manifest_claim_owner_id === (int) $flotille_manifest_claim_settings['main_user_id'];
			$flotille_manifest_claim_show_it      = Ownership::is_owned( $flotille_manifest_claim_post_id )
				|| ( $flotille_manifest_claim_is_main_user && ! empty( $flotille_manifest_claim_settings['managed_by_include_main_user'] ) );

			if ( $flotille_manifest_claim_show_it ) {
				$flotille_manifest_claim_owner_user = get_userdata( $flotille_manifest_claim_owner_id );
				if ( $flotille_manifest_claim_owner_user ) {
					$flotille_manifest_claim_managed_name = $flotille_manifest_claim_owner_user->display_name;
					if ( 'author_archive' === $flotille_manifest_claim_settings['managed_by_link'] ) {
						$flotille_manifest_claim_managed_link = (string) get_author_posts_url( $flotille_manifest_claim_owner_id );
					}
				}
			}
		}
	}
}//end if

if ( 'unavailable' === $flotille_manifest_claim_state && '' === $flotille_manifest_claim_managed_name ) {
	return;
}

$flotille_manifest_claim_heading = isset( $attributes['headingText'] ) ? trim( (string) $attributes['headingText'] ) : '';
$flotille_manifest_claim_label   = isset( $attributes['claimLabel'] ) ? trim( (string) $attributes['claimLabel'] ) : '';
if ( '' === $flotille_manifest_claim_label ) {
	$flotille_manifest_claim_label = __( 'Claim this listing', 'flotille-manifest' );
}

// The browser side is an Interactivity API store (view.js, flotille-manifest/claim): its strings, the REST address and
// the nonce are the store's state, each block's entry and status its context.
wp_interactivity_state(
	'flotille-manifest/claim',
	array(
		'rest'           => esc_url_raw( rest_url( 'flotille-manifest/v1' ) ),
		'nonce'          => wp_create_nonce( 'wp_rest' ),
		'working'        => __( 'Working…', 'flotille-manifest' ),
		'claimOk'        => __( 'Thanks: your claim has been sent for review.', 'flotille-manifest' ),
		'claimAuto'      => __( 'Done: you now manage this listing. Reload the page to edit it.', 'flotille-manifest' ),
		'released'       => __( 'You have released this listing.', 'flotille-manifest' ),
		'confirmRelease' => __( 'Release this listing? You will no longer be able to edit it.', 'flotille-manifest' ),
		'error'          => __( 'Sorry, that did not work. Please try again.', 'flotille-manifest' ),
	)
);

$flotille_manifest_claim_wrapper = get_block_wrapper_attributes(
	array(
		'class'                             => 'flotille-manifest-claim is-state-' . $flotille_manifest_claim_state,
		'data-wp-interactive'               => 'flotille-manifest/claim',
		'data-wp-context'                   => (string) wp_json_encode(
			array(
				'entry'     => $flotille_manifest_claim_post_id,
				'claimable' => 'claimable' === $flotille_manifest_claim_state,
				'owner'     => 'owner' === $flotille_manifest_claim_state,
				'pending'   => 'pending' === $flotille_manifest_claim_state,
				'busy'      => false,
				'done'      => false,
				'message'   => '',
				'isError'   => false,
			)
		),
		'data-wp-class--is-state-claimable' => 'context.claimable',
		'data-wp-class--is-state-owner'     => 'context.owner',
		'data-wp-class--is-state-pending'   => 'context.pending',
	)
);
?>
<div <?php echo $flotille_manifest_claim_wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- pre-escaped by core. ?>>
	<?php if ( '' !== $flotille_manifest_claim_heading ) : ?>
		<p class="flotille-manifest-claim__heading"><?php echo esc_html( $flotille_manifest_claim_heading ); ?></p>
	<?php endif; ?>

	<?php if ( '' !== $flotille_manifest_claim_managed_name ) : ?>
		<p class="flotille-manifest-claim__managed-by">
			<?php if ( '' !== $flotille_manifest_claim_managed_link ) : ?>
				<?php
				printf(
					/* translators: %s: name of the member/owner managing this listing (may be a link). */
					esc_html__( 'This entry is managed by %s.', 'flotille-manifest' ),
					'<a href="' . esc_url( $flotille_manifest_claim_managed_link ) . '">' . esc_html( $flotille_manifest_claim_managed_name ) . '</a>'
				);
				?>
			<?php else : ?>
				<?php
				printf(
					/* translators: %s: name of the member/owner managing this listing (may be a link). */
					esc_html__( 'This entry is managed by %s.', 'flotille-manifest' ),
					esc_html( $flotille_manifest_claim_managed_name )
				);
				?>
			<?php endif; ?>
		</p>
	<?php endif; ?>

	<?php if ( 'unavailable' !== $flotille_manifest_claim_state ) : ?>
	<div class="flotille-manifest-claim__body" data-wp-bind--hidden="context.done">
		<?php if ( 'anon' === $flotille_manifest_claim_state ) : ?>
			<?php
			$flotille_manifest_claim_redirect     = (string) get_permalink( $flotille_manifest_claim_post_id );
			$flotille_manifest_claim_can_register = is_multisite()
				? in_array( get_site_option( 'registration', 'none' ), array( 'all', 'user' ), true )
				: (bool) get_option( 'users_can_register' );
			?>
			<p class="flotille-manifest-claim__msg">
				<?php if ( $flotille_manifest_claim_can_register ) : ?>
					<?php
					printf(
						/* translators: 1: sign in link, 2: register link. */
						esc_html__( '%1$s or %2$s to claim this listing.', 'flotille-manifest' ),
						'<a href="' . esc_url( wp_login_url( $flotille_manifest_claim_redirect ) ) . '">' . esc_html__( 'Sign in', 'flotille-manifest' ) . '</a>',
						'<a href="' . esc_url( wp_registration_url() ) . '">' . esc_html__( 'register', 'flotille-manifest' ) . '</a>'
					);
					?>
				<?php else : ?>
					<a href="<?php echo esc_url( wp_login_url( $flotille_manifest_claim_redirect ) ); ?>">
						<?php esc_html_e( 'Sign in to claim this listing', 'flotille-manifest' ); ?>
					</a>
				<?php endif; ?>
			</p>

		<?php elseif ( 'owner' === $flotille_manifest_claim_state ) : ?>
			<p class="flotille-manifest-claim__msg is-owner">
				<?php esc_html_e( 'You manage this listing.', 'flotille-manifest' ); ?>
			</p>
			<p class="flotille-manifest-claim__actions">
				<?php if ( ! Entitlement::can_edit_entry( $flotille_manifest_claim_user, $flotille_manifest_claim_post_id ) ) : ?>
					<span class="flotille-manifest-claim__edit-locked">
						<?php esc_html_e( 'Editing this listing requires an additional tag — contact the site owner.', 'flotille-manifest' ); ?>
					</span>
				<?php else : ?>
					<?php $flotille_manifest_claim_edit = get_edit_post_link( $flotille_manifest_claim_post_id ); ?>
					<?php if ( $flotille_manifest_claim_edit ) : ?>
						<a class="flotille-manifest-claim__edit" href="<?php echo esc_url( $flotille_manifest_claim_edit ); ?>">
							<?php esc_html_e( 'Edit listing', 'flotille-manifest' ); ?>
						</a>
					<?php endif; ?>
				<?php endif; ?>
				<button type="button" class="flotille-manifest-claim__btn is-link" data-wp-bind--disabled="context.busy" data-wp-on--click="actions.release">
					<?php esc_html_e( 'Release this listing', 'flotille-manifest' ); ?>
				</button>
			</p>

		<?php elseif ( 'pending' === $flotille_manifest_claim_state ) : ?>
			<p class="flotille-manifest-claim__msg is-pending">
				<?php esc_html_e( 'Your claim for this listing is awaiting review.', 'flotille-manifest' ); ?>
			</p>

		<?php else : ?>
			<button type="button" class="flotille-manifest-claim__btn is-primary" data-wp-bind--disabled="context.busy" data-wp-on--click="actions.claim">
				<?php echo esc_html( $flotille_manifest_claim_label ); ?>
			</button>
		<?php endif; ?>
	</div>
	<?php endif; ?>

	<p class="flotille-manifest-claim__feedback" hidden data-wp-bind--hidden="!context.message" data-wp-class--is-error="context.isError" data-wp-text="context.message" role="status"></p>
</div>
<?php
