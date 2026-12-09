
<?php

use App\Models\Book;
use App\Models\Loan;
use Carbon\Carbon;
use Flux\Flux;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component
{
    use WithPagination;

    #[Url]
    public string $search = '';

    #[Url]
    public string $filterStatus = '';

    public ?int $loanId = null;
    public ?int $book_id = null;
    public string $tanggal_pinjam = '';
    public string $tanggal_kembali = '';
    public string $tanggal_dikembalikan = '';
    public string $keterangan = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedFilterStatus(): void
    {
        $this->resetPage();
    }

    #[Computed]
    public function isStaff(): bool
    {
        return in_array(auth()->user()->role, ['admin', 'petugas']);
    }

    #[Computed]
    public function loans()
    {
        return Loan::query()
            ->with(['book', 'user', 'petugas'])
            ->when(
                ! $this->isStaff,
                fn ($q) => $q->where('user_id', auth()->id())
            )
            ->when(
                $this->filterStatus,
                fn ($q) => $q->where('status', $this->filterStatus)
            )
            ->when($this->search, function ($q) {
                $q->where(function ($q) {
                    $q->where('kode', 'like', "%{$this->search}%")
                        ->orWhereHas(
                            'book',
                            fn ($b) => $b->where('title', 'like', "%{$this->search}%")
                        )
                        ->orWhereHas(
                            'user',
                            fn ($u) => $u->where('name', 'like', "%{$this->search}%")
                        );
                });
            })
            ->latest()
            ->paginate(10);
    }

    #[Computed]
    public function availableBooks()
    {
        return Book::where('status', 'tersedia')
            ->where('stock', '>', 0)
            ->orderBy('title')
            ->get();
    }

    #[Computed]
    public function selectedLoan()
    {
        return $this->loanId
            ? Loan::with(['book', 'user'])->find($this->loanId)
            : null;
    }

    // ==========================================
    // MEMBER: AJUKAN PEMINJAMAN
    // ==========================================

    public function create(): void
    {
        abort_unless(auth()->user()->role === 'member', 403);

        $this->reset(['loanId', 'book_id', 'keterangan']);

        $this->tanggal_pinjam = now()->toDateString();
        $this->tanggal_kembali = now()->addDays(7)->toDateString();

        $this->resetValidation();

        Flux::modal('loan-form')->show();
    }

    public function save(): void
    {
        abort_unless(auth()->user()->role === 'member', 403);

        $this->validate([
            'book_id' => ['required', Rule::exists('books', 'id')],
            'tanggal_pinjam' => ['required', 'date', 'after_or_equal:today'],
            'tanggal_kembali' => ['required', 'date', 'after:tanggal_pinjam'],
        ]);

        $book = Book::findOrFail($this->book_id);

        if ($book->status !== 'tersedia' || $book->stock < 1) {
            $this->addError('book_id', __('loans.book_unavailable'));
            return;
        }

        $sudahAda = Loan::where('user_id', auth()->id())
            ->where('book_id', $book->id)
            ->whereIn('status', ['menunggu', 'dipinjam'])
            ->exists();

        if ($sudahAda) {
            $this->addError('book_id', __('loans.active_loan'));
            return;
        }

        $loan = Loan::create([
            'kode' => 'PJM' . now()->format('ymdHis') . Str::upper(Str::random(3)),
            'user_id' => auth()->id(),
            'book_id' => $book->id,
            'tanggal_pinjam' => $this->tanggal_pinjam,
            'tanggal_kembali' => $this->tanggal_kembali,
            'status' => 'menunggu',
        ]);

        // ACTIVITY LOG: MENGAJUKAN PEMINJAMAN
        activity()
            ->causedBy(auth()->user())
            ->performedOn($loan)
            ->withProperties([
                'kode_peminjaman' => $loan->kode,
                'nama_buku' => $book->title,
                'nama_peminjam' => auth()->user()->name,
                'status' => $loan->status,
            ])
            ->log('Mengajukan peminjaman buku ' . $book->title);

        $this->reset(['book_id']);

        Flux::modal('loan-form')->close();

        Flux::toast(__('loans.request_success'));
    }

    // ==========================================
    // MEMBER: MEMBATALKAN PEMINJAMAN
    // ==========================================

    public function cancel(int $id): void
    {
        $loan = Loan::findOrFail($id);

        abort_unless($loan->user_id === auth()->id(), 403);

        if ($loan->status !== 'menunggu') {
            Flux::toast(
                text: __('loans.cancel_failed'),
                variant: 'danger'
            );

            return;
        }

        $loan->update([
            'status' => 'dibatalkan'
        ]);

        // ACTIVITY LOG: MEMBATALKAN PEMINJAMAN
        activity()
            ->causedBy(auth()->user())
            ->performedOn($loan)
            ->withProperties([
                'kode_peminjaman' => $loan->kode,
                'nama_buku' => $loan->book->title,
                'nama_peminjam' => $loan->user->name,
                'status' => $loan->status,
            ])
            ->log('Membatalkan peminjaman buku ' . $loan->book->title);

        Flux::toast(__('loans.cancel_success'));
    }

    // ==========================================
    // PETUGAS/ADMIN: MENYETUJUI PEMINJAMAN
    // ==========================================

    public function approve(int $id): void
    {
        abort_unless($this->isStaff, 403);

        $error = DB::transaction(function () use ($id) {

            $loan = Loan::lockForUpdate()->findOrFail($id);

            if ($loan->status !== 'menunggu') {
                return __('loans.already_processed');
            }

            $book = Book::lockForUpdate()->findOrFail($loan->book_id);

            if ($book->stock < 1) {
                return __('loans.out_of_stock');
            }

            $book->decrement('stock');

            if ($book->stock < 1) {
                $book->update([
                    'status' => 'tidak_tersedia'
                ]);
            }

            $loan->update([
                'status' => 'dipinjam',
                'petugas_id' => auth()->id(),
            ]);

            // ACTIVITY LOG: MENYETUJUI PEMINJAMAN
            activity()
                ->causedBy(auth()->user())
                ->performedOn($loan)
                ->withProperties([
                    'kode_peminjaman' => $loan->kode,
                    'nama_buku' => $book->title,
                    'nama_peminjam' => $loan->user->name,
                    'status' => $loan->status,
                ])
                ->log('Menyetujui peminjaman buku ' . $book->title);

            return null;
        });

        $error
            ? Flux::toast(text: $error, variant: 'danger')
            : Flux::toast(__('loans.approve_success'));
    }

    // ==========================================
    // PETUGAS/ADMIN: MENOLAK PEMINJAMAN
    // ==========================================

    public function reject(int $id): void
    {
        abort_unless($this->isStaff, 403);

        $loan = Loan::findOrFail($id);

        if ($loan->status !== 'menunggu') {
            Flux::toast(
                text: __('loans.already_processed'),
                variant: 'danger'
            );

            return;
        }

        $loan->update([
            'status' => 'dibatalkan',
            'petugas_id' => auth()->id(),
        ]);

        // ACTIVITY LOG: MENOLAK PEMINJAMAN
        activity()
            ->causedBy(auth()->user())
            ->performedOn($loan)
            ->withProperties([
                'kode_peminjaman' => $loan->kode,
                'nama_buku' => $loan->book->title,
                'nama_peminjam' => $loan->user->name,
                'status' => $loan->status,
            ])
            ->log('Menolak peminjaman buku ' . $loan->book->title);

        Flux::toast(__('loans.reject_success'));
    }

    // ==========================================
    // PETUGAS/ADMIN: PENGEMBALIAN
    // ==========================================

    public function confirmReturn(int $id): void
    {
        abort_unless($this->isStaff, 403);

        $loan = Loan::findOrFail($id);

        if ($loan->status !== 'dipinjam') {
            Flux::toast(
                text: __('loans.return_failed'),
                variant: 'danger'
            );

            return;
        }

        $this->resetValidation();

        $this->loanId = $loan->id;
        $this->tanggal_dikembalikan = now()->toDateString();
        $this->keterangan = '';

        Flux::modal('return-form')->show();
    }

    public function processReturn(): void
    {
        abort_unless($this->isStaff, 403);

        $loan = Loan::findOrFail($this->loanId);

        $this->validate([
            'tanggal_dikembalikan' => [
                'required',
                'date',
                'after_or_equal:' . $loan->tanggal_pinjam->toDateString()
            ],
            'keterangan' => ['nullable', 'string', 'max:500'],
        ]);

        $denda = 0;

        $ok = DB::transaction(function () use ($loan, &$denda) {

            $loan = Loan::lockForUpdate()->findOrFail($loan->id);

            if ($loan->status !== 'dipinjam') {
                return false;
            }

            $dikembalikan = Carbon::parse(
                $this->tanggal_dikembalikan
            )->startOfDay();

            $batas = $loan->tanggal_kembali->copy()->startOfDay();

            $terlambat = $dikembalikan->gt($batas)
                ? (int) $batas->diffInDays($dikembalikan)
                : 0;

            $denda = $terlambat * Loan::DENDA_PER_HARI;

            $book = Book::lockForUpdate()->findOrFail($loan->book_id);

            $book->increment('stock');

            $book->update([
                'status' => 'tersedia'
            ]);

            $loan->update([
                'tanggal_dikembalikan' => $dikembalikan,
                'total_denda' => $denda,
                'keterangan' => $this->keterangan ?: null,
                'status' => 'dikembalikan',
                'petugas_id' => auth()->id(),
            ]);

            // ACTIVITY LOG: MENGEMBALIKAN BUKU
            activity()
                ->causedBy(auth()->user())
                ->performedOn($loan)
                ->withProperties([
                    'kode_peminjaman' => $loan->kode,
                    'nama_buku' => $book->title,
                    'nama_peminjam' => $loan->user->name,
                    'total_denda' => $denda,
                    'status' => $loan->status,
                ])
                ->log('Mengembalikan buku ' . $book->title);

            return true;
        });

        $this->reset([
            'loanId',
            'tanggal_dikembalikan',
            'keterangan'
        ]);

        Flux::modal('return-form')->close();

        $ok
            ? Flux::toast(__('loans.return_success', [
                'denda' => number_format($denda, 0, ',', '.'),
            ]))
            : Flux::toast(
                text: __('loans.already_processed'),
                variant: 'danger'
            );
    }
};

?>

<div>
    {{-- Header --}}
    <div class="mb-6 flex items-center justify-between">
        <flux:heading size="xl">
            {{ __('loans.title') }}
        </flux:heading>

        @unless ($this->isStaff)
            <flux:button variant="primary" icon="plus" wire:click="create">
                {{ __('loans.borrow_book') }}
            </flux:button>
        @endunless
    </div>

    {{-- Search dan filter --}}
    <div class="mb-4 flex flex-col gap-3 sm:flex-row">
        <flux:input
            wire:model.live.debounce.300ms="search"
            icon="magnifying-glass"
            :placeholder="$this->isStaff
                ? __('loans.search_staff')
                : __('loans.search_member')"
            class="flex-1"
        />

        <flux:select wire:model.live="filterStatus" class="sm:w-56">
            <flux:select.option value="">
                {{ __('loans.all_status') }}
            </flux:select.option>

            <flux:select.option value="menunggu">
                {{ __('loans.pending') }}
            </flux:select.option>

            <flux:select.option value="dipinjam">
                {{ __('loans.borrowed') }}
            </flux:select.option>

            <flux:select.option value="dikembalikan">
                {{ __('loans.returned') }}
            </flux:select.option>

            <flux:select.option value="dibatalkan">
                {{ __('loans.cancelled') }}
            </flux:select.option>
        </flux:select>
    </div>

    {{-- Tabel peminjaman --}}
    <div class="overflow-x-auto rounded-lg border border-zinc-200 dark:border-zinc-700">
        <table class="min-w-full divide-y divide-zinc-200 text-sm dark:divide-zinc-700">

            <thead class="bg-zinc-50 dark:bg-zinc-800">
                <tr>
                    <th class="px-4 py-3 text-left font-medium text-zinc-600 dark:text-zinc-300">
                        {{ __('loans.code') }}
                    </th>

                    @if ($this->isStaff)
                        <th class="px-4 py-3 text-left font-medium text-zinc-600 dark:text-zinc-300">
                            {{ __('loans.borrower') }}
                        </th>
                    @endif

                    <th class="px-4 py-3 text-left font-medium text-zinc-600 dark:text-zinc-300">
                        {{ __('loans.book') }}
                    </th>

                    <th class="px-4 py-3 text-left font-medium text-zinc-600 dark:text-zinc-300">
                        {{ __('loans.borrow_date') }}
                    </th>

                    <th class="px-4 py-3 text-left font-medium text-zinc-600 dark:text-zinc-300">
                        {{ __('loans.due_date') }}
                    </th>

                    <th class="px-4 py-3 text-left font-medium text-zinc-600 dark:text-zinc-300">
                        {{ __('loans.return_date') }}
                    </th>

                    <th class="px-4 py-3 text-right font-medium text-zinc-600 dark:text-zinc-300">
                        {{ __('loans.fine') }}
                    </th>

                    <th class="px-4 py-3 text-left font-medium text-zinc-600 dark:text-zinc-300">
                        {{ __('loans.status') }}
                    </th>

                    <th class="px-4 py-3"></th>
                </tr>
            </thead>

            <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">

                @forelse ($this->loans as $loan)

                    <tr wire:key="loan-{{ $loan->id }}">

                        <td class="px-4 py-3 font-mono text-xs text-zinc-900 dark:text-white">
                            {{ $loan->kode }}
                        </td>

                        @if ($this->isStaff)
                            <td class="px-4 py-3 text-zinc-600 dark:text-zinc-300">
                                {{ $loan->user->name }}
                            </td>
                        @endif

                        <td class="px-4 py-3 text-zinc-900 dark:text-white">
                            {{ $loan->book->title }}
                        </td>

                        <td class="px-4 py-3 text-zinc-600 dark:text-zinc-300">
                            {{ $loan->tanggal_pinjam->format('d M Y') }}
                        </td>

                        <td class="px-4 py-3 text-zinc-600 dark:text-zinc-300">
                            {{ $loan->tanggal_kembali->format('d M Y') }}
                        </td>

                        <td class="px-4 py-3 text-zinc-600 dark:text-zinc-300">
                            {{ $loan->tanggal_dikembalikan?->format('d M Y') ?? '-' }}
                        </td>

                        <td class="px-4 py-3 text-right text-zinc-600 dark:text-zinc-300">
                            {{ $loan->total_denda > 0
                                ? 'Rp ' . number_format($loan->total_denda, 0, ',', '.')
                                : '-' }}
                        </td>

                        <td class="px-4 py-3">
                            <div class="flex flex-wrap gap-1">

                                <flux:badge
                                    size="sm"
                                    :color="match($loan->status) {
                                        'menunggu' => 'yellow',
                                        'dipinjam' => 'blue',
                                        'dikembalikan' => 'green',
                                        default => 'zinc',
                                    }"
                                >
                                    {{ match($loan->status) {
                                        'menunggu' => __('loans.pending'),
                                        'dipinjam' => __('loans.borrowed'),
                                        'dikembalikan' => __('loans.returned'),
                                        default => __('loans.cancelled'),
                                    } }}
                                </flux:badge>

                                @if (
                                    $loan->status === 'dipinjam' &&
                                    $loan->tanggal_kembali->isPast() &&
                                    ! $loan->tanggal_kembali->isToday()
                                )
                                    <flux:badge size="sm" color="red">
                                        {{ __('loans.overdue') }}
                                    </flux:badge>
                                @endif

                            </div>
                        </td>

                        {{-- Aksi --}}
                        <td class="px-4 py-3">
                            <div class="flex justify-end gap-2">

                                @if ($this->isStaff)

                                    @if ($loan->status === 'menunggu')

                                        <flux:button
                                            size="sm"
                                            variant="primary"
                                            wire:click="approve({{ $loan->id }})"
                                        >
                                            {{ __('loans.approve') }}
                                        </flux:button>

                                        <flux:button
                                            size="sm"
                                            variant="danger"
                                            wire:click="reject({{ $loan->id }})"
                                            wire:confirm="{{ __('loans.reject_confirm') }}"
                                        >
                                            {{ __('loans.reject') }}
                                        </flux:button>

                                    @elseif ($loan->status === 'dipinjam')

                                        <flux:button
                                            size="sm"
                                            wire:click="confirmReturn({{ $loan->id }})"
                                        >
                                            {{ __('loans.return') }}
                                        </flux:button>

                                    @endif

                                @elseif ($loan->status === 'menunggu')

                                    <flux:button
                                        size="sm"
                                        variant="danger"
                                        wire:click="cancel({{ $loan->id }})"
                                        wire:confirm="{{ __('loans.cancel_confirm') }}"
                                    >
                                        {{ __('loans.cancel') }}
                                    </flux:button>

                                @endif

                            </div>
                        </td>

                    </tr>

                @empty

                    <tr>
                        <td
                            colspan="{{ $this->isStaff ? 9 : 8 }}"
                            class="px-4 py-8 text-center text-zinc-500"
                        >
                            {{ __('loans.empty') }}
                        </td>
                    </tr>

                @endforelse

            </tbody>
        </table>
    </div>

    {{-- Pagination --}}
    <div class="mt-4">
        {{ $this->loans->links() }}
    </div>

    {{-- Modal pengajuan peminjaman --}}
    <flux:modal name="loan-form" class="md:w-96">

        <form wire:submit="save" class="space-y-6">

            <flux:heading size="lg">
                {{ __('loans.borrow_book') }}
            </flux:heading>

            <flux:select
                wire:model="book_id"
                :label="__('loans.book')"
                :placeholder="__('loans.select_book')"
            >
                @foreach ($this->availableBooks as $book)
                    <flux:select.option value="{{ $book->id }}">
                        {{ $book->title }} ({{ __('loans.stock') }} {{ $book->stock }})
                    </flux:select.option>
                @endforeach
            </flux:select>

            <flux:input
                wire:model="tanggal_pinjam"
                type="date"
                :label="__('loans.borrow_date_label')"
            />

            <flux:input
                wire:model="tanggal_kembali"
                type="date"
                :label="__('loans.due_date_label')"
            />

            <flux:text size="sm">
                {{ __('loans.fine_description', [
                    'fine' => 'Rp ' . number_format(
                        \App\Models\Loan::DENDA_PER_HARI,
                        0,
                        ',',
                        '.'
                    )
                ]) }}
            </flux:text>

            <div class="flex">
                <flux:spacer />

                <flux:button type="submit" variant="primary">
                    {{ __('loans.submit') }}
                </flux:button>
            </div>

        </form>

    </flux:modal>

    {{-- Modal pengembalian --}}
    <flux:modal name="return-form" class="md:w-96">

        <form wire:submit="processReturn" class="space-y-6">

            <flux:heading size="lg">
                {{ __('loans.return_process') }}
            </flux:heading>

            @if ($this->selectedLoan)

                <div class="space-y-1 text-sm">

                    <div>
                        <span class="text-zinc-500">
                            {{ __('loans.book_label') }}
                        </span>

                        {{ $this->selectedLoan->book->title }}
                    </div>

                    <div>
                        <span class="text-zinc-500">
                            {{ __('loans.borrower_label') }}
                        </span>

                        {{ $this->selectedLoan->user->name }}
                    </div>

                    <div>
                        <span class="text-zinc-500">
                            {{ __('loans.due_date_label_detail') }}
                        </span>

                        {{ $this->selectedLoan->tanggal_kembali->format('d M Y') }}
                    </div>

                </div>

            @endif

            <flux:input
                wire:model="tanggal_dikembalikan"
                type="date"
                :label="__('loans.return_date_label')"
                :description="__('loans.fine_description', [
                    'fine' => 'Rp ' . number_format(
                        \App\Models\Loan::DENDA_PER_HARI,
                        0,
                        ',',
                        '.'
                    )
                ])"
            />

            <flux:textarea
                wire:model="keterangan"
                :label="__('loans.notes')"
                rows="2"
                :placeholder="__('loans.notes_placeholder')"
            />

            <div class="flex">
                <flux:spacer />

                <flux:button type="submit" variant="primary">
                    {{ __('loans.save_return') }}
                </flux:button>
            </div>

        </form>

    </flux:modal>

</div>
