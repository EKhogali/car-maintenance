{{-- معاينة المطبوعة داخل النافذة؛ زر "طباعة" يطبع من هذا العنصر نفسه (انظر RendersPrintContentLazily) --}}
<div style="overflow-x: auto;">
    <main id="print-smart-content-{{ $elementId }}" style="color: black;" wire:ignore>
        {!! $content !!}
        <iframe style="display: none" id="print-smart-iframe-{{ $elementId }}"></iframe>
    </main>
</div>
