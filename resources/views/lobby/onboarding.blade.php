<x-filament-panels::page>
    <form wire:submit="finish">{{ $this->form }}</form>
    <x-filament-actions::modals />
    {{-- Page content --}}
</x-filament-panels::page>
