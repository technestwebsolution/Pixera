# Pixera

**Studio Management System**

Pixera is a modern Studio Management System built with [Laravel 13](https://laravel.com).

Official repository: [technestwebsolution/Pixera](https://github.com/technestwebsolution/Pixera).

Pixera is the approved replacement name for Storix. Architecture decisions and development progress are retained. See the [rename record and proposed legacy-identifier migration plan](docs/development/project-renaming.md) for intentionally preserved infrastructure names.

<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

---

## About Pixera

Pixera provides studio operational management powered by a robust Laravel 13 backend:
- RESTful API architecture
- Secure token-based authentication via Laravel Sanctum
- High-performance database migrations and Eloquent ORM
- Modern toolchain configured with Pest PHP, Tailwind CSS, and Vite

## Getting Started

### Prerequisites
- PHP 8.2+
- Composer
- Node.js & npm

### Setup
1. Clone the repository and configure your environment:
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```
2. Install PHP and JavaScript dependencies:
   ```bash
   composer install
   npm install
   ```
3. Run migrations and start the development server:
   ```bash
   php artisan migrate
   php artisan serve
   ```

## Agentic Development

Pixera incorporates agentic development configurations with [Laravel Boost](https://laravel.com/docs/ai) for AI-assisted development workflows:

```bash
composer require laravel/boost --dev
php artisan boost:install
```

## Testing

Follow the [testing strategy](docs/testing/testing-strategy.md) and [quality gates](docs/development/quality-gates.md). PostgreSQL tests require the separately approved private testing profile; the standard suite uses in-memory SQLite.

Run the test suite using Pest:
```bash
php artisan test
```

## Source export

Generate a sanitized snapshot of current source and documentation with `pwsh -NoProfile -File scripts/export-source.ps1`. The default output is `pixera-source.zip`; existing archives are never overwritten. Review the export scan results before sharing.

Run `pwsh -NoProfile -File scripts/test-source-export.ps1` for synthetic export regressions. See [source-export security](docs/development/source-export-security.md) for exclusions, verification, completed Phase 0.7.4 security closure and the approved legacy archive quarantine/rollback procedure.

## License

The Pixera project is open-source software licensed under the [MIT license](https://opensource.org/licenses/MIT).
