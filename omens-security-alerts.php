<?php
/**
 * Plugin Name: Omens: Security Alerts
 * Description: Emails Omens when an administrator account is created or deleted, or when any user's role changes. It changes nothing on the site.
 * Version: 1.0.0
 * Author: Omens
 * Author URI: https://omens.agency/
 * License: GPL-2.0-or-later
 *
 * The recipient defaults to web@omens.agency. Define OMENS_SECURITY_ALERTS_EMAIL
 * in wp-config.php to send somewhere else, or set it to '' to turn the alerts off.
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Omens_Security_Alerts' ) ) {

	final class Omens_Security_Alerts {

		/** Roles seen before a capabilities update, keyed by user ID. */
		private static $before = array();

		/** Changes collected during this request, keyed by user ID. */
		private static $changes = array();

		/** Administrators about to be deleted, keyed by user ID. */
		private static $deleted = array();

		public static function boot() {
			add_action( 'update_user_meta', array( __CLASS__, 'remember_roles' ), 10, 3 );
			add_action( 'updated_user_meta', array( __CLASS__, 'compare_roles' ), 10, 3 );
			add_action( 'added_user_meta', array( __CLASS__, 'compare_roles' ), 10, 3 );
			add_action( 'delete_user', array( __CLASS__, 'note_deleted_admin' ), 10, 1 );
			add_action( 'wpmu_delete_user', array( __CLASS__, 'note_deleted_admin' ), 10, 1 );
			add_action( 'granted_super_admin', array( __CLASS__, 'note_super_admin' ), 10, 1 );
			add_action( 'shutdown', array( __CLASS__, 'send' ) );
		}

		private static function recipient() {
			if ( defined( 'OMENS_SECURITY_ALERTS_EMAIL' ) ) {
				return (string) OMENS_SECURITY_ALERTS_EMAIL;
			}
			return 'web@omens.agency';
		}

		private static function is_caps_key( $meta_key ) {
			global $wpdb;
			return $meta_key === $wpdb->get_blog_prefix() . 'capabilities';
		}

		/** Role slugs held in a capabilities array (real roles only, not single capabilities). */
		private static function roles_from_caps( $caps ) {
			$caps = maybe_unserialize( $caps );
			if ( ! is_array( $caps ) ) {
				return array();
			}
			$known = function_exists( 'wp_roles' ) ? array_keys( wp_roles()->roles ) : array();
			$roles = array_keys( array_filter( $caps ) );
			if ( $known ) {
				$roles = array_values( array_intersect( $roles, $known ) );
			}
			sort( $roles );
			return $roles;
		}

		public static function remember_roles( $meta_id, $user_id, $meta_key ) {
			if ( ! self::is_caps_key( $meta_key ) || isset( self::$before[ $user_id ] ) ) {
				return;
			}
			self::$before[ $user_id ] = self::roles_from_caps( get_metadata_raw( 'user', $user_id, $meta_key, true ) );
		}

		public static function compare_roles( $meta_id, $user_id, $meta_key ) {
			if ( ! self::is_caps_key( $meta_key ) ) {
				return;
			}
			$before = isset( self::$before[ $user_id ] ) ? self::$before[ $user_id ] : array();
			$after  = self::roles_from_caps( get_metadata_raw( 'user', $user_id, $meta_key, true ) );

			if ( isset( self::$changes[ $user_id ] ) ) {
				$before = self::$changes[ $user_id ]['before'];
			}
			self::$changes[ $user_id ] = array(
				'before' => $before,
				'after'  => $after,
			);
		}

		public static function note_deleted_admin( $user_id ) {
			$user = get_userdata( $user_id );
			if ( $user && ( in_array( 'administrator', (array) $user->roles, true ) || is_super_admin( $user_id ) ) ) {
				self::$deleted[ $user_id ] = $user->user_login . ' (' . $user->user_email . ')';
			}
		}

		public static function note_super_admin( $user_id ) {
			self::$changes[ 'super-' . $user_id ] = array(
				'before'      => array(),
				'after'       => array( 'super admin' ),
				'super_admin' => (int) $user_id,
			);
		}

		private static function describe_user( $user_id ) {
			$user = get_userdata( $user_id );
			if ( ! $user ) {
				return 'user #' . (int) $user_id;
			}
			return $user->user_login . ' (' . $user->user_email . ')';
		}

		private static function role_list( $roles ) {
			return $roles ? implode( ', ', $roles ) : 'no role';
		}

		private static function actor() {
			if ( defined( 'WP_CLI' ) && WP_CLI ) {
				return 'WP-CLI';
			}
			$current = wp_get_current_user();
			if ( $current && $current->exists() ) {
				return $current->user_login . ' (' . $current->user_email . ')';
			}
			return 'not logged in';
		}

		public static function send() {
			$to = self::recipient();
			if ( '' === $to ) {
				return;
			}

			$lines = array();
			foreach ( self::$changes as $key => $change ) {
				if ( isset( $change['super_admin'] ) ) {
					$lines[] = 'Granted super admin: ' . self::describe_user( $change['super_admin'] );
					continue;
				}
				if ( $change['before'] === $change['after'] ) {
					continue;
				}
				$who = self::describe_user( $key );
				if ( ! $change['before'] && in_array( 'administrator', $change['after'], true ) ) {
					$lines[] = 'New administrator: ' . $who;
				} elseif ( ! $change['before'] ) {
					$lines[] = 'New user: ' . $who . ' as ' . self::role_list( $change['after'] );
				} else {
					$lines[] = 'Role changed: ' . $who . ' from ' . self::role_list( $change['before'] ) . ' to ' . self::role_list( $change['after'] );
				}
			}
			foreach ( self::$deleted as $who ) {
				$lines[] = 'Administrator deleted: ' . $who;
			}

			if ( ! $lines ) {
				return;
			}

			$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
			$ip   = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'n/a';

			$body   = $lines;
			$body[] = '';
			$body[] = 'Site: ' . home_url( '/' );
			$body[] = 'Done by: ' . self::actor();
			$body[] = 'IP address: ' . $ip;
			$body[] = 'Time (UTC): ' . gmdate( 'Y-m-d H:i:s' );
			$body[] = '';
			$body[] = 'If you did not expect this, check the site\'s users now.';

			$subject = sprintf( '[%s] Security alert: %s', $site, count( $lines ) > 1 ? count( $lines ) . ' account changes' : strtok( $lines[0], ':' ) );

			self::$changes = array();
			self::$deleted = array();

			wp_mail( $to, $subject, implode( "\n", $body ) );
		}
	}

	Omens_Security_Alerts::boot();
}
