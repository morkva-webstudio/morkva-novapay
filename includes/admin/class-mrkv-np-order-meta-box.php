<?php
/**
 * "NovaPay" box on the order screen: the payment details NovaPay sent and the receipt link. The
 * NovaPay logo is in the order header (header_logo()), the morkva mark in the box title
 * (assets/css/morkva-novapay-order.css).
 *
 * @package MorkvaNovaPay
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class Mrkv_NP_Order_Meta_Box {

	/** The id the box has had since 0.1: a position the admin dragged it to is kept. */
	const BOX_ID = 'mrkv_novapay_order_meta';

	/** AJAX action (and nonce action) of "Check payment status". */
	const STATUS_ACTION = 'mrkv_novapay_admin_status';

	public static function register(): void {
		add_action( 'add_meta_boxes', [ __CLASS__, 'add' ], 30, 2 );
		add_action( 'admin_enqueue_scripts', [ __CLASS__, 'mrkv_novapay_styles_and_scripts' ] );
		add_action( 'woocommerce_admin_order_data_header_right', [ __CLASS__, 'header_logo' ] );
		add_action( 'wp_ajax_' . self::STATUS_ACTION, [ __CLASS__, 'ajax_status' ] );
	}

	/**
	 * "Check payment status": asks NovaPay for the session (get-status) and applies the answer the
	 * same way as the Thank you page does. The page reloads afterwards to show the new state.
	 */
	public static function ajax_status(): void {
		check_ajax_referer( self::STATUS_ACTION, 'nonce' );

		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_send_json_error( [ 'message' => __( 'You are not allowed to do this.', 'morkva-novapay' ) ], 403 );
		}

		$order      = wc_get_order( absint( $_POST['order_id'] ?? 0 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above.
		$session_id = self::applies( $order ) ? (string) $order->get_meta( Mrkv_NP_Postback::META_SESSION_ID ) : '';
		if ( '' === $session_id ) {
			wp_send_json_error( [ 'message' => __( 'This order has no NovaPay payment.', 'morkva-novapay' ) ], 400 );
		}

		$settings = (array) get_option( 'woocommerce_mrkv_novapay_settings', [] );
		if ( ! Mrkv_NP_Postback::fetch_details( $order, $session_id, $settings ) ) {
			wp_send_json_error( [ 'message' => __( 'NovaPay did not answer. Details are in the log.', 'morkva-novapay' ) ], 502 );
		}

		wp_send_json_success( [ 'status' => (string) $order->get_meta( Mrkv_NP_Postback::META_LAST_STATUS ) ] );
	}

	/**
	 * "Check payment status" for an unpaid order with a NovaPay session (assets/js/admin/order-box.js).
	 *
	 * @param WC_Order $order Order.
	 */
	public static function status_button( WC_Order $order ): void {
		if ( $order->is_paid() || '' === (string) $order->get_meta( Mrkv_NP_Postback::META_SESSION_ID ) ) {
			return;
		}

		printf(
			'<div class="mrkv-novapay-status"><button type="button" class="button" data-mrkv-order="%1$s" data-mrkv-nonce="%2$s">%3$s</button><p class="mrkv-novapay-status__result" aria-live="polite"></p></div>',
			esc_attr( (string) $order->get_id() ),
			esc_attr( wp_create_nonce( self::STATUS_ACTION ) ),
			esc_html__( 'Check payment status', 'morkva-novapay' )
		);
	}

	public static function mrkv_novapay_styles_and_scripts() {
		$section = filter_input( INPUT_GET, 'section', FILTER_DEFAULT );

		$allowed_sections = array( 'mrkv_novapay' );

		if ( in_array( $section, $allowed_sections, true ) ) {
			wp_enqueue_style( 'admin-mrkv-novapay', plugin_dir_url( MRKV_NOVAPAY_FILE ) . 'assets/css/morkva-novapay-admin.css', array(), MRKV_NOVAPAY_VERSION );
			wp_enqueue_script( 'admin-mrkv-novapay', plugin_dir_url( MRKV_NOVAPAY_FILE ) . 'assets/js/admin/admin-mrkv-novapay.js', array(), MRKV_NOVAPAY_VERSION, true );
			wp_localize_script( 'admin-mrkv-novapay', 'MrkvNovaPayAdmin', array( 'logos' => Mrkv_NovaPay_Gateway::logo_urls() ) );
		}
	}

	/**
	 * Whether the box belongs on this order.
	 *
	 * @param mixed $order Order.
	 */
	public static function applies( $order ): bool {
		return $order instanceof WC_Order && 'mrkv_novapay' === $order->get_payment_method();
	}

	public static function add( $screen_id, $post_or_order ): void {
		if ( ! in_array( $screen_id, self::screens(), true ) ) {
			return;
		}

		$order = self::resolve_order( $post_or_order );
		if ( ! self::applies( $order ) ) {
			return;
		}

		add_meta_box( self::BOX_ID, 'NovaPay', [ __CLASS__, 'render' ], $screen_id, 'side', 'high' );
		self::place_after_order_actions( $screen_id );
		add_filter( 'get_user_option_meta-box-order_' . $screen_id, [ __CLASS__, 'place_in_saved_order' ] );

		// Meta boxes are added before the admin header prints the styles, so this still lands in <head>.
		wp_enqueue_style( 'mrkv-novapay-order', plugin_dir_url( MRKV_NOVAPAY_FILE ) . 'assets/css/morkva-novapay-order.css', array(), MRKV_NOVAPAY_VERSION );
		wp_enqueue_script( 'mrkv-novapay-order', plugin_dir_url( MRKV_NOVAPAY_FILE ) . 'assets/js/admin/order-box.js', array(), MRKV_NOVAPAY_VERSION, true );
		wp_localize_script(
			'mrkv-novapay-order',
			'MrkvNovaPayOrder',
			array(
				'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
				'action'   => self::STATUS_ACTION,
				'checking' => __( 'Checking…', 'morkva-novapay' ),
			)
		);
	}

	/**
	 * NovaPay logo at the right of the order header (WooCommerce 9.9+), for orders paid with NovaPay.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function header_logo( $order ): void {
		if ( ! self::applies( $order ) ) {
			return;
		}

		printf(
			'<img class="mrkv-novapay-order-logo" src="%1$s" alt="NovaPay" title="%2$s" style="display:block;height:28px;width:auto;margin-left:auto;" />',
			esc_url( plugin_dir_url( MRKV_NOVAPAY_FILE ) . 'assets/images/novapay-logo-white.svg' ),
			esc_attr( $order->get_payment_method_title() )
		);
	}

	/**
	 * Payment details NovaPay sent for the order (postback or get-status): label => value, only
	 * the filled ones, in display order.
	 *
	 * @param WC_Order $order Order.
	 * @return array<string,string>
	 */
	public static function values( WC_Order $order ): array {
		$statuses = [
			'created'                    => __( 'Created', 'morkva-novapay' ),
			'processing'                 => __( 'Processing', 'morkva-novapay' ),
			'holded'                     => __( 'Funds held', 'morkva-novapay' ),
			'hold_confirmed'             => __( 'Hold confirmed', 'morkva-novapay' ),
			'processing_hold_completion' => __( 'Completing the hold', 'morkva-novapay' ),
			'paid'                       => __( 'Paid', 'morkva-novapay' ),
			'failed'                     => __( 'Failed', 'morkva-novapay' ),
			'processing_void'            => __( 'Cancelling', 'morkva-novapay' ),
			'voided'                     => __( 'Cancelled or refunded', 'morkva-novapay' ),
			'expired'                    => __( 'Expired', 'morkva-novapay' ),
		];
		$paytypes = [
			'card'       => __( 'Card', 'morkva-novapay' ),
			'apple_pay'  => 'Apple Pay',
			'google_pay' => 'Google Pay',
			'wallet'     => __( 'NovaPay wallet', 'morkva-novapay' ),
		];

		$status  = (string) $order->get_meta( Mrkv_NP_Postback::META_LAST_STATUS );
		$paytype = (string) $order->get_meta( Mrkv_NP_Postback::META_PAYTYPE );

		$rows = [
			__( 'NovaPay status', 'morkva-novapay' )    => $statuses[ $status ] ?? $status,
			__( 'Paid with', 'morkva-novapay' )         => $paytypes[ $paytype ] ?? $paytype,
			__( 'Card', 'morkva-novapay' )              => (string) $order->get_meta( Mrkv_NP_Postback::META_CARD_PAN ),
			__( 'Card type', 'morkva-novapay' )         => (string) $order->get_meta( Mrkv_NP_Postback::META_CARD_TYPE ),
			__( 'Issuer bank', 'morkva-novapay' )       => (string) $order->get_meta( Mrkv_NP_Postback::META_CARD_BANK ),
			__( 'Card country', 'morkva-novapay' )      => (string) $order->get_meta( Mrkv_NP_Postback::META_CARD_COUNTRY ),
			__( 'Approval code', 'morkva-novapay' )     => (string) $order->get_meta( Mrkv_NP_Postback::META_APPROVAL ),
			'RRN'                                        => (string) $order->get_meta( Mrkv_NP_Postback::META_RRN ),
			__( 'Terminal', 'morkva-novapay' )          => (string) $order->get_meta( Mrkv_NP_Postback::META_TERMINAL_NAME ),
			__( 'Processing result', 'morkva-novapay' ) => (string) $order->get_meta( Mrkv_NP_Postback::META_PROCESSING_RESULT ),
			__( 'Session ID', 'morkva-novapay' )        => (string) $order->get_meta( Mrkv_NP_Postback::META_SESSION_ID ),
		];

		return array_filter( $rows, 'strlen' );
	}

	public static function render( $post_or_order ): void {
		$order = self::resolve_order( $post_or_order );
		if ( ! $order ) {
			return;
		}

		$values = self::values( $order );

		// A session alone (the buyer has not paid yet) is no payment details.
		if ( ! array_diff_key( $values, [ __( 'Session ID', 'morkva-novapay' ) => '' ] ) ) {
			echo '<p>' . esc_html__( 'Payment details appear here once NovaPay confirms the payment.', 'morkva-novapay' ) . '</p>';
			self::status_button( $order );
			return;
		}

		echo '<table class="widefat striped mrkv-novapay-box__details"><tbody>';
		foreach ( $values as $label => $value ) {
			echo '<tr><th>' . esc_html( $label ) . '</th><td>' . esc_html( $value ) . '</td></tr>';
		}
		echo '</tbody></table>';

		$receipt = (string) $order->get_meta( Mrkv_NP_Postback::META_RECEIPT_URL );
		if ( '' !== $receipt ) {
			echo '<p class="mrkv-novapay-box__receipt"><a href="' . esc_url( $receipt ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'NovaPay receipt (PDF)', 'morkva-novapay' ) . '</a></p>';
		}

		self::status_button( $order );
	}

	/**
	 * Moves this box right after "Order actions" among the "high" side boxes of the screen.
	 *
	 * @param string $screen_id Order edit screen id.
	 */
	public static function place_after_order_actions( $screen_id ): void {
		global $wp_meta_boxes;

		$high = $wp_meta_boxes[ $screen_id ]['side']['high'] ?? null;
		if ( ! is_array( $high ) || ! isset( $high[ self::BOX_ID ], $high['woocommerce-order-actions'] ) ) {
			return;
		}

		$box = $high[ self::BOX_ID ];
		unset( $high[ self::BOX_ID ] );

		$sorted = [];
		foreach ( $high as $id => $other ) {
			$sorted[ $id ] = $other;
			if ( 'woocommerce-order-actions' === $id ) {
				$sorted[ self::BOX_ID ] = $box;
			}
		}

		$wp_meta_boxes[ $screen_id ]['side']['high'] = $sorted; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	}

	/**
	 * A saved box order (the admin dragged boxes) that does not know this box yet gets it right
	 * under "Order actions". Nothing is written: once the admin moves the box, WordPress saves
	 * that order and it is kept as it is.
	 *
	 * @param mixed $order Saved order: context => comma-separated box ids, or false.
	 * @return mixed
	 */
	public static function place_in_saved_order( $order ) {
		if ( ! is_array( $order ) ) {
			return $order;
		}

		foreach ( $order as $ids ) {
			if ( in_array( self::BOX_ID, explode( ',', (string) $ids ), true ) ) {
				return $order;
			}
		}

		$side = isset( $order['side'] ) && '' !== $order['side'] ? explode( ',', (string) $order['side'] ) : [];
		$at   = array_search( 'woocommerce-order-actions', $side, true );

		// "Order actions" is not in the saved side order: it stays "high", and so does this box after it.
		if ( false === $at ) {
			return $order;
		}

		array_splice( $side, $at + 1, 0, self::BOX_ID );
		$order['side'] = implode( ',', $side );

		return $order;
	}

	private static function screens(): array {
		$screens = [ 'shop_order' ];
		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$screens[] = wc_get_page_screen_id( 'shop-order' );
		}
		return array_values( array_unique( array_filter( $screens ) ) );
	}

	private static function resolve_order( $post_or_order ): ?WC_Order {
		if ( $post_or_order instanceof WC_Order ) {
			return $post_or_order;
		}
		if ( $post_or_order instanceof WP_Post ) {
			$order = wc_get_order( $post_or_order->ID );
			return $order instanceof WC_Order ? $order : null;
		}
		if ( is_numeric( $post_or_order ) ) {
			$order = wc_get_order( (int) $post_or_order );
			return $order instanceof WC_Order ? $order : null;
		}
		return null;
	}
}
