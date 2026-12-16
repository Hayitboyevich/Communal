<?php

namespace Modules\Water\Services;

use Illuminate\Support\Facades\Auth;
use Modules\Water\Const\ProtocolHistoryType;
use Modules\Water\Contracts\HistoryRepositoryInterface;
use Modules\Water\Models\ProtocolHistory;
use Modules\Water\Repositories\HistoryRepository;

class HistoryService
{

    protected HistoryRepositoryInterface $repository;

    public function __construct(protected $tableName)
    {
        $this->repository = new HistoryRepository($tableName);
    }

    public function createHistory(int $guid, int $status, int $type, ?string $date, ?string $comment = "", mixed $additionalInfo = null): int
    {
        $content = $this->shapeTaskContent(
            status: $status,
            comment: $comment,
            date: $date,
            additionalInfo: $additionalInfo
        );

        if (!$content) {
            return false;
        }

        $historyId = $this->repository->createHistory(guid: $guid, content: $content, type: $type);

        // OGOH (yangi integratsiya) vaqtincha o'chirilgan: ogoh_appeals jadvali yo'q bazada
        // bu so'rov Postgres tranzaksiyasini buzib, monitoring/protokol statusini o'zgartirmay qo'yardi.
        // Ogoh fuqarodan kelgan protokol/monitoring bo'lsa - holat o'zgarishi ogoh fuqaroga yuboriladi
        // app(OgohIntegrationService::class)->onHistory($this->tableName, $guid, $type, $historyId ?: null, $comment);

        return $historyId;
    }

    private function shapeTaskContent(int $status, string $comment, ?string $date, mixed $additionalInfo): array
    {
        $user = Auth::user();
        return [
            'user' => $user->type == 1 ? null : (Auth::check() ? $user->id : ""),
            'role' => $user->type == 1 ? null : (int)$user->getRoleFromToken(),
            'date' => ($date == null) ? now() : $date,
            'status' => $status,
            'comment' => $comment,
            'additionalInfo' => $additionalInfo
        ];
    }
}
