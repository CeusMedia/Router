<?php
declare(strict_types=1);

/**
 *	Router for web and CLI requests, resolving request paths into routes.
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
 *	@package		CeusMedia_Router
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 *	@copyright		2016-2026 Christian Würker
 *	@license		https://www.gnu.org/licenses/gpl-3.0.txt GPL 3
 *	@link			https://github.com/CeusMedia/Router
 */
namespace CeusMedia\Router;

use CeusMedia\Router\Registry\Source\JsonFile as JsonFileSource;
use CeusMedia\Router\Registry\Source\JsonFolder as JsonFolderSource;
use CeusMedia\Router\Registry\Source\SourceInterface;
use DomainException;
use InvalidArgumentException;
use OutOfRangeException;
use RuntimeException;

/**
 *	Router for web and CLI requests, resolving request paths into routes.
 *	Holds a registry of routes, which can be filled by route sources, and resolves using the request method.
 *	On CLI, the method is set to CLI by default. For web requests, set the method using setMethod.
 *
 *	@category		Library
 *	@package		CeusMedia_Router
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 *	@copyright		2016-2026 Christian Würker
 *	@license		https://www.gnu.org/licenses/gpl-3.0.txt GPL 3
 *	@link			https://github.com/CeusMedia/Router
 */
class Router
{
	/** @var	string|NULL		$method			Request method, set by setMethod */
	protected ?string $method;

	/** @var	Registry		$registry		Registry for routes and route sources */
	protected Registry $registry;

	/** @var	array			$options		Map of options, usable by inheriting classes */
	protected array $options	= [];

	/**
	 *	Static constructor.
	 *	@access		public
	 *	@param		array		$options	Map of options
	 *	@return		self
	 */
	public static function create( array $options = [] ): self
	{
		return new self( $options );
	}

	/**
	 *	Constructor.
	 *	@access		public
	 *	@param		array		$options	Map of options
	 *	@return		void
	 */
	public function __construct( array $options = [] )
	{
		$this->options	= $options + $this->options;
		$this->registry	= new Registry();
		$this->method	= PHP_SAPI === 'cli' ? 'CLI' : NULL;
	}

	/**
	 *	Adds route to registry.
	 *	@access		public
	 *	@param		Route		$route			Route instance to add
	 *	@return		self 		This instance for method chaining
	 */
	public function addRoute( Route $route ): self
	{
		$this->registry->add( $route );
		return $this;
	}

	/**
	 *	Generates an HTTP path from a named route and its parameters.
	 *	@param  	string						$name			Route name
	 *	@param		array<string,scalar|NULL>	$parameters		Route parameter values
	 *	@return		string						Generated path
	 *	@throws		DomainException				if the named route is a CLI route
	 *	@throws		InvalidArgumentException	if parameters are missing, unused or invalid
	 *	@throws		OutOfRangeException			if no route with the given name exists
	 */
	public function generate( string $name, array $parameters = [] ): string
	{
		$route	= $this->registry->getByName( $name );
		if( NULL === $route )
			throw new OutOfRangeException( 'No route found with name: '.$name );
		if( 'CLI' === $route->getMethod() )
			throw new DomainException( 'Cannot generate an HTTP path for a CLI route' );

		$parts			= Resolver::getRoutePatternParts( $route );
		$argumentNames	= [];
		foreach( $parts as $part )
			if( $part->argument )
				$argumentNames[]	= $part->key;
		$argumentNames	= array_unique( $argumentNames );

		foreach( $parameters as $parameterName => $_ )
			if( !in_array( $parameterName, $argumentNames, TRUE ) )
				throw new InvalidArgumentException( 'Unused route parameter: '.$parameterName );

		$pathParts	= [];
		foreach( $parts as $part ){
			if( !$part->argument ){
				$pathParts[]	= $part->key;
				continue;
			}
			if( !array_key_exists( $part->key, $parameters ) || NULL === $parameters[$part->key] ){
				if( $part->optional )
					continue;
				throw new InvalidArgumentException( 'Missing required route parameter: '.$part->key );
			}
			$value	= $parameters[$part->key];
			if( !is_string( $value ) && !is_int( $value ) && !is_float( $value ) )
				throw new InvalidArgumentException( 'Route parameter must be a string or number: '.$part->key );
			$value	= (string) $value;
			if( '' === $value || ( NULL !== $part->constraint && 1 !== preg_match( '~\\A(?:'.$part->constraint.')\\z~u', $value ) ) )
				throw new InvalidArgumentException( 'Route parameter does not satisfy its constraint: '.$part->key );
			$segments	= $part->catchAll ? explode( '/', $value ) : [$value];
			foreach( $segments as $segment )
				if( '' === $segment || '.' === $segment || '..' === $segment )
					throw new InvalidArgumentException( 'Route parameter must not contain empty or dot path segments: '.$part->key );
			$pathParts[]	= implode( '/', array_map( 'rawurlencode', $segments ) );
		}
		return implode( '/', $pathParts );
	}

	/**
	 *	Returns route-pattern conflicts, including fully shadowed routes.
	 *	@return	list<array{type:string,route:Route,conflictsWith:Route}>
	 */
	public function analyzeRoutes(): array
	{
		return Resolver::analyzeRoutes( array_values( $this->registry->index() ) );
	}

	/**
	 *	Adds several routes to registry, saving to sources having autosave option once.
	 *	@access		public
	 *	@param		Route[]		$routes			Route instances to add
	 *	@return		self 		This instance for method chaining
	 *	@throws		DomainException			if a route is already registered (routes added before are kept)
	 */
	public function addRoutes( array $routes ): self
	{
		$this->registry->batch( static function( Registry $registry ) use ( $routes ): void {
			foreach( $routes as $route )
				$registry->add( $route );
		} );
		return $this;
	}

	/**
	 *	Returns router registry object.
	 *	@access		public
	 *	@return		Registry 	Router registry object
	 */
	public function getRegistry(): Registry
	{
		return $this->registry;
	}

	/**
	 *	Returns all registered routes.
	 *	@access		public
	 *	@return		Route[] 		List of route instances
	 */
	public function getRoutes(): array
	{
		return $this->registry->index();
	}

	/**
	 *	Returns registered routes of a controller.
	 *	@access		public
	 *	@param		string		$controller		Class name of controller
	 *	@return		array 		List of route instances
	 */
	public function getRoutesByController( string $controller ): array
	{
		return $this->registry->indexByController( $controller );
	}

	/**
	 *	Adds JSON file (with autosave) and JSON folder as route sources.
	 *	Routes are loaded from the file, if existing. Otherwise, they are loaded from the folder and collected in the file.
	 *	Since the file works as cache, delete it after changing routes files in folder.
	 *	@access		public
	 *	@param		string			$filePath		Path to routes file
	 *	@param		string|NULL		$folderPath		Path to folder with routes files to assemble
	 *	@return		void
	 *	@deprecated use Registry::addSource( new JsonFile( $filePath ) ) instead
	 *	@example
	 *	use CeusMedia\Router\Router;
	 *	use CeusMedia\Router\Registry\Source\JsonFile;
	 *	$router	= new Router();
	 *	$router->getRegistry()->addSource( new JsonFile( $source ) );
	 */
	#[\Deprecated( message: 'use Registry::addSource() with JsonFile (autosave) and JsonFolder sources instead' )]
	public function loadRoutesFromJsonFile( string $filePath, ?string $folderPath = NULL ): void
	{
		$sourceFile	= new JsonFileSource( $filePath );
		$sourceFile->setOption( SourceInterface::OPTION_AUTOSAVE, TRUE );
		$sourceFolder = new JsonFolderSource( $folderPath );
		$this->registry->addSource( $sourceFile );
		$this->registry->addSource( $sourceFolder );
	}

	/**
	 *	Resolves path into route, using the set request method.
	 *	Argument values are not URL-decoded, see Resolver::resolve.
	 *	@access		public
	 *	@param		string		$path			Path to resolve, without query string
	 *	@param		boolean		$strict			Flag: resolve in strict mode
	 *	@return		Route|NULL					Resolved route, NULL if not resolvable in non-strict mode
	 *	@phpstan-return	($strict is true ? Route : Route|null)
	 *	@throws		ResolverException			if path is not a resolvable route (strict mode only)
	 *	@throws		RuntimeException			if no request method is set
	 */
	public function resolve( string $path, bool $strict = TRUE ): ?Route
	{
		Log::debug( 'Router > resolve: path => '.$path );
		if( is_null( $this->method ) || strlen( $this->method ) === 0 )
			throw new RuntimeException( 'No method set' );
		$resolver	= new Resolver( $this->registry );
		return $resolver->resolve( $path, $this->method, $strict );
	}

	/**
	 *	Sets router registry object.
	 *	@access		public
	 *	@param		Registry	$registry		Registry object to set
	 *	@return		self 		This instance for method chaining
	 */
	public function setRegistry( Registry $registry ): self
	{
		$this->registry	= $registry;
		return $this;
	}

	/**
	 *	Set HTTP method of call to resolve.
	 *	@access		public
	 *	@param		string		$method			HTTP method of call to resolve (GET|POST|PUT|DELETE)
	 *	@return		self 		This instance for method chaining
	 */
	public function setMethod( string $method ): self
	{
		$this->method	= $method;
		return $this;
	}
}
