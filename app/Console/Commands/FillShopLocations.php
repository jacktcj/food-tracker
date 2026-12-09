<?php

namespace App\Console\Commands;

use App\Models\Shop;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Throwable;

class FillShopLocations extends Command
{
    protected $signature = 'shops:fill-locations';

    protected $description = 'Fill in the state and area of shops that have none yet, from their pin (OpenStreetMap)';

    public function handle(): int
    {
        $shops = Shop::whereNull('state')->orWhereNull('area')->get();

        if ($shops->isEmpty()) {
            $this->info('Every shop already has a state and area.');

            return self::SUCCESS;
        }

        foreach ($shops as $i => $shop) {
            if ($i > 0) {
                Sleep::for(1100)->milliseconds(); // Nominatim allows one request per second
            }

            try {
                $address = Http::withHeaders(['User-Agent' => config('services.nominatim.user_agent')])
                    ->timeout(15)
                    ->get('https://nominatim.openstreetmap.org/reverse', [
                        'format' => 'jsonv2',
                        'zoom' => 18,
                        'accept-language' => 'en',
                        'lat' => $shop->latitude,
                        'lon' => $shop->longitude,
                    ])
                    ->throw()
                    ->json('address', []);
            } catch (Throwable $e) {
                $this->warn("{$shop->name}: lookup failed, try again later ({$e->getMessage()})");

                continue;
            }

            $place = Shop::placeFromAddress($address);
            $shop->state = $shop->state ?? $place['state'];
            $shop->area = $shop->area ?? $place['area'];
            $shop->save();

            $this->line("{$shop->name}: ".($shop->state ?? '?').' / '.($shop->area ?? '?'));
        }

        return self::SUCCESS;
    }
}
