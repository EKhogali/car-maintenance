<x-filament-panels::page>
    <x-filament::section>
        {{ $this->form }}
    </x-filament::section>

    @include('reports.mechanic-statement', [
        'summary' => $this->getSummary(),
        'statement' => $this->getStatement(),
        'to' => $this->filters['to'] ?? null,
        'print' => false,
    ])
</x-filament-panels::page>
