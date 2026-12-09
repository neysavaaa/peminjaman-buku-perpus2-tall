
<?php

use Spatie\Activitylog\Models\Activity;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component
{
    use WithPagination;

    #[Computed]
    public function activities()
    {
        return Activity::with('causer')
            ->latest()
            ->paginate(10);
    }
};
?>

<div class="p-6">

    {{-- Header --}}
    <div class="mb-6">
        <flux:heading size="xl">
            {{ __('activity.title') }}
        </flux:heading>

        <p class="text-sm text-gray-500 mt-1">
            {{ __('activity.description') }}
        </p>
    </div>

    {{-- Table --}}
    <div class="mt-6 overflow-x-auto border rounded-xl">

        <table class="w-full text-sm text-left">

            <thead class="bg-gray-100 dark:bg-zinc-800">
                <tr class="border-b dark:border-zinc-700">
                    <th class="p-3">{{ __('activity.number') }}</th>
                    <th class="p-3">{{ __('activity.user') }}</th>
                    <th class="p-3">{{ __('activity.activity') }}</th>
                    <th class="p-3">{{ __('activity.time') }}</th>
                </tr>
            </thead>

            <tbody>

                @forelse ($this->activities as $activity)

                    <tr class="border-b dark:border-zinc-700 hover:bg-gray-50 dark:hover:bg-zinc-800">

                        <td class="p-3">
                            {{ $this->activities->firstItem() + $loop->index }}
                        </td>

                        <td class="p-3">
                            {{ $activity->causer?->name ?? __('activity.system') }}
                        </td>

                        <td class="p-3">
                            {{ $activity->description }}
                        </td>

                        <td class="p-3 whitespace-nowrap">
                            {{ $activity->created_at->format('d-m-Y H:i') }}
                        </td>

                    </tr>

                @empty

                    <tr>
                        <td colspan="4" class="p-5 text-center text-gray-500">
                            {{ __('activity.empty') }}
                        </td>
                    </tr>

                @endforelse

            </tbody>

        </table>

    </div>

    {{-- Pagination --}}
    <div class="mt-4">
        {{ $this->activities->links() }}
    </div>

</div>
