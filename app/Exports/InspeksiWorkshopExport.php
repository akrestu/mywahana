<?php

namespace App\Exports;

use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

class InspeksiWorkshopExport implements FromQuery, ShouldAutoSize, WithHeadings, WithMapping
{
    private int $no = 0;

    public function __construct(private readonly Builder $query) {}

    public function query()
    {
        return $this->query;
    }

    public function headings(): array
    {
        return [
            'No', 'Inspektor', 'NIK', 'Jabatan Inspektor', 'Departemen Inspektor', 'Site',
            'Re-Inspektor', 'Tanggal', 'Waktu Submit', 'Project Site', 'Departemen',
            'Persentase', 'Risk Level', 'Status', 'Peserta Inspeksi', 'Tindakan Perbaikan',
        ];
    }

    public function map($row): array
    {
        $this->no++;
        $riskLabel = match ($row->risk_level) {
            'L' => 'Baik',
            'M' => 'Cukup',
            'H' => 'Perhatian',
            'VH' => 'Perlu Tindakan',
            default => '',
        };
        $statusLabel = match ($row->status) {
            'selesai' => 'Selesai',
            'ditolak' => 'Ditolak',
            'menunggu_re_inspeksi' => 'Menunggu Re-Inspeksi',
            'menunggu_approval_pic' => 'Menunggu Approval PIC',
            'revisi' => 'Revisi',
            default => $row->status,
        };

        return [
            $this->no,
            $row->user->name ?? '',
            $row->user->nik ?? '',
            $row->user->jabatan ?? '',
            $row->user->departemen ?? '',
            $row->user->site ? ucfirst($row->user->site) : '',
            $row->reInspektor->name ?? '',
            $row->tanggal?->format('d/m/Y') ?? '',
            $row->created_at?->format('d/m/Y H:i') ?? '',
            $row->project_site,
            $row->departemen,
            $row->persentase !== null ? $row->persentase.'%' : '',
            $riskLabel,
            $statusLabel,
            $row->peserta->pluck('name')->join(', '),
            collect($row->tindakan_perbaikan ?? [])->map(fn ($t) => $t['tindakan'] ?? '')->filter()->join('; '),
        ];
    }
}
