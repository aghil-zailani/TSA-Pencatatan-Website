# Repository Guidelines

## Project Structure
This is a Laravel 12 application (PHP 8.2+). Application logic lives in `app/` (models, middleware, exports, providers); HTTP routes are in `routes/`; Blade views and frontend assets are in `resources/`; public files are in `public/`. Database migrations, factories, and seeders belong in `database/`. Tests are organized under `tests/Feature` and `tests/Unit`. Vite configuration and frontend dependencies are defined in `vite.config.js` and `package.json`.

## Build, Test, and Development
- `composer install` installs PHP dependencies; `npm install` installs frontend dependencies.
- `composer run dev` starts the Laravel server, queue listener, and Vite development server together.
- `npm run dev` runs only the Vite asset server; `npm run build` compiles production assets.
- `php artisan migrate` applies database migrations after configuring `.env`.
- `composer test` runs the PHPUnit suite via `php artisan test`.

## Coding Style
Follow Laravel conventions and existing neighboring code. Use PSR-4 namespaces and `StudlyCase` class names; use descriptive `camelCase` methods and variables. Keep controllers focused and put reusable domain behavior in appropriate classes. Format PHP with `vendor/bin/pint`; keep Blade, CSS, and JavaScript consistent with the surrounding files.

## Testing
Use PHPUnit, with feature tests in `tests/Feature` for HTTP and workflow behavior and unit tests in `tests/Unit` for isolated logic. Name test files with the `*Test.php` suffix and test methods descriptively (for example, `test_user_can...`). Run the full suite with `composer test`, or a focused test with `php artisan test tests/Feature/SomeTest.php`. Add coverage for changed behavior and relevant edge cases.

## Commits and Pull Requests
No project-specific commit convention is documented; use short imperative subjects that describe the change (for example, `Fix barang report date grouping`). Keep each commit focused. Pull requests should explain the user-visible change, list notable implementation choices, reference related issues, and include screenshots for UI changes. Mention tests run and any required migration or configuration updates.

## Configuration and Data Safety
Keep credentials and environment-specific values in `.env`; never commit secrets. Review migrations and seeders for unintended data changes before submitting.

## Documentation
Project docs live in `docs/`; start at [`docs/README.md`](docs/README.md). Keep that index and this table in sync when adding, moving, or deleting docs.

| Document | Purpose |
|---|---|
| [Developer guide](docs/developer-guide.md) | Run the project, roles, per-company data isolation, main flows, code layout. |
| [API for Postman](docs/api-postman.md) | API endpoints, fields, and validation rules. |
| [Sitemap](docs/sitemap.md) | Web pages per role. |
| [ADRs](docs/adr/README.md) | Approved architecture decisions. |

## Architecture Decision Records (ADRs)
`docs/adr/` holds short, append-only records of why a structural choice was made. Never create an ADR unprompted. When a change is a new cross-cutting convention, a data-model seam, an auth/isolation invariant, or a choice between competing approaches where a viable alternative was rejected for real reasons, ask the user whether they want one. Name files `NNNN-kebab-title.md`, numbered after the highest existing file, with the sections Context, Decision, Alternatives Considered (one `###` per rejected option with Pros, Cons, and Rejected), and Consequences. Add each new ADR to `docs/adr/README.md`. Never rewrite a past ADR: record a reversal in a new ADR and mark the old one `Superseded by NNNN`.
