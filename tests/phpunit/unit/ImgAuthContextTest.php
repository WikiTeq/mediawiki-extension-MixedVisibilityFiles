<?php

namespace MediaWiki\Extension\MixedVisibilityFiles\Tests\Unit;

use MediaWiki\Extension\MixedVisibilityFiles\ImgAuthContext;
use MediaWikiUnitTestCase;

/**
 * @covers \MediaWiki\Extension\MixedVisibilityFiles\ImgAuthContext
 */
class ImgAuthContextTest extends MediaWikiUnitTestCase {

	protected function tearDown(): void {
		ImgAuthContext::setDetector( null );
		parent::tearDown();
	}

	public function testDetectorTrue() {
		ImgAuthContext::setDetector( static fn () => true );
		$this->assertTrue( ImgAuthContext::isActive() );
	}

	public function testDetectorFalse() {
		ImgAuthContext::setDetector( static fn () => false );
		$this->assertFalse( ImgAuthContext::isActive() );
	}

	public function testClearingDetectorFallsBackToEntryPointConstant() {
		ImgAuthContext::setDetector( static fn () => true );
		ImgAuthContext::setDetector( null );
		// PHPUnit bootstraps MW_ENTRY_POINT as 'cli', not 'img_auth'.
		$this->assertFalse( ImgAuthContext::isActive() );
	}

}
