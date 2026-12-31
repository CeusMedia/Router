<?php
declare(strict_types=1);

/**
 *	Browser demo: routes are loaded from a JSON file and resolved for some example paths.
 *	Run: php -S localhost:8080 -t demo/browser
 */

if( !file_exists( __DIR__.'/../../vendor/autoload.php' ) )
	die( 'Please use composer to install required packages.'.PHP_EOL );
require_once __DIR__.'/../../vendor/autoload.php';
require_once __DIR__.'/../Controller/Test.php';
require_once __DIR__.'/../dispatch.php';

use CeusMedia\Common\UI\DevOutput;
use CeusMedia\Router\Registry;
use CeusMedia\Router\Registry\Source\JsonFile;
use CeusMedia\Router\ResolverException;
use CeusMedia\Router\Route;
use CeusMedia\Router\Router;

new DevOutput;
error_reporting( E_ALL );
ini_set( 'display_errors', 'On' );

/*  --  SETUP  -------------------------------------------------------------  */
$registry	= Registry::create()->addSource( new JsonFile( __DIR__.'/../routes/test.json' ) );
$router		= Router::create()->setRegistry( $registry );

/*  --  RUN  ---------------------------------------------------------------  */
remark( 'Routes for web:' );
foreach( $router->getRoutes() as $route ){
	if( 'CLI' === $route->getMethod() )
		continue;
	print_m( [
		'Pattern'		=> $route->getPattern(),
		'Method'		=> $route->getMethod(),
		'Mode'			=> Route::getModeKey( $route->getMode() ),
		'Controller'	=> $route->getController(),
		'Action'		=> $route->getAction(),
		'Target'		=> $route->getTarget(),
		'Roles'			=> $route->getRoles(),
		'Meta'			=> $route->getMeta(),
		'Priority'		=> Route::getPriorityKey( $route->getPriority() ),
	] );
}

//  example requests: method and path (encoded, as in request URI, without query string)
$requests	= [
	['GET', '/failing'],
	['GET', '/test'],
	['GET', '/test/1'],
	['PATCH', '/test/1'],
	['GET', '/test/1/2'],
	['GET', '/test/a%20b/c%2Fd'],
	['GET', '/old'],
];

foreach( $requests as [$method, $path] ){
	remark( 'Checking request: '.$method.' '.$path );
	try{
		$route	= $router->setMethod( $method )->resolve( $path );
		remark( ' - Status: found' );
		if( Route::MODE_FORWARD === $route->getMode() ){
			remark( ' - Forward to: '.$route->getTarget() );
			remark();
			continue;
		}

		//  argument values are not decoded by router, so decode them after resolving
		$arguments	= array_map( static fn( ?string $value ): ?string => NULL !== $value ? rawurldecode( $value ) : NULL, $route->getArguments() );
		remark( ' - Arguments: '.json_encode( $arguments ) );
		if( $route->hasMeta( 'public' ) )
			remark( ' - Public: '.json_encode( $route->getMeta( 'public' ) ) );
		remark( ' - Response: '.dispatch( $route, $arguments ) );
	}
	catch( ResolverException $e ){
		remark( ' - Status: '.$e->getMessage() );
	}
	remark();
}
