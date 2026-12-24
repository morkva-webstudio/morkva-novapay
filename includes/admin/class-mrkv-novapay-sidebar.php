<?php
/**
 * morkva logo and right sidebar on the NovaPay settings screen: review, other morkva plugins.
 *
 * @package MorkvaNovaPay
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Same sidebar as the other free morkva payment plugins (UAPAY, IBAN, LiqPay, Plata by Mono).
 */
class MRKV_NOVAPAY_SIDEBAR {

	const WPORG_URL = 'https://wordpress.org/plugins/morkva-novapay/';
	const SITE_URL  = 'https://morkva.co.ua/';
	const DOCS_URL  = 'https://docs.morkva.co.ua/uk/plugins/nalashtuvannia-plaghina-morkva-nova-pay';

	/**
	 * List of the free morkva plugins and its own transient: the Pro list (pluginManagementPro/v2)
	 * shares morkva_plugin_management_data, and whichever plugin fills a shared transient first
	 * decides what every other one shows.
	 */
	const PLUGINS_API = 'https://morkva.co.ua/wp-json/pluginManagement/v2';
	const PLUGINS_KEY = 'morkva_plugin_management_free_data';

	/**
	 * Settings title with the morkva logo at its right.
	 *
	 * @param string $title Method title.
	 */
	public static function header( $title ) {
		?>
		<div class="mrkv-novapay-header">
			<h2>
				<small class="wc-admin-breadcrumb"><a href="<?php echo esc_url( admin_url( 'admin.php?page=wc-settings&tab=checkout' ) ); ?>" aria-label="<?php esc_attr_e( 'Return to payments', 'morkva-novapay' ); ?>">&#x2934;&#xfe0e;</a></small>
				<?php echo esc_html( $title ); ?>
			</h2>
			<a class="mrkv-novapay-logo" href="<?php echo esc_url( self::utm( self::SITE_URL ) ); ?>" target="_blank" rel="noopener noreferrer">
				<img src="<?php echo esc_url( plugin_dir_url( MRKV_NOVAPAY_FILE ) . 'assets/images/morkva-logo.svg' ); ?>" alt="morkva" width="114" height="35">
			</a>
		</div>
		<?php
	}

	/**
	 * Prints the sidebar.
	 */
	public static function render() {
		?>
		<div class="mrkv-novapay-sidebar">
			<div class="mrkv-novapay-sidebar__card">
				<h3><?php esc_html_e( 'Like this plugin?', 'morkva-novapay' ); ?></h3>
				<p>
					<?php esc_html_e( 'Support our efforts with a 5-star review at', 'morkva-novapay' ); ?>
					<a href="<?php echo esc_url( self::WPORG_URL . '#reviews' ); ?>" target="_blank" rel="noopener">WordPress.org</a>
				</p>
				<a class="button button-primary" href="<?php echo esc_url( self::WPORG_URL . '#reviews' ); ?>" target="_blank" rel="noopener">
					<?php esc_html_e( 'Leave a review', 'morkva-novapay' ); ?>
					<?php self::stars(); ?>
				</a>
				<p><?php esc_html_e( 'Not good enough for 5 stars? Contact us via the widget on our website, or check the documentation.', 'morkva-novapay' ); ?></p>
				<div class="mrkv-novapay-sidebar__buttons">
					<a class="button button-primary" href="<?php echo esc_url( self::utm( self::SITE_URL ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Visit site', 'morkva-novapay' ); ?></a>
					<a class="button" href="<?php echo esc_url( self::utm( self::DOCS_URL ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Documentation', 'morkva-novapay' ); ?></a>
				</div>
			</div>

			<?php self::other_plugins(); ?>
		</div>
		<?php
	}

	/**
	 * "Other free plugins" card, from the morkva plugin list (cached for 12 hours, 1 hour after a failure).
	 */
	private static function other_plugins() {
		$plugins = array_filter(
			self::fetch_plugins(),
			function ( $plugin, $key ) {
				return is_array( $plugin ) && ! self::is_this_plugin( $key, (string) ( $plugin['url'] ?? '' ) );
			},
			ARRAY_FILTER_USE_BOTH
		);

		if ( empty( $plugins ) ) {
			return;
		}

		$ukrainian = 0 === strpos( get_user_locale(), 'uk' );
		?>
		<div class="mrkv-novapay-sidebar__card">
			<h3><?php esc_html_e( 'Other free plugins', 'morkva-novapay' ); ?></h3>
			<p><?php esc_html_e( 'All our plugins are cross-compatible', 'morkva-novapay' ); ?></p>
			<ul class="mrkv-novapay-sidebar__plugins">
				<?php foreach ( $plugins as $plugin ) : ?>
					<?php
					if ( empty( $plugin['url'] ) || empty( $plugin['label'] ) ) {
						continue;
					}
					$description = $ukrainian ? ( $plugin['description'] ?? '' ) : ( $plugin['description_en'] ?? '' );
					?>
					<li>
						<a href="<?php echo esc_url( self::utm( $plugin['url'] ) ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $plugin['label'] ); ?></a>
						<?php if ( '' !== $description ) : ?>
							<span>&ndash; <?php echo esc_html( $description ); ?></span>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
		</div>
		<?php
	}

	/**
	 * Whether a plugin list entry is this plugin: by its key or by a link to it.
	 *
	 * @param string|int $key Plugin list key.
	 * @param string     $url Link from the plugin list.
	 * @return bool
	 */
	public static function is_this_plugin( $key, $url ) {
		return 'morkva-novapay' === (string) $key || false !== strpos( $url, '/morkva-novapay' );
	}

	/**
	 * Plugin list keyed by slug, or an empty array.
	 *
	 * @return array
	 */
	private static function fetch_plugins() {
		$cached = get_transient( self::PLUGINS_KEY );

		if ( false === $cached ) {
			$response = wp_remote_get( self::PLUGINS_API, array( 'timeout' => 6 ) );
			$data     = is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response )
				? null
				: json_decode( wp_remote_retrieve_body( $response ), true );

			if ( empty( $data ) || ! is_array( $data ) ) {
				set_transient( self::PLUGINS_KEY, 'error', HOUR_IN_SECONDS );
				return array();
			}

			set_transient( self::PLUGINS_KEY, $data, 12 * HOUR_IN_SECONDS );
			$cached = $data;
		}

		return ( is_array( $cached ) && isset( $cached['plugins'] ) && is_array( $cached['plugins'] ) ) ? $cached['plugins'] : array();
	}

	/**
	 * Five stars from WordPress itself (wp_star_rating(), as on Plugins → Add New; styled by core admin CSS).
	 */
	private static function stars() {
		if ( ! function_exists( 'wp_star_rating' ) ) {
			require_once ABSPATH . 'wp-admin/includes/template.php';
		}
		echo '<span class="mrkv-novapay-stars">' . wp_kses_post( wp_star_rating( array( 'rating' => 5, 'echo' => false ) ) ) . '</span>';
	}

	/**
	 * Adds this plugin's UTM tags to a link.
	 *
	 * @param string $url Link.
	 * @return string
	 */
	private static function utm( $url ) {
		return add_query_arg(
			array(
				'utm_source'   => 'plugin',
				'utm_medium'   => 'sidebar',
				'utm_campaign' => 'novapay_free',
			),
			$url
		);
	}
}
