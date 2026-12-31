# Changelog for CeusMedia/Router

## Version 0.5.4
- Support request method PATCH.
- Add optional named routes and URL path generation (`Route::setName()`, `Registry::getByName()`, `Router::generate()`).
- Add parameter constraints, default values, catch-all paths and route conflict diagnostics (`Route::setConstraints()`, `Route::setDefaults()`, `/files/:path*`, `Router::analyzeRoutes()`).
- Default values are allowed for arguments at the end of a pattern only, so `/a/:b/c` with a default for `b` is rejected with an InvalidArgumentException on adding the route to a registry.
- Add route metadata and an in-memory registry source; make the Memcache extension optional.
- Improve JSON route loading/saving; JSON route files accept roles as list, besides comma separated string.
- Fix: Resolver matches static pattern parts literally (no regex interpretation of `.`, `+`, …) and detects a mismatch on the last pattern part. Patterns relying on regular expressions in static parts no longer match.
- Route factory validates types of route options (InvalidArgumentException). Roles given as integer are no longer converted to string silently.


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
