<?php /** @noinspection PhpMultipleClassDeclarationsInspection */
declare(strict_types=1);

/**
 *	JSON file route registry adapter.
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

use CeusMedia\Common\FS\File\JSON\Reader as JsonFileReader;
use CeusMedia\Common\FS\File\JSON\Writer as JsonFileWriter;
use CeusMedia\Router\Registry;
use CeusMedia\Router\Route;
use CeusMedia\Router\Route\Factory as RouteFactory;
use OutOfRangeException;
use UnexpectedValueException;
//use RuntimeException;

/**
 *	JSON file route registry adapter.
 *
 *	@category		Library
 *	@package		CeusMedia_Router_Registry_Source
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 *	@copyright		2016-2026 Christian Würker
 *	@license		https://www.gnu.org/licenses/gpl-3.0.txt GPL 3
 *	@link			https://github.com/CeusMedia/Router
 */
class JsonFile extends AbstractSource implements SourceInterface
{
	/**
	 *	@param		Registry		$registry
	 *	@return		int
	 */
	public function load( Registry $registry ): int
	{
		if( !file_exists( $this->resource ) )
			return -1;
//			throw new RuntimeException( 'JSON file "'.$this->resource.'" is not existing' );
		$counter	= 0;
		$data		= JsonFileReader::load( $this->resource );
		$factory	= new RouteFactory();
		foreach( (array) $data as $item ){
			if( !is_object( $item ) )
				throw new UnexpectedValueException( 'Route definition must be an object' );
			if( !isset( $item->pattern ) || !is_string( $item->pattern ) )
				throw new OutOfRangeException( 'Route set is missing pattern' );
			$options	= array(
				'method'		=> $item->method ?? NULL,
				'controller'	=> $item->controller ?? NULL,
				'action'		=> $item->action ?? NULL,
				'name'			=> $item->name ?? NULL,
				'defaults'		=> $item->defaults ?? [],
				'constraints'	=> $item->constraints ?? [],
			);
			if( isset( $item->mode ) ){
				if( !is_string( $item->mode ) )
					throw new UnexpectedValueException( 'Route mode must be a string' );
				if( strlen( trim( $item->mode ) ) > 0 )
					$options['mode']	= Route::getModeFromKey( $item->mode );
			}
			if( isset( $item->roles ) && is_array( $item->roles ) ){
				$roles	= [];
				foreach( $item->roles as $role ){
					if( !is_scalar( $role ) && NULL !== $role )
						throw new UnexpectedValueException( 'Route roles must be scalar values' );
					$role	= (string) $role;
					if( '' !== trim( $role ) )
						$roles[]	= $role;
				}
				$options['roles']	= $roles;
			}
			else if( isset( $item->roles ) && is_string( $item->roles ) && strlen( trim( $item->roles ) ) > 0 )
				$options['roles']	= preg_split( "/, */", trim( $item->roles ) );
			if( isset( $options['roles'] ) && FALSE === $options['roles'] )
				$options['roles']	= [];
			if( isset( $item->meta ) && is_object( $item->meta ) )
				$options['meta']	= $item->meta;
			if( isset( $item->priority ) ){
				if( !is_string( $item->priority ) )
					throw new UnexpectedValueException( 'Route priority must be a string' );
				if( strlen( trim( $item->priority ) ) > 0 )
					$options['priority']	= Route::getPriorityFromKey( $item->priority );
			}
			$registry->add( $factory->create( $item->pattern, $options ) );
			$counter++;
		}
		return $counter;
	}

	/**
	 *	@param		Registry		$registry
	 *	@return		int
	 */
	public function save( Registry $registry ): int
	{
		$data	= [];
		foreach( $registry->index() as $route ){
			$item	= [];
			if( Route::MODE_UNKNOWN !== $route->getMode() )
				$item['mode']	= Route::getModeKey( $route->getMode() );
			$item['controller']	= $route->getController();
			$item['action']		= $route->getAction();
			$item['pattern']	= $route->getPattern();
			$item['method']		= $route->getMethod();
			if( NULL !== $route->getName() )
				$item['name']	= $route->getName();
			if( [] !== $route->getDefaults() )
				$item['defaults']	= $route->getDefaults();
			if( [] !== $route->getConstraints() )
				$item['constraints']	= $route->getConstraints();
			if( [] !== $route->getRoles() )
				$item['roles']	= array_values( $route->getRoles() );
			if( [] !== $route->getMeta() )
				$item['meta']	= (object) $route->getMeta();
			if( Route::PRIORITY_NORMAL !== $route->getPriority() )
				$item['priority']	= Route::getPriorityKey( $route->getPriority() );
			$data[]	= $item;
		}
		return JsonFileWriter::save( $this->resource, $data, TRUE );
	}
}
