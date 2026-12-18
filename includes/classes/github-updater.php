<?php
/**
 * GitHub Updater class.
 *
 * @package Blockstudio
 */

namespace Blockstudio;

use BlockstudioVendor\YahnisElsts\PluginUpdateChecker\v5\PucFactory;

/**
 * Checks the GitHub release metadata feed for plugin updates using plugin-update-checker.
 *
 * @since 7.0.0
 */
class Github_Updater {

	/**
	 * Release metadata feed URL.
	 *
	 * @since 7.7.16
	 */
	public const METADATA_URL = 'https://github.com/inline0/blockstudio/releases/latest/download/blockstudio.json';

	/**
	 * Constructor.
	 */
	public function __construct() {
		$update_checker = PucFactory::buildUpdateChecker(
			self::METADATA_URL,
			BLOCKSTUDIO_FILE,
			'blockstudio'
		);

		if ( method_exists( $update_checker, 'addResultFilter' ) ) {
			$update_checker->addResultFilter(
				function ( $info ) {
					if ( is_object( $info ) ) {
						$info->icons = array(
							'svg'     => BLOCKSTUDIO_URL . 'includes/assets/icon.svg',
							'default' => BLOCKSTUDIO_URL . 'includes/assets/icon.png',
						);
					}
					return $info;
				}
			);
		}
	}
}
