<?php

namespace App\Http\Controllers\Api;

use App\Exports\SensorReadingsExport;
use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Models\SensorReading;
use App\Services\IrrigationService;
use App\Services\SensorService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

class SensorController extends Controller
{
    public function __construct(private SensorService $sensors, private IrrigationService $irrigation) {}

    public function latest(Request $request)
    {
        $device = $this->device($request);
        $reading = $this->sensors->latest($device);
        return response()->json(['data' => $reading ? $this->sensors->readingToArray($reading) : null]);
    }

    public function history(Request $request)
    {
        $device = $this->device($request);
        $perPage = min(100, max(1, (int) $request->query('per_page', 10)));
        $q = $this->sensors->historyQuery($device, $request->all());
        $p = $q->paginate($perPage);
        $p->getCollection()->transform(fn ($r) => $this->sensors->readingToArray($r));
        return response()->json($p);
    }

    public function chart(Request $request)
    {
        $device = $this->device($request);
        return response()->json(['data' => $this->sensors->chart($device, $request->all())]);
    }

    public function export(Request $request)
    {
        $device = $this->device($request);
        $q = $this->sensors->historyQuery($device, $request->all());
        $name = 'histori_sensor_' . now()->format('Ymd_His') . '.xlsx';
        return Excel::download(new SensorReadingsExport($q), $name);
    }

    /**
     * Jumlah data histori sensor pada rentang waktu (untuk konfirmasi hapus).
     */
    public function deletePreview(Request $request)
    {
        $data = $this->validateDeleteRange($request);
        $device = $this->device($request);
        [$start, $end] = $this->rangeForReadings($data);

        $count = SensorReading::where('device_id', $device->id)
            ->whereBetween('recorded_at', [$start, $end])
            ->count();

        return response()->json([
            'count' => $count,
            'start_datetime' => $start,
            'end_datetime' => $end,
        ]);
    }

    /**
     * Hapus data histori sensor pada rentang waktu tertentu.
     * Hanya menyentuh tabel sensor_readings (tidak menghapus riwayat penyiraman).
     */
    public function destroy(Request $request)
    {
        $data = $this->validateDeleteRange($request);
        $device = $this->device($request);
        [$start, $end] = $this->rangeForReadings($data);

        $result = DB::transaction(function () use ($device, $request, $start, $end) {
            $query = SensorReading::where('device_id', $device->id)
                ->whereBetween('recorded_at', [$start, $end]);

            $count = (clone $query)->count();
            if ($count === 0) {
                return ['deleted' => 0, 'empty' => true];
            }

            $deleted = $query->delete();

            // Catat aktivitas di activity log yang sudah tersedia.
            $this->irrigation->logActivity(
                $device,
                $request->user()?->id,
                'delete_sensor_history',
                "Menghapus {$deleted} data histori sensor.",
                [
                    'start_datetime' => $start,
                    'end_datetime' => $end,
                    'deleted' => $deleted,
                ],
            );

            return ['deleted' => $deleted, 'empty' => false];
        });

        if ($result['empty']) {
            return response()->json([
                'message' => 'Tidak ada data histori sensor pada rentang waktu tersebut.',
                'deleted' => 0,
            ], 422);
        }

        return response()->json([
            'message' => "Berhasil menghapus {$result['deleted']} data histori sensor.",
            'deleted' => $result['deleted'],
        ]);
    }

    private function validateDeleteRange(Request $request): array
    {
        return $request->validate([
            'start_datetime' => 'required|date|after_or_equal:1970-01-02 00:00:00|before_or_equal:end_datetime',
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
     * sensor_readings.recorded_at disimpan sebagai wall-clock WIB.
     */
    private function rangeForReadings(array $data): array
    {
        $tz = 'Asia/Jakarta';

        return [
            Carbon::parse($data['start_datetime'], $tz)->setTimezone($tz)->format('Y-m-d H:i:s'),
            Carbon::parse($data['end_datetime'], $tz)->setTimezone($tz)->format('Y-m-d H:i:s'),
        ];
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
