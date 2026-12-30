# Vermont towns

A map for recording which of Vermont's 256 municipalities, gores and grants
you've visited, each with an optional date and notes.

- **Accounts** are by invitation: an administrator creates one-time links, which
  last 14 days, on the Account page.
- **Maps are private** unless their owner creates a public link. The link shows
  the owner's username and which places are filled in, never dates or notes.

It's a small PHP 8.5 app ([Slim](https://www.slimframework.com/), Twig, SQLite)
with a [Leaflet](https://leafletjs.com/) map. There's no JavaScript build step.

## Development

Needs only Docker.

```bash
docker run --rm -v "$PWD:/app" -w /app composer:2 composer install --ignore-platform-req=php
docker compose up -d
docker compose exec app php bin/console.php create-admin <username>
docker compose exec app vendor/bin/phpunit
```

The app is then at <http://localhost:8080>.

| Path | What's there |
|---|---|
| `src/AppFactory.php` | Routes and wiring: start here |
| `src/Database.php` | The schema, as a list of migrations that run by themselves |
| `public/` | The only directory the web server exposes |
| `var/` | The database and sessions. Not in git |

## Places

`data/places.json` and `public/data/places.geojson` are generated from the
[state's town boundaries](https://geodata.vermont.gov/) by
`bin/build-places.sh`. Visits refer to places by their Census GEOID, so if a
rebuild changes an ID, the visits stored under the old one need updating.

The state's data doesn't say which places are cities, unorganized towns, gores
or grants. Those are listed in `bin/describe-places.js`.

## Deployment

The server needs PHP 8.5 with `mbstring` and `pdo_sqlite` (on Ubuntu, the
`php8.5-sqlite3` package), and its own host name: the app expects to be at `/`.

1. Check the project out, for example in `/var/www/vermont-towns`, and run
   `composer install --no-dev --optimize-autoloader`.
2. Let PHP write to `var/`, and nobody else read it:

   ```bash
   sudo install -d -o www-data -g www-data -m 700 /var/www/vermont-towns/var
   ```

3. Add a virtual host that exposes only `public/`:

   ```apache
   <VirtualHost *:443>
       ServerName towns.example.com
       # Plus the server's usual TLS and logging directives.
       DocumentRoot /var/www/vermont-towns/public

       <Directory /var/www/vermont-towns/public>
           Require all granted
           Options -Indexes
           DirectoryIndex index.php
           FallbackResource /index.php
           <FilesMatch \.php$>
               SetHandler "proxy:unix:/var/run/php/php8.5-fpm.sock|fcgi://localhost"
           </FilesMatch>
       </Directory>
   </VirtualHost>
   ```

4. Create the first account, as the user PHP runs as:

   ```bash
   sudo -u www-data php /var/www/vermont-towns/bin/console.php create-admin <username>
   ```

**Forgotten passwords:** the app sends no email. Run the same script with
`reset-password <username>`.

**Backups:** everything people enter is in `var/visits.sqlite`. Copy it with
`sqlite3 var/visits.sqlite ".backup visits-backup.sqlite"`, which is safe while
the app is running.

## License

Copyright © 2026 Adam Franco

This program is free software: you can redistribute it and/or modify it under
the terms of the GNU General Public License as published by the Free Software
Foundation, either version 3 of the License, or (at your option) any later
version. It comes with no warranty. See [LICENSE](LICENSE) for the details.

Leaflet, in `public/vendor/leaflet`, has
[its own license](public/vendor/leaflet/LICENSE). The boundary data comes from
the [Vermont Center for Geographic Information](https://vcgi.vermont.gov/).
