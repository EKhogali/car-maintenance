<x-filament-panels::page>
    <x-filament::section>
        {{ $this->form }}
    </x-filament::section>

    @include('reports.payment-method-ledger', ['ledger' => $this->getLedger(), 'print' => false])
</x-filament-panels::page>
