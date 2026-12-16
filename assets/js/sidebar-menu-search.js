(()=>{'use strict';
const init=()=>{
 const input=document.querySelector('#sidebarMenuSearch'),nav=document.querySelector('#sidebarNavigation');
 if(!input||!nav)return;
 const clear=document.querySelector('#sidebarMenuSearchClear'),status=document.querySelector('#sidebarMenuSearchStatus'),empty=document.querySelector('#sidebarMenuNoResults');
 const groups=[...nav.querySelectorAll('.nav-group')],links=groups.flatMap(group=>[...group.querySelectorAll('.navlink')]);
 const initialOpen=new Map(groups.map(group=>[group,group.open]));let searching=false;const storageKey='fleetdesk.sidebarMenuSearch.query.v1';
 try{input.value=sessionStorage.getItem(storageKey)||''}catch{}
 const normalize=value=>String(value||'').normalize('NFKD').replace(/[\u0300-\u036f]/g,'').toLocaleLowerCase().replace(/[^a-z0-9]+/g,' ').trim();
 // User language and task phrases that commonly refer to pages with shorter menu labels.
 const aliases={
  'vehicle-checklists':['checklist change approvals','checklist approvals','checklist changes','vehicle checklist','inspection checklist','checklist items','disable checklist item','maintenance checklist'],'checklist-create':['create checklist item','add checklist item','new checklist item','request checklist addition','new inspection check'],
  'pending-approvals':['approval queue','pending requests','requests awaiting approval','items to approve','awaiting review'],
  'operations':['current driver assignments','assign driver','reassign driver','asset register','driver assignment','add asset','edit asset','change vehicle details','fleet record changes'],
  'drivers':['driver list','driver register','create driver','add driver','manage drivers'],
  'driver-assignment-history':['driver assignment','driver assignments','assignment history','driver history','assigned driver history','reassigned driver'],
  'locations':['yard list','yard register','location register','create yard','add yard','add location','manage locations'],
  'location-history':['yard history','location history','asset yard movements','location changes','previous locations'],
  'attachments':['full truck','truck combination','horse combinations','approved driver and trailer','readiness approval'],
  'asset-links':['link horse and trailer','horse trailer link','asset pairing','full truck links','attach trailer','pair a horse and trailer'],
  'driver-fitness':['driver inspection','driver certification','driver fit','driver fitness check','licence check','fit to drive','driver readiness'],
  'maintenance':['vehicle inspection','record inspection','mechanic inspection','vehicle walkaround','walkaround check'],
  'maintenance-log':['defect report','repair history','vehicle defects','inspection defects','open defects'],
  'work-orders':['repair request','workshop job','maintenance work order','repair jobs'],
  'operations-approvals':['approve asset changes','fleet change approvals','asset change requests'],
  'source-operations':['source changes','spreadsheet changes','sheet changes','source deletion approval','deleted spreadsheet row'],
  'source-data':['raw spreadsheet data','imported rows','sheet contents','source row values'],
  'fleet':['asset register','vehicle register','search assets','fleet list','find vehicle','registered vehicles'],
  'trips':['dispatch','trip requests','journey management','create trip','trip history'],
  'reviews':['data issues','duplicate assets','data conflicts','review issues','exceptions'],
  'reports':['reports','export report','sync history','import history'],
  'unregistered':['unregistered vehicles','unregistered trailer','unregistered horse','assets without registration'],
  'tracking':['vehicle location','yard location','geofence','live location'],
  'certificates':['vehicle documents','asset documents','certificate expiry','expiry dates'],
  'certificate-approvals':['approve certificate','certificate requests','certificate review'],
  'asset-certificates':['submit certificate','upload certificate','add vehicle certificate'],
  'staff':['users','user accounts','staff access','invite user'],
  'settings':['configuration','preferences','role permissions','manage roles']
 };
 const labelOf=link=>normalize(link.querySelector('span.navlink-label')?.textContent||link.textContent);
 const aliasFor=link=>aliases[link.dataset.navKey]||[];
 const contentOf=link=>(link.dataset.searchContent||'').split('|').map(value=>value.trim()).filter(Boolean);
 const fullText=link=>[labelOf(link),normalize(link.closest('.nav-group')?.querySelector(':scope > summary .nav-group-title')?.textContent),normalize(link.dataset.searchContent),...aliasFor(link).map(normalize)].join(' ');
 function filter(){
  const query=normalize(input.value),tokens=query.split(' ').filter(Boolean);clear.hidden=!query;
  try{if(query)sessionStorage.setItem(storageKey,input.value.trim());else sessionStorage.removeItem(storageKey)}catch{}
  if(query&&!searching){searching=true;groups.forEach(group=>initialOpen.set(group,group.open))}
  links.forEach(link=>{
   const hint=link.querySelector('.navlink-match-hint');
   if(!query){link.hidden=false;if(hint){hint.hidden=true;hint.textContent=''}return}
   const label=labelOf(link),haystack=fullText(link),direct=label.includes(query),allTokens=tokens.every(token=>haystack.includes(token));
   const matchedHeading=contentOf(link).find(heading=>{const normalized=normalize(heading);return normalized.includes(query)||tokens.length>1&&tokens.every(token=>normalized.includes(token))});
   const matchedAlias=aliasFor(link).find(alias=>{const normalized=normalize(alias);return normalized===query||normalized.includes(query)||tokens.length>1&&tokens.every(token=>normalized.includes(token))});
   const match=direct||allTokens||!!matchedHeading||!!matchedAlias;
   link.hidden=!match;
   if(hint){hint.hidden=!match||direct;hint.textContent=match&&!direct?(matchedHeading?`Found in: ${matchedHeading}`:`Related to “${input.value.trim()}”`):''}
  });
  groups.forEach(group=>{const matching=[...group.querySelectorAll('.navlink')].some(link=>!link.hidden);group.hidden=!!query&&!matching;if(query&&matching)group.open=true;else if(!query)group.open=initialOpen.get(group)??false});
  const count=links.filter(link=>!link.hidden).length;empty.hidden=!query||count>0;status.hidden=!query;status.textContent=query?`${count} related menu ${count===1?'item':'items'} found`:'';
  if(!query&&searching)searching=false;
 }
 input.addEventListener('input',filter);
 clear?.addEventListener('click',()=>{input.value='';filter();input.focus()});
 input.addEventListener('keydown',event=>{if(event.key==='Escape'){input.value='';filter();input.blur()}else if(event.key==='Enter'){const first=links.find(link=>!link.hidden);if(first){event.preventDefault();window.location.assign(first.href)}}});
 document.addEventListener('keydown',event=>{if((event.ctrlKey||event.metaKey)&&event.key.toLowerCase()==='k'){event.preventDefault();input.focus();input.select()}});
 nav.addEventListener('click',event=>{if(window.innerWidth<720&&event.target.closest('.navlink'))document.querySelector('#sidebar')?.classList.remove('open')});
 filter();
};
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init);else init();
})();
