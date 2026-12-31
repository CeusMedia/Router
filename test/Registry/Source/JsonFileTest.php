<?php
declare(strict_types=1);

namespace CeusMedia\RouterTest\Registry\Source;

use PHPUnit\Framework\TestCase;
use CeusMedia\Router\Registry;
use CeusMedia\Router\Registry\Source\JsonFile as JsonFileSource;
use CeusMedia\Router\Route;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(\CeusMedia\Router\Registry\Source\JsonFile::class)]
class JsonFileTest extends TestCase
{
	protected string $jsonFile;

	protected function setUp(): void
	{
		$this->jsonFile	= __DIR__.'/../../JsonFileTest.routes.json';
	}

	protected function tearDown(): void
	{
	}

	public function testLoad(): void
	{
		$registry	= new Registry();
		$instance	= new JsonFileSource( 'invalidFileName' );
		self::assertEquals( -1, $instance->load( $registry ) );

		$instance	= new JsonFileSource( $this->jsonFile );
		self::assertEquals( 4, $instance->load( $registry ) );
	}

	public function testLoadRolesAndMeta(): void
	{
		$registry	= new Registry();
		$instance	= new JsonFileSource( __DIR__.'/../../JsonFileTest.meta.routes.json' );
		self::assertEquals( 3, $instance->load( $registry ) );

		$routes	= [];
		foreach( $registry->index() as $route )
			$routes[$route->getPattern()]	= $route;

		$login	= $routes['/auth/login'];
		self::assertTrue( $login->getMeta( 'public' ) );
		self::assertSame( 'auth', $login->getMeta( 'rateLimit' ) );
		self::assertSame( ['perMinute' => 10], $login->getMeta( 'limits' ), 'nested objects become arrays' );
		self::assertSame( [
			'origins' => ['https://app.example.test'],
			'methods' => ['GET', 'POST'],
		], $login->getMeta( 'cors' ), 'CORS metadata is loaded without interpretation' );
		self::assertSame( [], $login->getRoles() );

		self::assertSame( ['setup', 'full'], $routes['/account']->getRoles(), 'roles as list' );
		self::assertSame( 'account.show', $routes['/account']->getName() );
		self::assertSame( [], $routes['/account']->getMeta() );
		self::assertSame( ['admin', 'full'], $routes['/admin']->getRoles(), 'roles as comma separated string' );
	}

	/**
	 *	Regression: integer mode or priority raised a TypeError, priority keys had to be lower case,
	 *	and the target of forward routes was not loaded.
	 */
	public function testLoadModeAndPriorityOfDifferentTypesAndTarget(): void
	{
		$registry	= new Registry();
		$instance	= new JsonFileSource( __DIR__.'/../../JsonFileTest.types.routes.json' );
		self::assertEquals( 4, $instance->load( $registry ) );

		$routes	= [];
		foreach( $registry->index() as $route )
			$routes[$route->getPattern()]	= $route;

		self::assertSame( Route::MODE_CONTROLLER, $routes['/int']->getMode() );
		self::assertSame( Route::PRIORITY_EARLIER, $routes['/int']->getPriority() );
		self::assertSame( Route::MODE_EVENT, $routes['/numeric']->getMode() );
		self::assertSame( Route::PRIORITY_LATER, $routes['/numeric']->getPriority() );
		self::assertSame( Route::PRIORITY_LATEST, $routes['/key']->getPriority() );
		self::assertSame( Route::MODE_FORWARD, $routes['/old']->getMode() );
		self::assertSame( '/new', $routes['/old']->getTarget() );
	}

	public function testLoadExceptionOnInvalidRouteSet(): void
	{
		$tempFile	= (string) tempnam( sys_get_temp_dir(), 'RouterTest' );
		try{
			file_put_contents( $tempFile, '["/not/an/object"]' );
			self::expectException( \UnexpectedValueException::class );
			new JsonFileSource( $tempFile )->load( new Registry() );
		}
		finally{
			@unlink( $tempFile );
		}
	}

	public function testLoadExceptionOnPatternNotString(): void
	{
		$tempFile	= (string) tempnam( sys_get_temp_dir(), 'RouterTest' );
		try{
			file_put_contents( $tempFile, '[{"pattern": 1}]' );
			self::expectException( \OutOfRangeException::class );
			new JsonFileSource( $tempFile )->load( new Registry() );
		}
		finally{
			@unlink( $tempFile );
		}
	}

	/**
	 *	Regression: saving dropped the target of forward routes.
	 */
	public function testSaveTarget(): void
	{
		$tempFile	= (string) tempnam( sys_get_temp_dir(), 'RouterTest' );
		try{
			$registry	= new Registry();
			$registry->add( new Route( '/old', 'GET', Route::MODE_FORWARD )->setTarget( '/new' ) );
			$registry->add( new Route( '/plain', 'GET' ) );
			new JsonFileSource( $tempFile )->save( $registry );

			$data	= json_decode( (string) file_get_contents( $tempFile ), TRUE );
			self::assertIsArray( $data );
			self::assertIsArray( $data[0] );
			self::assertIsArray( $data[1] );
			self::assertSame( '/new', $data[0]['target'] ?? NULL );
			self::assertArrayNotHasKey( 'target', $data[1], 'empty target is not written' );

			$reloaded	= new Registry();
			new JsonFileSource( $tempFile )->load( $reloaded );
			self::assertEquals( $registry->index(), $reloaded->index() );
		}
		finally{
			@unlink( $tempFile );
		}
	}

	/**
	 *	Regression: saving dropped roles and meta and wrote mode "unknown".
	 */
	public function testSave(): void
	{
		$tempFile	= (string) tempnam( sys_get_temp_dir(), 'RouterTest' );
		try{
			$registry	= new Registry();
			new JsonFileSource( __DIR__.'/../../JsonFileTest.meta.routes.json' )->load( $registry );
			$route	= new Route( '/users/:id', 'GET' )
				->setDefaults( ['id' => 42] )
				->setConstraints( ['id' => '\\d+'] );
			$registry->add( $route );
			self::assertGreaterThan( 0, new JsonFileSource( $tempFile )->save( $registry ) );

			$data	= json_decode( (string) file_get_contents( $tempFile ), TRUE );
			self::assertIsArray( $data );
			foreach( $data as $item ){
				self::assertIsArray( $item );
				self::assertArrayNotHasKey( 'mode', $item, 'unknown mode is not written' );
			}

			$reloaded	= new Registry();
			self::assertEquals( 4, new JsonFileSource( $tempFile )->load( $reloaded ) );
			self::assertEquals( $registry->index(), $reloaded->index() );
			$reloadedRoute	= array_values( array_filter(
				$reloaded->index(),
				static fn( Route $route ): bool => '/users/:id' === $route->getPattern()
			) )[0] ?? NULL;
			self::assertInstanceOf( Route::class, $reloadedRoute );
			self::assertSame( ['id' => 42], $reloadedRoute->getDefaults() );
			self::assertSame( ['id' => '\\d+'], $reloadedRoute->getConstraints() );
		}
		finally{
			@unlink( $tempFile );
		}
	}
}
