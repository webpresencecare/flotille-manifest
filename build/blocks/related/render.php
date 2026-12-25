<?php
/**
 * Server render for `flotille-manifest/related`.
 *
 * Lists the directory entries linked to the current entry. With `relationKey`
 * set it shows that one relationship; left empty it shows every relationship
 * that touches the entry's type, each as its own section. Direction follows
 * whichever end the entry sits on unless forced. With `steps` 2 or 3, a
 * symmetric relationship also lists the entries its linked entries lead to.
 *
 * Core `require`s this file inside its own output buffer, so it must **echo**;
 * an early `return` just aborts rendering.
 *
 * @package Flotille\Manifest\Directory
 *
 * @var array    $attributes Block attributes.
 * @var string   $content    Inner content (unused).
 * @var WP_Block $block      Block instance.
 */

declare( strict_types=1 );

use Flotille\Manifest\Directory\Schema;
use Flotille\Manifest\Directory\Post_Types;
use Flotille\Manifest\Directory\Relations;
use Flotille\Manifest\Directory\Format;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$flotille_manifest_post_id = isset( $block->context['postId'] ) ? (int) $block->context['postId'] : (int) get_the_ID();
if ( ! $flotille_manifest_post_id || get_post_type( $flotille_manifest_post_id ) !== Post_Types::POST_TYPE ) {
	return;
}

$flotille_manifest_entry_type = Post_Types::entry_type( $flotille_manifest_post_id );
if ( '' === $flotille_manifest_entry_type ) {
	return;
}

$flotille_manifest_only     = isset( $attributes['relationKey'] ) ? sanitize_key( (string) $attributes['relationKey'] ) : '';
$flotille_manifest_force    = isset( $attributes['direction'] ) ? (string) $attributes['direction'] : 'auto';
$flotille_manifest_heading  = isset( $attributes['headingText'] ) ? trim( (string) $attributes['headingText'] ) : '';
$flotille_manifest_level    = max( 2, min( 6, (int) ( $attributes['headingLevel'] ?? 3 ) ) );
$flotille_manifest_columns  = max( 1, min( 6, (int) ( $attributes['columns'] ?? 3 ) ) );
$flotille_manifest_show_img = ! empty( $attributes['showImage'] );
$flotille_manifest_steps    = max( 1, min( 3, (int) ( $attributes['steps'] ?? 1 ) ) );
$flotille_manifest_max      = max( 1, (int) ( $attributes['maxEntries'] ?? 50 ) );

// Build the sections to render: one per applicable relationship end.
$flotille_manifest_sections = array();

foreach ( Schema::relations() as $flotille_manifest_relation ) {
	if ( '' !== $flotille_manifest_only && $flotille_manifest_relation['key'] !== $flotille_manifest_only ) {
		continue;
	}

	// Which directions of this relationship does the entry's type sit on?
	$flotille_manifest_dirs = array();
	if ( 'auto' === $flotille_manifest_force || 'to' === $flotille_manifest_force ) {
		if ( $flotille_manifest_entry_type === $flotille_manifest_relation['from'] ) {
			$flotille_manifest_dirs[] = 'to';
		}
	}
	if ( 'auto' === $flotille_manifest_force || 'from' === $flotille_manifest_force ) {
		if ( $flotille_manifest_entry_type === $flotille_manifest_relation['to'] ) {
			$flotille_manifest_dirs[] = 'from';
		}
	}

	// A self-type relation (from === to, e.g. a product's "other language
	// editions") with the same label on both ends is one symmetric
	// relationship, not two — an entry that sits on *both* ends (like a
	// hub-and-spoke edge in a mesh) would otherwise get two sections both
	// titled the same thing, each showing only half its related entries.
	// Merge them into one section, each linked entry once. An
	// asymmetric self-relation (distinct from/to labels, e.g. a company's
	// "Brands / subsidiaries" vs "Owned by") keeps its two sections as
	// today — those really are two different questions.
	$flotille_manifest_merge_directions = $flotille_manifest_relation['from'] === $flotille_manifest_relation['to']
		&& count( $flotille_manifest_dirs ) > 1
		&& ( $flotille_manifest_relation['from_label'] ?? '' ) === ( $flotille_manifest_relation['to_label'] ?? '' );

	if ( $flotille_manifest_merge_directions ) {
		$flotille_manifest_dirs = array( 'both' );
	}

	foreach ( $flotille_manifest_dirs as $flotille_manifest_dir ) {
		if ( 'both' === $flotille_manifest_dir && ! Schema::is_symmetric( $flotille_manifest_relation ) ) {
			// One label on both ends of a one_to_many relationship: one section, children then parent, each in their order.
			$flotille_manifest_edges = array_column( Relations::links( $flotille_manifest_relation['key'], $flotille_manifest_post_id, 'to' ), null, 'id' ) + array_column( Relations::links( $flotille_manifest_relation['key'], $flotille_manifest_post_id, 'from' ), null, 'id' );
		} elseif ( 'both' === $flotille_manifest_dir && $flotille_manifest_steps > 1 ) {
			$flotille_manifest_edges = Relations::related( $flotille_manifest_relation['key'], $flotille_manifest_post_id, $flotille_manifest_steps, $flotille_manifest_max );
		} else {
			$flotille_manifest_edges = Relations::links( $flotille_manifest_relation['key'], $flotille_manifest_post_id, $flotille_manifest_dir );
		}

		// Only entries the reader may see; no heading above an empty list.
		_prime_post_caches( array_column( $flotille_manifest_edges, 'id' ), true, $flotille_manifest_show_img );
		$flotille_manifest_edges = array_filter(
			$flotille_manifest_edges,
			static fn( array $flotille_manifest_edge ): bool => 'publish' === get_post_status( $flotille_manifest_edge['id'] )
		);
		if ( empty( $flotille_manifest_edges ) ) {
			continue;
		}

		$flotille_manifest_section_heading = '';
		if ( '' !== $flotille_manifest_only && '' !== $flotille_manifest_heading ) {
			$flotille_manifest_section_heading = $flotille_manifest_heading;
		} else {
			$flotille_manifest_section_heading = 'from' === $flotille_manifest_dir
				? (string) ( $flotille_manifest_relation['to_label'] ?? '' )
				: (string) ( $flotille_manifest_relation['from_label'] ?? '' );
		}

		$flotille_manifest_sections[] = array(
			'heading'     => $flotille_manifest_section_heading,
			'edges'       => $flotille_manifest_edges,
			// Edge attributes (e.g. "Instrument: Vocals · From: 1990") — same
			// set for every edge of this relationship, whichever direction.
			'edge_fields' => Schema::relation_edge_fields( $flotille_manifest_relation['key'] ),
		);
	}//end foreach
}//end foreach

if ( empty( $flotille_manifest_sections ) ) {
	return;
}

$flotille_manifest_wrapper = get_block_wrapper_attributes(
	array(
		'class' => 'flotille-manifest-related',
		'style' => '--flotille-manifest-related-columns:' . $flotille_manifest_columns . ';',
	)
);
?>
<div <?php echo $flotille_manifest_wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- pre-escaped by core. ?>>
	<?php foreach ( $flotille_manifest_sections as $flotille_manifest_section ) : ?>
		<section class="flotille-manifest-related__section">
			<?php if ( '' !== $flotille_manifest_section['heading'] ) : ?>
				<?php printf( '<h%1$d class="flotille-manifest-related__heading">%2$s</h%1$d>', (int) $flotille_manifest_level, esc_html( $flotille_manifest_section['heading'] ) ); ?>
			<?php endif; ?>
			<ul class="flotille-manifest-related__list">
				<?php foreach ( $flotille_manifest_section['edges'] as $flotille_manifest_edge ) : ?>
					<?php
					$flotille_manifest_related = get_post( (int) $flotille_manifest_edge['id'] );
					if ( ! $flotille_manifest_related instanceof WP_Post ) {
						continue;
					}
					$flotille_manifest_edge_summary = ! empty( $flotille_manifest_section['edge_fields'] )
						? Format::edge_summary( $flotille_manifest_edge['meta'], $flotille_manifest_section['edge_fields'] )
						: '';
					?>
					<li class="flotille-manifest-related__item">
						<a class="flotille-manifest-related__link" href="<?php echo esc_url( (string) get_permalink( $flotille_manifest_related ) ); ?>">
							<?php if ( $flotille_manifest_show_img && has_post_thumbnail( $flotille_manifest_related ) ) : ?>
								<span class="flotille-manifest-related__media">
									<?php
									echo get_the_post_thumbnail( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core-generated <img> markup.
										$flotille_manifest_related,
										'medium',
										array(
											'loading' => 'lazy',
											'alt'     => '',
										)
									);
									?>
								</span>
							<?php endif; ?>
							<span class="flotille-manifest-related__title"><?php echo esc_html( get_the_title( $flotille_manifest_related ) ); ?></span>
						</a>
						<?php if ( '' !== $flotille_manifest_edge_summary ) : ?>
							<span class="flotille-manifest-related__edge"><?php echo esc_html( $flotille_manifest_edge_summary ); ?></span>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
		</section>
	<?php endforeach; ?>
</div>
<?php
