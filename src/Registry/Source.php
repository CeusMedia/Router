<?php
declare(strict_types=1);

/**
 *	Collection of route sources of a registry, loading and saving routes.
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
 *	@package		CeusMedia_Router_Registry
 *	@copyright		2016-2026 Christian Würker
 *	@license		https://www.gnu.org/licenses/gpl-3.0.txt GPL 3
 *	@link			https://github.com/CeusMedia/Router
 */

namespace CeusMedia\Router\Registry;

use CeusMedia\Router\Registry;
use CeusMedia\Router\Registry\Source\SourceInterface as SourceInterface;
use Exception;

/**
 *	Collection of route sources of a registry, loading and saving routes.
 *
 *	@category		Library
 *	@package		CeusMedia_Router_Registry
 *	@author			Christian Würker <christian.wuerker@ceusmedia.de>
 *	@copyright		2016-2026 Christian Würker
 *	@license		https://www.gnu.org/licenses/gpl-3.0.txt GPL 3
 *	@link			https://github.com/CeusMedia/Router
 */
class Source
{
	/** @var	SourceInterface[]	$sources		List of registered route sources */
	protected array $sources		= [];

	/**
	 *	Adds route source to collection.
	 *	@access		public
	 *	@param		SourceInterface		$source		Route source to add
	 *	@return		self
	 */
	public function addSource( SourceInterface $source ): self
	{
		$this->sources[] = $source;
		return $this;
	}

	/**
	 *	Loads routes into registry from the first source able to deliver them (cascade).
	 *	Sources are understood as representations of the same set of routes, ordered from fast to slow,
	 *	like a cache (e.g. Memcache) on top of a collected JSON file on top of a folder of JSON files.
	 *	Sources are tried in order of registration, sources without autoload option are skipped.
	 *	A source delivering no data (load result -1) passes on to the next source.
	 *	After loading from a source, all sources before it having autosave option are filled with the loaded routes.
	 *	@access		public
	 *	@param		Registry		$registry		Registry to load routes into
	 *	@param		boolean			$strict			Flag: throw exception of failing source, otherwise try next source
	 *	@return		integer			Number of loaded routes, -1 if no source delivered data
	 *	@throws		Exception		if loading or filling a source failed (strict mode only)
	 */
	public function load( Registry $registry, bool $strict = TRUE ): int
	{
		foreach( $this->sources as $index => $source ){
			if( TRUE !== (bool) $source->getOption( SourceInterface::OPTION_AUTOLOAD ) )
				continue;
			try{
				$result	= $source->load( $registry );
			}
			catch( Exception $e ){
				if( $strict )
					throw $e;
				continue;
			}
			if( $result < 0 )																	//  source has no data
				continue;
			$this->saveToSourcesBefore( $registry, $index );									//  fill sources before, like caches
			return $result;
		}
		return -1;
	}

	/**
	 *	Saves registry to all registered sources with autosave option enabled.
	 *	@access		public
	 *	@param		Registry		$registry		Registry to safe to sources
	 *	@return		integer			Number of changes sources
	 */
	public function save( Registry $registry ): int
	{
		$counter = 0;
		for( $i=0; $i<count($this->sources); $i++ ){
			$saveSource	= $this->sources[$i];
			if( TRUE === (bool) $saveSource->getOption( SourceInterface::OPTION_AUTOSAVE ) ){
				$saveSource->save( $registry );
				$counter++;
			}
		}
		return $counter;
	}

	/*  --  PROTECTED  --  */

	/**
	 *	Saves registry to all sources registered before the given index having autosave option enabled.
	 *	@access		protected
	 *	@param		Registry		$registry		Registry to save to sources
	 *	@param		integer			$index			Index of source, which has been loaded
	 *	@return		integer			Number of changed sources
	 */
	protected function saveToSourcesBefore( Registry $registry, int $index ): int
	{
		$counter	= 0;
		foreach( array_slice( $this->sources, 0, $index ) as $source ){
			if( TRUE === (bool) $source->getOption( SourceInterface::OPTION_AUTOSAVE ) ){
				$source->save( $registry );
				$counter++;
			}
		}
		return $counter;
	}
}
