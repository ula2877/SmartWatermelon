<?php

namespace App\Exports;

use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class SensorReadingsExport implements FromQuery, WithHeadings, WithMapping, ShouldAutoSize, WithStyles
{
    private int $row = 0;

    public function __construct(private Builder $query) {}

    public function query()
    {
        return $this->query;
    }

    public function headings(): array
    {
        return ['No', 'Waktu', 'Suhu (°C)', 'Kelembaban Udara (%)', 'Kelembaban Tanah (%)', 'Status Pompa', 'Mode Penyiraman'];
    }

    public function map($r): array
    {
        $this->row++;
        return [
            $this->row,
            $this->formatWib($r->getRawOriginal('recorded_at'), true),
            (float) $r->temperature,
            (float) $r->air_humidity,
            (float) $r->soil_moisture,
            $r->pump_status ? 'ON' : 'OFF',
            $r->irrigation_mode === 'automatic' ? 'Otomatis' : 'Manual',
        ];
    }

    public function styles(Worksheet $sheet)
    {
        return [1 => ['font' => ['bold' => true]]];
    }

    private function formatWib(mixed $value, bool $asRecordedWib = false): ?string
    {
        if (!$value) return null;
        if ($asRecordedWib) {
            // recorded_at disimpan sebagai WIB wall-clock
            return \Illuminate\Support\Carbon::parse($value, 'Asia/Jakarta')->format('Y-m-d H:i:s');
        }
        // timestamp server (UTC) dikonversi ke WIB untuk tampilan
        return \Illuminate\Support\Carbon::parse($value)->setTimezone('Asia/Jakarta')->format('Y-m-d H:i:s');
    }
}
