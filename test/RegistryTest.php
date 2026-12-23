<?php
declare(strict_types=1);

namespace CeusMedia\RouterTest;

use CeusMedia\Router\Registry;
use CeusMedia\Router\Registry\Source\JsonFile as JsonFileSource;
use CeusMedia\Router\Registry\Source\JsonFolder as JsonFolderSource;
use CeusMedia\Router\Route;
use DomainException;
use PHPUnit\Framework\TestCase;

/**
 *	@coversDefaultClass	\CeusMedia\Router\Registry
 */
class RegistryTest extends TestCase
{
	protected function setUp(): void
	{
	}

	protected function tearDown(): void
	{
	}

	/**
	 *	@covers	::add
	 */
	public function testAdd(): void
	{
		$registry	= new Registry();
		$route		= new Route( '/test', 'GET' );
		self::assertSame( $route->getId(), $registry->add( $route ) );
		self::assertSame( [$route->getId() => $route], $registry->index() );

		self::expectException( DomainException::class );
		$registry->add( new Route( '/test', 'GET' ) );
	}

	/**
	 *	@covers	::add
	 *	@covers	::getByName
	 */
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

	/**
	 *	@covers	::index
	 */
	public function testIndex(): void
	{
		$registry	= new Registry();
		$routeA		= new Route( '/test/a', 'GET' );
		$routeB		= new Route( '/test/b', 'POST' );
		$registry->add( $routeA );
		$registry->add( $routeB );

		self::assertSame( [
			$routeA->getId() => $routeA,
			$routeB->getId() => $routeB,
		], $registry->index() );
	}

	/**
	 *	@covers	::indexByController
	 */
	public function testIndexByController(): void
	{
		$registry	= new Registry();
		$routeTest	= new Route( 'test', 'CLI', Route::MODE_EVENT );
		$routeTest->setController( 'test' );
		$routeOther	= new Route( 'other', 'CLI', Route::MODE_EVENT );
		$routeOther->setController( 'other' );
		$registry->add( $routeTest );
		$registry->add( $routeOther );

		self::assertSame( [$routeTest->getId() => $routeTest], $registry->indexByController( 'test' ) );
		self::assertSame( [], $registry->indexByController( 'missing' ) );
	}

	/**
	 *	@covers	::addSource
	 */
	public function testAddSourceFromJsonFile(): void
	{
		$registry	= new Registry();
		$source		= new JsonFileSource( __DIR__.'/JsonFileTest.routes.json' );

		self::assertSame( $registry, $registry->addSource( $source ) );
		self::assertCount( 4, $registry->index() );
	}

	/**
	 *	@covers	::remove
	 */
	public function testRemove(): void
	{
		$registry	= new Registry();
		$route		= new Route( '/test', 'GET' );
		$registry->add( $route );

		self::assertTrue( $registry->remove( $route->getId() ) );
		self::assertSame( [], $registry->index() );
		self::assertFalse( $registry->remove( $route->getId(), FALSE ) );

		self::expectException( DomainException::class );
		$registry->remove( $route->getId() );
	}

	/**
	 *	@covers	::addSource
	 */
	public function testAddSourceFromJsonFolder(): void
	{
		$tempFolder	= sys_get_temp_dir().'/RouterTest'.bin2hex( random_bytes( 8 ) );
		self::assertTrue( mkdir( $tempFolder ) );
		try{
			self::assertTrue( copy( __DIR__.'/JsonFileTest.routes.json', $tempFolder.'/routes.json' ) );
			$registry	= new Registry();
			$source		= new JsonFolderSource( $tempFolder );
			$registry->addSource( $source );

			self::assertCount( 4, $registry->index() );
		}
		finally{
			@unlink( $tempFolder.'/routes.json' );
			@rmdir( $tempFolder );
		}
	}
}
