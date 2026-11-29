{{--
    إصلاح المسافات في المطبوعات العربية (الإيصالات والفواتير والتقارير).
    الطباعة تمر عبر html2canvas الذي يرسم كل كلمة مع المسافة التي بعدها كقطعة واحدة باتجاه من اليسار لليمين،
    فتنزاح الكلمة العربية فوق المسافة وتلتصق الكلمات ("لبيعالسيارات"، "فرعجنزور"، "إيصالقبض")، وتنقلب النقطتان (:) للجهة الخطأ.
    الحل: قبل الطباعة تُقسم النصوص إلى عقد نصية مستقلة (كلمة / مسافة / علامة ترقيم)، فيرسم كل جزء في مكانه الصحيح
    كما رتبه المتصفح من اليمين لليسار. لا يتغير شكل الصفحة لأن التقسيم داخل نفس العنصر.
--}}
<script>
    (function () {
        // كلمة = حروف وأرقام (عربية أو لاتينية) وما يلتصق بها من تشكيل؛ وما عداها (مسافة أو علامة) جزء مستقل
        var TOKEN = /[\p{L}\p{M}\p{N}]+|\s+|[^\p{L}\p{M}\p{N}\s]/gu;

        // الأقواس: المتصفح يعكسها في السياق العربي، لكن html2canvas يرسم القوس المنفصل كما هو فيظهر مقلوبا "(نص(".
        // لذلك يوضع القوس المعكوس صراحة داخل عنصر باتجاه ثابت (bidi-override)، فيظهر صحيحا في الشاشة وفي الطباعة معا.
        var MIRROR = { '(': ')', ')': '(', '[': ']', ']': '[', '{': '}', '}': '{', '<': '>', '>': '<', '«': '»', '»': '«' };

        function mirrored(ch) {
            var span = document.createElement('span');
            span.style.unicodeBidi = 'bidi-override';
            span.style.direction = 'ltr';
            span.textContent = MIRROR[ch];
            return span;
        }

        // القوس بين كلمتين لاتينيتين (مثل "(SM3)" وسط نص لاتيني) لا يعكسه المتصفح، فلا نعكسه
        function betweenLatin(parts, i) {
            function near(step) {
                for (var j = i + step; j >= 0 && j < parts.length; j += step) {
                    if (/\S/.test(parts[j]) && !MIRROR[parts[j]]) {
                        return parts[j];
                    }
                }
                return '';
            }
            return /^[A-Za-z]/.test(near(-1)) && /^[A-Za-z]/.test(near(1));
        }

        function splitTextNodes(root) {
            if (!root || root.dataset.rtlSplit === '1') {
                return;
            }
            var walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT, null);
            var nodes = [];
            while (walker.nextNode()) {
                var t = walker.currentNode;
                var parent = t.parentNode;
                if (!parent || /^(SCRIPT|STYLE|TEXTAREA)$/.test(parent.nodeName)) {
                    continue;
                }
                if (t.nodeValue && t.nodeValue.trim() !== '' && /[\s:.,،؛()\/\-]/.test(t.nodeValue)) {
                    nodes.push(t);
                }
            }
            nodes.forEach(function (t) {
                var parts = t.nodeValue.match(TOKEN);
                if (!parts || (parts.length < 2 && !MIRROR[parts[0]])) {
                    return;
                }
                var rtl = getComputedStyle(t.parentNode).direction === 'rtl';
                var frag = document.createDocumentFragment();
                parts.forEach(function (p, i) {
                    if (rtl && MIRROR[p] && !betweenLatin(parts, i)) {
                        frag.appendChild(mirrored(p));
                    } else {
                        frag.appendChild(document.createTextNode(p));
                    }
                });
                t.parentNode.replaceChild(frag, t);
            });
            root.dataset.rtlSplit = '1';
        }

        function install() {
            if (typeof window.performAction !== 'function' || window.performAction.__rtlFixed) {
                return;
            }
            var original = window.performAction;
            var wrapped = function (options) {
                try {
                    var el = options && options.element
                        ? document.getElementById('print-smart-content-' + options.element)
                        : null;
                    splitTextNodes(el);
                } catch (e) {
                    console.warn('rtl-print-fix', e);
                }
                return original.apply(this, arguments);
            };
            wrapped.__rtlFixed = true;
            window.performAction = wrapped;
        }

        document.addEventListener('DOMContentLoaded', install);
        window.addEventListener('load', install);
        install();
    })();
</script>
