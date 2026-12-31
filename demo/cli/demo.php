<?php
declare(strict_types=1);

/**
 *	CLI demo: routes are loaded from a cascade of sources.
 *	Usage: php demo/cli/demo.php [--refresh] [--memcache]
 *	  --refresh    load routes from folder and fill caches again, e.g. after changing routes files
 *	  --memcache   use Memcache (localhost:11211) as top cache, needs ext-memcache
 */

if( !file_exists( __DIR__.'/../../vendor/autoload.php' ) )
	die( 'Please use composer to install required packages.'.PHP_EOL );
require_once __DIR__.'/../../vendor/autoload.php';
require_once __DIR__.'/../Controller/Test.php';
require_once __DIR__.'/../dispatch.php';

use CeusMedia\Common\Alg\Time\Clock;
use CeusMedia\Common\UI\DevOutput;
use CeusMedia\Router\Registry;
use CeusMedia\Router\Registry\Source\JsonFile;
use CeusMedia\Router\Registry\Source\JsonFolder;
use CeusMedia\Router\Registry\Source\Memcache;
use CeusMedia\Router\Registry\Source\SourceInterface;
use CeusMedia\Router\ResolverException;
use CeusMedia\Router\Route;
use CeusMedia\Router\Router;

new DevOutput;
error_reporting( E_ALL );

/*  --  CONFIG  ------------------------------------------------------------  */
$cliArguments	= $argv ?? [];
$refresh		= in_array( '--refresh', $cliArguments, TRUE );
$useMemcache	= in_array( '--memcache', $cliArguments, TRUE );

$filePathCollectedRoutes	= __DIR__.'/all_collected_routes.json';
$folderPathSplitRoutes		= __DIR__.'/../routes/';
$memcacheResource			= 'localhost:11211:CeusMediaRouterCliDemo1';

/*  --  SETUP  -------------------------------------------------------------  */
$clock		= new Clock();

//  caches are filled after loading from later source; on refresh, they are not loaded, but filled again
$cacheOptions	= [
	SourceInterface::OPTION_AUTOLOAD	=> !$refresh,
	SourceInterface::OPTION_AUTOSAVE	=> TRUE,
];

$registry	= new Registry();
if( $useMemcache ){
	if( !class_exists( \Memcache::class ) )
		die( 'Option --memcache needs PHP extension memcache.'.PHP_EOL );
	$registry->addSource( new Memcache( $memcacheResource, $cacheOptions ) );
}
$registry->addSource( new JsonFile( $filePathCollectedRoutes, $cacheOptions ) );
$registry->addSource( new JsonFolder( $folderPathSplitRoutes ) );

$router		= Router::create()->setRegistry( $registry );					//  method is CLI by default on CLI

/*  --  RUN  ---------------------------------------------------------------  */
remark( 'Routes for CLI:' );
foreach( $router->getRoutes() as $route ){
	if( !$route->isMethod( 'CLI' ) )
		continue;
	print_m( [
		'Pattern'		=> $route->getPattern(),
		'Method'		=> $route->getMethod(),
		'Controller'	=> $route->getController(),
		'Action'		=> $route->getAction(),
		'Mode'			=> Route::getModeKey( $route->getMode() ),
		'Priority'		=> Route::getPriorityKey( $route->getPriority() ),
	] );
}

$paths	= [
	'test a1 b2',
	'test a1',
	'test',
];

foreach( $paths as $path ){
	remark( 'Checking path: "'.$path.'"' );
	try{
		$route	= $router->resolve( $path );
		$arguments	= $route->getArguments();
		remark( ' - Status: found' );
		remark( ' - Arguments: '.json_encode( $arguments ) );
		remark( ' - Response: '.dispatch( $route, $arguments ) );
	}
	catch( ResolverException $e ){
		remark( ' - Status: '.$e->getMessage() );
	}
	remark();
}
remark( 'Time: '.$clock->stop( Clock::BASE_MILLI, 1 ).'ms'.PHP_EOL );
