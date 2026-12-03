<?php
/**
 * Dashboard Data
 *
 * Builds the localization data for the Nexter admin dashboard React app.
 * Includes post type lists, taxonomy lists, user roles, table sizes,
 * and AVIF support checks.
 *
 * Extracted from Nexter_Ext_Panel_Settings.
 *
 * @package Nexter Extension
 * @since   4.6.4
 */
defined( 'ABSPATH' ) || exit;

class Nxt_Dashboard_Data {

		protected $setting_name = '';
		protected $setting_logo = '';

	public function register_hooks() {
		add_action( 'admin_enqueue_scripts', [ $this, 'register_jsx_runtime_fallback' ], 0 );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_scripts_admin' ], 1 );
		add_action( 'wp_ajax_nxt_ext_onboarding_done', [ $this, 'nxt_ext_mark_onboarding_done' ] );
		add_action( 'admin_notices', [ $this, 'old_wp_notice' ] );
	}

	/**
	 * The React dashboard needs React 18 (WordPress 6.2+).
	 */
	private function wp_is_too_old_for_dashboard() {
		return version_compare( get_bloginfo( 'version' ), '6.2', '<' );
	}

	/**
	 * Core registers the "react-jsx-runtime" handle only from WordPress 6.6. Every Nexter React
	 * bundle depends on it, and a script with an unregistered dependency is never printed, which
	 * left the dashboard blank. Register a small fallback when core has not.
	 */
	public function register_jsx_runtime_fallback() {
		if ( wp_script_is( 'react-jsx-runtime', 'registered' ) ) {
			return;
		}
		wp_register_script(
			'react-jsx-runtime',
			NEXTER_EXT_URL . 'assets/js/admin/nxt-react-jsx-runtime-shim.js',
			array( 'react' ),
			NEXTER_EXT_VER,
			true
		);
	}

	/**
	 * On WordPress older than 6.2 (React 17) the dashboard cannot run; say so instead of showing a blank page.
	 */
	public function old_wp_notice() {
		if ( ! $this->wp_is_too_old_for_dashboard() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 0 !== strpos( $page, 'nexter' ) && 0 !== strpos( $page, 'nxt' ) ) {
			return;
		}
		echo '<div class="notice notice-warning"><p>' . esc_html__( 'The Nexter Extension dashboard needs WordPress 6.2 or newer. Please update WordPress to use it.', 'nexter-extension' ) . '</p></div>';
	}

	/**
	 * Records that the onboarding wizard has been completed.
	 *
	 * The dashboard used to remember this in localStorage only, so it came back on another browser,
	 * another admin user, or after clearing site data — and the gate that decides whether to run the
	 * wizard reads a server option, which nothing on this side ever wrote.
	 *
	 * Deliberately its own endpoint rather than reusing Nexter Blocks' `nxt_boarding_store`: that one
	 * also POSTs an environment payload including the admin email to api.posimyth.com, which has no
	 * business happening just because someone finished a setup wizard. This only sets the flag.
	 *
	 * @return void
	 */
	public function nxt_ext_mark_onboarding_done() {
		if ( ! current_user_can( 'manage_options' ) || ! check_ajax_referer( 'nexter_admin_nonce', 'security', false ) ) {
			wp_send_json_error( [ 'message' => 'unauthorized' ], 403 );
		}

		update_option( 'nxt_onboarding_done', '1' );
		wp_send_json_success( [ 'nxt_onboarding' => '1' ] );
	}

	/**
	 * The white-label name in force for each product, for the dashboard's lists and menu.
	 * White label is a Pro feature, so a product's name is only sent while its Pro plugin is
	 * active; the Pro name wins, then the Free one, and empty means "use the stock name".
	 */
	public function nxt_wl_product_names() {
		$names = array( 'blocks' => '', 'extension' => '' );

		$blk = get_option( 'tpgb_white_label' );
		if ( defined( 'TPGBP_VERSION' ) && is_array( $blk ) ) {
			$name = ! empty( $blk['tpgb_plugin_name'] ) ? $blk['tpgb_plugin_name'] : ( ! empty( $blk['tpgb_free_plugin_name'] ) ? $blk['tpgb_free_plugin_name'] : '' );
			$names['blocks'] = sanitize_text_field( $name );
		}

		$ext = get_option( 'nexter_white_label' );
		if ( defined( 'NXT_PRO_EXT' ) && is_array( $ext ) ) {
			$name = ! empty( $ext['nxt_pro_plugin_name'] ) ? $ext['nxt_pro_plugin_name'] : ( ! empty( $ext['nxt_free_plugin_name'] ) ? $ext['nxt_free_plugin_name'] : '' );
			$names['extension'] = sanitize_text_field( $name );
		}

		return $names;
	}

	public function get_setting_name() {
		return $this->setting_name;
	}

	public function get_setting_logo() {
		return $this->setting_logo;
	}

		/**
		 * Public proxy for AVIF support check (called via parent delegation).
		 *
		 * @return bool
		 */
	public function nxt_ext_check_avif_supported_proxy() {
		return $this->nxt_ext_check_avif_supported();
	}

	private function nxt_ext_check_avif_supported() {
		if ( ! extension_loaded( 'imagick' ) ) {
			return false;
		}
		try {
			$imagick = new Imagick();
			$formats = $imagick->queryFormats();
			$imagick->clear();
			$imagick->destroy();
			return is_array( $formats ) && in_array( 'AVIF', $formats, true );
		} catch ( Exception $e ) {
			return false;
		}
	}

	public function nexter_ext_object_convert_to_array($data) {
		if ( is_object( $data ) ) {
			$data = (array) $data;
		}
		if ( is_array( $data ) ) {
			foreach ( $data as $key => $value ) {
				$data[ $key ] = $this->nexter_ext_object_convert_to_array( $value );
			}
		}
		return $data;
	}

	private function get_cookie_consent_dashboard_data() {
		$file = NEXTER_EXT_DIR . 'include/panel-settings/extensions/cookie-consent/class-nxt-cookie-consent.php';
		if ( ! is_readable( $file ) ) {
			return array();
		}
		require_once $file;
		return Nxt_Cookie_Consent::get_settings();
	}

	public function get_nxt_brand_name(){
		if ( defined( 'NXT_PRO_EXT' ) || defined( 'TPGBP_VERSION' ) ) {
			$options            = Nxt_Options::white_label();
			$this->setting_name = ( ! empty( $options['brand_name'] )) ? $options['brand_name'] : esc_html__( 'Nexter', 'nexter-extension' );
			$this->setting_logo = ( ! empty( $options['theme_logo'] )) ? $options['theme_logo'] : esc_url( NEXTER_EXT_URL . 'dashboard/assets/svg/navbox/nexter-logo.svg' );
		} else {
			$this->setting_name = esc_html__( 'Nexter', 'nexter-extension' );
			$this->setting_logo = esc_url( NEXTER_EXT_URL . 'dashboard/assets/svg/navbox/nexter-logo.svg' );
		}
	}

		/**
		 * Check if the current admin page belongs to Nexter.
		 *
		 * @param string $hook_suffix The current admin page hook suffix.
		 * @return bool
		 */
	private function is_nexter_admin_page( $hook_suffix ) {
		$hook_suffix = (string) $hook_suffix;
		$build_post  = defined( 'NXT_BUILD_POST' ) ? NXT_BUILD_POST : 'nxt_builder';

		// Nexter dashboard pages (toplevel_page_nexter_welcome, nexter-ext_page_*).
		if ( false !== strpos( $hook_suffix, 'nexter' ) || false !== strpos( $hook_suffix, 'nxt_builder' ) ) {
			return true;
		}

		// Page param based screens. Reading $_GET here is a screen test only — no state is changed —
		// but it is still unslashed and sanitised, both because it is the correct thing to do and
		// because Plugin Check flags a raw superglobal read.
		if ( isset( $_GET['page'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen detection.
			$page = sanitize_text_field( wp_unslash( $_GET['page'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen detection.
			if ( false !== strpos( $page, 'nexter' ) || false !== strpos( $page, 'nxt_' ) ) {
				return true;
			}
		}

		// Theme builder CPT list, and the "add new" screen for it.
		if ( in_array( $hook_suffix, array( 'edit.php', 'post-new.php' ), true ) && isset( $_GET['post_type'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen detection.
			if ( sanitize_key( wp_unslash( $_GET['post_type'] ) ) === $build_post ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen detection.
				return true;
			}
		}

		/*
		 * Editing a single builder post.
		 *
		 * Resolved from $_GET['post'] rather than get_post_type(): this method runs from
		 * admin_enqueue_scripts at priority 1, where the global $post is not reliably set yet, so the
		 * old global-based test returned false on exactly the screen it was meant to match. That is
		 * the same way Nexter_Class_Load::is_nxt_builder_admin_screen() does it, so the two agree.
		 */
		if ( 'post.php' === $hook_suffix && ! empty( $_GET['post'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen detection.
			$post_id = absint( wp_unslash( $_GET['post'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen detection.
			if ( $post_id && get_post_type( $post_id ) === $build_post ) {
				return true;
			}
		}

		return false;
	}

		/*Load Panel Settings Style & Scripts*/
	public function enqueue_scripts_admin( $hook_suffix ){
		$minified       = ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ) ? '' : '.min';
		$is_nexter_page = $this->is_nexter_admin_page( $hook_suffix );

		// Theme builder CPT list: select2 assets (lightweight, scoped)
		if ( ( ( 'post-new.php' != $hook_suffix && 'post.php' != $hook_suffix && 'edit.php' == $hook_suffix ) && ( isset( $_GET['post_type'] ) && 'nxt_builder' == $_GET['post_type'] ) || ( defined( 'NXT_BUILD_POST' ) && NXT_BUILD_POST == get_post_type() ) ) || (isset( $_GET['page'] ) && $_GET['page'] === 'nxt_builder') ) {
			wp_enqueue_style( 'nexter-select-css', NEXTER_EXT_URL .'assets/css/extra/select2'. $minified .'.css', array(), NEXTER_EXT_VER );
			wp_enqueue_script( 'nexter-select-js', NEXTER_EXT_URL . 'assets/js/extra/select2'. $minified .'.js', array(), NEXTER_EXT_VER, false );
		}

		/*
		 * Early exit: none of the heavy assets belong on admin screens that are not ours.
		 *
		 * This guard existed but was commented out, so every admin page load — Posts, Media, Users,
		 * any plugin's settings screen — pulled in wp_enqueue_media(), the colour picker, the ~1.5 MB
		 * dashboard bundle and the entire dashData payload for anyone with manage_options.
		 *
		 * It was presumably disabled because the small admin script that persists notice dismissals
		 * (assets/js/admin/nexter-ext-admin.js) reads nxtext_ajax_object, and that script does render on
		 * other screens. That is now handled where it belongs: the notice enqueues its own three-field
		 * object when this method has not provided the full one. See
		 * Nxt_Seo_Notice::maybe_enqueue_dismiss_js().
		 */
		/*
		 * One exception to the page scoping above: this stylesheet is not page-specific.
		 *
		 * nexter-admin.css carries the Nexter admin MENU ICON (.wp-menu-image.dashicons-nexter-settings)
		 * and the plugin's admin NOTICE styling (.nexter-license-activate, .nxt-nobtn-primary and
		 * friends). The menu renders on every admin screen and the notices appear on screens like
		 * Plugins and Dashboard, so scoping this file to Nexter pages left the menu icon blank and the
		 * notices unstyled — the notice's two buttons collapsed to bare underlined links and its
		 * icon/text row lost its layout. It is 9 KB minified, and it loaded on every admin page before
		 * the scoping went in, so keeping it global costs nothing the early exit was added to save.
		 * The expensive things — wp_enqueue_media(), the colour picker, the dashboard bundle and the
		 * dashData payload — stay behind the exit.
		 */
		if ( is_user_logged_in() && current_user_can( 'manage_options' ) && ! is_customize_preview() ) {
			wp_enqueue_style( 'nxt-panel-settings', NEXTER_EXT_URL .'assets/css/admin/nexter-admin'. $minified .'.css', array(), NEXTER_EXT_VER );
		}

		if ( ! $is_nexter_page ) {
			return;
		}

		// --- From here: Nexter pages only ---

		if ( ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// React 17 (WordPress < 6.2) cannot run the dashboard; old_wp_notice() explains why.
		if ( $this->wp_is_too_old_for_dashboard() ) {
			return;
		}

		if ( ! did_action( 'wp_enqueue_media' ) ) {
			wp_enqueue_media();
		}

		if ( ! is_customize_preview() ) {
			wp_enqueue_style( 'wp-color-picker' );
		}

		$user                   = wp_get_current_user();
		$enabled_is             = [];
		$get_performance        = Nxt_Options::performance();
		$legacy_disabled_images = Nxt_Options::disabled_images();
		if ( ! is_array( $legacy_disabled_images ) ) {
			$legacy_disabled_images = array();
		}
		$legacy_custom_image_sizes = Nxt_Options::custom_img_sizes();
		$legacy_elementor_icons    = Nxt_Options::elementor_icons();

		$perf_google_fonts = array();
		if ( ! empty( $get_performance['google-fonts']['values'] ) ) {
			$perf_google_fonts = (array) $get_performance['google-fonts']['values'];
		} else {
			$perf_google_fonts = Nxt_Options::google_fonts();
		}
		if ( ! empty( $get_performance ) && isset( $get_performance['disabled-image-sizes'] ) && isset( $get_performance['disabled-image-sizes']['switch'] ) && isset( $get_performance['disabled-image-sizes']['values'] ) ) {
			$enabled_is = (array) $get_performance['disabled-image-sizes']['values'];
		} else {
			$enabled_is = (array) $legacy_disabled_images;
		}
		$intermediate_image = get_intermediate_image_sizes();
		$get_image_sizes    = array_unique( array_merge( $intermediate_image, $enabled_is ) );

		$themes          = wp_get_themes();
		$nexterInstalled = array_key_exists( 'nexter', $themes );
		$theme_det_link  = Nexter_Ext_Panel_Settings::get_instance()->get_nexter_theme_details_link( 'nexter' );

		// 'NEXTER_EXT_VER' is a placeholder token, not the constant — rollback.jsx swaps it for the
		// picked version. Concatenating the constant made every rollback target the installed version.
		$rollback_url = wp_nonce_url( admin_url( 'admin-post.php?action=nxtext_rollback&version=NEXTER_EXT_VER' ), 'nxtext_rollback' );

		$nxtPlugin     = false;
		$tpaePlugin    = false;
		$wdkPlugin     = false;
		$uichemyPlugin = false;
		$shePlugin     = false;

		include_once( ABSPATH . 'wp-admin/includes/plugin.php' );
		$pluginslist = get_plugins();

		$tpgbactivate = false;
		if ( isset( $pluginslist['the-plus-addons-for-block-editor/the-plus-addons-for-block-editor.php'] ) && ! empty( $pluginslist['the-plus-addons-for-block-editor/the-plus-addons-for-block-editor.php'] ) ) {
			if ( is_plugin_active( 'the-plus-addons-for-block-editor/the-plus-addons-for-block-editor.php' ) ) {
				$nxtPlugin = true;
			} else {
				$tpgbactivate = true;
			}
		}

		$extensioninstall  = false;
		$extensionactivate = false;
		if ( isset( $pluginslist['nexter-extension/nexter-extension.php'] ) && ! empty( $pluginslist['nexter-extension/nexter-extension.php'] ) ) {
			if ( is_plugin_active( 'nexter-extension/nexter-extension.php' ) ) {
				$extensioninstall = true;
			} else {
				$extensionactivate = true;
			}
		}

		$tpaeactive = false;
		if ( isset( $pluginslist['the-plus-addons-for-elementor-page-builder/theplus_elementor_addon.php'] ) && ! empty( $pluginslist['the-plus-addons-for-elementor-page-builder/theplus_elementor_addon.php'] ) ) {
			if ( is_plugin_active( 'the-plus-addons-for-elementor-page-builder/theplus_elementor_addon.php' ) ) {
				$tpaePlugin = true;
			} else {
				$tpaeactive = true;
			}
		}

		$wdkactive = false;
		if ( isset( $pluginslist['wdesignkit/wdesignkit.php'] ) && ! empty( $pluginslist['wdesignkit/wdesignkit.php'] ) ) {
			if ( is_plugin_active( 'wdesignkit/wdesignkit.php' ) ) {
				$wdkPlugin  = true;
				$wdkVersion = '1.0.0';
				if ( defined( 'WDKIT_VERSION' ) ) {
					$wdkVersion = WDKIT_VERSION;
				} else {
					$plugin_data = get_plugin_data( WP_PLUGIN_DIR . '/wdesignkit/wdesignkit.php' );
					if ( isset( $plugin_data['Version'] ) ) {
						$wdkVersion = $plugin_data['Version'];
					}
				}
			} else {
				$wdkactive = true;
			}
		}

		$uichemyactive = false;
		if ( isset( $pluginslist['uichemy/uichemy.php'] ) && ! empty( $pluginslist['uichemy/uichemy.php'] ) ) {
			if ( is_plugin_active( 'uichemy/uichemy.php' ) ) {
				$uichemyPlugin = true;
			} else {
				$uichemyactive = true;
			}
		}

		// Sticky Header Effects for Elementor, listed under More Products and on Home.
		$sheactive = false;
		if ( isset( $pluginslist['sticky-header-effects-for-elementor/sticky-header-effects-for-elementor.php'] ) ) {
			if ( is_plugin_active( 'sticky-header-effects-for-elementor/sticky-header-effects-for-elementor.php' ) ) {
				$shePlugin = true;
			} else {
				$sheactive = true;
			}
		}

		/*
		 * The build's own content hash is the asset version, so a rebuilt bundle is fetched even
		 * when the plugin version has not changed; the plugin version is the fallback.
		 */
		$dash_ver = NEXTER_EXT_VER;
		$ver_file = NEXTER_EXT_DIR . 'dashboard/build/index.asset.php';
		if ( file_exists( $ver_file ) ) {
			$ver_asset = include $ver_file;
			if ( is_array( $ver_asset ) && ! empty( $ver_asset['version'] ) ) {
				$dash_ver = $ver_asset['version'];
			}
		}

		if ( ! is_customize_preview() ) {
			wp_enqueue_style( 'nexter-welcome-style', NEXTER_EXT_URL . 'dashboard/build/index.css', array(), $dash_ver, 'all' );
		}

		/*
		 * The build's own list of what it imports from WordPress (react-jsx-runtime, lodash, ...)
		 * is merged in, so a screen bundled in later - Code Snippets, Theme Builder - never loads
		 * before a dependency it needs.
		 */
		$dash_deps  = array( 'react', 'react-dom', 'wp-i18n', 'wp-dom-ready', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-editor' );
		$dash_asset = NEXTER_EXT_DIR . 'dashboard/build/index.asset.php';
		if ( file_exists( $dash_asset ) ) {
			$asset = include $dash_asset;
			if ( is_array( $asset ) && ! empty( $asset['dependencies'] ) ) {
				$dash_deps = array_values( array_unique( array_merge( $dash_deps, $asset['dependencies'] ) ) );
			}
		}
		wp_enqueue_script( 'nexter-ext-dashscript', NEXTER_EXT_URL . 'dashboard/build/index.js', $dash_deps, $dash_ver, true );

		wp_set_script_translations(
			'nexter-ext-dashscript',
			'nexter-extension',
			NEXTER_EXT_DIR . 'languages'
		);
		// Lazy chunks (135.js etc.) have their own JSON files that WP never loads; merge them into the main handle.
		add_filter( 'pre_load_script_translations', array( $this, 'nexter_ext_merge_chunk_translations' ), 10, 4 );

		if ( is_multisite() ) {
			$main_site_id = get_main_site_id();
			$licence_key  = get_blog_option( $main_site_id, 'nexter_activate', [] );
			if ( empty( $licence_key ) ) {
				$licence_key = Nxt_Options::activate();
			}
		} else {
			$licence_key = Nxt_Options::activate();
		}

		$dashData = [
			'userData'                       => [
				'userName'    => esc_html( $user->display_name ),
				'profileLink' => esc_url( get_avatar_url( $user->ID ) ),
				// The onboarding wizard reads both of these; neither existed here, so the newsletter
				// email prefill was undefined (a React controlled/uncontrolled warning) and the share
				// tweet literally contained the string "undefined" in place of the site URL.
				'userEmail'   => sanitize_email( $user->user_email ? $user->user_email : get_option( 'admin_email', '' ) ),
				'siteUrl'     => esc_url( home_url() ),
			],
			// The share step's copy comes from the hosting product. The dashboard bundle is shared
			// with Nexter Blocks, whose PHP does not send this key — the bundle then falls back to
			// its original Nexter Blocks wording, so NB behaviour is unchanged. Without this, the
			// Nexter Extension wizard asked users to tweet "I just installed Nexter Blocks".
			'shareText'                      => __( 'I just installed Nexter Extension - @nexterwp One plugin that replaces a dozen single-use plugins for me - SEO, security, performance and more - without compromising my website performance. Excited to use it.', 'nexter-extension' ),
			// Which product the onboarding diagnostics checkbox is asking about. Same reason as
			// shareText above: the bundle is shared with Nexter Blocks, whose PHP does not send this
			// key, so the bundle falls back to the Nexter Blocks wording and NB is unchanged. Without
			// it, the Nexter Blocks wizard asked users to help make "Nexter Extension" faster.
			'productName'                    => esc_html__( 'Nexter Extension', 'nexter-extension' ),
			'wlProductNames'                 => $this->nxt_wl_product_names(),
			'whiteLabelData'                 => [
				'brandname' => $this->setting_name,
				'brandlogo' => $this->setting_logo
			],
			'nxtExtra'                       => Nxt_Options::extra_ext(),
			'cookieConsent'                  => $this->get_cookie_consent_dashboard_data(),
			'nxtPerformance'                 => Nxt_Options::performance(),
			'intermediateImgSize'            => $intermediate_image,
			'nxtGetImgSize'                  => $get_image_sizes,
			'nxtDisableImg'                  => ! empty( $legacy_disabled_images ) ? $legacy_disabled_images : [],
			'nxtImageSize'                   => $legacy_custom_image_sizes,
			'nxtSecurity'                    => Nxt_Options::security(),
			// Whether the onboarding wizard has already been completed. Same option Nexter Blocks
			// uses, so finishing the wizard in either product counts for both. The dashboard's
			// onboarding gate reads this; without it the key was undefined on every load.
			'nxt_onboarding'                 => get_option( 'nxt_onboarding_done' ),
			// NOT sending showOnboarding is deliberate: Nexter Extension does not run the setup wizard.
			// The wizard's content is Nexter Blocks' (template import / block toggles), so opening it
			// here showed a flow that does not belong to this plugin. With this key absent the shared
			// bundle falls back to its original rule, which is false on this dashboard — the wizard
			// stays closed, exactly as before. Do not add it back without also giving the wizard
			// Nexter Extension content.
			// Lets the shared bundle record completion against whichever plugin is hosting it.
			'onboardingDoneAction'           => 'nxt_ext_onboarding_done',
			'nexterThemeActive'              => (defined( 'NXT_VERSION' )) ? true : false,
			'nexterThemeIntall'              => $nexterInstalled,
			'nexterThemeDet'                 => $theme_det_link,
			'nexterCustLink'                 => admin_url( 'customize.php' ),
			'elementorplugin'                => class_exists( '\Elementor\Plugin' ),
			'elementorDisIcons'              => $legacy_elementor_icons,
			'nxtGoogleFonts'                 => $perf_google_fonts,
			'post_list'                      => self::nexter_ext_get_post_type_list(),
			'taxonomy_list'                  => $this->nexter_get_taxonomy_list(),
			'wpVersion'                      => get_bloginfo( 'version' ),
			'pluginVer'                      => NEXTER_EXT_VER,
			'pluginpath'                     => NEXTER_EXT_URL,
			'extensioninstall'               => $extensioninstall,
			'extensionactivate'              => $extensionactivate,
			'nexterBlock'                    => $nxtPlugin,
			'tpgbinstall'                    => $nxtPlugin,
			'tpgbactivate'                   => $tpgbactivate,
			'tpaeAddon'                      => $tpaePlugin,
			'tpaeactive'                     => $tpaeactive,
			'wdkPlugin'                      => $wdkPlugin,
			'wdkactive'                      => $wdkactive,
			'wdadded'                        => $wdkPlugin,
			'wdkVersion'                     => isset( $wdkVersion ) ? $wdkVersion : '1.0.0',
			'uichemy'                        => $uichemyPlugin,
			'uichemyactive'                  => $uichemyactive,
			'sheAddon'                       => $shePlugin,
			'sheactive'                      => $sheactive,
			'woocommerce'                    => class_exists( 'WooCommerce' ) ? true : false,
			'ext_rollbacVer'                 => NxtExt_Rollback::get_rollback_versions(),
			'rollbackUrl'                    => $rollback_url,
			'whiteLabel'                     => defined( 'NXT_PRO_EXT' ) ? Nxt_Options::white_label() : (defined( 'TPGBP_VERSION' ) ? Nxt_Options::tpgb_white_label() : []),
			'keyActmsg'                      => (defined( 'NXT_PRO_EXT' ) && class_exists( 'Nexter_Pro_Ext_Activate' )) ? Nexter_Pro_Ext_Activate::nexter_ext_pro_activate_msg() : '',
			'nxtactivateKey'                 => $licence_key,
			'activePlan'                     => (defined( 'NXT_PRO_EXT' ) && class_exists( 'Nexter_Pro_Ext_Activate' )) ? Nexter_Pro_Ext_Activate::nexter_get_activate_plan() : '',
			'roles'                          => self::nexter_ext_get_users_roles(),
			'showSidebar'                    => Nexter_Ext_Panel_Settings::get_instance()->nxt_ext_notice_should_show(),
			'nxtThemeSetting'                => (array) Nxt_Options::settings_opts(),
			'nxt_wdkit_url'                  => 'https://api.wdesignkit.com/',
			'extensionPro'                   => defined( 'NXT_PRO_EXT_VER' ),
			'image_optimizer_avif_supported' => $this->nxt_ext_check_avif_supported(),
			'image_optimizer_pro_formats'    => apply_filters( 'nexter_image_optimizer_pro_formats', array() ),
			'extOption'                      => Nxt_Options::tpgb_connection_data(),
			// Shared "Share Non-Sensitive Details" consent (opt-in, default OFF). Same option the
			// onboarding checkbox, the dashboard toggle and the inline notice all read/write.
			// Site option (A6): the consent is one answer per install, so the toggle must show the
			// same value the notice and has_consent() use.
			'shareAnalytics'                 => (int) get_site_option( 'posimyth_nexter_share_analytics', 0 ),
			// Same docs page from both React surfaces, but tagged per placement so the campaign
			// reports which one the reader came from. The inline notice tags itself in PHP.
			'shareAnalyticsDocs'             => 'https://nexterwp.com/docs/data-sharing/?utm_source=wpbackend&utm_medium=admin&utm_campaign=datasharingsettings',
			'shareAnalyticsDocsOnboarding'   => 'https://nexterwp.com/docs/data-sharing/?utm_source=wpbackend&utm_medium=admin&utm_campaign=datasharingonboarding',
		];

		$current_user_username = '';
		if ( ! empty( $user ) && isset( $user->user_login ) && ! empty( $user->user_login ) ) {
			$current_user_username = $user->user_login;
		}
		$themebuilder_status = Nxt_Options::builder_switcher();
		if ( false === $themebuilder_status ) {
			$themebuilder_status = true;
		}
		/*
		 * The grid/table toggle saves the strings 'true' / 'false', but the dashboard sidebar
		 * checks for '1'. Passing the raw string meant the sidebar's Theme Builder link always
		 * opened the table view once the toggle had been used. Normalise to a real boolean
		 * (localised as '1' or '') using the same rule as the admin menu in
		 * Nexter_Ext_Panel_Settings::nxt_add_menu_page().
		 */
		$themebuilder_status = ( true === $themebuilder_status || 'true' === $themebuilder_status );

		$locallize_data = array(
			'adminUrl'               => admin_url(),
			'nxtex_url'              => NEXTER_EXT_URL . 'dashboard/',
			'ajax_url'               => admin_url( 'admin-ajax.php' ),
			'ajax_nonce'             => wp_create_nonce( 'nexter_admin_nonce' ),
			'smtp_url'               => admin_url( 'admin.php?page=nexter-smtp-settings' ),
			'smtp_state'             => wp_create_nonce( 'gmail_oauth' ),
			'gmail_auth_check_nonce' => wp_create_nonce( 'gmail_auth_check' ),
			'pro'                    => (defined( 'NXT_PRO_EXT_VER' )) ? true : false,
			'dashData'               => $dashData,
			'site_url'               => site_url(),
			'username'               => $current_user_username,
			'themebuilderStatus'     => $themebuilder_status,
		);

		if ( has_filter( 'nxt_dashboard_localize_data' ) ) {
			$locallize_data = apply_filters( 'nxt_dashboard_localize_data', $locallize_data );
		} else {
			// TPGB (Nexter Blocks) not active — seed settingData with the standalone MCP toggle.
			if ( ! isset( $locallize_data['dashData']['settingData'] ) || ! is_array( $locallize_data['dashData']['settingData'] ) ) {
				$locallize_data['dashData']['settingData'] = array();
			}

			$locallize_data['dashData']['settingData'][] = array(
				'key'  => 'nxt_enable_mcp_abilities',
				'name' => esc_html__( 'Enable MCP Abilities', 'nexter-extension' ),
				'desc' => esc_html__( 'If enabled, you can utilize MCP capabilities to enhance automation, streamline workflows, and enable smarter interactions across supported features.', 'nexter-extension' ),
			);
		}

		wp_localize_script(
			'nexter-ext-dashscript',
			'nxtext_ajax_object',
			$locallize_data
		);

		$nexter_admin_localize = array(
			'adminUrl'    => admin_url(),
			'ajaxurl'     => admin_url( 'admin-ajax.php' ),
			'ajax_nonce'  => wp_create_nonce( 'nexter_admin_nonce' ),
			'nexter_path' => NEXTER_EXT_URL.'assets/',
			'is_pro'      => (defined( 'NXT_PRO_EXT' )) ? true : false,
			'duplicating' => esc_html__( 'Duplicating..', 'nexter-extension' ),
			'duplicated'  => esc_html__( 'Duplicated', 'nexter-extension' ),
		);

		wp_localize_script( 'nexter-ext-dashscript', 'nexter_admin_config', $nexter_admin_localize );

		/*
		 * The SEO settings screens live inside this dashboard (#/seo) and read the same config the
		 * SEO editor panel does. Only on the dashboard page itself, and only while the SEO module is
		 * on - the class is not even loaded otherwise, and the robots lists it builds are not free.
		 */
		$current_page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen detection.
		// select2 is needed by both the schema picker below and the Theme Builder popup that opens inside this page.
		if ( 'nexter_welcome' === $current_page ) {
			wp_enqueue_style( 'nexter-select-css', NEXTER_EXT_URL . 'assets/css/extra/select2' . $minified . '.css', array(), NEXTER_EXT_VER );
			wp_enqueue_script( 'nexter-select-js', NEXTER_EXT_URL . 'assets/js/extra/select2' . $minified . '.js', array( 'jquery' ), NEXTER_EXT_VER, true );
		}
		if ( 'nexter_welcome' === $current_page && class_exists( 'Nexter_Content_SeoRank' ) ) {
			wp_localize_script( 'nexter-ext-dashscript', 'nxtContentSeoConfig', Nexter_Content_SeoRank::get_app_config() );
		}

		/*
		 * Theme Builder also opens inside this dashboard (#/theme-builder), bundled with it, so
		 * the dashboard page gets the same config its own admin page localizes. The standalone
		 * page keeps working as before. Code Snippets needs no equivalent block here:
		 * Nexter_Builder_Code_Snippets_Render::enqueue_scripts_admin() already localizes
		 * nxt_code_snippet_data for any admin screen whose hook suffix contains "nexter",
		 * which covers this dashboard page too.
		 */
		$is_builder_page = ( isset( $_GET['page'] ) && $_GET['page'] === 'nxt_builder' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen detection.
		$is_dashboard    = ( 'nexter_welcome' === $current_page );

		if ( $is_builder_page || $is_dashboard ) {
			$tb_handle = $is_builder_page ? 'nexter-theme-builder' : 'nexter-ext-dashscript';
			if ( $is_builder_page ) {
				// This bundle's own content hash is its version, as for the dashboard: with the plugin
				// version alone a rebuilt bundle kept being served from the browser's cache.
				$tb_ver   = NEXTER_EXT_VER;
				$tb_asset = NEXTER_EXT_DIR . 'theme-builder/build/index.asset.php';
				if ( file_exists( $tb_asset ) ) {
					$tb_info = include $tb_asset;
					if ( is_array( $tb_info ) && ! empty( $tb_info['version'] ) ) {
						$tb_ver = $tb_info['version'];
					}
				}

				wp_enqueue_style( 'nexter-theme-builder', NEXTER_EXT_URL . 'theme-builder/build/index.css', array(), $tb_ver, 'all' );

				wp_enqueue_script( 'nexter-theme-builder', NEXTER_EXT_URL . 'theme-builder/build/index.js', array( 'react', 'react-dom', 'wp-dom-ready', 'wp-i18n' ), $tb_ver, true );

				wp_set_script_translations(
					'nexter-theme-builder',
					'nexter-extension',
					NEXTER_EXT_DIR . 'languages'
				);
			}

			$extension_option  = Nxt_Options::extra_ext();
			$duplicate_enabled = false;
			if ( ! empty( $extension_option ) && isset( $extension_option['wp-duplicate-post'] ) && ! empty( $extension_option['wp-duplicate-post']['switch'] ) && ! empty( $extension_option['wp-duplicate-post']['values'] ) ) {
				$duplicate_enabled = true;
			}

			$nexter_theme_builder_config = array(
				'adminUrl'          => admin_url(),
				'ajaxurl'           => admin_url( 'admin-ajax.php' ),
				'ajax_nonce'        => wp_create_nonce( 'nexter_admin_nonce' ),
				'assets'            => NEXTER_EXT_URL.'theme-builder/assets/',
				'is_pro'            => (defined( 'NXT_PRO_EXT' )) ? true : false,
				'keyActmsg'         => (defined( 'NXT_PRO_EXT' ) && class_exists( 'Nexter_Pro_Ext_Activate' )) ? Nexter_Pro_Ext_Activate::nexter_ext_pro_activate_msg() : '',
				'dashboard_url'     => admin_url( 'admin.php?page=nexter_welcome' ),
				'version'           => NEXTER_EXT_VER,
				'import_temp_nonce' => wp_create_nonce( 'nxt_ajax' ),
				'wdkPlugin'         => $wdkPlugin,
				'wdkactive'         => $wdkactive,
				'extensioninstall'  => $extensioninstall,
				'extensionactivate' => $extensionactivate,
				'duplicateEnabled'  => $duplicate_enabled,
			);

			wp_localize_script( $tb_handle, 'nexter_theme_builder_config', $nexter_theme_builder_config );

		}

		/*
		 * Content Fields runs both as its own admin page and inside this dashboard (#/content_fields),
		 * so the config goes onto whichever handle is carrying the app on this request. Gated on the
		 * switch as well as the screen: the page is unreachable when the module is off, but not
		 * unrequestable, and a direct ?page=nxt_content_types hit would still enqueue the whole app.
		 */
		$is_fields_page = ( 'nxt_content_types' === $current_page );
		if ( ( $is_fields_page || $is_dashboard ) && Nxt_Options::fields_enabled() ) {
			$cf_handle = $is_fields_page ? 'nexter-content-fields' : 'nexter-ext-dashscript';
			if ( $is_fields_page ) {
				wp_enqueue_style( 'nexter-content-fields', NEXTER_EXT_URL . 'content-fields/build/index.css', array( 'nexter-welcome-style' ), NEXTER_EXT_VER, 'all' );
				wp_enqueue_script( 'nexter-content-fields', NEXTER_EXT_URL . 'content-fields/build/index.js', array( 'jquery', 'nexter-select-js', 'react', 'react-dom', 'wp-i18n', 'wp-dom-ready', 'wp-element', 'wp-components' ), NEXTER_EXT_VER, true );
				wp_set_script_translations(
					'nexter-content-fields',
					'nexter-extension',
					NEXTER_EXT_DIR . 'languages'
				);
			}

			wp_localize_script( $cf_handle, 'nxtContentTypesConfig', self::nxt_content_fields_config() );
		}
	}

	/**
	 * Config the Content Fields app reads, built once and localized onto whichever handle carries it.
	 *
	 * @return array
	 */
	public static function nxt_content_fields_config() {
		$post_types      = get_post_types( array( 'show_ui' => true ), 'objects' );
		$taxonomies      = get_taxonomies( array( 'show_ui' => true ), 'objects' );
		$post_types_list = array();
		foreach ( $post_types as $pt_key => $pt_obj ) {
			/*
			 * Only offer post types a field group can actually appear on: publicly viewable, or
			 * carrying an admin menu entry of their own. show_ui alone is not enough — it is also
			 * true for the post types plugins register purely to back their own editor UI (ACF's
			 * acf-field-group, Pods' _pods_template, core's wp_block), which have no reachable
			 * screen. Filtering on `public` alone is the opposite trap: a Nexter CPT with "Public"
			 * off is public => false but show_in_menu => true and must keep its fields.
			 */
			if ( empty( $pt_obj->public ) && empty( $pt_obj->show_in_menu ) ) {
				continue;
			}
			$edit_cap = isset( $pt_obj->cap->edit_posts ) ? $pt_obj->cap->edit_posts : 'edit_posts';
			if ( ! current_user_can( $edit_cap ) ) {
				continue;
			}
			$post_types_list[] = array(
				'value' => $pt_key,
				'label' => $pt_obj->labels->name ? $pt_obj->labels->name : $pt_key,
			);
		}

		$taxonomies_list = array();
		foreach ( $taxonomies as $tax_key => $tax_obj ) {
			/*
			 * Mirror the capability check core makes before rendering a taxonomy submenu. Without
			 * it the picker disagrees with the menu: link_category is show_ui => true but its
			 * manage_terms cap is manage_links, hard-denied while the Link Manager is off — the
			 * selection saved and then did nothing, silently.
			 */
			$manage_cap = isset( $tax_obj->cap->manage_terms ) ? $tax_obj->cap->manage_terms : 'manage_categories';
			if ( ! current_user_can( $manage_cap ) ) {
				continue;
			}
			$taxonomies_list[] = array(
				'value' => $tax_key,
				'label' => $tax_obj->labels->name ? $tax_obj->labels->name : $tax_key,
			);
		}

		$image_sizes = array();
		foreach ( get_intermediate_image_sizes() as $size ) {
			$data   = image_get_intermediate_size( 0, $size );
			$width  = isset( $data['width'] ) ? (int) $data['width'] : 0;
			$height = isset( $data['height'] ) ? (int) $data['height'] : 0;
			$label  = $size;
			if ( $width && $height ) {
				$label .= sprintf( ' (%d × %d)', $width, $height );
			}
			$image_sizes[] = array(
				'value' => $size,
				'label' => $label,
			);
		}

		return array(
			'adminUrl'         => admin_url(),
			'ajaxurl'          => admin_url( 'admin-ajax.php' ),
			'ajax_nonce'       => wp_create_nonce( 'nexter_admin_nonce' ),
			'restUrl'          => rest_url( 'content-types/v1' ),
			'restNonce'        => wp_create_nonce( 'wp_rest' ),
			'assets'           => NEXTER_EXT_URL . 'content-fields/',
			'pluginVer'        => NEXTER_EXT_VER,
			// Used by the URL Slug fields to show a live permalink preview, so the admin can see
			// the URL a post type / taxonomy will actually produce before saving.
			'homeUrl'          => untrailingslashit( home_url() ),
			'permalinkFront'   => isset( $GLOBALS['wp_rewrite'] ) ? (string) $GLOBALS['wp_rewrite']->front : '/',
			'prettyPermalinks' => '' !== (string) get_option( 'permalink_structure' ),
			'postTypesList'    => $post_types_list,
			'taxonomiesList'   => $taxonomies_list,
			'userRolesList'    => array_values(
				array_map(
					static function ( $slug, $label ) {
						return array(
							'value' => (string) $slug,
							'label' => (string) $label,
						);
					},
					array_keys( wp_roles()->get_names() ),
					array_values( wp_roles()->get_names() )
				)
			),
			'imageSizes'       => $image_sizes,
			'isPro'            => defined( 'NXT_PRO_EXT' ),
			'whiteLabel'       => function_exists( 'nxt_ct_white_label' ) ? nxt_ct_white_label() : array( 'brand' => '', 'hide_ads' => false ),
		);
	}

	public function nexter_replace_url_tables_and_size(){
		$cache_key     = is_multisite()
			? 'nexter_replace_url_tables_' . absint( get_current_blog_id() )
			: 'nexter_replace_url_tables_single';
		$cached_tables = get_transient( $cache_key );
		if ( is_array( $cached_tables ) ) {
			return $cached_tables;
		}

		global $wpdb;
		$tables = '';
		if ( function_exists( 'is_multisite' ) && is_multisite() ) {
			if ( is_main_site() ) {
				$tables = $wpdb->get_col( 'SHOW TABLES' );
			} else {
				$blog_id = get_current_blog_id();
				$tables  = $wpdb->get_col( 'SHOW TABLES LIKE "'.$wpdb->base_prefix.absint( $blog_id ).'\_%"' );
			}
		} else {
			$tables = $wpdb->get_col( 'SHOW TABLES' );
		}

		// $sizes   = array();
		$sizes    = [];
		$tablesNN = $wpdb->get_results( 'SHOW TABLE STATUS', ARRAY_A );
		if ( is_array( $tablesNN ) && ! empty( $tablesNN ) ) {
			foreach ( $tablesNN as $table ) {
				$size = round( $table['Data_length'] / 1024 / 1024, 2 );
				// Add a translators' comment explaining the placeholder
				// translators: %s is the size of the table in megabytes
				$sizes[ $table['Name'] ] = sprintf( __( '(%s MB)', 'nexter-extension' ), $size );
			}
		}

		$table_and_sizes = [];
		foreach ( $tables as $tab ) {
			$table_size              = isset( $sizes[ $tab ] ) ? $sizes[ $tab ] : '';
			$table_and_sizes[ $tab ] = esc_attr( $tab )." ".esc_attr( $table_size );
		}

		// Cache table metadata briefly to avoid repeated expensive SHOW queries.
		set_transient( $cache_key, $table_and_sizes, 5 * MINUTE_IN_SECONDS );
		return $table_and_sizes;
	}

	public function nexter_ext_get_post_type_list(){
		$args       = array(
			'public'  => true,
			'show_ui' => true
		);
		$post_types = get_post_types( $args, 'objects' );

		$options = array();
		foreach ( $post_types  as $post_type ) {

			$exclude = array( 'elementor_library' );
			if ( TRUE === in_array( $post_type->name, $exclude ) ) {
				continue;
			}

			if ( $post_type->name != 'nxt_builder' ) {
				$options[ $post_type->name ] = $post_type->label;
			}
		}
		return $options;
	}
		/*
		 * Taxonomy Listout
		 * */
	public function nexter_get_taxonomy_list(){
		$post_types = $this->nexter_ext_get_post_type_list();
		$taxonomies = array();
		if ( is_array( $post_types ) ) {
			foreach ( $post_types as $post_type_slug => $post_type_label ) {

				$post_type_taxonomies = get_object_taxonomies( $post_type_slug );


				// Get the hierarchical taxonomies for the post type
				foreach ( $post_type_taxonomies as $key => $taxonomy_name ) {
					$taxonomy_info = get_taxonomy( $taxonomy_name );

					if ( empty( $taxonomy_info->show_in_menu ) || $taxonomy_info->show_in_menu !== TRUE ) {
						unset( $post_type_taxonomies[ $key ] );
					} else {
						$taxonomies[ $post_type_slug ][ $taxonomy_name ] = $taxonomy_info->label;
					}
				}
			}
		}

		return $taxonomies;
	}

	public function nexter_ext_merge_chunk_translations( $translations, $file, $handle, $domain ) {
		if ( 'nexter-ext-dashscript' !== $handle || 'nexter-extension' !== $domain ) {
			return $translations;
		}
		static $merged = null;
		static $busy   = false;
		// load_script_translations() below re-fires this filter; let those inner calls read their file normally.
		if ( $busy ) {
			return $translations;
		}
		if ( null !== $merged ) {
			return $merged;
		}
		$busy = true;

		$locale   = determine_locale();
		$dirs     = array( NEXTER_EXT_DIR . 'languages/', WP_LANG_DIR . '/plugins/', WP_LANG_DIR . '/loco/plugins/' );
		$chunks   = glob( NEXTER_EXT_DIR . 'dashboard/build/*.js' );
		$messages = array();
		$header   = null;

		foreach ( (array) $chunks as $chunk ) {
			$md5 = md5( 'dashboard/build/' . basename( $chunk ) );
			foreach ( $dirs as $dir ) {
				// WP's own loader runs load_script_translation_file, so Loco Translate and custom locations are honoured.
				$json = load_script_translations( $dir . $domain . '-' . $locale . '-' . $md5 . '.json', $handle, $domain );
				if ( ! $json ) {
					continue;
				}
				$data = json_decode( $json, true );
				if ( empty( $data['locale_data'] ) || ! is_array( $data['locale_data'] ) ) {
					continue;
				}
				$set = reset( $data['locale_data'] );
				if ( null === $header && isset( $set[''] ) ) {
					$header = $set[''];
				}
				$messages = array_merge( $set, $messages );
				break;
			}
		}
		$busy = false;

		if ( empty( $messages ) ) {
			$merged = $translations;
			return $merged;
		}
		$messages[''] = $header ? $header : array( 'domain' => 'messages' );
		$merged       = wp_json_encode(
			array(
				'domain'      => 'messages',
				'locale_data' => array( 'messages' => $messages ),
			)
		);
		return $merged;
	}

	public function nexter_ext_get_users_roles(){
		global $wp_roles;

		if ( ! isset( $wp_roles ) ) {
			$wp_roles = new WP_Roles();
		}

		$roles      = $wp_roles->roles;
		$role_names = array_map(
			function($role) {
				return translate_user_role( $role['name'] );
			},
			$roles
		);

		return $role_names;
	}
}
