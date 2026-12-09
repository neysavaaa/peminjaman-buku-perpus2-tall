
<?php

use App\Models\Category;
use Flux\Flux;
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

    public ?int $categoryId = null;
    public string $name = '';
    public string $description = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    #[Computed]
    public function categories()
    {
        return Category::query()
            ->when(
                $this->search,
                fn ($q) => $q->where('name', 'like', "%{$this->search}%")
            )
            ->latest()
            ->paginate(10);
    }

    // Modal tambah kategori
    public function create(): void
    {
        $this->reset(['categoryId', 'name', 'description']);
        $this->resetValidation();

        Flux::modal('category-form')->show();
    }

    // Modal edit kategori
    public function edit(int $id): void
    {
        $category = Category::findOrFail($id);

        $this->resetValidation();

        $this->categoryId = $category->id;
        $this->name = $category->name;
        $this->description = $category->description ?? '';

        Flux::modal('category-form')->show();
    }

    public function save(): void
    {
        $validated = $this->validate([
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('categories', 'name')->ignore($this->categoryId),
            ],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);

        if ($this->categoryId) {

            // Update kategori
            $category = Category::findOrFail($this->categoryId);

            $category->update($validated);

            // Activity log edit
            activity()
                ->causedBy(auth()->user())
                ->performedOn($category)
                ->withProperties([
                    'nama_kategori' => $category->name,
                    'deskripsi' => $category->description,
                ])
                ->log("Mengubah kategori {$category->name}");

        } else {

            // Tambah kategori
            $category = Category::create($validated);

            // Activity log tambah
            activity()
                ->causedBy(auth()->user())
                ->performedOn($category)
                ->withProperties([
                    'nama_kategori' => $category->name,
                    'deskripsi' => $category->description,
                ])
                ->log("Menambahkan kategori {$category->name}");
        }

        $this->reset(['categoryId', 'name', 'description']);

        Flux::modal('category-form')->close();

        Flux::toast(__('categories.saved'));
    }

    // Konfirmasi hapus
    public function confirmDelete(int $id): void
    {
        $this->categoryId = $id;

        Flux::modal('confirm-delete-category')->show();
    }

    public function delete(): void
    {
        $category = Category::findOrFail($this->categoryId);

        // Activity log hapus
        activity()
            ->causedBy(auth()->user())
            ->performedOn($category)
            ->withProperties([
                'nama_kategori' => $category->name,
                'deskripsi' => $category->description,
            ])
            ->log("Menghapus kategori {$category->name}");

        $category->delete();

        $this->reset('categoryId');

        Flux::modal('confirm-delete-category')->close();

        Flux::toast(__('categories.deleted'));
    }
};

?>

<div>
    <div class="mb-6 flex items-center justify-between">
        <flux:heading size="xl">
            {{ __('categories.title') }}
        </flux:heading>

        <flux:button variant="primary" icon="plus" wire:click="create">
            {{ __('categories.add') }}
        </flux:button>
    </div>

    {{-- Search --}}
    <flux:input
        wire:model.live.debounce.300ms="search"
        icon="magnifying-glass"
        :placeholder="__('categories.search')"
        class="mb-4"
    />

    {{-- Tabel Kategori --}}
    <div class="overflow-x-auto rounded-lg border border-zinc-200 dark:border-zinc-700">
        <table class="min-w-full divide-y divide-zinc-200 text-sm dark:divide-zinc-700">

            <thead class="bg-zinc-50 dark:bg-zinc-800">
                <tr>
                    <th class="px-4 py-3 text-left font-medium text-zinc-600 dark:text-zinc-300">
                        {{ __('categories.name') }}
                    </th>

                    <th class="px-4 py-3 text-left font-medium text-zinc-600 dark:text-zinc-300">
                        {{ __('categories.description') }}
                    </th>

                    <th class="px-4 py-3"></th>
                </tr>
            </thead>

            <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">

                @forelse ($this->categories as $category)

                    <tr wire:key="category-{{ $category->id }}">

                        <td class="px-4 py-3 text-zinc-900 dark:text-white">
                            {{ $category->name }}
                        </td>

                        <td class="px-4 py-3 text-zinc-600 dark:text-zinc-300">
                            {{ Str::limit($category->description, 80) }}
                        </td>

                        <td class="px-4 py-3">
                            <div class="flex justify-end gap-2">

                                <flux:button
                                    size="sm"
                                    icon="pencil-square"
                                    wire:click="edit({{ $category->id }})"
                                />

                                <flux:button
                                    size="sm"
                                    variant="danger"
                                    icon="trash"
                                    wire:click="confirmDelete({{ $category->id }})"
                                />

                            </div>
                        </td>

                    </tr>

                @empty

                    <tr>
                        <td colspan="3" class="px-4 py-8 text-center text-zinc-500">
                            {{ __('categories.empty') }}
                        </td>
                    </tr>

                @endforelse

            </tbody>
        </table>
    </div>

    {{-- Pagination --}}
    <div class="mt-4">
        {{ $this->categories->links() }}
    </div>

    {{-- Modal Tambah/Edit --}}
    <flux:modal name="category-form" class="md:w-96">

        <form wire:submit="save" class="space-y-6">

            <flux:heading size="lg">
                {{ $categoryId ? __('categories.edit') : __('categories.add') }}
            </flux:heading>

            <flux:input
                wire:model="name"
                :label="__('categories.name')"
            />

            <flux:textarea
                wire:model="description"
                :label="__('categories.description')"
                rows="3"
            />

            <div class="flex">
                <flux:spacer />

                <flux:button type="submit" variant="primary">
                    {{ __('categories.save') }}
                </flux:button>
            </div>

        </form>

    </flux:modal>

    {{-- Modal Konfirmasi Hapus --}}
    <flux:modal name="confirm-delete-category" class="min-w-[22rem]">

        <div class="space-y-6">

            <flux:heading size="lg">
                {{ __('categories.delete_title') }}
            </flux:heading>

            <flux:text>
                {{ __('categories.delete_confirmation') }}
            </flux:text>

            <div class="flex gap-2">
                <flux:spacer />

                <flux:modal.close>
                    <flux:button variant="ghost">
                        {{ __('categories.cancel') }}
                    </flux:button>
                </flux:modal.close>

                <flux:button
                    variant="danger"
                    wire:click="delete"
                >
                    {{ __('categories.delete') }}
                </flux:button>

            </div>

        </div>

    </flux:modal>

</div>
