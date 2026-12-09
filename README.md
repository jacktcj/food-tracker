# Food Nearby

A small Laravel 13 app for sharing food shops around Malaysia. Users and shops are stored in MySQL (TiDB Cloud).

- **Register / log in** with a name and password.
- **Dashboard** (`/dashboard`) lists every shop. Anyone can add a shop; only the person who added it can edit or delete it. **Nearest first** sorts the list by distance from you.
- **Add a shop** (`/shops/create`) asks for a name, an optional description and a location, and you pin it on a map of Malaysia. To pin it, click the map, drag the pin, search for a place or use your current location. If you leave the location empty, it's filled in from the pin.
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
