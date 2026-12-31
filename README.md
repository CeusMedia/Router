# Router

![Branch](https://img.shields.io/badge/Branch-0.7.x-blue?style=flat-square)
![Release](https://img.shields.io/badge/Release-0.7.1-blue?style=flat-square)
![PHP version](https://img.shields.io/badge/PHP-%5E8.5-blue?style=flat-square&color=777BB4)
![PHPStan level](https://img.shields.io/badge/PHPStan_level-max+strict-darkgreen?style=flat-square)

PHP router for HTTP requests.  

Branch for PHP 8.5 support.     
The former branch 0.6.x supports PHP 8.3, branch 0.5.x supports PHP 8.1.

## Installation
```
composer require ceus-media/router
```

## Examples
### Simplest: single JSON file

Route map as JSON file `routes.json`:
```json
[
    {
        "controller": "Controller_Test",
        "action": "test",
        "pattern": "test :a (:b)",
        "method": "CLI"
    },
    {
        "controller": "Controller_Test",
        "action": "test",
        "pattern": "/test/:a/(:b)",
        "method": "GET"
    }
]
```
As you can see, the router works for CLI and HTTP environments.

Controller class:
```php
class Controller_Test
{
	public function test( string $a, ?string $b = NULL ): string
	{
		return 'Called: Controller_Test::test('.$a.', '.( $b ?? 'NULL' ).')';
	}
}
```

Router setup:
```php
use CeusMedia\Router\Registry;
use CeusMedia\Router\Registry\Source\JsonFile;
use CeusMedia\Router\Router;

$registry	= Registry::create()->addSource( new JsonFile( 'routes.json' ) );
$router		= Router::create()->setRegistry( $registry );
```
On CLI, the request method is set to `CLI` automatically. For HTTP requests, set it:
```php
$router->setMethod( $_SERVER['REQUEST_METHOD'] );
```

Resolving a route:
```php
use CeusMedia\Router\ResolverException;

try{
	$route	= $router->resolve( 'test a1 b2' );
}
catch( ResolverException $e ){
	// no route found: show 404 or CLI usage
}

// or without exception, NULL if not resolvable:
$route	= $router->resolve( 'test a1 b2', FALSE );
```

Arguments are taken from the path as given, they are **not** URL-decoded.
For HTTP requests, resolve the encoded path (without query string) and decode the argument values afterward.
Decoding the path before would break on encoded spaces or slashes within argument values.
```php
$path		= (string) parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH );
$route		= $router->resolve( $path );
$arguments	= array_map( static fn( ?string $value ): ?string => NULL !== $value ? rawurldecode( $value ) : NULL, $route->getArguments() );
```

You could execute the resolved route controller action like this,
using the argument keys as named parameters:
```php
$arguments	??= $route->getArguments();		// decoded arguments for HTTP, see above
$controller	= $route->getController();
$result		= new $controller()->{$route->getAction()}( ...$arguments );
// CLI "test a1 b2": Called: Controller_Test::test(a1, b2)
```

### Route patterns

- Static parts are matched literally, e.g. `/files/list.json`.
- Arguments start with a colon, e.g. `/user/:id`.
- Optional arguments are wrapped in parentheses, e.g. `/user/:id/(:tab)`.
  They are only allowed at the end of a pattern, so `/a/(:b)/c` is rejected.
  The same applies to arguments having a default value.
- A web pattern can end with a catch-all argument, e.g. `/files/:path*`, see below.
- Web patterns are separated by slashes, an ending slash is optional.
  CLI patterns are separated by spaces.

### Named routes and URL generation

Route names are optional and must be unique within a registry. Generate a path by name; required parameters must be supplied and values are URL-encoded:
```json
{
    "name": "user.show",
    "pattern": "/users/:id",
    "method": "GET"
}
```
```php
$path = $router->generate( 'user.show', ['id' => 42] ); // /users/42
```
Optional path segments use the existing `(:parameter)` syntax and are omitted when their value is absent:
```json
{
    "name": "user.list",
    "pattern": "/users/(:page)",
    "method": "GET"
}
```
`generate()` returns a path, not an absolute URL. Routes without names continue to work as before.

### Constraints, defaults, catch-all paths and conflicts

Named parameters can be constrained by regular expressions. A default makes that path segment optional during matching and generation:
```json
{
    "pattern": "/users/:id",
    "method": "GET",
    "constraints": {"id": "\\d+"},
    "defaults": {"id": 1}
}
```
The equivalent PHP API is `Route::setConstraints(['id' => '\\d+'])` and `Route::setDefaults(['id' => 1])`. Constraints are regular-expression fragments without delimiters, and must match the complete parameter value.

A final `*` marks a catch-all parameter and captures zero or more remaining path segments:
```json
{
    "name": "file.show",
    "pattern": "/files/:path*",
    "method": "GET"
}
```
For example, `/files/2025/reports/a%20b.pdf` resolves with `path` equal to `2025/reports/a%20b.pdf`; URL generation preserves `/` between segments and encodes each segment.

Call `$router->analyzeRoutes()` to inspect potential `ambiguous` overlaps and `unreachable` routes shadowed by earlier, higher-priority patterns. The structural analysis is conservative for different regular-expression constraints, so treat its results as review hints rather than a proof of regex-language equivalence.

### Route definition

Besides `pattern`, `method`, `controller` and `action`, a route in a JSON file can have:
```json
{
    "pattern": "/admin/users/:id",
    "method": "GET,PATCH",
    "controller": "Controller_Admin_User",
    "action": "edit",
    "roles": ["admin", "manager"],
    "meta": {"public": false, "rateLimit": "api"},
    "priority": "earlier"
}
```

- `method`: one or more of `GET`, `HEAD`, `POST`, `PUT`, `PATCH`, `DELETE`, `OPTIONS`, `CLI`, separated by comma, or `*` for any.
- `mode`: `controller`, `event` or `forward` (integer values are accepted, too).
- `target`: target address of a route in mode `forward`.
- `roles`: list or comma separated string of role keys to limit access to. The router only carries them.
- `meta`: additional information for consumers, like a REST server. The router only carries it.
- `priority`: `earliest`, `earlier`, `normal` (default), `later` or `latest`. Routes with earlier priority are tried first.

Routes can be defined in code, too:
```php
use CeusMedia\Router\Route;
use CeusMedia\Router\Route\Factory as RouteFactory;

$route	= new Route( '/user/:id', 'GET', Route::MODE_CONTROLLER )
	->setController( 'Controller_User' )
	->setAction( 'view' )
	->setMeta( ['public' => TRUE] );
$router->addRoute( $route );

// or using the factory, accepting the same options as JSON route files:
$route	= new RouteFactory()->create( '/old/path', ['mode' => 'forward', 'target' => '/new/path'] );
$router->addRoute( $route );

$router->resolve( '/user/1' )->getMeta( 'public' );		// TRUE
```

### Using multiple JSON files in a folder
```php
use CeusMedia\Router\Registry;
use CeusMedia\Router\Registry\Source\JsonFolder;

$registry	= Registry::create()->addSource( new JsonFolder( 'routes/' ) );
```

### Using a cache on top

Several sources of a registry are understood as a cascade of representations of the same routes,
ordered from fast to slow, like: Memcache → collected JSON file → folder of JSON files.

- Routes are loaded from the first source able to deliver them. Later sources are not loaded.
- A source without data (empty cache, missing file or folder) passes on to the next source.
- Sources without option `OPTION_AUTOLOAD` are skipped on loading.
- Having loaded routes, all sources before having option `OPTION_AUTOSAVE` are filled with them.
- Adding or removing a route saves to all sources having option `OPTION_AUTOSAVE`.

Since a cache does not notice changes of later sources, refresh it, if routes files have changed:
disabling autoload on the caches makes the registry load the folder and fill the caches again.
```php
use CeusMedia\Router\Registry;
use CeusMedia\Router\Registry\Source\JsonFile;
use CeusMedia\Router\Registry\Source\JsonFolder;
use CeusMedia\Router\Registry\Source\Memcache;
use CeusMedia\Router\Registry\Source\SourceInterface;

$refresh	= FALSE;		// e.g. after deployment of changed routes files

$cacheOptions	= [
	SourceInterface::OPTION_AUTOLOAD	=> !$refresh,
	SourceInterface::OPTION_AUTOSAVE	=> TRUE,
];

$registry	= Registry::create()
	->addSource( new Memcache( 'localhost:11211:MyAppRoutes', $cacheOptions ) )		// needs ext-memcache
	->addSource( new JsonFile( 'routes.collected.json', $cacheOptions ) )
	->addSource( new JsonFolder( 'routes/' ) );
```

### Adding or removing several routes

Each added or removed route is saved to all sources having option `OPTION_AUTOSAVE`.
To save only once, use batch mode:
```php
$registry->batch( function( Registry $registry ) use ( $routes ){
	foreach( $routes as $route )
		$registry->add( $route );
} );

// or:
$router->addRoutes( $routes );
```
