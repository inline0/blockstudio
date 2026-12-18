<?php
/**
 * Pages class.
 *
 * @package Blockstudio
 */

namespace Blockstudio;

/**
 * Main orchestration class for file-based pages.
 *
 * This class provides the public API for the file-based pages feature,
 * handling discovery, registration, and syncing of pages.
 *
 * @since 7.0.0
 */
class Pages {

	/**
	 * Per-site option containing the last fully verified deployment source.
	 */
	private const SOURCE_IDENTITY_OPTION = 'blockstudio_pages_successful_source_identity';

	/**
	 * Per-site collection manifests used for request-time CPT registration.
	 */
	private const COLLECTION_MANIFESTS_OPTION = 'blockstudio_pages_collection_manifests';

	/**
	 * Per-site compiled templates used for request-time post type defaults.
	 */
	private const TEMPLATE_FOR_OPTION = 'blockstudio_pages_template_for';

	/**
	 * Whether pages have been initialized.
	 *
	 * @var bool
	 */
	private static bool $initialized = false;

	/**
	 * Whether an explicit reconciliation owns the current request.
	 *
	 * @var bool
	 */
	private static bool $reconciling = false;

	/**
	 * Whether discovery-dependent page hooks have been registered.
	 *
	 * @var bool
	 */
	private static bool $hooks_registered = false;

	/**
	 * Whether request-safe frontend and editor runtime hooks have been registered.
	 *
	 * @var bool
	 */
	private static bool $runtime_hooks_registered = false;

	/**
	 * Whether collection URL hooks have been registered.
	 *
	 * @var bool
	 */
	private static bool $collection_url_hooks_registered = false;

	/**
	 * Whether a collection rewrite flush has been scheduled.
	 *
	 * @var bool
	 */
	private static bool $collection_rewrite_flush_scheduled = false;

	/**
	 * Per-request collection manifest cache.
	 *
	 * @var array<int, array>|null
	 */
	private static ?array $collection_manifests_cache = null;

	/**
	 * Per-request collection manifest cache indexed by slug.
	 *
	 * @var array<string, array>|null
	 */
	private static ?array $collection_manifests_by_slug_cache = null;

	/**
	 * Current page while rendering a layout.
	 *
	 * @var array|null
	 */
	private static ?array $current_page = null;

	/**
	 * Current page content while rendering a layout.
	 *
	 * @var string
	 */
	private static string $current_page_content = '';

	/**
	 * Whether a layout is currently rendering.
	 *
	 * @var bool
	 */
	private static bool $rendering_layout = false;

	/**
	 * Reset frontend page layout state without rebuilding the page registry.
	 *
	 * @return void
	 */
	public static function reset_request_state(): void {
		self::$current_page         = null;
		self::$current_page_content = '';
		self::$rendering_layout     = false;
	}

	/**
	 * Initialize the pages system.
	 *
	 * @param array $args Deprecated initialization arguments. They no longer trigger synchronization.
	 *
	 * @return void
	 */
	public static function init( array $args = array() ): void {
		unset( $args );
		self::register_runtime_hooks();

		if ( self::$initialized ) {
			return;
		}

		self::register_template_for_hooks();
		self::apply_template_for_to_registered_post_types();
		self::$initialized = true;
	}

	/**
	 * Reconcile the complete desired filesystem inventory with managed posts.
	 *
	 * This is the only deployment/CLI entry point that performs discovery and
	 * synchronization. Git data in $args is an optimization and audit hint; the
	 * desired content fingerprints and managed inventory remain authoritative.
	 *
	 * @param array $args Reconciliation and source-plan arguments.
	 *
	 * @return array Reconciliation report and source identity.
	 */
	public static function reconcile( array $args = array() ): array {
		self::register_runtime_hooks();
		$was_reconciling   = self::$reconciling;
		self::$reconciling = true;

		try {
			$registry = self::discover_registry();
			self::prepare_runtime_configuration( $registry );

			$sync    = new Page_Sync();
			$pages   = $registry->get_registered_pages();
			$managed = $sync->managed_posts();
			$indexes = self::managed_post_indexes( $managed );
			$engine  = Page_Sync::engine_fingerprint();
			$desired = array();

			foreach ( $pages as $name => $page_data ) {
				$desired[ $name ] = array(
					'fingerprint'  => $sync->fingerprint( $page_data ),
					'dependencies' => $sync->dependency_ids( $page_data ),
					'key'          => (string) ( $page_data['key'] ?? $name ),
					'source'       => (string) ( $page_data['source_path'] ?? '' ),
				);
			}

			if ( empty( $pages ) && ! empty( $managed ) && empty( $registry->get_paths() ) ) {
				$registry->add_errors(
					array(
						array(
							'code'    => 'no_page_paths',
							'message' => 'No valid page discovery path was available; managed posts were preserved.',
						),
					)
				);
			}

			$source_identity = self::build_source_identity( $desired, $engine, $args );
			$previous        = self::successful_source_identity();
			$full            = ! empty( $args['full'] )
				|| empty( $args['plan_valid'] )
				|| ! empty( $args['broad'] )
				|| empty( $previous )
				|| ! hash_equals( (string) ( $previous['engineFingerprint'] ?? '' ), $engine );

			$report = array(
				'discovered'         => count( $pages ),
				'created'            => 0,
				'updated'            => 0,
				'unchanged'          => 0,
				'locked'             => 0,
				'preserved'          => 0,
				'removed'            => 0,
				'removedPages'       => array(),
				'failed'             => count( $registry->get_errors() ),
				'fullReconciliation' => $full,
				'sourceId'           => $source_identity['hash'],
				'sourceIdentity'     => $source_identity,
				'pages'              => array(),
				'droppedAttributes'  => 0,
				'errors'             => $registry->get_errors(),
			);

			$used_post_ids = array();
			foreach ( $pages as $name => $page_data ) {
				$identity = $desired[ $name ];
				$existing = self::resolve_managed_post( $page_data, $identity, $indexes, $args, $used_post_ids );
				$result   = $sync->reconcile(
					$page_data,
					array(
						'existing'           => $existing,
						'fingerprint'        => $identity['fingerprint'],
						'engine_fingerprint' => $engine,
						'authoritative'      => ! empty( $args['authoritative'] ),
						'prune_duplicates'   => count( $indexes['key'][ $identity['key'] ] ?? array() ) > 1
							|| count( $indexes['source'][ $identity['source'] ] ?? array() ) > 1,
					)
				);

				$status = in_array( $result['status'], array( 'created', 'updated', 'unchanged', 'failed' ), true ) ? $result['status'] : 'failed';
				if ( $result['locked'] ) {
					$status = 'locked';
				}
				++$report[ $status ];
				$report['pages'][ $name ] = array(
					'status'      => $status,
					'contentType' => is_scalar( $page_data['contentType'] ?? null ) ? (string) $page_data['contentType'] : 'php',
					'postId'      => $result['post_id'],
					'locked'      => $result['locked'],
					'preserved'   => $result['preserved'],
					'overwritten' => $result['overwritten'],
				);
				if ( $result['preserved'] ) {
					++$report['preserved'];
				}
				if ( array() !== $result['dropped_attributes'] ) {
					$report['pages'][ $name ]['droppedAttributes'] = $result['dropped_attributes'];
					$report['droppedAttributes']                  += array_sum( array_map( 'count', $result['dropped_attributes'] ) );
				}

				if ( $result['error'] instanceof \WP_Error ) {
					$report['errors'][] = array(
						'page'    => $name,
						'code'    => $result['error']->get_error_code(),
						'message' => $result['error']->get_error_message(),
					);
				} elseif ( 'failed' === $status ) {
					$report['errors'][] = array(
						'page'    => $name,
						'code'    => 'reconcile_failed',
						'message' => 'The managed page could not be reconciled.',
					);
				}

				if ( $result['post_id'] > 0 ) {
					$used_post_ids[ $result['post_id'] ] = true;
					self::hydrate_registry_page( $registry, $name, $page_data, $result['post_id'] );
				}
			}

			if ( 0 === $report['failed'] && array() === $report['errors'] ) {
				$report['removed']      = $sync->prune_missing(
					array_column( $desired, 'key' ),
					array_column( $desired, 'source' ),
					$managed
				);
				$report['removedPages'] = $sync->removed_pages();
			}

			if ( 0 === $report['failed'] && array() === $report['errors'] ) {
				self::persist_runtime_configuration( $registry );
			}

			/**
			 * Fires after one explicit page reconciliation pass.
			 *
			 * @param array         $report   Reconciliation report.
			 * @param Page_Registry $registry Discovered registry.
			 */
			do_action( 'blockstudio/pages/reconciled', $report, $registry );

			/**
			 * Fires after pages have been synced.
			 *
			 * @param Page_Registry $registry The page registry instance.
			 * @param array         $report   Reconciliation report and source identity.
			 */
			do_action( 'blockstudio/pages/synced', $registry, $report );

			return $report;
		} finally {
			self::$reconciling = $was_reconciling;
		}
	}

	/**
	 * Read the last source identity stored after a verified deployment.
	 *
	 * @return array<string, string> Successful source identity or an empty array.
	 */
	public static function successful_source_identity(): array {
		$identity = get_option( self::SOURCE_IDENTITY_OPTION, array() );

		return is_array( $identity ) ? $identity : array();
	}

	/**
	 * Store a source identity after reconciliation, artifact activation, and route verification.
	 *
	 * Reconcile deliberately never calls this method. Deployment orchestration owns
	 * the success boundary so a later artifact failure cannot advance the marker.
	 *
	 * @param array $identity Source identity returned by reconcile().
	 *
	 * @return bool Whether a valid identity was stored.
	 */
	public static function store_successful_source_identity( array $identity ): bool {
		$required = array( 'hash', 'inventoryHash', 'engineFingerprint' );

		foreach ( $required as $key ) {
			if ( ! isset( $identity[ $key ] ) || ! is_string( $identity[ $key ] ) || '' === $identity[ $key ] ) {
				return false;
			}
		}

		$normalized = array(
			'commit'            => isset( $identity['commit'] ) && is_string( $identity['commit'] ) ? $identity['commit'] : '',
			'dirtyHash'         => isset( $identity['dirtyHash'] ) && is_string( $identity['dirtyHash'] ) ? $identity['dirtyHash'] : '',
			'inventoryHash'     => $identity['inventoryHash'],
			'engineFingerprint' => $identity['engineFingerprint'],
			'hash'              => $identity['hash'],
		);

		return update_option( self::SOURCE_IDENTITY_OPTION, $normalized, false )
			|| self::successful_source_identity() === $normalized;
	}

	/**
	 * Discover the desired page inventory into a fresh registry.
	 *
	 * @return Page_Registry Discovered registry.
	 */
	private static function discover_registry(): Page_Registry {
		$registry = Page_Registry::instance();
		$registry->reset();

		$paths = self::get_paths();

		/**
		 * Filter the pages discovery paths.
		 *
		 * @param array $paths Array of directory paths to scan for pages.
		 */
		$paths = apply_filters( 'blockstudio/pages/paths', $paths );

		foreach ( Discovery_Sources::for_paths( 'pages', $paths ) as $source ) {
			$discovery = new Page_Discovery();
			$registry->add_path( $source->root() );
			$pages = $discovery->discover( $source );

			foreach ( $discovery->get_collections() as $collection => $collection_data ) {
				$registry->register_collection( $collection, $collection_data );
			}

			$registry->add_errors( $discovery->get_errors() );

			foreach ( $pages as $name => $page_data ) {
				$registry->register( $name, $page_data );
			}
		}

		return $registry;
	}

	/**
	 * Index a preloaded managed post inventory by stable identity.
	 *
	 * @param array $posts Managed posts.
	 *
	 * @return array<string, array> Post indexes.
	 */
	private static function managed_post_indexes( array $posts ): array {
		$indexes = array(
			'id'     => array(),
			'key'    => array(),
			'source' => array(),
		);

		foreach ( $posts as $post ) {
			if ( ! $post instanceof \WP_Post ) {
				continue;
			}

			$indexes['id'][ $post->ID ] = $post;
			$key                        = (string) get_post_meta( $post->ID, '_blockstudio_page_key', true );
			$source                     = Page_Paths::from_meta( $post->ID, '_blockstudio_page_source' );

			if ( '' !== $key ) {
				$indexes['key'][ $key ][] = $post;
			}
			if ( '' !== $source ) {
				$indexes['source'][ $source ][] = $post;
			}
		}

		return $indexes;
	}

	/**
	 * Resolve one managed post, including an explicit Git rename rebind.
	 *
	 * @param array $page_data     Desired page data.
	 * @param array $identity      Desired fingerprint identity.
	 * @param array $indexes       Managed post indexes.
	 * @param array $args          Reconciliation arguments.
	 * @param array $used_post_ids Post IDs already claimed this pass.
	 *
	 * @return \WP_Post|null Existing managed post.
	 */
	private static function resolve_managed_post( array $page_data, array $identity, array $indexes, array $args, array $used_post_ids ): ?\WP_Post {
		$candidates = array();

		if ( ! empty( $page_data['postId'] ) && isset( $indexes['id'][ (int) $page_data['postId'] ] ) ) {
			$candidates[] = $indexes['id'][ (int) $page_data['postId'] ];
		}
		foreach ( $indexes['key'][ $identity['key'] ] ?? array() as $post ) {
			$candidates[] = $post;
		}
		foreach ( $indexes['source'][ $identity['source'] ] ?? array() as $post ) {
			$candidates[] = $post;
		}

		foreach ( $candidates as $post ) {
			if ( $post instanceof \WP_Post && empty( $used_post_ids[ $post->ID ] ) ) {
				return $post;
			}
		}

		$renames = self::normalize_renames( $args['renames'] ?? array() );
		if ( empty( $renames ) ) {
			return null;
		}

		$desired_dependencies = array_fill_keys(
			array_map( array( __CLASS__, 'normalize_plan_path' ), $identity['dependencies'] ),
			true
		);
		$desired_dependencies[ self::normalize_plan_path( $identity['source'] ) ] = true;

		foreach ( $renames as $rename ) {
			if ( ! isset( $desired_dependencies[ $rename['to'] ] ) ) {
				continue;
			}

			foreach ( $indexes['id'] as $post ) {
				if ( ! $post instanceof \WP_Post || ! empty( $used_post_ids[ $post->ID ] ) ) {
					continue;
				}

				$dependencies   = get_post_meta( $post->ID, '_blockstudio_page_dependencies', true );
				$dependencies   = is_array( $dependencies ) ? $dependencies : array();
				$dependencies[] = (string) get_post_meta( $post->ID, '_blockstudio_page_source', true );
				$dependencies   = array_map( array( __CLASS__, 'normalize_plan_path' ), $dependencies );

				if ( in_array( $rename['from'], $dependencies, true ) ) {
					return $post;
				}
			}
		}

		return null;
	}

	/**
	 * Normalize Git rename records into comparable dependency paths.
	 *
	 * @param mixed $renames Rename map or record list.
	 *
	 * @return array<int, array{from:string,to:string}> Rename records.
	 */
	private static function normalize_renames( mixed $renames ): array {
		if ( ! is_array( $renames ) ) {
			return array();
		}

		$normalized = array();
		foreach ( $renames as $from => $to ) {
			if ( is_array( $to ) ) {
				$from_value = $to['from'] ?? $to['old'] ?? null;
				$to_value   = $to['to'] ?? $to['new'] ?? null;
			} else {
				$from_value = $from;
				$to_value   = $to;
			}

			if ( ! is_scalar( $from_value ) || ! is_scalar( $to_value ) ) {
				continue;
			}

			$normalized[] = array(
				'from' => self::normalize_plan_path( (string) $from_value ),
				'to'   => self::normalize_plan_path( (string) $to_value ),
			);
		}

		return $normalized;
	}

	/**
	 * Normalize local, production, and stored dependency paths for plan matching.
	 *
	 * @param mixed $path Path value.
	 *
	 * @return string Comparable path.
	 */
	private static function normalize_plan_path( mixed $path ): string {
		$path = wp_normalize_path( is_scalar( $path ) ? (string) $path : '' );
		$path = preg_replace( '#^\./#', '', $path ) ?? $path;

		if ( Page_Paths::is_portable( $path ) ) {
			return $path;
		}

		if ( preg_match( '#/(pages|assets|blocks|patterns|templates|inc)/(.+)$#', $path, $matches ) ) {
			return 'theme:' . $matches[1] . '/' . $matches[2];
		}

		if ( preg_match( '#^(pages|assets|blocks|patterns|templates|inc)/(.+)$#', ltrim( $path, '/' ), $matches ) ) {
			return 'theme:' . $matches[1] . '/' . $matches[2];
		}

		return $path;
	}

	/**
	 * Build the deterministic desired-inventory and deployment source identity.
	 *
	 * @param array  $desired Desired page fingerprint records.
	 * @param string $engine  Sync-engine fingerprint.
	 * @param array  $args    Reconciliation arguments.
	 *
	 * @return array<string, string> Source identity.
	 */
	private static function build_source_identity( array $desired, string $engine, array $args ): array {
		$inventory = array();
		foreach ( $desired as $name => $identity ) {
			$inventory[ (string) $name ] = array(
				'key'         => $identity['key'],
				'source'      => $identity['source'],
				'fingerprint' => $identity['fingerprint'],
			);
		}
		ksort( $inventory, SORT_STRING );

		$inventory_json = wp_json_encode( $inventory );
		$source         = isset( $args['source'] ) && is_array( $args['source'] ) ? $args['source'] : array();
		$identity       = array(
			'commit'            => isset( $source['commit'] ) && is_scalar( $source['commit'] ) ? (string) $source['commit'] : '',
			'dirtyHash'         => isset( $source['dirtyHash'] ) && is_scalar( $source['dirtyHash'] ) ? (string) $source['dirtyHash'] : '',
			'inventoryHash'     => hash( 'sha256', false === $inventory_json ? '' : $inventory_json ),
			'engineFingerprint' => $engine,
		);

		$identity_json    = wp_json_encode( $identity );
		$identity['hash'] = hash( 'sha256', false === $identity_json ? '' : $identity_json );

		return $identity;
	}

	/**
	 * Hydrate one discovered registry entry from its managed post.
	 *
	 * @param Page_Registry $registry  Registry.
	 * @param string        $name      Registry key.
	 * @param array         $page_data Page data.
	 * @param int           $post_id   Managed post ID.
	 *
	 * @return void
	 */
	private static function hydrate_registry_page( Page_Registry $registry, string $name, array $page_data, int $post_id ): void {
		$registry->set_synced_post( (string) $page_data['source_path'], $post_id );
		$registry->update_page_data( $name, 'post_id', $post_id );
		$registry->update_page_data( $name, 'post_parent', (int) get_post_field( 'post_parent', $post_id ) );
		$registry->update_page_data( $name, 'permalink', get_permalink( $post_id ) );
	}

	/**
	 * Register collection post types during WordPress bootstrap.
	 *
	 * Collection routes must also exist during arbitrary WP-CLI commands because
	 * those commands may rebuild rewrite rules. Generic CLI bootstrap reads the
	 * persistent manifest cache; explicit reconciliation refreshes it from disk.
	 *
	 * @return void
	 */
	public static function maybe_register_collection_post_types(): void {
		self::register_collection_post_types();
	}

	/**
	 * Register custom post types declared by page collection manifests.
	 *
	 * @param array<int, array>|null $collections      Explicitly discovered collections.
	 * @param bool                   $activate_rewrites Whether to persist a changed rewrite signature.
	 *
	 * @return void
	 */
	public static function register_collection_post_types( ?array $collections = null, bool $activate_rewrites = true ): void {
		self::register_collection_url_hooks();

		$collections ??= self::get_collection_manifests( self::should_refresh_collection_manifest_cache() );
		$registry      = Page_Registry::instance();

		foreach ( $collections as $collection ) {
			$slug = is_scalar( $collection['slug'] ?? null ) ? (string) $collection['slug'] : '';
			if ( '' !== $slug ) {
				$registry->register_collection( $slug, $collection );
			}

			self::register_collection_post_type( $collection );
			self::add_collection_rewrite_rules( $collection );
		}

		if ( $activate_rewrites ) {
			self::maybe_flush_collection_rewrite_rules( $collections );
		}
		self::set_collection_manifests_cache( $collections, false );
	}

	/**
	 * Register one collection post type when needed.
	 *
	 * @param array $collection Collection data.
	 *
	 * @return void
	 */
	private static function register_collection_post_type( array $collection ): void {
		$post_type = $collection['postType'] ?? 'page';

		if ( 'page' === $post_type || post_type_exists( $post_type ) ) {
			return;
		}

		$rewrite_slug = $collection['slug'] ?? $post_type;
		$args         = wp_parse_args(
			$collection['postTypeArgs'] ?? array(),
			array(
				'label'        => $collection['title'] ?? Page_Discovery::title_from_value( $collection['slug'] ?? $post_type ),
				'public'       => true,
				'hierarchical' => true,
				'show_in_rest' => true,
				'supports'     => array( 'title', 'editor', 'page-attributes', 'thumbnail', 'excerpt', 'revisions' ),
				'rewrite'      => array(
					'slug'       => $rewrite_slug,
					'with_front' => false,
				),
			)
		);

		if ( true === ( $args['rewrite'] ?? true ) ) {
			$args['rewrite'] = array(
				'slug'       => $rewrite_slug,
				'with_front' => false,
			);
		} elseif ( is_array( $args['rewrite'] ?? null ) ) {
			$args['rewrite'] = wp_parse_args(
				$args['rewrite'],
				array(
					'slug'       => $rewrite_slug,
					'with_front' => false,
				)
			);
		}

		/**
		 * Filter post type args for a page collection.
		 *
		 * @param array $args       Post type args.
		 * @param array $collection Collection data.
		 */
		$args = apply_filters( 'blockstudio/pages/collection_post_type_args', $args, $collection );

		register_post_type( $post_type, is_array( $args ) ? $args : array() );
	}

	/**
	 * Register URL hooks for collection CPT routing.
	 *
	 * @return void
	 */
	private static function register_collection_url_hooks(): void {
		if ( self::$collection_url_hooks_registered ) {
			return;
		}

		self::$collection_url_hooks_registered = true;

		add_filter( 'post_type_link', array( __CLASS__, 'filter_collection_post_type_link' ), 10, 2 );
		add_filter( 'query_vars', array( __CLASS__, 'register_collection_query_vars' ) );
		add_action( 'parse_request', array( __CLASS__, 'resolve_collection_request' ) );
		add_action( 'template_redirect', array( __CLASS__, 'redirect_legacy_collection_urls' ), 0 );
	}

	/**
	 * Add rewrite rules for a collection CPT.
	 *
	 * @param array $collection Collection data.
	 *
	 * @return void
	 */
	private static function add_collection_rewrite_rules( array $collection ): void {
		$post_type = isset( $collection['postType'] ) ? (string) $collection['postType'] : 'page';
		$slug      = isset( $collection['slug'] ) ? (string) $collection['slug'] : '';

		if ( 'page' === $post_type || '' === $slug || self::is_site_collection( $collection ) ) {
			return;
		}

		$base = preg_quote( trim( $slug, '/' ), '#' );

		add_rewrite_rule(
			'^' . $base . '/(.+?)/embed/?$',
			'index.php?blockstudio_collection=' . $slug . '&blockstudio_collection_path=$matches[1]&embed=true',
			'top'
		);

		add_rewrite_rule(
			'^' . $base . '/(.+?)/page/?([0-9]{1,})/?$',
			'index.php?blockstudio_collection=' . $slug . '&blockstudio_collection_path=$matches[1]&paged=$matches[2]',
			'top'
		);

		add_rewrite_rule(
			'^' . $base . '/(.+?)/feed/(feed|rdf|rss|rss2|atom)/?$',
			'index.php?blockstudio_collection=' . $slug . '&blockstudio_collection_path=$matches[1]&feed=$matches[2]',
			'top'
		);

		add_rewrite_rule(
			'^' . $base . '/(.+?)/(feed|rdf|rss|rss2|atom)/?$',
			'index.php?blockstudio_collection=' . $slug . '&blockstudio_collection_path=$matches[1]&feed=$matches[2]',
			'top'
		);

		add_rewrite_rule(
			'^' . $base . '/(?!(?:feed|rdf|rss|rss2|atom|page|embed)(?:/|$))(.+?)/?$',
			'index.php?blockstudio_collection=' . $slug . '&blockstudio_collection_path=$matches[1]',
			'top'
		);

		add_rewrite_rule(
			'^' . $base . '/?$',
			'index.php?blockstudio_collection=' . $slug . '&blockstudio_collection_path=.',
			'top'
		);

		add_rewrite_rule(
			'^' . $base . '/embed/?$',
			'index.php?blockstudio_collection=' . $slug . '&blockstudio_collection_path=.&embed=true',
			'top'
		);

		add_rewrite_rule(
			'^' . $base . '/page/?([0-9]{1,})/?$',
			'index.php?blockstudio_collection=' . $slug . '&blockstudio_collection_path=.&paged=$matches[1]',
			'top'
		);

		add_rewrite_rule(
			'^' . $base . '/feed/(feed|rdf|rss|rss2|atom)/?$',
			'index.php?blockstudio_collection=' . $slug . '&blockstudio_collection_path=.&feed=$matches[1]',
			'top'
		);

		add_rewrite_rule(
			'^' . $base . '/(feed|rdf|rss|rss2|atom)/?$',
			'index.php?blockstudio_collection=' . $slug . '&blockstudio_collection_path=.&feed=$matches[1]',
			'top'
		);
	}

	/**
	 * Flush rewrite rules when collection CPT routing changes.
	 *
	 * @param array $collections Collection data.
	 *
	 * @return void
	 */
	private static function maybe_flush_collection_rewrite_rules( array $collections ): void {
		$signature = self::collection_rewrite_signature( $collections );
		$option    = 'blockstudio_collection_post_types_signature';

		if ( get_option( $option ) === $signature ) {
			return;
		}

		update_option( $option, $signature, true );
		self::schedule_collection_rewrite_flush();
	}

	/**
	 * Flush rewrite rules after post types have registered.
	 *
	 * @return void
	 */
	private static function schedule_collection_rewrite_flush(): void {
		if ( did_action( 'wp_loaded' ) ) {
			flush_rewrite_rules( false );
			return;
		}

		if ( self::$collection_rewrite_flush_scheduled ) {
			return;
		}

		self::$collection_rewrite_flush_scheduled = true;

		add_action(
			'wp_loaded',
			static function (): void {
				flush_rewrite_rules( false );
				self::$collection_rewrite_flush_scheduled = false;
			}
		);
	}

	/**
	 * Build a stable signature for collection CPT routing.
	 *
	 * @param array $collections Collection data.
	 *
	 * @return string Signature.
	 */
	private static function collection_rewrite_signature( array $collections ): string {
		$items = array();

		foreach ( $collections as $collection ) {
			$post_type = isset( $collection['postType'] ) ? (string) $collection['postType'] : 'page';
			if ( 'page' === $post_type || self::is_site_collection( $collection ) ) {
				continue;
			}

			$items[] = array(
				'slug'         => (string) ( $collection['slug'] ?? '' ),
				'postType'     => $post_type,
				'postTypeArgs' => $collection['postTypeArgs'] ?? array(),
			);
		}

		usort(
			$items,
			static function ( array $a, array $b ): int {
				return ( $a['slug'] . ':' . $a['postType'] ) <=> ( $b['slug'] . ':' . $b['postType'] );
			}
		);

		$encoded = wp_json_encode( $items );

		return hash( 'sha256', false === $encoded ? '' : $encoded );
	}

	/**
	 * Register collection routing query vars.
	 *
	 * @param array $query_vars Query vars.
	 *
	 * @return array Query vars.
	 */
	public static function register_collection_query_vars( array $query_vars ): array {
		$query_vars[] = 'blockstudio_collection';
		$query_vars[] = 'blockstudio_collection_path';

		return $query_vars;
	}

	/**
	 * Filter permalinks for Blockstudio collection CPT pages.
	 *
	 * @param string   $post_link Permalink.
	 * @param \WP_Post $post      Post object.
	 *
	 * @return string Permalink.
	 */
	public static function filter_collection_post_type_link( string $post_link, \WP_Post $post ): string {
		$collection_slug = (string) get_post_meta( $post->ID, '_blockstudio_page_collection', true );

		if ( '' === $collection_slug ) {
			return $post_link;
		}

		$collection = self::get_collection_manifest( $collection_slug );

		if ( ! $collection || self::is_site_collection( $collection ) || 'page' === ( $collection['postType'] ?? 'page' ) || ( $collection['postType'] ?? '' ) !== $post->post_type ) {
			return $post_link;
		}

		$path = (string) get_post_meta( $post->ID, '_blockstudio_page_path', true );

		return self::collection_page_url( $collection_slug, '' === $path ? '.' : $path );
	}

	/**
	 * Resolve collection CPT requests by collection path.
	 *
	 * @param \WP $wp WordPress request object.
	 *
	 * @return void
	 */
	public static function resolve_collection_request( \WP $wp ): void {
		$collection_slug = isset( $wp->query_vars['blockstudio_collection'] ) ? sanitize_key( (string) $wp->query_vars['blockstudio_collection'] ) : '';
		$path            = isset( $wp->query_vars['blockstudio_collection_path'] ) ? (string) $wp->query_vars['blockstudio_collection_path'] : '';

		if ( '' === $collection_slug || '' === $path ) {
			return;
		}

		$path = self::normalize_collection_request_path( rawurldecode( $path ) );
		$post = self::find_collection_post_by_path( $collection_slug, $path );

		if ( ! $post ) {
			self::set_collection_request_404( $wp );
			return;
		}

		unset( $wp->query_vars['blockstudio_collection'], $wp->query_vars['blockstudio_collection_path'] );

		$wp->query_vars['p']         = $post->ID;
		$wp->query_vars['post_type'] = $post->post_type;
	}

	/**
	 * Mark an unresolved collection route as a deterministic 404.
	 *
	 * @param \WP $wp WordPress request object.
	 *
	 * @return void
	 */
	private static function set_collection_request_404( \WP $wp ): void {
		$wp->query_vars = array( 'error' => '404' );
	}

	/**
	 * Redirect legacy doubled collection CPT URLs to canonical URLs.
	 *
	 * @return void
	 */
	public static function redirect_legacy_collection_urls(): void {
		$relative = self::current_request_relative_path();

		if ( '' === $relative ) {
			return;
		}

		$is_markdown = str_ends_with( $relative, '.md' );
		$path        = $is_markdown ? substr( $relative, 0, -3 ) : trim( $relative, '/' );
		$segments    = array_values( array_filter( explode( '/', $path ), static fn ( string $segment ): bool => '' !== $segment ) );

		if ( count( $segments ) < 2 || $segments[0] !== $segments[1] ) {
			return;
		}

		$collection_slug = sanitize_key( $segments[0] );
		$collection      = self::get_collection_manifest( $collection_slug );

		if ( ! $collection || self::is_site_collection( $collection ) || 'page' === ( $collection['postType'] ?? 'page' ) ) {
			return;
		}

		$target_path = count( $segments ) > 2 ? implode( '/', array_slice( $segments, 2 ) ) : '.';
		$post        = self::find_collection_post_by_path( $collection_slug, $target_path, $is_markdown );

		if ( ! $post ) {
			return;
		}

		$target = self::collection_page_url( $collection_slug, $target_path, $is_markdown );

		if ( home_url( '/' . $relative ) === $target ) {
			return;
		}

		wp_safe_redirect( $target, 301 );
		exit;
	}

	/**
	 * Whether collection data describes a site collection.
	 *
	 * Site collections group pages that keep their WordPress page URLs, so no
	 * collection routing applies to them.
	 *
	 * @param array $collection Collection data.
	 *
	 * @return bool Whether the collection has site scope.
	 */
	private static function is_site_collection( array $collection ): bool {
		return 'site' === ( $collection['scope'] ?? 'collection' );
	}

	/**
	 * Find a collection manifest by slug.
	 *
	 * @param string $slug Collection slug.
	 *
	 * @return array|null Collection data.
	 */
	private static function get_collection_manifest( string $slug ): ?array {
		return self::get_collection_manifests_by_slug()[ $slug ] ?? null;
	}

	/**
	 * Get discovered collection manifests.
	 *
	 * @param bool $refresh Whether to refresh the cached manifests.
	 *
	 * @return array<int, array> Collection manifests.
	 */
	private static function get_collection_manifests( bool $refresh = false ): array {
		if ( ! $refresh && null !== self::$collection_manifests_cache ) {
			return self::$collection_manifests_cache;
		}

		$paths = self::get_paths();

		/** This filter is documented in init(). */
		$paths = apply_filters( 'blockstudio/pages/paths', $paths );

		if ( ! $refresh ) {
			$persisted = self::persisted_collection_manifests( $paths );

			if ( null !== $persisted ) {
				self::set_collection_manifests_cache( $persisted, false );
				return self::$collection_manifests_cache ?? array();
			}
		}

		$cache_key = self::collection_manifests_cache_key( $paths );

		if ( ! $refresh ) {
			$cached = wp_cache_get( $cache_key, 'blockstudio' );

			if ( self::collection_manifests_payload_fresh( $cached ) ) {
				self::set_collection_manifests_cache( $cached['collections'] );
				return self::$collection_manifests_cache ?? array();
			}

			$transient = get_transient( $cache_key );

			if ( self::collection_manifests_payload_fresh( $transient ) ) {
				self::set_collection_manifests_cache( $transient['collections'] );
				wp_cache_set( $cache_key, $transient, 'blockstudio', HOUR_IN_SECONDS );
				return self::$collection_manifests_cache ?? array();
			}
		}

		$sources     = Discovery_Sources::for_paths( 'pages', $paths );
		$collections = array();

		foreach ( $sources as $source ) {
			foreach ( Page_Discovery::discover_manifests( $source ) as $collection ) {
				$collections[] = $collection;
			}
		}

		self::set_collection_manifests_cache( $collections );

		return self::$collection_manifests_cache ?? array();
	}

	/**
	 * Check whether a persistent manifest payload is still trustworthy.
	 *
	 * This validates legacy object-cache and transient payloads used to seed
	 * durable runtime configuration during an upgrade. Once persisted, normal
	 * requests use that configuration until explicit reconciliation replaces it.
	 *
	 * @param mixed $payload Cached payload.
	 *
	 * @return bool Whether the payload may be served.
	 */
	private static function collection_manifests_payload_fresh( mixed $payload ): bool {
		if ( ! is_array( $payload ) || ! is_array( $payload['collections'] ?? null ) ) {
			return false;
		}

		$scanned_at = (int) ( $payload['scannedAt'] ?? 0 );
		$interval   = self::collection_manifest_scan_interval();
		$age        = time() - $scanned_at;

		if ( $age < 0 || $age >= $interval ) {
			return false;
		}

		return Build_Cache::is_watch_valid( is_array( $payload['watch'] ?? null ) ? $payload['watch'] : array() );
	}

	/**
	 * Get the collection manifest scan interval in seconds.
	 *
	 * The interval only bounds legacy cache payloads considered during a cold
	 * runtime bootstrap. It does not schedule recurring page-tree discovery.
	 *
	 * @return int Scan interval.
	 */
	private static function collection_manifest_scan_interval(): int {
		$environment = function_exists( 'wp_get_environment_type' ) ? wp_get_environment_type() : 'production';
		$default     = in_array( $environment, array( 'local', 'development' ), true ) ? 5 : 20;

		/**
		 * Filter the maximum age of a legacy manifest payload used at cold bootstrap.
		 *
		 * @since 7.5.0
		 *
		 * @param int $seconds Scan interval in seconds.
		 */
		return max( 1, (int) apply_filters( 'blockstudio/pages/manifest_scan_interval', $default ) );
	}

	/**
	 * Determine whether manifest caches should be refreshed from disk.
	 *
	 * @return bool Whether to bypass persistent manifest caches.
	 */
	private static function should_refresh_collection_manifest_cache(): bool {
		return self::$reconciling;
	}

	/**
	 * Get collection manifests indexed by slug.
	 *
	 * @return array<string, array> Collection manifests.
	 */
	private static function get_collection_manifests_by_slug(): array {
		if ( null !== self::$collection_manifests_by_slug_cache ) {
			return self::$collection_manifests_by_slug_cache;
		}

		self::set_collection_manifests_cache( self::get_collection_manifests(), false );

		return self::$collection_manifests_by_slug_cache ?? array();
	}

	/**
	 * Store collection manifests in request and persistent caches.
	 *
	 * @param array $collections Collection manifests.
	 * @param bool  $persistent  Whether to update persistent caches.
	 *
	 * @return void
	 */
	private static function set_collection_manifests_cache( array $collections, bool $persistent = true ): void {
		$indexed = array();

		foreach ( $collections as $collection ) {
			$slug = (string) ( $collection['slug'] ?? '' );

			if ( '' !== $slug ) {
				$indexed[ $slug ] = $collection;
			}
		}

		self::$collection_manifests_cache         = array_values( $collections );
		self::$collection_manifests_by_slug_cache = $indexed;

		if ( ! $persistent ) {
			return;
		}

		$paths = self::get_paths();

		/** This filter is documented in init(). */
		$paths = apply_filters( 'blockstudio/pages/paths', $paths );

		$watch_files = array();
		$watch_dirs  = $paths;

		foreach ( self::$collection_manifests_cache as $collection ) {
			if ( is_string( $collection['manifest_path'] ?? null ) && '' !== $collection['manifest_path'] ) {
				$watch_files[] = $collection['manifest_path'];
				$watch_dirs[]  = dirname( $collection['manifest_path'] );
			}
		}

		$payload = array(
			'collections' => self::$collection_manifests_cache,
			'context'     => Runtime_Context::hash( 'page-manifests', array( 'pages' ) ),
			'paths'       => self::normalize_collection_manifest_paths( $paths ),
			'watch'       => Build_Cache::create_watch_snapshot( $watch_files, $watch_dirs ),
			'scannedAt'   => time(),
		);

		$cache_key = self::collection_manifests_cache_key( $paths );
		wp_cache_set( $cache_key, $payload, 'blockstudio', HOUR_IN_SECONDS );
		set_transient( $cache_key, $payload, HOUR_IN_SECONDS );
		self::store_collection_option( self::COLLECTION_MANIFESTS_OPTION, $payload );
	}

	/**
	 * Persist collection configuration with WordPress's size-aware autoload policy.
	 *
	 * Explicit metadata lets an option grow or shrink after an in-place
	 * migration without deleting its value or locking in its old policy.
	 *
	 * @param string $option Option name.
	 * @param array  $value  Collection configuration.
	 * @return void
	 */
	private static function store_collection_option( string $option, array $value ): void {
		$autoload = wp_determine_option_autoload_value( $option, $value, maybe_serialize( $value ), null );
		update_option( $option, $value, in_array( $autoload, wp_autoload_values_to_autoload(), true ) );
	}

	/**
	 * Read request-time collection manifests persisted by explicit discovery.
	 *
	 * @param array $paths Configured page paths.
	 *
	 * @return array<int, array>|null Persisted manifests, or null when stale.
	 */
	private static function persisted_collection_manifests( array $paths ): ?array {
		$payload = get_option( self::COLLECTION_MANIFESTS_OPTION );

		if ( ! is_array( $payload ) || ! is_array( $payload['collections'] ?? null ) ) {
			return null;
		}

		if (
			( $payload['context'] ?? null ) !== Runtime_Context::hash( 'page-manifests', array( 'pages' ) )
			|| ( $payload['paths'] ?? null ) !== self::normalize_collection_manifest_paths( $paths )
		) {
			return null;
		}

		return array_values(
			array_filter(
				$payload['collections'],
				'is_array'
			)
		);
	}

	/**
	 * Normalize page paths for persisted collection configuration.
	 *
	 * @param array $paths Configured page paths.
	 *
	 * @return array<int, string> Normalized paths.
	 */
	private static function normalize_collection_manifest_paths( array $paths ): array {
		return array_values(
			array_filter(
				array_map(
					static fn ( mixed $path ): string => is_scalar( $path ) ? wp_normalize_path( (string) $path ) : '',
					$paths
				)
			)
		);
	}

	/**
	 * Build a persistent collection manifest cache key.
	 *
	 * @param array $paths Discovery paths.
	 *
	 * @return string Cache key.
	 */
	private static function collection_manifests_cache_key( array $paths ): string {
		$paths = array_values(
			array_map(
				static fn ( mixed $path ): string => is_scalar( $path ) ? wp_normalize_path( (string) $path ) : '',
				$paths
			)
		);

		$encoded = wp_json_encode(
			array(
				'paths'     => $paths,
				'signature' => (string) get_option( 'blockstudio_collection_post_types_signature', '' ),
				'context'   => Runtime_Context::hash( 'page-manifests', array( 'pages' ) ),
			)
		);

		return 'blockstudio_collection_manifests_' . md5( false === $encoded ? '' : $encoded );
	}

	/**
	 * Find a synced collection post by logical collection path.
	 *
	 * @param string $collection_slug Collection slug.
	 * @param string $path            Logical collection path.
	 * @param bool   $markdown_only   Require a markdown source file.
	 *
	 * @return \WP_Post|null Post object.
	 */
	private static function find_collection_post_by_path( string $collection_slug, string $path, bool $markdown_only = false ): ?\WP_Post {
		$collection = self::get_collection_manifest( $collection_slug );

		if ( ! $collection || self::is_site_collection( $collection ) ) {
			return null;
		}

		$post_type = (string) ( $collection['postType'] ?? 'page' );
		$path      = self::normalize_collection_request_path( $path );
		$meta      = array(
			'relation' => 'AND',
			array(
				'key'   => '_blockstudio_page_collection',
				'value' => $collection_slug,
			),
			array(
				'key'   => '_blockstudio_page_path',
				'value' => $path,
			),
		);

		if ( $markdown_only ) {
			$meta[] = array(
				'key'   => '_blockstudio_page_content_type',
				'value' => 'markdown',
			);
		}

		$posts = get_posts(
			array(
				'meta_key'       => '_blockstudio_page_route', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'     => $collection_slug . ':' . $path, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'post_type'      => $post_type,
				'posts_per_page' => 1,
				'post_status'    => 'any',
			)
		);

		if ( ! empty( $posts ) && $posts[0] instanceof \WP_Post ) {
			return $posts[0];
		}

		$posts = get_posts(
			array(
				'meta_query'     => $meta, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'post_type'      => $post_type,
				'posts_per_page' => 1,
				'post_status'    => 'any',
			)
		);

		return ! empty( $posts ) && $posts[0] instanceof \WP_Post ? $posts[0] : null;
	}

	/**
	 * Find a synced collection post by request-relative path.
	 *
	 * @param string $relative_path Request path without home path.
	 * @param bool   $markdown_only Require a markdown source file.
	 *
	 * @return \WP_Post|null Post object.
	 */
	private static function find_collection_post_by_relative_path( string $relative_path, bool $markdown_only = false ): ?\WP_Post {
		$relative_path = trim( $relative_path, '/' );

		foreach ( self::get_collection_manifests() as $collection ) {
			$slug = (string) ( $collection['slug'] ?? '' );

			if ( '' === $slug || self::is_site_collection( $collection ) ) {
				continue;
			}

			if ( $relative_path === $slug ) {
				return self::find_collection_post_by_path( $slug, '.', $markdown_only );
			}

			if ( str_starts_with( $relative_path, $slug . '/' ) ) {
				return self::find_collection_post_by_path( $slug, substr( $relative_path, strlen( $slug ) + 1 ), $markdown_only );
			}
		}

		return null;
	}

	/**
	 * Build a canonical collection page URL.
	 *
	 * @param string $collection_slug Collection slug.
	 * @param string $path            Logical collection path.
	 * @param bool   $markdown        Whether to build the raw markdown URL.
	 *
	 * @return string URL.
	 */
	private static function collection_page_url( string $collection_slug, string $path, bool $markdown = false ): string {
		$path     = self::normalize_collection_request_path( $path );
		$relative = $collection_slug;

		if ( '.' !== $path ) {
			$relative .= '/' . $path;
		}

		if ( $markdown ) {
			return home_url( '/' . $relative . '.md' );
		}

		return home_url( user_trailingslashit( '/' . $relative ) );
	}

	/**
	 * Normalize a collection request path.
	 *
	 * @param string $path Raw path.
	 *
	 * @return string Logical path.
	 */
	private static function normalize_collection_request_path( string $path ): string {
		$path = trim( wp_normalize_path( $path ), '/' );

		return '' === $path ? '.' : $path;
	}

	/**
	 * Get the current request path relative to home_url().
	 *
	 * @return string Relative path.
	 */
	private static function current_request_relative_path(): string {
		$request_path = (string) wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ) ), PHP_URL_PATH );
		$home_path    = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
		$relative     = trim( rawurldecode( $request_path ), '/' );

		if ( '' !== $home_path && 0 === strpos( $relative, $home_path . '/' ) ) {
			return substr( $relative, strlen( $home_path ) + 1 );
		}

		if ( $relative === $home_path ) {
			return '';
		}

		return $relative;
	}

	/**
	 * Get default pages paths.
	 *
	 * @return array<string> Array of directory paths.
	 */
	public static function get_paths(): array {
		return Utils::theme_subdir_paths( 'pages' );
	}

	/**
	 * Register hooks for template-for functionality.
	 *
	 * @return void
	 */
	private static function register_template_for_hooks(): void {
		if ( self::$hooks_registered ) {
			return;
		}

		self::$hooks_registered = true;

		add_filter(
			'register_post_type_args',
			array( __CLASS__, 'filter_template_for_post_type_args' ),
			10,
			2
		);
	}

	/**
	 * Apply persisted file-backed templates while a post type is registered.
	 *
	 * @param array  $args      Post type registration arguments.
	 * @param string $post_type Post type name.
	 *
	 * @return array Filtered registration arguments.
	 */
	public static function filter_template_for_post_type_args( array $args, string $post_type ): array {
		$configuration = self::template_for_configuration();
		$template      = $configuration[ $post_type ] ?? null;

		if ( ! is_array( $template ) || ! is_array( $template['template'] ?? null ) ) {
			return $args;
		}

		$args['template']      = $template['template'];
		$args['template_lock'] = $template['templateLock'] ?? false;

		return $args;
	}

	/**
	 * Apply persisted templates to post types registered before Pages::init().
	 *
	 * @return void
	 */
	private static function apply_template_for_to_registered_post_types(): void {
		foreach ( self::template_for_configuration() as $post_type => $template ) {
			$post_type_object = get_post_type_object( (string) $post_type );

			if ( ! $post_type_object || ! is_array( $template['template'] ?? null ) ) {
				continue;
			}

			$post_type_object->template      = $template['template'];
			$post_type_object->template_lock = $template['templateLock'] ?? false;
		}
	}

	/**
	 * Compile and persist post type templates during explicit reconciliation.
	 *
	 * @param Page_Registry $registry Discovered page registry.
	 *
	 * @return void
	 */
	private static function store_template_for_configuration( Page_Registry $registry ): void {
		$parser        = Html_Parser::from_settings();
		$configuration = array();

		foreach ( $registry->get_all_template_for() as $post_type => $template_page ) {
			$template = self::build_post_type_template( $parser, $template_page );

			if ( null === $template ) {
				continue;
			}

			$configuration[ (string) $post_type ] = array(
				'template'     => $template,
				'templateLock' => $template_page['templateLock'] ?? false,
			);
		}

		self::store_collection_option( self::TEMPLATE_FOR_OPTION, $configuration );
	}

	/**
	 * Prepare request-time post types for an explicit synchronization.
	 *
	 * This deliberately does not persist configuration or advance the rewrite
	 * signature. A failed synchronization must not activate a partial runtime
	 * configuration for later requests.
	 *
	 * @param Page_Registry $registry Discovered page registry.
	 *
	 * @return void
	 */
	private static function prepare_runtime_configuration( Page_Registry $registry ): void {
		$collections = array_values( $registry->get_collections() );

		self::set_collection_manifests_cache( $collections, false );
		self::register_collection_post_types( $collections, false );
	}

	/**
	 * Persist and activate configuration after a successful explicit synchronization.
	 *
	 * @param Page_Registry $registry Discovered page registry.
	 *
	 * @return void
	 */
	private static function persist_runtime_configuration( Page_Registry $registry ): void {
		$collections = array_values( $registry->get_collections() );

		self::set_collection_manifests_cache( $collections );
		self::register_collection_post_types( $collections );
		self::store_template_for_configuration( $registry );
		self::register_template_for_hooks();
		self::apply_template_for_to_registered_post_types();
	}

	/**
	 * Read compiled post type templates without discovering page sources.
	 *
	 * @return array<string, array> Templates indexed by post type.
	 */
	private static function template_for_configuration(): array {
		$configuration = get_option( self::TEMPLATE_FOR_OPTION, array() );

		return is_array( $configuration ) ? $configuration : array();
	}

	/**
	 * Build a post type template array from a page's template file.
	 *
	 * Parses the HTML template and converts parsed blocks to the
	 * WordPress post type template format: [blockName, attrs, innerBlocks].
	 *
	 * @param Html_Parser $parser        The HTML parser instance.
	 * @param array       $template_page The template page data.
	 *
	 * @return array|null The template array or null on failure.
	 */
	private static function build_post_type_template( Html_Parser $parser, array $template_page ): ?array {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading local template file.
		$template_content = file_get_contents( $template_page['template_path'] );

		if ( false === $template_content ) {
			return null;
		}

		if ( 'markdown' === ( $template_page['contentType'] ?? '' ) ) {
			$parts            = Page_Markdown::split_frontmatter( $template_content );
			$template_content = Page_Markdown::to_html( $parts['body'] );
		}

		$blocks = $parser->parse_to_array( $template_content );

		return self::blocks_to_template( $blocks );
	}

	/**
	 * Convert parsed blocks to WordPress post type template format.
	 *
	 * WordPress expects: [ [blockName, attrs, innerBlocks], ... ]
	 * parse_to_array returns: [ ['blockName' => ..., 'attrs' => ..., ...], ... ]
	 *
	 * Blocks like core/heading and core/paragraph store their text in innerHTML,
	 * but the template format needs it in attrs['content'].
	 *
	 * @param array $blocks Parsed blocks from Html_Parser.
	 *
	 * @return array Template-format blocks.
	 */
	private static function blocks_to_template( array $blocks ): array {
		$template = array();

		foreach ( $blocks as $block ) {
			$attrs = $block['attrs'];
			$inner = ! empty( $block['innerBlocks'] )
				? self::blocks_to_template( $block['innerBlocks'] )
				: array();

			// WordPress template format needs text in attrs['content'], not innerHTML.
			if ( ! isset( $attrs['content'] ) && ! empty( $block['innerHTML'] ) ) {
				$content = self::extract_block_content( $block['innerHTML'] );

				if ( '' !== $content ) {
					$attrs['content'] = $content;
				}
			}

			$template[] = array( $block['blockName'], $attrs, $inner );
		}

		return $template;
	}

	/**
	 * Extract inner text content from block innerHTML markup.
	 *
	 * Strips the outermost HTML tag wrapper to get the rich-text content.
	 * E.g. '<h1 class="wp-block-heading">Title</h1>' → 'Title'
	 *
	 * @param string $inner_html The block innerHTML.
	 *
	 * @return string The extracted content.
	 */
	private static function extract_block_content( string $inner_html ): string {
		$inner_html = trim( $inner_html );

		if ( preg_match( '/^<[^>]+>(.*)<\/[^>]+>$/s', $inner_html, $matches ) ) {
			return $matches[1];
		}

		return '';
	}

	/**
	 * Register hooks for template lock on individual posts.
	 *
	 * @return void
	 */
	private static function register_template_lock_hooks(): void {
		add_filter(
			'block_editor_settings_all',
			function ( array $settings, \WP_Block_Editor_Context $context ): array {
				if ( empty( $context->post ) ) {
					return $settings;
				}

				$template_lock = get_post_meta( $context->post->ID, '_blockstudio_template_lock', true );

				if ( empty( $template_lock ) ) {
					return $settings;
				}

				$settings['templateLock']  = $template_lock;
				$settings['canLockBlocks'] = false;

				return $settings;
			},
			10,
			2
		);
	}

	/**
	 * Register hooks for block editing mode support.
	 *
	 * @return void
	 */
	private static function register_block_editing_mode_hooks(): void {
		add_filter(
			'block_editor_settings_all',
			function ( array $settings, \WP_Block_Editor_Context $context ): array {
				if ( empty( $context->post ) ) {
					return $settings;
				}

				$block_editing_mode = get_post_meta( $context->post->ID, '_blockstudio_block_editing_mode', true );

				if ( ! empty( $block_editing_mode ) ) {
					$settings['blockstudioBlockEditingMode'] = $block_editing_mode;
				}

				return $settings;
			},
			10,
			2
		);

		add_action(
			'enqueue_block_editor_assets',
			function (): void {
				$asset_file = BLOCKSTUDIO_DIR . '/includes/admin/assets/pages/index.asset.php';

				if ( ! file_exists( $asset_file ) ) {
					return;
				}

				$asset = include $asset_file;

				wp_enqueue_script(
					'blockstudio-pages',
					BLOCKSTUDIO_URL . 'includes/admin/assets/pages/index.js',
					$asset['dependencies'],
					$asset['version'],
					true
				);
			}
		);
	}

	/**
	 * Register frontend layout rendering.
	 *
	 * @return void
	 */
	private static function register_runtime_hooks(): void {
		if ( self::$runtime_hooks_registered ) {
			return;
		}
		self::$runtime_hooks_registered = true;
		self::register_template_lock_hooks();
		self::register_block_editing_mode_hooks();
		add_filter( 'the_content', array( __CLASS__, 'render_layout_content' ), 20 );
		add_action( 'template_redirect', array( __CLASS__, 'serve_markdown' ), 1 );
	}

	/**
	 * Serve the raw markdown source for a markdown-backed page.
	 *
	 * Responds when the request appends `.md` to a page permalink or sends an
	 * `Accept: text/markdown` header, for any synced page whose content is a
	 * markdown file, so documentation pages are readable by agents and tools.
	 *
	 * @return void
	 */
	public static function serve_markdown(): void {
		if ( ! apply_filters( 'blockstudio/pages/serve_markdown', true ) ) {
			return;
		}

		$method = strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ) );
		if ( ! in_array( $method, array( 'GET', 'HEAD' ), true ) ) {
			return;
		}

		$accept       = sanitize_text_field( wp_unslash( $_SERVER['HTTP_ACCEPT'] ?? '' ) );
		$wants_accept = false !== stripos( $accept, 'text/markdown' );
		$uri_path     = (string) wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ) ), PHP_URL_PATH );
		$is_md_ext    = '.md' === substr( $uri_path, -3 );

		if ( ! $wants_accept && ! $is_md_ext ) {
			// The HTML of a page that also answers Accept: text/markdown is one
			// representation of two, so shared caches must key on Accept.
			if ( ! headers_sent() && self::negotiates_markdown( (int) get_queried_object_id() ) ) {
				header( 'Vary: Accept', false );
			}

			return;
		}

		$post     = null;
		$relative = '';
		if ( $is_md_ext ) {
			$relative = (string) preg_replace( '/\.md$/', '', self::current_request_relative_path() );
			$post     = self::find_collection_post_by_relative_path( $relative, true );

			if ( ! $post ) {
				$post = get_page_by_path( $relative, OBJECT, get_post_types() );
			}
		} else {
			$queried = (int) get_queried_object_id();
			$post    = $queried > 0 ? get_post( $queried ) : null;
		}

		$claims_404 = $is_md_ext && self::path_is_in_collection( $relative );

		$file = $post ? Page_Paths::from_meta( $post->ID, '_blockstudio_page_content_path' ) : '';
		if ( ! $post || ! self::can_serve_markdown_post( $post ) ) {
			if ( $claims_404 ) {
				self::serve_markdown_not_found();
			}
			return;
		}

		if ( '' === $file || ! is_file( $file ) ) {
			if ( $claims_404 ) {
				self::serve_markdown_not_found();
			}
			return;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$markdown = file_get_contents( $file );
		if ( false === $markdown ) {
			return;
		}

		$parts    = Page_Markdown::split_frontmatter( (string) $markdown );
		$markdown = ltrim( (string) $parts['body'] );

		nocache_headers();
		status_header( 200 );
		foreach ( self::markdown_response_headers( $wants_accept, self::canonical_url_for_markdown_post( $post ), $markdown ) as $line => $replace ) {
			header( $line, $replace );
		}

		if ( 'HEAD' !== $method ) {
			echo $markdown; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		exit;
	}

	/**
	 * Headers of a raw Markdown response, mapped to whether each replaces an
	 * earlier header of the same name.
	 *
	 * A response negotiated through `Accept` is one of two representations of
	 * the page URL, so it varies on `Accept` like the HTML does.
	 *
	 * @param bool   $negotiated Whether the request asked through `Accept`.
	 * @param string $canonical  Canonical HTML URL, or an empty string.
	 * @param string $markdown   Source Markdown, without frontmatter.
	 *
	 * @return array<string,bool> Header lines.
	 */
	private static function markdown_response_headers( bool $negotiated, string $canonical, string $markdown ): array {
		$headers = array(
			'Content-Type: text/markdown; charset=utf-8' => true,
			'X-Robots-Tag: noindex'                      => true,
			'X-Markdown-Tokens: ' . (int) ceil( mb_strlen( $markdown, 'UTF-8' ) / 4 ) => true,
		);

		if ( $negotiated ) {
			$headers['Vary: Accept'] = false;
		}

		if ( '' !== $canonical ) {
			$headers[ 'Link: <' . esc_url_raw( $canonical ) . '>; rel="canonical"' ] = false;
		}

		return $headers;
	}

	/**
	 * Whether a page answers `Accept: text/markdown` with its source Markdown.
	 *
	 * @since 7.7.0
	 *
	 * @param int $post_id Post ID.
	 *
	 * @return bool Whether the page has a readable Markdown source and raw Markdown serving is on.
	 */
	public static function negotiates_markdown( int $post_id ): bool {
		if ( $post_id <= 0 || ! apply_filters( 'blockstudio/pages/serve_markdown', true ) ) {
			return false;
		}

		$post = get_post( $post_id );
		if ( ! $post instanceof \WP_Post || ! self::can_serve_markdown_post( $post ) ) {
			return false;
		}

		$file = Page_Paths::from_meta( $post_id, '_blockstudio_page_content_path' );

		return '' !== $file && is_file( $file );
	}

	/**
	 * Check whether a raw markdown response may expose this post source.
	 *
	 * @param \WP_Post $post Post object.
	 *
	 * @return bool
	 */
	private static function can_serve_markdown_post( \WP_Post $post ): bool {
		if ( '' !== (string) $post->post_password ) {
			return current_user_can( 'read_post', $post->ID );
		}

		return is_post_publicly_viewable( $post ) || current_user_can( 'read_post', $post->ID );
	}

	/**
	 * Whether a relative request path falls inside a known page collection.
	 *
	 * Without this the unresolved-markdown 404 below claimed every `.md` URL
	 * on the site, including on installs with no markdown pages at all, and
	 * exited before anything else could respond. A `.md` path outside every
	 * collection belongs to the rest of the site.
	 *
	 * @param string $relative_path Relative request path with the extension removed.
	 *
	 * @return bool Whether a collection owns the path.
	 */
	private static function path_is_in_collection( string $relative_path ): bool {
		$relative_path = trim( $relative_path, '/' );

		if ( '' === $relative_path ) {
			return false;
		}

		foreach ( self::get_collection_manifests() as $collection ) {
			$slug = trim( (string) ( $collection['slug'] ?? '' ), '/' );

			if ( '' === $slug || self::is_site_collection( $collection ) ) {
				continue;
			}

			if ( $relative_path === $slug || str_starts_with( $relative_path, $slug . '/' ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Send a real 404 response for an unresolved raw markdown route.
	 *
	 * @return void
	 */
	private static function serve_markdown_not_found(): void {
		global $wp_query;

		if ( $wp_query instanceof \WP_Query ) {
			$wp_query->set_404();
		}

		status_header( 404 );
		nocache_headers();
		if ( 'HEAD' === strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ) ) ) {
			exit;
		}

		$template = get_404_template();

		if ( $template ) {
			include $template;
		}

		exit;
	}

	/**
	 * Build the canonical HTML URL for a markdown source response.
	 *
	 * @param \WP_Post|null $post Post object.
	 *
	 * @return string Canonical URL.
	 */
	private static function canonical_url_for_markdown_post( ?\WP_Post $post ): string {
		if ( ! $post ) {
			return '';
		}

		$collection_slug = (string) get_post_meta( $post->ID, '_blockstudio_page_collection', true );
		$path            = (string) get_post_meta( $post->ID, '_blockstudio_page_path', true );
		$collection      = '' !== $collection_slug ? self::get_collection_manifest( $collection_slug ) : null;

		if ( '' !== $collection_slug && ! ( is_array( $collection ) && self::is_site_collection( $collection ) ) ) {
			return self::collection_page_url( $collection_slug, '' === $path ? '.' : $path );
		}

		$permalink = get_permalink( $post );

		return is_string( $permalink ) ? $permalink : '';
	}

	/**
	 * Render a page layout around arbitrary content.
	 *
	 * This is the programmatic counterpart to the frontend `the_content`
	 * integration. It exposes the same `page_content()` and `current_page()`
	 * context to `layout.php` without requiring a singular WordPress request.
	 * A renderer layout, such as `layout.tsx`, is rendered by its registered
	 * page renderer with the content as its slot and an optional
	 * `layout.data.php` beside it as its data loader.
	 *
	 * @since 7.6.0
	 *
	 * @param string $content     Rendered page content.
	 * @param array  $page        Canonical page data.
	 * @param string $layout_path Optional explicit layout path.
	 *
	 * @return string Rendered layout, or the original content when unavailable.
	 */
	public static function render_layout( string $content, array $page, string $layout_path = '' ): string {
		if ( '' === $layout_path ) {
			$layout_path = is_string( $page['layout_path'] ?? null )
				? $page['layout_path']
				: '';
		}

		$layout_path = Page_Paths::resolve( $layout_path );
		if ( '' === $layout_path || ! is_file( $layout_path ) ) {
			return $content;
		}

		$renderer = self::layout_renderer( $layout_path, $page );

		if ( null === $renderer && 'php' !== strtolower( pathinfo( $layout_path, PATHINFO_EXTENSION ) ) ) {
			/** This action is documented in includes/classes/pages.php */
			do_action( 'blockstudio/pages/layout_error', new \RuntimeException( sprintf( 'No registered page renderer handles the layout %s.', basename( $layout_path ) ) ), $layout_path, $page );

			return $content;
		}

		$previous_rendering_layout = self::$rendering_layout;
		$previous_current_page     = self::$current_page;
		$previous_page_content     = self::$current_page_content;
		$initial_buffer_level      = ob_get_level();

		try {
			self::$rendering_layout     = true;
			self::$current_page         = $page;
			self::$current_page_content = $content;

			if ( null !== $renderer ) {
				return self::render_renderer_layout( $content, $page, $layout_path, $renderer );
			}

			ob_start();
			include $layout_path;
			$rendered = ob_get_clean();

			return false === $rendered ? $content : $rendered;
		} catch ( \Throwable $throwable ) {
			while ( ob_get_level() > $initial_buffer_level ) {
				ob_end_clean();
			}

			/**
			 * Fires when a programmatic page layout cannot be rendered.
			 *
			 * @since 7.6.0
			 *
			 * @param \Throwable $throwable  Rendering failure.
			 * @param string     $layout_path Layout file.
			 * @param array      $page         Canonical page data.
			 */
			do_action( 'blockstudio/pages/layout_error', $throwable, $layout_path, $page );

			return $content;
		} finally {
			self::$rendering_layout     = $previous_rendering_layout;
			self::$current_page         = $previous_current_page;
			self::$current_page_content = $previous_page_content;
		}
	}

	/**
	 * Find the renderer of a layout file.
	 *
	 * @param string $layout_path Layout path.
	 * @param array  $page        Page data.
	 *
	 * @return string|null Renderer id, or null for a PHP layout.
	 */
	private static function layout_renderer( string $layout_path, array $page ): ?string {
		if ( 'layout.php' === basename( $layout_path ) ) {
			return null;
		}

		$renderer = Page_Renderers::for_layout( $layout_path );

		if ( null === $renderer && is_string( $page['layout_renderer'] ?? null ) && '' !== $page['layout_renderer'] && null !== Page_Renderers::get( $page['layout_renderer'] ) ) {
			$renderer = $page['layout_renderer'];
		}

		return $renderer;
	}

	/**
	 * Render a renderer layout around page content.
	 *
	 * @param string $content     Rendered page content.
	 * @param array  $page        Page data.
	 * @param string $layout_path Layout entry.
	 * @param string $renderer    Renderer id.
	 *
	 * @return string Rendered layout.
	 */
	private static function render_renderer_layout( string $content, array $page, string $layout_path, string $renderer ): string {
		$data   = wp_normalize_path( dirname( $layout_path ) . '/layout.data.php' );
		$data   = is_file( $data ) ? $data : null;
		$result = Page_Renderers::render(
			array(
				'kind'     => 'layout',
				'renderer' => $renderer,
				'entry'    => $layout_path,
				'data'     => $data,
				'page'     => $page,
				'post_id'  => isset( $page['post_id'] ) && is_numeric( $page['post_id'] ) ? (int) $page['post_id'] : 0,
				'slot'     => $content,
				'context'  => Page_Component::request_context(),
			)
		);

		Static_Prerender_Runtime::record_dependencies( array_merge( $result['dependencies'], array_filter( array( $layout_path, $data ) ) ) );

		$owner = is_scalar( $page['key'] ?? null ) && '' !== (string) $page['key'] ? (string) $page['key'] : md5( $layout_path );

		return Page_Component::with_assets( 'layout-' . $owner, $result['assets'] ) . $result['html'];
	}

	/**
	 * Render collection layout.php around frontend page content.
	 *
	 * @param string $content Original post content.
	 *
	 * @return string Content.
	 */
	public static function render_layout_content( string $content ): string {
		if ( is_admin() || self::$rendering_layout || ! is_singular() || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}

		$post_id = (int) get_the_ID();

		if ( $post_id <= 0 ) {
			return $content;
		}

		$layout_path = Page_Paths::from_meta( $post_id, '_blockstudio_page_layout' );

		if ( '' === $layout_path || ! file_exists( $layout_path ) ) {
			return $content;
		}

		$page = self::page_for_post_id( $post_id );

		return self::render_layout( $content, is_array( $page ) ? $page : array(), $layout_path );
	}

	/**
	 * Get the content currently being wrapped by a page layout.
	 *
	 * @return string Page content.
	 */
	public static function page_content(): string {
		return self::$current_page_content;
	}

	/**
	 * Get current Blockstudio page data.
	 *
	 * @return array|null Page data.
	 */
	public static function current_page(): ?array {
		if ( null !== self::$current_page ) {
			return self::$current_page;
		}

		$post_id = (int) get_queried_object_id();

		return $post_id > 0 ? self::page_for_post_id( $post_id ) : null;
	}

	/**
	 * Get Blockstudio page data by post ID.
	 *
	 * @param int $post_id Post ID.
	 *
	 * @return array|null Page data.
	 */
	public static function page_for_post_id( int $post_id ): ?array {
		return Page_Registry::instance()->get_page_by_post_id( $post_id );
	}

	/**
	 * Get all registered pages.
	 *
	 * @param string|null $collection Optional collection slug.
	 *
	 * @return array<string, array> The pages.
	 */
	public static function pages( ?string $collection = null ): array {
		$registry = Page_Registry::instance();

		return null === $collection ? $registry->get_pages() : $registry->in_collection( $collection );
	}

	/**
	 * Discover the current page sources without synchronizing WordPress posts.
	 *
	 * Canvas and other read-only consumers need the source-backed registry even
	 * when the ordinary frontend registry was hydrated from persisted posts.
	 * Existing post IDs and permalinks are merged back into matching discovered
	 * records without writing content or advancing reconciliation state.
	 *
	 * @since 7.6.0
	 *
	 * @return array<string, array> Source-backed pages.
	 */
	public static function discover(): array {
		$registry = Page_Registry::instance();

		if ( array() !== $registry->get_paths() ) {
			self::hydrate_source_registry_pages( $registry );

			return $registry->get_registered_pages();
		}

		$persisted = $registry->get_pages();
		$registry  = self::discover_registry();

		foreach ( $registry->get_registered_pages() as $name => $page_data ) {
			$key      = is_string( $page_data['key'] ?? null ) ? $page_data['key'] : (string) $name;
			$existing = is_array( $persisted[ $key ] ?? null )
				? $persisted[ $key ]
				: ( is_array( $persisted[ $name ] ?? null ) ? $persisted[ $name ] : array() );
			$post_id  = isset( $existing['post_id'] ) && is_numeric( $existing['post_id'] )
				? (int) $existing['post_id']
				: 0;

			if ( $post_id > 0 ) {
				self::hydrate_registry_page( $registry, (string) $name, $page_data, $post_id );
			}
		}

		return $registry->get_registered_pages();
	}

	/**
	 * Merge managed post identity into an already source-backed registry.
	 *
	 * Logical discovery sources can populate the registry before Canvas asks for
	 * pages. The registry then deliberately skips lazy database hydration because
	 * its source records are already present, so resolve their stable keys or
	 * source identities against the existing managed post inventory without
	 * synchronizing content.
	 *
	 * @param Page_Registry $registry Source-backed registry.
	 *
	 * @return void
	 */
	private static function hydrate_source_registry_pages( Page_Registry $registry ): void {
		$pages = $registry->get_registered_pages();

		if ( array() === $pages ) {
			return;
		}

		$unresolved = array_filter(
			$pages,
			static fn ( array $page ): bool => ! isset( $page['post_id'] )
				|| ! is_numeric( $page['post_id'] )
				|| (int) $page['post_id'] <= 0
		);

		if ( array() === $unresolved ) {
			return;
		}

		$indexes = self::managed_post_indexes( ( new Page_Sync() )->managed_posts() );

		foreach ( $unresolved as $name => $page_data ) {
			$key        = is_scalar( $page_data['key'] ?? null )
				? (string) $page_data['key']
				: (string) $name;
			$source     = is_scalar( $page_data['source_path'] ?? null )
				? (string) $page_data['source_path']
				: '';
			$candidates = array_merge(
				$indexes['key'][ $key ] ?? array(),
				'' !== $source ? ( $indexes['source'][ $source ] ?? array() ) : array()
			);

			foreach ( $candidates as $post ) {
				if ( ! $post instanceof \WP_Post ) {
					continue;
				}

				self::hydrate_registry_page( $registry, (string) $name, $page_data, $post->ID );
				break;
			}
		}
	}

	/**
	 * Get pages in a collection.
	 *
	 * @param string $collection Collection slug.
	 *
	 * @return array<string, array> Pages.
	 */
	public static function in_collection( string $collection ): array {
		return Page_Registry::instance()->in_collection( $collection );
	}

	/**
	 * Get a nested page tree.
	 *
	 * @param string|null $collection Optional collection slug.
	 *
	 * @return array<int, array> Page tree.
	 */
	public static function tree( ?string $collection = null ): array {
		return Page_Registry::instance()->tree( $collection );
	}

	/**
	 * Get direct child pages.
	 *
	 * @param string      $name       Page name or key.
	 * @param string|null $collection Optional collection slug.
	 *
	 * @return array<string, array> Child pages.
	 */
	public static function children( string $name, ?string $collection = null ): array {
		return Page_Registry::instance()->children( $name, $collection );
	}

	/**
	 * Get collection data.
	 *
	 * @param string $collection Collection slug.
	 *
	 * @return array|null Collection data.
	 */
	public static function collection( string $collection ): ?array {
		return Page_Registry::instance()->get_collection( $collection );
	}

	/**
	 * Get a page by name.
	 *
	 * @param string $name The page name.
	 *
	 * @return array|null The page data or null.
	 */
	public static function get_page( string $name ): ?array {
		return Page_Registry::instance()->get_page( $name );
	}

	/**
	 * Get synced post ID for a page.
	 *
	 * @param string $name The page name.
	 *
	 * @return int|null The post ID or null.
	 */
	public static function get_post_id( string $name ): ?int {
		$page = Page_Registry::instance()->get_page( $name );

		return $page['post_id'] ?? null;
	}

	/**
	 * Get page discovery and sync errors.
	 *
	 * @since 7.6.0
	 *
	 * @return array<int, array> Errors.
	 */
	public static function errors(): array {
		return Page_Registry::instance()->get_errors();
	}

	/**
	 * Force sync all pages.
	 *
	 * @return array<string, int|\WP_Error> Results indexed by page name.
	 */
	public static function force_sync_all(): array {
		$results  = array();
		$registry = self::discover_registry();
		$sync     = new Page_Sync();
		$pages    = $registry->get_registered_pages();

		if ( array() === $pages ) {
			return $results;
		}

		self::prepare_runtime_configuration( $registry );

		foreach ( $pages as $name => $page_data ) {
			$result           = $sync->force_sync( $page_data );
			$results[ $name ] = $result;

			if ( is_int( $result ) && $result > 0 ) {
				self::hydrate_registry_page( $registry, (string) $name, $page_data, $result );
			}
		}

		$failed = array_filter( $results, 'is_wp_error' );
		if ( array() === $registry->get_errors() && array() === $failed ) {
			self::persist_runtime_configuration( $registry );
		}

		return $results;
	}

	/**
	 * Force sync a single page.
	 *
	 * @param string $name The page name.
	 *
	 * @return int|\WP_Error|null The post ID, WP_Error, or null if page not found.
	 */
	public static function force_sync( string $name ): int|\WP_Error|null {
		$registry = self::discover_registry();
		$pages    = $registry->get_registered_pages();
		$page     = $pages[ $name ] ?? null;
		if ( ! is_array( $page ) ) {
			$matches = array_filter(
				$pages,
				static fn ( array $candidate ): bool => ( $candidate['name'] ?? null ) === $name
			);
			$page    = 1 === count( $matches ) ? reset( $matches ) : null;
		}

		if ( ! is_array( $page ) ) {
			return null;
		}

		self::prepare_runtime_configuration( $registry );

		$sync   = new Page_Sync();
		$result = $sync->force_sync( $page );

		if ( is_int( $result ) && $result > 0 ) {
			self::hydrate_registry_page( $registry, (string) ( $page['key'] ?? $name ), $page, $result );
			if ( array() === $registry->get_errors() ) {
				self::persist_runtime_configuration( $registry );
			}
		}

		return $result;
	}

	/**
	 * Lock a page to prevent updates during normal explicit reconciliation.
	 *
	 * @param string $name The page name.
	 *
	 * @return bool Whether the page was locked.
	 */
	public static function lock( string $name ): bool {
		$page = Page_Registry::instance()->get_page( $name );

		if ( ! $page || empty( $page['post_id'] ) ) {
			return false;
		}

		$sync = new Page_Sync();
		$sync->lock_post( $page['post_id'] );

		return true;
	}

	/**
	 * Unlock a page to allow updates during normal explicit reconciliation.
	 *
	 * @param string $name The page name.
	 *
	 * @return bool Whether the page was unlocked.
	 */
	public static function unlock( string $name ): bool {
		$page = Page_Registry::instance()->get_page( $name );

		if ( ! $page || empty( $page['post_id'] ) ) {
			return false;
		}

		$sync = new Page_Sync();
		$sync->unlock_post( $page['post_id'] );

		return true;
	}

	/**
	 * Check if a page is locked.
	 *
	 * @param string $name The page name.
	 *
	 * @return bool|null Whether the page is locked, or null if page not found.
	 */
	public static function is_locked( string $name ): ?bool {
		$page = Page_Registry::instance()->get_page( $name );

		if ( ! $page || empty( $page['post_id'] ) ) {
			return null;
		}

		return (bool) get_post_meta( $page['post_id'], '_blockstudio_page_locked', true );
	}

	/**
	 * Get registered paths.
	 *
	 * @return array<string> The paths.
	 */
	public static function get_registered_paths(): array {
		return Page_Registry::instance()->get_paths();
	}

	/**
	 * Export one WordPress page into a page folder (`page.json` and `index.php`).
	 *
	 * The target folder may live outside the active theme. By default (`format => 'auto'`),
	 * exports blocks in Blockstudio tag form whenever round-trip verification confirms
	 * equivalent blocks, falling back to serialized WordPress block markup otherwise.
	 *
	 * @since 7.7.16
	 *
	 * @param int|string|\WP_Post $page   Post ID, WP_Post, or synced page key/name.
	 * @param string              $folder Target directory path.
	 * @param array               $args   Optional `format` (`auto`|`tags`|`blocks`) and `verify` (`bool`).
	 *
	 * @return array|\WP_Error Export report or WP_Error on failure.
	 */
	public static function export( int|string|\WP_Post $page, string $folder, array $args = array() ): array|\WP_Error {
		return Page_Exporter::export( $page, $folder, $args );
	}

	/**
	 * Preview what syncing a single page folder would write without touching WordPress.
	 *
	 * The folder may live outside the active theme and must describe one page.
	 *
	 * @since 7.7.16
	 *
	 * @param string $folder Directory containing `page.json` or standalone `index.md`.
	 *
	 * @return array|\WP_Error Preview report (`page`, `blocks`, `content`, `droppedAttributes`) or WP_Error.
	 */
	public static function preview( string $folder ): array|\WP_Error {
		$page_data = self::discover_folder_page( $folder );
		if ( is_wp_error( $page_data ) ) {
			return $page_data;
		}

		$sync    = new Page_Sync();
		$preview = $sync->preview( $page_data );

		return array(
			'page'              => $page_data,
			'blocks'            => $preview['blocks'],
			'content'           => $preview['content'],
			'droppedAttributes' => $preview['dropped_attributes'],
		);
	}

	/**
	 * Sync a single page folder without pruning other pages.
	 *
	 * The folder may live outside the active theme. Pass `post_id` or `existing`
	 * in `$args` to target an existing WordPress post explicitly.
	 *
	 * @since 7.7.16
	 *
	 * @param string $folder Directory containing `page.json` or standalone `index.md`.
	 * @param array  $args   Optional `post_id`, `existing`, `authoritative`, `always_update`.
	 *
	 * @return array|\WP_Error Single-page sync report or WP_Error on failure.
	 */
	public static function sync_folder( string $folder, array $args = array() ): array|\WP_Error {
		self::register_runtime_hooks();

		$page_data = self::discover_folder_page( $folder );
		if ( is_wp_error( $page_data ) ) {
			return $page_data;
		}

		$existing = null;
		if ( isset( $args['existing'] ) && $args['existing'] instanceof \WP_Post ) {
			$existing = $args['existing'];
		} elseif ( isset( $args['post_id'] ) && '' !== (string) $args['post_id'] ) {
			$post_id  = (int) $args['post_id'];
			$existing = $post_id > 0 ? get_post( $post_id ) : null;
			if ( ! $existing instanceof \WP_Post ) {
				return new \WP_Error( 'post_not_found', sprintf( 'Post %d does not exist.', $post_id ) );
			}
		} elseif ( ! empty( $page_data['postId'] ) ) {
			$candidate = get_post( (int) $page_data['postId'] );
			if ( $candidate instanceof \WP_Post ) {
				$existing = $candidate;
			}
		}

		if ( $existing instanceof \WP_Post ) {
			$existing_collection = (string) get_post_meta( $existing->ID, '_blockstudio_page_collection', true );
			$existing_key        = (string) get_post_meta( $existing->ID, '_blockstudio_page_key', true );
			$existing_path       = (string) get_post_meta( $existing->ID, '_blockstudio_page_path', true );
			$existing_parent_key = (string) get_post_meta( $existing->ID, '_blockstudio_page_parent_key', true );
			$existing_layout     = Page_Paths::from_meta( $existing->ID, '_blockstudio_page_layout' );
			$existing_layout_rnd = (string) get_post_meta( $existing->ID, '_blockstudio_page_layout_renderer', true );

			if ( empty( $page_data['collection'] ) && '' !== $existing_collection ) {
				$page_data['collection'] = $existing_collection;
				if ( '' !== $existing_key && $existing_key === (string) $page_data['name'] ) {
					$page_data['collection_scope'] = 'site';
				}
				if ( '' !== $existing_path ) {
					$page_data['path'] = $existing_path;
				}
			}

			if ( empty( $page_data['parent_key'] ) && '' !== $existing_parent_key && (int) $existing->post_parent > 0 ) {
				$parent_post = get_post( (int) $existing->post_parent );
				if ( $parent_post instanceof \WP_Post && ! in_array( $parent_post->post_status, array( 'trash', 'auto-draft' ), true ) ) {
					$page_data['parent_key'] = $existing_parent_key;
				}
			}

			if ( empty( $page_data['layout_path'] ) && '' !== $existing_layout ) {
				$page_data['layout_path'] = $existing_layout;
				if ( '' !== $existing_layout_rnd ) {
					$page_data['layout_renderer'] = $existing_layout_rnd;
				}
			}
		}

		$sync   = new Page_Sync();
		$result = $sync->reconcile(
			$page_data,
			array(
				'existing'        => $existing,
				'authoritative'   => ! empty( $args['authoritative'] ),
				'always_update'   => ! empty( $args['always_update'] ),
				'preserve_parent' => true,
			)
		);

		if ( $result['error'] instanceof \WP_Error ) {
			return $result['error'];
		}

		$status = in_array( $result['status'], array( 'created', 'updated', 'unchanged', 'failed' ), true ) ? $result['status'] : 'failed';
		if ( $result['locked'] ) {
			$status = 'locked';
		}

		if ( 'failed' === $status ) {
			return new \WP_Error( 'reconcile_failed', 'The page folder could not be synchronized.' );
		}

		$final_key = (string) ( $page_data['key'] ?? $page_data['name'] );
		if ( ! empty( $page_data['collection'] ) && 'site' !== ( $page_data['collection_scope'] ?? null ) ) {
			$final_key = Page_Discovery::page_key( (string) $page_data['collection'], (string) $page_data['name'] );
		}

		return array(
			'name'              => (string) $page_data['name'],
			'key'               => $final_key,
			'status'            => $status,
			'contentType'       => is_scalar( $page_data['contentType'] ?? null ) ? (string) $page_data['contentType'] : 'php',
			'postId'            => (int) $result['post_id'],
			'locked'            => (bool) $result['locked'],
			'preserved'         => (bool) $result['preserved'],
			'overwritten'       => $result['overwritten'],
			'droppedAttributes' => $result['dropped_attributes'],
		);
	}

	/**
	 * Discover a single page definition from an arbitrary folder path.
	 *
	 * @param string $folder Page directory path.
	 *
	 * @return array|\WP_Error Normalized page data or WP_Error.
	 */
	private static function discover_folder_page( string $folder ): array|\WP_Error {
		$folder = trim( $folder );
		if ( '' === $folder || str_contains( $folder, "\0" ) ) {
			return new \WP_Error( 'invalid_page_folder', 'A valid page folder path is required.' );
		}

		$normalized = untrailingslashit( wp_normalize_path( $folder ) );
		if ( ! is_dir( $normalized ) ) {
			return new \WP_Error( 'invalid_page_folder', sprintf( 'Page folder "%s" does not exist or is not a directory.', $normalized ) );
		}

		$discovery = new Page_Discovery();
		$pages     = $discovery->discover( $normalized );
		$errors    = $discovery->get_errors();

		if ( array() !== $errors ) {
			$messages = array_values(
				array_filter(
					array_map(
						static fn ( array $error ): string => (string) ( $error['message'] ?? '' ),
						$errors
					)
				)
			);

			return new \WP_Error(
				(string) ( $errors[0]['code'] ?? 'discovery_failed' ),
				array() !== $messages ? implode( ' ', $messages ) : 'The page folder could not be discovered.',
				array( 'errors' => $errors )
			);
		}

		if ( array() === $pages ) {
			return new \WP_Error( 'page_not_found', sprintf( 'No page definition found in "%s".', $normalized ) );
		}

		if ( count( $pages ) > 1 ) {
			return new \WP_Error(
				'multiple_pages_found',
				sprintf( 'Expected one page in "%s", found %d.', $normalized, count( $pages ) )
			);
		}

		$page_data = reset( $pages );
		if ( '' === (string) ( $page_data['source_path'] ?? '' ) ) {
			$page_data['source_path'] = is_string( $page_data['directory'] ?? null ) && '' !== $page_data['directory']
				? $page_data['directory']
				: $normalized;
		}

		return $page_data;
	}

	/**
	 * Reset the pages system (mainly for testing).
	 *
	 * @return void
	 */
	public static function reset(): void {
		Page_Registry::instance()->reset();
		self::$initialized                        = false;
		self::$reconciling                        = false;
		self::$collection_manifests_cache         = null;
		self::$collection_manifests_by_slug_cache = null;
		self::$current_page                       = null;
		self::$current_page_content               = '';
		self::$rendering_layout                   = false;
	}
}
