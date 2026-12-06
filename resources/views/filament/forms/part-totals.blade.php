{{-- إجماليات القطعة تُحسب في المتصفح فورا (بلا انتظار الخادم عند التنقل بين الخانات) --}}
<div x-data="{ p: @js($getStatePath()), n(k) { const v = parseFloat($wire.$get(this.p + '.' + k)); return isNaN(v) ? 0 : v; }, f(v) { return v.toLocaleString('en-US', { minimumFractionDigits: 3, maximumFractionDigits: 3 }); } }"
     class="grid grid-cols-1 gap-2 sm:grid-cols-2" dir="rtl">
    <div style="border:1px solid #cbd5e1; border-radius:.5rem; padding:.45rem .7rem; background:#f8fafc;">
        <div style="font-size:.72rem; color:#64748b;">إجمالي التكلفة (التكلفة × العدد) — للقراءة فقط</div>
        <div style="font-weight:700;"><span x-text="f(n('quantity') * n('cost_price'))"></span> د.ل</div>
    </div>
    <div style="border:1px solid #fcd34d; border-radius:.5rem; padding:.45rem .7rem; background:#fffbeb;">
        <div style="font-size:.72rem; color:#64748b;">الإجمالي للزبون ((التكلفة + القيمة المضافة) × العدد) — للقراءة فقط</div>
        <div style="font-weight:700;"><span x-text="f(n('quantity') * (n('cost_price') + n('markup')))"></span> د.ل</div>
    </div>
</div>
