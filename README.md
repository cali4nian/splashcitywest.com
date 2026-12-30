<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework.

In addition, [Laracasts](https://laracasts.com) contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

You can also watch bite-sized lessons with real-world projects on [Laravel Learn](https://laravel.com/learn), where you will be guided through building a Laravel application from scratch while learning PHP fundamentals.

## Agentic Development

Laravel's predictable structure and conventions make it ideal for AI coding agents like Claude Code, Cursor, and GitHub Copilot. Install [Laravel Boost](https://laravel.com/docs/ai) to supercharge your AI workflow:

```bash
composer require laravel/boost --dev

php artisan boost:install
```

Boost provides your agent 15+ tools and skills that help agents build Laravel applications while following best practices.

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## Safe Local Development

To ensure local design and feature work never affects production services:

- Keep `APP_ENV=local` in your `.env`.
- Use local-only endpoints for `APP_URL`, `DB_HOST`, `REDIS_HOST`, and `MAIL_HOST`.
- The app includes a local safety guard (`LOCAL_SAFETY_CHECK=true`) that blocks startup if those values look non-local.
- Configure Mailtrap credentials for local email delivery (`MAIL_MAILER=mailtrap`, `MAILTRAP_HOST`, `MAILTRAP_PORT`, `MAILTRAP_USERNAME`, `MAILTRAP_PASSWORD`).
- Newsletter sends are rate-limited with `NEWSLETTER_SEND_BATCH_SIZE`, `NEWSLETTER_SEND_BATCH_DELAY_US`, and `NEWSLETTER_SEND_DAILY_LIMIT` (defaults: 10, 2000000, and 4000).
- Newsletter campaigns are queued in the background. The app attempts to auto-start a worker per campaign (`queue:work --stop-when-empty`). You can control this with `NEWSLETTER_AUTO_START_QUEUE_WORKER`, `NEWSLETTER_AUTO_START_QUEUE_NAME`, and `NEWSLETTER_AUTO_START_QUEUE_WORKER_MAX_TIME_SECONDS`.
- The Newsletter admin "Send Mass Email" panel supports optional recipient targeting by random count and by max prior send count (for example, `0` targets never-sent contacts).
- The Newsletter admin "Send Mass Email" panel includes a manual "Send Test Email" action for one-off preview sends to any email address.
- The Newsletter admin page includes a "Campaign Queue Status" panel with queued/running/completed/halted run history and send progress.
- Never run deployment or production sync commands from this project directory unless intended.

If you intentionally need a remote endpoint during local debugging, set `LOCAL_SAFETY_CHECK=false` temporarily in `.env`.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
