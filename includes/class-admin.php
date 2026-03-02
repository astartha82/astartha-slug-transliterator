<?php
/**
 * Admin page — bulk slug transliteration via AJAX batching.
 *
 * The process runs in sequential batches of BATCH_SIZE records, so it never
 * hits PHP execution time limits regardless of site size.
 */

defined( 'ABSPATH' ) || exit;

class AUST_Admin {

	private const CAPABILITY   = 'manage_options';
	private const MENU_SLUG    = 'astartha-slug-transliterator';
	private const NONCE_ACTION = 'aust_bulk_transliterate';
	private const BATCH_SIZE   = 50;

	public function __construct() {
		add_action( 'admin_menu',            [ $this, 'register_menu' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );
		add_action( 'wp_ajax_aust_count',    [ $this, 'ajax_count' ] );
		add_action( 'wp_ajax_aust_posts',    [ $this, 'ajax_posts' ] );
		add_action( 'wp_ajax_aust_terms',    [ $this, 'ajax_terms' ] );
	}

	// -------------------------------------------------------------------------
	// Menu & page
	// -------------------------------------------------------------------------

	public function register_menu(): void {
		add_management_page(
			__( 'Astartha Slug Transliterator', 'astartha-slug-transliterator' ),
			__( 'Slug Transliterator',           'astartha-slug-transliterator' ),
			self::CAPABILITY,
			self::MENU_SLUG,
			[ $this, 'render_page' ]
		);
	}

	public function render_page(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'astartha-slug-transliterator' ) );
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Astartha Universal Slug Transliterator', 'astartha-slug-transliterator' ); ?></h1>

			<div class="card" style="max-width:680px;padding:20px 24px;">
				<p>
					<?php esc_html_e( 'Click the button below to transliterate slugs of all posts and taxonomy terms on your site. The process runs in small batches in the background, so it works on any site regardless of the number of posts — no timeouts, no limits.', 'astartha-slug-transliterator' ); ?>
				</p>
				<p>
					<strong><?php esc_html_e( 'Note:', 'astartha-slug-transliterator' ); ?></strong>
					<?php esc_html_e( 'This permanently changes existing slugs. Create a database backup before proceeding.', 'astartha-slug-transliterator' ); ?>
				</p>

				<p style="margin-top:18px;">
					<button id="aust-start" class="button button-primary button-hero">
						<?php esc_html_e( 'Transliterate All Slugs', 'astartha-slug-transliterator' ); ?>
					</button>
				</p>

				<div id="aust-progress-wrap" style="display:none;margin-top:20px;">
					<p id="aust-status" style="margin-bottom:8px;font-weight:600;"></p>
					<div style="background:#e2e2e2;border-radius:3px;height:18px;overflow:hidden;">
						<div id="aust-bar" style="background:#0073aa;height:18px;width:0;transition:width .25s;"></div>
					</div>
					<p id="aust-detail" style="color:#666;font-size:12px;margin-top:6px;"></p>
				</div>
			</div>
		</div>
		<?php
	}

	// -------------------------------------------------------------------------
	// Assets
	// -------------------------------------------------------------------------

	public function enqueue_assets( string $hook ): void {
		if ( 'tools_page_' . self::MENU_SLUG !== $hook ) {
			return;
		}

		wp_enqueue_script(
			'aust-admin',
			AUST_URL . 'assets/js/admin.js',
			[ 'jquery' ],
			AUST_VERSION,
			true
		);

		wp_localize_script( 'aust-admin', 'austData', [
			'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
			'nonce'     => wp_create_nonce( self::NONCE_ACTION ),
			'batchSize' => self::BATCH_SIZE,
			'i18n'      => [
				'counting'   => __( 'Counting records…',                     'astartha-slug-transliterator' ),
				'processing' => __( 'Processing…',                           'astartha-slug-transliterator' ),
				'done'       => __( 'Done! All slugs have been updated.',    'astartha-slug-transliterator' ),
				'error'      => __( 'An error occurred. Please try again.',  'astartha-slug-transliterator' ),
				'posts'      => __( 'posts',          'astartha-slug-transliterator' ),
				'terms'      => __( 'taxonomy terms', 'astartha-slug-transliterator' ),
				'of'         => __( 'of',             'astartha-slug-transliterator' ),
			],
		] );
	}

	// -------------------------------------------------------------------------
	// AJAX handlers
	// -------------------------------------------------------------------------

	/** Returns total counts for posts and terms across all public types. */
	public function ajax_count(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_send_json_error( __( 'Unauthorized.', 'astartha-slug-transliterator' ), 403 );
		}
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		// Use the WP API so we never touch $wpdb directly.
		$post_count = 0;
		foreach ( $this->public_post_types() as $post_type ) {
			$counts = wp_count_posts( $post_type );
			foreach ( [ 'publish', 'draft', 'private', 'future', 'pending' ] as $status ) {
				$post_count += isset( $counts->$status ) ? (int) $counts->$status : 0;
			}
		}

		$term_count = 0;
		foreach ( $this->public_taxonomies() as $taxonomy ) {
			$count = wp_count_terms( [ 'taxonomy' => $taxonomy, 'hide_empty' => false ] );
			if ( ! is_wp_error( $count ) ) {
				$term_count += (int) $count;
			}
		}

		wp_send_json_success( [
			'postCount' => $post_count,
			'termCount' => $term_count,
		] );
	}

	/** Processes one batch of posts. */
	public function ajax_posts(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_send_json_error( __( 'Unauthorized.', 'astartha-slug-transliterator' ), 403 );
		}
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		$offset = absint( wp_unslash( $_POST['offset'] ?? '0' ) );

		$posts = get_posts( [
			'post_type'              => $this->public_post_types(),
			'post_status'            => [ 'publish', 'draft', 'private', 'future', 'pending' ],
			'posts_per_page'         => self::BATCH_SIZE,
			'offset'                 => $offset,
			'orderby'                => 'ID',
			'order'                  => 'ASC',
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		] );

		$processed = 0;
		foreach ( $posts as $post ) {
			$decoded = urldecode( $post->post_name );

			// Skip slugs that are already plain ASCII — nothing to transliterate.
			if ( ! preg_match( '/[\x80-\xff]/', $decoded ) ) {
				continue;
			}

			$transliterated = AUST_Transliterator::transliterate( $decoded );
			if ( $transliterated !== $post->post_name ) {
				wp_update_post( [
					'ID'        => $post->ID,
					'post_name' => $transliterated,
				] );
				$processed++;
			}
		}

		wp_send_json_success( [
			'processed' => $processed,
			'done'      => count( $posts ) < self::BATCH_SIZE,
		] );
	}

	/** Processes one batch of taxonomy terms. */
	public function ajax_terms(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_send_json_error( __( 'Unauthorized.', 'astartha-slug-transliterator' ), 403 );
		}
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		$offset = absint( wp_unslash( $_POST['offset'] ?? '0' ) );

		$terms = get_terms( [
			'taxonomy'   => $this->public_taxonomies(),
			'hide_empty' => false,
			'number'     => self::BATCH_SIZE,
			'offset'     => $offset,
			'orderby'    => 'term_id',
			'order'      => 'ASC',
		] );

		if ( is_wp_error( $terms ) ) {
			wp_send_json_error( $terms->get_error_message() );
		}

		$processed = 0;
		foreach ( $terms as $term ) {
			$decoded = urldecode( $term->slug );

			// Skip slugs that are already plain ASCII — nothing to transliterate.
			if ( ! preg_match( '/[\x80-\xff]/', $decoded ) ) {
				continue;
			}

			$transliterated = AUST_Transliterator::transliterate( $decoded );
			if ( $transliterated !== $term->slug ) {
				wp_update_term( $term->term_id, $term->taxonomy, [ 'slug' => $transliterated ] );
				$processed++;
			}
		}

		wp_send_json_success( [
			'processed' => $processed,
			'done'      => count( $terms ) < self::BATCH_SIZE,
		] );
	}

	// -------------------------------------------------------------------------
	// Helpers
	// -------------------------------------------------------------------------

	/** Returns all registered public post type slugs. */
	private function public_post_types(): array {
		return array_values( get_post_types( [ 'public' => true ] ) );
	}

	/** Returns all registered public taxonomy slugs. */
	private function public_taxonomies(): array {
		return array_values( get_taxonomies( [ 'public' => true ] ) );
	}
}
