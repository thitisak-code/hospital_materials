(() => {
    const c=window.scanConfig, cart=new Map(), $=id=>document.getElementById(id);
    let pending=Promise.resolve(), busy=false, scanner, lastCode='', lastSeen=0;
    const notice=(text,error=false)=>{ $('notice').textContent=text; $('notice').className='alert '+(error?'alert-danger':'alert-info'); };
    function render(){
        $('cart').replaceChildren();
        for(const [id,m] of cart){
            const row=document.createElement('tr'), name=document.createElement('td'), qty=document.createElement('td'), stock=document.createElement('td'), action=document.createElement('td');
            name.textContent=`${m.material_name} (${m.unit_unit}) · ล็อต ${m.lot_no||'-'} · ${m.exp_date||'ไม่ระบุวันหมดอายุ'}`;
            const input=document.createElement('input'); input.type='number'; input.min='1'; input.max=m.stock; input.step='1'; input.value=m.qty; input.className='form-control'; input.setAttribute('aria-label','จำนวน '+m.material_name); input.disabled=busy;
            input.onchange=()=>{const n=Number(input.value); if(!Number.isInteger(n)||n<1||n>m.stock){notice('จำนวนไม่ถูกต้องหรือเกินคงเหลือ',true);input.value=m.qty;return;}m.qty=n;};qty.append(input);
            stock.textContent=m.stock+' '+m.unit_unit;
            const del=document.createElement('button');del.type='button';del.textContent='ลบ';del.className='btn btn-sm btn-outline-danger';del.disabled=busy;del.onclick=()=>{cart.delete(id);render();};action.append(del);row.append(name,qty,stock,action);$('cart').append(row);
        }
        $('count').textContent=cart.size;$('confirm').disabled=busy||cart.size===0;
    }
    function extract(raw){try{const url=new URL(raw);return url.searchParams.get('code')||raw;}catch{return raw.trim();}}
    function scan(raw){
        if(busy)return;
        pending=pending.then(async()=>{
            const code=extract(raw);if(!code)return;
            try{
                const res=await fetch(`scan.php?ajax=get_material&unit_id=${c.unit}&code=${encodeURIComponent(code)}`), data=await res.json();
                if(!data.success)throw Error(data.message);
                const m=data.material,id=String(m.material_id),old=cart.get(id),qty=(old?.qty||0)+1;
                if(qty>data.my_stock)throw Error('คงเหลือไม่เพียงพอ: '+m.material_name);
                const today=new Intl.DateTimeFormat('en-CA',{timeZone:'Asia/Bangkok',year:'numeric',month:'2-digit',day:'2-digit'}).format(new Date());
                if(m.exp_date&&m.exp_date!=='0000-00-00'&&m.exp_date<today)throw Error('วัสดุหมดอายุ: '+m.material_name);
                cart.set(id,{...m,qty,stock:data.my_stock});render();notice(`เพิ่ม ${m.material_name} · ${qty} ${m.unit_unit}`);
            }catch(e){notice(e.message,true);}
        });
    }
    $('scanForm').onsubmit=e=>{e.preventDefault();scan($('code').value);$('code').value='';$('code').focus();};
    $('camera').onclick=async()=>{try{if(!window.Html5Qrcode)throw Error('โหลดกล้องไม่ได้ ใช้เครื่องสแกนหรือกรอกรหัสได้');scanner??=new Html5Qrcode('reader');if(scanner.isScanning)return;await scanner.start({facingMode:'environment'},{fps:10,qrbox:240},raw=>{const now=Date.now();const repeat=raw===lastCode&&now-lastSeen<1200;lastCode=raw;lastSeen=now;if(!repeat)scan(raw);},()=>{});}catch(e){notice('เปิดกล้องไม่ได้: '+e.message,true);}};
    $('stopCamera').onclick=async()=>{if(scanner?.isScanning)await scanner.stop();};
    $('confirmForm').onsubmit=async e=>{
        e.preventDefault();if(busy)return;busy=true;render();await pending;
        if(!cart.size){busy=false;render();return;}
        if(!window.confirm('ยืนยันเบิกใช้ '+cart.size+' รายการ และตัดสต็อกหน่วยนี้?')){busy=false;render();return;}
        const body=new URLSearchParams({action:'confirm',csrf:c.csrf,unit_id:c.unit,request_key:c.key,used_by:$('usedBy').value,tags:$('tags').value,purpose:$('purpose').value,items:JSON.stringify(Object.fromEntries([...cart].map(([id,m])=>[id,m.qty])))});
        try{const data=await (await fetch('usage_action.php',{method:'POST',body})).json();if(!data.success)throw Error(data.message);cart.clear();notice('บันทึกสำเร็จ เลขใบ '+data.usage_no);c.key=Array.from(crypto.getRandomValues(new Uint8Array(24)),b=>b.toString(16).padStart(2,'0')).join('');}
        catch(e){notice(e.message+' — ตะกร้ายังคงอยู่ สามารถลองยืนยันใหม่ได้',true);}finally{busy=false;render();$('code').focus();}
    };
    const initial=new URL(location.href).searchParams.get('code');if(initial)scan(initial);
})();
