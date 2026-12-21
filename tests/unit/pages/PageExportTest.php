<?php
/**
 * Page export, preview, and single-folder sync tests.
 *
 * @package Blockstudio
 */

// phpcs:disable WordPress.WP.AlternativeFunctions

use Blockstudio\Page_Exporter;
use Blockstudio\Page_Sync;
use Blockstudio\Pages;
use PHPUnit\Framework\TestCase;

/**
 * Verifies round-trip page export, dry-run preview, and single-folder sync.
 */
class PageExportTest extends TestCase {

	private string $temp_root;

	private string $pages_path;

	private int $user = 0;

	/**
	 * Post IDs created outside managed pages for cleanup.
	 *
	 * @var array<int, int>
	 */
	private array $created_posts = array();

	protected function setUp(): void {
		$this->user = get_current_user_id();
		wp_set_current_user( 1 );

		$this->temp_root  = wp_normalize_path( get_temp_dir() . 'blockstudio-page-export-' . wp_generate_uuid4() );
		$this->pages_path = $this->temp_root . '/pages';
		wp_mkdir_p( $this->pages_path );

		$this->delete_managed_posts();
		delete_option( 'blockstudio_pages_successful_source_identity' );
		Pages::reset();
		add_filter( 'blockstudio/pages/paths', array( $this, 'filter_paths' ), PHP_INT_MAX );
	}

	protected function tearDown(): void {
		remove_filter( 'blockstudio/pages/paths', array( $this, 'filter_paths' ), PHP_INT_MAX );

		foreach ( $this->created_posts as $post_id ) {
			wp_delete_post( $post_id, true );
		}
		$this->created_posts = array();

		$this->delete_managed_posts();
		$this->remove_directory( $this->temp_root );
		delete_option( 'blockstudio_pages_successful_source_identity' );
		Pages::reset();
		wp_set_current_user( $this->user );
	}

	public function filter_paths(): array {
		return array( $this->pages_path );
	}

	public function test_export_writes_tag_form_and_round_trips_after_editor_save_differences(): void {
		$this->write_page(
			'landing',
			"<h2 key=\"hero-title\" id=\"intro\">Welcome&nbsp;home</h2>\n<p key=\"lead\" class=\"intro\">A&nbsp;paragraph &amp; more.</p>\n<div key=\"card\" class=\"feature\">\n  <ul>\n    <li>First item</li>\n    <li class=\"accent\">Second item</li>\n  </ul>\n  <block name=\"core/buttons\">\n    <block name=\"core/button\" className=\"is-style-outline\" url=\"/contact\">Get in touch</block>\n  </block>\n</div>",
			array(
				'title'        => 'Landing Page',
				'slug'         => 'export-landing',
				'templateLock' => false,
				'order'        => 3,
				'meta'         => array( 'section' => 'marketing' ),
			)
		);

		$report = Pages::reconcile( array( 'full' => true, 'plan_valid' => true ) );
		$this->assertSame( 1, $report['created'] );
		$post_id = $report['pages']['landing']['postId'];

		// Simulate the five differences WordPress's block editor introduces on save:
		// extra whitespace between blocks, __BLOCKSTUDIO_KEY placed last, omitted
		// defaults (level: 2, ordered: false), UTF-8 NBSP vs &nbsp;, and markup-sourced
		// attributes (id="intro" on heading, url on button) kept only in HTML.
		$editor_saved = implode(
			"\n\n",
			array(
				"<!-- wp:heading {\"__BLOCKSTUDIO_KEY\":\"hero-title\"} -->\n<h2 class=\"wp-block-heading\" id=\"intro\">Welcome\xC2\xA0home</h2>\n<!-- /wp:heading -->",
				"<!-- wp:paragraph {\"className\":\"intro\",\"__BLOCKSTUDIO_KEY\":\"lead\"} -->\n<p class=\"intro\">A&nbsp;paragraph &amp; more.</p>\n<!-- /wp:paragraph -->",
				"<!-- wp:group {\"className\":\"feature\",\"__BLOCKSTUDIO_KEY\":\"card\"} -->\n<div class=\"wp-block-group feature\"><!-- wp:list -->\n<ul class=\"wp-block-list\"><!-- wp:list-item -->\n<li>First item</li>\n<!-- /wp:list-item -->\n\n<!-- wp:list-item {\"className\":\"accent\"} -->\n<li class=\"accent\">Second item</li>\n<!-- /wp:list-item --></ul>\n<!-- /wp:list -->\n\n<!-- wp:buttons -->\n<div class=\"wp-block-buttons\"><!-- wp:button {\"className\":\"is-style-outline\"} -->\n<div class=\"wp-block-button is-style-outline\"><a class=\"wp-block-button__link wp-element-button\" href=\"/contact\">Get in touch</a></div>\n<!-- /wp:button --></div>\n<!-- /wp:buttons --></div>\n<!-- /wp:group -->",
			)
		);

		wp_update_post(
			wp_slash(
				array(
					'ID'           => $post_id,
					'post_content' => $editor_saved,
				)
			)
		);

		$export_dir = $this->temp_root . '/exported/landing';
		$exported   = Pages::export( 'landing', $export_dir );

		$this->assertIsArray( $exported );
		$this->assertSame( $post_id, $exported['postId'] );
		$this->assertSame( 'landing', $exported['name'] );
		$this->assertSame( 'tags', $exported['format'] );
		$this->assertTrue( $exported['verified'] );
		$this->assertSame( array(), $exported['fallbackBlocks'] );
		$this->assertFileExists( $export_dir . '/page.json' );
		$this->assertFileExists( $export_dir . '/index.php' );

		$json = json_decode( (string) file_get_contents( $export_dir . '/page.json' ), true );
		$this->assertSame( 'landing', $json['name'] );
		$this->assertSame( 'Landing Page', $json['title'] );
		$this->assertSame( 'export-landing', $json['slug'] );
		$this->assertSame( $post_id, $json['postId'] );
		$this->assertFalse( $json['templateLock'] );
		$this->assertSame( 3, $json['order'] );
		$this->assertSame( array( 'section' => 'marketing' ), $json['meta'] );

		$tag_source = (string) file_get_contents( $export_dir . '/index.php' );
		$this->assertStringNotContainsString( '<!-- wp:', $tag_source );
		$this->assertStringContainsString( '<h2 key="hero-title" id="intro">', $tag_source );
		$this->assertStringContainsString( '<p key="lead" class="intro">', $tag_source );

		$preview = Pages::preview( $export_dir );
		$this->assertIsArray( $preview );
		$this->assertTrue( Page_Exporter::blocks_equivalent( parse_blocks( $editor_saved ), $preview['blocks'] ) );

		// Sync the exported folder unchanged and confirm the stored post remains equivalent.
		$synced = Pages::sync_folder( $export_dir, array( 'authoritative' => true ) );
		$this->assertIsArray( $synced );
		$this->assertSame( $post_id, $synced['postId'] );
		$this->assertTrue(
			Page_Exporter::blocks_equivalent(
				parse_blocks( $editor_saved ),
				parse_blocks( (string) get_post_field( 'post_content', $post_id ) )
			)
		);
		$this->assertSame( '', (string) get_post_meta( $post_id, '_blockstudio_template_lock', true ) );
	}

	public function test_export_handles_blockstudio_blocks_with_flat_and_top_level_attributes(): void {
		$content = implode(
			"\n\n",
			array(
				'<!-- wp:blockstudio/type-text {"blockstudio":{"attributes":{"text":"Hello & welcome"}},"__BLOCKSTUDIO_KEY":"intro"} /-->',
				'<!-- wp:blockstudio/type-text {"align":"wide","className":"custom-box","blockstudio":{"attributes":{"text":"007"}}} /-->',
			)
		);

		$post_id = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => 'page',
					'post_status'  => 'publish',
					'post_title'   => 'Blocks Page',
					'post_name'    => 'export-bs-blocks',
					'post_content' => $content,
				)
			)
		);
		$this->created_posts[] = $post_id;

		$export_dir = $this->temp_root . '/exported/bs-blocks';
		$exported   = Pages::export( $post_id, $export_dir );

		$this->assertIsArray( $exported );
		$this->assertSame( 'tags', $exported['format'] );
		$this->assertTrue( $exported['verified'] );

		$source = (string) file_get_contents( $export_dir . '/index.php' );
		$this->assertStringContainsString( '<block name="blockstudio/type-text" key="intro" text="Hello &amp; welcome" />', $source );
		$this->assertStringContainsString( 'align="wide"', $source );

		$preview = Pages::preview( $export_dir );
		$this->assertIsArray( $preview );
		$this->assertSame( 'Hello & welcome', $preview['blocks'][0]['attrs']['blockstudio']['attributes']['text'] );
		$this->assertSame( 'intro', $preview['blocks'][0]['attrs']['__BLOCKSTUDIO_KEY'] );
		$this->assertSame( 'wide', $preview['blocks'][1]['attrs']['align'] );
		$this->assertSame( '007', $preview['blocks'][1]['attrs']['blockstudio']['attributes']['text'] );
	}

	public function test_export_falls_back_to_serialized_blocks_or_errors_in_strict_tags_mode(): void {
		// core/paragraph with text alignment adds a saved wrapper class that tag form does not synthesize.
		$content = "<!-- wp:paragraph {\"align\":\"center\"} -->\n<p class=\"has-text-align-center\">Centered copy</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:vendor/custom-card {\"variant\":\"dark\"} -->\n<div class=\"vendor-card\"><span>Static saved markup</span></div>\n<!-- /wp:vendor/custom-card -->";

		$post_id = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => 'page',
					'post_status'  => 'draft',
					'post_title'   => 'Fallback Page',
					'post_name'    => 'export-fallback',
					'post_content' => $content,
				)
			)
		);
		$this->created_posts[] = $post_id;

		$strict_dir = $this->temp_root . '/exported/strict';
		$strict     = Pages::export( $post_id, $strict_dir, array( 'format' => 'tags' ) );
		$this->assertInstanceOf( WP_Error::class, $strict );
		$this->assertSame( 'export_roundtrip_failed', $strict->get_error_code() );
		$this->assertStringContainsString( 'vendor/custom-card', $strict->get_error_message() );
		$this->assertDirectoryDoesNotExist( $strict_dir );

		$auto_dir = $this->temp_root . '/exported/auto';
		$auto     = Pages::export( $post_id, $auto_dir );
		$this->assertIsArray( $auto );
		$this->assertSame( 'blocks', $auto['format'] );
		$this->assertTrue( $auto['verified'] );
		$this->assertContains( 'vendor/custom-card', $auto['fallbackBlocks'] );

		$preview = Pages::preview( $auto_dir );
		$this->assertIsArray( $preview );
		$this->assertTrue( Page_Exporter::blocks_equivalent( parse_blocks( $content ), $preview['blocks'] ) );

		$explicit_dir = $this->temp_root . '/exported/explicit-blocks';
		$explicit     = Pages::export( $post_id, $explicit_dir, array( 'format' => 'blocks' ) );
		$this->assertIsArray( $explicit );
		$this->assertSame( 'blocks', $explicit['format'] );
		$this->assertSame( array(), $explicit['fallbackBlocks'] );
	}

	public function test_export_reads_a_group_anchor_that_the_editor_keeps_only_in_markup(): void {
		// The editor drops `anchor` from the comment of a static block on save and keeps the root `id`.
		$content = implode(
			"\n\n",
			array(
				"<!-- wp:group {\"tagName\":\"section\",\"className\":\"wu-section\",\"layout\":{\"type\":\"default\"}} -->\n<section id=\"faq\" class=\"wp-block-group wu-section\"><!-- wp:paragraph -->\n<p>Hello</p>\n<!-- /wp:paragraph --></section>\n<!-- /wp:group -->",
				"<!-- wp:group {\"layout\":{\"type\":\"constrained\"}} -->\n<div id=\"contact\" class=\"wp-block-group\"><!-- wp:paragraph -->\n<p>World</p>\n<!-- /wp:paragraph --></div>\n<!-- /wp:group -->",
			)
		);

		$post_id = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => 'page',
					'post_status'  => 'publish',
					'post_title'   => 'Anchors Page',
					'post_name'    => 'export-anchors',
					'post_content' => $content,
				)
			)
		);
		$this->created_posts[] = $post_id;

		$export_dir = $this->temp_root . '/exported/anchors';
		$exported   = Pages::export( $post_id, $export_dir, array( 'format' => 'tags' ) );

		$this->assertIsArray( $exported );
		$this->assertSame( 'tags', $exported['format'] );
		$this->assertSame( array(), $exported['fallbackBlocks'] );

		$source = (string) file_get_contents( $export_dir . '/index.php' );
		$this->assertStringContainsString( '<block name="core/group" tagName="section" className="wu-section" layout=\'{"type":"default"}\' anchor="faq">', $source );
		$this->assertStringContainsString( '<div layout=\'{"type":"constrained"}\' id="contact">', $source );

		$preview = Pages::preview( $export_dir );
		$this->assertIsArray( $preview );
		$this->assertSame( 'faq', $preview['blocks'][0]['attrs']['anchor'] );
		$this->assertStringContainsString( '<section id="faq" class="wp-block-group wu-section">', $preview['content'] );
		$this->assertStringContainsString( '<div id="contact" class="wp-block-group">', $preview['content'] );
		$this->assertTrue( Page_Exporter::blocks_equivalent( parse_blocks( $content ), $preview['blocks'] ) );
	}

	public function test_sync_writes_a_group_anchor_to_the_root_id(): void {
		$preview = ( new Page_Sync() )->preview(
			array(
				'name'           => 'group-anchors',
				'contentType'    => 'php',
				'inline_content' => '<div id="hero" class="wide"><p>One</p></div><block name="core/group" tagName="section" anchor="faq"><p>Two</p></block><div><p>Three</p></div>',
			)
		);

		$this->assertSame( 'hero', $preview['blocks'][0]['attrs']['anchor'] );
		$this->assertArrayNotHasKey( 'id', $preview['blocks'][0]['attrs'] );
		$this->assertStringContainsString( '<div id="hero" class="wp-block-group wide">', $preview['content'] );
		$this->assertStringContainsString( '<section id="faq" class="wp-block-group">', $preview['content'] );
		$this->assertStringContainsString( '<div class="wp-block-group">', $preview['content'] );
	}

	public function test_export_keeps_a_numeric_value_of_a_registered_string_attribute(): void {
		register_block_type(
			'export-test/form',
			array(
				'attributes'      => array(
					'formId' => array( 'type' => 'string' ),
					'count'  => array( 'type' => 'number' ),
					'title'  => array(
						'type'    => 'boolean',
						'default' => true,
					),
					'ajax'   => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
				'render_callback' => '__return_empty_string',
			)
		);

		try {
			$content = '<!-- wp:export-test/form {"formId":"3","count":2,"title":false,"ajax":true} /-->';
			$post_id = wp_insert_post(
				wp_slash(
					array(
						'post_type'    => 'page',
						'post_status'  => 'publish',
						'post_title'   => 'Form Page',
						'post_name'    => 'export-form',
						'post_content' => $content,
					)
				)
			);
			$this->created_posts[] = $post_id;

			$export_dir = $this->temp_root . '/exported/form';
			$exported   = Pages::export( $post_id, $export_dir, array( 'format' => 'tags' ) );

			$this->assertIsArray( $exported );
			$this->assertSame( 'tags', $exported['format'] );

			$source = (string) file_get_contents( $export_dir . '/index.php' );
			$this->assertStringContainsString( '<block name="export-test/form" formId="3" count="2" title="false" ajax="true" />', $source );

			$preview = Pages::preview( $export_dir );
			$this->assertIsArray( $preview );
			$this->assertSame( '3', $preview['blocks'][0]['attrs']['formId'] );
			$this->assertSame( 2, $preview['blocks'][0]['attrs']['count'] );

			// WordPress removes an attribute whose value does not match its registered type.
			$rendered = WP_Block_Type_Registry::get_instance()->get_registered( 'export-test/form' )->prepare_attributes_for_render( $preview['blocks'][0]['attrs'] );
			$this->assertSame( '3', $rendered['formId'] ?? null );
			$this->assertTrue( Page_Exporter::blocks_equivalent( parse_blocks( $content ), $preview['blocks'] ) );

			// A number written in a form the tag cannot give back stays block markup.
			foreach ( array( '007', '1.0', '1e3', ' 3' ) as $index => $value ) {
				$padded = wp_insert_post(
					wp_slash(
						array(
							'post_type'    => 'page',
							'post_status'  => 'publish',
							'post_title'   => 'Form Page ' . $index,
							'post_name'    => 'export-form-' . $index,
							'post_content' => '<!-- wp:export-test/form ' . wp_json_encode( array( 'formId' => $value ) ) . ' /-->',
						)
					)
				);
				$this->created_posts[] = $padded;

				$auto = Pages::export( $padded, $this->temp_root . '/exported/form-' . $index );
				$this->assertIsArray( $auto );
				$this->assertSame( 'blocks', $auto['format'], $value );
				$this->assertContains( 'export-test/form', $auto['fallbackBlocks'], $value );
			}
		} finally {
			unregister_block_type( 'export-test/form' );
		}
	}

	public function test_preview_does_not_mutate_wordpress_and_sync_folder_never_prunes_other_pages(): void {
		$this->write_page( 'keep-me', '<p>Stay intact</p>', array( 'slug' => 'export-keep-me' ) );
		$this->write_page( 'target', '<h1 key="title">Original</h1><p>Before edit</p>', array( 'slug' => 'export-target', 'templateLock' => false ) );

		$report = Pages::reconcile( array( 'full' => true, 'plan_valid' => true ) );
		$this->assertSame( 2, $report['created'] );

		$keep_id   = $report['pages']['keep-me']['postId'];
		$target_id = $report['pages']['target']['postId'];

		// Attach target under keep-me to confirm single-folder sync preserves hierarchy.
		wp_update_post(
			array(
				'ID'          => $target_id,
				'post_parent' => $keep_id,
			)
		);

		$export_dir = $this->temp_root . '/outside-theme/target';
		$exported   = Pages::export( $target_id, $export_dir );
		$this->assertIsArray( $exported );

		file_put_contents( $export_dir . '/index.php', "<h1 key=\"title\">Edited by agent</h1>\n<p>After edit</p>\n" );

		$before_content = (string) get_post_field( 'post_content', $target_id );
		$preview        = Pages::preview( $export_dir );

		$this->assertIsArray( $preview );
		$this->assertStringContainsString( 'Edited by agent', $preview['content'] );
		$this->assertSame( $before_content, (string) get_post_field( 'post_content', $target_id ) );

		$synced = Pages::sync_folder(
			$export_dir,
			array(
				'post_id'       => $target_id,
				'authoritative' => true,
			)
		);

		$this->assertIsArray( $synced );
		$this->assertSame( 'updated', $synced['status'] );
		$this->assertSame( $target_id, $synced['postId'] );

		$updated_post = get_post( $target_id );
		$this->assertInstanceOf( WP_Post::class, $updated_post );
		$this->assertStringContainsString( 'Edited by agent', $updated_post->post_content );
		$this->assertSame( $keep_id, (int) $updated_post->post_parent );

		// The other managed page must remain published and untouched.
		$kept_post = get_post( $keep_id );
		$this->assertInstanceOf( WP_Post::class, $kept_post );
		$this->assertSame( 'publish', $kept_post->post_status );
		$this->assertStringContainsString( 'Stay intact', $kept_post->post_content );
	}

	public function test_page_sync_preview_returns_blocks_content_and_dropped_attributes(): void {
		$sync    = new Page_Sync();
		$preview = $sync->preview(
			array(
				'name'           => 'preview-only',
				'contentType'    => 'php',
				'inline_content' => '<h2>Heading</h2><p>Body</p>',
			)
		);

		$this->assertCount( 2, $preview['blocks'] );
		$this->assertSame( 'core/heading', $preview['blocks'][0]['blockName'] );
		$this->assertSame( 'core/paragraph', $preview['blocks'][1]['blockName'] );
		$this->assertStringContainsString( '<!-- wp:heading', $preview['content'] );
		$this->assertSame( array(), $preview['dropped_attributes'] );
	}

	public function test_export_and_folder_errors_are_reported_cleanly(): void {
		$missing_post = Pages::export( 99999999, $this->temp_root . '/missing-post' );
		$this->assertInstanceOf( WP_Error::class, $missing_post );
		$this->assertSame( 'page_not_found', $missing_post->get_error_code() );

		$missing_folder = Pages::preview( $this->temp_root . '/does-not-exist' );
		$this->assertInstanceOf( WP_Error::class, $missing_folder );
		$this->assertSame( 'invalid_page_folder', $missing_folder->get_error_code() );

		$empty_dir = $this->temp_root . '/empty';
		wp_mkdir_p( $empty_dir );
		$empty = Pages::sync_folder( $empty_dir );
		$this->assertInstanceOf( WP_Error::class, $empty );
		$this->assertSame( 'page_not_found', $empty->get_error_code() );

		$multi_dir = $this->temp_root . '/multi';
		wp_mkdir_p( $multi_dir . '/one' );
		wp_mkdir_p( $multi_dir . '/two' );
		file_put_contents( $multi_dir . '/one/page.json', wp_json_encode( array( 'name' => 'one' ) ) );
		file_put_contents( $multi_dir . '/one/index.php', '<p>One</p>' );
		file_put_contents( $multi_dir . '/two/page.json', wp_json_encode( array( 'name' => 'two' ) ) );
		file_put_contents( $multi_dir . '/two/index.php', '<p>Two</p>' );

		$multi = Pages::preview( $multi_dir );
		$this->assertInstanceOf( WP_Error::class, $multi );
		$this->assertSame( 'multiple_pages_found', $multi->get_error_code() );
	}

	private function write_page( string $name, string $html, array $overrides = array() ): void {
		$directory = $this->pages_path . '/' . $name;
		wp_mkdir_p( $directory );
		file_put_contents(
			$directory . '/page.json',
			wp_json_encode(
				array_merge(
					array(
						'name'       => $name,
						'title'      => ucfirst( $name ),
						'slug'       => 'export-' . $name,
						'postType'   => 'page',
						'postStatus' => 'publish',
					),
					$overrides
				)
			)
		);
		file_put_contents( $directory . '/index.php', $html );
	}

	private function delete_managed_posts(): void {
		foreach ( ( new Page_Sync() )->managed_posts() as $post ) {
			wp_delete_post( $post->ID, true );
		}
	}

	private function remove_directory( string $path ): void {
		if ( ! is_dir( $path ) ) {
			return;
		}

		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $path, RecursiveDirectoryIterator::SKIP_DOTS ),
			RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ( $iterator as $item ) {
			if ( $item->isDir() ) {
				rmdir( $item->getPathname() );
			} else {
				unlink( $item->getPathname() );
			}
		}
		rmdir( $path );
	}
}
