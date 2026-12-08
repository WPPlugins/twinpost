<?php
/**
 * Plugin settings.
 *
 * @package Twinpost
 */

namespace Twinpost;

defined( 'ABSPATH' ) || exit;

/**
 * Reads, validates and describes the plugin settings.
 */
final class Settings {
	const OPTION = 'twinpost_settings';

	/**
	 * Post types that can be enabled for duplication.
	 *
	 * @return \WP_Post_Type[]
	 */
	public function types() {
		return array_diff_key(
			get_post_types( array( 'show_ui' => true ), 'objects' ),
			array_flip( array( 'attachment', 'wp_template', 'wp_template_part', 'wp_navigation', 'wp_font_family', 'wp_font_face', 'wp_global_styles' ) )
		);
	}

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public function defaults() {
		return array(
			'types'     => array( 'post', 'page' ),
			'roles'     => array( 'administrator', 'editor' ),
			'status'    => 'draft',
			'prefix'    => '',
			'suffix'    => ' (Copy)',
			'author'    => 'current',
			'date'      => 'current',
			'redirect'  => 'list',
			'skip_meta' => '',
		);
	}

	/**
	 * Saved settings merged with defaults.
	 *
	 * @return array
	 */
	public function get() {
		$saved = get_option( self::OPTION, array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), $this->defaults() );
	}

	/**
	 * Statuses a copy can be created with.
	 *
	 * @return array
	 */
	public function statuses() {
		return array(
			'draft'   => __( 'Draft', 'twinpost' ),
			'pending' => __( 'Pending review', 'twinpost' ),
			'private' => __( 'Private', 'twinpost' ),
			'publish' => __( 'Published', 'twinpost' ),
		);
	}

	/**
	 * Meta keys that are never copied: editor locks, revision bookkeeping and
	 * page-builder caches that must be regenerated for the new post.
	 *
	 * @return string[]
	 */
	public function protected_meta() {
		return array(
			'_edit_lock',
			'_edit_last',
			'_wp_old_slug',
			'_wp_old_date',
			'_wp_trash_meta_status',
			'_wp_trash_meta_time',
			'_wp_desired_post_slug',
			'_elementor_css',
			'_elementor_page_assets',
			'_elementor_element_cache',
			'_elementor_screenshot',
		);
	}

	/**
	 * Validates the full settings array.
	 *
	 * WordPress may run this twice on the first save (update_option, then
	 * add_option), so it must accept its own output unchanged.
	 *
	 * @param mixed $input Submitted settings.
	 * @return array
	 */
	public function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();
		$clean = array();

		$lists = array(
			'types' => array_keys( $this->types() ),
			'roles' => array_keys( wp_roles()->roles ),
		);
		foreach ( $lists as $key => $allowed ) {
			$values        = isset( $input[ $key ] ) ? array_filter( (array) $input[ $key ], 'is_string' ) : array();
			$clean[ $key ] = array_values( array_intersect( array_map( 'sanitize_key', $values ), $allowed ) );
		}

		$status          = isset( $input['status'] ) && is_string( $input['status'] ) ? sanitize_key( $input['status'] ) : '';
		$clean['status'] = isset( $this->statuses()[ $status ] ) ? $status : 'draft';

		foreach ( array( 'prefix', 'suffix' ) as $key ) {
			$value = isset( $input[ $key ] ) && is_string( $input[ $key ] ) ? $input[ $key ] : '';
			// Keep one leading/trailing space so "Copy of " and " (Copy)" work.
			$clean[ $key ] = ( ' ' === substr( $value, 0, 1 ) ? ' ' : '' )
				. sanitize_text_field( $value )
				. ( ' ' === substr( $value, -1 ) && '' !== trim( $value ) ? ' ' : '' );
		}

		$clean['author']    = 'original' === ( $input['author'] ?? '' ) ? 'original' : 'current';
		$clean['date']      = 'original' === ( $input['date'] ?? '' ) ? 'original' : 'current';
		$clean['redirect']  = 'edit' === ( $input['redirect'] ?? '' ) ? 'edit' : 'list';
		$clean['skip_meta'] = isset( $input['skip_meta'] ) && is_string( $input['skip_meta'] ) ? sanitize_textarea_field( $input['skip_meta'] ) : '';

		return $clean;
	}
}
