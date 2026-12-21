# Changelog

All notable changes to `asimcreative/laravel-api-response` are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## 1.0.3 - 2026-12-21

### Fixed

- Exception renderer: `messages.unauthorized`, `messages.forbidden` and `messages.too_many_requests` in the config had no effect for exceptions thrown by Laravel itself (the `auth` middleware, policies, rate limiting), because those always carry a default English text. Laravel's default text is now replaced by the configured message; a message written by your application is still sent as is.
- Exception renderer: a route with a backed enum parameter answered an unknown value with the enum's class name in the message, also in production. It now sends `messages.not_found`, like a missing model; the detailed message is only shown when debug is on.

### Changed

- README: the production error notes said a 500 response never includes the exception message. That holds for unexpected exceptions, but `abort(500, '...')` and other HTTP exceptions keep their message at any status, as in Laravel. The README now says so, and a test covers `abort(500)` with and without a message.

## 1.0.2 - 2026-12-16

### Fixed

- `response()->api()` threw "Cannot bind an instance to a static closure" on early Laravel 12 releases (tested on 12.0.1), because the macro was registered as a static closure and those releases always bind macros to the factory. The macro is now a normal closure. The existing `test_response_macro_returns_the_builder` test failed on Laravel 12.0.1 before this fix and passes after it.

## 1.0.1 - 2026-12-16

### Fixed

- `composer.json` now requires `illuminate/auth`, `illuminate/database` and `illuminate/validation`, which the exception renderer imports. A test checks that every Illuminate component used in `src/` is declared.

### Changed

- README: install from GitHub through a Composer VCS repository (the package is not on Packagist yet) and drop the Packagist badges.

## 1.0.0 - 2026-12-16

### Added

- `ApiResponse` builder with a single JSON envelope: `success`, `message`, `data`, `errors`, `meta`.
- `ApiResponds` controller trait with `success()`, `created()`, `noContent()`, `error()`, `validationError()`, `notFound()`, `unauthorized()`, `forbidden()` and `paginated()`.
- Support for API Resources, Resource Collections and length-aware, simple and cursor paginators, with pagination details in `meta.pagination`.
- `ApiExceptionRenderer` for Laravel's `withExceptions()` hook, covering validation (422), authentication (401), authorization (403), not found (404), throttling (429), other HTTP exceptions and server errors (500, details hidden when `app.debug` is off).
- Publishable `api-response.php` config: key names, null-key omission, default messages, pagination key, JSON options, exception paths.
- Optional `response()->api()` macro.
- Support for Laravel 12 and 13 on PHP 8.2+.
