(() => {
  const root=document.getElementById('cb-app'); if(!root)return;
  const csrf=root.dataset.csrf; let all=[],filter='all',month='all',page=1,sortDate=null,sortStatus=null; const size=10; const selected=new Set();
  const $=s=>document.querySelector(s), money=v=>'Rp. '+Math.round(Number(v)||0).toLocaleString('id-ID');
  const parse=s=>{const p=String(s||'').split('/');return p.length===3?new Date(+p[2],+p[1]-1,+p[0]):null};
  const total=t=>{const sub=(t.items||[]).reduce((n,i)=>n+(Number(i.price)||0),0);return sub-sub*(Number(t.discount)||0)/100};
  const overdue=t=>t.status!=='paid'&&parse(t.due_date)&&parse(t.due_date)<new Date(new Date().toDateString());
  function toast(type,title,msg){const n=document.createElement('div');n.className=`alert alert-${type==='error'?'danger':'success'} shadow`;n.innerHTML=`<strong>${title}</strong><div>${msg||''}</div>`;$('#toast-container').append(n);setTimeout(()=>n.remove(),3500)}
  async function api(action,body){const r=await fetch('/billing/api?action='+action,{method:body?'POST':'GET',headers:body?{'Content-Type':'application/json'}:{},body:body?JSON.stringify({...body,csrf_token:csrf}):null});const j=await r.json();if(!r.ok||!j.success)throw new Error(j.message||'Gagal');return j}
  function filtered(){
    const q=$('#search').value.trim().toLowerCase();let r=all.filter(t=>!q||[t.invoice_number,t.customer_name,t.customer_code].some(v=>String(v||'').toLowerCase().includes(q)));
    if(month!=='all')r=r.filter(t=>String(t.invoice_date).slice(3)===month);
    if(filter==='paid')r=r.filter(t=>t.status==='paid');else if(filter==='not_paid')r=r.filter(t=>t.status!=='paid');else if(filter==='overdue')r=r.filter(overdue);
    if(sortDate)r.sort((a,b)=>(parse(a.invoice_date)-parse(b.invoice_date))*(sortDate==='asc'?1:-1));
    if(sortStatus)r.sort((a,b)=>a.status.localeCompare(b.status)*(sortStatus==='asc'?1:-1));return r;
  }
  function actions(t,detail=false){
    let s=`<button class="btn btn-sm btn-outline-primary" data-detail="${t.invoice_number}">Detail</button>`;
    if(t.status==='not_paid')s+=Number(t.down_payment)>0?` <button class="btn btn-sm btn-warning" data-status="dp_paid" data-no="${t.invoice_number}">DP Paid</button>`:` <button class="btn btn-sm btn-success" data-status="paid" data-no="${t.invoice_number}">Paid</button>`;
    else if(t.status==='dp_paid')s+=` <button class="btn btn-sm btn-success" data-status="paid" data-no="${t.invoice_number}">Paid</button> <button class="btn btn-sm btn-outline-primary" data-export="dp" data-no="${t.invoice_number}" ${!detail&&t.dp_excel_exported?'disabled':''}>DP Excel</button>`;
    else if(Number(t.down_payment)>0)s+=` <button class="btn btn-sm btn-outline-primary" data-export="full" data-no="${t.invoice_number}" ${!detail&&t.full_excel_exported?'disabled':''}>Full Excel</button>`;
    else s+=` <button class="btn btn-sm btn-outline-primary" data-export="regular" data-no="${t.invoice_number}" ${!detail&&t.excel_exported?'disabled':''}>Excel</button>`;
    return s;
  }
  function render(){
    const f=filtered(), pages=Math.max(1,Math.ceil(f.length/size));page=Math.min(page,pages);const slice=f.slice((page-1)*size,page*size);
    $('#rows').innerHTML=slice.map((t,i)=>`<tr><td>${t.status==='not_paid'&&Number(t.down_payment)<=0?`<input type="checkbox" data-select="${t.invoice_number}" ${selected.has(t.invoice_number)?'checked':''}>`:''}</td><td>${(page-1)*size+i+1}</td><td><strong>${t.invoice_number}</strong></td><td>${t.invoice_date||'-'}</td><td>${t.due_date||'-'}</td><td>${t.customer_name}<div class="small text-secondary">${t.customer_code||''}</div></td><td class="text-end">${money(total(t))}</td><td>${t.discount||0}%</td><td>${t.down_payment||0}%</td><td><span class="badge ${t.status==='paid'?'bg-success':t.status==='dp_paid'?'bg-warning':'bg-danger'}">${t.status}</span></td><td>${overdue(t)?'<span class="text-danger">OVERDUE</span>':t.status==='paid'?'-':'NOT DUE'}</td><td>${t.paid_date||t.dp_paid_date||'-'}</td><td><div class="btn-list">${actions(t)}</div></td></tr>`).join('')||'<tr><td colspan="13" class="text-center py-5">No transactions found.</td></tr>';
    $('[data-stat=all]').textContent=f.length;$('[data-stat=paid]').textContent=f.filter(x=>x.status==='paid').length;$('[data-stat=not_paid]').textContent=f.filter(x=>x.status!=='paid').length;$('[data-stat=overdue]').textContent=f.filter(overdue).length;$('[data-stat=value]').textContent=money(f.reduce((n,x)=>n+total(x),0));
    $('#page-info').textContent=`Page ${page} / ${pages} · ${f.length} records`;$('#prev').disabled=page<=1;$('#next').disabled=page>=pages;$('#bulk-count').textContent=selected.size;$('#bulk').classList.toggle('d-none',!selected.size);
  }
  async function load(){try{all=(await api('transactions')).results;const months=[...new Set(all.map(t=>String(t.invoice_date).slice(3)).filter(Boolean))];$('#month').innerHTML='<option value="all">Semua Bulan</option>'+months.map(m=>`<option>${m}</option>`).join('');render()}catch(e){toast('error','Gagal',e.message)}}
  document.addEventListener('click',async e=>{
    const f=e.target.closest('[data-filter]');if(f&&f.dataset.filter!=='value'){filter=f.dataset.filter;page=1;render()}
    const d=e.target.closest('[data-detail]');if(d){const t=all.find(x=>x.invoice_number===d.dataset.detail);$('#detail-no').textContent=t.invoice_number;$('#detail-body').innerHTML=`<div class="row"><div class="col"><b>${t.customer_name}</b><div>${t.customer_code||''}</div><div>${t.invoice_date} · Due ${t.due_date||'-'}</div></div><div class="col">Discount ${t.discount}%<br>DP ${t.down_payment||0}%<br>Status ${t.status}</div></div><table class="table mt-3"><thead><tr><th>Description</th><th>Rotor</th><th>MSC</th><th>Rate</th><th>Qty</th><th>Price</th></tr></thead><tbody>${t.items.map(i=>`<tr><td>${i.desc_top||''}<small class="d-block">${i.desc_bottom||''}</small></td><td>${i.rotor_id||''}</td><td>${i.msc_id||''}</td><td>${i.rate}</td><td>${i.qty}</td><td>${money(i.price)}</td></tr>`).join('')}</tbody></table>`;$('#detail-actions').innerHTML=actions(t,true);$('#detail-modal').classList.add('visible')}
    const st=e.target.closest('[data-status]');if(st){try{await api('status',{invoice_numbers:[st.dataset.no],status:st.dataset.status});toast('success','Status diperbarui','');await load()}catch(x){toast('error','Gagal',x.message)}}
    const ex=e.target.closest('[data-export]');if(ex){try{const r=await fetch('/billing/api?action=export',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({csrf_token:csrf,invoice_number:ex.dataset.no,payment_type:ex.dataset.export,save_directory:localStorage.getItem('invoice_excel_directory')||''})});const j=await r.json();if(!r.ok||!j.success)throw new Error(j.message||'Export gagal');await api('mark_exported',{invoice_number:ex.dataset.no,payment_type:ex.dataset.export});toast('success','Excel berhasil dibuat',j.path||'');await load()}catch(x){toast('error','Gagal',x.message)}}
    if(e.target.closest('[data-close]'))e.target.closest('.modal').classList.remove('visible');
  });
  $('#search').oninput=()=>{page=1;render()};$('#month').onchange=e=>{month=e.target.value;page=1;render()};$('#reset').onclick=()=>{filter='all';month='all';$('#month').value='all';$('#search').value='';page=1;render()};$('#refresh').onclick=load;$('#prev').onclick=()=>{page--;render()};$('#next').onclick=()=>{page++;render()};$('#sort-date').onclick=()=>{sortDate=sortDate==='asc'?'desc':'asc';render()};$('#sort-status').onclick=()=>{sortStatus=sortStatus==='asc'?'desc':'asc';render()};
  $('#rows').onchange=e=>{if(e.target.dataset.select){e.target.checked?selected.add(e.target.dataset.select):selected.delete(e.target.dataset.select);render()}};$('#check-all').onchange=e=>{filtered().filter(t=>t.status==='not_paid'&&Number(t.down_payment)<=0).forEach(t=>e.target.checked?selected.add(t.invoice_number):selected.delete(t.invoice_number));render()};$('#bulk-clear').onclick=()=>{selected.clear();render()};$('#bulk-paid').onclick=async()=>{try{await api('status',{invoice_numbers:[...selected],status:'paid'});selected.clear();toast('success','Status diperbarui','');await load()}catch(e){toast('error','Gagal',e.message)}};
  load();
})();
