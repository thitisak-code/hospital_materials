(() => {
    const rail = document.getElementById('hmMenu');
    const menu = document.querySelector('.hm-menu');
    const profile = document.querySelector('.hm-profile');
    const shade = document.querySelector('.hm-shade');
    const wide = matchMedia('(min-width:1260px)');
    const links = [...rail.querySelectorAll('.hm-links a')];
    const initial = links.find(a => a.hasAttribute('aria-current'));
    function highlight() {
        const active = links.find(a => a.pathname === location.pathname && a.hash && a.hash === location.hash) || initial;
        for (const a of links) {
            if (a === active) a.setAttribute('aria-current','page');
            else a.removeAttribute('aria-current');
        }
        if (active && rail.clientHeight) {
            const list = rail.querySelector('.hm-links');
            if (active.offsetTop < list.scrollTop || active.offsetTop+active.offsetHeight > list.scrollTop+list.clientHeight)
                list.scrollTop = active.offsetTop-list.clientHeight/2;
        }
    }
    function display(open) {
        document.body.classList.toggle('hm-hidden',!open);
        document.body.classList.toggle('hm-drawer',open && !wide.matches);
        shade.hidden = wide.matches || !open;
        rail.inert = !open;
        menu.setAttribute('aria-expanded',String(open));
        if (open) highlight();
    }
    function close() {
        if (!wide.matches && !shade.hidden) {
            display(false);
            menu.focus({preventScroll:true});
        }
    }
    menu.onclick = () => {
        const open = menu.getAttribute('aria-expanded') !== 'true';
        display(open);
        if (open && !wide.matches) rail.querySelector('button').focus();
        if (wide.matches) window.dispatchEvent(new Event('resize'));
    };
    rail.querySelector('button').onclick = shade.onclick = close;
    rail.addEventListener('click', e => {
        const link = e.target.closest('a');
        if (!link) return;
        close();
        if (link.pathname === location.pathname && link.hash && link.hash === location.hash)
            window.dispatchEvent(new Event('hashchange'));
    });
    document.addEventListener('click', e => {
        if (!profile.contains(e.target)) profile.open = false;
    });
    const contact = document.getElementById('hmDev');
    const trigger = document.getElementById('hmDevOpen');
    const copy = document.getElementById('hmCopyLine');
    trigger.onclick = () => {
        close();
        copy.textContent = 'คัดลอก';
        contact.showModal();
    };
    contact.querySelector('.dev-head button').onclick = () => contact.close();
    copy.onclick = async () => {
        const line = document.getElementById('hmDevLine');
        try {
            await navigator.clipboard.writeText(line.textContent);
            copy.textContent = 'คัดลอกแล้ว';
        } catch {
            const selection = window.getSelection();
            selection.selectAllChildren(line);
            copy.textContent = document.execCommand('copy') ? 'คัดลอกแล้ว' : 'เลือก ID เพื่อคัดลอก';
        }
    };
    document.addEventListener('keydown', e => {
        if (contact.open) return;
        if (e.key === 'Escape') {
            if (profile.open) { profile.open = false; profile.querySelector('summary').focus(); }
            close();
        }
        if (!shade.hidden && e.key==='Tab') {
            const first = rail.querySelector('a'), last = trigger;
            if (e.shiftKey && document.activeElement===first) {e.preventDefault(); last.focus();}
            if (!e.shiftKey && document.activeElement===last) {e.preventDefault(); first.focus();}
        }
    });
    wide.addEventListener('change',()=>display(wide.matches));
    window.addEventListener('hashchange',highlight);
    display(wide.matches);
})();

// Keep the current dashboard, scroll position and any unsaved inputs intact.
document.addEventListener('click', event => {
    const link = event.target.closest('a[href*="report_pdf.php?"]');
    if (!link || event.defaultPrevented || event.ctrlKey || event.metaKey || event.shiftKey ||
        event.altKey || link.origin !== location.origin || !window.HTMLDialogElement) return;
    const url = new URL(link.href);
    if (!['inventory','unit','borrows','valuation'].includes(url.searchParams.get('type'))) return;
    event.preventDefault();
    const dialog = document.createElement('dialog');
    dialog.setAttribute('aria-label','เลือกข้อมูลส่งออก PDF');
    dialog.style.cssText='width:min(960px,96vw);height:90vh;border:0;border-radius:18px;padding:0;background:#f2f7f6;box-shadow:0 20px 70px #102d3544';
    const close = document.createElement('button');
    close.type = 'button';
    close.textContent = 'ปิด ×';
    close.style.cssText='display:block;margin:6px 16px 0 auto;padding:5px 14px;border:0;border-radius:12px;background:#deece8;color:#174a43';
    close.onclick = () => dialog.close();
    const frame = document.createElement('iframe');
    frame.title = 'เลือกข้อมูลรายงาน';
    frame.src = url.href;
    frame.style.cssText = 'display:block;border:0;width:100%;height:calc(100% - 48px)';
    dialog.append(close,frame);
    dialog.addEventListener('close',()=>dialog.remove(),{once:true});
    document.body.append(dialog);
    dialog.showModal();
});
document.addEventListener('DOMContentLoaded', () => {
    const link = document.querySelector('.hm-links a[href*="/requisitions.php"]');
    if (!link) return;
    const endpoint = new URL(link.href);
    endpoint.searchParams.set('pending_count','1');
    const menus = [...document.querySelectorAll('.hm-links a, a.bottom-nav-item, .scan-dock a, a.list-group-item')]
        .filter(a => a.pathname === endpoint.pathname);
    let busy = false;
    async function refresh() {
        if (busy || document.hidden) return;
        busy = true;
        try {
            const response = await fetch(endpoint,{cache:'no-store',redirect:'error'});
            if (!response.ok) return;
            const {pending} = await response.json();
            if (!Number.isSafeInteger(pending) || pending < 0) return;
            for (const menu of menus) {
                const old = menu.querySelector('.hm-pending,.bottom-nav-badge,.badge');
                if (!pending) { old?.remove(); continue; }
                const badge = old || document.createElement('span');
                badge.className = 'hm-pending';
                badge.textContent = pending > 99 ? '99+' : String(pending);
                badge.title = 'รออนุมัติ '+pending+' ใบ';
                badge.setAttribute('aria-label',badge.title);
                if (!old) menu.append(badge);
            }
        } catch { /* Keep the last count when offline. */ }
        finally { busy = false; }
    }
    refresh();
    setInterval(refresh,30000);
    document.addEventListener('visibilitychange',refresh);
    window.addEventListener('pageshow',e=>{if(e.persisted) refresh();});
});
