
<?php

use App\Models\Book;
use App\Models\Category;
use Flux\Flux;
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
    public ?int $filterCategory = null;

    public ?int $bookId = null;
    public string $title = '';
    public string $author = '';
    public string $publisher = '';
    public ?int $category_id = null;
    public ?int $published_year = null;
    public string $status = 'tersedia';
    public ?int $stock = 0;

    private const FIELDS = [
        'bookId',
        'title',
        'author',
        'publisher',
        'category_id',
        'published_year',
        'status',
        'stock',
    ];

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
            ->when(
                $this->filterCategory,
                fn ($q) => $q->where('category_id', $this->filterCategory)
            )
            ->latest()
            ->paginate(10);
    }

    #[Computed]
    public function categories()
    {
        return Category::orderBy('name')->get();
    }

    // Modal tambah buku
    public function create(): void
    {
        $this->reset(self::FIELDS);
        $this->resetValidation();

        Flux::modal('book-form')->show();
    }

    // Modal edit buku
    public function edit(int $id): void
    {
        $book = Book::findOrFail($id);

        $this->resetValidation();

        $this->bookId = $book->id;
        $this->title = $book->title;
        $this->author = $book->author;
        $this->publisher = $book->publisher;
        $this->category_id = $book->category_id;
        $this->published_year = $book->published_year;
        $this->status = $book->status;
        $this->stock = $book->stock;

        Flux::modal('book-form')->show();
    }

    public function save(): void
    {
        $validated = $this->validate([
            'title' => ['required', 'string', 'max:255'],
            'author' => ['required', 'string', 'max:255'],
            'publisher' => ['required', 'string', 'max:255'],
            'category_id' => ['required', Rule::exists('categories', 'id')],
            'published_year' => [
                'required',
                'integer',
                'min:1000',
                'max:' . date('Y')
            ],
            'status' => ['required', Rule::in(Book::STATUSES)],
            'stock' => ['required', 'integer', 'min:0'],
        ]);

        if ($this->bookId) {

            // Update buku
            $book = Book::findOrFail($this->bookId);

            $book->update($validated);

            // Activity log edit
            activity()
                ->causedBy(auth()->user())
                ->performedOn($book)
                ->withProperties([
                    'nama_buku' => $book->title,
                    'penulis' => $book->author,
                    'kategori' => $book->category->name,
                    'stok' => $book->stock,
                ])
                ->log("Mengubah data buku {$book->title}");

        } else {

            // Tambah buku
            $book = Book::create($validated);

            // Activity log tambah
            activity()
                ->causedBy(auth()->user())
                ->performedOn($book)
                ->withProperties([
                    'nama_buku' => $book->title,
                    'penulis' => $book->author,
                    'kategori' => $book->category->name,
                    'stok' => $book->stock,
                ])
                ->log("Menambahkan buku {$book->title}");
        }

        $this->reset(self::FIELDS);

        Flux::modal('book-form')->close();

        Flux::toast(__('books.saved'));
    }

    // Konfirmasi hapus
    public function confirmDelete(int $id): void
    {
        $this->bookId = $id;

        Flux::modal('confirm-delete-book')->show();
    }

    public function delete(): void
    {
        $book = Book::withCount('loans')->findOrFail($this->bookId);

        if ($book->loans_count > 0) {

            Flux::modal('confirm-delete-book')->close();

            $this->reset('bookId');

            Flux::toast(
                text: __('books.cannot_delete'),
                variant: 'danger'
            );

            return;
        }

        // Activity log hapus
        activity()
            ->causedBy(auth()->user())
            ->performedOn($book)
            ->withProperties([
                'nama_buku' => $book->title,
                'penulis' => $book->author,
                'kategori' => $book->category->name,
                'stok' => $book->stock,
            ])
            ->log("Menghapus buku {$book->title}");

        $book->delete();

        $this->reset('bookId');

        Flux::modal('confirm-delete-book')->close();

        Flux::toast(__('books.deleted'));
    }
};

?>

<div>
    <div class="mb-6 flex items-center justify-between">
        <flux:heading size="xl">
            {{ __('books.title') }}
        </flux:heading>

        <flux:button
            variant="primary"
            icon="plus"
            wire:click="create"
        >
            {{ __('books.add') }}
        </flux:button>
    </div>

    {{-- Search dan Filter --}}
    <div class="mb-4 flex flex-col gap-3 sm:flex-row">
        <flux:input
            wire:model.live.debounce.300ms="search"
            icon="magnifying-glass"
            :placeholder="__('books.search')"
            class="flex-1"
        />

        <flux:select
            wire:model.live="filterCategory"
            class="sm:w-56"
        >
            <flux:select.option value="">
                {{ __('books.all_categories') }}
            </flux:select.option>

            @foreach ($this->categories as $category)
                <flux:select.option value="{{ $category->id }}">
                    {{ $category->name }}
                </flux:select.option>
            @endforeach
        </flux:select>
    </div>

    {{-- Tabel Buku --}}
    <div class="overflow-x-auto rounded-lg border border-zinc-200 dark:border-zinc-700">
        <table class="min-w-full divide-y divide-zinc-200 text-sm dark:divide-zinc-700">

            <thead class="bg-zinc-50 dark:bg-zinc-800">
                <tr>
                    <th class="px-4 py-3 text-left font-medium text-zinc-600 dark:text-zinc-300">
                        {{ __('books.book_title') }}
                    </th>

                    <th class="px-4 py-3 text-left font-medium text-zinc-600 dark:text-zinc-300">
                        {{ __('books.author') }}
                    </th>

                    <th class="px-4 py-3 text-left font-medium text-zinc-600 dark:text-zinc-300">
                        {{ __('books.publisher') }}
                    </th>

                    <th class="px-4 py-3 text-left font-medium text-zinc-600 dark:text-zinc-300">
                        {{ __('books.category') }}
                    </th>

                    <th class="px-4 py-3 text-left font-medium text-zinc-600 dark:text-zinc-300">
                        {{ __('books.year') }}
                    </th>

                    <th class="px-4 py-3 text-left font-medium text-zinc-600 dark:text-zinc-300">
                        {{ __('books.status') }}
                    </th>

                    <th class="px-4 py-3 text-right font-medium text-zinc-600 dark:text-zinc-300">
                        {{ __('books.stock') }}
                    </th>

                    <th class="px-4 py-3"></th>
                </tr>
            </thead>

            <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                @forelse ($this->books as $book)
                    <tr wire:key="book-{{ $book->id }}">

                        <td class="px-4 py-3 text-zinc-900 dark:text-white">
                            {{ $book->title }}
                        </td>

                        <td class="px-4 py-3 text-zinc-600 dark:text-zinc-300">
                            {{ $book->author }}
                        </td>

                        <td class="px-4 py-3 text-zinc-600 dark:text-zinc-300">
                            {{ $book->publisher }}
                        </td>

                        <td class="px-4 py-3">
                            <flux:badge size="sm">
                                {{ $book->category->name }}
                            </flux:badge>
                        </td>

                        <td class="px-4 py-3 text-zinc-600 dark:text-zinc-300">
                            {{ $book->published_year }}
                        </td>

                        <td class="px-4 py-3">
                            <flux:badge
                                size="sm"
                                :color="$book->status === 'tersedia' ? 'green' : 'zinc'"
                            >
                                {{ $book->status === 'tersedia'
                                    ? __('books.available')
                                    : __('books.unavailable') }}
                            </flux:badge>
                        </td>

                        <td class="px-4 py-3 text-right text-zinc-600 dark:text-zinc-300">
                            {{ $book->stock }}
                        </td>

                        <td class="px-4 py-3">
                            <div class="flex justify-end gap-2">

                                <flux:button
                                    size="sm"
                                    icon="pencil-square"
                                    wire:click="edit({{ $book->id }})"
                                />

                                <flux:button
                                    size="sm"
                                    variant="danger"
                                    icon="trash"
                                    wire:click="confirmDelete({{ $book->id }})"
                                />

                            </div>
                        </td>
                    </tr>

                @empty
                    <tr>
                        <td colspan="8" class="px-4 py-8 text-center text-zinc-500">
                            {{ __('books.empty') }}
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">
        {{ $this->books->links() }}
    </div>

    {{-- Modal Tambah/Edit --}}
    <flux:modal name="book-form" class="md:w-96">
        <form wire:submit="save" class="space-y-6">

            <flux:heading size="lg">
                {{ $bookId ? __('books.edit') : __('books.add') }}
            </flux:heading>

            <flux:input
                wire:model="title"
                :label="__('books.book_title')"
            />

            <flux:input
                wire:model="author"
                :label="__('books.author')"
            />

            <flux:input
                wire:model="publisher"
                :label="__('books.publisher')"
            />

            <flux:select
                wire:model="category_id"
                :label="__('books.category')"
                :placeholder="__('books.select_category')"
            >
                @foreach ($this->categories as $category)
                    <flux:select.option value="{{ $category->id }}">
                        {{ $category->name }}
                    </flux:select.option>
                @endforeach
            </flux:select>

            <flux:input
                wire:model="published_year"
                type="number"
                :label="__('books.year')"
            />

            <flux:select
                wire:model="status"
                :label="__('books.status')"
            >
                <flux:select.option value="tersedia">
                    {{ __('books.available') }}
                </flux:select.option>

                <flux:select.option value="tidak_tersedia">
                    {{ __('books.unavailable') }}
                </flux:select.option>
            </flux:select>

            <flux:input
                wire:model="stock"
                type="number"
                min="0"
                :label="__('books.stock')"
            />

            <div class="flex">
                <flux:spacer />

                <flux:button type="submit" variant="primary">
                    {{ __('books.save') }}
                </flux:button>
            </div>

        </form>
    </flux:modal>

    {{-- Modal Konfirmasi Hapus --}}
    <flux:modal name="confirm-delete-book" class="min-w-[22rem]">
        <div class="space-y-6">

            <flux:heading size="lg">
                {{ __('books.delete_title') }}
            </flux:heading>

            <flux:text>
                {{ __('books.delete_confirmation') }}
            </flux:text>

            <div class="flex gap-2">
                <flux:spacer />

                <flux:modal.close>
                    <flux:button variant="ghost">
                        {{ __('books.cancel') }}
                    </flux:button>
                </flux:modal.close>

                <flux:button
                    variant="danger"
                    wire:click="delete"
                >
                    {{ __('books.delete') }}
                </flux:button>
            </div>

        </div>
    </flux:modal>
</div>
