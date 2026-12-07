<?php

namespace MediaWiki\Extension\MixedVisibilityFiles;

/**
 * Whether the current request should apply MixedVisibilityFiles img_auth rules.
 *
 * Production uses MW_ENTRY_POINT === 'img_auth'. PHPUnit defines MW_ENTRY_POINT
 * as 'cli', so tests install a detector via setDetector().
 */
class ImgAuthContext {

	/** @var callable|null */
	private static $detector = null;

	public static function isActive(): bool {
		if ( self::$detector !== null ) {
			return (bool)( self::$detector )();
		}
		return defined( 'MW_ENTRY_POINT' ) && MW_ENTRY_POINT === 'img_auth';
	}

	/**
	 * @param callable|null $detector Return true to act as img_auth. Null restores production.
	 * @internal For tests only
	 */
	public static function setDetector( ?callable $detector ): void {
		self::$detector = $detector;
	}

}
