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
	#[\Override]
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
				throw new UnexpectedValueException( 'Route set must be an object, '.get_debug_type( $item ).' given' );
			if( !isset( $item->pattern ) || !is_string( $item->pattern ) )
				throw new OutOfRangeException( 'Route set is missing pattern' );
			$options	= array(
				'method'		=> $item->method ?? NULL,
				'controller'	=> $item->controller ?? NULL,
				'action'		=> $item->action ?? NULL,
				'name'			=> $item->name ?? NULL,
				'defaults'		=> $item->defaults ?? [],
				'constraints'	=> $item->constraints ?? [],
				'target'		=> $item->target ?? NULL,
			);
			if( isset( $item->mode ) )
				$options['mode']		= $item->mode;											//  integer, numeric string or key, normalized by factory
			if( isset( $item->roles ) )
				$options['roles']	= $item->roles;										//  list or comma separated string, normalized by factory
			if( isset( $item->meta ) && is_object( $item->meta ) )
				$options['meta']	= $item->meta;
			if( isset( $item->priority ) )
				$options['priority']	= $item->priority;										//  integer, numeric string or key, normalized by factory
			$registry->add( $factory->create( $item->pattern, $options ) );
			$counter++;
		}
		return $counter;
	}

	/**
	 *	@param		Registry		$registry
	 *	@return		int
	 */
	#[\Override]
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
			if( '' !== $route->getTarget() )
				$item['target']		= $route->getTarget();
			$data[]	= $item;
		}
		return JsonFileWriter::save( $this->resource, $data, TRUE );
	}
}
