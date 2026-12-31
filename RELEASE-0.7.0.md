Release branch for PHP 8.5.

## Features

- Support PHP 8.5, drop support for PHP < 8.5.
- Support CeusMedia/Common 1.2.x and CeusMedia/Cache 0.8.x.
- Add optional named routes and URL path generation (`Router::generate()`).
- Add parameter constraints, default values and catch-all paths (`/files/:path*`).
- Add route conflict diagnostics (`Router::analyzeRoutes()`).
- Add batch mode to registry (`batch()`, `beginBatch()`, `endBatch()`) to save to sources once for several changes.
- Add `Router::addRoutes()`.
- Support request method PATCH.
- Support target of forward routes in JSON route files and route factory.
- Accept mode and priority as integer, numeric string or key in any case.
- Type `resolve()` to return a route in strict mode for static analysis.
- Cache regular expressions of route patterns in resolver.
- Use PHP 8.3 to 8.5 features, like typed class constants, `#[\Override]`, `#[\NoDiscard]` and pipe operator.
- Use PHPUnit 13 and PHPStan 2.
- Update demos and readme examples to current API.

## Fixes

- Load route sources as cascade again: routes come from the first source delivering them, caches before are filled.
- Fix duplicate routes on next run of `Router::loadRoutesFromJsonFile()` with folder.
- Fix exception on wildcard route with unsupported request method.
- Fix priority keys not in lower case.
- Fix route ID depending on order of methods.
- Fix exception on listing routes by controller without sources.
- Retry saving to sources after failed save.
- Unserialize only route objects from Memcache.

## Breaking changes

- Require PHP 8.5, CeusMedia/Common 1.2.x and CeusMedia/Cache 0.8.x.
- `Registry::addSource()` does not load a source, if routes have been loaded from a source before. To combine several files, use a JSON folder source.
- Sources without autoload option are not loaded anymore.
- Reject route patterns having optional arguments not at the end, like `/a/(:b)/c`, or arguments with default not at the end.
- Validate types of route options instead of converting them silently.
- `SourceInterface::setOption()` and `setResource()` return `SourceInterface`.
- `Registry\Source::load()` throws the exception of the failing source and returns -1 if no source delivered data.
- Empty Memcache and Memory sources return -1 on load.
- Memcache source uses a new format, older cache entries are replaced.
- Deprecate `Router::loadRoutesFromJsonFile()` with notice.
