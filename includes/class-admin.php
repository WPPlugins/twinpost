<?php
/**
 * Admin screens, list-table actions and request handlers.
 *
 * @package Twinpost
 */

namespace Twinpost;

defined( 'ABSPATH' ) || exit;

/**
 * Admin integration.
 */
final class Admin {
	const MAX_COPIES = 10;

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Duplicator.
	 *
	 * @var Duplicator
	 */
	private $duplicator;

	/**
	 * Constructor.
	 *
	 * @param Settings   $settings   Settings.
	 * @param Duplicator $duplicator Duplicator.
	 */
	public function __construct( Settings $settings, Duplicator $duplicator ) {
		$this->settings   = $settings;
		$this->duplicator = $duplicator;

		add_action( 'admin_init', array( $this, 'register' ) );
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_post_twinpost_copy', array( $this, 'handle_copy' ) );
		add_action( 'wp_ajax_twinpost_batch', array( $this, 'handle_batch' ) );
		add_action( 'admin_notices', array( $this, 'notice' ) );
		add_action( 'in_admin_header', array( $this, 'hide_notices' ), 99 );
		add_filter( 'plugin_action_links_' . plugin_basename( TWINPOST_FILE ), array( $this, 'action_links' ) );
	}

	/**
	 * Registers the setting and list-table hooks.
	 */
	public function register() {
		register_setting(
			'twinpost',
			Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this->settings, 'sanitize' ),
				'default'           => $this->settings->defaults(),
			)
		);

		if ( ! $this->duplicator->can_use() ) {
			return;
		}

		add_filter( 'post_row_actions', array( $this, 'row_actions' ), 10, 2 );
		add_filter( 'page_row_actions', array( $this, 'row_actions' ), 10, 2 );

		foreach ( array_intersect( $this->settings->get()['types'], array_keys( $this->settings->types() ) ) as $type ) {
			add_filter( "bulk_actions-edit-{$type}", array( $this, 'bulk_action' ) );
			add_filter( "handle_bulk_actions-edit-{$type}", array( $this, 'prepare_bulk' ), 10, 3 );
		}
	}

	/**
	 * Adds the settings page and the two hidden working pages.
	 */
	public function menu() {
		add_options_page( __( 'Twinpost', 'twinpost' ), __( 'Twinpost', 'twinpost' ), 'manage_options', 'twinpost', array( $this, 'settings_page' ) );
		add_submenu_page( '', __( 'Duplicate with Options', 'twinpost' ), __( 'Duplicate with Options', 'twinpost' ), 'read', 'twinpost-copy-options', array( $this, 'copy_page' ) );
		add_submenu_page( '', __( 'Bulk Duplicate', 'twinpost' ), __( 'Bulk Duplicate', 'twinpost' ), 'read', 'twinpost-bulk', array( $this, 'bulk_page' ) );
	}

	/**
	 * Hides other plugins' notices on Twinpost's own screens. The "Settings
	 * saved" message is printed by options-head.php, so it still shows.
	 */
	public function hide_notices() {
		if ( ! in_array( $this->query_key( 'page' ), array( 'twinpost', 'twinpost-copy-options', 'twinpost-bulk' ), true ) ) {
			return;
		}

		foreach ( array( 'admin_notices', 'all_admin_notices', 'user_admin_notices', 'network_admin_notices' ) as $hook ) {
			remove_all_actions( $hook );
		}
	}

	/**
	 * Adds a Settings link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public function action_links( $links ) {
		array_unshift(
			$links,
			sprintf(
				'<a href="%1$s">%2$s</a>',
				esc_url( admin_url( 'options-general.php?page=twinpost' ) ),
				esc_html__( 'Settings', 'twinpost' )
			)
		);
		return $links;
	}

	/**
	 * Enqueues assets on the screens that use them.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function assets( $hook ) {
		$page = $this->query_key( 'page' );
		$list = in_array( $hook, array( 'edit.php', 'post.php' ), true ) && $this->duplicator->can_use();
		if ( ! $list && ! in_array( $page, array( 'twinpost', 'twinpost-copy-options', 'twinpost-bulk' ), true ) ) {
			return;
		}

		wp_enqueue_style( 'twinpost', plugins_url( 'assets/admin.css', TWINPOST_FILE ), array(), TWINPOST_VERSION );
		wp_enqueue_script( 'twinpost', plugins_url( 'assets/admin.js', TWINPOST_FILE ), array(), TWINPOST_VERSION, true );
		wp_localize_script(
			'twinpost',
			'twinpost',
			array(
				'adminPost' => admin_url( 'admin-post.php' ),
				'unsaved'   => __( 'You have unsaved changes.', 'twinpost' ),
			)
		);
	}

	/**
	 * Row actions in the post list.
	 *
	 * @param array    $actions Actions.
	 * @param \WP_Post $post    Post.
	 * @return array
	 */
	public function row_actions( $actions, $post ) {
		if ( ! $this->duplicator->can_copy( $post ) ) {
			return $actions;
		}

		$actions['twinpost_duplicate']         = $this->copy_button( $post, 'button-link' );
		$actions['twinpost_duplicate_options'] = sprintf(
			'<a href="%1$s">%2$s</a>',
			esc_url( self::options_url( $post->ID ) ),
			esc_html__( 'Duplicate with Options', 'twinpost' )
		);

		return $actions;
	}

	/**
	 * A button that duplicates a post in one click (handled by admin.js).
	 *
	 * @param \WP_Post $post  Post.
	 * @param string   $class CSS class.
	 * @return string
	 */
	public function copy_button( $post, $class ) {
		return sprintf(
			'<button type="button" class="%1$s" data-twinpost-copy="%2$s" data-nonce="%3$s">%4$s</button>',
			esc_attr( $class ),
			esc_attr( $post->ID ),
			esc_attr( wp_create_nonce( 'twinpost_copy_' . $post->ID ) ),
			esc_html__( 'Duplicate', 'twinpost' )
		);
	}

	/**
	 * URL of the "Duplicate with Options" screen.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function options_url( $post_id ) {
		return add_query_arg(
			array(
				'page' => 'twinpost-copy-options',
				'post' => absint( $post_id ),
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Adds the bulk action.
	 *
	 * @param array $actions Actions.
	 * @return array
	 */
	public function bulk_action( $actions ) {
		$actions['twinpost_duplicate'] = __( 'Duplicate', 'twinpost' );
		return $actions;
	}

	/**
	 * Stores the bulk selection and sends the user to the progress screen.
	 *
	 * @param string $redirect Redirect URL.
	 * @param string $action   Action.
	 * @param array  $ids      Post IDs.
	 * @return string
	 */
	public function prepare_bulk( $redirect, $action, $ids ) {
		if ( 'twinpost_duplicate' !== $action || ! $ids || ! $this->duplicator->can_use() ) {
			return $redirect;
		}

		$token = wp_generate_uuid4();
		set_transient(
			$this->user_key( $token ),
			array(
				'ids'    => array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) ),
				'return' => wp_validate_redirect( $redirect, admin_url( 'edit.php' ) ),
			),
			HOUR_IN_SECONDS
		);

		return add_query_arg(
			array(
				'page' => 'twinpost-bulk',
				'job'  => $token,
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Bulk progress screen.
	 */
	public function bulk_page() {
		$token = $this->query_key( 'job' );
		$job   = $this->duplicator->can_use() ? get_transient( $this->user_key( $token ) ) : false;
		if ( ! $job ) {
			wp_die( esc_html__( 'This bulk selection is unavailable or expired.', 'twinpost' ) );
		}
		$total = count( $job['ids'] );
		?>
		<div class="wrap twinpost-wrap twinpost-narrow">
			<?php $this->page_header( __( 'Bulk Duplicate', 'twinpost' ), __( 'Copies are created in small batches so large selections do not time out.', 'twinpost' ) ); ?>
			<div class="twinpost-card" id="twinpost-bulk" data-job="<?php echo esc_attr( $token ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'twinpost_batch_' . $token ) ); ?>" data-error="<?php esc_attr_e( 'The request failed. Click the button again to continue where it stopped.', 'twinpost' ); ?>">
				<div class="twinpost-stat-row">
					<div class="twinpost-stat"><strong><?php echo esc_html( number_format_i18n( $total ) ); ?></strong><span><?php esc_html_e( 'Selected', 'twinpost' ); ?></span></div>
					<div class="twinpost-stat"><strong id="twinpost-count-success">0</strong><span><?php esc_html_e( 'Copied', 'twinpost' ); ?></span></div>
					<div class="twinpost-stat"><strong id="twinpost-count-failed">0</strong><span><?php esc_html_e( 'Failed', 'twinpost' ); ?></span></div>
				</div>
				<progress class="twinpost-progress" id="twinpost-bar" max="<?php echo esc_attr( $total ); ?>" value="0"></progress>
				<p id="twinpost-progress" class="twinpost-muted" role="status"><?php esc_html_e( 'Ready to start.', 'twinpost' ); ?></p>
				<ul id="twinpost-errors" class="twinpost-errors"></ul>
				<div class="twinpost-actions">
					<button type="button" class="button button-primary button-hero" id="twinpost-start"><?php esc_html_e( 'Duplicate selected items', 'twinpost' ); ?></button>
					<a class="button button-hero" id="twinpost-back" href="<?php echo esc_url( $job['return'] ); ?>"><?php esc_html_e( 'Back to list', 'twinpost' ); ?></a>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Processes one batch of a bulk job.
	 */
	public function handle_batch() {
		$token = isset( $_POST['job'] ) && is_string( $_POST['job'] ) ? sanitize_key( wp_unslash( $_POST['job'] ) ) : '';
		check_ajax_referer( 'twinpost_batch_' . $token, 'nonce' );

		if ( ! $this->duplicator->can_use() ) {
			wp_send_json_error( null, 403 );
		}

		$key  = $this->user_key( $token );
		$lock = $key . '_lock';
		if ( ! add_option( $lock, time(), '', false ) ) {
			// A lock older than a minute belongs to a request that died.
			if ( (int) get_option( $lock ) > time() - MINUTE_IN_SECONDS ) {
				wp_send_json_error( null, 409 );
			}
			update_option( $lock, time(), false );
		}

		try {
			$job = get_transient( $key );
			if ( ! $job ) {
				$response = null;
			} else {
				$job  += array(
					'processed' => 0,
					'success'   => 0,
					'errors'    => array(),
				);
				$batch = array_slice( $job['ids'], $job['processed'], 10 );
				foreach ( $batch as $id ) {
					$result = $this->duplicator->copy( get_post( $id ) );
					++$job['processed'];
					if ( is_wp_error( $result ) ) {
						$job['errors'][] = sprintf(
							/* translators: 1: Post ID. 2: Error message. */
							__( 'Post %1$d — %2$s', 'twinpost' ),
							$id,
							$result->get_error_message()
						);
					} else {
						++$job['success'];
					}
					set_transient( $key, $job, HOUR_IN_SECONDS );
				}
				$total    = count( $job['ids'] );
				$response = array(
					'done'      => $job['processed'] >= $total,
					'processed' => $job['processed'],
					'total'     => $total,
					'success'   => $job['success'],
					'errors'    => $job['errors'],
					'message'   => sprintf(
						/* translators: 1: Processed count. 2: Total count. 3: Success count. 4: Failure count. */
						__( 'Processed %1$d of %2$d. Copied %3$d. Failed %4$d.', 'twinpost' ),
						$job['processed'],
						$total,
						$job['success'],
						count( $job['errors'] )
					),
				);
			}
		} finally {
			delete_option( $lock );
		}

		if ( null === $response ) {
			wp_send_json_error( null, 404 );
		}
		wp_send_json_success( $response );
	}

	/**
	 * "Duplicate with Options" screen.
	 */
	public function copy_page() {
		$id   = $this->query_id();
		$post = $id ? get_post( $id ) : null;
		if ( ! $this->duplicator->can_copy( $post ) ) {
			wp_die( esc_html__( 'You cannot duplicate this item.', 'twinpost' ), '', array( 'response' => 403 ) );
		}
		$type     = get_post_type_object( $post->post_type );
		$statuses = $this->settings->statuses();
		if ( ! current_user_can( $type->cap->publish_posts ) ) {
			unset( $statuses['publish'], $statuses['private'] );
		}
		$settings = $this->settings->get();
		$status   = get_post_status_object( $post->post_status );
		$source   = '' !== $post->post_title ? $post->post_title : __( '(no title)', 'twinpost' );
		$back     = add_query_arg( 'post_type', $post->post_type, admin_url( 'edit.php' ) );
		?>
		<div class="wrap twinpost-wrap twinpost-narrow">
			<?php $this->page_header( __( 'Duplicate with Options', 'twinpost' ), __( 'Choose what the new copy should contain.', 'twinpost' ) ); ?>
			<form class="twinpost-card twinpost-copy-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<div class="twinpost-source">
					<span class="dashicons <?php echo esc_attr( $this->type_icon( $type ) ); ?>" aria-hidden="true"></span>
					<div>
						<span class="twinpost-eyebrow"><?php esc_html_e( 'Source', 'twinpost' ); ?></span>
						<strong><?php echo esc_html( $source ); ?></strong>
						<span class="twinpost-muted"><?php echo esc_html( $type->labels->singular_name . ' · ' . ( $status ? $status->label : $post->post_status ) . ' · #' . $post->ID ); ?></span>
					</div>
				</div>

				<input type="hidden" name="action" value="twinpost_copy">
				<input type="hidden" name="post" value="<?php echo esc_attr( $id ); ?>">
				<input type="hidden" name="custom" value="1">
				<?php wp_nonce_field( 'twinpost_copy_' . $id ); ?>

				<div class="twinpost-row">
					<label class="twinpost-row-label" for="twinpost-title"><?php esc_html_e( 'Title', 'twinpost' ); ?></label>
					<div class="twinpost-row-control"><input id="twinpost-title" class="large-text" type="text" name="title" value="<?php echo esc_attr( $this->duplicator->title( $post ) ); ?>"></div>
				</div>
				<div class="twinpost-row">
					<label class="twinpost-row-label" for="twinpost-status"><?php esc_html_e( 'Status', 'twinpost' ); ?></label>
					<div class="twinpost-row-control">
						<select id="twinpost-status" name="status">
							<?php foreach ( $statuses as $value => $label ) : ?>
								<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $settings['status'], $value ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
				</div>
				<div class="twinpost-row">
					<label class="twinpost-row-label" for="twinpost-count"><?php esc_html_e( 'Number of copies', 'twinpost' ); ?></label>
					<div class="twinpost-row-control"><input id="twinpost-count" class="small-text" type="number" name="count" min="1" max="<?php echo esc_attr( self::MAX_COPIES ); ?>" value="1"></div>
				</div>
				<div class="twinpost-row">
					<span class="twinpost-row-label" id="twinpost-include-label"><?php esc_html_e( 'Include', 'twinpost' ); ?></span>
					<div class="twinpost-row-control twinpost-stack" role="group" aria-labelledby="twinpost-include-label">
						<?php
						$parts = array(
							'meta'  => __( 'Custom fields and post metadata', 'twinpost' ),
							'media' => __( 'Featured image', 'twinpost' ),
							'terms' => __( 'Categories, tags and custom taxonomy terms', 'twinpost' ),
						);
						foreach ( $parts as $key => $label ) :
							?>
							<label class="twinpost-switch"><input type="checkbox" name="<?php echo esc_attr( $key ); ?>" value="1" checked> <span><?php echo esc_html( $label ); ?></span></label>
						<?php endforeach; ?>
					</div>
				</div>
				<div class="twinpost-actions">
					<?php submit_button( __( 'Create copy', 'twinpost' ), 'primary', 'submit', false ); ?>
					<a class="button" href="<?php echo esc_url( $back ); ?>"><?php esc_html_e( 'Cancel', 'twinpost' ); ?></a>
				</div>
			</form>
		</div>
		<?php
	}

	/**
	 * Handles one-click and "with options" copies.
	 */
	public function handle_copy() {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		if ( 'POST' !== $method ) {
			wp_die( esc_html__( 'This action requires a POST request.', 'twinpost' ), '', array( 'response' => 405 ) );
		}

		// The nonce is tied to the post ID, so the ID is read first and verified on the next line.
		$id = isset( $_POST['post'] ) && is_string( $_POST['post'] ) ? absint( wp_unslash( $_POST['post'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		check_admin_referer( 'twinpost_copy_' . $id );
		$post    = $id ? get_post( $id ) : null;
		$options = array();
		$count   = 1;

		if ( isset( $_POST['custom'] ) && '1' === $_POST['custom'] ) {
			$options = array(
				'title'  => isset( $_POST['title'] ) && is_string( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '',
				'status' => isset( $_POST['status'] ) && is_string( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : 'draft',
			);
			foreach ( array( 'meta', 'media', 'terms' ) as $key ) {
				$options[ $key ] = isset( $_POST[ $key ] ) && '1' === $_POST[ $key ];
			}
			$count = isset( $_POST['count'] ) && is_string( $_POST['count'] ) ? absint( $_POST['count'] ) : 1;
			$count = max( 1, min( self::MAX_COPIES, $count ) );
		}

		$result = array(
			'ids'   => array(),
			'error' => '',
		);
		for ( $i = 0; $i < $count; $i++ ) {
			$copy = $this->duplicator->copy( $post, $options );
			if ( is_wp_error( $copy ) ) {
				$result['error'] = $copy->get_error_message();
				break;
			}
			$result['ids'][] = $copy;
		}

		if ( 'edit' === $this->settings->get()['redirect'] && 1 === count( $result['ids'] ) && '' === $result['error'] ) {
			$edit = get_edit_post_link( $result['ids'][0], 'raw' );
			if ( $edit ) {
				wp_safe_redirect( $edit );
				exit;
			}
		}

		$token = wp_generate_uuid4();
		set_transient( $this->user_key( $token ), $result, MINUTE_IN_SECONDS * 5 );
		$type = $post && isset( $this->settings->types()[ $post->post_type ] ) ? $post->post_type : 'post';
		wp_safe_redirect(
			add_query_arg(
				array(
					'post_type'  => $type,
					'twinpost_result' => $token,
				),
				admin_url( 'edit.php' )
			)
		);
		exit;
	}

	/**
	 * Shows the result of a copy after the redirect.
	 */
	public function notice() {
		$token = $this->query_key( 'twinpost_result' );
		if ( '' === $token ) {
			return;
		}
		$key    = $this->user_key( $token );
		$result = get_transient( $key );
		if ( ! is_array( $result ) ) {
			return;
		}
		delete_transient( $key );

		$ids = array_map( 'absint', $result['ids'] ?? array() );
		if ( $ids ) {
			$link = 1 === count( $ids ) ? get_edit_post_link( $ids[0], 'raw' ) : '';
			?>
			<div class="notice notice-success is-dismissible"><p>
				<?php
				echo esc_html(
					sprintf(
						/* translators: %d: Number of copies. */
						_n( '%d copy created.', '%d copies created.', count( $ids ), 'twinpost' ),
						count( $ids )
					)
				);
				?>
				<?php if ( $link ) : ?>
					<a href="<?php echo esc_url( $link ); ?>"><?php esc_html_e( 'Edit copy', 'twinpost' ); ?></a>
				<?php endif; ?>
			</p></div>
			<?php
		}
		if ( ! empty( $result['error'] ) ) {
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( $result['error'] ) . '</p></div>';
		}
	}

	/**
	 * Settings screen.
	 */
	public function settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$tabs = array(
			'types'    => array( __( 'Post Types', 'twinpost' ), 'dashicons-admin-post' ),
			'defaults' => array( __( 'Copy Defaults', 'twinpost' ), 'dashicons-admin-generic' ),
			'roles'    => array( __( 'Permissions', 'twinpost' ), 'dashicons-groups' ),
		);
		$tab      = $this->query_key( 'tab' );
		$tab      = isset( $tabs[ $tab ] ) ? $tab : 'types';
		$settings = $this->settings->get();
		$types    = $this->settings->types();
		$roles    = wp_roles()->get_names();
		$statuses = $this->settings->statuses();
		?>
		<div class="wrap twinpost-wrap twinpost-settings">
			<?php $this->page_header( __( 'Twinpost', 'twinpost' ), __( 'Duplicate posts, pages and custom post types in one click, in bulk, or from the editor.', 'twinpost' ), true ); ?>

			<div class="twinpost-layout">
				<form class="twinpost-main" action="<?php echo esc_url( admin_url( 'options.php' ) ); ?>" method="post" id="twinpost-settings-form">
					<?php settings_fields( 'twinpost' ); ?>

					<nav class="twinpost-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Settings sections', 'twinpost' ); ?>">
						<?php foreach ( $tabs as $value => list( $label, $icon ) ) : ?>
							<a class="twinpost-tab" role="tab" id="twinpost-tab-<?php echo esc_attr( $value ); ?>" aria-controls="twinpost-panel-<?php echo esc_attr( $value ); ?>" aria-selected="<?php echo $value === $tab ? 'true' : 'false'; ?>" data-tab="<?php echo esc_attr( $value ); ?>" href="<?php echo esc_url( add_query_arg( array( 'page' => 'twinpost', 'tab' => $value ), admin_url( 'options-general.php' ) ) ); ?>">
								<span class="dashicons <?php echo esc_attr( $icon ); ?>" aria-hidden="true"></span><?php echo esc_html( $label ); ?>
							</a>
						<?php endforeach; ?>
					</nav>

					<section class="twinpost-card twinpost-panel" role="tabpanel" id="twinpost-panel-types" aria-labelledby="twinpost-tab-types" <?php echo 'types' === $tab ? '' : 'data-inactive'; ?>>
						<div class="twinpost-panel-head">
							<div>
								<h2><?php esc_html_e( 'Post types', 'twinpost' ); ?></h2>
								<p class="twinpost-muted"><?php esc_html_e( 'Show the Duplicate actions for these content types.', 'twinpost' ); ?></p>
							</div>
							<div class="twinpost-tools">
								<label class="screen-reader-text" for="twinpost-type-search"><?php esc_html_e( 'Find a post type', 'twinpost' ); ?></label>
								<input id="twinpost-type-search" type="search" placeholder="<?php esc_attr_e( 'Search post types…', 'twinpost' ); ?>">
								<button type="button" class="button-link" data-twinpost-toggle-all="types" data-value="1"><?php esc_html_e( 'All', 'twinpost' ); ?></button>
								<button type="button" class="button-link" data-twinpost-toggle-all="types" data-value="0"><?php esc_html_e( 'None', 'twinpost' ); ?></button>
							</div>
						</div>
						<div class="twinpost-grid" data-twinpost-group="types">
							<?php foreach ( $types as $key => $type ) : ?>
								<label class="twinpost-tile" data-twinpost-type>
									<span class="twinpost-tile-icon dashicons <?php echo esc_attr( $this->type_icon( $type ) ); ?>" aria-hidden="true"></span>
									<span class="twinpost-tile-text">
										<strong><?php echo esc_html( $type->labels->name ); ?></strong>
										<code><?php echo esc_html( $key ); ?></code>
									</span>
									<input class="twinpost-toggle" type="checkbox" name="<?php echo esc_attr( Settings::OPTION ); ?>[types][]" value="<?php echo esc_attr( $key ); ?>" <?php checked( in_array( $key, $settings['types'], true ) ); ?>>
								</label>
							<?php endforeach; ?>
						</div>
						<p class="twinpost-empty" id="twinpost-type-empty" hidden><?php esc_html_e( 'No post types match your search.', 'twinpost' ); ?></p>
					</section>

					<section class="twinpost-card twinpost-panel" role="tabpanel" id="twinpost-panel-defaults" aria-labelledby="twinpost-tab-defaults" <?php echo 'defaults' === $tab ? '' : 'data-inactive'; ?>>
						<div class="twinpost-panel-head">
							<div>
								<h2><?php esc_html_e( 'Copy defaults', 'twinpost' ); ?></h2>
								<p class="twinpost-muted"><?php esc_html_e( 'Used by one-click and bulk duplication. "Duplicate with Options" lets you change them per copy.', 'twinpost' ); ?></p>
							</div>
						</div>

						<div class="twinpost-row">
							<div class="twinpost-row-label">
								<label for="twinpost-default-status"><?php esc_html_e( 'Status of the copy', 'twinpost' ); ?></label>
								<p class="twinpost-muted"><?php esc_html_e( 'Users who cannot publish always get a draft.', 'twinpost' ); ?></p>
							</div>
							<div class="twinpost-row-control">
								<select id="twinpost-default-status" name="<?php echo esc_attr( Settings::OPTION ); ?>[status]">
									<?php foreach ( $statuses as $value => $label ) : ?>
										<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $settings['status'], $value ); ?>><?php echo esc_html( $label ); ?></option>
									<?php endforeach; ?>
								</select>
							</div>
						</div>

						<?php
						$segments = array(
							'author'   => array(
								__( 'Author', 'twinpost' ),
								__( 'Keeping the original author requires permission to edit others’ posts.', 'twinpost' ),
								array(
									'current'  => __( 'Current user', 'twinpost' ),
									'original' => __( 'Original author', 'twinpost' ),
								),
							),
							'date'     => array(
								__( 'Post date', 'twinpost' ),
								__( 'The publish date given to the copy.', 'twinpost' ),
								array(
									'current'  => __( 'Current date', 'twinpost' ),
									'original' => __( 'Original date', 'twinpost' ),
								),
							),
							'redirect' => array(
								__( 'After duplicating', 'twinpost' ),
								__( 'Where to go after a single copy is created.', 'twinpost' ),
								array(
									'list' => __( 'Stay on the list', 'twinpost' ),
									'edit' => __( 'Open the copy', 'twinpost' ),
								),
							),
						);
						foreach ( $segments as $key => list( $label, $help, $choices ) ) :
							?>
							<div class="twinpost-row">
								<div class="twinpost-row-label">
									<span class="twinpost-label" id="twinpost-label-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></span>
									<p class="twinpost-muted"><?php echo esc_html( $help ); ?></p>
								</div>
								<div class="twinpost-row-control">
									<div class="twinpost-segmented" role="radiogroup" aria-labelledby="twinpost-label-<?php echo esc_attr( $key ); ?>">
										<?php foreach ( $choices as $value => $choice ) : ?>
											<label><input type="radio" name="<?php echo esc_attr( Settings::OPTION . '[' . $key . ']' ); ?>" value="<?php echo esc_attr( $value ); ?>" <?php checked( $settings[ $key ], $value ); ?>><span><?php echo esc_html( $choice ); ?></span></label>
										<?php endforeach; ?>
									</div>
								</div>
							</div>
						<?php endforeach; ?>

						<div class="twinpost-row">
							<div class="twinpost-row-label">
								<span class="twinpost-label"><?php esc_html_e( 'Title', 'twinpost' ); ?></span>
								<p class="twinpost-muted"><?php esc_html_e( 'Text added before and after the original title.', 'twinpost' ); ?></p>
							</div>
							<div class="twinpost-row-control">
								<div class="twinpost-pair">
									<label><span><?php esc_html_e( 'Prefix', 'twinpost' ); ?></span><input id="twinpost-prefix" type="text" name="<?php echo esc_attr( Settings::OPTION ); ?>[prefix]" value="<?php echo esc_attr( $settings['prefix'] ); ?>" placeholder="<?php esc_attr_e( 'e.g. Copy of', 'twinpost' ); ?>"></label>
									<label><span><?php esc_html_e( 'Suffix', 'twinpost' ); ?></span><input id="twinpost-suffix" type="text" name="<?php echo esc_attr( Settings::OPTION ); ?>[suffix]" value="<?php echo esc_attr( $settings['suffix'] ); ?>" placeholder="<?php esc_attr_e( 'e.g. (Copy)', 'twinpost' ); ?>"></label>
								</div>
								<p class="twinpost-preview" aria-live="polite">
									<span class="twinpost-eyebrow"><?php esc_html_e( 'Preview', 'twinpost' ); ?></span>
									<span id="twinpost-title-preview" data-sample="<?php esc_attr_e( 'Hello world', 'twinpost' ); ?>"><?php echo esc_html( $settings['prefix'] . __( 'Hello world', 'twinpost' ) . $settings['suffix'] ); ?></span>
								</p>
							</div>
						</div>

						<div class="twinpost-row">
							<div class="twinpost-row-label">
								<label for="twinpost-exclude"><?php esc_html_e( 'Excluded meta keys', 'twinpost' ); ?></label>
								<p class="twinpost-muted" id="twinpost-exclude-help"><?php esc_html_e( 'Exact keys, one per line or separated by commas. Edit locks and Elementor caches are always skipped.', 'twinpost' ); ?></p>
							</div>
							<div class="twinpost-row-control">
								<textarea id="twinpost-exclude" class="large-text code" rows="4" name="<?php echo esc_attr( Settings::OPTION ); ?>[skip_meta]" aria-describedby="twinpost-exclude-help" placeholder="_my_meta_key"><?php echo esc_textarea( $settings['skip_meta'] ); ?></textarea>
							</div>
						</div>
					</section>

					<section class="twinpost-card twinpost-panel" role="tabpanel" id="twinpost-panel-roles" aria-labelledby="twinpost-tab-roles" <?php echo 'roles' === $tab ? '' : 'data-inactive'; ?>>
						<div class="twinpost-panel-head">
							<div>
								<h2><?php esc_html_e( 'Permissions', 'twinpost' ); ?></h2>
								<p class="twinpost-muted"><?php esc_html_e( 'Roles that can duplicate. WordPress permissions still apply: users can only copy what they can edit.', 'twinpost' ); ?></p>
							</div>
						</div>
						<div class="twinpost-grid" data-twinpost-group="roles">
							<?php foreach ( $roles as $key => $name ) : ?>
								<label class="twinpost-tile">
									<span class="twinpost-tile-icon dashicons dashicons-admin-users" aria-hidden="true"></span>
									<span class="twinpost-tile-text"><strong><?php echo esc_html( translate_user_role( $name ) ); ?></strong><code><?php echo esc_html( $key ); ?></code></span>
									<input class="twinpost-toggle" type="checkbox" name="<?php echo esc_attr( Settings::OPTION ); ?>[roles][]" value="<?php echo esc_attr( $key ); ?>" <?php checked( in_array( $key, $settings['roles'], true ) ); ?>>
								</label>
							<?php endforeach; ?>
						</div>
					</section>

					<div class="twinpost-savebar">
						<span class="twinpost-dirty" id="twinpost-dirty" hidden><span class="dashicons dashicons-warning" aria-hidden="true"></span><?php esc_html_e( 'You have unsaved changes.', 'twinpost' ); ?></span>
						<?php submit_button( __( 'Save changes', 'twinpost' ), 'primary', 'submit', false ); ?>
					</div>
				</form>

				<aside class="twinpost-side">
					<div class="twinpost-card">
						<h2><?php esc_html_e( 'At a glance', 'twinpost' ); ?></h2>
						<ul class="twinpost-glance">
							<li><span><?php esc_html_e( 'Post types', 'twinpost' ); ?></span><strong><?php echo esc_html( number_format_i18n( count( array_intersect( $settings['types'], array_keys( $types ) ) ) ) ); ?></strong></li>
							<li><span><?php esc_html_e( 'Roles', 'twinpost' ); ?></span><strong><?php echo esc_html( number_format_i18n( count( $settings['roles'] ) ) ); ?></strong></li>
							<li><span><?php esc_html_e( 'Copies are saved as', 'twinpost' ); ?></span><strong><?php echo esc_html( $statuses[ $settings['status'] ] ?? $settings['status'] ); ?></strong></li>
						</ul>
					</div>
					<div class="twinpost-card">
						<h2><?php esc_html_e( 'Where to duplicate', 'twinpost' ); ?></h2>
						<ul class="twinpost-howto">
							<li><span class="dashicons dashicons-list-view" aria-hidden="true"></span><div><strong><?php esc_html_e( 'Row actions', 'twinpost' ); ?></strong><?php esc_html_e( 'Hover an item in the list and click Duplicate.', 'twinpost' ); ?></div></li>
							<li><span class="dashicons dashicons-images-alt2" aria-hidden="true"></span><div><strong><?php esc_html_e( 'Bulk actions', 'twinpost' ); ?></strong><?php esc_html_e( 'Select items and choose Duplicate from Bulk actions.', 'twinpost' ); ?></div></li>
							<li><span class="dashicons dashicons-edit-page" aria-hidden="true"></span><div><strong><?php esc_html_e( 'Editor', 'twinpost' ); ?></strong><?php esc_html_e( 'Use the Duplicate buttons in the post sidebar.', 'twinpost' ); ?></div></li>
							<li><span class="dashicons dashicons-admin-site-alt3" aria-hidden="true"></span><div><strong><?php esc_html_e( 'Toolbar', 'twinpost' ); ?></strong><?php esc_html_e( 'Click Duplicate in the toolbar while viewing a post.', 'twinpost' ); ?></div></li>
						</ul>
					</div>
				</aside>
			</div>
		</div>
		<?php
	}

	/**
	 * Shared page header.
	 *
	 * @param string $title       Title.
	 * @param string $description Description.
	 * @param bool   $version     Show the version badge.
	 */
	private function page_header( $title, $description, $version = false ) {
		?>
		<header class="twinpost-hero">
			<span class="twinpost-logo" aria-hidden="true"><span class="dashicons dashicons-admin-page"></span></span>
			<div class="twinpost-hero-text">
				<h1><?php echo esc_html( $title ); ?><?php if ( $version ) : ?> <span class="twinpost-version">v<?php echo esc_html( TWINPOST_VERSION ); ?></span><?php endif; ?></h1>
				<p><?php echo esc_html( $description ); ?></p>
			</div>
		</header>
		<hr class="wp-header-end">
		<?php
	}

	/**
	 * Dashicon class for a post type.
	 *
	 * @param \WP_Post_Type $type Post type.
	 * @return string
	 */
	private function type_icon( $type ) {
		if ( is_string( $type->menu_icon ) && 0 === strpos( $type->menu_icon, 'dashicons-' ) ) {
			return $type->menu_icon;
		}
		return 'page' === $type->name ? 'dashicons-admin-page' : 'dashicons-admin-post';
	}

	/**
	 * A key-like value from the query string. Read-only navigation state, so no nonce.
	 *
	 * @param string $name Parameter.
	 * @return string
	 */
	private function query_key( $name ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return isset( $_GET[ $name ] ) && is_string( $_GET[ $name ] ) ? sanitize_key( wp_unslash( $_GET[ $name ] ) ) : '';
	}

	/**
	 * The post ID from the query string.
	 *
	 * @return int
	 */
	private function query_id() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$value = isset( $_GET['post'] ) && is_string( $_GET['post'] ) ? sanitize_text_field( wp_unslash( $_GET['post'] ) ) : '';
		return ctype_digit( $value ) ? absint( $value ) : 0;
	}

	/**
	 * Per-user storage key.
	 *
	 * @param string $token Token.
	 * @return string
	 */
	private function user_key( $token ) {
		return 'twinpost_' . get_current_user_id() . '_' . $token;
	}
}
