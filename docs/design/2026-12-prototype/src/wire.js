/* ── side panel ⇄ full page: same element widens in place (no re-render), so it can animate ── */
function setFull(on){
 S.full=on;const p=document.querySelector('.panel');if(!p)return render();
 p.classList.remove('still');p.classList.toggle('full',on);
 const b=p.querySelector('[data-a=expand]');if(b){b.setAttribute('aria-pressed',on);const l=on?'Back to side panel':'Expand to full page';b.setAttribute('aria-label',l);b.title=l;b.innerHTML='<i data-lucide="'+(on?'minimize-2':'maximize-2')+'"></i>';if(window.lucide)lucide.createIcons({attrs:{class:'ac-ico'}})}
}
document.addEventListener('click',e=>{const b=e.target.closest('[data-a=expand]');if(b){e.preventDefault();e.stopPropagation();setFull(!S.full)}},true);
/* reply box grows with its text (up to ~8 lines), then scrolls */
const fitTa=t=>{t.style.height='auto';t.style.height=Math.min(t.scrollHeight,200)+'px'};
document.addEventListener('input',e=>{if(e.target.id==='ibta'){fitTa(e.target);const s=document.querySelector('.cmp [data-a=send]');if(s)s.setAttribute('aria-disabled',e.target.value.trim()?'false':'true')}});
new MutationObserver(()=>{const t=document.getElementById('ibta');if(t&&!t.dataset.fit){t.dataset.fit=1;fitTa(t)}}).observe(document.documentElement,{childList:true,subtree:true});
/* Esc in the reply box steps out of it (draft kept); the next Esc goes back to details, then closes */
document.addEventListener('keydown',e=>{if(e.key==='Escape'&&e.target.id==='ibta'&&!Dd.isOpen){e.preventDefault();e.stopImmediatePropagation();if(S.tpl){S.tpl=false;render();return}e.target.blur()}},true);
/* ── dropdown wiring: filter chips, sort, row actions, centre switcher ── */
const kindName=id=>(VIEWS.find(v=>v[0]===id)||[,id])[1];
const staffName=id=>id==='none'?'Unassigned':(STAFF.find(s=>s[0]===id)||[,id])[1];
const PROMISE=[['late','Past their promise','Replies we are already late on'],['soon','Due soon','In the last third of the promise'],['ok','On time','Plenty of time left']];
function chips(){
 const c=(key,label,vals,name)=>{const has=vals.length;return '<span class="fchip'+(has?' set':'')+'"><button class="u-chip sm" data-ddo="f-'+key+'" aria-haspopup="listbox" aria-expanded="false">'+(has?'<span class="fk">'+label+'</span>'+esc(name(vals[0]))+(vals.length>1?' <span class="fm">+'+(vals.length-1)+'</span>':''):ic('plus')+label)+(has?'':'')+'</button>'+(has?'<button class="fx-x" data-fclear="'+key+'" aria-label="Clear '+label+'">'+ic('x')+'</button>':'')+'</span>'};
 const any=F.kinds.length||F.family||F.assignee.length||F.promise;
 return c('kind','Kind',F.kinds,kindName)+c('family','Family',F.family?[F.family]:[],x=>x)+c('assignee','Assigned to',F.assignee,staffName)+c('promise','Promise',F.promise?[F.promise]:[],x=>PROMISE.find(p=>p[0]===x)[1])+(any?'<button class="lk sm" data-fclear="all">Clear filters</button>':'');
}
const MENUS={
 'f-kind':()=>({title:'Filter by kind',multi:true,selected:F.kinds,items:VIEWS.filter(v=>v[0]!=='all').map(v=>({id:v[0],label:v[1],icon:v[2],count:items.filter(i=>i.cat===v[0]).length})),onPick:ids=>{F.kinds=ids;render()}}),
 'f-family':()=>{const fams=[...new Set(items.map(i=>famOf(i.who)))].sort();return {title:'Filter by family',placeholder:'Find a family',filter:true,recentKey:'family',selected:F.family?[F.family]:[],
   items:fams.map(f=>{const n=items.filter(i=>famOf(i.who)===f);return {id:f,label:f+' family',av:f.slice(0,2).toUpperCase(),desc:[...new Set(n.map(i=>i.who))].slice(0,2).join(', '),count:n.length}}),onPick:id=>{F.family=F.family===id?null:id;render()}}},
 'f-assignee':()=>({title:'Assigned to',multi:true,filter:true,placeholder:'Find a person',selected:F.assignee,groups:[{items:[{id:'none',label:'Unassigned',icon:'circle-dashed',count:items.filter(i=>!i.assignee).length}]},{label:'Staff',items:STAFF.map(s=>({id:s[0],label:s[1],desc:s[2],av:ini(s[1]),count:items.filter(i=>i.assignee===s[0]).length}))}],onPick:ids=>{F.assignee=ids;render()}}),
 'f-promise':()=>({title:'Reply promise',selected:F.promise?[F.promise]:[],items:PROMISE.map(p=>({id:p[0],label:p[1],desc:p[2],count:items.filter(i=>p[0]==='late'?slaOf(i)==='bad':p[0]==='soon'?slaOf(i)==='warn':!slaOf(i)).length})),onPick:id=>{F.promise=F.promise===id?null:id;render()}}),
 sort:()=>({title:'Order',selected:[S.sort],items:[{id:'triage',label:'Needs you first',desc:'Urgent, then late, then oldest'},{id:'oldest',label:'Oldest first'},{id:'newest',label:'Newest first'}],onPick:id=>{S.sort=id;render()}}),
 centre:()=>({title:'Switch centre',width:260,selected:[S.centre||'lagos'],items:CENTRES.map(c=>({id:c[0],label:c[1],desc:c[2],icon:'map-pin'})),onCreate:t=>toast('A new centre needs the owner: “'+t+'” saved as a draft'),placeholder:'Find or add a centre',onPick:id=>{S.centre=id;render();toast('Now viewing '+CENTRES.find(c=>c[0]===id)[1])}}),
 row:b=>{const i=items.find(x=>x.id===b.dataset.id);if(!i)return null;
  const st=statusOf(i),safe=i.cat==='concerns';
  const at=(d,h)=>{const t=new Date(NOW);t.setDate(t.getDate()+d);t.setHours(h,0,0,0);return t};
  const fmt=t=>t.toLocaleDateString('en-GB',{weekday:'short',day:'numeric',month:'short'})+' · '+t.toLocaleTimeString('en-GB',{hour:'2-digit',minute:'2-digit'});
  const mon=(8-NOW.getDay())%7||7;
  const decide=i.actions.map((a,k)=>({id:'act'+k,label:a.l,kbd:String(k+1),icon:/call|phone/i.test(a.l)?'phone':/pass|assign|hand/i.test(a.l)?'user-round-plus':/case|safeguard/i.test(a.l)?'shield-plus':/decline|refund|reject/i.test(a.l)?'circle-x':/photo/i.test(a.l)?'image':/move|class/i.test(a.l)?'arrow-left-right':'circle-check',desc:a.note?'Asks for a note first':a.second?'Needs a second admin':''})).slice(0,4);
  return {align:'end',width:300,filter:false,title:'',
   head:'<span class="sd '+st[0]+'"><i></i>'+st[1]+'</span><b>'+esc(i.title)+'</b><small>'+esc(i.who)+' · waiting '+ago(i.at)+'</small>',
   groups:[
    {label:'Decide',items:decide},
    {label:'Respond',items:[{id:'open',label:'Open',icon:'panel-right',kbd:'O'},...(i.reply?[{id:'reply',label:'Reply to '+i.reply.first,icon:'reply',kbd:'R'}]:[])]},
    {label:'Organise',items:[
     {id:'assign',label:'Assign',icon:'user-round-plus',hint:i.assignee?staffName(i.assignee).split(' ')[0]:'Nobody',sub:{title:'Assign to',filter:true,placeholder:'Find a person',selected:[i.assignee||'none'],items:[{id:'none',label:'Unassigned',icon:'circle-dashed'}].concat(STAFF.map(s=>({id:s[0],label:s[1],desc:s[2],av:ini(s[1]),hint:String(items.filter(x=>x.assignee===s[0]).length)+' open'}))),onPick:id=>{i.assignee=id==='none'?null:id;render();toast(id==='none'?'Unassigned':'Assigned to '+staffName(id))}}},
     ...(safe?[]:[{id:'snooze',label:'Snooze',icon:'alarm-clock',sub:{title:'Snooze until',items:[{id:'3h',label:'Later today',hint:'20:00',when:at(0,20)},{id:'tom',label:'Tomorrow',hint:fmt(at(1,9)),when:at(1,9)},{id:'mon',label:'Next Monday',hint:fmt(at(mon,9)),when:at(mon,9)}],onPick:(id,x)=>{const k=items.indexOf(i),snap=i;items.splice(k,1);if(S.sel===i.id)S.sel=null;render();toast('Snoozed until '+(x.hint||x.label),()=>{items.splice(k,0,snap);render()})}}}]),
     {id:'copy',label:'Copy link',icon:'link',kbd:'C'}]},
    {items:safe?[{id:'locked',label:'Can’t be closed without a record',icon:'shield-alert',disabled:true,desc:'Safeguarding concerns stay open until a case is logged'}]
              :[{id:'close',label:'Close without replying',icon:'archive-x',danger:true,confirm:true,confirmLabel:'Close without replying?',confirmDesc:'Press again. You can undo for a few seconds.'}]}],
   onPick:id=>{if(id==='open')openItem(i.id);else if(id==='reply'){openItem(i.id);S.focusTa=true;render()}else if(id==='copy')toast('Link copied');
    else if(id.startsWith('act')){openItem(i.id);choose(+id.slice(3))}
    else if(id==='close'){const k=items.indexOf(i),snap=i;items.splice(k,1);if(S.sel===i.id)S.sel=null;render();toast('Closed without a reply',()=>{items.splice(k,0,snap);render()})}}}},
};
document.addEventListener('click',e=>{
 const b=e.target.closest('[data-ddo]');
 if(b){e.preventDefault();e.stopPropagation();const cfg=MENUS[b.dataset.ddo]&&MENUS[b.dataset.ddo](b);if(cfg)Dd.open(b,cfg);return}
 const x=e.target.closest('[data-fclear]');
 if(x){e.preventDefault();e.stopPropagation();const k=x.dataset.fclear;if(k==='all'||k==='kind')F.kinds=[];if(k==='all'||k==='family')F.family=null;if(k==='all'||k==='assignee')F.assignee=[];if(k==='all'||k==='promise')F.promise=null;render()}
},true);
