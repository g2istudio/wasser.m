// Product cards come from the database: /data/catalog.js sets window.WM_PRODUCTS.
const products=Array.isArray(window.WM_PRODUCTS)?window.WM_PRODUCTS:[];
const MAX_COMPARE=4;

function storageGet(key,fallback){try{const v=localStorage.getItem(key);return v===null?fallback:v}catch(e){return fallback}}
function storageSet(key,value){try{localStorage.setItem(key,value)}catch(e){}}
let selected=[];
try{selected=JSON.parse(storageGet('wasserCompare','[]'))||[]}catch(e){selected=[]}
try{const sharedIds=new URLSearchParams(location.search).get('ids');if(sharedIds&&/(^|\/)compare(?:\.html)?\/?$/.test(location.pathname))selected=sharedIds.split(',').map(x=>x.trim()).filter(Boolean)}catch(e){}
// Products read from a link of another shop (/compare): {id:{token,card}}. "link-<token>" also works in shared addresses.
let linkCards={};
try{linkCards=JSON.parse(storageGet('wasserLinkCards','{}'))||{}}catch(e){linkCards={}}
const LINK_ID=/^link-([A-Za-z0-9]{24})$/;
function findProduct(id){return products.find(p=>p.id===id)||(Object.hasOwn(linkCards,id)?linkCards[id].card:undefined)}
function esc(v){return String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]))}
selected=selected.filter((id,i,a)=>typeof id==='string'&&(findProduct(id)||LINK_ID.test(id))&&a.indexOf(id)===i).slice(0,MAX_COMPARE);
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
function renderDock(){ensureCompareDock();const dock=document.querySelector('.compare-dock');if(!dock)return;document.querySelectorAll('[data-compare]').forEach(button=>{const active=selected.includes(button.dataset.compare);button.classList.toggle('is-selected',active);button.setAttribute('aria-pressed',String(active))});if(!selected.length||!compareDockActivated||compareDockDismissed){dock.classList.remove('show');return}dock.classList.add('show');dock.querySelector('.compare-items').innerHTML=selected.map(id=>{const p=findProduct(id);return p?`<div class="compare-mini"><span>${esc(p.brand)} ${esc(p.name)}</span><button type="button" data-compare-remove="${esc(p.id)}" aria-label="${tr('Aus Vergleich entfernen','Remove from comparison')}">×</button></div>`:''}).join('');dock.querySelector('.count').textContent=`${selected.length}/${MAX_COMPARE}`}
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
function suggestionHTML(p){return `<div class="autocomplete-item" role="option" tabindex="0" data-id="${esc(p.id)}"><img src="${esc(catalogImageSrc(p.image))}" alt=""><div><b>${esc(p.brand)} ${esc(p.name)}</b><span>${esc(p.cat)} · ${esc(p.price)}</span></div></div>`}
function navigateToProduct(p){if(p) location.href=basePrefix()+p.url}

function filterSearchUrl(q){return (document.documentElement.lang==='en'?'/en':'')+'/ersatzfilter?q='+encodeURIComponent(q)}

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
      if(q)box.insertAdjacentHTML('beforeend',`<a class="autocomplete-filters" href="${filterSearchUrl(q)}">${tr('Ersatzfilter und Teile suchen','Search replacement filters and parts')}: „${esc(q)}“</a>`);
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
      // article numbers of filters: no device has that name
      if(q) location.href=/\d/.test(q)?filterSearchUrl(q):basePrefix()+'products?q='+encodeURIComponent(q);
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
      const product=findProduct(selected[index]);
      slot.value=product?`${product.brand} ${product.name}`:'';
      syncClearButton(slot);
    });
  };

  slots.forEach((input,i)=>{
    const box=input.parentElement.querySelector('.autocomplete-results');
    const current=findProduct(selected[i]);
    if(current)input.value=`${current.brand} ${current.name}`;
    syncClearButton(input);

    function draw(){
      if(window.WM_LINKS&&/^https?:\/\/\S+$/i.test(input.value.trim())){
        box.innerHTML=`<div class="autocomplete-item" role="option" tabindex="0"><div><b>${tr('Produkt von dieser Seite vergleichen','Compare the product on this page')}</b><span>${esc(input.value.trim().slice(0,90))}</span></div></div>`;
        box.classList.add('show');
        box.firstElementChild.onclick=()=>{const url=input.value.trim();box.classList.remove('show');refreshSlotValues();startLinkCheck(url)};
        return;
      }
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
  setupLinkCompare();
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
 const ps=selected.map(findProduct).filter(Boolean);
 if(/(^|\/)compare(?:\.html)?\/?$/.test(location.pathname)){const q=selected.length?'?ids='+selected.map(encodeURIComponent).join(','):'';if(location.search!==q)history.replaceState(null,'',location.pathname+q)}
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
 const value=(product,key)=>{let current=product[key];if(key==='cat'&&product.cat_de&&lang()==='de')current=product.cat_de;if(key==='price'&&lang()!=='de')current=String(current??'').replace(/^ab /,'from ');if(key==='tco5'&&product.tco)current=product.tco.total5y_label;if(key==='liter'&&product.tco&&(!current||current==='—'))current=product.tco.per_liter_label;if(key==='maint'&&product.tco&&(!current||current==='—'))current=product.tco.filters_per_year_label;const missing=typeof current==='string'&&['not published','nicht veröffentlicht','n/a','—','-'].includes(current.trim().toLowerCase());return current===undefined||current===null||current===''||missing?'—':current};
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
 const img=p=>p.image?`<img class="compare-thumb" src="${esc(/^https?:/.test(p.image)?p.image:basePrefix()+p.image)}" alt="" loading="lazy">`:'';
 const head=p=>{const inner=`${img(p)}<span>${esc(p.brand)}</span><strong>${esc(p.name)}</strong>${p.unverified?`<em class="unverified-badge">${tr('Nicht geprüft','Not verified')}</em>`:''}`;return p.url?`<a href="${esc(basePrefix()+p.url)}" class="compare-head-link">${inner}</a>`:`<div class="compare-head-link">${inner}</div>`};
 table.innerHTML=`<table class="compare-table compare-cols-${ps.length}"><thead><tr><th>${tr('Parameter','Parameter')}</th>${ps.map(p=>`<th>${head(p)}<button type="button" class="compare-remove-col" data-remove-col="${esc(p.id)}" aria-label="${tr('Entfernen','Remove')}">×</button></th>`).join('')}</tr></thead><tbody>${cleaned.map(r=>{if(!r[1])return `<tr class="group-row"><td colspan="${ps.length+1}">${r[0]}</td></tr>`;const b=best(r[1]);return `<tr><td>${r[0]}</td>${ps.map((p,i)=>`<td${b&&b[i]?' class="is-best" title="'+tr('Bester Wert','Best value')+'"':''}>${esc(value(p,r[1]))}</td>`).join('')}</tr>`}).join('')}</tbody></table>`;
 table.querySelectorAll('[data-remove-col]').forEach(btn=>btn.addEventListener('click',()=>{selected=selected.filter(id=>id!==btn.dataset.removeCol);save();if(typeof initCompareRefresh==='function')initCompareRefresh();renderCompareTable()}));
}
// Compare a product from another shop: the server reads the page with Claude, this form waits for the result.
const linkErrors={
 invalid_url:['Bitte fügen Sie die vollständige Adresse einer Produktseite ein, zum Beispiel https://shop.de/produkt.','Please paste the full address of a product page, for example https://shop.com/product.'],
 unsafe:['Diese Seite können wir aus Sicherheitsgründen nicht prüfen.','We cannot check this page for security reasons.'],
 off_topic:['Auf dieser Seite haben wir kein Produkt zur Wasseraufbereitung gefunden.','We found no water treatment product on this page.'],
 no_product:['Bitte verlinken Sie die Seite eines einzelnen Produkts, keine Startseite, Liste oder Suche.','Please link to the page of a single product, not a home page, list or search.'],
 not_found:['Diese Seite gibt es nicht mehr.','This page no longer exists.'],
 not_a_page:['Der Link führt zu einer Datei, nicht zu einer Produktseite.','The link leads to a file, not to a product page.'],
 blocked:['Dieser Shop lässt keine automatischen Besucher zu.','This shop does not allow automated visitors.'],
 unreachable:['Die Seite ist gerade nicht erreichbar.','The page cannot be reached right now.'],
 empty:['Auf der Seite steht zu wenig lesbarer Text.','The page has too little readable text.'],
 too_large:['Die Seite ist zu groß.','The page is too large.'],
 limit:['Sie haben das Limit für neue Links erreicht. Bitte versuchen Sie es später noch einmal.','You have reached the limit for new links. Please try again later.'],
 busy:['Gerade werden zu viele Links geprüft. Bitte versuchen Sie es später noch einmal.','Too many links are being checked right now. Please try again later.'],
 failed:['Das hat leider nicht geklappt. Bitte versuchen Sie es später noch einmal.','That did not work. Please try again later.']
};
let linkCheckRun=0;
function saveLinkCards(){const ids=Object.keys(linkCards);ids.filter(id=>!selected.includes(id)).slice(0,Math.max(0,ids.length-8)).forEach(id=>delete linkCards[id]);storageSet('wasserLinkCards',JSON.stringify(linkCards))}
function linkStatus(text,type){const el=document.getElementById('linkCompareStatus');if(!el)return;el.textContent=text||'';el.className='link-compare-status'+(type?' is-'+type:'')}
// counts down from 30 seconds while a new model is analysed; returns the function that ends it
function startLinkTimer(){
 const el=document.getElementById('linkCompareTimer');if(!el)return()=>{};
 const end=Date.now()+30000;
 const tick=()=>{
  const left=Math.ceil((end-Date.now())/1000);
  el.innerHTML=left>0?`<span>${left===1?tr('Noch 1 Sekunde','1 second left'):tr(`Noch ${left} Sekunden`,`${left} seconds left`)}</span><i style="width:${Math.round(left/30*100)}%"></i>`
   :`<span>${tr('Die Analyse dauert etwas länger. Bitte warten Sie noch einen Moment …','The analysis takes a little longer. Please wait a moment …')}</span>`;
 };
 tick();el.hidden=false;
 const timer=setInterval(tick,250);
 return()=>{clearInterval(timer);el.hidden=true};
}
function refreshCompare(){save();if(typeof window.initCompareRefresh==='function')window.initCompareRefresh();renderCompareTable()}
function setupLinkCompare(){
 const slots=document.querySelector('.compare-page');
 if(window.WM_LINKS&&slots&&!document.getElementById('linkCompare')){
  const form=document.createElement('form');form.id='linkCompare';form.className='link-compare';form.noValidate=true;
  form.innerHTML=`<label for="linkCompareUrl"><b>${tr('Produkt aus einem anderen Shop vergleichen','Compare a product from another shop')}</b></label><div class="link-compare-row"><input type="url" id="linkCompareUrl" inputmode="url" autocomplete="off" maxlength="2000" placeholder="https://…"><input type="text" name="website" class="hp" tabindex="-1" autocomplete="off" aria-hidden="true"><button class="btn primary" type="submit">${tr('Mit anderen vergleichen','Compare with others')}</button></div><div class="link-compare-text" hidden><label for="linkCompareText">${tr('Öffnen Sie die Seite selbst, markieren Sie den ganzen Text (Strg+A), kopieren Sie ihn und fügen Sie ihn hier ein:','Open the page yourself, select all text (Ctrl+A), copy it and paste it here:')}</label><textarea id="linkCompareText" rows="5" maxlength="200000"></textarea></div><p class="link-compare-status" id="linkCompareStatus" role="status"></p><p class="link-compare-timer" id="linkCompareTimer" aria-hidden="true" hidden></p><p class="link-compare-note">${tr('Ist dieses Modell noch nicht in unserer Datenbank, warten Sie bitte 30 Sekunden. Wir analysieren es und fügen es dem Vergleich hinzu.','If this model is not in our database yet, please wait 30 seconds. We will analyse it and add it to the comparison.')}</p>`;
  slots.insertAdjacentElement('beforebegin',form);
  form.addEventListener('submit',e=>{e.preventDefault();const box=form.querySelector('.link-compare-text');startLinkCheck(form.querySelector('#linkCompareUrl').value.trim(),box.hidden?'':form.querySelector('#linkCompareText').value.trim())});
  form.querySelector('#linkCompareUrl').addEventListener('input',()=>{form.querySelector('.link-compare-text').hidden=true;linkStatus('')});
 }
 // cards from links are not in the catalogue file: ask for their current state (published, corrected or taken down)
 selected.filter(id=>!products.some(p=>p.id===id)).forEach(id=>{
  const token=linkCards[id]?.token||(id.match(LINK_ID)||[])[1];
  const drop=()=>{delete linkCards[id];selected=selected.filter(x=>x!==id);saveLinkCards();refreshCompare()};
  if(!token){drop();return}
  fetch('/api/link-checks/'+token,{headers:{Accept:'application/json'}}).then(r=>r.ok||r.status===404?r.json():null).then(d=>{
   if(!d)return;
   if(d.status!=='done'){drop();return}
   delete linkCards[id];linkCards[d.card.id]={token,card:d.card};
   selected=selected.map(x=>x===id?d.card.id:x).filter((x,i,a)=>a.indexOf(x)===i);saveLinkCards();refreshCompare();
  }).catch(()=>{});
 });
}
async function startLinkCheck(url,text){
 const form=document.getElementById('linkCompare');if(!form)return;
 const run=++linkCheckRun,button=form.querySelector('button[type="submit"]'),box=form.querySelector('.link-compare-text');
 form.querySelector('#linkCompareUrl').value=url;
 const fail=code=>{const m=linkErrors[code]||linkErrors.failed,paste=['blocked','unreachable','empty','too_large'].includes(code);box.hidden=!paste;linkStatus(tr(m[0],m[1])+(paste?' '+tr('Sie können den Text der Seite selbst einfügen.','You can paste the text of the page yourself.'):''),'error')};
 if(!url){fail('invalid_url');return}
 button.disabled=true;
 let stopTimer=()=>{};
 const steps={queued:['Der Link wird geprüft …','Checking the link …'],reading:['Die Seite wird gelesen …','Reading the page …'],extracting:['Die Produktdaten werden ausgewertet …','Evaluating the product data …']};
 try{
  linkStatus(tr(...steps.queued),'busy');
  const body={url,website:form.website.value};if(text)body.text=text;
  let r=await fetch('/api/link-checks',{method:'POST',headers:{'Content-Type':'application/json',Accept:'application/json'},body:JSON.stringify(body)});
  let d=await r.json().catch(()=>({}));if(r.status===429&&!d.error)d.error='limit';
  if(steps[d.status])stopTimer=startLinkTimer();
  const until=Date.now()+150000;
  while(steps[d.status]&&Date.now()<until){
   linkStatus(tr(...steps[d.status]),'busy');
   await new Promise(ok=>setTimeout(ok,1500));
   r=await fetch('/api/link-checks/'+d.token,{headers:{Accept:'application/json'}});
   if(r.ok)d=await r.json();
  }
  if(run!==linkCheckRun)return;
  if(d.status!=='done'){fail(d.error);return}
  showLinkResult(d);
 }catch(e){fail('failed')}finally{stopTimer();button.disabled=false}
}
function showLinkResult(d){
 const id=d.card.id,known=products.some(p=>p.id===id);
 if(!known)linkCards[id]={token:d.token||linkCards[id]?.token,card:d.card};
 if(!selected.includes(id)){
  if(selected.length>=MAX_COMPARE){saveLinkCards();linkStatus(tr(`Es sind schon ${MAX_COMPARE} Produkte im Vergleich. Entfernen Sie eines und klicken Sie noch einmal.`,`There are already ${MAX_COMPARE} products in the comparison. Remove one and click again.`),'error');return}
  selected.push(id);
 }
 let text=d.found?tr('Dieses Produkt ist schon in unserem Katalog.','This product is already in our catalogue.'):tr('Fertig. Die Angaben wurden automatisch gelesen und sind noch nicht geprüft.','Done. The data was read automatically and is not verified yet.');
 if(selected.length===1&&(d.similar||[]).length){selected.push(...d.similar.filter(x=>findProduct(x)&&x!==id).slice(0,2));if(selected.length>1)text+=' '+tr('Zum Vergleich haben wir ähnliche Produkte aus dem Katalog ergänzt.','We added similar products from the catalogue for comparison.')}
 document.getElementById('linkCompare').querySelector('.link-compare-text').hidden=true;
 saveLinkCards();refreshCompare();linkStatus(text,'ok');
 document.getElementById('comparison')?.scrollIntoView({behavior:'smooth',block:'nearest'});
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


// Ratings are calculated on the server from all published reviews with stars: window.WM_PRODUCTS, on a product page /api/reviews.
const serverRatings={};
function productRatingSeedFor(id){if(serverRatings[id])return serverRatings[id];const p=products.find(x=>x.id===id);const avg=Number(p&&p.rating),count=Number(p&&p.reviews);return avg>0&&count>0?{average:avg,count}:{average:0,count:0}}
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
function loadServerReviews(){const ids=new Set([...document.querySelectorAll('[data-review-list],[data-review-product]')].map(el=>el.dataset.reviewList||el.dataset.reviewProduct).filter(Boolean));ids.forEach(id=>{fetch('/api/reviews?product_id='+encodeURIComponent(id),{headers:{Accept:'application/json'}}).then(r=>r.ok?r.json():null).then(d=>{if(!d||!Array.isArray(d.data))return;serverReviews[id]=d.data;if(d.rating)serverRatings[id]=d.rating;document.querySelectorAll('[data-review-list]').forEach(el=>{if(el.dataset.reviewList===id)renderReviewList(el)});if(typeof refreshProductRatings==='function')refreshProductRatings()}).catch(()=>{})})}
// Reviews from other sites carry stars at most: detailed ratings, pros and cons come from the form on our site.
function getOwnReviews(id){return getProductReviews(id).filter(r=>!r.source)}
function calculateProductRating(id){const seed=productRatingSeedFor(id);const reviews=getProductReviews(id).filter(r=>!r.id&&Number(r.rating)>0);const total=seed.average*seed.count+reviews.reduce((s,r)=>s+Number(r.rating||0),0);const count=seed.count+reviews.length;return {average:count?total/count:0,count}}
function starText(value){const full=Math.round(value);return '★★★★★'.slice(0,full)+'☆☆☆☆☆'.slice(0,5-full)}
function ratingStars(value){const percent=Math.max(0,Math.min(100,(Number(value)||0)/5*100));return `<span class="rating-stars" style="--rating-fill:${percent}%" aria-label="${(Number(value)||0).toFixed(2)} von 5 Sternen"><span>★★★★★</span></span>`}
function getRatingDimensions(id){
 const keys=['quality','usability','service','price'];
 const reviews=getOwnReviews(id);
 return Object.fromEntries(keys.map(key=>{const values=reviews.map(review=>Number(review.scores?.[key])).filter(value=>value>=1&&value<=5);return [key,values.length?values.reduce((sum,value)=>sum+value,0)/values.length:null]}));
}
function getFrequentFeedback(id,key){
 const counts=new Map();
 getOwnReviews(id).flatMap(review=>review[key]||[]).forEach(item=>{const clean=String(item).trim();if(clean)counts.set(clean,(counts.get(clean)||0)+1)});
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
 const fromElsewhere=serverRatings[product.id]?.external||0,number=`${result.count} ${result.count===1?tr('Bewertung','review'):tr('Bewertungen','reviews')}`;
 const basis=tr(`Durchschnitt aus ${number} mit Sternen${fromElsewhere?(fromElsewhere===result.count?', alle von anderen Seiten':`, davon ${fromElsewhere} von anderen Seiten`):''}. Meinungen ohne Sterne zählen nicht mit.`,`Average of ${number} with stars${fromElsewhere?(fromElsewhere===result.count?', all from other sites':`, ${fromElsewhere} of them from other sites`):''}. Opinions without stars do not count.`);
 section.innerHTML=`<div class="rating-overview"><span class="eyebrow">${tr('Nutzerbewertung','User rating')}</span><div class="rating-score">${result.count?result.average.toFixed(2):'—'}</div>${ratingStars(result.average)}<strong>${number}</strong><button class="btn primary small" type="button" data-review-product="${product.id}">${tr('Produkt bewerten','Rate product')}</button></div><div class="rating-breakdown"><h2>${tr('Bewertung im Detail','Rating details')}</h2>${ratingDimensionHTML(tr('Qualität','Quality'),dimensions.quality)}${ratingDimensionHTML(tr('Bedienkomfort','Ease of use'),dimensions.usability)}${ratingDimensionHTML(tr('Service','Service'),dimensions.service)}${ratingDimensionHTML(tr('Preis-Leistung','Value for money'),dimensions.price)}</div><div class="rating-feedback"><div class="rating-feedback-list is-pro"><h3>${tr('Häufig genannte Vorteile','Frequently mentioned pros')}</h3>${feedback(pros,'pro')}</div><div class="rating-feedback-list is-con"><h3>${tr('Häufig genannte Nachteile','Frequently mentioned cons')}</h3>${feedback(cons,'con')}</div></div>${result.count?`<p class="rating-basis">${basis}</p>`:''}<div class="rating-review-list"><h2>${tr('Erfahrungsberichte','User reviews')}</h2><div data-review-list="${product.id}"></div></div>`;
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
// The original wording if we have it, or our full translation of it (plus our short version when it is in another language), otherwise our summary.
function externalReviewText(r){
 const short=escapeReview(lang()==='en'&&r.comment_en||r.comment),text=r.source.original;
 if(!text)return `<p>${short}</p><p class="review-source">${tr('Von uns zusammengefasst','Summarised by us')}</p>`;
 const cut=text.length>700?text.lastIndexOf(' ',600):-1,html=v=>escapeReview(v).replace(/\n+/g,'<br>'),l=/^[a-z]{2}$/.test(r.source.locale||'')?` lang="${r.source.locale}"`:'';
 return `<div${l}>${r.source.title?`<b>${escapeReview(r.source.title)}</b>`:''}<p>${html(cut>0?text.slice(0,cut):text)}${cut>0?' …':''}</p>${cut>0?`<details class="review-more"><summary>${tr('Weiterlesen','Read more')}</summary><p>… ${html(text.slice(cut+1))}</p></details>`:''}</div>${r.source.locale!==lang()?`<p class="review-short"><b>${tr('Kurz auf Deutsch:','In short:')}</b> ${short}</p>`:''}`;
}
// Where the reviews come from: one small link at the very end of the page (firstExternal: position of the first review from another site).
function placeReviewOrigin(el,firstExternal){
 document.getElementById('review-origin')?.remove();
 if(firstExternal<0)return;
 const box=document.createElement('div');box.id='review-origin';box.className='container';
 box.innerHTML=`<details class="review-external-note"><summary>${tr('Woher stammen die Bewertungen?','Where do the reviews come from?')}</summary><p>${firstExternal?tr('Ein Teil der Bewertungen auf dieser Seite wurde auf anderen Seiten veröffentlicht.','Some of the reviews on this page were published on other sites.'):tr('Die Bewertungen auf dieser Seite wurden auf anderen Seiten veröffentlicht.','The reviews on this page were published on other sites.')} ${tr('Im Originaltext, teils übersetzt, oder, wo angegeben, von uns zusammengefasst. Wir können nicht prüfen, ob die Verfasser das Produkt gekauft oder genutzt haben. Es ist eine Auswahl, keine vollständige Sammlung. Angegebene Sterne zählen zur Gesamtnote.','In the original wording, partly translated, or, where stated, summarised by us. We cannot verify whether the authors bought or used the product. This is a selection, not a complete collection. Stars given there count in the overall rating.')}</p></details>`;
 (el.closest('main')||document.body).appendChild(box);
}
function renderReviewList(el){const id=el.dataset.reviewList,reviews=getProductReviews(id);if(!reviews.length){el.innerHTML=`<div class="review-empty">${tr('Noch keine Nutzerbewertungen. Teilen Sie als Erste/r Ihre Erfahrung.','No user reviews yet. Be the first to share your experience.')}</div>`;return}const sorted=reviews.slice().sort((a,b)=>(a.source?1:0)-(b.source?1:0)||(b.helpful||0)-(a.helpful||0)||new Date(b.date)-new Date(a.date));const firstExternal=sorted.findIndex(r=>r.source);el.innerHTML=sorted.map((r,i)=>`<article class="rich-review-card"><div class="user-review-head">${r.source?'':`<strong>${escapeReview(r.name||tr('Anonym','Anonymous'))}</strong>`}${r.verified?`<span class="review-verified">✔ ${tr('Verifizierter Kauf','Verified purchase')}</span>`:''}<span class="review-stars-display">${r.rating?starText(r.rating):`<small>${tr('ohne Sterne','no stars given')}</small>`}</span></div>${r.source?externalReviewText(r):`<p>${escapeReview(r.comment)}</p>`}${(r.pros||[]).length||(r.cons||[]).length?`<div class="pros-cons"><div><b>${tr('Vorteile','Pros')}</b>${(r.pros||[]).map(x=>`<span>✓ ${escapeReview(x)}</span>`).join('')}</div><div><b>${tr('Nachteile','Cons')}</b>${(r.cons||[]).map(x=>`<span>− ${escapeReview(x)}</span>`).join('')}</div></div>`:''}${(r.photos||[]).length?`<div class="review-photos">${r.photos.filter(u=>/^\/storage\//.test(u)).map(u=>`<a href="${escapeReview(u)}" target="_blank" rel="noopener"><img src="${escapeReview(u)}" alt="${tr('Kundenfoto','Customer photo')}" loading="lazy"></a>`).join('')}</div>${r.source&&r.source.photo_credit?`<p class="review-source">${tr('Foto','Photo')}: ${escapeReview(r.source.photo_credit)}</p>`:''}`:''}${r.reply&&r.reply.text?`<div class="review-reply"><b>${tr('Antwort von','Reply from')} ${escapeReview(r.reply.author||'')}</b><p>${escapeReview(r.reply.text)}</p></div>`:''}<div class="review-footer"><button class="helpful-btn" ${r.id?`data-review-id="${Number(r.id)}"`:''} data-helpful-id="${r.id?'srv-'+Number(r.id):'local-'+id+'-'+i}" data-helpful-count="${r.helpful||0}">👍 <span>${r.helpful||0}</span> ${tr('hilfreich','helpful')}</button>${r.date?`<time>${new Date(r.date).toLocaleDateString(lang()==='de'?'de-DE':'en-US')}</time>`:''}</div></article>`).join('');setupHelpfulButtons(el);placeReviewOrigin(el,firstExternal)}
function escapeReview(v){const d=document.createElement('div');d.textContent=v||'';return d.innerHTML}
function openReviewModal(id){const p=products.find(x=>x.id===id);let modal=document.getElementById('review-modal');if(!modal){modal=document.createElement('div');modal.id='review-modal';modal.className='review-modal';modal.innerHTML=`<div class="review-dialog" role="dialog" aria-modal="true"><button class="review-close" aria-label="Close">×</button><h2 class="review-dialog-title"></h2><form id="review-form"><input type="hidden" name="productId"><label>${tr('Ihr Name','Your name')}<input name="name" maxlength="60" placeholder="${tr('Optional','Optional')}"></label><fieldset><legend>${tr('Gesamtbewertung','Overall rating')}</legend><div class="star-picker">${[1,2,3,4,5].map(n=>`<button type="button" data-star="${n}" aria-label="${n} ${tr('Sterne','stars')}">☆</button>`).join('')}</div><input type="hidden" name="rating" required></fieldset><fieldset class="review-score-fields"><legend>${tr('Einzelbewertungen','Detailed ratings')}</legend>${[['quality','Qualität','Quality'],['usability','Bedienkomfort','Ease of use'],['service','Service','Service'],['price','Preis-Leistung','Value for money']].map(([name,de,en])=>`<label>${tr(de,en)}<select name="score_${name}" required><option value="">—</option>${[5,4,3,2,1].map(value=>`<option value="${value}">${value} / 5</option>`).join('')}</select></label>`).join('')}</fieldset><label>${tr('Kommentar','Comment')}<textarea name="comment" rows="5" minlength="10" maxlength="1200" required placeholder="${tr('Beschreiben Sie Ihre Erfahrung mit dem Produkt.','Describe your experience with the product.')}"></textarea></label><label>${tr('Vorteile (eine Zeile pro Punkt)','Pros (one item per line)')}<textarea name="pros" rows="3" maxlength="600" placeholder="${tr('Leise\nHoher Durchfluss','Quiet\nHigh flow rate')}"></textarea></label><label>${tr('Nachteile (eine Zeile pro Punkt)','Cons (one item per line)')}<textarea name="cons" rows="3" maxlength="600" placeholder="${tr('Ersatzfilter teuer','Expensive replacement filters')}"></textarea></label><label>${tr('Fotos (optional, bis 3)','Photos (optional, up to 3)')}<input type="file" name="photos" accept="image/jpeg,image/png,image/webp" multiple></label><label>${tr('Wo gekauft? (optional, z. B. Shop und Bestellnummer, wird nicht veröffentlicht)','Where did you buy it? (optional, e.g. shop and order number, not published)')}<input name="purchase_note" maxlength="191"></label><label class="review-consent"><input type="checkbox" required> ${tr('Ich bestätige, dass diese Bewertung auf meiner eigenen Erfahrung basiert.','I confirm this review is based on my own experience.')}</label><p class="form-error review-error" role="alert" hidden></p><button class="btn primary" type="submit">${tr('Bewertung veröffentlichen','Publish review')}</button><p class="review-storage-note">${tr('Ihre Bewertung wird nach einer kurzen Prüfung veröffentlicht.','Your review will be published after a short moderation check.')}</p></form></div>`;document.body.appendChild(modal);modal.querySelector('.review-close').onclick=()=>modal.classList.remove('show');modal.addEventListener('click',e=>{if(e.target===modal)modal.classList.remove('show')});const form=modal.querySelector('#review-form');modal.querySelectorAll('[data-star]').forEach(btn=>btn.onclick=()=>{const n=Number(btn.dataset.star);form.rating.value=n;modal.querySelectorAll('[data-star]').forEach(b=>b.textContent=Number(b.dataset.star)<=n?'★':'☆')});form.onsubmit=e=>{e.preventDefault();if(!form.rating.value){alert(tr('Bitte wählen Sie eine Sternebewertung.','Please choose a star rating.'));return}const pid=form.productId.value,errorBox=form.querySelector('.review-error'),button=form.querySelector('[type=submit]');const review={name:form.name.value.trim(),rating:Number(form.rating.value),scores:{quality:Number(form.score_quality.value),usability:Number(form.score_usability.value),service:Number(form.score_service.value),price:Number(form.score_price.value)},comment:form.comment.value.trim(),pros:form.pros.value.split(/\n+/).map(x=>x.trim()).filter(Boolean),cons:form.cons.value.split(/\n+/).map(x=>x.trim()).filter(Boolean),helpful:0,date:new Date().toISOString()};errorBox.hidden=true;button.disabled=true;
  // The review counts as sent only after the server accepted it; otherwise keep the form and its text.
  sendReviewToServer(pid,review,form).then(()=>{const store=getReviewStore();store[pid]=store[pid]||[];store[pid].push(review);saveReviewStore(store);modal.classList.remove('show');document.dispatchEvent(new CustomEvent('wasser:review-sent'));form.reset();form.rating.value='';modal.querySelectorAll('[data-star]').forEach(b=>b.textContent='☆');refreshProductRatings()},err=>{errorBox.textContent=reviewErrorText(err);errorBox.hidden=false}).finally(()=>{button.disabled=false})}}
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
 const brandValue=brandLink?`<a href="${brandLink.getAttribute('href')}">${esc(product.brand)}</a>`:esc(product.brand);
 aside.innerHTML=`<div class="panel"><h3 style="margin-top:0">${tr('Einordnung','Classification')}</h3><table class="spec-table"><tr><td>${tr('Marke','Brand')}</td><td>${brandValue}</td></tr><tr><td>${tr('Kategorie','Category')}</td><td>Hydrogen Bottle</td></tr><tr><td>${tr('Preisstatus','Price status')}</td><td>${esc(product.price)}</td></tr></table></div><div class="panel" style="margin-top:14px"><h3 style="margin-top:0">${tr('Hinweis','Note')}</h3><p>${tr('Hydrogenflaschen dienen der Anreicherung von Wasser mit molekularem Wasserstoff und ersetzen keine Trinkwasserfiltration.','Hydrogen bottles enrich water with molecular hydrogen and do not replace drinking-water filtration.')}</p></div>`;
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
  const panel = document.getElementById('catalogFilters');
  const boxes = panel ? [...panel.querySelectorAll('input')] : [];
  const badge = document.getElementById('catalogFiltersActive');
  const brands = [...new Set(products.map(p=>p.brand))].sort((a,b)=>a.localeCompare(b));
  const featureDefinitions = {
    'Under Sink RO': [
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

  // every ticked property must fit; of the stage numbers one is enough. "6" stands for six or more.
  const hasStages = (p,value)=>(p.stage_counts||[]).some(n=>value==='6'?n>=6:n===Number(value));
  function matchesBoxes(p,checked){
    const stages = checked.filter(b=>b.name==='stages');
    return checked.every(b=>b.name==='stages' || (p.filters||[]).includes(b.value))
      && (!stages.length || stages.some(b=>hasStages(p,b.value)));
  }

  function applyFilters(){
    const checked = boxes.filter(b=>b.checked);
    const hits = new Map(boxes.map(b=>[b,0]));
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
      const rest = categoryMatch && brandMatch && priceMatch && featureMatch && textMatch;
      const show = rest && matchesBoxes(p,checked);
      // number behind each box: models left when it is ticked as well (for stages: with this number)
      if(rest) boxes.forEach(b=>{
        const others = checked.filter(x=>b.name==='stages' ? x.name!=='stages' : x!==b);
        if(matchesBoxes(p,[...others,b])) hits.set(b,hits.get(b)+1);
      });

      card.style.display = show ? '' : 'none';
      if(show) visible++;
    });

    boxes.forEach(b=>{
      b.closest('label').querySelector('.option-count').textContent = hits.get(b);
      b.closest('label').classList.toggle('is-empty',!hits.get(b) && !b.checked);
    });
    if(badge){ badge.textContent = checked.length; badge.hidden = !checked.length; }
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
      ? matches.map(b=>`<button type="button" class="brand-suggestion" role="option">${esc(b)}</button>`).join('')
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
    boxes.forEach(b=>{ b.checked=false; });
    writeAddress();
    renderFeatures();
    brandSuggestions.classList.remove('show');
    applyFilters();
  });
  document.addEventListener('click',e=>{
    if(!brandInput.closest('.filter-autocomplete').contains(e.target)){
      brandSuggestions.classList.remove('show');
    }
  });

  // /products?filters=bacteria,chlorine&stages=5 opens with these boxes ticked; the address follows later changes
  const params = new URLSearchParams(location.search);
  const preset = name=>(params.get(name)||'').split(',').filter(Boolean);
  boxes.forEach(b=>{ if(params.has(b.name)) b.checked = preset(b.name).includes(b.value); });
  function writeAddress(){
    const query = new URLSearchParams(location.search);
    ['filters','stages'].forEach(name=>{
      const values = boxes.filter(b=>b.name===name && b.checked).map(b=>b.value);
      if(values.length) query.set(name,values.join(',')); else query.delete(name);
    });
    const text = query.toString().replace(/%2C/g,',');
    history.replaceState(null,'',location.pathname+(text?'?'+text:'')+location.hash);
  }

  boxes.forEach(b=>b.addEventListener('change',()=>{ applyFilters(); writeAddress(); }));
  // on phones the box starts closed, so that the products stay in sight
  if(panel && window.matchMedia('(max-width:780px)').matches && !boxes.some(b=>b.checked)) panel.open=false;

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
  if(grid.querySelector(`[data-product-id="${CSS.escape(product.id)}"]`))return;
  const card=document.createElement('div');
  card.className='product-card';card.dataset.productId=product.id;
  const brandUrl=hydrogenBrandPage(product.brand);
  card.innerHTML=`<div class="photo"><img alt="${esc(product.brand)} ${esc(product.name)}" src="${esc(catalogImageSrc(product.image))}"></div>${brandUrl?`<a class="brand" href="${brandUrl}">${esc(product.brand)}</a>`:`<div class="brand">${esc(product.brand)}</div>`}<h3>${esc(product.name)}</h3><div class="rating"></div><div class="price">${esc(product.price)}</div><div class="specs"><span>${esc(product.flow)} · ${esc(product.membrane)}</span><span>${product.ppb?`bis ${new Intl.NumberFormat('de-DE').format(product.ppb)} PPB`:'H₂-Wert nicht veröffentlicht'}</span><span>${esc(product.warranty)}</span></div><div class="actions"><a class="btn small" href="/${esc(product.url)}">Alle Daten</a><button class="btn small" data-compare="${esc(product.id)}">+ Compare</button></div>`;
  grid.appendChild(card);
 });
}
injectHydrogenCatalogCards();

function injectHydrogenBrands(){
 const grid=document.querySelector('.brand-directory-grid');if(!grid)return;
 [
  {slug:'ionbottles',name:'ionBottles',country:'USA',logo:'/assets/brands/logos/ionbottles.webp',text:'Portable PEM-Hydrogenflaschen mit digitalen Funktionen und Labordaten.'},
  {slug:'level-up-way',name:'Level Up Way',country:'USA',logo:'/assets/brands/logos/level-up-way.webp',text:'Kompakte Hydrogen-Wassergeräte und Wellnessprodukte.'}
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
