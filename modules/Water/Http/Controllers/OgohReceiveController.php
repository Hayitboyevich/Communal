<?php

namespace Modules\Water\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Modules\Water\Services\OgohIntegrationService;

/**
 * Ogoh fuqaro chaqiradigan API (Basic auth, users.login).
 * Javob formati ogoh fuqaro drayveriga moslangan: {success, external_id} / {success:false, error:{code,message,fields}}.
 */
class OgohReceiveController extends Controller
{
    public function __construct(protected OgohIntegrationService $service)
    {
    }

    public function appeal(Request $request): JsonResponse
    {
        if ($denied = $this->checkLogin()) {
            return $denied;
        }
        try {
            [$appeal, $created] = $this->service->receive($request->json()->all() ?: $request->all(), Auth::user());
            return response()->json([
                'success' => true,
                'duplicate' => !$created,
                'external_id' => $appeal->externalId(),
                'target' => $appeal->target,
                'protocol_id' => $appeal->protocol_id,
                'monitoring_id' => $appeal->monitoring_id,
            ], $created ? 201 : 200);
        } catch (ValidationException $e) {
            return $this->error(422, 'VALIDATION_ERROR', "Ma'lumotlar noto'g'ri", $e->errors());
        } catch (\Throwable $e) {
            Log::error('Ogoh murojaatini qabul qilib bo\'lmadi: ' . $e->getMessage(), ['appeal_id' => $request->input('appeal_id')]);
            return $this->error(500, 'INTERNAL_ERROR', 'Serverda xatolik. Keyinroq qayta yuboring.');
        }
    }

    public function ping(): JsonResponse
    {
        if ($denied = $this->checkLogin()) {
            return $denied;
        }
        return response()->json(['success' => true, 'system' => 'communal', 'server_time' => now()->toIso8601String()]);
    }

    private function checkLogin(): ?JsonResponse
    {
        $allowed = (array)$this->service->config('receive_logins', []);
        if (!in_array(Auth::user()?->login, $allowed, true)) {
            return $this->error(403, 'FORBIDDEN', 'Bu foydalanuvchiga ogoh fuqaro integratsiyasi uchun ruxsat yo\'q');
        }
        return null;
    }

    private function error(int $http, string $code, string $message, array $fields = []): JsonResponse
    {
        $error = ['code' => $code, 'message' => $message];
        if ($fields) {
            $error['fields'] = $fields;
        }
        return response()->json(['success' => false, 'error' => $error], $http);
    }
}
