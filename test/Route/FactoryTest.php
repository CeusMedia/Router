<?php
declare(strict_types=1);

namespace CeusMedia\RouterTest\Route;

use PHPUnit\Framework\TestCase;
use CeusMedia\Router\Registry;
use CeusMedia\Router\Route;
use CeusMedia\Router\Route\Factory as RouteFactory;

/**
 *	@coversDefaultClass	\CeusMedia\Router\Route\Factory
 */
class FactoryTest extends TestCase
{
	protected RouteFactory $factory;

	protected function setUp(): void
	{
		$this->factory	= new RouteFactory();
	}

	/**
	 *	@covers	::create
	 */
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

	public function testCreateWithMeta(): void
	{
		$route	= $this->factory->create( '/auth/login', ['method' => 'POST', 'meta' => (object) ['public' => TRUE, 'limits' => (object) ['perMinute' => 10]]] );
		self::assertSame( ['public' => TRUE, 'limits' => ['perMinute' => 10]], $route->getMeta() );

		$route	= $this->factory->create( '/', ['meta' => ['rateLimit' => 'api']] );
		self::assertSame( 'api', $route->getMeta( 'rateLimit' ) );
	}
}
