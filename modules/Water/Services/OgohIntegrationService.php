<?php

namespace Modules\Water\Services;

use App\Models\District;
use App\Models\Region;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Apartment\Const\MonitoringHistoryType;
use Modules\Apartment\Enums\MonitoringStatusEnum;
use Modules\Apartment\Models\Monitoring;
use Modules\Apartment\Models\MonitoringHistory;
use Modules\Water\Const\CategoryType;
use Modules\Water\Const\ProtocolHistoryType;
use Modules\Water\Const\Step;
use Modules\Water\Const\TypeList;
use Modules\Water\Enums\ProtocolStatusEnum;
use Modules\Water\Models\OgohAppeal;
use Modules\Water\Models\OgohCallback;
use Modules\Water\Models\OgohSphereMap;
use Modules\Water\Models\Protocol;
use Modules\Water\Models\ProtocolHistory;

/**
 * "Ogoh fuqaro" integratsiyasi.
 *
 *  1. Ogoh fuqaro murojaatni POST /api/ogoh/integration/appeals ga yuboradi -> receive():
 *     tizim sozlamasidagi target bo'yicha protokol (Suv nazorati) yoki monitoring (Uy-joy nazorati) yaratiladi.
 *  2. Protokol/monitoring tarixiga yozuv qo'shilganda (HistoryService::createHistory) -> onHistory() outbox ga yozadi.
 *  3. Commit dan keyin darhol, o'xshamasa cron (ogoh:send-callbacks) ogoh fuqaroga yuboradi.
 *
 * Ogoh fuqaro statuslari: 1 ko'rib chiqilmoqda, 2 hal qilindi, 3 rad etildi, 5 tushuntirish berildi,
 * null - status siz xabar.
 */
class OgohIntegrationService
{
    const OGOH_PROGRESS = 1;
    const OGOH_CLOSED = 2;
    const OGOH_REJECTED = 3;
    const OGOH_EXPLANATION = 5;

    /** Qayta urinishlar orasidagi kutish (daqiqa) */
    const BACKOFF_MINUTES = [1, 2, 5, 10, 30, 60, 120, 240, 480, 720];

    /** Tarix jadvali -> ogoh_appeals.target */
    const HISTORY_TABLES = [
        'protocol_histories' => OgohAppeal::TARGET_PROTOCOL,
        'monitoring_histories' => OgohAppeal::TARGET_MONITORING,
    ];

    public function config(?string $key = null, $default = null)
    {
        return config('water.ogoh_integration' . ($key ? ".$key" : ''), $default);
    }

    public function systemConfig(?string $code): ?array
    {
        return $code ? $this->config("systems.$code") : null;
    }

    public function targetOf(?string $code): string
    {
        return ($this->systemConfig($code)['target'] ?? null) === OgohAppeal::TARGET_MONITORING
            ? OgohAppeal::TARGET_MONITORING
            : OgohAppeal::TARGET_PROTOCOL;
    }

    // ------------------------------------------------------------------ qabul qilish

    /**
     * Ogoh fuqarodan kelgan murojaatdan protokol yoki monitoring yaratadi.
     * Takroriy so'rovda (o'sha tizim + appeal_id) yangisini yaratmaydi.
     *
     * @return array [OgohAppeal, bool $created]
     * @throws ValidationException
     */
    public function receive(array $payload, User $user): array
    {
        $data = validator($payload, [
            'appeal_id' => 'required|integer|min:1',
            'integration' => 'required|string|max:50',
            'content' => 'required|string',
            'callback_url' => 'required|url',
            'sphere.id' => 'required|integer',
            'sphere.parent_id' => 'nullable|integer',
            'applicant.full_name' => 'required|string|max:255',
            'applicant.phone_number' => 'required|string|max:50',
            'location.province.id' => 'required|integer',
            'location.region.id' => 'nullable|integer',
            'location.address' => 'nullable|string|max:255',
            'location.latitude' => 'nullable|numeric',
            'location.longitude' => 'nullable|numeric',
            'files' => 'nullable|array|max:10',
            'files.*.url' => 'required_with:files|url',
        ])->validate();

        $code = $data['integration'];
        if (!$this->systemConfig($code)) {
            throw ValidationException::withMessages(['integration' => "Tizim sozlanmagan: $code"]);
        }
        $target = $this->targetOf($code);

        $existing = OgohAppeal::query()->where('integration_code', $code)->where('ogoh_appeal_id', $data['appeal_id'])->first();
        if ($existing) {
            return [$existing, false];
        }

        $region = Region::query()->where('soato', $data['location']['province']['id'])->first();
        if (!$region) {
            throw ValidationException::withMessages(['location.province.id' => "Viloyat topilmadi (soato): {$data['location']['province']['id']}"]);
        }
        $districtSoato = $data['location']['region']['id'] ?? null;
        $district = $districtSoato ? District::query()->where('soato', $districtSoato)->first() : null;

        $map = $this->sphereMap($data['sphere']['id'], $data['sphere']['parent_id'] ?? null);
        $typeId = $target === OgohAppeal::TARGET_MONITORING
            ? ($map->monitoring_type_id ?? $this->config('default_monitoring_type_id'))
            : ($map->protocol_type_id ?? $this->config('default_protocol_type_id'));
        if (!$typeId) {
            $what = $target === OgohAppeal::TARGET_MONITORING ? 'monitoring turi' : 'protokol turi';
            throw ValidationException::withMessages(['sphere.id' => "Soha uchun $what biriktirilmagan: {$data['sphere']['id']}"]);
        }

        // Fayllarni tranzaksiyadan oldin yuklab olamiz (tarmoq ishi)
        $folder = $target === OgohAppeal::TARGET_MONITORING ? 'monitoring/images' : 'protocol/images';
        $images = $this->downloadFiles($payload['files'] ?? [], $folder);

        try {
            $appeal = DB::transaction(function () use ($payload, $data, $code, $target, $user, $region, $district, $map, $typeId, $images) {
                $model = $target === OgohAppeal::TARGET_MONITORING
                    ? $this->createMonitoring($data, $region, $district, $typeId)
                    : $this->createProtocol($data, $user, $region, $district, $map, $typeId);
                if ($images) {
                    $model->images()->createMany(array_map(fn($path) => ['url' => $path], $images));
                }

                return OgohAppeal::query()->create([
                    'integration_code' => $code,
                    'ogoh_appeal_id' => $data['appeal_id'],
                    'target' => $target,
                    'protocol_id' => $target === OgohAppeal::TARGET_PROTOCOL ? $model->id : null,
                    'monitoring_id' => $target === OgohAppeal::TARGET_MONITORING ? $model->id : null,
                    'callback_url' => $data['callback_url'],
                    'payload' => $payload,
                ]);
            });
        } catch (QueryException $e) {
            // parallel so'rov xuddi shu murojaatni yaratib ulgurdi
            $existing = OgohAppeal::query()->where('integration_code', $code)->where('ogoh_appeal_id', $data['appeal_id'])->first();
            if ($existing) {
                return [$existing, false];
            }
            throw $e;
        }

        return [$appeal, true];
    }

    /** Suv nazorati: protokol, natija kiritishda, inspektor biriktirilishini kutadi */
    private function createProtocol(array $data, User $user, Region $region, ?District $district, ?OgohSphereMap $map, int $typeId): Protocol
    {
        $location = $data['location'];
        return app(ProtocolService::class)->create([
            'protocol_type_id' => $typeId,
            'defect_id' => $map->defect_id ?? null,
            'protocol_status_id' => ProtocolStatusEnum::ENTER_RESULT->value,
            'step' => Step::ONE,
            'category' => CategoryType::MONITORING,
            'type' => TypeList::OGOH_FUQARO,
            'region_id' => $region->id,
            'district_id' => $district?->id,
            'address' => Str::limit($location['address'] ?? '', 250, ''),
            'description' => $data['content'],
            'lat' => $location['latitude'] ?? null,
            'long' => $location['longitude'] ?? null,
            'fish' => $data['applicant']['full_name'],
            'phone_number' => $data['applicant']['phone_number'],
            'user_id' => $user->id,
        ]);
    }

    /**
     * Uy-joy nazorati: monitoring, "Yangi" holatda, asos - "Murojaat asosida".
     * "Mening uyim" dan kelganlari kabi rahbar inspektor biriktiradi (monitoring/attach).
     */
    private function createMonitoring(array $data, Region $region, ?District $district, int $typeId): Monitoring
    {
        $location = $data['location'];
        $applicant = $data['applicant'];
        $monitoring = Monitoring::query()->create([
            'monitoring_status_id' => MonitoringStatusEnum::NEW->value,
            'monitoring_type_id' => $typeId,
            'monitoring_base_id' => (int)$this->config('monitoring_base_id', 1),
            'step' => Step::ONE,
            'type' => Step::ONE,
            'category' => Step::TWO,
            'region_id' => $region->id,
            'district_id' => $district?->id,
            'address' => $location['address'] ?? null,
            'address_commit' => $location['address'] ?? null,
            'lat' => isset($location['latitude']) ? (string)$location['latitude'] : null,
            'long' => isset($location['longitude']) ? (string)$location['longitude'] : null,
            'desc' => "Ogoh fuqaro №{$data['appeal_id']}: {$data['content']}\nMurojaatchi: {$applicant['full_name']}, {$applicant['phone_number']}",
            'my_home_integration' => false,
        ]);
        (new HistoryService('monitoring_histories'))->createHistory(
            guid: $monitoring->id,
            status: MonitoringStatusEnum::NEW->value,
            type: MonitoringHistoryType::CREATE_FIRST,
            date: null,
        );
        return $monitoring;
    }

    /** Avval sohaning o'zi, keyin bo'limi bo'yicha */
    public function sphereMap(?int $sphereId, ?int $parentId): ?OgohSphereMap
    {
        foreach (array_filter([$sphereId, $parentId]) as $id) {
            if ($map = OgohSphereMap::query()->where('sphere_id', $id)->first()) {
                return $map;
            }
        }
        return null;
    }

    /**
     * Ogoh fuqaro fayllarini public diskka yuklab oladi. Yuklab bo'lmaganlari o'tkazib yuboriladi
     * (havolalari ogoh_appeals.payload da qoladi).
     *
     * @return string[] public disk dagi yo'llar
     */
    public function downloadFiles(array $files, string $folder = 'protocol/images'): array
    {
        $paths = [];
        foreach (array_slice($files, 0, 10) as $file) {
            $url = is_array($file) ? ($file['url'] ?? null) : $file;
            if (!$url) {
                continue;
            }
            try {
                $response = Http::timeout(30)->withOptions(['verify' => (bool)$this->config('verify_ssl', true)])->get($url);
                $body = $response->body();
                if (!$response->successful() || $body === '' || strlen($body) > 50 * 1024 * 1024) {
                    continue;
                }
                $ext = strtolower(pathinfo(parse_url($url, PHP_URL_PATH) ?: '', PATHINFO_EXTENSION)) ?: 'jpg';
                $path = $folder . '/' . Str::random(40) . '.' . preg_replace('/[^a-z0-9]/', '', $ext);
                Storage::disk('public')->put($path, $body);
                $paths[] = $path;
            } catch (\Throwable $e) {
                Log::warning("Ogoh fuqaro faylini yuklab bo'lmadi $url: " . $e->getMessage());
            }
        }
        return $paths;
    }

    // ------------------------------------------------------------------ holat o'zgarishi

    /**
     * Protokol yoki monitoring tarixiga yozuv qo'shilganda chaqiriladi (HistoryService::createHistory).
     * Ogoh fuqarodan kelgan bo'lsa - ogoh fuqaroga yuboriladigan hodisa yaratadi.
     * Hech qachon exception tashlamaydi: asosiy ish integratsiyaga bog'liq bo'lmasligi kerak.
     */
    public function onHistory(string $table, int $guid, int $type, ?int $historyId, ?string $comment = null): void
    {
        try {
            $target = self::HISTORY_TABLES[$table] ?? null;
            if (!$target) {
                return;
            }
            $createFirst = $target === OgohAppeal::TARGET_MONITORING ? MonitoringHistoryType::CREATE_FIRST : ProtocolHistoryType::CREATE_FIRST;
            if ($type === $createFirst) {
                return;
            }
            $appeal = OgohAppeal::query()->where('target', $target)->where("{$target}_id", $guid)->first();
            if (!$appeal || !($model = $appeal->{$target})) {
                return;
            }

            [$ogohStatus, $label] = $target === OgohAppeal::TARGET_MONITORING
                ? $this->mapMonitoringStatus($model, $type)
                : $this->mapProtocolStatus($model, $type);
            $text = trim(implode('. ', array_filter([$label, trim((string)$comment)])));

            $this->queue($appeal, $ogohStatus, $text, $historyId ? "communal-$table-$historyId" : null, $historyId);
        } catch (\Throwable $e) {
            Log::error("Ogoh callback yaratilmadi ($table #$guid): " . $e->getMessage());
        }
    }

    /**
     * Protokol holati -> ogoh fuqaro statusi.
     *
     * @return array [ogohStatus|null, izoh]
     */
    public function mapProtocolStatus(Protocol $protocol, int $type): array
    {
        $status = $protocol->protocol_status_id instanceof ProtocolStatusEnum
            ? $protocol->protocol_status_id
            : ProtocolStatusEnum::tryFrom((int)$protocol->protocol_status_id);

        if ($status === ProtocolStatusEnum::CONFIRMED) {
            return [self::OGOH_CLOSED, "Ko'rsatma bajarildi, muammo bartaraf etildi"];
        }
        if ($status === ProtocolStatusEnum::NOT_DEFECT && $protocol->is_finished) {
            return [self::OGOH_EXPLANATION, 'Tekshiruv natijasida kamchilik aniqlanmadi'];
        }
        if ($status === ProtocolStatusEnum::REJECTED) {
            return [self::OGOH_REJECTED, 'Murojaat rad etildi'];
        }
        return [self::OGOH_PROGRESS, ProtocolHistoryType::getLabel($type)];
    }

    /**
     * Monitoring holati -> ogoh fuqaro statusi.
     *
     * @return array [ogohStatus|null, izoh]
     */
    public function mapMonitoringStatus(Monitoring $monitoring, int $type): array
    {
        $status = $monitoring->monitoring_status_id instanceof MonitoringStatusEnum
            ? $monitoring->monitoring_status_id
            : MonitoringStatusEnum::tryFrom((int)$monitoring->monitoring_status_id);

        if ($status === MonitoringStatusEnum::DONE) {
            return [self::OGOH_CLOSED, "Ko'rsatma bajarildi, qoidabuzarlik bartaraf etildi"];
        }
        if ($status === MonitoringStatusEnum::FIXED) {
            return [self::OGOH_CLOSED, "Qoidabuzarlik bo'yicha chora ko'rildi"];
        }
        if ($status === MonitoringStatusEnum::NOT_DEFECT) {
            return [self::OGOH_EXPLANATION, 'Tekshiruv natijasida qoidabuzarlik aniqlanmadi'];
        }
        return [self::OGOH_PROGRESS, MonitoringHistoryType::getLabel($type)];
    }

    /**
     * Ogoh fuqaroga hodisa yaratadi va commit dan keyin yuboradi.
     * Yakuniy holat yuborilgandan keyin keladigan har qanday hodisa - status siz xabar.
     */
    public function queue(OgohAppeal $appeal, ?int $ogohStatus, string $comment, ?string $eventId = null, ?int $historyId = null, ?int $userId = null): OgohCallback
    {
        $final = in_array($ogohStatus, [self::OGOH_CLOSED, self::OGOH_REJECTED, self::OGOH_EXPLANATION], true);
        if ($appeal->is_final) {
            $ogohStatus = null;
            $final = false;
        }
        // ogoh fuqaro izohni 5 belgidan kam qabul qilmaydi
        if (mb_strlen($comment) < 5) {
            $comment = trim($comment . ' (holat yangilandi)');
        }

        $callback = OgohCallback::query()->create([
            'ogoh_appeal_id' => $appeal->id,
            'history_id' => $historyId,
            'event_id' => Str::limit($eventId ?: 'communal-' . Str::uuid(), 100, ''),
            'ogoh_status' => $ogohStatus,
            'comment' => Str::limit($comment, 1990, ''),
            'user_id' => $userId,
            'occurred_at' => now(),
            'status' => OgohCallback::STATUS_PENDING,
        ]);
        if ($final) {
            $appeal->update(['is_final' => true]);
        }

        DB::afterCommit(fn() => $this->dispatchLater($callback));
        return $callback;
    }

    private function dispatchLater(OgohCallback $callback): void
    {
        if (app()->runningInConsole()) {
            $this->dispatch($callback);
            return;
        }
        // foydalanuvchi ogoh fuqaro javobini kutib qolmaydi
        app()->terminating(fn() => $this->dispatch($callback));
    }

    // ------------------------------------------------------------------ yuborish

    /**
     * Bir marta yuborishga urinadi. Xato bo'lsa keyingi urinish vaqtini belgilaydi.
     * Hech qachon exception tashlamaydi.
     */
    public function dispatch(OgohCallback $callback): bool
    {
        try {
            return $this->dispatchInternal($callback);
        } catch (\Throwable $e) {
            Log::error("Ogoh callback #{$callback->id}: " . $e->getMessage());
            return false;
        }
    }

    private function dispatchInternal(OgohCallback $callback): bool
    {
        // "Ijaraga olish": parallel cron/so'rov bir hodisani ikki marta yubormasligi uchun.
        // Vaqt ilovadan olinadi (DB NOW() emas): baza va ilova vaqt zonasi farq qilishi mumkin.
        $now = now();
        $claimed = DB::update(
            "UPDATE ogoh_callbacks
                SET attempts = attempts + 1, next_attempt_at = ?, updated_at = ?
              WHERE id = ? AND status = ? AND (next_attempt_at IS NULL OR next_attempt_at <= ?)",
            [$now->copy()->addMinutes(10), $now, $callback->id, OgohCallback::STATUS_PENDING, $now]
        );
        if (!$claimed) {
            return false;
        }
        $callback->refresh();
        $appeal = $callback->appeal;
        $system = $this->systemConfig($appeal->integration_code);

        $body = $this->buildPayload($callback);
        $callback->request = ['url' => $appeal->callback_url, 'body' => $body];

        if (!$system || empty($system['callback_username']) || empty($system['callback_password'])) {
            return $this->fail($callback, null, null, "Sozlanmagan: water.ogoh_integration.systems.{$appeal->integration_code}", true);
        }

        try {
            $response = Http::withBasicAuth($system['callback_username'], $system['callback_password'])
                ->acceptJson()
                ->timeout((int)$this->config('timeout', 30))
                ->withOptions(['verify' => (bool)$this->config('verify_ssl', true)])
                ->post($appeal->callback_url, $body);
        } catch (\Throwable $e) {
            return $this->fail($callback, null, null, 'Tarmoq xatosi: ' . $e->getMessage(), true);
        }

        $json = $response->json();
        $responseBody = is_array($json) ? $json : ['raw' => Str::limit($response->body(), 2000)];

        if ($response->successful()) {
            $callback->fill([
                'status' => OgohCallback::STATUS_SENT,
                'http_status' => $response->status(),
                'response' => $responseBody,
                'sent_at' => now(),
                'next_attempt_at' => null,
                'last_error' => null,
            ])->save();
            return true;
        }

        // 400/409/422 - so'rovda xato, qayta urinish foydasiz; 401/403/404/408/429/5xx - qayta urinamiz
        $retryable = !in_array($response->status(), [400, 409, 422], true);
        $message = $responseBody['error']['code'] ?? null;
        return $this->fail($callback, $response->status(), $responseBody,
            "HTTP {$response->status()}" . ($message ? " $message" : ''), $retryable);
    }

    private function fail(OgohCallback $callback, ?int $httpStatus, ?array $response, string $error, bool $retryable): bool
    {
        $max = (int)$this->config('max_attempts', 10);
        $callback->http_status = $httpStatus;
        $callback->response = $response;
        $callback->last_error = $error;
        if (!$retryable || $callback->attempts >= $max) {
            $callback->status = OgohCallback::STATUS_FAILED;
            $callback->next_attempt_at = null;
            Log::error("Ogoh callback #{$callback->id} FAILED: $error");
        } else {
            $minutes = self::BACKOFF_MINUTES[min($callback->attempts, count(self::BACKOFF_MINUTES)) - 1];
            $callback->next_attempt_at = now()->addMinutes($minutes);
        }
        $callback->save();
        return false;
    }

    /**
     * Ogoh fuqaro callback formati (ogohfuqaro: docs/appeal-integration.md, 3-bo'lim).
     */
    public function buildPayload(OgohCallback $callback): array
    {
        $appeal = $callback->appeal;
        $body = [
            'event_id' => $callback->event_id,
            'appeal_id' => (int)$appeal->ogoh_appeal_id,
            'external_id' => $appeal->externalId(),
            'comment' => $callback->comment,
            'occurred_at' => $callback->occurred_at->toIso8601String(),
        ];
        if ($callback->ogoh_status !== null) {
            $body['status'] = (int)$callback->ogoh_status;
        }
        if (in_array($callback->ogoh_status, [self::OGOH_CLOSED, self::OGOH_EXPLANATION], true)) {
            $files = $appeal->target === OgohAppeal::TARGET_MONITORING
                ? ($appeal->monitoring ? $this->monitoringResultFiles($appeal->monitoring, $callback->history_id) : [])
                : ($appeal->protocol ? $this->protocolResultFiles($appeal->protocol, $callback->history_id) : []);
            if ($files) {
                $body['result_files'] = $files;
            }
        }
        return $body;
    }

    /**
     * Protokol natija fayllari: shu hodisa fayllari, "kamchilik aniqlanmadi" fayllari va
     * oxirgi "tasdiqlashga yuborildi" bosqichidagi hujjat/rasmlar.
     */
    public function protocolResultFiles(Protocol $protocol, ?int $historyId): array
    {
        $histories = ProtocolHistory::query()->where('guid', $protocol->id)
            ->where(function ($q) use ($historyId) {
                $q->where('type', ProtocolHistoryType::CONFIRM_RESULT);
                if ($historyId) {
                    $q->orWhere('id', $historyId);
                }
            })
            ->orderByDesc('id')->limit(2)->get();
        return $this->filesToUrls($this->historyFiles($histories), $protocol);
    }

    /**
     * Monitoring natija fayllari: shu hodisa fayllari, "ko'rsatma bajarildi" / "chora ko'rildi" bosqichi
     * hujjat/rasmlari va "qoidabuzarlik aniqlanmadi" fayllari.
     */
    public function monitoringResultFiles(Monitoring $monitoring, ?int $historyId): array
    {
        $histories = MonitoringHistory::query()->where('guid', $monitoring->id)
            ->where(function ($q) use ($historyId) {
                $q->whereIn('type', [MonitoringHistoryType::REGULATION_NOT_DETECTED, MonitoringHistoryType::DONE]);
                if ($historyId) {
                    $q->orWhere('id', $historyId);
                }
            })
            ->orderByDesc('id')->limit(2)->get();
        return $this->filesToUrls($this->historyFiles($histories), $monitoring);
    }

    private function historyFiles($histories): array
    {
        $paths = [];
        foreach ($histories as $history) {
            foreach ($history->documents as $doc) {
                $paths[] = $doc->url;
            }
            foreach ($history->images as $img) {
                $paths[] = $img->url;
            }
        }
        return $paths;
    }

    /** + modelning additional_files (aniqlanmadi fayllari), 10 tagacha to'liq URL */
    private function filesToUrls(array $paths, Model $model): array
    {
        $additional = $model->getRawOriginal('additional_files');
        $additional = is_string($additional) ? json_decode($additional, true) : $additional;
        if (is_string($additional)) {
            $additional = json_decode($additional, true);
        }
        foreach ((array)$additional as $file) {
            $paths[] = is_array($file) ? ($file['url'] ?? null) : $file;
        }

        $result = [];
        foreach (array_unique(array_filter($paths)) as $path) {
            $url = preg_match('#^https?://#i', $path) ? $path : Storage::disk('public')->url($path);
            if (!preg_match('#^https?://#i', $url)) {
                $url = rtrim(config('app.url'), '/') . '/' . ltrim($url, '/');
            }
            $result[] = ['url' => $url, 'name' => basename(parse_url($url, PHP_URL_PATH) ?: $url)];
        }
        return array_slice($result, 0, 10);
    }

    /**
     * Navbatdagi (vaqti kelgan) hodisalarni yuboradi. Cron dan chaqiriladi.
     *
     * @return array ['sent' => n, 'failed' => n]
     */
    public function processQueue(int $limit = 50): array
    {
        $stats = ['sent' => 0, 'failed' => 0];
        $items = OgohCallback::query()
            ->where('status', OgohCallback::STATUS_PENDING)
            ->where(fn($q) => $q->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now()))
            ->orderBy('id')
            ->limit($limit)
            ->get();
        foreach ($items as $item) {
            $this->dispatch($item) ? $stats['sent']++ : $stats['failed']++;
        }
        return $stats;
    }

    /**
     * FAILED hodisani qayta navbatga qo'yib, darhol yuboradi.
     * Ogoh fuqaro uni aniq rad etgan bo'lsa (400/409/422) - yangi event_id: aks holda ogoh fuqaro
     * "dublikat" deb 200 qaytaradi va hodisa qo'llanmagan bo'lsa ham "yuborildi" ko'rinadi.
     * Tarmoq/5xx xatosida event_id saqlanadi - ogoh fuqaro uni qo'llagan bo'lishi mumkin.
     */
    public function retry(OgohCallback $callback): bool
    {
        $data = [
            'status' => OgohCallback::STATUS_PENDING,
            'attempts' => 0,
            'next_attempt_at' => null,
        ];
        if (in_array((int)$callback->http_status, [400, 409, 422], true)) {
            $data['event_id'] = 'communal-' . Str::uuid();
        }
        $callback->update($data);
        return $this->dispatch($callback);
    }
}
