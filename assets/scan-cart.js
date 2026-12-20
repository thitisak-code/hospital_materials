(() => {
    const c = window.scanConfig;
    const $ = id => document.getElementById(id);
    const cart = new Map();
    const dialog = $('quantityDialog'), amount = $('amount');
    const register = $('multiUseModal');
    const storageKey = ['scan',new URL('scan.php',location.href).pathname,c.scope,c.user,c.unit].join(':');
    let toastTimer;
    let selected = null, loading = false, saving = false, scanner, lastCode = '', lastSeen = 0;
    function notice(text,error=false) {
        if (register && !register.classList.contains('show')) {
            const toast = $('useFeedback');
            toast.hidden = false;
            toast.classList.toggle('error',error);
            toast.textContent = text;
            clearTimeout(toastTimer);
            toastTimer = setTimeout(()=>toast.hidden=true,error?3500:1700);
            return;
        }
        $('notice').hidden = false;
        $('notice').textContent = text;
        $('notice').className = 'alert py-2 '+(error?'alert-danger':'alert-info');
        if (!register && $('cameraFeedback')) {
            $('cameraFeedback').textContent = text;
            $('cameraFeedback').classList.toggle('text-danger',error);
        }
    }
    // Only the draft materials are stored. Staff and patient fields stay in the form.
    function saveCart() {
        try {
            if (cart.size) sessionStorage.setItem(storageKey,JSON.stringify({key:c.key,rows:[...cart]}));
            else sessionStorage.removeItem(storageKey);
        } catch { /* Storage is optional on shared devices. */ }
    }
    function controls() {
        $('confirm').disabled = saving || loading || dialog?.open || !cart.size;
        if (register) return;
        $('code').disabled = saving || loading;
        $('scanForm').querySelector('button').disabled = saving || loading;
    }
    function render() {
        $('cart').replaceChildren();
        for (const [id,m] of cart) {
            const row = $('cart').insertRow();
            const name = row.insertCell(), qty = row.insertCell(), stock = row.insertCell(), action = row.insertCell();
            name.textContent = m.material_name;
            const info = document.createElement('small');
            info.textContent = m.material_code+' · ล็อต '+(m.lot_no||'–')+' · '+(m.exp_date||'ไม่ระบุวันหมดอายุ');
            name.append(info);
            const input = document.createElement('input');
            Object.assign(input,{type:'number',inputMode:'numeric',min:1,max:m.stock,step:1,value:m.qty,className:'form-control',disabled:saving||loading});
            input.setAttribute('aria-label','จำนวน '+m.material_name);
            input.required = true;
            input.oninput = () => {
                if (!input.validity.valid) return;
                m.qty = Number(input.value);
                saveCart();
                updateBadges();
            };
            qty.append(input);
            stock.textContent = m.stock+' '+m.unit_unit;
            const del = document.createElement('button');
            Object.assign(del,{type:'button',textContent:'ลบ',className:'btn btn-sm btn-outline-danger',disabled:saving||loading});
            del.onclick = () => {cart.delete(id); saveCart(); render(); notice('นำ '+m.material_name+' ออกจากตะกร้าแล้ว');};
            action.append(del);
        }
        $('count').textContent = cart.size;
        if ($('scanBadge')) {
            $('scanBadge').hidden = !cart.size;
            $('scanBadge').textContent = cart.size;
        }
        $('emptyCart').hidden = cart.size>0;
        $('cartTable').hidden = !cart.size;
        updateBadges();
        controls();
    }
    function updateBadges() {
        if (!register) return;
        for (const id of ['multiUseCountBadge','floatingUseCount','mobileBottomUseBadge']) {
            $(id).textContent = cart.size;
        }
        $('floatingUseBtn').style.display = cart.size?'block':'none';
        $('mobileBottomUseBadge').classList.toggle('d-none',!cart.size);
        document.dispatchEvent(new CustomEvent('usage-cart-change',{detail:cart}));
    }
    function setupRegister() {
        register.addEventListener('show.bs.modal',()=>{
            $('useFeedback').hidden = true;
            $('notice').hidden = true;
            render();
        });
        register.addEventListener('hide.bs.modal',e=>{ if (saving) e.preventDefault(); });
        window.addUnitMaterial = data => {
            if (saving) return;
            const old = cart.get(data.id);
            const stock = Math.min(Number(data.qty),1000000);
            const qty = (old?.qty || 0)+1;
            if (qty>stock) return notice('จำนวนเกินยอดคงเหลือ',true);
            if (!old && cart.size>=200) return notice('เพิ่มได้สูงสุด 200 รายการต่อใบ',true);
            if (data.expiry && data.expiry!=='0000-00-00' && data.expiry<c.today)
                return notice('พัสดุหมดอายุ · '+data.name,true);
            if (old && ((old.lot_no||'')!==data.lot || (old.exp_date||'')!==data.expiry))
                return notice('ข้อมูลล็อตเปลี่ยน กรุณาลบรายการเดิมแล้วเลือกใหม่',true);
            cart.set(data.id,{id:data.id,material_code:data.code,material_name:data.name,unit_unit:data.unit,
                lot_no:data.lot||null,exp_date:data.expiry||null,stock,qty});
            saveCart();
            updateBadges();
            notice('เพิ่มลงตะกร้าแล้ว · '+data.name+' รวม '+qty+' '+data.unit);
        };
        try {
            const success = sessionStorage.getItem(storageKey+':success');
            if (success) {
                sessionStorage.removeItem(storageKey+':success');
                notice(success);
            }
        } catch {}
    }
    function focusScanner() {
        if (dialog && matchMedia('(pointer:fine)').matches && !dialog.open) $('code').focus({preventScroll:true});
    }
    function extract(raw) {
        try { return (new URL(raw,location.origin).searchParams.get('code') || raw).trim(); }
        catch { return raw.trim(); }
    }
    function updateAmount() {
        if (!selected) return;
        const n = amount.valueAsNumber;
        const valid = Number.isInteger(n) && n>=1 && n<=Number(amount.max);
        $('accept').disabled = !valid;
        $('minus').disabled = n<=1;
        $('plus').disabled = n>=Number(amount.max);
        $('afterAdd').classList.toggle('text-danger',!valid);
        $('afterAdd').textContent = valid
            ? 'รวมในตะกร้า '+(selected.previous+n)+' '+selected.unit_unit
            : 'กรุณาระบุจำนวนเต็มตั้งแต่ 1 ถึง '+amount.max;
    }
    function setupScanner() {
        amount.oninput = updateAmount;
        for (const [id,step] of [['minus',-1],['plus',1]]) {
            $(id).onclick = () => {
                amount.value = Math.min(Number(amount.max),Math.max(1,(amount.valueAsNumber||0)+step));
                updateAmount();
            };
        }
        function finishQuantity() {
            selected = null;
            dialog.close();
            lastSeen = Date.now();
            controls();
            focusScanner();
        }
        $('discard').onclick = () => {
            finishQuantity();
            notice('ยกเลิกการเพิ่มรายการแล้ว');
        };
        dialog.oncancel = event => {
            event.preventDefault();
            $('discard').click();
        };
        $('quantityForm').onsubmit = event => {
            event.preventDefault();
            const n = amount.valueAsNumber;
            if (!selected || !dialog.open || !Number.isInteger(n) || n<1 || n+selected.previous>selected.stock) return;
            const {previous,...m} = selected;
            m.qty = previous+n;
            cart.set(m.id,m);
            saveCart();
            finishQuantity();
            render();
            notice('เพิ่ม '+m.material_name+' จำนวน '+n+' '+m.unit_unit+' · รวมในตะกร้า '+m.qty+' '+m.unit_unit);
        };
        async function scan(raw) {
            if (saving || loading || dialog.open || selected) return;
            const code = extract(raw);
            if (!code) return;
            loading = true;
            render();
            notice('กำลังตรวจสอบพัสดุ…');
            try {
                const params = new URLSearchParams({ajax:'get_material',unit_id:c.unit,code});
                const response = await fetch('scan.php?'+params);
                if (response.redirected) throw Error('กรุณาเข้าสู่ระบบอีกครั้ง');
                if (!response.ok) throw Error('อ่านรหัสแล้ว แต่ค้นหาพัสดุไม่ได้ (HTTP '+response.status+')');
                const data = await response.json().catch(()=>{throw Error('อ่านรหัสแล้ว แต่ข้อมูลตอบกลับจากเซิร์ฟเวอร์ไม่ถูกต้อง');});
                if (!data.success) throw Error(data.message);
                const m = data.material;
                const id = String(m.material_id), old = cart.get(id);
                const previous = old?.qty || 0;
                const stock = Math.min(Number(data.my_stock),1000000);
                if (old && ((old.lot_no||'')!==(m.lot_no||'') || (old.exp_date||'')!==(m.exp_date||'')))
                    throw Error('ข้อมูลล็อตเปลี่ยน กรุณาลบรายการเดิมแล้วสแกนใหม่');
                if (m.exp_date && m.exp_date!=='0000-00-00' && m.exp_date<data.today)
                    throw Error('วัสดุหมดอายุ · '+m.material_name);
                if (stock<=previous) throw Error(m.material_name+' · คงเหลือ '+stock+' ในตะกร้า '+previous+' ไม่สามารถเพิ่มได้');
                if (!old && cart.size>=200) throw Error('เพิ่มได้สูงสุด 200 รายการต่อใบ');
                selected = {id,previous,stock,material_code:m.material_code,material_name:m.material_name,
                    unit_unit:m.unit_unit,lot_no:m.lot_no,exp_date:m.exp_date};
                $('scanMaterial').textContent = m.material_name;
                $('scanLot').textContent = m.material_code+' · ล็อต '+(m.lot_no||'–')+' · หมดอายุ '+(m.exp_date||'–');
                $('available').textContent = 'คงเหลือ '+stock+' '+m.unit_unit+' · ในตะกร้า '+previous+' '+m.unit_unit;
                amount.max = stock-previous;
                amount.value = 1;
                updateAmount();
                notice('รอระบุจำนวน');
                dialog.showModal();
                amount.focus();
                amount.select();
            } catch (err) {
                selected = null;
                notice(err.message,true);
            } finally {
                loading = false;
                render();
                focusScanner();
            }
        }
        $('scanForm').onsubmit = event => {
            event.preventDefault();
            const raw = $('code').value;
            $('code').value = '';
            scan(raw);
        };
        let library;
        function loadReader() {
            if (window.Html5Qrcode) return Promise.resolve();
            const load = src => new Promise((resolve,reject)=>{
                const script = document.createElement('script');
                const timer = setTimeout(()=>{script.remove();reject();},7000);
                script.onload = script.onerror = () => {
                    clearTimeout(timer);
                    if (window.Html5Qrcode) resolve(); else reject();
                };
                script.src = src;
                document.head.append(script);
            });
            return library ??= load('https://cdn.jsdelivr.net/npm/html5-qrcode@2.3.8/html5-qrcode.min.js')
                .catch(()=>load('https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js'))
                .catch(()=>{library=null; throw Error('โหลดตัวอ่าน QR ไม่สำเร็จ กรุณาตรวจอินเทอร์เน็ต');});
        }
        let photoReader, readingPhoto=false;
        $('choosePhoto').onclick = () => $('scanPhoto').click();
        $('scanPhoto').onchange = async event => {
            const file = event.target.files[0];
            if (!file) return;
            event.target.value='';
            readingPhoto=true;
            $('choosePhoto').disabled=true;
            notice('กำลังอ่าน QR จากรูป…');
            try {
                await loadReader();
                photoReader ??= new Html5Qrcode('photoReader');
                await scan(await photoReader.scanFile(file,false));
            } catch (err) {
                notice(window.Html5Qrcode?'อ่านรหัสจากรูปไม่ได้ ลองใช้รูปชัด ๆ ที่เห็นขอบ QR ครบ':err.message,true);
            } finally {
                readingPhoto=false;
                $('choosePhoto').disabled=false;
            }
        };
        $('camera').onclick = async () => {
            $('camera').disabled = true;
            $('cameraState').textContent = 'กำลังเปิดกล้อง…';
            try {
                await loadReader();
                scanner ??= new Html5Qrcode('reader');
                await scanner.start({facingMode:'environment'}, {fps:12,disableFlip:false}, raw => {
                    const now = Date.now();
                    if (readingPhoto || saving || loading || selected || dialog.open) {
                        if (raw===lastCode) lastSeen=now;
                        return;
                    }
                    const repeated = raw===lastCode && now-lastSeen<1200;
                    lastCode=raw;
                    lastSeen=now;
                    if (!repeated) scan(raw);
                },()=>{});
                $('camera').hidden = true;
                const video = $('reader').querySelector('video');
                if (video) {
                    const fit = () => {
                        if (!video.videoHeight) return;
                        const ratio=video.videoWidth/video.videoHeight;
                        $('viewfinder').style.setProperty('--camera-ratio',String(ratio));
                    };
                    video.addEventListener('resize',fit);
                    fit();
                    const track=video.srcObject?.getVideoTracks()[0];
                    if (track?.getCapabilities?.()?.focusMode?.includes('continuous'))
                        track.applyConstraints({advanced:[{focusMode:'continuous'}]}).catch(()=>{});
                }
                $('viewfinder').classList.add('live');
                $('cameraState').textContent = 'วางรหัสในกรอบ';
                $('stopCamera').hidden = false;
            } catch (err) {
                $('cameraState').textContent = !window.isSecureContext ? 'กรุณาเปิดผ่าน HTTPS'
                    : !window.Html5Qrcode ? err.message
                    : err?.name==='NotReadableError' ? 'กล้องกำลังถูกใช้งาน'
                    : 'ตรวจสิทธิ์กล้องแล้วลองอีกครั้ง';
            }
            finally { $('camera').disabled = false; }
        };
        $('stopCamera').onclick = async () => {
            if ($('stopCamera').disabled) return;
            $('stopCamera').disabled = true;
            try {
                if (scanner?.isScanning) await scanner.stop();
            } catch { notice('ปิดกล้องไม่ได้ กรุณาลองอีกครั้ง',true); return; }
            finally { $('stopCamera').disabled = false; }
            $('viewfinder').classList.remove('live');
            $('cameraState').textContent = 'กล้องปิดอยู่';
            lastCode='';
            $('camera').hidden = false;
            $('stopCamera').hidden = true;
        };
        $('scanMenu').onclick = () => document.querySelector('.hm-menu').click();
        $('jumpScan').onclick = () => {
            $('viewfinder').scrollIntoView({block:'center'});
            if (!$('camera').hidden) $('camera').click();
        };
        window.addEventListener('pagehide', () => $('stopCamera').click());
        const url = new URL(location.href);
        const initial = url.searchParams.get('code');
        if (initial) {
            url.searchParams.delete('code');
            history.replaceState(null,'',url);
            scan(initial);
        } else focusScanner();
        $('camera').click();
    }
    $('confirmForm').onsubmit = async event => {
        event.preventDefault();
        if (saving || loading || dialog?.open || !cart.size) return;
        if (!register && !window.confirm('ยืนยันเบิกใช้ '+cart.size+' รายการ และตัดสต็อกหน่วยนี้?')) return;
        saving = true;
        render();
        const body = new URLSearchParams({action:'confirm',csrf:c.csrf,unit_id:c.unit,request_key:c.key,
            used_by:$('usedBy').value,tags:$('tags').value,purpose:$('purpose').value,
            items:JSON.stringify(Object.fromEntries([...cart].map(([id,m])=>[id,m.qty])))});
        try {
            const data = await (await fetch('usage_action.php',{method:'POST',body})).json();
            if (!data.success) throw Error(data.message);
            cart.clear();
            saveCart();
            $('confirmForm').reset();
            notice('บันทึกสำเร็จ เลขใบ '+data.usage_no);
            if (register) {
                try { sessionStorage.setItem(storageKey+':success','บันทึกสำเร็จ เลขใบ '+data.usage_no); } catch {}
                location.reload();
            }
            c.key = Array.from(crypto.getRandomValues(new Uint8Array(24)),b=>b.toString(16).padStart(2,'0')).join('');
        } catch (err) {
            notice(err.message+' · ตะกร้ายังคงอยู่ กรุณาตรวจสอบก่อนยืนยันใหม่',true);
        } finally {
            saving = false;
            render();
            $('notice').scrollIntoView({block:'center'});
            focusScanner();
        }
    };
    try {
        const saved = JSON.parse(sessionStorage.getItem(storageKey));
        if (saved?.rows?.length && /^[a-f0-9]{48}$/.test(saved.key)) {
            c.key = saved.key;
            for (const [id,m] of saved.rows) cart.set(id,m);
            notice('เปิดตะกร้าที่ยังไม่ได้ยืนยันแล้ว');
        }
    } catch { cart.clear(); }
    render();
    if (register) setupRegister();
    else setupScanner();
    window.addEventListener('pageshow',event=>{ if (event.persisted) location.reload(); });
})();
