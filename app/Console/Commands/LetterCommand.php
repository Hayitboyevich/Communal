<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Modules\Apartment\Const\LetterStatus;
use Modules\Apartment\Models\Letter;
use Psr\Log\LoggerInterface;
use Throwable;

class LetterCommand extends Command
{

    protected $signature = 'app:letter';

    public function handle()
    {
        $letters = Letter::query()
                ->where('status', 2)
            ->whereNotNull('letter_id')
            ->limit(300)
            ->get();

        if ($letters->isEmpty()) {
            $this->info('Yuborilmagan xatlar yo‘q');
            return;
        }

        $token = $this->authPost();

        $bar = $this->output->createProgressBar($letters->count());
        $bar->start();

        foreach ($letters as $letter) {
            try {
                $this->checkLetter($letter, $token);
            } catch (Throwable $e) {
                $this->logger()->error('Xatni tekshirishda xatolik', $this->letterContext($letter, [
                    'exception' => get_class($e),
                    'error' => $e->getMessage(),
                ]));

                throw $e;
            }

            $bar->advance();
        }

        $bar->finish();
        $this->newLine();
        $this->info('Barcha xatlar tekshirildi');
    }

    private function checkLetter(Letter $letter, ?string $token): void
    {
        $url = config('apartment.hybrid.url') . '/api/mail/' . $letter->letter_id;

        $response = Http::withHeaders([
            'Authorization' => 'Bearer ' . $token,
        ])->get($url);

        if (!$response->successful()) {
            $this->logger()->error('Pochta xizmati xatolik qaytardi', $this->letterContext($letter, [
                'http_status' => $response->status(),
                'body' => Str::limit($response->body(), 1000),
            ]));
            return;
        }

        $arr = $response->json();

        if (empty($arr['Perform'])) {
            $this->logger()->info('Xat jarayonda', $this->letterContext($letter));
            return;
        }

        $type = $arr['Perform']['Type'];
        $status = LetterStatus::getStatus($type);
        $letter->update(['status' => $status]);

        $context = $this->letterContext($letter, ['type' => $type, 'status' => $status]);

        match ($status) {
            LetterStatus::SuccessDelivered,
            LetterStatus::ReceiverDead => $this->logger()->info('Xat yetkazildi', $context),
            LetterStatus::Process,
            LetterStatus::TryPerform => $this->logger()->info('Xat jarayonda', $context),
            default => $this->logger()->warning('Xat yetkazilmadi', $context),
        };
    }

    private function letterContext(Letter $letter, array $extra = []): array
    {
        return ['id' => $letter->id, 'letter_id' => $letter->letter_id] + $extra;
    }

    private function logger(): LoggerInterface
    {
        return Log::channel('letter');
    }

    private function authPost()
    {
        $token = null;
        $url = config('apartment.hybrid.url').'/token';

        $data = [
            'grant_type' => config('apartment.hybrid.grant_type'),
            'client_id'   => config('apartment.hybrid.client_id'),
            'client_secret'   => config('apartment.hybrid.client_secret'),
        ];

        try {
            $response = Http::withHeaders([
                'Content-Type' => 'application/x-www-form-urlencoded',
            ])->withBody(http_build_query($data), 'application/x-www-form-urlencoded')
                ->get($url);

            if ($response->successful()) {
                $token = $response->json()['access_token'];
            }

            if (!$token) {
                $this->logger()->error('Pochta xizmatidan token olinmadi', [
                    'http_status' => $response->status(),
                    // Muvaffaqiyatli javobda maxfiy ma'lumot bo'lishi mumkin
                    'body' => $response->successful() ? null : Str::limit($response->body(), 1000),
                ]);
            }
        } catch (Throwable $e) {
            $this->logger()->error('Token olishda xatolik', [
                'exception' => get_class($e),
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }

        return $token;
    }


}
