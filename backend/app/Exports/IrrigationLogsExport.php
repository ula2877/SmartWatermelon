<?php

namespace App\Exports;

use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class IrrigationLogsExport implements FromQuery, WithHeadings, WithMapping, ShouldAutoSize, WithStyles
{
    private int $row = 0;

    private const REASONS = [
        'manual_on' => 'Manual ON',
        'threshold_on' => 'Threshold ON',
        'manual_off' => 'Manual OFF',
        'threshold_off' => 'Threshold OFF',
        'max_duration' => 'Durasi Maksimal',
        'emergency_stop' => 'Emergency Stop',
        'recovered' => 'Pemulihan Sesi',
        'unknown' => 'Tidak Diketahui',
    ];

    private const STATUSES = [
        'active' => 'Running',
        'completed' => 'Completed',
        'emergency_stopped' => 'Emergency Stopped',
    ];

    public function __construct(private Builder $query) {}
    public function query() { return $this->query; }

    public function headings(): array
    {
        return ['No', 'Waktu Mulai', 'Waktu Selesai', 'Durasi (detik)', 'Mode', 'Kelembaban Awal (%)', 'Kelembaban Akhir (%)', 'Penyebab Mulai', 'Penyebab Selesai', 'Status'];
    }

    public function map($r): array
    {
        $this->row++;
        return [
            $this->row,
            $this->formatWib($r->getRawOriginal('started_at')),
            $this->formatWib($r->getRawOriginal('stopped_at')),
            $r->duration_seconds,
            $r->mode === 'automatic' ? 'Otomatis' : 'Manual',
            $r->start_soil_moisture,
            $r->end_soil_moisture,
            $this->label(self::REASONS, $r->start_reason),
            $this->label(self::REASONS, $r->stop_reason),
            $this->label(self::STATUSES, $r->status),
        ];
    }

    public function styles(Worksheet $sheet) { return [1 => ['font' => ['bold' => true]]]; }

    private function label(array $map, ?string $value): ?string
    {
        if ($value === null || $value === '') return null;
        return $map[$value] ?? $value;
    }

    private function formatWib(mixed $value): ?string
    {
        if (!$value) return null;
        // started_at/stopped_at disimpan sebagai wall-clock UTC.
        return \Illuminate\Support\Carbon::parse($value, 'UTC')->setTimezone('Asia/Jakarta')->format('Y-m-d H:i:s');
    }
}
