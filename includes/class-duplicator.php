<?php
/**
 * Creates copies of posts.
 *
 * @package Twinpost
 */

namespace Twinpost;

defined( 'ABSPATH' ) || exit;

/**
 * Permission checks and the copy routine.
 */
final class Duplicator {
	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Settings.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Settings instance.
	 *
	 * @return Settings
	 */
	public function settings() {
		return $this->settings;
	}

	/**
	 * Whether the current user's role may duplicate at all.
	 *
	 * @return bool
	 */
	public function can_use() {
		return (bool) array_intersect( wp_get_current_user()->roles, $this->settings->get()['roles'] )
			|| ( is_multisite() && is_super_admin() );
	}

	/**
	 * Whether the current user may duplicate this post.
	 *
	 * @param mixed $post Post.
	 * @return bool
	 */
	public function can_copy( $post ) {
		if ( ! $post instanceof \WP_Post || ! $this->can_use() || in_array( $post->post_status, array( 'auto-draft', 'trash', 'inherit' ), true ) ) {
			return false;
		}

		$type = $this->settings->types()[ $post->post_type ] ?? null;
		return $type && in_array( $post->post_type, $this->settings->get()['types'], true )
			&& current_user_can( 'edit_post', $post->ID )
			&& current_user_can( $type->cap->create_posts );
	}

	/**
	 * Default title for a copy.
	 *
	 * @param \WP_Post $post Source post.
	 * @return string
	 */
	public function title( $post ) {
		$settings = $this->settings->get();
		return $settings['prefix'] . $post->post_title . $settings['suffix'];
	}

	/**
	 * Creates one copy of a post.
	 *
	 * @param mixed $source  Source post.
	 * @param array $options Optional overrides: title, status, meta, media, terms.
	 * @return int|\WP_Error New post ID or error.
	 */
	public function copy( $source, array $options = array() ) {
		if ( ! $this->can_copy( $source ) ) {
			return new \WP_Error( 'forbidden', __( 'You cannot duplicate this item.', 'twinpost' ) );
		}

		$settings = $this->settings->get();
		$type     = get_post_type_object( $source->post_type );
		$status   = $options['status'] ?? $settings['status'];
		$status   = isset( $this->settings->statuses()[ $status ] ) ? $status : 'draft';

		if ( in_array( $status, array( 'publish', 'private' ), true ) && ! current_user_can( $type->cap->publish_posts ) ) {
			if ( isset( $options['status'] ) ) {
				return new \WP_Error( 'publish_forbidden', __( 'You cannot use that post status.', 'twinpost' ) );
			}
			$status = 'draft';
		}

		$taxonomy_terms = array();
		$taxonomies     = ( $options['terms'] ?? true ) ? get_object_taxonomies( $source->post_type, 'objects' ) : array();
		foreach ( $taxonomies as $taxonomy ) {
			$terms = wp_get_object_terms( $source->ID, $taxonomy->name, array( 'fields' => 'ids' ) );
			if ( is_wp_error( $terms ) ) {
				return $terms;
			}
			if ( $terms && ! current_user_can( $taxonomy->cap->assign_terms ) ) {
				return new \WP_Error( 'terms_forbidden', __( 'You cannot assign one or more source taxonomies.', 'twinpost' ) );
			}
			$taxonomy_terms[ $taxonomy->name ] = array_map( 'intval', $terms );
		}

		$title  = $options['title'] ?? $this->title( $source );
		$author = get_current_user_id();
		if ( 'original' === $settings['author'] && current_user_can( $type->cap->edit_others_posts ) ) {
			$author = (int) $source->post_author;
		}

		$slug = sanitize_title( $title );
		if ( '' === $slug ) {
			$slug = $source->post_type . '-copy';
		}

		$data = array(
			'post_type'      => $source->post_type,
			'post_status'    => 'draft',
			'post_title'     => $title,
			'post_name'      => wp_unique_post_slug( $slug, 0, 'publish', $source->post_type, $source->post_parent ),
			'post_content'   => $source->post_content,
			'post_excerpt'   => $source->post_excerpt,
			'post_author'    => $author,
			'post_parent'    => $source->post_parent,
			'menu_order'     => $source->menu_order,
			'comment_status' => $source->comment_status,
			'ping_status'    => $source->ping_status,
			'post_password'  => $source->post_password,
		);
		if ( 'original' === $settings['date'] && '0000-00-00 00:00:00' !== $source->post_date ) {
			$data['post_date'] = $source->post_date;
		}

		/**
		 * Filters the data used to insert the copy. The copy is always inserted
		 * as a draft and moved to its final status after meta and terms.
		 *
		 * @param array    $data   Arguments for wp_insert_post().
		 * @param \WP_Post $source Source post.
		 */
		$data = (array) apply_filters( 'twinpost_post_data', $data, $source );

		$id = wp_insert_post( wp_slash( $data ), true );
		if ( is_wp_error( $id ) || ! $id ) {
			return new \WP_Error( 'insert_failed', __( 'WordPress could not create the copy.', 'twinpost' ) );
		}

		/**
		 * Filters the meta keys that are not copied.
		 *
		 * @param string[] $excluded Exact meta keys.
		 * @param \WP_Post $source   Source post.
		 */
		$excluded = (array) apply_filters(
			'twinpost_excluded_meta',
			array_merge(
				$this->settings->protected_meta(),
				array_filter( array_map( 'trim', preg_split( '/[\r\n,]+/', $settings['skip_meta'] ) ) )
			),
			$source
		);

		foreach ( get_post_meta( $source->ID ) as $key => $values ) {
			$is_media = '_thumbnail_id' === $key;
			if ( in_array( $key, $excluded, true ) || ( $is_media && false === ( $options['media'] ?? true ) )
				|| ( ! $is_media && false === ( $options['meta'] ?? true ) ) ) {
				continue;
			}

			delete_post_meta( $id, $key );
			foreach ( $values as $value ) {
				$value = map_deep( maybe_unserialize( $value ), 'wp_slash' );
				if ( ! add_post_meta( $id, wp_slash( $key ), $value ) ) {
					return $this->fail_copy( $id );
				}
			}
		}

		foreach ( $taxonomy_terms as $taxonomy => $terms ) {
			if ( is_wp_error( wp_set_object_terms( $id, $terms, $taxonomy ) ) ) {
				return $this->fail_copy( $id );
			}
		}

		if ( 'draft' !== $status ) {
			$update = array(
				'ID'            => $id,
				'post_status'   => $status,
				'post_date'     => $data['post_date'] ?? current_time( 'mysql' ),
				'post_date_gmt' => '',
			);
			if ( is_wp_error( wp_update_post( wp_slash( $update ), true ) ) ) {
				return $this->fail_copy( $id );
			}
		}

		/**
		 * Fires after a copy has been fully created.
		 *
		 * @param int      $id     New post ID.
		 * @param \WP_Post $source Source post.
		 * @param array    $options Options used for this copy.
		 */
		do_action( 'twinpost_after_copy', $id, $source, $options );

		return $id;
	}

	/**
	 * Removes a half-built copy.
	 *
	 * @param int $id Post ID.
	 * @return \WP_Error
	 */
	private function fail_copy( $id ) {
		if ( ! wp_delete_post( $id, true ) ) {
			return new \WP_Error(
				'cleanup_failed',
				sprintf(
					/* translators: %d: Post ID. */
					__( 'An incomplete draft remains. Post ID %d.', 'twinpost' ),
					$id
				)
			);
		}

		return new \WP_Error( 'copy_failed', __( 'WordPress could not copy the metadata or terms.', 'twinpost' ) );
	}
}
