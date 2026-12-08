<?php
/**
 * Duplicate buttons in the block editor, classic editor and toolbar.
 *
 * @package Twinpost
 */

namespace Twinpost;

defined( 'ABSPATH' ) || exit;

/**
 * Editor and admin bar integration.
 */
final class Editor {
	/**
	 * Duplicator.
	 *
	 * @var Duplicator
	 */
	private $duplicator;

	/**
	 * Constructor.
	 *
	 * @param Duplicator $duplicator Duplicator.
	 */
	public function __construct( Duplicator $duplicator ) {
		$this->duplicator = $duplicator;

		add_action( 'enqueue_block_editor_assets', array( $this, 'block_editor' ) );
		add_action( 'post_submitbox_misc_actions', array( $this, 'classic_editor' ) );
		add_action( 'admin_bar_menu', array( $this, 'admin_bar' ), 81 );
	}

	/**
	 * Adds the panel to the block editor's post sidebar.
	 */
	public function block_editor() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$post   = get_post();
		if ( ! $screen || 'post' !== $screen->base || ! $post || ! $this->duplicator->can_copy( $post ) ) {
			return;
		}

		wp_enqueue_script(
			'twinpost-editor',
			plugins_url( 'assets/editor.js', TWINPOST_FILE ),
			array( 'wp-plugins', 'wp-element', 'wp-components', 'wp-data', 'wp-editor', 'wp-edit-post', 'wp-i18n' ),
			TWINPOST_VERSION,
			true
		);
		wp_set_script_translations( 'twinpost-editor', 'twinpost' );
		wp_localize_script(
			'twinpost-editor',
			'twinpostEditor',
			array(
				'postId'     => $post->ID,
				'nonce'      => wp_create_nonce( 'twinpost_copy_' . $post->ID ),
				'adminPost'  => admin_url( 'admin-post.php' ),
				'optionsUrl' => Admin::options_url( $post->ID ),
			)
		);
	}

	/**
	 * Adds buttons to the classic editor's Publish box.
	 *
	 * @param \WP_Post $post Post.
	 */
	public function classic_editor( $post ) {
		if ( ! $this->duplicator->can_copy( $post ) ) {
			return;
		}
		?>
		<div class="misc-pub-section twinpost-classic">
			<span class="dashicons dashicons-admin-page" aria-hidden="true"></span>
			<button type="button" class="button-link" data-twinpost-copy="<?php echo esc_attr( $post->ID ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'twinpost_copy_' . $post->ID ) ); ?>"><?php esc_html_e( 'Duplicate', 'twinpost' ); ?></button>
			&middot;
			<a href="<?php echo esc_url( Admin::options_url( $post->ID ) ); ?>"><?php esc_html_e( 'With options', 'twinpost' ); ?></a>
		</div>
		<?php
	}

	/**
	 * Adds a Duplicate link to the toolbar on single views and edit screens.
	 *
	 * @param \WP_Admin_Bar $bar Toolbar.
	 */
	public function admin_bar( $bar ) {
		$post = null;
		if ( is_admin() ) {
			$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
			if ( $screen && 'post' === $screen->base ) {
				$post = get_post();
			}
		} elseif ( is_singular() ) {
			$post = get_queried_object();
		}

		if ( ! $post instanceof \WP_Post || ! $this->duplicator->can_copy( $post ) ) {
			return;
		}

		$bar->add_node(
			array(
				'id'    => 'twinpost-duplicate',
				'title' => '<span class="ab-icon dashicons dashicons-admin-page" aria-hidden="true"></span><span class="ab-label">' . esc_html__( 'Duplicate', 'twinpost' ) . '</span>',
				'href'  => Admin::options_url( $post->ID ),
				'meta'  => array( 'title' => __( 'Duplicate with Options', 'twinpost' ) ),
			)
		);
	}
}
