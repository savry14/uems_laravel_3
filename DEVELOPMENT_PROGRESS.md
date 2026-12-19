# NUM Events Backend Progress

Last verified: 15 December 2026 (Asia/Phnom_Penh)

| Requirement | Status | Verification |
| --- | --- | --- |
| Laravel, PHP, Composer, and Boost setup | COMPLETED | PHP 8.5.11, Composer 2.10.3, Laravel Boost 2.11.1; `boost:install` completed. |
| PostgreSQL configuration and connection | COMPLETED | Connected to `uems_app_3` at `127.0.0.1:5432`. |
| Authentication and token system removal | COMPLETED | Sanctum package, token use, bearer authentication, and authentication middleware removed. Existing database records and tables were preserved. |
| API routing and Flutter CORS | COMPLETED | `/api` routes registered; CORS permits configurable origins (all origins by default). |
| Users, events, and registration schema | COMPLETED | Migrations applied with foreign keys, a unique registration constraint, and indexes. |
| Models, relationships, casts, and resources | COMPLETED | Eloquent models and API resources are implemented. |
| User APIs | COMPLETED | Public user creation, listing, retrieval, and ID-based updates validate input and hash passwords. |
| Event APIs | COMPLETED | Public list, featured selection, detail, search, category filtering, capacity fields, create, update, and delete APIs are implemented. |
| Registration APIs | COMPLETED | Public ID-based registration, listing, duplicate/capacity rules, cancellation, re-registration, and status filtering are implemented. |
| Validation and API responses | COMPLETED | Form requests and standardized JSON exception responses are implemented. |
| Clean database initialization | COMPLETED | `DatabaseSeeder` intentionally creates no business data. Users, events, and registrations are created through their APIs. |
| OpenAPI documentation | COMPLETED | Served at `GET /api/openapi.yaml`. |
| Automated API testing | COMPLETED | 8 tests / 60 assertions pass using public requests without Authorization or Bearer headers. |

Environment note: `php artisan db:show --counts` cannot render counts because the installed PHP lacks optional `intl`. The PostgreSQL connection, migrations, seeders, and API functionality are unaffected.
