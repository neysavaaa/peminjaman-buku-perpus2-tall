
<?php

use App\Models\Loan;
use Livewire\Component;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

new class extends Component
{
    public string $search = '';
    public string $tanggal_mulai = '';
    public string $tanggal_selesai = '';

    public function mount()
    {
        $this->tanggal_mulai = now()->startOfMonth()->format('Y-m-d');
        $this->tanggal_selesai = now()->format('Y-m-d');
    }

    // Mengambil data laporan
    public function getLoans()
    {
        return Loan::with(['book', 'user', 'petugas'])
            ->whereDate('tanggal_pinjam', '>=', $this->tanggal_mulai)
            ->whereDate('tanggal_pinjam', '<=', $this->tanggal_selesai)
            ->where(function ($query) {
                $query->where('kode', 'like', '%' . $this->search . '%')
                    ->orWhere('status', 'like', '%' . $this->search . '%')
                    ->orWhere('keterangan', 'like', '%' . $this->search . '%')
                    ->orWhereHas('user', function ($q) {
                        $q->where('name', 'like', '%' . $this->search . '%');
                    })
                    ->orWhereHas('book', function ($q) {
                        $q->where('title', 'like', '%' . $this->search . '%');
                    });
            })
            ->latest()
            ->get();
    }

    // Export Excel
    public function exportExcel()
    {
        $loans = $this->getLoans();

        activity()
            ->causedBy(auth()->user())
            ->withProperties([
                'jenis_laporan' => 'Excel',
                'tanggal_mulai' => $this->tanggal_mulai,
                'tanggal_selesai' => $this->tanggal_selesai,
                'jumlah_data' => $loans->count(),
                'format' => 'xlsx',
            ])
            ->log(__('reports.export_log', [
                'format' => 'Excel',
                'jumlah' => $loans->count(),
            ]));

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        $sheet->setTitle(__('reports.title'));

        $sheet->setCellValue('A1', __('reports.title'));

        $sheet->fromArray([
            [
                __('reports.code'),
                __('reports.borrower'),
                __('reports.book'),
                __('reports.borrow_date'),
                __('reports.return_date'),
                __('reports.returned_date'),
                __('reports.fine'),
                __('reports.status'),
                __('reports.description'),
            ]
        ], null, 'A3');

        $row = 4;

        foreach ($loans as $loan) {
            $sheet->fromArray([[
                $loan->kode,
                $loan->user->name ?? '-',
                $loan->book->title ?? '-',
                $loan->tanggal_pinjam,
                $loan->tanggal_kembali,
                $loan->tanggal_dikembalikan ?? '-',
                $loan->total_denda,
                $loan->status,
                $loan->keterangan ?? '-',
            ]], null, 'A' . $row);

            $row++;
        }

        foreach (range('A', 'I') as $column) {
            $sheet->getColumnDimension($column)->setAutoSize(true);
        }

        $writer = new Xlsx($spreadsheet);

        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, 'laporan-peminjaman.xlsx');
    }

    // Download PDF
    public function downloadPdf()
    {
        $loans = $this->getLoans();

        activity()
            ->causedBy(auth()->user())
            ->withProperties([
                'jenis_laporan' => 'PDF',
                'tanggal_mulai' => $this->tanggal_mulai,
                'tanggal_selesai' => $this->tanggal_selesai,
                'jumlah_data' => $loans->count(),
                'format' => 'pdf',
            ])
            ->log(__('reports.export_log', [
                'format' => 'PDF',
                'jumlah' => $loans->count(),
            ]));

        $pdf = new \TCPDF(
            'L',
            'mm',
            'A4',
            true,
            'UTF-8',
            false
        );

        $pdf->SetCreator('Laravel');
        $pdf->SetTitle(__('reports.title'));

        $pdf->SetMargins(10, 10, 10);
        $pdf->SetAutoPageBreak(true, 15);
        $pdf->SetFont('helvetica', '', 10);

        $pdf->AddPage();

        $html = '
            <h2 align="center">' . htmlspecialchars(__('reports.title')) . '</h2>

            <table border="1" cellpadding="5">
                <tr>
                    <th>' . htmlspecialchars(__('reports.code')) . '</th>
                    <th>' . htmlspecialchars(__('reports.borrower')) . '</th>
                    <th>' . htmlspecialchars(__('reports.book')) . '</th>
                    <th>' . htmlspecialchars(__('reports.borrow_date')) . '</th>
                    <th>' . htmlspecialchars(__('reports.return_date')) . '</th>
                    <th>' . htmlspecialchars(__('reports.returned_date')) . '</th>
                    <th>' . htmlspecialchars(__('reports.fine')) . '</th>
                    <th>' . htmlspecialchars(__('reports.status')) . '</th>
                </tr>
        ';

        foreach ($loans as $loan) {
            $html .= '
                <tr>
                    <td>' . htmlspecialchars($loan->kode ?? '-') . '</td>
                    <td>' . htmlspecialchars($loan->user->name ?? '-') . '</td>
                    <td>' . htmlspecialchars($loan->book->title ?? '-') . '</td>
                    <td>' . htmlspecialchars($loan->tanggal_pinjam ?? '-') . '</td>
                    <td>' . htmlspecialchars($loan->tanggal_kembali ?? '-') . '</td>
                    <td>' . htmlspecialchars($loan->tanggal_dikembalikan ?? '-') . '</td>
                    <td>Rp ' . number_format($loan->total_denda, 0, ',', '.') . '</td>
                    <td>' . htmlspecialchars($loan->status ?? '-') . '</td>
                </tr>
            ';
        }

        $html .= '</table>';

        $pdf->writeHTML($html, true, false, true, false, '');

        return response()->streamDownload(function () use ($pdf) {
            echo $pdf->Output('laporan-peminjaman.pdf', 'S');
        }, 'laporan-peminjaman.pdf');
    }
};
?>

<div>
    {{-- Header --}}
    <div class="mb-6">
        <h1 class="text-2xl font-bold">
            {{ __('reports.title') }}
        </h1>

        <p class="text-gray-500">
            {{ __('reports.description') }}
        </p>
    </div>

    {{-- Filter --}}
    <div class="flex flex-wrap items-end gap-3 mb-6">

        <div>
            <label class="block mb-1 text-sm font-medium">
                {{ __('reports.start_date') }}
            </label>

            <input
                type="date"
                wire:model.live="tanggal_mulai"
                class="border rounded-lg p-2"
            >
        </div>

        <div>
            <label class="block mb-1 text-sm font-medium">
                {{ __('reports.end_date') }}
            </label>

            <input
                type="date"
                wire:model.live="tanggal_selesai"
                class="border rounded-lg p-2"
            >
        </div>

        <button
            wire:click="downloadPdf"
            wire:loading.attr="disabled"
            wire:target="downloadPdf"
            class="bg-red-600 hover:bg-red-700 text-white px-4 py-2 rounded-lg"
        >
            <span wire:loading.remove wire:target="downloadPdf">
                {{ __('reports.download_pdf') }}
            </span>

            <span wire:loading wire:target="downloadPdf">
                {{ __('reports.processing') }}
            </span>
        </button>

        <button
            wire:click="exportExcel"
            wire:loading.attr="disabled"
            wire:target="exportExcel"
            class="bg-green-600 hover:bg-green-700 text-white px-4 py-2 rounded-lg"
        >
            <span wire:loading.remove wire:target="exportExcel">
                {{ __('reports.export_excel') }}
            </span>

            <span wire:loading wire:target="exportExcel">
                {{ __('reports.processing') }}
            </span>
        </button>

    </div>

    {{-- Jumlah Data --}}
    <div class="mb-3 text-sm text-gray-500">
        {{ __('reports.showing') }}
        {{ $this->getLoans()->count() }}
        {{ __('reports.records') }}
    </div>

    {{-- Tabel --}}
    <div class="overflow-x-auto border rounded-xl">

        <table class="w-full border-collapse">

            <thead class="bg-gray-100 dark:bg-zinc-800">
                <tr class="text-left border-b">
                    <th class="p-3">{{ __('reports.number') }}</th>
                    <th class="p-3">{{ __('reports.code') }}</th>
                    <th class="p-3">{{ __('reports.borrower') }}</th>
                    <th class="p-3">{{ __('reports.book') }}</th>
                    <th class="p-3">{{ __('reports.borrow_date') }}</th>
                    <th class="p-3">{{ __('reports.return_date') }}</th>
                    <th class="p-3">{{ __('reports.fine') }}</th>
                    <th class="p-3">{{ __('reports.status') }}</th>
                </tr>
            </thead>

            <tbody>
                @forelse ($this->getLoans() as $index => $loan)

                    <tr class="border-b hover:bg-gray-50 dark:hover:bg-zinc-800">

                        <td class="p-3">{{ $index + 1 }}</td>

                        <td class="p-3">{{ $loan->kode }}</td>

                        <td class="p-3">
                            {{ $loan->user->name ?? '-' }}
                        </td>

                        <td class="p-3">
                            {{ $loan->book->title ?? '-' }}
                        </td>

                        <td class="p-3">
                            {{ $loan->tanggal_pinjam }}
                        </td>

                        <td class="p-3">
                            {{ $loan->tanggal_kembali }}
                        </td>

                        <td class="p-3">
                            Rp {{ number_format($loan->total_denda, 0, ',', '.') }}
                        </td>

                        <td class="p-3">
                            {{ ucfirst($loan->status) }}
                        </td>

                    </tr>

                @empty

                    <tr>
                        <td colspan="8" class="p-5 text-center text-gray-500">
                            {{ __('reports.no_data') }}
                        </td>
                    </tr>

                @endforelse
            </tbody>

        </table>
    </div>
</div>
