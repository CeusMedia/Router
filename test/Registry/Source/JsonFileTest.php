<?php
declare(strict_types=1);

namespace CeusMedia\RouterTest\Registry\Source;

use PHPUnit\Framework\TestCase;
use CeusMedia\Router\Registry;
use CeusMedia\Router\Registry\Source\JsonFile as JsonFileSource;
use CeusMedia\Router\Route;

/**
 *	@coversDefaultClass	\CeusMedia\Router\Registry\Source\JsonFile
 */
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
	 *	Regression: saving dropped roles and meta and wrote mode "unknown".
	 */
	public function testSave(): void
	{
		$tempFile	= (string) tempnam( sys_get_temp_dir(), 'RouterTest' );
		try{
			$registry	= new Registry();
			( new JsonFileSource( __DIR__.'/../../JsonFileTest.meta.routes.json' ) )->load( $registry );
			$route	= ( new Route( '/users/:id', 'GET' ) )
				->setDefaults( ['id' => 42] )
				->setConstraints( ['id' => '\\d+'] );
			$registry->add( $route );
			self::assertGreaterThan( 0, ( new JsonFileSource( $tempFile ) )->save( $registry ) );

			$data	= json_decode( (string) file_get_contents( $tempFile ), TRUE );
			self::assertIsArray( $data );
			foreach( $data as $item ){
				self::assertIsArray( $item );
				self::assertArrayNotHasKey( 'mode', $item, 'unknown mode is not written' );
			}

			$reloaded	= new Registry();
			self::assertEquals( 4, ( new JsonFileSource( $tempFile ) )->load( $reloaded ) );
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
