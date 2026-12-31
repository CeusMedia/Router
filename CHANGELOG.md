# Changelog for CeusMedia/Router

## Version 0.7.0
- PHP 8.5 support, drop support for PHP < 8.5.
- Migrate to support CeusMedia/Common 1.2.x and CeusMedia/Cache 0.8.x.
- Add optional named routes and URL path generation (`Route::setName()`, `Registry::getByName()`, `Router::generate()`).
- Add parameter constraints, default values, catch-all paths and route conflict diagnostics (`Route::setConstraints()`, `Route::setDefaults()`, `/files/:path*`, `Router::analyzeRoutes()`).
- Use features of PHP 8.3 to 8.5: typed class constants, `#[\Override]`, `#[\NoDiscard]` on route factory and key converters of `Route`, pipe operator, `array_all()`, `array_first()`, `new` without parentheses.
- `Router::resolve()` and `Resolver::resolve()` are typed for static analysis to return a route (not NULL) in strict mode.
- Update demos to current API: independent of working directory, CLI demo with options `--refresh` and optional `--memcache`, browser demo showing methods, meta, roles, priority, forward and decoding of arguments.
- `Router::loadRoutesFromJsonFile()` triggers a deprecation notice (`#[\Deprecated]`), use `Registry::addSource()` with JSON file and folder sources instead.
- Use PHPUnit 13: test coverage metadata as attributes, single config `util/phpunit.xml` (failing on deprecations and warnings), replacing configs for PHPUnit 9 and 10.
- Composer scripts use PHP version running Composer (`@php`, `@composer`).
- Fix paths of config files in Makefile.
- Remove Composer scripts for Rector, which was neither installed nor configured.
- Replace incomplete registry tests.
- Support request method PATCH.
- Fix: Resolving a wildcard route (`*`) on an unsupported request method no longer throws a DomainException, the route is not resolvable instead.
- Fix: `Route::getPriorityFromKey()` accepts priority keys in any case (e.g. `Later`).
- Fix: JSON route files accept mode and priority as integer, numeric string or key (case-insensitive); handled by route factory.
- Fix: Target of forward routes is loaded from and saved to JSON route files; route factory supports option `target`.
- Fix: Route ID no longer depends on order of methods (GET,POST equals POST,GET). IDs of routes with several methods may change, and routes differing in order of methods only are duplicates now (DomainException).
- Fix: Route factory accepts roles as NULL and drops empty roles.
- Resolver caches regular expressions of route patterns and builds debug log data only if logging is enabled.
- Document that resolved argument values are not URL-decoded.
- Log uses default timezone of PHP instead of Europe/Berlin.
- Use explicit nullable parameter types (PHP 8.4 compatibility).
- `SourceInterface` no longer declares a constructor and returns `SourceInterface` on `setOption()` and `setResource()`. Own implementations not extending `AbstractSource` need to adjust return types.
- Remove unused code and fill missing code documentation.
- Remove unused protected static property `AbstractSource::$instances`.
- Composer: move test namespace to autoload-dev, add description, use SPDX license `GPL-3.0-or-later`.
- Route patterns with an optional argument followed by a static part or mandatory argument (e.g. `/a/(:b)/c`) are rejected with an InvalidArgumentException, since they could not be resolved reliably. The same applies to arguments having a default (e.g. `/a/:b/c` with default for `b`), checked on adding the route to a registry.
- Route factory and JSON route source validate types of route options (InvalidArgumentException, UnexpectedValueException). Values of other types, like a role given as boolean, are no longer converted silently.
- Type route arguments as map of string or NULL.
- Use PHPStan 2.
- Fix: Route sources of a registry work as cascade again (e.g. Memcache → collected JSON file → JSON folder): routes are loaded from the first source delivering data only, sources before having autosave are filled. Before, each added source was loaded, so cache and origin delivered routes twice (DomainException on duplicate route), and caches were never filled. Sources without autoload option are not loaded anymore (option was ignored before).
- `Registry::addSource()` does not load a source, if routes have been loaded from a source before. To combine routes of several files, use a JSON folder source.
- Fix: `Router::loadRoutesFromJsonFile()` with folder no longer fails on next run, since the collected file is loaded instead of file and folder. The file works as cache of the folder: having the file, the folder is not loaded.
- Sources report missing data by load result -1: Memcache and Memory sources, too, if empty (0 before).
- `Registry\Source::load()` throws the exception of a failing source instead of wrapping it in a RuntimeException, and returns -1 if no source delivered data (or no source is set, RuntimeException before).
- Fix: `Registry::indexByController()` threw an exception on a registry without sources.
- Add batch mode to registry (`batch()`, `beginBatch()`, `endBatch()`, `isInBatch()`): adding or removing routes saves to sources once at the end of the (outermost) batch, if routes have changed. Add `Router::addRoutes()` using batch mode.
- Fix: On failing save to a source, routes stay marked as changed, so saving is tried again.
- Memcache source stores list of routes instead of whole registry and unserializes route objects only (no object injection by manipulated cache data). Cached registries of older versions are ignored and replaced.


## Version 0.6.2
- Make ext-memcache optional (suggest): only needed for the Memcache route source, which now throws a clear exception if the extension is missing.
- Add meta information on routes (`meta` in JSON route files, `Route::getMeta()`, `setMeta()`, `hasMeta()`), carried for consumers like a REST server, e.g. `{"public": true, "rateLimit": "auth"}`.
- JSON route files accept roles as list, besides comma separated string.
- Fix: Loading routes from a source with autosave (e.g. `Router::loadRoutesFromJsonFile()`) no longer rewrites the source while reading it.
- Fix: JSON route source saves roles and meta, and omits unknown mode.
- Fix: Resolver matches static pattern parts literally (no regex interpretation of `.`, `+`, …) and detects a mismatch on the last pattern part. Patterns relying on regular expressions in static parts no longer match.


## Version 0.6.1
- Add memory route registry source, usable for testing or high performance use cases.
- Improve stability of route factory on priority, controller, action and roles (list or comma separated string).
- Improve unit tests (62% coverage) and code documentation.


## Version 0.6.0
- PHP 8.3 support, drop support for PHP < 8.3.
- Migrate to support CeusMedia/Common 1.1.x and CeusMedia/Cache 0.7.x.


## Version 0.5
- PHP 8.1 support and migration.
- Migrate to support CeusMedia/Common 1.0.x.
- Use PHPUnit 10.1.
- Support CeusMedia/Cache 0.6.x.
- Reach maximum PHPStan level.
- Move tool config files to util.
- Add badges and show examples in readme.
- Use strict types.
- Apply PHPStan also on tests and demos.
- Update tests.
- Update copyright year.


## Version 0.4
- Extend route model by roles.
- Migrate to support CeusMedia/Common 0.9.x
- Fix bug in merging custom and default source/router options.
- Add priority property on route.
- Improve code quality.
- Reach maximum PHPStan level.
- Short array syntax.
- Fix PHPStan to PHP 7.4.

## Version 0.3
- Add this changelog.
- Extend registry by method to index routes by controller.
- Allow multiple HTTP methods in route definition, separated by comma.
- Improve path part replacements.

## Version 0.2
- Throw ResolverException if route is not resolvable.
- Extend route by arguments to be applied later.
- Add code doc.
- Remove format classes, which are now in CeusMedia/REST.
- Update composer, make and .gitignore file.
- Add PHPUnit file.
- Add DocCreator file.

## Version 0.1
- Fix namespaces.
- Add formats to channel request and response MIME types.
- Add test bootstrap.
- Update make file and .gitignore.
- Set file permissions.
- Add .gitignore.
- Initial commit.
