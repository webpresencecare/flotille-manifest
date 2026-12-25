<?php
/**
 * Server render for `flotille-manifest/join`: what applies to the viewer.
 *
 * - not signed in: "Sign in" and, when the site or network takes registrations, "Register";
 * - joining is off (claims switched off in the Directory settings): a short note;
 * - signed in, not a member: an optional note and "Ask to join" (view.js sends it, no page reload);
 * - request waiting: "Your request is waiting for review";
 * - member: links to add an entry and to their entries, and how to claim an entry already listed.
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

use Flotille\Manifest\Directory\Joins;
use Flotille\Manifest\Directory\Post_Types;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$flotille_manifest_join_user    = get_current_user_id();
$flotille_manifest_join_state   = Joins::state_for( $flotille_manifest_join_user );
$flotille_manifest_join_heading = isset( $attributes['headingText'] ) ? trim( (string) $attributes['headingText'] ) : '';
$flotille_manifest_join_label   = isset( $attributes['joinLabel'] ) ? trim( (string) $attributes['joinLabel'] ) : '';
if ( '' === $flotille_manifest_join_label ) {
	$flotille_manifest_join_label = __( 'Ask to join', 'flotille-manifest' );
}

wp_interactivity_state(
	'flotille-manifest/join',
	array(
		'rest'      => esc_url_raw( rest_url( 'flotille-manifest/v1' ) ),
		'nonce'     => wp_create_nonce( 'wp_rest' ),
		'working'   => __( 'Sending…', 'flotille-manifest' ),
		'sent'      => __( 'Thanks: your request to join has been sent for review. You will get an email.', 'flotille-manifest' ),
		'joinedNow' => __( 'Welcome: you are now a member. Reload the page for the links to your entries.', 'flotille-manifest' ),
		'error'     => __( 'Sorry, that did not work. Please try again.', 'flotille-manifest' ),
	)
);

$flotille_manifest_join_wrapper = get_block_wrapper_attributes(
	array(
		'class'               => 'flotille-manifest-join is-state-' . $flotille_manifest_join_state,
		'data-wp-interactive' => 'flotille-manifest/join',
		'data-wp-context'     => (string) wp_json_encode(
			array(
				'note'    => '',
				'busy'    => false,
				'done'    => false,
				'message' => '',
				'isError' => false,
			)
		),
	)
);
$flotille_manifest_join_here    = (string) get_permalink();
?>
<div <?php echo $flotille_manifest_join_wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- pre-escaped by core. ?>>
	<?php if ( '' !== $flotille_manifest_join_heading ) : ?>
		<p class="flotille-manifest-join__heading"><?php echo esc_html( $flotille_manifest_join_heading ); ?></p>
	<?php endif; ?>

	<?php if ( 'anon' === $flotille_manifest_join_state ) : ?>
		<?php
		$flotille_manifest_join_can_register = is_multisite()
			? in_array( get_site_option( 'registration', 'none' ), array( 'all', 'user' ), true )
			: (bool) get_option( 'users_can_register' );
		?>
		<p class="flotille-manifest-join__msg">
			<?php if ( $flotille_manifest_join_can_register ) : ?>
				<?php
				printf(
					/* translators: 1: sign in link, 2: register link. */
					esc_html__( '%1$s or %2$s to join the directory.', 'flotille-manifest' ),
					'<a href="' . esc_url( wp_login_url( $flotille_manifest_join_here ) ) . '">' . esc_html__( 'Sign in', 'flotille-manifest' ) . '</a>',
					'<a href="' . esc_url( wp_registration_url() ) . '">' . esc_html__( 'register', 'flotille-manifest' ) . '</a>'
				);
				?>
			<?php else : ?>
				<a href="<?php echo esc_url( wp_login_url( $flotille_manifest_join_here ) ); ?>"><?php esc_html_e( 'Sign in to join the directory', 'flotille-manifest' ); ?></a>
			<?php endif; ?>
		</p>

	<?php elseif ( 'closed' === $flotille_manifest_join_state ) : ?>
		<p class="flotille-manifest-join__msg"><?php esc_html_e( 'This directory does not take new members at the moment.', 'flotille-manifest' ); ?></p>

	<?php elseif ( 'pending' === $flotille_manifest_join_state ) : ?>
		<p class="flotille-manifest-join__msg is-pending"><?php esc_html_e( 'Your request to join is waiting for review.', 'flotille-manifest' ); ?></p>

	<?php elseif ( 'member' === $flotille_manifest_join_state ) : ?>
		<p class="flotille-manifest-join__msg"><?php esc_html_e( 'You are a member of this directory. New entries are published after review; to manage an entry already listed, use "Claim this listing" on its page.', 'flotille-manifest' ); ?></p>
		<ul class="flotille-manifest-join__links">
			<li><a href="<?php echo esc_url( admin_url( 'post-new.php?post_type=' . Post_Types::POST_TYPE ) ); ?>"><?php esc_html_e( 'Add your entry', 'flotille-manifest' ); ?></a></li>
			<li><a href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . Post_Types::POST_TYPE ) ); ?>"><?php esc_html_e( 'Your entries', 'flotille-manifest' ); ?></a></li>
		</ul>

	<?php else : ?>
		<div class="flotille-manifest-join__form" data-wp-bind--hidden="context.done">
			<label class="flotille-manifest-join__label">
				<?php esc_html_e( 'A note for the reviewer (optional)', 'flotille-manifest' ); ?>
				<textarea class="flotille-manifest-join__note-field" maxlength="1000" data-wp-on--input="actions.updateNote"></textarea>
			</label>
			<button type="button" class="flotille-manifest-join__btn" data-wp-bind--disabled="context.busy" data-wp-on--click="actions.join"><?php echo esc_html( $flotille_manifest_join_label ); ?></button>
		</div>
	<?php endif; ?>

	<p class="flotille-manifest-join__feedback" hidden data-wp-bind--hidden="!context.message" data-wp-class--is-error="context.isError" data-wp-text="context.message" role="status"></p>
</div>
<?php
