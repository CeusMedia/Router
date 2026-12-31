<?php /** @noinspection PhpRedundantOptionalArgumentInspection */
declare(strict_types=1);

namespace CeusMedia\RouterTest;

use CeusMedia\Router\ResolverException;
use CeusMedia\Router\Route;
use CeusMedia\Router\Route\PatternPart;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use CeusMedia\Router\Registry;
use CeusMedia\Router\Route\Factory as RouteFactory;
use CeusMedia\Router\Resolver;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(\CeusMedia\Router\Resolver::class)]
class ResolverTest extends TestCase
{
	protected RouteFactory $factoryCli;
	protected RouteFactory $factoryWeb;
	protected Registry $registry;
	protected Resolver $resolver;

	public function test_hasRouteForPath(): void
	{
		$this->registry->add( new Route( 'test :a (:b)', 'CLI' ) );
		$this->registry->add( new Route( '/test/:a/(:b)', 'GET' ) );

		self::assertFalse( $this->resolver->hasRouteForPath( 'test', 'CLI' ) );
		self::assertTrue( $this->resolver->hasRouteForPath( 'test a1', 'CLI' ) );
		self::assertTrue( $this->resolver->hasRouteForPath( 'test a1 b1', 'CLI' ) );

		self::assertFalse( $this->resolver->hasRouteForPath( 'test', 'GET' ) );
		self::assertTrue( $this->resolver->hasRouteForPath( 'test/a1', 'GET' ) );
		self::assertTrue( $this->resolver->hasRouteForPath( 'test/a1/b1', 'GET' ) );
	}

	public function test_resolve_exceptionCli(): void
	{
		self::expectException( ResolverException::class );
		$this->registry->add( new Route( 'test :a (:b)', 'CLI' ) );
		$this->resolver->resolve( 'test', 'CLI' );
	}

	public function test_resolve_exceptionWeb(): void
	{
		self::expectException( ResolverException::class );
		$this->registry->add( new Route( '/test/:a/(:b)', 'GET' ) );
		$this->resolver->resolve( 'test', 'GET' );
	}

	public function test_resolve(): void
	{
		$this->registry->add( new Route( 'test :a (:b)', 'CLI' ) );
		$this->registry->add( new Route( '/test/:a/(:b)', 'GET' ) );

		/** @noinspection PhpUnhandledExceptionInspection */
		$route	= $this->resolver->resolve( 'test', 'CLI', FALSE );
		self::assertIsNotObject( $route, 'Route was resolvable' );

		/** @noinspection PhpUnhandledExceptionInspection */
		$route	= $this->resolver->resolve( 'test a1', 'CLI', FALSE );
		self::assertIsObject( $route, 'Route not resolved' );
		self::assertEquals( ['a' => 'a1', 'b' => NULL], $route->getArguments() );

		/** @noinspection PhpUnhandledExceptionInspection */
		$route	= $this->resolver->resolve( 'test a1 b1', 'CLI', FALSE );
		self::assertIsObject( $route );
		self::assertEquals( ['a' => 'a1', 'b' => 'b1'], $route->getArguments() );


		/** @noinspection PhpUnhandledExceptionInspection */
		$route	= $this->resolver->resolve( '/test', 'GET', FALSE );
		self::assertIsNotObject( $route, 'Route was resolvable' );

		/** @noinspection PhpUnhandledExceptionInspection */
		$route	= $this->resolver->resolve( '/test/a1', 'GET', FALSE );
		self::assertIsObject( $route, 'Route not resolved' );
		self::assertEquals( ['a' => 'a1', 'b' => NULL], $route->getArguments() );

		/** @noinspection PhpUnhandledExceptionInspection */
		$route	= $this->resolver->resolve( '/test/a1/b1', 'GET', FALSE );
		self::assertIsObject( $route, 'Route not resolved' );
		self::assertEquals( ['a' => 'a1', 'b' => 'b1'], $route->getArguments() );
	}

	/**
	 *	@covers	::resolve
	 */
	public function test_resolve_headMethod(): void
	{
		$route	= new Route( '/head', 'HEAD' );
		$this->registry->add( $route );

		$resolvedRoute	= $this->resolver->resolve( '/head', 'HEAD', FALSE );
		self::assertInstanceOf( Route::class, $resolvedRoute );
		self::assertSame( $route->getId(), $resolvedRoute->getId() );
		self::assertSame( 'HEAD', $resolvedRoute->getMethod() );
		self::assertNull( $this->resolver->resolve( '/head', 'GET', FALSE ) );
	}

	/**
	 *	@covers	::resolve
	 */
	public function test_resolve_optionsMethod(): void
	{
		$route	= new Route( '/options', 'OPTIONS' );
		$this->registry->add( $route );

		$resolvedRoute	= $this->resolver->resolve( '/options', 'OPTIONS', FALSE );
		self::assertInstanceOf( Route::class, $resolvedRoute );
		self::assertSame( $route->getId(), $resolvedRoute->getId() );
		self::assertSame( 'OPTIONS', $resolvedRoute->getMethod() );
		self::assertNull( $this->resolver->resolve( '/options', 'GET', FALSE ) );
	}

	/**
	 *	@covers	::resolve
	 */
	public function test_resolve_preservesRateLimitAndCorsMeta(): void
	{
		$meta	= [
			'rateLimit' => 'auth',
			'limits' => ['perMinute' => 10],
			'cors' => [
				'origins' => ['https://app.example.test'],
				'methods' => ['GET', 'POST'],
			],
		];
		$route	= new Route( '/api', 'GET' );
		$route->setMeta( $meta );
		$this->registry->add( $route );

		$resolvedRoute	= $this->resolver->resolve( '/api', 'GET', FALSE );
		self::assertInstanceOf( Route::class, $resolvedRoute );
		self::assertNotSame( $route, $resolvedRoute );
		self::assertSame( $meta, $resolvedRoute->getMeta() );
	}

	/**
	 *	Regression: static parts were used as regular expression, so a dot matched any character.
	 */
	public function test_resolve_staticPartIsNotRegExp(): void
	{
		$this->registry->add( new Route( '/files/a.json', 'GET' ) );
		$this->registry->add( new Route( 'db.dump', 'CLI' ) );

		self::assertFalse( $this->resolver->hasRouteForPath( '/files/aXjson', 'GET' ) );
		self::assertTrue( $this->resolver->hasRouteForPath( '/files/a.json', 'GET' ) );
		self::assertFalse( $this->resolver->hasRouteForPath( 'dbXdump', 'CLI' ) );
		self::assertTrue( $this->resolver->hasRouteForPath( 'db.dump', 'CLI' ) );
	}

	/**
	 *	Regression: static parts containing regex characters were not resolvable.
	 */
	public function test_resolve_staticPartWithRegExpCharacters(): void
	{
		$this->registry->add( new Route( '/a+b/(:c)', 'GET' ) );
		$this->registry->add( new Route( '/mail/user@example.org', 'GET' ) );

		/** @noinspection PhpUnhandledExceptionInspection */
		$route	= $this->resolver->resolve( '/a+b/c1', 'GET', FALSE );
		self::assertIsObject( $route, 'Route not resolved' );
		self::assertEquals( ['c' => 'c1'], $route->getArguments() );
		self::assertFalse( $this->resolver->hasRouteForPath( '/aab/c1', 'GET' ) );
		self::assertTrue( $this->resolver->hasRouteForPath( '/mail/user@example.org', 'GET' ) );
	}

	/**
	 *	Regression: a mismatch on the last pattern part was not detected.
	 */
	public function test_resolve_mismatchOnLastPart(): void
	{
		$this->registry->add( new Route( '/a/:b/c', 'GET' ) );

		/** @noinspection PhpUnhandledExceptionInspection */
		self::assertNull( $this->resolver->resolve( '/a/c', 'GET', FALSE ) );
		/** @noinspection PhpUnhandledExceptionInspection */
		self::assertNull( $this->resolver->resolve( '/a/b1/d', 'GET', FALSE ) );

		/** @noinspection PhpUnhandledExceptionInspection */
		$route	= $this->resolver->resolve( '/a/b1/c', 'GET', FALSE );
		self::assertIsObject( $route, 'Route not resolved' );
		self::assertEquals( ['b' => 'b1'], $route->getArguments() );
	}

	/**
	 *	Regression: a wildcard route resolved on PATCH threw a DomainException.
	 */
	public function test_resolve_wildcardRouteOnPatch(): void
	{
		$this->registry->add( new Route( '/item/:id', '*' ) );

		/** @noinspection PhpUnhandledExceptionInspection */
		$route	= $this->resolver->resolve( '/item/1', 'PATCH' );
		self::assertIsObject( $route, 'Route not resolved' );
		self::assertSame( 'PATCH', $route->getMethod() );
		self::assertEquals( ['id' => '1'], $route->getArguments() );
		$registered	= array_values( $this->registry->index() );
		self::assertSame( '*', $registered[0]->getMethod(), 'registered route is unchanged' );
	}

	/**
	 *	Regression: a wildcard route resolved on an unsupported method threw a DomainException.
	 */
	public function test_resolve_wildcardRouteOnUnsupportedMethod(): void
	{
		$this->registry->add( new Route( '/item/:id', '*' ) );

		self::assertFalse( $this->resolver->hasRouteForPath( '/item/1', 'TRACE' ) );
		/** @noinspection PhpUnhandledExceptionInspection */
		self::assertNull( $this->resolver->resolve( '/item/1', 'TRACE', FALSE ) );
		self::expectException( ResolverException::class );
		$this->resolver->resolve( '/item/1', 'TRACE' );
	}

	/**
	 *	Cached regular expressions must follow changes of route pattern and method.
	 */
	public function test_resolve_afterPatternChange(): void
	{
		$route	= new Route( '/a/:id', 'GET' );
		$this->registry->add( $route );
		self::assertTrue( $this->resolver->hasRouteForPath( '/a/1', 'GET' ) );

		$route->setPattern( '/b/:id' );
		self::assertFalse( $this->resolver->hasRouteForPath( '/a/1', 'GET' ) );
		self::assertTrue( $this->resolver->hasRouteForPath( '/b/1', 'GET' ) );

		$route->setMethod( 'POST' );
		self::assertFalse( $this->resolver->hasRouteForPath( '/b/1', 'GET' ) );
		self::assertTrue( $this->resolver->hasRouteForPath( '/b/1', 'POST' ) );
	}

	/**
	 *	Argument values are not URL-decoded by resolver.
	 */
	public function test_resolve_argumentsAreNotDecoded(): void
	{
		$this->registry->add( new Route( '/user/:name', 'GET' ) );
		/** @noinspection PhpUnhandledExceptionInspection */
		$route	= $this->resolver->resolve( '/user/a%20b', 'GET' );
		self::assertIsObject( $route );
		self::assertSame( ['name' => 'a%20b'], $route->getArguments() );
	}

	public function test_resolve_endingSlashIsOptional(): void
	{
		$this->registry->add( new Route( '/list/', 'GET' ) );

		self::assertTrue( $this->resolver->hasRouteForPath( '/list/', 'GET' ) );
		self::assertTrue( $this->resolver->hasRouteForPath( '/list', 'GET' ) );
		self::assertFalse( $this->resolver->hasRouteForPath( '/lists', 'GET' ) );
	}

	public function test_resolveConstraintsDefaultsAndCatchAll(): void
	{
		$userRoute	= ( new Route( '/users/:id', 'GET' ) )->setConstraints( ['id' => '\\d+'] );
		$pageRoute	= ( new Route( '/articles/:page', 'GET' ) )->setDefaults( ['page' => 1] );
		$fileRoute	= new Route( '/files/:path*', 'GET' );
		$this->registry->add( $userRoute );
		$this->registry->add( $pageRoute );
		$this->registry->add( $fileRoute );

		self::assertSame( ['id' => '42'], $this->resolver->resolve( '/users/42', 'GET', FALSE )?->getArguments() );
		self::assertNull( $this->resolver->resolve( '/users/abc', 'GET', FALSE ) );
		self::assertSame( ['page' => '1'], $this->resolver->resolve( '/articles', 'GET', FALSE )?->getArguments() );
		self::assertSame( ['page' => '7'], $this->resolver->resolve( '/articles/7', 'GET', FALSE )?->getArguments() );
		self::assertSame( ['path' => '2025/06/report.pdf'], $this->resolver->resolve( '/files/2025/06/report.pdf', 'GET', FALSE )?->getArguments() );
		self::assertSame( ['path' => NULL], $this->resolver->resolve( '/files', 'GET', FALSE )?->getArguments() );
	}

	/**
	 *	Same method and pattern, but a default makes the argument optional, so cached expressions must not be shared.
	 */
	public function test_resolveSamePatternWithAndWithoutDefault(): void
	{
		$mandatory	= new Registry();
		$mandatory->add( new Route( '/cached/:page', 'GET' ) );
		self::assertNull( new Resolver( $mandatory )->resolve( '/cached', 'GET', FALSE ) );

		$optional	= new Registry();
		$optional->add( new Route( '/cached/:page', 'GET' )->setDefaults( ['page' => 1] ) );
		self::assertSame( ['page' => '1'], new Resolver( $optional )->resolve( '/cached', 'GET', FALSE )?->getArguments() );
	}

	public function test_defaultsAreAllowedAtEndOfPatternOnly(): void
	{
		$this->registry->add( new Route( '/a/:b/:c/', 'GET' )->setDefaults( ['b' => 1, 'c' => 2] ) );
		self::assertSame( ['b' => '1', 'c' => '2'], $this->resolver->resolve( '/a', 'GET', FALSE )?->getArguments() );

		$this->registry->add( new Route( '/files/:type/:path*', 'GET' )->setDefaults( ['type' => 'all'] ) );
		self::assertSame( ['type' => 'all', 'path' => NULL], $this->resolver->resolve( '/files', 'GET', FALSE )?->getArguments() );

		foreach( ['/x/:b/c', '/x/:b/:c', '/x/:b/c/'] as $pattern ){
			$count	= count( $this->registry->index() );
			try{
				$this->registry->add( new Route( $pattern, 'GET' )->setDefaults( ['b' => 1] ) );
				self::fail( 'Default within pattern must be rejected: '.$pattern );
			}
			catch( InvalidArgumentException $e ){
				self::assertStringContainsString( 'only allowed at the end', $e->getMessage() );
			}
			self::assertCount( $count, $this->registry->index() );
		}
	}

	public function test_resolveRejectsInvalidPatternDefinitions(): void
	{
		$this->expectException( InvalidArgumentException::class );
		$this->registry->add( new Route( '/files/:path*/download', 'GET' ) );
	}

	public function test_resolveParenthesesInStaticPart(): void
	{
		$this->registry->add( new Route( '/files/(draft)', 'GET' ) );
		self::assertNotNull( $this->resolver->resolve( '/files/(draft)', 'GET', FALSE ) );
	}

	public function test_analyzeRoutesDetectsUnreachableRoute(): void
	{
		$dynamicRoute	= new Route( '/items/:id', 'GET' );
		$staticRoute	= new Route( '/items/new', 'GET' );
		$this->registry->add( $dynamicRoute );
		$this->registry->add( $staticRoute );

		$diagnostics	= Resolver::analyzeRoutes( array_values( $this->registry->index() ) );
		self::assertSame( 'unreachable', $diagnostics[0]['type'] );
		self::assertSame( $staticRoute, $diagnostics[0]['route'] );
		self::assertSame( $dynamicRoute, $diagnostics[0]['conflictsWith'] );
	}

	public function test_analyzeRoutesIgnoresDifferentPathLengths(): void
	{
		$this->registry->add( new Route( '/items', 'GET' ) );
		$this->registry->add( new Route( '/items/:id', 'GET' ) );

		self::assertSame( [], Resolver::analyzeRoutes( array_values( $this->registry->index() ) ) );
	}

	public function test_analyzeRoutesDetectsAmbiguousRoutes(): void
	{
		$this->registry->add( ( new Route( '/users/:id', 'GET' ) )->setConstraints( ['id' => '\\d+'] ) );
		$this->registry->add( new Route( '/users/:slug', 'GET' ) );

		$diagnostics	= Resolver::analyzeRoutes( array_values( $this->registry->index() ) );
		self::assertCount( 1, $diagnostics );
		self::assertSame( 'ambiguous', $diagnostics[0]['type'] );
	}

	public function test_getRoutePatternParts_CLI_SinglePathOnly(): void
	{
		$route		= $this->factoryCli->create( 'test' );
		$creation	= Resolver::getRoutePatternParts( $route );
		$assertion	= [
			PatternPart::create( 'test', FALSE, FALSE ),
		];
		self::assertEquals( $assertion, $creation );
	}

	public function test_getRoutePatternParts_CLI_OneOptionalParam(): void
	{
		$route		= $this->factoryCli->create( 'test (:param)' );
		$route->setMethod( 'CLI' );
		$creation	= Resolver::getRoutePatternParts( $route );
		$assertion	= [
			PatternPart::create( 'test', FALSE, FALSE ),
			PatternPart::create( 'param', TRUE, TRUE ),
		];
		self::assertEquals( $assertion, $creation );
	}

	public function test_getRoutePatternParts_Web_SinglePathOnly(): void
	{
		$route		= $this->factoryWeb->create( 'test' );
		$creation	= Resolver::getRoutePatternParts( $route );
		$assertion	= [
			PatternPart::create( 'test', FALSE, FALSE ),
		];
		self::assertEquals( $assertion, $creation );
	}

	public function test_getRoutePatternParts_Web_DoublePathOnly(): void
	{
		$route		= $this->factoryWeb->create( 'test/path' );
		$creation	= Resolver::getRoutePatternParts( $route );
		$assertion	= [
			PatternPart::create( 'test', FALSE, FALSE ),
			PatternPart::create( 'path', FALSE, FALSE ),
		];
		self::assertEquals( $assertion, $creation );
	}

	public function test_getRoutePatternParts_Web_OneOptionalParam(): void
	{
		$route		= $this->factoryWeb->create( 'test/(:param)' );
		$creation	= Resolver::getRoutePatternParts( $route );
		$assertion	= [
			PatternPart::create( 'test', FALSE, FALSE ),
			PatternPart::create( 'param', TRUE, TRUE ),
		];
		self::assertEquals( $assertion, $creation );
	}

	public function test_getRoutePatternParts_Web_TwoOptionalParams(): void
	{
		$route		= $this->factoryWeb->create( 'test/(:param1)/(:param2)' );
		$creation	= Resolver::getRoutePatternParts( $route );
		$assertion	= [
			PatternPart::create( 'test', FALSE, FALSE ),
			PatternPart::create( 'param1', TRUE, TRUE ),
			PatternPart::create( 'param2', TRUE, TRUE ),
		];
		self::assertEquals( $assertion, $creation );
	}

	public function test_getRoutePatternParts_Web_MixedParams(): void
	{
		$route		= $this->factoryWeb->create( 'test/:param1/(:param2)' );
		$creation	= Resolver::getRoutePatternParts( $route );
		$assertion	= [
			PatternPart::create( 'test', FALSE, FALSE ),
			PatternPart::create( 'param1', FALSE, TRUE ),
			PatternPart::create( 'param2', TRUE, TRUE ),
		];
		self::assertEquals( $assertion, $creation );
	}

	public function test_getRoutePatternParts_Web_MixedPathAndParams(): void
	{
		$route		= $this->factoryWeb->create( 'test/path/:param1/(:param2)' );
		$creation	= Resolver::getRoutePatternParts( $route );
		$assertion	= [
			PatternPart::create( 'test', FALSE, FALSE ),
			PatternPart::create( 'path', FALSE, FALSE ),
			PatternPart::create( 'param1', FALSE, TRUE ),
			PatternPart::create( 'param2', TRUE, TRUE ),
		];
		self::assertEquals( $assertion, $creation );
	}

	protected function setUp(): void
	{
		$this->factoryCli	= new RouteFactory();
		$this->factoryCli->setDefaultMethod( 'CLI' );
		$this->factoryWeb	= new RouteFactory();
		$this->factoryWeb->setDefaultMethod( 'GET' );
		$this->registry	= new Registry();
		$this->resolver	= new Resolver( $this->registry );
	}
}
