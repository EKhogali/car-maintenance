<x-filament-panels::page>
    <x-filament::section>
        {{ $this->form }}
    </x-filament::section>

    @include('reports.account-statement', ['st' => $this->getStatement(), 'print' => false])
</x-filament-panels::page>
