# Router

![Branch](https://img.shields.io/badge/Branch-0.5.x-blue?style=flat-square)
![Release](https://img.shields.io/badge/Release-0.5.4-blue?style=flat-square)
![PHP version](https://img.shields.io/badge/PHP-%5E8.1-blue?style=flat-square&color=777BB4)
![PHPStan level](https://img.shields.io/badge/PHPStan_level-max+strict-darkgreen?style=flat-square)

PHP router for HTTP requests.  

Branch for PHP 8.1+ support.

## Examples
### Simplest: single JSON file

Route map as JSON file:
```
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
        "pattern": "\/test\/:a\/(:b)",
        "method": "GET"
    }
]
```
As you can see, the router works for CLI and HTTP environments.

Controller class:
```
class Controller_Test
{
	public function test( ?string $a = NULL, ?string $b = NULL ): string
	{
		return 'Called: Controller_Test::test($a, $b)';
	}
}
```

Router setup:
```
use CeusMedia\Router;

$source		= Router\Registry\Source\JsonFile::create()->setResource( 'test.json' );
$registry	= Router\Registry::create()->addSource( $source );
$router		= Router\Router::create()->setRegistry( $registry );
```

Resolving a route:
```
$path	= 'test a1 b2';
$route	= $router->resolve( $path );
```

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

Route metadata is preserved for the application or HTTP layer to interpret; the router does not enforce it:
```json
{
    "pattern": "/api/users",
    "method": "GET",
    "meta": {"public": true, "rateLimit": "auth"}
}
```

### Constraints, defaults, catch-all paths and conflicts

Named parameters can be constrained by regular expressions. A default makes that path segment optional during matching and generation, so defaults are only allowed at the end of a pattern (`/a/:b/c` with a default for `b` is rejected):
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

You could execute the resolved route controller action like this:
```
$result	= \CeusMedia\Common\Alg\Obj\MethodFactory::staticCallClassMethod(
	$route->getController(),
	$route->getAction(),
	[],
	$route->getArguments()
);

```
### Using multiple JSON files in a folder
```
$source	= Router\Registry\Source\JsonFolder::create()->setResource( 'routes/' );
```

### Using an in-memory route source
Useful for tests or routes configured in code:
```
$source		= new Router\Registry\Source\Memory();
$source->routes	= [new Router\Route( '/users/:id', 'GET' )];
$registry		= Router\Registry::create()->addSource( $source );
```

#### Using a cache on top

Invalidate cache if routes file has changed:
```
$invalidateCache = FALSE;
if( $invalidateCache ){
	$memcache = new Memcache();
	$memcache->connect( 'localhost', 11211 );
	$memcache->delete( 'CeusMediaRouterCliDemo1' );
}
```

Setup, related to cache invalidation request:
```
$sourceMemcache	= new Router\Registry\Source\Memcache( 'localhost:11211:CeusMediaRouterCliDemo1' );
$sourceMemcache->setOption( Router\Registry\SourceInterface::OPTION_AUTOSAVE, TRUE );
$sourceMemcache->setOption( Router\Registry\SourceInterface::OPTION_AUTOLOAD, !$invalidateCache );

...

$registry->addSource( $sourceMemcache );
$registry->addSource( $sourceJsonFile );
```