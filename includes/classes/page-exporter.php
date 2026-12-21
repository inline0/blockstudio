<?php
/**
 * Page Exporter class.
 *
 * Writes a WordPress page from the database back to a Blockstudio page folder
 * (`page.json` and `index.php`) and verifies round-trip block equivalence.
 *
 * @package Blockstudio
 */

namespace Blockstudio;

use WP_Block_Type_Registry;
use WP_Error;
use WP_Post;

/**
 * Exports WordPress pages into Blockstudio page folders.
 *
 * @since 7.7.16
 */
class Page_Exporter {

	/**
	 * Default HTML tag to core block mapping, matching Block_Tags::$html_tag_map.
	 *
	 * @var array<string, string>
	 */
	private const DEFAULT_HTML_TAG_MAP = array(
		'p'          => 'core/paragraph',
		'h1'         => 'core/heading',
		'h2'         => 'core/heading',
		'h3'         => 'core/heading',
		'h4'         => 'core/heading',
		'h5'         => 'core/heading',
		'h6'         => 'core/heading',
		'div'        => 'core/group',
		'section'    => 'core/group',
		'main'       => 'core/group',
		'header'     => 'core/group',
		'footer'     => 'core/group',
		'article'    => 'core/group',
		'aside'      => 'core/group',
		'blockquote' => 'core/quote',
		'hr'         => 'core/separator',
		'img'        => 'core/image',
		'pre'        => 'core/preformatted',
		'code'       => 'core/code',
		'ul'         => 'core/list',
		'ol'         => 'core/list',
		'table'      => 'core/table',
		'figure'     => 'core/image',
		'audio'      => 'core/audio',
		'video'      => 'core/video',
		'details'    => 'core/details',
	);

	/**
	 * HTML void elements whose optional self-closing slash does not change semantics.
	 *
	 * @var array<string, true>
	 */
	private const VOID_HTML_TAGS = array(
		'area'   => true,
		'base'   => true,
		'br'     => true,
		'col'    => true,
		'embed'  => true,
		'hr'     => true,
		'img'    => true,
		'input'  => true,
		'link'   => true,
		'meta'   => true,
		'param'  => true,
		'source' => true,
		'track'  => true,
		'wbr'    => true,
	);

	/**
	 * Export one WordPress page into a page folder (`page.json` and `index.php`).
	 *
	 * By default (`format => 'auto'`), exports blocks in Blockstudio block-tag
	 * form whenever Blockstudio's sync parser reproduces equivalent blocks, and
	 * falls back to serialized WordPress block markup when a block cannot
	 * round-trip through tag form. Pass `format => 'tags'` to fail instead of
	 * falling back, or `format => 'blocks'` to write serialized block markup.
	 *
	 * @since 7.7.16
	 *
	 * @param int|string|WP_Post $page   Post ID, WP_Post, or synced page key/name.
	 * @param string             $folder Target directory path (may be outside the theme).
	 * @param array              $args   Optional `format` (`auto`|`tags`|`blocks`) and `verify` (`bool`).
	 *
	 * @return array|WP_Error Export report or WP_Error on failure.
	 */
	public static function export( int|string|WP_Post $page, string $folder, array $args = array() ): array|WP_Error {
		$post = self::resolve_post( $page );
		if ( is_wp_error( $post ) ) {
			return $post;
		}

		$folder = trim( $folder );
		if ( '' === $folder || str_contains( $folder, "\0" ) ) {
			return new WP_Error( 'invalid_export_folder', 'A valid target folder path is required.' );
		}

		$folder = untrailingslashit( wp_normalize_path( $folder ) );
		if ( file_exists( $folder ) && ! is_dir( $folder ) ) {
			return new WP_Error( 'invalid_export_folder', sprintf( 'Export path "%s" exists and is not a directory.', $folder ) );
		}

		$format = (string) ( $args['format'] ?? $args['markup'] ?? 'auto' );
		if ( ! in_array( $format, array( 'auto', 'tags', 'blocks' ), true ) ) {
			return new WP_Error( 'invalid_export_format', sprintf( 'Invalid export format "%s". Use auto, tags, or blocks.', $format ) );
		}

		$verify = array_key_exists( 'verify', $args ) ? (bool) $args['verify'] : true;

		$page_json       = self::build_page_json( $post );
		$raw_content     = (string) $post->post_content;
		$expected_blocks = parse_blocks( $raw_content );
		$chosen_format   = $format;
		$fallback_blocks = array();

		if ( 'blocks' === $format ) {
			$content = $raw_content;
		} else {
			$tag_result = self::blocks_to_tags( $expected_blocks );
			$diffs      = $tag_result['unsupported'];

			if ( array() === $diffs ) {
				$preview = self::preview_content( $page_json, $tag_result['content'] );
				$diffs   = self::diff_blocks( $expected_blocks, $preview['blocks'] );
			}

			if ( array() === $diffs ) {
				$chosen_format = 'tags';
				$content       = $tag_result['content'];
			} elseif ( 'tags' === $format ) {
				return new WP_Error(
					'export_roundtrip_failed',
					self::format_diff_error( $diffs ),
					array( 'differences' => $diffs )
				);
			} else {
				$chosen_format   = 'blocks';
				$content         = $raw_content;
				$fallback_blocks = self::diff_block_names( $diffs );
			}
		}

		if ( $verify ) {
			$final_preview = self::preview_content( $page_json, $content );
			$final_diffs   = self::diff_blocks( $expected_blocks, $final_preview['blocks'] );

			if ( array() !== $final_diffs ) {
				return new WP_Error(
					'export_roundtrip_failed',
					self::format_diff_error( $final_diffs ),
					array( 'differences' => $final_diffs )
				);
			}
		}

		if ( ! is_dir( $folder ) && ! wp_mkdir_p( $folder ) ) {
			return new WP_Error( 'export_mkdir_failed', sprintf( 'Could not create export directory "%s".', $folder ) );
		}

		$json_encoded = wp_json_encode( $page_json, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		if ( false === $json_encoded ) {
			return new WP_Error( 'export_encode_failed', 'Could not encode page.json.' );
		}

		$json_path    = $folder . '/page.json';
		$content_path = $folder . '/index.php';
		$file_content = '' === $content ? '' : ( str_ends_with( $content, "\n" ) ? $content : $content . "\n" );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Writing exported page files into the caller's folder.
		if ( false === file_put_contents( $json_path, $json_encoded . "\n", LOCK_EX ) ) {
			return new WP_Error( 'export_write_failed', sprintf( 'Could not write "%s".', $json_path ) );
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Writing exported page files into the caller's folder.
		if ( false === file_put_contents( $content_path, $file_content, LOCK_EX ) ) {
			return new WP_Error( 'export_write_failed', sprintf( 'Could not write "%s".', $content_path ) );
		}

		$key = (string) get_post_meta( $post->ID, '_blockstudio_page_key', true );
		if ( '' === $key ) {
			$key = (string) $page_json['name'];
		}

		return array(
			'postId'         => (int) $post->ID,
			'name'           => (string) $page_json['name'],
			'key'            => $key,
			'path'           => $folder,
			'files'          => array(
				'json'    => $json_path,
				'content' => $content_path,
			),
			'format'         => $chosen_format,
			'verified'       => $verify,
			'fallbackBlocks' => $fallback_blocks,
		);
	}

	/**
	 * Check whether two parsed block trees represent the same blocks.
	 *
	 * Ignores the five editor-save differences documented for round-trip page
	 * export: whitespace between blocks, attribute key order (such as
	 * `__BLOCKSTUDIO_KEY`), attributes holding a block type's registered
	 * default value, `&nbsp;` entities versus UTF-8 non-breaking spaces, and
	 * attributes WordPress reads from block markup (`source`).
	 *
	 * @since 7.7.16
	 *
	 * @param array $expected Original parsed blocks.
	 * @param array $actual   Round-tripped parsed blocks.
	 *
	 * @return bool True when the two block trees are equivalent.
	 */
	public static function blocks_equivalent( array $expected, array $actual ): bool {
		return array() === self::diff_blocks( $expected, $actual );
	}

	/**
	 * Report differences between two parsed block trees under round-trip equivalence.
	 *
	 * @since 7.7.16
	 *
	 * @param array  $expected Original parsed blocks.
	 * @param array  $actual   Round-tripped parsed blocks.
	 * @param string $prefix   Current block index path prefix.
	 *
	 * @return array<int, array{path:string,blockName:string,reason:string}> Differences.
	 */
	public static function diff_blocks( array $expected, array $actual, string $prefix = '' ): array {
		$left  = self::filter_meaningful_blocks( $expected );
		$right = self::filter_meaningful_blocks( $actual );
		$diffs = array();
		$count = max( count( $left ), count( $right ) );

		for ( $i = 0; $i < $count; ++$i ) {
			$path = '' === $prefix ? (string) $i : $prefix . '/' . $i;

			if ( ! isset( $left[ $i ] ) ) {
				$diffs[] = array(
					'path'      => $path,
					'blockName' => (string) ( $right[ $i ]['blockName'] ?? 'core/freeform' ),
					'reason'    => 'unexpected_block',
				);
				continue;
			}

			if ( ! isset( $right[ $i ] ) ) {
				$diffs[] = array(
					'path'      => $path,
					'blockName' => (string) ( $left[ $i ]['blockName'] ?? 'core/freeform' ),
					'reason'    => 'missing_block',
				);
				continue;
			}

			$norm_left  = self::normalize_block( $left[ $i ] );
			$norm_right = self::normalize_block( $right[ $i ] );

			if ( $norm_left['blockName'] !== $norm_right['blockName'] ) {
				$diffs[] = array(
					'path'      => $path,
					'blockName' => (string) ( $norm_left['blockName'] ?? 'core/freeform' ),
					'reason'    => 'block_name_mismatch',
				);
				continue;
			}

			$block_name = (string) ( $norm_left['blockName'] ?? 'core/freeform' );

			if ( $norm_left['attrs'] !== $norm_right['attrs'] ) {
				$diffs[] = array(
					'path'      => $path,
					'blockName' => $block_name,
					'reason'    => 'attrs_mismatch',
				);
			}

			if ( $norm_left['innerContent'] !== $norm_right['innerContent'] ) {
				$diffs[] = array(
					'path'      => $path,
					'blockName' => $block_name,
					'reason'    => 'markup_mismatch',
				);
			}

			$child_diffs = self::diff_blocks( $left[ $i ]['innerBlocks'] ?? array(), $right[ $i ]['innerBlocks'] ?? array(), $path );
			if ( array() !== $child_diffs ) {
				array_push( $diffs, ...$child_diffs );
			}
		}

		return $diffs;
	}

	/**
	 * Resolve a post ID, WP_Post, or synced page key/name into a WP_Post.
	 *
	 * @param int|string|WP_Post $page Page identifier.
	 *
	 * @return WP_Post|WP_Error Resolved post or error.
	 */
	private static function resolve_post( int|string|WP_Post $page ): WP_Post|WP_Error {
		if ( $page instanceof WP_Post ) {
			return $page;
		}

		if ( is_int( $page ) || ( is_string( $page ) && '' !== $page && ctype_digit( $page ) ) ) {
			$post_id = (int) $page;
			$post    = $post_id > 0 ? get_post( $post_id ) : null;

			return $post instanceof WP_Post
				? $post
				: new WP_Error( 'page_not_found', sprintf( 'Post %d does not exist.', $post_id ) );
		}

		$identifier = trim( (string) $page );
		if ( '' === $identifier ) {
			return new WP_Error( 'page_not_found', 'A page name, key, or post ID is required.' );
		}

		$statuses = array_values(
			array_diff(
				get_post_stati( array(), 'names' ),
				array( 'trash', 'auto-draft' )
			)
		);

		foreach ( array( '_blockstudio_page_key', '_blockstudio_page_name' ) as $meta_key ) {
			$posts = get_posts(
				array(
					'meta_key'       => $meta_key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
					'meta_value'     => $identifier, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
					'post_type'      => 'any',
					'post_status'    => $statuses,
					'posts_per_page' => 2,
					'orderby'        => 'ID',
					'order'          => 'ASC',
				)
			);

			if ( 1 === count( $posts ) && $posts[0] instanceof WP_Post ) {
				return $posts[0];
			}

			if ( count( $posts ) > 1 ) {
				return new WP_Error(
					'ambiguous_page',
					sprintf( 'Multiple pages match "%s". Pass the full page key or post ID.', $identifier )
				);
			}
		}

		$post_id = Pages::get_post_id( $identifier );
		if ( is_int( $post_id ) && $post_id > 0 ) {
			$post = get_post( $post_id );
			if ( $post instanceof WP_Post ) {
				return $post;
			}
		}

		return new WP_Error( 'page_not_found', sprintf( 'Page "%s" could not be found.', $identifier ) );
	}

	/**
	 * Build `page.json` data from a WordPress post and its Blockstudio metadata.
	 *
	 * @param WP_Post $post Source post.
	 *
	 * @return array<string, mixed> Page definition data.
	 */
	private static function build_page_json( WP_Post $post ): array {
		$stored_name = (string) get_post_meta( $post->ID, '_blockstudio_page_name', true );
		$name        = '' !== $stored_name
			? $stored_name
			: ( '' !== (string) $post->post_name ? sanitize_key( (string) $post->post_name ) : 'page-' . $post->ID );

		$valid_statuses = array( 'publish', 'draft', 'pending', 'private' );
		$post_status    = in_array( $post->post_status, $valid_statuses, true ) ? $post->post_status : 'draft';
		$template_lock  = get_post_meta( $post->ID, '_blockstudio_template_lock', true );

		$data = array(
			'name'         => $name,
			'title'        => (string) $post->post_title,
			'slug'         => (string) $post->post_name,
			'postType'     => (string) $post->post_type,
			'postStatus'   => $post_status,
			'postId'       => (int) $post->ID,
			'templateLock' => is_string( $template_lock ) && '' !== $template_lock ? $template_lock : false,
		);

		if ( 0 !== (int) $post->menu_order ) {
			$data['order'] = (int) $post->menu_order;
		}

		$block_editing_mode = (string) get_post_meta( $post->ID, '_blockstudio_block_editing_mode', true );
		if ( '' !== $block_editing_mode ) {
			$data['blockEditingMode'] = $block_editing_mode;
		}

		$template_for = (string) get_post_meta( $post->ID, '_blockstudio_page_template_for', true );
		if ( '' !== $template_for ) {
			$data['templateFor'] = $template_for;
		}

		if ( metadata_exists( 'post', $post->ID, '_blockstudio_page_sync' ) && ! (bool) get_post_meta( $post->ID, '_blockstudio_page_sync', true ) ) {
			$data['sync'] = false;
		}

		$meta = get_post_meta( $post->ID, '_blockstudio_page_meta', true );
		if ( is_array( $meta ) && array() !== $meta ) {
			$data['meta'] = $meta;
		}

		return $data;
	}

	/**
	 * Preview in-memory page content through Page_Sync without writing files or posts.
	 *
	 * @param array  $page_json Page definition data.
	 * @param string $content   Candidate `index.php` source.
	 *
	 * @return array{blocks:array,content:string,dropped_attributes:array<string,string[]>} Preview result.
	 */
	private static function preview_content( array $page_json, string $content ): array {
		$page_data                   = $page_json;
		$page_data['contentType']    = 'php';
		$page_data['inline_content'] = $content;

		return ( new Page_Sync() )->preview( $page_data );
	}

	/**
	 * Convert parsed WordPress blocks into Blockstudio block-tag source.
	 *
	 * @param array  $blocks Parsed blocks.
	 * @param int    $depth  Indentation depth.
	 * @param string $prefix Block path prefix for diagnostics.
	 *
	 * @return array{content:string,unsupported:array<int,array{path:string,blockName:string,reason:string}>} Rendered tags and unsupported entries.
	 */
	private static function blocks_to_tags( array $blocks, int $depth = 0, string $prefix = '' ): array {
		$filtered    = self::filter_meaningful_blocks( $blocks );
		$lines       = array();
		$unsupported = array();
		$tag_map     = self::active_html_tag_map();
		$bs_blocks   = Build::blocks();

		foreach ( $filtered as $index => $block ) {
			$path   = '' === $prefix ? (string) $index : $prefix . '/' . $index;
			$result = self::render_block_tag( $block, $depth, $path, $tag_map, $bs_blocks );

			if ( array() !== $result['unsupported'] ) {
				array_push( $unsupported, ...$result['unsupported'] );
			}
			if ( '' !== $result['content'] ) {
				$lines[] = $result['content'];
			}
		}

		$separator = 0 === $depth ? "\n\n" : "\n";

		return array(
			'content'     => implode( $separator, $lines ),
			'unsupported' => $unsupported,
		);
	}

	/**
	 * Render one parsed block to its Blockstudio tag representation.
	 *
	 * @param array                         $block     Parsed block.
	 * @param int                           $depth     Indentation depth.
	 * @param string                        $path      Block index path.
	 * @param array<string,string|callable> $tag_map   Active HTML element mapping.
	 * @param array                         $bs_blocks Registered Blockstudio blocks.
	 *
	 * @return array{content:string,unsupported:array<int,array{path:string,blockName:string,reason:string}>} Tag result.
	 */
	private static function render_block_tag( array $block, int $depth, string $path, array $tag_map, array $bs_blocks ): array {
		$indent       = str_repeat( '  ', $depth );
		$block_name   = $block['blockName'] ?? null;
		$attrs        = is_array( $block['attrs'] ?? null ) ? $block['attrs'] : array();
		$inner_html   = trim( (string) ( $block['innerHTML'] ?? '' ) );
		$inner_blocks = is_array( $block['innerBlocks'] ?? null ) ? $block['innerBlocks'] : array();

		if ( ! is_string( $block_name ) || '' === $block_name ) {
			return array(
				'content'     => '',
				'unsupported' => array(
					array(
						'path'      => $path,
						'blockName' => 'core/freeform',
						'reason'    => 'freeform_html',
					),
				),
			);
		}

		if ( 'core/html' === $block_name ) {
			return array(
				'content'     => $indent . $inner_html,
				'unsupported' => array(),
			);
		}

		if ( 'core/paragraph' === $block_name ) {
			$inner = self::extract_outer_inner_html( $inner_html, 'p' );
			if ( null === $inner ) {
				return self::unsupported_result( $path, $block_name, 'unmatched_markup' );
			}
			return self::render_core_leaf_tag( $block_name, 'p', $attrs, $inner, $indent, $path, $tag_map );
		}

		if ( 'core/heading' === $block_name ) {
			$level = isset( $attrs['level'] ) ? (int) $attrs['level'] : 0;
			if ( $level < 1 || $level > 6 ) {
				if ( preg_match( '/^<h([1-6])\b/i', $inner_html, $m ) ) {
					$level = (int) $m[1];
				} else {
					$level = 2;
				}
			}

			$heading_tag = 'h' . $level;
			$inner       = self::extract_outer_inner_html( $inner_html, $heading_tag );
			if ( null === $inner ) {
				return self::unsupported_result( $path, $block_name, 'unmatched_markup' );
			}

			$anchor = $attrs['anchor'] ?? self::extract_root_html_attribute( $inner_html, 'id' );
			$export = $attrs;
			unset( $export['level'], $export['anchor'], $export['id'] );

			if ( is_string( $anchor ) && '' !== $anchor ) {
				$export['id'] = $anchor;
			}

			if ( self::tag_maps_to( $tag_map, $heading_tag, 'core/heading' ) ) {
				return self::format_tag_result( $heading_tag, self::prepare_core_tag_attrs( $export, true ), $inner, $indent, $path, $block_name );
			}

			$export['level'] = $level;
			if ( isset( $export['id'] ) ) {
				$export['anchor'] = $export['id'];
				unset( $export['id'] );
			}

			return self::format_block_element_result( $block_name, self::prepare_core_tag_attrs( $export, false ), $inner, $indent, $path );
		}

		if ( 'core/group' === $block_name ) {
			$tag_name = is_string( $attrs['tagName'] ?? null ) ? strtolower( trim( $attrs['tagName'] ) ) : '';
			if ( '' === $tag_name && preg_match( '/^<(div|header|main|section|article|aside|footer)\b/i', $inner_html, $m ) ) {
				$tag_name = strtolower( $m[1] );
			}
			$tag_name = '' !== $tag_name ? $tag_name : 'div';

			$children = self::blocks_to_tags( $inner_blocks, $depth + 1, $path );
			if ( array() !== $children['unsupported'] ) {
				return array(
					'content'     => '',
					'unsupported' => $children['unsupported'],
				);
			}

			// Before WordPress 7.0 the editor kept a group's anchor only as the `id`
			// of its root element, so content saved back then has no `anchor`.
			$anchor = $attrs['anchor'] ?? self::extract_root_html_attribute( $inner_html, 'id' );
			$export = $attrs;
			unset( $export['anchor'], $export['id'] );

			$shorthand_tags = array( 'div', 'header', 'main', 'article', 'aside', 'footer' );
			if ( in_array( $tag_name, $shorthand_tags, true ) && self::tag_maps_to( $tag_map, $tag_name, 'core/group' ) ) {
				unset( $export['tagName'] );
				if ( is_string( $anchor ) && '' !== $anchor ) {
					$export['id'] = $anchor;
				}
				return self::format_container_tag_result( $tag_name, self::prepare_core_tag_attrs( $export, true ), $children['content'], $indent, $path, $block_name );
			}

			if ( 'div' !== $tag_name ) {
				$export['tagName'] = $tag_name;
			}
			if ( is_string( $anchor ) && '' !== $anchor ) {
				$export['anchor'] = $anchor;
			}

			return self::format_container_block_result( $block_name, self::prepare_core_tag_attrs( $export, false ), $children['content'], $indent, $path );
		}

		if ( 'core/list' === $block_name ) {
			return self::render_list_tag( $block, $depth, $path, $tag_map );
		}

		if ( 'core/quote' === $block_name ) {
			$children = self::blocks_to_tags( $inner_blocks, $depth + 1, $path );
			if ( array() !== $children['unsupported'] ) {
				return array(
					'content'     => '',
					'unsupported' => $children['unsupported'],
				);
			}
			if ( self::tag_maps_to( $tag_map, 'blockquote', 'core/quote' ) ) {
				return self::format_container_tag_result( 'blockquote', self::prepare_core_tag_attrs( $attrs, true ), $children['content'], $indent, $path, $block_name );
			}
			return self::format_container_block_result( $block_name, self::prepare_core_tag_attrs( $attrs, false ), $children['content'], $indent, $path );
		}

		if ( 'core/separator' === $block_name ) {
			if ( self::tag_maps_to( $tag_map, 'hr', 'core/separator' ) ) {
				return self::format_void_tag_result( 'hr', self::prepare_core_tag_attrs( $attrs, true ), $indent, $path, $block_name );
			}
			return self::format_void_block_result( $block_name, self::prepare_core_tag_attrs( $attrs, false ), $indent, $path );
		}

		if ( 'core/spacer' === $block_name ) {
			$export = $attrs;
			if ( ! isset( $export['height'] ) && preg_match( '/style="[^"]*height:\s*([^;"]+)/i', $inner_html, $m ) ) {
				$export['height'] = trim( $m[1] );
			}
			return self::format_void_block_result( $block_name, self::prepare_core_tag_attrs( $export, false ), $indent, $path );
		}

		if ( 'core/image' === $block_name ) {
			$export = $attrs;
			$src    = $export['url'] ?? self::extract_inner_tag_attribute( $inner_html, 'img', 'src' );
			$alt    = $export['alt'] ?? self::extract_inner_tag_attribute( $inner_html, 'img', 'alt' );
			unset( $export['url'], $export['src'], $export['alt'] );

			if ( is_string( $src ) && '' !== $src ) {
				$export['src'] = $src;
			}
			if ( is_string( $alt ) && '' !== $alt ) {
				$export['alt'] = $alt;
			}

			if ( self::tag_maps_to( $tag_map, 'img', 'core/image' ) ) {
				return self::format_void_tag_result( 'img', self::prepare_core_tag_attrs( $export, true ), $indent, $path, $block_name );
			}

			if ( isset( $export['src'] ) ) {
				$export['url'] = $export['src'];
				unset( $export['src'] );
			}

			return self::format_void_block_result( $block_name, self::prepare_core_tag_attrs( $export, false ), $indent, $path );
		}

		if ( 'core/code' === $block_name ) {
			if ( ! preg_match( '/^<pre\b[^>]*><code\b[^>]*>(.*)<\/code><\/pre>$/si', $inner_html, $m ) ) {
				return self::unsupported_result( $path, $block_name, 'unmatched_markup' );
			}
			return self::format_block_element_result( $block_name, self::prepare_core_tag_attrs( $attrs, false ), $m[1], $indent, $path );
		}

		if ( 'core/preformatted' === $block_name || 'core/verse' === $block_name ) {
			$inner = self::extract_outer_inner_html( $inner_html, 'pre' );
			if ( null === $inner ) {
				return self::unsupported_result( $path, $block_name, 'unmatched_markup' );
			}
			return self::format_block_element_result( $block_name, self::prepare_core_tag_attrs( $attrs, false ), $inner, $indent, $path );
		}

		if ( 'core/shortcode' === $block_name ) {
			return self::format_block_element_result( $block_name, self::prepare_core_tag_attrs( $attrs, false ), $inner_html, $indent, $path );
		}

		if ( 'core/button' === $block_name ) {
			if ( ! preg_match( '/<a\b([^>]*)>(.*)<\/a>/si', $inner_html, $m ) ) {
				return self::unsupported_result( $path, $block_name, 'unmatched_markup' );
			}
			$export = $attrs;
			$href   = $export['url'] ?? self::extract_attribute_from_string( $m[1], 'href' );
			if ( is_string( $href ) && '' !== $href ) {
				$export['url'] = $href;
			}
			return self::format_block_element_result( $block_name, self::prepare_core_tag_attrs( $export, false ), $m[2], $indent, $path );
		}

		if ( 'core/table' === $block_name ) {
			if ( ! preg_match( '/<table\b[^>]*>(.*)<\/table>/si', $inner_html, $m ) ) {
				return self::unsupported_result( $path, $block_name, 'unmatched_markup' );
			}
			return self::format_block_element_result( $block_name, self::prepare_core_tag_attrs( $attrs, false ), $m[1], $indent, $path );
		}

		if ( 'core/details' === $block_name ) {
			$children = self::blocks_to_tags( $inner_blocks, $depth + 1, $path );
			if ( array() !== $children['unsupported'] ) {
				return array(
					'content'     => '',
					'unsupported' => $children['unsupported'],
				);
			}
			$export = $attrs;
			if ( ! isset( $export['summary'] ) && preg_match( '/<summary\b[^>]*>(.*?)<\/summary>/si', $inner_html, $m ) ) {
				$export['summary'] = html_entity_decode( $m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			}
			return self::format_container_block_result( $block_name, self::prepare_core_tag_attrs( $export, false ), $children['content'], $indent, $path );
		}

		if ( 'core/cover' === $block_name ) {
			$children = self::blocks_to_tags( $inner_blocks, $depth + 1, $path );
			if ( array() !== $children['unsupported'] ) {
				return array(
					'content'     => '',
					'unsupported' => $children['unsupported'],
				);
			}
			$export = $attrs;
			$url    = $export['url'] ?? self::extract_inner_tag_attribute( $inner_html, 'img', 'src' );
			if ( is_string( $url ) && '' !== $url ) {
				$export['url'] = $url;
			}
			return self::format_container_block_result( $block_name, self::prepare_core_tag_attrs( $export, false ), $children['content'], $indent, $path );
		}

		if ( 'core/media-text' === $block_name ) {
			$children = self::blocks_to_tags( $inner_blocks, $depth + 1, $path );
			if ( array() !== $children['unsupported'] ) {
				return array(
					'content'     => '',
					'unsupported' => $children['unsupported'],
				);
			}
			$export = $attrs;
			if ( ! isset( $export['mediaUrl'] ) ) {
				$url = self::extract_inner_tag_attribute( $inner_html, 'img', 'src' )
					?? self::extract_inner_tag_attribute( $inner_html, 'video', 'src' );
				if ( is_string( $url ) && '' !== $url ) {
					$export['mediaUrl'] = $url;
				}
			}
			return self::format_container_block_result( $block_name, self::prepare_core_tag_attrs( $export, false ), $children['content'], $indent, $path );
		}

		if ( 'core/audio' === $block_name || 'core/video' === $block_name ) {
			$tag    = 'core/audio' === $block_name ? 'audio' : 'video';
			$export = $attrs;
			$src    = $export['src'] ?? self::extract_inner_tag_attribute( $inner_html, $tag, 'src' );
			if ( is_string( $src ) && '' !== $src ) {
				$export['src'] = $src;
			}
			return self::format_void_block_result( $block_name, self::prepare_core_tag_attrs( $export, false ), $indent, $path );
		}

		if ( 'core/embed' === $block_name ) {
			$export = $attrs;
			if ( ! isset( $export['url'] ) && preg_match( '/<div[^>]*wp-block-embed__wrapper[^>]*>(.*?)<\/div>/si', $inner_html, $m ) ) {
				$export['url'] = trim( $m[1] );
			}
			return self::format_void_block_result( $block_name, self::prepare_core_tag_attrs( $export, false ), $indent, $path );
		}

		if ( 'core/pullquote' === $block_name ) {
			if ( ! preg_match( '/<blockquote\b[^>]*>(.*)<\/blockquote>/si', $inner_html, $m ) ) {
				return self::unsupported_result( $path, $block_name, 'unmatched_markup' );
			}
			$export = $attrs;
			$body   = $m[1];
			if ( preg_match( '/<cite\b[^>]*>(.*?)<\/cite>/si', $body, $cite_match ) ) {
				$export['citation'] = html_entity_decode( $cite_match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				$body               = preg_replace( '/<cite\b[^>]*>.*?<\/cite>/si', '', $body ) ?? $body;
			}
			return self::format_block_element_result( $block_name, self::prepare_core_tag_attrs( $export, false ), trim( $body ), $indent, $path );
		}

		if ( 'core/accordion-heading' === $block_name ) {
			if ( ! preg_match( '/<span[^>]*wp-block-accordion-heading__toggle-title[^>]*>(.*?)<\/span>/si', $inner_html, $m ) ) {
				return self::unsupported_result( $path, $block_name, 'unmatched_markup' );
			}
			return self::format_block_element_result( $block_name, self::prepare_core_tag_attrs( $attrs, false ), $m[1], $indent, $path );
		}

		$core_containers = array(
			'core/buttons',
			'core/columns',
			'core/column',
			'core/gallery',
			'core/social-links',
			'core/query',
			'core/comments',
			'core/accordion',
			'core/accordion-item',
			'core/accordion-panel',
		);

		if ( in_array( $block_name, $core_containers, true ) ) {
			$children = self::blocks_to_tags( $inner_blocks, $depth + 1, $path );
			if ( array() !== $children['unsupported'] ) {
				return array(
					'content'     => '',
					'unsupported' => $children['unsupported'],
				);
			}
			return self::format_container_block_result( $block_name, self::prepare_core_tag_attrs( $attrs, false ), $children['content'], $indent, $path );
		}

		$core_void = array( 'core/social-link', 'core/more', 'core/nextpage' );
		if ( in_array( $block_name, $core_void, true ) ) {
			return self::format_void_block_result( $block_name, self::prepare_core_tag_attrs( $attrs, false ), $indent, $path );
		}

		if ( isset( $bs_blocks[ $block_name ] ) || '' === $inner_html ) {
			return self::render_dynamic_block_tag( $block_name, $attrs, $inner_blocks, $depth, $path, isset( $bs_blocks[ $block_name ] ) );
		}

		return self::unsupported_result( $path, $block_name, 'unsupported_static_block' );
	}

	/**
	 * Render a core/list block and its core/list-item children to `<ul>`/`<ol>`.
	 *
	 * @param array                         $block   Parsed list block.
	 * @param int                           $depth   Indentation depth.
	 * @param string                        $path    Block index path.
	 * @param array<string,string|callable> $tag_map Active HTML element mapping.
	 *
	 * @return array{content:string,unsupported:array<int,array{path:string,blockName:string,reason:string}>} Tag result.
	 */
	private static function render_list_tag( array $block, int $depth, string $path, array $tag_map ): array {
		$indent       = str_repeat( '  ', $depth );
		$attrs        = is_array( $block['attrs'] ?? null ) ? $block['attrs'] : array();
		$inner_html   = trim( (string) ( $block['innerHTML'] ?? '' ) );
		$inner_blocks = is_array( $block['innerBlocks'] ?? null ) ? $block['innerBlocks'] : array();
		$ordered      = ! empty( $attrs['ordered'] ) || str_starts_with( strtolower( $inner_html ), '<ol' );
		$tag          = $ordered ? 'ol' : 'ul';

		$items_lines = array();
		foreach ( $inner_blocks as $index => $item ) {
			if ( 'core/list-item' !== ( $item['blockName'] ?? null ) ) {
				return self::unsupported_result( $path . '/' . $index, (string) ( $item['blockName'] ?? 'core/freeform' ), 'unexpected_list_child' );
			}

			$item_markup = self::render_list_item_html( $item, $depth + 1, $path . '/' . $index, $tag_map );
			if ( null === $item_markup ) {
				return self::unsupported_result( $path . '/' . $index, 'core/list-item', 'unmatched_list_item' );
			}
			$items_lines[] = $item_markup;
		}

		$export = $attrs;
		unset( $export['ordered'] );

		$children_html = implode( "\n", $items_lines );
		if ( self::tag_maps_to( $tag_map, $tag, 'core/list' ) ) {
			return self::format_container_tag_result( $tag, self::prepare_core_tag_attrs( $export, true ), $children_html, $indent, $path, 'core/list' );
		}

		if ( $ordered ) {
			$export['ordered'] = true;
		}

		return self::format_container_block_result( 'core/list', self::prepare_core_tag_attrs( $export, false ), $children_html, $indent, $path );
	}

	/**
	 * Render one core/list-item block into an `<li>...</li>` line.
	 *
	 * @param array                         $item    Parsed list-item block.
	 * @param int                           $depth   Indentation depth.
	 * @param string                        $path    Block index path.
	 * @param array<string,string|callable> $tag_map Active HTML element mapping.
	 *
	 * @return string|null Rendered `<li>` markup or null if unsupported.
	 */
	private static function render_list_item_html( array $item, int $depth, string $path, array $tag_map ): ?string {
		$indent        = str_repeat( '  ', $depth );
		$attrs         = is_array( $item['attrs'] ?? null ) ? $item['attrs'] : array();
		$inner_blocks  = is_array( $item['innerBlocks'] ?? null ) ? $item['innerBlocks'] : array();
		$inner_content = is_array( $item['innerContent'] ?? null ) ? $item['innerContent'] : array();
		$inner_html    = trim( (string) ( $item['innerHTML'] ?? '' ) );

		$class_name = is_string( $attrs['className'] ?? null ) ? trim( $attrs['className'] ) : '';
		$open       = '' === $class_name ? '<li>' : '<li class="' . self::escape_double_quoted( $class_name ) . '">';

		if ( array() === $inner_blocks ) {
			$body = self::extract_outer_inner_html( $inner_html, 'li' );
			if ( null === $body ) {
				return null;
			}
			return $indent . $open . $body . '</li>';
		}

		$child_index = 0;
		$body        = '';
		foreach ( $inner_content as $fragment ) {
			if ( is_string( $fragment ) ) {
				$body .= $fragment;
				continue;
			}

			$child = $inner_blocks[ $child_index ] ?? null;
			++$child_index;
			if ( ! is_array( $child ) || 'core/list' !== ( $child['blockName'] ?? null ) ) {
				return null;
			}

			$nested = self::render_list_tag( $child, $depth + 1, $path . '/' . ( $child_index - 1 ), $tag_map );
			if ( array() !== $nested['unsupported'] ) {
				return null;
			}
			$body .= "\n" . $nested['content'] . "\n" . $indent;
		}

		$stripped = self::extract_outer_inner_html( trim( $body ), 'li' );
		if ( null === $stripped ) {
			return null;
		}

		return $indent . $open . $stripped . '</li>';
	}

	/**
	 * Render a Blockstudio or dynamic block as `<block name="..." ... />`.
	 *
	 * @param string $block_name     Block name.
	 * @param array  $attrs          Block attributes.
	 * @param array  $inner_blocks   Child blocks.
	 * @param int    $depth          Indentation depth.
	 * @param string $path           Block index path.
	 * @param bool   $is_blockstudio Whether this block is registered by Blockstudio.
	 *
	 * @return array{content:string,unsupported:array<int,array{path:string,blockName:string,reason:string}>} Tag result.
	 */
	private static function render_dynamic_block_tag(
		string $block_name,
		array $attrs,
		array $inner_blocks,
		int $depth,
		string $path,
		bool $is_blockstudio
	): array {
		$indent   = str_repeat( '  ', $depth );
		$children = array(
			'content'     => '',
			'unsupported' => array(),
		);

		if ( array() !== $inner_blocks ) {
			$children = self::blocks_to_tags( $inner_blocks, $depth + 1, $path );
			if ( array() !== $children['unsupported'] ) {
				return array(
					'content'     => '',
					'unsupported' => $children['unsupported'],
				);
			}
		}

		// Blockstudio fields keep their own types inside the `blockstudio` wrapper.
		$string_keys = $is_blockstudio ? array() : Block_Tags::string_attribute_names( $block_name );
		$tag_attrs   = array();
		if ( isset( $attrs['__BLOCKSTUDIO_KEY'] ) && is_scalar( $attrs['__BLOCKSTUDIO_KEY'] ) && '' !== (string) $attrs['__BLOCKSTUDIO_KEY'] ) {
			$tag_attrs['key'] = (string) $attrs['__BLOCKSTUDIO_KEY'];
			unset( $attrs['__BLOCKSTUDIO_KEY'] );
		}

		if ( $is_blockstudio && array_key_exists( 'blockstudio', $attrs ) ) {
			$bs_wrapper  = $attrs['blockstudio'];
			$other_attrs = $attrs;
			unset( $other_attrs['blockstudio'] );

			$can_flatten = array() === $other_attrs
				&& is_array( $bs_wrapper )
				&& array( 'attributes' ) === array_keys( $bs_wrapper )
				&& is_array( $bs_wrapper['attributes'] )
				&& array() !== $bs_wrapper['attributes']
				&& ! array_key_exists( 'key', $bs_wrapper['attributes'] )
				&& ! array_key_exists( 'blockstudio', $bs_wrapper['attributes'] )
				&& self::all_attrs_flat_serializable( $bs_wrapper['attributes'], true );

			if ( $can_flatten ) {
				foreach ( $bs_wrapper['attributes'] as $k => $v ) {
					$tag_attrs[ $k ] = $v;
				}
			} else {
				if ( ! self::all_attrs_flat_serializable( $other_attrs, true ) ) {
					return self::unsupported_result( $path, $block_name, 'unserializable_attribute' );
				}
				foreach ( $other_attrs as $k => $v ) {
					$tag_attrs[ $k ] = $v;
				}
				$tag_attrs['blockstudio'] = $bs_wrapper;
			}
		} else {
			if ( ! self::all_attrs_flat_serializable( $attrs, true, $string_keys ) ) {
				return self::unsupported_result( $path, $block_name, 'unserializable_attribute' );
			}
			foreach ( $attrs as $k => $v ) {
				$tag_attrs[ $k ] = $v;
			}
		}

		if ( '' === $children['content'] ) {
			return self::format_void_block_result( $block_name, $tag_attrs, $indent, $path, $string_keys );
		}

		return self::format_container_block_result( $block_name, $tag_attrs, $children['content'], $indent, $path, $string_keys );
	}

	/**
	 * Render a core leaf block using shorthand HTML tag or `<block name="...">`.
	 *
	 * @param string                        $block_name Block name.
	 * @param string                        $html_tag   Shorthand HTML tag name.
	 * @param array                         $attrs      Block attributes.
	 * @param string                        $inner      Inner HTML content.
	 * @param string                        $indent     Indentation string.
	 * @param string                        $path       Block index path.
	 * @param array<string,string|callable> $tag_map    Active HTML element mapping.
	 *
	 * @return array{content:string,unsupported:array<int,array{path:string,blockName:string,reason:string}>} Tag result.
	 */
	private static function render_core_leaf_tag(
		string $block_name,
		string $html_tag,
		array $attrs,
		string $inner,
		string $indent,
		string $path,
		array $tag_map
	): array {
		if ( self::tag_maps_to( $tag_map, $html_tag, $block_name ) ) {
			return self::format_tag_result( $html_tag, self::prepare_core_tag_attrs( $attrs, true ), $inner, $indent, $path, $block_name );
		}

		return self::format_block_element_result( $block_name, self::prepare_core_tag_attrs( $attrs, false ), $inner, $indent, $path );
	}

	/**
	 * Prepare core block attributes for tag emission.
	 *
	 * Moves `__BLOCKSTUDIO_KEY` to `key` and optionally `className` to `class`.
	 *
	 * @param array $attrs     Raw block attributes.
	 * @param bool  $use_class Whether to write `className` as `class`.
	 *
	 * @return array<string, mixed> Ordered tag attributes.
	 */
	private static function prepare_core_tag_attrs( array $attrs, bool $use_class ): array {
		$ordered = array();

		if ( isset( $attrs['__BLOCKSTUDIO_KEY'] ) && is_scalar( $attrs['__BLOCKSTUDIO_KEY'] ) && '' !== (string) $attrs['__BLOCKSTUDIO_KEY'] ) {
			$ordered['key'] = (string) $attrs['__BLOCKSTUDIO_KEY'];
			unset( $attrs['__BLOCKSTUDIO_KEY'] );
		}

		if ( $use_class && isset( $attrs['className'] ) && is_string( $attrs['className'] ) ) {
			$ordered['class'] = $attrs['className'];
			unset( $attrs['className'] );
		}

		foreach ( $attrs as $key => $value ) {
			$ordered[ (string) $key ] = $value;
		}

		return $ordered;
	}

	/**
	 * Format a paired HTML tag with inline inner content.
	 *
	 * @param string $tag        Tag name.
	 * @param array  $attrs      Tag attributes.
	 * @param string $inner      Inner HTML.
	 * @param string $indent     Indentation.
	 * @param string $path       Block path.
	 * @param string $block_name Block name for error reporting.
	 *
	 * @return array{content:string,unsupported:array} Result.
	 */
	private static function format_tag_result( string $tag, array $attrs, string $inner, string $indent, string $path, string $block_name ): array {
		$attr_str = self::serialize_tag_attributes( $attrs, false );
		if ( null === $attr_str ) {
			return self::unsupported_result( $path, $block_name, 'unserializable_attribute' );
		}

		return array(
			'content'     => $indent . '<' . $tag . $attr_str . '>' . $inner . '</' . $tag . '>',
			'unsupported' => array(),
		);
	}

	/**
	 * Format a void HTML tag (e.g. `<hr />`, `<img ... />`).
	 *
	 * @param string $tag        Tag name.
	 * @param array  $attrs      Tag attributes.
	 * @param string $indent     Indentation.
	 * @param string $path       Block path.
	 * @param string $block_name Block name.
	 *
	 * @return array{content:string,unsupported:array} Result.
	 */
	private static function format_void_tag_result( string $tag, array $attrs, string $indent, string $path, string $block_name ): array {
		$attr_str = self::serialize_tag_attributes( $attrs, false );
		if ( null === $attr_str ) {
			return self::unsupported_result( $path, $block_name, 'unserializable_attribute' );
		}

		return array(
			'content'     => $indent . '<' . $tag . $attr_str . ' />',
			'unsupported' => array(),
		);
	}

	/**
	 * Format a container HTML tag wrapping rendered child tags.
	 *
	 * @param string $tag           Tag name.
	 * @param array  $attrs         Tag attributes.
	 * @param string $children_html Rendered child tags.
	 * @param string $indent        Indentation.
	 * @param string $path          Block path.
	 * @param string $block_name    Block name.
	 *
	 * @return array{content:string,unsupported:array} Result.
	 */
	private static function format_container_tag_result( string $tag, array $attrs, string $children_html, string $indent, string $path, string $block_name ): array {
		$attr_str = self::serialize_tag_attributes( $attrs, false );
		if ( null === $attr_str ) {
			return self::unsupported_result( $path, $block_name, 'unserializable_attribute' );
		}

		if ( '' === $children_html ) {
			return array(
				'content'     => $indent . '<' . $tag . $attr_str . '></' . $tag . '>',
				'unsupported' => array(),
			);
		}

		return array(
			'content'     => $indent . '<' . $tag . $attr_str . ">\n" . $children_html . "\n" . $indent . '</' . $tag . '>',
			'unsupported' => array(),
		);
	}

	/**
	 * Format a `<block name="...">inner</block>` element.
	 *
	 * @param string $block_name Block name.
	 * @param array  $attrs      Attributes.
	 * @param string $inner      Inner content.
	 * @param string $indent     Indentation.
	 * @param string $path       Block path.
	 *
	 * @return array{content:string,unsupported:array} Result.
	 */
	private static function format_block_element_result( string $block_name, array $attrs, string $inner, string $indent, string $path ): array {
		$attr_str = self::serialize_tag_attributes( $attrs, true );
		if ( null === $attr_str ) {
			return self::unsupported_result( $path, $block_name, 'unserializable_attribute' );
		}

		return array(
			'content'     => $indent . '<block name="' . self::escape_double_quoted( $block_name ) . '"' . $attr_str . '>' . $inner . '</block>',
			'unsupported' => array(),
		);
	}

	/**
	 * Format a self-closing `<block name="..." ... />` element.
	 *
	 * @param string   $block_name  Block name.
	 * @param array    $attrs       Attributes.
	 * @param string   $indent      Indentation.
	 * @param string   $path        Block path.
	 * @param string[] $string_keys Attributes the block registers as strings.
	 *
	 * @return array{content:string,unsupported:array} Result.
	 */
	private static function format_void_block_result( string $block_name, array $attrs, string $indent, string $path, array $string_keys = array() ): array {
		$attr_str = self::serialize_tag_attributes( $attrs, true, $string_keys );
		if ( null === $attr_str ) {
			return self::unsupported_result( $path, $block_name, 'unserializable_attribute' );
		}

		return array(
			'content'     => $indent . '<block name="' . self::escape_double_quoted( $block_name ) . '"' . $attr_str . ' />',
			'unsupported' => array(),
		);
	}

	/**
	 * Format a container `<block name="...">\n  ...\n</block>` element.
	 *
	 * @param string   $block_name    Block name.
	 * @param array    $attrs         Attributes.
	 * @param string   $children_html Rendered child tags.
	 * @param string   $indent        Indentation.
	 * @param string   $path          Block path.
	 * @param string[] $string_keys   Attributes the block registers as strings.
	 *
	 * @return array{content:string,unsupported:array} Result.
	 */
	private static function format_container_block_result( string $block_name, array $attrs, string $children_html, string $indent, string $path, array $string_keys = array() ): array {
		$attr_str = self::serialize_tag_attributes( $attrs, true, $string_keys );
		if ( null === $attr_str ) {
			return self::unsupported_result( $path, $block_name, 'unserializable_attribute' );
		}

		if ( '' === $children_html ) {
			return array(
				'content'     => $indent . '<block name="' . self::escape_double_quoted( $block_name ) . '"' . $attr_str . ' />',
				'unsupported' => array(),
			);
		}

		return array(
			'content'     => $indent . '<block name="' . self::escape_double_quoted( $block_name ) . '"' . $attr_str . ">\n" . $children_html . "\n" . $indent . '</block>',
			'unsupported' => array(),
		);
	}

	/**
	 * Build an unsupported-block result entry.
	 *
	 * @param string $path       Block path.
	 * @param string $block_name Block name.
	 * @param string $reason     Machine-readable reason.
	 *
	 * @return array{content:string,unsupported:array<int,array{path:string,blockName:string,reason:string}>} Result.
	 */
	private static function unsupported_result( string $path, string $block_name, string $reason ): array {
		return array(
			'content'     => '',
			'unsupported' => array(
				array(
					'path'      => $path,
					'blockName' => $block_name,
					'reason'    => $reason,
				),
			),
		);
	}

	/**
	 * Check whether every key/value in an attribute map can survive `Block_Tags::parse_attributes()`.
	 *
	 * @param array    $attrs        Attributes to inspect.
	 * @param bool     $is_block_tag Whether this is a `<block>` tag (reserves `name`).
	 * @param string[] $string_keys  Attributes the block registers as strings.
	 *
	 * @return bool True when every entry is flat-serializable.
	 */
	private static function all_attrs_flat_serializable( array $attrs, bool $is_block_tag, array $string_keys = array() ): bool {
		foreach ( $attrs as $key => $value ) {
			if ( ! self::can_serialize_flat_attribute( (string) $key, $value, $is_block_tag, in_array( (string) $key, $string_keys, true ) ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Check whether one attribute can round-trip cleanly through `Block_Tags::parse_attributes()`.
	 *
	 * @param string $key          Attribute key.
	 * @param mixed  $value        Attribute value.
	 * @param bool   $is_block_tag Whether this is a `<block>` tag.
	 * @param bool   $is_string    Whether the block registers the attribute as a string.
	 *
	 * @return bool True when serializable without type coercion loss.
	 */
	private static function can_serialize_flat_attribute( string $key, mixed $value, bool $is_block_tag, bool $is_string = false ): bool {
		if ( 1 !== preg_match( '/^[a-zA-Z_][\w-]*$/', $key ) ) {
			return false;
		}

		if ( $is_block_tag && 'name' === $key ) {
			return false;
		}

		if ( null === $value ) {
			return false;
		}

		if ( is_string( $value ) ) {
			if ( 'true' === $value || 'false' === $value ) {
				return false;
			}
			if ( is_numeric( $value ) ) {
				// The tag parser reads a number, and Block_Tags::build_block_array() turns
				// it back into a string for an attribute its block registers as one. That
				// gives the stored value only when the number is written the way PHP prints it.
				$number = str_contains( $value, '.' ) ? (float) $value : (int) $value;

				return $is_string && (string) $number === $value;
			}
			$decoded = json_decode( $value, true );
			if ( is_array( $decoded ) ) {
				return false;
			}
			return true;
		}

		if ( is_bool( $value ) || is_int( $value ) || is_float( $value ) ) {
			return true;
		}

		if ( is_array( $value ) ) {
			return false !== wp_json_encode( $value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		}

		return false;
	}

	/**
	 * Serialize tag attributes to a leading-space HTML attribute string.
	 *
	 * @param array    $attrs        Attributes.
	 * @param bool     $is_block_tag Whether this is a `<block>` tag.
	 * @param string[] $string_keys  Attributes the block registers as strings.
	 *
	 * @return string|null Serialized attributes or null if any entry is unserializable.
	 */
	private static function serialize_tag_attributes( array $attrs, bool $is_block_tag, array $string_keys = array() ): ?string {
		if ( array() === $attrs ) {
			return '';
		}

		$parts = array();
		foreach ( $attrs as $key => $value ) {
			$attr_key = (string) $key;
			if ( ! self::can_serialize_flat_attribute( $attr_key, $value, $is_block_tag, in_array( $attr_key, $string_keys, true ) ) ) {
				return null;
			}

			if ( is_bool( $value ) ) {
				$parts[] = $attr_key . '="' . ( $value ? 'true' : 'false' ) . '"';
			} elseif ( is_int( $value ) || is_float( $value ) ) {
				$parts[] = $attr_key . '="' . (string) $value . '"';
			} elseif ( is_array( $value ) ) {
				$json = wp_json_encode( $value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
				if ( false === $json ) {
					return null;
				}
				if ( ! str_contains( $json, "'" ) && ! str_contains( $json, '&' ) ) {
					$parts[] = $attr_key . "='" . $json . "'";
				} else {
					$parts[] = $attr_key . '="' . self::escape_double_quoted( $json ) . '"';
				}
			} else {
				$parts[] = $attr_key . '="' . self::escape_double_quoted( (string) $value ) . '"';
			}
		}

		return ' ' . implode( ' ', $parts );
	}

	/**
	 * Escape a value for a double-quoted HTML tag attribute.
	 *
	 * @param string $value Raw value.
	 *
	 * @return string Escaped value.
	 */
	private static function escape_double_quoted( string $value ): string {
		return htmlspecialchars( $value, ENT_COMPAT | ENT_HTML5, 'UTF-8' );
	}

	/**
	 * Return the active HTML tag-to-block map from the parser filter.
	 *
	 * @return array<string, string|callable> Tag map.
	 */
	private static function active_html_tag_map(): array {
		$mapping = apply_filters( 'blockstudio/parser/element_mapping', self::DEFAULT_HTML_TAG_MAP, null );

		return is_array( $mapping ) ? $mapping : self::DEFAULT_HTML_TAG_MAP;
	}

	/**
	 * Check whether an HTML tag currently maps statically to the expected core block.
	 *
	 * @param array<string,string|callable> $tag_map    Active tag map.
	 * @param string                        $html_tag   HTML tag name.
	 * @param string                        $block_name Expected block name.
	 *
	 * @return bool True when the shorthand HTML tag maps to `$block_name`.
	 */
	private static function tag_maps_to( array $tag_map, string $html_tag, string $block_name ): bool {
		return isset( $tag_map[ $html_tag ] ) && $block_name === $tag_map[ $html_tag ];
	}

	/**
	 * Extract the inner HTML of an outermost matching tag wrapper.
	 *
	 * @param string $html HTML snippet.
	 * @param string $tag  Expected wrapper tag name.
	 *
	 * @return string|null Inner HTML or null if the outer wrapper does not match.
	 */
	private static function extract_outer_inner_html( string $html, string $tag ): ?string {
		$pattern = '/^<' . preg_quote( $tag, '/' ) . '(?:\s[^>]*)?>(.*)<\/' . preg_quote( $tag, '/' ) . '>$/si';
		if ( 1 === preg_match( $pattern, $html, $matches ) ) {
			return $matches[1];
		}

		return null;
	}

	/**
	 * Extract one attribute value from the root HTML tag of a snippet.
	 *
	 * @param string $html      HTML snippet.
	 * @param string $attr_name Attribute name.
	 *
	 * @return string|null Attribute value or null.
	 */
	private static function extract_root_html_attribute( string $html, string $attr_name ): ?string {
		$processor = new \WP_HTML_Tag_Processor( $html );
		if ( ! $processor->next_tag() ) {
			return null;
		}
		$value = $processor->get_attribute( $attr_name );

		return is_string( $value ) ? $value : null;
	}

	/**
	 * Extract one attribute value from the first matching tag inside a snippet.
	 *
	 * @param string $html      HTML snippet.
	 * @param string $tag_name  Tag name to locate.
	 * @param string $attr_name Attribute name.
	 *
	 * @return string|null Attribute value or null.
	 */
	private static function extract_inner_tag_attribute( string $html, string $tag_name, string $attr_name ): ?string {
		$processor = new \WP_HTML_Tag_Processor( $html );
		if ( ! $processor->next_tag( array( 'tag_name' => $tag_name ) ) ) {
			return null;
		}
		$value = $processor->get_attribute( $attr_name );

		return is_string( $value ) ? $value : null;
	}

	/**
	 * Extract one attribute value from a raw HTML tag attribute substring.
	 *
	 * @param string $attr_string Raw attributes string.
	 * @param string $attr_name   Attribute name.
	 *
	 * @return string|null Attribute value or null.
	 */
	private static function extract_attribute_from_string( string $attr_string, string $attr_name ): ?string {
		return self::extract_root_html_attribute( '<a ' . $attr_string . '></a>', $attr_name );
	}

	/**
	 * Drop top-level whitespace-only freeform blocks.
	 *
	 * @param array $blocks Parsed blocks.
	 *
	 * @return array<int, array> Meaningful blocks.
	 */
	private static function filter_meaningful_blocks( array $blocks ): array {
		$meaningful = array();

		foreach ( $blocks as $block ) {
			if ( ! is_array( $block ) ) {
				continue;
			}
			$name = $block['blockName'] ?? null;
			if ( null === $name && '' === trim( (string) ( $block['innerHTML'] ?? '' ) ) ) {
				continue;
			}
			$meaningful[] = $block;
		}

		return $meaningful;
	}

	/**
	 * Normalize a parsed block for round-trip equivalence comparison.
	 *
	 * @param array $block Parsed block.
	 *
	 * @return array{blockName:string|null,attrs:array,innerContent:array} Normalized representation.
	 */
	private static function normalize_block( array $block ): array {
		$block_name = is_string( $block['blockName'] ?? null ) ? $block['blockName'] : null;
		$attrs      = is_array( $block['attrs'] ?? null ) ? $block['attrs'] : array();
		$inner_html = (string) ( $block['innerHTML'] ?? '' );

		if ( null !== $block_name ) {
			$attrs = self::strip_default_and_sourced_attrs( $block_name, $attrs, $inner_html );
		}

		$attrs        = self::normalize_value( $attrs );
		$inner_blocks = is_array( $block['innerBlocks'] ?? null ) ? $block['innerBlocks'] : array();
		$has_children = array() !== $inner_blocks;

		$raw_content   = is_array( $block['innerContent'] ?? null ) ? $block['innerContent'] : array();
		$inner_content = array();

		if ( ! $has_children ) {
			$joined = self::normalize_html_fragment( (string) ( $block['innerHTML'] ?? '' ) );
			if ( '' !== $joined ) {
				$inner_content[] = $joined;
			}
		} else {
			foreach ( $raw_content as $fragment ) {
				if ( null === $fragment ) {
					$inner_content[] = null;
					continue;
				}
				if ( ! is_string( $fragment ) ) {
					continue;
				}
				$normalized = self::normalize_html_fragment( $fragment );
				if ( '' !== $normalized ) {
					$inner_content[] = $normalized;
				}
			}
		}

		return array(
			'blockName'    => $block_name,
			'attrs'        => is_array( $attrs ) ? $attrs : array(),
			'innerContent' => $inner_content,
		);
	}

	/**
	 * Remove block-type default values and markup-sourced attributes from attrs.
	 *
	 * @param string $block_name Block name.
	 * @param array  $attrs      Block attributes.
	 * @param string $inner_html Saved inner HTML for the block.
	 *
	 * @return array Filtered attributes.
	 */
	private static function strip_default_and_sourced_attrs( string $block_name, array $attrs, string $inner_html ): array {
		$block_type = WP_Block_Type_Registry::get_instance()->get_registered( $block_name );
		if ( ! $block_type ) {
			return $attrs;
		}

		if ( is_array( $block_type->attributes ) ) {
			foreach ( $block_type->attributes as $attr_name => $schema ) {
				if ( 'blockstudio' === $attr_name || ! is_array( $schema ) ) {
					continue;
				}

				if ( isset( $schema['source'] ) && is_string( $schema['source'] ) && '' !== $schema['source'] ) {
					unset( $attrs[ $attr_name ] );
					continue;
				}

				if (
					array_key_exists( 'default', $schema ) &&
					array_key_exists( $attr_name, $attrs ) &&
					self::normalize_value( $attrs[ $attr_name ] ) === self::normalize_value( $schema['default'] )
				) {
					unset( $attrs[ $attr_name ] );
				}
			}
		}

		// WordPress anchor support reads `anchor` from the root element's `id`
		// on static blocks client-side without registering a PHP `source` schema.
		if (
			'' !== trim( $inner_html ) &&
			array_key_exists( 'anchor', $attrs ) &&
			is_array( $block_type->supports ) &&
			! empty( $block_type->supports['anchor'] )
		) {
			unset( $attrs['anchor'] );
		}

		return $attrs;
	}

	/**
	 * Normalize nested values: sort associative keys and normalize `&nbsp;`.
	 *
	 * @param mixed $value Value to normalize.
	 *
	 * @return mixed Normalized value.
	 */
	private static function normalize_value( mixed $value ): mixed {
		if ( is_string( $value ) ) {
			return self::normalize_nbsp( $value );
		}

		if ( ! is_array( $value ) ) {
			return $value;
		}

		$normalized = array();
		foreach ( $value as $key => $item ) {
			$normalized[ $key ] = self::normalize_value( $item );
		}

		if ( ! array_is_list( $normalized ) ) {
			ksort( $normalized, SORT_STRING );
		}

		return $normalized;
	}

	/**
	 * Normalize an HTML fragment: `&nbsp;` equivalence, outer whitespace, and opening-tag attribute order.
	 *
	 * @param string $html Raw HTML fragment.
	 *
	 * @return string Canonical HTML fragment.
	 */
	private static function normalize_html_fragment( string $html ): string {
		$html = trim( self::normalize_nbsp( $html ) );
		if ( '' === $html ) {
			return '';
		}

		$result = '';
		$length = strlen( $html );
		$offset = 0;

		while ( $offset < $length ) {
			$lt = strpos( $html, '<', $offset );
			if ( false === $lt ) {
				$result .= substr( $html, $offset );
				break;
			}

			$result .= substr( $html, $offset, $lt - $offset );

			if ( '<!--' === substr( $html, $lt, 4 ) ) {
				$comment_end = strpos( $html, '-->', $lt + 4 );
				if ( false === $comment_end ) {
					$result .= substr( $html, $lt );
					break;
				}
				$result .= substr( $html, $lt, $comment_end + 3 - $lt );
				$offset  = $comment_end + 3;
				continue;
			}

			if ( '</' === substr( $html, $lt, 2 ) || '<!' === substr( $html, $lt, 2 ) || '<?' === substr( $html, $lt, 2 ) ) {
				$gt = strpos( $html, '>', $lt + 2 );
				if ( false === $gt ) {
					$result .= substr( $html, $lt );
					break;
				}
				$result .= substr( $html, $lt, $gt - $lt + 1 );
				$offset  = $gt + 1;
				continue;
			}

			$gt = self::find_html_tag_end( $html, $lt + 1 );
			if ( false === $gt ) {
				$result .= substr( $html, $lt );
				break;
			}

			$raw_tag = substr( $html, $lt, $gt - $lt + 1 );
			$result .= self::canonicalize_opening_tag( $raw_tag );
			$offset  = $gt + 1;
		}

		return $result;
	}

	/**
	 * Find the closing `>` of an HTML opening tag while respecting quoted attributes.
	 *
	 * @param string $html  HTML string.
	 * @param int    $start Start offset after `<`.
	 *
	 * @return int|false Position of `>` or false.
	 */
	private static function find_html_tag_end( string $html, int $start ): int|false {
		$length = strlen( $html );
		$quote  = '';

		for ( $i = $start; $i < $length; ++$i ) {
			$ch = $html[ $i ];
			if ( '' !== $quote ) {
				if ( $ch === $quote ) {
					$quote = '';
				}
				continue;
			}
			if ( '"' === $ch || "'" === $ch ) {
				$quote = $ch;
				continue;
			}
			if ( '>' === $ch ) {
				return $i;
			}
		}

		return false;
	}

	/**
	 * Canonicalize one HTML opening tag by sorting attributes and normalizing void-tag slashes.
	 *
	 * @param string $raw_tag Opening tag including `<` and `>`.
	 *
	 * @return string Canonical opening tag.
	 */
	private static function canonicalize_opening_tag( string $raw_tag ): string {
		if ( 1 !== preg_match( '/^<([a-zA-Z][a-zA-Z0-9:-]*)(.*)>$/s', $raw_tag, $matches ) ) {
			return $raw_tag;
		}

		$tag_name = strtolower( $matches[1] );
		$body     = trim( $matches[2] );
		$trailing = '';

		if ( str_ends_with( $body, '/' ) ) {
			$body     = rtrim( substr( $body, 0, -1 ) );
			$trailing = isset( self::VOID_HTML_TAGS[ $tag_name ] ) ? '' : '/';
		}

		if ( '' === $body ) {
			return '<' . $tag_name . $trailing . '>';
		}

		$parsed = array();
		if ( preg_match_all( '/([a-zA-Z_:][a-zA-Z0-9_.:-]*)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'=<>`]+)))?/', $body, $attr_matches, PREG_SET_ORDER ) ) {
			foreach ( $attr_matches as $attr ) {
				$name = strtolower( $attr[1] );
				if ( count( $attr ) <= 2 ) {
					$parsed[ $name ] = true;
				} elseif ( str_ends_with( $attr[0], '"' ) ) {
					$parsed[ $name ] = html_entity_decode( (string) ( $attr[2] ?? '' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				} elseif ( str_ends_with( $attr[0], "'" ) ) {
					$parsed[ $name ] = html_entity_decode( (string) ( $attr[3] ?? '' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				} else {
					$parsed[ $name ] = html_entity_decode( (string) ( $attr[4] ?? '' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				}
			}
		}

		ksort( $parsed, SORT_STRING );

		$parts = array();
		foreach ( $parsed as $name => $value ) {
			if ( true === $value ) {
				$parts[] = $name;
			} else {
				$parts[] = $name . '="' . self::escape_double_quoted( self::normalize_nbsp( (string) $value ) ) . '"';
			}
		}

		return '<' . $tag_name . ( array() !== $parts ? ' ' . implode( ' ', $parts ) : '' ) . $trailing . '>';
	}

	/**
	 * Normalize `&nbsp;` entities to UTF-8 non-breaking spaces.
	 *
	 * @param string $value Input string.
	 *
	 * @return string Normalized string.
	 */
	private static function normalize_nbsp( string $value ): string {
		return preg_replace( '/&nbsp;|&#0*160;|&#x0*a0;/i', "\xC2\xA0", $value ) ?? $value;
	}

	/**
	 * Extract unique block names from a diff list.
	 *
	 * @param array<int, array{path:string,blockName:string,reason:string}> $diffs Differences.
	 *
	 * @return array<int, string> Block names.
	 */
	private static function diff_block_names( array $diffs ): array {
		$names = array();
		foreach ( $diffs as $diff ) {
			$name = $diff['blockName'];
			if ( '' !== $name && ! in_array( $name, $names, true ) ) {
				$names[] = $name;
			}
		}

		return $names;
	}

	/**
	 * Format a readable error message naming the blocks that failed round-trip verification.
	 *
	 * @param array<int, array{path:string,blockName:string,reason:string}> $diffs Differences.
	 *
	 * @return string Error message.
	 */
	private static function format_diff_error( array $diffs ): string {
		$items = array();
		foreach ( $diffs as $diff ) {
			$items[] = sprintf( '%s at %s (%s)', $diff['blockName'], $diff['path'], $diff['reason'] );
		}

		return 'Page export could not round-trip equivalently for: ' . implode( ', ', $items ) . '.';
	}
}
