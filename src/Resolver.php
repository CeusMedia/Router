<?php
declare(strict_types=1);

/**
 *	Resolver of request paths into routes registered in a route registry.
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

use CeusMedia\Router\Route\PatternPart;
use CeusMedia\Router\Route\PatternParser;
use InvalidArgumentException;

/**
 *	Resolver of request paths into routes registered in a route registry.
 *	Routes are tried ordered by priority, the first matching route is returned as augmented clone.
 *
 *	@category		Library
 *	@package		CeusMedia_Router
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 *	@copyright		2016-2026 Christian Würker
 *	@license		https://www.gnu.org/licenses/gpl-3.0.txt GPL 3
 *	@link			https://github.com/CeusMedia/Router
 */
class Resolver
{
	/** @var	Registry		$registry		Registry instance */
	protected Registry $registry;

	/** @var	array<string,string>	$regExpCache	Map of regular expressions by route method and pattern */
	protected static array $regExpCache	= [];

	/**
	 *	Splits route pattern into pattern part objects, noting arguments and optional arguments.
	 *	@static
	 *	@access		public
	 *	@param		Route		$route		Route object
	 *	@return		list<PatternPart>
	 */
	public static function getRoutePatternParts( Route $route ): array
	{
		if( 'CLI' === $route->getMethod() ){
			$parts	= self::getRoutePatternPartsForCli( $route );
		}
		else{
			$parts	= PatternParser::parse( $route );
		}
		return $parts;
	}

	/**
	 *	Constructor.
	 *	@access		public
	 *	@param		Registry	$registry		Route registry object
	 *	@return		void
	 */
	public function __construct( Registry $registry )
	{
		$this->registry	= $registry;
	}

	/**
	 *	Indicates whether a route can be resolved by path and method.
	 *	@access		public
	 *	@param		string		$path			Path to resolve, without query string
	 *	@param		string		$method			Request method (GET|POST|PUT|PATCH|DELETE|…|CLI)
	 *	@return		boolean
	 */
	public function hasRouteForPath( string $path, string $method = 'GET' ): bool
	{
		try{
			return (bool) $this->resolve( $path, $method, TRUE );
		}
		catch( ResolverException ){
			return FALSE;
		}
	}

	/**
	 *	Tries to resolve a given path on a given HTTP method into a route.
	 *	Iterates registered routes and matches given path against route pattern, if HTTP method applies.
	 *	Having a matching route, this route will be returned augmented by parsed arguments.
	 *	Otherwise, a custom exception will be thrown having strict mode enabled (default).
	 *	In non-strict mode the returned value will be NULL.
	 *	Argument values are taken from the path as given, they are NOT URL-decoded.
	 *	Resolve the encoded path and decode the argument values afterward (e.g. rawurldecode), if needed.
	 *	Decoding the path before would break on encoded whitespace or slashes within argument values.
	 *	@access		public
	 *	@param		string		$path			Path to resolve
	 *	@param		string		$method			HTTP method used
	 *	@param		boolean		$strict			Throw exception if not resolvable, otherwise return NULL
	 *	@return		Route|null					Route object with inserted arguments
	 *	@phpstan-return	($strict is true ? Route : Route|null)
	 *	@throws		ResolverException			if path is not a resolvable route
	 */
	public function resolve( string $path, string $method = "GET", bool $strict = TRUE ): ?Route
	{
		Log::debug( 'Router Resolver: resolve path: '.$path );
		if( $method === 'CLI' ){
			$delimiter	= ' ';
		}
		else{
			$delimiter	= '/';
			$path		= '/'.$path;
			self::regExpReplaceInString( "@^/+@", "/", $path );
		}
		$partsPath	= explode( $delimiter, $path );													//  split path into parts
		Log::debug( '> path parts:', $partsPath );
		$method		= strtoupper( $method );
		foreach( self::orderRoutesByPriority( array_values( $this->registry->index() ) ) as $route ){
			if( !$route->isMethod( $method ) )														//  method is not matching
				continue;
			if( !in_array( $method, $route->supportedMethods, TRUE ) )								//  method is not supported, e.g. on wildcard route
				continue;

			$pattern	= self::getRoutePatternRegExp( $route );
			Log::debug( '> try pattern: '.$pattern );
			if( preg_match( '@^'.$pattern.'$@U', $path ) !== 1 )									//  path is not matching route pattern
				continue;

			$partsPattern	= self::getRoutePatternParts( $route );
			Log::debug( '> pattern parts:', $partsPattern );
			if( 'CLI' !== $method ){
				$arguments	= self::matchWebRouteParts( $partsPath, $partsPattern );
				if( NULL === $arguments )
					continue;
				$resolvedRoute	= clone( $route );
				$resolvedRoute->setArguments( $arguments );
				$resolvedRoute->setMethod( $method );
				return $resolvedRoute;
			}

			if( count( $partsPath ) > count( $partsPattern ) )										//  path has more parts than route pattern
				continue;

			$matched	= TRUE;
			foreach( $partsPattern as $nr => $part ){
				if( $part->argument ){																//  part is an argument
					if( !$part->optional && !isset( $partsPath[$nr] ) ){							//  argument is mandatory but not set
						$matched	= FALSE;
						break;
					}
				}
				else if( '' !== trim( $part->key ) ){												//  part is a static path part
					if( ( $partsPath[$nr] ?? NULL ) !== $part->key ){								//  path part is not equal
						$matched	= FALSE;
						break;
					}
				}
				$part->value	= $partsPath[$nr] ?? NULL;
			}
			if( !$matched )
				continue;

			$arguments	= [];
			foreach( $partsPattern as $nr => $part )
				if( $part->argument )
					$arguments[$part->key]	= is_string( $part->value ) ? $part->value : NULL;

			$resolvedRoute	= clone( $route );														//  avoid changes in original router registry object
			$resolvedRoute->setArguments( $arguments );												//  augment route by values for arguments in pattern
			$resolvedRoute->setMethod( $method );													//  specify used HTTP method
			return $resolvedRoute;																	//  return augmented route object clone
		}
		if( $strict )
			throw new ResolverException( 'Route is not resolvable' );
		return NULL;
	}

	/**
	 *	Reports overlapping routes and routes fully shadowed by earlier, higher-priority entries.
	 *	@param	array<array-key,Route>	$routes
	 *	@return	list<array{type:string,route:Route,conflictsWith:Route}>
	 */
	public static function analyzeRoutes( array $routes ): array
	{
		$ordered		= self::orderRoutesByPriority( array_values( $routes ) );
		$diagnostics	= [];
		foreach( $ordered as $index => $route ){
			if( 'CLI' === $route->getMethod() )
				continue;
			/** @var list<PatternPart> $routeParts */
			$routeParts	= PatternParser::parse( $route );
			/** @var list<list<PatternPart>> $routeVariants */
			$routeVariants	= self::getRoutePatternVariants( $routeParts );
			$earlierRoutes	= array_values( array_slice( $ordered, 0, $index ) );
			foreach( $earlierRoutes as $previous ){
				if( 'CLI' === $previous->getMethod() || !self::methodsOverlap( $previous, $route ) )
					continue;
				/** @var list<PatternPart> $previousParts */
				$previousParts	= PatternParser::parse( $previous );
				/** @var list<list<PatternPart>> $previousVariants */
				$previousVariants	= self::getRoutePatternVariants( $previousParts );
				$overlap			= FALSE;
				$isCovered			= TRUE;
				foreach( $routeVariants as $routeVariant ){
					/** @var list<PatternPart> $routeVariant */
					$variantCovered	= FALSE;
					foreach( $previousVariants as $previousVariant ){
						/** @var list<PatternPart> $previousVariant */
						$relation	= self::compareRoutePatternVariants( $previousVariant, $routeVariant );
						$overlap	= $overlap || 'none' !== $relation;
						$variantCovered	= $variantCovered || 'covered' === $relation;
					}
					$isCovered	= $isCovered && $variantCovered;
				}
				if( $overlap )
					$diagnostics[]	= [
						'type' => $isCovered ? 'unreachable' : 'ambiguous',
						'route' => $route,
						'conflictsWith' => $previous,
					];
			}
		}
		return $diagnostics;
	}

	/** @param list<PatternPart> $parts @return list<list<PatternPart>> */
	protected static function getRoutePatternVariants( array $parts ): array
	{
		if( isset( $parts[0] ) && !$parts[0]->argument && '' === $parts[0]->key )
			array_shift( $parts );
		if( [] !== $parts && !$parts[array_key_last( $parts )]->argument && '' === $parts[array_key_last( $parts )]->key )
			array_pop( $parts );
		$variants	= [$parts];
		while( [] !== $parts && $parts[array_key_last( $parts )]->optional ){
			array_pop( $parts );
			$variants[]	= $parts;
		}
		return $variants;
	}

	/**
	 *	@param	list<PatternPart>	$first
	 *	@param	list<PatternPart>	$second
	 */
	protected static function compareRoutePatternVariants( array $first, array $second ): string
	{
		$firstCount	= count( $first );
		$secondCount	= count( $second );
		$limit		= min( $firstCount, $secondCount );
		$covered	= TRUE;
		for( $index = 0; $index < $limit; $index++ ){
			$a	= $first[$index];
			$b	= $second[$index];
			if( $a->catchAll ){
				/** @var list<PatternPart> $remainingParts */
				$remainingParts	= array_values( array_slice( $second, $index ) );
				return self::compareCatchAll( $a, $remainingParts );
			}
			if( $b->catchAll )
				return 'overlap';
			if( !$a->argument && !$b->argument ){
				if( $a->key !== $b->key )
					return 'none';
			}
			else if( !self::routePartsOverlap( $a, $b ) )
				return 'none';
			if( !self::routePartCovers( $a, $b ) )
				$covered	= FALSE;
		}
		if( $firstCount !== $secondCount )
			return 'none';
		return $covered ? 'covered' : 'overlap';
	}

	protected static function routePartsOverlap( PatternPart $first, PatternPart $second ): bool
	{
		if( !$first->argument )
			return NULL === $second->constraint || 1 === preg_match( '~\\A(?:'.$second->constraint.')\\z~u', $first->key );
		if( !$second->argument )
			return NULL === $first->constraint || 1 === preg_match( '~\\A(?:'.$first->constraint.')\\z~u', $second->key );
		return TRUE;
	}

	protected static function routePartCovers( PatternPart $first, PatternPart $second ): bool
	{
		if( !$first->argument )
			return !$second->argument && $first->key === $second->key;
		if( NULL === $first->constraint )
			return TRUE;
		if( !$second->argument )
			return 1 === preg_match( '~\\A(?:'.$first->constraint.')\\z~u', $second->key );
		return $first->constraint === $second->constraint;
	}

	/** @param list<PatternPart> $parts */
	protected static function compareCatchAll( PatternPart $catchAll, array $parts ): string
	{
		if( NULL === $catchAll->constraint )
			return 'covered';
		if( [] === $parts )
			return 'covered';
		if( 1 === count( $parts ) && $parts[0]->catchAll && $parts[0]->constraint === $catchAll->constraint )
			return 'covered';
		foreach( $parts as $part )
			if( $part->argument )
				return 'overlap';
		$value	= implode( '/', array_map( static fn( PatternPart $part ): string => $part->key, $parts ) );
		return 1 === preg_match( '~\\A(?:'.$catchAll->constraint.')\\z~u', $value ) ? 'covered' : 'none';
	}

	protected static function methodsOverlap( Route $first, Route $second ): bool
	{
		$firstMethods	= preg_split( '/[|,]/', strtoupper( $first->getMethod() ) );
		$secondMethods	= preg_split( '/[|,]/', strtoupper( $second->getMethod() ) );
		if( FALSE === $firstMethods || FALSE === $secondMethods )
			return FALSE;
		return in_array( '*', $firstMethods, TRUE ) || in_array( '*', $secondMethods, TRUE ) || [] !== array_intersect( $firstMethods, $secondMethods );
	}

	/**
	 *	@param	list<string>			$pathParts
	 *	@param	list<PatternPart>	$patternParts
	 *	@return	array<string,string|NULL>|NULL
	 */
	protected static function matchWebRouteParts( array $pathParts, array $patternParts ): ?array
	{
		$hasCatchAll	= FALSE;
		foreach( $patternParts as $part )
			$hasCatchAll	= $hasCatchAll || $part->catchAll;
		if( !$hasCatchAll && count( $pathParts ) > count( $patternParts ) )
			return NULL;

		$arguments	= [];
		foreach( $patternParts as $index => $part ){
			if( !$part->argument ){
				if( '' !== trim( $part->key ) && ( $pathParts[$index] ?? NULL ) !== $part->key )
					return NULL;
				continue;
			}
			if( $part->catchAll ){
				$values	= array_slice( $pathParts, $index );
				$value	= [] === $values ? NULL : implode( '/', $values );
				if( '' === $value )
					$value	= NULL;
			}
			else{
				$value	= $pathParts[$index] ?? NULL;
				if( '' === $value )
					$value	= NULL;
			}
			if( NULL === $value && !$part->optional )
				return NULL;
			if( NULL !== $value && NULL !== $part->constraint && 1 !== preg_match( '~\\A(?:'.$part->constraint.')\\z~u', $value ) )
				return NULL;
			$arguments[$part->key]	= NULL !== $value ? $value : ( $part->hasDefault ? (string) $part->default : NULL );
		}
		return $arguments;
	}

	//  --  PROTECTED  --  //

	/**
	 *	@access		protected
	 *	@static
	 *	@param		Route		$route
	 *	@return		list<PatternPart>
	 */
	protected static function getRoutePatternPartsForCli( Route $route ): array
	{
		$parts	= [];
		foreach( explode( " ", $route->getPattern() ) as $part ){
			$item	= new PatternPart();
			if( preg_match( "@\(:.+\)@U", $part ) > 0 ){									//  optional argument found
				$part			= substr( $part, 1, -1 );							//  cut argument key
				$item->optional	= TRUE;															//  note that is optional
			}
			if( str_starts_with( $part, ":" ) ){												//  argument found
				$part			= substr( $part, 1 );										//  cut argument key
				$item->argument	= TRUE;															//  note that is argument
			}
			$item->key	= $part;
			$parts[]	= $item;																//  prepare route pattern part object
		}
		return $parts;
	}

	/**
	 *	@access		protected
	 *	@static
	 *	@param		Route		$route
	 *	@return		list<PatternPart>
	 */
	protected static function getRoutePatternPartsForWeb( Route $route ): array
	{
		$parts	= [];
		foreach( explode( "/", $route->getPattern() ) as $part ){
			$item	= new PatternPart();
			if( preg_match( "@\(:.+\)@U", $part ) > 0 ){									//  optional argument found
				$part			= substr( $part, 1, -1 );							//  cut argument key
				$item->optional	= TRUE;															//  note that is optional
			}
			if( str_starts_with( $part, ":" ) ){												//  argument found
				$part			= substr( $part, 1 );										//  cut argument key
				$item->argument	= TRUE;															//  note that is argument
			}
			$item->key	= $part;
			$parts[]	= $item;																//  prepare route pattern part object
		}
		return $parts;
	}

	/**
	 *	Builds regular expression (without delimiters and anchors) for a route pattern.
	 *	Static pattern parts are quoted, so regex characters (like . + ?) are matched literally.
	 *	Arguments are replaced by placeholders, optional ones (or having a default) may be missing.
	 *	The regular expression is meant to be used with delimiter @.
	 *	Built expressions are cached by route method, pattern and names of arguments having a default.
	 *	@access		protected
	 *	@static
	 *	@param		Route		$route
	 *	@return		string
	 */
	protected static function getRoutePatternRegExp( Route $route ): string
	{
		$key	= $route->getMethod().'::'.$route->getPattern();
		if( [] !== $route->getDefaults() )										//  arguments having a default are optional
			$key	.= '::'.implode( ',', array_keys( $route->getDefaults() ) );
		if( !array_key_exists( $key, self::$regExpCache ) )
			self::$regExpCache[$key]	= self::buildRoutePatternRegExp( $route );
		return self::$regExpCache[$key];
	}

	/**
	 *	Builds regular expression for a route pattern, see getRoutePatternRegExp.
	 *	@access		protected
	 *	@static
	 *	@param		Route		$route
	 *	@return		string
	 */
	protected static function buildRoutePatternRegExp( Route $route ): string
	{
		if( 'CLI' !== $route->getMethod() )
			return self::getRoutePatternRegExpForWeb( $route );
		$parts	= [];
		foreach( explode( ' ', $route->getPattern() ) as $part ){
			if( 1 === preg_match( '@^\(:.+\)$@', $part ) )											//  optional argument
				$parts[]	= '(\S+)?';
			else if( str_starts_with( $part, ':' ) )												//  mandatory argument
				$parts[]	= '\S+';
			else																					//  static part
				$parts[]	= preg_quote( $part, '@' );
		}
		return implode( '(\s+)?', $parts );
	}

	/**
	 *	Builds regular expression for a route pattern of a web request.
	 *	@access		protected
	 *	@static
	 *	@param		Route		$route
	 *	@return		string
	 */
	protected static function getRoutePatternRegExpForWeb( Route $route ): string
	{
		$parts		= PatternParser::parse( $route );
		$first		= array_shift( $parts );
		if( NULL === $first )
			return '';
		$regExp		= preg_quote( $first->key, '@' );
		$lastIndex	= count( $parts ) - 1;
		foreach( $parts as $index => $part ){
			if( $part->catchAll )
				$regExp	.= '(?:/.*)?';
			else if( $part->argument && $part->optional )
				$regExp	.= '(?:/[^/]+)?';
			else if( $part->argument )
				$regExp	.= '/[^/]+';
			else if( '' === $part->key && $index === $lastIndex )
				$regExp	.= '/?';
			else
				$regExp	.= '/'.preg_quote( $part->key, '@' );
		}
		return $regExp;
	}

	/**
	 *	Replaces matches of regular expression in string, given by reference.
	 *	@access		protected
	 *	@static
	 *	@param		string		$regExp
	 *	@param		string		$replace
	 *	@param		string		$string
	 *	@return		void
	 *	@throws		InvalidArgumentException	if replacement failed
	 */
	protected static function regExpReplaceInString( string $regExp, string $replace, string & $string ): void
	{
		$result	= preg_replace( $regExp, $replace, $string );
		if( $result === NULL )
			throw new InvalidArgumentException( 'Error on replace of regex in pattern' );
		$string	= $result;
	}

	/**
	 *	@access		protected
	 *	@static
	 *	@param		list<Route>	$routes		List of registered routes
	 *	@return		list<Route>	List of registered routes, ordered by priority
	 */
	protected static function orderRoutesByPriority( array $routes ): array
	{
		$map	= [];
		foreach( array_keys( Route::PRIORITY_KEYS ) as $priority )
			$map[$priority]	= [];

		foreach( $routes as $route )
			$map[$route->getPriority()][]	= $route;
		$map	= array_filter( $map );
		return array_merge( ...$map );
	}
}
