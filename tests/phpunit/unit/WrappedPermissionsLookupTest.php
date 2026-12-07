<?php

namespace MediaWiki\Extension\MixedVisibilityFiles\Tests\Unit;

use MediaWiki\Extension\MixedVisibilityFiles\WrappedPermissionsLookup;
use MediaWiki\Permissions\GroupPermissionsLookup;
use MediaWikiUnitTestCase;

/**
 * Unit coverage for non-intercept paths. The AuthenticatedFileEntryPoint::execute
 * caller match is exercised in ImgAuthVisibilityTest (integration).
 *
 * @covers \MediaWiki\Extension\MixedVisibilityFiles\WrappedPermissionsLookup
 */
class WrappedPermissionsLookupTest extends MediaWikiUnitTestCase {

	public function testDelegatesWhenGroupIsNotStar() {
		$original = $this->createMock( GroupPermissionsLookup::class );
		$original->expects( $this->once() )
			->method( 'groupHasPermission' )
			->with( 'user', 'read' )
			->willReturn( true );

		$wrapped = new WrappedPermissionsLookup( $original );
		$this->assertTrue( $wrapped->groupHasPermission( 'user', 'read' ) );
	}

	public function testDelegatesWhenPermissionIsNotRead() {
		$original = $this->createMock( GroupPermissionsLookup::class );
		$original->expects( $this->once() )
			->method( 'groupHasPermission' )
			->with( '*', 'edit' )
			->willReturn( false );

		$wrapped = new WrappedPermissionsLookup( $original );
		$this->assertFalse( $wrapped->groupHasPermission( '*', 'edit' ) );
	}

	public function testDelegatesWhenCallerIsNotAuthenticatedFileEntryPointExecute() {
		$original = $this->createMock( GroupPermissionsLookup::class );
		$original->expects( $this->once() )
			->method( 'groupHasPermission' )
			->with( '*', 'read' )
			->willReturn( true );

		$wrapped = new WrappedPermissionsLookup( $original );
		// Caller is this test method, not AuthenticatedFileEntryPoint::execute,
		// so the wrap must not force false.
		$this->assertTrue( $wrapped->groupHasPermission( '*', 'read' ) );
	}

	public function testPassThroughHelpers() {
		$original = $this->createMock( GroupPermissionsLookup::class );
		$original->expects( $this->once() )
			->method( 'getGrantedPermissions' )
			->with( 'sysop' )
			->willReturn( [ 'read', 'edit' ] );
		$original->expects( $this->once() )
			->method( 'getRevokedPermissions' )
			->with( 'sysop' )
			->willReturn( [] );
		$original->expects( $this->once() )
			->method( 'getGroupPermissions' )
			->with( [ 'user' ] )
			->willReturn( [ 'read' ] );
		$original->expects( $this->once() )
			->method( 'getGroupsWithPermission' )
			->with( 'edit' )
			->willReturn( [ 'user' ] );

		$wrapped = new WrappedPermissionsLookup( $original );
		$this->assertSame( [ 'read', 'edit' ], $wrapped->getGrantedPermissions( 'sysop' ) );
		$this->assertSame( [], $wrapped->getRevokedPermissions( 'sysop' ) );
		$this->assertSame( [ 'read' ], $wrapped->getGroupPermissions( [ 'user' ] ) );
		$this->assertSame( [ 'user' ], $wrapped->getGroupsWithPermission( 'edit' ) );
	}

}
