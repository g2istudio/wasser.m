// Product cards come from the database: /data/catalog.js sets window.WM_PRODUCTS.
const products=Array.isArray(window.WM_PRODUCTS)?window.WM_PRODUCTS:[];
const MAX_COMPARE=4;

function storageGet(key,fallback){try{const v=localStorage.getItem(key);return v===null?fallback:v}catch(e){return fallback}}
function storageSet(key,value){try{localStorage.setItem(key,value)}catch(e){}}
let selected=[];
try{selected=JSON.parse(storageGet('wasserCompare','[]'))||[]}catch(e){selected=[]}
try{const sharedIds=new URLSearchParams(location.search).get('ids');if(sharedIds&&/(^|\/)compare(?:\.html)?\/?$/.test(location.pathname))selected=sharedIds.split(',').map(x=>x.trim()).filter(Boolean)}catch(e){}
selected=selected.filter((id,i,a)=>products.some(product=>product.id===id)&&a.indexOf(id)===i).slice(0,MAX_COMPARE);
storageSet('wasserCompare',JSON.stringify(selected));
const isComparePage=/(^|\/)compare(?:\.html)?\/?$/.test(location.pathname);
let compareDockActivated=isComparePage;
let compareDockDismissed=false;
const lang=()=>storageGet('wasserLang','de');
const tr=(de,en)=>lang()==='de'?de:en;
// absolute from the site root: relative "products/x" on /products/ became /products/products/x (404s in Search Console)
function basePrefix(){return '/'}
function catalogImageSrc(src){return /^https?:\/\//i.test(String(src||''))?src:basePrefix()+src}
function save(){storageSet('wasserCompare',JSON.stringify(selected));renderDock()}
function addCompare(id){compareDockActivated=true;compareDockDismissed=false;if(selected.includes(id)){selected=selected.filter(x=>x!==id)}else{if(selected.length>=MAX_COMPARE){alert(tr(`Es können maximal ${MAX_COMPARE} Geräte verglichen werden`,`You can compare a maximum of ${MAX_COMPARE} devices`));return}selected.push(id)}save()}
function ensureCompareDock(){
 let dock=document.querySelector('.compare-dock');if(!dock){dock=document.createElement('div');dock.className='compare-dock';document.body.appendChild(dock)}dock.setAttribute('aria-live','polite');
 dock.innerHTML=`<button class="compare-dock-close" type="button" data-compare-close aria-label="${tr('Vergleichsleiste schließen','Close comparison bar')}">×</button><div class="compare-dock-summary"><strong>${tr('Vergleich','Compare')} <span class="count">0/${MAX_COMPARE}</span></strong><div class="compare-items"></div></div><button class="btn primary small compare-dock-action" type="button" data-go-compare>${tr('Jetzt vergleichen','Compare now')}</button>`;
}
function renderDock(){ensureCompareDock();const dock=document.querySelector('.compare-dock');if(!dock)return;document.querySelectorAll('[data-compare]').forEach(button=>{const active=selected.includes(button.dataset.compare);button.classList.toggle('is-selected',active);button.setAttribute('aria-pressed',String(active))});if(!selected.length||!compareDockActivated||compareDockDismissed){dock.classList.remove('show');return}dock.classList.add('show');dock.querySelector('.compare-items').innerHTML=selected.map(id=>{const p=products.find(x=>x.id===id);return p?`<div class="compare-mini"><span>${p.brand} ${p.name}</span><button type="button" data-compare-remove="${p.id}" aria-label="${tr('Aus Vergleich entfernen','Remove from comparison')}">×</button></div>`:''}).join('');dock.querySelector('.count').textContent=`${selected.length}/${MAX_COMPARE}`}
function goCompare(){location.href=basePrefix()+'compare'+(selected.length?'?ids='+selected.map(encodeURIComponent).join(','):'')}

function ensureMobileNavigation(){
 document.querySelectorAll('.site-header').forEach(header=>{
  const shell=header.querySelector('.header-shell');if(!shell)return;
  let tools=shell.querySelector('.header-tools');if(!tools){tools=document.createElement('div');tools.className='header-tools';shell.appendChild(tools)}
  let menuButton=shell.querySelector('.mobile-menu-btn');if(!menuButton){menuButton=document.createElement('button');menuButton.className='icon-btn mobile-menu-btn';menuButton.type='button';menuButton.setAttribute('aria-expanded','false');menuButton.setAttribute('aria-label',tr('Menü öffnen','Open menu'));menuButton.textContent='☰'}if(menuButton.parentElement!==tools)tools.appendChild(menuButton)
  if(!header.querySelector('.mobile-nav-panel')){const panel=document.createElement('div');panel.className='mobile-nav-panel';panel.setAttribute('aria-hidden','true');const prefix=basePrefix();panel.innerHTML=`<div class="container mobile-nav-inner"><a href="${prefix}products">${tr('Produkte','Products')}</a><a href="${prefix}brands">${tr('Marken','Brands')}</a><a href="${prefix}compare">${tr('Vergleichen','Compare')}</a><a href="${prefix}hydrogen-bottles">Hydrogenflaschen</a><a href="${prefix}community">Community</a><a href="${prefix}knowledge">${tr('Wissen','Knowledge')}</a></div>`;header.appendChild(panel)}
 });
}
function linkProductCardImages(root=document){
 root.querySelectorAll('.product-card[data-product-id]').forEach(card=>{
  const photo=card.querySelector(':scope > .photo');if(!photo)return;
  const product=products.find(item=>item.id===card.dataset.productId);if(!product?.url)return;
  const link=document.createElement('a');link.className='product-photo-link';link.href=basePrefix()+product.url;link.setAttribute('aria-label',`${product.brand} ${product.name} – ${tr('Produktseite öffnen','Open product page')}`);
  photo.replaceWith(link);link.appendChild(photo);
 });
}
function productMatches(q){q=(q||'').trim().toLowerCase();if(!q)return products;return products.filter(p=>`${p.brand} ${p.name} ${p.cat}`.toLowerCase().includes(q)).slice(0,8)}
function suggestionHTML(p){return `<div class="autocomplete-item" role="option" tabindex="0" data-id="${p.id}"><img src="${catalogImageSrc(p.image)}" alt=""><div><b>${p.brand} ${p.name}</b><span>${p.cat} · ${p.price}</span></div></div>`}
function navigateToProduct(p){if(p) location.href=basePrefix()+p.url}

function setupGeneralAutocomplete(){
  document.querySelectorAll('.product-search:not(.compare-search)').forEach(input=>{
    if(input.dataset.searchReady==='1')return;
    input.dataset.searchReady='1';
    const parent=input.closest('.searchbar')||input.parentElement;
    let box=parent.querySelector('.autocomplete-results');
    if(!box){box=document.createElement('div');box.className='autocomplete-results';box.setAttribute('role','listbox');parent.appendChild(box)}
    const button=parent.querySelector('button');
    let currentMatches=[];
    function draw(force=false){
      const q=input.value.trim();
      currentMatches=productMatches(q);
      box.innerHTML=currentMatches.length?currentMatches.map(suggestionHTML).join(''):`<div class="search-no-results">${tr('Keine passenden Produkte gefunden','No matching products found')}</div>`;
      box.classList.toggle('show',force||q.length>0);
      box.querySelectorAll('.autocomplete-item').forEach(el=>{
        const choose=()=>navigateToProduct(products.find(x=>x.id===el.dataset.id));
        el.addEventListener('click',choose);
        el.addEventListener('keydown',e=>{if(e.key==='Enter'||e.key===' '){e.preventDefault();choose()}});
      });
    }
    function submit(){
      const q=input.value.trim();
      const exact=productMatches(q)[0];
      if(exact){navigateToProduct(exact);return}
      if(q) location.href=basePrefix()+'products?q='+encodeURIComponent(q);
      else draw(true);
    }
    input.addEventListener('input',()=>draw(false));
    input.addEventListener('focus',()=>{if(input.value.trim())draw(false)});
    input.addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();submit()}else if(e.key==='Escape'){box.classList.remove('show')}});
    if(button)button.addEventListener('click',e=>{e.preventDefault();submit()});
    document.addEventListener('click',e=>{if(!parent.contains(e.target))box.classList.remove('show')});
  });
}

function setupBrandSearch(){
  const page=document.querySelector('input[placeholder="Search manufacturer"],input[placeholder="Hersteller suchen"]');
  if(!page)return;
  const grid=page.closest('.container')?.querySelector('.article-grid');
  if(!grid)return;
  const cards=[...grid.querySelectorAll('.article-card')];
  const button=page.closest('.searchbar')?.querySelector('button');
  function filter(){
    const q=page.value.trim().toLowerCase();
    let visible=0;
    cards.forEach(card=>{const match=!q||card.textContent.toLowerCase().includes(q);card.style.display=match?'':'none';if(match)visible++});
    let empty=grid.parentElement.querySelector('.brand-search-empty');
    if(!empty){empty=document.createElement('div');empty.className='brand-search-empty panel';empty.style.display='none';grid.after(empty)}
    empty.textContent=tr('Keine passende Marke gefunden.','No matching brand found.');
    empty.style.display=visible?'none':'block';
  }
  page.classList.remove('product-search');
  page.addEventListener('input',filter);
  page.addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();filter()}});
  if(button)button.addEventListener('click',e=>{e.preventDefault();filter()});
}

function setupProductsQueryFilter(){
  if(!/(^|\/)products(?:\.html)?\/?$/.test(location.pathname))return;
  const q=new URLSearchParams(location.search).get('q');
  if(!q)return;
  const cards=[...document.querySelectorAll('.product-card')];
  cards.forEach(card=>{card.style.display=card.textContent.toLowerCase().includes(q.toLowerCase())?'':'none'});
}

function initComparePage(){
  if(!document.getElementById('slot0'))return;
  ensureCompareSlots();
  const slots=[...Array(MAX_COMPARE).keys()].map(i=>document.getElementById('slot'+i)).filter(Boolean);

  const syncClearButton=input=>{
    const clear=input.parentElement.querySelector('.search-clear-btn');
    if(!clear)return;
    const hasValue=input.value.trim().length>0;
    clear.classList.toggle('show',hasValue);
    clear.tabIndex=hasValue?0:-1;
    clear.setAttribute('aria-hidden',hasValue?'false':'true');
  };

  const refreshSlotValues=()=>{
    slots.forEach((slot,index)=>{
      const product=products.find(p=>p.id===selected[index]);
      slot.value=product?`${product.brand} ${product.name}`:'';
      syncClearButton(slot);
    });
  };

  slots.forEach((input,i)=>{
    const box=input.parentElement.querySelector('.autocomplete-results');
    const current=products.find(p=>p.id===selected[i]);
    if(current)input.value=`${current.brand} ${current.name}`;
    syncClearButton(input);

    function draw(){
      const matches=productMatches(input.value);
      box.innerHTML=matches.length?matches.map(suggestionHTML).join(''):`<div class="search-no-results">${tr('Keine passenden Produkte gefunden','No matching products found')}</div>`;
      box.classList.add('show');
      box.querySelectorAll('.autocomplete-item').forEach(el=>el.onclick=()=>{
        const id=el.dataset.id;
        if(selected.includes(id)&&selected[i]!==id)return;
        selected[i]=id;
        selected=selected.filter(Boolean).slice(0,MAX_COMPARE);
        save();
        refreshSlotValues();
        box.classList.remove('show');
        renderCompareTable();
      });
    }

    input.addEventListener('input',()=>{
      if(!input.value.trim()&&selected[i]){
        selected.splice(i,1);
        save();
        refreshSlotValues();
        renderCompareTable();
        box.classList.remove('show');
        return;
      }
      syncClearButton(input);
      draw();
    });
    input.addEventListener('focus',draw);
    input.addEventListener('keydown',e=>{if(e.key==='Escape')box.classList.remove('show')});
  });

  document.addEventListener('click',e=>{
    document.querySelectorAll('.compare-slot .autocomplete-results').forEach(box=>{
      if(!box.parentElement.contains(e.target))box.classList.remove('show');
    });
  });
  window.initCompareRefresh=refreshSlotValues;
  refreshSlotValues();
  renderCompareTable();
}
function ensureCompareSlots(){
 const first=document.querySelector('.compare-slot');if(!first)return;
 const wrap=first.parentElement;
 for(let i=0;i<MAX_COMPARE;i++){
  if(document.getElementById('slot'+i))continue;
  const slot=first.cloneNode(true);
  slot.querySelector('b').textContent=`${tr('Produkt','Product')} ${i+1}`;
  const input=slot.querySelector('input');input.id='slot'+i;input.value='';
  slot.querySelector('.autocomplete-results').innerHTML='';
  wrap.appendChild(slot);
 }
 wrap.classList.add('compare-page-4');
 if(!document.getElementById('compareTools')){
  const tools=document.createElement('div');tools.id='compareTools';tools.className='compare-tools';
  tools.innerHTML=`<label class="compare-toggle"><input type="checkbox" id="compareOnlyDiff"> ${tr('Nur Unterschiede','Only differences')}</label><label class="compare-toggle"><input type="checkbox" id="compareHideEmpty" checked> ${tr('Leere Zeilen ausblenden','Hide empty rows')}</label><span class="compare-tools-note" id="compareHiddenNote"></span><button type="button" class="btn small" id="compareShare">🔗 ${tr('Link kopieren','Copy link')}</button>`;
  wrap.insertAdjacentElement('afterend',tools);
  tools.addEventListener('change',renderCompareTable);
  tools.querySelector('#compareShare').addEventListener('click',()=>{const url=location.origin+location.pathname+(selected.length?'?ids='+selected.join(','):'');(navigator.clipboard?navigator.clipboard.writeText(url):Promise.reject()).then(()=>{tools.querySelector('#compareShare').textContent='✓ '+tr('Kopiert','Copied')}).catch(()=>prompt(tr('Link zum Vergleich','Comparison link'),url))});
 }
}
function compareNumber(product,key){
 if(key==='price')return typeof product.priceValue==='number'?product.priceValue:null;
 const raw=product[key];if(raw===undefined||raw===null)return null;
 if(typeof raw==='number')return raw;
 const str=String(raw).replace(/\s/g,'');const m=str.match(/(\d+(?:[.,]\d+)?)/);if(!m)return null;
 let n=parseFloat(m[1].replace(',','.'));
 if(key==='flow'){if(/gpd/i.test(str))n=n*3.785/1440;else if(/l\/h/i.test(str))n=n/60;else if(!/l\/min|lpm/i.test(str))return null}
 if(key==='warranty'&&/monat|month/i.test(str))n=n/12;
 return n;
}
const compareBetter={price:'min',flow:'max',noise:'min',power:'min',warranty:'max',liter:'min',maint:'min',tco5:'min'};
function renderCompareTable(){
 const table=document.getElementById('comparison');if(!table)return;
 const ps=selected.map(id=>products.find(p=>p.id===id)).filter(Boolean);
 if(/(^|\/)compare(?:\.html)?\/?$/.test(location.pathname)){const q=ps.length?'?ids='+ps.map(p=>encodeURIComponent(p.id)).join(','):'';if(location.search!==q)history.replaceState(null,'',location.pathname+q)}
 if(ps.length<2){table.innerHTML=`<div style="padding:25px">${tr('Fügen Sie mindestens zwei Geräte zum Vergleich hinzu.','Add at least two products to compare.')}</div>`;return}
 const rows=[
  [tr('Allgemein','General'),null],[tr('Kategorie','Category'),'cat'],[tr('Preis','Price'),'price'],[tr('Markenland','Brand country'),'country'],
  [tr('Kosten','Costs'),null],[tr('Kosten pro Liter','Cost per liter'),'liter'],[tr('Jährliche Wartung','Annual maintenance'),'maint'],[tr('Gesamtkosten 5 Jahre','Total cost 5 years'),'tco5'],
  [tr('Bauart','Configuration'),null],[tr('Installation','Installation'),'installation'],[tr('Filterstufen','Filter stages'),'stages'],[tr('Abmessungen','Dimensions'),'dimensions'],
  [tr('Leistung','Performance'),null],[tr('Durchfluss','Flow rate'),'flow'],[tr('Membran','Membrane'),'membrane'],
  [tr('Filtration','Filtration'),null],['PFAS','pfas'],[tr('Viren','Viruses'),'viruses'],[tr('Bakterien','Bacteria'),'bacteria'],[tr('Nitrate','Nitrates'),'nitrates'],[tr('Blei','Lead'),'lead'],[tr('Arsen','Arsenic'),'arsenic'],[tr('Mikroplastik','Microplastics'),'micro'],
  [tr('Wasserqualität','Water quality'),null],['TDS','tds'],[tr('Remineralisierung','Remineralization'),'remin'],
  [tr('Betrieb','Operation'),null],[tr('Geräuschpegel','Noise'),'noise'],[tr('Stromverbrauch','Power'),'power'],[tr('Garantie','Warranty'),'warranty']
 ];
 const value=(product,key)=>{let current=product[key];if(key==='cat'&&product.cat_de&&lang()==='de')current=product.cat_de;if(key==='tco5'&&product.tco)current=product.tco.total5y_label;if(key==='liter'&&product.tco&&(!current||current==='—'))current=product.tco.per_liter_label;if(key==='maint'&&product.tco&&(!current||current==='—'))current=product.tco.filters_per_year_label;const missing=typeof current==='string'&&['not published','nicht veröffentlicht','n/a','—','-'].includes(current.trim().toLowerCase());return current===undefined||current===null||current===''||missing?'—':current};
 const onlyDiff=document.getElementById('compareOnlyDiff')?.checked;
 const hideEmpty=document.getElementById('compareHideEmpty')?.checked;
 let hidden=0;
 const visibleRows=[];
 rows.forEach((r,idx)=>{
  if(!r[1]){visibleRows.push(r);return}
  const vals=ps.map(p=>String(value(p,r[1])));
  if(hideEmpty&&vals.every(v=>v==='—')){hidden++;return}
  if(onlyDiff&&vals.every(v=>v===vals[0])){hidden++;return}
  visibleRows.push(r);
 });
 const cleaned=visibleRows.filter((r,i)=>r[1]||(visibleRows[i+1]&&visibleRows[i+1][1]));
 const note=document.getElementById('compareHiddenNote');if(note)note.textContent=hidden?`${hidden} ${tr('Zeilen ausgeblendet','rows hidden')}`:'';
 const best=key=>{const dir=compareBetter[key];if(!dir)return null;const nums=ps.map(p=>key==='tco5'?(p.tco?p.tco.total5y:null):compareNumber(p,key));const valid=nums.filter(n=>typeof n==='number'&&!isNaN(n));if(valid.length<2)return null;const target=dir==='min'?Math.min(...valid):Math.max(...valid);if(valid.every(n=>n===target))return null;return nums.map(n=>n===target)};
 const img=p=>p.image?`<img class="compare-thumb" src="${/^https?:/.test(p.image)?p.image:basePrefix()+p.image}" alt="" loading="lazy">`:'';
 table.innerHTML=`<table class="compare-table compare-cols-${ps.length}"><thead><tr><th>${tr('Parameter','Parameter')}</th>${ps.map(p=>`<th><a href="${basePrefix()+p.url}" class="compare-head-link">${img(p)}<span>${p.brand}</span><strong>${p.name}</strong></a><button type="button" class="compare-remove-col" data-remove-col="${p.id}" aria-label="${tr('Entfernen','Remove')}">×</button></th>`).join('')}</tr></thead><tbody>${cleaned.map(r=>{if(!r[1])return `<tr class="group-row"><td colspan="${ps.length+1}">${r[0]}</td></tr>`;const b=best(r[1]);return `<tr><td>${r[0]}</td>${ps.map((p,i)=>`<td${b&&b[i]?' class="is-best" title="'+tr('Bester Wert','Best value')+'"':''}>${value(p,r[1])}</td>`).join('')}</tr>`}).join('')}</tbody></table>`;
 table.querySelectorAll('[data-remove-col]').forEach(btn=>btn.addEventListener('click',()=>{selected=selected.filter(id=>id!==btn.dataset.removeCol);save();if(typeof initCompareRefresh==='function')initCompareRefresh();renderCompareTable()}));
}
function setupSearchClearButtons(){
  const inputs=[...document.querySelectorAll('.product-search, input[placeholder="Search manufacturer"], input[placeholder="Hersteller suchen"], input[type="search"]')];
  inputs.forEach(input=>{
    if(input.dataset.clearReady==='1')return;
    const parent=input.parentElement;
    if(!parent)return;
    if(input.id==='brandDirectorySearch' || parent.querySelector('.field-clear')){
      input.dataset.clearReady='1';
      return;
    }
    input.dataset.clearReady='1';
    const clear=document.createElement('button');
    clear.type='button';
    clear.className='search-clear-btn';
    clear.setAttribute('aria-label',tr('Suchfeld leeren','Clear search field'));
    clear.setAttribute('title',tr('Suchfeld leeren','Clear search field'));
    clear.innerHTML='×';
    input.insertAdjacentElement('afterend',clear);
    const update=()=>{
      const hasValue=input.value.length>0;
      clear.classList.toggle('show',hasValue);
      clear.tabIndex=hasValue?0:-1;
      clear.setAttribute('aria-hidden',hasValue?'false':'true');
    };
    clear.addEventListener('click',e=>{
      e.preventDefault();
      e.stopPropagation();
      input.value='';
      input.dispatchEvent(new Event('input',{bubbles:true}));
      input.dispatchEvent(new Event('change',{bubbles:true}));
      parent.querySelectorAll('.autocomplete-results').forEach(box=>box.classList.remove('show'));
      update();
      input.focus();
    });
    input.addEventListener('input',update);
    input.addEventListener('change',update);
    update();
  });
}

document.addEventListener('DOMContentLoaded',()=>{
  ensureMobileNavigation();
  ensureCompareDock();
  renderDock();
  setupSearchClearButtons();
  setupBrandSearch();
  initComparePage();
  setupGeneralAutocomplete();
  setupProductsQueryFilter();
  linkProductCardImages();
  document.addEventListener('click',event=>{
    const compareButton=event.target.closest('[data-compare]');if(compareButton){event.preventDefault();addCompare(compareButton.dataset.compare);return}
    const removeButton=event.target.closest('[data-compare-remove]');if(removeButton){event.preventDefault();compareDockDismissed=false;selected=selected.filter(id=>id!==removeButton.dataset.compareRemove);save();return}
    if(event.target.closest('[data-compare-close]')){compareDockDismissed=true;renderDock();return}
    if(event.target.closest('[data-go-compare]'))goCompare();
  });
});


// Base ratings (e.g. imported reviews) come from the database via window.WM_PRODUCTS.
function productRatingSeedFor(id){const p=products.find(x=>x.id===id);const avg=Number(p&&p.rating),count=Number(p&&p.reviews);return avg>0&&count>0?{average:avg,count}:{average:0,count:0}}
function getReviewStore(){try{return JSON.parse(storageGet('wasserProductReviews','{}'))||{}}catch(e){return {}}}
function saveReviewStore(data){storageSet('wasserProductReviews',JSON.stringify(data))}
function sendReviewToServer(pid,r,form){try{const fd=new FormData();fd.append('product_id',pid);fd.append('name',r.name||'');fd.append('rating',r.rating);fd.append('comment',r.comment);Object.entries(r.scores||{}).forEach(([k,v])=>{if(v)fd.append('scores['+k+']',v)});(r.pros||[]).forEach(x=>fd.append('pros[]',x));(r.cons||[]).forEach(x=>fd.append('cons[]',x));fd.append('locale',document.documentElement.lang==='en'?'en':'de');fd.append('website','');if(form){if(form.purchase_note&&form.purchase_note.value.trim())fd.append('purchase_note',form.purchase_note.value.trim());if(form.photos)[...form.photos.files].slice(0,3).forEach(f=>fd.append('photos[]',f))}return fetch('/api/reviews',{method:'POST',headers:{'Accept':'application/json'},body:fd}).then(async res=>{if(res.ok)return;const err=new Error('review rejected');err.status=res.status;err.errors=(await res.json().catch(()=>({}))).errors||{};throw err})}catch(e){return Promise.reject(e)}}
function reviewErrorText(err){
 if(err.status===429)return tr('Zu viele Versuche. Bitte warten Sie einige Minuten und senden Sie die Bewertung erneut.','Too many attempts. Please wait a few minutes and send the review again.');
 const fields=Object.keys(err.errors||{});
 if(fields.includes('comment'))return tr('Der Kommentar muss mindestens 10 Zeichen lang sein.','The comment must be at least 10 characters long.');
 if(fields.some(f=>f.startsWith('photos')))return tr('Fotos: höchstens 3 Dateien, JPG, PNG oder WebP, je bis 5 MB.','Photos: up to 3 files, JPG, PNG or WebP, 5 MB each.');
 return tr('Die Bewertung konnte nicht gesendet werden. Bitte versuchen Sie es erneut.','The review could not be sent. Please try again.');
}
const serverReviews={};
function getProductReviews(id){const server=serverReviews[id]||[];const texts=new Set(server.map(r=>r.comment));return server.concat((getReviewStore()[id]||[]).filter(r=>!texts.has(r.comment)))}
function loadServerReviews(){const ids=new Set([...document.querySelectorAll('[data-review-list],[data-review-product]')].map(el=>el.dataset.reviewList||el.dataset.reviewProduct).filter(Boolean));ids.forEach(id=>{fetch('/api/reviews?product_id='+encodeURIComponent(id),{headers:{Accept:'application/json'}}).then(r=>r.ok?r.json():null).then(d=>{if(!d||!Array.isArray(d.data))return;serverReviews[id]=d.data;document.querySelectorAll('[data-review-list]').forEach(el=>{if(el.dataset.reviewList===id)renderReviewList(el)});if(typeof refreshProductRatings==='function')refreshProductRatings()}).catch(()=>{})})}
function calculateProductRating(id){const seed=productRatingSeedFor(id);const reviews=getProductReviews(id);const total=seed.average*seed.count+reviews.reduce((s,r)=>s+Number(r.rating||0),0);const count=seed.count+reviews.length;return {average:count?total/count:0,count}}
function starText(value){const full=Math.round(value);return '★★★★★'.slice(0,full)+'☆☆☆☆☆'.slice(0,5-full)}
function ratingStars(value){const percent=Math.max(0,Math.min(100,(Number(value)||0)/5*100));return `<span class="rating-stars" style="--rating-fill:${percent}%" aria-label="${(Number(value)||0).toFixed(2)} von 5 Sternen"><span>★★★★★</span></span>`}
function getRatingDimensions(id){
 const keys=['quality','usability','service','price'];
 const reviews=getProductReviews(id);
 return Object.fromEntries(keys.map(key=>{const values=reviews.map(review=>Number(review.scores?.[key])).filter(value=>value>=1&&value<=5);return [key,values.length?values.reduce((sum,value)=>sum+value,0)/values.length:null]}));
}
function getFrequentFeedback(id,key){
 const counts=new Map();
 getProductReviews(id).flatMap(review=>review[key]||[]).forEach(item=>{const clean=String(item).trim();if(clean)counts.set(clean,(counts.get(clean)||0)+1)});
 return [...counts.entries()].sort((a,b)=>b[1]-a[1]).slice(0,4).map(([text,count])=>({text,count}));
}
function ratingDimensionHTML(label,value){
 const score=value==null?'—':value.toFixed(2);
 const width=value==null?0:value/5*100;
 return `<div class="rating-dimension"><div><span>${label}</span><strong>${score}</strong></div><div class="rating-track"><i style="width:${width}%"></i></div></div>`;
}
function renderRatingExperience(){
 document.querySelectorAll('.product-card[data-product-id]').forEach(card=>{
   const id=card.dataset.productId;
   const result=calculateProductRating(id);
   const photo=card.querySelector('.photo');
   if(photo){let badge=photo.querySelector('.product-rating-badge');if(!badge){badge=document.createElement('span');badge.className='product-rating-badge';photo.appendChild(badge)}badge.innerHTML=result.count?`★ <b>${result.average.toFixed(2)}</b>`:`☆ <span>${tr('Keine Bewertung','No rating')}</span>`;badge.classList.toggle('is-empty',!result.count)}
   const summary=card.querySelector('.rating');
   if(summary){summary.classList.add('rating-line');summary.innerHTML=result.count?`${ratingStars(result.average)} <strong>${result.average.toFixed(2)}</strong><span>${result.count} ${tr('Bewertungen','reviews')}</span>`:`<span class="rating-empty">${tr('Noch keine Nutzerbewertung','No user ratings yet')}</span>`}
 });

 const layout=document.querySelector('.device-layout');
 if(!layout)return;
 const file=location.pathname.split('/').pop();
 const product=products.find(item=>item.url?.split('/').pop()===file);
 if(!product)return;
 const result=calculateProductRating(product.id);
 const dimensions=getRatingDimensions(product.id);
 const pros=getFrequentFeedback(product.id,'pros');
 const cons=getFrequentFeedback(product.id,'cons');
 const photo=layout.querySelector('.device-photo');
 if(photo){let badge=photo.querySelector('.product-rating-badge');if(!badge){badge=document.createElement('span');badge.className='product-rating-badge product-rating-badge-large';photo.appendChild(badge)}badge.innerHTML=result.count?`★ <b>${result.average.toFixed(2)}</b><small>${result.count} ${tr('Bewertungen','reviews')}</small>`:`☆ <span>${tr('Noch keine Bewertung','No rating yet')}</span>`}
 let section=document.querySelector('[data-product-rating-panel]');
 if(!section){section=document.createElement('section');section.className='product-rating-panel';section.dataset.productRatingPanel=product.id;layout.insertAdjacentElement('afterend',section)}
 const feedback=(items,type)=>items.length?items.map(item=>`<span><i>${type==='pro'?'✓':'−'}</i>${escapeReview(item.text)}${item.count>1?` <small>×${item.count}</small>`:''}</span>`).join(''):`<p>${tr('Noch nicht genügend strukturierte Nutzerangaben.','Not enough structured user feedback yet.')}</p>`;
 section.innerHTML=`<div class="rating-overview"><span class="eyebrow">${tr('Nutzerbewertung','User rating')}</span><div class="rating-score">${result.count?result.average.toFixed(2):'—'}</div>${ratingStars(result.average)}<strong>${result.count} ${tr('Bewertungen','reviews')}</strong><button class="btn primary small" type="button" data-review-product="${product.id}">${tr('Produkt bewerten','Rate product')}</button></div><div class="rating-breakdown"><h2>${tr('Bewertung im Detail','Rating details')}</h2>${ratingDimensionHTML(tr('Qualität','Quality'),dimensions.quality)}${ratingDimensionHTML(tr('Bedienkomfort','Ease of use'),dimensions.usability)}${ratingDimensionHTML(tr('Service','Service'),dimensions.service)}${ratingDimensionHTML(tr('Preis-Leistung','Value for money'),dimensions.price)}</div><div class="rating-feedback"><div class="rating-feedback-list is-pro"><h3>${tr('Häufig genannte Vorteile','Frequently mentioned pros')}</h3>${feedback(pros,'pro')}</div><div class="rating-feedback-list is-con"><h3>${tr('Häufig genannte Nachteile','Frequently mentioned cons')}</h3>${feedback(cons,'con')}</div></div><div class="rating-review-list"><h2>${tr('Erfahrungsberichte','User reviews')}</h2><div data-review-list="${product.id}"></div></div>`;
 section.querySelector('[data-review-product]')?.addEventListener('click',()=>openReviewModal(product.id));
 section.querySelectorAll('[data-review-list]').forEach(renderReviewList);
}
function refreshProductRatings(){
 document.querySelectorAll('[data-rating-summary]').forEach(el=>{const id=el.dataset.ratingSummary,r=calculateProductRating(id);el.textContent=`${starText(r.average)} ${r.average.toFixed(1)} (${r.count})`});
 document.querySelectorAll('[data-rating-value]').forEach(el=>{const r=calculateProductRating(el.dataset.ratingValue);el.textContent=r.average.toFixed(1)});
 document.querySelectorAll('[data-rating-stars]').forEach(el=>{const r=calculateProductRating(el.dataset.ratingStars);el.textContent=starText(r.average)});
 document.querySelectorAll('[data-rating-count]').forEach(el=>{const r=calculateProductRating(el.dataset.ratingCount);el.textContent=`${r.count} ${tr('Bewertungen','reviews')}`});
 document.querySelectorAll('[data-review-list]').forEach(renderReviewList);
 renderRatingExperience();
}
function renderReviewList(el){const id=el.dataset.reviewList,reviews=getProductReviews(id);if(!reviews.length){el.innerHTML=`<div class="review-empty">${tr('Noch keine Nutzerbewertungen. Teilen Sie als Erste/r Ihre Erfahrung.','No user reviews yet. Be the first to share your experience.')}</div>`;return}const sorted=reviews.slice().sort((a,b)=>(b.helpful||0)-(a.helpful||0)||new Date(b.date)-new Date(a.date));el.innerHTML=sorted.map((r,i)=>`<article class="rich-review-card"><div class="user-review-head"><strong>${escapeReview(r.name||tr('Anonym','Anonymous'))}</strong>${r.verified?`<span class="review-verified">✔ ${tr('Verifizierter Kauf','Verified purchase')}</span>`:''}<span class="review-stars-display">${starText(r.rating)}</span></div><p>${escapeReview(r.comment)}</p>${(r.pros||[]).length||(r.cons||[]).length?`<div class="pros-cons"><div><b>${tr('Vorteile','Pros')}</b>${(r.pros||[]).map(x=>`<span>✓ ${escapeReview(x)}</span>`).join('')}</div><div><b>${tr('Nachteile','Cons')}</b>${(r.cons||[]).map(x=>`<span>− ${escapeReview(x)}</span>`).join('')}</div></div>`:''}${(r.photos||[]).length?`<div class="review-photos">${r.photos.filter(u=>/^\/storage\//.test(u)).map(u=>`<a href="${escapeReview(u)}" target="_blank" rel="noopener"><img src="${escapeReview(u)}" alt="${tr('Kundenfoto','Customer photo')}" loading="lazy"></a>`).join('')}</div>`:''}${r.reply&&r.reply.text?`<div class="review-reply"><b>${tr('Antwort von','Reply from')} ${escapeReview(r.reply.author||'')}</b><p>${escapeReview(r.reply.text)}</p></div>`:''}<div class="review-footer"><button class="helpful-btn" ${r.id?`data-review-id="${Number(r.id)}"`:''} data-helpful-id="${r.id?'srv-'+Number(r.id):'local-'+id+'-'+i}" data-helpful-count="${r.helpful||0}">👍 <span>${r.helpful||0}</span> ${tr('hilfreich','helpful')}</button><time>${new Date(r.date).toLocaleDateString(lang()==='de'?'de-DE':'en-US')}</time></div></article>`).join('');setupHelpfulButtons(el)}
function escapeReview(v){const d=document.createElement('div');d.textContent=v||'';return d.innerHTML}
function openReviewModal(id){const p=products.find(x=>x.id===id);let modal=document.getElementById('review-modal');if(!modal){modal=document.createElement('div');modal.id='review-modal';modal.className='review-modal';modal.innerHTML=`<div class="review-dialog" role="dialog" aria-modal="true"><button class="review-close" aria-label="Close">×</button><h2 class="review-dialog-title"></h2><form id="review-form"><input type="hidden" name="productId"><label>${tr('Ihr Name','Your name')}<input name="name" maxlength="60" placeholder="${tr('Optional','Optional')}"></label><fieldset><legend>${tr('Gesamtbewertung','Overall rating')}</legend><div class="star-picker">${[1,2,3,4,5].map(n=>`<button type="button" data-star="${n}" aria-label="${n} ${tr('Sterne','stars')}">☆</button>`).join('')}</div><input type="hidden" name="rating" required></fieldset><fieldset class="review-score-fields"><legend>${tr('Einzelbewertungen','Detailed ratings')}</legend>${[['quality','Qualität','Quality'],['usability','Bedienkomfort','Ease of use'],['service','Service','Service'],['price','Preis-Leistung','Value for money']].map(([name,de,en])=>`<label>${tr(de,en)}<select name="score_${name}" required><option value="">—</option>${[5,4,3,2,1].map(value=>`<option value="${value}">${value} / 5</option>`).join('')}</select></label>`).join('')}</fieldset><label>${tr('Kommentar','Comment')}<textarea name="comment" rows="5" minlength="10" maxlength="1200" required placeholder="${tr('Beschreiben Sie Ihre Erfahrung mit dem Produkt.','Describe your experience with the product.')}"></textarea></label><label>${tr('Vorteile (eine Zeile pro Punkt)','Pros (one item per line)')}<textarea name="pros" rows="3" maxlength="600" placeholder="${tr('Leise\nHoher Durchfluss','Quiet\nHigh flow rate')}"></textarea></label><label>${tr('Nachteile (eine Zeile pro Punkt)','Cons (one item per line)')}<textarea name="cons" rows="3" maxlength="600" placeholder="${tr('Ersatzfilter teuer','Expensive replacement filters')}"></textarea></label><label>${tr('Fotos (optional, bis 3)','Photos (optional, up to 3)')}<input type="file" name="photos" accept="image/jpeg,image/png,image/webp" multiple></label><label>${tr('Wo gekauft? (optional, z. B. Shop und Bestellnummer, wird nicht veröffentlicht)','Where did you buy it? (optional, e.g. shop and order number, not published)')}<input name="purchase_note" maxlength="191"></label><label class="review-consent"><input type="checkbox" required> ${tr('Ich bestätige, dass diese Bewertung auf meiner eigenen Erfahrung basiert.','I confirm this review is based on my own experience.')}</label><p class="form-error review-error" role="alert" hidden></p><button class="btn primary" type="submit">${tr('Bewertung veröffentlichen','Publish review')}</button><p class="review-storage-note">${tr('Ihre Bewertung wird nach einer kurzen Prüfung veröffentlicht.','Your review will be published after a short moderation check.')}</p></form></div>`;document.body.appendChild(modal);modal.querySelector('.review-close').onclick=()=>modal.classList.remove('show');modal.addEventListener('click',e=>{if(e.target===modal)modal.classList.remove('show')});const form=modal.querySelector('#review-form');modal.querySelectorAll('[data-star]').forEach(btn=>btn.onclick=()=>{const n=Number(btn.dataset.star);form.rating.value=n;modal.querySelectorAll('[data-star]').forEach(b=>b.textContent=Number(b.dataset.star)<=n?'★':'☆')});form.onsubmit=e=>{e.preventDefault();if(!form.rating.value){alert(tr('Bitte wählen Sie eine Sternebewertung.','Please choose a star rating.'));return}const pid=form.productId.value,errorBox=form.querySelector('.review-error'),button=form.querySelector('[type=submit]');const review={name:form.name.value.trim(),rating:Number(form.rating.value),scores:{quality:Number(form.score_quality.value),usability:Number(form.score_usability.value),service:Number(form.score_service.value),price:Number(form.score_price.value)},comment:form.comment.value.trim(),pros:form.pros.value.split(/\n+/).map(x=>x.trim()).filter(Boolean),cons:form.cons.value.split(/\n+/).map(x=>x.trim()).filter(Boolean),helpful:0,date:new Date().toISOString()};errorBox.hidden=true;button.disabled=true;
  // The review counts as sent only after the server accepted it; otherwise keep the form and its text.
  sendReviewToServer(pid,review,form).then(()=>{const store=getReviewStore();store[pid]=store[pid]||[];store[pid].push(review);saveReviewStore(store);modal.classList.remove('show');form.reset();form.rating.value='';modal.querySelectorAll('[data-star]').forEach(b=>b.textContent='☆');refreshProductRatings()},err=>{errorBox.textContent=reviewErrorText(err);errorBox.hidden=false}).finally(()=>{button.disabled=false})}}
 modal.querySelector('.review-dialog-title').textContent=`${tr('Bewertung für','Review for')} ${p?p.brand+' '+p.name:id}`;modal.querySelector('[name="productId"]').value=id;modal.querySelector('.review-error').hidden=true;modal.classList.add('show')}

function setupHelpfulButtons(root=document){root.querySelectorAll('.helpful-btn').forEach(btn=>{if(btn.dataset.ready)return;btn.dataset.ready='1';const id=btn.dataset.helpfulId,serverId=btn.dataset.reviewId;let count=Number(btn.dataset.helpfulCount||0);if(storageGet('wasserHelpful_'+id,'0')==='1'){btn.classList.add('voted');if(!serverId){count+=1;btn.querySelector('span').textContent=count}}btn.addEventListener('click',()=>{if(storageGet('wasserHelpful_'+id,'0')==='1')return;storageSet('wasserHelpful_'+id,'1');btn.classList.add('voted');btn.querySelector('span').textContent=count+1;if(serverId)fetch('/api/reviews/'+serverId+'/helpful',{method:'POST',headers:{Accept:'application/json'}}).then(r=>r.ok?r.json():null).then(d=>{if(d&&typeof d.helpful==='number')btn.querySelector('span').textContent=d.helpful}).catch(()=>{})})})}
function setupReviewSystem(){document.querySelectorAll('[data-review-product]').forEach(btn=>btn.addEventListener('click',()=>openReviewModal(btn.dataset.reviewProduct)));refreshProductRatings();loadServerReviews()}
function setupHydrogenProductLayout(){
 const file=location.pathname.split('/').pop();
 const product=products.find(item=>item.url?.split('/').pop()===file&&item.cat==='Hydrogen Bottles');
 if(!product)return;
 const container=document.querySelector('main > .container');
 const details=container?.querySelector(':scope > section.panel');
 if(!container||!details||container.querySelector(':scope > .content-grid'))return;
 const brandLink=document.querySelector('.product-brand-link');
 const grid=document.createElement('div');
 grid.className='content-grid';
 details.insertAdjacentElement('beforebegin',grid);
 grid.appendChild(details);
 const aside=document.createElement('aside');
 const brandValue=brandLink?`<a href="${brandLink.getAttribute('href')}">${product.brand}</a>`:product.brand;
 aside.innerHTML=`<div class="panel"><h3 style="margin-top:0">${tr('Einordnung','Classification')}</h3><table class="spec-table"><tr><td>${tr('Marke','Brand')}</td><td>${brandValue}</td></tr><tr><td>${tr('Kategorie','Category')}</td><td>Hydrogen Bottle</td></tr><tr><td>${tr('Preisstatus','Price status')}</td><td>${product.price}</td></tr></table></div><div class="panel" style="margin-top:14px"><h3 style="margin-top:0">${tr('Hinweis','Note')}</h3><p>${tr('Hydrogenflaschen dienen der Anreicherung von Wasser mit molekularem Wasserstoff und ersetzen keine Trinkwasserfiltration.','Hydrogen bottles enrich water with molecular hydrogen and do not replace drinking-water filtration.')}</p></div>`;
 grid.appendChild(aside);
}
function setupWaterTestBanner(){
 if(!/\/products\/[^/]+?(?:\.html)?$/.test(location.pathname))return;
 const aside=document.querySelector('.content-grid > aside');
 if(!aside||aside.querySelector('.water-test-banner'))return;
 const banner=document.createElement('a');
 banner.className='water-test-banner';
 banner.href='https://wasserfiltercheck.de';
 banner.target='_blank';
 banner.rel='noopener';
 banner.setAttribute('aria-label',tr('Wasser selbst testen – wasserfiltercheck.de öffnen','Test your water – open wasserfiltercheck.de'));
 banner.innerHTML=`<img src="${basePrefix()}assets/img/wasserfiltercheck-banner.png" alt="${tr('Senden Sie eine Anfrage oder testen Sie Ihr Wasser selbst','Send an inquiry or test your water yourself')}" loading="lazy" decoding="async">`;
 aside.appendChild(banner);
}
document.addEventListener('DOMContentLoaded',()=>{setupHydrogenProductLayout();setupReviewSystem();setupHelpfulButtons();setupWaterTestBanner()});


function setupProductsLiveFilters(){
  if(!/(^|\/)products(?:\.html)?\/?$/.test(location.pathname)) return;

  const category = document.getElementById('filterCategory');
  const brandInput = document.getElementById('filterBrand');
  const brandClear = document.getElementById('filterBrandClear');
  const brandSuggestions = document.getElementById('filterBrandSuggestions');
  const price = document.getElementById('filterPrice');
  const featuresBox = document.getElementById('dynamicFeatures');
  const reset = document.getElementById('resetProductFilters');
  const count = document.getElementById('productResultCount');
  const resultText = document.getElementById('productResultText');
  if(!category || !brandInput || !price || !featuresBox) return;

  const cards = [...document.querySelectorAll('.product-card')];
  const brands = [...new Set(products.map(p=>p.brand))].sort((a,b)=>a.localeCompare(b));
  const featureDefinitions = {
    'Under Sink RO': [
      {id:'remineralization',de:'Remineralisierung',en:'Remineralization'},
      {id:'certified',de:'Geprüfte Filterleistung',en:'Certified claims'},
      {id:'tankless',de:'Tanklos',en:'Tankless'},
      {id:'pump',de:'Integrierte Pumpe',en:'Integrated pump'}
    ],
    'Hydrogen Bottles': [
      {id:'ppb1500',de:'Mindestens 1.500 PPB',en:'At least 1,500 PPB',test:p=>(p.ppb||0)>=1500},
      {id:'ppb3000',de:'Bis 3.000 PPB',en:'Up to 3,000 PPB',test:p=>(p.ppb||0)>=3000},
      {id:'pem-spe',de:'PEM/SPE-Technologie',en:'PEM/SPE technology'},
      {id:'usb-c',de:'USB-C',en:'USB-C'},
      {id:'display',de:'Display',en:'Display'},
      {id:'self-cleaning',de:'Selbstreinigung',en:'Self-cleaning'}
    ],
    'Shower Filters': [
      {id:'chlorine',de:'Chlorreduzierung',en:'Chlorine reduction'},
      {id:'universal',de:'Universalanschluss',en:'Universal connection'},
      {id:'replaceable',de:'Wechselkartusche',en:'Replaceable cartridge'}
    ],
    '': [
      {id:'remineralization',de:'Remineralisierung',en:'Remineralization'},
      {id:'certified',de:'Geprüfte Filterleistung',en:'Certified claims'},
      {id:'tankless',de:'Tanklos',en:'Tankless'},
      {id:'pem-spe',de:'PEM/SPE-Technologie',en:'PEM/SPE technology'}
    ]
  };

  function localText(item){ return lang()==='de' ? item.de : item.en; }

  function renderFeatures(){
    const defs = featureDefinitions[category.value] || featureDefinitions[''];
    featuresBox.innerHTML = defs.map(item=>`
      <label class="feature-option">
        <input type="checkbox" value="${item.id}">
        <span>${localText(item)}</span>
      </label>`).join('');
    featuresBox.querySelectorAll('input').forEach(el=>el.addEventListener('change',applyFilters));
  }

  function selectedFeatureDefs(){
    const defs = featureDefinitions[category.value] || featureDefinitions[''];
    const checked = [...featuresBox.querySelectorAll('input:checked')].map(x=>x.value);
    return defs.filter(d=>checked.includes(d.id));
  }

  function productForCard(card){
    return products.find(p=>p.id===card.dataset.productId);
  }

  function matchesFeatures(p){
    return selectedFeatureDefs().every(def=>{
      if(def.test) return def.test(p);
      return (p.features||[]).includes(def.id);
    });
  }

  function applyFilters(){
    const selectedCategory = category.value;
    const brandQuery = brandInput.value.trim().toLowerCase();
    const selectedPrice = price.value;
    const textQuery = (new URLSearchParams(location.search).get('q')||'').trim().toLowerCase();
    let visible = 0;

    cards.forEach(card=>{
      const p = productForCard(card);
      if(!p){ card.style.display='none'; return; }

      const categoryMatch = !selectedCategory || p.cat===selectedCategory;
      const brandMatch = !brandQuery || p.brand.toLowerCase().includes(brandQuery);
      const priceMatch = !selectedPrice ||
        (selectedPrice==='under1500' && p.priceValue != null && p.priceValue < 1500) ||
        (selectedPrice==='from1500' && p.priceValue != null && p.priceValue >= 1500);
      const featureMatch = matchesFeatures(p);
      const textMatch = !textQuery || card.textContent.toLowerCase().includes(textQuery) || `${p.brand} ${p.name}`.toLowerCase().includes(textQuery);
      const show = categoryMatch && brandMatch && priceMatch && featureMatch && textMatch;

      card.style.display = show ? '' : 'none';
      if(show) visible++;
    });

    if(count) count.textContent = `${visible} ${visible===1 ? tr('Modell','model') : tr('Modelle','models')}`;
    if(resultText) resultText.textContent = visible
      ? tr('Die Auswahl wird automatisch aktualisiert.','Results update automatically.')
      : tr('Keine Produkte entsprechen den gewählten Filtern.','No products match the selected filters.');

    brandClear.classList.toggle('show', brandInput.value.length>0);
  }

  function drawBrandSuggestions(){
    const q = brandInput.value.trim().toLowerCase();
    const matches = brands.filter(b=>!q || b.toLowerCase().includes(q));
    brandSuggestions.innerHTML = matches.length
      ? matches.map(b=>`<button type="button" class="brand-suggestion" role="option">${b}</button>`).join('')
      : `<div class="brand-suggestion-empty">${tr('Keine Marke gefunden','No brand found')}</div>`;
    brandSuggestions.classList.add('show');
    brandSuggestions.querySelectorAll('.brand-suggestion').forEach(btn=>{
      btn.addEventListener('click',()=>{
        brandInput.value = btn.textContent;
        brandSuggestions.classList.remove('show');
        applyFilters();
        brandInput.focus();
      });
    });
  }

  category.addEventListener('change',()=>{
    renderFeatures();
    applyFilters();
  });
  price.addEventListener('change', applyFilters);
  brandInput.addEventListener('input',()=>{
    drawBrandSuggestions();
    applyFilters();
  });
  brandInput.addEventListener('focus', drawBrandSuggestions);
  brandInput.addEventListener('keydown',e=>{
    if(e.key==='Escape') brandSuggestions.classList.remove('show');
    if(e.key==='Enter'){
      e.preventDefault();
      const first = brandSuggestions.querySelector('.brand-suggestion');
      if(first) first.click();
      else applyFilters();
    }
  });
  brandClear.addEventListener('click',()=>{
    brandInput.value='';
    brandSuggestions.classList.remove('show');
    applyFilters();
    brandInput.focus();
  });
  reset.addEventListener('click',()=>{
    category.value='';
    brandInput.value='';
    price.value='';
    renderFeatures();
    brandSuggestions.classList.remove('show');
    applyFilters();
  });
  document.addEventListener('click',e=>{
    if(!brandInput.closest('.filter-autocomplete').contains(e.target)){
      brandSuggestions.classList.remove('show');
    }
  });

  renderFeatures();
  applyFilters();
}


document.addEventListener('DOMContentLoaded', setupProductsLiveFilters);


// Sprint 1.1 global UI behaviours
(function(){
  function initV2Navigation(){
    document.addEventListener('click',event=>{
      const btn=event.target.closest('.mobile-menu-btn');
      if(!btn)return;
      const header=btn.closest('.site-header');
      const panel=header && header.querySelector('.mobile-nav-panel');
      if(!panel) return;
      const open=panel.classList.toggle('open');
      panel.setAttribute('aria-hidden',String(!open));
      btn.setAttribute('aria-expanded',String(open));
      btn.setAttribute('aria-label',open?tr('Menü schließen','Close menu'):tr('Menü öffnen','Open menu'));
      btn.textContent=open?'×':'☰';
    });
    document.querySelectorAll('.nav-more-btn').forEach(btn=>{
      btn.addEventListener('click',()=>btn.setAttribute('aria-expanded',btn.getAttribute('aria-expanded')==='true'?'false':'true'));
    });
  }
  if(document.readyState==='loading') document.addEventListener('DOMContentLoaded',initV2Navigation); else initV2Navigation();
})();

function setupBrandDirectory(){const input=document.getElementById('brandDirectorySearch');if(!input)return;const clear=document.getElementById('brandDirectoryClear');const cards=[...document.querySelectorAll('.brand-directory-card')];const count=document.getElementById('brandDirectoryCount');const empty=document.getElementById('brandDirectoryEmpty');const normalize=value=>(value||'').normalize('NFD').replace(/[\\u0300-\\u036f]/g,'').trim().toLowerCase();function run(){const q=normalize(input.value);let n=0;cards.forEach(c=>{const haystack=normalize([c.dataset.brandName,c.dataset.brandCountry,c.querySelector('h3')?.textContent,c.querySelector('.brand-meta')?.textContent].join(' '));const show=!q||haystack.includes(q);c.hidden=!show;c.style.display=show?'':'none';if(show)n++});if(count)count.textContent=`${n} ${lang()==='de'?'Marken':'brands'}`;if(clear)clear.classList.toggle('show',!!q);if(empty)empty.hidden=n>0}input.addEventListener('input',run);input.addEventListener('search',run);if(clear)clear.addEventListener('click',()=>{input.value='';run();input.focus()});run()}
document.addEventListener('DOMContentLoaded',setupBrandDirectory);

async function setupDatabaseOverview(){
  const root=document.getElementById('databaseOverview');
  if(!root)return;
  try{
    const prefix=basePrefix();
    const [productResponse,brandResponse]=await Promise.all([
      fetch(prefix+'data/products.json',{cache:'no-store'}),
      fetch(prefix+'data/brands.json',{cache:'no-store'})
    ]);
    if(!productResponse.ok||!brandResponse.ok)throw new Error('Catalog data unavailable');
    const [catalogProducts,catalogBrands]=await Promise.all([productResponse.json(),brandResponse.json()]);
    const values={
      overviewProducts:catalogProducts.length,
      overviewBrands:catalogBrands.length,
      overviewTechnologies:new Set(catalogProducts.map(item=>item.category).filter(Boolean)).size,
      overviewReviews:catalogProducts.reduce((sum,item)=>sum+(Number(item.reviews)||0),0)
    };
    Object.entries(values).forEach(([id,value])=>{const node=document.getElementById(id);if(node)node.textContent=new Intl.NumberFormat(lang()==='de'?'de-DE':'en-US').format(value)});
  }catch(error){
    root.dataset.syncStatus='fallback';
  }
}
document.addEventListener('DOMContentLoaded',setupDatabaseOverview);

async function setupCatalogCardSync(){
  const cards=[...document.querySelectorAll('.product-card[data-product-id]')];
  if(!cards.length)return;
  try{
    const response=await fetch(basePrefix()+'data/products.json',{cache:'no-store'});
    if(!response.ok)throw new Error('Catalog data unavailable');
    const catalog=await response.json();
    const byId=new Map(catalog.map(item=>[String(item.id),item]));
    const locale=lang()==='de'?'de-DE':'en-US';
    cards.forEach(card=>{
      const product=byId.get(String(card.dataset.productId));
      if(!product)return;
      const image=card.querySelector('.photo img');
      const brand=card.querySelector('.brand');
      const name=card.querySelector('h3');
      const price=card.querySelector('.price');
      if(image&&product.image){
        image.src=catalogImageSrc(product.image);
        image.alt=`${product.brand} ${product.name}`;
      }
      if(brand)brand.textContent=product.brand||'';
      if(name)name.textContent=product.name||'';
      if(price&&product.price!=null){
        try{price.textContent=new Intl.NumberFormat(locale,{style:'currency',currency:product.currency||'EUR',maximumFractionDigits:0}).format(product.price)}
        catch(error){price.textContent=`${product.currency||''} ${product.price}`.trim()}
      }
    });
  }catch(error){
    document.documentElement.dataset.catalogCardSync='fallback';
  }
}
document.addEventListener('DOMContentLoaded',setupCatalogCardSync);

const hydrogenBrandPages={
 'WALUTEC':'walutec','BLACKWATER':'blackwater','PIURIFY':'piurify','Echo Water':'echo-water',
 'ionBottles':'ionbottles','Level Up Way':'level-up-way','AlkaViva':'alkaviva'
};
function hydrogenBrandPage(brand){const slug=hydrogenBrandPages[brand];return slug?`brands/${slug}`:''}

function injectHydrogenCatalogCards(){
 const grid=document.querySelector('.filters-layout .product-grid');
 if(!grid)return;
 products.filter(product=>product.cat==='Hydrogen Bottles').forEach(product=>{
  if(grid.querySelector(`[data-product-id="${product.id}"]`))return;
  const card=document.createElement('div');
  card.className='product-card';card.dataset.productId=product.id;
  const brandUrl=hydrogenBrandPage(product.brand);
  card.innerHTML=`<div class="photo"><img alt="${product.brand} ${product.name}" src="${catalogImageSrc(product.image)}"></div>${brandUrl?`<a class="brand" href="${brandUrl}">${product.brand}</a>`:`<div class="brand">${product.brand}</div>`}<h3>${product.name}</h3><div class="rating"></div><div class="price">${product.price}</div><div class="specs"><span>${product.flow} · ${product.membrane}</span><span>${product.ppb?`bis ${new Intl.NumberFormat('de-DE').format(product.ppb)} PPB`:'H₂-Wert nicht veröffentlicht'}</span><span>${product.warranty}</span></div><div class="actions"><a class="btn small" href="/${product.url}">Alle Daten</a><button class="btn small" data-compare="${product.id}">+ Compare</button></div>`;
  grid.appendChild(card);
 });
}
injectHydrogenCatalogCards();

function injectHydrogenBrands(){
 const grid=document.querySelector('.brand-directory-grid');if(!grid)return;
 [
  {slug:'ionbottles',name:'ionBottles',country:'USA',logo:'/assets/brands/ionbottles.svg',text:'Portable PEM-Hydrogenflaschen mit digitalen Funktionen und Labordaten.'},
  {slug:'level-up-way',name:'Level Up Way',country:'USA',logo:'/assets/brands/level-up-way.svg',text:'Kompakte Hydrogen-Wassergeräte und Wellnessprodukte.'}
 ].forEach(brand=>{if(grid.querySelector(`[href$="brands/${brand.slug}"]`))return;const card=document.createElement('a');card.className='brand-directory-card';card.href=`/brands/${brand.slug}`;card.dataset.brandName=brand.name.toLowerCase();card.dataset.brandCountry=brand.country.toLowerCase();card.innerHTML=`<div class="brand-logo-wrap"><img src="${brand.logo}" alt="${brand.name} Logo" loading="lazy"></div><div class="brand-card-body"><span class="badge">Hydrogen Water</span><h3>${brand.name}</h3><p>${brand.text}</p><span class="brand-meta">${brand.country} · 1 Modell</span><span class="brand-link">Profil ansehen →</span></div>`;grid.appendChild(card)});
}
injectHydrogenBrands();

// Price alert form on product pages.
document.addEventListener('submit', function (e) {
  const form = e.target.closest && e.target.closest('.price-alert-form');
  if (!form) return;
  e.preventDefault();
  const msg = form.querySelector('.price-alert-msg');
  const en = (document.documentElement.lang || '').startsWith('en');
  const fd = new FormData(form);
  const body = { product: form.dataset.product, email: fd.get('email'), target_price: fd.get('target_price') || null, website: fd.get('website'), locale: en ? 'en' : 'de' };
  msg.textContent = '…';
  fetch('/preisalarm', { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' }, body: JSON.stringify(body) })
    .then(r => r.ok ? r.json() : Promise.reject(r))
    .then(d => { msg.textContent = d.confirmed ? (en ? 'Price alert updated.' : 'Preisalarm aktualisiert.') : (en ? 'Almost done: please confirm the link in the email we sent you.' : 'Fast geschafft: Bitte bestätigen Sie den Link in der E-Mail, die wir Ihnen geschickt haben.'); form.reset(); })
    .catch(r => { msg.textContent = r && r.status === 429 ? (en ? 'Too many attempts. Please try again in a few minutes.' : 'Zu viele Versuche. Bitte versuchen Sie es in einigen Minuten erneut.') : en ? 'Please check your email address.' : 'Bitte prüfen Sie die E-Mail-Adresse.'; });
});
