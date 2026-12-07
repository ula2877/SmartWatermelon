<?php

namespace App\Http\Controllers\Api;

use App\Exports\IrrigationLogsExport;
use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Models\IrrigationLog;
use App\Services\IrrigationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

class IrrigationLogController extends Controller
{
    public function __construct(private IrrigationService $irrigation) {}

    public function index(Request $request)
    {
        $this->validateFilters($request);
        $device = $this->device($request);
        $perPage = min(100, max(1, (int) $request->query('per_page', 10)));
        $paginator = $this->filteredQuery($device, $request)->paginate($perPage);

        return response()->json($paginator->through(fn (IrrigationLog $log) => $this->serialize($log)));
    }

    public function export(Request $request)
    {
        $this->validateFilters($request);
        $device = $this->device($request);
        $q = $this->filteredQuery($device, $request);
        $name = 'riwayat_penyiraman_' . now()->format('Ymd_His') . '.xlsx';
        return Excel::download(new IrrigationLogsExport($q), $name);
    }

    /**
     * Jumlah riwayat penyiraman pada rentang waktu (untuk konfirmasi hapus).
     * Sesi yang masih berstatus aktif tidak dihitung karena tidak akan dihapus.
     */
    public function deletePreview(Request $request)
    {
        $data = $this->validateDeleteRange($request);
        $device = $this->device($request);
        [$start, $end] = $this->rangeForIrrigationLogs($data);

        $base = IrrigationLog::where('device_id', $device->id)
            ->whereBetween('started_at', [$start, $end]);

        return response()->json([
            'count' => (clone $base)->where('status', '!=', 'active')->count(),
            'skipped_active' => (clone $base)->where('status', 'active')->count(),
            'start_datetime' => $start,
            'end_datetime' => $end,
        ]);
    }

    /**
     * Hapus riwayat penyiraman pada rentang waktu tertentu.
     * Hanya menyentuh tabel irrigation_logs (tidak menghapus histori sensor)
     * dan tidak pernah menghapus sesi yang masih berstatus aktif.
     */
    public function destroy(Request $request)
    {
        $data = $this->validateDeleteRange($request);
        $device = $this->device($request);
        [$start, $end] = $this->rangeForIrrigationLogs($data);

        $result = DB::transaction(function () use ($device, $request, $start, $end) {
            $base = IrrigationLog::where('device_id', $device->id)
                ->whereBetween('started_at', [$start, $end]);

            $skippedActive = (clone $base)->where('status', 'active')->count();

            $query = (clone $base)->where('status', '!=', 'active');
            $count = (clone $query)->count();

            if ($count === 0) {
                return ['deleted' => 0, 'skipped_active' => $skippedActive, 'empty' => true];
            }

            $deleted = $query->delete();

            $this->irrigation->logActivity(
                $device,
                $request->user()?->id,
                'delete_irrigation_history',
                "Menghapus {$deleted} riwayat penyiraman.",
                [
                    'start_datetime' => $start,
                    'end_datetime' => $end,
                    'deleted' => $deleted,
                    'skipped_active' => $skippedActive,
                ],
            );

            return ['deleted' => $deleted, 'skipped_active' => $skippedActive, 'empty' => false];
        });

        if ($result['empty']) {
            $message = $result['skipped_active'] > 0
                ? 'Sesi penyiraman yang masih berjalan (Running) tidak dapat dihapus. Tidak ada data lain pada rentang waktu tersebut.'
                : 'Tidak ada riwayat penyiraman pada rentang waktu tersebut.';

            return response()->json([
                'message' => $message,
                'deleted' => 0,
                'skipped_active' => $result['skipped_active'],
            ], 422);
        }

        $message = "Berhasil menghapus {$result['deleted']} riwayat penyiraman.";
        if ($result['skipped_active'] > 0) {
            $message .= " {$result['skipped_active']} sesi yang masih berjalan (Running) tidak dihapus.";
        }

        return response()->json([
            'message' => $message,
            'deleted' => $result['deleted'],
            'skipped_active' => $result['skipped_active'],
        ]);
    }

    private function filteredQuery(Device $device, Request $request): Builder
    {
        $q = IrrigationLog::where('device_id', $device->id);
        $tz = 'Asia/Jakarta';

        // Filter tanggal dari user adalah tanggal WIB, sedangkan kolom
        // started_at disimpan dalam UTC. Konversi batas hari ke UTC agar
        // hasil filter tepat.
        if ($request->filled('start_date')) {
            $q->where('started_at', '>=', Carbon::parse($request->query('start_date'), $tz)->startOfDay()->utc());
        }
        if ($request->filled('end_date')) {
            $q->where('started_at', '<=', Carbon::parse($request->query('end_date'), $tz)->endOfDay()->utc());
        }
        if ($request->filled('mode')) $q->where('mode', $request->query('mode'));
        if ($request->filled('status')) $q->where('status', $request->query('status'));

        return $q->orderByDesc('started_at');
    }

    private function validateFilters(Request $request): void
    {
        $request->validate([
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date',
            'mode' => 'nullable|in:manual,automatic',
            'status' => 'nullable|in:active,completed,emergency_stopped',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);
    }

    private function validateDeleteRange(Request $request): array
    {
        return $request->validate([
            'start_datetime' => 'required|date|before_or_equal:end_datetime',
            'end_datetime' => 'required|date|after_or_equal:start_datetime|before_or_equal:2038-01-18 23:59:59',
            'device_id' => 'nullable|integer|exists:devices,id',
        ], [
            'start_datetime.required' => 'Tanggal & waktu mulai wajib diisi.',
            'end_datetime.required' => 'Tanggal & waktu selesai wajib diisi.',
            'start_datetime.before_or_equal' => 'Waktu mulai tidak boleh lebih besar dari waktu selesai.',
            'end_datetime.after_or_equal' => 'Waktu selesai tidak boleh lebih kecil dari waktu mulai.',
        ]);
    }

    /**
     * Input user adalah wall-clock WIB, sedangkan irrigation_logs.started_at
     * disimpan sebagai wall-clock UTC. Konversi satu kali di sini.
     */
    private function rangeForIrrigationLogs(array $data): array
    {
        $tz = 'Asia/Jakarta';

        return [
            Carbon::parse($data['start_datetime'], $tz)->utc()->format('Y-m-d H:i:s'),
            Carbon::parse($data['end_datetime'], $tz)->utc()->format('Y-m-d H:i:s'),
        ];
    }

    private function serialize(IrrigationLog $log): array
    {
        return [
            'id' => $log->id,
            'device_id' => $log->device_id,
            'started_at' => $this->wibIso($log->getRawOriginal('started_at')),
            'stopped_at' => $this->wibIso($log->getRawOriginal('stopped_at')),
            'duration_seconds' => $log->duration_seconds,
            'mode' => $log->mode,
            'start_soil_moisture' => $log->start_soil_moisture !== null ? (float) $log->start_soil_moisture : null,
            'end_soil_moisture' => $log->end_soil_moisture !== null ? (float) $log->end_soil_moisture : null,
            'start_reason' => $log->start_reason,
            'stop_reason' => $log->stop_reason,
            'status' => $log->status,
            'created_at' => $this->wibIso($log->getRawOriginal('created_at')),
        ];
    }

    private function wibIso(?string $raw): ?string
    {
        if (! $raw) return null;
        // Kolom log disimpan UTC (event time dari recorded_at dikonversi ke UTC).
        return Carbon::parse($raw, 'UTC')->setTimezone('Asia/Jakarta')->toIso8601String();
    }

    private function device(Request $request): Device
    {
        $id = $request->input('device_id') ?? $request->query('device_id');
        if ($id) return Device::findOrFail($id);
        $d = Device::first();
        abort_if(!$d, 404, 'Belum ada perangkat terdaftar.');
        return $d;
    }
}
