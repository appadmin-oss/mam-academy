/* ── Dialog: the edit pop-up (portal u-sheet style). Centred on desktop, a bottom sheet on phones.
   Focus moves into it and is trapped; Esc or the scrim cancels; ⌘↵ saves; focus returns to the opener.
   Fields: text, email, tel, date, select, textarea, toggle group (choices). Required fields and simple checks
   are validated inline on save; the first problem gets focus. Motion: 180ms ease-out from scale .96 (none for
   keyboard or reduced motion). ── */
const Modal=(()=>{let st=null;
 function field(f){const id='mf-'+f.id,v=f.v==null?'':f.v,req=f.req?' aria-required="true"':'',hint=f.help?'<small id="'+id+'-h" class="mf-help">'+esc(f.help)+'</small>':'';
  let input;
  if(f.type==='select')input='<select id="'+id+'" name="'+f.id+'"'+req+'>'+f.opts.map(o=>{const [val,lab]=Array.isArray(o)?o:[o,o];return '<option value="'+esc(val)+'"'+(String(val)===String(v)?' selected':'')+'>'+esc(lab)+'</option>'}).join('')+'</select>'+ic('chevron-down','mf-chev');
  else if(f.type==='textarea')input='<textarea id="'+id+'" name="'+f.id+'" rows="3"'+req+'>'+esc(v)+'</textarea>';
  else if(f.type==='choices')return '<fieldset class="mf mf-choices'+(f.consent?' consent':'')+'"><legend>'+esc(f.l)+'</legend>'+'<div class="mf-chs">'+f.opts.map(o=>'<label class="mf-ch"><span class="mf-cht"><b>'+esc(o[1])+'</b>'+(o[2]?'<small>'+esc(o[2])+'</small>':'')+'</span><span class="mf-st" aria-hidden="true"></span><input type="checkbox" role="switch" name="'+f.id+'" value="'+esc(o[0])+'"'+((v||[]).includes(o[0])?' checked':'')+'></label>').join('')+'</div>'+hint+'</fieldset>';
  else input='<input id="'+id+'" name="'+f.id+'" type="'+(f.type||'text')+'" value="'+esc(v)+'"'+req+(f.help?' aria-describedby="'+id+'-h"':'')+(f.ph?' placeholder="'+esc(f.ph)+'"':'')+'>';
  return '<div class="mf'+(f.half?' half':'')+'"><label for="'+id+'">'+esc(f.l)+(f.req?'':' <span class="mf-opt">optional</span>')+'</label><div class="mf-in">'+input+'</div>'+hint+'<small class="mf-err" id="'+id+'-e" hidden></small></div>'}
 function open(cfg,opener){close(true);
  const still=document.documentElement.dataset.input==='key'||matchMedia('(prefers-reduced-motion: reduce)').matches;
  const wrap=document.createElement('div');wrap.className='md-wrap'+(still?' still':'');
  wrap.innerHTML='<div class="md-scrim" data-md-cancel></div><div class="md" role="dialog" aria-modal="true" aria-labelledby="md-t"'+(cfg.sub?' aria-describedby="md-s"':'')+'>'+
   '<header class="md-h"><div><h2 id="md-t">'+esc(cfg.title)+'</h2>'+(cfg.sub?'<p id="md-s">'+esc(cfg.sub)+'</p>':'')+'</div><button class="ap-btn" data-md-cancel aria-label="Close">'+ic('x')+'</button></header>'+
   '<form class="md-b" novalidate>'+(cfg.intro?'<p class="md-intro">'+esc(cfg.intro)+'</p>':'')+(cfg.introHtml||'')+'<div class="md-grid">'+cfg.fields.map(field).join('')+'</div></form>'+
   '<footer class="md-f">'+(cfg.danger?'<button class="lk sm md-danger" data-md-danger>'+esc(cfg.danger)+'</button>':'')+'<span class="sp"></span><span class="md-k"><kbd>⌘</kbd><kbd>↵</kbd></span><button class="u-btn t sm" data-md-cancel>Cancel</button><button class="u-btn sm" data-md-save>'+esc(cfg.submit||'Save changes')+'</button></footer></div>';
  (document.querySelector('.cl')||document.body).appendChild(wrap);if(window.lucide)lucide.createIcons({attrs:{class:'ac-ico'}});
  st={wrap,cfg,opener:opener||document.activeElement};
  const first=wrap.querySelector('input:not([type=checkbox]),select,textarea');(first||wrap.querySelector('[data-md-save]')).focus();
  wrap.addEventListener('click',e=>{if(e.target.closest('[data-md-cancel]')){e.preventDefault();close()}else if(e.target.closest('[data-md-save]')){e.preventDefault();save()}else if(e.target.closest('[data-md-danger]')){e.preventDefault();const c=st.cfg;close();c.onDanger&&c.onDanger()}});
  wrap.querySelector('form').addEventListener('submit',e=>{e.preventDefault();save()});
  wrap.addEventListener('input',e=>{const m=e.target.closest('.mf');if(m&&m.classList.contains('bad')){m.classList.remove('bad');const er=m.querySelector('.mf-err');if(er)er.hidden=true;e.target.removeAttribute('aria-invalid')}});
 }
 function values(){const o={};st.cfg.fields.forEach(f=>{if(f.type==='choices')o[f.id]=[...st.wrap.querySelectorAll('input[name="'+f.id+'"]:checked')].map(x=>x.value);else o[f.id]=st.wrap.querySelector('[name="'+f.id+'"]').value.trim()});return o}
 function save(){const v=values();let firstBad=null;
  st.cfg.fields.forEach(f=>{const el=st.wrap.querySelector('[name="'+f.id+'"]');if(!el||f.type==='choices')return;let msg='';
   if(f.req&&!v[f.id])msg=f.l+' is needed.';else if(f.type==='email'&&v[f.id]&&!/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(v[f.id]))msg='That doesn’t look like an email address.';else if(f.type==='tel'&&v[f.id]&&v[f.id].replace(/\D/g,'').length<10)msg='A phone number needs at least 10 digits.';else if(f.check)msg=f.check(v[f.id],v)||'';
   const m=el.closest('.mf'),er=m.querySelector('.mf-err');m.classList.toggle('bad',!!msg);if(msg){er.textContent=msg;er.hidden=false;el.setAttribute('aria-invalid','true');el.setAttribute('aria-describedby',er.id);firstBad=firstBad||el}else{er.hidden=true;el.removeAttribute('aria-invalid')}});
  if(firstBad){firstBad.focus();return}
  const c=st.cfg,changed=c.fields.filter(f=>JSON.stringify(f.v==null?(f.type==='choices'?[]:''):f.v)!==JSON.stringify(v[f.id]));close();c.onSave&&c.onSave(v,changed)}
 function close(silent){if(!st)return;const {wrap,opener}=st;st=null;wrap.remove();if(!silent&&opener&&document.body.contains(opener))opener.focus({preventScroll:true})}
 window.addEventListener('keydown',e=>{if(!st)return;
  if(e.key==='Escape'){e.preventDefault();e.stopImmediatePropagation();close();return}
  if(e.key==='Enter'&&(e.metaKey||e.ctrlKey)){e.preventDefault();e.stopImmediatePropagation();save();return}
  if(e.key==='Tab'){const f=[...st.wrap.querySelectorAll('button,input,select,textarea,[href]')].filter(x=>!x.disabled&&x.offsetParent);const i=f.indexOf(document.activeElement);if(e.shiftKey&&i<=0){e.preventDefault();f[f.length-1].focus()}else if(!e.shiftKey&&i===f.length-1){e.preventDefault();f[0].focus()}}
  e.stopImmediatePropagation()},true);
 return {open,close,get isOpen(){return !!st}};})();

/* the student record's edit pop-ups */
const EDITS={
 Details:r=>{const f=famById(r.fam);return {title:'Edit '+r.first+'’s details',sub:r.no+' · changes are recorded in History',
  fields:[{id:'first',l:'First name',v:r.first,req:1,half:1},{id:'last',l:'Surname',v:r.name.split(' ').slice(1).join(' '),req:1,half:1},
   {id:'dob',l:'Date of birth',type:'date',v:r.dob,req:1,half:1,check:x=>new Date(x)>NOW?'A date of birth can’t be in the future.':''},{id:'centre',l:'Centre',type:'select',v:f.centre,opts:['Lagos main','Lekki studio','Abuja','Online'],req:1,half:1},
   {id:'prog',l:'Programme',type:'select',v:r.prog,opts:['Saturday academy','Exam preparation','Holiday school'],req:1,half:1},{id:'grade',l:'Level',type:'select',req:1,v:r.grade,opts:['Beginner','Grade 1','Grade 2','Grade 3','Grade 4','Grade 5','Grade 6'],half:1},
   {id:'school',l:'School',v:r.school},{id:'joined',l:'Joined',type:'date',v:r.joined,req:1,half:1,check:x=>new Date(x)>NOW?'A join date can’t be in the future.':'',help:'Correct it only if the record is wrong; fees from that date are not recalculated.'}],
  onSave:(v,ch)=>{if(!ch.length)return toast('Nothing changed');const was=JSON.parse(JSON.stringify(r));r.first=v.first;r.name=v.first+' '+v.last;r.dob=v.dob;r.prog=v.prog;r.grade=v.grade;r.school=v.school;r.joined=v.joined||r.joined;f.centre=v.centre;render();
   toast(pl(ch.length,'change')+' saved · '+ch.map(c=>c.l.toLowerCase()).join(', '),()=>{Object.assign(r,was);render()})}}},
 Teacher:r=>({title:'Change '+r.first+'’s teacher',sub:'The family is told by message',fields:[{id:'t',l:'Main teacher',type:'select',req:1,v:r.teacher,opts:D.staff.filter(s=>s.kind==='Teacher'&&s.vetted).map(s=>[s.name,s.name+' · '+s.role]),help:'Only vetted teachers are listed.'},{id:'why',l:'Reason for the change',type:'textarea',v:'',req:1,help:'Kept in History. The family doesn’t see it.'}],
  onSave:(v,ch)=>{if(v.t===r.teacher)return toast('Nothing changed');const was=r.teacher;r.teacher=v.t;render();toast('Teacher changed to '+v.t,()=>{r.teacher=was;render()})}}),
 'Publication consent':r=>{const f=famById(r.fam);return {title:'Record a consent decision',sub:'Given by '+f.guardian+' · consent is per guardian',
  fields:[{id:'c',l:'What the guardian agrees to',type:'choices',consent:1,v:Object.keys(r.consent).filter(k=>r.consent[k]),opts:[['photos','Photos in the academy','Class and group photos kept on our records'],['web','Named on the website and social media','First name and photo on our site, Instagram and Facebook'],['perform','Recorded at recitals','Video shared only with the families who were there']],help:'Anything switched off is recorded as declined.'},
   {id:'how',l:'How they told us',type:'select',v:'',opts:[['','Choose…'],'In writing','By email','In person','By phone'],req:1}],
  onSave:(v)=>{const was=Object.assign({},r.consent);['photos','web','perform'].forEach(k=>r.consent[k]=v.c.includes(k));render();toast('Consent recorded · '+v.how.toLowerCase(),()=>{r.consent=was;render()})}}},
};
document.addEventListener('click',e=>{const b=e.target.closest('[data-gact]');if(!b)return;e.preventDefault();e.stopPropagation();const page=curColl();if(page!=='members')return toast(b.textContent.trim());
 const r=STU.find(x=>x.id===cs(page).sel),mk=EDITS[b.dataset.gact];if(r&&mk)Modal.open(mk(r),b)},true);
