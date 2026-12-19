@php($site = config('wasser.site_url'))
@extends('layouts.site', [
    'title' => 'Welcher Wasserfilter passt zu mir? Wasserfilter-Finder | WASSER.MARKET',
    'description' => 'In 2 Minuten zur passenden Wasserfilteranlage: Fragen zu Haushalt, Wasserqualität, Installation und Budget beantworten und unabhängige Empfehlungen erhalten.',
])

@push('head')
<link rel="canonical" href="{{ $site }}/finder">
<meta name="robots" content="index,follow">
@endpush

@section('main')
<main>
<div class="container">
<div class="breadcrumbs"><a href="/">Home</a> / <span data-de="Wasserfilter-Finder" data-en="Water filter finder">Wasserfilter-Finder</span></div>
<div class="page-head">
<h1 data-de="Welche Anlage passt zu mir?" data-en="Which system is right for me?">Welche Anlage passt zu mir?</h1>
<p class="lead" data-de="Sechs kurze Fragen, danach zeigen wir die passenden Geräte aus unserer unabhängigen Datenbank und erklären, warum." data-en="Six short questions, then we show matching devices from our independent database and explain why.">Sechs kurze Fragen, danach zeigen wir die passenden Geräte aus unserer unabhängigen Datenbank und erklären, warum.</p>
</div>
<div class="wm-panel" id="finder">
<div class="finder-steps" id="finderSteps"></div>
<div class="finder-q" id="finderQ"></div>
<div class="finder-nav"><button type="button" class="btn" id="finderBack" data-de="← Zurück" data-en="← Back">← Zurück</button><button type="button" class="btn primary" id="finderNext" data-de="Weiter →" data-en="Next →">Weiter →</button></div>
</div>
<div id="finderResults"></div>
</div>
</main>
@endsection

@push('scripts')
<script>
(function(){
  const L=()=>{try{return localStorage.getItem('wasserLang')||'de'}catch(e){return 'de'}};
  const t=(de,en)=>L()==='en'?en:de;
  const Q=[
    {key:'use',multi:false,de:'Wofür suchen Sie eine Lösung?',en:'What do you need a solution for?',options:[
      ['drinking','Trinkwasser in der Küche','Drinking water in the kitchen','Sauberes Wasser zum Trinken und Kochen','Clean water for drinking and cooking'],
      ['house','Ganzes Haus','Whole house','Kalkschutz und Filtration am Hausanschluss','Limescale protection and filtration at the main'],
      ['hydrogen','Wasserstoffwasser','Hydrogen water','Flaschen und Generatoren','Bottles and generators'],
      ['office','Büro oder Gewerbe','Office or business','Höherer Verbrauch, Wasserspender','Higher demand, dispensers']]},
    {key:'install',multi:false,skip:a=>a.use!=='drinking',de:'Wie soll das Gerät installiert werden?',en:'How should it be installed?',options:[
      ['no_install','Ohne Installation','No installation','Auf die Arbeitsplatte stellen, Wasser einfüllen','Put it on the counter and fill it up'],
      ['under_sink','Unter der Spüle','Under the sink','Fester Wasseranschluss, eigener Hahn','Fixed connection, own faucet'],
      ['any','Egal','No preference','Beides ist möglich','Either works']]},
    {key:'concerns',multi:true,de:'Was ist Ihnen wichtig? (mehrere möglich)',en:'What matters to you? (choose several)',options:[
      ['pfas','Schadstoffe entfernen','Remove contaminants','PFAS, Schwermetalle, Medikamente, Mikroplastik','PFAS, heavy metals, drugs, microplastics'],
      ['lime','Kalk','Limescale','Hartes Wasser, Kalk in Geräten','Hard water, scale in appliances'],
      ['taste','Geschmack','Taste','Chlorgeschmack und Geruch','Chlorine taste and smell'],
      ['bacteria','Keime','Germs','Brunnenwasser, alte Leitungen','Well water, old pipes'],
      ['minerals','Mineralien behalten','Keep minerals','Wasser soll nicht „leer“ schmecken','Water should not taste "empty"']]},
    {key:'household',multi:false,skip:a=>a.use!=='drinking',de:'Wie viele Personen leben im Haushalt?',en:'How many people live in the household?',options:[
      ['1','1–2 Personen','1–2 people','',''],['3','3–4 Personen','3–4 people','',''],['5','5 oder mehr','5 or more','','']]},
    {key:'extras',multi:true,skip:a=>a.use==='house'||a.use==='hydrogen',de:'Welche Extras wünschen Sie? (optional)',en:'Which extras would you like? (optional)',options:[
      ['hot_water','Heißwasser','Hot water','Für Tee, Babynahrung',''],['cold_water','Kühlung','Cooling','',''],['sparkling','Sprudelwasser','Sparkling water','',''],
      ['tankless','Tanklos','Tankless','Kein Wasser steht im Tank',''],['display','Display','Display','TDS-Anzeige, Filterstatus','']]},
    {key:'budget',multi:false,de:'Wie hoch ist Ihr Budget?',en:'What is your budget?',options:[
      ['600','bis 600 €','up to €600','',''],['1500','600–1.500 €','€600–1,500','',''],['3000','1.500–3.000 €','€1,500–3,000','',''],['any','Offen','Open','','']]}
  ];
  const answers={concerns:[],extras:[]};let step=0;
  const visible=()=>Q.filter(q=>!(q.skip&&q.skip(answers)));
  const esc=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  function draw(){
    const qs=visible();const q=qs[step];
    document.getElementById('finderSteps').innerHTML=qs.map((_,i)=>`<i class="${i<=step?'on':''}"></i>`).join('');
    document.getElementById('finderQ').innerHTML=`<h2>${t(q.de,q.en)}</h2><div class="finder-options">${q.options.map(o=>{const sel=q.multi?answers[q.key].includes(o[0]):answers[q.key]===o[0];return `<button type="button" class="finder-option${sel?' selected':''}" data-v="${o[0]}"><strong>${t(o[1],o[2])}</strong><small>${t(o[3],o[4]||o[3])}</small></button>`}).join('')}</div>`;
    document.querySelectorAll('.finder-option').forEach(b=>b.addEventListener('click',()=>{const v=b.dataset.v;if(q.multi){const arr=answers[q.key];const i=arr.indexOf(v);i>=0?arr.splice(i,1):arr.push(v)}else{answers[q.key]=v;setTimeout(next,150)}draw()}));
    document.getElementById('finderBack').style.visibility=step?'visible':'hidden';
    document.getElementById('finderNext').textContent=step===qs.length-1?t('Empfehlungen zeigen','Show recommendations'):t('Weiter →','Next →');
  }
  function next(){const qs=visible();const q=qs[step];if(!q.multi&&!answers[q.key])return;if(step<qs.length-1){step++;draw()}else{run()}}
  document.getElementById('finderNext').addEventListener('click',next);
  document.getElementById('finderBack').addEventListener('click',()=>{if(step){step--;draw()}});
  function card(r){
    const img=r.image?`<img src="${esc(r.image)}" alt="${esc(r.brand+' '+r.name)}" loading="lazy">`:'';
    const price=r.price?new Intl.NumberFormat('de-DE',{style:'currency',currency:r.currency||'EUR',maximumFractionDigits:0}).format(r.price):t('Preis auf Anfrage','Price on request');
    return `<div class="finder-card">${img}<span class="wm-badge ok">${r.match}% ${t('passend','match')}</span><span class="wm-badge">${esc(t(r.category_de,r.category_en))}</span><h3><a href="${esc(r.url)}">${esc(r.brand)} ${esc(r.name)}</a></h3><div class="price">${price}</div>${r.tco?`<div class="wm-note">${t('5 Jahre gesamt','5 years total')}: ${esc(r.tco.total5y_label)} · ${esc(r.tco.per_liter_label)}</div>`:''}<ul class="why">${r.why.map(w=>`<li>✓ ${esc(t(w[0],w[1]))}</li>`).join('')}${r.minus.map(w=>`<li style="color:#a05a00">• ${esc(t(w[0],w[1]))}</li>`).join('')}</ul><a class="btn small" href="${esc(r.url)}">${t('Details','Details')}</a> <button type="button" class="btn small" data-compare="${esc(r.id)}">+ ${t('Vergleich','Compare')}</button></div>`;
  }
  function run(){
    const p=new URLSearchParams();Object.entries(answers).forEach(([k,v])=>Array.isArray(v)?v.forEach(x=>p.append(k+'[]',x)):p.set(k,v));
    const box=document.getElementById('finderResults');box.innerHTML=`<p>${t('Suche passende Geräte …','Finding matching devices …')}</p>`;
    fetch('/api/finder?'+p.toString(),{headers:{Accept:'application/json'}}).then(r=>r.json()).then(d=>{
      if(!d.results||!d.results.length){box.innerHTML=`<div class="wm-panel">${t('Keine passenden Geräte gefunden. Versuchen Sie ein höheres Budget oder weniger Extras.','No matching devices. Try a higher budget or fewer extras.')}</div>`;return}
      const ids=d.results.map(r=>r.id).join(',');
      box.innerHTML=`<h2>${t('Unsere Empfehlungen','Our recommendations')}</h2><p class="wm-note">${d.total} ${t('Geräte geprüft. Sortiert nach Übereinstimmung mit Ihren Antworten, nicht nach Werbung.','devices checked. Sorted by how well they match your answers, not by advertising.')}</p><div class="finder-result">${d.results.map(card).join('')}</div><p style="margin-top:16px"><a class="btn primary" href="/compare?ids=${encodeURIComponent(ids)}">${t('Diese 3 vergleichen','Compare these 3')}</a></p>${d.alternatives.length?`<h3>${t('Weitere Alternativen','More alternatives')}</h3><div class="finder-result">${d.alternatives.map(card).join('')}</div>`:''}`;
      box.scrollIntoView({behavior:'smooth'});
    }).catch(()=>{box.innerHTML=`<p>${t('Fehler beim Laden.','Loading failed.')}</p>`});
  }
  draw();
})();
</script>
@endpush
