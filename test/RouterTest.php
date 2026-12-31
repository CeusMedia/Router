<?php
declare(strict_types=1);

namespace CeusMedia\RouterTest;

use CeusMedia\Router\Route;
use PHPUnit\Framework\TestCase;
use CeusMedia\Router\Log;
use CeusMedia\Router\Registry;
use CeusMedia\Router\Router;
use CeusMedia\Router\ResolverException;
use CeusMedia\Router\Registry\Source\JsonFile as JsonFileRegistry;
use CeusMedia\Router\Registry\Source\SourceInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use InvalidArgumentException;
use OutOfRangeException;

#[CoversClass(\CeusMedia\Router\Router::class)]
#[CoversClass(\CeusMedia\Router\Resolver::class)]
class RouterTest extends TestCase
{
	protected function setUp(): void
	{
	}

	protected function tearUp(): void
	{
	}

	/**
	 * @throws ResolverException
	 */
	public function testResolve(): void
	{
		$jsonFile	= __DIR__.'/JsonFileTest.routes.json';
		$router	= new Router();
		$router->getRegistry()->addSource( new JsonFileRegistry( $jsonFile ) );
		$routes	= $router->getRoutes();

		Log::$level	= Log::LEVEL_ALL;
		Log::$file	= 'router.log';

		//  this CLI test fails -> argument matching for CLI is not separately handled
//		$route	= $routes[array_keys( $routes )[0]];
//		$actual	= $router->resolve( 'test a1 b2' );
//		self::assertEquals( $route, $actual );

		$router->setMethod( 'GET' );

		$route	= $routes[array_keys( $routes )[1]];
		$actual	= $router->resolve( '/test' );
		self::assertEquals( $route, $actual );

		$route	= $routes[array_keys( $routes )[2]];
		$route->setArguments( ['a' => 'a1'] );
		$actual	= $router->resolve( '/test/a1' );
		self::assertEquals( $route, $actual );

		$route	= $routes[array_keys( $routes )[3]];
		$route->setArguments( ['a' => 'a1', 'b' => 'b2'] );
		$actual	= $router->resolve( '/test/a1/b2' );
		self::assertEquals( $route, $actual );

		$actual	= $router->resolve( '/test/a1/b2/c3', FALSE );
		self::assertEquals( NULL, $actual );
	}

	public function testResolveException(): void
	{
		self::expectException( ResolverException::class );
		$jsonFile	= __DIR__.'/JsonFileTest.routes.json';
		$router	= new Router();
		$router->getRegistry()->addSource( new JsonFileRegistry( $jsonFile ) );

		Log::$level	= Log::LEVEL_ALL;
		Log::$file	= 'router.log';

		//  this CLI test fails -> argument matching for CLI is not separately handled
//		$route	= $routes[array_keys( $routes )[0]];
//		$actual	= $router->resolve( 'test a1 b2 c3' );
//		self::assertEquals( $route, $actual );

		$router->setMethod( 'GET' );
		$router->resolve( '/test/a1/b2/c3' );
	}

	public function testAddRoutes(): void
	{
		$tempFile	= sys_get_temp_dir().'/RouterTest_'.uniqid().'.json';
		try{
			$source	= new JsonFileRegistry( $tempFile, [SourceInterface::OPTION_AUTOSAVE => TRUE] );
			$router	= new Router();
			$router->getRegistry()->addSource( $source );
			$router->addRoutes( [new Route( '/a', 'GET' ), new Route( '/b', 'GET' )] );
			self::assertCount( 2, $router->getRoutes() );

			$reloaded	= new Router();
			$reloaded->getRegistry()->addSource( new JsonFileRegistry( $tempFile ) );
			self::assertEquals( $router->getRoutes(), $reloaded->getRoutes() );
		}
		finally{
			@unlink( $tempFile );
		}
	}

	/**
	 *	Regression: the collected routes file got routes of the folder, too,
	 *	so the next run loaded them twice and failed on duplicate routes.
	 */
	#[IgnoreDeprecations]
	public function testLoadRoutesFromJsonFileWithFolder(): void
	{
		$this->expectLoadRoutesFromJsonFileDeprecation();
		$folder		= sys_get_temp_dir().'/RouterTest_'.uniqid();
		$file		= $folder.'.collected.json';
		mkdir( $folder );
		try{
			file_put_contents( $folder.'/a.json', '[{"pattern": "/a", "method": "GET"}]' );
			file_put_contents( $folder.'/b.json', '[{"pattern": "/b", "method": "GET"}]' );

			$router	= new Router();
			$router->loadRoutesFromJsonFile( $file, $folder );
			self::assertCount( 2, $router->getRoutes() );
			self::assertFileExists( $file, 'routes of folder are collected in file' );
			$router->addRoute( new Route( '/c', 'GET' ) );

			$reloaded	= new Router();
			$reloaded->loadRoutesFromJsonFile( $file, $folder );
			self::assertEquals( $router->getRoutes(), $reloaded->getRoutes() );
		}
		finally{
			@unlink( $file );
			@unlink( $folder.'/a.json' );
			@unlink( $folder.'/b.json' );
			@rmdir( $folder );
		}
	}

	/**
	 *	Regression: loading routes rewrote the JSON file (autosave on every added route),
	 *	losing roles and meta.
	 */
	#[IgnoreDeprecations]
	public function testLoadRoutesFromJsonFile(): void
	{
		$this->expectLoadRoutesFromJsonFileDeprecation();
		$tempFile	= (string) tempnam( sys_get_temp_dir(), 'RouterTest' );
		try{
			copy( __DIR__.'/JsonFileTest.meta.routes.json', $tempFile );
			$original	= file_get_contents( $tempFile );

			$router	= new Router();
			$router->loadRoutesFromJsonFile( $tempFile );
			self::assertCount( 3, $router->getRoutes() );
			self::assertSame( $original, file_get_contents( $tempFile ), 'File must not be rewritten on load' );

			//  autosave on adding a route keeps roles and meta of loaded routes
			$router->addRoute( new Route( '/new', 'GET' ) );
			$reloaded	= new Router();
			$reloaded->loadRoutesFromJsonFile( $tempFile );
			self::assertEquals( $router->getRoutes(), $reloaded->getRoutes() );

			$routes	= [];
			foreach( $reloaded->getRoutes() as $route )
				$routes[$route->getPattern()]	= $route;
			self::assertSame( 'auth', $routes['/auth/login']->getMeta( 'rateLimit' ) );
			self::assertSame( ['perMinute' => 10], $routes['/auth/login']->getMeta( 'limits' ) );
			self::assertSame( ['setup', 'full'], $routes['/account']->getRoles() );
		}
		finally{
			@unlink( $tempFile );
		}
	}

	public function testCreate(): void
	{
		$instance	= Router::create();
		self::assertEquals( Router::class, get_class( $instance ) );
		self::assertEquals( Registry::class, get_class( $instance->getRegistry() ) );
	}

	public function testAddRoute(): void
	{
		$route		= new Route( '/test', 'head' );
		$instance	= Router::create();
		$instance->addRoute( $route );
		self::assertEquals( [$route], array_values( $instance->getRoutes() ) );
	}

	public function testGenerate(): void
	{
		$router	= new Router();
		$router->addRoute( ( new Route( '/users/:id', 'GET' ) )->setName( 'user.show' ) );
		$router->addRoute( ( new Route( '/users/(:id)', 'GET' ) )->setName( 'user.optional' ) );
		$router->addRoute( ( new Route( '/about', 'GET' ) )->setName( 'about' ) );

		self::assertSame( '/users/42', $router->generate( 'user.show', ['id' => 42] ) );
		self::assertSame( '/users/a%20b%2Fc', $router->generate( 'user.show', ['id' => 'a b/c'] ) );
		self::assertSame( '/users', $router->generate( 'user.optional' ) );
		self::assertSame( '/users/42', $router->generate( 'user.optional', ['id' => 42] ) );
		self::assertSame( '/about', $router->generate( 'about' ) );
	}

	public function testGenerateWithDefaultsConstraintsAndCatchAll(): void
	{
		$router	= new Router();
		$router->addRoute( ( new Route( '/articles/:page', 'GET' ) )
			->setName( 'article.list' )
			->setDefaults( ['page' => 1] )
		);
		$router->addRoute( ( new Route( '/users/:id', 'GET' ) )
			->setName( 'user.show' )
			->setConstraints( ['id' => '\\d+'] )
		);
		$router->addRoute( ( new Route( '/files/:path*', 'GET' ) )
			->setName( 'file.show' )
		);

		self::assertSame( '/articles', $router->generate( 'article.list' ) );
		self::assertSame( '/articles/2', $router->generate( 'article.list', ['page' => 2] ) );
		self::assertSame( '/users/42', $router->generate( 'user.show', ['id' => 42] ) );
		self::assertSame( '/files/2025/06/a%20b.txt', $router->generate( 'file.show', ['path' => '2025/06/a b.txt'] ) );

		$this->expectException( InvalidArgumentException::class );
		$router->generate( 'user.show', ['id' => 'abc'] );
	}

	public function testGenerateRejectsInvalidParameters(): void
	{
		$router	= new Router();
		$router->addRoute( ( new Route( '/users/:id', 'GET' ) )->setName( 'user.show' ) );

		try{
			$router->generate( 'missing' );
			self::fail( 'Unknown route names must be rejected' );
		}
		catch( OutOfRangeException ){
		}

		try{
			$router->generate( 'user.show' );
			self::fail( 'Missing required parameters must be rejected' );
		}
		catch( InvalidArgumentException ){
		}

		$this->expectException( InvalidArgumentException::class );
		$router->generate( 'user.show', ['id' => 42, 'extra' => 'value'] );
	}

	protected function expectLoadRoutesFromJsonFileDeprecation(): void
	{
		$this->expectUserDeprecationMessageMatches( '/loadRoutesFromJsonFile\(\) is deprecated/' );
	}
}
