# Discret Group link page

This fork of LinkStack adds a ready-made page for Discret Group.

| Path | What it does |
|---|---|
| `themes/discret` | Theme with the Discret colours, fonts and logo |
| `blocks/site` | "Website card" block: title, one-line description and link, editable in the admin panel |
| `app/Console/Commands/InstallDiscret.php` | `php artisan discret:install`: database, admin account, theme and links |

## Install

Needs PHP 8.0+ and Composer. Tested on PHP 8.3 with SQLite.

```bash
composer update nunomaduro/collision symfony/yaml --with-dependencies
php artisan discret:install
```

The first command is an `update` because the upstream `composer.lock` is missing those two packages, so a plain `composer install` stops with an error.

The installer prints the admin password once. Use `--email=you@example.com` to choose a different login e-mail.

To view it locally, open http://127.0.0.1:8000 after running:

```bash
php -S 127.0.0.1:8000 server.php
```

In production, serve this folder with Apache or Nginx over HTTPS. The `.htaccess` file blocks access to `.env` and the database on Apache only; on Nginx, add equivalent rules.

## Change the links

Log in at `/login`, then open Links. Social profiles use LinkStack's built-in buttons; websites use "Website card".

The founder card is marked "Coming soon", so it has no link yet. When `abdulhadi.discretdigital.com` is live, edit that card and untick "Coming soon". Running the installer again keeps this choice.

Running `discret:install` again restores the original text and order of the built-in links and recreates any that were deleted. Links added in the admin panel, click counts and the password are kept. To change the defaults permanently, edit `LINKS` in `InstallDiscret.php`.
