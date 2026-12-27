// /community: filters without reloading the page, and the device search for reviews and questions (needs app.js).
(()=>{
  const en=document.documentElement.lang==='en';
  const t=(de,english)=>en?english:de;

  const explorer=()=>document.getElementById('erfahrungen');
  let request=0;
  async function load(url,push){
    const box=explorer(),mine=++request;
    if(!box)return;
    box.setAttribute('aria-busy','true');
    try{
      const res=await fetch(url,{headers:{Accept:'text/html'}});
      if(!res.ok)throw new Error(res.status);
      const next=new DOMParser().parseFromString(await res.text(),'text/html').getElementById('erfahrungen');
      if(!next)throw new Error('no list');
      if(mine!==request)return;
      const field=document.activeElement?.closest?.('.community-filter')?document.activeElement.name:null;
      box.replaceWith(document.adoptNode(next));
      if(field)explorer().querySelector(`[name="${field}"]`)?.focus();
      if(typeof setupHelpfulButtons==='function')setupHelpfulButtons(explorer());
      if(push)history.pushState({explorer:true},'',url);
    }catch(error){location.href=url}
  }
  const formUrl=form=>{
    const query=new URLSearchParams([...new FormData(form)].filter(([,value])=>String(value).trim()!==''));
    return form.getAttribute('action')+(query.size?'?'+query:'');
  };
  document.addEventListener('submit',event=>{
    if(!event.target.matches('.community-filter'))return;
    event.preventDefault();
    load(formUrl(event.target),true);
  });
  document.addEventListener('change',event=>{
    if(event.target.matches('.community-filter select'))load(formUrl(event.target.form),true);
  });
  document.addEventListener('click',event=>{
    const link=event.target.closest('[data-explorer-link]');
    if(!link||event.metaKey||event.ctrlKey||event.shiftKey||event.button)return;
    event.preventDefault();
    load(link.href.split('#')[0],true).then(()=>explorer()?.scrollIntoView());
  });
  addEventListener('popstate',()=>load(location.pathname+location.search,false));

  const catalog=Array.isArray(window.WM_PRODUCTS)?window.WM_PRODUCTS:[];
  const plain=value=>String(value||'').toLowerCase();
  function find(text){
    const words=plain(text).split(/\s+/).filter(Boolean);
    if(!words.length)return [];
    return catalog.filter(p=>{const name=plain(p.brand+' '+p.name);return words.every(word=>name.includes(word))}).slice(0,8);
  }
  document.querySelectorAll('[data-device-picker]').forEach(picker=>{
    const input=picker.querySelector('input[type=search]'),list=picker.querySelector('.autocomplete-results'),target=picker.querySelector('input[type=hidden]');
    const close=()=>list.classList.remove('show');
    const choose=product=>{
      input.value=product.brand+' '+product.name;
      close();
      if(picker.dataset.devicePicker==='rate')openReviewModal(product.id);
      else target.value=String(product.url||'').split('/').pop();
    };
    input.addEventListener('input',()=>{
      if(target)target.value='';
      const hits=find(input.value);
      list.textContent='';
      hits.forEach(product=>{
        const row=document.createElement('div'),image=document.createElement('img'),text=document.createElement('div'),name=document.createElement('b'),kind=document.createElement('span');
        row.className='autocomplete-item';row.tabIndex=0;row.setAttribute('role','option');
        image.src=catalogImageSrc(product.image);image.alt='';
        name.textContent=product.brand+' '+product.name;
        kind.textContent=(en?product.cat:product.cat_de||product.cat)||'';
        text.append(name,kind);row.append(image,text);
        row.addEventListener('click',()=>choose(product));
        row.addEventListener('keydown',event=>{
          if(event.key==='Enter'){event.preventDefault();choose(product)}
          if(event.key==='ArrowDown'){event.preventDefault();row.nextElementSibling?.focus()}
          if(event.key==='ArrowUp'){event.preventDefault();(row.previousElementSibling||input).focus()}
        });
        list.append(row);
      });
      if(!hits.length&&input.value.trim().length>2){
        const none=document.createElement('p');
        none.className='community-none';
        none.textContent=t('Kein Gerät gefunden. Versuchen Sie nur die Marke.','No device found. Try the brand only.');
        list.append(none);
      }
      list.classList.toggle('show',list.childElementCount>0);
    });
    input.addEventListener('keydown',event=>{
      if(event.key==='ArrowDown'&&list.firstElementChild){event.preventDefault();list.firstElementChild.focus()}
      if(event.key==='Escape')close();
    });
    if(picker.matches('form'))picker.addEventListener('submit',event=>{
      event.preventDefault();
      const hits=find(input.value);
      if(hits.length===1)choose(hits[0]);
      else{input.focus();input.dispatchEvent(new Event('input'))}
    });
    document.addEventListener('click',event=>{if(!picker.contains(event.target))close()});
  });
  document.addEventListener('wasser:review-sent',()=>{
    const status=document.querySelector('[data-rate-status]');
    if(!status)return;
    status.textContent=t('Danke! Wir prüfen Ihre Bewertung und veröffentlichen sie dann.','Thank you! We will check your review and then publish it.');
    status.classList.add('is-ok');
  });
})();
