
<?php

use App\Models\Book;
use App\Models\Category;
use App\Models\Loan;
use Flux\Flux;
use Illuminate\Support\Str;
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
    public ?int $filterCategory = null;

    public ?int $book_id = null;
    public string $tanggal_pinjam = '';
    public string $tanggal_kembali = '';

    public function mount(): void
    {
        abort_unless(auth()->user()->role === 'member', 403);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedFilterCategory(): void
    {
        $this->resetPage();
    }

    #[Computed]
    public function books()
    {
        return Book::query()
            ->with('category')
            ->when($this->search, fn ($q) => $q->where(function ($q) {
                $q->where('title', 'like', "%{$this->search}%")
                    ->orWhere('author', 'like', "%{$this->search}%")
                    ->orWhere('publisher', 'like', "%{$this->search}%");
            }))
            ->when($this->filterCategory, fn ($q) => $q->where('category_id', $this->filterCategory))
            ->orderBy('title')
            ->paginate(9);
    }

    #[Computed]
    public function categories()
    {
        return Category::orderBy('name')->get();
    }

    #[Computed]
    public function activeBookIds(): array
    {
        return Loan::where('user_id', auth()->id())
            ->whereIn('status', ['menunggu', 'dipinjam'])
            ->pluck('book_id')
            ->all();
    }

    #[Computed]
    public function selectedBook()
    {
        return $this->book_id ? Book::find($this->book_id) : null;
    }

    // ---------- Member: ajukan peminjaman ----------

    public function borrow(int $id): void
    {
        abort_unless(auth()->user()->role === 'member', 403);

        $book = Book::findOrFail($id);

        if ($book->status !== 'tersedia' || $book->stock < 1) {
            Flux::toast(
                text: __('catalog.book_unavailable'),
                variant: 'danger'
            );

            return;
        }

        if (in_array($book->id, $this->activeBookIds)) {
            Flux::toast(
                text: __('catalog.active_loan'),
                variant: 'danger'
            );

            return;
        }

        $this->resetValidation();

        $this->book_id = $book->id;
        $this->tanggal_pinjam = now()->toDateString();
        $this->tanggal_kembali = now()->addDays(7)->toDateString();

        Flux::modal('borrow-form')->show();
    }

    public function submit(): void
    {
        abort_unless(auth()->user()->role === 'member', 403);

        $this->validate([
            'book_id' => ['required', 'exists:books,id'],
            'tanggal_pinjam' => ['required', 'date', 'after_or_equal:today'],
            'tanggal_kembali' => ['required', 'date', 'after:tanggal_pinjam'],
        ]);

        $book = Book::findOrFail($this->book_id);

        if ($book->status !== 'tersedia' || $book->stock < 1) {
            Flux::modal('borrow-form')->close();

            Flux::toast(
                text: __('catalog.book_unavailable'),
                variant: 'danger'
            );

            return;
        }

        $sudahAda = Loan::where('user_id', auth()->id())
            ->where('book_id', $book->id)
            ->whereIn('status', ['menunggu', 'dipinjam'])
            ->exists();

        if ($sudahAda) {
            Flux::modal('borrow-form')->close();

            Flux::toast(
                text: __('catalog.active_loan'),
                variant: 'danger'
            );

            return;
        }

        // Membuat data peminjaman
        $loan = Loan::create([
            'kode' => 'PJM' . now()->format('ymdHis') . Str::upper(Str::random(3)),
            'user_id' => auth()->id(),
            'book_id' => $book->id,
            'tanggal_pinjam' => $this->tanggal_pinjam,
            'tanggal_kembali' => $this->tanggal_kembali,
            'status' => 'menunggu',
        ]);

        // Mencatat Activity Log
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

        // Reset form
        $this->reset([
            'book_id',
            'tanggal_pinjam',
            'tanggal_kembali',
        ]);

        unset($this->activeBookIds);

        Flux::modal('borrow-form')->close();

        Flux::toast(__('catalog.request_success'));
    }
};
?>

<div>
    {{-- Header --}}
    <div class="mb-6 flex items-center justify-between">
        <flux:heading size="xl">
            {{ __('catalog.title') }}
        </flux:heading>

        <flux:button
            icon="clipboard-document-list"
            :href="route('loans')"
            wire:navigate
        >
            {{ __('catalog.my_loans') }}
        </flux:button>
    </div>

    {{-- Search dan filter kategori --}}
    <div class="mb-6 flex flex-col gap-3 sm:flex-row">
        <flux:input
            wire:model.live.debounce.300ms="search"
            icon="magnifying-glass"
            :placeholder="__('catalog.search')"
            class="flex-1"
        />

        <flux:select
            wire:model.live="filterCategory"
            class="sm:w-56"
        >
            <flux:select.option value="">
                {{ __('catalog.all_categories') }}
            </flux:select.option>

            @foreach ($this->categories as $category)
                <flux:select.option value="{{ $category->id }}">
                    {{ $category->name }}
                </flux:select.option>
            @endforeach
        </flux:select>
    </div>

    {{-- Daftar buku --}}
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        @forelse ($this->books as $book)

            @php
                $available = $book->status === 'tersedia' && $book->stock > 0;
                $active = in_array($book->id, $this->activeBookIds);
            @endphp

            <flux:card
                wire:key="book-{{ $book->id }}"
                class="flex flex-col"
            >
                <div class="flex-1 space-y-2">

                    {{-- Judul dan status --}}
                    <div class="flex items-start justify-between gap-2">
                        <flux:heading size="lg">
                            {{ $book->title }}
                        </flux:heading>

                        <flux:badge
                            size="sm"
                            :color="$available ? 'green' : 'zinc'"
                        >
                            {{ $available
                                ? __('catalog.available')
                                : __('catalog.unavailable') }}
                        </flux:badge>
                    </div>

                    {{-- Penulis --}}
                    <flux:text>
                        {{ $book->author }}
                    </flux:text>

                    {{-- Informasi buku --}}
                    <div class="space-y-1 text-sm text-zinc-500">
                        <div>
                            {{ __('catalog.publisher') }}:
                            {{ $book->publisher }}
                        </div>

                        <div>
                            {{ __('catalog.year') }}:
                            {{ $book->published_year }}
                        </div>

                        <div>
                            {{ __('catalog.stock') }}:
                            {{ $book->stock }}
                        </div>
                    </div>

                    {{-- Kategori --}}
                    <flux:badge size="sm">
                        {{ $book->category->name }}
                    </flux:badge>
                </div>

                {{-- Tombol pinjam --}}
                <div class="mt-4">
                    @if ($active)

                        <flux:button class="w-full" disabled>
                            {{ __('catalog.already_borrowed') }}
                        </flux:button>

                    @elseif ($available)

                        <flux:button
                            class="w-full"
                            variant="primary"
                            icon="book-open"
                            wire:click="borrow({{ $book->id }})"
                        >
                            {{ __('catalog.borrow') }}
                        </flux:button>

                    @else

                        <flux:button class="w-full" disabled>
                            {{ __('catalog.unavailable') }}
                        </flux:button>

                    @endif
                </div>
            </flux:card>

        @empty

            <div class="col-span-full py-12 text-center text-zinc-500">
                {{ __('catalog.empty') }}
            </div>

        @endforelse
    </div>

    {{-- Pagination --}}
    <div class="mt-6">
        {{ $this->books->links() }}
    </div>

    {{-- Modal pinjam buku --}}
    <flux:modal name="borrow-form" class="md:w-96">
        <form wire:submit="submit" class="space-y-6">

            <flux:heading size="lg">
                {{ __('catalog.borrow_book') }}
            </flux:heading>

            {{-- Informasi buku yang dipilih --}}
            @if ($this->selectedBook)
                <div class="text-sm">
                    <div class="font-medium text-zinc-900 dark:text-white">
                        {{ $this->selectedBook->title }}
                    </div>

                    <div class="text-zinc-500">
                        {{ $this->selectedBook->author }}
                    </div>
                </div>
            @endif

            {{-- Tanggal pinjam --}}
            <flux:input
                wire:model="tanggal_pinjam"
                type="date"
                :label="__('catalog.borrow_date')"
            />

            {{-- Batas pengembalian --}}
            <flux:input
                wire:model="tanggal_kembali"
                type="date"
                :label="__('catalog.due_date')"
            />

            {{-- Informasi denda --}}
            <flux:text size="sm">
                {{ __('catalog.fine_description', [
                    'fine' => number_format(
                        \App\Models\Loan::DENDA_PER_HARI,
                        0,
                        ',',
                        '.'
                    )
                ]) }}
            </flux:text>

            {{-- Tombol submit --}}
            <div class="flex">
                <flux:spacer />

                <flux:button type="submit" variant="primary">
                    {{ __('catalog.submit') }}
                </flux:button>
            </div>

        </form>
    </flux:modal>
</div>
