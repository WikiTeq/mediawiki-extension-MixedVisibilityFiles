<?php

namespace MediaWiki\Extension\MixedVisibilityFiles\Tests\Integration;

use MediaWiki\Context\RequestContext;
use MediaWiki\Extension\MixedVisibilityFiles\ImgAuthContext;
use MediaWiki\FileRepo\ThumbnailEntryPoint;
use MediaWiki\MainConfigNames;
use MediaWiki\Request\FauxRequest;
use MediaWiki\Tests\FileRepo\TestRepoTrait;
use MediaWiki\Tests\MockEnvironment;
use MediaWiki\Title\Title;
use MediaWiki\User\User;
use MediaWikiIntegrationTestCase;

/**
 * Access boundary for anonymous thumbnail reads (thumb.php / ThumbnailEntryPoint).
 *
 * Expected behaviour after SLOP-212: same visibility rules as img_auth — anon
 * denied without __MAKE_FILE_PUBLIC__, allowed with it. Cases call
 * skipUntilSlop212() until that fix lands.
 *
 * @covers \MediaWiki\Extension\MixedVisibilityFiles\ServiceHooks
 * @covers \MediaWiki\Extension\MixedVisibilityFiles\VisibilityHooks
 * @covers \MediaWiki\Extension\MixedVisibilityFiles\WrappedPermissionsLookup
 * @group Database
 */
class ThumbnailVisibilityTest extends MediaWikiIntegrationTestCase {
	use TestRepoTrait;

	private const PNG_MAGIC = "\x89\x50\x4e\x47";
	private const IMAGES_DIR = MW_INSTALL_PATH . '/tests/phpunit/data/media';
	private const THUMB_WIDTH = 12;

	private ?MockEnvironment $environment = null;

	public function addDBDataOnce() {
		RequestContext::getMain()->setUser( $this->getTestUser()->getUser() );
		$this->initTestRepoGroup();
		$this->importFileToTestRepo( self::IMAGES_DIR . '/greyscale-png.png', 'Hidden.png' );
		$this->importFileToTestRepo( self::IMAGES_DIR . '/greyscale-na-png.png', 'PublicFile.png' );
	}

	protected function setUp(): void {
		parent::setUp();

		// Stands in for MW_ENTRY_POINT === 'thumb' once production treats thumb
		// like img_auth (SLOP-212 / mediawiki-extension-MixedVisibilityFiles#5).
		ImgAuthContext::setDetector( static fn () => true );
		$this->overrideMwServices();

		$this->overrideConfigValue( MainConfigNames::ThumbLimits, [ self::THUMB_WIDTH, 24 ] );
		$this->overrideConfigValue( MainConfigNames::ForeignFileRepos, [] );
		$this->overrideConfigValue( MainConfigNames::UseInstantCommons, false );
		$this->overrideConfigValue( MainConfigNames::GroupPermissions, [
			'*' => [ 'read' => true ],
			'user' => [ 'read' => true ],
		] );
		$this->installTestRepoGroup();
	}

	protected function tearDown(): void {
		ImgAuthContext::setDetector( null );
		parent::tearDown();
	}

	private function skipUntilSlop212(): void {
		$this->markTestSkipped(
			'SLOP-212: thumbnail entry points are not wrapped yet; '
			. 'remove skipUntilSlop212() calls after merging the thumb/thumb_handler fix'
		);
	}

	private function newAnonymousUser(): User {
		return $this->getServiceContainer()->getUserFactory()->newAnonymous();
	}

	private function makeEnvironment( array $requestData ): MockEnvironment {
		$request = new FauxRequest( $requestData );
		$request->setRequestURL( '/w/thumb.php' );
		$this->environment = new MockEnvironment( $request );
		return $this->environment;
	}

	private function getEntryPoint( MockEnvironment $environment, User $user ): ThumbnailEntryPoint {
		$context = new RequestContext();
		$context->setRequest( $environment->getFauxRequest() );
		$context->setUser( $user );
		$context->setLanguage( 'qqx' );

		$entryPoint = new ThumbnailEntryPoint(
			$context,
			$environment,
			$this->getServiceContainer()
		);
		$entryPoint->enableOutputCapture();
		return $entryPoint;
	}

	private function runThumb( string $fileName, User $user ): array {
		$env = $this->makeEnvironment( [
			'f' => $fileName,
			'width' => self::THUMB_WIDTH,
		] );
		$entryPoint = $this->getEntryPoint( $env, $user );
		$entryPoint->run();
		return [ $env, $entryPoint->getCapturedOutput() ];
	}

	public function testAnonymousDeniedThumbnailForFileWithoutPublicMagic() {
		$this->skipUntilSlop212();

		[ $env, $data ] = $this->runThumb( 'Hidden.png', $this->newAnonymousUser() );

		$env->assertStatusCode( 403, $data );
		$this->assertStringNotContainsString( self::PNG_MAGIC, $data );
	}

	public function testLoggedInAllowedThumbnailForFileWithoutPublicMagic() {
		$this->skipUntilSlop212();

		[ $env, $data ] = $this->runThumb(
			'Hidden.png',
			$this->getTestUser()->getUser()
		);

		$env->assertStatusCode( 200, $data );
		$this->assertStringStartsWith( self::PNG_MAGIC, $data );
	}

	public function testAnonymousAllowedThumbnailForFileWithPublicMagic() {
		$this->skipUntilSlop212();

		$title = Title::makeTitle( NS_FILE, 'PublicFile.png' );
		$this->editPage( $title, "__MAKE_FILE_PUBLIC__\n" );

		[ $env, $data ] = $this->runThumb( 'PublicFile.png', $this->newAnonymousUser() );

		$env->assertStatusCode( 200, $data );
		$this->assertStringStartsWith( self::PNG_MAGIC, $data );
	}

}
