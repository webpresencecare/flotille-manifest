<?php
/**
 * The flotille-manifest/pixel-wall block: server-rendered wall of sponsor logos and, for signed-in members who own a
 * published directory entry, a drag-to-select layer whose Confirm sends the request (REST, Wall\Requests). Everyone
 * else sees the wall and a line to sign in or join the directory. The browser side is an Interactivity API store (view.js,
 * namespace flotille-manifest/pixel-wall): its context and state are written here,
 * so the server renders what the script would show before it runs.
 *
 * @package Flotille\Manifest\Wall
 */

declare( strict_types=1 );

namespace Flotille\Manifest\Wall;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and renders the front-end wall.
 */
class Block {

	/**
	 * Register one of the built editor scripts (build/wall/<name>.js, from src/wall/<name>/)
	 * with the dependencies and version of its generated asset file, and its
	 * translations from the plugin's own languages/ folder (WordPress would only
	 * look in wp-content/languages/plugins/).
	 *
	 * @param non-empty-string $handle     Script handle.
	 * @param string           $name       Entry name of the build (package.json, build:wall).
	 * @param string[]         $extra_deps Handles of our own scripts it needs.
	 * @return void
	 */
	public static function register_built_script( string $handle, string $name, array $extra_deps = array() ): void {
		$asset_file = FLOTILLE_MANIFEST_DIR . '/build/wall/' . $name . '.asset.php';
		$asset      = file_exists( $asset_file ) ? require $asset_file : array();
		$src        = plugins_url( 'build/wall/' . $name . '.js', FLOTILLE_MANIFEST_FILE );
		wp_register_script(
			$handle,
			'' !== $src ? $src : false,
			array_merge( (array) ( $asset['dependencies'] ?? array() ), $extra_deps ),
			(string) ( $asset['version'] ?? FLOTILLE_MANIFEST_VERSION ),
			true
		);
		wp_set_script_translations( $handle, 'flotille-manifest', FLOTILLE_MANIFEST_DIR . '/languages' );
	}

	/**
	 * The line shown instead of the selection: to visitors, sign in (or the page with the Join block); to signed-in
	 * people without a published entry, add or claim one; to administrators while the Directory is off, that the wall
	 * needs it.
	 *
	 * @param bool $directory Whether the Directory part runs.
	 * @return string HTML.
	 */
	public static function invite( bool $directory ): string {
		if ( ! $directory ) {
			return current_user_can( 'manage_options' )
				? '<p class="flotille-manifest-wall__invite">' . esc_html__( 'Members choose areas through their directory entry: switch the Directory on in Flotille Manifest, Settings.', 'flotille-manifest' ) . '</p>'
				: '';
		}
		$page = (int) Settings::get( 'join_page' );
		$join = $page > 0 && 'publish' === get_post_status( $page ) ? (string) get_permalink( $page ) : '';
		if ( ! is_user_logged_in() ) {
			$url  = '' !== $join ? $join : wp_login_url( (string) get_permalink() );
			$text = __( 'Sign in and add or claim your directory entry to choose an area on the wall.', 'flotille-manifest' );
		} else {
			$url  = '' !== $join ? $join : admin_url( 'post-new.php?post_type=' . \Flotille\Manifest\Directory\Post_Types::POST_TYPE );
			$text = __( 'Add or claim your directory entry (published after review) to choose an area on the wall.', 'flotille-manifest' );
		}
		return '<p class="flotille-manifest-wall__invite"><a href="' . esc_url( $url ) . '">' . esc_html( $text ) . '</a></p>';
	}

	/** Interactivity API store namespace of the wall. */
	const STORE = 'flotille-manifest/pixel-wall';

	/**
	 * Render callback.
	 *
	 * @param array<string, mixed> $attributes Block attributes (align, margin and
	 *                                         class reach the markup through
	 *                                         get_block_wrapper_attributes()).
	 * @param string               $content    Rendered inner blocks: the Sponsor
	 *                                         list, when the wall has one.
	 * @return string
	 */
	public static function render( array $attributes, string $content = '' ): string {
		unset( $attributes );

		// The wall's List view is the Sponsor list block inside it (nothing
		// when there is no live sponsor): hidden until its tab is chosen.
		$list_html = '';
		if ( '' !== trim( $content ) ) {
			$tags = new \WP_HTML_Tag_Processor( $content );
			if ( $tags->next_tag( array( 'class_name' => 'wp-block-flotille-manifest-pixel-wall-sponsors' ) ) ) {
				$tags->add_class( 'flotille-manifest-wall__list' );
				$tags->set_attribute( 'hidden', true );
				$list_html = $tags->get_updated_html();
			}
		}

		$s               = Settings::all();
		$reserved_label  = Settings::label( 'reserved_label' );
		$scheduled_label = Settings::label( 'scheduled_label' );
		$canvas_w        = (int) $s['canvas_w'];
		$canvas_h        = (int) $s['canvas_h'];

		$placements = Post_Types::get_placements();
		$reserved   = Post_Types::get_reserved_requests();

		// Live placements render as logo links. Reserved (Pending Review),
		// scheduled (future publish date), and (under "reserve" expiry mode)
		// expired placements render as greyed, space-blocking boxes; everything
		// else is already filtered out of get_placements().
		$live   = array();
		$greyed = array();
		foreach ( $placements as $p ) {
			switch ( $p['state'] ) {
				case Post_Types::STATE_LIVE:
					$live[] = $p;
					break;
				case Post_Types::STATE_SCHEDULED:
					$greyed[] = array_merge( $p, array( 'label' => $scheduled_label ) );
					break;
				case Post_Types::STATE_RESERVED:
					$greyed[] = array_merge( $p, array( 'label' => $reserved_label ) );
					break;
				case Post_Types::STATE_EXPIRED:
					if ( 'reserve' === $s['expiry_mode'] ) {
						$greyed[] = array_merge( $p, array( 'label' => $reserved_label ) );
					}
					break;
			}
		}
		foreach ( $reserved as $r ) {
			$greyed[] = array_merge( $r, array( 'label' => $reserved_label ) );
		}

		// Rects the client uses for its collision check (raw; the script adds the buffer).
		$occupied = array();
		foreach ( array_merge( $live, $greyed ) as $rect ) {
			$occupied[] = array(
				'x' => (int) $rect['x'],
				'y' => (int) $rect['y'],
				'w' => (int) $rect['w'],
				'h' => (int) $rect['h'],
			);
		}

		// Sponsor name and categories of each live placement (tiles, card, list).
		foreach ( $live as $i => $p ) {
			$live[ $i ]['label']     = '' !== $p['link_name'] ? $p['link_name'] : get_the_title( $p['id'] );
			$live[ $i ]['cats_text'] = implode( ', ', array_filter( array_map( 'strval', $p['cats'] ) ) );
		}

		// Only members with a published entry of their own choose an area; the wall needs the Directory part.
		$directory  = \Flotille\Manifest\Settings::part_on( 'directory' );
		$entries    = $directory ? Requests::member_entries( get_current_user_id() ) : array();
		$selectable = array() !== $entries;
		$choices    = array();
		foreach ( $entries as $entry_id => $entry_title ) {
			$choices[] = array(
				'id'     => $entry_id,
				'title'  => $entry_title,
				'credit' => \Flotille\Manifest\Directory\Sponsors::credit( $entry_id ),
			);
		}
		$money    = \Flotille\Manifest\Payments::money_format();
		$rel      = trim( (string) $s['rel'] );
		$rel_attr = '' !== $rel ? ' rel="' . esc_attr( $rel ) . '"' : '';
		$kbd_help = wp_unique_id( 'flotille-manifest-wall-kbd-' );
		$entry_id = wp_unique_id( 'flotille-manifest-wall-entry-' );
		$hint     = __( 'Drag a rectangle over an empty area to choose your spot. On a touch screen, tap to drop a box, then resize it.', 'flotille-manifest' );
		$keyboard = __( 'Keyboard: press Enter to place a box, arrow keys to move it, Shift + arrow keys to resize it, Enter again to send your request, Escape to cancel.', 'flotille-manifest' );

		// Strings and derived values of the store: the closure lets the server render the tabs' state.
		wp_interactivity_state(
			self::STORE,
			array(
				'strings'       => array(
					'hint'     => $hint,
					'keyboard' => $keyboard,
					'invalid'  => __( 'That area overlaps a taken spot or its spacing buffer: move or resize it.', 'flotille-manifest' ),
					'price'    => __( 'Estimated price:', 'flotille-manifest' ),
					'full'     => __( 'There is no free area left on the wall.', 'flotille-manifest' ),
					'done'     => __( 'Your request was sent: the area is now reserved for you. You will get an email once it is reviewed.', 'flotille-manifest' ),
					'sending'  => __( 'Sending your request…', 'flotille-manifest' ),
					'failed'   => __( 'Your request could not be sent. Please try again.', 'flotille-manifest' ),
				),
				'reservedLabel' => $reserved_label,
				'restUrl'       => $selectable ? rest_url( \Flotille\Manifest\Rest::REST_NAMESPACE . '/wall/requests' ) : '',
				'restNonce'     => $selectable ? wp_create_nonce( 'wp_rest' ) : '',
				'isActiveTab'   => static function (): bool {
					$context = wp_interactivity_get_context();
					return ( $context['tab'] ?? '' ) === ( $context['mode'] ?? 'fit' );
				},
			)
		);

		// Each wall's own values; the script changes the ones below "view" as the visitor works.
		$context = array(
			'canvasW'       => $canvas_w,
			'canvasH'       => $canvas_h,
			'snap'          => (int) $s['snap'],
			'buffer'        => (int) $s['buffer'],
			'minW'          => (int) $s['min_w'],
			'minH'          => (int) $s['min_h'],
			'pricePerPixel' => (float) $s['price_per_pixel'],
			'currency'      => $money['sign'],
			'currencyRight' => 'left' !== $money['position'] && '' !== $money['position'],
			'selectable'    => $selectable,
			'entries'       => $choices,
			'entry'         => $selectable ? (int) $choices[0]['id'] : 0,
			'sending'       => false,
			'hasList'       => '' !== $list_html,
			'occupied'      => $occupied,
			'view'          => 'fit',
			'mode'          => 'fit',
			'narrow'        => false,
			'tabsShown'     => false,
			'sel'           => null,
			'selValid'      => false,
			'toolbar'       => false,
			'hint'          => $hint,
			'announcement'  => '',
			'added'         => array(),
			'card'          => array(
				'open'    => false,
				'name'    => '',
				'cats'    => '',
				'img'     => null,
				'href'    => null,
				'byFocus' => false,
			),
		);

		$wrapper = get_block_wrapper_attributes(
			array(
				'class' => 'flotille-manifest-wall',
				'style' => '--flotille-manifest-wall-grid:' . $s['grid_color'] . ';--flotille-manifest-wall-reserved:' . $s['reserved_color'],
			)
		);

		ob_start();
		?>
		<div
			<?php echo $wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- get_block_wrapper_attributes() escapes. ?>
			data-wp-interactive="<?php echo esc_attr( self::STORE ); ?>"
			<?php echo wp_interactivity_data_wp_context( $context ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core escapes the attribute. ?>
			data-wp-init="callbacks.init"
			data-wp-on-document--keydown="callbacks.documentKeydown"
		>
			<div class="flotille-manifest-wall__viewtabs" role="group" aria-label="<?php esc_attr_e( 'Wall view', 'flotille-manifest' ); ?>" hidden data-wp-bind--hidden="!context.tabsShown">
				<?php
				$tabs = array(
					'fit'    => __( 'Whole wall', 'flotille-manifest' ),
					'actual' => __( 'Actual size', 'flotille-manifest' ),
				);
				if ( '' !== $list_html ) {
					$tabs['list'] = __( 'List', 'flotille-manifest' );
				}
				foreach ( $tabs as $tab => $tab_label ) :
					?>
					<button
						type="button"
						class="flotille-manifest-wall__viewtab wp-element-button"
						<?php echo wp_interactivity_data_wp_context( array( 'tab' => $tab ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core escapes the attribute. ?>
						data-wp-on--click="actions.setView"
						data-wp-class--is-active="state.isActiveTab"
						data-wp-bind--aria-pressed="state.isActiveTab"
						<?php echo 'actual' === $tab ? 'data-wp-bind--hidden="!context.narrow"' : ''; ?>
					><?php echo esc_html( $tab_label ); ?></button>
				<?php endforeach; ?>
			</div>
			<?php if ( $selectable ) : ?>
				<div class="flotille-manifest-wall__bar">
					<p class="flotille-manifest-wall__hint" data-wp-text="context.hint"><?php echo esc_html( $hint ); ?></p>
					<div class="flotille-manifest-wall__toolbar" hidden data-wp-bind--hidden="!context.toolbar">
						<?php if ( count( $choices ) > 1 ) : ?>
							<label class="flotille-manifest-wall__entry" for="<?php echo esc_attr( $entry_id ); ?>"><?php esc_html_e( 'For your entry', 'flotille-manifest' ); ?>
								<select id="<?php echo esc_attr( $entry_id ); ?>" data-wp-on--change="actions.chooseEntry">
									<?php foreach ( $choices as $choice ) : ?>
										<option value="<?php echo esc_attr( (string) $choice['id'] ); ?>"><?php echo esc_html( $choice['title'] ); ?></option>
									<?php endforeach; ?>
								</select>
							</label>
						<?php endif; ?>
						<button type="button" class="flotille-manifest-wall__confirm wp-element-button" data-wp-bind--disabled="state.cannotSend" data-wp-on--click="actions.confirm"><?php esc_html_e( 'Send my request', 'flotille-manifest' ); ?></button>
						<button type="button" class="flotille-manifest-wall__cancel wp-element-button" data-wp-on--click="actions.cancel"><?php esc_html_e( 'Cancel', 'flotille-manifest' ); ?></button>
					</div>
				</div>
				<p class="flotille-manifest-wall__sr" id="<?php echo esc_attr( $kbd_help ); ?>"><?php echo esc_html( $keyboard ); ?></p>
				<p class="flotille-manifest-wall__live flotille-manifest-wall__sr" role="status" aria-live="polite" data-wp-text="context.announcement"></p>
			<?php endif; ?>
			<?php
			if ( ! $selectable ) :
				echo self::invite( $directory ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with esc_html() and esc_url().
			endif;
			?>
			<div class="flotille-manifest-wall__scroll">
				<div
					class="flotille-manifest-wall__canvas"
					style="width:<?php echo esc_attr( (string) $canvas_w ); ?>px;height:<?php echo esc_attr( (string) $canvas_h ); ?>px"
					data-wp-on--pointerdown="actions.canvasPointerDown"
					data-wp-on--pointermove="actions.canvasPointerMove"
					data-wp-on--pointerup="actions.canvasPointerUp"
					data-wp-on--pointercancel="actions.canvasPointerCancel"
					data-wp-on--click="actions.canvasClick"
					data-wp-on--focusin="actions.canvasFocusIn"
					data-wp-on--focusout="actions.canvasFocusOut"
					<?php if ( $selectable ) : ?>
						tabindex="0"
						role="application"
						aria-roledescription="<?php esc_attr_e( 'sponsor wall', 'flotille-manifest' ); ?>"
						aria-label="<?php esc_attr_e( 'Choose an area on the wall', 'flotille-manifest' ); ?>"
						aria-describedby="<?php echo esc_attr( $kbd_help ); ?>"
						data-wp-on--keydown="actions.canvasKeydown"
						data-wp-on--focus="actions.canvasFocus"
						data-wp-on--blur="actions.canvasBlur"
					<?php endif; ?>
				>
					<?php
					foreach ( $live as $p ) :
						$style     = sprintf( 'left:%dpx;top:%dpx;width:%dpx;height:%dpx', $p['x'], $p['y'], $p['w'], $p['h'] );
						$label     = (string) $p['label'];
						$cats_text = (string) $p['cats_text'];
						$aria      = '' !== $cats_text ? $label . ' (' . $cats_text . ')' : $label;
						// Tips open above a tile near the bottom and end-aligned near the right edge, so
						// they are not cut off by the wall's frame.
						$tile_class = 'flotille-manifest-wall__tile';
						if ( $p['y'] + $p['h'] > $canvas_h - 80 ) {
							$tile_class .= ' is-tip-up';
						}
						if ( $p['x'] > $canvas_w - 220 ) {
							$tile_class .= ' is-tip-end';
						}
						$tile_data = sprintf( 'data-name="%s" data-cats="%s"', esc_attr( $label ), esc_attr( $cats_text ) );

						ob_start();
						?>
						<span class="flotille-manifest-wall__tip" aria-hidden="true">
							<span class="flotille-manifest-wall__tip-name"><?php echo esc_html( $label ); ?></span>
							<?php if ( '' !== $cats_text ) : ?>
								<span class="flotille-manifest-wall__tip-cats"><?php echo esc_html( $cats_text ); ?></span>
							<?php endif; ?>
						</span>
						<?php if ( '' !== $p['img'] ) : ?>
							<img src="<?php echo esc_url( $p['img'] ); ?>" alt="<?php echo esc_attr( $p['alt'] ); ?>" loading="lazy" decoding="async" />
						<?php endif; ?>
						<?php
						$inner = (string) ob_get_clean();
						?>
						<?php if ( '' !== $p['url'] ) : ?>
							<a
								class="<?php echo esc_attr( $tile_class ); ?>"
								<?php echo $tile_data; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>
								style="<?php echo esc_attr( $style ); ?>"
								href="<?php echo esc_url( $p['url'] ); ?>"
								target="_blank"
								<?php echo $rel_attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>
								aria-label="<?php echo esc_attr( $aria ); ?>"
							><?php echo $inner; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built above from esc_html/esc_url/esc_attr parts. ?></a>
						<?php else : ?>
							<span class="<?php echo esc_attr( $tile_class ); ?>" <?php echo $tile_data; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?> style="<?php echo esc_attr( $style ); ?>" tabindex="0" role="img" aria-label="<?php echo esc_attr( $aria ); ?>"><?php echo $inner; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built above from esc_html/esc_url/esc_attr parts. ?></span>
						<?php endif; ?>
					<?php endforeach; ?>

					<?php
					foreach ( $greyed as $r ) :
						$style = sprintf( 'left:%dpx;top:%dpx;width:%dpx;height:%dpx', $r['x'], $r['y'], $r['w'], $r['h'] );
						?>
						<span class="flotille-manifest-wall__reserved" style="<?php echo esc_attr( $style ); ?>" aria-hidden="true"><span><?php echo esc_html( (string) $r['label'] ); ?></span></span>
					<?php endforeach; ?>

					<template data-wp-each--box="context.added">
						<span class="flotille-manifest-wall__reserved is-new" aria-hidden="true" data-wp-style--left="state.boxLeft" data-wp-style--top="state.boxTop" data-wp-style--width="state.boxWidth" data-wp-style--height="state.boxHeight"><span data-wp-text="state.reservedLabel"></span></span>
					</template>

					<div
						class="flotille-manifest-wall__marquee"
						hidden
						data-wp-bind--hidden="!context.sel"
						data-wp-class--is-invalid="!context.selValid"
						data-wp-watch="callbacks.drawMarquee"
						data-wp-on--pointerdown="actions.marqueePointerDown"
						data-wp-on--pointermove="actions.marqueePointerMove"
						data-wp-on--pointerup="actions.marqueePointerUp"
						data-wp-on--pointercancel="actions.marqueePointerUp"
					></div>
				</div>
			</div>

			<?php
			echo $list_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- rendered blocks.
			if ( $live ) :
				?>
				<div class="flotille-manifest-wall__card" hidden data-wp-bind--hidden="!context.card.open" data-wp-bind--aria-hidden="context.card.byFocus">
					<span class="flotille-manifest-wall__card-logo"><img alt="" hidden data-wp-bind--src="context.card.img" data-wp-bind--hidden="!context.card.img" /></span>
					<span class="flotille-manifest-wall__card-text">
						<strong class="flotille-manifest-wall__card-name" data-wp-text="context.card.name"></strong>
						<span class="flotille-manifest-wall__card-cats" data-wp-text="context.card.cats"></span>
					</span>
					<a class="flotille-manifest-wall__card-visit wp-element-button" target="_blank"<?php echo $rel_attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?> data-wp-bind--href="context.card.href" data-wp-bind--hidden="!context.card.href"><?php esc_html_e( 'Visit website', 'flotille-manifest' ); ?></a>
					<button type="button" class="flotille-manifest-wall__card-close" aria-label="<?php esc_attr_e( 'Close', 'flotille-manifest' ); ?>" data-wp-on--click="actions.hideCard">&times;</button>
				</div>
			<?php endif; ?>
		</div>

		<?php
		return (string) ob_get_clean();
	}
}
