<?php
/**
 * Server render for `flotille-manifest/fields` — the current entry's fields as a
 * labelled list. Core wraps this in its own output buffer, so it must **echo**.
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
use Flotille\Manifest\Directory\Format;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$flotille_manifest_post_id = isset( $block->context['postId'] ) ? (int) $block->context['postId'] : (int) get_the_ID();
if ( ! $flotille_manifest_post_id || get_post_type( $flotille_manifest_post_id ) !== Post_Types::POST_TYPE ) {
	return;
}

$flotille_manifest_type = Post_Types::entry_type( $flotille_manifest_post_id );
if ( '' === $flotille_manifest_type ) {
	return;
}

$flotille_manifest_all     = Schema::fields( $flotille_manifest_type );
$flotille_manifest_include = array_filter( array_map( 'sanitize_key', (array) ( $attributes['include'] ?? array() ) ) );
$flotille_manifest_exclude = array_filter( array_map( 'sanitize_key', (array) ( $attributes['exclude'] ?? array() ) ) );
$flotille_manifest_hide    = ! isset( $attributes['hideEmpty'] ) || ! empty( $attributes['hideEmpty'] );
$flotille_manifest_columns = max( 1, min( 4, (int) ( $attributes['columns'] ?? 1 ) ) );

// Resolve the field list, honouring include order.
if ( $flotille_manifest_include ) {
	$flotille_manifest_by_key = array();
	foreach ( $flotille_manifest_all as $flotille_manifest_f ) {
		$flotille_manifest_by_key[ $flotille_manifest_f['key'] ] = $flotille_manifest_f;
	}
	$flotille_manifest_fields = array();
	foreach ( $flotille_manifest_include as $flotille_manifest_key ) {
		if ( isset( $flotille_manifest_by_key[ $flotille_manifest_key ] ) ) {
			$flotille_manifest_fields[] = $flotille_manifest_by_key[ $flotille_manifest_key ];
		}
	}
} else {
	$flotille_manifest_fields = $flotille_manifest_all;
}

if ( $flotille_manifest_exclude ) {
	$flotille_manifest_fields = array_values(
		array_filter(
			$flotille_manifest_fields,
			static function ( $flotille_manifest_f ) use ( $flotille_manifest_exclude ) {
				return ! in_array( $flotille_manifest_f['key'], $flotille_manifest_exclude, true );
			}
		)
	);
}

// Build the rows first so an all-empty list renders nothing.
$flotille_manifest_rows = array();
foreach ( $flotille_manifest_fields as $flotille_manifest_field ) {
	if ( ! Format::field_visible( $flotille_manifest_field, $flotille_manifest_type, $flotille_manifest_post_id ) ) {
		continue;
	}

	$flotille_manifest_raw   = get_post_meta( $flotille_manifest_post_id, Schema::meta_key( $flotille_manifest_type, $flotille_manifest_field['key'] ), true );
	$flotille_manifest_value = Format::value( $flotille_manifest_raw, $flotille_manifest_field, $flotille_manifest_type );

	if ( '' === $flotille_manifest_value && $flotille_manifest_hide ) {
		continue;
	}

	$flotille_manifest_rows[] = array(
		'field' => $flotille_manifest_field,
		'raw'   => $flotille_manifest_raw,
		'value' => $flotille_manifest_value,
	);
}

if ( empty( $flotille_manifest_rows ) ) {
	return;
}

$flotille_manifest_wrapper = get_block_wrapper_attributes(
	array(
		'class' => 'flotille-manifest-fields',
		'style' => '--flotille-manifest-fields-columns:' . $flotille_manifest_columns . ';',
	)
);
?>
<dl <?php echo $flotille_manifest_wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- pre-escaped by core. ?>>
	<?php foreach ( $flotille_manifest_rows as $flotille_manifest_row ) : ?>
		<?php
		$flotille_manifest_field = $flotille_manifest_row['field'];
		$flotille_manifest_value = $flotille_manifest_row['value'];
		$flotille_manifest_ftype = (string) $flotille_manifest_field['type'];
		?>
		<div class="flotille-manifest-fields__row">
			<dt class="flotille-manifest-fields__label"><?php echo esc_html( (string) $flotille_manifest_field['label'] ); ?></dt>
			<dd class="flotille-manifest-fields__value">
				<?php
				if ( 'url' === $flotille_manifest_ftype ) {
					if ( ! empty( $flotille_manifest_field['repeatable'] ) ) {
						$flotille_manifest_links = array();
						foreach ( (array) $flotille_manifest_row['raw'] as $flotille_manifest_url ) {
							$flotille_manifest_url = trim( (string) $flotille_manifest_url );
							if ( '' !== $flotille_manifest_url ) {
								$flotille_manifest_links[] = sprintf( '<a href="%1$s" rel="nofollow noopener">%1$s</a>', esc_url( $flotille_manifest_url ) );
							}
						}
						echo implode( ', ', $flotille_manifest_links ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- each link already escaped above.
					} else {
						printf( '<a href="%1$s" rel="nofollow noopener">%1$s</a>', esc_url( $flotille_manifest_value ) );
					}
				} elseif ( 'email' === $flotille_manifest_ftype ) {
					if ( ! empty( $flotille_manifest_field['repeatable'] ) ) {
						$flotille_manifest_links = array();
						foreach ( (array) $flotille_manifest_row['raw'] as $flotille_manifest_email ) {
							$flotille_manifest_email = trim( (string) $flotille_manifest_email );
							if ( '' !== $flotille_manifest_email ) {
								$flotille_manifest_links[] = sprintf( '<a href="%1$s">%2$s</a>', esc_url( 'mailto:' . $flotille_manifest_email ), esc_html( $flotille_manifest_email ) );
							}
						}
						echo implode( ', ', $flotille_manifest_links ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- each link already escaped above.
					} else {
						printf( '<a href="%1$s">%2$s</a>', esc_url( 'mailto:' . $flotille_manifest_value ), esc_html( $flotille_manifest_value ) );
					}
				} elseif ( 'phone' === $flotille_manifest_ftype ) {
					if ( ! empty( $flotille_manifest_field['repeatable'] ) ) {
						$flotille_manifest_links = array();
						foreach ( (array) $flotille_manifest_row['raw'] as $flotille_manifest_phone ) {
							$flotille_manifest_phone = trim( (string) $flotille_manifest_phone );
							if ( '' !== $flotille_manifest_phone ) {
								$flotille_manifest_links[] = sprintf(
									'<a href="tel:%s">%s</a>',
									esc_attr( preg_replace( '/[^0-9+]/', '', $flotille_manifest_phone ) ),
									esc_html( $flotille_manifest_phone )
								);
							}
						}
						echo implode( ', ', $flotille_manifest_links ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- each link already escaped above.
					} else {
						printf(
							'<a href="tel:%s">%s</a>',
							esc_attr( preg_replace( '/[^0-9+]/', '', $flotille_manifest_value ) ),
							esc_html( $flotille_manifest_value )
						);
					}
				} elseif ( 'color' === $flotille_manifest_ftype ) {
					printf(
						'<span class="flotille-manifest-fields__swatch" style="background:%s" aria-hidden="true"></span> %s',
						esc_attr( $flotille_manifest_value ),
						esc_html( $flotille_manifest_value )
					);
				} elseif ( 'media' === $flotille_manifest_ftype ) {
					printf(
						'<img src="%s" alt="" loading="lazy" class="flotille-manifest-fields__image" />',
						esc_url( $flotille_manifest_value )
					);
				} elseif ( 'gallery' === $flotille_manifest_ftype ) {
					$flotille_manifest_urls = array_filter( array_map( 'trim', explode( ',', $flotille_manifest_value ) ) );
					if ( ! empty( $flotille_manifest_urls ) ) {
						echo '<span class="flotille-manifest-fields__gallery">';
						foreach ( $flotille_manifest_urls as $flotille_manifest_url ) {
							printf(
								'<img src="%s" alt="" loading="lazy" class="flotille-manifest-fields__gallery-image" />',
								esc_url( $flotille_manifest_url )
							);
						}
						echo '</span>';
					}
				} elseif ( 'rich_text' === $flotille_manifest_ftype ) {
					echo wp_kses_post( (string) $flotille_manifest_row['raw'] );
				} elseif ( 'group' === $flotille_manifest_ftype ) {
					$flotille_manifest_grows = Format::group_rows( $flotille_manifest_row['raw'], $flotille_manifest_field );
					$flotille_manifest_subs  = (array) ( $flotille_manifest_field['subfields'] ?? array() );
					if ( ! empty( $flotille_manifest_grows ) && ! empty( $flotille_manifest_subs ) ) {
						echo '<table class="flotille-manifest-fields__group"><thead><tr>';
						foreach ( $flotille_manifest_subs as $flotille_manifest_sub ) {
							echo '<th>' . esc_html( (string) $flotille_manifest_sub['label'] ) . '</th>';
						}
						echo '</tr></thead><tbody>';
						foreach ( $flotille_manifest_grows as $flotille_manifest_grow ) {
							echo '<tr>';
							foreach ( $flotille_manifest_subs as $flotille_manifest_sub ) {
								echo '<td>' . esc_html( (string) ( $flotille_manifest_grow[ $flotille_manifest_sub['key'] ] ?? '' ) ) . '</td>';
							}
							echo '</tr>';
						}
						echo '</tbody></table>';
					}
				} else {
					echo esc_html( $flotille_manifest_value );
				}//end if
				?>
			</dd>
		</div>
	<?php endforeach; ?>
</dl>
<?php
