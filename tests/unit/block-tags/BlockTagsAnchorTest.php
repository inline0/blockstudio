<?php

use Blockstudio\Block_Tags;
use Blockstudio\Html_Parser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class BlockTagsAnchorTest extends TestCase {

	#[DataProvider( 'core_anchors' )]
	public function test_core_anchors_reach_attributes_and_saved_html( string $source, string $name, string $anchor, string $tag ): void {
		$blocks = ( new Html_Parser() )->parse_to_array( $source );
		$this->assertCount( 1, $blocks );
		$block = $blocks[0];
		$this->assertSame( $name, $block['blockName'] );
		$this->assertSame( $anchor, $block['attrs']['anchor'] );
		$this->assertArrayNotHasKey( 'id', $block['attrs'] );
		$this->assert_root_id( $block['innerHTML'], $anchor, $tag );
		$this->assert_root_id( implode( '', array_filter( $block['innerContent'], 'is_string' ) ), $anchor, $tag );
	}

	public static function core_anchors(): array {
		return array(
			'mapped paragraph'   => array( '<p id="intro">Hello</p>', 'core/paragraph', 'intro', 'P' ),
			'explicit paragraph' => array( '<block name="core/paragraph" anchor="intro">Hi</block>', 'core/paragraph', 'intro', 'P' ),
			'paragraph by id'    => array( '<block name="core/paragraph" id="intro">Hi</block>', 'core/paragraph', 'intro', 'P' ),
			'mapped heading'     => array( '<h2 id="title">Title</h2>', 'core/heading', 'title', 'H2' ),
			'explicit heading'   => array( '<block name="core/heading" level="3" anchor="title">Title</block>', 'core/heading', 'title', 'H3' ),
			'mapped group'       => array( '<div id="hero"><p>Child</p></div>', 'core/group', 'hero', 'DIV' ),
			'explicit group'     => array( '<block name="core/group" tagName="section" anchor="faq"><p>Child</p></block>', 'core/group', 'faq', 'SECTION' ),
			'unordered list'     => array( '<ul id="items"><li>Item</li></ul>', 'core/list', 'items', 'UL' ),
			'ordered list'       => array( '<ol id="steps"><li>Item</li></ol>', 'core/list', 'steps', 'OL' ),
			'quote'              => array( '<blockquote id="quote"><p>Text</p></blockquote>', 'core/quote', 'quote', 'BLOCKQUOTE' ),
			'separator'          => array( '<hr id="divider" />', 'core/separator', 'divider', 'HR' ),
			'table'              => array( '<table id="prices"><tbody><tr><td>1</td></tr></tbody></table>', 'core/table', 'prices', 'FIGURE' ),
			'button'             => array( '<block name="core/button" url="/join/" anchor="join">Join</block>', 'core/button', 'join', 'DIV' ),
			'buttons'            => array( '<block name="core/buttons" anchor="actions"><block name="core/button">Join</block></block>', 'core/buttons', 'actions', 'DIV' ),
			'columns'            => array( '<block name="core/columns" anchor="grid"><block name="core/column"><p>Child</p></block></block>', 'core/columns', 'grid', 'DIV' ),
			'image'              => array( '<block name="core/image" url="https://example.com/a.jpg" anchor="figure" />', 'core/image', 'figure', 'FIGURE' ),
			'cover'              => array( '<block name="core/cover" url="https://example.com/a.jpg" anchor="stage"><p>Child</p></block>', 'core/cover', 'stage', 'DIV' ),
			'spacer'             => array( '<block name="core/spacer" height="20px" anchor="gap" />', 'core/spacer', 'gap', 'DIV' ),
			'with a class'       => array( '<p class="lead" id="intro">Hello</p>', 'core/paragraph', 'intro', 'P' ),
		);
	}

	public function test_explicit_anchor_takes_precedence_over_id(): void {
		$block = Block_Tags::build_block_array( 'core/paragraph', array( 'anchor' => 'explicit', 'id' => 'alias' ), 'Hello' );
		$this->assertSame( 'explicit', $block['attrs']['anchor'] );
		$this->assertSame( '<p id="explicit">Hello</p>', $block['innerHTML'] );
	}

	public function test_numeric_id_becomes_a_string_anchor(): void {
		$blocks = ( new Html_Parser() )->parse_to_array( '<p id="7">Hello</p>' );
		$this->assertSame( array( 'anchor' => '7' ), $blocks[0]['attrs'] );
		$this->assertSame( '<p id="7">Hello</p>', $blocks[0]['innerHTML'] );
	}

	public function test_id_stays_the_media_id_of_blocks_that_declare_one(): void {
		$image = Block_Tags::build_block_array( 'core/image', array( 'id' => 12, 'url' => 'https://example.com/a.jpg' ) );
		$this->assertSame( 12, $image['attrs']['id'] );
		$this->assertArrayNotHasKey( 'anchor', $image['attrs'] );
		$this->assertNull( $this->root_id( $image['innerHTML'] ) );

		$cover = Block_Tags::build_block_array( 'core/cover', array( 'id' => 12, 'url' => 'https://example.com/a.jpg' ), '<p>Child</p>' );
		$this->assertSame( 12, $cover['attrs']['id'] );
		$this->assertArrayNotHasKey( 'anchor', $cover['attrs'] );
		$this->assertNull( $this->root_id( $cover['innerHTML'] ) );
	}

	public function test_anchors_do_not_spread_to_child_roots(): void {
		$blocks = Block_Tags::parse_all_elements( '<block name="core/group" anchor="parent"><p>First</p><p id="child">Second</p></block>' );
		$this->assertSame( 'parent', $this->root_id( $blocks[0]['innerHTML'] ) );
		$this->assertNull( $this->root_id( $blocks[0]['innerBlocks'][0]['innerHTML'] ) );
		$this->assertArrayNotHasKey( 'anchor', $blocks[0]['innerBlocks'][0]['attrs'] );
		$this->assertSame( 'child', $this->root_id( $blocks[0]['innerBlocks'][1]['innerHTML'] ) );
	}

	public function test_blocks_without_anchor_support_are_left_alone(): void {
		$more = Block_Tags::build_block_array( 'core/more', array( 'anchor' => 'more' ) );
		$this->assertStringNotContainsString( 'id=', $more['innerHTML'] );

		$custom = Block_Tags::build_block_array( 'anchor-test/custom', array( 'id' => 'field-value' ) );
		$this->assertSame( array( 'id' => 'field-value' ), $custom['attrs'] );
	}

	public function test_invalid_or_empty_anchors_do_not_change_saved_html(): void {
		foreach ( array( '', null, false, array( 'invalid' ) ) as $anchor ) {
			$block = Block_Tags::build_block_array( 'core/paragraph', array( 'anchor' => $anchor ), 'Hello' );
			$this->assertSame( '<p>Hello</p>', $block['innerHTML'] );
		}
	}

	public function test_anchor_is_escaped_without_creating_attributes(): void {
		$anchor = 'quoted" &value';
		$block  = Block_Tags::build_block_array( 'core/paragraph', array( 'anchor' => $anchor ), 'Hello' );
		$tag    = new WP_HTML_Tag_Processor( $block['innerHTML'] );
		$this->assertTrue( $tag->next_tag() );
		$this->assertSame( $anchor, $tag->get_attribute( 'id' ) );
		$this->assertNull( $tag->get_attribute( 'quoted' ) );
	}

	public function test_rendered_block_tag_prints_the_anchor(): void {
		$output = Block_Tags::render( '<block name="core/paragraph" anchor="intro">Hello</block>' );
		$this->assertSame( 'intro', $this->root_id( $output ) );
	}

	private function assert_root_id( string $html, string $anchor, string $tag ): void {
		$processor = new WP_HTML_Tag_Processor( $html );
		$this->assertTrue( $processor->next_tag() );
		$this->assertSame( $tag, $processor->get_tag() );
		$this->assertSame( $anchor, $processor->get_attribute( 'id' ), $html );
		$this->assertSame( 1, substr_count( $html, ' id=' ), $html );
	}

	private function root_id( string $html ): ?string {
		$processor = new WP_HTML_Tag_Processor( $html );
		$this->assertTrue( $processor->next_tag() );
		$id = $processor->get_attribute( 'id' );

		return is_string( $id ) ? $id : null;
	}
}
