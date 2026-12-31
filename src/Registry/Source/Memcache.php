<?php
declare(strict_types=1);

/**
 *	Memcache route registry adapter.
 *
 *	Copyright (c) 2016-2026 Christian Würker (ceusmedia.de)
 *
 *	This program is free software: you can redistribute it and/or modify
 *	it under the terms of the GNU General Public License as published by
 *	the Free Software Foundation, either version 3 of the License, or
 *	(at your option) any later version.
 *
 *	This program is distributed in the hope that it will be useful,
 *	but WITHOUT ANY WARRANTY; without even the implied warranty of
 *	MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *	GNU General Public License for more details.
 *
 *	You should have received a copy of the GNU General Public License
 *	along with this program.  If not, see <https://www.gnu.org/licenses/>.
 *
 *	@category		Library
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 *	@package		CeusMedia_Router_Registry_Source
 *	@copyright		2016-2026 Christian Würker
 *	@license		https://www.gnu.org/licenses/gpl-3.0.txt GPL 3
 *	@link			https://github.com/CeusMedia/Router
 */

namespace CeusMedia\Router\Registry\Source;

use CeusMedia\Router\Registry;
use CeusMedia\Router\Route;
use InvalidArgumentException;
use RuntimeException;

/**
 *	Memcache route registry adapter.
 *
 *	@category		Library
 *	@package		CeusMedia_Router_Registry_Source
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 *	@copyright		2016-2026 Christian Würker
 *	@license		https://www.gnu.org/licenses/gpl-3.0.txt GPL 3
 *	@link			https://github.com/CeusMedia/Router
 */
class Memcache extends AbstractSource implements SourceInterface
{
	/** @var	string		$cacheKey		Key in cache */
	protected string $cacheKey;

	/** @var	\Memcache	$server			Memcache instance */
	protected \Memcache $server;

	/**
	 *	Loads routes from cache.
	 *	Only route objects are unserialized, other cached data (e.g. a whole registry of older versions) is ignored.
	 *	@param		Registry		$registry
	 *	@return		int				Number of loaded routes, -1 if cache has no (valid) routes
	 */
	#[\Override]
	public function load( Registry $registry ): int
	{
		$serial		= $this->server->get( $this->cacheKey );
		if( !is_string( $serial ) || '' === $serial )
			return -1;
		$routes		= @unserialize( $serial, ['allowed_classes' => [Route::class]] );
		if( !is_array( $routes ) || !array_all( $routes, static fn( mixed $route ): bool => $route instanceof Route ) )
			return -1;
		/** @var array<Route> $routes */													//  checked by array_all
		foreach( $routes as $route )
			$registry->add( $route );
		return count( $routes );
	}

	/**
	 *	Saves routes of registry to cache.
	 *	@param		Registry		$registry
	 *	@return		int				Number of saved routes
	 */
	#[\Override]
	public function save( Registry $registry ): int
	{
		$routes	= array_values( $registry->index() );
		$this->server->set( $this->cacheKey, serialize( $routes ) );
		return count( $routes );
	}

	/**
	 *	@param		string			$resource
	 *	@return		AbstractSource
	 */
	#[\Override]
	public function setResource( string $resource ): AbstractSource
	{
		/** @var array<int,string> $matches */
		$matches	= [];
		$result		= preg_match( '/^([^:]+):([^:]+):(.+)$/U', $resource, $matches );
		if( FALSE === $result || 0 === $result )
			throw new InvalidArgumentException( 'Invalid Memcache resource string: '.$resource );
		$server			= $matches[1];
		$port			= $matches[2];
		$this->cacheKey	= $matches[3];
		$this->resource	= $resource;
		if( !class_exists( \Memcache::class ) )
			throw new RuntimeException( 'PHP extension "memcache" is needed for the Memcache route source' );
		$this->server	= new \Memcache;
		$this->server->connect( $server, (int) $port );
		return $this;
	}
}
