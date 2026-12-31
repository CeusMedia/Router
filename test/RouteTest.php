<?php
declare(strict_types=1);

namespace CeusMedia\RouterTest;

use DomainException;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use CeusMedia\Router\Route;
use CeusMedia\Router\Route\Factory as RouteFactory;
use RangeException;
use TypeError;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(\CeusMedia\Router\Route::class)]
class RouteTest extends TestCase
{
	protected RouteFactory $factory;

	protected function setUp(): void
	{
		$this->factory	= new RouteFactory();
		$this->factory->setDefaultMethod( 'GET' );
	}

	public function testGetAction(): void
	{
		$route	= $this->factory->create( 'test' );
		self::assertSame( '', $route->getAction() );

		$route->setAction( 'test');
		self::assertSame( 'test', $route->getAction() );

		$route->setAction( 'TEST2');
		self::assertSame( 'TEST2', $route->getAction() );
	}

	public function testGetName(): void
	{
		$route	= $this->factory->create( 'test' );
		self::assertNull( $route->getName() );

		$route->setName( 'user.show' );
		self::assertSame( 'user.show', $route->getName() );

		$route->setName( NULL );
		self::assertNull( $route->getName() );
	}

	public function testGetController(): void
	{
		$route	= $this->factory->create( 'test' );
		self::assertSame( '', $route->getController() );

		$route->setController( 'Test');
		self::assertSame( 'Test', $route->getController() );

		$route->setController( 'TEST2');
		self::assertSame( 'TEST2', $route->getController() );
	}

	public function testGetMethod(): void
	{
		$route	= $this->factory->create( 'test' );
		self::assertSame( 'GET', $route->getMethod() );

		$route->setMethod( 'POST');
		self::assertSame( 'POST', $route->getMethod() );

		$route->setMethod( 'GET,POST');
		self::assertSame( 'GET,POST', $route->getMethod() );

		$route->setMethod( 'POST|GET');
		self::assertSame( 'POST,GET', $route->getMethod() );
	}

	public function testGetMode(): void
	{
		$route	= $this->factory->create( 'test' );
		self::assertSame( Route::MODE_UNKNOWN, $route->getMode() );

		$route->setMode( Route::MODE_CONTROLLER );
		self::assertSame( Route::MODE_CONTROLLER, $route->getMode() );

		$route->setMode( Route::MODE_EVENT );
		self::assertSame( Route::MODE_EVENT, $route->getMode() );

		$route->setMode( Route::MODE_FORWARD );
		self::assertSame( Route::MODE_FORWARD, $route->getMode() );
	}

	public function testGetArguments(): void
	{
		$route	= $this->factory->create( 'test' );
		self::assertSame( [], $route->getArguments() );

		$arguments	= ['a' => 'a1', 'b' => 'b2'];
		$route->setArguments( $arguments );
		self::assertSame( $arguments, $route->getArguments() );
	}

	public function testGetOrigin(): void
	{
		$route	= $this->factory->create( 'test' );
		self::assertSame( NULL, $route->getOrigin() );

		$route->setOrigin( $route );
		self::assertSame( $route, $route->getOrigin() );
	}

	public function testGetPattern(): void
	{
		$route	= $this->factory->create( 'test' );
		self::assertSame( 'test', $route->getPattern() );

		$pattern	= '/_(test|TEST)+_/';
		$route->setPattern( $pattern );
		self::assertSame( $pattern, $route->getPattern() );
	}

	/**
	 *	Regression: the route ID depended on the order of methods.
	 */
	public function testGetIdIgnoresOrderOfMethods(): void
	{
		$id	= new Route( '/a', 'GET,POST' )->getId();
		self::assertSame( $id, new Route( '/a', 'POST,GET' )->getId() );
		self::assertSame( $id, new Route( '/a', 'post|get' )->getId() );
		self::assertNotSame( $id, new Route( '/a', 'GET' )->getId() );
		self::assertNotSame( $id, new Route( '/b', 'GET,POST' )->getId() );
	}

	public function testGetPriorityFromKey(): void
	{
		self::assertEquals( 1, Route::getPriorityFromKey( Route::PRIORITY_KEY_EARLIEST ) );
		self::assertEquals( 2, Route::getPriorityFromKey( Route::PRIORITY_KEY_EARLIER ) );
		self::assertEquals( 3, Route::getPriorityFromKey( Route::PRIORITY_KEY_NORMAL ) );
		self::assertEquals( 4, Route::getPriorityFromKey( Route::PRIORITY_KEY_LATER ) );
		self::assertEquals( 5, Route::getPriorityFromKey( Route::PRIORITY_KEY_LATEST ) );
	}

	/**
	 *	Regression: keys not in lower case raised a TypeError.
	 */
	public function testGetPriorityFromKeyIsCaseInsensitive(): void
	{
		self::assertEquals( Route::PRIORITY_LATER, Route::getPriorityFromKey( 'Later' ) );
		self::assertEquals( Route::PRIORITY_EARLIEST, Route::getPriorityFromKey( 'EARLIEST' ) );
		self::assertEquals( Route::PRIORITY_NORMAL, Route::getPriorityFromKey( ' normal ' ) );
	}

	public function testGetPriorityFromKeyException(): void
	{
		self::expectException( RangeException::class );
		(void) Route::getPriorityFromKey( 'invalid' );
	}

	public function testGetPriorityKey(): void
	{
		self::assertEquals( 'earliest', Route::getPriorityKey( Route::PRIORITY_EARLIEST ) );
		self::assertEquals( 'earlier', Route::getPriorityKey( Route::PRIORITY_EARLIER ) );
		self::assertEquals( 'normal', Route::getPriorityKey( Route::PRIORITY_NORMAL ) );
		self::assertEquals( 'later', Route::getPriorityKey( Route::PRIORITY_LATER ) );
		self::assertEquals( 'latest', Route::getPriorityKey( Route::PRIORITY_LATEST ) );
	}

	public function testGetPriorityKeyException(): void
	{
		self::expectException( RangeException::class );
		(void) Route::getPriorityKey( -1 );
	}

	public function testGetRoles(): void
	{
		$route	= $this->factory->create( 'test' );
		self::assertSame( array(), $route->getRoles() );

		$roles	= array( 'role1', 'role2' );
		$route->setRoles( $roles );
		self::assertSame( $roles, $route->getRoles() );
	}

	public function testMeta(): void
	{
		$route	= new Route( '/test', 'GET' );
		self::assertSame( [], $route->getMeta() );
		self::assertNull( $route->getMeta( 'public' ) );
		self::assertSame( 'none', $route->getMeta( 'rateLimit', 'none' ) );
		self::assertFalse( $route->hasMeta( 'public' ) );

		self::assertSame( $route, $route->setMeta( ['public' => TRUE, 'rateLimit' => NULL] ) );
		self::assertTrue( $route->getMeta( 'public' ) );
		self::assertTrue( $route->hasMeta( 'rateLimit' ), 'key with NULL value exists' );
		self::assertNull( $route->getMeta( 'rateLimit', 'default' ), 'NULL value is returned, not the default' );
		self::assertSame( ['public' => TRUE, 'rateLimit' => NULL], $route->toArray()['meta'] );
		self::assertSame( ['public' => TRUE, 'rateLimit' => NULL], ( clone $route )->getMeta(), 'kept by resolver clones' );
	}

	public function testIsMethod(): void
	{
		$route	= $this->factory->create( 'test' );
		self::assertTrue( $route->isMethod( 'GET' ) );
		self::assertTrue( $route->isMethod( 'get' ) );
		self::assertFalse( $route->isMethod( 'POST' ) );

		$route->setMethod( 'POST' );
		self::assertTrue( $route->isMethod( 'POST' ) );
		self::assertTrue( $route->isMethod( 'post' ) );
		self::assertFalse( $route->isMethod( 'GET' ) );

		$route->setMethod( '*' );
		self::assertTrue( $route->isMethod( 'GET' ) );
		self::assertTrue( $route->isMethod( 'get' ) );
		self::assertTrue( $route->isMethod( 'POST' ) );
		self::assertTrue( $route->isMethod( 'post' ) );
		self::assertTrue( $route->isMethod( 'PUT' ) );
		self::assertTrue( $route->isMethod( 'DELETE' ) );
		self::assertTrue( $route->isMethod( 'HEAD' ) );
		self::assertTrue( $route->isMethod( 'OPTIONS' ) );
	}

	public function testSetAction(): void
	{
		$route	= $this->factory->create( 'test' );
		$result	= $route->setController( 'SomethingElse' );
		self::assertSame( Route::class, get_class( $result ) );

		$route->setAction( 'TEST2');
		self::assertSame( 'TEST2', $route->getAction() );
	}

	public function testSetActionExceptionOnEmpty(): void
	{
		self::expectException( InvalidArgumentException::class );
		$route	= $this->factory->create( 'test' );
		$route->setAction( '' );
	}

	public function testSetActionExceptionOnContainsWhitespace1(): void
	{
		self::expectException( InvalidArgumentException::class );
		$route	= $this->factory->create( 'test' );
		$route->setAction( ' ' );
	}

	public function testSetActionExceptionOnContainsWhitespace2(): void
	{
		self::expectException( InvalidArgumentException::class );
		$route	= $this->factory->create( 'test' );
		$route->setAction( ' methodName' );
	}

	public function testSetActionExceptionOnContainsWhitespace3(): void
	{
		self::expectException( InvalidArgumentException::class );
		$route	= $this->factory->create( 'test' );
		$route->setAction( 'methodName ' );
	}

	public function testSetActionExceptionOnContainsWhitespace4(): void
	{
		self::expectException( InvalidArgumentException::class );
		$route	= $this->factory->create( 'test' );
		$route->setAction( 'method Name' );
	}

	public function testSetActionExceptionOnContainsInvalidCharacter1(): void
	{
		self::expectException( InvalidArgumentException::class );
		$route	= $this->factory->create( 'test' );
		$route->setAction( 'method-name' );
	}

	public function testSetController(): void
	{
		$route	= $this->factory->create( 'test' );
		$result	= $route->setController( 'SomethingElse' );
		self::assertSame( Route::class, get_class( $result ) );

		$route->setController( 'TEST2');
		self::assertSame( 'TEST2', $route->getController() );

		$route->setController( '\\Namespace\\ClassName' );
		self::assertSame( '\\Namespace\\ClassName', $route->getController() );

		$route->setController( '\\Namespace\\Package\\ClassName' );
		self::assertSame( '\\Namespace\\Package\\ClassName', $route->getController() );
	}

	public function testSetControllerExceptionOnEmpty(): void
	{
		self::expectException( InvalidArgumentException::class );
		$route	= $this->factory->create( 'test' );
		$route->setController( '' );
	}

	public function testSetControllerExceptionOnContainsWhitespace1(): void
	{
		self::expectException( InvalidArgumentException::class );
		$route	= $this->factory->create( 'test' );
		$route->setController( ' ' );
	}

	public function testSetControllerExceptionOnContainsWhitespace2(): void
	{
		self::expectException( InvalidArgumentException::class );
		$route	= $this->factory->create( 'test' );
		$route->setController( ' ClassName' );
	}

	public function testSetControllerExceptionOnContainsWhitespace3(): void
	{
		self::expectException( InvalidArgumentException::class );
		$route	= $this->factory->create( 'test' );
		$route->setController( 'ClassName ' );
	}

	public function testSetControllerExceptionOnContainsWhitespace4(): void
	{
		self::expectException( InvalidArgumentException::class );
		$route	= $this->factory->create( 'test' );
		$route->setController( 'Class Name' );
	}

	public function testSetControllerExceptionOnContainsInvalidCharacter1(): void
	{
		self::expectException( InvalidArgumentException::class );
		$route	= $this->factory->create( 'test' );
		$route->setController( 'class-name' );
	}

	public function testSetMethod(): void
	{
		$route	= $this->factory->create( 'test' );
		$result	= $route->setMethod( 'GET' );
		self::assertSame( Route::class, get_class( $result ) );

		self::assertSame( 'POST', $route->setMethod( 'POST' )->getMethod() );

		self::assertSame( 'POST', $route->setMethod( ' POST' )->getMethod() );

		self::assertSame( 'POST', $route->setMethod( 'POST ' )->getMethod() );

		self::assertSame( 'POST', $route->setMethod( ',POST,' )->getMethod() );

		self::assertSame( 'GET,POST', $route->setMethod( 'GET,POST' )->getMethod() );

		self::assertSame( 'GET,POST', $route->setMethod( ',GET,POST,' )->getMethod() );

		self::assertSame( 'GET,POST', $route->setMethod( ' GET , POST ' )->getMethod() );

		self::assertSame( 'GET,POST', $route->setMethod( 'GET|POST' )->getMethod() );

		self::assertSame( 'GET,POST', $route->setMethod( '|GET|POST|' )->getMethod() );

		self::assertSame( 'GET,POST', $route->setMethod( ' GET | POST ' )->getMethod() );

		self::assertSame( 'PATCH', $route->setMethod( 'patch' )->getMethod() );

		self::assertSame( '*', $route->setMethod( '*' )->getMethod() );

		self::assertSame( '*', $route->setMethod( ',*,' )->getMethod() );

		self::assertSame( '*', $route->setMethod( '|*|' )->getMethod() );

		self::assertSame( '*', $route->setMethod( '*,POST' )->getMethod() );

		self::assertSame( '*', $route->setMethod( ',*|POST|GET,' )->getMethod() );
	}

	public function testSetMethodExceptionOnInvalidMethod(): void
	{
		self::expectException( DomainException::class );
		$route	= $this->factory->create( 'test' );
		$route->setMethod( 'invalid' );
	}

	public function testSetMode(): void
	{
		$route	= $this->factory->create( 'test' );
		$result	= $route->setMode( Route::MODE_UNKNOWN );
		self::assertSame( Route::class, get_class( $result ) );
		self::assertSame( Route::MODE_UNKNOWN, $route->getMode() );

		$route->setMode( Route::MODE_CONTROLLER );
		self::assertSame( Route::MODE_CONTROLLER, $route->getMode() );

		$route->setMode( Route::MODE_EVENT );
		self::assertSame( Route::MODE_EVENT, $route->getMode() );

		$route->setMode( Route::MODE_FORWARD );
		self::assertSame( Route::MODE_FORWARD, $route->getMode() );
	}

	public function testSetMode_invalidToUnknown(): void
	{
		self::expectException( RangeException::class );
		$route	= $this->factory->create( 'test' );
		$route->setMode( -15 );
	}

	public function testSetPattern(): void
	{
		$route	= $this->factory->create( 'test' );
		$result	= $route->setPattern( '123' );
		self::assertSame( Route::class, get_class( $result ) );
		self::assertSame( '123', $route->getPattern() );

		$result	= $route->setPattern( '/path/to/some/action[/:action]' );
		self::assertSame( Route::class, get_class( $result ) );
		self::assertSame( '/path/to/some/action[/:action]', $route->getPattern() );

	}

	public function testSetPatternException1(): void
	{
		self::expectException( InvalidArgumentException::class );
		$route	= $this->factory->create( 'test' );
		$route->setPattern( ' 123' );
	}

	public function testSetPatternException2(): void
	{
		self::expectException( InvalidArgumentException::class );
		$route	= $this->factory->create( 'test' );
		$route->setPattern( '1 2 3' );
	}

	/**
	 *	Optional arguments are allowed at the end of pattern, also followed by other optional arguments.
	 */
	public function testSetPatternWithOptionalArgumentsAtEnd(): void
	{
		self::assertSame( '/a/:b/(:c)', new Route( '/a/:b/(:c)', 'GET' )->getPattern() );
		self::assertSame( '/a/(:b)/(:c)', new Route( '/a/(:b)/(:c)', 'GET' )->getPattern() );
		self::assertSame( '/a/(:b)/', new Route( '/a/(:b)/', 'GET' )->getPattern() );
		self::assertSame( 'a :b (:c) (:d)', new Route( 'a :b (:c) (:d)', 'CLI' )->getPattern() );
	}

	/**
	 *	@return		array<string,array{string,string}>
	 */
	public static function patternsWithOptionalArgumentNotAtEndProvider(): array
	{
		return [
			'web, static part after optional'			=> ['/a/(:b)/c', 'GET'],
			'web, mandatory argument after optional'	=> ['/a/(:b)/:c', 'GET'],
			'web, empty part after optional'			=> ['/a/(:b)//(:c)', 'GET'],
			'cli, static part after optional'			=> ['a (:b) c', 'CLI'],
			'cli, mandatory argument after optional'	=> ['a (:b) :c', 'CLI'],
		];
	}

	#[DataProvider( 'patternsWithOptionalArgumentNotAtEndProvider' )]
	public function testSetPatternExceptionOnOptionalArgumentNotAtEnd( string $pattern, string $method ): void
	{
		self::expectException( InvalidArgumentException::class );
		self::expectExceptionMessage( 'Optional arguments are only allowed at the end' );
		new Route( $pattern, $method );
	}

	public function testSetRoles(): void
	{
		$route	= $this->factory->create( 'test' );
		$result	= $route->setRoles( array() );
		self::assertSame( Route::class, get_class( $result ) );
		self::assertSame( array(), $route->getRoles() );

		$roles	= array( 'role1', 'role2' );
		$route->setRoles( $roles );
		self::assertSame( $roles, $route->getRoles() );
	}

	public function testGetModeFromKey(): void
	{
		$expected = Route::MODE_CONTROLLER;
		self::assertEquals( $expected, Route::getModeFromKey( 'controller' ) );
		self::assertEquals( $expected, Route::getModeFromKey( 'Controller' ) );
		self::assertEquals( $expected, Route::getModeFromKey( 'CONTROLLER' ) );

		$expected = Route::MODE_EVENT;
		self::assertEquals( $expected, Route::getModeFromKey( 'event' ) );
		self::assertEquals( $expected, Route::getModeFromKey( 'Event' ) );
		self::assertEquals( $expected, Route::getModeFromKey( 'EVENT' ) );

		$expected = Route::MODE_FORWARD;
		self::assertEquals( $expected, Route::getModeFromKey( 'forward' ) );
		self::assertEquals( $expected, Route::getModeFromKey( 'Forward' ) );
		self::assertEquals( $expected, Route::getModeFromKey( 'FORWARD' ) );

		$expected = Route::MODE_UNKNOWN;
		self::assertEquals( $expected, Route::getModeFromKey( 'unknown' ) );
		self::assertEquals( $expected, Route::getModeFromKey( 'Unknown' ) );
		self::assertEquals( $expected, Route::getModeFromKey( 'UNKNOWN' ) );
		self::assertEquals( $expected, Route::getModeFromKey( 'invalid', FALSE ) );
	}

	public function testGetModeFromKeyException(): void
	{
		self::expectException( RangeException::class );
		(void) Route::getModeFromKey( 'invalid' );
	}

	public function testGetModeKey(): void
	{
		self::assertEquals( 'unknown', Route::getModeKey( Route::MODE_UNKNOWN ));
		self::assertEquals( 'controller', Route::getModeKey( Route::MODE_CONTROLLER ));
		self::assertEquals( 'event', Route::getModeKey( Route::MODE_EVENT ));
		self::assertEquals( 'forward', Route::getModeKey( Route::MODE_FORWARD ));

		self::assertEquals( 'unknown', Route::getModeKey( -1, FALSE ));
	}

	public function testGetModeKeyException(): void
	{
		self::expectException( RangeException::class );
		(void) Route::getModeKey( -1 );
	}

	public function testGetSetTarget(): void
	{
		$route	= new Route( 'a' );
		self::assertEquals( '', $route->getTarget() );
		self::assertEquals( $route, $route->setTarget( 't1') );
		self::assertEquals( 't1', $route->getTarget() );
	}
}

