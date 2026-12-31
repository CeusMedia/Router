<?php
declare(strict_types=1);

namespace CeusMedia\RouterTest\Registry\Source;

use CeusMedia\Router\Route;
use CeusMedia\Router\Registry;
use CeusMedia\Router\Registry\Source\Memory as MemorySource;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(\CeusMedia\Router\Registry\Source\Memory::class)]
class MemoryTest extends TestCase
{
	protected MemorySource $backend;
	protected Registry $registry;


	protected function setUp(): void
	{
		$this->registry	= new Registry();
		$this->backend	= new MemorySource( NULL, [
			1 => TRUE,
		] );
	}

	protected function tearDown(): void
	{
	}

	public function testGetOption(): void
	{
		self::assertEquals( TRUE, $this->backend->getOption( 1 ) );
	}

	public function testGetOptions(): void
	{
		self::assertEquals( [1 => TRUE], $this->backend->getOptions() );
	}

	public function testSetOption(): void
	{
		self::assertEquals( $this->backend, $this->backend->setOption( 1, FALSE ) );
		self::assertFalse( $this->backend->getOption( 1 ) );
	}

	public function testLoad(): void
	{
		$route	= new Route('a' );
		self::assertEquals( [], $this->registry->index() );
		$this->backend->routes	= [$route];
		self::assertEquals( 1, $this->backend->load( $this->registry ) );
		self::assertEquals( [$route], array_values( $this->registry->index() ) );

		$key	= md5( 'GET::a' );
		self::assertEquals( [$key => $route], $this->registry->index() );
	}

	public function testSave(): void
	{
		$route	= new Route('a' );
		$this->registry->add( $route );
		self::assertEquals( [$route], array_values( $this->registry->index() ) );
		self::assertEquals( [], $this->backend->routes );
		self::assertEquals( 1, $this->backend->save( $this->registry ) );
		self::assertEquals( [$route], array_values( $this->backend->routes ) );
	}

	/**
	 *	Empty memory has no data, so a source cascade continues with next source.
	 */
	public function testLoadWithoutRoutes(): void
	{
		self::assertSame( -1, $this->backend->load( $this->registry ) );
	}
}
