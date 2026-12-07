<?php

namespace MediaWiki\Extension\MixedVisibilityFiles\Tests\Integration;

use MediaWiki\Context\RequestContext;
use MediaWiki\Extension\MixedVisibilityFiles\ImgAuthContext;
use MediaWiki\Extension\MixedVisibilityFiles\WrappedPermissionsLookup;
use MediaWiki\FileRepo\AuthenticatedFileEntryPoint;
use MediaWiki\MainConfigNames;
use MediaWiki\Request\FauxRequest;
use MediaWiki\Tests\FileRepo\TestRepoTrait;
use MediaWiki\Tests\MockEnvironment;
use MediaWiki\Title\Title;
use MediaWiki\User\User;
use MediaWikiIntegrationTestCase;

/**
 * Access boundary for anonymous file reads on img_auth.
 *
 * Typical site shape: `*` keeps page read, files go through img_auth, and
 * only pages with __MAKE_FILE_PUBLIC__ are anonymously readable as files.
 *
 * @covers \MediaWiki\Extension\MixedVisibilityFiles\ServiceHooks
 * @covers \MediaWiki\Extension\MixedVisibilityFiles\VisibilityHooks
 * @covers \MediaWiki\Extension\MixedVisibilityFiles\WrappedPermissionsLookup
 * @covers \MediaWiki\Extension\MixedVisibilityFiles\ImgAuthContext
 * @group Database
 */
class ImgAuthVisibilityTest extends MediaWikiIntegrationTestCase {
	use TestRepoTrait;

	private const PNG_MAGIC = "\x89\x50\x4e\x47";
	private const IMAGES_DIR = MW_INSTALL_PATH . '/tests/phpunit/data/media';

	private ?MockEnvironment $environment = null;

	public function addDBDataOnce() {
		// Named user so temp-account installs do not break uploads in fixtures.
		RequestContext::getMain()->setUser( $this->getTestUser()->getUser() );
		$this->initTestRepoGroup();
		$this->importFileToTestRepo( self::IMAGES_DIR . '/greyscale-png.png', 'Hidden.png' );
		$this->importFileToTestRepo( self::IMAGES_DIR . '/greyscale-na-png.png', 'PublicFile.png' );
	}

	protected function setUp(): void {
		parent::setUp();
		$this->installImgAuthFixtures( true );
	}

	protected function tearDown(): void {
		ImgAuthContext::setDetector( null );
		parent::tearDown();
	}

	/**
	 * Detector must be set before overrideMwServices(): MediaWikiServices runs
	 * once on a new container. Later overrideConfigValue() only resetServices()
	 * and keeps the redefineService() instantiator from that hook.
	 */
	private function installImgAuthFixtures( bool $imgAuthActive ): void {
		ImgAuthContext::setDetector( static fn () => $imgAuthActive );
		$this->overrideMwServices();

		$this->overrideConfigValue( MainConfigNames::ImgAuthDetails, true );
		$this->overrideConfigValue( MainConfigNames::ForeignFileRepos, [] );
		$this->overrideConfigValue( MainConfigNames::UseInstantCommons, false );
		$this->overrideConfigValue( MainConfigNames::ImgAuthPath, '/img_auth/' );
		$this->overrideConfigValue( MainConfigNames::GroupPermissions, [
			'*' => [ 'read' => true ],
			'user' => [ 'read' => true ],
		] );
		$this->installTestRepoGroup();
	}

	private function newAnonymousUser(): User {
		return $this->getServiceContainer()->getUserFactory()->newAnonymous();
	}

	private function makeEnvironment( $request ): MockEnvironment {
		if ( is_string( $request ) ) {
			$url = $request;
			$request = new FauxRequest();
			$request->setRequestURL( $url );
		}
		$this->environment = new MockEnvironment( $request );
		return $this->environment;
	}

	private function getEntryPoint( MockEnvironment $environment, User $user ): AuthenticatedFileEntryPoint {
		$context = new RequestContext();
		$context->setRequest( $environment->getFauxRequest() );
		$context->setUser( $user );

		$entryPoint = new AuthenticatedFileEntryPoint(
			$context,
			$environment,
			$this->getServiceContainer()
		);
		$entryPoint->enableOutputCapture();
		return $entryPoint;
	}

	private function getFileUrlPath( string $name ): string {
		$file = $this->getTestRepo()->newFile( $name );
		return '/img_auth/' . $file->getRel();
	}

	private function runImgAuth( string $fileName, User $user ): array {
		$url = $this->getFileUrlPath( $fileName );
		$env = $this->makeEnvironment( $url );
		$entryPoint = $this->getEntryPoint( $env, $user );
		$entryPoint->run();
		return [ $env, $entryPoint->getCapturedOutput() ];
	}

	public function testGroupPermissionsLookupIsWrappedWhenImgAuthActive() {
		$lookup = $this->getServiceContainer()->getGroupPermissionsLookup();
		$this->assertInstanceOf( WrappedPermissionsLookup::class, $lookup );
	}

	public function testAnonymousDeniedForFileWithoutPublicMagic() {
		[ $env, $data ] = $this->runImgAuth( 'Hidden.png', $this->newAnonymousUser() );

		$env->assertStatusCode( 403, $data );
		$this->assertStringNotContainsString( self::PNG_MAGIC, $data );
	}

	public function testLoggedInAllowedForFileWithoutPublicMagic() {
		[ $env, $data ] = $this->runImgAuth(
			'Hidden.png',
			$this->getTestUser()->getUser()
		);

		$env->assertStatusCode( 200, $data );
		$this->assertStringStartsWith( self::PNG_MAGIC, $data );
	}

	public function testAnonymousAllowedForFileWithPublicMagic() {
		$title = Title::makeTitle( NS_FILE, 'PublicFile.png' );
		$this->editPage( $title, "__MAKE_FILE_PUBLIC__\n" );

		[ $env, $data ] = $this->runImgAuth( 'PublicFile.png', $this->newAnonymousUser() );

		$env->assertStatusCode( 200, $data );
		$this->assertStringStartsWith( self::PNG_MAGIC, $data );
	}

	public function testAnonymousNotDeniedWhenImgAuthContextInactive() {
		// Do not call overrideMwServices() here: setUp already ran installTestRepoGroup()
		// via setService(RepoGroup), and overrideMwServices() would refuse to unset it.
		// VisibilityHooks reads the detector on each request; flipping it is enough.
		ImgAuthContext::setDetector( static fn () => false );

		[ $env, $data ] = $this->runImgAuth( 'Hidden.png', $this->newAnonymousUser() );

		$env->assertStatusCode( 200, $data );
		$this->assertStringStartsWith( self::PNG_MAGIC, $data );
	}

}
