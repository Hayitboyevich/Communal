<?php

namespace Modules\Water\Http\Controllers;

use App\Constants\ErrorMessage;
use App\Enums\UserRoleEnum;
use App\Http\Controllers\BaseController;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Water\Exports\AccidentReportExport;
use Modules\Water\Http\Requests\AccidentReportRequest;
use Modules\Water\Services\AccidentReportService;

class AccidentReportController extends BaseController
{
    /** Hisobotni yuklab olishga ruxsat berilgan rollar */
    private const ALLOWED_ROLES = [
        UserRoleEnum::MANAGER->value,    // 5
        UserRoleEnum::RES_VIEWER->value, // 7
    ];

    public function __construct(protected AccidentReportService $service)
    {
        parent::__construct();
    }

    /**
     * GET /api/accident-report/excel?date_from=2026-01-01&date_to=2026-01-30
     */
    public function excel(AccidentReportRequest $request)
    {
        if (!in_array((int) $this->roleId, self::ALLOWED_ROLES, true)) {
            return $this->sendError('Sizda bu hisobotni yuklab olish uchun ruxsat yo\'q', [], 403);
        }

        try {
            $data = $this->service->getByRegions($request->date_from, $request->date_to);

            return Excel::download(
                new AccidentReportExport($data['items'], $data['total_count']),
                'Hududlar kesimida avariyalar soni hisoboti.xlsx'
            );
        } catch (\Exception $exception) {
            return $this->sendError(ErrorMessage::ERROR_1, $exception->getMessage(), 500);
        }
    }
}
