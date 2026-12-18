<?php
/**
 * Main Plugin class.
 *
 * @package Blockstudio
 */

namespace Blockstudio;

/**
 * Main Plugin singleton class.
 */
class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static ?Plugin $instance = null;

	/**
	 * Whether configured optional features have initialized.
	 *
	 * @var bool
	 */
	private bool $configured_features_initialized = false;

	/**
	 * Get the singleton instance.
	 *
	 * @return Plugin
	 */
	public static function get_instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Private constructor.
	 */
	private function __construct() {
		$this->load_classes();
		$this->init();
	}

	/**
	 * Prevent cloning.
	 *
	 * @return void
	 */
	private function __clone() {
	}

	/**
	 * Prevent unserialization.
	 *
	 * @throws \Exception When attempting to unserialize.
	 * @return void
	 */
	public function __wakeup() {
		throw new \Exception( 'Cannot unserialize singleton' );
	}

	/**
	 * Load all class files.
	 *
	 * @return void
	 */
	private function load_classes(): void {
		$classes_dir = BLOCKSTUDIO_DIR . '/includes/classes/';

		require_once $classes_dir . 'discovery-entry.php';
		require_once $classes_dir . 'discovery-source.php';
		require_once $classes_dir . 'filesystem-discovery-source.php';
		require_once $classes_dir . 'inventory-discovery-source.php';
		require_once $classes_dir . 'scoped-discovery-source.php';
		require_once $classes_dir . 'discovery-sources.php';
		require_once $classes_dir . 'runtime-context.php';

		require_once $classes_dir . 'field-type-config.php';
		require_once $classes_dir . 'field-type-registry.php';
		require_once $classes_dir . 'block-registry.php';
		require_once $classes_dir . 'option-value-resolver.php';

		require_once BLOCKSTUDIO_DIR . '/includes/interfaces/field-handler-interface.php';
		require_once BLOCKSTUDIO_DIR . '/includes/interfaces/storage-handler-interface.php';

		require_once $classes_dir . 'field-handlers/abstract-field-handler.php';
		require_once $classes_dir . 'field-handlers/text-field-handler.php';
		require_once $classes_dir . 'field-handlers/number-field-handler.php';
		require_once $classes_dir . 'field-handlers/boolean-field-handler.php';
		require_once $classes_dir . 'field-handlers/select-field-handler.php';
		require_once $classes_dir . 'field-handlers/media-field-handler.php';
		require_once $classes_dir . 'field-handlers/container-field-handler.php';
		require_once $classes_dir . 'field-handlers/custom-field-handler.php';

		require_once $classes_dir . 'field-registry.php';
		require_once $classes_dir . 'field-discovery.php';

		require_once $classes_dir . 'attribute-builder.php';

		require_once $classes_dir . 'storage-registry.php';
		require_once $classes_dir . 'storage-handlers/block-storage.php';
		require_once $classes_dir . 'storage-handlers/post-meta-storage.php';
		require_once $classes_dir . 'storage-handlers/option-storage.php';
		require_once $classes_dir . 'storage-sync.php';

		require_once $classes_dir . 'file-classifier.php';
		require_once $classes_dir . 'block-discovery.php';

		require_once $classes_dir . 'error-handler.php';

		require_once $classes_dir . 'perf.php';
		require_once $classes_dir . 'migrate.php';
		require_once $classes_dir . 'files.php';
		require_once $classes_dir . 'single-flight.php';
		require_once $classes_dir . 'settings.php';
		require_once $classes_dir . 'runtime-settings.php';
		require_once $classes_dir . 'media-metadata.php';
		require_once $classes_dir . 'media-metadata-builder.php';
		require_once $classes_dir . 'media.php';
		require_once $classes_dir . 'theme-defaults.php';
		require_once $classes_dir . 'link-preload.php';
		require_once $classes_dir . 'performance-measurement.php';
		require_once $classes_dir . 'wordpress-optimizations.php';
		require_once $classes_dir . 'runtime-cache.php';
		require_once $classes_dir . 'static-prerender-content-hasher.php';
		require_once $classes_dir . 'static-prerender-identity.php';
		require_once $classes_dir . 'static-prerender-miss-lock.php';
		require_once $classes_dir . 'static-prerender-headers.php';
		require_once $classes_dir . 'static-prerender-warm-queue.php';
		require_once $classes_dir . 'static-prerender-batch-renderer.php';
		require_once $classes_dir . 'static-prerender-early-serve.php';
		require_once $classes_dir . 'static-prerender-runtime.php';
		require_once $classes_dir . 'runtime.php';
		require_once $classes_dir . 'build-cache.php';
		require_once $classes_dir . 'block-editor-policy.php';
		require_once $classes_dir . 'block.php';
		require_once $classes_dir . 'islands.php';
		require_once $classes_dir . 'render-document.php';
		require_once $classes_dir . 'render.php';
		require_once $classes_dir . 'batch-render.php';
		require_once $classes_dir . 'build.php';
		require_once $classes_dir . 'populate.php';
		require_once $classes_dir . 'field.php';
		require_once $classes_dir . 'esmodules.php';
		require_once $classes_dir . 'esmodulescss.php';
		require_once $classes_dir . 'assets.php';
		require_once $classes_dir . 'virtual-routes.php';
		require_once $classes_dir . 'tailwind.php';
		require_once $classes_dir . 'llm.php';
		require_once $classes_dir . 'admin-page.php';
		require_once $classes_dir . 'utils.php';
		require_once $classes_dir . 'icons.php';
		require_once $classes_dir . 'blade-renderer.php';
		require_once $classes_dir . 'template-compiler.php';
		require_once $classes_dir . 'admin.php';
		require_once $classes_dir . 'devtools.php';
		require_once $classes_dir . 'canvas-page-document.php';
		require_once $classes_dir . 'canvas-data.php';
		require_once $classes_dir . 'canvas.php';
		require_once $classes_dir . 'ui.php';
		require_once $classes_dir . 'blocks.php';
		require_once $classes_dir . 'rest.php';
		require_once $classes_dir . 'extensions.php';
		require_once $classes_dir . 'register.php';
		require_once $classes_dir . 'block-tags.php';
		require_once $classes_dir . 'csrf.php';
		require_once $classes_dir . 'rpc.php';
		require_once $classes_dir . 'database.php';
		require_once $classes_dir . 'db.php';
		require_once $classes_dir . 'cron.php';
		require_once $classes_dir . 'content-sync.php';
		require_once $classes_dir . 'cli.php';
		require_once $classes_dir . 'github-updater.php';
		require_once $classes_dir . 'translations.php';

		require_once $classes_dir . 'page-markdown.php';
		require_once $classes_dir . 'page-paths.php';
		require_once $classes_dir . 'page-renderers.php';
		require_once $classes_dir . 'page-discovery.php';
		require_once $classes_dir . 'page-registry.php';

		require_once $classes_dir . 'block-tags-renderers/trait-paragraph-renderer.php';
		require_once $classes_dir . 'block-tags-renderers/trait-heading-renderer.php';
		require_once $classes_dir . 'block-tags-renderers/trait-list-renderer.php';
		require_once $classes_dir . 'block-tags-renderers/trait-quote-renderer.php';
		require_once $classes_dir . 'block-tags-renderers/trait-pullquote-renderer.php';
		require_once $classes_dir . 'block-tags-renderers/trait-code-renderer.php';
		require_once $classes_dir . 'block-tags-renderers/trait-preformatted-renderer.php';
		require_once $classes_dir . 'block-tags-renderers/trait-verse-renderer.php';
		require_once $classes_dir . 'block-tags-renderers/trait-image-renderer.php';
		require_once $classes_dir . 'block-tags-renderers/trait-gallery-renderer.php';
		require_once $classes_dir . 'block-tags-renderers/trait-audio-renderer.php';
		require_once $classes_dir . 'block-tags-renderers/trait-video-renderer.php';
		require_once $classes_dir . 'block-tags-renderers/trait-cover-renderer.php';
		require_once $classes_dir . 'block-tags-renderers/trait-embed-renderer.php';
		require_once $classes_dir . 'block-tags-renderers/trait-group-renderer.php';
		require_once $classes_dir . 'block-tags-renderers/trait-columns-renderer.php';
		require_once $classes_dir . 'block-tags-renderers/trait-separator-renderer.php';
		require_once $classes_dir . 'block-tags-renderers/trait-spacer-renderer.php';
		require_once $classes_dir . 'block-tags-renderers/trait-buttons-renderer.php';
		require_once $classes_dir . 'block-tags-renderers/trait-details-renderer.php';
		require_once $classes_dir . 'block-tags-renderers/trait-table-renderer.php';
		require_once $classes_dir . 'block-tags-renderers/trait-social-links-renderer.php';
		require_once $classes_dir . 'block-tags-renderers/trait-media-text-renderer.php';
		require_once $classes_dir . 'block-tags-renderers/trait-more-renderer.php';
		require_once $classes_dir . 'block-tags-renderers/trait-accordion-renderer.php';
		require_once $classes_dir . 'block-tags-renderers/trait-query-renderer.php';
		require_once $classes_dir . 'block-tags-renderers/trait-shortcode-renderer.php';

		require_once $classes_dir . 'html-parser.php';
		require_once $classes_dir . 'block-merger.php';
		require_once $classes_dir . 'page-sync.php';
		require_once $classes_dir . 'page-exporter.php';
		require_once $classes_dir . 'pages.php';
		require_once $classes_dir . 'page-component.php';

		require_once $classes_dir . 'pattern-discovery.php';
		require_once $classes_dir . 'pattern-registry.php';
		require_once $classes_dir . 'patterns.php';

		require_once $classes_dir . 'site-template-discovery.php';
		require_once $classes_dir . 'site-template-registry.php';
		require_once $classes_dir . 'site-templates.php';
	}

	/**
	 * Initialize the plugin.
	 *
	 * @return void
	 */
	private function init(): void {
		Migrate::register();
		$this->prime_option_caches();
		$this->init_storage_system();

		Translations::register();

		if ( class_exists( 'Blockstudio\Runtime' ) ) {
			Runtime::init();
		}

		if ( class_exists( 'Blockstudio\Islands' ) ) {
			Islands::init();
		}

		// Wpml_Media is loaded only with WPML. Blockstudio can load after WPML, for example from a theme.
		if ( did_action( 'wpml_loaded' ) ) {
			Wpml_Media::register();
		} else {
			add_action( 'wpml_loaded', array( Wpml_Media::class, 'register' ) );
		}

		if ( did_action( 'after_setup_theme' ) ) {
			$this->init_configured_features();
		} else {
			add_action( 'after_setup_theme', array( $this, 'init_configured_features' ), PHP_INT_MAX );
		}

		add_action(
			'init',
			function () {
				if ( class_exists( 'Blockstudio\Build' ) ) {
					Build::init(
						array(
							'dir' => Build::get_build_dir(),
						)
					);
				}
			},
			PHP_INT_MAX - 1
		);

		add_action(
			'init',
			function () {
				if ( class_exists( 'Blockstudio\Pages' ) ) {
					Pages::maybe_register_collection_post_types();
				}
			},
			1
		);

		add_action( 'init', array( Page_Component::class, 'register' ) );

		add_action(
			'init',
			function () {
				if ( class_exists( 'Blockstudio\Pages' ) ) {
					Pages::init();
				}
			},
			PHP_INT_MAX
		);

		Perf::init();
		Icons::init();

		add_filter( 'the_content', array( Block::class, 'prime_content_attachments' ), 8 );
		add_filter( 'render_block_data', array( Block::class, 'normalize_imported_block' ) );

		add_action(
			'init',
			function () {
				if ( class_exists( 'Blockstudio\Site_Templates' ) ) {
					Site_Templates::init();
				}
			},
			PHP_INT_MAX
		);

		add_action(
			'init',
			function () {
				if ( class_exists( 'Blockstudio\Rpc' ) ) {
					Rpc::init();
				}
				if ( class_exists( 'Blockstudio\Database' ) ) {
					Database::init();
				}
				if ( class_exists( 'Blockstudio\Cron' ) ) {
					Cron::init();
				}
			},
			PHP_INT_MAX
		);

		if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( 'Blockstudio\Cli' ) ) {
			Cli::register();
		}

		if ( ! str_contains( BLOCKSTUDIO_DIR, '/vendor/' ) ) {
			new Github_Updater();
		}

		do_action( 'blockstudio_init', $this );
	}

	/**
	 * Register only optional features enabled by the resolved settings.
	 *
	 * Running after theme setup keeps theme filters available while ensuring
	 * disabled features add none of their request, admin, editor, or REST
	 * callbacks.
	 *
	 * @return void
	 */
	public function init_configured_features(): void {
		if ( $this->configured_features_initialized ) {
			return;
		}

		$this->configured_features_initialized = true;

		if ( class_exists( 'Blockstudio\Assets' ) ) {
			Assets::init()->register_configured_hooks();
		}

		if ( class_exists( 'Blockstudio\Block_Editor_Policy' ) ) {
			Block_Editor_Policy::init();
		}

		if ( class_exists( 'Blockstudio\Build_Cache' ) && Build_Cache::is_enabled() ) {
			Build_Cache::init();
		}

		if ( class_exists( 'Blockstudio\Ui' ) && Ui::enabled() ) {
			Ui::init();
		}

		if ( class_exists( 'Blockstudio\Tailwind' ) && Settings::get_bool( 'tailwind/enabled', false ) ) {
			new Tailwind();
		}

		if ( class_exists( 'Blockstudio\LLM' ) && Settings::get_bool( 'ai/enableContextGeneration', false ) ) {
			new LLM();
		}

		if ( class_exists( 'Blockstudio\Devtools' ) && Settings::get_bool( 'dev/grab/enabled', false ) ) {
			new Devtools();
		}

		if ( class_exists( 'Blockstudio\Canvas' ) && Settings::get_bool( 'dev/canvas/enabled', false ) ) {
			new Canvas();
		}

		if ( class_exists( 'Blockstudio\Block_Tags' ) && Settings::get_bool( 'blockTags/enabled', false ) ) {
			Block_Tags::init();
		}

		if ( class_exists( 'Blockstudio\Patterns' ) && Settings::get_bool( 'blockEditor/patterns/blockstudio', true ) ) {
			add_action(
				'init',
				static function (): void {
					Patterns::init();
				},
				PHP_INT_MAX
			);
		}
	}

	/**
	 * Load the options read during every request with at most one query.
	 *
	 * Since 7.7.14 the migration stores every one of these options, autoloaded
	 * where WordPress allows it, so priming finds them among the autoloaded
	 * options and returns without a query. The query remains for rows that are
	 * not autoloaded or do not exist: page manifests or templates too large to
	 * autoload, the populate version on a site with a persistent object cache,
	 * and sites where the migration has not run. Without an object cache each
	 * of those reads would be its own query. Priming also records missing
	 * options, which get_option() then answers from cache.
	 *
	 * @return void
	 */
	private function prime_option_caches(): void {
		wp_prime_option_caches(
			array(
				'blockstudio_settings',
				'blockstudio_static_prerender_feature_state',
				'blockstudio_build_lock_cleanup_version',
				'blockstudio_pages_collection_manifests',
				'blockstudio_collection_post_types_signature',
				'blockstudio_populate_cache_version',
				'blockstudio_pages_template_for',
			)
		);
	}

	/**
	 * Initialize the storage system.
	 *
	 * Registers storage handlers and sets up sync hooks.
	 *
	 * @return void
	 */
	private function init_storage_system(): void {
		$registry = Storage_Registry::instance();

		$registry->register_handler( new Storage_Handlers\Block_Storage() );
		$registry->register_handler( new Storage_Handlers\Post_Meta_Storage() );
		$registry->register_handler( new Storage_Handlers\Option_Storage() );

		$sync = new Storage_Sync( $registry );
		$sync->init();
	}

	/**
	 * Get plugin version.
	 *
	 * @return string
	 */
	public function version(): string {
		return BLOCKSTUDIO_VERSION;
	}

	/**
	 * Get plugin directory path.
	 *
	 * @return string
	 */
	public function dir(): string {
		return BLOCKSTUDIO_DIR;
	}

	/**
	 * Get plugin file path.
	 *
	 * @return string
	 */
	public function file(): string {
		return BLOCKSTUDIO_FILE;
	}
}
