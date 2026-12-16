<?php
/**
 * CLI class.
 *
 * WP-CLI commands for Blockstudio.
 *
 * @package Blockstudio
 */

namespace Blockstudio;

/**
 * Manage Blockstudio blocks, database, RPC, cron, assets, and more from the command line.
 *
 * @since 7.1.0
 */
class Cli {

	/**
	 * Register all commands.
	 *
	 * @return void
	 */
	public static function register(): void {
		\WP_CLI::add_command( 'bs blocks', array( __CLASS__, 'blocks' ) );
		\WP_CLI::add_command( 'bs pages', array( __CLASS__, 'pages' ) );
		\WP_CLI::add_command( 'bs db', array( __CLASS__, 'db' ) );
		\WP_CLI::add_command( 'bs rpc', array( __CLASS__, 'rpc' ) );
		\WP_CLI::add_command( 'bs cron', array( __CLASS__, 'cron' ) );
		\WP_CLI::add_command( 'bs settings', array( __CLASS__, 'settings' ) );
		\WP_CLI::add_command( 'bs content', array( __CLASS__, 'content' ) );
		\WP_CLI::add_command( 'bs tailwind', array( __CLASS__, 'tailwind' ) );
		\WP_CLI::add_command( 'bs scss', array( __CLASS__, 'scss' ) );
		\WP_CLI::add_command( 'bs fields', array( __CLASS__, 'fields' ) );
		\WP_CLI::add_command( 'bs assets', array( __CLASS__, 'assets' ) );
		\WP_CLI::add_command( 'bs teardown', array( __CLASS__, 'teardown' ) );
		\WP_CLI::add_command( 'bs cache', array( __CLASS__, 'cache' ) );
		\WP_CLI::add_command( 'bs wpml', array( __CLASS__, 'wpml' ) );
	}

	/**
	 * Remove everything this installation owns outside its own cache.
	 *
	 * Blockstudio can be loaded as a plugin, an mu-plugin, or a Composer
	 * dependency of a theme or plugin. Only the plugin case has a deactivation
	 * hook, so a Composer consumer has no lifecycle event that could unschedule
	 * cron jobs or remove the early-serve drop-in, the prerender map, and the
	 * WP_CACHE declaration. This is the entry point for those cases; run it
	 * before removing the dependency.
	 *
	 * Owned state only: a foreign drop-in, map, or WP_CACHE line is left alone.
	 *
	 * @return void
	 */
	public static function teardown(): void {
		Cron::unschedule_all();
		Static_Prerender_Runtime::deactivate();

		\WP_CLI::success( 'Removed Blockstudio cron events and static prerender state owned by this installation.' );
	}

	/**
	 * Synchronize, export, or preview file-backed pages explicitly.
	 *
	 * ## OPTIONS
	 *
	 * <command>
	 * : Subcommand. One of: sync, export, preview.
	 *
	 * [<page>]
	 * : Page name, key, or post ID (required for export).
	 *
	 * [--path=<folder>]
	 * : Page folder path. Required for export and preview. When passed to sync, syncs only that folder without pruning other pages.
	 *
	 * [--post=<id>]
	 * : Target WordPress post ID when syncing a single folder with --path.
	 *
	 * [--markup=<mode>]
	 * : Export content format: auto (default), tags, or blocks.
	 *
	 * [--authoritative]
	 * : Replace managed content instead of preserving keyed editor content.
	 *
	 * [--force]
	 * : Force updating the post when syncing a single folder with --path.
	 *
	 * [--full]
	 * : Force a full reconciliation regardless of the stored source identity.
	 *
	 * [--format=<format>]
	 * : Output format. Accepts table or json for sync/export; raw or json for preview.
	 *
	 * ## EXAMPLES
	 *
	 *     wp bs pages sync
	 *     wp bs pages sync --authoritative --full --format=json
	 *     wp bs pages export about --path=/tmp/about
	 *     wp bs pages preview --path=/tmp/about
	 *     wp bs pages sync --path=/tmp/about --post=42
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 *
	 * @return void
	 */
	public static function pages( $args, $assoc_args ): void {
		$subcommand = $args[0] ?? '';

		if ( 'export' === $subcommand ) {
			self::pages_export( array_slice( $args, 1 ), $assoc_args );
			return;
		}

		if ( 'preview' === $subcommand ) {
			self::pages_preview( $assoc_args );
			return;
		}

		if ( 'sync' !== $subcommand ) {
			\WP_CLI::error( "Unknown subcommand: $subcommand. Use: sync, export, or preview" );
			return;
		}

		if ( isset( $assoc_args['path'] ) ) {
			self::pages_sync_folder( $assoc_args );
			return;
		}

		$format = isset( $assoc_args['format'] ) ? (string) $assoc_args['format'] : 'table';

		if ( ! in_array( $format, array( 'table', 'json' ), true ) ) {
			\WP_CLI::error( 'Invalid format. Use: table or json' );
			return;
		}

		$report = Pages::reconcile(
			array(
				'authoritative' => isset( $assoc_args['authoritative'] ),
				'full'          => isset( $assoc_args['full'] ),
				'plan_valid'    => true,
			)
		);
		$row    = array(
			'discovered' => (int) $report['discovered'],
			'created'    => (int) $report['created'],
			'updated'    => (int) $report['updated'],
			'unchanged'  => (int) $report['unchanged'],
			'locked'     => (int) $report['locked'],
			'preserved'  => (int) $report['preserved'],
			'removed'    => (int) $report['removed'],
			'failed'     => (int) $report['failed'],
			'dropped'    => (int) $report['droppedAttributes'],
			'source_id'  => (string) $report['sourceId'],
		);

		if ( 'json' === $format ) {
			\WP_CLI::line( (string) wp_json_encode( $report, JSON_PRETTY_PRINT ) );
		} else {
			\WP_CLI\Utils\format_items( 'table', array( $row ), array_keys( $row ) );

			foreach ( self::page_report_lines( $report ) as $line ) {
				if ( 'warning' === $line['level'] ) {
					\WP_CLI::warning( $line['message'] );
				} else {
					\WP_CLI::line( $line['message'] );
				}
			}
		}

		if ( (int) $report['failed'] > 0 || ! empty( $report['errors'] ) ) {
			\WP_CLI::error( 'Page synchronization failed. Review the reported discovery and reconciliation errors.' );
			return;
		}

		if ( ! Pages::store_successful_source_identity( $report['sourceIdentity'] ) ) {
			\WP_CLI::error( 'Pages synchronized, but the successful source identity could not be stored.' );
			return;
		}

		if ( 'json' !== $format ) {
			\WP_CLI::success( 'File-backed pages synchronized.' );
		}
	}

	/**
	 * Sync one page folder without pruning other pages.
	 *
	 * @param array $assoc_args Associative arguments.
	 *
	 * @return void
	 */
	private static function pages_sync_folder( array $assoc_args ): void {
		$format = isset( $assoc_args['format'] ) ? (string) $assoc_args['format'] : 'table';
		if ( ! in_array( $format, array( 'table', 'json' ), true ) ) {
			\WP_CLI::error( 'Invalid format. Use: table or json' );
			return;
		}

		$folder = trim( (string) ( $assoc_args['path'] ?? '' ) );
		if ( '' === $folder ) {
			\WP_CLI::error( 'Usage: wp bs pages sync --path=<folder> [--post=<id>] [--authoritative] [--force] [--format=table|json]' );
			return;
		}

		$sync_args = array(
			'authoritative' => isset( $assoc_args['authoritative'] ),
			'always_update' => isset( $assoc_args['force'] ),
		);

		if ( isset( $assoc_args['post'] ) ) {
			$raw_post = (string) $assoc_args['post'];
			if ( ! ctype_digit( $raw_post ) || (int) $raw_post <= 0 ) {
				\WP_CLI::error( sprintf( 'Invalid post ID: %s', $raw_post ) );
				return;
			}
			$sync_args['post_id'] = (int) $raw_post;
		}

		$result = Pages::sync_folder( $folder, $sync_args );
		if ( is_wp_error( $result ) ) {
			\WP_CLI::error( $result->get_error_message() );
			return;
		}

		if ( 'json' === $format ) {
			\WP_CLI::line( (string) wp_json_encode( $result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
			return;
		}

		$row = array(
			'name'      => $result['name'],
			'key'       => $result['key'],
			'status'    => $result['status'],
			'post_id'   => $result['postId'],
			'preserved' => $result['preserved'] ? 'yes' : 'no',
		);
		\WP_CLI\Utils\format_items( 'table', array( $row ), array_keys( $row ) );

		if ( ! empty( $result['overwritten'] ) ) {
			\WP_CLI::warning( $result['name'] . ': file-owned fields overwritten: ' . implode( ', ', $result['overwritten'] ) );
		}
		foreach ( $result['droppedAttributes'] as $block => $keys ) {
			\WP_CLI::warning( sprintf( '%1$s: the %2$s block drops %3$s, which it neither declares as a field nor forwards to its root element.', $result['name'], $block, implode( ', ', $keys ) ) );
		}

		\WP_CLI::success( sprintf( 'Page "%s" %s (post %d).', $result['name'], $result['status'], $result['postId'] ) );
	}

	/**
	 * Export one WordPress page into a page folder.
	 *
	 * @param array $args       Positional arguments after `export`.
	 * @param array $assoc_args Associative arguments.
	 *
	 * @return void
	 */
	private static function pages_export( array $args, array $assoc_args ): void {
		$format = isset( $assoc_args['format'] ) ? (string) $assoc_args['format'] : 'table';
		if ( ! in_array( $format, array( 'table', 'json' ), true ) ) {
			\WP_CLI::error( 'Invalid format. Use: table or json' );
			return;
		}

		$target = trim( (string) ( $args[0] ?? '' ) );
		$folder = trim( (string) ( $assoc_args['path'] ?? '' ) );
		if ( '' === $target || '' === $folder ) {
			\WP_CLI::error( 'Usage: wp bs pages export <name|post-id> --path=<folder> [--markup=auto|tags|blocks] [--format=table|json]' );
			return;
		}

		$markup = isset( $assoc_args['markup'] ) ? (string) $assoc_args['markup'] : 'auto';
		$result = Pages::export( $target, $folder, array( 'format' => $markup ) );
		if ( is_wp_error( $result ) ) {
			\WP_CLI::error( $result->get_error_message() );
			return;
		}

		if ( 'json' === $format ) {
			\WP_CLI::line( (string) wp_json_encode( $result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
			return;
		}

		$row = array(
			'post_id'  => $result['postId'],
			'name'     => $result['name'],
			'key'      => $result['key'],
			'format'   => $result['format'],
			'verified' => $result['verified'] ? 'yes' : 'no',
			'path'     => $result['path'],
		);
		\WP_CLI\Utils\format_items( 'table', array( $row ), array_keys( $row ) );

		if ( ! empty( $result['fallbackBlocks'] ) ) {
			\WP_CLI::warning( 'Fell back to serialized block markup because these blocks could not round-trip in tag form: ' . implode( ', ', $result['fallbackBlocks'] ) );
		}

		\WP_CLI::success( sprintf( 'Exported page "%s" (post %d) to %s.', $result['name'], $result['postId'], $result['path'] ) );
	}

	/**
	 * Preview the parsed and serialized block markup a page folder would sync.
	 *
	 * @param array $assoc_args Associative arguments.
	 *
	 * @return void
	 */
	private static function pages_preview( array $assoc_args ): void {
		$format = isset( $assoc_args['format'] ) ? (string) $assoc_args['format'] : 'raw';
		if ( ! in_array( $format, array( 'raw', 'json' ), true ) ) {
			\WP_CLI::error( 'Invalid format. Use: raw or json' );
			return;
		}

		$folder = trim( (string) ( $assoc_args['path'] ?? '' ) );
		if ( '' === $folder ) {
			\WP_CLI::error( 'Usage: wp bs pages preview --path=<folder> [--format=raw|json]' );
			return;
		}

		$preview = Pages::preview( $folder );
		if ( is_wp_error( $preview ) ) {
			\WP_CLI::error( $preview->get_error_message() );
			return;
		}

		if ( 'json' === $format ) {
			$payload = array(
				'name'              => (string) ( $preview['page']['name'] ?? '' ),
				'key'               => (string) ( $preview['page']['key'] ?? '' ),
				'content'           => $preview['content'],
				'blocks'            => $preview['blocks'],
				'droppedAttributes' => $preview['droppedAttributes'],
			);
			\WP_CLI::line( (string) wp_json_encode( $payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
			return;
		}

		\WP_CLI::line( $preview['content'] );
	}

	/**
	 * Format per-page sync details for CLI output.
	 *
	 * @param array $report Reconciliation report.
	 * @return array<int, array{level:string,message:string}> Output lines.
	 */
	private static function page_report_lines( array $report ): array {
		$lines = array();
		foreach ( $report['pages'] as $page => $result ) {
			if ( 'unchanged' !== $result['status'] || ! empty( $result['preserved'] ) ) {
				$lines[] = array(
					'level'   => 'line',
					'message' => sprintf( '%1$s: %2$s (post %3$d%4$s)%5$s', $page, $result['status'], $result['postId'], ! empty( $result['contentType'] ) ? ', ' . $result['contentType'] : '', ! empty( $result['preserved'] ) ? '; keyed editor content preserved' : '' ),
				);
			}
			if ( ! empty( $result['overwritten'] ) ) {
				$lines[] = array(
					'level'   => 'warning',
					'message' => $page . ': file-owned fields overwritten: ' . implode( ', ', $result['overwritten'] ),
				);
			}
			foreach ( $result['droppedAttributes'] ?? array() as $block => $keys ) {
				$lines[] = array(
					'level'   => 'warning',
					'message' => sprintf( '%1$s: the %2$s block drops %3$s, which it neither declares as a field nor forwards to its root element.', $page, $block, implode( ', ', $keys ) ),
				);
			}
		}
		foreach ( $report['removedPages'] ?? array() as $removed ) {
			$lines[] = array(
				'level'   => 'line',
				'message' => sprintf( '%1$s: %2$s (post %3$d)', '' !== $removed['name'] ? $removed['name'] : $removed['key'], $removed['action'], $removed['postId'] ),
			);
		}
		foreach ( $report['errors'] ?? array() as $error ) {
			$lines[] = array(
				'level'   => 'warning',
				'message' => sprintf( '%1$s%2$s: %3$s', ! empty( $error['page'] ) ? $error['page'] . ': ' : '', $error['code'] ?? 'reconcile_failed', $error['message'] ?? 'The managed page could not be reconciled.' ),
			);
		}
		return $lines;
	}

	/**
	 * Generate the WPML language configuration for all Blockstudio blocks.
	 *
	 * Prints a wpml-config.xml that declares the text fields of every
	 * registered block for translation. Blocks without text fields are declared
	 * with translate="0", so WPML copies their values unchanged. Files fields
	 * are declared as attachment IDs, so WPML renders the attachment of the
	 * page language. Fields of unknown types, and storage keys whose fields
	 * have different types (a block field and an extension field, or two fields
	 * in the rows of one repeater), are not declared; the command prints a
	 * warning for each.
	 *
	 * ## OPTIONS
	 *
	 * <config>
	 * : Generate the gutenberg-blocks configuration.
	 *
	 * [--file=<path>]
	 * : Write to this wpml-config.xml instead of printing. A missing file is created. In an existing file, only the section between the Blockstudio markers is replaced.
	 *
	 * ## EXAMPLES
	 *
	 *     wp bs wpml config
	 *     wp bs wpml config --file=wp-content/themes/my-theme/wpml-config.xml
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 *
	 * @return void
	 */
	public static function wpml( $args, $assoc_args ): void {
		$subcommand = $args[0] ?? '';

		if ( 'config' !== $subcommand ) {
			\WP_CLI::error( "Unknown subcommand: $subcommand. Use: config" );
			return;
		}

		$blocks = Wpml_Config::registered_blocks();

		if ( array() === $blocks ) {
			\WP_CLI::error( 'No Blockstudio blocks found.' );
			return;
		}

		$section = Wpml_Config::section( $blocks );

		foreach ( $section['skipped'] as $field ) {
			\WP_CLI::warning( "Not declared, the field type is unknown: $field" );
		}

		foreach ( $section['conflicts'] as $conflict ) {
			\WP_CLI::warning( "Not declared, the fields that store this key have different types: $conflict" );
		}

		$file = isset( $assoc_args['file'] ) ? (string) $assoc_args['file'] : '';

		if ( '' === $file ) {
			\WP_CLI::line( Wpml_Config::document( $section['xml'] ) );
			return;
		}

		$contents = false;

		if ( file_exists( $file ) ) {
			$contents = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

			if ( false === $contents ) {
				\WP_CLI::error( "Could not read $file." );
				return;
			}
		}

		$xml = false === $contents
			? Wpml_Config::document( $section['xml'] ) . "\n"
			: Wpml_Config::merge( $contents, $section['xml'] );

		if ( is_wp_error( $xml ) ) {
			\WP_CLI::error( $xml->get_error_message() );
			return;
		}

		$duplicates = Wpml_Config::validate( $xml );

		if ( is_wp_error( $duplicates ) ) {
			\WP_CLI::error( $duplicates->get_error_message() . " $file was not changed." );
			return;
		}

		foreach ( $duplicates as $type ) {
			\WP_CLI::warning( "$type is declared more than once. Remove its entry outside the Blockstudio section." );
		}

		$summary = sprintf( '%1$d blocks with text fields, %2$d without', $section['translated'], $section['untranslated'] );

		if ( $xml === $contents ) {
			\WP_CLI::success( "$file is up to date ($summary)." );
			return;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Writing the configuration file the user named.
		if ( false === file_put_contents( $file, $xml, LOCK_EX ) ) {
			\WP_CLI::error( "Could not write $file." );
			return;
		}

		\WP_CLI::success( "Wrote $file ($summary)." );
	}

	/**
	 * Manage blocks.
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 *
	 * @return void
	 */
	public static function blocks( $args, $assoc_args ) {
		$subcommand = $args[0] ?? 'list';
		if ( 'validate' === $subcommand ) {
			self::blocks_validate( array_slice( $args, 1 ), $assoc_args );
			return;
		}

		if ( 'render' === $subcommand ) {
			self::blocks_render( array_slice( $args, 1 ), $assoc_args );
			return;
		}

		if ( 'list' !== $subcommand ) {
			\WP_CLI::error( "Unknown subcommand: $subcommand. Use: list, validate or render" );
			return;
		}

		$blocks          = Build::blocks();
		$format          = $assoc_args['format'] ?? 'table';
		$components_only = isset( $assoc_args['components'] );
		$rows            = array();

		foreach ( $blocks as $block ) {
			$is_component = ! empty( $block->blockstudio['component'] );

			if ( $components_only && ! $is_component ) {
				continue;
			}

			$rows[] = array(
				'name'      => $block->name,
				'title'     => $block->title ?? '',
				'component' => $is_component ? 'yes' : '',
				'category'  => $block->category ?? '',
			);
		}

		if ( empty( $rows ) ) {
			\WP_CLI::log( 'No blocks found.' );
			return;
		}

		\WP_CLI\Utils\format_items( $format, $rows, array( 'name', 'title', 'component', 'category' ) );
	}

	/**
	 * Report stored field problems without rendering or modifying posts.
	 *
	 * @param array $ids        Post IDs to validate.
	 * @param array $assoc_args Output options.
	 * @return void
	 */
	private static function blocks_validate( array $ids, array $assoc_args ): void {
		$format = $assoc_args['format'] ?? 'table';
		if ( ! in_array( $format, array( 'table', 'json' ), true ) ) {
			\WP_CLI::error( 'Invalid format. Use: table or json' );
			return;
		}
		if ( array() === $ids ) {
			\WP_CLI::error( 'Usage: wp bs blocks validate <post-id>... [--format=table|json]' );
			return;
		}
		$posts = array();
		foreach ( $ids as $id ) {
			$post = ctype_digit( (string) $id ) && (int) $id > 0 ? get_post( (int) $id ) : null;
			if ( ! $post ) {
				\WP_CLI::error( "Invalid or missing post: $id" );
				return;
			}
			$posts[ $post->ID ] = $post;
		}
		$rows = array();
		foreach ( $posts as $post ) {
			foreach ( Block_Validator::blocks( parse_blocks( $post->post_content ) ) as $finding ) {
				$rows[] = array( 'post_id' => $post->ID ) + $finding;
			}
		}
		if ( 'json' === $format ) {
			\WP_CLI::line( (string) wp_json_encode( $rows, JSON_PRETTY_PRINT ) );
		} elseif ( array() !== $rows ) {
			\WP_CLI\Utils\format_items( 'table', $rows, array( 'post_id', 'block_path', 'block_name', 'code', 'path', 'source', 'message' ) );
		} else {
			\WP_CLI::success( 'No stored field problems found.' );
		}
		if ( array() !== $rows ) {
			\WP_CLI::halt( 1 );
		}
	}

	/**
	 * Render blocks and report the PHP problems they raise.
	 *
	 * @param array $names      Block names. Empty renders every registered block.
	 * @param array $assoc_args Output and attribute options.
	 * @return void
	 */
	private static function blocks_render( array $names, array $assoc_args ): void {
		$format = $assoc_args['format'] ?? 'table';
		if ( ! in_array( $format, array( 'table', 'json' ), true ) ) {
			\WP_CLI::error( 'Invalid format. Use: table or json' );
			return;
		}

		$registered = array_keys( Build::blocks() );
		$unknown    = array_diff( $names, $registered );
		if ( array() !== $unknown ) {
			\WP_CLI::error( 'Unknown block: ' . implode( ', ', $unknown ) );
			return;
		}

		$attributes = null;
		if ( isset( $assoc_args['attributes'] ) ) {
			if ( 1 !== count( $names ) ) {
				\WP_CLI::error( 'Usage: wp bs blocks render <name> --attributes=<json>|@<file>' );
				return;
			}

			$json = (string) $assoc_args['attributes'];
			if ( str_starts_with( $json, '@' ) ) {
				$file = substr( $json, 1 );
				$json = is_file( $file ) && is_readable( $file ) ? file_get_contents( $file ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

				if ( false === $json ) {
					\WP_CLI::error( "Could not read $file." );
					return;
				}
			}

			$decoded = json_decode( $json );
			if ( ! $decoded instanceof \stdClass ) {
				\WP_CLI::error( '--attributes must be a JSON object of field values.' );
				return;
			}
			$attributes = (array) $decoded;
		}

		$names = array() === $names ? $registered : $names;
		if ( array() === $names ) {
			\WP_CLI::error( 'No blocks found.' );
			return;
		}

		$results = array();
		$rows    = array();
		foreach ( $names as $name ) {
			$result    = Render_Check::block( $name, $attributes );
			$results[] = $result;
			foreach ( $result['problems'] as $problem ) {
				$rows[] = array(
					'block' => $result['block'],
					'case'  => $result['case'],
				) + $problem;
			}
		}

		if ( 'json' === $format ) {
			\WP_CLI::line( (string) wp_json_encode( $results, JSON_PRETTY_PRINT ) );
		} else {
			foreach ( $results as $result ) {
				if ( 'defaults' === $result['case'] ) {
					\WP_CLI::log( $result['block'] . ': no example attributes, rendered with field defaults.' );
				}
			}

			if ( array() !== $rows ) {
				\WP_CLI\Utils\format_items( 'table', $rows, array( 'block', 'case', 'level', 'message', 'file', 'line' ) );
			} else {
				\WP_CLI::success( sprintf( 'Rendered %d block(s) without PHP problems.', count( $results ) ) );
			}
		}

		if ( array() !== $rows ) {
			\WP_CLI::halt( 1 );
		}
	}

	/**
	 * Manage database records.
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 *
	 * @return void
	 */
	public static function db( $args, $assoc_args ) {
		$subcommand = $args[0] ?? '';

		if ( 'schemas' === $subcommand ) {
			self::db_schemas( $assoc_args );
			return;
		}

		if ( 'migrate' === $subcommand ) {
			self::db_migrate( $args, $assoc_args );
			return;
		}

		$block  = $args[1] ?? '';
		$schema = $args[2] ?? 'default';

		if ( empty( $block ) ) {
			\WP_CLI::error( 'Block name required. Usage: wp bs db <command> <block> [schema]' );
			return;
		}

		$db = Db::get( $block, $schema );

		if ( ! $db ) {
			\WP_CLI::error( "Schema not found: $block:$schema" );
			return;
		}

		switch ( $subcommand ) {
			case 'list':
				$format  = $assoc_args['format'] ?? 'table';
				$filters = array_diff_key( $assoc_args, array_flip( array( 'format', 'limit', 'offset' ) ) );
				$limit   = (int) ( $assoc_args['limit'] ?? 50 );
				$offset  = (int) ( $assoc_args['offset'] ?? 0 );
				$rows    = $db->list( $filters, $limit, $offset );

				if ( empty( $rows ) ) {
					\WP_CLI::log( 'No records found.' );
					return;
				}

				\WP_CLI\Utils\format_items( $format, $rows, array_keys( $rows[0] ) );
				break;

			case 'get':
				$id     = (int) ( $args[3] ?? 0 );
				$record = $db->get_record( $id );

				if ( ! $record ) {
					\WP_CLI::error( "Record $id not found." );
					return;
				}

				foreach ( $record as $key => $value ) {
					\WP_CLI::log( "$key: $value" );
				}
				break;

			case 'create':
				$data   = array_diff_key( $assoc_args, array_flip( array( 'format' ) ) );
				$result = $db->create( $data );

				if ( is_wp_error( $result ) ) {
					\WP_CLI::error( $result->get_error_message() );
					return;
				}

				\WP_CLI::success( 'Record created (ID: ' . $result['id'] . ').' );
				break;

			case 'update':
				$id     = (int) ( $args[3] ?? 0 );
				$data   = array_diff_key( $assoc_args, array_flip( array( 'format' ) ) );
				$result = $db->update( $id, $data );

				if ( is_wp_error( $result ) ) {
					\WP_CLI::error( $result->get_error_message() );
					return;
				}

				if ( ! $result ) {
					\WP_CLI::error( "Record $id not found." );
					return;
				}

				\WP_CLI::success( "Record $id updated." );
				break;

			case 'delete':
				$id      = (int) ( $args[3] ?? 0 );
				$deleted = $db->delete( $id );

				if ( ! $deleted ) {
					\WP_CLI::error( "Record $id not found." );
					return;
				}

				\WP_CLI::success( "Record $id deleted." );
				break;

			default:
				\WP_CLI::error( "Unknown subcommand: $subcommand. Use: list, get, create, update, delete, migrate, schemas" );
		}
	}

	/**
	 * Migrate database storage.
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 *
	 * @return void
	 */
	private static function db_migrate( $args, $assoc_args ): void {
		$block  = $args[1] ?? '';
		$schema = $assoc_args['schema'] ?? ( $args[2] ?? 'default' );
		$to     = $assoc_args['to'] ?? '';

		if ( empty( $block ) ) {
			\WP_CLI::error( 'Block name required. Usage: wp bs db migrate <block> [schema] --to=storh' );
			return;
		}

		if ( 'storh' !== $to ) {
			\WP_CLI::error( 'Only --to=storh is supported.' );
			return;
		}

		$result = Database::migrate_to_storh( $block, $schema );

		if ( is_wp_error( $result ) ) {
			\WP_CLI::error( $result->get_error_message() );
			return;
		}

		\WP_CLI::log( 'Source: ' . $result['source_path'] );
		\WP_CLI::log( 'Target: ' . $result['target_path'] );
		\WP_CLI::log( 'Verify: ' . ( ! empty( $result['verify']['ok'] ) ? 'ok' : 'failed' ) );
		\WP_CLI::success(
			sprintf(
				'Migrated %d records from jsonc to storh for %s:%s. Target count: %d.',
				$result['source_count'],
				$result['block'],
				$result['schema'],
				$result['target_count']
			)
		);
	}

	/**
	 * List all registered database schemas.
	 *
	 * @param array $assoc_args Associative arguments.
	 *
	 * @return void
	 */
	private static function db_schemas( $assoc_args ) {
		$schemas = Database::get_all();
		$format  = $assoc_args['format'] ?? 'table';
		$rows    = array();

		foreach ( $schemas as $key => $schema ) {
			list( $block, $name ) = explode( ':', $key, 2 );
			$fields               = array_keys( $schema['fields'] ?? array() );

			$rows[] = array(
				'block'   => $block,
				'schema'  => $name,
				'storage' => $schema['storage'] ?? 'table',
				'fields'  => implode( ', ', $fields ),
			);
		}

		if ( empty( $rows ) ) {
			\WP_CLI::log( 'No schemas found.' );
			return;
		}

		\WP_CLI\Utils\format_items( $format, $rows, array( 'block', 'schema', 'storage', 'fields' ) );
	}

	/**
	 * Manage synced content files.
	 *
	 * ## OPTIONS
	 *
	 * <command>
	 * : Subcommand. One of: pull, push, status.
	 *
	 * [--post-type=<type>]
	 * : Limit to a configured post type.
	 *
	 * [--taxonomy=<taxonomy>]
	 * : Limit to a configured taxonomy.
	 *
	 * [--dry-run]
	 * : Show the plan without writing.
	 *
	 * [--prune]
	 * : Prune content-set owned database entities missing from files.
	 *
	 * [--yes]
	 * : Confirm destructive operations.
	 *
	 * [--format=<format>]
	 * : Output format. Default: table.
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 *
	 * @return void
	 */
	public static function content( $args, $assoc_args ) {
		$subcommand = $args[0] ?? 'status';
		$sync       = new Content_Sync();

		if ( 'push' === $subcommand && ! empty( $assoc_args['prune'] ) && empty( $assoc_args['yes'] ) && empty( $assoc_args['dry-run'] ) ) {
			\WP_CLI::error( 'Refusing to prune without --yes. Re-run with --dry-run to inspect the plan or --yes to confirm.' );
			return;
		}

		switch ( $subcommand ) {
			case 'pull':
				$rows = $sync->pull( $assoc_args );
				break;

			case 'push':
				$rows = $sync->push( $assoc_args );
				break;

			case 'status':
				$rows = $sync->status( $assoc_args );
				break;

			default:
				\WP_CLI::error( "Unknown subcommand: $subcommand. Use: pull, push, status" );
				return;
		}

		$format = $assoc_args['format'] ?? 'table';

		if ( empty( $rows ) ) {
			\WP_CLI::log( 'No content changes found.' );
			return;
		}

		\WP_CLI\Utils\format_items( $format, $rows, array( 'action', 'entity', 'id', 'uid', 'message' ) );

		foreach ( $rows as $row ) {
			if ( 'error' === ( $row['action'] ?? '' ) ) {
				\WP_CLI::halt( 1 );
			}
		}
	}

	/**
	 * Manage RPC functions.
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 *
	 * @return void
	 */
	public static function rpc( $args, $assoc_args ) {
		$subcommand = $args[0] ?? '';

		if ( 'list' === $subcommand ) {
			self::rpc_list( $assoc_args );
			return;
		}

		if ( 'call' !== $subcommand ) {
			\WP_CLI::error( "Unknown subcommand: $subcommand. Use: call, list" );
			return;
		}

		$block    = $args[1] ?? '';
		$function = $args[2] ?? '';

		if ( empty( $block ) || empty( $function ) ) {
			\WP_CLI::error( 'Usage: wp bs rpc call <block> <function> [--param=value]' );
			return;
		}

		$params = array_diff_key( $assoc_args, array_flip( array( 'format' ) ) );
		$result = Rpc::call( $block, $function, $params );

		if ( is_wp_error( $result ) ) {
			\WP_CLI::error( $result->get_error_message() );
			return;
		}

		\WP_CLI::log( wp_json_encode( $result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
	}

	/**
	 * List all registered RPC functions.
	 *
	 * @param array $assoc_args Associative arguments.
	 *
	 * @return void
	 */
	private static function rpc_list( $assoc_args ) {
		$all    = Rpc::get_all();
		$format = $assoc_args['format'] ?? 'table';
		$rows   = array();

		foreach ( $all as $block => $functions ) {
			foreach ( $functions as $name => $fn ) {
				$rows[] = array(
					'block'      => $block,
					'function'   => $name,
					'public'     => ! empty( $fn['public'] ) ? 'yes' : '',
					'capability' => is_array( $fn['capability'] ?? null )
						? implode( ', ', $fn['capability'] )
						: ( $fn['capability'] ?? '' ),
					'methods'    => implode( ', ', $fn['methods'] ?? array( 'POST' ) ),
				);
			}
		}

		if ( empty( $rows ) ) {
			\WP_CLI::log( 'No RPC functions found.' );
			return;
		}

		\WP_CLI\Utils\format_items( $format, $rows, array( 'block', 'function', 'public', 'capability', 'methods' ) );
	}

	/**
	 * Inspect and drain the runtime cache maintenance backlog.
	 *
	 * ## OPTIONS
	 *
	 * <status|cleanup|clear>
	 * : `status` counts legacy build locks, `cleanup` removes them to completion, `clear` purges the runtime cache.
	 *
	 * [--scope=<scope>]
	 * : With `clear`, purge one scope such as `runtime` across every namespace instead of everything.
	 *
	 * ## EXAMPLES
	 *
	 *     wp bs cache status
	 *     wp bs cache cleanup
	 *     wp bs cache clear
	 *     wp bs cache clear --scope=runtime
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 *
	 * @return void
	 */
	public static function cache( $args, $assoc_args ) {
		$subcommand = $args[0] ?? 'status';

		if ( 'status' === $subcommand ) {
			$count = Runtime_Cache::count_legacy_build_locks();
			\WP_CLI::log( sprintf( '%d legacy build lock(s) across %d cache namespace(s).', $count['locks'], $count['namespaces'] ) );
			$next = wp_next_scheduled( 'blockstudio/cache/cleanup_legacy_build_locks' );
			\WP_CLI::log( false === $next ? 'No cleanup batch is scheduled.' : sprintf( 'Next cleanup batch in %d second(s).', max( 0, $next - time() ) ) );
			return;
		}

		if ( 'clear' === $subcommand ) {
			$scope   = isset( $assoc_args['scope'] ) ? sanitize_key( (string) $assoc_args['scope'] ) : '';
			$removed = '' === $scope ? Runtime_Cache::purge() : Runtime_Cache::purge_every_namespace( $scope );
			\WP_CLI::success( sprintf( 'Removed %d cached file(s)%s. The next request rebuilds cold.', $removed, '' === $scope ? '' : " from the $scope scope" ) );
			return;
		}

		if ( 'cleanup' !== $subcommand ) {
			\WP_CLI::error( "Unknown subcommand: $subcommand. Use: status, cleanup, clear" );
			return;
		}

		$before = Runtime_Cache::count_legacy_build_locks();
		\WP_CLI::log( sprintf( 'Removing %d legacy build lock(s) across %d namespace(s)...', $before['locks'], $before['namespaces'] ) );

		$total = 0;
		do {
			$removed = Runtime_Cache::cleanup_legacy_build_locks_batch();
			$total  += $removed;
			if ( $removed > 0 ) {
				\WP_CLI::log( sprintf( '  removed %d (%d so far)', $removed, $total ) );
			}
		} while ( $removed > 0 );

		$after = Runtime_Cache::count_legacy_build_locks();
		\WP_CLI::success( sprintf( 'Removed %d lock(s). %d remain (recent or held locks are left for the next pass).', $total, $after['locks'] ) );
	}

	/**
	 * Manage cron jobs.
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 *
	 * @return void
	 */
	public static function cron( $args, $assoc_args ) {
		$subcommand = $args[0] ?? 'list';

		if ( 'list' === $subcommand ) {
			self::cron_list( $assoc_args );
			return;
		}

		if ( 'run' !== $subcommand ) {
			\WP_CLI::error( "Unknown subcommand: $subcommand. Use: list, run" );
			return;
		}

		$block = $args[1] ?? '';
		$job   = $args[2] ?? '';

		if ( empty( $block ) || empty( $job ) ) {
			\WP_CLI::error( 'Usage: wp bs cron run <block> <job>' );
			return;
		}

		$all = Cron::get_all();

		if ( ! isset( $all[ $block ][ $job ] ) ) {
			\WP_CLI::error( "Job not found: $block/$job" );
			return;
		}

		$callback = $all[ $block ][ $job ]['callback'];

		if ( ! is_callable( $callback ) ) {
			\WP_CLI::error( 'Job callback is not callable.' );
			return;
		}

		\WP_CLI::log( "Running $block/$job..." );
		call_user_func( $callback );
		\WP_CLI::success( 'Done.' );
	}

	/**
	 * List all registered cron jobs.
	 *
	 * @param array $assoc_args Associative arguments.
	 *
	 * @return void
	 */
	private static function cron_list( $assoc_args ) {
		$all    = Cron::get_all();
		$format = $assoc_args['format'] ?? 'table';
		$rows   = array();

		foreach ( $all as $block => $jobs ) {
			foreach ( $jobs as $name => $job ) {
				$hook = 'blockstudio_cron_' . str_replace( array( '/', '-' ), '_', $block ) . '_' . $name;
				$next = wp_next_scheduled( $hook );

				$rows[] = array(
					'block'    => $block,
					'job'      => $name,
					'schedule' => $job['schedule'] ?? 'daily',
					'next_run' => $next ? gmdate( 'Y-m-d H:i:s', $next ) : 'not scheduled',
				);
			}
		}

		if ( empty( $rows ) ) {
			\WP_CLI::log( 'No cron jobs found.' );
			return;
		}

		\WP_CLI\Utils\format_items( $format, $rows, array( 'block', 'job', 'schedule', 'next_run' ) );
	}

	/**
	 * Manage settings.
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 *
	 * @return void
	 */
	public static function settings( $args, $assoc_args ) {
		$subcommand = $args[0] ?? 'list';

		if ( 'get' === $subcommand ) {
			$key   = $args[1] ?? '';
			$value = Settings::get( $key );
			\WP_CLI::log( is_scalar( $value ) ? (string) $value : wp_json_encode( $value, JSON_PRETTY_PRINT ) );
			return;
		}

		if ( 'list' !== $subcommand ) {
			\WP_CLI::error( "Unknown subcommand: $subcommand. Use: list, get" );
			return;
		}

		$all = Settings::get_all();
		\WP_CLI::log( wp_json_encode( $all, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
	}

	/**
	 * Compile Tailwind CSS.
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 *
	 * @return void
	 */
	public static function tailwind( $args, $assoc_args ) {
		$subcommand = $args[0] ?? 'compile';

		if ( 'compile' === $subcommand ) {
			$html = $args[1] ?? '';

			if ( empty( $html ) && isset( $assoc_args['file'] ) ) {
				$file = $assoc_args['file'];
				if ( ! file_exists( $file ) ) {
					\WP_CLI::error( "File not found: $file" );
					return;
				}
				$html = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			}

			if ( empty( $html ) ) {
				\WP_CLI::error( 'Provide HTML as argument or via --file=<path>.' );
				return;
			}

			$tailwind = new Tailwind();
			$css      = $tailwind->compile( $html );

			\WP_CLI::log( $css );
			return;
		}

		if ( 'cache' === $subcommand ) {
			$action = $args[1] ?? 'path';

			if ( 'clear' === $action ) {
				$cache_dir = Tailwind::get_cache_dir();
				if ( is_dir( $cache_dir ) ) {
					$files = glob( $cache_dir . '/*' );
					foreach ( $files as $file ) {
						if ( is_file( $file ) ) {
							Runtime_Cache::delete_file( $file );
						}
					}
					\WP_CLI::success( 'Tailwind cache cleared.' );
				} else {
					\WP_CLI::log( 'No cache directory found.' );
				}
				return;
			}

			\WP_CLI::log( Tailwind::get_cache_dir() );
			return;
		}

		\WP_CLI::error( "Unknown subcommand: $subcommand. Use: compile, cache" );
	}

	/**
	 * Compile SCSS to CSS.
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 *
	 * @return void
	 */
	public static function scss( $args, $assoc_args ) {
		$subcommand = $args[0] ?? 'compile';

		if ( 'compile' !== $subcommand ) {
			\WP_CLI::error( "Unknown subcommand: $subcommand. Use: compile" );
			return;
		}

		$input = $args[1] ?? '';

		if ( empty( $input ) && isset( $assoc_args['file'] ) ) {
			$file = $assoc_args['file'];
			if ( ! file_exists( $file ) ) {
				\WP_CLI::error( "File not found: $file" );
				return;
			}
			$input = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$path  = $file;
		} else {
			$path = getcwd() . '/input.scss';
		}

		if ( empty( $input ) ) {
			\WP_CLI::error( 'Provide SCSS as argument or via --file=<path>.' );
			return;
		}

		try {
			$css = Assets::compile_scss( $input, $path );
			\WP_CLI::log( $css );
		} catch ( \Exception $e ) {
			\WP_CLI::error( 'SCSS compilation failed: ' . $e->getMessage() );
		}
	}

	/**
	 * Manage custom fields.
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 *
	 * @return void
	 */
	public static function fields( $args, $assoc_args ) {
		$subcommand = $args[0] ?? 'list';

		if ( 'list' !== $subcommand ) {
			\WP_CLI::error( "Unknown subcommand: $subcommand. Use: list" );
			return;
		}

		$registry = Field_Registry::instance();
		$all      = $registry->all();
		$format   = $assoc_args['format'] ?? 'table';
		$rows     = array();

		foreach ( $all as $name => $definition ) {
			$field_ids = array();
			foreach ( $definition['attributes'] ?? array() as $attr ) {
				if ( isset( $attr['id'] ) ) {
					$field_ids[] = $attr['id'];
				}
			}

			$rows[] = array(
				'name'   => $name,
				'title'  => $definition['title'] ?? '',
				'fields' => implode( ', ', $field_ids ),
			);
		}

		if ( empty( $rows ) ) {
			\WP_CLI::log( 'No custom fields found.' );
			return;
		}

		\WP_CLI\Utils\format_items( $format, $rows, array( 'name', 'title', 'fields' ) );
	}

	/**
	 * Manage assets.
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 *
	 * @return void
	 */
	public static function assets( $args, $assoc_args ) {
		$subcommand = $args[0] ?? 'list';

		if ( 'list' !== $subcommand ) {
			\WP_CLI::error( "Unknown subcommand: $subcommand. Use: list" );
			return;
		}

		$type   = $assoc_args['type'] ?? 'all';
		$format = $assoc_args['format'] ?? 'table';
		$rows   = array();

		if ( 'all' === $type || 'global' === $type ) {
			foreach ( Build::assets_global() as $handle => $url ) {
				$rows[] = array(
					'handle' => $handle,
					'type'   => 'global',
					'url'    => is_string( $url ) ? $url : '',
				);
			}
		}

		if ( 'all' === $type || 'admin' === $type ) {
			foreach ( Build::assets_admin() as $handle => $data ) {
				$rows[] = array(
					'handle' => $handle,
					'type'   => 'admin',
					'url'    => $data['path'] ?? '',
				);
			}
		}

		if ( 'all' === $type || 'editor' === $type ) {
			foreach ( Build::assets_block_editor() as $handle => $data ) {
				$rows[] = array(
					'handle' => $handle,
					'type'   => 'editor',
					'url'    => $data['path'] ?? '',
				);
			}
		}

		if ( 'all' === $type || 'registered' === $type ) {
			foreach ( Build::assets() as $asset_type => $assets ) {
				foreach ( $assets as $handle => $data ) {
					$rows[] = array(
						'handle' => $handle,
						'type'   => $asset_type,
						'url'    => $data['path'] ?? '',
					);
				}
			}
		}

		if ( empty( $rows ) ) {
			\WP_CLI::log( 'No assets found.' );
			return;
		}

		\WP_CLI\Utils\format_items( $format, $rows, array( 'handle', 'type', 'url' ) );
	}
}
