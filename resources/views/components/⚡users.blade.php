
<?php

use App\Models\User;
use Flux\Flux;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

new class extends Component
{
    use WithPagination;

    #[Url]
    public string $search = '';

    public ?int $userId = null;
    public string $name = '';
    public string $email = '';
    public string $password = '';
    public string $role = 'member';

    public function mount(): void
    {
        abort_unless(auth()->user()->role === 'admin', 403);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    #[Computed]
    public function users()
    {
        return User::query()
            ->when($this->search, fn ($q) => $q->where(function ($q) {
                $q->where('name', 'like', "%{$this->search}%")
                  ->orWhere('email', 'like', "%{$this->search}%");
            }))
            ->latest()
            ->paginate(10);
    }

    // ==========================================
    // TAMBAH USER
    // ==========================================

    public function create(): void
    {
        abort_unless(auth()->user()->role === 'admin', 403);

        $this->reset(['userId', 'name', 'email', 'password', 'role']);

        $this->role = 'member';

        $this->resetValidation();

        Flux::modal('user-form')->show();
    }

    // ==========================================
    // EDIT USER
    // ==========================================

    public function edit(int $id): void
    {
        abort_unless(auth()->user()->role === 'admin', 403);

        $user = User::findOrFail($id);

        $this->resetValidation();

        $this->userId = $user->id;
        $this->name = $user->name;
        $this->email = $user->email;
        $this->role = $user->role;
        $this->password = '';

        Flux::modal('user-form')->show();
    }

    // ==========================================
    // SIMPAN USER
    // ==========================================


    public function save(): void
    {
        abort_unless(auth()->user()->role === 'admin', 403);

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'email',
                Rule::unique('users', 'email')->ignore($this->userId)
            ],
            'role' => ['required', Rule::in(User::ROLES)],
            'password' => [
                $this->userId ? 'nullable' : 'required',
                'string',
                'min:8'
            ],
        ]);

        if (blank($validated['password'] ?? null)) {
            unset($validated['password']);
        }

        try {

            // Memulai transaksi database
            DB::beginTransaction();

            if ($this->userId) {

                // Update user
                $user = User::findOrFail($this->userId);

                $user->update($validated);

                // Activity log edit
                activity()
                    ->causedBy(auth()->user())
                    ->performedOn($user)
                    ->withProperties([
                        'nama_pengguna' => $user->name,
                        'email' => $user->email,
                        'role' => $user->role,
                    ])
                    ->log("Mengubah data pengguna {$user->name}");

            } else {

                // Tambah user
                $user = User::create($validated);

                // Activity log tambah
                activity()
                    ->causedBy(auth()->user())
                    ->performedOn($user)
                    ->withProperties([
                        'nama_pengguna' => $user->name,
                        'email' => $user->email,
                        'role' => $user->role,
                    ])
                    ->log("Menambahkan pengguna {$user->name}");
            }

            // Menyimpan seluruh perubahan
            DB::commit();

            // Reset form
            $this->reset([
                'userId',
                'name',
                'email',
                'password',
                'role'
            ]);

            // Tutup modal
            Flux::modal('user-form')->close();

            // Notifikasi berhasil
            Flux::toast(__('users.saved'));

        } catch (Throwable $e) {

            // Membatalkan seluruh perubahan
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            // Menyimpan error ke log
            Log::error('Gagal menyimpan user', [
                'error' => $e->getMessage(),
            ]);

            // Notifikasi gagal
            Flux::toast('Gagal menyimpan data pengguna!');
        }
    }


    // ==========================================
    // KONFIRMASI HAPUS USER
    // ==========================================

    public function confirmDelete(int $id): void
    {
        abort_unless(auth()->user()->role === 'admin', 403);

        $this->userId = $id;

        Flux::modal('confirm-delete')->show();
    }

    // ==========================================
    // HAPUS USER
    // ==========================================

    public function delete(): void
    {
        abort_unless(auth()->user()->role === 'admin', 403);

        if ($this->userId === auth()->id()) {

            Flux::modal('confirm-delete')->close();
            
            $this->reset('userId');

            Flux::toast(__('users.cannot_delete_self'));

            return;
        }

        try {

            // Memulai transaksi
            DB::beginTransaction();

            // Cari user
            $user = User::findOrFail($this->userId);

            // Activity log hapus
            activity()
                ->causedBy(auth()->user())
                ->performedOn($user)
                ->withProperties([
                    'nama_pengguna' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role,
                ])
                ->log("Menghapus pengguna {$user->name}");

            // Hapus user
            $user->delete();

            // Simpan perubahan
            DB::commit();

            // Reset userId
            $this->reset('userId');

            // Tutup modal
            Flux::modal('confirm-delete')->close();

            // Notifikasi berhasil
            Flux::toast(__('users.deleted'));

        } catch (Throwable $e) {

            // Batalkan perubahan
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            // Simpan error
            Log::error('Gagal menghapus user', [
                'error' => $e->getMessage(),
            ]);

            // Notifikasi gagal
            Flux::toast('Gagal menghapus pengguna!');
        }
    }

};
?>

<div>
    {{-- Header --}}
    <div class="mb-6 flex items-center justify-between">
        <flux:heading size="xl">
            {{ __('users.title') }}
        </flux:heading>

        <flux:button variant="primary" icon="plus" wire:click="create">
            {{ __('users.add') }}
        </flux:button>
    </div>

    {{-- Search --}}
    <flux:input
        wire:model.live.debounce.300ms="search"
        icon="magnifying-glass"
        :placeholder="__('users.search')"
        class="mb-4"
    />

    {{-- Tabel User --}}
    <div class="overflow-x-auto rounded-lg border border-zinc-200 dark:border-zinc-700">
        <table class="min-w-full divide-y divide-zinc-200 text-sm dark:divide-zinc-700">

            <thead class="bg-zinc-50 dark:bg-zinc-800">
                <tr>
                    <th class="px-4 py-3 text-left font-medium text-zinc-600 dark:text-zinc-300">
                        {{ __('users.name') }}
                    </th>

                    <th class="px-4 py-3 text-left font-medium text-zinc-600 dark:text-zinc-300">
                        {{ __('users.email') }}
                    </th>

                    <th class="px-4 py-3 text-left font-medium text-zinc-600 dark:text-zinc-300">
                        {{ __('users.role') }}
                    </th>

                    <th class="px-4 py-3 text-left font-medium text-zinc-600 dark:text-zinc-300">
                        {{ __('users.created') }}
                    </th>

                    <th class="px-4 py-3"></th>
                </tr>
            </thead>

            <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                @forelse ($this->users as $user)
                    <tr wire:key="user-{{ $user->id }}">

                        <td class="px-4 py-3 text-zinc-900 dark:text-white">
                            {{ $user->name }}
                        </td>

                        <td class="px-4 py-3 text-zinc-600 dark:text-zinc-300">
                            {{ $user->email }}
                        </td>

                        <td class="px-4 py-3">
                            <flux:badge
                                size="sm"
                                :color="match($user->role) {
                                    'admin' => 'red',
                                    'petugas' => 'blue',
                                    default => 'zinc',
                                }"
                            >
                                {{ __('users.' . $user->role) }}
                            </flux:badge>
                        </td>

                        <td class="px-4 py-3 text-zinc-600 dark:text-zinc-300">
                            {{ $user->created_at->format('d M Y') }}
                        </td>

                        <td class="px-4 py-3">
                            <div class="flex justify-end gap-2">
                                <flux:button
                                    size="sm"
                                    icon="pencil-square"
                                    wire:click="edit({{ $user->id }})"
                                />

                                @if ($user->id !== auth()->id())
                                    <flux:button
                                        size="sm"
                                        variant="danger"
                                        icon="trash"
                                        wire:click="confirmDelete({{ $user->id }})"
                                    />
                                @endif
                            </div>
                        </td>
                    </tr>

                @empty
                    <tr>
                        <td colspan="5" class="px-4 py-8 text-center text-zinc-500">
                            {{ __('users.empty') }}
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- Pagination --}}
    <div class="mt-4">
        {{ $this->users->links() }}
    </div>

    {{-- Modal Tambah/Edit --}}
    <flux:modal name="user-form" class="md:w-96">
        <form wire:submit="save" class="space-y-6">

            <flux:heading size="lg">
                {{ $userId ? __('users.edit') : __('users.add') }}
            </flux:heading>

            <flux:input
                wire:model="name"
                :label="__('users.name')"
            />

            <flux:input
                wire:model="email"
                type="email"
                :label="__('users.email')"
            />

            <flux:select
                wire:model="role"
                :label="__('users.role')"
            >
                @foreach (User::ROLES as $r)
                    <flux:select.option value="{{ $r }}">
                        {{ __('users.' . $r) }}
                    </flux:select.option>
                @endforeach
            </flux:select>

            <flux:input
                wire:model="password"
                type="password"
                :label="__('users.password')"
                :description="$userId ? __('users.password_optional') : null"
                viewable
            />

            <div class="flex">
                <flux:spacer />

                <flux:button type="submit" variant="primary">
                    {{ __('users.save') }}
                </flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- Modal Konfirmasi Hapus --}}
    <flux:modal name="confirm-delete" class="min-w-[22rem]">
        <div class="space-y-6">

            <flux:heading size="lg">
                {{ __('users.delete_title') }}
            </flux:heading>

            <flux:text>
                {{ __('users.delete_confirmation') }}
            </flux:text>

            <div class="flex gap-2">
                <flux:spacer />

                <flux:modal.close>
                    <flux:button variant="ghost">
                        {{ __('users.cancel') }}
                    </flux:button>
                </flux:modal.close>

                <flux:button variant="danger" wire:click="delete">
                    {{ __('users.delete') }}
                </flux:button>
            </div>
        </div>
    </flux:modal>
</div>
