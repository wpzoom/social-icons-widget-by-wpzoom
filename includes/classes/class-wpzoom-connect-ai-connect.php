<?php
/**
 * "Manage with AI": WPZOOM AI Connect and the plugin's own abilities, from inside WPZOOM Social Icons.
 *
 * WPZOOM AI Connect (a separate, free plugin on wordpress.org) lets Claude, ChatGPT and other AI assistants work on
 * the site. WPZOOM Social Icons registers abilities of its own (class-wpzoom-social-icons-abilities.php) and offers
 * AI Connect only in its own screens:
 *
 *   - a "Manage with AI" item in the plugin's own menu (under Social Icons) and in the Overview's navigation, opening a
 *     page with example prompts, the button that installs, activates or opens AI Connect (the shared
 *     WPZOOM_AI_Connect_Installer class), and the switch that gives AI assistants write access to this plugin;
 *   - a card in the Overview's side column, until AI Connect is active.
 *
 * Nothing is installed until the user clicks the button, and the button only shows to users who may take that step.
 *
 * @package WPZOOM_Social_Icons
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The "Manage with AI" page, card and navigation item.
 */
class WPZOOM_Connect_AI_Connect {

	const PAGE_SLUG = 'wpzoom-connect-ai';
	/** Settings group of the write access switch. */
	const GROUP = 'wpzoom-social-icons-ai';
	/** Product slug AI Connect records as the install source. */
	const SOURCE = 'social-icons';
	/** Capability of the page: the one the plugin's other screens use. */
	const CAPABILITY = 'manage_options';

	/**
	 * The single instance.
	 *
	 * @var WPZOOM_Connect_AI_Connect|null
	 */
	private static $instance = null;

	/**
	 * The single instance.
	 *
	 * @return WPZOOM_Connect_AI_Connect
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Hooks.
	 */
	private function __construct() {
		add_action( 'admin_menu', array( $this, 'add_menu_item' ), 6 );
		add_action( 'admin_init', array( $this, 'register_setting' ) );
	}

	/* ----- state ----- */

	/**
	 * Where AI Connect stands: 'unsupported', 'missing', 'inactive' or 'active'.
	 *
	 * @return string
	 */
	private static function state() {
		return class_exists( 'WPZOOM_AI_Connect_Installer' ) ? WPZOOM_AI_Connect_Installer::state() : ( function_exists( 'wp_register_ability' ) ? 'missing' : 'unsupported' );
	}

	/**
	 * Whether to promote AI Connect to the current user: it can run here, isn't active yet, and they can set it up.
	 *
	 * @return bool
	 */
	public static function available() {
		return class_exists( 'WPZOOM_AI_Connect_Installer' )
			&& in_array( WPZOOM_AI_Connect_Installer::state(), array( 'missing', 'inactive' ), true )
			&& WPZOOM_AI_Connect_Installer::can_act();
	}

	/**
	 * The "Manage with AI" page.
	 *
	 * @return string
	 */
	public static function url() {
		return admin_url( 'edit.php?post_type=wpzoom-shortcode&page=' . self::PAGE_SLUG );
	}

	/**
	 * Labels for the shared installer button, in this plugin's text domain.
	 *
	 * @return array
	 */
	public static function labels() {
		return array(
			'install'           => __( 'Install AI Connect', 'social-icons-widget-by-wpzoom' ),
			'activate'          => __( 'Activate AI Connect', 'social-icons-widget-by-wpzoom' ),
			'open'              => __( 'Connect your AI', 'social-icons-widget-by-wpzoom' ),
			'installing'        => __( 'Installing AI Connect…', 'social-icons-widget-by-wpzoom' ),
			'activating'        => __( 'Activating…', 'social-icons-widget-by-wpzoom' ),
			'done'              => __( 'Done. Opening AI Connect…', 'social-icons-widget-by-wpzoom' ),
			'failed'            => __( 'That did not work:', 'social-icons-widget-by-wpzoom' ),
			'fallback'          => __( 'Install it from WordPress instead', 'social-icons-widget-by-wpzoom' ),
			'error_unsupported' => __( 'WPZOOM AI Connect needs WordPress 6.9 or newer.', 'social-icons-widget-by-wpzoom' ),
			'error_install'     => __( 'You are not allowed to install plugins on this site.', 'social-icons-widget-by-wpzoom' ),
			'error_activate'    => __( 'You are not allowed to activate plugins on this site.', 'social-icons-widget-by-wpzoom' ),
			'error_files'       => __( 'WordPress could not write the plugin files here.', 'social-icons-widget-by-wpzoom' ),
		);
	}

	/* ----- menu, setting and page ----- */

	/**
	 * The submenu item under Social Icons.
	 */
	public function add_menu_item() {
		add_submenu_page(
			'edit.php?post_type=wpzoom-shortcode',
			__( 'Manage with AI', 'social-icons-widget-by-wpzoom' ),
			__( 'Manage with AI', 'social-icons-widget-by-wpzoom' ),
			self::CAPABILITY,
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * The write access switch, saved through options.php.
	 */
	public function register_setting() {
		register_setting(
			self::GROUP,
			WPZOOM_Social_Icons_Abilities::WRITE_OPTION,
			array(
				'type'              => 'boolean',
				'default'           => false,
				'sanitize_callback' => array( __CLASS__, 'sanitize_switch' ),
			)
		);
	}

	/**
	 * 1 when the switch is on, 0 otherwise.
	 *
	 * @param mixed $value Posted value.
	 * @return int
	 */
	public static function sanitize_switch( $value ) {
		return empty( $value ) ? 0 : 1;
	}

	/**
	 * The page.
	 */
	public function render_page() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}
		$state   = self::state();
		$prompts = array(
			__( 'Add a WhatsApp chat button to my site for +1 555 010 0200, with the message ‘Hi, I have a question’','social-icons-widget-by-wpzoom' ),
			__( 'Show the share buttons above and below my posts and pages', 'social-icons-widget-by-wpzoom' ),
			__( 'Which of my social icons still link to Twitter, and on which pages?', 'social-icons-widget-by-wpzoom' ),
		);
		?>
		<div class="wrap wpzc">
			<h1 class="screen-reader-text"><?php esc_html_e( 'Manage with AI', 'social-icons-widget-by-wpzoom' ); ?></h1>
			<div class="wpzc-layout">
				<?php
				if ( class_exists( 'WPZOOM_Connect_Overview' ) ) {
					WPZOOM_Connect_Overview::render_sidebar( 'ai-connect' );
				}
				?>
				<div class="wpzc-main">
					<?php settings_errors(); ?>
					<section class="wpzc-card wpzc-ai">
						<span class="wpzc-ai__mark"><?php echo self::sparkles( 28 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?></span>
						<h2><?php esc_html_e( 'Manage your social icons with AI', 'social-icons-widget-by-wpzoom' ); ?></h2>
						<p class="wpzc-ai__lead"><?php esc_html_e( 'Connect Claude, ChatGPT or another AI assistant to this site with the free WPZOOM AI Connect plugin, then ask in plain words. It asks before it changes anything.', 'social-icons-widget-by-wpzoom' ); ?></p>

						<?php if ( 'unsupported' === $state ) : ?>
							<p class="wpzc-ai__note"><?php esc_html_e( 'AI features need WordPress 6.9 or newer.', 'social-icons-widget-by-wpzoom' ); ?></p>
						<?php else : ?>
							<p class="wpzc-ai__label"><?php esc_html_e( 'For example:', 'social-icons-widget-by-wpzoom' ); ?></p>
							<ul class="wpzc-ai__prompts">
								<?php foreach ( $prompts as $prompt ) : ?>
									<li>“<?php echo esc_html( $prompt ); ?>”</li>
								<?php endforeach; ?>
							</ul>
							<p class="wpzc-actions">
								<?php
								if ( class_exists( 'WPZOOM_AI_Connect_Installer' ) ) {
									WPZOOM_AI_Connect_Installer::button(
										array(
											'source'       => self::SOURCE,
											'class'        => 'wpzc-button',
											'labels'       => self::labels(),
											'status_class' => 'wpzc-ai__status',
										)
									);
								}
								?>
								<a class="wpzc-button is-soft" href="https://www.wpzoom.com/plugins/ai-connect/" target="_blank" rel="noopener"><?php esc_html_e( 'Learn more', 'social-icons-widget-by-wpzoom' ); ?></a>
							</p>
							<?php if ( 'active' !== $state ) : ?>
								<p class="wpzc-ai__note"><?php esc_html_e( 'Free, from wordpress.org. Works with your own Claude or ChatGPT account. You can disconnect or remove it any time.', 'social-icons-widget-by-wpzoom' ); ?></p>
							<?php endif; ?>
						<?php endif; ?>
					</section>

					<?php if ( 'unsupported' !== $state ) : ?>
						<section class="wpzc-card wpzc-ai">
							<h2><?php esc_html_e( 'Write access', 'social-icons-widget-by-wpzoom' ); ?></h2>
							<form method="post" action="options.php">
								<?php settings_fields( self::GROUP ); ?>
								<input type="hidden" name="<?php echo esc_attr( WPZOOM_Social_Icons_Abilities::WRITE_OPTION ); ?>" value="0" />
								<p>
									<label class="wpzoom-settings-switch">
										<input type="checkbox" name="<?php echo esc_attr( WPZOOM_Social_Icons_Abilities::WRITE_OPTION ); ?>" value="1" <?php checked( WPZOOM_Social_Icons_Abilities::write_enabled() ); ?> />
										<span class="wpzoom-settings-switch__track" aria-hidden="true"></span>
										<?php esc_html_e( 'Let AI assistants change the Click to Chat button and where the share buttons show', 'social-icons-widget-by-wpzoom' ); ?>
									</label>
								</p>
								<p class="wpzc-ai__note"><?php esc_html_e( 'When this is off, AI assistants can only read your social icons and settings. Only administrators can use these abilities.', 'social-icons-widget-by-wpzoom' ); ?></p>
								<p class="wpzc-actions">
									<button type="submit" class="wpzc-button"><?php esc_html_e( 'Save Changes', 'social-icons-widget-by-wpzoom' ); ?></button>
								</p>
							</form>
						</section>
					<?php endif; ?>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * The card in the Overview's side column, until AI Connect is active. Prints nothing when there is nothing to offer.
	 */
	public static function render_card() {
		if ( ! self::available() ) {
			return;
		}
		?>
		<section class="wpzc-card wpzc-promo wpzc-ai-card">
			<span class="wpzc-ai__mark"><?php echo self::sparkles( 24 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?></span>
			<h2><?php esc_html_e( 'Manage your social icons with AI', 'social-icons-widget-by-wpzoom' ); ?></h2>
			<p><?php esc_html_e( 'Ask Claude or ChatGPT to set up your WhatsApp button, place your share buttons or check your social links, right on this site. Free with WPZOOM AI Connect.', 'social-icons-widget-by-wpzoom' ); ?></p>
			<a class="wpzc-button is-block" href="<?php echo esc_url( self::url() ); ?>"><?php esc_html_e( 'Set up in one click', 'social-icons-widget-by-wpzoom' ); ?></a>
		</section>
		<?php
	}

	/**
	 * The Overview navigation's item (its array shape), or null for users who can't open the page.
	 *
	 * @param string $current The current screen's key.
	 * @return array|null
	 */
	public static function nav_item( $current ) {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return null;
		}
		return array( 'sparkles', __( 'Manage with AI', 'social-icons-widget-by-wpzoom' ), self::url(), 'ai-connect' === $current, '', '', false );
	}

	/**
	 * Sparkles, from the Overview's icon set (same line style as the plugin's other icons).
	 *
	 * @param int $size Size in pixels.
	 * @return string
	 */
	public static function sparkles( $size = 20 ) {
		return class_exists( 'WPZOOM_Connect_Overview' ) ? WPZOOM_Connect_Overview::icon( 'sparkles', $size ) : '';
	}
}

WPZOOM_Connect_AI_Connect::get_instance();
