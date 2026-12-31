<?php
declare(strict_types=1);

/**
 *	Registry of routes, which can be filled from and saved to route sources.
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

use CeusMedia\Router\Registry\Source as RegistrySource;
use CeusMedia\Router\Registry\Source\SourceInterface as RegistrySourceInterface;
use DomainException;
use LogicException;
use Throwable;

/**
 *	Registry of routes, which can be filled from and saved to route sources.
 *	Routes are stored by route ID (built from method and pattern), so each method and pattern can be registered once.
 *	Adding or removing a route saves to sources having autosave option, unless done in batch mode:
 *	Within a batch (see batch, beginBatch and endBatch), saving is done once at the end, if routes have changed.
 *
 *	@category		Library
 *	@package		CeusMedia_Router
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 *	@copyright		2016-2026 Christian Würker
 *	@license		https://www.gnu.org/licenses/gpl-3.0.txt GPL 3
 *	@link			https://github.com/CeusMedia/Router
 */
class Registry
{
	const int STATUS_NEW			= 0;
	const int STATUS_CLEAN			= 1;
	const int STATUS_LOADING		= 2;
	const int STATUS_CHANGED		= 3;
	const int STATUS_SAVING			= 4;

	/** @var	Route[]			$routes			List of registered routes */
	protected array $routes		= [];

	/** @var	integer			$status			Current status of registry, one of static::STATUS_* (NEW,CLEAN,LOADING,CHANGED,SAVING) */
	protected int $status		= 0;

	/** @var	RegistrySource	$source			Collection of registered route sources */
	protected RegistrySource $source;

	/** @var	boolean			$loadedFromSources	Flag: routes have been loaded from a source */
	protected bool $loadedFromSources	= FALSE;

	/** @var	integer			$batchLevel		Depth of nested batches, 0 if not in batch mode */
	protected int $batchLevel	= 0;

	public function __construct()
	{
		$this->source	= new RegistrySource();
	}

	/**
	 *	@return		self
	 */
	public static function create(): self
	{
		return new self();
	}

	/**
	 *	Adds route to route registry by route object.
	 *	Saves to sources having autosave option, unless in batch mode.
	 *	@access		public
	 *	@param		Route		$route			Route object
	 *	@return		string		ID of added route
	 *	@throws		DomainException			if route is already registered by route ID
	 */
	public function add( Route $route ): string
	{
		$routeId	= $route->getId();
		if( array_key_exists( $routeId, $this->routes ) ){
			throw new DomainException( sprintf(
				'A route for method and pattern is already registered: %1$s %2$s',
				$route->getMethod(),
				$route->getPattern()
			) );
		}
		$routeName	= $route->getName();
		if( NULL !== $routeName && NULL !== $this->getByName( $routeName ) )
			throw new DomainException( 'A route with this name is already registered: '.$routeName );
		if( 'CLI' !== $route->getMethod() )
			Resolver::getRoutePatternParts( $route );
		$this->routes[$routeId]	= $route;
		if( self::STATUS_LOADING !== $this->status ){										//  route added by user, not by loading source
			$this->status	= self::STATUS_CHANGED;
			$this->saveToSources();
		}
		return $routeId;
	}

	/**
	 *	Runs callback in batch mode: added or removed routes are saved to sources once at the end.
	 *	Sources are saved even if callback throws an exception, to stay in sync with the routes in registry.
	 *	Batches can be nested, saving is done at the end of the outermost batch.
	 *	@access		public
	 *	@param		callable		$callback		Callback, receiving this registry
	 *	@return		self
	 *	@example
	 *	$registry->batch( function( Registry $registry ) use ( $routes ){
	 *		foreach( $routes as $route )
	 *			$registry->add( $route );
	 *	} );
	 */
	public function batch( callable $callback ): self
	{
		$this->beginBatch();
		try{
			$callback( $this );
		}
		finally{
			$this->endBatch();
		}
		return $this;
	}

	/**
	 *	Starts batch mode: adding or removing routes does not save to sources until endBatch is called.
	 *	Batches can be nested, saving is done at the end of the outermost batch.
	 *	Prefer method batch, which ends batch mode on exceptions, too.
	 *	@access		public
	 *	@return		self
	 */
	public function beginBatch(): self
	{
		$this->batchLevel++;
		return $this;
	}

	/**
	 *	Ends batch mode. Ending the outermost batch saves to sources, if routes have changed.
	 *	@access		public
	 *	@return		boolean		TRUE if routes have been saved to sources
	 *	@throws		LogicException		if not in batch mode
	 */
	public function endBatch(): bool
	{
		if( 0 === $this->batchLevel )
			throw new LogicException( 'Not in batch mode' );
		$this->batchLevel--;
		return $this->saveToSources();
	}

	/**
	 *	Indicates whether registry is in batch mode.
	 *	@access		public
	 *	@return		boolean
	 */
	public function isInBatch(): bool
	{
		return 0 < $this->batchLevel;
	}

	/**
	 *	Adds source to registry and loads routes, if not loaded from another source, yet.
	 *	Sources are understood as cascade of representations of the same set of routes,
	 *	so routes are loaded from the first source able to deliver them, see Registry\Source::load.
	 *	Example: Memcache (autosave) → collected JSON file (autosave) → folder of JSON files.
	 *	Having routes loaded, an added source will not be loaded, but may be saved to (autosave option).
	 *	Loading does not trigger saving to sources with autosave option,
	 *	so a source is not rewritten while being read. Sources before the loaded source are filled, though.
	 *	@param		RegistrySourceInterface		$source
	 *	@return		self
	 */
	public function addSource( RegistrySourceInterface $source ): self
	{
		$this->source->addSource( $source );
		$this->loadFromSources();
		return $this;
	}

	/**
	 *	Returns a route by its optional name.
	 *	@param	string	$name
	 *	@return	Route|NULL
	 *	@throws	DomainException	if multiple registered routes have the same name
	 */
	public function getByName( string $name ): ?Route
	{
		$match	= NULL;
		foreach( $this->routes as $route ){
			if( $route->getName() !== $name )
				continue;
			if( NULL !== $match )
				throw new DomainException( 'Multiple routes have the same name: '.$name );
			$match	= $route;
		}
		return $match;
	}

	/**
	 *	Return routes map.
	 *	@access		public
	 *	@return		Route[]
	 */
	public function index(): array
	{
		return $this->routes;
	}

	/**
	 *	Returns list of routes (from all registered source) matching controller
	 *	@access		public
	 *	@param		string		$controller		Class name of controller
	 *	@return		array  		List of found routes
	 */
	public function indexByController( string $controller ): array
	{
		return array_filter( $this->routes, function( $route ) use ( $controller ) {
			return $route->getController() === $controller;
		} );
	}

	/**
	 *	Removes a route from route registry by its ID.
	 *	Saves to sources having autosave option, unless in batch mode.
	 *	@access		public
	 *	@param		string		$routeId		ID of route
	 *	@param		boolean		$strict			Throw exception if route ID is invalid
	 *	@return		boolean		TRUE is route existed and has been removed
	 *	@throws		DomainException				if route ID has not been found in registry (strict mode only)
	 */
	public function remove( string $routeId, bool $strict = TRUE ): bool
	{
		if( array_key_exists( $routeId, $this->routes ) ){
			unset( $this->routes[$routeId] );
			$this->status = self::STATUS_CHANGED;
			$this->saveToSources();
			return TRUE;
		}
		if( $strict )
			throw new DomainException( 'No route found for this route ID' );
		return FALSE;
	}

	/*  --  PROTECTED  --  */

	/**
	 *	Loads routes from sources, if not loaded, yet.
	 *	@access		protected
	 *	@param		boolean		$forceFreshLoad		Flag: drop current routes and load again
	 *	@return		boolean		TRUE if routes have been loaded from a source
	 */
	protected function loadFromSources( bool $forceFreshLoad = FALSE ): bool
	{
		if( $this->loadedFromSources && !$forceFreshLoad )
			return FALSE;
		if( $forceFreshLoad )
			$this->routes	= [];
		$pendingChanges	= self::STATUS_CHANGED === $this->status;								//  e.g. routes added in batch mode before
		$this->status	= self::STATUS_LOADING;
		try{
			$this->loadedFromSources	= 0 <= $this->source->load( $this );
		}
		finally{
			$this->status	= $pendingChanges ? self::STATUS_CHANGED : self::STATUS_CLEAN;
		}
		return $this->loadedFromSources;
	}

	/**
	 *	Saves routes to sources having autosave option, if routes have changed and not in batch mode.
	 *	On failure, routes stay marked as changed, so saving will be tried again on next change or end of batch.
	 *	@access		protected
	 *	@param		boolean		$forceFreshSave		Flag: save even if routes have not changed (not in batch mode, though)
	 *	@return		boolean		TRUE if routes have been saved
	 *	@throws		Throwable	if saving to a source failed
	 */
	protected function saveToSources( bool $forceFreshSave = FALSE ): bool
	{
		if( $this->isInBatch() )
			return FALSE;
		if( self::STATUS_CHANGED !== $this->status && !$forceFreshSave )
			return FALSE;
		$this->status	= self::STATUS_SAVING;
		try{
			$this->source->save( $this );
		}
		catch( Throwable $e ){
			$this->status	= self::STATUS_CHANGED;
			throw $e;
		}
		$this->status	= self::STATUS_CLEAN;
		return TRUE;
	}
}
