(() => {
    const find = document.getElementById('findUnit');
    if (find) {
        const links = [...document.querySelectorAll('[data-unit]')];
        const nav = document.querySelector('.unit-list nav');
        const active = nav.querySelector('[aria-current]');
        if (active) {
            nav.scrollLeft = active.offsetLeft - 10;
            nav.scrollTop = active.offsetTop - 10;
        }
        find.oninput = () => {
            const word = find.value.trim().toLowerCase();
            links.forEach(a => a.hidden = !a.textContent.toLowerCase().includes(word));
            document.getElementById('noUnit').hidden = links.some(a => !a.hidden);
        };
    }

    const form = document.getElementById('filters');
    const more = document.getElementById('moreFilters');
    if (more) more.onclick = () => {
        more.setAttribute('aria-expanded',String(form.classList.toggle('expanded')));
    };
    const results = document.getElementById('results');
    const message = document.getElementById('message');
    let timer, version = 0;
    function update(delay) {
        const request = ++version;
        clearTimeout(timer);
        const {from,to} = form.elements;
        if (from?.value && to?.value && from.value > to.value) {
            message.textContent = 'วันที่เริ่มต้นต้องไม่เกินวันที่สิ้นสุด';
            results.hidden = true;
            return;
        }
        results.hidden = false;
        results.inert = true;
        message.textContent = 'กำลังโหลด…';
        timer = setTimeout(async () => {
            const url = new URL(location.pathname,location.origin);
            for (const [key,value] of new FormData(form)) if (value) url.searchParams.set(key,value);
            try {
                const res = await fetch(url);
                if (request!==version) return;
                if (res.redirected) { location.assign(res.url); return; }
                const doc = new DOMParser().parseFromString(await res.text(),'text/html');
                if (request!==version) return;
                const fresh = doc.getElementById('results');
                if (!res.ok || !fresh) throw Error();
                results.replaceChildren(...fresh.childNodes);
                history.replaceState(null,'',url);
                results.inert = false;
                message.textContent = '';
            } catch {
                if (request===version) {
                    results.hidden = true;
                    message.textContent='โหลดข้อมูลไม่สำเร็จ กรุณากด Enter เพื่อลองอีกครั้ง';
                }
            }
        },delay);
    }
    form.onsubmit = e => { e.preventDefault(); update(0); };
    form.elements.q.oninput = () => update(320);
    form.onchange = e => { if (e.target!==form.elements.q) update(0); };

    const dialog = document.getElementById('detail');
    dialog.querySelector('.btn-close').onclick = () => dialog.close();
    results.onclick = e => {
        const button = e.target.closest('[data-detail]');
        if (!button) return;
        document.getElementById('detailBody').replaceChildren(document.getElementById(button.dataset.detail).content.cloneNode(true));
        dialog.showModal();
        const reverse = document.getElementById('reverse');
        if (!reverse) return;
        const {action,quantity,reason} = reverse.elements;
        const submit = reverse.querySelector('button');
        action.onchange = () => {
            const cancel = action.value==='cancel';
            quantity.readOnly = cancel;
            if (cancel) quantity.value = quantity.max;
            submit.textContent = cancel?'ยกเลิกยอดที่เหลือทั้งหมด':'คืนพัสดุเข้าคลังหน่วย';
            submit.className = cancel?'btn btn-danger':'btn btn-success';
        };
        reverse.onsubmit = async event => {
            event.preventDefault();
            if (submit.disabled || !reason.value.trim()) {reason.focus(); return;}
            if (!confirm('ยืนยัน'+submit.textContent+' จำนวน '+quantity.value+' หรือไม่?')) return;
            const data = new FormData(reverse);
            data.set('csrf',dialog.dataset.token);
            submit.disabled = true;
            dialog.querySelector('.btn-close').disabled = true;
            dialog.oncancel = event => event.preventDefault();
            try {
                const result = await (await fetch('usage_action.php',{method:'POST',body:data})).json();
                if (!result.success) throw Error(result.message);
                location.reload();
            } catch (err) {
                reverse.querySelector('[role=alert]').textContent = err.message;
                dialog.querySelector('.btn-close').disabled = submit.disabled = false;
                dialog.oncancel = null;
            }
        };
    };
})();
