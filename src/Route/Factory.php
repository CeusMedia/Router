<?php
declare(strict_types=1);

/**
 *	Factory for route objects.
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
 *	@package		CeusMedia_Router_Route
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 *	@copyright		2016-2026 Christian Würker
 *	@license		https://www.gnu.org/licenses/gpl-3.0.txt GPL 3
 *	@link			https://github.com/CeusMedia/Router
 */

namespace CeusMedia\Router\Route;

use CeusMedia\Router\Route;
use InvalidArgumentException;

/**
 *	Factory for route objects.
 *
 *	@category		Library
 *	@package		CeusMedia_Router_Route
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 *	@copyright		2016-2026 Christian Würker
 *	@license		https://www.gnu.org/licenses/gpl-3.0.txt GPL 3
 *	@link			https://github.com/CeusMedia/Router
 */
class Factory
{
	/** @var	int|NULL				$defaultMode	Mode to set by default for new route */
	protected ?int $defaultMode			= NULL;

	/** @var	string|NULL				$defaultMethod	Request method  to set by default for new route */
	protected ?string $defaultMethod	= NULL;

	/**
	 *	Creates a route object by a request pattern.
	 *	Will apply default method and mode, if set.
	 *	Given options will override defaults.
	 *	@param		string		$pattern
	 *	@param		array		$options
	 *	@return		Route
	 */
	public function create( string $pattern, array $options = [] ): Route
	{
		$options	= array_merge( [
			'method'		=> $this->defaultMethod,
			'mode'			=> $this->defaultMode,
			'controller'	=> NULL,
			'action'		=> NULL,
			'name'			=> NULL,
			'defaults'		=> [],
			'constraints'	=> [],
			'roles'			=> [],
			'meta'			=> [],
			'priority'		=> NULL,
		], $options );

		$route	= new Route( $pattern, $options['method'], $options['mode'] );
		$controller	= $options['controller'];
		if( NULL !== $controller && !is_string( $controller ) )
			throw new InvalidArgumentException( 'Route controller must be a string or null' );
		if( is_string( $controller ) && '' !== trim( $controller ) )
			$route->setController( $controller );
		$action	= $options['action'];
		if( NULL !== $action && !is_string( $action ) )
			throw new InvalidArgumentException( 'Route action must be a string or null' );
		if( is_string( $action ) && '' !== trim( $action ) )
			$route->setAction( $action );
		$name	= $options['name'];
		if( NULL !== $name && !is_string( $name ) )
			throw new InvalidArgumentException( 'Route name must be a string or null' );
		if( is_string( $name ) )
			$route->setName( $name );
		$defaults	= $options['defaults'];
		if( is_object( $defaults ) )
			$defaults	= self::objectToArray( $defaults );
		if( !is_array( $defaults ) )
			throw new InvalidArgumentException( 'Route defaults must be an object or array' );
		$route->setDefaults( $defaults );
		$constraints	= $options['constraints'];
		if( is_object( $constraints ) )
			$constraints	= self::objectToArray( $constraints );
		if( !is_array( $constraints ) )
			throw new InvalidArgumentException( 'Route constraints must be an object or array' );
		$route->setConstraints( $constraints );

		if( is_string( $options['roles'] ) )
			$options['roles']	= preg_split( '/\s*,\s*/', $options['roles'] );
		$options['roles']	= array_map( 'trim', $options['roles'] ?? '' );
		$route->setRoles( $options['roles'] );
		if( is_object( $options['meta'] ) )
			$options['meta']	= self::objectToArray( $options['meta'] );
		if( is_array( $options['meta'] ) && [] !== $options['meta'] )
			$route->setMeta( $options['meta'] );

		if( '' !== trim( (string) ( $options['priority'] ?? '' ) ) ){
			if( !is_int( $options['priority'] ) )
				$options['priority']	= Route::getPriorityFromKey( $options['priority'] );
			$route->setPriority( $options['priority'] );
		}
		return $route;
	}

	/**
	 *	Set default method of created routes.
	 *	Either CLI or one of the HTTP methods, like GET,POST,PUT,DELETE,HEAD,OPTIONS or *
	 *	@param		string		$method		One of (CLI|GET|POST|PUT|DELETE|HEAD|OPTIONS|*)
	 *	@return		self
	 */
	public function setDefaultMethod( string $method ): self
	{
		$this->defaultMethod	= $method;
		return $this;
	}

	/**
	 *	Set default mode of created routes.
	 *	@param		int		$mode		One of Route::MODE_* (UNKNOWN|CONTROLLER|EVENT|FORWARD)
	 *	@return		self
	 */
	public function setDefaultMode( int $mode ): self
	{
		$this->defaultMode		= $mode;
		return $this;
	}

    /**
     *	Converts nested objects (e.g. decoded JSON) to arrays.
     *	@param		object|array	$value
     *	@return		array<string,mixed>
     */
    protected static function objectToArray( object|array $value ): array
    {
        $array	= [];
        foreach( (array) $value as $key => $item )
            $array[(string) $key]	= is_object( $item ) || is_array( $item ) ? self::objectToArray( $item ) : $item;
        return $array;
    }
}
