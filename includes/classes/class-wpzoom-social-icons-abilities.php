<?php
/**
 * Abilities (WordPress 6.9+ Abilities API) for WPZOOM Social Icons.
 *
 * AI assistants connected through any MCP connector that runs abilities (the free WPZOOM AI Connect plugin, the
 * WordPress MCP Adapter and others) can read where the plugin's social icons are, read the share buttons and Click
 * to Chat settings, and, when the site owner turns write access on in Social Icons > Manage with AI, change the
 * Click to Chat button and where the share buttons show.
 *
 * Read abilities and write abilities both need the capability the plugin's own screens use (manage_options). Write
 * abilities are always registered, so an assistant can find them, but refuse to run while write access is off and
 * say where to turn it on.
 *
 * Nothing here returns the AI Chat (Yamidoo) connection or any key or token; only whether AI Chat is connected.
 *
 * @package WPZOOM_Social_Icons
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the plugin's abilities.
 */
class WPZOOM_Social_Icons_Abilities {

	/** Option: whether AI assistants may change settings (1) or only read them (0, the default). */
	const WRITE_OPTION = 'wpzoom_social_icons_ai_write';

	/** Capability every ability checks: the one the plugin's Overview and Settings screens use. */
	const CAPABILITY = 'manage_options';

	/** Prefix of the ability names. */
	const NS = 'wpzoom-social-icons';

	/** At most this many posts are scanned for social icons blocks. */
	const MAX_POSTS = 100;

	/**
	 * Hooks the registration, when the Abilities API exists.
	 */
	public static function init() {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}
		add_action( 'wp_abilities_api_categories_init', array( __CLASS__, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register' ) );
	}

	/**
	 * Whether write access is on.
	 *
	 * @return bool
	 */
	public static function write_enabled() {
		return (bool) get_option( self::WRITE_OPTION, false );
	}

	/**
	 * The shared "wpzoom" category, unless another WPZOOM product registered it first.
	 */
	public static function register_category() {
		if ( wp_has_ability_category( 'wpzoom' ) ) {
			return;
		}
		wp_register_ability_category(
			'wpzoom',
			array(
				'label'       => __( 'WPZOOM', 'social-icons-widget-by-wpzoom' ),
				'description' => __( 'Understand and change WPZOOM themes and plugins on this site.', 'social-icons-widget-by-wpzoom' ),
			)
		);
	}

	/* ---------- permissions ---------- */

	/**
	 * Permission for read abilities.
	 *
	 * @return bool
	 */
	public static function can_read() {
		return current_user_can( self::CAPABILITY );
	}

	/**
	 * Permission for write abilities: the capability, and write access turned on.
	 *
	 * @return bool|WP_Error
	 */
	public static function can_write() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return false;
		}
		if ( ! self::write_enabled() ) {
			return new WP_Error(
				'wpzoom_social_icons_write_off',
				__( 'Write access for AI assistants is off. The site owner can turn it on in Social Icons > Manage with AI.', 'social-icons-widget-by-wpzoom' )
			);
		}
		return true;
	}

	/* ---------- registration ---------- */

	/**
	 * Ability meta: annotations and MCP visibility.
	 *
	 * @param bool $readonly    Changes nothing.
	 * @param bool $idempotent  Same input, same result.
	 * @param bool $destructive Overwrites or removes something.
	 * @return array
	 */
	private static function meta( $readonly, $idempotent, $destructive = false ) {
		return array(
			'show_in_rest' => true,
			'annotations'  => array(
				'readonly'    => $readonly,
				'destructive' => $destructive,
				'idempotent'  => $idempotent,
			),
			'mcp'          => array( 'public' => true ),
		);
	}

	/**
	 * Registers the abilities.
	 */
	public static function register() {
		$object = array(
			'type'                 => 'object',
			'additionalProperties' => true,
		);

		wp_register_ability(
			self::NS . '/list-icons',
			array(
				'label'               => __( 'List social icons', 'social-icons-widget-by-wpzoom' ),
				'description'         => __( 'Lists where WPZOOM Social Icons shows social icons on this site and where each icon links: saved icon sets (with their shortcode), Social Icons widgets in widget areas, and Social Icons and Social Profiles blocks in posts, pages, templates and block widgets. Use "search" to find icons by link or label, for example "twitter.com" to find icons that still point to Twitter.', 'social-icons-widget-by-wpzoom' ),
				'category'            => 'wpzoom',
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'search' => array(
							'type'        => 'string',
							'description' => __( 'Only icons whose link, label or icon name contains this text.', 'social-icons-widget-by-wpzoom' ),
						),
					),
					'additionalProperties' => false,
					'default'              => array(),
				),
				'output_schema'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'icon_sets'     => array( 'type' => 'array' ),
						'widgets'       => array( 'type' => 'array' ),
						'blocks'        => array( 'type' => 'array' ),
						'posts_scanned' => array( 'type' => 'integer' ),
					),
					'additionalProperties' => true,
				),
				'execute_callback'    => array( __CLASS__, 'list_icons' ),
				'permission_callback' => array( __CLASS__, 'can_read' ),
				'meta'                => self::meta( true, true ),
			)
		);

		wp_register_ability(
			self::NS . '/get-settings',
			array(
				'label'               => __( 'Get Social Icons settings', 'social-icons-widget-by-wpzoom' ),
				'description'         => __( 'Returns the WPZOOM Social Icons settings: the share buttons (which networks, above or below the content, on which post types and on the front page), the Click to Chat button (on or off, position, color, and the WhatsApp, Telegram, Messenger and Viber channels with their numbers or usernames), the Google Preferred Sources button, the enabled icon sets, and whether write access for AI assistants is on.', 'social-icons-widget-by-wpzoom' ),
				'category'            => 'wpzoom',
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(),
					'additionalProperties' => false,
					'default'              => array(),
				),
				'output_schema'       => $object,
				'execute_callback'    => array( __CLASS__, 'get_settings' ),
				'permission_callback' => array( __CLASS__, 'can_read' ),
				'meta'                => self::meta( true, true ),
			)
		);

		$channel = static function ( $field, $field_description ) {
			return array(
				'type'                 => 'object',
				'properties'           => array(
					'enabled' => array( 'type' => 'boolean' ),
					$field    => array(
						'type'        => 'string',
						'description' => $field_description,
					),
					'label'   => array(
						'type'        => 'string',
						'description' => __( 'Hover label. Empty shows the network name.', 'social-icons-widget-by-wpzoom' ),
					),
				),
				'additionalProperties' => false,
			);
		};
		$whatsapp                            = $channel( 'phone', __( 'Phone number in international format, digits only, with or without a leading +.', 'social-icons-widget-by-wpzoom' ) );
		$whatsapp['properties']['message']   = array(
			'type'        => 'string',
			'description' => __( 'Message that is typed in for the visitor when the chat opens.', 'social-icons-widget-by-wpzoom' ),
		);

		wp_register_ability(
			self::NS . '/update-click-to-chat',
			array(
				'label'               => __( 'Update the Click to Chat button', 'social-icons-widget-by-wpzoom' ),
				'description'         => __( 'Changes the floating Click to Chat button that WPZOOM Social Icons shows on every page: turn it on or off, set the WhatsApp, Telegram, Messenger or Viber channel (number, username or page, and whether it is on), the WhatsApp greeting, the position, side, color, size and whether it shows on phones. Only the fields you send change. The button is live on the site at once, so confirm the details with the user first. Needs write access (Social Icons > Manage with AI).', 'social-icons-widget-by-wpzoom' ),
				'category'            => 'wpzoom',
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'enabled'        => array(
							'type'        => 'boolean',
							'description' => __( 'Show the button on the site.', 'social-icons-widget-by-wpzoom' ),
						),
						'position_type'  => array(
							'type' => 'string',
							'enum' => array( 'corner', 'sidebar' ),
						),
						'side'           => array(
							'type' => 'string',
							'enum' => array( 'left', 'right' ),
						),
						'launcher_color' => array(
							'type'        => 'string',
							'description' => __( 'Hex color, for example #25d366.', 'social-icons-widget-by-wpzoom' ),
						),
						'button_size'    => array(
							'type' => 'string',
							'enum' => array( 'S', 'M', 'L', 'XL', 'XXL' ),
						),
						'show_on_mobile' => array( 'type' => 'boolean' ),
						'whatsapp'       => $whatsapp,
						'telegram'       => $channel( 'username', __( 'Telegram username, without the @.', 'social-icons-widget-by-wpzoom' ) ),
						'messenger'      => $channel( 'page', __( 'Facebook page name or ID for m.me links.', 'social-icons-widget-by-wpzoom' ) ),
						'viber'          => $channel( 'phone', __( 'Phone number in international format.', 'social-icons-widget-by-wpzoom' ) ),
					),
					'additionalProperties' => false,
				),
				'output_schema'       => $object,
				'execute_callback'    => array( __CLASS__, 'update_click_to_chat' ),
				'permission_callback' => array( __CLASS__, 'can_write' ),
				'meta'                => self::meta( false, true ),
			)
		);

		wp_register_ability(
			self::NS . '/update-share-buttons',
			array(
				'label'               => __( 'Update where the share buttons show', 'social-icons-widget-by-wpzoom' ),
				'description'         => __( 'Changes where WPZOOM Social Icons adds its share buttons automatically: above, below or above and below the content, on which post types (for example post and page), and on the front page. Only the fields you send change. Send an empty post_types list to stop adding them. Live on the site at once. Needs write access (Social Icons > Manage with AI).', 'social-icons-widget-by-wpzoom' ),
				'category'            => 'wpzoom',
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'position'      => array(
							'type' => 'string',
							'enum' => array( 'top', 'bottom', 'both' ),
						),
						'post_types'    => array(
							'type'        => 'array',
							'items'       => array( 'type' => 'string' ),
							'description' => __( 'Public post type names, for example ["post", "page"].', 'social-icons-widget-by-wpzoom' ),
						),
						'show_on_front' => array( 'type' => 'boolean' ),
					),
					'additionalProperties' => false,
				),
				'output_schema'       => $object,
				'execute_callback'    => array( __CLASS__, 'update_share_buttons' ),
				'permission_callback' => array( __CLASS__, 'can_write' ),
				'meta'                => self::meta( false, true ),
			)
		);
	}

	/* ---------- list-icons ---------- */

	/**
	 * One icon as the abilities return it.
	 *
	 * @param string $url   Link.
	 * @param string $label Label.
	 * @param string $icon  Icon name.
	 * @param string $kit   Icon set.
	 * @return array
	 */
	private static function icon( $url, $label, $icon, $kit ) {
		return array(
			'url'      => (string) $url,
			'label'    => (string) $label,
			'icon'     => (string) $icon,
			'icon_set' => (string) $kit,
		);
	}

	/**
	 * Icons that match the search, or all of them.
	 *
	 * @param array  $icons  Icons.
	 * @param string $search Text to look for.
	 * @return array
	 */
	private static function filter_icons( $icons, $search ) {
		if ( '' === $search ) {
			return array_values( $icons );
		}
		return array_values(
			array_filter(
				$icons,
				static function ( $icon ) use ( $search ) {
					return false !== stripos( $icon['url'] . ' ' . $icon['label'] . ' ' . $icon['icon'], $search );
				}
			)
		);
	}

	/**
	 * Icons of a widget or icon set instance.
	 *
	 * @param mixed $instance Widget instance.
	 * @return array
	 */
	private static function instance_icons( $instance ) {
		$icons = array();
		if ( is_array( $instance ) && ! empty( $instance['fields'] ) && is_array( $instance['fields'] ) ) {
			foreach ( $instance['fields'] as $field ) {
				if ( ! is_array( $field ) ) {
					continue;
				}
				$icons[] = self::icon(
					isset( $field['url'] ) ? $field['url'] : '',
					isset( $field['label'] ) ? $field['label'] : '',
					isset( $field['icon'] ) ? $field['icon'] : '',
					isset( $field['icon_kit'] ) ? $field['icon_kit'] : ''
				);
			}
		}
		return $icons;
	}

	/**
	 * Social Icons and Social Profiles blocks in parsed blocks, inner blocks included.
	 *
	 * @param array $blocks Parsed blocks.
	 * @return array[] One list of icons per block, with the block name.
	 */
	private static function blocks_icons( $blocks ) {
		$found = array();
		foreach ( (array) $blocks as $block ) {
			if ( ! is_array( $block ) ) {
				continue;
			}
			$name  = isset( $block['blockName'] ) ? $block['blockName'] : '';
			$attrs = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : array();
			if ( 'wpzoom-blocks/social-icons' === $name || 'wpzoom-blocks/social-profiles' === $name ) {
				$key   = 'wpzoom-blocks/social-icons' === $name ? 'selectedIcons' : 'items';
				$icons = array();
				if ( isset( $attrs[ $key ] ) && is_array( $attrs[ $key ] ) ) {
					foreach ( $attrs[ $key ] as $item ) {
						if ( ! is_array( $item ) ) {
							continue;
						}
						$label   = isset( $item['label'] ) ? $item['label'] : ( isset( $item['network'] ) ? $item['network'] : '' );
						$icons[] = self::icon(
							isset( $item['url'] ) ? $item['url'] : '',
							$label,
							isset( $item['icon'] ) ? $item['icon'] : '',
							isset( $item['iconKit'] ) ? $item['iconKit'] : ''
						);
					}
				}
				$found[] = array(
					'block' => $name,
					'icons' => $icons,
				);
			}
			if ( ! empty( $block['innerBlocks'] ) ) {
				$found = array_merge( $found, self::blocks_icons( $block['innerBlocks'] ) );
			}
		}
		return $found;
	}

	/**
	 * Execute callback of list-icons.
	 *
	 * @param array|null $input Input.
	 * @return array
	 */
	public static function list_icons( $input = null ) {
		global $wpdb;
		$search = is_array( $input ) && isset( $input['search'] ) ? trim( (string) $input['search'] ) : '';

		// Saved icon sets (the [wpzoom_social_icons id="…"] shortcode).
		$icon_sets = array();
		$sets      = get_posts(
			array(
				'post_type'      => 'wpzoom-shortcode',
				'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'posts_per_page' => self::MAX_POSTS,
				'orderby'        => 'ID',
				'order'          => 'ASC',
			)
		);
		foreach ( $sets as $set ) {
			$raw      = get_post_meta( $set->ID, '_shortcode_item_wpzoom-icons', true );
			$instance = is_string( $raw ) ? @unserialize( $raw, array( 'allowed_classes' => false ) ) : $raw; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize, WordPress.PHP.NoSilencedErrors.Discouraged -- the plugin stores the set serialized.
			$icons    = self::filter_icons( self::instance_icons( $instance ), $search );
			if ( '' !== $search && ! $icons ) {
				continue;
			}
			$icon_sets[] = array(
				'id'        => $set->ID,
				'title'     => get_the_title( $set ),
				'status'    => $set->post_status,
				'shortcode' => '[wpzoom_social_icons id="' . $set->ID . '"]',
				'edit_url'  => get_edit_post_link( $set->ID, 'raw' ),
				'icons'     => $icons,
			);
		}

		// Social Icons widgets in widget areas.
		$widgets   = array();
		$instances = get_option( 'widget_zoom-social-icons-widget', array() );
		$areas     = wp_get_sidebars_widgets();
		$area_of   = array();
		foreach ( (array) $areas as $area => $ids ) {
			foreach ( (array) $ids as $widget_id ) {
				$area_of[ $widget_id ] = $area;
			}
		}
		foreach ( (array) $instances as $number => $instance ) {
			if ( ! is_numeric( $number ) ) {
				continue;
			}
			$widget_id = 'zoom-social-icons-widget-' . $number;
			$icons     = self::filter_icons( self::instance_icons( $instance ), $search );
			if ( '' !== $search && ! $icons ) {
				continue;
			}
			$widgets[] = array(
				'widget_id'   => $widget_id,
				'title'       => is_array( $instance ) && isset( $instance['title'] ) ? (string) $instance['title'] : '',
				'widget_area' => isset( $area_of[ $widget_id ] ) ? $area_of[ $widget_id ] : '',
				'icons'       => $icons,
			);
		}

		// Blocks in posts, pages, templates and reusable blocks.
		$blocks = array();
		$ids    = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a content search no WP_Query argument expresses.
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_status NOT IN ( 'trash', 'auto-draft', 'inherit' ) AND post_type <> 'revision' AND ( post_content LIKE %s OR post_content LIKE %s ) ORDER BY ID DESC LIMIT %d",
				'%' . $wpdb->esc_like( '<!-- wp:wpzoom-blocks/social-icons' ) . '%',
				'%' . $wpdb->esc_like( '<!-- wp:wpzoom-blocks/social-profiles' ) . '%',
				self::MAX_POSTS
			)
		);
		foreach ( $ids as $id ) {
			$post = get_post( (int) $id );
			if ( ! $post ) {
				continue;
			}
			foreach ( self::blocks_icons( parse_blocks( $post->post_content ) ) as $found ) {
				$icons = self::filter_icons( $found['icons'], $search );
				if ( '' !== $search && ! $icons ) {
					continue;
				}
				$blocks[] = array(
					'block'     => $found['block'],
					'post_id'   => $post->ID,
					'post_type' => $post->post_type,
					'status'    => $post->post_status,
					'title'     => get_the_title( $post ),
					'url'       => 'publish' === $post->post_status && is_post_type_viewable( $post->post_type ) ? get_permalink( $post ) : '',
					'edit_url'  => (string) get_edit_post_link( $post->ID, 'raw' ),
					'icons'     => $icons,
				);
			}
		}

		// Blocks in block widgets.
		foreach ( (array) get_option( 'widget_block', array() ) as $number => $widget ) {
			if ( ! is_numeric( $number ) || ! is_array( $widget ) || empty( $widget['content'] ) ) {
				continue;
			}
			$widget_id = 'block-' . $number;
			foreach ( self::blocks_icons( parse_blocks( $widget['content'] ) ) as $found ) {
				$icons = self::filter_icons( $found['icons'], $search );
				if ( '' !== $search && ! $icons ) {
					continue;
				}
				$blocks[] = array(
					'block'       => $found['block'],
					'widget_id'   => $widget_id,
					'widget_area' => isset( $area_of[ $widget_id ] ) ? $area_of[ $widget_id ] : '',
					'icons'       => $icons,
				);
			}
		}

		return array(
			'icon_sets'     => $icon_sets,
			'widgets'       => $widgets,
			'blocks'        => $blocks,
			'posts_scanned' => count( $ids ),
			'note'          => count( $ids ) >= self::MAX_POSTS
				/* translators: %d: number of posts. */
				? sprintf( __( 'Only the %d most recent posts with social icons blocks were checked.', 'social-icons-widget-by-wpzoom' ), self::MAX_POSTS )
				: '',
		);
	}

	/* ---------- get-settings ---------- */

	/**
	 * The share buttons' settings post, or null before an admin first opened wp-admin.
	 *
	 * @return WP_Post|null
	 */
	private static function sharing_config() {
		$posts = get_posts(
			array(
				'post_type'      => 'wpzoom-sharing',
				'posts_per_page' => 1,
				'post_status'    => 'publish',
			)
		);
		return $posts ? $posts[0] : null;
	}

	/**
	 * Share buttons settings.
	 *
	 * @return array
	 */
	private static function share_buttons() {
		$config = self::sharing_config();
		if ( ! $config ) {
			return array( 'configured' => false );
		}
		$networks = array();
		foreach ( parse_blocks( $config->post_content ) as $block ) {
			if ( isset( $block['blockName'] ) && 'wpzoom-blocks/social-sharing' === $block['blockName'] && ! empty( $block['attrs']['platforms'] ) && is_array( $block['attrs']['platforms'] ) ) {
				foreach ( $block['attrs']['platforms'] as $platform ) {
					if ( is_array( $platform ) && isset( $platform['id'] ) ) {
						$networks[] = array(
							'id'      => (string) $platform['id'],
							'name'    => isset( $platform['name'] ) ? (string) $platform['name'] : '',
							'enabled' => ! empty( $platform['enabled'] ),
						);
					}
				}
				break;
			}
		}
		$position   = get_post_meta( $config->ID, '_wpzoom_sharing_position', true );
		$post_types = get_post_meta( $config->ID, '_wpzoom_sharing_post_types', true );
		return array(
			'configured'    => true,
			'networks'      => $networks,
			'position'      => $position ? $position : 'bottom',
			'post_types'    => is_array( $post_types ) ? array_values( $post_types ) : array(),
			'show_on_front' => '1' === get_post_meta( $config->ID, '_wpzoom_sharing_show_on_front', true ),
			'edit_url'      => (string) get_edit_post_link( $config->ID, 'raw' ),
			'note'          => __( 'Which networks show, their order and their look are changed in the Share Buttons editor (edit_url).', 'social-icons-widget-by-wpzoom' ),
		);
	}

	/**
	 * Click to Chat settings, in the shape update-click-to-chat takes.
	 *
	 * @return array
	 */
	private static function click_to_chat() {
		if ( ! class_exists( 'WPZOOM_Click_To_Chat' ) ) {
			return array();
		}
		$s = WPZOOM_Click_To_Chat::get_settings();
		return array(
			'enabled'        => ! empty( $s['enabled'] ),
			'position_type'  => (string) $s['position_type'],
			'side'           => (string) $s['side'],
			'launcher_color' => (string) $s['launcher_color'],
			'button_size'    => (string) $s['button_size'],
			'show_on_mobile' => ! empty( $s['show_on_mobile'] ),
			'whatsapp'       => array(
				'enabled' => ! empty( $s['whatsapp_enabled'] ),
				'phone'   => (string) $s['whatsapp_phone'],
				'message' => (string) $s['whatsapp_message'],
				'label'   => (string) $s['whatsapp_label'],
			),
			'telegram'       => array(
				'enabled'  => ! empty( $s['telegram_enabled'] ),
				'username' => (string) $s['telegram_username'],
				'label'    => (string) $s['telegram_label'],
			),
			'messenger'      => array(
				'enabled' => ! empty( $s['messenger_enabled'] ),
				'page'    => (string) $s['messenger_page'],
				'label'   => (string) $s['messenger_label'],
			),
			'viber'          => array(
				'enabled' => ! empty( $s['viber_enabled'] ),
				'phone'   => (string) $s['viber_phone'],
				'label'   => (string) $s['viber_label'],
			),
			'ai_chat'        => array(
				'connected' => WPZOOM_Click_To_Chat::ai_chat_available(),
				'enabled'   => ! empty( $s['yamidoo_enabled'] ),
			),
			'order'          => array_values( (array) $s['platform_order'] ),
			'settings_url'   => admin_url( 'edit.php?post_type=wpzoom-shortcode&page=wpzoom-click-to-chat&tab=ctc' ),
		);
	}

	/**
	 * Execute callback of get-settings.
	 *
	 * @return array
	 */
	public static function get_settings() {
		$preferred = class_exists( 'WPZOOM_Preferred_Source' ) ? WPZOOM_Preferred_Source::get_settings() : array();
		$kits      = class_exists( 'WPZOOM_Social_Icons_Settings' ) ? WPZOOM_Social_Icons_Settings::get_settings_for_icons_kits() : array();
		return array(
			'share_buttons'    => self::share_buttons(),
			'click_to_chat'    => self::click_to_chat(),
			'preferred_source' => array(
				'enabled'    => ! empty( $preferred['enabled'] ),
				'post_types' => isset( $preferred['post_types'] ) ? array_values( (array) $preferred['post_types'] ) : array(),
			),
			'icon_sets'        => array_keys( array_filter( (array) $kits ) ),
			'write_access'     => self::write_enabled(),
			'settings_url'     => admin_url( 'edit.php?post_type=wpzoom-shortcode&page=wpzoom-social-icons-widget' ),
		);
	}

	/* ---------- update-click-to-chat ---------- */

	/**
	 * Execute callback of update-click-to-chat. Sanitizes each field as the Click to Chat screen does.
	 *
	 * @param array|null $input Input.
	 * @return array|WP_Error
	 */
	public static function update_click_to_chat( $input = null ) {
		if ( ! class_exists( 'WPZOOM_Click_To_Chat' ) ) {
			return new WP_Error( 'wpzoom_social_icons_no_ctc', __( 'Click to Chat is not available.', 'social-icons-widget-by-wpzoom' ) );
		}
		$input = is_array( $input ) ? $input : array();
		if ( ! $input ) {
			return new WP_Error( 'wpzoom_social_icons_nothing', __( 'Send at least one field to change.', 'social-icons-widget-by-wpzoom' ) );
		}
		$before = self::click_to_chat();
		$s      = WPZOOM_Click_To_Chat::get_settings();

		foreach ( array( 'enabled', 'show_on_mobile' ) as $key ) {
			if ( isset( $input[ $key ] ) ) {
				$s[ $key ] = (bool) $input[ $key ];
			}
		}
		foreach ( array( 'position_type', 'side', 'button_size' ) as $key ) {
			if ( isset( $input[ $key ] ) ) {
				$s[ $key ] = (string) $input[ $key ]; // Checked against the schema's enum.
			}
		}
		if ( isset( $input['launcher_color'] ) ) {
			$color = sanitize_hex_color( $input['launcher_color'] );
			if ( ! $color ) {
				return new WP_Error( 'wpzoom_social_icons_color', __( 'launcher_color must be a hex color such as #25d366.', 'social-icons-widget-by-wpzoom' ) );
			}
			$s['launcher_color'] = $color;
		}

		$fields = array(
			'whatsapp'  => array( 'phone', 'message' ),
			'telegram'  => array( 'username' ),
			'messenger' => array( 'page' ),
			'viber'     => array( 'phone' ),
		);
		foreach ( $fields as $channel => $keys ) {
			if ( empty( $input[ $channel ] ) || ! is_array( $input[ $channel ] ) ) {
				continue;
			}
			$in = $input[ $channel ];
			foreach ( $keys as $key ) {
				if ( ! isset( $in[ $key ] ) ) {
					continue;
				}
				$value = (string) $in[ $key ];
				if ( 'phone' === $key ) {
					$value = preg_replace( '/[^\d+]/', '', $value );
				} elseif ( 'message' === $key ) {
					$value = sanitize_textarea_field( $value );
				} else {
					$value = sanitize_text_field( $value );
				}
				$s[ $channel . '_' . $key ] = $value;
			}
			if ( isset( $in['label'] ) ) {
				$s[ $channel . '_label' ] = sanitize_text_field( (string) $in['label'] );
			}
			if ( isset( $in['enabled'] ) ) {
				$s[ $channel . '_enabled' ] = (bool) $in['enabled'];
			}
			$target = $s[ $channel . '_' . $keys[0] ];
			if ( ! empty( $s[ $channel . '_enabled' ] ) && '' === $target ) {
				return new WP_Error(
					'wpzoom_social_icons_channel',
					/* translators: 1: channel such as whatsapp, 2: field such as phone. */
					sprintf( __( 'To turn on %1$s, send its %2$s too.', 'social-icons-widget-by-wpzoom' ), $channel, $keys[0] )
				);
			}
		}

		update_option( WPZOOM_Click_To_Chat::OPTION_KEY, $s );

		return array(
			'before'       => $before,
			'after'        => self::click_to_chat(),
			'preview_url'  => home_url( '/' ),
			'settings_url' => admin_url( 'edit.php?post_type=wpzoom-shortcode&page=wpzoom-click-to-chat&tab=ctc' ),
		);
	}

	/* ---------- update-share-buttons ---------- */

	/**
	 * Execute callback of update-share-buttons.
	 *
	 * @param array|null $input Input.
	 * @return array|WP_Error
	 */
	public static function update_share_buttons( $input = null ) {
		$input = is_array( $input ) ? $input : array();
		if ( ! $input ) {
			return new WP_Error( 'wpzoom_social_icons_nothing', __( 'Send at least one field to change.', 'social-icons-widget-by-wpzoom' ) );
		}
		$config = self::sharing_config();
		if ( ! $config ) {
			return new WP_Error( 'wpzoom_social_icons_no_share_config', __( 'The share buttons are not set up yet. Open Social Icons > Share Buttons in wp-admin once, then try again.', 'social-icons-widget-by-wpzoom' ) );
		}
		$before = self::share_buttons();

		if ( isset( $input['post_types'] ) ) {
			$allowed = array_diff( get_post_types( array( 'public' => true ) ), array( 'attachment', 'wpzoom-sharing' ) );
			$types   = array_values( array_unique( array_map( 'sanitize_key', (array) $input['post_types'] ) ) );
			$unknown = array_diff( $types, $allowed );
			if ( $unknown ) {
				return new WP_Error(
					'wpzoom_social_icons_post_types',
					/* translators: 1: unknown post types, 2: allowed post types. */
					sprintf( __( 'Unknown post types: %1$s. Use any of: %2$s.', 'social-icons-widget-by-wpzoom' ), implode( ', ', $unknown ), implode( ', ', $allowed ) )
				);
			}
		}
		if ( isset( $input['position'] ) ) {
			update_post_meta( $config->ID, '_wpzoom_sharing_position', (string) $input['position'] );
		}
		if ( isset( $types ) ) {
			update_post_meta( $config->ID, '_wpzoom_sharing_post_types', $types );
		}
		if ( isset( $input['show_on_front'] ) ) {
			update_post_meta( $config->ID, '_wpzoom_sharing_show_on_front', $input['show_on_front'] ? '1' : '0' );
		}

		return array(
			'before' => $before,
			'after'  => self::share_buttons(),
		);
	}
}

WPZOOM_Social_Icons_Abilities::init();
