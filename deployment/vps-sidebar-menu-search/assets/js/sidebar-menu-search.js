(()=>{'use strict';
const init=()=>{
 const input=document.querySelector('#sidebarMenuSearch'),nav=document.querySelector('#sidebarNavigation');
 if(!input||!nav)return;
 const clear=document.querySelector('#sidebarMenuSearchClear'),status=document.querySelector('#sidebarMenuSearchStatus'),empty=document.querySelector('#sidebarMenuNoResults');
 const groups=[...nav.querySelectorAll('.nav-group')],links=groups.flatMap(group=>[...group.querySelectorAll('.navlink')]);
 const initialOpen=new Map(groups.map(group=>[group,group.open]));let searching=false;
 const normalize=value=>String(value||'').normalize('NFKD').replace(/[\u0300-\u036f]/g,'').toLocaleLowerCase().trim();
 function filter(){
  const query=normalize(input.value);clear.hidden=!query;
  if(query&&!searching){searching=true;groups.forEach(group=>initialOpen.set(group,group.open))}
  links.forEach(link=>{link.hidden=!!query&&!normalize(link.textContent).includes(query)});
  groups.forEach(group=>{const matching=[...group.querySelectorAll('.navlink')].some(link=>!link.hidden);group.hidden=!!query&&!matching;if(query&&matching)group.open=true;else if(!query)group.open=initialOpen.get(group)??false});
  const count=links.filter(link=>!link.hidden).length;empty.hidden=!query||count>0;status.hidden=!query;status.textContent=query?`${count} menu ${count===1?'item':'items'} found`:'';
  if(!query&&searching)searching=false;
 }
 input.addEventListener('input',filter);
 clear?.addEventListener('click',()=>{input.value='';filter();input.focus()});
 input.addEventListener('keydown',event=>{if(event.key==='Escape'){input.value='';filter();input.blur()}else if(event.key==='Enter'){const first=links.find(link=>!link.hidden);if(first){event.preventDefault();window.location.assign(first.href)}}});
 document.addEventListener('keydown',event=>{if((event.ctrlKey||event.metaKey)&&event.key.toLowerCase()==='k'){event.preventDefault();input.focus();input.select()}});
 nav.addEventListener('click',event=>{if(window.innerWidth<720&&event.target.closest('.navlink'))document.querySelector('#sidebar')?.classList.remove('open')});
};
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init);else init();
})();
