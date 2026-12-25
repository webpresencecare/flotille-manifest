<?php
/**
 * Payments of approved requests: a Pixel Wall area (Wall\Requests) and the sponsor status of an entry
 * (Directory\Sponsors), through FluentCart's "custom items" when FluentCart is active, or arranged with the site and
 * marked paid by hand.
 *
 * FluentCart custom items (FluentCart's own documented way to sell what is not one of its products):
 * - pay link: `/?fluent-cart=instant_checkout&is_custom=true&item_id=<item id>&quantity=1`;
 * - item id: WALL_BASE + the request's post ID, or SPONSOR_BASE + the sponsor request's row id. The same number is the
 *   item's `post_id` (FluentCart needs a non-zero one for its "pay this order" link): far above any real post ID;
 * - the price always comes from the amount stored at approval (never from the browser); the link is refused (redirect)
 *   unless the signed-in member owns the request, it is approved, not past its deadline, and has no order yet;
 * - `fluent_cart/order_created` records the order on the request (one order per request: a second link is refused, but
 *   the same order may be retried at checkout, after a declined card); `fluent_cart/order_paid` (and `order_paid_done`,
 *   a safety net; both idempotent) marks it paid; a payment for a request no longer waiting for it (expired, released,
 *   already paid by hand) is reported (`flotille_manifest_payment_unmatched`, email to the reviewers); a full refund or
 *   a cancelled order undoes only what that order paid.
 *
 * Also the daily task (CRON): approvals not paid in time expire, periods that are over end.
 *
 * @package Flotille\Manifest
 */

declare( strict_types=1 );

namespace Flotille\Manifest;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * FluentCart bridge, amounts and the daily task.
 */
final class Payments {

	/** First item id of wall requests. */
	public const WALL_BASE = 9100000000;

	/** First item id of sponsor requests. */
	public const SPONSOR_BASE = 9200000000;

	/** Ids per kind. */
	public const RANGE = 100000000;

	/** Daily task. */
	public const CRON = 'flotille_manifest_daily';

	/** Key of our marker in an item's `other_info`. */
	public const INFO_KEY = 'flotille_manifest';

	/**
	 * Hooks (the FluentCart ones only matter while FluentCart runs).
	 *
	 * @return void
	 */
	public static function init(): void {
		add_filter( 'fluent_cart/cart/validate_custom_item', array( __CLASS__, 'custom_item' ), 10, 2 );
		add_filter( 'fluent_cart/cart/custom_item_quantity_changed', array( __CLASS__, 'keep_quantity' ), 10, 2 );
		add_filter( 'fluent_cart/payment/validate_custom_item', array( __CLASS__, 'payment_item' ), 10, 2 );
		add_filter( 'fluent_cart/checkout/validate_data', array( __CLASS__, 'validate_checkout' ), 10, 2 );
		add_filter( 'fluent_cart/coupon/will_skip_item', array( __CLASS__, 'skip_coupon' ), 10, 2 );
		add_action( 'fluent_cart/order_created', array( __CLASS__, 'on_created' ) );
		add_action( 'fluent_cart/order_paid', array( __CLASS__, 'on_paid' ) );
		add_action( 'fluent_cart/order_paid_done', array( __CLASS__, 'on_paid' ) );
		add_action( 'fluent_cart/order_fully_refunded', array( __CLASS__, 'on_undone' ) );
		add_action( 'fluent_cart/order_status_changed_to_canceled', array( __CLASS__, 'on_undone' ) );
		add_action( self::CRON, array( __CLASS__, 'daily' ) );
		add_action( 'init', array( __CLASS__, 'schedule' ) );
	}

	/**
	 * Whether FluentCart runs on the site.
	 *
	 * @return bool
	 */
	public static function active(): bool {
		return defined( 'FLUENTCART_VERSION' );
	}

	/**
	 * Schedules the daily task on the current site.
	 *
	 * @return void
	 */
	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON );
		}
	}

	/**
	 * Removes the daily task from the current site.
	 *
	 * @return void
	 */
	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::CRON );
	}

	/**
	 * The daily task: expiries and ends, for each part that runs.
	 *
	 * @return void
	 */
	public static function daily(): void {
		if ( Settings::part_on( 'directory' ) ) {
			Directory\Sponsors::daily();
		}
		if ( Settings::part_on( 'wall' ) ) {
			Wall\Requests::daily();
		}
	}

	/**
	 * FluentCart item id of a request.
	 *
	 * @param string $kind wall or sponsor.
	 * @param int    $id   Request id.
	 * @return int
	 */
	public static function item_id( string $kind, int $id ): int {
		return ( 'wall' === $kind ? self::WALL_BASE : self::SPONSOR_BASE ) + $id;
	}

	/**
	 * The request behind a FluentCart item id, if it is one of ours.
	 *
	 * @param mixed $item_id Item id.
	 * @return array{kind: string, id: int}|null
	 */
	public static function parse( $item_id ): ?array {
		if ( ! is_numeric( $item_id ) ) {
			return null;
		}
		$item_id = (int) $item_id;
		foreach ( array(
			'wall'    => self::WALL_BASE,
			'sponsor' => self::SPONSOR_BASE,
		) as $kind => $base ) {
			if ( $item_id > $base && $item_id < $base + self::RANGE ) {
				return array(
					'kind' => $kind,
					'id'   => $item_id - $base,
				);
			}
		}
		return null;
	}

	/**
	 * The link that starts the payment of an approved request (FluentCart's checkout), or '' without FluentCart.
	 *
	 * @param string $kind wall or sponsor.
	 * @param int    $id   Request id.
	 * @return string
	 */
	public static function pay_url( string $kind, int $id ): string {
		if ( ! self::active() ) {
			return '';
		}
		return add_query_arg(
			array(
				'fluent-cart' => 'instant_checkout',
				'is_custom'   => 'true',
				'item_id'     => self::item_id( $kind, $id ),
				'quantity'    => 1,
			),
			home_url( '/' )
		);
	}

	/**
	 * An amount as shown to people: FluentCart's store currency and format when it runs, else a plain number.
	 *
	 * @param float $amount Amount, in units of the store currency.
	 * @return string
	 */
	public static function amount_text( float $amount ): string {
		if ( self::active() && class_exists( '\FluentCart\Api\CurrencySettings' ) ) {
			return wp_strip_all_tags( html_entity_decode( (string) \FluentCart\Api\CurrencySettings::getFormattedPrice( self::cents( $amount ) ) ) );
		}
		$whole = 0.0 === fmod( $amount, 1.0 );
		return number_format_i18n( $amount, $whole ? 0 : 2 );
	}

	/**
	 * The store currency's sign and its side, for amounts written in the visitor's browser ('' without FluentCart).
	 *
	 * @return array{sign: string, position: string}
	 */
	public static function money_format(): array {
		if ( self::active() && class_exists( '\FluentCart\Api\CurrencySettings' ) ) {
			return array(
				'sign'     => (string) \FluentCart\Api\CurrencySettings::get( 'currency_sign' ),
				'position' => (string) \FluentCart\Api\CurrencySettings::get( 'currency_position' ),
			);
		}
		return array(
			'sign'     => '',
			'position' => 'left',
		);
	}

	/**
	 * An amount in the smallest unit FluentCart stores (cents; units for zero-decimal currencies).
	 *
	 * @param float $amount Amount.
	 * @return int
	 */
	public static function cents( float $amount ): int {
		$zero = self::active() && class_exists( '\FluentCart\Api\CurrencySettings' ) && \FluentCart\Api\CurrencySettings::get( 'is_zero_decimal' );
		return (int) round( $zero ? $amount : $amount * 100 );
	}

	/**
	 * What a request is, as a payment: who may pay it, how much, whether it can be paid now.
	 *
	 * @param string $kind wall or sponsor.
	 * @param int    $id   Request id.
	 * @return array{owner: int, amount: float, title: string, url: string, payable: bool, ordered: bool, order: int}|null
	 */
	public static function describe( string $kind, int $id ): ?array {
		if ( 'wall' === $kind ) {
			return Wall\Requests::payment( $id );
		}
		$row = Directory\Claims::get( $id );
		if ( ! $row || ! Directory\Sponsors::is_sponsor_row( $row ) ) {
			return null;
		}
		$entry = (int) $row->entry_id;
		$pay   = Directory\Sponsors::pay( $entry );
		return array(
			'owner'   => (int) $row->user_id,
			'amount'  => $pay['amount'],
			'title'   => sprintf(
				/* translators: %s: directory entry title. */
				__( 'Sponsor: %s', 'flotille-manifest' ),
				get_the_title( $entry )
			),
			'url'     => (string) get_permalink( $entry ),
			'payable' => Directory\Sponsors::payable( $row ),
			'ordered' => $pay['order'] > 0,
			'order'   => $pay['order'],
		);
	}

	/**
	 * Marks a request paid (idempotent).
	 *
	 * @param string $kind     wall or sponsor.
	 * @param int    $id       Request id.
	 * @param int    $order_id Order id (0: by hand).
	 * @return bool Whether this call marked it paid.
	 */
	public static function mark_paid( string $kind, int $id, int $order_id = 0 ): bool {
		return 'wall' === $kind ? Wall\Requests::mark_paid( $id, $order_id ) : Directory\Sponsors::mark_paid( $id, $order_id );
	}

	/**
	 * FluentCart asks what a custom item is: ours become an item at the stored price; a link that may not be paid is
	 * refused by sending the member back to the entry, the instant checkout cannot be stopped otherwise.
	 *
	 * @param mixed                $item Item so far (null, or the cart's item).
	 * @param array<string, mixed> $args item_id, quantity, is_custom, action.
	 * @return mixed
	 */
	public static function custom_item( $item, $args ) {
		$args    = is_array( $args ) ? $args : array();
		$request = self::parse( $args['item_id'] ?? null );
		if ( null === $request ) {
			return $item;
		}
		$about   = self::describe( $request['kind'], $request['id'] );
		$allowed = null !== $about && $about['payable'] && ! $about['ordered'] && get_current_user_id() > 0 && get_current_user_id() === $about['owner'];
		if ( ! $allowed ) {
			if ( 'instant_checkout' === ( $args['action'] ?? '' ) ) {
				$back = null !== $about && '' !== $about['url'] ? $about['url'] : home_url( '/' );
				wp_safe_redirect( add_query_arg( 'flotille-manifest-payment', 'unavailable', $back ) );
				exit;
			}
			return null;
		}
		return self::item( $request['kind'], $request['id'], $about );
	}

	/**
	 * Our item, in the shape FluentCart's custom items take.
	 *
	 * @param string                                                                                                 $kind  wall or sponsor.
	 * @param int                                                                                                    $id    Request id.
	 * @param array{owner: int, amount: float, title: string, url: string, payable: bool, ordered: bool, order: int} $about The request.
	 * @return object
	 */
	private static function item( string $kind, int $id, array $about ): object {
		$item_id = self::item_id( $kind, $id );
		$cents   = self::cents( $about['amount'] );
		return (object) array(
			'id'                => $item_id,
			'item_id'           => $item_id,
			'object_id'         => $item_id,
			'post_id'           => $item_id,
			'item_price'        => $cents,
			'price'             => $cents,
			'unit_price'        => $cents,
			'quantity'          => 1,
			'title'             => $about['title'],
			'post_title'        => $about['title'],
			'payment_type'      => 'onetime',
			'fulfillment_type'  => 'digital',
			'sold_individually' => 1,
			'is_custom'         => true,
			'view_url'          => $about['url'],
			'other_info'        => array(
				'payment_type' => 'onetime',
				self::INFO_KEY => $kind . ':' . $id,
			),
		);
	}

	/**
	 * Our items stay at quantity 1.
	 *
	 * @param mixed                $item Item.
	 * @param array<string, mixed> $args item_id, quantity.
	 * @return mixed
	 */
	public static function keep_quantity( $item, $args ) {
		$args = is_array( $args ) ? $args : array();
		if ( null !== self::parse( $args['item_id'] ?? null ) && is_object( $item ) ) {
			$item = (object) array_merge( get_object_vars( $item ), array( 'quantity' => 1 ) );
		}
		return $item;
	}

	/**
	 * FluentCart's "pay this order" link (receipt, reminders): only the request's member, while it waits for payment.
	 *
	 * @param mixed                $pair Array of the product and the item.
	 * @param array<string, mixed> $data order_id, product_id, variation_id.
	 * @return mixed
	 */
	public static function payment_item( $pair, $data ) {
		$data    = is_array( $data ) ? $data : array();
		$request = self::parse( $data['variation_id'] ?? null );
		if ( null === $request ) {
			return $pair;
		}
		$about = self::describe( $request['kind'], $request['id'] );
		if ( null === $about || ! $about['payable'] || get_current_user_id() !== $about['owner'] ) {
			return array( null, null );
		}
		return $pair;
	}

	/**
	 * Checkout: refuses an approval that expired (or was paid) since the link was opened, or a second order for it. The
	 * order already recorded for the request may be tried again (FluentCart keeps it after a declined card).
	 *
	 * @param mixed                $errors Errors so far.
	 * @param array<string, mixed> $args   data, cart.
	 * @return mixed
	 */
	public static function validate_checkout( $errors, $args ) {
		$args     = is_array( $args ) ? $args : array();
		$cart     = $args['cart'] ?? null;
		$order_id = is_object( $cart ) && isset( $cart->order_id ) ? (int) $cart->order_id : 0;
		foreach ( self::cart_items( $cart ) as $request ) {
			$about = self::describe( $request['kind'], $request['id'] );
			if ( null === $about || ! $about['payable'] || ( $about['ordered'] && $about['order'] !== $order_id ) ) {
				$errors                             = is_array( $errors ) ? $errors : array();
				$errors['flotille_manifest']['due'] = __( 'This payment is no longer due: the approval expired or was already paid. Please contact the site.', 'flotille-manifest' );
			}
		}
		return $errors;
	}

	/**
	 * Coupons never apply to our items (the price is set in the plugin).
	 *
	 * @param mixed                $skip Whether to skip so far.
	 * @param array<string, mixed> $args item, coupon, cart.
	 * @return mixed
	 */
	public static function skip_coupon( $skip, $args ) {
		$args = is_array( $args ) ? $args : array();
		$item = $args['item'] ?? array();
		$id   = is_array( $item ) ? ( $item['object_id'] ?? null ) : ( is_object( $item ) ? ( $item->object_id ?? null ) : null );
		return null !== self::parse( $id ) ? true : $skip;
	}

	/**
	 * An order was created: the request now has it (a second link is refused).
	 *
	 * @param mixed $data Event data (order).
	 * @return void
	 */
	public static function on_created( $data ): void {
		$order = is_array( $data ) ? ( $data['order'] ?? null ) : null;
		foreach ( self::order_items( $order ) as $request ) {
			if ( 'wall' === $request['kind'] ) {
				Wall\Requests::set_order( $request['id'], self::order_id( $order ) );
			} else {
				Directory\Sponsors::set_order( $request['id'], self::order_id( $order ) );
			}
		}
	}

	/**
	 * An order was paid: its requests are paid.
	 *
	 * @param mixed $data Event data (order, transaction, customer, source).
	 * @return void
	 */
	public static function on_paid( $data ): void {
		$order    = is_array( $data ) ? ( $data['order'] ?? null ) : null;
		$order_id = self::order_id( $order );
		foreach ( self::order_items( $order ) as $request ) {
			if ( self::mark_paid( $request['kind'], $request['id'], $order_id ) || self::paid_by( $request['kind'], $request['id'] ) === $order_id ) {
				continue;
			}
			// Paid, but the request no longer waited for it (expired, released, paid by hand): someone must look.
			self::note_unmatched( $request['kind'], $request['id'], $order_id );
		}
	}

	/**
	 * The order that paid a request: its id, 0 when paid by hand (or nothing to pay), -1 when not paid.
	 *
	 * @param string $kind wall or sponsor.
	 * @param int    $id   Request id.
	 * @return int
	 */
	public static function paid_by( string $kind, int $id ): int {
		return 'wall' === $kind ? Wall\Requests::paid_by( $id ) : Directory\Sponsors::paid_by( $id );
	}

	/**
	 * Records and reports a payment that matched no waiting request (once per order and request).
	 *
	 * @param string $kind     wall or sponsor.
	 * @param int    $id       Request id.
	 * @param int    $order_id Order id.
	 * @return void
	 */
	private static function note_unmatched( string $kind, int $id, int $order_id ): void {
		$key   = 'flotille_manifest_unmatched_' . $kind . '_' . $id . '_' . $order_id;
		$known = (array) get_option( 'flotille_manifest_unmatched', array() );
		if ( isset( $known[ $key ] ) ) {
			return;
		}
		$known[ $key ] = array(
			'kind'  => $kind,
			'id'    => $id,
			'order' => $order_id,
			'time'  => time(),
		);
		update_option( 'flotille_manifest_unmatched', $known, false );

		/**
		 * Fires when an order pays a request that no longer waits for payment (expired, released, already paid): the
		 * money was taken and nothing was given for it. The reviewers get an email (Directory\Notifications).
		 *
		 * @param string $kind     wall or sponsor.
		 * @param int    $id       Request id.
		 * @param int    $order_id FluentCart order id.
		 */
		do_action( 'flotille_manifest_payment_unmatched', $kind, $id, $order_id );
	}

	/**
	 * Payments that matched no waiting request, newest first (shown with the request).
	 *
	 * @param string $kind wall or sponsor.
	 * @param int    $id   Request id.
	 * @return array<int, int> Order ids.
	 */
	public static function unmatched( string $kind, int $id ): array {
		$orders = array();
		foreach ( (array) get_option( 'flotille_manifest_unmatched', array() ) as $row ) {
			if ( is_array( $row ) && ( $row['kind'] ?? '' ) === $kind && (int) ( $row['id'] ?? 0 ) === $id ) {
				$orders[] = (int) ( $row['order'] ?? 0 );
			}
		}
		return $orders;
	}

	/**
	 * An order was fully refunded or cancelled: the requests it paid are not paid any more, and the requests waiting for it
	 * may be paid another way.
	 *
	 * @param mixed $data Event data (order).
	 * @return void
	 */
	public static function on_undone( $data ): void {
		$order    = is_array( $data ) ? ( $data['order'] ?? null ) : null;
		$order_id = self::order_id( $order );
		if ( $order_id < 1 ) {
			return;
		}
		foreach ( self::order_items( $order ) as $request ) {
			// Only what this order did is undone: a payment made another way (by hand) stays.
			if ( 'wall' === $request['kind'] ) {
				Wall\Requests::unpay( $request['id'], $order_id );
			} else {
				Directory\Sponsors::unpay( $request['id'], $order_id );
			}
		}
	}

	/**
	 * An order's id.
	 *
	 * @param mixed $order Order (FluentCart model or a stand-in object).
	 * @return int
	 */
	private static function order_id( $order ): int {
		return is_object( $order ) && isset( $order->id ) ? (int) $order->id : 0;
	}

	/**
	 * Our requests among an order's items.
	 *
	 * @param mixed $order Order with `order_items`.
	 * @return array<int, array{kind: string, id: int}>
	 */
	public static function order_items( $order ): array {
		$items = is_object( $order ) && isset( $order->order_items ) ? $order->order_items : array();
		return self::ours( is_iterable( $items ) ? $items : array() );
	}

	/**
	 * Our requests among a cart's items.
	 *
	 * @param mixed $cart Cart with `cart_data`.
	 * @return array<int, array{kind: string, id: int}>
	 */
	private static function cart_items( $cart ): array {
		$items = is_object( $cart ) && isset( $cart->cart_data ) ? $cart->cart_data : array();
		return self::ours( is_iterable( $items ) ? $items : array() );
	}

	/**
	 * Our requests among items (arrays or objects with `object_id` or our `other_info` marker), each once.
	 *
	 * @param iterable $items Items.
	 * @phpstan-param iterable<mixed> $items
	 * @return array<int, array{kind: string, id: int}>
	 */
	private static function ours( iterable $items ): array {
		$found = array();
		foreach ( $items as $item ) {
			$item    = is_object( $item ) ? (array) ( method_exists( $item, 'toArray' ) ? $item->toArray() : get_object_vars( $item ) ) : $item;
			$info    = is_array( $item ) ? ( $item['other_info'] ?? array() ) : array();
			$info    = is_string( $info ) ? json_decode( $info, true ) : $info;
			$request = is_array( $item ) ? self::parse( $item['object_id'] ?? null ) : null;
			if ( null === $request && is_array( $info ) && is_string( $info[ self::INFO_KEY ] ?? null ) ) {
				$parts   = explode( ':', $info[ self::INFO_KEY ] );
				$request = 2 === count( $parts ) && in_array( $parts[0], array( 'wall', 'sponsor' ), true )
					? array(
						'kind' => $parts[0],
						'id'   => (int) $parts[1],
					)
					: null;
			}
			if ( null !== $request && $request['id'] > 0 ) {
				$found[ $request['kind'] . ':' . $request['id'] ] = $request;
			}
		}
		return array_values( $found );
	}
}
