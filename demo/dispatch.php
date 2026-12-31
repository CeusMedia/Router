<?php
declare(strict_types=1);

use CeusMedia\Router\Route;

/**
 *	Calls action of controller of a resolved route, using argument keys as named parameters.
 *	@param		Route						$route			Resolved route in controller mode
 *	@param		array<string,string|NULL>	$arguments		Argument values, maybe decoded
 *	@return		string						Response of controller action
 *	@throws		RuntimeException			if controller class or action is not existing
 */
function dispatch( Route $route, array $arguments ): string
{
	$controller	= $route->getController();
	if( !class_exists( $controller ) )
		throw new RuntimeException( 'Controller class not existing: '.$controller );
	$action		= [new $controller(), $route->getAction()];
	if( !is_callable( $action ) )
		throw new RuntimeException( 'Action not existing: '.$controller.'::'.$route->getAction() );
	$response	= $action( ...$arguments );
	return is_string( $response ) ? $response : (string) json_encode( $response );
}
