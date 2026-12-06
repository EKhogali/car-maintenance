{{-- النقدي = المبلغ − (حوالة + بطاقة + صك)، يُحسب في المتصفح فورا --}}
<div x-data="{ p: @js($getStatePath()), n(k) { const v = parseFloat($wire.$get(this.p + '.' + k)); return isNaN(v) ? 0 : v; }, f(v) { return v.toLocaleString('en-US', { minimumFractionDigits: 3, maximumFractionDigits: 3 }); } }" dir="rtl">
    <div :style="'border:1px solid ' + ((n('amount') - n('transfer_amount') - n('card_amount') - n('cheque_amount')) < -0.0005 ? '#f43f5e' : '#cbd5e1') + '; border-radius:.5rem; padding:.45rem .7rem; background:#f8fafc;'">
        <div style="font-size:.72rem; color:#64748b;">نقدي (الباقي تلقائيا) — للقراءة فقط</div>
        <div style="font-weight:700;"><span x-text="f(Math.max(0, n('amount') - n('transfer_amount') - n('card_amount') - n('cheque_amount')))"></span> د.ل</div>
        <div x-show="(n('amount') - n('transfer_amount') - n('card_amount') - n('cheque_amount')) < -0.0005" style="font-size:.72rem; color:#f43f5e;">مجموع الحوالة والبطاقة والصك يزيد عن المبلغ</div>
    </div>
</div>
