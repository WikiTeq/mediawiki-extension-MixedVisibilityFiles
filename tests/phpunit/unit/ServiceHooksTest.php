<?php

namespace MediaWiki\Extension\MixedVisibilityFiles\Tests\Unit;

use MediaWiki\Extension\MixedVisibilityFiles\ImgAuthContext;
use MediaWiki\Extension\MixedVisibilityFiles\ServiceHooks;
use MediaWiki\MediaWikiServices;
use MediaWikiUnitTestCase;

/**
 * @covers \MediaWiki\Extension\MixedVisibilityFiles\ServiceHooks
 */
class ServiceHooksTest extends MediaWikiUnitTestCase {

	protected function tearDown(): void {
		ImgAuthContext::setDetector( null );
		parent::tearDown();
	}

	public function testDoesNotRedefineWhenInactive() {
		ImgAuthContext::setDetector( static fn () => false );
		$services = $this->createMock( MediaWikiServices::class );
		$services->expects( $this->never() )->method( 'redefineService' );

		( new ServiceHooks() )->onMediaWikiServices( $services );
	}

	public function testRedefinesWhenActive() {
		ImgAuthContext::setDetector( static fn () => true );
		$services = $this->createMock( MediaWikiServices::class );
		$services->expects( $this->once() )
			->method( 'redefineService' )
			->with( 'GroupPermissionsLookup', $this->isType( 'callable' ) );

		( new ServiceHooks() )->onMediaWikiServices( $services );
	}

}
