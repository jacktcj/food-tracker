# Food Nearby

A small Laravel 13 app for sharing food shops around Malaysia. Users and shops are stored in MySQL (TiDB Cloud).

- **Register / log in** with a name and password.
- **Dashboard** (`/dashboard`) lists every shop. Anyone can add a shop; only the person who added it can edit or delete it. **Nearest first** sorts the list by distance from you.
- **Add a shop** (`/shops/create`) asks for a name, an optional description and a location, and you pin it on a map of Malaysia. To pin it, click the map, drag the pin, search for a place or use your current location. If you leave the location empty, it's filled in from the pin.
- **Paste a Google Maps link or the shop's details** on the Add-shop page. A Google Maps link (share link or full link) gives the name and exact pin. Text copied from a post or message (RedNote, Facebook, WhatsApp…) gives the name (a `Name:` line or 《…》), the address (a `📍`/`Address:`/`地址` line, or a line with a postcode), state and area, hours, price and phone, and the rest as the description. Only what's pasted is read; Google share links are expanded by following their redirect, and only to Google addresses.
- **Map** (`/map`) shows every shop pinned on Malaysia. Click a pin for details and directions, or click an empty spot to add a shop there.

Maps use [Leaflet](https://leafletjs.com) with OpenStreetMap tiles. Place search and address lookup use OpenStreetMap's Nominatim service. None of them needs an API key.

## Run it

You need Docker. PHP doesn't have to be installed on your machine.

First-time setup after cloning:

```sh
cp .env.example .env                                   # then fill in DB_USERNAME and DB_PASSWORD
docker compose run --rm app composer install           # builds the image, installs PHP packages
docker compose run --rm app php artisan key:generate
docker compose run --rm app php artisan migrate        # creates the users and shops tables
```

After that:

```sh
docker compose up -d          # http://localhost:8090
docker compose down           # stop
```

To use a different port, set `APP_PORT` (for example `APP_PORT=9000`) in `.env`.

## Database

The connection settings are in `.env` (`DB_*`). TiDB Cloud needs TLS, so `MYSQL_ATTR_SSL_CA` points at the CA bundle.

```sh
docker compose run --rm app php artisan migrate   # create the users and shops tables
```

## State and area

Shops are grouped on the dashboard by state, then area. Both fill in from the pin when a shop is added. For shops saved before these fields existed, run:

```sh
docker compose run --rm app php artisan shops:fill-locations
```

This looks up each shop's pin with OpenStreetMap, one per second, and only fills in what's missing.

## Deploy to Render

1. In Render, go to **New → Web Service** and connect this repo. Choose **Docker** as the language and **Singapore** as the region (the TiDB cluster is in `ap-southeast-1`).
2. Under **Environment Variables**, click **Add from .env**, paste the block below and fill in the empty values. Make the `APP_KEY` with `docker compose run --rm app php artisan key:generate --show`.

   ```
   APP_NAME="Food Nearby"
   APP_ENV=production
   APP_DEBUG=false
   APP_KEY=
   APP_URL=https://YOUR-SERVICE.onrender.com
   DB_CONNECTION=mysql
   DB_HOST=gateway01.ap-southeast-1.prod.aws.tidbcloud.com
   DB_PORT=4000
   DB_DATABASE=test
   DB_USERNAME=
   DB_PASSWORD=
   MYSQL_ATTR_SSL_CA=/etc/ssl/cert.pem
   SESSION_DRIVER=cookie
   SESSION_SECURE_COOKIE=true
   CACHE_STORE=file
   QUEUE_CONNECTION=sync
   LOG_CHANNEL=stderr
   ```

3. Optionally, set **Health Check Path** to `/up`.

Each time the container starts, `docker/start.sh` caches the config, runs any new migrations and starts Apache on Render's `$PORT`. Logins are kept in an encrypted browser cookie (`SESSION_DRIVER=cookie`), so restarts and redeploys don't log people out.

## Tests

The tests run on an in-memory SQLite database, so they don't touch TiDB.

```sh
docker compose run --rm app php artisan test
```

## Where things are

| What | File |
| --- | --- |
| Routes | `routes/web.php` |
| Register / login / logout | `app/Http/Controllers/AuthController.php` |
| Dashboard, map, add/edit/delete shops | `app/Http/Controllers/ShopController.php` |
| Shop validation (pin must be inside Malaysia) | `app/Http/Requests/ShopRequest.php`, `Shop::BOUNDS` in `app/Models/Shop.php` |
| Who can edit/delete a shop | `app/Policies/ShopPolicy.php` |
| Map code (overview + pin picker) | `public/js/malaysia-map.js` |
| Styles | `public/css/app.css` |
| Pages | `resources/views/` |
| Tables | `database/migrations/` |
