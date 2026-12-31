<?php
declare(strict_types=1);

namespace CeusMedia\RouterTest\Registry\Source;

use CeusMedia\Router\Registry;
use CeusMedia\Router\Registry\Source\Memcache as MemcacheSource;
use CeusMedia\Router\Route;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 *	Uses a fake memcache server object, so no running memcache server is needed.
 */
#[CoversClass(\CeusMedia\Router\Registry\Source\Memcache::class)]
class MemcacheTest extends TestCase
{
	protected MemcacheSource $source;

	/** @var	\ArrayObject<string,mixed>	$store */
	protected \ArrayObject $store;

	public function testLoadWithoutData(): void
	{
		self::assertSame( -1, $this->source->load( new Registry() ) );
	}

	public function testSaveAndLoad(): void
	{
		$registry	= new Registry();
		$registry->add( new Route( '/a', 'GET' )->setController( 'Test' )->setAction( 'a' ) );
		$registry->add( new Route( 'b :c', 'CLI' ) );
		self::assertSame( 2, $this->source->save( $registry ) );

		$reloaded	= new Registry();
		self::assertSame( 2, $this->source->load( $reloaded ) );
		self::assertEquals( $registry->index(), $reloaded->index() );
	}

	/**
	 *	@return		array<string,array{string}>
	 */
	public static function invalidCacheDataProvider(): array
	{
		return [
			'whole registry (older versions)'	=> [serialize( new Registry() )],
			'list of other objects'				=> [serialize( [new \ArrayObject()] )],
			'no serial'							=> ['invalid'],
		];
	}

	/**
	 *	Cached data other than a list of routes is ignored, objects of other classes are not created.
	 */
	#[DataProvider( 'invalidCacheDataProvider' )]
	public function testLoadIgnoresInvalidData( string $serial ): void
	{
		$this->store['key']	= $serial;
		self::assertSame( -1, $this->source->load( new Registry() ) );
	}

	protected function setUp(): void
	{
		if( !class_exists( \Memcache::class ) )
			self::markTestSkipped( 'PHP extension memcache is not available' );

		$this->store	= new \ArrayObject();
		$server	= new class( $this->store ) extends \Memcache {
			/** @param \ArrayObject<string,mixed> $store */
			public function __construct( private readonly \ArrayObject $store ){}

			public function get( mixed $key, mixed &$flags = NULL, mixed &$cas = NULL ): string|false
			{
				$value	= is_string( $key ) && isset( $this->store[$key] ) ? $this->store[$key] : FALSE;
				return is_string( $value ) ? $value : FALSE;
			}

			public function set( mixed $key, mixed $value = NULL, mixed $flags = 0, mixed $exptime = 0, mixed $cas = 0 ): bool
			{
				$this->store[is_string( $key ) ? $key : '']	= $value;
				return TRUE;
			}
		};
		$this->source	= new class( $server ) extends MemcacheSource {
			public function __construct( \Memcache $server )
			{
				parent::__construct();
				$this->server	= $server;
				$this->cacheKey	= 'key';
			}
		};
	}
}
