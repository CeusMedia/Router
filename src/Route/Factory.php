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
use RangeException;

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
	 *	Mode and priority can be given as integer, numeric string or key (e.g. "controller", "later").
	 *	@param		string					$pattern
	 *	@param		array<string,mixed>		$options		Map of method, mode, controller, action, name, defaults, constraints, roles, meta, priority, target
	 *	@return		Route
	 *	@throws		InvalidArgumentException	if an option is of unsupported type
	 */
	#[\NoDiscard]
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
			'target'		=> NULL,
		], $options );

		$mode	= self::normalizeMode( $options['mode'] );
		$route	= new Route( $pattern, self::optionalString( $options['method'], 'Method' ), $mode );
		$controller	= trim( self::optionalString( $options['controller'], 'Controller' ) ?? '' );
		if( '' !== $controller )
			$route->setController( $controller );
		$action		= trim( self::optionalString( $options['action'], 'Action' ) ?? '' );
		if( '' !== $action )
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

		$roles	= $options['roles'] ?? [];
		if( is_string( $roles ) )
			$roles	= preg_split( '/\s*,\s*/', $roles );
		if( !is_array( $roles ) )
			throw new InvalidArgumentException( 'Roles must be list or comma separated string, '.get_debug_type( $roles ).' given' );
		$roles	= $roles
			|> ( static fn( array $roles ): array => array_map( static fn( mixed $role ): string => trim( self::optionalString( $role, 'Role' ) ?? '' ), $roles ) )
			|> ( static fn( array $roles ): array => array_filter( $roles, static fn( string $role ): bool => '' !== $role ) )
			|> array_values( ... );
		$route->setRoles( $roles );

		$meta	= $options['meta'] ?? [];
		if( !is_object( $meta ) && !is_array( $meta ) )
			throw new InvalidArgumentException( 'Meta must be map, '.get_debug_type( $meta ).' given' );
		$meta	= self::objectToArray( $meta );
		if( [] !== $meta )
			$route->setMeta( $meta );

		$priority	= self::normalizePriority( $options['priority'] );
		if( NULL !== $priority )
			$route->setPriority( $priority );
		$target	= trim( self::optionalString( $options['target'], 'Target' ) ?? '' );
		if( '' !== $target )
			$route->setTarget( $target );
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
	 *	Converts mode given as integer, numeric string or mode key to integer.
	 *	@param		mixed		$mode
	 *	@return		int|NULL	NULL if mode is not set or empty
	 *	@throws		InvalidArgumentException	if mode is of unsupported type
	 *	@throws		RangeException				if mode key is invalid
	 */
	protected static function normalizeMode( mixed $mode ): ?int
	{
		if( NULL === $mode || is_int( $mode ) )
			return $mode;
		if( !is_string( $mode ) )
			throw new InvalidArgumentException( 'Mode must be integer or string, '.get_debug_type( $mode ).' given' );
		$mode	= trim( $mode );
		if( '' === $mode )
			return NULL;
		if( ctype_digit( $mode ) )
			return (int) $mode;
		return Route::getModeFromKey( $mode );
	}

	/**
	 *	Returns given option value as string or NULL.
	 *	Integers and floats are converted to string.
	 *	@param		mixed		$value
	 *	@param		string		$name		Name of option, for exception message
	 *	@return		string|NULL
	 *	@throws		InvalidArgumentException	if value is neither NULL, string nor number
	 */
	protected static function optionalString( mixed $value, string $name ): ?string
	{
		if( NULL === $value || is_string( $value ) )
			return $value;
		if( is_int( $value ) || is_float( $value ) )
			return (string) $value;
		throw new InvalidArgumentException( $name.' must be string, '.get_debug_type( $value ).' given' );
	}

	/**
	 *	Converts priority given as integer, numeric string or priority key to integer.
	 *	@param		mixed		$priority
	 *	@return		int|NULL	NULL if priority is not set or empty
	 *	@throws		InvalidArgumentException	if priority is of unsupported type
	 *	@throws		RangeException				if priority key is invalid
	 */
	protected static function normalizePriority( mixed $priority ): ?int
	{
		if( NULL === $priority || is_int( $priority ) )
			return $priority;
		if( !is_string( $priority ) )
			throw new InvalidArgumentException( 'Priority must be integer or string, '.get_debug_type( $priority ).' given' );
		$priority	= trim( $priority );
		if( '' === $priority )
			return NULL;
		if( ctype_digit( $priority ) )
			return (int) $priority;
		return Route::getPriorityFromKey( $priority );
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
