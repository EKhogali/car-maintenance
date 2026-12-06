@php
    $pdfName = str_replace(['/', '\\'], '-', $title) . '.pdf';
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $title }}</title>
    <style>
        body { margin: 0; background: #f1f5f9; font-family: Arial, sans-serif; }
        .bar { position: sticky; top: 0; z-index: 5; background: #1B2A6B; color: #fff; padding: .6rem 1rem; display: flex; gap: .6rem; align-items: center; flex-wrap: wrap; }
        .bar .t { font-weight: 700; margin-inline-end: auto; }
        .bar button { background: #fff; color: #1B2A6B; border: 0; border-radius: .4rem; padding: .45rem .9rem; font-weight: 700; cursor: pointer; }
        .sheet { background: #fff; width: 210mm; max-width: 100%; margin: 1rem auto; box-shadow: 0 1px 8px rgba(0,0,0,.15); }
        @media print { .bar { display: none; } body { background: #fff; } .sheet { box-shadow: none; margin: 0; width: auto; } }
    </style>
</head>
<body>
    <div class="bar">
        <span class="t">{{ $title }}</span>
        <button type="button" onclick="window.print()">طباعة</button>
        <button type="button" id="pdfBtn">تحميل PDF</button>
    </div>
    <div class="sheet" id="doc">{!! $html !!}</div>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
    <script>
        document.getElementById('pdfBtn').addEventListener('click', function () {
            if (typeof html2pdf === 'undefined') { window.print(); return; }
            html2pdf().from(document.getElementById('doc')).set({
                filename: @json($pdfName),
                margin: 0,
                html2canvas: { scale: 2, useCORS: true },
                jsPDF: { unit: 'mm', format: 'a4', orientation: 'portrait' },
                pagebreak: { mode: ['css', 'legacy'] },
            }).save();
        });
    </script>
</body>
</html>
