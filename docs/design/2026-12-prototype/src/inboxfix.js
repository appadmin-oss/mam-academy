/* ── Inbox joined to the records, the way admissions was: every item points at real people, invoices and classes;
   its facts are read from those records each time the Inbox draws; a decision changes the record (with undo);
   declines carry a drafted, editable message (empty it to change the status only); money a person raises goes
   to a second admin as its own item; and each item opens the records it's about. ── */
const stuBy=n=>STU.find(s=>s.name===n);
const invBy=id=>D.inv.find(v=>v.id===id);
const flag=(s,tone,t)=>{if(s){s.flags=(s.flags||[]).filter(f=>f[1]!==t);s.flags.unshift([tone,t])}};
const unflag=(s,t)=>{if(s&&s.flags)s.flags=s.flags.filter(f=>f[1]!==t)};
const owedOf=fid=>D.inv.filter(v=>v.fam===fid&&(v.status==='overdue'||v.status==='due')).reduce((n,v)=>n+v.amount,0);
const syncOwed=fid=>{const f=famById(fid);if(f){f.owed=owedOf(fid);STU.filter(s=>s.fam===fid).forEach((s,j)=>s.owed=j===0?f.owed:0)}};
if(!clsById('k11'))D.classes.push({id:'k11',name:'Piano 1 · Wednesday',teacher:'Mrs Adaeze Nnaji',day:'Wed',hour:16,room:'Room 2',n:5,cap:8,att:92,mode:'onsite'});
const lateBy=v=>Math.max(0,Math.round((NOW-v.due)/864e5));
const memPanelIB=COLL.members.panel;COLL.members.panel=r=>{const p=memPanelIB(r);p.notes=(r.flags||[]).concat(p.notes||[]);return p};
const CHIDI=stuBy('Chidi Okonkwo'),ZAINAB=stuBy('Zainab Hassan'),NGOZI=stuBy('Ngozi Eze'),FEMI=stuBy('Femi Bakare');
flag(ZAINAB,'wait','New ID-card photo waiting for approval');
const quiet=' Empty it to change the status without writing.';

/* each item: who and what it's about (links), facts read live, and what its decisions do to the records */
const LIVE={
 c1:{links:()=>[['student',CHIDI.id,'Chidi’s record'],['family','f3','Okonkwo family']],
  facts:()=>{const c=CHIDI.classes.map(clsById);return [['Child','Chidi Okonkwo · '+c.map(x=>x.name).join(', ')],['Last class',c[0].name+' · '+c[0].day+' '+String(c[0].hour).padStart(2,'0')+':00'],['Guardian','Grace Okonkwo · 0805 ••• 233'],['Attendance',CHIDI.att+'% · lowest in the class']]},
  apply:{'Open a safeguarding case':()=>{const t='Safeguarding case SG-09 open · Ngozi Obi';flag(CHIDI,'bad',t);return ()=>unflag(CHIDI,t)},'Call the family':()=>{const t='Call to Grace Okonkwo logged '+D.fd(NOW);flag(CHIDI,'',t);return ()=>unflag(CHIDI,t)}}},
 m1:{links:()=>[['family','f1','Hassan family'],['invoice','INV-2043','INV-2043'],['invoice','INV-2080','INV-2080 (spring draft)']],
  facts:()=>{const a=invBy('INV-2043'),b=invBy('INV-2080');return [['Account','Hassan family · Zainab'],['Charge 1',a.id+' · '+naira(a.amount)+' · '+(a.status==='paid'?'paid':lateBy(a)+' d late')],['Charge 2',b.id+' · '+naira(b.amount)+' · TONI Term, draft, not due'],['What happened','The statement shows next term’s draft beside the unpaid autumn invoice: one charge, not two']]},
  extra:[{l:'Explain the second charge',note:{l:'Reply to Ibrahim',req:false,help:'Emailed and kept on the family record.'+quiet,dflt:'Hello Ibrahim,\n\nThank you for checking. You haven’t been charged twice: the second line (INV-2080) is next term’s invoice, still a draft and not due until 9 January. The November invoice, INV-2043 for ₦92,500, is still unpaid.\n\nYour bursary request is with us too; we’ll answer both together this week.\n\n'+ME.first},done:'Explained to Ibrahim Hassan'}]},
 q2:{links:()=>[['family','f1','Hassan family'],['student',ZAINAB.id,'Zainab’s record'],['page','bursaries','Bursaries']],
  facts:()=>{const a=invBy('INV-2043');return [['Child','Zainab Hassan · Piano 3'],['Asked for','50% for 2 terms'],['Owed now',naira(owedOf('f1'))+' · '+a.id],['Would save',naira(Math.round(a.amount/2))+' a term'],['Evidence','Letter from employer'],['History','No earlier bursary']]},
  apply:{'Approve 50%':i=>raise('f1',50,i),'Approve 25%':i=>raise('f1',25,i)},
  decline:'Hello Ibrahim,\n\nThank you for telling us about your family’s situation. We’re not able to offer a bursary this term, but we can split the ₦92,500 into three monthly payments so Zainab can carry on. Reply and we’ll set it up.\n\n'+ME.first},
 p1:{links:()=>[['family','f5','Bakare family'],['invoice','INV-2060','INV-2060']],
  facts:()=>{const v=invBy('INV-2060');return [['Amount',naira(46000)],['From','GTBank · K. Bakare'],['Reference','BAKARE FEMI T2'],['Best match',v.id+' · '+naira(v.amount)+' · exact · '+lateBy(v)+' d late']]},
  note:()=>'₦46,000 is exactly what the Bakare family owe on INV-2060, and the reference names Femi.',
  apply:{'Apply to INV-2060':()=>payInv('INV-2060')},
  refund:'Refunded to K. Bakare: the money didn’t match an open invoice.'},
 p2:{links:()=>[['family','f8','Uba family'],['invoice','INV-2071','INV-2071']],
  facts:()=>{const v=invBy('INV-2071');return [['Transfer','TR-313 · '+naira(23000)],['Applied to',v.id+' · Uba family · '+naira(v.amount)],['Applied by','Kemi Okoro · 2 d ago'],['Sender','A. Uba · matches the family'],['Reference','BAKARE (reused from an old transfer)']]},
  note:()=>'The reference on this transfer is the Bakare family’s, reused by the sender. The sender’s name matches the Uba family, so Kemi’s match looks right.',
  apply:{Confirm:()=>payInv('INV-2071')}},
 r1:{links:()=>[['student',NGOZI.id,'Ngozi’s record'],['class','k1','Piano 1 (Sat)'],['class','k11','Piano 1 (Wed)']],
  facts:()=>{const a=clsById('k1'),b=clsById('k11');return [['Student','Ngozi Eze · Piano Grade 1'],['From',a.name+' · Sat 09:00 · '+a.n+' of '+a.cap],['To',b.name+' · Wed 16:00 · '+b.n+' of '+b.cap],['Fees','Same price · no change'],['Teacher','Mrs Adaeze Nnaji for both']]},
  apply:{'Move from 23 Jan':()=>{const a=clsById('k1'),b=clsById('k11'),was=NGOZI.classes.slice();NGOZI.classes=NGOZI.classes.map(c=>c==='k1'?'k11':c);a.n--;b.n++;return ()=>{NGOZI.classes=was;a.n++;b.n--}}},
  decline:'Hello Chioma,\n\nThe Wednesday 16:00 group can’t take another student from January. Ngozi can stay on Saturdays, or join the waiting list for Wednesday and we’ll move her the moment a place opens.\n\n'+ME.first},
 h1:{links:()=>[['student',ZAINAB.id,'Zainab’s record']],
  facts:()=>[['For','Student ID card · '+ZAINAB.no],['Checks','Face centred · plain background'],['Uploaded by','Ibrahim Hassan · family portal']],
  apply:{'Approve photo':()=>{const t='New ID-card photo waiting for approval';unflag(ZAINAB,t);const p=ZAINAB.photoOk;ZAINAB.photoOk=true;return ()=>{ZAINAB.photoOk=p;flag(ZAINAB,'wait',t)}}}},
 m2:{links:()=>[['staff','t2','Mr Tunde Bello'],['page','recitals','Recitals']],
  facts:()=>[['From','Instructor · Violin'],['Students affected','6 of 11 in Violin 2'],['Recital','Sat 13 Dec · Hall'],['Hall on the 20th','Free']]},
 m3:{links:()=>[['family','f2','Adebayo family']],facts:()=>[['Known to us','Parent of Tolu (Guitar 2) and Kemi (Voice ensemble)']]}
};
/* the data was out of step with the records; put it right once */
Object.assign(items.find(i=>i.id==='c1')||{},{title:'My son said an older student hurt him after class',body:'Good afternoon. Chidi came home on Saturday and said an older boy in Violin 2 pushed him against the wall and took his phone. He is scared to come back. Please what can be done?',reply:{to:'Grace Okonkwo',first:'Grace',child:'Chidi',purpose:'safe'}});
Object.assign(items.find(i=>i.id==='p1')||{},{who:'Bakare family',title:'₦46,000 transfer · GTBank · “BAKARE FEMI T2”',body:'Bank transfer received to MAM Access 0123. Reference matches the Bakare family.',actions:[{l:'Apply to INV-2060',tone:'primary',done:'Applied to INV-2060; receipt sent to Kunle Bakare'},{l:'Choose another invoice',pick:true},{l:'Refund to sender',note:{l:'Note for the ledger',req:true,help:'Kept on the ledger. The sender isn’t emailed.'}}]});
Object.assign(items.find(i=>i.id==='p2')||{},{title:'Confirm ₦23,000 from A. Uba, applied by Kemi',body:'Kemi matched TR-313 to INV-2071. Money needs a second admin before it counts.',actions:[{l:'Confirm',tone:'primary',done:'Confirmed; INV-2071 paid; receipt sent to Ada Uba'},{l:'Send back to Kemi',note:{l:'What to check',req:true,help:'Kemi reads this.'}}]});
Object.assign(items.find(i=>i.id==='r1')||{},{title:'Move Ngozi from Saturday to Wednesday piano',body:'Ngozi has extra lessons on Saturdays from January. Can she move to the Wednesday 16:00 piano group?',reply:{to:'Chioma Eze',first:'Chioma',child:'Ngozi',purpose:'times'}});
Object.assign(items.find(i=>i.id==='m2')||{},{who:'Mr Tunde Bello',body:'The December recital is on the same day as the Lagos Schools Festival. Six of my Violin 2 students are in both. Can we move the recital to the 20th?',thread:[{who:'Tunde Bello',at:items.find(i=>i.id==='m2')?.at,body:'The December recital is on the same day as the Lagos Schools Festival. Six of my Violin 2 students are in both. Can we move the recital to the 20th?'}],reply:{to:'Tunde Bello',first:'Tunde',child:'',purpose:'times'}});
(function(){const m=items.find(i=>i.id==='m1');if(m)m.actions=LIVE.m1.extra.concat(m.actions)})();
/* declines get drafts and may be empty */
items.forEach(i=>{const L=LIVE[i.id];if(!L)return;i.actions.forEach(a=>{if(a.note&&/^Decline/.test(a.l)&&L.decline){a.note=Object.assign({},a.note,{req:false,dflt:L.decline,help:'Emailed to the family and kept on the record.'+quiet})}})});

function payInv(id){const v=invBy(id),was=v.status;v.status='paid';syncOwed(v.fam);return ()=>{v.status=was;syncOwed(v.fam)}}
/* money you raise needs a second admin: it becomes its own item */
function raise(fid,pct,from){const f=famById(fid),v=invBy('INV-2043'),id='p3-'+fid;if(items.some(x=>x.id===id))return ()=>{};
 const it={id,cat:'approvals',kind:'Second check',icon:'badge-check',who:ME.name,at:new Date(NOW),unread:true,assignee:'tunde',
  title:'Confirm a '+pct+'% bursary for the '+f.name+', raised by you',body:'Approving a bursary changes what the family owes. A second admin confirms before it counts.',
  note:'In the live console this item goes to another admin; you can’t confirm money you raised.',
  facts:[['Family',f.name+' · Zainab'],['Bursary',pct+'% for 2 terms'],['Invoice',v.id+' · '+naira(v.amount)+' → '+naira(Math.round(v.amount*(100-pct)/100))],['Raised by',ME.name+' · just now']],
  actions:[{l:'Confirm (as a second admin)',tone:'primary',done:'Bursary confirmed; '+v.id+' reduced; the Hassan family told'},{l:'Send back',note:{l:'What to change',req:true,help:'Goes back to whoever raised it.'}}]};
 LIVE[id]={links:()=>[['family',fid,f.name],['invoice',v.id,v.id]],facts:()=>it.facts,apply:{'Confirm (as a second admin)':()=>{const amt=v.amount;v.amount=Math.round(amt*(100-pct)/100);BURS_EXTRA.push({id:'b-'+fid,name:f.name,who:f.guardian,fam:fid,pct,band:pct>=50?'B':'C',why:'Job loss in October.',status:'awarded',award:pct,raised:new Date(NOW)});syncOwed(fid);return ()=>{v.amount=amt;BURS_EXTRA.splice(BURS_EXTRA.findIndex(b=>b.id==='b-'+fid),1);syncOwed(fid)}}}};
 items.push(it);return ()=>{const k=items.findIndex(x=>x.id===id);if(k>-1)items.splice(k,1)}}

/* draw: facts and notes from the records; items whose cause is gone leave by themselves */
function syncInbox(){items.forEach(i=>{const L=LIVE[i.id];if(!L)return;if(L.facts)i.facts=L.facts();if(L.note)i.note=L.note()});
 for(let k=items.length-1;k>=0;k--){const i=items[k];if(i.id==='p1'&&invBy('INV-2060').status==='paid')items.splice(k,1)}}
const inboxF=inbox;inbox=function(){syncInbox();inboxF();const i=items.find(x=>x.id===S.sel),L=i&&LIVE[i.id];if(!L||!L.links)return;
 const q=document.querySelector('.panel .pn-q')||document.querySelector('.panel .pn-pills');if(!q||document.querySelector('.ib-links'))return;
 const ICO={student:'user-round',family:'users',invoice:'receipt',class:'music',staff:'id-card',page:'arrow-up-right'};
 q.insertAdjacentHTML('afterend','<div class="ib-links" aria-label="About">'+L.links().map(l=>'<button class="ib-l" data-golink="'+l[0]+'|'+l[1]+'">'+ic(ICO[l[0]])+'<span>'+esc(l[2])+'</span></button>').join('')+'</div>');
 if(window.lucide)lucide.createIcons({attrs:{class:'ac-ico'}})};
const overviewF=overview;overview=function(){syncInbox();overviewF()};
document.addEventListener('click',e=>{const b=e.target.closest('[data-golink]');if(!b)return;e.preventDefault();e.stopPropagation();const [k,id]=b.dataset.golink.split('|');S.sel=null;
 if(k==='student')location.hash='members/'+id;else if(k==='family'){cs('families').sel=id;location.hash='families'}else if(k==='invoice'){cs('invoices').sel=id;location.hash='invoices'}else if(k==='class'){cs('classes').sel=id;location.hash='classes'}else if(k==='staff'){cs('staff').sel=id;location.hash='staff'}else location.hash=id},true);

/* decisions change the records, with one undo for both */
const resolveF=resolve;resolve=function(i,a,why){const L=LIVE[i.id],orig=i.actions.find(x=>x.l===a.l)||a;if(!L&&!a._inv)return resolveF(i,a,why);
 if(orig.pick){const open=D.inv.filter(v=>v.status!=='paid'&&v.status!=='draft');return Modal.open({title:'Apply ₦46,000 to…',sub:'Open invoices, closest amount first',fields:[{id:'inv',l:'Invoice',type:'select',req:1,opts:open.sort((x,y)=>Math.abs(x.amount-46000)-Math.abs(y.amount-46000)).map(v=>[v.id,v.id+' · '+famById(v.fam).name+' · '+naira(v.amount)])}],submit:'Apply',onSave:x=>{resolve(i,{l:'Apply to '+x.inv,done:'Applied to '+x.inv+'; receipt sent',_inv:x.inv})}})}
 let undoRec=null;if(a._inv)undoRec=payInv(a._inv);else if(L&&L.apply&&L.apply[orig.l])undoRec=L.apply[orig.l](i);
 const noted=orig.note&&S.mode!=null;let done=a.done;if(noted&&!S.text.trim())done=orig.l+' · status changed, no message sent';else if(noted&&orig.note&&!orig.note.req)done=orig.l+' · '+(i.reply?i.reply.to:i.who)+' told by email';
 if(a.keep||orig.keep)return resolveF(i,Object.assign({},a,{done}),why);
 const idx=items.indexOf(i),snapshot=i;items.splice(idx,1);S.handled++;S.picked.delete(i.id);draftSet(i.id,'');S.mode=null;S.text='';
 const vis=visible();S.sel=(vis[Math.min(idx,vis.length-1)]||{}).id||null;if(S.sel)openItem(S.sel);else render();
 toast(done,()=>{if(undoRec)undoRec();items.splice(idx,0,snapshot);S.handled--;S.sel=snapshot.id;render()})};
