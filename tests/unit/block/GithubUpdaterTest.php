<?php
/**
 * Private updater integration with WordPress classes and functions.
 *
 * @package Blockstudio
 */

use Blockstudio\Github_Updater;
use BlockstudioVendor\YahnisElsts\PluginUpdateChecker\v5\PucFactory;
use BlockstudioVendor\YahnisElsts\PluginUpdateChecker\v5p6\Plugin\PluginInfo;
use BlockstudioVendor\YahnisElsts\PluginUpdateChecker\v5p6\Plugin\UpdateChecker;
use BlockstudioVendor\YahnisElsts\PluginUpdateChecker\v5p6\Vcs\PluginUpdateChecker as VcsPluginUpdateChecker;
use BlockstudioVendor\YahnisElsts\PluginUpdateChecker\v5p6\Vcs\Reference;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

class GithubUpdaterTest extends TestCase {

	private array $saved_hooks = array();

	protected function setUp(): void {
		parent::setUp();
		foreach ( $GLOBALS['wp_filter'] as $name => $hook ) {
			$this->saved_hooks[ $name ] = clone $hook;
		}
	}

	protected function tearDown(): void {
		$GLOBALS['wp_filter'] = $this->saved_hooks;
		$this->saved_hooks    = array();
		parent::tearDown();
	}

	public function test_updater_uses_the_release_metadata_feed_instead_of_the_github_api(): void {
		$checker = $this->create_updater();

		$this->assertInstanceOf( UpdateChecker::class, $checker );
		$this->assertNotInstanceOf( VcsPluginUpdateChecker::class, $checker );
		$this->assertSame( Github_Updater::METADATA_URL, $checker->metadataUrl );
	}

	public function test_updater_requests_release_feed_parses_metadata_and_attaches_icons(): void {
		$checker  = $this->create_updater();
		$requests = array();
		$payload  = wp_json_encode(
			array(
				'name'         => 'Blockstudio',
				'slug'         => 'blockstudio',
				'version'      => '7.7.99',
				'download_url' => 'https://github.com/inline0/blockstudio/releases/download/v7.7.99/blockstudio.zip',
				'homepage'     => 'https://blockstudio.dev',
				'requires'     => '6.7',
				'requires_php' => '8.2',
				'tested'       => '7.0.0',
				'last_updated' => '2026-12-16T10:00:00Z',
				'sections'     => array(
					'changelog' => '<p><a href="https://github.com/inline0/blockstudio/releases/tag/v7.7.99">Release notes for v7.7.99</a></p>',
				),
			)
		);

		$intercept = static function ( $preempt, $args, $url ) use ( &$requests, $payload ) {
			$requests[] = array(
				'url'  => $url,
				'args' => $args,
			);
			return array(
				'headers'  => array(),
				'body'     => $payload,
				'response' => array(
					'code'    => 200,
					'message' => 'OK',
				),
				'cookies'  => array(),
			);
		};

		add_filter( 'pre_http_request', $intercept, 10, 3 );
		try {
			$info = $checker->requestInfo();
			$this->assertInstanceOf( PluginInfo::class, $info );
			$this->assertCount( 1, $requests );
			$this->assertStringStartsWith( Github_Updater::METADATA_URL, $requests[0]['url'] );
			$this->assertStringNotContainsString( 'api.github.com', $requests[0]['url'] );
			$this->assertArrayNotHasKey( 'Authorization', $requests[0]['args']['headers'] ?? array() );
			$this->assertSame( '7.7.99', $info->version );
			$this->assertSame( 'https://github.com/inline0/blockstudio/releases/download/v7.7.99/blockstudio.zip', $info->download_url );
			$this->assertSame( '6.7', $info->requires );
			$this->assertSame( '8.2', $info->requires_php );
			$this->assertSame( '7.0.0', $info->tested );
			$this->assertSame( '2026-12-16T10:00:00Z', $info->last_updated );
			$this->assertSame( BLOCKSTUDIO_URL . 'includes/assets/icon.svg', $info->icons['svg'] );
			$this->assertSame( BLOCKSTUDIO_URL . 'includes/assets/icon.png', $info->icons['default'] );
		} finally {
			remove_filter( 'pre_http_request', $intercept, 10 );
		}
	}

	public function test_updater_handles_missing_feed_without_errors(): void {
		$checker            = $this->create_updater();
		$checker->debugMode = false;
		$intercept          = static function () {
			return array(
				'headers'  => array(),
				'body'     => '',
				'response' => array(
					'code'    => 404,
					'message' => 'Not Found',
				),
				'cookies'  => array(),
			);
		};

		add_filter( 'pre_http_request', $intercept, 10 );
		try {
			$this->assertNull( $checker->requestInfo() );
		} finally {
			remove_filter( 'pre_http_request', $intercept, 10 );
		}
	}

	#[RunInSeparateProcess]
	#[PreserveGlobalState(false)]
	public function test_legacy_github_token_constant_and_filter_are_ignored(): void {
		define( 'BLOCKSTUDIO_GITHUB_TOKEN', 'legacy-token' );
		$filter_called = false;
		$filter        = static function ( $token ) use ( &$filter_called ) {
			$filter_called = true;
			return $token;
		};
		add_filter( 'blockstudio/updater/token', $filter );

		$requests  = array();
		$intercept = static function ( $preempt, $args, $url ) use ( &$requests ) {
			$requests[] = array(
				'url'  => $url,
				'args' => $args,
			);
			return array(
				'headers'  => array(),
				'body'     => '{"name":"Blockstudio","version":"7.7.99"}',
				'response' => array(
					'code'    => 200,
					'message' => 'OK',
				),
				'cookies'  => array(),
			);
		};
		add_filter( 'pre_http_request', $intercept, 10, 3 );

		try {
			$checker = $this->create_updater();
			$info    = $checker->requestInfo();
			$this->assertInstanceOf( PluginInfo::class, $info );
			$this->assertFalse( $filter_called );
			$this->assertCount( 1, $requests );
			$this->assertArrayNotHasKey( 'Authorization', $requests[0]['args']['headers'] ?? array() );
		} finally {
			remove_filter( 'pre_http_request', $intercept, 10 );
			remove_filter( 'blockstudio/updater/token', $filter );
		}
	}

	private function create_updater(): UpdateChecker {
		$registered = $GLOBALS['wp_filter']['plugins_api']->callbacks[20] ?? array();
		// WordPress already loaded the real updater. Isolate the constructor's
		// duplicate-slug guard; tearDown restores all original hooks.
		remove_all_filters( 'puc_is_slug_in_use-blockstudio' );
		new Github_Updater();
		$added = array_diff_key( $GLOBALS['wp_filter']['plugins_api']->callbacks[20] ?? array(), $registered );
		foreach ( $added as $callback ) {
			$checker = $callback['function'][0] ?? null;
			if ( $checker instanceof UpdateChecker ) {
				return $checker;
			}
		}
		$this->fail( 'Blockstudio did not register its release feed updater.' );
	}

	public function test_update_uri_excludes_wordpress_org_without_disabling_the_github_checker(): void {
		$data = get_plugin_data( BLOCKSTUDIO_FILE, false, false );
		$this->assertSame( 'https://blockstudio.dev', $data['UpdateURI'] );
		$this->assertSame( 'blockstudio.dev', wp_parse_url( $data['UpdateURI'], PHP_URL_HOST ) );
	}

	public function test_private_factory_builds_json_feed_checker_for_release_metadata_url(): void {
		$checker = PucFactory::buildUpdateChecker( Github_Updater::METADATA_URL, BLOCKSTUDIO_FILE, 'blockstudio-isolation-test', 0 );
		try {
			$this->assertInstanceOf( UpdateChecker::class, $checker );
			$this->assertNotInstanceOf( VcsPluginUpdateChecker::class, $checker );
			$this->assertSame( Github_Updater::METADATA_URL, $checker->metadataUrl );
		} finally {
			$checker->removeHooks();
		}
	}

	public function test_invalid_metadata_uses_native_wordpress_error(): void {
		$validate = new ReflectionMethod( PluginInfo::class, 'validateMetadata' );
		$error    = $validate->invoke( new PluginInfo(), (object) array() );
		$this->assertInstanceOf( WP_Error::class, $error );
		$this->assertSame( 'puc-invalid-metadata', $error->get_error_code() );
		$this->assertSame( '7.7.2', PluginInfo::fromJson( '{"name":"Blockstudio","version":"7.7.2"}' )->toWpFormat()->version );
	}

	public function test_private_updater_restores_cached_state_from_the_public_namespace(): void {
		$option = 'blockstudio_test_legacy_updater_state';
		update_site_option(
			$option,
			(object) array(
				'lastCheck'       => 1000,
				'checkedVersion'  => '7.7.1',
				'updateClass'     => 'YahnisElsts\\PluginUpdateChecker\\v5p6\\Plugin\\Update',
				'updateBaseClass' => 'Plugin\\Update',
				'update'          => (object) array( 'slug' => 'blockstudio', 'version' => '7.7.2' ),
			)
		);
		try {
			$store = new \BlockstudioVendor\YahnisElsts\PluginUpdateChecker\v5p6\StateStore( $option );
			$this->assertSame( 1000, $store->getLastCheck() );
			$this->assertSame( '7.7.1', $store->getCheckedVersion() );
			$this->assertInstanceOf( \BlockstudioVendor\YahnisElsts\PluginUpdateChecker\v5p6\Plugin\Update::class, $store->getUpdate() );
			$this->assertSame( '7.7.2', $store->getUpdate()->version );
			$store->save();
			$this->assertSame( \BlockstudioVendor\YahnisElsts\PluginUpdateChecker\v5p6\Plugin\Update::class, get_site_option( $option )->updateClass );
		} finally {
			delete_site_option( $option );
		}
	}

	public function test_private_readme_parser_uses_wordpress_sanitization(): void {
		$parser = new \BlockstudioVendor\PucReadmeParser();
		$result = $parser->parse_readme_contents( "=== Test Plugin ===\nContributors: author\nStable tag: 1.0\n\n== Description ==\n**Safe** <script>alert(1)</script>\n" );
		$this->assertStringContainsString( '<strong>Safe</strong>', $result['sections']['description'] );
		$this->assertStringNotContainsString( '<script>', $result['sections']['description'] );
	}

	public function test_legacy_vcs_updater_selects_zip_asset_from_release_workflow_assets(): void {
		$workflow_path = dirname( __DIR__, 3 ) . '/.github/workflows/release.yml';
		$this->assertFileExists( $workflow_path );
		$workflow = (string) file_get_contents( $workflow_path );

		$asset_names = array();
		preg_match_all( '/gh release upload\s+\S+([^\n]+)/', $workflow, $matches );
		foreach ( $matches[1] as $line ) {
			foreach ( preg_split( '/\s+/', trim( $line ) ) ?: array() as $token ) {
				if ( '' === $token || str_starts_with( $token, '-' ) ) {
					continue;
				}
				$name          = trim( $token, "\"'" );
				$asset_names[] = str_replace( array( '${version}', '$version' ), '7.7.99', $name );
			}
		}

		// GitHub REST API lists release assets sorted by filename.
		usort( $asset_names, 'strcmp' );
		$this->assertNotEmpty( $asset_names );
		$this->assertContains( 'blockstudio.zip', $asset_names );
		$this->assertContains( 'blockstudio.json', $asset_names );

		$assets = array();
		foreach ( $asset_names as $index => $name ) {
			$id       = 1000 + $index;
			$assets[] = array(
				'id'                   => $id,
				'name'                 => $name,
				'url'                  => 'https://api.github.com/repos/inline0/blockstudio/releases/assets/' . $id,
				'browser_download_url' => 'https://github.com/inline0/blockstudio/releases/download/v7.7.99/' . $name,
				'download_count'       => 0,
			);
		}

		$payload   = wp_json_encode(
			array(
				'tag_name'    => 'v7.7.99',
				'draft'       => false,
				'prerelease'  => false,
				'created_at'  => '2026-12-19T00:00:00Z',
				'zipball_url' => 'https://api.github.com/repos/inline0/blockstudio/zipball/v7.7.99',
				'assets'      => $assets,
			)
		);
		$intercept = static function () use ( $payload ) {
			return array(
				'headers'  => array(),
				'body'     => $payload,
				'response' => array(
					'code'    => 200,
					'message' => 'OK',
				),
				'cookies'  => array(),
			);
		};

		// Replicate <= 7.7.15 installs: unfiltered enableReleaseAssets() downloads assets[0].
		$checker = PucFactory::buildUpdateChecker(
			'https://github.com/inline0/blockstudio/',
			BLOCKSTUDIO_FILE,
			'blockstudio-legacy-upgrade-test',
			0
		);
		$checker->getVcsApi()->enableReleaseAssets();

		add_filter( 'pre_http_request', $intercept, 10 );
		try {
			$public_release = $checker->getVcsApi()->getLatestRelease();
			$this->assertInstanceOf( Reference::class, $public_release );
			$this->assertStringEndsWith( '.zip', (string) $public_release->downloadUrl );
			$this->assertStringNotContainsString( 'blockstudio.json', (string) $public_release->downloadUrl );

			$checker->setAuthentication( 'legacy-token' );
			$authed_release = $checker->getVcsApi()->getLatestRelease();
			$this->assertInstanceOf( Reference::class, $authed_release );
			$this->assertSame( $assets[0]['url'], $authed_release->downloadUrl );
			$this->assertStringEndsWith( '.zip', $assets[0]['name'] );
		} finally {
			remove_filter( 'pre_http_request', $intercept, 10 );
			$checker->removeHooks();
		}
	}
}
