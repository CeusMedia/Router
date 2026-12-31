<?php
declare(strict_types=1);

/**
 *	Route definition, mapping a request pattern to a controller action, an event or a forward target.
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

use DomainException;
use InvalidArgumentException;
use RangeException;

/**
 *	Route definition, mapping a request pattern to a controller action, an event or a forward target.
 *	A pattern consists of static parts and arguments (:name), which can be optional ((:name)).
 *	Web patterns are separated by slashes, CLI patterns by spaces.
 *
 *	@category		Library
 *	@package		CeusMedia_Router
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 *	@copyright		2016-2022 Christian Würker
 *	@license		https://www.gnu.org/licenses/gpl-3.0.txt GPL 3
 *	@link			https://github.com/CeusMedia/Router
 */
class Route
{
	const int MODE_UNKNOWN			= 0;
	const int MODE_CONTROLLER		= 1;
	const int MODE_EVENT			= 2;
	const int MODE_FORWARD			= 3;

	const string MODE_KEY_UNKNOWN		= 'unknown';
	const string MODE_KEY_CONTROLLER	= 'controller';
	const string MODE_KEY_EVENT		= 'event';
	const string MODE_KEY_FORWARD		= 'forward';

	const array MODES_BY_KEYS			= [
		self::MODE_KEY_UNKNOWN		=> self::MODE_UNKNOWN,
		self::MODE_KEY_CONTROLLER	=> self::MODE_CONTROLLER,
		self::MODE_KEY_EVENT		=> self::MODE_EVENT,
		self::MODE_KEY_FORWARD		=> self::MODE_FORWARD,
	];

	const array MODE_KEYS				= [
		self::MODE_UNKNOWN		=> self::MODE_KEY_UNKNOWN,
		self::MODE_CONTROLLER	=> self::MODE_KEY_CONTROLLER,
		self::MODE_EVENT		=> self::MODE_KEY_EVENT,
		self::MODE_FORWARD		=> self::MODE_KEY_FORWARD,
	];

	const int PRIORITY_EARLIEST		= 1;
	const int PRIORITY_EARLIER		= 2;
	const int PRIORITY_NORMAL		= 3;
	const int PRIORITY_LATER		= 4;
	const int PRIORITY_LATEST		= 5;

	const string PRIORITY_KEY_EARLIEST		= 'earliest';
	const string PRIORITY_KEY_EARLIER		= 'earlier';
	const string PRIORITY_KEY_NORMAL		= 'normal';
	const string PRIORITY_KEY_LATER		= 'later';
	const string PRIORITY_KEY_LATEST		= 'latest';

	const array PRIORITIES_BY_KEYS			= [
		self::PRIORITY_KEY_EARLIEST		=> self::PRIORITY_EARLIEST,
		self::PRIORITY_KEY_EARLIER		=> self::PRIORITY_EARLIER,
		self::PRIORITY_KEY_NORMAL		=> self::PRIORITY_NORMAL,
		self::PRIORITY_KEY_LATER		=> self::PRIORITY_LATER,
		self::PRIORITY_KEY_LATEST		=> self::PRIORITY_LATEST,
	];

	const array PRIORITY_KEYS			= [
		self::PRIORITY_EARLIEST		=> self::PRIORITY_KEY_EARLIEST,
		self::PRIORITY_EARLIER		=> self::PRIORITY_KEY_EARLIER,
		self::PRIORITY_NORMAL		=> self::PRIORITY_KEY_NORMAL,
		self::PRIORITY_LATER		=> self::PRIORITY_KEY_LATER,
		self::PRIORITY_LATEST		=> self::PRIORITY_KEY_LATEST,
	];

	/** @var	string				$method				Request method of route */
	protected string $method		= 'GET';

	/** @var	integer				$mode				Mode of route: 1:controller, 2:event: 3: forward */
	protected int $mode				= self::MODE_UNKNOWN;

	/** @var	string				$pattern			Request pattern, e.g. /user/:id/(:tab) or "user show :id" for CLI */
	protected string $pattern		= '';

	/** @var	string|NULL			$name				Optional route name for reverse routing */
	protected ?string $name			= NULL;

	/** @var	string				$controller			Controller class attached to route */
	protected string $controller	= '';

	/** @var	string				$action				Action if controller attached to route */
	protected string $action		= '';

	/** @var	array<string,string|NULL>	$arguments	Map of argument values by argument keys, NULL for unset optional arguments */
	protected array $arguments		= [];

	/** @var	array<string,string|int|float|NULL>	$defaults	Default values for optional route arguments */
	protected array $defaults		= [];

	/** @var	array<string,string>		$constraints	Regular expressions for route arguments */
	protected array $constraints		= [];

	/** @var	array<array-key,string>	$roles			List of role keys to limit route access to, empty means no limits */
	protected array $roles			= [];

	/** @var	array<string,mixed>	$meta				Additional information for consumers, e.g. ['public' => TRUE, 'rateLimit' => 'auth'] */
	protected array $meta			= [];

	/** @var	?Route				$origin				Route this route has been derived from, if any */
	protected ?Route $origin		= NULL;

	/** @var	int					$priority			Resolver priority: 1:earliest, 2:earlier, 3:normal, 4:later, 5:latest */
	protected int $priority			= self::PRIORITY_NORMAL;

	/** @var	string				$target				Target address for route of type "forward" */
	protected string $target		= '';

	/** @var	array				$supportedMethods	Allowed request methods */
	public array $supportedMethods		= [
		'CLI',
		'GET',
		'HEAD',
		'POST',
		'PUT',
		'PATCH',
		'DELETE',
		'OPTIONS',
	];

	#[\NoDiscard]
	public static function getModeFromKey( string $mode, bool $strict = TRUE ): int
	{
		$mode	= strtolower( $mode );
		if( array_key_exists( $mode, self::MODES_BY_KEYS ) )
			return self::MODES_BY_KEYS[$mode];
		if( $strict )
			throw new RangeException( 'Invalid mode key: '.$mode );
		return self::MODE_UNKNOWN;
	}

	#[\NoDiscard]
	public static function getModeKey( int $mode, bool $strict = TRUE ): string
	{
		if( array_key_exists( $mode, self::MODE_KEYS) )
			return self::MODE_KEYS[$mode];
		if( $strict )
			throw new RangeException( 'Invalid mode: '.$mode );
		return self::MODE_KEY_UNKNOWN;
	}

	#[\NoDiscard]
	public static function getPriorityFromKey( string $priority ): int
	{
		$key	= strtolower( trim( $priority ) );
		if( array_key_exists( $key, self::PRIORITIES_BY_KEYS ) )
			return self::PRIORITIES_BY_KEYS[$key];
		throw new RangeException( 'Invalid priority key: '.$priority );
	}

	/**
	 *	@param		int			$priority
	 *	@return		string
	 *	@throws		RangeException		if priority is not supported (= within [1-5])
	 */
	#[\NoDiscard]
	public static function getPriorityKey( int $priority ): string
	{
		if( array_key_exists( $priority, self::PRIORITY_KEYS ) )
			return self::PRIORITY_KEYS[$priority];
		throw new RangeException( 'Invalid priority: '.$priority );
	}

	/**
	 *	Constructor.
	 *	@access		public
	 *	@param		string			$pattern		Request pattern
	 *	@param		string|NULL		$method			Request method(s), default: GET
	 *	@param		int|NULL		$mode			Mode as one of Route::MODE_*, default: MODE_UNKNOWN
	 *	@throws		DomainException				if given method is not supported
	 *	@throws		RangeException				if given mode is invalid
	 *	@throws		InvalidArgumentException	if pattern contains whitespace (non-CLI only)
	 */
	public function __construct( string $pattern, ?string $method = NULL, ?int $mode = NULL )
	{
		if( !is_null( $method ) )
			$this->setMethod( $method );
		if( !is_null( $mode ) )
			$this->setMode( $mode );
		$this->setPattern( $pattern );
	}

	public function getAction(): string
	{
		return $this->action;
	}

	/**
	 *	Returns map of argument values, set by resolver from request path.
	 *	@access		public
	 *	@return		array<string,string|NULL>
	 */
	public function getArguments(): array
	{
		return $this->arguments;
	}

	public function getController(): string
	{
		return $this->controller;
	}

	/**
	 *	@return	array<string,string>
	 */
	public function getConstraints(): array
	{
		return $this->constraints;
	}

	/**
	 *	Returns ID of route, built from method(s) and pattern.
	 *	The order of methods does not matter, so GET,POST and POST,GET result in the same ID.
	 *	@access		public
	 *	@return		string
	 */
	public function getId(): string
	{
		$methods	= explode( ',', $this->method );
		sort( $methods );
		return md5( join( ',', $methods ).'::'.$this->pattern );
	}

	public function getMethod(): string
	{
		return $this->method;
	}

	public function getName(): ?string
	{
		return $this->name;
	}

	/**
	 *	@return	array<string,string|int|float|NULL>
	 */
	public function getDefaults(): array
	{
		return $this->defaults;
	}

	public function getMode(): int
	{
		return $this->mode;
	}

	public function getOrigin(): ?Route
	{
		return $this->origin;
	}

	public function getPattern(): string
	{
		return $this->pattern;
	}

	public function getPriority(): int
	{
		return $this->priority;
	}

	/**
	 *	@return		array<array-key,string>
	 */
	public function getRoles(): array
	{
		return $this->roles;
	}

	/**
	 *	Returns all meta information or the value of one key.
	 *	The router only carries meta information, consumers (e.g. a REST server) interpret it.
	 *	@param		string|NULL		$key		Key of meta information, NULL for all
	 *	@param		mixed			$default	Value if key is not set
	 *	@return		mixed
	 */
	public function getMeta( ?string $key = NULL, mixed $default = NULL ): mixed
	{
		if( NULL === $key )
			return $this->meta;
		return array_key_exists( $key, $this->meta ) ? $this->meta[$key] : $default;
	}

	public function hasMeta( string $key ): bool
	{
		return array_key_exists( $key, $this->meta );
	}

	/**
	 *	Get target address for route of type "forward".
	 *	@access		public
	 *	@return		string
	 */
	public function getTarget(): string
	{
		return $this->target;
	}

	public function isMethod( string $method ): bool
	{
		if( $this->method === '*' )
			return TRUE;
		$methods	= explode( ',', $this->method );
		return in_array( strtoupper( $method ), $methods, TRUE );
	}

	/**
	 *	Sets name of controller method to call.
	 *	@access		public
	 *	@param		string		$action			Name of method to call on controller class
	 *	@return		Route
	 *	@throws		InvalidArgumentException	if action is not a valid method name
	 */
	public function setAction( string $action ): self
	{
		if( preg_match( '/^(_|[a-z0-9])+$/i', $action ) === 0 )
			throw new InvalidArgumentException( 'Action must be a valid method name' );
		$this->action		= $action;
		return $this;
	}

	/**
	 *	Sets map of argument values, usually set by resolver from request path.
	 *	@access		public
	 *	@param		array<string,string|NULL>	$arguments		Map of argument values by argument keys
	 *	@return		Route
	 */
	public function setArguments( array $arguments ): self
	{
		$this->arguments	= $arguments;
		return $this;
	}

	/**
	 *	Sets regular-expression constraints for named route arguments.
	 *	@param	array<array-key,mixed>	$constraints
	 *	@return	self
	 */
	public function setConstraints( array $constraints ): self
	{
		$validConstraints	= [];
		foreach( $constraints as $name => $constraint ){
			if( !is_string( $name ) || 1 !== preg_match( '/^[a-zA-Z_][a-zA-Z0-9_]*$/', $name ) )
				throw new InvalidArgumentException( 'Route constraint names must be valid parameter names' );
			if( !is_string( $constraint ) || '' === $constraint || FALSE === @preg_match( '~\\A(?:'.$constraint.')\\z~u', '' ) )
				throw new InvalidArgumentException( 'Route constraint must be a valid regular expression: '.$name );
			$validConstraints[$name]	= $constraint;
		}
		$this->constraints	= $validConstraints;
		return $this;
	}

	/**
	 *	Sets default values for named route arguments.
	 *	@param	array<array-key,mixed>	$defaults
	 *	@return	self
	 */
	public function setDefaults( array $defaults ): self
	{
		$validDefaults	= [];
		foreach( $defaults as $name => $default ){
			if( !is_string( $name ) || 1 !== preg_match( '/^[a-zA-Z_][a-zA-Z0-9_]*$/', $name ) )
				throw new InvalidArgumentException( 'Route default names must be valid parameter names' );
			if( !is_string( $default ) && !is_int( $default ) && !is_float( $default ) && NULL !== $default )
				throw new InvalidArgumentException( 'Route defaults must be strings, numbers or null' );
			$validDefaults[$name]	= $default;
		}
		$this->defaults	= $validDefaults;
		return $this;
	}

	/**
	 *	Sets controller class to call.
	 *	@access		public
	 *	@param		string		$controller		Class name of controller, may be namespaced
	 *	@return		Route
	 *	@throws		InvalidArgumentException	if controller is not a valid class name
	 */
	public function setController( string $controller ): self
	{
		if( preg_match( '/^(_|\\\|[a-z0-9])+$/i', $controller ) === 0 )
			throw new InvalidArgumentException( 'Controller must be a valid class name' );
		$this->controller	= $controller;
		return $this;
	}

	/**
	 *	Sets request method(s), separated by comma or pipe, or * for any method.
	 *	@access		public
	 *	@param		string		$method			Method(s), e.g. GET or GET,POST or CLI or *
	 *	@return		Route
	 *	@throws		DomainException			if given method is invalid or not supported
	 */
	public function setMethod( string $method ): self
	{
		$validMethods	= [];
		$methods		= preg_split( '/\s*(,|\|)\s*/', strtoupper( trim( $method ) ) );
		if( $methods !== FALSE ){
			if( in_array( '*', $methods, TRUE ) )
				$validMethods	= array( '*' );
			else{
				foreach( $methods as $item ){
					if( strlen( trim( $item ) ) === 0 )
						continue;
					if( !in_array( $item, $this->supportedMethods, TRUE ) )
						throw new DomainException( 'Invalid method: '.$item );
					$validMethods[]	= $item;
				}
			}
			$this->method	= join( ',', $validMethods );
		}
		return $this;
	}

	/**
	 *	@param	string|NULL	$name	Optional route name for reverse routing
	 *	@return	self
	 *	@throws	InvalidArgumentException	if name is empty or contains whitespace
	 */
	public function setName( ?string $name ): self
	{
		if( NULL !== $name && ( '' === trim( $name ) || preg_match( '/\s/', $name ) > 0 ) )
			throw new InvalidArgumentException( 'Route name must not be empty or contain whitespace' );
		$this->name	= $name;
		return $this;
	}

	/**
	 *	Sets mode of route.
	 *	@access		public
	 *	@param		int			$mode			Mode as one of Route::MODE_*
	 *	@return		Route
	 *	@throws		RangeException			if given mode value is not a valid constant value
	 */
	public function setMode( int $mode ): self
	{
		(void) self::getModeKey( $mode );												//  validate only
		$this->mode	= $mode;
		return $this;
	}

	/**
	 *	Sets route this route has been derived from.
	 *	@access		public
	 *	@param		Route		$origin
	 *	@return		Route
	 */
	public function setOrigin( Route $origin ): self
	{
		$this->origin	= $origin;
		return $this;
	}

	/**
	 *	Sets request pattern.
	 *	Optional arguments are only allowed at the end of the pattern,
	 *	so an optional argument can only be followed by other optional arguments (or an ending slash).
	 *	@access		public
	 *	@param		string		$pattern		Request pattern, e.g. /user/:id/(:tab)
	 *	@return		Route
	 *	@throws		InvalidArgumentException	if pattern contains whitespace (non-CLI only)
	 *	@throws		InvalidArgumentException	if an optional argument is followed by a static part or mandatory argument
	 */
	public function setPattern( string $pattern ): self
	{
		if( $this->method !== 'CLI' && preg_match( '/\s/', $pattern ) > 0 )
			throw new InvalidArgumentException( 'Route pattern must not contain whitespace ('.$pattern.')' );
		self::checkOptionalArgumentsAtEnd( $pattern, 'CLI' === $this->method );
		$this->pattern		= $pattern;
		return $this;
	}

	/**
	 *	Sets resolver priority.
	 *	@access		public
	 *	@param		int			$priority		Priority as one of Route::PRIORITY_*
	 *	@return		Route
	 *	@throws		RangeException		if priority is not supported (= within [1-5])
	 */
	public function setPriority( int $priority ): self
	{
		(void) self::getPriorityKey( $priority );										//  validate only
		$this->priority		= $priority;
		return $this;
	}

	/**
	 *	Sets list of role keys to limit route access to, empty for no limits.
	 *	@access		public
	 *	@param		array<array-key,string>	$roles
	 *	@return		Route
	 */
	public function setRoles( array $roles ): self
	{
		$this->roles		= $roles;
		return $this;
	}

	/**
	 *	Sets meta information, replacing existing.
	 *	@param		array<string,mixed>		$meta
	 *	@return		self
	 */
	public function setMeta( array $meta ): self
	{
		$this->meta		= $meta;
		return $this;
	}

	/**
	 *	Set target address for route of type "forward".
	 *	@access		public
	 *	@param		string		$target
	 *	@return		Route
	 */
	public function setTarget( string $target ): self
	{
		$this->target	= $target;
		return $this;
	}

	/**
	 *	Checks that optional arguments are only followed by optional arguments.
	 *	An ending slash after an optional argument is allowed for web patterns.
	 *	@access		protected
	 *	@static
	 *	@param		string		$pattern		Request pattern
	 *	@param		bool		$isCli			Flag: pattern is CLI pattern, separated by whitespace
	 *	@return		void
	 *	@throws		InvalidArgumentException	if an optional argument is followed by a static part or mandatory argument
	 */
	protected static function checkOptionalArgumentsAtEnd( string $pattern, bool $isCli ): void
	{
		$parts		= $isCli ? preg_split( '/\s+/', trim( $pattern ) ) : explode( '/', $pattern );
		$parts		= FALSE === $parts ? [] : $parts;
		$lastIndex	= count( $parts ) - 1;
		$hasOptional	= FALSE;
		foreach( $parts as $index => $part ){
			if( 1 === preg_match( '/^\(:.+\)$/', $part ) ){
				$hasOptional	= TRUE;
				continue;
			}
			if( !$hasOptional || ( '' === $part && $index === $lastIndex ) )
				continue;
			throw new InvalidArgumentException( sprintf(
				'Optional arguments are only allowed at the end of route pattern, but "%s" follows in: %s',
				$part,
				$pattern
			) );
		}
	}

	/**
	 *	Returns route as array.
	 *	@access		public
	 *	@return		array
	 */
	public function toArray(): array
	{
		return [
			'id'			=> $this->getId(),
			'name'			=> $this->name,
			'mode'			=> $this->mode,
			'method'		=> $this->method,
			'pattern'		=> $this->pattern,
			'controller'	=> $this->controller,
			'action'		=> $this->action,
			'arguments'		=> $this->arguments,
			'defaults'		=> $this->defaults,
			'constraints'	=> $this->constraints,
			'roles'			=> $this->roles,
			'meta'			=> $this->meta,
			'origin'		=> $this->origin,
			'target'		=> $this->target,
			'priority'		=> $this->priority,
		];
	}
}
