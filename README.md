# Storix

**Studio Management System**

Storix is a modern Studio Management System built with [Laravel 13](https://laravel.com).

<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

---

## About Storix

Storix provides studio operational management powered by a robust Laravel 13 backend:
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

Storix incorporates agentic development configurations with [Laravel Boost](https://laravel.com/docs/ai) for AI-assisted development workflows:

```bash
composer require laravel/boost --dev
php artisan boost:install
```

## Testing

Run the test suite using Pest:
```bash
php artisan test
```

## License

The Storix project is open-source software licensed under the [MIT license](https://opensource.org/licenses/MIT).
