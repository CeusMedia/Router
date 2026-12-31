<?php
declare(strict_types=1);

namespace CeusMedia\RouterTest\Registry;

use CeusMedia\Router\Registry;
use CeusMedia\Router\Registry\Source as RegistrySource;
use CeusMedia\Router\Registry\Source\JsonFile as JsonFileSource;
use CeusMedia\Router\Registry\Source\Memory as MemorySource;
use CeusMedia\Router\Registry\Source\SourceInterface;
use CeusMedia\Router\Route;
use OutOfRangeException;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 *	Cascade of route sources: routes are loaded from the first source delivering data,
 *	sources before are filled (like caches).
 */
#[CoversClass(\CeusMedia\Router\Registry\Source::class)]
class SourceTest extends TestCase
{
	protected string $tempFile;

	public function testLoadWithoutSources(): void
	{
		self::assertSame( -1, new RegistrySource()->load( new Registry() ) );
	}

	public function testLoadWithoutData(): void
	{
		$collection	= new RegistrySource();
		$collection->addSource( new MemorySource() );
		$collection->addSource( new JsonFileSource( $this->tempFile ) );
		self::assertSame( -1, $collection->load( new Registry() ) );
	}

	/**
	 *	Loads from first source with data and fills sources before having autosave option.
	 */
	public function testLoadFillsSourcesBefore(): void
	{
		$cache		= self::createMemory( autosave: TRUE );
		$noSave		= self::createMemory();
		$file		= self::createMemory( routes: [new Route( '/a' ), new Route( '/b' )] );
		$after		= self::createMemory( autosave: TRUE, routes: [new Route( '/c' )] );

		$collection	= new RegistrySource();
		$collection->addSource( $cache );
		$collection->addSource( $noSave );
		$collection->addSource( $file );
		$collection->addSource( $after );

		$registry	= new Registry();
		self::assertSame( 2, $collection->load( $registry ) );
		self::assertCount( 2, $registry->index() );
		self::assertCount( 2, $cache->routes, 'source before with autosave is filled' );
		self::assertSame( [], $noSave->routes, 'source before without autosave is not filled' );
		self::assertCount( 1, $after->routes, 'source after is not loaded nor saved' );
	}

	/**
	 *	Sources without autoload option are not loaded, but filled (e.g. to refresh a cache).
	 */
	public function testLoadSkipsSourcesWithoutAutoload(): void
	{
		$cache		= self::createMemory( autosave: TRUE, autoload: FALSE, routes: [new Route( '/stale' )] );
		$file		= self::createMemory( routes: [new Route( '/a' ), new Route( '/b' )] );

		$collection	= new RegistrySource();
		$collection->addSource( $cache );
		$collection->addSource( $file );

		$registry	= new Registry();
		self::assertSame( 2, $collection->load( $registry ) );
		self::assertSame( ['/a', '/b'], array_map( static fn( Route $route ): string => $route->getPattern(), $cache->routes ) );
	}

	public function testLoadStrictThrowsExceptionOfSource(): void
	{
		file_put_contents( $this->tempFile, '[{"method": "GET"}]' );
		$collection	= new RegistrySource();
		$collection->addSource( new JsonFileSource( $this->tempFile ) );
		self::expectException( OutOfRangeException::class );
		$collection->load( new Registry() );
	}

	public function testLoadNonStrictSkipsFailingSource(): void
	{
		file_put_contents( $this->tempFile, '[{"method": "GET"}]' );
		$collection	= new RegistrySource();
		$collection->addSource( new JsonFileSource( $this->tempFile ) );
		$collection->addSource( self::createMemory( routes: [new Route( '/a' )] ) );
		self::assertSame( 1, $collection->load( new Registry(), FALSE ) );
	}

	/**
	 *	@param		Route[]		$routes
	 */
	protected static function createMemory( bool $autosave = FALSE, bool $autoload = TRUE, array $routes = [] ): MemorySource
	{
		$source	= new MemorySource( NULL, [
			SourceInterface::OPTION_AUTOLOAD	=> $autoload,
			SourceInterface::OPTION_AUTOSAVE	=> $autosave,
		] );
		$source->routes	= $routes;
		return $source;
	}

	protected function setUp(): void
	{
		$this->tempFile	= sys_get_temp_dir().'/RouterTest_'.uniqid().'.json';
	}

	protected function tearDown(): void
	{
		@unlink( $this->tempFile );
	}
}
