(() => {
    const el = id => document.getElementById(id);
    const grid = el('materialsGrid');
    const search = el('cardSearchInput');
    const category = el('cardCategoryFilter');
    const order = el('registerOrder');
    const metrics = document.querySelectorAll('.unit-metrics button');
    const entries = Array.from(grid.rows, row => ({
        row, data: row.dataset,
        keywords: [row.dataset.code,row.dataset.name,row.dataset.barcode].join(' ').toLowerCase()
    }));
    const collator = new Intl.Collator('th', {numeric: true, sensitivity: 'base'});
    const byCode = (a,b) => collator.compare(a.data.code,b.data.code);
    let state = 'all', page = 1, matches = [];

    function render() {
        const size = Number(el('pageSize').value);
        const start = (page-1)*size;
        const pages = Math.max(1, Math.ceil(matches.length/size));
        grid.replaceChildren(...matches.slice(start,start+size).map(entry => entry.row));
        el('stockEmpty').hidden = matches.length !== 0;
        el('stockResults').textContent = matches.length
            ? `แสดง ${start+1}–${Math.min(start+size,matches.length)} จาก ${matches.length.toLocaleString('th-TH')} รายการ`
            : '0 รายการ';
        el('stockPage').textContent = `${page} / ${pages}`;
        el('stockPrev').disabled = page <= 1;
        el('stockNext').disabled = page >= pages;
    }
    function filter() {
        const term = search.value.trim().toLowerCase();
        matches = entries.filter(({keywords,data}) =>
            (state === 'all' || data.state === state) &&
            (!category.value || data.category === category.value) && keywords.includes(term));
        const sort = {
            code: byCode,
            name: (a,b) => collator.compare(a.data.name,b.data.name),
            qty: (a,b) => a.data.qty-b.data.qty,
            desc: (a,b) => b.data.qty-a.data.qty
        }[order.value];
        matches.sort((a,b) => sort(a,b) || byCode(a,b));
        metrics.forEach(button => button.setAttribute('aria-pressed', String(button.dataset.state===state)));
        page = 1;
        render();
    }
    search.addEventListener('input',filter);
    [category,order,el('pageSize')].forEach(control => control.addEventListener('change',filter));
    metrics.forEach(button => button.addEventListener('click', () => {
        state = button.dataset.state;
        filter();
    }));
    el('clearRegister').onclick = () => {
        state = 'all';
        search.value = category.value = '';
        order.value = 'code';
        filter();
        search.focus();
    };
    function turn(delta) {
        page += delta;
        render();
        el('materialsSection').scrollIntoView({block:'start'});
    }
    el('stockPrev').onclick = () => turn(-1);
    el('stockNext').onclick = () => turn(1);
    const drawer = el('unitMobileMenu');
    drawer.querySelectorAll('[data-unit-link]').forEach(link => {
        link.addEventListener('click', event => {
            event.preventDefault();
            const target = document.querySelector(link.hash);
            drawer.addEventListener('hidden.bs.offcanvas', () => {
                document.querySelector('[data-bs-target="'+link.hash+'"]')?.click();
                if (location.hash !== link.hash) location.hash = link.hash;
                target.scrollIntoView({block:'start'});
            }, {once:true});
            bootstrap.Offcanvas.getOrCreateInstance(drawer).hide();
        });
    });
    el('pendingLink').onclick = () => {
        document.querySelector('[data-bs-target="#requisitions_tab"]').click();
        el('unit-pending-btn').click();
    };
    grid.addEventListener('click', event => {
        const button = event.target.closest('button[data-task]');
        if (!button || button.disabled) return;
        const {id,name,code,unit,qty,central,category} = button.closest('tr').dataset;
        switch (button.dataset.task) {
            case 'use': window.addUnitMaterial(button.closest('tr').dataset); break;
            case 'request': addToRequisitionCart(+id,name,code,unit,+central); break;
            case 'history': openMovementsModal(+id,code,name,category,+qty,unit); break;
            case 'borrow': openBorrowModal(+id,name,code); break;
        }
    });
    document.addEventListener('usage-cart-change', event => {
        for (const {row,data} of entries) {
            const n = event.detail.get(data.id)?.qty || 0;
            const button = row.querySelector('[data-task="use"]');
            button.textContent = n ? 'เบิกใช้ ('+n+')' : 'เบิกใช้';
            button.disabled = Number(data.qty)<=n;
        }
    });
    filter();
})();
