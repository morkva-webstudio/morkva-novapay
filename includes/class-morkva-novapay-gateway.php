<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class Mrkv_NovaPay_Gateway extends WC_Payment_Gateway {

	public function __construct() {
		$this->id                 = 'mrkv_novapay';
		$this->icon = $this->get_admin_icon_url();
		$this->has_fields         = false;
		$this->method_title       = 'NovaPay by morkva';
		$this->method_description = __( 'NovaPay payment gateway integration for WooCommerce.', 'morkva-novapay' );

		$this->init_form_fields();
		$this->init_settings();

		$this->title       = $this->get_option( 'title', 'NovaPay' );
		$this->description = $this->get_option( 'description', '' );
		$this->enabled     = $this->get_option( 'enabled', 'no' );

		$this->supports = [ 'products', 'refunds' ];

		add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, [ $this, 'process_admin_options' ] );
		add_action( 'woocommerce_thankyou_' . $this->id, [ $this, 'sync_on_thankyou' ], 5 );
		add_filter( 'woocommerce_gateway_icon', [$this, 'morkva_novapay_gateway_icon'], 100, 2 );
	}

	public function admin_options() {
		// The method description is a marketing line kept for the payments list, not repeated here.
		MRKV_NOVAPAY_SIDEBAR::header( $this->get_method_title() );
		?>
		<div class="mrkv-novapay-settings">
			<div class="mrkv-novapay-settings__main">
				<table class="form-table">
					<?php $this->generate_settings_html(); ?>
				</table>
				<?php $this->help_box(); ?>
			</div>

			<?php MRKV_NOVAPAY_SIDEBAR::render(); ?>
		</div>
		<?php
	}

	/**
	 * Under the settings: postback URL, test mode, log — what the shop may need to know or ask for.
	 */
	private function help_box() {
		?>
		<div class="mrkv-novapay-help">
			<h3><?php esc_html_e( 'Postback URL', 'morkva-novapay' ); ?></h3>
			<p><code class="mrkv-novapay-callback-url"><?php echo esc_html( Mrkv_NP_Postback::endpoint_url() ); ?></code></p>
			<p class="description"><?php esc_html_e( 'The plugin sends this address with every payment (callback_url), and NovaPay reports payment results to it. If NovaPay asks for a callback address for your merchant, give them this one. It must stay reachable: not blocked by a firewall or a maintenance mode.', 'morkva-novapay' ); ?></p>

			<h3><?php esc_html_e( 'Test mode', 'morkva-novapay' ); ?></h3>
			<p class="description"><?php esc_html_e( 'With "Test mode" on, payments go to the NovaPay test environment (api-qecom.novapay.ua): no money is charged. NovaPay gives the test merchant ID, keys and cards in its API documentation, section "Testing data". Turn test mode off and enter the keys of your merchant before accepting real payments.', 'morkva-novapay' ); ?></p>

			<h3><?php esc_html_e( 'Log', 'morkva-novapay' ); ?></h3>
			<p class="description"><?php esc_html_e( 'Errors are always written to WooCommerce → Status → Logs, source "morkva-novapay". With "Debug log" on, every request to NovaPay and every postback are written there too. The private key is never written.', 'morkva-novapay' ); ?></p>
		</div>
		<?php
	}

    function morkva_novapay_gateway_icon( $icon, $id ) 
    {
        if ( $id === 'mrkv_novapay' && !is_admin() ) 
        {
            if($this->get_option( 'hide_image' ) == 'no')
            {
                $height_btn = '';

                if($this->get_option( 'novapay_image_height' )  != 'no' && $this->get_option( 'novapay_image_height' )  != '')
                {
                    $height_btn = 'style="width: auto; height: ' . $this->get_option( 'novapay_image_height' ) . 'px; padding-top: 0.6%;"';
                }
                else
                {
                    $height_btn = 'style="width: 100%; max-width: 100px; padding-top: 0"';
                }

                if($this->get_option( 'url_novapay_img' ))
                {
                    return '<img ' . $height_btn . ' src="' . $this->get_option( 'url_novapay_img' ) . '" > '; 
                }
                else
                {
                    if($this->get_option( 'novapay_image_type_black' ) != 'no')
                    {
                        return '<img ' . $height_btn . ' src="' . plugin_dir_url(MRKV_NOVAPAY_FILE) . 'assets/images/novapay-logo-white.svg' . '" > '; 
                    }
					elseif($this->get_option( 'novapay_image_type_mini' ) != 'no')
                    {
                        return '<img ' . $height_btn . ' src="' . plugin_dir_url(MRKV_NOVAPAY_FILE) . 'assets/images/novapay-logo-mini.svg' . '" > '; 
                    }
                    else
                    {
                        return '<img ' . $height_btn . ' src="' . plugin_dir_url(MRKV_NOVAPAY_FILE) . 'assets/images/novapay-logo-black.svg' . '" > '; 
                    }
                }
            }
        }
        elseif($id === 'mrkv_novapay' && is_admin())
        {
            $admin_url = $this->get_admin_icon_url();
            return '<img src="' . esc_url( $admin_url ) . '" alt="' . esc_attr( $this->title ) . '" style="max-width: 100px; height: auto;" />';
        }
        
        return $icon;
    }

	public function get_admin_icon_url()
    {
        return plugin_dir_url(MRKV_NOVAPAY_FILE) . 'assets/images/novapay-logo-mini.svg';
    }

	public function sync_on_thankyou( $order_id ): void {
		$order = wc_get_order( $order_id );
		if ( ! $order || $order->is_paid() ) {
			return;
		}

		$session_id = (string) $order->get_meta( Mrkv_NP_Postback::META_SESSION_ID );
		if ( '' === $session_id ) {
			return;
		}

		try {
			$client = new Mrkv_NP_Client( $this->settings );
			$data   = $client->get_status( $session_id );
			if ( empty( $data['status'] ) ) {
				return;
			}
			Mrkv_NP_Postback::apply_data( $order, $data );
		} catch ( Throwable $e ) {
			wc_get_logger()->error(
				'sync_on_thankyou: ' . $e->getMessage(),
				[ 'source' => 'morkva-novapay' ]
			);
		}
	}

	public function init_form_fields() {
		$this->form_fields = [
			'enabled' => [
				'title'   => __( 'Enable / Disable', 'morkva-novapay' ),
				'type'    => 'checkbox',
				'label'   => __( 'Enable NovaPay', 'morkva-novapay' ),
				'default' => 'no',
			],
			'title' => [
				'title'       => __( 'Title', 'morkva-novapay' ),
				'type'        => 'text',
				'description' => __( 'Title shown to the customer at checkout.', 'morkva-novapay' ),
				'default'     => __( 'NovaPay', 'morkva-novapay' ),
				'desc_tip'    => true,
			],
			'description' => [
				'title'       => __( 'Description', 'morkva-novapay' ),
				'type'        => 'textarea',
				'description' => __( 'Description shown to the customer at checkout.', 'morkva-novapay' ),
				'default'     => __( 'Pay securely with NovaPay. You will be redirected to NovaPay to complete the payment.', 'morkva-novapay' ),
			],
			'sandbox' => [
				'title'       => __( 'Test mode', 'morkva-novapay' ),
				'type'        => 'checkbox',
				'label'       => __( 'Enable sandbox (test) environment', 'morkva-novapay' ),
				'description' => __( 'When enabled, requests are sent to https://api-qecom.novapay.ua. When disabled — to the production host https://api-ecom.novapay.ua.', 'morkva-novapay' ),
				'default'     => 'no',
			],
			'merchant_id' => [
				'title'       => __( 'Merchant ID', 'morkva-novapay' ),
				'type'        => 'text',
				'description' => __( 'Test environment uses merchant_id = 2.', 'morkva-novapay' ),
				'default'     => '',
			],
			'private_key' => [
				'title'       => __( 'Merchant private key (PEM)', 'morkva-novapay' ),
				'type'        => 'textarea',
				'description' => __( 'RSA private key issued for your merchant account. Used to sign API requests (header x-sign).', 'morkva-novapay' ),
				'css'         => 'min-height:160px;font-family:monospace;',
				'default'     => '',
			],
			'novapay_public_key' => [
				'title'       => __( 'NovaPay public key (PEM)', 'morkva-novapay' ),
				'type'        => 'textarea',
				'description' => __( 'NovaPay public key, used to verify postback signatures.', 'morkva-novapay' ),
				'css'         => 'min-height:160px;font-family:monospace;',
				'default'     => '',
			],
			'redirect_timeout' => [
				'title'             => __( 'Auto-redirect delay (seconds)', 'morkva-novapay' ),
				'type'              => 'number',
				'description'       => __( 'How long the customer waits on the NovaPay confirmation page before being redirected back to the order-received page. 0 = instant. Lower values give better analytics attribution (purchase event fires sooner).', 'morkva-novapay' ),
				'default'           => '3',
				'custom_attributes' => [ 'min' => '0', 'max' => '60', 'step' => '1' ],
			],
			'novapay_image_type_black' => array(
                'title' => __( 'Image style', 'morkva-novapay' ),
                'type' => 'checkbox',
                'label' => __( 'For white background', 'morkva-novapay' ) . '<span></span><p style="padding: 20px;"><img style="width: 200px;" src="' . plugin_dir_url(MRKV_NOVAPAY_FILE) . 'assets/images/novapay-logo-black.svg"></p>',
                'default' => 'yes'
            ),
            'novapay_image_type_white' => array(
                'title' => '',
                'type' => 'checkbox',
                'label' => __( 'For black background', 'morkva-novapay' ) . '<span></span><p style="background: #676767; padding: 20px; border-radius: 10px;"><img style="width: 200px;" src="' . plugin_dir_url(MRKV_NOVAPAY_FILE) . 'assets/images/novapay-logo-white.svg"></p>',
                'default' => 'no'
            ),
			'novapay_image_type_mini' => array(
                'title' => '',
                'type' => 'checkbox',
                'label' => __( 'Only icon', 'morkva-novapay' ) . '<span></span><p style="padding: 20px;"><img style="width: 100px;" src="' . plugin_dir_url(MRKV_NOVAPAY_FILE) . 'assets/images/novapay-logo-mini.svg"></p>',
                'default' => 'no'
            ),
            'novapay_image_height' => array(
                'title' => __( 'Image height(px)', 'morkva-novapay' ),
                'type' => 'number',
                'label' => '',
                'default' => ''
            ),
            'hide_image' => array(
                'title' => __( 'Hide logo', 'morkva-novapay' ),
                'type' => 'checkbox',
                'label' => '<span>' . __( 'If checked, Novapay logo or custom logo will not be displayed by the payment method title', 'morkva-novapay' ) . '</span>',
                'default' => 'no'
            ),
            'url_novapay_img' => array(
                'title'       => __( 'Custom logo url', 'morkva-novapay' ),
                'type'        => 'text',
                'desc_tip'    => true,
                'description' => __( 'Enter full url to image', 'morkva-novapay' ),
                'default'     => '',
            ),
			'debug' => [
				'title'   => __( 'Debug log', 'morkva-novapay' ),
				'type'    => 'checkbox',
				'label'   => __( 'Log API requests and postbacks to WooCommerce → Status → Logs (source: morkva-novapay).', 'morkva-novapay' ),
				'default' => 'no',
			],
		];
	}

	public function process_payment( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			wc_add_notice( __( 'Order not found.', 'morkva-novapay' ), 'error' );
			return [ 'result' => 'failure' ];
		}

		$raw_phone = (string) $order->get_billing_phone();
		$phone     = $this->normalize_phone( $raw_phone );

		/**
		 * Filter the customer phone passed to NovaPay as `client_phone`.
		 *
		 * Use this to override the default normalization (e.g. if the checkout
		 * uses a custom phone mask, or to support non-Ukrainian numbers).
		 * Return an empty string to make the gateway reject the order with the
		 * standard "invalid phone" notice.
		 *
		 * @param string   $phone     Normalized phone (E.164, e.g. +380XXXXXXXXX) or '' if input was unrecognized.
		 * @param string   $raw_phone Raw billing phone as entered by the customer.
		 * @param WC_Order $order     The order being processed.
		 */
		$phone = (string) apply_filters( 'mrkv_novapay_client_phone', $phone, $raw_phone, $order );

		if ( '' === $phone ) {
			wc_add_notice(
				__( 'NovaPay requires a valid Ukrainian mobile phone (e.g. +380XXXXXXXXX). Please update your contact phone and try again.', 'morkva-novapay' ),
				'error'
			);
			return [ 'result' => 'failure' ];
		}

		try {
			$client = new Mrkv_NP_Client( $this->settings );

			$session = $client->create_session( [
				'client_phone'             => $phone,
				'client_first_name'        => $order->get_billing_first_name(),
				'client_last_name'         => $order->get_billing_last_name(),
				'client_email'             => $order->get_billing_email(),
				'callback_url'             => Mrkv_NP_Postback::endpoint_url(),
				'success_url'              => $this->get_return_url( $order ),
				'fail_url'                 => wc_get_checkout_url(),
				'success_redirect_timeout' => max( 0, (int) $this->get_option( 'redirect_timeout', '3' ) ),
				'metadata'                 => [
					'order_id'  => $order->get_id(),
					'order_key' => $order->get_order_key(),
				],
			] );

			$session_id = (string) ( $session['id'] ?? '' );
			if ( '' === $session_id ) {
				throw new RuntimeException( 'NovaPay did not return a session id' );
			}

			$order->update_meta_data( Mrkv_NP_Postback::META_SESSION_ID, $session_id );
			$order->save();

			$payment = $client->add_payment( [
				'session_id'  => $session_id,
				'amount'      => (float) $order->get_total(),
				'external_id' => (string) $order->get_id(),
				'use_hold'    => false,
				'products'    => $this->build_products( $order ),
			] );

			// The operation id is what a partial refund names (void → operations[].id).
			if ( ! empty( $payment['id'] ) ) {
				$order->update_meta_data( Mrkv_NP_Postback::META_OPERATION_ID, (string) $payment['id'] );
				$order->save();
			}

			$redirect = (string) ( $payment['url'] ?? $session['url'] ?? '' );
			if ( '' === $redirect ) {
				throw new RuntimeException( 'NovaPay did not return a payment URL' );
			}

			return [
				'result'   => 'success',
				'redirect' => $redirect,
			];

		} catch ( Throwable $e ) {
			$message = $e->getMessage();
			wc_get_logger()->error( "process_payment: {$message}", [ 'source' => 'morkva-novapay' ] );
			wc_add_notice(
				sprintf(
					/* translators: %s: error message returned by NovaPay API */
					__( 'NovaPay payment error: %s', 'morkva-novapay' ),
					$message
				),
				'error'
			);
			return [ 'result' => 'failure' ];
		}
	}

	/**
	 * Refund through NovaPay void: the whole payment without operations, a part of it with the
	 * operation and the amount. NovaPay allows a partial refund from 30 minutes after the payment;
	 * after a partial refund a full one is no longer possible, only partial ones.
	 *
	 * @param int        $order_id Order ID.
	 * @param float|null $amount   Amount to refund.
	 * @param string     $reason   Reason.
	 * @return bool|WP_Error
	 */
	public function process_refund( $order_id, $amount = null, $reason = '' ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return new WP_Error( 'mrkv_novapay_refund', __( 'Order not found.', 'morkva-novapay' ) );
		}

		$session_id = (string) $order->get_meta( Mrkv_NP_Postback::META_SESSION_ID );
		$amount     = (float) $amount;
		if ( '' === $session_id || $amount <= 0 ) {
			return new WP_Error( 'mrkv_novapay_refund', __( 'This order has no NovaPay payment to refund.', 'morkva-novapay' ) );
		}

		// WooCommerce saves the refund before it calls the gateway: the total already counts this one.
		$earlier = (float) $order->get_total_refunded() - $amount;
		$full    = $earlier < 0.01 && abs( $amount - (float) $order->get_total() ) < 0.01;

		try {
			$client = new Mrkv_NP_Client( $this->settings );

			if ( $full ) {
				$client->void_session( $session_id );
			} else {
				$operation_id = $this->operation_id( $order, $client, $session_id );
				if ( '' === $operation_id ) {
					throw new RuntimeException( __( 'NovaPay did not give the payment operation for a partial refund.', 'morkva-novapay' ) );
				}
				$client->void_session( $session_id, [
					[
						'id'            => $operation_id,
						'refund_amount' => number_format( $amount, 2, '.', '' ),
					],
				] );
			}
		} catch ( Throwable $e ) {
			wc_get_logger()->error( 'process_refund: ' . $e->getMessage(), [ 'source' => 'morkva-novapay' ] );
			return new WP_Error(
				'mrkv_novapay_refund',
				sprintf(
					/* translators: %s: error message returned by NovaPay API */
					__( 'NovaPay refused the refund: %s', 'morkva-novapay' ),
					wp_strip_all_tags( html_entity_decode( $e->getMessage(), ENT_QUOTES ) )
				)
			);
		}

		$order->add_order_note( sprintf(
			/* translators: 1: refunded amount, 2: "full" or "partial" */
			__( 'NovaPay: refund of %1$s sent (%2$s).', 'morkva-novapay' ),
			wc_price( $amount, [ 'currency' => $order->get_currency() ] ),
			$full ? __( 'full', 'morkva-novapay' ) : __( 'partial', 'morkva-novapay' )
		) );

		return true;
	}

	/**
	 * Payment operation of the order: saved at checkout (since 0.3.0), else the first operation
	 * get-status lists for the session (orders paid before).
	 */
	private function operation_id( WC_Order $order, Mrkv_NP_Client $client, string $session_id ): string {
		$saved = (string) $order->get_meta( Mrkv_NP_Postback::META_OPERATION_ID );
		if ( '' !== $saved ) {
			return $saved;
		}

		$status = $client->get_status( $session_id );
		$id     = (string) ( $status['operations'][0]['transaction_id'] ?? '' );
		if ( '' !== $id ) {
			$order->update_meta_data( Mrkv_NP_Postback::META_OPERATION_ID, $id );
			$order->save();
		}
		return $id;
	}

	private function build_products( WC_Order $order ): array {
		$items = [];
		foreach ( $order->get_items() as $item ) {
			if ( ! $item instanceof WC_Order_Item_Product ) {
				continue;
			}
			$qty   = max( 1, (int) $item->get_quantity() );
			$total = (float) $order->get_line_total( $item, true, false );
			$items[] = [
				'description' => $item->get_name(),
				'count'       => $qty,
				'price'       => round( $total / $qty, 2 ),
			];
		}

		$shipping = (float) $order->get_shipping_total() + (float) $order->get_shipping_tax();
		if ( $shipping > 0 ) {
			$items[] = [
				'description' => __( 'Shipping', 'morkva-novapay' ),
				'count'       => 1,
				'price'       => round( $shipping, 2 ),
			];
		}

		return $items;
	}

	private function normalize_phone( string $phone ): string {
		$digits = preg_replace( '/\D+/', '', $phone );
		$len    = strlen( $digits );

		if ( 12 === $len && 0 === strpos( $digits, '380' ) ) {
			return '+' . $digits;
		}
		if ( 11 === $len && 0 === strpos( $digits, '80' ) ) {
			return '+3' . $digits;
		}
		if ( 10 === $len && 0 === strpos( $digits, '0' ) ) {
			return '+38' . $digits;
		}
		if ( 9 === $len ) {
			return '+380' . $digits;
		}
		return '';
	}
}
