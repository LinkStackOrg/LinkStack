# Discret Group link page

This fork of LinkStack adds a ready-made page for Discret Group.

| Path | What it does |
|---|---|
| `themes/discret` | Theme with the Discret colours, fonts and logo |
| `blocks/site` | "Website card" block: title, one-line description and link, editable in the admin panel |
| `Dockerfile`, `docker/` | Container for Dokploy |
| `app/Console/Commands/InstallDiscret.php` | `php artisan discret:install`: database, admin account, theme and links |

## Deploy on Dokploy

1. Create an **Application** and connect this repository and branch.
2. Build type: **Dockerfile**, path `Dockerfile`.
3. Under **Advanced > Volumes**, add a **volume mount** with mount path `/data`. Do this before the first deploy: the database, settings, uploaded images and admin account live there, and without it every deploy starts from zero.
4. Under **Domains**, add your domain with container port `80` and HTTPS on. Point the domain's DNS at the Dokploy server first.
5. Deploy, then open the logs. The admin e-mail and password are printed once, on the first start. Log in at `/login` and change the password.

Keep it to one replica, because the database is a single SQLite file.

The installer runs only on the first start, so redeploying keeps edits made in the admin panel. To load links changed in code, run this in the container's terminal:

```bash
su -s /bin/sh www-data -c "php artisan discret:install"
```

## Run locally

Needs PHP 8.1+ and Composer.

```bash
composer install
php artisan discret:install
php -S 127.0.0.1:8000 server.php
```

## Change the links

Log in at `/login`, then open Links. Social profiles use LinkStack's built-in buttons; websites use "Website card".

The founder card is marked "Coming soon", so it has no link yet. When `abdulhadi.discretdigital.com` is live, edit that card and untick "Coming soon". Running the installer again keeps this choice.

Running `discret:install` again restores the original text and order of the built-in links and recreates any that were deleted. Links added in the admin panel, click counts and the password are kept. To change the defaults permanently, edit `LINKS` in `InstallDiscret.php`.
