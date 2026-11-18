<?php 
/*
 * View Admin Role Switch
 * @since 4.3.0
 */
defined( 'ABSPATH' ) or die();

class Nexter_Ext_View_Admin_Role_Switch {
	
	/**
	 * Constructor
	 */
	public function __construct() {
		// The way back stays registered when the toggle is off, so a lowered account is never stranded.
		if ( $this->is_enabled() ) {
			add_action( 'admin_bar_menu', [$this, 'view_admin_as_admin_bar_menu'], 8 );
		}
		add_action( 'init', [$this, 'role_switcher_to_view_admin_as'] );
		add_action( 'profile_update', [$this, 'maybe_prevent_switchback_to_administrator'], 20 );
		// WP_User::set_role() (bulk role change, REST, the single-edit screen) never fires
		// profile_update, so a demotion through it left the stale original-role meta in place.
		add_action( 'set_user_role', [$this, 'maybe_prevent_switchback_to_administrator'], 20, 1 );
		// Another admin setting the role (even to the role already held) always drops the way back.
		add_action( 'edit_user_profile_update', [$this, 'clear_on_admin_role_edit'], 5 );
		add_action( 'load-users.php', [$this, 'clear_on_bulk_role_change'] );
		add_action( 'rest_after_insert_user', [$this, 'clear_on_rest_role_change'], 10, 3 );
		add_action( 'admin_footer', [$this, 'add_floating_reset_button'] );
		add_action( 'wp_footer', [$this, 'add_floating_reset_button'] );
	}

	private function is_enabled() {
		$opts = Nxt_Options::extra_ext() ?: [];
		return ! empty( $opts['view-admin-role']['switch'] );
	}

	/**
	 * Roles recorded before the switch; the only source of truth for switching back.
	 */
	private function get_original_roles( $user_id ) {
		$original = (array) get_user_meta( $user_id, 'nxtext_view_admin_original_role', true );
		return array_values( array_filter( $original, function ( $r ) {
			return is_string( $r ) && wp_roles()->is_role( $r );
		} ) );
	}

	/**
	 * Put a switched account back on its recorded roles and drop it from the whitelist.
	 */
	private function restore_original_roles( $user ) {
		$original = $this->get_original_roles( $user->ID );
		if ( empty( $original ) ) {
			return false;
		}

		foreach ( $user->roles as $r ) {
			$user->remove_role( $r );
		}
		foreach ( $original as $r ) {
			$user->add_role( $r );
		}

		update_user_meta( $user->ID, 'nxtext_viewing_admin_switch', 'administrator' );
		delete_user_meta( $user->ID, 'nxtext_view_admin_original_role' );

		$opts    = Nxt_Options::extra_ext() ?: [];
		$allowed = $opts['view-admin-role']['view_as_users'] ?? [];
		if ( in_array( $user->user_login, $allowed, true ) ) {
			$opts['view-admin-role']['view_as_users'] = array_values( array_diff( $allowed, [ $user->user_login ] ) );
			update_option( 'nexter_extra_ext_options', $opts, true );
		}

		return true;
	}

	public function view_admin_as_admin_bar_menu( $admin_bar ) {
		$opts      = Nxt_Options::extra_ext() ?: [];
		$whitelist = isset( $opts['view-admin-role']['view_as_users'] ) ? $opts['view-admin-role']['view_as_users'] : array();
		
		$user     = wp_get_current_user();
		$roles    = array_values( $user->roles ); // Current user roles
		$username = $user->user_login;

		// Get/set current viewed role
		$view_role = get_user_meta( $user->ID, 'nxtext_viewing_admin_switch', true );
		if ( empty( $view_role ) ) {
			$view_role = 'administrator';
			update_user_meta( $user->ID, 'nxtext_viewing_admin_switch', $view_role );
		}

		// Get translated role name
		$wp_roles  = wp_roles()->roles;
		$role_name = isset( $wp_roles[ $view_role ] ) ? $wp_roles[ $view_role ]['name'] : $view_role;
		$label     = ucfirst( $role_name );

		// Add main admin bar menu item
		$can_switch = in_array( $username, $whitelist ) || ! empty( $this->get_original_roles( $user->ID ) );
		$is_admin   = in_array( 'administrator', $roles );

		if ( $view_role === 'administrator' && $is_admin ) {
			$admin_bar->add_menu(
				array(
				'id'     => 'nxt-ext-role-switch',
				'parent' => 'top-secondary',
				'title'  => 'View as <span style="font-size:0.8125em;">&#9660;</span>',
				'href'   => '#',
				'meta'   => array(
					'title' => __( 'View admin as one of the roles below.','nexter-extension' )
				 ),
				) 
			);
		} elseif ( $can_switch ) {
			$admin_bar->add_menu(
				array(
				'id'     => 'nxt-ext-role-switch',
				'parent' => 'top-secondary',
				'title'  => 'Viewing as ' . $label . ' <span style="font-size:0.8125em;">&#9660;</span>',
				'href'   => '#',
				) 
			);
		}

		// Add submenu items
		$switch_roles = $this->get_roles_to_switch_to();
		$i            = 1;

		foreach ( $switch_roles as $role_key => $data ) {
			$menu_id = ( $view_role === 'administrator' ) ? "role{$i}_{$role_key}" : "role_{$role_key}";
			$title   = ( $view_role === 'administrator' )
				? $data['role_name']
				: __( 'Switch back to ','nexter-extension' ) . $data['role_name'];

			if (
				( $view_role === 'administrator' && $is_admin ) ||
				( $view_role !== 'administrator' && $can_switch )
			) {
				$admin_bar->add_menu(
					array(
					'id'     => $menu_id,
					'parent' => 'nxt-ext-role-switch',
					'title'  => $title,
					'href'   => esc_url( $data['nonce_url'] ),
					) 
				);
			}

			$i++;
		}
	}

	/**
	 * Get available roles to switch to.
	 *
	 * @since 1.8.0
	 */
	private function get_roles_to_switch_to() {
		$user     = wp_get_current_user();
		$user_ids = $user->roles;
		$roles    = wp_roles()->roles;

		$view_as = get_user_meta( $user->ID, 'nxtext_viewing_admin_switch', true );
		$switch  = [];

		if ( $view_as === 'administrator' ) {
			foreach ( $roles as $slug => $info ) {
				if ( ! in_array( $slug, $user_ids ) ) {
					$switch[ $slug ] = [
						'role_name' => $info['name'],
						'nonce_url' => wp_nonce_url(
							add_query_arg(
								[
								'action' => 'switch_role_to',
								'role'   => $slug,
								]
							),
							'nxtext_view_admin_' . $slug,
							'nonce'
						)
					];
				}
			}
		} else {
			$switch['administrator'] = [
				'role_name' => __( 'Administrator','nexter-extension' ),
				'nonce_url' => wp_nonce_url(
					add_query_arg(
						[
						'action' => 'switch_back_to_administrator',
						'role'   => 'administrator',
						]
					),
					'nxtext_view_admin_administrator',
					'nonce'
				)
			];
		}

		return $switch;
	}

	/**
	 * Switch user role for admin/site view.
	 *
	 * @since 1.8.0
	 */
	public function role_switcher_to_view_admin_as() {

		$user    = wp_get_current_user();
		$roles   = $user->roles;
		$uname   = $user->user_login;
		$opts    = Nxt_Options::extra_ext() ?: [];
		$allowed = $opts['view-admin-role']['view_as_users'] ?? [];

		// Security: Handle role switch with proper validation
		if ( isset( $_REQUEST['action'], $_REQUEST['role'], $_REQUEST['nonce'] ) ) {
			$action = sanitize_text_field( wp_unslash( $_REQUEST['action'] ) );
			$role   = sanitize_key( wp_unslash( $_REQUEST['role'] ) );
			$nonce  = sanitize_text_field( wp_unslash( $_REQUEST['nonce'] ) );
			
			// Granting a role is an administrator action; a nonce proves intent, not authority.
			// Checked per-branch below because switch-back deliberately runs while lowered.

			// --- Switch to role ---
			if ( $action === 'switch_role_to' ) {
				if ( ! $this->is_enabled() || ! current_user_can( 'manage_options' ) ) {
					return;
				}

				$valid_roles = array_keys( wp_roles()->roles );

				if ( ! wp_verify_nonce( $nonce, 'nxtext_view_admin_' . $role ) || ! in_array( $role, $valid_roles ) ) {
					return;
				}

				$original = get_user_meta( $user->ID, 'nxtext_view_admin_original_role', true );

				if ( empty( $original ) ) {
					update_user_meta( $user->ID, 'nxtext_view_admin_original_role', $roles );
				}

				if ( ! in_array( $uname, $allowed ) ) {
					$allowed[] = $uname;
				}

				$opts['view-admin-role']['view_as_users'] = $allowed;
				update_option( 'nexter_extra_ext_options', $opts, true );

				foreach ( $roles as $r ) {
					$user->remove_role( $r );
				}

				$user->add_role( $role );
				update_user_meta( $user->ID, 'nxtext_viewing_admin_switch', $role );

				wp_safe_redirect( admin_url() );
				exit;
			}

			// --- Switch back to Administrator ---
			if ( $action === 'switch_back_to_administrator' ) {
				if ( ! wp_verify_nonce( $nonce, 'nxtext_view_admin_administrator' ) || $role !== 'administrator' ) {
					return;
				}

				// Only an account this feature actually switched may switch back.
				if ( ! $this->restore_original_roles( $user ) ) {
					return;
				}

				wp_safe_redirect( admin_url() );
				exit;
			}       
		} elseif ( isset( $_REQUEST['reset-view'] ) ) {

			if ( ! is_user_logged_in() ) {
				return;
			}

			$reset_user = sanitize_user( wp_unslash( $_REQUEST['reset-view'] ) );
			$reset_obj  = get_user_by( 'login', $reset_user );
			if ( ! $reset_obj ) {
				return;
			}

			// Own view: restoring the caller's own recorded roles grants nothing new, so older
			// nonce-less links keep working. Anyone else needs a nonce and promote_users.
			if ( $reset_obj->ID !== $user->ID ) {
				$reset_nonce = isset( $_REQUEST['nonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['nonce'] ) ) : '';
				if ( ! current_user_can( 'promote_users' )
					|| ! wp_verify_nonce( $reset_nonce, 'nxtext_view_admin_reset_' . $reset_user ) ) {
					return;
				}
			}

			if ( $this->restore_original_roles( $reset_obj ) ) {
				wp_safe_redirect( admin_url() );
				exit;
			}
		}
	}

	/**
	 * Prevent a user from switching back to the Administrator role
	 * after their role is changed manually in the profile edit screen.
	 *
	 * This prevents a privilege escalation vulnerability (disclosed by Pathstack).
	 *
	 * @since 7.6.3
	 */
	public function maybe_prevent_switchback_to_administrator( $user_id ) {

		// Not a switched account: nothing to protect.
		if ( empty( $this->get_original_roles( $user_id ) ) ) {
			return;
		}

		$view_role = get_user_meta( $user_id, 'nxtext_viewing_admin_switch', true );

		// Only proceed if user is NOT currently viewing as administrator
		if ( $view_role !== 'administrator' ) {

			$user = get_user_by( 'id', $user_id );
			if ( ! $user ) {
				return; // invalid user
			}

			// Unrelated saves (WooCommerce, other plugins) leave the switched role in place; only a manual role change drops the way back.
			if ( array_values( $user->roles ) === array( $view_role ) ) {
				return;
			}

			$this->clear_switch_state( $user_id );
		}
	}

	/**
	 * Drop the recorded original roles and the whitelist entry, so the account cannot switch back.
	 */
	private function clear_switch_state( $user_id ) {
		if ( empty( $this->get_original_roles( $user_id ) ) ) {
			return;
		}
		$user = get_user_by( 'id', $user_id );
		if ( $user ) {
			$opts    = Nxt_Options::extra_ext() ?: [];
			$allowed = $opts['view-admin-role']['view_as_users'] ?? [];
			if ( in_array( $user->user_login, $allowed, true ) ) {
				$opts['view-admin-role']['view_as_users'] = array_values( array_diff( $allowed, [ $user->user_login ] ) );
				update_option( 'nexter_extra_ext_options', $opts, true );
			}
		}
		delete_user_meta( $user_id, 'nxtext_viewing_admin_switch' );
		delete_user_meta( $user_id, 'nxtext_view_admin_original_role' );
	}

	/**
	 * Single-user edit screen: an admin saving another user's role.
	 */
	public function clear_on_admin_role_edit( $user_id ) {
		if ( (int) $user_id === get_current_user_id() || ! isset( $_POST['role'] ) || ! current_user_can( 'promote_user', $user_id ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- core verified update-user_{id} before this hook.
			return;
		}
		$this->clear_switch_state( $user_id );
	}

	/**
	 * Users list "Change role to" bulk action; core skips every hook when the role is unchanged.
	 */
	public function clear_on_bulk_role_change() {
		$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '';
		if ( 'promote' !== $action && empty( $_REQUEST['changeit'] ) ) {
			return;
		}
		$nonce = isset( $_REQUEST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) ) : '';
		if ( empty( $_REQUEST['users'] ) || ! current_user_can( 'promote_users' ) || ! wp_verify_nonce( $nonce, 'bulk-users' ) ) {
			return;
		}
		foreach ( array_map( 'intval', (array) wp_unslash( $_REQUEST['users'] ) ) as $user_id ) {
			if ( $user_id && $user_id !== get_current_user_id() && current_user_can( 'promote_user', $user_id ) ) {
				$this->clear_switch_state( $user_id );
			}
		}
	}

	/**
	 * REST user update that sets roles.
	 */
	public function clear_on_rest_role_change( $user, $request, $creating ) {
		if ( $creating || ! isset( $request['roles'] ) || (int) $user->ID === get_current_user_id() ) {
			return;
		}
		$this->clear_switch_state( $user->ID );
	}

	/**
	 * Display a floating button for non-admin users to switch back to Administrator.
	 *
	 * @since 6.1.3
	 */
	public function add_floating_reset_button() {
		$user = wp_get_current_user();

		// Show whenever this account is lowered, on the front end too: WooCommerce blocks wp-admin for customers.
		if ( ! $user->exists() || empty( $this->get_original_roles( $user->ID ) ) ) {
			return;
		}

		$uname     = $user->user_login;
		$reset_url = add_query_arg(
			array(
				'reset-view' => rawurlencode( $uname ),
				'nonce'      => wp_create_nonce( 'nxtext_view_admin_reset_' . $uname ),
			),
			home_url()
		);
		?>
		<div id="nxt-role-view-reset" style="position:fixed;bottom:20px;right:20px;z-index:99999;">
			<a href="<?php echo esc_url( $reset_url ); ?>" class="button button-primary">
				<?php echo esc_html( __( 'Switch back to Administrator', 'nexter-extension' ) ); ?>
			</a>
		</div>
		<?php
	}


}

 new Nexter_Ext_View_Admin_Role_Switch();
