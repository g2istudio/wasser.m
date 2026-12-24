/* Google Analytics is loaded only after the visitor agreed (§ 25 TDDDG). The choice stays in localStorage and can be changed
   through any link with data-consent-open. */
(function(){
 var gtagId=document.currentScript&&document.currentScript.dataset.gtag,KEY='wm-consent';
 var en=document.documentElement.lang==='en',t=function(de,enText){return en?enText:de},prefix=en?'/en':'';
 function read(){try{var v=JSON.parse(localStorage.getItem(KEY));return v&&typeof v.analytics==='boolean'?v:null}catch(e){return null}}
 function store(analytics){try{localStorage.setItem(KEY,JSON.stringify({analytics:analytics,date:new Date().toISOString()}))}catch(e){}}
 function loadAnalytics(){
  if(!gtagId||window.gtag)return;
  window.dataLayer=window.dataLayer||[];window.gtag=function(){window.dataLayer.push(arguments)};
  window.gtag('js',new Date());window.gtag('config',gtagId);
  var s=document.createElement('script');s.async=true;s.src='https://www.googletagmanager.com/gtag/js?id='+encodeURIComponent(gtagId);document.head.appendChild(s);
 }
 function dropCookies(){
  document.cookie.split(';').forEach(function(c){var name=c.split('=')[0].trim();if(!/^_ga/.test(name))return;
   var host=location.hostname.split('.');
   document.cookie=name+'=;max-age=0;path=/';
   for(var i=0;i<host.length-1;i++)document.cookie=name+'=;max-age=0;path=/;domain=.'+host.slice(i).join('.');
  });
 }
 function choose(analytics,box){
  var before=read();store(analytics);box.remove();
  if(analytics)loadAnalytics();
  else if(before&&before.analytics){dropCookies();location.reload()}
 }
 function open(){
  var old=document.querySelector('.consent-box');if(old)old.remove();
  var box=document.createElement('section');box.className='consent-box';box.setAttribute('role','dialog');box.setAttribute('aria-labelledby','consent-title');
  box.innerHTML='<div><strong id="consent-title">'+t('Statistik erlauben?','Allow statistics?')+'</strong><p>'+
   t('Mit Ihrer Zustimmung nutzen wir Google Analytics, um zu sehen, welche Seiten gelesen werden. Google setzt dafür Cookies und kann Daten in den USA verarbeiten. Ohne Zustimmung funktioniert die Website genauso.',
     'With your consent we use Google Analytics to see which pages are read. Google sets cookies for this and may process data in the USA. The website works the same without it.')+
   ' <a href="'+prefix+'/datenschutz">'+t('Datenschutz','Privacy')+'</a> · <a href="'+prefix+'/impressum">'+t('Impressum','Legal notice')+'</a></p></div>'+
   '<div class="consent-actions"><button type="button" class="btn" data-consent="no">'+t('Ablehnen','Decline')+'</button><button type="button" class="btn" data-consent="yes">'+t('Zustimmen','Accept')+'</button></div>';
  box.addEventListener('click',function(e){var b=e.target.closest('[data-consent]');if(b)choose(b.dataset.consent==='yes',box)});
  document.body.appendChild(box);return box;
 }
 document.addEventListener('click',function(e){var a=e.target.closest('[data-consent-open]');if(a){e.preventDefault();open().querySelector('button').focus()}});
 var saved=read();
 if(saved){if(saved.analytics)loadAnalytics()}else if(gtagId)open();
})();
