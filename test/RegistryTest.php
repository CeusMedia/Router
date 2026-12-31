<?php
declare(strict_types=1);

namespace CeusMedia\RouterTest;

use CeusMedia\Router\Route;
use PHPUnit\Framework\TestCase;
use CeusMedia\Router\Registry;
use CeusMedia\Router\Registry\Source\JsonFile as JsonFileSource;
use CeusMedia\Router\Registry\Source\JsonFolder as JsonFolderSource;
use CeusMedia\Router\Registry\Source\Memory as MemorySource;
use CeusMedia\Router\Registry\Source\SourceInterface;
use DomainException;
use LogicException;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(\CeusMedia\Router\Registry::class)]
class RegistryTest extends TestCase
{
	protected function setUp(): void
	{
	}

	protected function tearDown(): void
	{
	}

	/**
	 *	Regression: each added source was loaded, so a cache and its origin delivered the same routes twice.
	 */
	public function testAddSourceLoadsCascade(): void
	{
		$cache	= new MemorySource( NULL, [SourceInterface::OPTION_AUTOSAVE => TRUE] );
		$origin	= new MemorySource();
		$origin->routes	= [new Route( '/a' ), new Route( '/b' )];

		$registry	= new Registry();
		$registry->addSource( $cache );
		self::assertSame( [], $registry->index(), 'empty cache delivers nothing' );
		$registry->addSource( $origin );
		self::assertCount( 2, $registry->index() );
		self::assertCount( 2, $cache->routes, 'cache is filled from origin' );

		//  next run: cache is used, origin is not loaded again
		$registry	= new Registry();
		$registry->addSource( $cache );
		$registry->addSource( $origin );
		self::assertCount( 2, $registry->index() );
	}

	/**
	 *	Having routes loaded, added sources are not loaded, but saved to (autosave).
	 */
	public function testAddSourceAfterLoaded(): void
	{
		$first	= new MemorySource();
		$first->routes	= [new Route( '/a' )];
		$second	= new MemorySource( NULL, [SourceInterface::OPTION_AUTOSAVE => TRUE] );
		$second->routes	= [new Route( '/x' )];

		$registry	= new Registry();
		$registry->addSource( $first );
		$registry->addSource( $second );
		self::assertSame( ['/a'], array_map( static fn( Route $route ): string => $route->getPattern(), array_values( $registry->index() ) ) );
		self::assertCount( 1, $second->routes, 'not saved on adding source' );

		$registry->add( new Route( '/b' ) );
		self::assertCount( 2, $second->routes, 'saved on adding route' );
	}

	public function testBatchSavesOnce(): void
	{
		[$registry, $source]	= self::createRegistryWithCountingSource();
		$registry->batch( static function( Registry $registry ): void {
			self::assertTrue( $registry->isInBatch() );
			$registry->add( new Route( '/a' ) );
			$registry->add( new Route( '/b' ) );
			$registry->remove( new Route( '/a' )->getId() );
			$registry->add( new Route( '/c' ) );
		} );
		self::assertFalse( $registry->isInBatch() );
		self::assertSame( 1, $source->saves );
		self::assertSame( ['/b', '/c'], self::getPatterns( $source->routes ) );

		$registry->add( new Route( '/d' ) );
		self::assertSame( 2, $source->saves, 'saves on each change after batch' );
	}

	public function testNestedBatchSavesAtEndOfOutermostBatch(): void
	{
		[$registry, $source]	= self::createRegistryWithCountingSource();
		$registry->beginBatch();
		$registry->add( new Route( '/a' ) );
		$registry->beginBatch();
		$registry->add( new Route( '/b' ) );
		self::assertFalse( $registry->endBatch() );
		self::assertTrue( $registry->isInBatch() );
		self::assertSame( 0, $source->saves );
		self::assertTrue( $registry->endBatch() );
		self::assertSame( 1, $source->saves );
	}

	public function testBatchWithoutChangesDoesNotSave(): void
	{
		[$registry, $source]	= self::createRegistryWithCountingSource();
		$registry->batch( static function( Registry $registry ): void {
			$registry->remove( 'unknown', FALSE );
		} );
		self::assertSame( 0, $source->saves );
	}

	/**
	 *	Changes made before an exception within a batch are saved, so sources stay in sync with registry.
	 */
	public function testBatchSavesOnException(): void
	{
		[$registry, $source]	= self::createRegistryWithCountingSource();
		try{
			$registry->batch( static function( Registry $registry ): void {
				$registry->add( new Route( '/a' ) );
				$registry->add( new Route( '/a' ) );
			} );
			self::fail( 'Exception expected' );
		}
		catch( DomainException ){
		}
		self::assertFalse( $registry->isInBatch() );
		self::assertSame( 1, $source->saves );
		self::assertSame( ['/a'], self::getPatterns( $source->routes ) );
	}

	/**
	 *	On failing save, routes stay marked as changed and are saved on end of next batch.
	 */
	public function testFailedSaveIsRetried(): void
	{
		[$registry, $source]	= self::createRegistryWithCountingSource();
		$source->failNextSave	= TRUE;
		try{
			$registry->add( new Route( '/a' ) );
			self::fail( 'Exception expected' );
		}
		catch( RuntimeException ){
		}
		self::assertSame( [], $source->routes );

		$registry->beginBatch();
		self::assertTrue( $registry->endBatch(), 'pending changes are saved' );
		self::assertSame( ['/a'], self::getPatterns( $source->routes ) );
	}

	public function testEndBatchExceptionIfNotInBatch(): void
	{
		self::expectException( LogicException::class );
		new Registry()->endBatch();
	}

	/**
	 *	Routes added in batch before adding a source are saved at end of batch.
	 */
	public function testBatchKeepsChangesOnAddingSource(): void
	{
		$source	= self::createCountingSource();
		$registry	= new Registry();
		$registry->batch( static function( Registry $registry ) use ( $source ): void {
			$registry->add( new Route( '/a' ) );
			$registry->addSource( $source );
		} );
		self::assertSame( 1, $source->saves );
		self::assertSame( ['/a'], self::getPatterns( $source->routes ) );
	}

	/**
	 *	Regression: listing routes by controller on a registry without sources threw an exception.
	 */
	public function testIndexByControllerWithoutSources(): void
	{
		self::assertSame( [], new Registry()->indexByController( 'Test' ) );
	}

	public function testAdd(): void
	{
		[$registry, $source]	= self::createRegistryWithCountingSource();
		$route		= new Route( '/a', 'GET' );
		$routeId	= $registry->add( $route );

		self::assertSame( $route->getId(), $routeId );
		self::assertSame( [$routeId => $route], $registry->index() );
		self::assertSame( 1, $source->saves, 'saved to source having autosave' );
	}

	public function testAddExceptionOnDuplicate(): void
	{
		$registry	= new Registry();
		$registry->add( new Route( '/a', 'GET' ) );
		self::expectException( DomainException::class );
		$registry->add( new Route( '/a', 'GET' ) );
	}

	public function testGetByName(): void
	{
		$registry	= new Registry();
		$route		= ( new Route( '/users/:id', 'GET' ) )->setName( 'user.show' );
		$registry->add( $route );

		self::assertSame( $route, $registry->getByName( 'user.show' ) );
		self::assertNull( $registry->getByName( 'missing' ) );

		self::expectException( DomainException::class );
		$registry->add( ( new Route( '/users/:id', 'POST' ) )->setName( 'user.show' ) );
	}

	public function testIndex(): void
	{
		$registry	= new Registry();
		self::assertSame( [], $registry->index() );

		$routeA	= new Route( '/a', 'GET' );
		$routeB	= new Route( '/a', 'POST' );
		$registry->add( $routeA );
		$registry->add( $routeB );
		self::assertSame( [$routeA->getId() => $routeA, $routeB->getId() => $routeB], $registry->index() );
	}

	public function testIndexByController(): void
	{
		$routeA1	= new Route( '/a/1', 'GET' )->setController( 'Controller_A' );
		$routeA2	= new Route( '/a/2', 'GET' )->setController( 'Controller_A' );
		$routeB		= new Route( '/b', 'GET' )->setController( 'Controller_B' );
		$registry	= new Registry();
		foreach( [$routeA1, $routeB, $routeA2] as $route )
			$registry->add( $route );

		self::assertSame( [$routeA1->getId() => $routeA1, $routeA2->getId() => $routeA2], $registry->indexByController( 'Controller_A' ) );
		self::assertSame( [$routeB->getId() => $routeB], $registry->indexByController( 'Controller_B' ) );
		self::assertSame( [], $registry->indexByController( 'Controller_C' ) );
	}

	public function testAddSourceWithJsonFile(): void
	{
		$registry	= new Registry();
		$registry->addSource( new JsonFileSource( __DIR__.'/JsonFileTest.routes.json' ) );
		self::assertCount( 4, $registry->index() );
	}

	public function testRemove(): void
	{
		[$registry, $source]	= self::createRegistryWithCountingSource();
		$routeId	= $registry->add( new Route( '/a', 'GET' ) );
		$registry->add( new Route( '/b', 'GET' ) );

		self::assertTrue( $registry->remove( $routeId ) );
		self::assertSame( ['/b'], self::getPatterns( $registry->index() ) );
		self::assertSame( ['/b'], self::getPatterns( $source->routes ), 'saved to source having autosave' );
		self::assertFalse( $registry->remove( $routeId, FALSE ), 'not existing anymore' );
	}

	public function testRemoveExceptionOnUnknownRoute(): void
	{
		self::expectException( DomainException::class );
		new Registry()->remove( 'unknown' );
	}

	/**
	 *	Routes of a folder are collected in a JSON file (autosave) before, which is loaded on next run.
	 */
	public function testCollectRoutesOfFolderInJsonFile(): void
	{
		$folder	= sys_get_temp_dir().'/RegistryTest_'.uniqid();
		$file	= $folder.'.collected.json';
		mkdir( $folder );
		try{
			file_put_contents( $folder.'/a.json', '[{"pattern": "/a", "method": "GET"}]' );
			file_put_contents( $folder.'/b.json', '[{"pattern": "/b", "method": "GET"}, {"pattern": "c", "method": "CLI"}]' );

			$registry	= new Registry();
			$registry->addSource( new JsonFileSource( $file, [SourceInterface::OPTION_AUTOSAVE => TRUE] ) );
			$registry->addSource( new JsonFolderSource( $folder ) );
			self::assertCount( 3, $registry->index() );
			self::assertFileExists( $file );

			//  next run: collected file is loaded, changes in folder are not noticed
			unlink( $folder.'/a.json' );
			$reloaded	= new Registry();
			$reloaded->addSource( new JsonFileSource( $file ) );
			$reloaded->addSource( new JsonFolderSource( $folder ) );
			self::assertEquals( $registry->index(), $reloaded->index() );
		}
		finally{
			@unlink( $file );
			foreach( (array) glob( $folder.'/*.json' ) as $leftFile )
				@unlink( (string) $leftFile );
			@rmdir( $folder );
		}
	}

	/**
	 *	@return		array{Registry,CountingMemorySource}
	 */
	protected static function createRegistryWithCountingSource(): array
	{
		$source		= self::createCountingSource();
		$registry	= new Registry();
		$registry->addSource( $source );
		return [$registry, $source];
	}

	protected static function createCountingSource(): CountingMemorySource
	{
		return new CountingMemorySource( NULL, [SourceInterface::OPTION_AUTOSAVE => TRUE] );
	}

	/**
	 *	@param		Route[]		$routes
	 *	@return		string[]
	 */
	protected static function getPatterns( array $routes ): array
	{
		return array_values( array_map( static fn( Route $route ): string => $route->getPattern(), $routes ) );
	}
}

/**
 *	Memory source counting save calls.
 */
class CountingMemorySource extends MemorySource
{
	public int $saves	= 0;

	public bool $failNextSave	= FALSE;

	public function save( Registry $registry ): int
	{
		if( $this->failNextSave ){
			$this->failNextSave	= FALSE;
			throw new RuntimeException( 'Saving failed' );
		}
		$this->saves++;
		return parent::save( $registry );
	}
}
