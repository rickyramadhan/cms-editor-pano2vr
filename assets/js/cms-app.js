// Logika CMS bersama: file statis dapat dipakai ulang dari cache saat pindah halaman.
const cmsPageData = JSON.parse(document.getElementById('cmsPageData').textContent);
const cmsNavigation=document.getElementById('cmsNavigation'),cmsNavigationScrim=document.getElementById('cmsNavigationScrim'),cmsNavigationToggle=document.getElementById('openCmsNavigation');
const setCmsNavigation=open=>{if(!cmsNavigation)return;cmsNavigation.classList.toggle('open',open);cmsNavigationScrim?.classList.toggle('open',open);if(cmsNavigationScrim)cmsNavigationScrim.hidden=!open;cmsNavigationToggle?.setAttribute('aria-expanded',open?'true':'false');document.body.classList.toggle('modal-open',open&&matchMedia('(max-width:1024px)').matches);};
cmsNavigationToggle?.addEventListener('click',()=>setCmsNavigation(true));document.getElementById('closeCmsNavigation')?.addEventListener('click',()=>setCmsNavigation(false));cmsNavigationScrim?.addEventListener('click',()=>setCmsNavigation(false));
const escapeHtml = value => String(value).replace(/[&<>'"]/g, character => ({'&':'&amp;','<':'&lt;','>':'&gt;',"'":'&#039;','"':'&quot;'}[character]));
const translationCenter = document.getElementById('translationCenter');
if (translationCenter) {
    const list=document.getElementById('translationCenterList'), search=document.getElementById('translationSearch'), locationFilter=document.getElementById('translationLocation'), sourceFilter=document.getElementById('translationSource'), missingOnly=document.getElementById('translationMissingOnly'), selectAll=document.getElementById('translationSelectAll'), progress=document.getElementById('translationProgress');
    let language=document.querySelector('[data-language].active').dataset.language,page=1,pages=1,requestId=0,timer;
    const loadTranslations=async()=>{const current=++requestId;list.innerHTML='<div class="translation-center-loading">Memindai data terjemahan…</div>';const params=new URLSearchParams({language,source:sourceFilter.value,location:locationFilter.value,search:search.value.trim(),missing:missingOnly.checked?'1':'0',page:String(page)});try{const response=await fetch('translation-center.php?'+params);const result=await response.json();if(current!==requestId)return;if(!response.ok||!result.success)throw new Error(result.message||'Data gagal dimuat.');pages=result.pages;document.getElementById('translationCompletion').textContent=(result.stats.total?Math.round(result.stats.completed/result.stats.total*100):100)+'%';document.getElementById('translationCount').textContent=result.stats.completed+' / '+result.stats.total+' field terisi';document.getElementById('translationVisibleCount').textContent=result.stats.filtered+' hasil';document.getElementById('translationSourceCounts').innerHTML='<span>CMS <b>'+result.stats.sourceCounts.database+'</b></span><span>pano.xml <b>'+result.stats.sourceCounts.pano+'</b></span><span>skin.js <b>'+result.stats.sourceCounts.skin+'</b></span><span>Smart Kit <b>'+(result.stats.sourceCounts.smartkit||0)+'</b></span>';document.getElementById('translationPage').textContent='Halaman '+page+' / '+pages;document.getElementById('translationPrevious').disabled=page<=1;document.getElementById('translationNext').disabled=page>=pages;selectAll.checked=false;list.innerHTML=result.rows.length?result.rows.map((row,index)=>'<article class="translation-center-row '+(!row.value.trim()?'missing':'')+'" data-index="'+index+'"><input type="checkbox" data-select-translation><div class="translation-row-meta"><span class="translation-source-badge '+row.sourceType+'">'+escapeHtml(row.label)+'</span><strong>'+escapeHtml(row.locationLabel)+'</strong><small>'+escapeHtml(row.location)+'</small></div><label><span>Sumber (Indonesia)</span><textarea readonly rows="2">'+escapeHtml(row.source)+'</textarea></label><label><span>Terjemahan</span><textarea rows="2" data-translation-value></textarea></label></article>').join(''):'<div class="translation-center-loading">Tidak ada data yang cocok.</div>';result.rows.forEach((row,index)=>{const card=list.querySelector('[data-index="'+index+'"]');card.dataset.row=JSON.stringify({sourceType:row.sourceType,location:row.location,key:row.key});card.querySelector('[data-translation-value]').value=row.value;});}catch(error){list.innerHTML='<div class="translation-center-loading error">'+escapeHtml(error.message)+'</div>';}};
    const reload=()=>{page=1;loadTranslations();}; search.addEventListener('input',()=>{clearTimeout(timer);timer=setTimeout(reload,250);});[locationFilter,sourceFilter,missingOnly].forEach(control=>control.addEventListener('change',reload));document.querySelectorAll('[data-language]').forEach(button=>button.addEventListener('click',()=>{document.querySelectorAll('[data-language]').forEach(item=>item.classList.remove('active'));button.classList.add('active');language=button.dataset.language;reload();}));
    selectAll.addEventListener('change',()=>list.querySelectorAll('[data-select-translation]').forEach(input=>{input.checked=selectAll.checked;}));document.getElementById('translationPrevious').addEventListener('click',()=>{if(page>1){page--;loadTranslations();}});document.getElementById('translationNext').addEventListener('click',()=>{if(page<pages){page++;loadTranslations();}});
    document.getElementById('saveTranslations').addEventListener('click',async function(){const selected=Array.from(list.querySelectorAll('[data-select-translation]:checked')).map(input=>input.closest('.translation-center-row'));if(!selected.length){progress.textContent='Pilih minimal satu field untuk disimpan.';return;}const changes=selected.map(row=>({...JSON.parse(row.dataset.row),value:row.querySelector('[data-translation-value]').value}));this.disabled=true;progress.textContent='Menyimpan '+changes.length+' perubahan dan membuat backup…';try{const response=await fetch('translation-center.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({csrf:cmsPageData.csrf,language,changes})});const result=await response.json();if(!response.ok||!result.success)throw new Error(result.message||'Gagal menyimpan.');progress.textContent=result.message;await loadTranslations();}catch(error){progress.textContent='Gagal: '+error.message;}finally{this.disabled=false;}});loadTranslations();
    // Terjemahan mesin untuk field KOSONG yang sedang tampil (Google, cadangan MyMemory: cmsTranslateRemote). Hasil dicentang tetapi BELUM disimpan,
    // supaya diperiksa dulu (nama tempat kadang ikut diterjemahkan). Placeholder {x} wajib tetap ada; bila hilang, field dibiarkan kosong.
    const tcTargets=cmsPageData.translationTargets;
    document.getElementById('autoTranslateVisible').addEventListener('click',async function(){
        const target=tcTargets[language]||'';if(language==='id'||!target){progress.textContent='Pilih bahasa tujuan selain Indonesia dulu.';return;}
        const rows=Array.from(list.querySelectorAll('.translation-center-row')).filter(row=>!row.querySelector('[data-translation-value]').value.trim()&&row.querySelector('textarea[readonly]').value.trim());
        if(!rows.length){progress.textContent='Tidak ada field kosong di halaman ini.';return;}
        const holders=(text)=>(String(text).match(/\{[a-z]\w*\}/gi)||[]).sort().join('|');
        this.disabled=true;let done=0,failed=0,why='';const queue=rows.slice(),total=rows.length;
        const work=async()=>{while(queue.length){const row=queue.shift(),field=row.querySelector('[data-translation-value]'),source=row.querySelector('textarea[readonly]').value;
            try{const out=String(await cmsTranslateKeepingLinks(source,text=>cmsTranslateRemote(text,target))).trim();if(!out)throw new Error('hasil kosong');if(holders(out)!==holders(source))throw new Error('placeholder {x} hilang');
                if(!field.value.trim()){field.value=out;row.querySelector('[data-select-translation]').checked=true;row.classList.remove('missing');}done++;}
            catch(error){failed++;why=error.message;}
            progress.textContent='Menerjemahkan '+(done+failed)+' / '+total+'…';}};
        try{await Promise.all([work(),work(),work()]);}finally{this.disabled=false;}
        progress.textContent=done+' field terisi otomatis dan dicentang. Periksa, lalu klik Simpan Terpilih.'+(failed?' '+failed+' gagal ('+why+').':'');
    });
}
const globalBaseUrl = document.getElementById('globalBaseUrl');
if (globalBaseUrl) {
    const categoryFields = document.getElementById('projectCategoryFields');
    const refreshCategoryHint = () => { const hint=document.getElementById('categoryEmptyHint');if(hint)hint.hidden=categoryFields.children.length>0; };
    document.getElementById('addProjectCategory')?.addEventListener('click',()=>{const label=document.createElement('label');label.innerHTML='<input name="categories[]" placeholder="Nama kategori" required><button type="button" data-remove-category>×</button>';categoryFields.appendChild(label);label.querySelector('input').focus();refreshCategoryHint();});
    categoryFields?.addEventListener('click',event=>{if(event.target.closest('[data-remove-category]')){event.target.closest('label').remove();refreshCategoryHint();}});
    const configLinkGrid = document.getElementById('configLinkGrid');
    const endpointModal = document.getElementById('endpointCreatorModal');
    const endpointPreviewModal = document.getElementById('endpointPreviewModal');
    const endpointPreviewFrame = document.getElementById('endpointPreviewFrame');
    let editingConfigCard = null;
    const buildConfigUrl = card => {
        const base = globalBaseUrl.value.trim().replace(/\/$/, '');
        const page = card.querySelector('[data-config-page]').value.trim();
        const param = card.querySelector('[data-config-param]').value.trim();
        return base + '/' + page + '.php?' + param + '={id_lokasi}';
    };
    const refreshConfigUrls = () => configLinkGrid.querySelectorAll('[data-config-link]').forEach(card => {
        const url = buildConfigUrl(card); card.querySelector('[data-config-preview]').textContent = url; card.querySelector('[data-open-config-url]').href = url.replace('{id_lokasi}', 'monumen-nasional');
    });
    globalBaseUrl.addEventListener('input', refreshConfigUrls); refreshConfigUrls();
    configLinkGrid.addEventListener('input', event => { if (event.target.matches('[data-config-page],[data-config-param]')) refreshConfigUrls(); });
    configLinkGrid.addEventListener('click', async event => {
        const copyButton = event.target.closest('[data-copy-config-url]');
        if (copyButton) { const url=buildConfigUrl(copyButton.closest('[data-config-link]')); try { await navigator.clipboard.writeText(url);copyButton.textContent='Tersalin ✓'; } catch(error){copyButton.textContent='Gagal';} setTimeout(()=>copyButton.textContent='Salin',1400);return; }
        const previewButton = event.target.closest('[data-preview-config-url]');
        if (previewButton) { const card=previewButton.closest('[data-config-link]'),url=buildConfigUrl(card).replace('{id_lokasi}','monumen-nasional');document.getElementById('endpointPreviewTitle').textContent='Preview '+card.querySelector('header strong').textContent;document.getElementById('endpointPreviewUrl').textContent=url;endpointPreviewFrame.src=url;endpointPreviewModal.classList.add('open');endpointPreviewModal.setAttribute('aria-hidden','false');document.body.classList.add('modal-open');return; }
        const editButton = event.target.closest('[data-edit-config-link]');
        if (editButton) {
            editingConfigCard=editButton.closest('[data-config-link]');
            document.getElementById('newEndpointLabel').value=editingConfigCard.querySelector('input[name$="[label]"]').value;
            document.getElementById('newEndpointName').value=editingConfigCard.dataset.configName;
            document.getElementById('newEndpointPage').value=editingConfigCard.querySelector('[data-config-page]').value;
            document.getElementById('newEndpointParam').value=editingConfigCard.querySelector('[data-config-param]').value;
            document.getElementById('endpointCreatorTitle').textContent='Edit Endpoint';document.getElementById('createEndpoint').textContent='Simpan perubahan';
            endpointModal.classList.add('open');endpointModal.setAttribute('aria-hidden','false');document.body.classList.add('modal-open');setTimeout(()=>document.getElementById('newEndpointLabel').focus(),50);return;
        }
        const deleteButton = event.target.closest('[data-delete-config-link]');
        if (deleteButton && await cuteConfirm({icon:'🧹',title:'Hapus endpoint ini?',message:'Endpoint akan dihapus dari konfigurasi setelah perubahan disimpan.',action:'Ya, hapus endpoint'})) { deleteButton.closest('[data-config-link]').remove(); document.getElementById('configEndpointCount').textContent=configLinkGrid.children.length+' endpoint'; }
    });
    document.getElementById('testGlobalBaseUrl').addEventListener('click', () => { const url=globalBaseUrl.value.trim(); if(url) window.open(url,'_blank','noopener'); });
    const closeEndpointPreview = () => { endpointPreviewModal.classList.remove('open');endpointPreviewModal.setAttribute('aria-hidden','true');endpointPreviewFrame.src='about:blank';document.body.classList.remove('modal-open'); };
    document.querySelectorAll('[data-close-endpoint-preview]').forEach(button=>button.addEventListener('click',closeEndpointPreview));
    const closeEndpointCreator = () => { endpointModal.classList.remove('open');endpointModal.setAttribute('aria-hidden','true');document.body.classList.remove('modal-open');document.getElementById('endpointCreatorError').hidden=true;editingConfigCard=null;document.getElementById('endpointCreatorTitle').textContent='Tambah Endpoint';document.getElementById('createEndpoint').textContent='Tambah endpoint'; };
    document.getElementById('openEndpointCreator').addEventListener('click',()=>{editingConfigCard=null;['newEndpointLabel','newEndpointName','newEndpointPage','newEndpointParam'].forEach(id=>document.getElementById(id).value='');document.getElementById('endpointCreatorTitle').textContent='Tambah Endpoint';document.getElementById('createEndpoint').textContent='Tambah endpoint';endpointModal.classList.add('open');endpointModal.setAttribute('aria-hidden','false');document.body.classList.add('modal-open');setTimeout(()=>document.getElementById('newEndpointLabel').focus(),50);});
    document.querySelectorAll('[data-close-endpoint-creator]').forEach(button=>button.addEventListener('click',closeEndpointCreator));
    document.getElementById('createEndpoint').addEventListener('click',()=>{
        const label=document.getElementById('newEndpointLabel').value.trim(), name=document.getElementById('newEndpointName').value.trim().toLowerCase().replace(/[^a-z0-9_-]/g,''), page=document.getElementById('newEndpointPage').value.trim().toLowerCase().replace(/[^a-z0-9_-]/g,''), param=document.getElementById('newEndpointParam').value.trim().toLowerCase().replace(/[^a-z0-9_-]/g,''), error=document.getElementById('endpointCreatorError');
        if(!label||!name||!page||!param){error.textContent='Semua field selain ikon wajib diisi.';error.hidden=false;return;}
        const duplicate=configLinkGrid.querySelector('[name="links['+CSS.escape(name)+'][page]"]');if(duplicate&&duplicate.closest('[data-config-link]')!==editingConfigCard){error.textContent='Nama variabel sudah digunakan.';error.hidden=false;return;}
        if(editingConfigCard){
            editingConfigCard.dataset.configName=name;editingConfigCard.querySelector('header strong').textContent=label;editingConfigCard.querySelector('header code').textContent=name;
            editingConfigCard.querySelector('input[name$="[label]"]').name='links['+name+'][label]';editingConfigCard.querySelector('input[name$="[label]"]').value=label;
            editingConfigCard.querySelector('[data-config-page]').name='links['+name+'][page]';editingConfigCard.querySelector('[data-config-page]').value=page;
            editingConfigCard.querySelector('[data-config-param]').name='links['+name+'][param]';editingConfigCard.querySelector('[data-config-param]').value=param;
            const updatedCard=editingConfigCard;refreshConfigUrls();closeEndpointCreator();updatedCard.scrollIntoView({behavior:'smooth',block:'center'});return;
        }
        const card=document.createElement('article');card.className='config-link-card';card.dataset.configLink='';
        card.dataset.configName=name;card.innerHTML='<input type="hidden" name="links['+escapeHtml(name)+'][label]" value="'+escapeHtml(label)+'"><header><span class="config-link-icon">🔗</span><div><strong>'+escapeHtml(label)+'</strong><small>Endpoint webview custom</small></div><code>'+escapeHtml(name)+'</code><div class="config-card-tools"><button type="button" class="config-link-edit" data-edit-config-link aria-label="Edit '+escapeHtml(label)+'">✎</button><button type="button" class="config-link-delete" data-delete-config-link aria-label="Hapus '+escapeHtml(label)+'">×</button></div></header><div class="config-link-fields"><label><span>Halaman</span><div><input required data-config-page name="links['+escapeHtml(name)+'][page]" value="'+escapeHtml(page)+'"><small>.php</small></div></label><label><span>Parameter lokasi</span><div><small>?</small><input required data-config-param name="links['+escapeHtml(name)+'][param]" value="'+escapeHtml(param)+'"><small>=id_lokasi</small></div></label></div><div class="config-link-preview"><span>Preview URL</span><code data-config-preview></code><div><button type="button" data-copy-config-url>Salin</button><button type="button" data-preview-config-url>Preview</button><a href="#" data-open-config-url target="_blank" rel="noopener">Buka ↗</a></div></div>';
        configLinkGrid.appendChild(card);refreshConfigUrls();document.getElementById('configEndpointCount').textContent=configLinkGrid.children.length+' endpoint';
        ['newEndpointLabel','newEndpointName','newEndpointPage','newEndpointParam'].forEach(id=>document.getElementById(id).value='');closeEndpointCreator();card.scrollIntoView({behavior:'smooth',block:'center'});
    });
}
const cuteConfirmModal = document.getElementById('cuteConfirmModal');
let cuteConfirmResolve = null;
function cuteConfirm(options = {}) {
    document.getElementById('cuteConfirmIcon').textContent = options.icon || '✨';
    document.getElementById('cuteConfirmTitle').textContent = options.title || 'Lanjutkan proses?';
    document.getElementById('cuteConfirmMessage').textContent = options.message || 'Pastikan pilihanmu sudah benar sebelum melanjutkan.';
    document.getElementById('cuteConfirmAccept').textContent = options.action || 'Ya, lanjutkan';
    cuteConfirmModal.classList.add('open'); cuteConfirmModal.setAttribute('aria-hidden', 'false'); document.body.classList.add('modal-open');
    return new Promise(resolve => { cuteConfirmResolve = resolve; });
}
function closeCuteConfirm(result = false) {
    cuteConfirmModal.classList.remove('open'); cuteConfirmModal.setAttribute('aria-hidden', 'true'); document.body.classList.remove('modal-open');
    const resolve = cuteConfirmResolve; cuteConfirmResolve = null; if (resolve) resolve(result);
}
document.querySelectorAll('[data-cute-confirm-cancel]').forEach(button => button.addEventListener('click', () => closeCuteConfirm(false)));
document.getElementById('cuteConfirmAccept')?.addEventListener('click', () => closeCuteConfirm(true));
document.addEventListener('keydown', event => { if (event.key !== 'Escape') return; if (cuteConfirmModal.classList.contains('open')) closeCuteConfirm(false); const endpointModal=document.getElementById('endpointCreatorModal'); if(endpointModal?.classList.contains('open')) endpointModal.querySelector('[data-close-endpoint-creator]').click(); const previewModal=document.getElementById('endpointPreviewModal'); if(previewModal?.classList.contains('open')) previewModal.querySelector('[data-close-endpoint-preview]').click(); });
document.querySelectorAll('[data-cute-confirm]').forEach(button => button.addEventListener('click', async event => {
    if (button.dataset.confirmed === '1') { delete button.dataset.confirmed; return; }
    event.preventDefault();
    const accepted = await cuteConfirm({icon:button.dataset.confirmIcon,title:button.dataset.confirmTitle,message:button.dataset.confirmMessage,action:button.dataset.confirmAction});
    if (!accepted || !button.form) return;
    button.dataset.confirmed = '1'; button.form.requestSubmit(button);
}));
const languagePreset = document.getElementById('languagePreset');
if (languagePreset) languagePreset.addEventListener('change', function () {
    const form = this.closest('form');
    const fields = ['language_code','language_label','native_label','pano_code','translate_code','webview_code','audio_code','direction','language_flag'];
    const selected = this.selectedOptions[0];
    if (!selected?.dataset.language) { fields.forEach(name => { form.elements[name].value = name === 'direction' ? 'ltr' : ''; }); return; }
    const [code,label,nativeLabel,pano,translate,webview,audio,direction,flag] = JSON.parse(selected.dataset.language);
    [code,label,nativeLabel,pano,translate,webview,audio,direction,flag].forEach((value,index) => { form.elements[fields[index]].value = value; });
    form.requestSubmit();
});
const languageAddForm = document.getElementById('languageAddForm');
if (languageAddForm) languageAddForm.addEventListener('submit', async event => {
    event.preventDefault();
    if (languageAddForm.dataset.running === '1' || !languageAddForm.elements.language_code.value) return;
    const progressBox=document.getElementById('languageAddProgress'),bar=document.getElementById('languageProgressBar'),percent=document.getElementById('languageProgressPercent'),title=document.getElementById('languageProgressTitle'),detail=document.getElementById('languageProgressDetail'),button=languageAddForm.querySelector('[type="submit"]');
    const update=(value,heading,message)=>{bar.value=value;percent.textContent=Math.round(value)+'%';title.textContent=heading;detail.textContent=message;};
    const request=async payload=>{const response=await fetch('add-language-progress.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({csrf:languageAddForm.elements.csrf.value,...payload})});const raw=await response.text();let result;try{result=JSON.parse(raw);}catch(_){throw new Error(response.ok?'Respons server tidak valid. Coba ulangi proses.':'Server gagal memproses terjemahan (HTTP '+response.status+').');}if(!response.ok||!result.success)throw new Error(result.message||'Proses bahasa gagal.');return result;};
    languageAddForm.dataset.running='1';button.disabled=true;languagePreset.disabled=true;progressBox.hidden=false;progressBox.classList.remove('error','success');
    const code=languageAddForm.elements.language_code.value;
    try {
        update(5,'Mendaftarkan bahasa…','Membuat slot bahasa pada database, pano.xml, skin, dan object informasi.');
        const initialized=await request({action:'initialize',code,label:languageAddForm.elements.language_label.value,nativeLabel:languageAddForm.elements.native_label.value,flag:languageAddForm.elements.language_flag.value,pano:languageAddForm.elements.pano_code.value,translate:languageAddForm.elements.translate_code.value,webview:languageAddForm.elements.webview_code.value,audio:languageAddForm.elements.audio_code.value,direction:languageAddForm.elements.direction.value});
        const locations=initialized.locations||[],total=Math.max(1,locations.length);let translated=0;
        for(let index=0;index<locations.length;index++){
            const value=15+((index+1)/total)*65;update(value,'Menerjemahkan welcome text…',(index+1)+' / '+locations.length+' lokasi · '+locations[index]);
            const result=await request({action:'translate_location',code,location:locations[index]});translated+=Number(result.translated||0);
        }
        update(85,'Menerjemahkan teks virtual tour…','Memproses teks Pano2VR dan skin HTML.');
        const assets=await request({action:'translate_assets',code});
        update(100,'Bahasa berhasil ditambahkan',translated+' teks lokasi/object dan '+Number(assets.texts||0)+' teks virtual tour diterjemahkan. Memuat ulang…');progressBox.classList.add('success');
        setTimeout(()=>{location.href=location.pathname+'?tab=languages';},1200);
    } catch(error) {
        progressBox.classList.add('error');title.textContent='Proses terhenti';detail.textContent=error.message+' Bahasa yang sudah tersimpan dapat dilanjutkan melalui Translation Center.';button.disabled=false;languagePreset.disabled=false;delete languageAddForm.dataset.running;
    }
});
// form aksi (mis. Template Skin: lokasi yang perlu sudah tercentang sejak awal) tidak ikut penjaga "perubahan belum disimpan";
// tanpa pengecualian ini tombol Terapkan nonaktif karena isi form dianggap "tidak berubah"
const guardedEditorForms = Array.from(document.querySelectorAll('form.editor:not([data-action-form])'));
let allowEditorNavigation = false;
const editorFormState = form => JSON.stringify(Array.from(form.elements).filter(field => field.name && !['submit', 'button'].includes(field.type)).map(field => [field.name, ['checkbox', 'radio'].includes(field.type) ? field.checked : field.value]));
const initialEditorStates = new Map(guardedEditorForms.map(form => [form, editorFormState(form)]));
const hasUnsavedEditorChanges = () => window.cmsPanoEditorDirty === true || guardedEditorForms.some(form => editorFormState(form) !== initialEditorStates.get(form));
guardedEditorForms.forEach(form => {
    const actionBar = form.querySelector(':scope > .actions, :scope > .config-save-bar');
    const saveButtons = Array.from(form.querySelectorAll('button.save[type="submit"],button.save[name="action"]'));
    let status = null;
    if (actionBar) {
        status = document.createElement('span');
        status.className = 'form-change-status';
        status.innerHTML = '<i></i><span>Tidak ada perubahan</span>';
        actionBar.prepend(status);
        const cancel = document.createElement('button');
        cancel.type = 'button';
        cancel.className = 'form-cancel-action';
        cancel.textContent = 'Batal';
        cancel.addEventListener('click', () => { form.reset(); requestAnimationFrame(syncDirtyState); });
        const firstSave = actionBar.querySelector('.save');
        firstSave ? actionBar.insertBefore(cancel, firstSave) : actionBar.append(cancel);
    }
    // data-new-record: folder tur yang belum ada di data lokasi. Isian bawaannya (ID = nama folder) harus bisa langsung disimpan,
    // jadi Simpan tetap aktif walau belum ada yang diketik; peringatan pindah halaman tetap hanya untuk ketikan yang belum disimpan.
    const isNewRecord = form.hasAttribute('data-new-record');
    const syncDirtyState = () => {
        const changed = editorFormState(form) !== initialEditorStates.get(form);
        form.classList.toggle('has-unsaved-changes', changed || isNewRecord);
        saveButtons.forEach(button => { button.disabled = !changed && !isNewRecord; });
        if (status) status.querySelector('span').textContent = changed ? 'Ada perubahan yang belum disimpan'
            : isNewRecord ? 'Belum tersimpan di data lokasi' : 'Tidak ada perubahan';
    };
    form.addEventListener('input', syncDirtyState);
    form.addEventListener('change', syncDirtyState);
    form.addEventListener('submit', event => {
        allowEditorNavigation = true;
        const submitter = event.submitter;
        saveButtons.forEach(button => {
            if (button.disabled) return;
            button.dataset.label = button.textContent;
            button.textContent = 'Menyimpan…';
            if (button === submitter) {
                // Submitter harus tetap enabled sampai browser membentuk FormData;
                // jika disabled, name="action" hilang dan backend mengira save_location.
                button.setAttribute('aria-disabled', 'true');
                button.style.pointerEvents = 'none';
            } else {
                button.disabled = true;
            }
        });
    });
    syncDirtyState();
});
const unsavedModal = document.getElementById('unsavedModal');
let pendingNavigationUrl = '';
document.addEventListener('click', event => {
    const link = event.target.closest('a[href]');
    if (!link || link.target === '_blank' || allowEditorNavigation || !hasUnsavedEditorChanges()) return;
    event.preventDefault();
    pendingNavigationUrl = link.href;
    unsavedModal.classList.add('open');
    unsavedModal.setAttribute('aria-hidden', 'false');
});
document.querySelectorAll('[data-unsaved-stay]').forEach(button => button.addEventListener('click', () => {
    pendingNavigationUrl = '';
    unsavedModal.classList.remove('open');
    unsavedModal.setAttribute('aria-hidden', 'true');
}));
document.querySelector('[data-unsaved-leave]')?.addEventListener('click', () => {
    if (!pendingNavigationUrl) return;
    allowEditorNavigation = true;
    window.location.href = pendingNavigationUrl;
});
const selectAllSkins = document.getElementById('selectAllSkins');
if (selectAllSkins) {
    const skinTargets = Array.from(document.querySelectorAll('[name="skin_targets[]"]:not(:disabled)'));
    selectAllSkins.addEventListener('change', () => skinTargets.forEach(input => { input.checked = selectAllSkins.checked; }));
    skinTargets.forEach(input => input.addEventListener('change', () => { selectAllSkins.checked = skinTargets.length > 0 && skinTargets.every(item => item.checked); }));
}

const dashboardSearch = document.getElementById('dashboardSearch');
if (dashboardSearch) {
    const dashboardFilter = document.getElementById('dashboardFilter');
    const dashboardCards = Array.from(document.querySelectorAll('.tour-status-card'));
    const categoryButtons = Array.from(document.querySelectorAll('[data-dashboard-category]'));
    let activeCategory = 'all';
    const filterDashboard = () => {
        const query = dashboardSearch.value.trim().toLowerCase();
        const status = dashboardFilter?.value || 'all';
        let visible = 0;
        dashboardCards.forEach(card => {
            const score = Number(card.dataset.dashboardScore);
            const statusMatch = status === 'all' || (status === 'complete' ? score === 100 : score < 100);
            const categoryMatch = activeCategory === 'all' || card.dataset.dashboardCategoryRow === activeCategory;
            const searchMatch = !query || (card.dataset.dashboardName || '').includes(query);
            const show = categoryMatch && statusMatch && searchMatch;
            card.hidden = !show;
            card.style.display = show ? '' : 'none';
            if (show) visible++;
        });
        const emptyRow = document.getElementById('dashboardEmpty');
        if (emptyRow) {
            emptyRow.hidden = visible !== 0;
            emptyRow.style.display = visible === 0 ? '' : 'none';
        }
    };
    categoryButtons.forEach(button => button.addEventListener('click', () => {
        categoryButtons.forEach(item => item.classList.remove('active'));
        button.classList.add('active');
        activeCategory = button.dataset.dashboardCategory;
        filterDashboard();
    }));
    dashboardSearch.addEventListener('input', filterDashboard);
    dashboardFilter?.addEventListener('change', filterDashboard);
    filterDashboard();
    const showDashboardProgress = (message, type = '') => {
        const progress = document.getElementById('bulkProgress');
        if (!progress) return;
        progress.hidden = false;
        progress.className = 'bulk-progress ' + type;
        progress.textContent = message;
        progress.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    };
    document.querySelectorAll('[data-open-location]').forEach(button=>button.addEventListener('click',async()=>{const original=button.textContent;button.disabled=true;button.textContent='…';try{const response=await fetch('open-location.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({csrf:cmsPageData.csrf,path:button.dataset.openLocation})});const result=await response.json();if(!response.ok||!result.success)throw new Error(result.message||'Folder gagal dibuka.');button.textContent='✓';setTimeout(()=>button.textContent=original,1200);}catch(error){button.textContent='!';button.title=error.message;setTimeout(()=>button.textContent=original,1800);}finally{button.disabled=false;}}));
    document.querySelectorAll('[data-zip-location]').forEach(button=>button.addEventListener('click',async()=>{const original=button.textContent,score=Number(button.dataset.zipScore||0),incomplete=score<100;if(!await cuteConfirm({icon:incomplete?'⚠️':'📦',title:incomplete?'Lokasi belum 100%. Yakin nih?':'Buat ZIP lokasi?',message:(incomplete?'Progres '+score+'%. Masih ada komponen yang belum lengkap. ':'')+'Semua isi folder '+button.dataset.zipLocation+' akan tetap dikemas.',action:incomplete?'Tetap buat ZIP':'Buat ZIP'}))return;button.disabled=true;button.textContent='…';try{showDashboardProgress('Sedang membuat ZIP '+button.dataset.zipLocation+'…');const response=await fetch('zip-location.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({csrf:cmsPageData.csrf,id_lokasi:button.dataset.zipLocation,path:button.dataset.zipPath})});const raw=await response.text();let result;try{result=JSON.parse(raw);}catch{throw new Error(raw||'Respons server ZIP tidak valid.');}if(!response.ok||!result.success)throw new Error(result.message||'ZIP gagal dibuat.');showDashboardProgress(result.message+' · '+result.files+' file · '+(result.bytes/1048576).toFixed(1)+' MB','success');button.textContent='✓';setTimeout(()=>button.textContent=original,1800);}catch(error){showDashboardProgress('Gagal membuat ZIP: '+error.message,'error');button.textContent='!';button.title=error.message;setTimeout(()=>button.textContent=original,1800);}finally{button.disabled=false;}}));
}

const bulkLocationCheckboxes = Array.from(document.querySelectorAll('.bulk-location'));
if (bulkLocationCheckboxes.length) {
    const bulkCsrf = cmsPageData.csrf;
    const bulkDatabase = cmsPageData.bulkDatabase;   // aksi massal hanya ada di Dashboard
    const bulkTemplateSource = cmsPageData.skinTemplateId;
    const bulkProgress = document.getElementById('bulkProgress');
    const selectedLocations = () => bulkLocationCheckboxes.filter(input => input.checked).map(input => input.value);
    const updateBulkCount = () => { document.getElementById('bulkSelectedCount').textContent = selectedLocations().length + ' lokasi dipilih'; };
    bulkLocationCheckboxes.forEach(input => input.addEventListener('change', updateBulkCount));
    document.getElementById('bulkSelectVisible').addEventListener('change', function () {
        document.querySelectorAll('.tour-status-card:not([hidden]) .bulk-location').forEach(input => { input.checked = this.checked; });
        updateBulkCount();
    });
    const showBulkProgress = (message, type = '') => { bulkProgress.hidden = false; bulkProgress.className = 'bulk-progress ' + type; bulkProgress.textContent = message; };
    const runServerBulkAction = async (action, ids) => {
        const response = await fetch('bulk-action.php', {method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({csrf:bulkCsrf,action,locations:ids})});
        const result = await response.json();
        if (!response.ok || !result.success) throw new Error(result.message || 'Aksi massal gagal.');
        return result;
    };
    const productionButton = document.getElementById('runBulkProduction');
    const bulkEditModal=document.getElementById('bulkEditModal'),bulkCategoryMode=document.getElementById('bulkCategoryMode'),bulkDroneNodeMode=document.getElementById('bulkDroneNodeMode');
    const closeBulkEdit=()=>{bulkEditModal.classList.remove('open');bulkEditModal.setAttribute('aria-hidden','true');document.body.classList.remove('modal-open');};
    document.getElementById('openBulkEdit')?.addEventListener('click',()=>{const ids=selectedLocations();if(!ids.length){showBulkProgress('Pilih minimal satu lokasi terlebih dahulu.','error');return;}if(ids.length>25){showBulkProgress('Bulk Edit dibatasi maksimal 25 lokasi.','error');return;}document.getElementById('bulkEditSelection').textContent=ids.length+' lokasi dipilih';document.getElementById('bulkEditError').hidden=true;document.getElementById('bulkEditResults').hidden=true;bulkEditModal.classList.add('open');bulkEditModal.setAttribute('aria-hidden','false');document.body.classList.add('modal-open');});
    bulkEditModal.querySelectorAll('[data-close-bulk-edit]').forEach(button=>button.addEventListener('click',closeBulkEdit));
    bulkCategoryMode.addEventListener('change',()=>{document.getElementById('bulkCategoryValue').disabled=bulkCategoryMode.value!=='set';});
    bulkDroneNodeMode.addEventListener('change',()=>{const input=document.getElementById('bulkDroneNodeValue');input.disabled=bulkDroneNodeMode.value!=='set';if(bulkDroneNodeMode.value==='clear')input.value='';});
    document.getElementById('applyBulkEdit').addEventListener('click',async function(){const ids=selectedLocations(),statusMode=document.getElementById('bulkDroneStatusMode').value,nodeValue=document.getElementById('bulkDroneNodeValue').value.trim(),errorBox=document.getElementById('bulkEditError'),resultsBox=document.getElementById('bulkEditResults');errorBox.hidden=true;if(!ids.length||ids.length>25){errorBox.textContent='Pilihan lokasi harus berjumlah 1–25.';errorBox.hidden=false;return;}if(bulkCategoryMode.value==='keep'&&statusMode==='keep'&&bulkDroneNodeMode.value==='keep'){errorBox.textContent='Pilih minimal satu field untuk diubah.';errorBox.hidden=false;return;}if(bulkDroneNodeMode.value==='set'&&!nodeValue){errorBox.textContent='Isi node drone, atau pilih “Kosongkan node secara eksplisit”.';errorBox.hidden=false;return;}if(!await cuteConfirm({icon:'✎',title:'Terapkan Bulk Edit?',message:'Perubahan eksplisit akan diterapkan ke '+ids.length+' lokasi. Database akan dicadangkan sebelum ditulis.',action:'Terapkan perubahan'}))return;const changes={category:{mode:bulkCategoryMode.value,value:document.getElementById('bulkCategoryValue').value},has_drone:{mode:statusMode==='keep'?'keep':'set',value:statusMode==='set_true'},drone:{mode:bulkDroneNodeMode.value==='keep'?'keep':'set',value:bulkDroneNodeMode.value==='clear'?'':nodeValue}};this.disabled=true;try{const response=await fetch('bulk-action.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({csrf:bulkCsrf,action:'bulk_edit',locations:ids,changes})});const text=await response.text();let result;try{result=JSON.parse(text);}catch{throw new Error('Respons server tidak valid.');}if(!response.ok||!result.success)throw new Error(result.message||'Bulk Edit gagal.');resultsBox.hidden=false;resultsBox.innerHTML=result.results.map(item=>'<article class="'+(item.success?'success':'failed')+'"><strong>'+(item.success?'✓ ':'✕ ')+escapeHtml(item.id)+'</strong><span>'+escapeHtml(item.message)+'</span></article>').join('');showBulkProgress(result.message+(result.backup?' Backup: '+result.backup:''),result.results.some(item=>!item.success)?'warning':'success');if(result.reload)setTimeout(()=>window.location.reload(),1800);}catch(error){errorBox.textContent=error.message;errorBox.hidden=false;showBulkProgress('Bulk Edit gagal: '+error.message,'error');}finally{this.disabled=false;}});
    productionButton?.addEventListener('click', async () => {
        const requestedIds = selectedLocations();
        if (!requestedIds.length) { showBulkProgress('Pilih minimal satu lokasi terlebih dahulu.', 'error'); return; }
        if (requestedIds.length > 25) { showBulkProgress('Bulk Production dibatasi maksimal 25 lokasi.', 'error'); return; }
        const ids = requestedIds.filter(id => id !== bulkTemplateSource);
        if (!ids.length) { showBulkProgress('Lokasi yang dipilih hanya sumber template; tidak ada target yang aman diproses.', 'error'); return; }
        const excluded = requestedIds.length - ids.length;
        if (!await cuteConfirm({icon:'🏭',title:'Jalankan Bulk Production?',message:'Urutan Translate → Voice → Skin → Audit akan dijalankan untuk '+ids.length+' lokasi'+(excluded?' ('+excluded+' sumber template dilewati).':'.')+' Error dicatat tanpa menghentikan batch.',action:'Mulai produksi'})) return;
        const resultBox = document.getElementById('bulkProductionResults');
        const stages = ['translate','voice','skin','audit'];
        const labels = {translate:'Translate',voice:'Voice',skin:'Skin',audit:'Audit'};
        const results = Object.fromEntries(ids.map(id => [id, Object.fromEntries(stages.map(stage => [stage,{status:'pending',message:'Menunggu'}]))]));
        const render = () => {
            resultBox.hidden=false;
            resultBox.innerHTML='<table><thead><tr><th>Lokasi</th>'+stages.map(stage=>'<th>'+labels[stage]+'</th>').join('')+'</tr></thead><tbody>'+ids.map(id=>'<tr><th>'+escapeHtml(id)+'</th>'+stages.map(stage=>{const item=results[id][stage];return '<td class="'+item.status+'"><strong>'+escapeHtml(item.status==='success'?'✓ Berhasil':item.status==='failed'?'✕ Gagal':item.status==='running'?'… Proses':'— Menunggu')+'</strong><small>'+escapeHtml(item.message)+'</small></td>';}).join('')+'</tr>').join('')+'</tbody></table>';
        };
        const setStage = (id,stage,status,message) => { results[id][stage]={status,message};render(); };
        const requestJson = async (url, body) => { const response=await fetch(url,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(body)});const text=await response.text();let data;try{data=JSON.parse(text);}catch{throw new Error('Respons server tidak valid.');}if(!response.ok||!data.success)throw new Error(data.message||'Operasi gagal.');return data; };
        document.querySelectorAll('[data-bulk-action],#runBulkProduction').forEach(item=>{item.disabled=true;});render();
        let successCount=0, failureCount=0;
        try {
            for (const id of ids) {
                showBulkProgress('Bulk Production · '+id+' · Translate');setStage(id,'translate','running','Menerjemahkan data lokasi');
                try { const data=await runServerBulkAction('translate',[id]);const item=data.results?.[0];if(!item?.success)throw new Error(item?.message||'Terjemahan gagal.');if(item.location)bulkDatabase[id]=item.location;setStage(id,'translate','success',data.message);successCount++; } catch(error){setStage(id,'translate','failed',error.message);failureCount++;}
                showBulkProgress('Bulk Production · '+id+' · Voice');setStage(id,'voice','running','Membuat audio semua bahasa');
                let voiceDone=0,voiceFailed=0;const voiceErrors=[];
                for (const language of cmsPageData.languageCodes) { const text=String(bulkDatabase[id]?.bahasa?.[language]?.welcomeText||'').trim();if(!text){voiceFailed++;voiceErrors.push(language.toUpperCase()+': teks kosong');continue;}try{await requestJson('generate-voice.php',{csrf:bulkCsrf,id_lokasi:id,language,text});voiceDone++;}catch(error){voiceFailed++;voiceErrors.push(language.toUpperCase()+': '+error.message);} }
                setStage(id,'voice',voiceFailed?'failed':'success',voiceDone+' audio dibuat'+(voiceFailed?' · '+voiceErrors.join('; '):''));voiceFailed?failureCount++:successCount++;
                showBulkProgress('Bulk Production · '+id+' · Skin');setStage(id,'skin','running','Sinkronisasi dengan backup');
                try { const data=await runServerBulkAction('skin',[id]);const item=data.results?.[0];if(!item?.success)throw new Error(item?.message||'Sinkronisasi gagal.');setStage(id,'skin','success','Template dan backup diterapkan');successCount++; } catch(error){setStage(id,'skin','failed',error.message);failureCount++;}
                showBulkProgress('Bulk Production · '+id+' · Audit');setStage(id,'audit','running','Memvalidasi endpoint deploy');
                try { const data=await requestJson('health-check.php',{csrf:bulkCsrf,id_lokasi:id});const failedChecks=(data.checks||[]).filter(check=>!check.ok);setStage(id,'audit',data.healthy?'success':'failed',data.healthy?'Semua endpoint sehat':failedChecks.map(check=>check.label+' HTTP '+check.status).join('; '));data.healthy?successCount++:failureCount++;const healthButton=document.querySelector('[data-health-check="'+CSS.escape(id)+'"]');if(healthButton){healthButton.className='health-check-button '+(data.healthy?'healthy':'unhealthy');healthButton.textContent=data.healthy?'✓ Sehat':'✕ Bermasalah';} } catch(error){setStage(id,'audit','failed',error.message);failureCount++;}
            }
            showBulkProgress('Bulk Production selesai: '+successCount+' tahap berhasil, '+failureCount+' tahap gagal/dilewati.',failureCount?'warning':'success');
        } finally { document.querySelectorAll('[data-bulk-action],#runBulkProduction').forEach(item=>{item.disabled=false;}); }
    });
    document.querySelectorAll('[data-bulk-action]').forEach(button => button.addEventListener('click', async function () {
        const ids = selectedLocations();
        if (!ids.length) { showBulkProgress('Pilih minimal satu lokasi terlebih dahulu.', 'error'); return; }
        const action = button.dataset.bulkAction;
        if ((action === 'translate' || action === 'skin') && !await cuteConfirm({icon:action==='skin'?'🎨':'🌐',title:action==='skin'?'Sinkronkan skin massal?':'Terjemahkan lokasi terpilih?',message:'Proses '+ids.length+' lokasi terpilih. File terkait dapat diperbarui dan backup dibuat jika diperlukan.',action:action==='skin'?'Sinkronkan':'Mulai terjemahkan'})) return;
        document.querySelectorAll('[data-bulk-action]').forEach(item => { item.disabled = true; });
        try {
            if (action === 'translate') {
                showBulkProgress('Menerjemahkan ' + ids.length + ' lokasi…');
                const result = await runServerBulkAction(action, ids);
                showBulkProgress(result.message, 'success');
            } else if (action === 'skin') {
                showBulkProgress('Menyiapkan sinkronisasi skin ' + ids.length + ' lokasi…');
                const form=document.createElement('form');form.method='post';form.innerHTML='<input name="csrf"><input name="action" value="sync_skin">';form.elements.csrf.value=bulkCsrf;
                ids.forEach(id=>{const input=document.createElement('input');input.type='hidden';input.name='skin_targets[]';input.value=id;form.appendChild(input);});document.body.appendChild(form);form.submit();return;
            } else if (action === 'voice') {
                const bulkVoiceLanguages = cmsPageData.languageCodes;
                let done = 0, failed = 0, total = ids.length * bulkVoiceLanguages.length;
                for (const id of ids) for (const language of bulkVoiceLanguages) {
                    showBulkProgress('Generate voice ' + (done + failed + 1) + ' / ' + total + ' · ' + id + ' · ' + language.toUpperCase());
                    const text = String(bulkDatabase[id]?.bahasa?.[language]?.welcomeText || '').trim();
                    if (!text) { failed++; continue; }
                    try { const response=await fetch('generate-voice.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({csrf:bulkCsrf,id_lokasi:id,language,text})}); const result=await response.json(); if(!response.ok||!result.success)throw new Error(result.message); done++; } catch(error) { failed++; }
                }
                showBulkProgress(done + ' audio berhasil dibuat' + (failed ? ', ' + failed + ' gagal/dilewati.' : '.'), failed ? 'warning' : 'success');
            } else if (action === 'health') {
                let healthy = 0, unhealthy = 0;
                for (let index=0; index<ids.length; index++) {
                    const id=ids[index];showBulkProgress('Health check '+(index+1)+' / '+ids.length+' · '+id);
                    try { const response=await fetch('health-check.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({csrf:bulkCsrf,id_lokasi:id})});const result=await response.json();if(!response.ok||!result.success)throw new Error(result.message);result.healthy?healthy++:unhealthy++;const healthButton=document.querySelector('[data-health-check="'+CSS.escape(id)+'"]');if(healthButton){healthButton.className='health-check-button '+(result.healthy?'healthy':'unhealthy');healthButton.textContent=result.healthy?'✓ Sehat':'✕ Bermasalah';} } catch(error){unhealthy++;}
                }
                showBulkProgress(healthy+' lokasi sehat, '+unhealthy+' lokasi bermasalah.',unhealthy?'warning':'success');
            }
        } catch(error) { showBulkProgress('Gagal: ' + error.message, 'error'); }
        finally { document.querySelectorAll('[data-bulk-action]').forEach(item => { item.disabled = false; }); }
    }));

    const auditModal = document.getElementById('auditAllModal');
    const auditData = cmsPageData.auditTours;
    const renderAuditAll = () => {
        const query=document.getElementById('auditAllSearch').value.trim().toLowerCase(),filter=document.getElementById('auditAllFilter').value;
        const results=auditData.filter(item=>(filter==='all'||(filter==='complete'?item.score===100:item.score<100))&&(!query||(item.name+' '+item.id+' '+item.missing.join(' ')).toLowerCase().includes(query)));
        document.getElementById('auditAllList').innerHTML=results.length?results.map(item=>'<article class="'+(item.score===100?'complete':'incomplete')+'"><div><strong>'+escapeHtml(item.name)+'</strong><small>'+escapeHtml(item.id)+'</small></div><b>'+item.score+'%</b><ul>'+(item.missing.length?item.missing.map(issue=>'<li>'+escapeHtml(issue)+'</li>').join(''):'<li>✓ Semua komponen lengkap</li>')+'</ul><a href="?tab=audit&lokasi='+encodeURIComponent(item.id)+'">Buka audit →</a></article>').join(''):'<div class="dashboard-empty">Tidak ada hasil audit.</div>';
    };
    document.getElementById('openAuditAll').addEventListener('click',()=>{renderAuditAll();auditModal.classList.add('open');auditModal.setAttribute('aria-hidden','false');document.body.classList.add('modal-open');});
    document.getElementById('auditAllSearch').addEventListener('input',renderAuditAll);document.getElementById('auditAllFilter').addEventListener('change',renderAuditAll);
    auditModal.querySelectorAll('[data-close-audit-all]').forEach(button=>button.addEventListener('click',()=>{auditModal.classList.remove('open');auditModal.setAttribute('aria-hidden','true');document.body.classList.remove('modal-open');}));
}

// Terjemahan dari browser (tab Data dan Audit): Google gratis kadang menolak sementara dengan HTTP 429 ("Sorry...", IP dibatasi),
// yang di browser hanya terbaca "Failed to fetch" karena jawabannya tanpa header CORS. Seperti translatePanoTextRaw di language-manager.php,
// bila Google gagal dicoba MyMemory. Bila keduanya gagal, galat berisi alasan keduanya (ditampilkan ke pengguna).
window.cmsTranslateRemote = async (text, target) => {
    let googleWhy = '';
    try {
        const response = await fetch('https://translate.googleapis.com/translate_a/single?client=gtx&sl=id&tl=' + encodeURIComponent(target) + '&dt=t&q=' + encodeURIComponent(text));
        if (response.ok) {
            const data = await response.json(), out = (data[0] || []).map(part => part[0] || '').join('').trim();
            if (out) return out;
            googleWhy = 'hasil kosong';
        } else googleWhy = 'HTTP ' + response.status;
    } catch (_) { googleWhy = 'dibatasi sementara'; }
    let memoryWhy = '';
    try {
        const response = await fetch('https://api.mymemory.translated.net/get?q=' + encodeURIComponent(text) + '&langpair=id|' + encodeURIComponent(target));
        const data = await response.json().catch(() => null);
        let out = String(data?.responseData?.translatedText || '').trim();
        if (response.ok && Number(data?.responseStatus) === 200 && out && !/MYMEMORY WARNING|QUERY LENGTH LIMIT/i.test(out)) {
            if (/&(#\d+|#x[0-9a-f]+|[a-z]+);/i.test(out)) { const decode = document.createElement('textarea'); decode.innerHTML = out; out = decode.value; }
            return out;
        }
        memoryWhy = String(data?.responseDetails || '') || 'HTTP ' + response.status;
    } catch (_) { memoryWhy = 'tidak terjangkau'; }
    throw new Error('Google ' + googleWhy + ', MyMemory ' + memoryWhy);
};

// Dipakai tab Data (Auto Translate), Audit (Terjemahan), dan Object Info: HARUS di level atas skrip, bukan di dalam blok khusus Audit.
// Link tidak pernah diterjemahkan: diganti token sebelum dikirim, lalu dikembalikan persis sama di semua bahasa.
window.cmsTranslateKeepingLinks = async (text, translate) => {
    const pattern = /(?:https?:\/\/|www\.)[^\s"'<>)\]]+|(?:mailto|tel):[^\s"'<>]+/gi;
    const urls = text.match(pattern) || [];
    if (!urls.length) return translate(text);
    if (text.replace(pattern, '').trim() === '') return text.trim();
    let masked = text; urls.forEach((url, index) => { masked = masked.replace(url, 'XURL' + index + 'X'); });
    let result = await translate(masked);
    urls.forEach((url, index) => {
        const token = new RegExp('XURL\\s*' + index + '\\s*X', 'i');   // \\s: dalam string JS satu garis miring dibuang; spasi yang disisipkan penerjemah tetap cocok
        if (!token.test(result)) throw new Error('link berubah saat diterjemahkan');
        result = result.replace(token, () => url);
    });
    return result;
};

// Tombol "Terjemahkan" di kepala daftar Lokasi = "Terjemahkan Semua" + "Simpan pano.xml" tab Audit untuk semua lokasi sekaligus.
// Daftar isian kosong dari audit-translate-all.php (dihitung sama dengan tab Audit, plus terjemahan yang sudah ada untuk teks yang sama);
// sisanya diterjemahkan mesin di sini, lalu tiap lokasi disimpan lewat save-pano.php (cadangan, pano-memory, cache tur ikut).
(() => {
    const openButton = document.getElementById('bulkTranslateOpen'), modal = document.getElementById('bulkTranslateModal');
    if (!openButton || !modal) return;
    const summary = document.getElementById('bulkTranslateSummary'), list = document.getElementById('bulkTranslateList'), bar = document.getElementById('bulkTranslateBar'), startButton = document.getElementById('bulkTranslateStart');
    const closers = modal.querySelectorAll('[data-close-bulk-translate]');
    let plan = null, running = false, finished = false, requestId = 0;
    const setState = (item, state, text) => { item.className = state ? 'is-' + state : ''; item.querySelector('.bt-state').textContent = text; };
    const close = () => { if (running) return; modal.classList.remove('open'); modal.setAttribute('aria-hidden', 'true'); document.body.classList.remove('modal-open'); openButton.focus(); };
    const load = async () => {
        const current = ++requestId; plan = null; finished = false;
        summary.className = 'bulk-translate-summary'; summary.textContent = 'Memeriksa terjemahan di semua lokasi… biasanya beberapa detik.';
        list.hidden = true; list.innerHTML = ''; bar.hidden = false; bar.classList.add('is-loading'); bar.querySelector('span').style.width = '';
        startButton.disabled = true; startButton.textContent = 'Terjemahkan & simpan';
        try {
            const response = await fetch('audit-translate-all.php', {headers: {Accept: 'application/json'}});
            const result = await response.json().catch(() => ({}));
            if (current !== requestId) return;
            bar.classList.remove('is-loading'); bar.hidden = true;
            if (!response.ok || !result.success) throw new Error(result.message || 'HTTP ' + response.status);
            plan = result;
            if (!result.locations.length) { summary.textContent = 'Semua ' + result.tours + ' lokasi sudah lengkap: tidak ada terjemahan Audit yang kosong.'; return; }
            const machine = result.fields - result.known;
            summary.innerHTML = escapeHtml(result.locations.length + ' dari ' + result.tours + ' lokasi punya terjemahan kosong, total ' + result.fields + ' isian. ' + result.known + ' memakai terjemahan yang sudah ada untuk teks yang sama (lokasi lain atau kamus Smart Kit)' + (machine ? ', ' + machine + ' diterjemahkan mesin.' : '.'))
                + '<span class="bt-cta"><b>Belum berjalan.</b> Tekan <b>Terjemahkan &amp; simpan</b> untuk mulai; progres tiap lokasi tampil di daftar ini.</span>';
            const machineOf = tour => tour.rows.reduce((sum, row) => sum + row.todo.filter(todo => !todo.known).length, 0);
            list.innerHTML = result.locations.map((tour, index) => { const viaMachine = machineOf(tour); return '<li data-index="' + index + '"><span class="bt-name">' + escapeHtml(tour.label) + '</span><span class="bt-count">' + tour.missing + ' kosong' + (viaMachine ? ' · ' + viaMachine + ' lewat mesin' : '') + '</span><span class="bt-state">Siap</span></li>'; }).join('');
            list.hidden = false; startButton.disabled = false; startButton.focus();
        } catch (error) {
            if (current !== requestId) return;
            bar.classList.remove('is-loading'); bar.hidden = true;
            summary.className = 'bulk-translate-summary error'; summary.textContent = 'Gagal memeriksa lokasi: ' + error.message;
        }
    };
    openButton.addEventListener('click', () => { modal.classList.add('open'); modal.setAttribute('aria-hidden', 'false'); document.body.classList.add('modal-open'); if (!running && !finished) load(); });
    closers.forEach(element => element.addEventListener('click', close));
    modal.addEventListener('keydown', event => { if (event.key === 'Escape') close(); });
    window.addEventListener('beforeunload', event => { if (running) { event.preventDefault(); event.returnValue = ''; } });
    startButton.addEventListener('click', async () => {
        if (finished) { window.location.reload(); return; }
        if (!plan || running || !plan.locations.length) return;
        if (window.cmsPanoEditorDirty) {
            const message = 'Ada perubahan di Audit halaman ini yang belum disimpan. Simpan atau batalkan dulu, lalu tekan Terjemahkan & simpan lagi.';
            summary.className = 'bulk-translate-summary warn'; summary.textContent = message; cmsToast(message, 'error'); return;
        }
        running = true; startButton.disabled = true; closers.forEach(element => { element.disabled = true; });
        startButton.classList.add('is-busy'); startButton.textContent = 'Memproses…';
        list.querySelectorAll('li').forEach(item => setState(item, 'queued', 'Antre'));
        const cache = new Map(), barFill = bar.querySelector('span'), total = plan.fields, startedAt = Date.now();
        let done = 0, filledKnown = 0, filledMachine = 0, failedFields = 0, savedLocations = 0, failedLocations = 0, reason = '', currentLocation = 0;
        const clock = () => { const seconds = Math.floor((Date.now() - startedAt) / 1000); return Math.floor(seconds / 60) + ':' + String(seconds % 60).padStart(2, '0'); };
        const showProgress = () => { summary.className = 'bulk-translate-summary is-running'; summary.textContent = 'Memproses lokasi ' + currentLocation + ' dari ' + plan.locations.length + ' · ' + done + ' dari ' + total + ' isian · berjalan ' + clock() + '. Jangan tutup halaman ini sampai selesai.'; };
        const ticker = setInterval(showProgress, 1000);
        bar.hidden = false; bar.classList.remove('is-loading'); barFill.style.width = '0%';
        // Teks + bahasa yang sama hanya diterjemahkan sekali untuk semua lokasi (janji disimpan di cache).
        const translate = (source, target) => {
            const key = target + '\u0001' + source;
            if (!cache.has(key)) cache.set(key, cmsTranslateKeepingLinks(source, text => cmsTranslateRemote(text, target)).then(value => String(value || '').trim()));
            return cache.get(key);
        };
        for (const [index, tour] of plan.locations.entries()) {
            const item = list.querySelector('[data-index="' + index + '"]'); item.scrollIntoView({block: 'nearest'});
            currentLocation = index + 1; showProgress();
            const queue = []; tour.rows.forEach(row => row.todo.forEach(todo => queue.push({row, todo})));
            const jobs = queue.length; let finishedJobs = 0, fromKnown = 0, fromMachine = 0, failedHere = 0;
            setState(item, 'running', 'Menerjemahkan 0/' + jobs);
            const worker = async () => {
                while (queue.length) {
                    const {row, todo} = queue.shift();
                    try {
                        const value = todo.known || await translate(row.source, todo.target);
                        if (!value) throw new Error('hasil kosong');
                        row.values[todo.i] = value;
                        if (todo.known) fromKnown++; else fromMachine++;
                    } catch (error) { failedHere++; reason ||= String(error?.message || ''); }
                    finishedJobs++; done++;
                    barFill.style.width = (total ? done / total * 100 : 100).toFixed(1) + '%';
                    setState(item, 'running', 'Menerjemahkan ' + finishedJobs + '/' + jobs); showProgress();
                }
            };
            await Promise.all([worker(), worker(), worker()]);
            failedFields += failedHere;
            if (!fromKnown && !fromMachine) { failedLocations++; setState(item, 'error', 'Gagal diterjemahkan'); continue; }
            setState(item, 'running', 'Menyimpan…');
            // Hanya baris yang benar-benar terisi yang dikirim; nilai lain di baris itu tetap nilai lama dari pano.xml.
            const translations = {};
            tour.rows.forEach(row => { if (row.todo.some(todo => String(row.values[todo.i] || '').trim())) translations[row.source] = row.values; });
            try {
                const response = await fetch('save-pano.php', {method: 'POST', headers: {'Content-Type': 'application/json'}, body: JSON.stringify({csrf: cmsPageData.csrf, id_lokasi: tour.id, translations})});
                const result = await response.json().catch(() => ({}));
                if (!response.ok || !result.success) throw new Error(result.message || 'HTTP ' + response.status);
                savedLocations++; filledKnown += fromKnown; filledMachine += fromMachine;
                const filled = fromKnown + fromMachine;
                setState(item, failedHere ? 'partial' : 'done', failedHere ? filled + ' tersimpan, ' + failedHere + ' gagal' : '✓ ' + filled + ' tersimpan');
            } catch (error) { failedLocations++; setState(item, 'error', 'Gagal menyimpan: ' + error.message); }
        }
        clearInterval(ticker); startButton.classList.remove('is-busy');
        running = false; finished = true; closers.forEach(element => { element.disabled = false; });
        barFill.style.width = '100%';
        summary.className = 'bulk-translate-summary ' + (failedFields || failedLocations ? 'warn' : 'ok');
        summary.textContent = 'Selesai: ' + savedLocations + ' lokasi disimpan, ' + (filledKnown + filledMachine) + ' isian terisi (' + filledKnown + ' dari terjemahan yang sudah ada, ' + filledMachine + ' mesin).'
            + (failedFields ? ' ' + failedFields + ' isian gagal' + (reason ? ' (' + reason + ')' : '') + '; klik Terjemahkan lagi nanti untuk mengulang yang masih kosong.' : '')
            + (failedLocations ? ' ' + failedLocations + ' lokasi tidak tersimpan.' : '')
            + (filledMachine ? ' Hasil mesin bisa diperiksa di Audit › Terjemahan tiap lokasi.' : '');
        startButton.textContent = 'Muat ulang halaman'; startButton.disabled = false; startButton.focus();
    });
})();

const panoSaveButton = document.getElementById('savePanoEditor');
if (panoSaveButton) {
    const estDestinationUrls = cmsPageData.estDestinationUrls;
    const normalizeEstName = value => String(value||'').toLowerCase().replace(/\([^)]*est[^)]*\)/g,' ').replace(/\best\.?\b|menit|minute|minutes/g,' ').replace(/[^a-z0-9]+/g,' ').trim();
    const findEstDestination = title => {
        const name=normalizeEstName(title);if(!name)return '';
        let best='',score=0;estDestinationUrls.forEach(url=>{const slug=normalizeEstName(url.split('/').pop());const nameWords=name.split(' '),slugWords=slug.split(' ');const overlap=nameWords.filter(word=>word.length>2&&slugWords.includes(word)).length;const current=overlap*10-(Math.abs(nameWords.length-slugWords.length));if(name.includes(slug)||slug.includes(name)) { best=url;score=999; } else if(current>score){best=url;score=current;}});return score>0?best:'';
    };
    const auditEditor = document.querySelector('.audit-editor');
    const hotspotEditor = document.getElementById('panoHotspotEditor');
    const panoProgress = document.getElementById('panoEditorProgress');
    const saveBar = document.getElementById('panoSaveBar');
    const saveBottom = document.getElementById('panoSaveBottom');
    document.body.appendChild(saveBar); // keluar dari kartu agar position:fixed tidak terkunci oleh transform induk
    const hotspotCards = () => Array.from(document.querySelectorAll('.pano-edit-card'));
    const panoramaCards = () => Array.from(document.querySelectorAll('[data-panorama-node-id]'));
    const translationRows = () => Array.from(document.querySelectorAll('.translation-row'));
    const groups = () => Array.from(document.querySelectorAll('.pano-hotspot-group'));
    const lower = value => String(value || '').trim().toLowerCase();

    // --- Tab
    const showEditorTab = name => {
        if (name === 'hotspot' || name === 'panorama') name = 'main';   // dulu dua tab; kini satu daftar Panorama & Hotspot
        document.querySelectorAll('[data-pano-editor-tab], [data-pano-editor-panel]').forEach(item=>item.classList.remove('active'));
        document.querySelector('[data-pano-editor-tab="'+name+'"]')?.classList.add('active');
        document.querySelector('[data-pano-editor-panel="'+name+'"]')?.classList.add('active');
        const auditCard = document.querySelector('.audit-editor'); if (auditCard) auditCard.dataset.view = name === 'main' ? 'list' : name;   // CSS: tombol/ringkasan daftar pano.xml hanya di sub-tab daftar & Terjemahan
        try { const u = new URL(location.href); if (u.searchParams.get('tab') !== 'terjemahan') { u.searchParams.set('tab', 'panorama'); u.searchParams.set('view', name === 'main' ? 'list' : name); if (name !== 'live') u.searchParams.delete('node'); history.replaceState(null, '', u); } } catch (e) { /* alamat opsional */ }
    };
    document.querySelectorAll('[data-pano-editor-tab]').forEach(button => button.addEventListener('click', () => showEditorTab(button.dataset.panoEditorTab)));

    // --- Status bar & penanda perubahan
    let saving = false, dirtyCount = 0, hideTimer = 0, dirtyFrame = 0;
    const flash = (message, tone = '') => {
        clearTimeout(hideTimer); panoProgress.textContent = message; saveBar.dataset.tone = tone; saveBar.classList.add('visible');
        if (tone === 'success' || tone === 'error') cmsToast(String(message).replace(/^\s*[\u2713\u2714]\s*/, ''), tone);
        else if (tone === '') cmsToast(message, 'info');
    };
    const readHotspot = card => ({nodeId:card.dataset.nodeId,id:card.dataset.hotspotId,deleted:card.querySelector('[data-pano-field="deleted"]')?.value === '1',title:card.querySelector('[data-pano-field="title"]').value,url:card.querySelector('[data-pano-field="url"]').value,target:card.querySelector('[data-pano-field="target"]').value});
    const readPanorama = card => ({nodeId:card.dataset.panoramaNodeId,title:card.querySelector('[data-panorama-field="title"]').value,customNodeId:card.querySelector('[data-panorama-field="customNodeId"]').value,latitude:card.querySelector('[data-panorama-field="latitude"]').value,longitude:card.querySelector('[data-panorama-field="longitude"]').value});
    const readTranslation = row => Array.from(row.querySelectorAll('[data-translation-index]')).map(field => field.value);
    const itemKey = el => el.dataset.hotspotId !== undefined ? 'h:'+el.dataset.nodeId+'/'+el.dataset.hotspotId : el.dataset.panoramaNodeId !== undefined ? 'p:'+el.dataset.panoramaNodeId : 't:'+el.dataset.source;
    const itemValue = el => JSON.stringify(el.classList.contains('pano-edit-card') ? readHotspot(el) : el.dataset.panoramaNodeId !== undefined ? readPanorama(el) : readTranslation(el));
    const trackedItems = () => [...hotspotCards(), ...panoramaCards(), ...translationRows()];
    let baseline = new Map();
    const takeBaseline = () => { baseline = new Map(trackedItems().map(el => [itemKey(el), itemValue(el)])); };
    const refreshDirty = () => {
        dirtyCount = 0;
        trackedItems().forEach(el => { const changed = baseline.get(itemKey(el)) !== itemValue(el); el.classList.toggle('is-dirty', changed); if (changed) dirtyCount++; });
        window.cmsPanoEditorDirty = dirtyCount > 0;
        if (saving) return;
        panoSaveButton.disabled = saveBottom.disabled = dirtyCount === 0;
        panoProgress.textContent = dirtyCount ? dirtyCount + ' perubahan belum disimpan' : 'Tidak ada perubahan';
        saveBar.dataset.tone = dirtyCount ? 'dirty' : '';
        saveBar.classList.toggle('visible', dirtyCount > 0);
    };
    const scheduleDirty = () => { cancelAnimationFrame(dirtyFrame); dirtyFrame = requestAnimationFrame(refreshDirty); };
    auditEditor.addEventListener('input', scheduleDirty);
    auditEditor.addEventListener('change', scheduleDirty);

    // --- Hotspot: status tujuan & jumlah per grup
    const refreshHotspotState = card => {
        // Hotspot video 360 memang tanpa URL tujuan → jangan ditandai kurang.
        const missing = !card.classList.contains('is-deleted') && card.dataset.hsKind !== 'video360' && card.querySelector('[data-pano-field="url"]').value.trim() === '';
        card.classList.toggle('needs-attention', missing);
        const status = card.querySelector('[data-hs-status]'); if (status) status.hidden = !missing;
    };
    const refreshGroupCounts = () => {
        let total = 0;
        groups().forEach(group => {
            const missing = group.querySelectorAll('.pano-edit-card.needs-attention').length; total += missing;
            const badge = group.querySelector('[data-group-missing]'); if (badge) { badge.hidden = missing === 0; badge.textContent = missing + ' belum ada tujuan'; }
        });
        document.querySelectorAll('[data-missing-count]').forEach(item => { item.textContent = total; });
    };
    const setTargetUrl = (target, value) => {
        const card = target.closest('.pano-edit-card'), hidden = target.querySelector('[data-pano-field="url"]');
        hidden.value = value; refreshHotspotState(card); refreshGroupCounts(); scheduleDirty();
    };
    const updateTargetThumb = target => {
        const value = target.querySelector('[data-hs-target-select]').value, holder = target.querySelector('[data-hs-thumb]');
        const item = targetItems.get(value), thumb = item?.querySelector('img')?.getAttribute('src') || '';
        holder.innerHTML = thumb ? '<img src="'+escapeHtml(thumb)+'" alt="" loading="lazy" decoding="async">' : '<i>'+(item ? '360°' : '＋')+'</i>';
        const picked = !!item;
        target.querySelector('[data-hs-target-title]').textContent = picked ? item.querySelector('[data-picker-title]').textContent : 'Pilih panorama tujuan';
        target.querySelector('[data-hs-target-node]').textContent = picked ? value : 'Klik untuk memilih dari daftar';
        target.querySelector('.pe-target-change').textContent = picked ? 'Ganti' : 'Pilih';
    };

    // --- Popup pemilih panorama tujuan (satu dialog untuk semua hotspot)
    const picker = document.getElementById('panoTargetPicker');
    document.body.appendChild(picker);
    const pickerSearch = document.getElementById('panoTargetPickerSearch');
    const pickerItems = () => Array.from(picker.querySelectorAll('.pe-picker-item'));
    // Satu daftar tujuan dipakai semua hotspot, tanpa menyalin seluruh panorama ke setiap kartu.
    const targetItems = new Map(pickerItems().map(item => [item.dataset.pickNode, item]));
    let pickerTarget = null;
    const filterPicker = () => {
        const query = lower(pickerSearch.value); let shown = 0;
        pickerItems().forEach(item => { const show = !query || lower(item.textContent).includes(query); item.hidden = !show; if (show) shown++; });
        picker.querySelector('[data-picker-empty]').hidden = shown > 0;
    };
    const closePicker = () => { picker.hidden = true; document.body.classList.remove('modal-open'); const button = pickerTarget?.querySelector('[data-hs-open-picker]'); pickerTarget = null; button?.focus(); };
    const openPicker = target => {
        pickerTarget = target;
        const card = target.closest('.pano-edit-card'), current = target.querySelector('[data-hs-target-select]').value, source = card.dataset.nodeId;
        const groupTitle = card.closest('.pano-hotspot-group')?.querySelector('[data-group-title]')?.textContent || source;
        document.getElementById('panoTargetPickerFor').textContent = 'Hotspot “' + card.querySelector('[data-hs-heading]').textContent + '” di ' + groupTitle;
        pickerItems().forEach(item => {
            const node = item.dataset.pickNode, isCurrent = node === current, isSource = lower(node) === lower(source), tag = item.querySelector('[data-picker-tag]');
            item.classList.toggle('is-current', isCurrent); item.setAttribute('aria-pressed', isCurrent ? 'true' : 'false');
            tag.hidden = !isCurrent && !isSource; tag.textContent = isCurrent ? '✓ Terpilih' : 'Panorama asal';
            tag.classList.toggle('is-source', !isCurrent && isSource);
        });
        pickerSearch.value = ''; filterPicker();
        picker.hidden = false; document.body.classList.add('modal-open');
        (picker.querySelector('.pe-picker-item.is-current') || pickerSearch).scrollIntoView({block:'nearest'});
        pickerSearch.focus({preventScroll:true});
    };
    hotspotEditor.addEventListener('click', event => { const button = event.target.closest('[data-hs-open-picker]'); if (button) openPicker(button.closest('[data-hs-target]')); });
    picker.addEventListener('click', event => {
        if (event.target.closest('[data-picker-close]')) { closePicker(); return; }
        const item = event.target.closest('[data-pick-node]'); if (!item || !pickerTarget) return;
        const select = pickerTarget.querySelector('[data-hs-target-select]');
        select.value = item.dataset.pickNode; select.dispatchEvent(new Event('change', {bubbles:true}));
        closePicker();
    });
    pickerSearch.addEventListener('input', filterPicker);
    pickerSearch.addEventListener('keydown', event => { if (event.key === 'Enter') { event.preventDefault(); pickerItems().find(item => !item.hidden)?.click(); } });
    document.addEventListener('keydown', event => { if (event.key === 'Escape' && !picker.hidden) closePicker(); });
    const setTargetMode = (target, mode) => {
        target.querySelectorAll('[data-hs-mode]').forEach(button => { const active = button.dataset.hsMode === mode; button.classList.toggle('active', active); button.setAttribute('aria-pressed', active ? 'true' : 'false'); });
        target.querySelectorAll('[data-hs-pane]').forEach(pane => { pane.hidden = pane.dataset.hsPane !== mode; });
        if (mode === 'pano') { const value = target.querySelector('[data-hs-target-select]').value; setTargetUrl(target, value ? '{'+value+'}' : ''); }
        else { const input = target.querySelector('[data-hs-url]'); setTargetUrl(target, input.value.trim()); input.focus(); }
    };
    hotspotEditor.addEventListener('click', event => {
        const modeButton = event.target.closest('[data-hs-mode]');
        if (modeButton && !modeButton.classList.contains('active')) setTargetMode(modeButton.closest('[data-hs-target]'), modeButton.dataset.hsMode);
    });
    hotspotEditor.addEventListener('change', event => {
        if (event.target.matches('[data-hs-target-select]')) { const target = event.target.closest('[data-hs-target]'); setTargetUrl(target, event.target.value ? '{'+event.target.value+'}' : ''); updateTargetThumb(target); }
        if (event.target.matches('[data-est-url], [data-video360-url]')) { refreshHotspotState(event.target.closest('.pano-edit-card')); refreshGroupCounts(); }
    });
    hotspotEditor.addEventListener('input', event => {
        if (event.target.matches('[data-hs-url]')) setTargetUrl(event.target.closest('[data-hs-target]'), event.target.value.trim());
        if (event.target.dataset.panoField === 'title') {
            const card = event.target.closest('.pano-edit-card');
            card.querySelector('[data-hs-heading]').textContent = event.target.value.trim() || card.dataset.hotspotId;
            if (/\best\.?\b/i.test(event.target.value)) { const url=card.querySelector('[data-est-url]');if(url&&!url.value.trim()){const match=findEstDestination(event.target.value);if(match){url.value=match;refreshHotspotState(card);refreshGroupCounts();}} }
        }
    });

    // --- Hotspot: tandai hapus / batal hapus (baru benar-benar dihapus saat Simpan)
    const setHotspotDeleted = (card, deleted) => {
        card.querySelector('[data-pano-field="deleted"]').value = deleted ? '1' : '';
        card.classList.toggle('is-deleted', deleted);
        card.querySelectorAll('input:not([type="hidden"]), select, textarea, .pe-target-btn, [data-hs-mode]').forEach(field => { field.disabled = deleted; });
        refreshHotspotState(card); refreshGroupCounts(); scheduleDirty();
    };
    hotspotEditor.addEventListener('click', event => {
        const del = event.target.closest('[data-hs-delete]'), restore = event.target.closest('[data-hs-restore]');
        if (del) { const card = del.closest('.pano-edit-card'); if (confirm('Hapus hotspot “' + card.querySelector('[data-hs-heading]').textContent + '” (' + card.dataset.hotspotId + ')? Hotspot benar-benar dihapus dari pano.xml setelah Anda menekan Simpan.')) setHotspotDeleted(card, true); }
        if (restore) setHotspotDeleted(restore.closest('.pano-edit-card'), false);
    });
    const removeDeletedHotspots = () => {
        document.querySelectorAll('.pano-edit-card.is-deleted').forEach(card => {
            const group = card.closest('.pano-hotspot-group'); card.remove();
            if (!group) return;
            const left = group.querySelectorAll('.pano-edit-card').length, count = group.querySelector('.pe-count');
            if (count) count.textContent = left + ' hotspot';
            const subCount = group.querySelector('[data-sub-count]'); if (subCount) subCount.textContent = left;
            if (left === 0) group.querySelector('.pano-editor-grid').insertAdjacentHTML('afterbegin', '<div class="pano-group-empty">Panorama ini belum memiliki hotspot.</div>');
        });
        const tabCount = document.querySelector('[data-tab-hotspot-count]'); if (tabCount) tabCount.textContent = hotspotCards().length + ' hotspot';
        refreshGroupCounts();
    };

    // --- Hotspot: pencarian, filter, buka/tutup semua
    let hotspotFilter = 'all', panoKind = 'all';   // panoKind = tab Darat / Drone (all | ground | air)
    const hotspotSearch = document.getElementById('hotspotSearch');
    const panoramaMatchesFilter = group => {   // filter "belum ada judul" / "belum ada koordinat" menilai data panorama pada grup
        const card = group.querySelector('[data-panorama-node-id]'); if (!card) return true;
        const data = readPanorama(card);
        return hotspotFilter === 'untitled' ? !data.title.trim() : !data.latitude.trim() || !data.longitude.trim();
    };
    const applyHotspotView = () => {
        const query = lower(hotspotSearch.value), filtering = query !== '' || hotspotFilter !== 'all';
        const panoFilter = hotspotFilter === 'untitled' || hotspotFilter === 'nogeo';
        let shownGroups = 0;
        groups().forEach(group => {
            if (panoKind !== 'all' && group.dataset.panoKind !== panoKind) { group.hidden = true; return; }
            const groupMatch = !query || lower(group.querySelector('[data-group-title]').textContent + ' ' + group.querySelector('[data-group-ids]').textContent).includes(query);
            let visible = 0;
            group.querySelectorAll('.pano-edit-card').forEach(card => {
                const text = lower(card.querySelector('[data-pano-field="title"]').value + ' ' + card.dataset.hotspotId + ' ' + card.querySelector('[data-pano-field="url"]').value);
                const filterOk = hotspotFilter === 'missing' ? card.classList.contains('needs-attention') : hotspotFilter === 'ai' || hotspotFilter === 'p2vr' ? card.dataset.hsOrigin === hotspotFilter : true;   // ai/p2vr = asal penitikan hotspot
                const show = filterOk && (groupMatch || text.includes(query));
                card.hidden = !show; if (show) visible++;
            });
            group.hidden = panoFilter ? !panoramaMatchesFilter(group) || !(groupMatch || visible > 0) : filtering && visible === 0 && !(hotspotFilter === 'all' && groupMatch);
            if (filtering && !group.hidden && (visible > 0 || panoFilter)) group.open = true;
            if (!group.hidden) shownGroups++;
        });
        document.querySelector('[data-hotspot-empty]').hidden = shownGroups > 0;
    };
    hotspotSearch.addEventListener('input', applyHotspotView);
    document.querySelectorAll('[data-hotspot-filter]').forEach(button => button.addEventListener('click', () => {
        document.querySelectorAll('[data-hotspot-filter]').forEach(item => item.classList.toggle('active', item === button));
        hotspotFilter = button.dataset.hotspotFilter; applyHotspotView();
    }));
    const setPanoKind = kind => {
        panoKind = kind;
        document.querySelectorAll('[data-pano-kind]:is(button)').forEach(item => { const on = item.dataset.panoKind === kind; item.classList.toggle('active', on); item.setAttribute('aria-pressed', on ? 'true' : 'false'); });
        applyHotspotView();
    };
    document.querySelectorAll('button[data-pano-kind]').forEach(button => button.addEventListener('click', () => setPanoKind(button.dataset.panoKind)));
    document.querySelectorAll('[data-hotspot-expand]').forEach(button => button.addEventListener('click', () => {
        groups().forEach(group => { if (!group.hidden) group.open = button.dataset.hotspotExpand === '1'; });
    }));

    // --- Panorama: penanda "belum ada judul / koordinat" pada baris daftar (ikut berubah saat mengetik)
    const refreshPanoramaFlags = card => {
        const group = card.closest('.pano-hotspot-group'); if (!group) return;
        const data = readPanorama(card), noTitle = group.querySelector('[data-group-untitled]'), noGeo = group.querySelector('[data-group-nogeo]');
        if (noTitle) noTitle.hidden = data.title.trim() !== '';
        if (noGeo) noGeo.hidden = data.latitude.trim() !== '' && data.longitude.trim() !== '';
    };

    // --- Panorama: Custom Node ID (validasi langsung + isi dari judul)
    const CUSTOM_ID_PATTERN = /^[A-Za-z0-9_-]{1,100}$/;
    const validateCustomIds = () => {
        const cards = panoramaCards(), used = new Map(), nodeIds = new Set(cards.map(card => lower(card.dataset.panoramaNodeId)));
        cards.forEach(card => { const value = lower(card.querySelector('[data-panorama-field="customNodeId"]').value); if (value) used.set(value, (used.get(value) || 0) + 1); });
        let invalid = 0;
        cards.forEach(card => {
            const input = card.querySelector('[data-panorama-field="customNodeId"]'), hint = card.querySelector('[data-custom-id-hint]'), value = input.value.trim(), key = lower(value);
            let message = 'Huruf, angka, tanda - dan _. Harus unik.', state = '';
            if (value && !CUSTOM_ID_PATTERN.test(value)) { message = 'Hanya huruf, angka, tanda - dan _ (tanpa spasi).'; state = 'error'; }
            else if (value && used.get(key) > 1) { message = 'ID ini dipakai lebih dari satu panorama.'; state = 'error'; }
            else if (value && nodeIds.has(key) && key !== lower(card.dataset.panoramaNodeId)) { message = 'Sama dengan Node ID panorama lain.'; state = 'error'; }
            else if (value) { message = 'ID valid dan unik.'; state = 'ok'; }
            hint.textContent = message; hint.dataset.state = state;
            input.setAttribute('aria-invalid', state === 'error' ? 'true' : 'false');
            card.classList.toggle('has-error', state === 'error'); if (state === 'error') invalid++;
        });
        return invalid;
    };
    const slugify = value => String(value || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 60).replace(/-+$/, '');
    const syncPanoramaLabels = card => {
        const data = readPanorama(card), title = data.title.trim() || 'Panorama ' + data.nodeId;
        refreshPanoramaFlags(card);
        const group = document.querySelector('[data-hotspot-group="'+CSS.escape(data.nodeId)+'"]');
        if (group) { group.querySelector('[data-group-title]').textContent = title; group.querySelector('[data-group-ids]').textContent = data.nodeId + (data.customNodeId.trim() ? ' · ' + data.customNodeId.trim() : ''); }
        const pickerItem = picker.querySelector('[data-pick-node="'+CSS.escape(data.nodeId)+'"]');
        if (pickerItem) { pickerItem.querySelector('[data-picker-title]').textContent = title; pickerItem.querySelector('[data-picker-ids]').textContent = data.nodeId + (data.customNodeId.trim() ? ' · ' + data.customNodeId.trim() : ''); }
        hotspotEditor.querySelectorAll('[data-hs-target-select]').forEach(input => {
            if (input.value === data.nodeId) updateTargetThumb(input.closest('[data-hs-target]'));
        });
    };
    const updatePanoramaMapLink = card => { refreshPanoramaFlags(card); const lat=card.querySelector('[data-panorama-field="latitude"]').value.trim(),lng=card.querySelector('[data-panorama-field="longitude"]').value.trim(),link=card.querySelector('[data-open-panorama-map]');if(!link)return;if(lat&&lng){link.href='https://www.openstreetmap.org/?mlat='+encodeURIComponent(lat)+'&mlon='+encodeURIComponent(lng)+'#map=17/'+encodeURIComponent(lat)+'/'+encodeURIComponent(lng);link.hidden=false;}else{link.href='#';link.hidden=true;} };
    hotspotEditor.addEventListener('input', event => {
        const card = event.target.closest('[data-panorama-node-id]'); if (!card) return;
        if (event.target.matches('[data-panorama-field="customNodeId"]')) validateCustomIds();
        if (event.target.matches('[data-panorama-field="title"],[data-panorama-field="customNodeId"]')) syncPanoramaLabels(card);
        if (event.target.matches('[data-panorama-field="latitude"],[data-panorama-field="longitude"]')) updatePanoramaMapLink(card);
    });
    hotspotEditor.addEventListener('click', event => {
        const card = event.target.closest('[data-panorama-node-id]'); if (!card) return;
        const fromTitle = event.target.closest('[data-custom-from-title]');
        if (fromTitle) {
            const titleInput = card.querySelector('[data-panorama-field="title"]'), input = card.querySelector('[data-panorama-field="customNodeId"]');
            const base = slugify(titleInput.value);
            if (!base) { flash('Isi judul panorama dulu, lalu klik "Dari judul".', 'error'); titleInput.focus(); return; }
            const taken = new Set(panoramaCards().filter(other => other !== card).flatMap(other => [lower(other.querySelector('[data-panorama-field="customNodeId"]').value), lower(other.dataset.panoramaNodeId)]));
            let candidate = base, suffix = 2; while (taken.has(candidate)) candidate = base + '-' + suffix++;
            input.value = candidate; input.dispatchEvent(new Event('input', {bubbles:true})); input.focus();
            return;
        }
        const geoButton = event.target.closest('[data-set-panorama-geo]');
        if (geoButton) {
            if (!navigator.geolocation) { flash('Browser tidak mendukung geolocation.', 'error'); return; }
            const geoLabel = geoButton.querySelector('.pe-btn-label'); geoButton.disabled = true; geoLabel.textContent = 'Mencari lokasi…';
            navigator.geolocation.getCurrentPosition(position => {
                card.querySelector('[data-panorama-field="latitude"]').value = position.coords.latitude.toFixed(7);
                card.querySelector('[data-panorama-field="longitude"]').value = position.coords.longitude.toFixed(7);
                updatePanoramaMapLink(card); geoButton.disabled = false; geoLabel.textContent = 'Pakai lokasi saya'; refreshDirty();
            }, error => { geoButton.disabled = false; geoLabel.textContent = 'Pakai lokasi saya'; flash('Lokasi gagal diambil: ' + error.message, 'error'); }, {enableHighAccuracy:true, timeout:10000, maximumAge:0});
        }
    });

    // --- Preview 360° panorama (klik thumbnail)
    const preview = document.getElementById('panoPreview');
    document.body.appendChild(preview);
    const previewFrame = document.getElementById('panoPreviewFrame');
    const previewImage = document.getElementById('panoPreviewImage');
    const previewStatus = document.getElementById('panoPreviewStatus');
    const previewTitleInput = document.getElementById('panoPreviewTitleInput');
    const previewTourUrl = cmsPageData.previewTourUrl;
    let previewCard = null, previewFrameState = 'idle', previewReadyTimer = 0;
    const previewList = () => { const visible = panoramaCards().filter(card => !card.closest('.pano-hotspot-group')?.hidden); return visible.length ? visible : panoramaCards(); };
    const previewPlayer = () => { try { return previewFrame.contentWindow?.pano || null; } catch (_) { return null; } };
    // Sembunyikan skin, layar pembuka, dan suara tur di dalam preview.
    const quietPreviewFrame = () => {
        // Mode atur arah: hanya lapisan penutup yang dibuang; kontrol mouse Pano2VR (divSkin) tetap hidup.
        const aiming = preview.dataset.mode === 'aim';
        try {
            const doc = previewFrame.contentDocument, player = previewPlayer();
            doc?.querySelectorAll('[id$="skin-overlay"],[id$="skin-boot-cover"]').forEach(element => element.remove());
            if (!aiming && player?.divSkin) { player.divSkin.style.display = 'none'; player.divSkin.style.pointerEvents = 'none'; }
            const skin = previewFrame.contentWindow?.skin; if (skin?.divSkin) skin.divSkin.style.display = 'none';
            player?.mute?.('_all');
            doc?.querySelectorAll('audio').forEach(media => { media.muted = true; });
        } catch (_) {}
    };
    const showPreviewReady = () => {
        clearTimeout(previewReadyTimer);
        previewReadyTimer = setTimeout(() => { previewFrame.classList.add('ready'); previewStatus.hidden = true; }, 700);
    };
    const openNodeInPreview = node => {
        const player = previewPlayer(); if (!player) return;
        try { player.openNext('{' + node + '}'); player.setLocked?.(false); } catch (_) {}
        quietPreviewFrame(); showPreviewReady();
        // Mode atur arah: panorama baru mengganti sudut → terapkan ulang arah tersimpan.
        if (preview.dataset.mode === 'aim') { aimSeeked = false; aimEnableInteraction(); }
    };
    const loadPreviewNode = node => {
        if (!previewTourUrl) { previewStatus.textContent = 'URL tur tidak ditemukan — menampilkan thumbnail.'; previewStatus.hidden = false; return; }
        previewStatus.textContent = 'Memuat 360°…'; previewStatus.hidden = false;
        if (previewFrameState === 'ready') { openNodeInPreview(node); return; }
        if (previewFrameState === 'loading') return; // node terbaru dipakai saat player siap
        previewFrameState = 'loading';
        const started = Date.now();
        previewFrame.onload = () => {
            const wait = () => {
                const player = previewPlayer();
                if (!player) {
                    if (Date.now() - started > 20000) { previewFrameState = 'idle'; previewStatus.textContent = 'Preview 360° gagal dimuat — menampilkan thumbnail.'; return; }
                    setTimeout(wait, 150); return;
                }
                try {
                    const doc = previewFrame.contentDocument;
                    const observer = new MutationObserver(quietPreviewFrame);
                    observer.observe(doc.documentElement, {childList:true});
                    if (doc.body) observer.observe(doc.body, {childList:true});
                } catch (_) {}
                previewFrameState = 'ready';
                if (previewCard) openNodeInPreview(previewCard.dataset.panoramaNodeId);
            };
            wait();
        };
        previewFrame.src = previewTourUrl + (previewTourUrl.includes('?') ? '&' : '?') + 'cms_target_view=1#' + encodeURIComponent(node);
    };
    const renderPreview = card => {
        previewCard = card;
        const data = readPanorama(card), list = previewList(), index = list.indexOf(card);
        const title = data.title.trim() || 'Panorama ' + data.nodeId;
        document.getElementById('panoPreviewTitle').textContent = title;
        document.getElementById('panoPreviewMeta').textContent = data.nodeId + (data.customNodeId.trim() ? ' · ' + data.customNodeId.trim() : '') + (data.latitude.trim() && data.longitude.trim() ? ' · ' + data.latitude.trim() + ', ' + data.longitude.trim() : '');
        document.getElementById('panoPreviewCount').textContent = (index + 1) + ' / ' + list.length;
        const thumb = card.closest('.pano-hotspot-group')?.querySelector('.pano-group-thumb img');
        if (thumb) { previewImage.src = thumb.currentSrc || thumb.src; previewImage.hidden = false; } else { previewImage.removeAttribute('src'); previewImage.hidden = true; }
        document.getElementById('panoPreviewOpen').href = previewTourUrl ? previewTourUrl + '#' + encodeURIComponent(data.nodeId) : '#';
        previewTitleInput.value = data.title;
        const hotspotTarget = document.getElementById('panoPreviewHotspots'), hotspotTotal = card.closest('.pano-hotspot-group')?.querySelectorAll('.pano-edit-card').length || 0;
        hotspotTarget.textContent = hotspotTotal ? 'Lihat ' + hotspotTotal + ' hotspot →' : 'Belum ada hotspot';
        hotspotTarget.disabled = hotspotTotal === 0;
        preview.querySelectorAll('[data-preview-step]').forEach(button => { button.hidden = list.length < 2; });
        if (previewFrameState !== 'ready') previewFrame.classList.remove('ready');
        loadPreviewNode(data.nodeId);
    };
    const openPreview = card => {
        if (!card) return;
        preview.hidden = false; document.body.classList.add('modal-open');
        renderPreview(card);
        preview.querySelector('.pe-picker-x').focus({preventScroll:true});
    };
    const closePreview = () => {
        if (preview.hidden) return;
        if (preview.dataset.mode === 'aim') stopAimMode();
        preview.hidden = true; document.body.classList.remove('modal-open');
        try { previewPlayer()?.mute?.('_all'); } catch (_) {}
        const card = previewCard; previewCard = null;
        card?.querySelector('[data-preview-node]')?.focus({preventScroll:true});
    };
    const stepPreview = delta => {
        const list = previewList(); if (list.length < 2 || !previewCard) return;
        const index = list.indexOf(previewCard);
        renderPreview(list[(index + delta + list.length) % list.length]);
    };
    hotspotEditor.addEventListener('click', event => {
        const thumb = event.target.closest('.pano-group-thumb[data-preview-node]'); if (!thumb) return;
        event.preventDefault(); // jangan buka/tutup accordion
        openPreview(document.querySelector('[data-panorama-node-id="' + CSS.escape(thumb.dataset.previewNode) + '"]'));
    });
    preview.addEventListener('click', event => {
        if (event.target.closest('[data-preview-close]')) { closePreview(); return; }
        const step = event.target.closest('[data-preview-step]'); if (step) stepPreview(Number(step.dataset.previewStep));
    });
    previewTitleInput.addEventListener('input', () => {
        if (!previewCard) return;
        const input = previewCard.querySelector('[data-panorama-field="title"]');
        input.value = previewTitleInput.value; input.dispatchEvent(new Event('input', {bubbles:true}));
        document.getElementById('panoPreviewTitle').textContent = previewTitleInput.value.trim() || 'Panorama ' + previewCard.dataset.panoramaNodeId;
    });
    previewTitleInput.addEventListener('keydown', event => { if (event.key === 'Enter') { event.preventDefault(); stepPreview(1); previewTitleInput.focus(); previewTitleInput.select(); } });
    document.getElementById('panoPreviewHotspots').addEventListener('click', () => {
        const card = previewCard; closePreview();
        const group = card?.closest('.pano-hotspot-group'); if (!group) return;
        group.hidden = false; group.open = true; group.scrollIntoView({behavior:'smooth', block:'start'});
    });
    document.addEventListener('keydown', event => {
        if (preview.hidden) return;
        if (event.key === 'Escape') { closePreview(); return; }
        if (event.target === previewTitleInput) return;
        if (preview.dataset.mode === 'aim') return; // arah: jangan pindah panorama
        if (event.key === 'ArrowLeft') { event.preventDefault(); stepPreview(-1); }
        if (event.key === 'ArrowRight') { event.preventDefault(); stepPreview(1); }
    });

    // --- Atur arah hotspot (pan/tilt/fov) memakai pemutar 360° yang sama
    let aimInput = null, aimFrame = 0, aimSeeked = false;
    const aimBar = document.getElementById('panoAimBar');
    const aimLive = document.getElementById('panoAimLive');
    const aimValues = () => { const player = previewPlayer(); return {pan:Number(player?.getPan?.()||0), tilt:Number(player?.getTilt?.()||0), fov:Number(player?.getFov?.()||70)}; };
    const aimFormat = value => value.pan.toFixed(2) + '/' + value.tilt.toFixed(2) + '/' + value.fov.toFixed(2);
    function stopAimMode() {
        cancelAnimationFrame(aimFrame); aimFrame = 0; aimInput = null; aimSeeked = false;
        delete preview.dataset.mode;
        if (aimBar) aimBar.hidden = true;
        try { previewFrame.contentDocument?.getElementById('cms-aim-style')?.remove(); } catch (_) {}
    }
    const aimRefresh = () => {
        if (preview.dataset.mode !== 'aim') return;
        const player = previewPlayer();
        if (player && !aimSeeked) {
            // Terapkan arah tersimpan supaya pengguna mulai dari sudut lama.
            aimSeeked = true;
            const parts = String(aimInput?.value || '').split('/').map(Number);
            if (parts.length === 3 && parts.every(Number.isFinite)) {
                try { player.setPan?.(parts[0]); player.setTilt?.(parts[1]); player.setFov?.(parts[2]); } catch (_) {}
            }
            aimEnableInteraction();
        }
        const value = aimValues();
        if (aimLive) aimLive.textContent = 'Pan ' + value.pan.toFixed(1) + '° · Tilt ' + value.tilt.toFixed(1) + '° · FoV ' + value.fov.toFixed(1) + '°';
        aimFrame = requestAnimationFrame(aimRefresh);
    };
    const aimEnableInteraction = () => {
        try {
            const player = previewPlayer(), control = player?.control || player?.divSkin || null;
            // quietPreviewFrame() menyembunyikan divSkin; di mode arah div itu yang menerima geseran mouse.
            if (player?.divSkin?.style) { player.divSkin.style.display = ''; player.divSkin.style.pointerEvents = 'auto'; }
            if (control && !control.id) control.id = 'cms-aim-control';
            const controlSel = control ? '#' + control.id : '#hotspots';
            const frameDocument = previewFrame.contentDocument;
            if (frameDocument && !frameDocument.getElementById('cms-aim-style')) {
                // Semua lapisan HUD (di dalam maupun di luar #container, termasuk yang ditempel ke body)
                // disembunyikan lewat CSS; canvas + lapisan kontrol tetap terlihat & bisa digeser.
                const style = frameDocument.createElement('style'); style.id = 'cms-aim-style';
                style.textContent = 'html>*:not(body){display:none!important}'
                    + 'body>*:not(#container){display:none!important}'
                    + '#container *{visibility:hidden!important}'
                    + '#container canvas,#container canvas *{visibility:visible!important}'
                    + controlSel + '{visibility:visible!important;display:block!important;cursor:crosshair}'
                    + controlSel + '>*{visibility:hidden!important}';
                (frameDocument.head || frameDocument.documentElement).appendChild(style);
            }
            try { player?.stopAutorotate?.(); } catch (_) {}
        } catch (_) {}
    };
    const startAim = card => {
        const input = card.querySelector('[data-pano-field="target"]'); if (!input) return;
        if (card.querySelector('[data-hs-pane="pano"]')?.hidden) { cmsToast('Ubah jenis tujuan ke Panorama dulu untuk mengatur arah pandang.'); return; }
        const target = card.querySelector('[data-hs-target-select]')?.value?.trim() || '';
        if (!target) { cmsToast('Pilih panorama tujuan dulu sebelum mengatur arah pandang.'); return; }
        const targetCard = document.querySelector('[data-panorama-node-id="' + CSS.escape(target) + '"]');
        if (!targetCard) { cmsToast('Panorama tujuan tidak ditemukan di daftar panorama.'); return; }
        aimInput = input; aimSeeked = false;
        preview.dataset.mode = 'aim'; // set sebelum openPreview agar iframe tidak ditutup skin-mode
        preview.querySelectorAll('[data-preview-step]').forEach(button => { button.hidden = true; });
        aimBar.hidden = false;
        openPreview(targetCard);
        cancelAnimationFrame(aimFrame); aimRefresh();
    };
    hotspotEditor.addEventListener('click', event => {
        const button = event.target.closest('[data-hs-aim]'); if (!button) return;
        startAim(button.closest('.pano-edit-card'));
    });
    // Tombol "Simpan arah" merah muda (menggantikan yang hijau, hanya untuk template yang punya setup.json): simpan arah + pano.xml, lalu jalankan aksi setup template
    // (mis. perbarui versi pano.xml di index.html agar browser memuat view baru).
    const runTourSetup = async verify => {
        const response = await fetch('api.php?action=tour-setup', {method:'POST', headers:{'Content-Type':'application/json'}, body:JSON.stringify({csrf:cmsPageData.csrf, id_lokasi:cmsPageData.auditId, verify})});
        const result = await response.json();
        if (!response.ok || !result.success) throw new Error(result.message || 'Setup gagal.');
        return result.message;
    };
    document.getElementById('panoAimSetup')?.addEventListener('click', async event => {
        const button = event.currentTarget; if (!aimInput || button.disabled) return;
        const aimCard = aimInput.closest('.pano-edit-card'), want = aimFormat(aimValues());
        const verify = {nodeId:aimCard?.dataset.nodeId, id:aimCard?.dataset.hotspotId, target:want};
        aimInput.value = want;
        aimInput.dispatchEvent(new Event('input', {bubbles:true}));
        closePreview();
        button.disabled = true;
        try {
            refreshDirty();   // event input baru dihitung di frame berikutnya; hitung sekarang agar savePano melihat arah baru
            await savePano();   // menyimpan semua perubahan pano.xml (termasuk arah ini)
            if (dirtyCount > 0 || saving) throw new Error('arah belum tersimpan ke pano.xml (lihat pesan di atas). Setup dibatalkan.');   // gagal/validasi: pesan sudah ditampilkan savePano, jangan lanjut Setup
            flash('Menjalankan setup…', 'busy');
            const message = await runTourSetup(verify);
            flash('✓ Arah disimpan. ' + message, 'success'); hideTimer = setTimeout(() => { if (!dirtyCount && !saving) saveBar.classList.remove('visible'); }, 6000);
        } catch (error) { flash('Gagal: ' + error.message, 'error'); }
        finally { button.disabled = false; }
    });
    document.getElementById('panoAimSave')?.addEventListener('click', () => {
        if (!aimInput) return;
        aimInput.value = aimFormat(aimValues());
        aimInput.dispatchEvent(new Event('input', {bubbles:true}));
        closePreview();
    });
    document.getElementById('panoAimCancel')?.addEventListener('click', () => closePreview());

    // --- Terjemahan
    let activeTranslationFilter = 'all';
    const refreshTranslationRow = row => {
        const emptyFields = Array.from(row.querySelectorAll('textarea[data-translation-index]:not([hidden])')).filter(field => !field.value.trim());
        row.classList.toggle('needs-translation', emptyFields.length > 0);
        row.querySelectorAll('.translation-fields label').forEach(label => label.classList.toggle('empty-translation', !label.querySelector('textarea').value.trim()));
        let warning = row.querySelector('.translation-warning');
        if (emptyFields.length > 0 && !warning) { warning=document.createElement('span');warning.className='translation-warning';row.querySelector('.translation-source').after(warning); }
        if (warning) { warning.textContent='! '+emptyFields.length+' bahasa kosong';warning.hidden=emptyFields.length===0; }
        row.hidden=activeTranslationFilter==='missing'&&emptyFields.length===0;
        syncTranslationCounters();
    };
    document.querySelectorAll('[data-translation-filter]').forEach(button=>button.addEventListener('click',()=>{
        document.querySelectorAll('[data-translation-filter]').forEach(item=>item.classList.remove('active'));button.classList.add('active');activeTranslationFilter=button.dataset.translationFilter;
        translationRows().forEach(refreshTranslationRow);
    }));
    document.getElementById('panoTranslationEditor')?.addEventListener('input',event=>{if(event.target.matches('[data-translation-index]'))refreshTranslationRow(event.target.closest('.translation-row'));});
    // Terjemahan otomatis: tombol ✦ per baris dan tombol besar "Terjemahkan Semua" (dengan indikator progres).
    const translateLanguages = cmsPageData.panoLanguages;
    const translateTargets = cmsPageData.panoTranslateTargets;
    const translateRowFields = async row => {
        const source = row.dataset.source; let filled = 0;
        for (const field of row.querySelectorAll('[data-translation-index]')) {
            if (field.value.trim()) continue;
            const language = translateLanguages[Number(field.dataset.translationIndex)], target = translateTargets[language] || language;
            field.value = await cmsTranslateKeepingLinks(source, text => cmsTranslateRemote(text, target));
            filled++;
        }
        refreshTranslationRow(row); return filled;
    };
    document.querySelectorAll('[data-translate-pano]').forEach(function(button) {
        button.addEventListener('click', async function() {
            const row = button.closest('.translation-row');
            button.disabled = true; button.classList.add('is-loading'); row.classList.add('is-translating');
            try { await translateRowFields(row); }
            catch (error) { cmsToast('Auto translate gagal: ' + error.message); }
            finally { button.disabled = false; button.classList.remove('is-loading'); row.classList.remove('is-translating'); refreshTranslationRow(row); refreshDirty(); refreshTranslateAll(); }
        });
    });
    const translateAllButton = document.getElementById('translateAllPano');
    const translateAllLabel = translateAllButton?.querySelector('.ta-label');
    let translateAllRunning = false, translateAllReset = 0;
    const pendingTranslationRows = () => translationRows().filter(row => Array.from(row.querySelectorAll('[data-translation-index]')).some(field => !field.value.trim()));
    function setTranslateAllProgress(done, total) {
        translateAllButton.style.setProperty('--p', total ? (done / total * 100).toFixed(1) + '%' : '0%');
        translateAllLabel.textContent = 'Menerjemahkan… ' + done + '/' + total;
    }
    function refreshTranslateAll() {
        if (!translateAllButton || translateAllRunning) return;
        clearTimeout(translateAllReset);
        const pending = pendingTranslationRows().length;
        translateAllButton.style.setProperty('--p', '0%');
        translateAllButton.dataset.state = pending ? 'idle' : 'complete';
        translateAllButton.disabled = pending === 0;
        translateAllLabel.textContent = pending ? 'Terjemahkan Semua (' + pending + ')' : '\u2713 Semua sudah diterjemahkan';
        const missingFilter = document.querySelector('[data-translation-filter="missing"]');
        if (missingFilter) missingFilter.textContent = 'Belum Diisi (' + translationRows().filter(row => row.classList.contains('needs-translation')).length + ')';
    }
    translateAllButton?.addEventListener('click', async () => {
        if (translateAllRunning) return;
        const queue = pendingTranslationRows(), total = queue.length; if (!total) return;
        translateAllRunning = true; translateAllButton.disabled = true; translateAllButton.dataset.state = 'running';
        let finished = 0, failed = 0, failReason = ''; setTranslateAllProgress(0, total);
        const worker = async () => {
            while (queue.length) {
                const row = queue.shift(), rowButton = row.querySelector('[data-translate-pano]');
                rowButton?.classList.add('is-loading'); row.classList.add('is-translating');
                try { await translateRowFields(row); } catch (error) { failed++; failReason ||= String(error?.message || ''); }
                rowButton?.classList.remove('is-loading'); row.classList.remove('is-translating');
                finished++; setTranslateAllProgress(finished, total); refreshDirty();
            }
        };
        await Promise.all([worker(), worker(), worker()]);
        translateAllRunning = false; translateAllButton.disabled = false;
        translateAllButton.style.setProperty('--p', '100%');
        translateAllButton.dataset.state = failed ? 'partial' : 'finished';
        translateAllLabel.textContent = failed ? 'Selesai, ' + failed + ' gagal \u2014 klik untuk ulangi' : '\u2713 Selesai \u00b7 ' + total + ' teks diterjemahkan';
        flash(failed ? failed + ' teks gagal diterjemahkan' + (failReason ? ' (' + failReason + ')' : '') + '. Klik tombol lagi untuk mengulang yang kosong.' :'\u2713 Terjemahan selesai. Tekan Simpan pano.xml untuk menyimpan.', failed ? 'error' : 'success');
        if (!failed) celebrateStars(translateAllButton);
        translateAllReset = setTimeout(refreshTranslateAll, 5000);
    });
    document.getElementById('panoTranslationEditor')?.addEventListener('input', () => refreshTranslateAll());

    // ---- Angka "Terjemahan kosong" ikut berubah langsung; saat mencapai 0 angkanya "terbakar" (api), dan tombol memercikkan bintang.
    const warningCard = document.querySelector('.audit-summary .audit-warning');
    const warningValue = warningCard?.querySelector('strong');
    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    let shownWarnings = Number(warningValue?.textContent) || 0, warningFrame = 0;
    function countEmptyTranslations() {
        return translationRows().reduce((sum, row) => sum + Array.from(row.querySelectorAll('textarea[data-translation-index]:not([hidden])')).filter(field => !field.value.trim()).length, 0);
    }
    function setWarningBurning(on) {
        if (!warningCard) return;
        warningCard.classList.toggle('is-zero', on);
        let flame = warningCard.querySelector('.fire-icon');
        if (on && !flame) { flame = document.createElement('span'); flame.className = 'fire-icon'; flame.setAttribute('aria-hidden', 'true'); flame.textContent = '\uD83D\uDD25'; warningCard.append(flame); }
        if (!on) flame?.remove();
    }
    function igniteWarningCard() {
        setWarningBurning(true);
        if (reduceMotion || !warningCard) return;
        warningCard.classList.remove('ignite'); void warningCard.offsetWidth; warningCard.classList.add('ignite');
        const rect = warningCard.getBoundingClientRect();
        for (let i = 0; i < 14; i++) {
            const flame = document.createElement('span');
            flame.className = 'fire-particle'; flame.textContent = '\uD83D\uDD25';
            flame.style.left = (rect.left + 28 + Math.random() * 70) + 'px'; flame.style.top = (rect.top + 26 + Math.random() * 20) + 'px';
            flame.style.setProperty('--dx', ((Math.random() - .5) * 90).toFixed(0) + 'px'); flame.style.setProperty('--dy', (-(50 + Math.random() * 90)).toFixed(0) + 'px');
            flame.style.setProperty('--s', (.7 + Math.random() * .9).toFixed(2)); flame.style.animationDelay = (Math.random() * .35).toFixed(2) + 's';
            document.body.append(flame); flame.addEventListener('animationend', () => flame.remove(), {once:true});
        }
    }
    function syncTranslationCounters(immediate = false) {
        const total = countEmptyTranslations();
        const missingFilter = document.querySelector('[data-translation-filter="missing"]');
        if (missingFilter) missingFilter.textContent = 'Belum Diisi (' + translationRows().filter(row => row.classList.contains('needs-translation')).length + ')';
        if (!warningValue || total === shownWarnings) return;
        cancelAnimationFrame(warningFrame);
        const from = shownWarnings;
        if (immediate || reduceMotion) { warningValue.textContent = shownWarnings = total; setWarningBurning(total === 0); return; }
        if (total > 0) setWarningBurning(false);
        const start = performance.now(), duration = Math.min(1100, 300 + Math.abs(from - total) * 16);
        const step = now => {
            const t = Math.min(1, (now - start) / duration), eased = 1 - Math.pow(1 - t, 3);
            shownWarnings = Math.round(from + (total - from) * eased); warningValue.textContent = shownWarnings;
            if (t < 1) warningFrame = requestAnimationFrame(step);
            else { shownWarnings = total; warningValue.textContent = total; if (total === 0) igniteWarningCard(); }
        };
        warningFrame = requestAnimationFrame(step);
    }
    function celebrateStars(button) {
        if (reduceMotion || !button) return;
        const rect = button.getBoundingClientRect(), glyphs = ['\u2726', '\u2727', '\u2605', '\u2736'], colors = ['#fde047', '#ffffff', '#c4b5fd', '#f9a8d4', '#86efac'];
        for (let i = 0; i < 22; i++) {
            const star = document.createElement('span'), angle = Math.random() * Math.PI * 2, distance = 50 + Math.random() * 90;
            star.className = 'sparkle-particle'; star.textContent = glyphs[i % glyphs.length]; star.style.color = colors[i % colors.length];
            star.style.left = (rect.left + rect.width / 2 + (Math.random() - .5) * rect.width * .8) + 'px'; star.style.top = (rect.top + rect.height / 2 + (Math.random() - .5) * rect.height * .6) + 'px';
            star.style.setProperty('--dx', (Math.cos(angle) * distance).toFixed(0) + 'px'); star.style.setProperty('--dy', (Math.sin(angle) * distance * .8).toFixed(0) + 'px');
            star.style.setProperty('--s', (.7 + Math.random() * 1.1).toFixed(2)); star.style.setProperty('--r', ((Math.random() - .5) * 240).toFixed(0) + 'deg'); star.style.animationDelay = (Math.random() * .25).toFixed(2) + 's';
            document.body.append(star); star.addEventListener('animationend', () => star.remove(), {once:true});
        }
    }
    syncTranslationCounters(true);
    refreshTranslateAll();

    // --- Simpan
    const savePano = async () => {
        if (saving) return;
        const invalid = validateCustomIds();
        if (invalid) {
            flash(invalid + ' Custom Node ID belum valid. Perbaiki dulu sebelum menyimpan.', 'error');
            showEditorTab('main'); hotspotSearch.value = ''; hotspotFilter = 'all';
            document.querySelectorAll('[data-hotspot-filter]').forEach(item => item.classList.toggle('active', item.dataset.hotspotFilter === 'all')); setPanoKind('all');
            const first = document.querySelector('.pe-pano-data.has-error'), firstGroup = first?.closest('.pano-hotspot-group'); if (firstGroup) { firstGroup.hidden = false; firstGroup.open = true; }
            first?.scrollIntoView({behavior:'smooth', block:'center'}); first?.querySelector('[data-panorama-field="customNodeId"]').focus({preventScroll:true});
            return;
        }
        if (dirtyCount === 0) { flash('Tidak ada perubahan untuk disimpan.'); hideTimer = setTimeout(() => saveBar.classList.remove('visible'), 2000); return; }
        saving = true; panoSaveButton.disabled = saveBottom.disabled = true; flash('Menyimpan pano.xml…', 'busy');
        const hotspots = hotspotCards().map(readHotspot), panoramas = panoramaCards().map(readPanorama);
        const translations = {}; translationRows().forEach(row => { translations[row.dataset.source] = readTranslation(row); });
        try {
            const response = await fetch('save-pano.php', {method:'POST', headers:{'Content-Type':'application/json'}, body:JSON.stringify({csrf:cmsPageData.csrf, id_lokasi:cmsPageData.auditId, hotspots, translations, panoramas})});
            const result = await response.json();
            if (!response.ok || !result.success) throw new Error(result.message || 'Gagal menyimpan.');
            removeDeletedHotspots(); takeBaseline(); saving = false; refreshDirty();
            flash('✓ ' + result.message, 'success');
            hideTimer = setTimeout(() => { if (!dirtyCount && !saving) saveBar.classList.remove('visible'); }, 3500);
        } catch (error) {
            saving = false; panoSaveButton.disabled = saveBottom.disabled = dirtyCount === 0;
            flash('Gagal: ' + error.message, 'error');
        }
    };
    panoSaveButton.addEventListener('click', savePano);
    saveBottom.addEventListener('click', savePano);
    document.getElementById('panoDiscard').addEventListener('click', () => {
        if (!dirtyCount || !confirm('Batalkan ' + dirtyCount + ' perubahan yang belum disimpan?')) return;
        allowEditorNavigation = true; window.cmsPanoEditorDirty = false; location.reload();
    });
    document.addEventListener('keydown', event => {
        if ((event.ctrlKey || event.metaKey) && !event.altKey && event.key.toLowerCase() === 's') { event.preventDefault(); savePano(); }
    });
    window.addEventListener('beforeunload', event => { if (window.cmsPanoEditorDirty && !allowEditorNavigation) { event.preventDefault(); event.returnValue = ''; } });

    // --- Mulai
    hotspotCards().forEach(refreshHotspotState); refreshGroupCounts(); validateCustomIds();
    takeBaseline(); refreshDirty();
}

document.querySelectorAll('.tab').forEach(function (button) {
    button.addEventListener('click', function () {
        document.querySelectorAll('.tab, .language-panel').forEach(function (element) { element.classList.remove('active'); });
        button.classList.add('active');
        document.querySelector('[data-panel="' + button.dataset.tab + '"]').classList.add('active');
    });
});

const translateButton = document.getElementById('autoTranslate');
const locationCategory = document.getElementById('locationCategory');
if (locationCategory) {
    let previousCategory = locationCategory.value;
    const categoryModal=document.getElementById('categoryCreateModal'),categoryInput=document.getElementById('newLocationCategory'),categoryError=document.getElementById('categoryCreateError'),categorySave=document.getElementById('saveLocationCategory');
    const closeCategoryModal=()=>{categoryModal.classList.remove('open');categoryModal.setAttribute('aria-hidden','true');document.body.classList.remove('modal-open');locationCategory.value=previousCategory;categoryError.hidden=true;};
    const openCategoryModal=()=>{categoryInput.value='';categoryError.hidden=true;categoryModal.classList.add('open');categoryModal.setAttribute('aria-hidden','false');document.body.classList.add('modal-open');setTimeout(()=>categoryInput.focus(),60);};
    document.querySelectorAll('[data-close-category-create]').forEach(item=>item.addEventListener('click',closeCategoryModal));
    locationCategory.addEventListener('focus',()=>{if(locationCategory.value!=='__add__')previousCategory=locationCategory.value;});
    locationCategory.addEventListener('change',()=>{
        if(locationCategory.value!=='__add__'){previousCategory=locationCategory.value;return;}
        openCategoryModal();
    });
    categorySave.addEventListener('click',async()=>{const label=categoryInput.value.trim();if(!label){categoryError.textContent='Nama kategori wajib diisi.';categoryError.hidden=false;return;}categorySave.disabled=true;try{const response=await fetch('project-category.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({csrf:cmsPageData.csrf,label})});const result=await response.json();if(!response.ok||!result.success)throw new Error(result.message||'Kategori gagal ditambahkan.');const addOption=locationCategory.querySelector('[value="__add__"]');locationCategory.insertBefore(new Option(result.label,result.slug,true,true),addOption);previousCategory=result.slug;categoryModal.classList.remove('open');categoryModal.setAttribute('aria-hidden','true');document.body.classList.remove('modal-open');}catch(error){categoryError.textContent=error.message;categoryError.hidden=false;}finally{categorySave.disabled=false;}});
    categoryInput.addEventListener('keydown',event=>{if(event.key==='Enter'){event.preventDefault();categorySave.click();}});
}
if (translateButton) {
    translateButton.addEventListener('click', async function () {
        const sourceLocation = document.querySelector('[name="lokasi[id]"]').value.trim();
        const sourceWelcome = document.querySelector('[name="welcomeText[id]"]').value.trim();
        if (!sourceLocation && !sourceWelcome) {
            cmsToast('Isi teks bahasa Indonesia terlebih dahulu.');
            return;
        }
        const targets = cmsPageData.otherTranslateTargets;
        const originalText = translateButton.textContent;
        const translateText = (text, targetLanguage) => cmsTranslateRemote(text, targetLanguage);
        translateButton.disabled = true;
        try {
            for (const [fieldCode, apiCode] of Object.entries(targets)) {
                translateButton.textContent = 'Menerjemahkan ke ' + fieldCode.toUpperCase() + '…';
                for (const [field, text] of [['lokasi', sourceLocation], ['welcomeText', sourceWelcome]]) {
                    if (!text) continue;
                    const target = document.querySelector('[name="' + field + '[' + fieldCode + ']"]');
                    target.value = await cmsTranslateKeepingLinks(text, part => translateText(part, apiCode));
                    // nilai yang diisi lewat kode tidak memicu event: beri tahu penjaga perubahan agar tombol Simpan aktif
                    target.dispatchEvent(new Event('input', { bubbles: true }));
                }
            }
            document.querySelector('[data-tab="en"]').click();
        } catch (error) {
            cmsToast('Auto translate gagal: ' + error.message);
        } finally {
            translateButton.disabled = false;
            translateButton.textContent = originalText;
        }
    });
}

const panoramaModal = document.getElementById('panoramaModal');
const panoramaGrid = document.getElementById('panoramaGrid');
const droneViewPicker = document.getElementById('droneViewPicker');
const droneViewFrame = document.getElementById('droneViewFrame');
let pendingDroneNode = '', pendingPickNodeId = '', droneViewTimer = 0, pickerMode = 'drone';
const pickerTitles = {drone: ['Pilih panorama drone', 'Arahkan target view drone'], start: ['Pilih panorama awal tur', 'Arahkan pandangan awal tur']};
const droneTourUrl = cmsPageData.previewTourUrl;
function droneFramePlayer() { try { return droneViewFrame?.contentWindow?.pano || null; } catch (_) { return null; } }
function droneViewValues() { const player=droneFramePlayer();return {pan:Number(player?.getPan?.()||0),tilt:Number(player?.getTilt?.()||0),fov:Number(player?.getFov?.()||70)}; }
function refreshDroneLiveView(){if(!droneViewPicker||droneViewPicker.hidden)return;const value=droneViewValues();document.getElementById('droneLiveView').textContent='Pan '+value.pan.toFixed(1)+'° · Tilt '+value.tilt.toFixed(1)+'° · FoV '+value.fov.toFixed(1)+'°';droneViewTimer=requestAnimationFrame(refreshDroneLiveView);}
document.querySelectorAll('.panorama-option').forEach(function (option) {
    option.addEventListener('click', function () {
        document.querySelectorAll('.panorama-option').forEach(item=>item.classList.remove('selected'));option.classList.add('selected');pendingDroneNode=option.dataset.nodeValue;pendingPickNodeId=option.dataset.nodeId||'';
        panoramaGrid.hidden=true;droneViewPicker.hidden=false;document.getElementById('panoramaTitle').textContent=pickerTitles[pickerMode][1];document.getElementById('droneViewLoading').hidden=false;
        droneViewFrame.src=droneTourUrl+(droneTourUrl.includes('?')?'&':'?')+'cms_target_view=1#'+encodeURIComponent(pendingDroneNode);
        droneViewFrame.onload=()=>{
            const wait=()=>{
                const player=droneFramePlayer();
                if(!player){setTimeout(wait,150);return;}
                try{
                    const frameDocument=droneViewFrame.contentDocument;
                    // Mode atur arah: hanya panorama yang tampil. Semua lapisan di atasnya (skin Jakarta, Smart Kit, onboarding,
                    // pin) disembunyikan lewat CSS di dalam iframe. PENTING: elemen kontrol mouse Pano2VR (player.control) adalah
                    // div skin/hotspot itu sendiri, jadi div-nya harus tetap tampil dan menerima mouse; yang disembunyikan hanya isinya.
                    const control=player.control||player.divSkin||null;
                    if(control&&!control.id)control.id='cms-pano-control';
                    const controlSel=control?'#'+(control.id||'hotspots'):'#hotspots';
                    if(frameDocument&&!frameDocument.getElementById('cms-target-view-style')){
                        const style=frameDocument.createElement('style');style.id='cms-target-view-style';
                        style.textContent='html>:not(head):not(body),body>:not(#container):not(script):not(link):not(style):not(noscript){display:none!important}'
                            +'#container #smt-pinlayer,#container #hotspottext{display:none!important}'
                            +controlSel+'>*{display:none!important}'
                            +controlSel+'{display:block!important;visibility:visible!important;pointer-events:auto!important;cursor:grab}'
                            +controlSel+':active{cursor:grabbing}';
                        (frameDocument.head||frameDocument.documentElement).appendChild(style);
                    }
                    const removeFrameOverlays=()=>{frameDocument?.getElementById('jakarta-skin-overlay')?.remove();frameDocument?.getElementById('jakarta-skin-boot-cover')?.remove();};
                    removeFrameOverlays();
                    if(frameDocument?.documentElement)new MutationObserver(removeFrameOverlays).observe(frameDocument.documentElement,{childList:true,subtree:true});
                    try{player.stopAutorotate?.();}catch(_){}
                    try{player.setLockedMouse?.(false);player.setLockedWheel?.(false);}catch(_){}
                    player.openNext('{'+pendingDroneNode+'}');
                    if(pickerMode==='start'&&pendingPickNodeId&&pendingPickNodeId===(document.getElementById('startNode')?.value||'')){
                        // panorama awal yang sedang dipilih: mulai dari arah yang tersimpan/dipilih, bukan dari arah bawaan node
                        const saved=['startPan','startTilt','startFov'].map(id=>Number(document.getElementById(id)?.value));
                        const restore=()=>{try{player.setPan(saved[0]);player.setTilt(saved[1]);player.setFov(saved[2]);}catch(_){}};
                        restore();setTimeout(restore,400);
                    }
                    player.setLocked?.(false);
                }catch(_){}
                document.getElementById('droneViewLoading').hidden=true;cancelAnimationFrame(droneViewTimer);refreshDroneLiveView();
            };
            wait();
        };
    });
});
function openPanoramaPicker(mode) {
    if (!panoramaModal) return;
    pickerMode = mode === 'start' ? 'start' : 'drone';   // tombol Drone memanggil tanpa argumen (atau dengan event): mode drone
    const pickerTitle = document.getElementById('panoramaTitle'); if (pickerTitle) pickerTitle.textContent = pickerTitles[pickerMode][0];
    const currentStart = document.getElementById('startNode')?.value || '', currentDrone = (document.getElementById('droneInput')?.value || '').trim();
    document.querySelectorAll('.panorama-option').forEach(option => option.classList.toggle('selected', pickerMode === 'start' ? option.dataset.nodeId === currentStart : option.dataset.nodeValue === currentDrone));
    panoramaModal.classList.add('open'); panoramaModal.setAttribute('aria-hidden', 'false'); document.body.classList.add('modal-open');
}
function closePanoramaPicker() {
    if (!panoramaModal) return;
    cancelAnimationFrame(droneViewTimer);if(droneViewFrame)droneViewFrame.src='';if(panoramaGrid)panoramaGrid.hidden=false;if(droneViewPicker)droneViewPicker.hidden=true;const title=document.getElementById('panoramaTitle');if(title)title.textContent=pickerTitles[pickerMode][0];
    panoramaModal.classList.remove('open'); panoramaModal.setAttribute('aria-hidden', 'true'); document.body.classList.remove('modal-open');
}
document.getElementById('droneViewBack')?.addEventListener('click',()=>{cancelAnimationFrame(droneViewTimer);droneViewFrame.src='';droneViewPicker.hidden=true;panoramaGrid.hidden=false;document.getElementById('panoramaTitle').textContent=pickerTitles[pickerMode][0];});
document.getElementById('saveDroneView')?.addEventListener('click',()=>{const value=droneViewValues();
    if(pickerMode==='start'){   // "Gunakan Arah Ini" untuk panorama awal: isi kolom tersembunyi, ditulis ke pano.xml saat data lokasi disimpan
        const startNode=document.getElementById('startNode');if(!startNode||!pendingPickNodeId)return;
        startNode.value=pendingPickNodeId;document.getElementById('startPan').value=(((value.pan+180)%360+360)%360-180).toFixed(2);document.getElementById('startTilt').value=value.tilt.toFixed(2);document.getElementById('startFov').value=value.fov.toFixed(2);document.getElementById('startDirty').value='1';
        startNode.dispatchEvent(new Event('input',{bubbles:true}));closePanoramaPicker();return;
    }
    document.getElementById('droneInput').value=pendingDroneNode;document.getElementById('dronePan').value=value.pan.toFixed(2);document.getElementById('droneTilt').value=value.tilt.toFixed(2);document.getElementById('droneFov').value=value.fov.toFixed(2);document.getElementById('droneViewSummary').textContent='Target view: pan '+value.pan.toFixed(1)+'° · tilt '+value.tilt.toFixed(1)+'° · FoV '+value.fov.toFixed(1)+'°';document.getElementById('droneInput').dispatchEvent(new Event('input',{bubbles:true}));closePanoramaPicker();});
document.getElementById('openPanoramaPicker')?.addEventListener('click', openPanoramaPicker);
document.querySelectorAll('[data-close-panorama]').forEach(function (element) { element.addEventListener('click', closePanoramaPicker); });
document.addEventListener('keydown', function (event) { if (event.key === 'Escape') closePanoramaPicker(); });

const voiceDatabase = cmsPageData.voiceDatabase;   // hanya lokasi terpilih (#voiceLocation berisi satu lokasi)
const oiDatabase = cmsPageData.oiDatabase;   // hanya lokasi terpilih (dipakai lewat oiDatabase[currentLocationId])
const detectedWebElements = cmsPageData.webElements;
const detectedObjectHotspots = cmsPageData.objectHotspots;
const oiPreviewBaseUrl = cmsPageData.oiPreviewBaseUrl;
const objectTourBaseUrl = cmsPageData.objectTourBaseUrl;
const currentLocationId = cmsPageData.locationId;
// projectUrl() is relative to the CMS page (for example ../dj-output/).
// Resolve it once because the URL constructor requires an absolute base URL.
const activeProjectBaseUrl = new URL(cmsPageData.projectBaseUrl, document.baseURI).href;
const activeAssetsDirectory = cmsPageData.assetsDirectory;
const voiceCsrf = cmsPageData.csrf;
const video360Form = document.getElementById('video360UploadForm');
if (video360Form) {
    const progress = document.getElementById('video360Progress');
    document.getElementById('launchVideo360Encoder')?.addEventListener('click', async event => {
        const button=event.currentTarget;button.disabled=true;progress.textContent='Menjalankan encoder desktop…';
        try { const body=new FormData();body.append('csrf',voiceCsrf);const response=await fetch('launch-video360-encoder.php',{method:'POST',body});const result=await response.json();if(!response.ok||!result.success)throw new Error(result.message||'Encoder gagal dijalankan.');progress.textContent=result.message;progress.className='voice-progress success'; }
        catch(error){progress.textContent=error.message;progress.className='voice-progress error';} finally {button.disabled=false;}
    });
    video360Form.addEventListener('submit', async event => {
        event.preventDefault();
        const button = video360Form.querySelector('[type="submit"]');
        const singleFiles = document.getElementById('video360Files').files;
        if (!singleFiles.length) { progress.textContent = 'Pilih satu video sumber.'; progress.className = 'voice-progress error'; return; }
        button.disabled = true; progress.textContent = 'Mengunggah video sumber…'; progress.className = 'voice-progress';
        try {
            const response = await fetch('upload-video360.php', {method:'POST', body:new FormData(video360Form)});
            const result = await response.json();
            if (!response.ok || !result.success) throw new Error(result.message || 'Upload gagal.');
            progress.textContent = result.message; progress.className = 'voice-progress success';
            setTimeout(() => location.reload(), 900);
        } catch (error) { progress.textContent = error.message; progress.className = 'voice-progress error'; button.disabled = false; }
    });
    const pollVideo360Convert = (id, card) => {
        const badge = card?.querySelector('[data-video360-status]');
        const btn = card?.querySelector('[data-video360-convert]');
        const tick = async () => {
            try {
                const res = await fetch('convert-video360.php?video_id=' + encodeURIComponent(id), {cache:'no-store'});
                const data = await res.json();
                if (!res.ok || !data.success) throw new Error(data.message || 'Gagal cek status.');
                const job = data.job || {};
                if (job.state === 'running') {
                    const pct = Number(job.pct || 0);
                    if (badge) { badge.className = 'media-status pending'; badge.textContent = 'Mengonversi MP4… ' + pct + '%'; }
                    progress.textContent = id + ': ' + (job.message || ('Mengonversi MP4… ' + pct + '%'));
                    progress.className = 'voice-progress';
                    setTimeout(tick, 2000);
                    return;
                }
                if (job.state === 'done') {
                    if (badge) { badge.className = 'media-status ready'; badge.textContent = 'Siap · MP4 Single'; }
                    progress.textContent = id + ': ' + (job.message || 'Konversi MP4 selesai.');
                    progress.className = 'voice-progress success';
                    setTimeout(() => location.reload(), 900);
                    return;
                }
                if (job.state === 'error') {
                    if (badge) { badge.className = 'media-status pending'; badge.textContent = 'Gagal convert'; }
                    if (btn) btn.disabled = false;
                    progress.textContent = id + ': ' + (job.error || job.message || 'Konversi gagal.');
                    progress.className = 'voice-progress error';
                }
            } catch (err) {
                if (btn) btn.disabled = false;
                progress.textContent = err.message;
                progress.className = 'voice-progress error';
            }
        };
        setTimeout(tick, 1500);
    };
    document.querySelectorAll('.video360-item[data-video360-running="1"]').forEach(card => {
        pollVideo360Convert(card.dataset.video360Id, card);
    });
    document.querySelectorAll('[data-video360-convert]').forEach(button => button.addEventListener('click', async () => {
        const id = button.dataset.video360Convert;
        const card = button.closest('.video360-item');
        const badge = card?.querySelector('[data-video360-status]');
        button.disabled = true;
        if (badge) { badge.className = 'media-status pending'; badge.textContent = 'Menyiapkan konversi…'; }
        progress.textContent = 'Memulai konversi MP4 H.264 untuk ' + id + '…'; progress.className = 'voice-progress';
        try {
            const body = new FormData(); body.append('csrf', voiceCsrf); body.append('video_id', id);
            const response = await fetch('convert-video360.php', {method:'POST', body});
            const result = await response.json();
            if (!response.ok || !result.success) throw new Error(result.message || 'Konversi gagal dimulai.');
            progress.textContent = result.message; progress.className = 'voice-progress success';
            pollVideo360Convert(id, card);
        } catch (error) {
            button.disabled = false;
            progress.textContent = error.message; progress.className = 'voice-progress error';
        }
    }));
    document.querySelectorAll('[data-video360-preview]').forEach(button => button.addEventListener('click', () => {
        const url = new URL(activeAssetsDirectory + '/360/player/index.html', activeProjectBaseUrl);
        url.searchParams.set('video', button.dataset.video360Preview); url.searchParams.set('autoplay', '1');
        window.open(url.href, '_blank', 'noopener');
    }));
    document.querySelectorAll('[data-video360-copy]').forEach(button => button.addEventListener('click', async () => {
        try { await navigator.clipboard.writeText(button.dataset.video360Copy); button.textContent = '✓ Tersalin'; setTimeout(() => button.textContent = '⧉ Salin JS', 1400); }
        catch (_) { window.prompt('Salin JavaScript berikut:', button.dataset.video360Copy); }
    }));
    const video360Action = async data => {
        const body = new FormData(); Object.entries(data).forEach(([key,value]) => body.append(key,value)); body.append('csrf', voiceCsrf);
        const response = await fetch('upload-video360.php', {method:'POST',body}); const result = await response.json();
        if (!response.ok || !result.success) throw new Error(result.message || 'Operasi gagal.'); return result;
    };
    document.querySelectorAll('[data-video360-edit]').forEach(button => button.addEventListener('click', async () => {
        const id=button.dataset.video360Edit,newId=window.prompt('ID video 360 baru:',id); if(!newId||newId===id)return;
        try { await video360Action({action:'rename',video_id:id,new_id:newId}); location.reload(); } catch(error){cmsToast(error.message, 'error');}
    }));
    document.querySelectorAll('[data-video360-delete]').forEach(button => button.addEventListener('click', async () => {
        const id=button.dataset.video360Delete;if(!confirm('Hapus video 360 '+id+' beserta seluruh playlist dan segment?'))return;
        try { await video360Action({action:'delete',video_id:id}); location.reload(); } catch(error){cmsToast(error.message, 'error');}
    }));
}
const voiceCodes = cmsPageData.voiceCodes;
const voiceLabels = cmsPageData.voiceLabels;
const voiceAudioFiles = cmsPageData.voiceAudioFiles;
const voiceAudioMeta = cmsPageData.voiceAudioMeta;   // sumber tiap audio (vo-info.json): engine rtx / elevenlabs
const voiceRtx = cmsPageData.voiceRtx;

const objectList = document.getElementById('objectList');
if (objectList) {
    let objectRecords = structuredClone(oiDatabase[currentLocationId] || []);
    let editableWebElements = structuredClone(detectedWebElements);
    let editableObjectHotspots = structuredClone(detectedObjectHotspots);
    let selectedObject = objectRecords.length ? Math.max(0, objectRecords.findIndex(record => record.isActive)) : -1;   // object aktif paling atas (daftar menaruh yang aktif di atas, urutan data dipertahankan)
    let selectedWebElement = -1;
    let objectPanoPlayer = null, objectPanoXml = null, objectPanoReady = false, objectPanoDragging = false, objectSwitching = false, objectSwitchTimer = 0, pendingLook = null, lookTimer = 0;
    const objectForm = document.getElementById('objectForm');
    const objectSearch = document.getElementById('objectSearch');
    const escapeObjectHtml = value => String(value ?? '').replace(/[&<>'"]/g, char => ({'&':'&amp;','<':'&lt;','>':'&gt;',"'":'&#39;','"':'&quot;'}[char]));
    // Route Key object baru = node + nama lokasi + target (mis. node115-pantai-legian-element02) agar unik di antara semua lokasi.
    const makeObjectRouteKey = (nodeId, targetId) => {
        const clean = value => String(value || '').toLowerCase().replace(/[^a-z0-9_-]+/g, '-').replace(/^-+|-+$/g, '');
        const base = [clean(nodeId), clean(currentLocationId), clean(targetId)].filter(Boolean).join('-');
        let key = base, number = 2;
        while (objectRecords.some(record => String(record.route_key || '').toLowerCase() === key)) key = base + '-' + number++;
        return key;
    };
    const blankObject = () => ({route_key:'objectbaru',infoID:'',nodeID:'',targetID:'Element01',category:'umum',arah:'luruskanan',versi:'1',ukuran:'500px',labelTeks:Object.fromEntries(Object.keys(voiceLabels).map(code=>[code,''])),isActive:true,title:''});
    // Nama di daftar = teks setelah <br>/</br> pada label Indonesia (mis. "Klik untuk Informasi </br>Patung Masolah" → "Patung Masolah").
    const objectDisplayName = record => {
        const text = String(record.labelTeks?.id || '').trim();
        const parts = text.split(/<\s*\/?\s*br\s*\/?\s*>/i);
        return (parts.length > 1 ? parts[parts.length - 1].trim() : '') || text || String(record.title || '').trim() || 'Tanpa judul';
    };
    // Daftar: object aktif di atas, nonaktif di bawah (urutan asli dipertahankan di tiap kelompok). Hanya tampilan; urutan data tidak berubah.
    // Hotspot sama = beberapa record Object Info untuk node + target yang sama (pin yang sama di satu panorama). Tur hanya memakai yang AKTIF pertama,
    // jadi satu kelompok dianggap valid bila tepat 1 yang aktif ("status satu kesatuan"). Warna kartu = kelompoknya.
    const DUP_COLORS = ['#d97706', '#7c3aed', '#db2777', '#0891b2', '#ea580c', '#65a30d'];
    let objectDupeOnly = false;
    const dupKey = record => String(record.nodeID || '').replace(/[{}\s]/g, '').toLowerCase() + '|' + String(record.targetID || '').trim().toLowerCase();
    function objectDupGroups() {
        const byKey = new Map(), byIndex = new Map(), list = [];
        objectRecords.forEach((record, index) => { const key = dupKey(record); if (key.startsWith('|')) return; if (!byKey.has(key)) byKey.set(key, []); byKey.get(key).push(index); });
        for (const members of byKey.values()) {
            if (members.length < 2) continue;
            const group = {no: list.length, size: members.length, members, color: DUP_COLORS[list.length % DUP_COLORS.length], active: members.filter(i => objectRecords[i].isActive).length};
            list.push(group); members.forEach(i => byIndex.set(i, group));
        }
        return {byIndex, list};
    }
    const dupStatusHtml = group => group.active === 1 ? '<em class="ok">1 aktif \u2713</em>' : group.active === 0 ? '<em class="warn">belum ada aktif</em>' : '<em class="warn">' + group.active + ' aktif \u26a0</em>';
    function renderDupNote() {
        const note = document.getElementById('oiDupNote'); if (!note) return;
        const group = objectDupGroups().byIndex.get(selectedObject);
        if (!group) { note.hidden = true; note.innerHTML = ''; return; }
        const others = group.members.filter(i => i !== selectedObject).map(i => '<b>' + escapeObjectHtml(objectDisplayName(objectRecords[i])) + '</b> (' + (objectRecords[i].isActive ? 'aktif' : 'nonaktif') + ')');
        const solo = objectRecords[selectedObject].isActive && group.active === 1;
        note.style.setProperty('--dup', group.color); note.hidden = false;
        note.innerHTML = '<span>Hotspot sama dengan ' + others.join(', ') + '. Status satu kesatuan: ' + dupStatusHtml(group) + (group.active > 1 ? ' (tur memakai yang aktif pertama)' : '') + '</span>' + (solo ? '' : '<button type="button" class="translate" data-dup-unify>Jadikan ini satu-satunya yang aktif</button>');
    }
    function renderObjectItems(animate = false) {
        // FLIP: catat posisi lama tiap item, render ulang, lalu animasikan dari posisi lama ke posisi baru.
        const before = new Map();
        if (animate) objectList.querySelectorAll('[data-object]').forEach(item => before.set(item.dataset.object, item.getBoundingClientRect().top));
        const query = objectSearch.value.trim().toLowerCase();
        const visible = objectRecords.map((record,index)=>({record,index})).filter(({record}) => !query || [record.route_key,record.nodeID,record.labelTeks?.id,objectDisplayName(record)].some(value=>String(value||'').toLowerCase().includes(query)));
        const dups = objectDupGroups(), dupOf = index => dups.byIndex.get(index);
        const dupeBtn = document.getElementById('objectDupeToggle');
        if (dupeBtn) { if (!dups.list.length) objectDupeOnly = false; dupeBtn.hidden = !dups.list.length; dupeBtn.setAttribute('aria-pressed', String(objectDupeOnly)); dupeBtn.querySelector('b').textContent = dups.list.length; }
        const shown = objectDupeOnly ? visible.filter(({index}) => dupOf(index)) : visible;   // mode "Hotspot sama": hanya yang kembar, dikelompokkan per pin
        if (objectDupeOnly) shown.sort((a,b) => dupOf(a.index).no - dupOf(b.index).no || (b.record.isActive ? 1 : 0) - (a.record.isActive ? 1 : 0) || a.index - b.index);
        else shown.sort((a,b) => (b.record.isActive ? 1 : 0) - (a.record.isActive ? 1 : 0) || a.index - b.index);
        const activeTotal = objectRecords.filter(record => record.isActive).length, offTotal = objectRecords.length - activeTotal;
        const counter = document.getElementById('objectCount');
        if (counter) counter.innerHTML = '<span class="oi-chip oi-chip-on' + (animate ? ' pop' : '') + '"><i></i><b>' + activeTotal + '</b> Aktif</span><span class="oi-chip oi-chip-off' + (animate ? ' pop' : '') + '"><i></i><b>' + offTotal + '</b> Nonaktif</span>' + (shown.length !== objectRecords.length ? '<span class="oi-chip">' + shown.length + ' dari ' + objectRecords.length + '</span>' : '');
        objectList.innerHTML = shown.map(({record,index}) => '<button type="button" class="object-item '+(record.isActive?'is-on':'is-off')+(index===selectedObject?' active':'')+(dupOf(index)?' is-dup':'')+'"'+(dupOf(index)?' style="--dup:'+dupOf(index).color+'"':'')+' data-object="'+index+'"><span class="oi-row"><strong>'+escapeObjectHtml(objectDisplayName(record))+'</strong><em class="oi-state">'+(record.isActive?'Aktif':'Nonaktif')+'</em></span><small>'+escapeObjectHtml(record.route_key)+' \u00b7 '+escapeObjectHtml(record.nodeID||'Tanpa node')+'</small>'+(dupOf(index)?'<span class="oi-dup"><i></i><span>Hotspot sama \u00d7'+dupOf(index).size+'</span>'+dupStatusHtml(dupOf(index))+'</span>':'')+'<span class="oi-trash" role="button" tabindex="0" data-trash="'+index+'" title="Nonaktifkan Objek Info ini (pin tetap ada)" aria-label="Nonaktifkan Objek Info '+escapeObjectHtml(objectDisplayName(record))+'"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 6h18"/><path d="M8 6V4a1 1 0 0 1 1-1h6a1 1 0 0 1 1 1v2"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6M14 11v6"/></svg></span></button>').join('');
        if (animate && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            objectList.querySelectorAll('[data-object]').forEach(item => {
                const from = before.get(item.dataset.object); if (from === undefined) return;
                const delta = from - item.getBoundingClientRect().top; if (Math.abs(delta) < 1) return;
                item.style.zIndex = '1';
                item.animate([{transform:'translateY(' + delta + 'px)'},{transform:'translateY(0)'}], {duration:420, easing:'cubic-bezier(.22,.9,.28,1)'}).onfinish = () => { item.style.zIndex = ''; };
            });
        }
    }
    function renderObjectList() {
        renderObjectItems();
        renderObjectForm();
        syncDeleteButton();
        // Belum ada object sama sekali: panel daftar & form disembunyikan (muncul sendiri begitu object pertama ditambahkan).
        document.getElementById('oiStageWrap')?.classList.toggle('oi-empty', objectRecords.length === 0);
    }
    // node OI boleh customnodeid ("Restoran") atau id panorama asli ("{node2}"), sama seperti tur dan matchObjectForElement()
    const recordMatchesElement = (record, element) => { const node = String(record.nodeID || '').replace(/[{}]/g, '').trim().toLowerCase(); return (node === String(element.nodeID).toLowerCase() || node === String(element.panoNodeId || '').toLowerCase()) && String(record.targetID || '').toLowerCase() === String(element.targetID).toLowerCase(); };
    function syncDeleteButton() {
        const button = document.getElementById('removeWebElement');
        if (button) button.disabled = !(objectRecords[selectedObject] || editableWebElements[selectedWebElement]);
    }
    // Ikon & warna pin: Objek Info (biru), Hotspot darat (hijau), Drone (ungu).
    const objectPinIcons = {
        info: '<svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 11v5"/><circle cx="12" cy="7.8" r=".6" fill="currentColor"/></svg>',
        land: '',
        drone: '<svg viewBox="0 0 64 40" aria-hidden="true"><ellipse cx="12" cy="6" rx="11" ry="2"/><ellipse cx="52" cy="6" rx="11" ry="2"/><rect x="10.5" y="4" width="3" height="11" rx="1.5"/><rect x="50.5" y="4" width="3" height="11" rx="1.5"/><path d="M13 12h10l5 3h8l5-3h10v9h-9l-7 5h-6l-7-5h-9z"/><ellipse cx="32" cy="19" rx="11" ry="8"/><rect x="28" y="25" width="8" height="7" rx="2"/><path d="M23 23h4l-3 14c-.4 2-4 1.5-3.5-.7zm14 0h4l2.5 13.3c.5 2.2-3.1 2.7-3.5.7z"/></svg>'
    };
    const objectHotspotKind = hotspot => (/drone/i.test(String(hotspot.skin || '')) || /^\s*drone\b/i.test(String(hotspot.title || ''))) ? 'drone' : 'land';
    const normalizeObjectPan = value => ((Number(value) + 180) % 360 + 360) % 360 - 180;
    const panoramaSelect = document.getElementById('objectPanoramaNode');
    const panoramaHost = document.getElementById('objectPanoramaHost');
    const panoramaStatus = document.getElementById('objectPanoramaStatus');
    const setPanoramaStatus = message => { if (panoramaStatus) panoramaStatus.textContent = message; };
    const currentPublicNode = () => panoramaSelect?.selectedOptions[0]?.dataset.publicNode || '';
    // Klik pin di panorama → panel form di kanan langsung terbuka (walau sebelumnya disembunyikan) dan menampilkan object pin itu;
    // item terpilih di daftar kiri ikut digulir ke area terlihat.
    function revealObjectForm() {
        const studio = document.getElementById('oiStageWrap');
        if (studio?.classList.contains('hide-right')) {
            studio.classList.remove('hide-right');
            const arrow = studio.querySelector('[data-oi-collapse="right"]'); if (arrow) arrow.textContent = '›';
        }
        if (studio?.classList.contains('hide-left')) {
            studio.classList.remove('hide-left');
            const arrow = studio.querySelector('[data-oi-collapse="left"]'); if (arrow) arrow.textContent = '‹';
        }
        objectForm.scrollTop = 0;
        objectList.querySelector('.object-item.active')?.scrollIntoView({block:'nearest'});
    }
    // Pin WebElement yang belum punya record di oi-database: buat record kosongnya (route key, node, target terisi otomatis).
    function createRecordForElement(element) {
        const historyBefore = historySnapshot();
        const record = blankObject();
        record.nodeID = '{' + element.nodeID + '}'; record.targetID = element.targetID; record.route_key = makeObjectRouteKey(element.nodeID, element.targetID);
        objectRecords.push(record); selectedObject = objectRecords.length - 1; objectSearch.value = '';
        renderObjectList(); revealObjectForm(); commitHistory(historyBefore, 'Buat data ' + element.targetID);
        setPanoramaStatus('Data ' + element.targetID + ' dibuat. Isi judul dan teksnya, lalu tekan Simpan.');
    }
    function selectWebElement(index, refreshMarkers = true) {
        selectedWebElement = index;
        const element = editableWebElements[index];
        syncDeleteButton();
        if (element) {
            const recordIndex = objectRecords.findIndex(record => recordMatchesElement(record, element));
            if (recordIndex >= 0) { selectedObject = recordIndex; objectSearch.value = ''; renderObjectList(); }
            else { selectedObject = -1; renderObjectList(); }   // pin belum punya data: panel kanan menawarkan "Buat data" (bukan menampilkan form object lain)
            revealObjectForm();
        }
        if (refreshMarkers) renderWebElementMarkers();
        else panoramaHost?.querySelectorAll('.object-web-pin').forEach(marker => marker.classList.toggle('selected', marker.title === element?.targetID));
    }
    function attachWebElementDrag(button, element, index) {
        button.addEventListener('pointerdown', event => {
            if (event.button !== 0 || !objectPanoReady || objectPanoDragging) return;
            event.preventDefault(); event.stopPropagation(); selectWebElement(index, false);
            const rect = panoramaHost.getBoundingClientRect();
            const first = objectPanoPlayer.getPositionAngles(event.clientX - rect.left, event.clientY - rect.top);
            const startPan = Number(element.pan);
            const tiltOffset = Number(element.tilt) - Number(first.tilt);
            const historyBefore = historySnapshot(); objectPanoDragging = true; objectPanoPlayer.stopAutorotate?.(); objectPanoPlayer.setLocked(true); button.setPointerCapture?.(event.pointerId);
            const move = moveEvent => {
                moveEvent.preventDefault(); moveEvent.stopPropagation();
                const area = panoramaHost.getBoundingClientRect(), angle = objectPanoPlayer.getPositionAngles(moveEvent.clientX - area.left, moveEvent.clientY - area.top);
                const panDelta = normalizeObjectPan(Number(angle.pan) - Number(first.pan));
                element.pan = normalizeObjectPan(startPan - panDelta); element.tilt = Math.max(-90, Math.min(90, Number(angle.tilt) + tiltOffset));
                objectPanoPlayer.updateHotspot('cms_we_' + index, element.pan, element.tilt);
                setPanoramaStatus(element.targetID + ' · Pan ' + element.pan.toFixed(2) + '° · Tilt ' + element.tilt.toFixed(2) + '°');
            };
            const end = endEvent => {
                endEvent?.preventDefault(); endEvent?.stopPropagation(); objectPanoDragging = false; objectPanoPlayer.setLocked(false); commitHistory(historyBefore, 'Geser ' + element.targetID);
                button.removeEventListener('pointermove', move); button.removeEventListener('pointerup', end); button.removeEventListener('pointercancel', end);
                setPanoramaStatus('Posisi ' + element.targetID + ' diperbarui. Tekan Simpan untuk menerapkan ke pano.xml.');
            };
            button.addEventListener('pointermove', move); button.addEventListener('pointerup', end); button.addEventListener('pointercancel', end);
        });
    }
    function attachObjectHotspotDrag(button, hotspot, index) {
        button.addEventListener('pointerdown',event=>{if(event.button!==0||!objectPanoReady||objectPanoDragging)return;event.preventDefault();event.stopPropagation();const rect=panoramaHost.getBoundingClientRect(),first=objectPanoPlayer.getPositionAngles(event.clientX-rect.left,event.clientY-rect.top),startPan=Number(hotspot.pan),tiltOffset=Number(hotspot.tilt)-Number(first.tilt);const historyBefore=historySnapshot();objectPanoDragging=true;objectPanoPlayer.stopAutorotate?.();objectPanoPlayer.setLocked(true);button.setPointerCapture?.(event.pointerId);const move=moveEvent=>{moveEvent.preventDefault();moveEvent.stopPropagation();const area=panoramaHost.getBoundingClientRect(),angle=objectPanoPlayer.getPositionAngles(moveEvent.clientX-area.left,moveEvent.clientY-area.top),panDelta=normalizeObjectPan(Number(angle.pan)-Number(first.pan));hotspot.pan=normalizeObjectPan(startPan-panDelta);hotspot.tilt=Math.max(-90,Math.min(90,Number(angle.tilt)+tiltOffset));objectPanoPlayer.updateHotspot('cms_hs_'+index,hotspot.pan,hotspot.tilt);setPanoramaStatus('Hotspot '+hotspot.id+' · Pan '+hotspot.pan.toFixed(2)+'° · Tilt '+hotspot.tilt.toFixed(2)+'°');};const end=endEvent=>{endEvent?.preventDefault();endEvent?.stopPropagation();objectPanoDragging=false;objectPanoPlayer.setLocked(false);commitHistory(historyBefore,'Geser hotspot '+hotspot.id);button.removeEventListener('pointermove',move);button.removeEventListener('pointerup',end);button.removeEventListener('pointercancel',end);setPanoramaStatus('Posisi hotspot '+hotspot.id+' diperbarui. Tekan Simpan untuk menerapkan.');};button.addEventListener('pointermove',move);button.addEventListener('pointerup',end);button.addEventListener('pointercancel',end);});
    }
    function renderWebElementMarkers() {
        if (!objectPanoPlayer || !objectPanoReady || objectPanoDragging || !panoramaSelect) return;
        objectPanoPlayer.removeHotspots();
        editableObjectHotspots.forEach((hotspot,index)=>{if(String(hotspot.panoNodeId).toLowerCase()!==panoramaSelect.value.toLowerCase())return;const marker=document.createElement('button');marker.type='button';const kind=objectHotspotKind(hotspot);marker.className='object-web-pin object-hotspot-pin pin-'+kind;marker.title=(kind==='drone'?'Drone ':'Hotspot ')+hotspot.id;marker.innerHTML='<i>'+objectPinIcons[kind]+'</i><span>'+escapeObjectHtml(hotspot.title||hotspot.id)+'</span>';attachObjectHotspotDrag(marker,hotspot,index);objectPanoPlayer.addHotspot('cms_hs_'+index,normalizeObjectPan(hotspot.pan),Number(hotspot.tilt),marker);});
        editableWebElements.forEach((element, index) => {
            if (String(element.panoNodeId).toLowerCase() !== panoramaSelect.value.toLowerCase()) return;
            const marker = document.createElement('button'); marker.type = 'button'; const oiRecord = objectRecords.find(record => recordMatchesElement(record, element)), oiDir = ['kiri', 'atas'].includes(String(oiRecord?.arah || '').toLowerCase().replace(/^lurus/, '')) ? String(oiRecord.arah).toLowerCase().replace(/^lurus/, '') : 'kanan'; marker.className = 'object-web-pin pin-info oi-bubble oi-bubble--' + oiDir + (index === selectedWebElement ? ' selected' : ''); marker.title = 'Objek Info ' + element.targetID; marker.innerHTML = '<em class="oi-b"><q class="oi-b__i">i</q><u class="oi-b__x"><small>Klik untuk Informasi ›</small><strong>' + escapeObjectHtml(oiRecord ? objectDisplayName(oiRecord) : element.targetID) + '</strong></u></em>';
            marker.addEventListener('click', event => { event.stopPropagation(); selectWebElement(index); }); attachWebElementDrag(marker, element, index);
            objectPanoPlayer.addHotspot('cms_we_' + index, normalizeObjectPan(element.pan), Number(element.tilt), marker);
        });
    }
    async function ensureObjectPanoPlayer() {
        if (!panoramaHost || !panoramaSelect || !objectTourBaseUrl) return;
        const base = new URL(objectTourBaseUrl, document.baseURI);
        if (!window.pano2vrPlayer) await new Promise((resolve, reject) => { const script = document.createElement('script'); script.src = new URL('pano2vr_player.js', base).href; script.onload = resolve; script.onerror = () => reject(new Error('pano2vr_player.js tidak dapat dimuat.')); document.head.appendChild(script); });
        if (!objectPanoXml) { const response = await fetch(new URL('pano.xml?v=' + Date.now(), base), {cache:'no-store'}); if (!response.ok) throw new Error('pano.xml tidak dapat dibaca.'); objectPanoXml = new DOMParser().parseFromString(await response.text(), 'application/xml'); if (objectPanoXml.querySelector('parsererror')) throw new Error('pano.xml tidak valid.'); }
        if (!objectPanoPlayer) { objectPanoPlayer = new pano2vrPlayer('objectPanoramaHost'); objectPanoPlayer.addListener('changenode', finishObjectSwitch); }
        const config = objectPanoXml.cloneNode(true); config.documentElement.setAttribute('start', panoramaSelect.value);
        config.querySelectorAll('hotspots,media,animation,autorotate').forEach(node => node.remove());
        config.querySelectorAll('input[leveltileurl],input[previewurl]').forEach(input => ['leveltileurl','previewurl'].forEach(attribute => { const value=input.getAttribute(attribute); if(value) input.setAttribute(attribute,new URL(value.replace(/^\.\//,''),base).href); }));
        config.querySelectorAll('control').forEach(control => { control.setAttribute('lockedmouse','0'); control.setAttribute('lockedwheel','0'); control.setAttribute('lockedkeyboard','0'); });
        objectPanoReady = false; objectPanoPlayer.readConfigString(new XMLSerializer().serializeToString(config));
        window.setTimeout(() => { objectPanoReady = true; document.getElementById('objectPanoramaLoading').hidden = true; renderWebElementMarkers(); setPanoramaStatus('Panorama siap. Tarik pin untuk memindahkan WebElement.'); flushPendingLook(); }, 350);
    }
    function finishObjectSwitch() {
        if (!objectSwitching) return;
        objectSwitching = false; clearTimeout(objectSwitchTimer); objectPanoReady = true;
        renderWebElementMarkers(); setPanoramaStatus('Panorama siap. Tarik pin untuk memindahkan WebElement.');
        flushPendingLook();
    }
    // Pindah panorama di player yang sama (transisi crossdissolve bawaan pano.xml) tanpa memuat ulang konfigurasi, supaya mulus tanpa layar "Memuat…".
    function switchObjectPanorama() {
        objectSwitching = true; objectPanoReady = false; objectPanoPlayer.removeHotspots();
        setPanoramaStatus('Berpindah panorama…');
        clearTimeout(objectSwitchTimer); objectSwitchTimer = setTimeout(finishObjectSwitch, 2000);
        objectPanoPlayer.openNext('{' + panoramaSelect.value + '}', '');
    }
    function renderObjectForm() {
        const record = objectRecords[selectedObject];
        if (!record) {
            const orphan = editableWebElements[selectedWebElement];   // pin terpilih tanpa data Object Info
            objectForm.innerHTML = orphan
                ? '<div class="object-empty oi-orphan"><b>' + escapeObjectHtml(orphan.targetID) + '</b><span>Pin ini belum punya data Object Informasi (judul, teks, dan terjemahan).</span><span class="oi-orphan-actions"><button type="button" class="translate" data-create-record>Buat data Object Info</button><button type="button" class="danger" data-delete-orphan>Hapus pin</button></span></div>'
                : '<div class="object-empty">Pilih atau tambahkan object informasi.</div>';
            return;
        }
        const input=(field,label,cls='')=>'<label class="'+cls+'"><span>'+label+'</span><input data-object-field="'+field+'" value="'+escapeObjectHtml(record[field])+'"></label>';
        const select=(field,label,values)=>'<label><span>'+label+'</span><select data-object-field="'+field+'">'+values.map(value=>'<option '+(record[field]===value?'selected':'')+'>'+value+'</option>').join('')+'</select></label>';
        const translations=Object.entries(voiceLabels).map(([code,label])=>'<label><span>'+label+'</span><textarea rows="3" data-object-lang="'+code+'">'+escapeObjectHtml(record.labelTeks?.[code]||'')+'</textarea></label>').join('');
        const previewUrl=record.infoID ? oiPreviewBaseUrl+encodeURIComponent(record.infoID)+'?lang=id&tutup=0' : '';
        objectForm.innerHTML='<div class="object-form-head"><label class="object-active-toggle"><span>Object</span><span class="toggle-control"><input type="checkbox" data-object-active aria-label="Aktifkan object" '+(record.isActive?'checked':'')+'><i aria-hidden="true"></i></span></label><div class="object-form-actions"><button type="button" class="translate" data-translate-object>✦ Auto Translate</button></div></div><div class="oi-dup-note" id="oiDupNote" hidden></div><div class="object-detail-layout"><div><div class="object-fields">'+input('route_key','Route Key','span2')+input('title','Title')+input('nodeID','Node ID')+select('targetID','Target ID',Array.from({length:10},(_,index)=>'Element'+String(index+1).padStart(2,'0')))+input('infoID','Info ID')+select('arah','Arah',['luruskanan','luruskiri','kanan','kiri'])+input('ukuran','Ukuran')+'</div><div class="object-translations">'+translations+'</div></div><aside class="object-preview"><header><strong>Preview Info</strong><a href="'+escapeObjectHtml(previewUrl)+'" target="_blank" rel="noopener">Buka ↗</a></header>'+(previewUrl?'<iframe src="'+escapeObjectHtml(previewUrl)+'" title="Preview Object Informasi"></iframe>':'<div>Isi Info ID untuk melihat preview.</div>')+'</aside></div>';
        renderDupNote();
    }
    // Pusat area panorama yang benar-benar terlihat (di antara panel daftar kiri dan form kanan) relatif terhadap pusat panggung, dalam piksel.
    // Memakai posisi tata letak akhir (bukan posisi saat animasi buka/tutup panel), supaya hasilnya tetap tepat walau panel baru dibuka.
    function visibleStageOffset() {
        const wrap = document.getElementById('oiStageWrap'); if (!wrap) return 0;
        let left = 0, right = wrap.clientWidth;
        if (innerWidth >= 1100 && !wrap.classList.contains('oi-empty')) {
            const panel = wrap.querySelector('.object-list-panel');
            if (panel && !wrap.classList.contains('hide-left')) left = Math.max(left, panel.offsetLeft + panel.offsetWidth);
            if (!wrap.classList.contains('hide-right')) right = Math.min(right, objectForm.offsetLeft);
        }
        if (right - left < 160) return 0;
        return (left + right) / 2 - wrap.clientWidth / 2;
    }
    // Putar pandangan editor (animasi singkat) agar pin berada di tengah area yang terlihat; zoom tidak diubah.
    function lookAtElement(element, animate = true) {
        if (!objectPanoPlayer || !objectPanoReady || !element) return;
        cancelAnimationFrame(lookTimer);
        const host = panoramaHost.getBoundingClientRect(); if (!host.width || !host.height) return;
        const offset = visibleStageOffset();
        const middle = objectPanoPlayer.getPositionAngles(host.width / 2, host.height / 2), shifted = objectPanoPlayer.getPositionAngles(host.width / 2 + offset, host.height / 2);
        // getPositionAngles memakai arah pan terbalik terhadap pan WebElement (naik ke kanan, sedangkan pan WebElement turun ke kanan), jadi selisihnya DITAMBAH.
        const shift = normalizeObjectPan(Number(shifted.pan) - Number(middle.pan));
        const toPan = normalizeObjectPan(Number(element.pan) + (Number.isFinite(shift) ? shift : 0));
        const toTilt = Math.max(-85, Math.min(85, Number(element.tilt)));
        const fromPan = Number(objectPanoPlayer.getPan()), fromTilt = Number(objectPanoPlayer.getTilt());
        const deltaPan = normalizeObjectPan(toPan - fromPan), deltaTilt = toTilt - fromTilt;
        const apply = (pan, tilt) => { objectPanoPlayer.setPan(pan); objectPanoPlayer.setTilt(tilt); };
        objectPanoPlayer.stopAutorotate?.();
        if (!animate || window.matchMedia('(prefers-reduced-motion: reduce)').matches || (Math.abs(deltaPan) < .05 && Math.abs(deltaTilt) < .05)) { apply(toPan, toTilt); return; }
        const startedAt = performance.now(), duration = Math.min(750, 300 + Math.hypot(deltaPan, deltaTilt) * 5);
        const step = now => {
            const t = Math.min(1, (now - startedAt) / duration), eased = 1 - Math.pow(1 - t, 3);
            apply(normalizeObjectPan(fromPan + deltaPan * eased), fromTilt + deltaTilt * eased);
            if (t < 1 && !objectPanoDragging) lookTimer = requestAnimationFrame(step);
        };
        lookTimer = requestAnimationFrame(step);
    }
    function flushPendingLook() {
        if (!pendingLook) return;
        const element = pendingLook; pendingLook = null;
        requestAnimationFrame(() => lookAtElement(element, false));
    }
    // Klik card di daftar → pandangan langsung menghadap pin object itu (tanpa perlu menggeser panorama), pin ikut ditandai terpilih.
    function focusObjectPin(record) {
        if (!record) return;
        const element = editableWebElements.find(item => recordMatchesElement(record, item));
        if (!element) { setPanoramaStatus('Card ini belum punya pin di panorama. Tambahkan lewat tombol Objek Info.'); return; }
        selectedWebElement = editableWebElements.indexOf(element);
        if (objectSwitching || !objectPanoReady) { pendingLook = element; return; }   // panorama masih berpindah: arahkan begitu selesai
        renderWebElementMarkers();
        requestAnimationFrame(() => lookAtElement(element));   // setelah panel kanan selesai diatur ulang
    }
    // Pengguna mulai menggeser/men-zoom panorama sendiri: hentikan putaran otomatis agar tidak berebut kendali.
    ['pointerdown', 'wheel'].forEach(type => panoramaHost?.addEventListener(type, () => cancelAnimationFrame(lookTimer), {capture: true, passive: true}));
    // Klik object di daftar → editor panorama di atas langsung pindah ke panorama object itu (preview cepat).
    const objectPanoramaOption = record => {
        const wanted = String(record?.nodeID || '').replace(/[{}]/g, '').trim().toLowerCase();
        return wanted && panoramaSelect ? Array.from(panoramaSelect.options).find(item => item.value.toLowerCase() === wanted || String(item.dataset.publicNode || '').toLowerCase() === wanted) || null : null;
    };
    function showObjectPanorama(record) {
        if (!panoramaSelect || !record) return;
        const option = objectPanoramaOption(record);
        if (!option || panoramaSelect.value === option.value) return;
        panoramaSelect.value = option.value;
        panoramaSelect.dispatchEvent(new Event('change'));
    }
    objectForm.addEventListener('click', event => {
        const element = editableWebElements[selectedWebElement];
        if (event.target.closest('[data-create-record]')) { if (element) createRecordForElement(element); return; }
        if (event.target.closest('[data-delete-orphan]') && element) deleteObjectInfo({element});
    });
    // ikon sampah di card (ditangani lebih dulu agar tidak ikut memilih card)
    objectList.addEventListener('click', event => {
        const trash = event.target.closest('[data-trash]'); if (!trash) return;
        event.preventDefault(); event.stopPropagation();
        deleteObjectInfo({record: objectRecords[Number(trash.dataset.trash)]});
    }, true);
    objectList.addEventListener('keydown', event => {
        const trash = event.target.closest?.('[data-trash]'); if (!trash || (event.key !== 'Enter' && event.key !== ' ')) return;
        event.preventDefault(); event.stopPropagation();
        deleteObjectInfo({record: objectRecords[Number(trash.dataset.trash)]});
    }, true);
    objectList.addEventListener('click',event=>{const item=event.target.closest('[data-object]');if(item){if(Number(item.dataset.object)!==selectedObject&&objectsDirty())saveObjectData(true);selectedObject=Number(item.dataset.object);renderObjectList();showObjectPanorama(objectRecords[selectedObject]);focusObjectPin(objectRecords[selectedObject]);const studio=document.getElementById('oiStageWrap');if(studio?.classList.contains('hide-right')){studio.classList.remove('hide-right');const arrow=studio.querySelector('[data-oi-collapse="right"]');if(arrow)arrow.textContent='›';}}});
    // Isi label tiap bahasa otomatis dari Title saat diketik (format "Klik untuk Informasi </br>Judul"), lalu nama diterjemahkan live per bahasa.
    // Label yang sudah diubah manual tidak ditimpa.
    const objectLabelTemplates = (title, names = {}) => {
        const name = String(title || '').trim();
        const local = code => String(names[code] || name).trim();
        return name ? {
            id: 'Klik untuk Informasi </br>' + name,
            en: 'Click for Information on </br>' + local('en'),
            zh: '点击了解</br>' + local('zh') + '的信息',
            ar: 'انقر للحصول على معلومات عن </br>' + local('ar'),
            ru: 'Нажмите, чтобы узнать о месте </br>' + local('ru'),
            ja: local('ja') + 'の</br>情報を見る'
        } : {};
    };
    const objectTranslateTargets = cmsPageData.otherTranslateTargets;
    const objectAutoLabels = new WeakMap(), objectTranslateTimers = new WeakMap(), objectNameCache = new Map();
    function flashObjectLabel(field) {
        field.classList.remove('label-flash'); void field.offsetWidth; field.classList.add('label-flash');
        field.addEventListener('animationend', () => field.classList.remove('label-flash'), {once:true});
    }
    // Tulis label otomatis hanya bila kolom kosong, masih berisi hasil otomatis sebelumnya, atau sama dengan templat judul lama.
    function setAutoObjectLabel(record, code, value, legacy = '') {
        const auto = objectAutoLabels.get(record) || {}; objectAutoLabels.set(record, auto);
        const current = String(record.labelTeks?.[code] || '');
        if (current.trim() !== '' && current !== (auto[code] ?? '') && current !== legacy) return false;
        record.labelTeks = record.labelTeks || {};
        record.labelTeks[code] = value; auto[code] = value;
        const field = record === objectRecords[selectedObject] ? objectForm.querySelector('[data-object-lang="' + code + '"]') : null;   // jangan menulis ke form object lain bila pengguna sudah pindah
        if (field && field.value !== value) { field.value = value; return field; }
        return true;
    }
    async function translateObjectName(name, code) {
        const key = code + '|' + name;
        if (objectNameCache.has(key)) return objectNameCache.get(key);
        const response = await fetch('https://api.mymemory.translated.net/get?q=' + encodeURIComponent(name) + '&langpair=id|' + objectTranslateTargets[code]);
        const result = await response.json();
        const text = String(result.responseData?.translatedText || '').trim();
        if (!response.ok || !text || /MYMEMORY WARNING|QUERY LENGTH LIMIT/i.test(text)) throw new Error('gagal');
        objectNameCache.set(key, text); return text;
    }
    function scheduleLiveTranslate(record) {
        clearTimeout(objectTranslateTimers.get(record));
        const name = String(record.title || '').trim(); if (!name) return;
        objectTranslateTimers.set(record, setTimeout(async () => {
            const codes = Object.keys(objectTranslateTargets).filter(code => code in objectLabelTemplates(name));
            const fields = {}; codes.forEach(code => { const field = objectForm.querySelector('[data-object-lang="' + code + '"]'); if (field && record === objectRecords[selectedObject]) { fields[code] = field; field.classList.add('is-translating'); } });
            const names = {};
            await Promise.all(codes.map(async code => { try { names[code] = await cmsTranslateKeepingLinks(name, part => translateObjectName(part, code)); } catch (_) {} }));
            Object.values(fields).forEach(field => field.classList.remove('is-translating'));
            if (String(record.title || '').trim() !== name) return;   // judul berubah lagi saat menunggu → hasil basi dibuang
            const templates = objectLabelTemplates(name, names), raw = objectLabelTemplates(name);
            codes.forEach(code => { if (!(code in names)) return; const written = setAutoObjectLabel(record, code, templates[code], raw[code]); if (written && written !== true) flashObjectLabel(written); });
        }, 650));
    }
    function autoFillObjectLabels(record, previousTitle) {
        const next = objectLabelTemplates(record.title), previous = objectLabelTemplates(previousTitle);
        Object.keys(voiceLabels).forEach(code => {
            if (!(code in next) && !(code in previous)) return;
            setAutoObjectLabel(record, code, next[code] ?? '', previous[code] ?? '');
        });
        scheduleLiveTranslate(record);
    }
    // Info ID = bagian alamat webview/objinfo/<info-id>: huruf kecil, angka, dan strip. Dari Title: tanpa aksen, pemisah strip ("Patung Gajah Mina" → patung-gajah-mina).
    // Hanya diisi bila kolomnya kosong atau masih hasil otomatis dari judul sebelumnya; Info ID yang diubah manual tidak ditimpa.
    const infoIdFromTitle = title => String(title || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');
    // Saat mengetik di kolom Info ID: underscore, spasi, dan karakter lain otomatis jadi strip (huruf kecil; strip di ujung dibuang saat selesai mengetik)
    const infoIdNormal = (value, akhir) => { let v = String(value || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, '-'); v = v.replace(/^-+/, ''); return akhir ? v.replace(/-+$/, '') : v; };
    function normalInfoIdField(field, akhir) {
        const sebelum = field.value, awal = field.selectionStart, v = infoIdNormal(sebelum, akhir);
        if (v === sebelum) return v;
        const posisi = infoIdNormal(sebelum.slice(0, awal || 0), false).length;
        field.value = v;
        try { field.setSelectionRange(Math.min(posisi, v.length), Math.min(posisi, v.length)); } catch (e) { /* kolom tidak mendukung kursor */ }
        return v;
    }
    function autoFillInfoId(record, previousTitle) {
        const current = String(record.infoID || '').trim();
        if (current !== '' && current !== infoIdFromTitle(previousTitle)) return;
        const next = infoIdFromTitle(record.title);
        if (next === current) return;
        record.infoID = next;
        const field = objectForm.querySelector('[data-object-field="infoID"]'); if (field) field.value = next;
    }
    objectSearch.addEventListener('input',renderObjectList);
    document.getElementById('objectDupeToggle')?.addEventListener('click',()=>{objectDupeOnly=!objectDupeOnly;renderObjectItems(true);});
    objectForm.addEventListener('click',event=>{
        if(!event.target.closest('[data-dup-unify]'))return;
        const group=objectDupGroups().byIndex.get(selectedObject); if(!group)return;
        group.members.forEach(i=>{objectRecords[i].isActive=i===selectedObject;});   // satu kesatuan: hanya object terpilih yang aktif
        trackTyping('Samakan status hotspot');
        const toggle=objectForm.querySelector('[data-object-active]'); if(toggle)toggle.checked=true;
        renderObjectItems(true); renderDupNote();
        cmsToast('Hotspot ' + String(objectRecords[selectedObject].targetID||'') + ': hanya object ini yang aktif sekarang. Simpan untuk menerapkan.');
    });
    objectForm.addEventListener('input',event=>{const record=objectRecords[selectedObject];if(!record)return;if(event.target.dataset.objectField||event.target.dataset.objectLang||event.target.hasAttribute('data-object-active'))trackTyping(event.target.hasAttribute('data-object-active')?'Ubah status object':'Edit object');if(event.target.dataset.objectField){const previousTitle=record.title;if(event.target.dataset.objectField==='infoID')normalInfoIdField(event.target,false);record[event.target.dataset.objectField]=event.target.value;if(event.target.dataset.objectField==='title'){autoFillObjectLabels(record,previousTitle);autoFillInfoId(record,previousTitle);}}if(event.target.dataset.objectLang)record.labelTeks[event.target.dataset.objectLang]=event.target.value;if(event.target.hasAttribute('data-object-active'))record.isActive=event.target.checked;if(event.target.hasAttribute('data-object-active')){renderObjectItems(true);renderDupNote();return;}const item=objectList.querySelector('[data-object="'+selectedObject+'"]');if(item){item.querySelector('strong').textContent=objectDisplayName(record);item.querySelector('small').textContent=(record.route_key||'')+' · '+(record.nodeID||'Tanpa node');}if(event.target.dataset.objectField==='nodeID'||event.target.dataset.objectField==='targetID'){renderObjectItems();renderDupNote();}});
    objectForm.addEventListener('change',event=>{if(event.target.dataset?.objectField!=='infoID')return;const record=objectRecords[selectedObject];if(record)record.infoID=normalInfoIdField(event.target,true);});   // selesai mengetik: strip di ujung dibuang
    objectForm.addEventListener('click',async event=>{
        const translate = event.target.closest('[data-translate-object]');
        if (translate) {
            const record=objectRecords[selectedObject], source=(record?.labelTeks?.id||'').trim();
            if (!source) { cmsToast('Isi label bahasa Indonesia terlebih dahulu.'); return; }
            translate.disabled=true;translate.textContent='Menerjemahkan…';
            try {
                for (const [code,target] of Object.entries(cmsPageData.otherTranslateTargets)) {
                    record.labelTeks[code]=await cmsTranslateKeepingLinks(source, async part => {
                        const response=await fetch('https://api.mymemory.translated.net/get?q='+encodeURIComponent(part)+'&langpair=id|'+target);
                        const result=await response.json();
                        if (!response.ok||!result.responseData?.translatedText) throw new Error('Terjemahan '+code.toUpperCase()+' gagal.');
                        return result.responseData.translatedText;
                    });
                }
                renderObjectForm();
            } catch(error) { cmsToast('Auto translate gagal: '+error.message);translate.disabled=false;translate.textContent='✦ Auto Translate'; }
            return;
        }
    });
    panoramaSelect?.addEventListener('change',()=>{pendingLook=null;selectedWebElement=-1;syncDeleteButton();if(objectPanoPlayer&&(objectPanoReady||objectSwitching)){switchObjectPanorama();return;}document.getElementById('objectPanoramaLoading').hidden=false;ensureObjectPanoPlayer().catch(error=>setPanoramaStatus('Gagal: '+error.message));});
    document.getElementById('addWebElement')?.addEventListener('click',()=>{if(!objectPanoReady)return setPanoramaStatus('Tunggu panorama selesai dimuat.');const used=editableWebElements.filter(item=>String(item.panoNodeId).toLowerCase()===panoramaSelect.value.toLowerCase()).map(item=>String(item.targetID).toLowerCase());const historyBefore=historySnapshot();let number=1,targetID;do{targetID='Element'+String(number++).padStart(2,'0');}while(used.includes(targetID.toLowerCase()));const element={nodeID:currentPublicNode(),panoNodeId:panoramaSelect.value,targetID,pan:Number(objectPanoPlayer.getPan()),tilt:Number(objectPanoPlayer.getTilt()),fov:31.53,width:3200,height:2400};editableWebElements.push(element);const record=blankObject();record.nodeID='{'+element.nodeID+'}';record.targetID=targetID;record.route_key=makeObjectRouteKey(element.nodeID,targetID);objectRecords.push(record);selectedObject=objectRecords.length-1;objectSearch.value='';renderObjectList();selectWebElement(editableWebElements.length-1);commitHistory(historyBefore,'Tambah '+targetID);setPanoramaStatus(targetID+' ditambahkan di tengah pandangan. Tarik pin untuk menggesernya, lalu tekan Simpan.');});
    // "Load Objek Info": muat kembali pin aktif yang hilang dari pano.xml (mis. setelah export ulang) dari memori CMS, cadangan, atau pin Smart Kit. Berhenti di editor; pano.xml baru berubah saat Simpan.
    window.OiLoad?.init({
        button: document.getElementById('oiLoadBtn'), url: location.href, csrf: voiceCsrf, locationId: currentLocationId,
        initial: cmsPageData.oiRestoreInitial,
        getRecords: () => objectRecords, getElements: () => editableWebElements,
        toast: (message, kind) => window.cmsToast?.(message, kind),
        load: elements => {
            const keyOf = item => (String(item.nodeID).replace(/[{}]/g, '') + '|' + item.targetID).toLowerCase();
            const have = new Set(editableWebElements.map(keyOf)), fresh = [];
            elements.forEach(item => { const key = keyOf(item); if (!have.has(key)) { have.add(key); fresh.push(item); } });
            if (!fresh.length) return 0;
            const historyBefore = historySnapshot();
            fresh.forEach(item => editableWebElements.push({...item}));
            commitHistory(historyBefore, 'Load Objek Info (' + fresh.length + ' pin)');
            const record = objectRecords.find(item => recordMatchesElement(item, fresh[0]));
            if (record) { selectedObject = objectRecords.indexOf(record); objectSearch.value = ''; renderObjectList(); showObjectPanorama(record); focusObjectPin(record); }
            else renderWebElementMarkers();
            refreshSaveState();
            setPanoramaStatus(fresh.length + ' pin dimuat dari data tersimpan. Periksa posisinya, lalu tekan Simpan untuk menuliskannya ke pano.xml.');
            return fresh.length;
        }
    });
    // Ikon sampah di card = NONAKTIFKAN, bukan hapus: card (dan semua card pada pin yang sama) jadi nonaktif, pin WebElement tetap di
    // pano.xml, sehingga Objek Info bisa diaktifkan lagi kapan saja lewat toggle "Object". Satu-satunya yang benar-benar dihapus adalah
    // pin yang belum punya card (tombol "Hapus pin"); pin itu dicatat di removedWebElements agar server membuangnya saat Simpan.
    let removedWebElements = [];
    async function deleteObjectInfo({record = null, element = null} = {}) {
        if (record && !element) element = editableWebElements.find(item => recordMatchesElement(record, item)) || null;
        let records = element ? objectRecords.filter(item => recordMatchesElement(item, element)) : (record ? [record] : []);
        if (record && !records.includes(record)) records.push(record);
        if (records.length) {
            const active = records.filter(item => item.isActive !== false);
            const name = objectDisplayName(record || records[0]);
            if (!active.length) { setPanoramaStatus('“' + name + '” sudah nonaktif. Aktifkan lagi lewat toggle Object bila diperlukan.'); return; }
            const message = '“' + name + '”' + (active.length > 1 ? ' dan ' + (active.length - 1) + ' card lain pada pin yang sama' : '') + ' akan dinonaktifkan. Data dan pin-nya'
                + (element ? ' (' + element.targetID + ')' : '') + ' tetap disimpan, jadi bisa diaktifkan lagi kapan saja lewat toggle Object.';
            if (!await cuteConfirm({icon:'⏸️', title:'Nonaktifkan Objek Info ini?', message, action:'Ya, nonaktifkan'})) return;
            const historyBefore = historySnapshot();
            active.forEach(item => { item.isActive = false; });
            renderObjectList(); renderWebElementMarkers();
            commitHistory(historyBefore, 'Nonaktifkan Objek Info ' + name);
            setPanoramaStatus('Objek Info dinonaktifkan (pin tetap ada). Tekan Simpan untuk menerapkan, atau Urungkan (Ctrl+Z).');
            document.getElementById('objectProgress').textContent = '“' + name + '” dinonaktifkan · tekan ↶ Urungkan untuk mengembalikan';
            return;
        }
        // card nonaktif yang cuma duplikat dari card aktif pada pin yang sama: hapus card itu saja, pin tetap dipakai card aktifnya
        let keepPin = false;
        if (record && element && record.isActive === false && records.some(item => item !== record && item.isActive !== false)) { records = [record]; keepPin = true; }
        if (!element && !records.length) return;
        const name = records[0] ? objectDisplayName(record || records[0]) : element.targetID, others = records.length - 1;
        const message = keepPin
            ? '\u201c' + name + '\u201d adalah card duplikat (nonaktif) untuk pin ' + element.targetID + '. Hanya card ini yang dihapus; pin tetap dipakai card aktifnya.'
            : (records.length ? '\u201c' + name + '\u201d akan dihapus' + (element ? ' beserta pin-nya (' + element.targetID + ')' : '') + (others > 0 ? ' dan ' + others + ' card lain yang memakai pin yang sama' : '') : 'Pin ' + element.targetID + ' (belum punya card) akan dihapus')
              + '. Perubahan permanen setelah tombol Simpan ditekan; sebelum itu masih bisa diurungkan (Ctrl+Z).';
        if (!await cuteConfirm({icon:'\ud83d\uddd1\ufe0f', title:'Hapus Objek Info ini?', message, action:'Ya, hapus'})) return;
        const historyBefore = historySnapshot(), firstAt = Math.min(...records.map(item => objectRecords.indexOf(item)).filter(at => at >= 0), objectRecords.length);
        if (element && !keepPin) { const at = editableWebElements.indexOf(element); if (at >= 0) editableWebElements.splice(at, 1); removedWebElements.push({panoNodeId: element.panoNodeId, targetID: element.targetID}); }
        records.forEach(item => { const at = objectRecords.indexOf(item); if (at >= 0) objectRecords.splice(at, 1); });
        selectedObject = objectRecords.length ? Math.max(0, Math.min(firstAt, objectRecords.length - 1)) : -1;
        selectedWebElement = -1; renderObjectList(); renderWebElementMarkers();
        commitHistory(historyBefore, 'Hapus Objek Info ' + name);
        setPanoramaStatus((keepPin ? 'Card duplikat dihapus' : 'Objek Info dihapus (pin + card)') + '. Tekan Simpan untuk menerapkan, atau Urungkan (Ctrl+Z) untuk mengembalikan.');
        document.getElementById('objectProgress').textContent = '\u201c' + name + '\u201d dihapus \u00b7 tekan \u21b6 Urungkan untuk mengembalikan';
    }
    // ---- Urungkan / Ulangi (Ctrl+Z / Ctrl+Y): snapshot object, WebElement, dan posisi hotspot.
    const historyUndo = [], historyRedo = [], HISTORY_LIMIT = 60;
    let typingBefore = null, typingLabel = '', typingTimer = 0;
    const undoButton = document.getElementById('oiUndo'), redoButton = document.getElementById('oiRedo');
    function historySnapshot() { return JSON.stringify({objectRecords, editableWebElements, editableObjectHotspots}); }
    function refreshHistoryButtons() {
        refreshSaveState();
        [[undoButton, historyUndo, 'Urungkan', 'Ctrl+Z', 'Tidak ada yang bisa diurungkan'], [redoButton, historyRedo, 'Ulangi', 'Ctrl+Y', 'Tidak ada yang bisa diulang']].forEach(([button, stack, verb, key, empty]) => {
            if (!button) return;
            button.disabled = !stack.length;
            button.title = stack.length ? verb + ': ' + stack[stack.length - 1].label + ' (' + key + ')' : empty;
            button.dataset.count = stack.length ? String(stack.length) : '';
        });
    }
    function flushTyping() {
        if (typingBefore === null) return;
        clearTimeout(typingTimer);
        const before = typingBefore; typingBefore = null;
        if (before !== historySnapshot()) { historyUndo.push({state:before, label:typingLabel}); if (historyUndo.length > HISTORY_LIMIT) historyUndo.shift(); historyRedo.length = 0; }
        refreshHistoryButtons();
    }
    // Ketikan beruntun digabung jadi satu langkah riwayat (jeda 1 detik).
    function trackTyping(label) {
        if (typingBefore === null) { typingBefore = historySnapshot(); typingLabel = label; }
        clearTimeout(typingTimer); typingTimer = setTimeout(flushTyping, 1000); refreshSaveState();
    }
    function commitHistory(before, label) {
        flushTyping();
        if (before === historySnapshot()) return;
        historyUndo.push({state:before, label}); if (historyUndo.length > HISTORY_LIMIT) historyUndo.shift();
        historyRedo.length = 0; refreshHistoryButtons();
    }
    function restoreHistory(state) {
        const data = JSON.parse(state), previousRecords = objectRecords;
        objectRecords = data.objectRecords; editableWebElements = data.editableWebElements; editableObjectHotspots = data.editableObjectHotspots;
        if (objectRecords.length > previousRecords.length) {   // object yang dikembalikan langsung dipilih
            const index = objectRecords.findIndex((record, i) => !previousRecords[i] || JSON.stringify(previousRecords[i]) !== JSON.stringify(record));
            selectedObject = index >= 0 ? index : objectRecords.length - 1;
        } else selectedObject = Math.max(0, Math.min(selectedObject, objectRecords.length - 1));
        selectedWebElement = -1;
        objectSearch.value = ''; renderObjectList(); renderWebElementMarkers();
    }
    function stepHistory(from, to, verb) {
        flushTyping();
        const entry = from.pop(); if (!entry) return;
        to.push({state:historySnapshot(), label:entry.label});
        restoreHistory(entry.state); refreshHistoryButtons();
        const progress = document.getElementById('objectProgress'); if (progress) progress.textContent = verb + ': ' + entry.label;
    }
    const undoHistory = () => stepHistory(historyUndo, historyRedo, '\u21b6 Dibatalkan'), redoHistory = () => stepHistory(historyRedo, historyUndo, '\u21b7 Diulang');
    undoButton?.addEventListener('click', undoHistory); redoButton?.addEventListener('click', redoHistory);
    document.addEventListener('keydown', event => {
        if (!(event.ctrlKey || event.metaKey) || event.altKey) return;
        const target = event.target, key = event.key.toLowerCase();
        if (target?.closest?.('input,textarea,select,[contenteditable="true"]')) return;   // biarkan undo teks bawaan browser di kolom isian
        if (key === 'z' && !event.shiftKey) { event.preventDefault(); undoHistory(); }
        else if (key === 'y' || (key === 'z' && event.shiftKey)) { event.preventDefault(); redoHistory(); }
    });
    // ---- Simpan: tombol, Ctrl+S, dan simpan otomatis saat berpindah object (hanya bila ada perubahan).
    let lastSavedState = historySnapshot(), savingObjects = false, savePending = false;
    const saveButton = document.getElementById('saveObjects');
    const objectsDirty = () => historySnapshot() !== lastSavedState;
    function refreshSaveState() {
        if (!saveButton) return;
        saveButton.classList.toggle('is-dirty', !savingObjects && objectsDirty());
        saveButton.classList.toggle('is-saving', savingObjects);
    }
    // Perbarui indikator kelengkapan (kartu Lokasi aktif + tab Object Informasi) dari status yang dikirim server setelah simpan.
    function applyLocationStatus(status) {
        if (!status) return;
        const card = document.querySelector('.sidebar-location-list .location.active');
        if (card) {
            card.dataset.score = String(status.score); card.classList.toggle('complete', !!status.complete);
            const title = card.querySelector('.location-title');
            if (title) {
                title.querySelectorAll('i').forEach(node => node.remove());
                (status.hints || []).forEach(text => { const hint = document.createElement('i'); hint.className = 'hint-info'; hint.dataset.tip = text; hint.dataset.state = 'hint'; hint.textContent = 'i'; title.append(hint); });
                const badge = document.createElement('i');
                if (status.complete) { badge.className = 'complete-badge'; badge.title = 'Semua komponen lengkap'; badge.textContent = '\u2713 Lengkap'; }
                else { badge.className = 'progress-badge'; badge.title = status.issues || ''; badge.textContent = status.score + '%'; }
                title.append(badge);
            }
            card.dataset.issues = status.issues || '';
            let meta = card.querySelector('.loc-meta');
            if ((status.chips || []).length) {
                if (!meta) { meta = document.createElement('span'); meta.className = 'loc-meta'; meta.setAttribute('aria-label', 'Topik yang belum lengkap'); card.append(meta); }
                meta.innerHTML = status.chips.map(chip => '<span class="loc-chip seg-' + escapeObjectHtml(chip.key) + ' lv-' + escapeObjectHtml(chip.level) + '" data-tip="' + escapeObjectHtml(chip.tip) + '" data-state="' + escapeObjectHtml(chip.state) + '" data-href="' + escapeObjectHtml(chip.href) + '" role="link" tabindex="0"><i></i>' + escapeObjectHtml(chip.label) + '</span>').join('');
            } else meta?.remove();
        }
        const tab = document.querySelector('.location-tabs a[data-topic="object"]'), topic = status.object;
        if (tab && topic) {
            tab.dataset.state = topic.state; tab.dataset.level = topic.level || ''; tab.dataset.tip = topic.tip || '';
            tab.querySelector('.tab-flag')?.remove();
            const flag = document.createElement('b'); flag.className = 'tab-flag'; flag.setAttribute('aria-hidden', 'true');
            if ((topic.level || '') === 'empty') { flag.textContent = '!'; tab.append(flag); }
            else if (topic.hint) { flag.classList.add('is-info'); flag.textContent = 'i'; tab.append(flag); }
        }
    }
    async function saveObjectData(auto = false) {
        if (savingObjects) { savePending = true; return; }
        if (auto && !objectsDirty()) return;
        flushTyping();
        const progress = document.getElementById('objectProgress'), sent = historySnapshot();
        savingObjects = true; if (saveButton) saveButton.disabled = true; refreshSaveState();
        progress.textContent = auto ? 'Menyimpan otomatis…' : 'Menyimpan Object Informasi, hotspot, dan WebElement…';
        try {
            const removedSent = removedWebElements.slice();
            const response = await fetch(location.href, {method:'POST', headers:{'Content-Type':'application/json'}, body:JSON.stringify({csrf:voiceCsrf, id_lokasi:currentLocationId, records:objectRecords, webElements:editableWebElements, removedWebElements:removedSent, hotspots:editableObjectHotspots})});
            const result = await response.json();
            if (!response.ok || !result.success) throw new Error(result.message || 'Gagal menyimpan.');
            removedWebElements = removedWebElements.filter(item => !removedSent.includes(item));
            lastSavedState = sent;
            try { applyLocationStatus(result.status); } catch (statusError) { /* indikator saja; tidak boleh menggagalkan simpan */ }
            progress.textContent = (auto ? '\u2713 Tersimpan otomatis \u00b7 ' : '\u2713 ') + result.message;
        } catch (error) { progress.textContent = (auto ? 'Gagal simpan otomatis: ' : 'Gagal: ') + error.message; }
        finally {
            savingObjects = false; if (saveButton) saveButton.disabled = false; refreshSaveState();
            if (savePending) { savePending = false; if (objectsDirty()) saveObjectData(true); }
        }
    }
    saveButton?.addEventListener('click', () => saveObjectData(false));
    // Toggle "OI aman": tanda manual bahwa Object Informasi lokasi ini sudah dicek; menghapus tanda merah di tab & daftar Lokasi.
    (() => {
        const input = document.getElementById('oiSafeInput'), box = document.getElementById('oiSafeToggle'); if (!input) return;
        input.addEventListener('change', async () => {
            const want = input.checked; input.disabled = true;
            try {
                const body = new FormData(); body.append('csrf', voiceCsrf); body.append('action', 'oi_safe'); body.append('id_lokasi', currentLocationId); body.append('safe', want ? '1' : '0');
                const response = await fetch(location.href, {method:'POST', body, headers:{'Accept':'application/json'}});
                const result = await response.json();
                if (!response.ok || !result.success) throw new Error(result.message || 'Gagal menyimpan tanda.');
                try { applyLocationStatus(result.status); } catch (statusError) { /* indikator saja */ }
                box.classList.toggle('is-safe', want);
                const progress = document.getElementById('objectProgress'); if (progress) progress.textContent = '✓ ' + result.message;
            } catch (error) { input.checked = !want; alert(error.message); }
            finally { input.disabled = false; }
        });
        box.classList.toggle('is-safe', input.checked);
    })();
    document.addEventListener('keydown', event => {
        if ((event.ctrlKey || event.metaKey) && !event.altKey && !event.shiftKey && event.key.toLowerCase() === 's') { event.preventDefault(); saveObjectData(false); }
    });
    window.addEventListener('beforeunload', event => { if (objectsDirty()) { event.preventDefault(); event.returnValue = ''; } });
    // Mode studio (panorama penuh + panel melayang): tombol sembunyikan panel & pesan status berupa toast yang hilang sendiri.
    (() => {
        const wrap = document.getElementById('oiStageWrap'); if (!wrap) return;
        wrap.querySelectorAll('[data-oi-collapse]').forEach(button => button.addEventListener('click', () => {
            const side = button.dataset.oiCollapse, hidden = wrap.classList.toggle('hide-' + side);
            button.textContent = side === 'left' ? (hidden ? '›' : '‹') : (hidden ? '‹' : '›');
        }));
        // Pas satu layar: tinggi panorama = sisa tinggi jendela di bawah header, supaya halaman tidak perlu digulir.
        const stage = document.getElementById('objectPanoramaStage'), section = wrap.closest('.object-editor'), status = wrap.parentElement.querySelector('.object-panorama-status'), shell = document.querySelector('main.shell');
        let fitting = false;
        const fit = () => {
            if (fitting || !stage) return;
            const root = document.documentElement;
            if (innerWidth < 1100) { stage.style.height = ''; root.style.overflowY = ''; return; }
            if (section.classList.contains('is-konten')) { root.style.overflowY = ''; return; }   // Daftar Konten: halaman biasa, boleh digulir
            const px = value => parseFloat(value) || 0, sectionStyle = getComputedStyle(section), shellStyle = shell ? getComputedStyle(shell) : null;
            const tail = px(sectionStyle.marginBottom) + (shellStyle ? px(shellStyle.paddingBottom) + px(shellStyle.marginBottom) : 0);
            const before = stage.offsetHeight, MIN = 380;
            stage.style.height = MIN + 'px';   // ukur dasar card pada tinggi minimum, lalu tambahkan seluruh sisa tinggi jendela
            const bottom = section.getBoundingClientRect().bottom + scrollY + tail;
            const height = Math.floor(MIN + innerHeight - bottom);
            stage.style.height = Math.max(MIN, height) + 'px';
            root.style.overflowY = height >= MIN ? 'hidden' : '';   // muat satu layar → kunci scroll halaman; jendela terlalu pendek → biarkan bisa digulir
            if (height >= MIN && scrollY) scrollTo(0, 0);
            if (stage.offsetHeight !== before) { fitting = true; setTimeout(() => { window.dispatchEvent(new Event('resize')); fitting = false; }, 30); }
        };
        document.body.classList.add('oi-fit');
        window.addEventListener('resize', fit); window.addEventListener('load', fit); fit(); setTimeout(fit, 400); setTimeout(fit, 1500); if (document.fonts?.ready) document.fonts.ready.then(fit);
        // Pesan status object (simpan, hapus, urungkan) tampil sebagai toast global: lihat atribut data-cms-toast pada #objectProgress.
    })();
    // ---- Pratinjau di tur: tur sungguhan (skin, Smart Kit, Object Info) langsung di panorama yang sedang dibuka editor.
    (() => {
        const button = document.getElementById('previewInTour'); if (!button || !objectTourBaseUrl) { button?.remove(); return; }
        let modal = null, frame = null, titleBox = null, noteBox = null, openUrl = '';
        // objek yang jadi sasaran pandangan: pin terpilih, atau objek terpilih di daftar, atau pin pertama di panorama ini
        const targetElement = () => {
            const node = panoramaSelect.value.toLowerCase(), inPano = item => item && String(item.panoNodeId).toLowerCase() === node;
            let element = editableWebElements[selectedWebElement];
            if (!inPano(element)) { const record = objectRecords[selectedObject]; element = record ? editableWebElements.find(item => inPano(item) && recordMatchesElement(record, item)) : undefined; }
            return inPano(element) ? element : (editableWebElements.find(inPano) || null);
        };
        const buildUrl = () => {
            const element = targetElement(), url = new URL(objectTourBaseUrl, document.baseURI);
            url.search = '?cms_preview=' + Date.now();   // lewati cache index.html; pano.xml & data CMS sudah selalu diambil baru oleh tur
            url.hash = '#' + [currentPublicNode() || panoramaSelect.value].concat(element ? [Number(element.pan).toFixed(2), Number(element.tilt).toFixed(2), '60'] : []).join(',');
            return { href: url.href, element };
        };
        const close = () => { if (!modal) return; modal.classList.remove('open'); modal.setAttribute('aria-hidden', 'true'); document.body.classList.remove('oi-preview-open'); frame.src = 'about:blank'; };
        const ensureModal = () => {
            if (modal) return modal;
            modal = document.createElement('div'); modal.className = 'oi-preview-modal'; modal.setAttribute('role', 'dialog'); modal.setAttribute('aria-modal', 'true'); modal.setAttribute('aria-hidden', 'true');
            modal.innerHTML = '<div class="oi-preview-card"><header><div class="oi-preview-title"><strong></strong><small></small></div><div class="oi-preview-actions"><button type="button" data-oi-reload><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M21 12a9 9 0 1 1-3-6.7"/><path d="M21 4v5h-5"/></svg>Muat ulang</button><a href="#" target="_blank" rel="noopener" data-oi-newtab><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/></svg>Buka di tab baru</a><button type="button" class="oi-preview-close" data-oi-close aria-label="Tutup pratinjau">\u00d7</button></div></header><iframe title="Pratinjau tur" allow="autoplay; fullscreen; gyroscope; accelerometer; magnetometer" allowfullscreen></iframe></div>';
            document.body.append(modal);
            frame = modal.querySelector('iframe'); titleBox = modal.querySelector('.oi-preview-title strong'); noteBox = modal.querySelector('.oi-preview-title small'); window.cmsSkipTourIntro?.(frame);
            modal.addEventListener('click', event => { if (event.target === modal || event.target.closest('[data-oi-close]')) close(); });
            modal.querySelector('[data-oi-reload]').addEventListener('click', () => { const next = buildUrl(); openUrl = next.href; frame.src = next.href; modal.querySelector('[data-oi-newtab]').href = next.href; });
            document.addEventListener('keydown', event => { if (event.key === 'Escape' && modal.classList.contains('open')) close(); });
            return modal;
        };
        button.addEventListener('click', async () => {
            if (!objectPanoReady) return setPanoramaStatus('Tunggu panorama selesai dimuat.');
            // tur hanya membaca data tersimpan: simpan dulu perubahan yang belum tersimpan supaya pratinjau sesuai dengan editor
            button.disabled = true; button.classList.add('is-busy');
            try {
                for (let wait = 0; savingObjects && wait < 50; wait++) await new Promise(resolve => setTimeout(resolve, 100));
                if (objectsDirty()) await saveObjectData(true);
            } finally { button.disabled = false; button.classList.remove('is-busy'); }
            const target = buildUrl(), unsaved = objectsDirty();
            ensureModal(); openUrl = target.href; frame.src = target.href;
            const option = panoramaSelect.selectedOptions[0];
            titleBox.textContent = 'Pratinjau tur \u00b7 ' + (option ? option.textContent : panoramaSelect.value);
            noteBox.textContent = unsaved ? 'Ada perubahan yang gagal tersimpan: pratinjau menampilkan versi tersimpan terakhir.' : (target.element ? 'Langsung menghadap ' + target.element.targetID + ' \u00b7 data yang tampil sudah tersimpan.' : 'Data yang tampil sudah tersimpan.');
            noteBox.classList.toggle('is-warn', unsaved);
            modal.querySelector('[data-oi-newtab]').href = target.href;
            modal.classList.add('open'); modal.setAttribute('aria-hidden', 'false'); document.body.classList.add('oi-preview-open');
        });
    })();
    renderObjectList();
    // Editor dibuka langsung di object aktif paling atas: panorama-nya dipilih dan pandangan menghadap pin-nya begitu panorama siap.
    { const first = objectRecords[selectedObject], firstOption = objectPanoramaOption(first); if (firstOption) panoramaSelect.value = firstOption.value; if (first) focusObjectPin(first); }
    ensureObjectPanoPlayer().catch(error=>{document.getElementById('objectPanoramaLoading')?.setAttribute('hidden','');setPanoramaStatus('Gagal memuat editor panorama: '+error.message);});
}

const voiceLocation = document.getElementById('voiceLocation');

// ---- Pemutar suara gaya "now playing": pil terang saat diam → pil kaca abu saat diputar, gelombang beresonansi,
// dan kotak teks berubah jadi lirik karaoke (kata yang dibaca terisi bertahap, baris aktif di tengah) seperti Apple Music.
let voAudioContext = null, voSubtitleOn = true;
const voPlayers = new Set(), VO_BARS = 56;
const voContext = () => { if (!voAudioContext) { const Context = window.AudioContext || window.webkitAudioContext; if (Context) voAudioContext = new Context(); } return voAudioContext; };
const voFormat = seconds => { const total = Math.max(0, Math.floor(Number(seconds) || 0)); return Math.floor(total / 60) + ':' + String(total % 60).padStart(2, '0'); };
const voSentences = text => (String(text || '').replace(/\s+/g, ' ').match(/[^.!?\u3002\uff01\uff1f\u061f\u2026]+[.!?\u3002\uff01\uff1f\u061f\u2026]*/g) || []).map(part => part.trim()).filter(Boolean);
const VO_ICON_PLAY = '<svg class="vo-i-play" viewBox="0 0 24 24" aria-hidden="true"><path d="M8 5.5v13a1 1 0 0 0 1.53.85l10-6.5a1 1 0 0 0 0-1.7l-10-6.5A1 1 0 0 0 8 5.5z"/></svg>';
const VO_ICON_PAUSE = '<svg class="vo-i-pause" viewBox="0 0 24 24" aria-hidden="true"><rect x="6.5" y="5" width="4" height="14" rx="1.2"/><rect x="13.5" y="5" width="4" height="14" rx="1.2"/></svg>';
const VO_ICON_UP = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 19V5"/><path d="m5 12 7-7 7 7"/></svg>';

function mountVoicePlayer(root, url, textarea) {
    root.innerHTML = '<div class="vo-pill"><button type="button" class="vo-play" aria-label="Putar audio">' + VO_ICON_PLAY + VO_ICON_PAUSE + '</button>'
        + '<div class="vo-wave" role="slider" aria-label="Posisi audio" tabindex="0">' + '<i></i>'.repeat(VO_BARS) + '</div>'
        + '<span class="vo-time">0:00</span>'
        + '<button type="button" class="vo-sub is-on" aria-label="Tampilkan / sembunyikan lirik" title="Tampilkan / sembunyikan lirik">' + VO_ICON_UP + '</button></div>';
    const wrap = textarea.closest('.vo-text-wrap');
    let lyrics = wrap.querySelector('.vo-lyrics');
    if (!lyrics) { lyrics = document.createElement('div'); lyrics.className = 'vo-lyrics'; lyrics.setAttribute('aria-hidden', 'true'); lyrics.innerHTML = '<div class="vo-lyrics-clip"><div class="vo-lyrics-track"></div></div>'; wrap.append(lyrics); }
    const track = lyrics.querySelector('.vo-lyrics-track');
    const audio = new Audio(); audio.preload = 'metadata'; audio.src = url;
    const playButton = root.querySelector('.vo-play'), wave = root.querySelector('.vo-wave'), bars = Array.from(wave.children);
    const timeLabel = root.querySelector('.vo-time'), subButton = root.querySelector('.vo-sub');
    let frame = 0, lastIndex = -1, analyser = null, levelData = null, peaks = null;
    let lines = [], lineEnds = [], activeLine = -1;

    // ---- gelombang
    const heightOf = index => peaks ? 4 + peaks[index] * 26 : 5 + (Math.sin(index * 1.7) + 1) * 3;
    const paintBars = () => bars.forEach((bar, index) => bar.style.setProperty('--h', heightOf(index).toFixed(1) + 'px'));
    paintBars();
    const idle = () => { timeLabel.textContent = voFormat(audio.duration); };
    audio.addEventListener('loadedmetadata', idle);
    fetch(url).then(response => response.ok ? response.arrayBuffer() : Promise.reject()).then(buffer => { const context = voContext(); return context ? context.decodeAudioData(buffer) : Promise.reject(); }).then(decoded => {
        const channel = decoded.getChannelData(0), step = Math.max(1, Math.floor(channel.length / VO_BARS)), values = [];
        for (let index = 0; index < VO_BARS; index++) { let peak = 0; for (let i = index * step, end = Math.min(channel.length, i + step); i < end; i += 8) peak = Math.max(peak, Math.abs(channel[i])); values.push(peak); }
        const max = Math.max(...values, .001); peaks = values.map(value => Math.pow(value / max, .7)); paintBars();
    }).catch(() => {});

    // ---- lirik karaoke: tiap kalimat satu baris; isian warna bergerak MULUS (satu gradien per baris, bukan per kata) mengikuti waktu audio
    const buildLyrics = () => {
        const text = textarea.value, rtl = /[\u0600-\u06FF]/.test(text), sentences = voSentences(text);
        lyrics.dir = rtl ? 'rtl' : 'ltr'; lyrics.style.setProperty('--fill-dir', rtl ? '270deg' : '90deg');
        track.innerHTML = ''; lines = []; activeLine = -1;
        sentences.forEach(sentence => {
            const line = document.createElement('p'), span = document.createElement('span');
            line.className = 'vo-line'; span.className = 'vo-text'; span.textContent = sentence; line.append(span);
            line.style.setProperty('--p', '0%'); track.append(line); lines.push(line);
        });
        const total = sentences.reduce((sum, sentence) => sum + sentence.length + 1, 0) || 1; let run = 0;
        lineEnds = sentences.map(sentence => (run += sentence.length + 1) / total);   // batas akhir tiap baris (pecahan 0..1 dari durasi)
    };
    const centerLine = index => {
        const line = lines[index]; if (!line) return;
        track.style.transform = 'translate3d(0,' + Math.round(lyrics.clientHeight / 2 - (line.offsetTop + line.offsetHeight / 2)) + 'px,0)';
    };
    const paintLyrics = progress => {
        if (!lines.length) return;
        let index = lineEnds.findIndex(end => progress <= end); if (index < 0) index = lines.length - 1;
        if (index !== activeLine) {
            lines.forEach((line, i) => { line.classList.toggle('is-active', i === index); line.classList.toggle('is-past', i < index); line.style.setProperty('--p', i < index ? '100%' : '0%'); });
            activeLine = index; centerLine(index);
        }
        const start = index > 0 ? lineEnds[index - 1] : 0, span = lineEnds[index] - start || 1;
        lines[index].style.setProperty('--p', (Math.max(0, Math.min(1, (progress - start) / span)) * 100).toFixed(2) + '%');
    };
    const syncLyrics = () => wrap.classList.toggle('is-lyrics', root.classList.contains('is-playing') && voSubtitleOn);
    root._voSync = syncLyrics;

    // ---- pemutaran
    const tick = () => {
        const duration = audio.duration || 0, progress = duration ? audio.currentTime / duration : 0, index = Math.min(VO_BARS, Math.floor(progress * VO_BARS));
        if (index !== lastIndex) { bars.forEach((bar, i) => bar.classList.toggle('played', i < index)); lastIndex = index; }
        timeLabel.textContent = voFormat(audio.currentTime);
        let level = 0;
        if (analyser) { analyser.getByteFrequencyData(levelData); let sum = 0; for (let i = 0; i < levelData.length; i++) sum += levelData[i]; level = sum / levelData.length / 255; }
        else level = .35 + Math.abs(Math.sin(audio.currentTime * 7)) * .3;
        root.style.setProperty('--lvl', Math.min(1, level * 1.6).toFixed(3));
        bars.forEach((bar, i) => { const near = Math.abs(i - index); bar.style.transform = near <= 4 ? 'scaleY(' + (1 + Math.min(1, level * 1.8) * (1 - near / 5) * .9).toFixed(2) + ')' : ''; });
        paintLyrics(progress);
        if (!audio.paused) frame = requestAnimationFrame(tick);
    };
    const stop = () => { if (!audio.paused) audio.pause(); };
    const connectAnalyser = () => {
        if (analyser || audio._voConnected) return; audio._voConnected = true;
        try {
            const context = voContext(); if (!context) return;
            const source = context.createMediaElementSource(audio); analyser = context.createAnalyser(); analyser.fftSize = 128; levelData = new Uint8Array(analyser.frequencyBinCount);
            source.connect(analyser); analyser.connect(context.destination);
        } catch (_) { analyser = null; }
    };
    playButton.addEventListener('click', async () => {
        if (!audio.paused) { audio.pause(); return; }
        voPlayers.forEach(other => { if (other !== stop) other(); });
        const context = voContext(); if (context && context.state === 'suspended') { try { await context.resume(); } catch (_) {} }
        connectAnalyser(); buildLyrics();
        try { await audio.play(); } catch (error) { timeLabel.textContent = 'gagal'; }
    });
    audio.addEventListener('play', () => { root.classList.add('is-playing'); subButton.classList.toggle('is-on', voSubtitleOn); syncLyrics(); requestAnimationFrame(() => { centerLine(Math.max(0, activeLine)); }); cancelAnimationFrame(frame); frame = requestAnimationFrame(tick); });
    const settle = reset => { cancelAnimationFrame(frame); root.classList.remove('is-playing'); syncLyrics(); root.style.setProperty('--lvl', '0'); bars.forEach(bar => { bar.style.transform = ''; }); if (reset) { audio.currentTime = 0; lastIndex = -1; bars.forEach(bar => bar.classList.remove('played')); } idle(); };
    audio.addEventListener('pause', () => settle(false));
    audio.addEventListener('ended', () => settle(true));
    const seekTo = clientX => { const box = wave.getBoundingClientRect(); if (audio.duration) { audio.currentTime = Math.max(0, Math.min(1, (clientX - box.left) / box.width)) * audio.duration; lastIndex = -1; tick(); if (audio.paused) cancelAnimationFrame(frame); } };
    wave.addEventListener('click', event => seekTo(event.clientX));
    wave.addEventListener('keydown', event => { if (!audio.duration) return; if (event.key === 'ArrowRight') audio.currentTime = Math.min(audio.duration, audio.currentTime + 3); else if (event.key === 'ArrowLeft') audio.currentTime = Math.max(0, audio.currentTime - 3); else return; event.preventDefault(); lastIndex = -1; tick(); });
    subButton.addEventListener('click', () => { voSubtitleOn = !voSubtitleOn; document.querySelectorAll('.vo-player').forEach(player => { player.querySelector('.vo-sub')?.classList.toggle('is-on', voSubtitleOn); player._voSync?.(); }); });
    voPlayers.add(stop);
}

// ---- Voice Over: dua mesin per bahasa (ElevenLabs = layanan online, RTX = OmniVoice di GPU komputer server) dengan panel kemajuan live
const voiceJobs = {};               // bahasa → pekerjaan terakhir {engine, state, stage, pct, eta, elapsed, ...}
const voiceHideTimers = {};
let voicePollTimer = 0;
const voiceSecs = value => { const s = Math.max(0, Math.round(Number(value) || 0)); return s >= 60 ? Math.floor(s / 60) + ' mnt ' + (s % 60) + ' dtk' : s + ' dtk'; };
const voiceDate = iso => { try { return new Date(iso).toLocaleString('id-ID', {day:'numeric', month:'short', year:'numeric', hour:'2-digit', minute:'2-digit'}); } catch (_) { return ''; } };
const voiceBusy = language => ['queued', 'running'].includes(voiceJobs[language]?.state);
const voicePost = async (url, body) => {
    const response = await fetch(url, {method:'POST', headers:{'Content-Type':'application/json'}, body:JSON.stringify(Object.assign({csrf:voiceCsrf}, body))});
    let result; try { result = await response.json(); } catch (_) { throw new Error('Respons server tidak valid (HTTP ' + response.status + ').'); }
    if (!response.ok || !result.success) throw new Error(result.message || 'Permintaan gagal.');
    return result;
};

function voiceSourceNote(code) {
    const meta = voiceAudioMeta[voiceCodes[code]];
    if (!voiceAudioFiles[code] || !meta) return '';
    const when = meta.created ? ' · ' + escapeHtml(voiceDate(meta.created)) : '';
    if (meta.engine === 'rtx') return '<p class="vo-source is-rtx"><b>RTX</b><span>VO ini dibuat dengan RTX (OmniVoice, suara narator' + (meta.gpu ? ', GPU ' + escapeHtml(meta.gpu.replace(/^NVIDIA\s+(GeForce\s+)?/i, '')) : '') + ')' + when + '</span></p>';
    if (meta.engine === 'elevenlabs') return '<p class="vo-source is-eleven"><b>ElevenLabs</b><span>VO ini dibuat dengan ElevenLabs' + when + '</span></p>';
    return '';
}

function renderVoiceTexts() {
    if (!voiceLocation) return;
    const data = voiceDatabase[voiceLocation.value];
    const container = document.getElementById('voiceLanguages');
    const drafts = {};   // teks yang sedang disunting tidak hilang saat kartu dibuat ulang
    container.querySelectorAll('[data-voice-code]').forEach(textarea => { drafts[textarea.dataset.voiceCode] = textarea.value; });
    voPlayers.forEach(function (stop) { stop(); }); voPlayers.clear();   // hentikan pemutar lama sebelum kartu dibuat ulang
    container.innerHTML = '';
    Object.entries(voiceCodes).forEach(function ([code, fileCode]) {
        const item = document.createElement('article');
        item.className = 'voice-language';
        item.dataset.voiceCard = code;
        const exists = Boolean(voiceAudioFiles[code]);
        const text = drafts[code] ?? String(data?.bahasa?.[code]?.welcomeText || '');
        const hasText = Boolean(String(data?.bahasa?.[code]?.welcomeText || '').trim() || text.trim());
        const audioUrl = activeProjectBaseUrl + encodeURIComponent(activeAssetsDirectory) + '/audio/' + encodeURIComponent(voiceLocation.value) + '/' + fileCode + '.mp3?v=' + Date.now();
        const rtxTitle = voiceRtx.available ? 'Dibuat di GPU komputer server dengan OmniVoice, suara narator yang sama dengan Map Explorer. Gratis, tanpa kredit.' : voiceRtx.reason;
        item.innerHTML = '<div class="voice-language-head"><span>' + voiceLabels[code] + ' → ' + fileCode + '.mp3</span><em class="voice-audio-status '+(exists?'exists':'')+'">'+(exists?'Tersedia':'Belum ada')+'</em></div>' +
            '<div class="vo-text-wrap"><textarea rows="4" data-voice-code="' + code + '"></textarea></div>' +
            '<div class="voice-language-actions">' + voiceSourceNote(code) + (!hasText
                ? '<button type="button" class="translate" data-add-welcome="'+code+'" '+(code==='id'?'disabled title="Isi melalui editor lokasi"':'')+'>Tambah Welcome Text</button>'
                : '<div class="vo-engines" role="group" aria-label="Pilih mesin pembuat VO ' + voiceLabels[code] + '">' +
                    '<button type="button" class="vo-engine is-eleven" data-generate-voice="'+code+'" data-engine="elevenlabs" title="Layanan online ElevenLabs (memakai kredit akun)">ElevenLabs VO</button>' +
                    '<button type="button" class="vo-engine is-rtx" data-generate-voice="'+code+'" data-engine="rtx" title="' + escapeHtml(rtxTitle) + '"' + (voiceRtx.available ? '' : ' disabled') + '>RTX</button>' +
                  '</div>') + '</div>' +
            '<div class="vo-job" hidden><div class="vo-job-head"><b class="vo-job-engine"></b><span class="vo-job-stage"></span><strong class="vo-job-pct"></strong></div>' +
                '<div class="vo-job-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-label="Kemajuan VO ' + voiceLabels[code] + '"><i></i></div>' +
                '<div class="vo-job-foot"><span class="vo-job-time" aria-live="polite"></span><button type="button" class="vo-job-cancel" data-cancel-voice="' + code + '">Batalkan</button></div></div>' +
            '<div class="vo-player'+(exists?'':' is-empty')+'">'+(exists?'':'<div class="vo-pill"><span class="vo-empty">Belum ada audio — buat dengan tombol ElevenLabs VO atau RTX</span></div>')+'</div>';
        item.querySelector('textarea').value = text;
        container.appendChild(item);
        if (exists) mountVoicePlayer(item.querySelector('.vo-player'), audioUrl, item.querySelector('textarea'));
        paintVoiceJob(code);
    });
}

function paintVoiceJob(language) {
    const card = document.querySelector('[data-voice-card="' + CSS.escape(language) + '"]');
    if (!card) return;
    const job = voiceJobs[language], panel = card.querySelector('.vo-job');
    const busy = voiceBusy(language);
    card.querySelectorAll('[data-generate-voice]').forEach(button => { button.disabled = busy || (button.dataset.engine === 'rtx' && !voiceRtx.available); button.classList.toggle('is-working', busy && job?.engine === button.dataset.engine); });
    card.classList.toggle('is-generating', busy);
    if (!job) { panel.hidden = true; return; }
    panel.hidden = false;
    panel.className = 'vo-job is-' + job.state + ' is-' + job.engine;
    const pct = job.state === 'done' ? 100 : Math.max(0, Math.min(99, Number(job.pct) || 0));
    let stage = job.stage || '';
    if (job.state === 'queued') stage = 'Menunggu antrean GPU' + (job.ahead ? ' · ' + job.ahead + ' audio di depan' : '');
    if (job.state === 'running' && job.steps && job.step && /GPU/.test(stage)) stage += ' · langkah ' + Math.min(job.step, job.steps) + '/' + job.steps;
    if (job.state === 'failed') stage = 'Gagal: ' + (job.error || 'audio tidak dibuat');
    if (job.state === 'done') stage = 'Selesai' + (job.result?.duration ? ' · audio ' + String(job.result.duration).replace('.', ',') + ' dtk' : '') + (job.result?.asr ? ' · pengucapan cocok ' + Math.round(job.result.asr * 100) + '%' : '');
    panel.querySelector('.vo-job-engine').textContent = job.engine === 'rtx' ? 'RTX' : 'ElevenLabs';
    panel.querySelector('.vo-job-stage').textContent = stage;
    panel.querySelector('.vo-job-pct').textContent = job.state === 'queued' ? '' : Math.floor(pct) + '%';
    const bar = panel.querySelector('.vo-job-bar');
    bar.setAttribute('aria-valuenow', String(Math.floor(pct)));
    bar.querySelector('i').style.width = pct + '%';
    const time = [];
    if (job.state === 'running') {
        if (job.elapsed != null) time.push('berjalan ' + voiceSecs(job.elapsed));
        if (job.eta != null && job.eta > 0) time.push('± ' + voiceSecs(job.eta) + ' lagi');
    }
    if (job.state === 'queued') time.push(job.engine === 'rtx' ? 'GPU mengerjakan satu audio dalam satu waktu' : '');
    panel.querySelector('.vo-job-time').textContent = time.filter(Boolean).join(' · ');
    panel.querySelector('.vo-job-cancel').hidden = !(job.engine === 'rtx' && busy);
}

function voiceJobFinished(language, job) {
    voiceJobs[language] = job;
    paintVoiceJob(language);
    clearTimeout(voiceHideTimers[language]);
    if (job.state === 'done' || job.state === 'cancelled') voiceHideTimers[language] = setTimeout(() => { if (voiceJobs[language] === job) { delete voiceJobs[language]; paintVoiceJob(language); } }, job.state === 'done' ? 8000 : 3000);
}

async function generateElevenVoice(language) {
    const textarea = document.querySelector('[data-voice-code="' + CSS.escape(language) + '"]');
    const text = textarea?.value.trim() || '';
    if (!text) throw new Error('Welcome text ' + (voiceLabels[language] || language) + ' masih kosong.');
    const t0 = Date.now(), expected = 5 + text.length / 45;   // perkiraan lama ElevenLabs; bar mendekati 95% sampai jawaban datang
    const job = voiceJobs[language] = {engine:'elevenlabs', state:'running', stage:'Mengirim teks ke ElevenLabs', pct:2, elapsed:0};
    clearTimeout(voiceHideTimers[language]);
    paintVoiceJob(language);
    const timer = setInterval(() => { const elapsed = (Date.now() - t0) / 1000; job.elapsed = elapsed; job.pct = 2 + 93 * (1 - Math.exp(-elapsed / expected)); job.stage = elapsed > 3 ? 'ElevenLabs membuat suara' : job.stage; paintVoiceJob(language); }, 250);
    try {
        const result = await voicePost('generate-voice.php', {id_lokasi:voiceLocation.value, language, text});
        voiceAudioFiles[language] = true;
        if (result.meta) voiceAudioMeta[voiceCodes[language]] = result.meta;
        voiceJobFinished(language, {engine:'elevenlabs', state:'done', stage:'Selesai', pct:100});
    } catch (error) {
        voiceJobFinished(language, {engine:'elevenlabs', state:'failed', error:error.message, pct:job.pct});
        throw error;
    } finally { clearInterval(timer); }
}

async function queueRtxVoice(language) {
    const textarea = document.querySelector('[data-voice-code="' + CSS.escape(language) + '"]');
    const text = textarea?.value.trim() || '';
    if (!text) throw new Error('Welcome text ' + (voiceLabels[language] || language) + ' masih kosong.');
    clearTimeout(voiceHideTimers[language]);
    voiceJobs[language] = {engine:'rtx', state:'queued', stage:'Menyiapkan', pct:0};
    paintVoiceJob(language);
    try {
        const result = await voicePost('voice-rtx.php', {action:'enqueue', id_lokasi:voiceLocation.value, language, text});
        voiceJobs[language] = Object.assign({engine:'rtx'}, result.job);
        paintVoiceJob(language);
        pollVoiceRtx();
        return result;
    } catch (error) {
        voiceJobFinished(language, {engine:'rtx', state:'failed', error:error.message, pct:0});
        throw error;
    }
}

async function pollVoiceRtx(initial) {
    clearTimeout(voicePollTimer);
    let active = false;
    try {
        const result = await voicePost('voice-rtx.php', {action:'status', id_lokasi:voiceLocation.value});
        voiceRtx.available = result.available; voiceRtx.reason = result.reason || '';
        const latest = {};
        result.jobs.forEach(job => { if (!latest[job.language] || job.created > latest[job.language].created) latest[job.language] = job; });
        let reload = false;
        Object.entries(latest).forEach(([language, job]) => {
            const mine = voiceJobs[language];
            if (mine && mine.engine === 'elevenlabs' && mine.state === 'running') return;
            const finished = !['queued', 'running'].includes(job.state);
            if (finished && (initial || !mine || mine.id !== job.id || !['queued', 'running'].includes(mine.state))) return;   // hasil lama: tidak ditampilkan ulang
            job = Object.assign({engine:'rtx'}, job);
            if (finished) {
                if (job.state === 'done') { voiceAudioFiles[language] = true; reload = true; }
                voiceJobFinished(language, job);
            } else { voiceJobs[language] = job; active = true; paintVoiceJob(language); }
        });
        if (result.meta && !Array.isArray(result.meta)) Object.keys(voiceAudioMeta).forEach(key => delete voiceAudioMeta[key]), Object.assign(voiceAudioMeta, result.meta);
        if (reload) {
            const progress = document.getElementById('voiceProgress');
            renderVoiceTexts();
            progress.textContent = 'VO RTX selesai dibuat dan sudah tersimpan.';
        }
    } catch (error) {
        active = Object.keys(voiceJobs).some(language => voiceJobs[language].engine === 'rtx' && voiceBusy(language));   // gangguan jaringan sesaat: coba lagi
    }
    if (active) voicePollTimer = setTimeout(() => pollVoiceRtx(false), 1000);
}

if (voiceLocation) {
    voiceLocation.addEventListener('change', renderVoiceTexts);
    renderVoiceTexts();
    pollVoiceRtx(true);   // lanjutkan menampilkan pekerjaan RTX yang masih berjalan (mis. setelah halaman dimuat ulang)
    document.getElementById('voiceRtxInstall')?.addEventListener('click', async function () {   // buka jendela pemasang setup-rtx.bat di komputer server
        this.disabled = true;
        try { const result = await voicePost('voice-rtx.php', {action:'install'}); document.getElementById('voiceProgress').textContent = result.message; this.textContent = 'Pemasang dibuka'; }
        catch (error) { document.getElementById('voiceProgress').textContent = 'Gagal: ' + error.message; this.disabled = false; }
    });
    document.getElementById('voiceLanguages').addEventListener('click', async function (event) {
        const cancelButton = event.target.closest('[data-cancel-voice]');
        if (cancelButton) {
            const job = voiceJobs[cancelButton.dataset.cancelVoice];
            if (!job?.id) return;
            cancelButton.disabled = true; cancelButton.textContent = 'Membatalkan…';
            try { await voicePost('voice-rtx.php', {action:'cancel', id:job.id}); pollVoiceRtx(false); } catch (error) { cmsToast(error.message, 'error'); }
            finally { cancelButton.disabled = false; cancelButton.textContent = 'Batalkan'; }
            return;
        }
        const addButton = event.target.closest('[data-add-welcome]');
        const generateButton = event.target.closest('[data-generate-voice]');
        const button = addButton || generateButton;
        if (!button) return;
        const progress = document.getElementById('voiceProgress');
        button.disabled = true;
        try {
            if (addButton) {
                const language = addButton.dataset.addWelcome;
                progress.textContent = 'Menerjemahkan welcome text ke ' + voiceLabels[language] + '…';
                const result = await voicePost('add-welcome-text.php', {id_lokasi:voiceLocation.value, language});
                voiceDatabase[voiceLocation.value].bahasa[language] = voiceDatabase[voiceLocation.value].bahasa[language] || {lokasi:'',welcomeText:''};
                voiceDatabase[voiceLocation.value].bahasa[language].welcomeText = result.text;
                const textarea = document.querySelector('[data-voice-code="' + CSS.escape(language) + '"]'); if (textarea) textarea.value = result.text;
                progress.textContent = result.message + ' Sekarang audio dapat dibuat.';
                renderVoiceTexts();
            } else if (generateButton.dataset.engine === 'rtx') {
                const language = generateButton.dataset.generateVoice;
                const result = await queueRtxVoice(language);
                progress.textContent = voiceCodes[language] + '.mp3 ' + (result.job.duplicate ? 'sudah ada di antrean RTX.' : 'masuk antrean RTX.');
            } else {
                const language = generateButton.dataset.generateVoice;
                await generateElevenVoice(language);
                progress.textContent = voiceCodes[language] + '.mp3 berhasil dibuat dengan ElevenLabs.';
                renderVoiceTexts();
            }
        } catch (error) { progress.textContent = 'Gagal: ' + error.message; }
        finally { if (addButton) button.disabled = false; else paintVoiceJob(generateButton.dataset.generateVoice); }
    });
    document.querySelectorAll('[data-generate-all]').forEach(allButton => allButton.addEventListener('click', async function () {
        const engine = allButton.dataset.generateAll;
        const progress = document.getElementById('voiceProgress');
        const languages = [...document.querySelectorAll('[data-voice-code]')].filter(textarea => textarea.value.trim()).map(textarea => textarea.dataset.voiceCode).filter(language => !voiceBusy(language));
        const skipped = document.querySelectorAll('[data-voice-code]').length - languages.length;
        if (!languages.length) { progress.textContent = 'Tidak ada teks yang bisa dibuat audionya (kosong atau sedang diproses).'; return; }
        document.querySelectorAll('[data-generate-all]').forEach(button => { button.disabled = true; });
        let completed = 0, failed = 0;
        try {
            if (engine === 'rtx') {
                for (const language of languages) { try { await queueRtxVoice(language); completed++; } catch (error) { failed++; } }
                progress.textContent = completed + ' audio masuk antrean RTX' + (skipped ? ' · ' + skipped + ' dilewati' : '') + (failed ? ' · ' + failed + ' gagal' : '') + '. Kemajuan tampil di tiap kartu.';
            } else {
                for (const language of languages) { try { await generateElevenVoice(language); completed++; } catch (error) { failed++; } }
                progress.textContent = completed + ' audio dibuat dengan ElevenLabs' + (skipped ? ' · ' + skipped + ' dilewati' : '') + (failed ? ' · ' + failed + ' gagal' : '') + '.';
                renderVoiceTexts();
            }
        } finally { document.querySelectorAll('[data-generate-all]').forEach(button => { button.disabled = false; }); }
    }));
}

// ---- Pemutar video gaya YouTube berwarna hijau: tombol play besar, bilah kontrol (progres, volume, kecepatan, layar penuh), kontrol menyembunyi otomatis
function mountVideoPlayer(video) {
    const I = {
        play: '<svg viewBox="0 0 24 24"><path d="M8 5.5v13a1 1 0 0 0 1.53.85l10-6.5a1 1 0 0 0 0-1.7l-10-6.5A1 1 0 0 0 8 5.5z"/></svg>',
        pause: '<svg viewBox="0 0 24 24"><rect x="6.5" y="5" width="4" height="14" rx="1.2"/><rect x="13.5" y="5" width="4" height="14" rx="1.2"/></svg>',
        replay: '<svg viewBox="0 0 24 24"><path d="M4 12a8 8 0 1 0 2.6-5.9"/><path d="M4 4v5h5"/></svg>',
        vol: '<svg viewBox="0 0 24 24"><path d="M4 9.5v5h3.5L12 19V5L7.5 9.5z"/><path d="M15.5 8.5a5 5 0 0 1 0 7M18 6a8.5 8.5 0 0 1 0 12"/></svg>',
        mute: '<svg viewBox="0 0 24 24"><path d="M4 9.5v5h3.5L12 19V5L7.5 9.5z"/><path d="m16 9 5 6M21 9l-5 6"/></svg>',
        full: '<svg viewBox="0 0 24 24"><path d="M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5"/></svg>',
        exit: '<svg viewBox="0 0 24 24"><path d="M9 4v5H4M15 4v5h5M9 20v-5H4M15 20v-5h5"/></svg>'
    };
    video.controls = false; video.removeAttribute('controls'); video.playsInline = true; video.preload = 'metadata';
    const shell = document.createElement('div'); shell.className = 'gv-player is-paused'; shell.tabIndex = 0; shell.hidden = true;
    video.parentNode.insertBefore(shell, video); shell.append(video);
    shell.insertAdjacentHTML('beforeend',
        '<button type="button" class="gv-big" aria-label="Putar video"><span class="gv-big-btn">' + I.play + '</span></button><div class="gv-spinner" aria-hidden="true"></div><div class="gv-toast" aria-live="polite"></div>'
        + '<div class="gv-bar"><div class="gv-progress" role="slider" tabindex="0" aria-label="Posisi video"><i class="gv-buf"></i><i class="gv-played"></i><i class="gv-knob"></i><span class="gv-tip">0:00</span></div>'
        + '<div class="gv-row"><button type="button" class="gv-btn gv-play" aria-label="Putar">' + I.play + '</button>'
        + '<div class="gv-vol"><button type="button" class="gv-btn gv-mute" aria-label="Bisukan">' + I.vol + '</button><input type="range" class="gv-vol-range" min="0" max="1" step="0.05" value="1" aria-label="Volume"></div>'
        + '<span class="gv-time">0:00 / 0:00</span><span class="gv-spacer"></span>'
        + '<button type="button" class="gv-btn gv-speed" aria-label="Kecepatan putar">1x</button><button type="button" class="gv-btn gv-full" aria-label="Layar penuh">' + I.full + '</button></div></div>');
    const q = selector => shell.querySelector(selector);
    const playBtn = q('.gv-play'), bigBtn = q('.gv-big'), progress = q('.gv-progress'), played = q('.gv-played'), buf = q('.gv-buf'), knob = q('.gv-knob'), tip = q('.gv-tip');
    const timeLabel = q('.gv-time'), muteBtn = q('.gv-mute'), volRange = q('.gv-vol-range'), speedBtn = q('.gv-speed'), fullBtn = q('.gv-full'), toast = q('.gv-toast');
    const fmt = seconds => { const total = Math.max(0, Math.floor(Number(seconds) || 0)); return Math.floor(total / 60) + ':' + String(total % 60).padStart(2, '0'); };
    let frame = 0, hideTimer = 0, toastTimer = 0, dragging = false; const speeds = [1, 1.25, 1.5, 2, 0.5];

    const sync = () => { shell.hidden = !video.getAttribute('src') || video.style.display === 'none'; };
    new MutationObserver(sync).observe(video, {attributes: true, attributeFilter: ['src', 'style']}); sync();
    const say = text => { toast.textContent = text; toast.classList.add('show'); clearTimeout(toastTimer); toastTimer = setTimeout(() => toast.classList.remove('show'), 900); };
    const paint = () => {
        const duration = video.duration || 0, ratio = duration ? video.currentTime / duration : 0;
        played.style.width = (ratio * 100) + '%'; knob.style.left = (ratio * 100) + '%'; timeLabel.textContent = fmt(video.currentTime) + ' / ' + fmt(duration);
        if (video.buffered.length) buf.style.width = (Math.min(1, video.buffered.end(video.buffered.length - 1) / (duration || 1)) * 100) + '%';
        if (!video.paused && !dragging) frame = requestAnimationFrame(paint);
    };
    const toggle = () => { if (video.ended) video.currentTime = 0; video.paused ? video.play().catch(() => {}) : video.pause(); };
    const wake = () => { shell.classList.remove('idle'); clearTimeout(hideTimer); if (!video.paused) hideTimer = setTimeout(() => shell.classList.add('idle'), 2600); };

    video.addEventListener('loadedmetadata', () => { if (!video.currentTime) video.currentTime = 0.05; paint(); });   // tampilkan bingkai pertama sebagai poster
    video.addEventListener('play', () => { shell.classList.remove('is-paused', 'is-ended'); playBtn.innerHTML = I.pause; playBtn.setAttribute('aria-label', 'Jeda'); cancelAnimationFrame(frame); frame = requestAnimationFrame(paint); wake(); });
    video.addEventListener('pause', () => { shell.classList.add('is-paused'); playBtn.innerHTML = video.ended ? I.replay : I.play; playBtn.setAttribute('aria-label', 'Putar'); shell.classList.remove('idle'); paint(); });
    video.addEventListener('ended', () => { shell.classList.add('is-ended'); playBtn.innerHTML = I.replay; paint(); });
    video.addEventListener('waiting', () => shell.classList.add('is-loading')); video.addEventListener('playing', () => shell.classList.remove('is-loading')); video.addEventListener('canplay', () => shell.classList.remove('is-loading'));
    video.addEventListener('progress', paint); video.addEventListener('timeupdate', () => { if (video.paused) paint(); });
    video.addEventListener('volumechange', () => { muteBtn.innerHTML = video.muted || video.volume === 0 ? I.mute : I.vol; volRange.value = video.muted ? 0 : video.volume; });

    bigBtn.addEventListener('click', toggle); playBtn.addEventListener('click', toggle);
    video.addEventListener('click', toggle); video.addEventListener('dblclick', () => fullBtn.click());
    muteBtn.addEventListener('click', () => { video.muted = !video.muted; });
    volRange.addEventListener('input', () => { video.muted = false; video.volume = Number(volRange.value); });
    speedBtn.addEventListener('click', () => { const next = speeds[(speeds.indexOf(video.playbackRate) + 1) % speeds.length]; video.playbackRate = next; speedBtn.textContent = next + 'x'; say('Kecepatan ' + next + 'x'); });
    const fullState = () => { fullBtn.innerHTML = document.fullscreenElement === shell ? I.exit : I.full; shell.classList.toggle('is-full', document.fullscreenElement === shell); };
    fullBtn.addEventListener('click', () => { if (document.fullscreenElement) document.exitFullscreen(); else shell.requestFullscreen?.().catch(() => {}); });
    document.addEventListener('fullscreenchange', fullState);

    // progres: klik / geser untuk lompat, tooltip waktu saat disorot
    const seekFrom = clientX => { const box = progress.getBoundingClientRect(), ratio = Math.max(0, Math.min(1, (clientX - box.left) / box.width)); if (video.duration) { video.currentTime = ratio * video.duration; paint(); } };
    progress.addEventListener('pointerdown', event => { dragging = true; progress.setPointerCapture(event.pointerId); shell.classList.add('scrubbing'); seekFrom(event.clientX); });
    progress.addEventListener('pointermove', event => { const box = progress.getBoundingClientRect(), ratio = Math.max(0, Math.min(1, (event.clientX - box.left) / box.width)); tip.textContent = fmt(ratio * (video.duration || 0)); tip.style.left = (ratio * 100) + '%'; if (dragging) seekFrom(event.clientX); });
    const endDrag = () => { if (!dragging) return; dragging = false; shell.classList.remove('scrubbing'); if (!video.paused) frame = requestAnimationFrame(paint); };
    progress.addEventListener('pointerup', endDrag); progress.addEventListener('pointercancel', endDrag);

    shell.addEventListener('pointermove', wake); shell.addEventListener('pointerleave', () => { if (!video.paused) shell.classList.add('idle'); });
    shell.addEventListener('keydown', event => {
        if (event.target.matches('input')) return;
        const key = event.key.toLowerCase();
        if (key === ' ' || key === 'k') { event.preventDefault(); toggle(); say(video.paused ? 'Putar' : 'Jeda'); }
        else if (key === 'arrowright') { event.preventDefault(); video.currentTime = Math.min(video.duration || 0, video.currentTime + 5); say('+5 detik'); }
        else if (key === 'arrowleft') { event.preventDefault(); video.currentTime = Math.max(0, video.currentTime - 5); say('\u22125 detik'); }
        else if (key === 'm') { event.preventDefault(); video.muted = !video.muted; say(video.muted ? 'Senyap' : 'Suara menyala'); }
        else if (key === 'f') { event.preventDefault(); fullBtn.click(); }
        wake();
    });
}

const videoLocation = document.getElementById('videoLocation');
const videoProbeToken = { mobile: 0, desktop: 0 };
function applyVideoMetaUi(type, info, path, onlineBases, stale) {
    const preview = document.getElementById(type + 'Preview');
    const status = document.getElementById(type + 'Status');
    const fileName = document.getElementById(type + 'FileName');
    const metaEl = document.getElementById(type + 'Meta');
    const onlineHint = document.getElementById(type + 'Online');
    const updateBanner = document.getElementById(type + 'UpdateBanner');
    const card = status.closest('.video-card'), note = document.getElementById(type + 'Note');

    const renderUpdateBanner = function (src) {
        if (!updateBanner) return;
        if (src && src.found && src.has_update) {
            const textEl = updateBanner.querySelector('.video-update-text');
            if (textEl) textEl.textContent = (src.reason || 'Ada update di folder sumber') + ': ' + src.name + ' (' + src.size_label + (src.updated_label ? ' · ' + src.updated_label : '') + ')';
            updateBanner.hidden = false;
        } else {
            updateBanner.hidden = true;
        }
    };

    const urlFor = function (extension, ver) {
        const relativeVideoPath = path.split('/').filter(Boolean).map(encodeURIComponent).join('/') + '/video/' + type + '.' + extension;
        const videoUrl = new URL(relativeVideoPath, activeProjectBaseUrl);
        videoUrl.searchParams.set('v', String(ver || Date.now()));
        return videoUrl.href;
    };

    const setMeta = function (text, title) {
        if (!metaEl) return;
        metaEl.textContent = text || '';
        metaEl.title = title || text || '';
        metaEl.hidden = !text;
    };

    const missing = function () {
        const optional = type === 'mobile';
        status.textContent = optional ? 'Belum ada \u00b7 opsional' : 'Belum ada'; status.className = 'media-status ' + (optional ? 'warn' : 'missing');
        card?.classList.toggle('is-warn', optional); card?.classList.toggle('is-missing', !optional); if (note) note.hidden = !optional;
        if (onlineHint) onlineHint.hidden = true;
        preview.removeAttribute('src'); preview.style.display = 'none';
        if (fileName) fileName.textContent = 'video/' + type + '.webm / .mp4';
        setMeta('');
        renderUpdateBanner(info && info.source);
    };

    const found = function (url, extension, online) {
        status.textContent = (online ? 'Tersedia online (' : 'Tersedia (') + extension.toUpperCase() + ')';
        status.className = 'media-status exists' + (online ? ' online' : '');
        preview.src = url; preview.style.display = 'block';
        card?.classList.remove('is-warn', 'is-missing'); if (note) note.hidden = true;
        if (fileName) {
            fileName.textContent = online
                ? url.replace(/^https?:\/\//i, '')
                : 'video/' + type + '.' + extension + (info && info.size_label ? ' \u00b7 ' + info.size_label : '');
        }
        if (!online && info && info.updated_label) {
            const parts = ['Diperbarui ' + info.updated_label];
            if (info.source_name) parts.push(info.source_name);
            setMeta(parts.join(' \u00b7 '), info.note || parts.join(' \u00b7 '));
        } else {
            setMeta('');
        }
        if (onlineHint) {
            onlineHint.hidden = !online;
            if (online) onlineHint.querySelector('span').textContent = 'Berkas belum ada di komputer ini, jadi pratinjau diambil dari tur online (' + new URL(url).host + '). Hanya dibaca: Upload tetap menyimpan ke folder lokal.';
        }
        renderUpdateBanner(info && info.source);
    };

    if (info && info.exists && info.ext) {
        found(urlFor(info.ext, Date.now()), info.ext, false);
        return;
    }

    // Fallback bila belum ada di lokal: cek tur online
    const candidates = [];
    onlineBases.forEach(function (base) { ['webm', 'mp4'].forEach(function (extension) { candidates.push([base + '/video/' + type + '.' + extension, extension]); }); });
    const probeOnline = function (index) {
        if (stale()) return;
        if (index >= candidates.length) { missing(); return; }
        const url = candidates[index][0], extension = candidates[index][1], test = document.createElement('video');
        let finished = false, timer = 0;
        const finish = function (ok) {
            if (finished) return; finished = true; clearTimeout(timer);
            test.removeAttribute('src'); test.load();
            if (stale()) return;
            if (ok) found(url, extension, true); else probeOnline(index + 1);
        };
        timer = setTimeout(function () { finish(false); }, 8000);
        test.preload = 'metadata'; test.muted = true;
        test.onloadedmetadata = function () { finish(true); }; test.onerror = function () { finish(false); };
        test.src = url;
    };
    probeOnline(0);
}

async function refreshVideoStatus(onlyType, announce) {
    if (!videoLocation || !videoLocation.value) return null;
    const option = videoLocation.selectedOptions[0], path = option.dataset.path;
    let onlineBases = [];
    try { onlineBases = JSON.parse(option.dataset.online || '[]').filter(function (url) { return /^https?:\/\//i.test(url); }); } catch (error) { onlineBases = []; }
    const types = (onlyType === 'mobile' || onlyType === 'desktop') ? [onlyType] : ['mobile', 'desktop'];
    const tokens = {};
    types.forEach(function (type) { tokens[type] = ++videoProbeToken[type]; });
    const staleOf = function (type) { return function () { return tokens[type] !== videoProbeToken[type]; }; };

    try {
        const qs = new URLSearchParams({ action: 'status', id_lokasi: videoLocation.value, _: String(Date.now()) });
        if (types.length === 1) qs.set('type', types[0]);
        const response = await fetch('upload-video.php?' + qs.toString(), { cache: 'no-store' });
        const result = await response.json();
        if (!response.ok || !result.success || !result.videos) throw new Error(result.message || 'Gagal memeriksa status video.');
        types.forEach(function (type) {
            if (staleOf(type)()) return;
            applyVideoMetaUi(type, result.videos[type] || null, path, onlineBases, staleOf(type));
        });
        if (announce && types.length === 1) {
            const info = result.videos[types[0]];
            const label = types[0] === 'desktop' ? 'Desktop' : 'Mobile';
            const progress = document.getElementById('videoProgress');
            if (progress && info) {
                if (info.source && info.source.found && info.source.has_update) {
                    progress.textContent = label + ': ditemukan video lebih baru di folder sumber (' + info.source.name + ' \u00b7 ' + info.source.size_label + (info.source.updated_label ? ' \u00b7 ' + info.source.updated_label : '') + '). Klik \u201cAmbil & Simpan\u201d untuk memperbarui.';
                } else if (info.exists) {
                    const srcNote = info.source && info.source.dir_configured && !info.source.dir_available ? ' (folder sumber sedang tidak terhubung)' : (info.source && info.source.found ? ' \u00b7 sudah versi terbaru dari folder sumber' : '');
                    progress.textContent = label + ' dimuat ulang' + srcNote + ' \u00b7 ' + info.size_label + (info.updated_label ? ' \u00b7 Diperbarui ' + info.updated_label : '') + '.';
                } else {
                    progress.textContent = label + ' belum ada di lokal' + (info.source && info.source.found ? ' (tersedia di folder sumber: ' + info.source.name + ').' : '.');
                }
            }
        }
        return result.videos;
    } catch (error) {
        // Fallback ke HEAD probe langsung jika endpoint status gagal
        types.forEach(function (type) {
            const stale = staleOf(type);
            const urlFor = function (extension) {
                const relativeVideoPath = path.split('/').filter(Boolean).map(encodeURIComponent).join('/') + '/video/' + type + '.' + extension;
                const videoUrl = new URL(relativeVideoPath, activeProjectBaseUrl);
                videoUrl.searchParams.set('v', Date.now());
                return videoUrl.href;
            };
            const probe = function (extensions) {
                if (stale()) return;
                if (!extensions.length) { applyVideoMetaUi(type, { exists: false }, path, onlineBases, stale); return; }
                fetch(urlFor(extensions[0]), { method: 'HEAD', cache: 'no-store' }).then(function (resp) {
                    if (stale()) return;
                    if (!resp.ok) { probe(extensions.slice(1)); return; }
                    applyVideoMetaUi(type, { exists: true, ext: extensions[0] }, path, onlineBases, stale);
                }).catch(function () { probe(extensions.slice(1)); });
            };
            probe(['webm', 'mp4']);
        });
        if (announce) {
            const progress = document.getElementById('videoProgress');
            if (progress) progress.textContent = 'Gagal memeriksa update: ' + error.message;
        }
        return null;
    }
}
if (videoLocation) {
    videoLocation.addEventListener('change', function () { refreshVideoStatus(); });
    ['mobilePreview', 'desktopPreview'].forEach(function (id) { const element = document.getElementById(id); if (element) mountVideoPlayer(element); });
    refreshVideoStatus();
    // tombol Load per kartu: muat ulang preview terbaru & cek apakah ada update di folder sumber
    document.querySelectorAll('[data-video-load]').forEach(function (btn) {
        btn.addEventListener('click', async function () {
            const type = btn.dataset.videoLoad;
            const span = btn.querySelector('span');
            const origText = span ? span.textContent : 'Load';
            const input = document.getElementById(type + 'File');
            if (input) input.value = '';
            btn.disabled = true; btn.classList.add('is-loading');
            if (span) span.textContent = 'Cek…';
            try { await refreshVideoStatus(type, true); }
            finally { btn.disabled = false; btn.classList.remove('is-loading'); if (span) span.textContent = origText; }
        });
    });
    // tombol Ambil & Simpan: salin langsung video terbaru dari folder sumber tanpa buka File Manager
    document.querySelectorAll('[data-video-pull]').forEach(function (btn) {
        btn.addEventListener('click', async function () {
            const type = btn.dataset.videoPull;
            const progress = document.getElementById('videoProgress');
            const origText = btn.textContent;
            btn.disabled = true; btn.textContent = 'Menyalin…';
            if (progress) progress.textContent = 'Menyalin video ' + type + ' terbaru dari folder sumber…';
            try {
                const form = new FormData();
                form.append('csrf', voiceCsrf);
                form.append('action', 'pull');
                form.append('id_lokasi', videoLocation.value);
                form.append('type', type);
                const response = await fetch('upload-video.php', { method: 'POST', body: form });
                const result = await response.json();
                if (!response.ok || !result.success) throw new Error(result.message || 'Gagal menyalin video dari folder sumber.');
                if (progress) progress.textContent = result.message;
                await refreshVideoStatus(type, false);
            } catch (error) {
                if (progress) progress.textContent = 'Gagal: ' + error.message;
            } finally {
                btn.disabled = false; btn.textContent = origText;
            }
        });
    });
    // file yang baru dipilih langsung dipratinjau di pemutar yang sama (belum diunggah); batal pilih = kembali ke video di server
    ['mobile', 'desktop'].forEach(function (type) {
        const input = document.getElementById(type + 'File'), preview = document.getElementById(type + 'Preview'), status = document.getElementById(type + 'Status'), fileName = document.getElementById(type + 'FileName');
        let objectUrl = '';
        input?.addEventListener('change', function () {
            if (objectUrl) { URL.revokeObjectURL(objectUrl); objectUrl = ''; }
            const file = input.files[0];
            if (!file) { refreshVideoStatus(); return; }
            objectUrl = URL.createObjectURL(file);
            preview.src = objectUrl; preview.style.display = 'block';
            status.textContent = 'Pratinjau file baru'; status.className = 'media-status pending';
            if (fileName) fileName.textContent = file.name;
            const metaEl = document.getElementById(type + 'Meta');
            if (metaEl) { metaEl.textContent = 'File baru dipilih · ' + (file.size / 1048576).toLocaleString('id-ID', { maximumFractionDigits: file.size >= 104857600 ? 0 : 1 }) + ' MB · belum disimpan'; metaEl.hidden = false; }
            const card = status.closest('.video-card'); card?.classList.remove('is-warn', 'is-missing'); const note = document.getElementById(type + 'Note'); if (note) note.hidden = true;
            document.getElementById('videoProgress').textContent = 'Pratinjau ' + type + ': ' + file.name + ' (belum diunggah). Tekan \u201cUpload & Timpa Video\u201d untuk menerapkan.';
        });
    });
    /* Upload dengan progres nyata (XHR, karena fetch tidak melaporkan progres kirim). Server lokal menerima ±300 MB/dtk, jadi upload
       yang lambat hampir selalu berarti file sumbernya dibaca lambat: mis. dipilih dari NAS (\\gvt-nas lewat Wi-Fi ±3-7 MB/dtk) atau
       Google Drive. Teks progres selalu diawali "Mengunggah"/"Menyimpan" agar cms-toast tidak memunculkan toast per pembaruan. */
    const uploadButton = document.getElementById('uploadVideo'), cancelUpload = document.getElementById('cancelVideoUpload'), uploadBar = document.getElementById('videoUploadBar');
    let uploadXhr = null;
    const sizeMb = (bytes) => (bytes / 1048576).toLocaleString('id-ID', { maximumFractionDigits: bytes >= 104857600 ? 0 : 1 });
    const etaText = (sec) => sec >= 90 ? Math.round(sec / 60) + ' mnt' : Math.max(1, Math.round(sec)) + ' dtk';
    const setUploadBar = (pct) => { uploadBar.firstElementChild.style.width = pct.toFixed(1) + '%'; uploadBar.setAttribute('aria-valuenow', String(Math.floor(pct))); };
    const localServer = /^(localhost|127\.|\[::1\]$)/.test(location.hostname);
    cancelUpload.addEventListener('click', () => { if (uploadXhr) uploadXhr.abort(); });
    uploadButton.addEventListener('click', async () => {
        const mobile = document.getElementById('mobileFile').files[0];
        const desktop = document.getElementById('desktopFile').files[0];
        const progress = document.getElementById('videoProgress');
        if (!mobile && !desktop) { progress.textContent = 'Pilih minimal satu file WebM atau MP4.'; return; }
        const form = new FormData();
        form.append('csrf', voiceCsrf); form.append('id_lokasi', videoLocation.value);
        if (mobile) form.append('mobile', mobile); if (desktop) form.append('desktop', desktop);
        const label = 'video ' + [mobile && 'mobile', desktop && 'desktop'].filter(Boolean).join(' + ');
        ['mobilePreview', 'desktopPreview'].forEach((id) => document.getElementById(id)?.pause());   // pratinjau yang diputar ikut membaca file yang sama dari sumbernya
        uploadButton.disabled = true; cancelUpload.hidden = false; cancelUpload.disabled = false; uploadBar.hidden = false; setUploadBar(0);
        progress.textContent = 'Mengunggah ' + label + ' (' + sizeMb((mobile?.size || 0) + (desktop?.size || 0)) + ' MB)…';
        const xhr = uploadXhr = new XMLHttpRequest(), started = performance.now(), samples = [];
        let slow = false;
        xhr.upload.onprogress = (event) => {
            if (!event.lengthComputable || !event.total) return;
            const now = performance.now(), pct = event.loaded / event.total * 100;
            samples.push([now, event.loaded]); while (samples.length > 2 && now - samples[0][0] > 5000) samples.shift();   // kecepatan 5 detik terakhir
            const span = (now - samples[0][0]) / 1000, rate = span > 0.4 ? (event.loaded - samples[0][1]) / span : 0;
            if (localServer && now - started > 3000 && rate > 0 && rate < 20 * 1048576) slow = true;
            let text = 'Mengunggah ' + label + ' · ' + Math.floor(pct) + '% · ' + sizeMb(event.loaded) + ' / ' + sizeMb(event.total) + ' MB';
            if (rate > 0 && event.loaded < event.total) text += ' · ' + (rate / 1048576).toLocaleString('id-ID', { maximumFractionDigits: 1 }) + ' MB/dtk · sisa ±' + etaText((event.total - event.loaded) / rate);
            if (slow) text += '. File terbaca lambat dari lokasinya (mis. folder NAS atau Google Drive); salin video ke disk laptop dulu agar upload hanya beberapa detik.';
            progress.textContent = text; setUploadBar(pct);
        };
        xhr.upload.onload = () => { setUploadBar(100); cancelUpload.disabled = true; progress.textContent = 'Menyimpan video di server…'; };   // body sudah terkirim: batal tidak lagi menjamin video lama utuh
        const finished = new Promise((resolve, reject) => {
            xhr.onload = () => resolve(xhr);
            xhr.onerror = () => reject(new Error('koneksi ke server terputus.'));
            xhr.onabort = () => reject(Object.assign(new Error('dibatalkan'), { aborted: true }));
        });
        xhr.open('POST', 'upload-video.php'); xhr.send(form);
        try {
            const response = await finished;
            let result;
            try { result = JSON.parse(response.responseText); }
            catch (_) { throw new Error(response.status === 413 ? 'Ukuran video melebihi batas upload server.' : 'Server mengembalikan respons yang tidak valid (HTTP ' + response.status + ').'); }
            if (response.status < 200 || response.status >= 300 || !result.success) throw new Error(result.message || 'Upload gagal.');
            progress.textContent = result.message + ' Waktu upload ±' + etaText((performance.now() - started) / 1000) + '.';
            document.getElementById('mobileFile').value = ''; document.getElementById('desktopFile').value = '';
            refreshVideoStatus();
        } catch (error) { progress.textContent = error.aborted ? 'Upload dibatalkan; video lama di tur tidak berubah.' : 'Gagal: ' + error.message; }
        finally { uploadXhr = null; uploadButton.disabled = false; cancelUpload.hidden = true; uploadBar.hidden = true; }
    });
}

const optimizerList = document.getElementById('optimizerList');
if (optimizerList) {
    const optimizerCsrf = cmsPageData.csrf;
    const optimizerLocation = cmsPageData.locationId;
    const optimizerTourPath = cmsPageData.tourPath;
    const optimizerProgress = document.getElementById('optimizerProgress');
    let optimizerImages = [];
    const formatBytes = bytes => bytes >= 1048576 ? (bytes / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(bytes / 1024)) + ' KB';
    const updateOptimizerSelection = () => {
        const selected = optimizerList.querySelectorAll('.optimizer-check:checked').length;
        document.getElementById('optimizerSelected').textContent = selected + ' gambar dipilih';
        const checks = Array.from(optimizerList.querySelectorAll('.optimizer-check'));
        document.getElementById('optimizerSelectAll').checked = checks.length > 0 && checks.every(input => input.checked);
    };
    const renderOptimizerImages = () => {
        const totalBytes = optimizerImages.reduce((sum,image)=>sum+image.bytes,0), recommended = optimizerImages.filter(image=>image.recommended).length;
        document.getElementById('optimizerSummary').textContent = optimizerImages.length + ' gambar · ' + formatBytes(totalBytes) + ' · ' + recommended + ' direkomendasikan';
        optimizerList.innerHTML = optimizerImages.length ? optimizerImages.map((image,index)=>'<label class="optimizer-item '+(image.recommended?'recommended':'')+'"><input type="checkbox" class="optimizer-check" value="'+index+'" '+(image.recommended?'checked':'')+'><span class="optimizer-thumb"><img src="'+escapeHtml(encodeURI(activeProjectBaseUrl+optimizerTourPath+'/'+image.path))+'" loading="lazy" alt=""></span><span class="optimizer-info"><strong>'+escapeHtml(image.path)+'</strong><small>'+image.width+' × '+image.height+' px · '+formatBytes(image.bytes)+'</small></span><em>'+(image.recommended?'Disarankan':'Opsional')+'</em></label>').join('') : '<div class="optimizer-loading">Tidak ada gambar JPG atau PNG yang dapat dioptimasi.</div>';
        optimizerList.querySelectorAll('.optimizer-check').forEach(input=>input.addEventListener('change',updateOptimizerSelection));updateOptimizerSelection();
    };
    const scanOptimizerImages = async () => {
        optimizerProgress.textContent='Memindai aset gambar…';document.getElementById('scanOptimizer').disabled=true;
        try { const response=await fetch('image-optimizer.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({csrf:optimizerCsrf,action:'scan',id_lokasi:optimizerLocation})});const result=await response.json();if(!response.ok||!result.success)throw new Error(result.message||'Pemindaian gagal.');optimizerImages=result.images;renderOptimizerImages();optimizerProgress.textContent='Pemindaian selesai. Pilih gambar yang akan dioptimasi.'; }
        catch(error){optimizerProgress.textContent='Gagal: '+error.message;optimizerList.innerHTML='<div class="optimizer-loading">Pemindaian gagal.</div>';}
        finally{document.getElementById('scanOptimizer').disabled=false;}
    };
    document.getElementById('scanOptimizer').addEventListener('click',scanOptimizerImages);
    document.getElementById('optimizerSelectAll').addEventListener('change',function(){optimizerList.querySelectorAll('.optimizer-check').forEach(input=>{input.checked=this.checked;});updateOptimizerSelection();});
    document.getElementById('runOptimizer').addEventListener('click',async function(){
        const files=Array.from(optimizerList.querySelectorAll('.optimizer-check:checked')).map(input=>optimizerImages[Number(input.value)].path);
        if(!files.length){optimizerProgress.textContent='Pilih minimal satu gambar.';return;}if(!await cuteConfirm({icon:'🖼️',title:'Optimasi '+files.length+' gambar?',message:'Gambar akan dikonversi dan dikompres. File asli disimpan otomatis di folder backup.',action:'Optimasi sekarang'}))return;
        this.disabled=true;optimizerProgress.textContent='Mengoptimasi '+files.length+' gambar…';
        try { const response=await fetch('image-optimizer.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({csrf:optimizerCsrf,action:'optimize',id_lokasi:optimizerLocation,files,max_width:Number(document.getElementById('optimizerMaxWidth').value),quality:Number(document.getElementById('optimizerQuality').value)})});const result=await response.json();if(!response.ok||!result.success)throw new Error(result.message||'Optimasi gagal.');const finalMessage=result.message+' Hemat '+formatBytes(result.saved_bytes)+'. Backup: '+result.backup+(result.errors.length?' · '+result.errors.length+' gagal.':'');await scanOptimizerImages();optimizerProgress.textContent=finalMessage; }
        catch(error){optimizerProgress.textContent='Gagal: '+error.message;}finally{this.disabled=false;}
    });
    scanOptimizerImages();
}

const skinPreviewFrame = document.getElementById('skinPreviewFrame');
const loadSkinPreview = document.getElementById('loadSkinPreview');
const skinPreviewModal = document.getElementById('skinPreviewModal');
if (skinPreviewFrame && loadSkinPreview && skinPreviewModal) {
    loadSkinPreview.addEventListener('click', function () {
        if (!skinPreviewFrame.getAttribute('src')) skinPreviewFrame.src = skinPreviewModal.dataset.previewUrl;
        skinPreviewModal.classList.add('open');
        skinPreviewModal.setAttribute('aria-hidden', 'false');
        document.body.classList.add('modal-open');
    });
    const closeSkinPreview = function () {
        skinPreviewModal.classList.remove('open');
        skinPreviewModal.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('modal-open');
        loadSkinPreview.focus({ preventScroll: true });
    };
    skinPreviewModal.querySelectorAll('[data-close-skin-preview]').forEach(function (button) { button.addEventListener('click', closeSkinPreview); });
    document.addEventListener('keydown', function (event) { if (event.key === 'Escape' && skinPreviewModal.classList.contains('open')) closeSkinPreview(); });
}

const tourPreviewModal = document.getElementById('tourPreviewModal');
if (tourPreviewModal) {
    const previewDialog = document.getElementById('tourPreviewDialog');
    const previewFrame = document.getElementById('tourPreviewFrame');
    const previewTitle = document.getElementById('tourPreviewTitle');
    const previewDevice = document.getElementById('tourPreviewDevice');
    const previewExternal = document.getElementById('tourPreviewExternal');
    document.querySelectorAll('[data-tour-preview]').forEach(function (button) {
        button.addEventListener('click', function () {
            const url = button.dataset.tourPreview;
            setTourPreviewDevice('laptop-hd');
            previewTitle.textContent = button.dataset.previewTitle || 'Preview Virtual Tour';
            previewExternal.href = url;
            previewFrame.src = url;
            tourPreviewModal.classList.add('open');
            tourPreviewModal.setAttribute('aria-hidden', 'false');
            document.body.classList.add('modal-open');
        });
    });
    const setTourPreviewDevice = function (device) {
        const profiles = {
            'desktop-fhd': {label:'Desktop Full HD',width:1920,height:1080,kind:'desktop'},
            'laptop-hd': {label:'Laptop HD',width:1366,height:768,kind:'desktop'},
            'desktop-small': {label:'Desktop ringkas',width:1280,height:720,kind:'desktop'},
            'iphone': {label:'iPhone 14',width:390,height:844,kind:'mobile'},
            'android': {label:'Android umum',width:360,height:800,kind:'mobile'},
            'mobile-small': {label:'HP kecil',width:320,height:568,kind:'mobile'}
        };
        const profile = profiles[device] || profiles['laptop-hd'];
        const canvas = document.getElementById('tourPreviewCanvas');
        const mockup = document.getElementById('tourDeviceMockup');
        mockup.className = 'tour-device-mockup ' + profile.kind;
        mockup.style.width = profile.width + 'px';
        mockup.style.height = profile.height + 'px';
        previewDevice.textContent = profile.label + ' · viewport ' + profile.width + ' × ' + profile.height + ' px';
        requestAnimationFrame(() => {
            const availableWidth = Math.max(1, canvas.clientWidth - 56);
            const availableHeight = Math.max(1, canvas.clientHeight - 56);
            const scale = Math.min(1, availableWidth / profile.width, availableHeight / profile.height);
            mockup.style.transform = 'scale(' + scale + ')';
        });
        tourPreviewModal.querySelectorAll('[data-tour-device]').forEach(function (button) { button.classList.toggle('active', button.dataset.tourDevice === device); });
    };
    tourPreviewModal.querySelectorAll('[data-tour-device]').forEach(function (button) { button.addEventListener('click', function () { setTourPreviewDevice(button.dataset.tourDevice); }); });
    const closeTourPreview = function () {
        tourPreviewModal.classList.remove('open');
        tourPreviewModal.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('modal-open');
        previewFrame.src = 'about:blank';
    };
    tourPreviewModal.querySelectorAll('[data-close-tour-preview]').forEach(function (button) { button.addEventListener('click', closeTourPreview); });
    document.addEventListener('keydown', function (event) { if (event.key === 'Escape' && tourPreviewModal.classList.contains('open')) closeTourPreview(); });
}

const healthDetailModal = document.getElementById('healthDetailModal');
const healthDetailResults = new Map();
const describeHealthProblem = function (check) {
    if (check.error) return check.error;
    if (check.status === 0) return 'Server tidak dapat dihubungi atau koneksi timeout.';
    if (check.status === 404) return 'File tidak ditemukan pada server deploy.';
    if (check.status === 401 || check.status === 403) return 'Akses ke file ditolak oleh server.';
    if (check.status >= 500) return 'Server deploy mengalami error internal.';
    if (check.status >= 400) return 'Request ditolak dengan HTTP ' + check.status + '.';
    if (check.latency_ms > 3000) return 'File dapat diakses, tetapi respons lebih lambat dari 3 detik.';
    return 'Komponen dapat diakses dengan normal.';
};
const showHealthDetail = function (locationId, result) {
    document.getElementById('healthDetailTitle').textContent = 'Health Check · ' + locationId;
    document.getElementById('healthDetailSubtitle').textContent = 'Diperiksa dalam ' + result.duration_ms + ' ms · ' + result.base_url;
    const summary = document.getElementById('healthDetailSummary');
    summary.className = 'health-detail-summary ' + (result.healthy ? 'healthy' : 'unhealthy');
    summary.innerHTML = '<strong>' + (result.healthy ? '✓ Deploy sehat' : '✕ Deploy bermasalah') + '</strong><span>' + (result.healthy ? 'Semua file utama dapat diakses.' : 'Ada file utama yang tidak dapat diakses. Penyebabnya ditampilkan di bawah.') + '</span>';
    document.getElementById('healthDetailList').innerHTML = result.checks.map(function (check) { return '<article class="' + (check.ok ? 'healthy' : 'unhealthy') + '"><div class="health-check-icon">' + (check.ok ? '✓' : '!') + '</div><div><strong>' + escapeHtml(check.label) + '</strong><small>' + escapeHtml(check.url) + '</small><p>' + escapeHtml(describeHealthProblem(check)) + '</p></div><span>HTTP ' + check.status + '<small>' + check.latency_ms + ' ms</small></span></article>'; }).join('');
    healthDetailModal.classList.add('open'); healthDetailModal.setAttribute('aria-hidden', 'false'); document.body.classList.add('modal-open');
};
if (healthDetailModal) {
    const closeHealthDetail = function () { healthDetailModal.classList.remove('open'); healthDetailModal.setAttribute('aria-hidden', 'true'); document.body.classList.remove('modal-open'); };
    healthDetailModal.querySelectorAll('[data-close-health-detail]').forEach(function (button) { button.addEventListener('click', closeHealthDetail); });
    document.addEventListener('keydown', function (event) { if (event.key === 'Escape' && healthDetailModal.classList.contains('open')) closeHealthDetail(); });
}
document.querySelectorAll('[data-health-check]').forEach(function (button) {
    button.addEventListener('click', async function () {
        if (healthDetailResults.has(button.dataset.healthCheck)) { showHealthDetail(button.dataset.healthCheck, healthDetailResults.get(button.dataset.healthCheck)); return; }
        button.disabled = true; button.className = 'health-check-button checking'; button.textContent = 'Memeriksa…';
        try {
            const response = await fetch('health-check.php', {method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({csrf:cmsPageData.csrf,id_lokasi:button.dataset.healthCheck})});
            const result = await response.json();
            if (!response.ok || !result.success) throw new Error(result.message || 'Health check gagal.');
            button.className = 'health-check-button ' + (result.healthy ? 'healthy' : 'unhealthy');
            button.textContent = result.healthy ? '✓ Sehat' : '✕ Bermasalah';
            button.title = result.checks.map(check => check.label + ': HTTP ' + check.status + ' · ' + check.latency_ms + ' ms').join('\n');
            healthDetailResults.set(button.dataset.healthCheck, result);
            showHealthDetail(button.dataset.healthCheck, result);
        } catch (error) { button.className = 'health-check-button unhealthy'; button.textContent = '✕ Gagal'; button.title = error.message; }
        finally { button.disabled = false; }
    });
});

const assetDetailModal = document.getElementById('assetDetailModal');
if (assetDetailModal) {
    const assetDetailList = document.getElementById('assetDetailList');
    document.querySelectorAll('[data-asset-details]').forEach(function (button) {
        button.addEventListener('click', function () {
            const assets = JSON.parse(button.dataset.assetDetails || '[]');
            const totalBytes = Number(button.dataset.assetTotal || 0);
            document.getElementById('assetDetailTitle').textContent = 'Ukuran Aset · ' + button.dataset.assetTitle;
            document.getElementById('assetDetailSubtitle').textContent = assets.length ? assets.length + ' aset melewati batas rekomendasi' : 'Semua aset dalam batas rekomendasi';
            document.getElementById('assetDetailTotal').textContent = (totalBytes / 1048576).toFixed(1) + ' MB';
            assetDetailList.innerHTML = assets.length ? assets.map(function (asset) { return '<article><div><strong>' + escapeHtml(asset.name) + '</strong><small>' + (asset.bytes / 1048576).toFixed(1) + ' MB</small></div><span>Perlu optimasi</span></article>'; }).join('') : '<div class="asset-detail-clean">✓ Tidak ada aset besar yang perlu dioptimasi.</div>';
            assetDetailModal.classList.add('open'); assetDetailModal.setAttribute('aria-hidden', 'false'); document.body.classList.add('modal-open');
        });
    });
    const closeAssetDetail = function () { assetDetailModal.classList.remove('open'); assetDetailModal.setAttribute('aria-hidden', 'true'); document.body.classList.remove('modal-open'); };
    assetDetailModal.querySelectorAll('[data-close-asset-detail]').forEach(function (button) { button.addEventListener('click', closeAssetDetail); });
    document.addEventListener('keydown', function (event) { if (event.key === 'Escape' && assetDetailModal.classList.contains('open')) closeAssetDetail(); });
}
