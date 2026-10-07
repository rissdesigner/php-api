<?php

namespace App\Services;

use App\Models\Currency;
use App\Models\ExchangeRate;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ExchangeRateService
{
    public function rateFor(Currency $currency): string
    {
        if ($currency->slug !== 'USD') {
            return (string) $currency->rate;
        }

        return $this->todayUsdRate($currency);
    }

    /**
     * Banxico is queried at most once per day; the history row doubles as that marker.
     */
    public function todayUsdRate(Currency $usd): string
    {
        $today = now(config('services.banxico.timezone'))->toDateString();
        $stored = ExchangeRate::query()->whereDate('date', $today)->value('exchange_rate');

        if ($stored !== null) {
            return (string) $stored;
        }

        $fetched = $this->fetchFromBanxico();

        if ($fetched === null) {
            return (string) (ExchangeRate::query()->orderByDesc('date')->value('exchange_rate') ?? $usd->rate);
        }

        $rate = ExchangeRate::query()->firstOrCreate(['date' => $today], ['exchange_rate' => $fetched]);
        $usd->update(['rate' => $rate->exchange_rate]);

        return (string) $rate->exchange_rate;
    }

    private function fetchFromBanxico(): ?string
    {
        $config = config('services.banxico');

        if (empty($config['token'])) {
            Log::warning('Banxico exchange rate skipped: BANXICO_TOKEN is not configured.');

            return null;
        }

        try {
            $response = Http::withHeaders(['Bmx-Token' => $config['token']])
                ->acceptJson()
                ->timeout($config['timeout'])
                ->get("{$config['url']}/series/{$config['series']}/datos/oportuno");
        } catch (ConnectionException $exception) {
            Log::warning('Banxico exchange rate request failed.', ['error' => $exception->getMessage()]);

            return null;
        }

        // Banxico returns "N/E" when the series has no published value.
        $value = str_replace(',', '', (string) $response->json('bmx.series.0.datos.0.dato'));

        if (! $response->successful() || ! is_numeric($value) || (float) $value <= 0) {
            Log::warning('Banxico exchange rate response was not usable.', [
                'status' => $response->status(),
                'dato' => $response->json('bmx.series.0.datos.0.dato'),
            ]);

            return null;
        }

        return $value;
    }
}
