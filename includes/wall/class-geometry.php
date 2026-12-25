<?php
/**
 * Pure geometry helpers: snapping to the grid, bounds checks, and
 * buffer-aware rectangle overlap. No WordPress calls — the same logic is
 * mirrored in view.js so the client and server agree on what "collides".
 *
 * @package Flotille\Manifest\Wall
 */

declare( strict_types=1 );

namespace Flotille\Manifest\Wall;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Rectangle maths for the pixel wall.
 *
 * A "rect" is an associative array: x, y, w, h (all integers, in wall pixels,
 * measured from the top-left of the canvas).
 */
class Geometry {

	/**
	 * Snap a value down to the nearest multiple of $step.
	 *
	 * @param int $value Value to snap.
	 * @param int $step  Grid step.
	 * @return int
	 */
	public static function snap( int $value, int $step ): int {
		if ( $step < 1 ) {
			return $value;
		}
		return (int) ( floor( $value / $step ) * $step );
	}

	/**
	 * Normalise a rect: cast to int and snap position + size to the grid.
	 *
	 * @param array<string, mixed> $rect Raw rect.
	 * @param int                  $step Grid step.
	 * @return array<string, int>
	 */
	public static function snap_rect( array $rect, int $step ): array {
		return array(
			'x' => self::snap( (int) ( $rect['x'] ?? 0 ), $step ),
			'y' => self::snap( (int) ( $rect['y'] ?? 0 ), $step ),
			'w' => self::snap( (int) ( $rect['w'] ?? 0 ), $step ),
			'h' => self::snap( (int) ( $rect['h'] ?? 0 ), $step ),
		);
	}

	/**
	 * Whether a rect sits fully inside the canvas and meets the minimum size.
	 *
	 * @param array<string, int> $rect     Rect to test.
	 * @param int                $canvas_w Canvas width.
	 * @param int                $canvas_h Canvas height.
	 * @param int                $min_w    Minimum width.
	 * @param int                $min_h    Minimum height.
	 * @return bool
	 */
	public static function is_valid( array $rect, int $canvas_w, int $canvas_h, int $min_w, int $min_h ): bool {
		if ( $rect['w'] < $min_w || $rect['h'] < $min_h ) {
			return false;
		}
		if ( $rect['x'] < 0 || $rect['y'] < 0 ) {
			return false;
		}
		if ( $rect['x'] + $rect['w'] > $canvas_w || $rect['y'] + $rect['h'] > $canvas_h ) {
			return false;
		}
		return true;
	}

	/**
	 * Whether two rects overlap once $buffer pixels are added around $b.
	 *
	 * @param array<string, int> $a      First rect.
	 * @param array<string, int> $b      Second rect (the incumbent, gets the buffer).
	 * @param int                $buffer Buffer in pixels.
	 * @return bool
	 */
	public static function overlaps( array $a, array $b, int $buffer ): bool {
		$bx1 = $b['x'] - $buffer;
		$by1 = $b['y'] - $buffer;
		$bx2 = $b['x'] + $b['w'] + $buffer;
		$by2 = $b['y'] + $b['h'] + $buffer;

		$ax2 = $a['x'] + $a['w'];
		$ay2 = $a['y'] + $a['h'];

		return $a['x'] < $bx2 && $ax2 > $bx1 && $a['y'] < $by2 && $ay2 > $by1;
	}

	/**
	 * Whether $rect collides with any occupied rect (each expanded by $buffer).
	 *
	 * @param array<string, int>             $rect     Candidate rect.
	 * @param array<int, array<string, int>> $occupied Occupied rects.
	 * @param int                            $buffer   Buffer in pixels.
	 * @return bool
	 */
	public static function collides( array $rect, array $occupied, int $buffer ): bool {
		foreach ( $occupied as $other ) {
			if ( self::overlaps( $rect, $other, $buffer ) ) {
				return true;
			}
		}
		return false;
	}
}
