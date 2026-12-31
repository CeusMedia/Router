<?php
declare(strict_types=1);

namespace CeusMedia\RouterTest\Route;

use PHPUnit\Framework\TestCase;
use CeusMedia\Router\Registry;
use CeusMedia\Router\Route;
use CeusMedia\Router\Route\Factory as RouteFactory;
use InvalidArgumentException;
use RangeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(\CeusMedia\Router\Route\Factory::class)]
class FactoryTest extends TestCase
{
	protected RouteFactory $factory;

	protected function setUp(): void
	{
		$this->factory	= new RouteFactory();
	}

	public function testCreate(): void
	{
		$route	= $this->factory->create( '/' );
		self::assertSame( Route::class, get_class( $route ) );
		self::assertSame( '/', $route->getPattern() );
		self::assertSame( 'GET', $route->getMethod() );
		self::assertSame( Route::MODE_UNKNOWN, $route->getMode() );

		$controller	= 'Controller1';
		$action		= 'action1';
		$roles		= ['admin', 'manager'];
		$this->factory->setDefaultMode( Route::MODE_CONTROLLER );
		$this->factory->setDefaultMethod( 'POST' );
		$options	= [
			'controller'	=> $controller,
			'action'		=> $action,
			'name'			=> 'user.show',
			'roles'			=> $roles,
		];
		$route	= $this->factory->create( '/', $options );
		self::assertSame( Route::class, get_class( $route ) );
		self::assertSame( '/', $route->getPattern() );
		self::assertSame( 'POST', $route->getMethod() );
		self::assertSame( Route::MODE_CONTROLLER, $route->getMode() );
		self::assertSame( $controller, $route->getController() );
		self::assertSame( $action, $route->getAction() );
		self::assertSame( 'user.show', $route->getName() );
		self::assertSame( $roles, $route->getRoles() );
		self::assertSame( Route::PRIORITY_NORMAL, $route->getPriority() );

		$options	= [
			'controller'	=> $controller,
			'action'		=> $action,
			'roles'			=> join( ',', $roles ),
			'priority'		=> 'later',
		];
		$route	= $this->factory->create( '/', $options );
		self::assertSame( Route::class, get_class( $route ) );
		self::assertSame( '/', $route->getPattern() );
		self::assertSame( 'POST', $route->getMethod() );
		self::assertSame( Route::MODE_CONTROLLER, $route->getMode() );
		self::assertSame( $controller, $route->getController() );
		self::assertSame( $action, $route->getAction() );
		self::assertSame( $roles, $route->getRoles() );
		self::assertSame( Route::PRIORITY_LATER, $route->getPriority() );
	}

	/**
	 *	Regression: mode and priority as integer or numeric string (e.g. from JSON) were not accepted.
	 */
	public function testCreateWithModeAndPriorityOfDifferentTypes(): void
	{
		$route	= $this->factory->create( '/', ['mode' => Route::MODE_EVENT, 'priority' => Route::PRIORITY_EARLIER] );
		self::assertSame( Route::MODE_EVENT, $route->getMode() );
		self::assertSame( Route::PRIORITY_EARLIER, $route->getPriority() );

		$route	= $this->factory->create( '/', ['mode' => '3', 'priority' => '4'] );
		self::assertSame( Route::MODE_FORWARD, $route->getMode() );
		self::assertSame( Route::PRIORITY_LATER, $route->getPriority() );

		$route	= $this->factory->create( '/', ['mode' => 'Controller', 'priority' => 'Latest'] );
		self::assertSame( Route::MODE_CONTROLLER, $route->getMode() );
		self::assertSame( Route::PRIORITY_LATEST, $route->getPriority() );

		$route	= $this->factory->create( '/', ['mode' => ' ', 'priority' => ''] );
		self::assertSame( Route::MODE_UNKNOWN, $route->getMode() );
		self::assertSame( Route::PRIORITY_NORMAL, $route->getPriority() );
	}

	public function testCreateExceptionOnInvalidPriorityType(): void
	{
		self::expectException( InvalidArgumentException::class );
		(void) $this->factory->create( '/', ['priority' => 2.5] );
	}

	public function testCreateExceptionOnInvalidPriority(): void
	{
		self::expectException( RangeException::class );
		(void) $this->factory->create( '/', ['priority' => 9] );
	}

	/**
	 *	Regression: roles given as NULL raised a TypeError.
	 */
	public function testCreateWithRolesOfDifferentTypes(): void
	{
		self::assertSame( [], $this->factory->create( '/', ['roles' => NULL] )->getRoles() );
		self::assertSame( [], $this->factory->create( '/', ['roles' => ''] )->getRoles() );
		self::assertSame( ['a', 'b'], $this->factory->create( '/', ['roles' => ' a , b, '] )->getRoles() );
		self::assertSame( ['a', 'b'], $this->factory->create( '/', ['roles' => [' a', '', 'b ']] )->getRoles() );
	}

	public function testCreateExceptionOnInvalidRolesType(): void
	{
		self::expectException( InvalidArgumentException::class );
		(void) $this->factory->create( '/', ['roles' => 1] );
	}

	/**
	 *	@return		array<string,array{array<string,mixed>}>
	 */
	public static function optionsOfInvalidTypeProvider(): array
	{
		return [
			'method as list'		=> [['method' => ['GET']]],
			'controller as bool'	=> [['controller' => TRUE]],
			'action as object'		=> [['action' => new \stdClass()]],
			'role as list'			=> [['roles' => [['a']]]],
			'meta as string'		=> [['meta' => 'public']],
			'target as bool'		=> [['target' => FALSE]],
		];
	}

	/**
	 *	@param		array<string,mixed>		$options
	 */
	#[DataProvider( 'optionsOfInvalidTypeProvider' )]
	public function testCreateExceptionOnOptionOfInvalidType( array $options ): void
	{
		self::expectException( InvalidArgumentException::class );
		(void) $this->factory->create( '/', $options );
	}

	public function testCreateWithTarget(): void
	{
		$route	= $this->factory->create( '/old', ['mode' => 'forward', 'target' => '/new'] );
		self::assertSame( Route::MODE_FORWARD, $route->getMode() );
		self::assertSame( '/new', $route->getTarget() );

		$route	= $this->factory->create( '/' );
		self::assertSame( '', $route->getTarget() );
	}

	public function testCreateWithMeta(): void
	{
		$route	= $this->factory->create( '/auth/login', ['method' => 'POST', 'meta' => (object) ['public' => TRUE, 'limits' => (object) ['perMinute' => 10]]] );
		self::assertSame( ['public' => TRUE, 'limits' => ['perMinute' => 10]], $route->getMeta() );

		$route	= $this->factory->create( '/', ['meta' => ['rateLimit' => 'api']] );
		self::assertSame( 'api', $route->getMeta( 'rateLimit' ) );
	}
}
