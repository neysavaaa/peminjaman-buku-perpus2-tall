<?php

use Livewire\Component;
use Illuminate\Support\Facades\Session;

new class extends Component
{
    public $locale;

    public function mount()
    {
        $this->locale = app()->getLocale();
    }

    public function changeLanguage($locale)
    {
        if (!in_array($locale, ['id', 'en'])) {
            return;
        }

        Session::put('locale', $locale);

        $this->locale = $locale;

        return redirect(request()->header('Referer'));
    }
};
?>

<div>
    <flux:select wire:model="locale" wire:change="changeLanguage($event.target.value)">
        <option value="id">Indonesia</option>
        <option value="en">English</option>
    </flux:select>
</div>
