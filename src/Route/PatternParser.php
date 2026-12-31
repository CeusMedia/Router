<?php
declare(strict_types=1);

namespace CeusMedia\Router\Route;

use CeusMedia\Router\Route;
use InvalidArgumentException;

class PatternParser
{
	/**
	 *	@param	Route	$route
	 *	@return	list<PatternPart>
	 *	@throws	InvalidArgumentException	if pattern, defaults or constraints are invalid
	 */
	public static function parse( Route $route ): array
	{
		$parts			= [];
		$segments		= explode( '/', $route->getPattern() );
		$constraints	= $route->getConstraints();
		$defaults		= $route->getDefaults();
		$argumentNames	= [];
		$lastIndex		= array_key_last( $segments );
		$defaultName	= NULL;
		foreach( $segments as $index => $segment ){
			$part	= new PatternPart();
			if( str_starts_with( $segment, '(:' ) && str_ends_with( $segment, ')' ) ){
				$segment		= substr( $segment, 1, -1 );
				$part->optional	= TRUE;
			}
			if( str_starts_with( $segment, ':' ) ){
				$name			= substr( $segment, 1 );
				$part->argument	= TRUE;
				$part->catchAll	= str_ends_with( $name, '*' );
				if( $part->catchAll ){
					$name			= substr( $name, 0, -1 );
					$part->optional	= TRUE;
					$lastNonEmptyIndex	= '' === $segments[$lastIndex] ? $lastIndex - 1 : $lastIndex;
					if( $index !== $lastNonEmptyIndex )
						throw new InvalidArgumentException( 'Catch-all route parameter must be the last path segment' );
				}
				if( 1 !== preg_match( '/^[a-zA-Z_][a-zA-Z0-9_]*$/', $name ) )
					throw new InvalidArgumentException( 'Invalid route parameter name: '.$name );
				if( in_array( $name, $argumentNames, TRUE ) )
					throw new InvalidArgumentException( 'Route parameter names must be unique: '.$name );
				$argumentNames[]	= $name;
				$part->key			= $name;
				$part->constraint	= $constraints[$name] ?? NULL;
				$part->hasDefault	= array_key_exists( $name, $defaults );
				$part->default		= $defaults[$name] ?? NULL;
				if( $part->hasDefault )
					$part->optional	= TRUE;
				if( $part->hasDefault && NULL !== $part->constraint && NULL !== $part->default && !self::matchesConstraint( (string) $part->default, $part->constraint ) )
					throw new InvalidArgumentException( 'Route default does not satisfy its constraint: '.$name );
			}
			else
				$part->key	= $segment;
			if( $part->hasDefault )
				$defaultName	= $part->key;
			else if( NULL !== $defaultName && !$part->optional && ( '' !== $segment || $index !== $lastIndex ) )	//  ending slash is allowed
				throw new InvalidArgumentException( sprintf(
					'Arguments having a default are only allowed at the end of route pattern, but "%s" follows "%s" in: %s',
					$segment,
					$defaultName,
					$route->getPattern()
				) );
			$parts[]	= $part;
		}
		foreach( array_keys( $constraints + $defaults ) as $name )
			if( !in_array( $name, $argumentNames, TRUE ) )
				throw new InvalidArgumentException( 'Route option refers to an unknown parameter: '.$name );
		return $parts;
	}

	protected static function matchesConstraint( string $value, string $constraint ): bool
	{
		return 1 === preg_match( '~\\A(?:'.$constraint.')\\z~u', $value );
	}
}