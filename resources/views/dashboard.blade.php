<x-layouts::app :title="__('Dashboard')">
    <div class="flex h-full w-full flex-1 flex-col gap-4 rounded-xl">
        <flux:button x-data x-on:click="$flux.dark = ! $flux.dark" icon="moon" variant="subtle"
            aria-label="Toggle dark mode" />
        <div class="grid auto-rows-min gap-4 md:grid-cols-3">
            <flux:card variant="muted" size="lg" class="md:col-span-3">
                <flux:heading size="xl">{{ __('general.welcome') }}</flux:heading>
            </flux:card>
        </div>
        <div class="grid auto-rows-min gap-4 md:grid-cols-3">
            <flux:card class="w-full max-w-md min-h-40" variant="muted" size="lg">
                <flux:heading size="xl">Total User</flux:heading>
                <flux:text class="mt-1">Raised, for primary content.</flux:text>
            </flux:card>
        </div>
    </div>
</x-layouts::app>
