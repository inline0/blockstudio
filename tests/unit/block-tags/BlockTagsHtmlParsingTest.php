<?php

use Blockstudio\Block_Tags;
use PHPUnit\Framework\TestCase;

class BlockTagsHtmlParsingTest extends TestCase {

	// Raw HTML element parsing (pages/patterns).

	public function test_paragraph_from_p_tag(): void {
		$blocks = Block_Tags::parse_all_elements( '<p>Hello world</p>' );
		$this->assertCount( 1, $blocks );
		$this->assertSame( 'core/paragraph', $blocks[0]['blockName'] );
		$this->assertStringContainsString( 'Hello world', $blocks[0]['innerHTML'] );
	}

	public function test_heading_from_h1(): void {
		$blocks = Block_Tags::parse_all_elements( '<h1>Title</h1>' );
		$this->assertCount( 1, $blocks );
		$this->assertSame( 'core/heading', $blocks[0]['blockName'] );
		$this->assertSame( 1, $blocks[0]['attrs']['level'] );
	}

	public function test_heading_from_h3(): void {
		$blocks = Block_Tags::parse_all_elements( '<h3>Subtitle</h3>' );
		$this->assertSame( 3, $blocks[0]['attrs']['level'] );
	}

	public function test_heading_all_levels(): void {
		for ( $level = 1; $level <= 6; $level++ ) {
			$blocks = Block_Tags::parse_all_elements( "<h{$level}>H{$level}</h{$level}>" );
			$this->assertSame( $level, $blocks[0]['attrs']['level'], "h{$level} level" );
		}
	}

	public function test_div_becomes_group(): void {
		$blocks = Block_Tags::parse_all_elements( '<div><p>Inside</p></div>' );
		$this->assertCount( 1, $blocks );
		$this->assertSame( 'core/group', $blocks[0]['blockName'] );
	}

	public function test_section_becomes_group(): void {
		$blocks = Block_Tags::parse_all_elements( '<section><p>Inside</p></section>' );
		$this->assertSame( 'core/group', $blocks[0]['blockName'] );
	}

	public function test_alias_tags_parse_before_html_fallback(): void {
		$filter = static function (): array {
			return array(
				'alias-card'      => 'theme/card',
				'alias-paragraph' => 'core/paragraph',
			);
		};

		add_filter( 'blockstudio/block_tags/tag_aliases', $filter );

		try {
			$blocks = Block_Tags::parse_all_elements(
				'<alias-card title="Feature"><alias-paragraph>Alias child</alias-paragraph></alias-card>'
			);
		} finally {
			remove_filter( 'blockstudio/block_tags/tag_aliases', $filter );
		}

		$this->assertCount( 1, $blocks );
		$this->assertSame( 'theme/card', $blocks[0]['blockName'] );
		$this->assertSame( 'Feature', $blocks[0]['attrs']['title'] ?? null );
		$this->assertCount( 1, $blocks[0]['innerBlocks'] );
		$this->assertSame( 'core/paragraph', $blocks[0]['innerBlocks'][0]['blockName'] );
		$this->assertStringContainsString( 'Alias child', $blocks[0]['innerBlocks'][0]['innerHTML'] );
	}

	public function test_unknown_custom_element_keeps_existing_text_fallback(): void {
		$blocks = Block_Tags::parse_all_elements( '<alias-unknown>Raw</alias-unknown>' );

		$this->assertCount( 1, $blocks );
		$this->assertSame( 'core/paragraph', $blocks[0]['blockName'] );
		$this->assertStringContainsString( 'Raw', $blocks[0]['innerHTML'] );
	}

	public function test_element_mapping_filter_maps_html_elements_to_custom_blocks(): void {
		$filter = static function ( array $mapping ): array {
			$mapping['section'] = 'theme/section';
			$mapping['h1']      = 'theme/heading';
			$mapping['img']     = 'theme/image';

			return $mapping;
		};

		add_filter( 'blockstudio/parser/element_mapping', $filter );

		try {
			$blocks = Block_Tags::parse_all_elements(
				'<section variant="hero"><h1 class="h1">Title</h1><img src="hero.png" alt="Hero" /></section>'
			);
		} finally {
			remove_filter( 'blockstudio/parser/element_mapping', $filter );
		}

		$this->assertCount( 1, $blocks );
		$this->assertSame( 'theme/section', $blocks[0]['blockName'] );
		$this->assertSame( 'hero', $blocks[0]['attrs']['variant'] );
		$this->assertCount( 2, $blocks[0]['innerBlocks'] );

		$heading = $blocks[0]['innerBlocks'][0];
		$this->assertSame( 'theme/heading', $heading['blockName'] );
		$this->assertSame( 1, $heading['attrs']['level'] );
		$this->assertSame( 'Title', $heading['attrs']['content'] );
		$this->assertSame( 'h1', $heading['attrs']['class'] );

		$image = $blocks[0]['innerBlocks'][1];
		$this->assertSame( 'theme/image', $image['blockName'] );
		$this->assertSame( 'hero.png', $image['attrs']['src'] );
		$this->assertSame( 'Hero', $image['attrs']['alt'] );
	}

	public function test_element_mapping_filter_supports_attribute_aware_mappers(): void {
		$filter = static function ( array $mapping ): array {
			$mapping['div'] = static function ( array $attrs ): string {
				if ( isset( $attrs['width'] ) ) {
					return 'theme/row';
				}

				if ( isset( $attrs['gap'] ) ) {
					return 'theme/flow';
				}

				return 'theme/div';
			};

			return $mapping;
		};

		add_filter( 'blockstudio/parser/element_mapping', $filter );

		try {
			$blocks = Block_Tags::parse_all_elements(
				'<div width="wide"><div gap="1rem"><p>Inside</p></div></div>'
			);
		} finally {
			remove_filter( 'blockstudio/parser/element_mapping', $filter );
		}

		$this->assertCount( 1, $blocks );
		$this->assertSame( 'theme/row', $blocks[0]['blockName'] );
		$this->assertSame( 'wide', $blocks[0]['attrs']['width'] );
		$this->assertCount( 1, $blocks[0]['innerBlocks'] );

		$flow = $blocks[0]['innerBlocks'][0];
		$this->assertSame( 'theme/flow', $flow['blockName'] );
		$this->assertSame( '1rem', $flow['attrs']['gap'] );
		$this->assertCount( 1, $flow['innerBlocks'] );
		$this->assertSame( 'core/paragraph', $flow['innerBlocks'][0]['blockName'] );
	}

	public function test_blockquote_becomes_quote(): void {
		$blocks = Block_Tags::parse_all_elements( '<blockquote><p>Quoted</p></blockquote>' );
		$this->assertSame( 'core/quote', $blocks[0]['blockName'] );
	}

	public function test_hr_becomes_separator(): void {
		$blocks = Block_Tags::parse_all_elements( '<hr />' );
		$this->assertCount( 1, $blocks );
		$this->assertSame( 'core/separator', $blocks[0]['blockName'] );
	}

	public function test_hr_without_slash(): void {
		$blocks = Block_Tags::parse_all_elements( '<hr>' );
		$this->assertCount( 1, $blocks );
		$this->assertSame( 'core/separator', $blocks[0]['blockName'] );
	}

	public function test_img_becomes_image(): void {
		$blocks = Block_Tags::parse_all_elements( '<img src="photo.jpg" alt="Photo" />' );
		$this->assertCount( 1, $blocks );
		$this->assertSame( 'core/image', $blocks[0]['blockName'] );
		$this->assertSame( 'photo.jpg', $blocks[0]['attrs']['url'] );
		$this->assertSame( 'Photo', $blocks[0]['attrs']['alt'] );
	}

	public function test_pre_becomes_preformatted(): void {
		$blocks = Block_Tags::parse_all_elements( '<pre>Preformatted text</pre>' );
		$this->assertSame( 'core/preformatted', $blocks[0]['blockName'] );
	}

	public function test_code_becomes_code_block(): void {
		$blocks = Block_Tags::parse_all_elements( '<code>const x = 1;</code>' );
		$this->assertSame( 'core/code', $blocks[0]['blockName'] );
	}

	public function test_ul_becomes_list(): void {
		$blocks = Block_Tags::parse_all_elements( '<ul><li>One</li><li>Two</li></ul>' );
		$this->assertSame( 'core/list', $blocks[0]['blockName'] );
		$this->assertCount( 2, $blocks[0]['innerBlocks'] );
	}

	public function test_ol_becomes_ordered_list(): void {
		$blocks = Block_Tags::parse_all_elements( '<ol><li>First</li></ol>' );
		$this->assertSame( 'core/list', $blocks[0]['blockName'] );
		$this->assertTrue( $blocks[0]['attrs']['ordered'] );
	}

	public function test_table_becomes_table_block(): void {
		$blocks = Block_Tags::parse_all_elements( '<table><tr><td>Cell</td></tr></table>' );
		$this->assertSame( 'core/table', $blocks[0]['blockName'] );
	}

	public function test_audio_becomes_audio_block(): void {
		$blocks = Block_Tags::parse_all_elements( '<audio src="song.mp3"></audio>' );
		$this->assertSame( 'core/audio', $blocks[0]['blockName'] );
	}

	public function test_video_becomes_video_block(): void {
		$blocks = Block_Tags::parse_all_elements( '<video src="clip.mp4"></video>' );
		$this->assertSame( 'core/video', $blocks[0]['blockName'] );
	}

	public function test_details_becomes_details_block(): void {
		$blocks = Block_Tags::parse_all_elements( '<details><summary>Title</summary>Content</details>' );
		$this->assertSame( 'core/details', $blocks[0]['blockName'] );
	}

	public function test_details_keeps_its_content_as_child_blocks(): void {
		$blocks = Block_Tags::parse_all_elements( "<details>\n  <summary>FAQ</summary>\n  <p>Answer</p>\n  <ul><li>One</li></ul>\n  <block name=\"core/paragraph\">Tagged</block>\n</details>" );

		$this->assertCount( 1, $blocks );
		$this->assertSame( array( 'summary' => 'FAQ' ), $blocks[0]['attrs'] );
		$this->assertSame(
			array( 'core/paragraph', 'core/list', 'core/paragraph' ),
			array_column( $blocks[0]['innerBlocks'], 'blockName' )
		);
		$this->assertSame(
			array( '<details class="wp-block-details"><summary>FAQ</summary>', null, null, null, '</details>' ),
			$blocks[0]['innerContent']
		);

		$content = serialize_blocks( $blocks );
		$this->assertStringContainsString( '<p>Answer</p>', $content );
		$this->assertStringContainsString( '<li>One</li>', $content );
		$this->assertStringContainsString( '<p>Tagged</p>', $content );
		$this->assertSame( 1, substr_count( $content, '<summary>' ) );
	}

	public function test_details_turns_loose_text_into_a_paragraph(): void {
		$blocks = Block_Tags::parse_all_elements( '<details><summary>Title</summary>Content</details>' );

		$this->assertCount( 1, $blocks[0]['innerBlocks'] );
		$this->assertSame( 'core/paragraph', $blocks[0]['innerBlocks'][0]['blockName'] );
		$this->assertSame( '<p>Content</p>', $blocks[0]['innerBlocks'][0]['innerHTML'] );
	}

	public function test_details_reads_a_summary_that_has_attributes(): void {
		$blocks = Block_Tags::parse_all_elements( '<details><summary class="lead">Title</summary><p>Content</p></details>' );

		$this->assertSame( 'Title', $blocks[0]['attrs']['summary'] );
		$this->assertSame( array( 'core/paragraph' ), array_column( $blocks[0]['innerBlocks'], 'blockName' ) );
	}

	public function test_details_without_content_has_no_child_blocks(): void {
		$blocks = Block_Tags::parse_all_elements( '<details><summary>Title</summary></details>' );

		$this->assertSame( array( 'summary' => 'Title' ), $blocks[0]['attrs'] );
		$this->assertSame( array(), $blocks[0]['innerBlocks'] );
		$this->assertSame(
			array( '<details class="wp-block-details"><summary>Title</summary>', '</details>' ),
			$blocks[0]['innerContent']
		);
	}

	public function test_details_does_not_take_the_summary_of_a_nested_details(): void {
		$blocks = Block_Tags::parse_all_elements( '<details><details><summary>Inner</summary><p>Content</p></details></details>' );

		$this->assertArrayNotHasKey( 'summary', $blocks[0]['attrs'] );
		$this->assertSame( 'Inner', $blocks[0]['innerBlocks'][0]['attrs']['summary'] );
	}

	public function test_details_inside_a_group_keeps_its_content(): void {
		$blocks = Block_Tags::parse_all_elements( '<div><details><summary>Title</summary><p>Content</p></details></div>' );

		$details = $blocks[0]['innerBlocks'][0];
		$this->assertSame( 'core/details', $details['blockName'] );
		$this->assertSame( array( 'core/paragraph' ), array_column( $details['innerBlocks'], 'blockName' ) );
	}

	// Plain text between tags.

	public function test_plain_text_becomes_paragraph(): void {
		$blocks = Block_Tags::parse_all_elements( 'Just plain text' );
		$this->assertCount( 1, $blocks );
		$this->assertSame( 'core/paragraph', $blocks[0]['blockName'] );
		$this->assertStringContainsString( 'Just plain text', $blocks[0]['innerHTML'] );
	}

	public function test_a_lone_shortcode_stays_a_shortcode(): void {
		$blocks = Block_Tags::parse_all_elements( "\n[download_checkout]\n" );
		$this->assertCount( 1, $blocks );
		$this->assertSame( 'core/shortcode', $blocks[0]['blockName'] );
		$this->assertSame( '[download_checkout]', $blocks[0]['innerHTML'] );
		$this->assertSame( array( '[download_checkout]' ), $blocks[0]['innerContent'] );

		$attributes = Block_Tags::parse_all_elements( '[sleek-view-widget id="3" theme="light"]' );
		$this->assertSame( 'core/shortcode', $attributes[0]['blockName'] );

		$text = Block_Tags::parse_all_elements( 'Read [download_checkout] first' );
		$this->assertSame( 'core/paragraph', $text[0]['blockName'] );
	}

	public function test_text_between_blocks(): void {
		$blocks = Block_Tags::parse_all_elements( '<h1>Title</h1>Some text<p>Paragraph</p>' );
		$this->assertCount( 3, $blocks );
		$this->assertSame( 'core/heading', $blocks[0]['blockName'] );
		$this->assertSame( 'core/paragraph', $blocks[1]['blockName'] );
		$this->assertStringContainsString( 'Some text', $blocks[1]['innerHTML'] );
		$this->assertSame( 'core/paragraph', $blocks[2]['blockName'] );
	}

	// Mixed: HTML + block tags.

	public function test_mixed_html_and_block_tags(): void {
		$blocks = Block_Tags::parse_all_elements(
			'<h1>Title</h1><block name="core/separator" /><p>After separator</p>'
		);
		$this->assertCount( 3, $blocks );
		$this->assertSame( 'core/heading', $blocks[0]['blockName'] );
		$this->assertSame( 'core/separator', $blocks[1]['blockName'] );
		$this->assertSame( 'core/paragraph', $blocks[2]['blockName'] );
	}

	public function test_mixed_html_and_bs_tags(): void {
		$blocks = Block_Tags::parse_all_elements(
			'<p>Before</p><bs:core-separator /><p>After</p>'
		);
		$this->assertCount( 3, $blocks );
		$this->assertSame( 'core/paragraph', $blocks[0]['blockName'] );
		$this->assertSame( 'core/separator', $blocks[1]['blockName'] );
		$this->assertSame( 'core/paragraph', $blocks[2]['blockName'] );
	}

	public function test_block_tag_inside_html_div(): void {
		$blocks = Block_Tags::parse_all_elements(
			'<div><block name="core/paragraph">Inside div</block></div>'
		);
		$this->assertCount( 1, $blocks );
		$this->assertSame( 'core/group', $blocks[0]['blockName'] );
		$this->assertCount( 1, $blocks[0]['innerBlocks'] );
		$this->assertSame( 'core/paragraph', $blocks[0]['innerBlocks'][0]['blockName'] );
	}

	// Nested raw HTML.

	public function test_nested_divs(): void {
		$blocks = Block_Tags::parse_all_elements(
			'<div><div><p>Deep</p></div></div>'
		);
		$this->assertCount( 1, $blocks );
		$this->assertSame( 'core/group', $blocks[0]['blockName'] );
	}

	// Multiple sibling elements.

	public function test_multiple_paragraphs(): void {
		$blocks = Block_Tags::parse_all_elements(
			'<p>First</p><p>Second</p><p>Third</p>'
		);
		$this->assertCount( 3, $blocks );
		foreach ( $blocks as $block ) {
			$this->assertSame( 'core/paragraph', $block['blockName'] );
		}
	}

	public function test_full_page_template(): void {
		$blocks = Block_Tags::parse_all_elements(
			'<h1>Page Title</h1>' .
			'<p>Introduction text.</p>' .
			'<h2>Section</h2>' .
			'<p>Section content.</p>' .
			'<img src="photo.jpg" alt="Photo" />' .
			'<hr />' .
			'<blockquote><p>A quote.</p></blockquote>'
		);
		$this->assertCount( 7, $blocks );
		$this->assertSame( 'core/heading', $blocks[0]['blockName'] );
		$this->assertSame( 'core/paragraph', $blocks[1]['blockName'] );
		$this->assertSame( 'core/heading', $blocks[2]['blockName'] );
		$this->assertSame( 'core/paragraph', $blocks[3]['blockName'] );
		$this->assertSame( 'core/image', $blocks[4]['blockName'] );
		$this->assertSame( 'core/separator', $blocks[5]['blockName'] );
		$this->assertSame( 'core/quote', $blocks[6]['blockName'] );
	}

	// HTML comments skipped.

	public function test_html_comments_skipped(): void {
		$blocks = Block_Tags::parse_all_elements(
			'<p>Before</p><!-- This is a comment --><p>After</p>'
		);
		$this->assertCount( 2, $blocks );
	}

	// Empty and edge cases.

	public function test_empty_input(): void {
		$this->assertSame( array(), Block_Tags::parse_all_elements( '' ) );
	}

	public function test_whitespace_only(): void {
		$this->assertSame( array(), Block_Tags::parse_all_elements( '   ' ) );
	}

	public function test_unknown_html_tag_text_becomes_paragraph(): void {
		$blocks = Block_Tags::parse_all_elements( '<custom-element>Content</custom-element>' );
		$this->assertCount( 1, $blocks );
		$this->assertSame( 'core/paragraph', $blocks[0]['blockName'] );
	}

	// Non-core block tags with inner content

	public function test_non_core_block_tag_with_inner_html(): void {
		$blocks = Block_Tags::parse_all_elements(
			'<block name="custom/panel"><p>Content</p></block>'
		);
		$this->assertCount( 1, $blocks );
		$this->assertSame( 'custom/panel', $blocks[0]['blockName'] );
		$this->assertCount( 1, $blocks[0]['innerBlocks'] );
		$this->assertSame( 'core/paragraph', $blocks[0]['innerBlocks'][0]['blockName'] );
		$this->assertStringContainsString( 'Content', $blocks[0]['innerBlocks'][0]['innerHTML'] );
	}

	public function test_nested_non_core_block_tags(): void {
		$blocks = Block_Tags::parse_all_elements(
			'<block name="custom/tabs"><block name="custom/panel"><p>Text</p></block></block>'
		);
		$this->assertCount( 1, $blocks );
		$this->assertSame( 'custom/tabs', $blocks[0]['blockName'] );
		$this->assertCount( 1, $blocks[0]['innerBlocks'] );

		$panel = $blocks[0]['innerBlocks'][0];
		$this->assertSame( 'custom/panel', $panel['blockName'] );
		$this->assertCount( 1, $panel['innerBlocks'] );
		$this->assertSame( 'core/paragraph', $panel['innerBlocks'][0]['blockName'] );
	}

	public function test_self_closing_non_core_block_tag(): void {
		$blocks = Block_Tags::parse_all_elements(
			'<block name="custom/divider" />'
		);
		$this->assertCount( 1, $blocks );
		$this->assertSame( 'custom/divider', $blocks[0]['blockName'] );
		$this->assertEmpty( $blocks[0]['innerBlocks'] );
	}

	public function test_non_core_block_with_multiple_inner_blocks(): void {
		$blocks = Block_Tags::parse_all_elements(
			'<block name="custom/section">'
			. '<p>First paragraph</p>'
			. '<h2>A heading</h2>'
			. '<p>Second paragraph</p>'
			. '</block>'
		);
		$this->assertCount( 1, $blocks );
		$this->assertSame( 'custom/section', $blocks[0]['blockName'] );
		$this->assertCount( 3, $blocks[0]['innerBlocks'] );
		$this->assertSame( 'core/paragraph', $blocks[0]['innerBlocks'][0]['blockName'] );
		$this->assertSame( 'core/heading', $blocks[0]['innerBlocks'][1]['blockName'] );
		$this->assertSame( 'core/paragraph', $blocks[0]['innerBlocks'][2]['blockName'] );
		$this->assertCount( 3, $blocks[0]['innerContent'] );
		$this->assertSame( array( null, null, null ), $blocks[0]['innerContent'] );
	}

	public function test_bs_syntax_resolves_hyphenated_namespaces(): void {
		register_block_type(
			'custom-theme/panel',
			array(
				'render_callback' => static fn (): string => '',
			)
		);

		try {
			$blocks = Block_Tags::parse_all_elements(
				'<bs:custom-theme-panel><p>Panel content</p></bs:custom-theme-panel>'
			);
		} finally {
			unregister_block_type( 'custom-theme/panel' );
		}

		$this->assertCount( 1, $blocks );
		$this->assertSame( 'custom-theme/panel', $blocks[0]['blockName'] );
		$this->assertCount( 1, $blocks[0]['innerBlocks'] );
		$this->assertSame( array( null ), $blocks[0]['innerContent'] );
	}

	public function test_non_core_block_with_attributes_and_inner_content(): void {
		$blocks = Block_Tags::parse_all_elements(
			'<block name="bsui/tabs-panel" value="tab1"><p>Features content here.</p></block>'
		);
		$this->assertCount( 1, $blocks );
		$this->assertSame( 'bsui/tabs-panel', $blocks[0]['blockName'] );
		$this->assertSame( 'tab1', $blocks[0]['attrs']['value'] );
		$this->assertCount( 1, $blocks[0]['innerBlocks'] );
		$this->assertSame( 'core/paragraph', $blocks[0]['innerBlocks'][0]['blockName'] );
	}

	public function test_bs_syntax_non_core_block_with_inner_content(): void {
		$blocks = Block_Tags::parse_all_elements(
			'<bs:bsui-tabs-panel value="tab1"><p>Panel content</p></bs:bsui-tabs-panel>'
		);
		$this->assertCount( 1, $blocks );
		$this->assertSame( 'bsui/tabs-panel', $blocks[0]['blockName'] );
		$this->assertCount( 1, $blocks[0]['innerBlocks'] );
	}
}
