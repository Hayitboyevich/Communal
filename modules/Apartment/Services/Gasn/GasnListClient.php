<?php

namespace Modules\Apartment\Services\Gasn;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * back-turarjoy.kommunal.uz/api/gasn/* paginatsiyali ro'yxatlari uchun klient.
 *
 * Javob: {status, data: {current_page, data: [...], last_page, next_page_url, total, ...}, message, code, erros}
 * Rate limit (100/daqiqa) oshsa HTTP 200 + {"status":false,"code":429,"message":"Too Many Attempts."} keladi,
 * shuning uchun Http::retry() buni ushlamaydi — bu yerda alohida kutib qayta so'raladi.
 */
class GasnListClient
{
    private const MAX_RATE_LIMIT_RETRIES = 5;

    /**
     * @return array{data: array, current_page: int, last_page: int, next_page_url: ?string, total: int}
     */
    public function fetchPage(string $url, int $page): array
    {
        for ($attempt = 0; ; $attempt++) {
            $response = $this->request($url, $page);

            if ($this->isRateLimited($response) && $attempt < self::MAX_RATE_LIMIT_RETRIES) {
                $wait = $this->retryAfter($response);
                Log::info('GASN list rate limit, kutilmoqda', ['url' => $url, 'page' => $page, 'wait' => $wait]);
                sleep($wait);
                continue;
            }

            if (!$response->successful() || $response->json('status') !== true || !is_array($response->json('data.data'))) {
                throw new RuntimeException("GASN API xato qaytardi ({$url}?page={$page}, http={$response->status()}): "
                    . mb_substr($response->body(), 0, 500));
            }

            return $response->json('data');
        }
    }

    /**
     * Sahifalarni ketma-ket qaytaradi: [page => paginator].
     */
    public function pages(string $url, int $fromPage = 1, int $maxPages = 0): \Generator
    {
        $page = max(1, $fromPage);
        $processed = 0;

        do {
            $paginator = $this->fetchPage($url, $page);
            yield $page => $paginator;

            $processed++;
            $lastPage = (int) ($paginator['last_page'] ?? $page);
            $hasNext = !empty($paginator['next_page_url']) && $page < $lastPage && !empty($paginator['data']);
            $page++;
        } while ($hasNext && ($maxPages === 0 || $processed < $maxPages));
    }

    private function request(string $url, int $page): Response
    {
        return Http::withBasicAuth(
            config('services.turar_joy_list.login'),
            config('services.turar_joy_list.password')
        )
            ->acceptJson()
            ->timeout((int) config('services.turar_joy_list.timeout', 60))
            // tarmoq xatolari / 5xx uchun; 429 body ichida keladi
            ->retry(3, 2000, fn ($e) => !$e instanceof \Illuminate\Http\Client\RequestException
                || $e->response->serverError(), throw: false)
            ->get($url, ['page' => $page]);
    }

    private function isRateLimited(Response $response): bool
    {
        return $response->status() === 429 || (int) $response->json('code') === 429;
    }

    private function retryAfter(Response $response): int
    {
        $header = (int) $response->header('Retry-After');

        return $header > 0 ? $header + 1 : (int) config('services.turar_joy_list.rate_limit_wait', 61);
    }
}
