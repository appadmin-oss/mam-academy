/* ── Messages, one app for teachers, students and families (the office keeps its Inbox).
   Safeguarding is built in, not bolted on:
   · No private one-to-one with a child: a student's family is always copied in, and the student is told.
   · Staff messages to students and families are checked against the Code of conduct, the Instructors' handbook
     and the Safeguarding policy as they are typed. Anything against them is held for the office to approve, with
     the clause named. The sender can edit it out and send now instead.
   · Staff messages to students outside 07:00–21:00 wait until 07:00.
   · Students' messages are checked for contact details and moving off MAM.
   Built for scale: search, filters, pinned, grouped by day, and the list pages in 25s. ── */
const MS={sel:null,q:'',f:'all',draft:{},seen:{},more:25,tpl:false};
const MS_RULES=[
 [/(\+?234|\b0)[789][01]\d[\s-]?\d{3}[\s-]?\d{4}\b|\b\d{11}\b/,'A personal phone number','Instructors’ handbook 4.2 · Contact stays on MAM'],
 [/[\w.+-]+@[\w-]+\.[\w.]+/,'A personal email address','Instructors’ handbook 4.2 · Contact stays on MAM'],
 [/\b(whats\s?app|insta(gram)?|snap(chat)?|tik\s?tok|telegram|facebook|dm me|add me on|text me)\b/i,'Moving the conversation off MAM','Safeguarding policy 3.4 · Messages stay on MAM'],
 [/\b(our (little )?secret|don'?t tell|between (you and me|us)|keep (this|it) (quiet|to yourself))\b/i,'Asking a child to keep a secret','Safeguarding policy 3.1 · No secrets with children'],
 [/\b(love you|sweetheart|darling|babe|sexy|kiss(es)?|xoxo|my dear)\b/i,'Personal or affectionate language','Code of conduct 2.4 · Keep language professional'],
 [/\b(meet (me )?(after|outside|alone)|my (house|place)|pick you up|give you a lift|private lessons?)\b/i,'Meeting or teaching outside MAM','Instructors’ handbook 5.1 · Private lessons go through the office'],
 [/\b(pay me directly|transfer (it )?to me|my account|send (you )?money|a gift for you)\b/i,'Money or gifts','Instructors’ handbook 6.3 · Payments only through MAM'],
 [/\b(stupid|idiot|useless|dumb|shut up|lazy)\b/i,'Unkind words','Code of conduct 2.1 · Respect for every student']];
const MS_STU_RULES=MS_RULES.filter((r,i)=>[0,1,2,7].includes(i));
const MS_TPL={teach:['Great practice today. Keep going this week.','Missed you today. The recording and this week’s task are in your class.','Please bring your book on Saturday.','Thank you for letting me know. See you next week.'],parent:['Thank you, we’ll practise this week.','We can’t make Saturday. Can we book a make-up?','Could we have a quick call about progress?'],learn:['Thank you!','I can’t make Saturday.','I’m stuck on bar 12. Can you help?']};
const msMe=()=>{const k=portalOf();return k==='teach'?ME_T.name:k==='learn'?ME_S.name:k==='parent'?(PFAM&&PFAM.guardian)||'Folake Adebayo':'MAM office'};
const msStaff=n=>/^(Mr|Mrs|Ms|Dr) /.test(n)||n==='MAM office';
const msGuardian=n=>{const s=STU.find(x=>x.name===n);if(!s)return null;const f=famById(s.fam);return f&&f.guardian||null};
function msCheck(text,from,to){if(!text)return null;const staff=msStaff(from),rules=staff?MS_RULES:STU.some(s=>s.name===from)?MS_STU_RULES:[];for(const r of rules)if(r[0].test(text))return {why:r[1],clause:r[2],sg:/secret|affection|Meeting/.test(r[1])};return null}
const msHour=()=>NOW.getHours();
/* Quiet hours: nobody at MAM is messaged between 21:00 and 07:00 — not students, not instructors, not families.
   A message written then waits and sends at 07:00. Something urgent goes to the office by phone. */
const MS_QUIET=[21,7],msQuiet=(h=msHour())=>h>=MS_QUIET[0]||h<MS_QUIET[1];
/* seed: the people each portal actually knows */
const MTH=(()=>{const T=ME_T.name,S=ME_S.name,P='Folake Adebayo',O='MAM office',ojo='Mr Femi Ojo';
 const tStu=[...new Set(T_CLS.flatMap(c=>rosterOf(c).filter(r=>r.stu).map(r=>r.name+'|'+c.name)))];
 const at=(d,h,m)=>{const x=D.d(d);x.setHours(h,m||0,0,0);return x};
 const L=[
  {id:'th1',type:'student',members:[ojo,S],stu:S,cls:'Guitar 2',copied:[P],msgs:[[ojo,at(-1,16,10),'Great work today Tolu. Try the C major scale twice a day this week, slowly.'],[S,at(-1,18,2),'Ok sir! Can I send you a recording?'],[ojo,at(0,9,15),'Yes please. Hand it in on Classwork so it’s saved with your work.']]},
  {id:'th2',type:'family',members:[ojo,P],stu:S,cls:'Guitar 2',msgs:[[ojo,at(0,14,0),'Tolu did well today. Can he practise the C major scale twice a day this week?'],[P,at(0,15,20),'Thank you, he’ll practise twice a day.']]},
  {id:'th3',type:'office',members:[O,P],stu:'Kemi Adebayo',msgs:[[P,at(-1,11,0),'When do ABRSM exam entries close for TONI?'],[O,at(0,10,5),'Hello Folake, entries close on Saturday 16 January. I’ll send the form next week. Sola']]},
  {id:'th4',type:'office',members:[O,S],msgs:[[O,at(-4,12,0),'Hi Tolu, your new student card is ready at the front desk.']]},
  {id:'th5',type:'office',members:[O,T],pinned:true,msgs:[[O,at(-2,9,0),'Recital pieces are due by 15 February. Please propose students in Recitals.'],[T,at(-2,9,40),'Will do.']]},
  {id:'th6',type:'group',members:[T],title:T_CLS[0].name+' families',cls:T_CLS[0].name,group:true,msgs:[[T,at(-3,17,0),'Reminder: bring your theory book on Saturday. Thank you!']]}];
 tStu.slice(0,2).forEach((x,i)=>{const [n,c]=x.split('|'),g=msGuardian(n);L.push({id:'ts'+i,type:'student',members:[T,n],stu:n,cls:c,copied:g?[g]:[],msgs:i===0?[[n,at(0,16,40),'Mrs Nnaji, is it ok if I play the Minuet at the showcase?'],[T,at(0,16,55),'Yes! Let’s run it on Saturday.'],[n,at(0,16,58),'Thank you!!']]:[[T,at(-2,15,0),'Lovely recording. The left hand is much steadier.'],[n,at(-2,19,30),'Thanks ma 😊']]})});
 tStu.forEach((x,i)=>{const [n,c]=x.split('|'),g=msGuardian(n);if(!g)return;const d=-(i%9)-(i>8?4:0);L.push({id:'tf'+i,type:'family',members:[T,g],stu:n,cls:c,msgs:[[g,at(d,10+(i%6),5),['Thank you for the update on '+n.split(' ')[0]+'.','Will '+n.split(' ')[0]+' need a new book for next term?','We were travelling; can '+n.split(' ')[0]+' catch up with the recording?','Is there class on the Saturday after the showcase?'][i%4]]].concat(i%3?[[T,at(d,(13+(i%6)),10),['You’re welcome.','Yes, Grade 2. The office has copies.','Yes, it’s in the class Stream.','No, the academy is closed until 18 January.'][i%4]]]:[])})});
 /* one held message waiting for the office */
 L.push({id:'th9',type:'student',members:[ojo,'Musa Bello'],stu:'Musa Bello',cls:'Guitar 1',copied:['Mrs Bello'],msgs:[[ojo,at(0,13,0),'Send me a voice note on WhatsApp 0803 555 0199 and I’ll check it tonight.',{st:'held',why:'A personal phone number',clause:'Instructors’ handbook 4.2 · Contact stays on MAM'}]]});
 return L.map(t=>Object.assign(t,{msgs:t.msgs.map((m,j)=>Object.assign({id:t.id+'.'+j,by:m[0],at:m[1],t:m[2],st:'sent'},m[3]||{}))}))})();
/* the office sees held messages in Inbox · Second checks */
function msHeldItems(){return MTH.flatMap(t=>t.msgs.filter(m=>m.st==='held').map(m=>({t,m})))}
function msSyncInbox(){if(typeof items==='undefined')return;for(let i=items.length-1;i>=0;i--)if(items[i].msgHeld)items.splice(i,1);
 msHeldItems().forEach(({t,m})=>{const to=t.members.filter(x=>x!==m.by).join(', ');const it={assignee:'ngozi',id:'mh-'+m.id,msgHeld:m.id,cat:'approvals',kind:'Held message',icon:'shield-alert',who:m.by,at:m.at,unread:true,urgent:!!m.sg,
  title:'Held: '+m.why.toLowerCase()+' in a message to '+to,body:m.t,note:m.clause+'. Nobody else has seen it. Approve to send it as written, or return it to '+m.by.split(' ').slice(-1)[0]+' with a note.',
  facts:[['From',m.by],['To',to+(t.copied&&t.copied.length?' (family copied: '+t.copied.join(', ')+')':'')],['Why',m.why],['Policy',m.clause]],
  actions:[{l:'Return with a note',tone:'primary',note:{l:'Note to '+m.by.split(' ')[0],req:true,dflt:'Please keep contact on MAM. Students can hand in recordings on Classwork.'},done:'Returned to '+m.by},{l:'Approve and send',done:'Sent as written'},{l:'Open a safeguarding case',done:'Case opened; the safeguarding lead is told'}],
};items.unshift(it);LIVE[it.id]={apply:{'Return with a note':()=>{m.st='returned';return ()=>{m.st='held'}},'Approve and send':()=>{m.st='sent';return ()=>{m.st='held'}},'Open a safeguarding case':()=>{m.st='blocked';return ()=>{m.st='held'}}}}})}
msSyncInbox();
/* what a viewer sees */
function msMine(){const me=msMe(),k=portalOf();return MTH.filter(t=>t.members.includes(me)||(k==='parent'&&(t.copied||[]).includes(me)))}
const msVis=(t,m)=>{const me=msMe();return m.by===me||m.st==='sent'||m.st==='seen'};
function msTitle(t){const me=msMe();if(t.title)return t.title;if((t.copied||[]).includes(me))return t.members.join(' and ');return t.members.filter(x=>x!==me).join(', ')||me}
const msLast=t=>{const v=t.msgs.filter(m=>msVis(t,m));return v[v.length-1]};
const msUnread=t=>{const me=msMe(),s=MS.seen[t.id]||0;return t.msgs.filter((m,i)=>i>=s&&m.by!==me&&msVis(t,m)).length};
const msTime=d=>{const days=Math.floor((new Date(NOW).setHours(0,0,0,0)-new Date(d).setHours(0,0,0,0))/864e5);return days===0?String(d.getHours()).padStart(2,'0')+':'+String(d.getMinutes()).padStart(2,'0'):days===1?'Yesterday':days<7?DAYS[(d.getDay()+6)%7]:d.getDate()+' '+d.toLocaleDateString('en-GB',{month:'short'})};
/* seed seen: older threads read */
MTH.forEach(t=>{const last=t.msgs[t.msgs.length-1];if(last&&last.at<D.d(-1))MS.seen[t.id]=t.msgs.length});
function msList(){const me=msMe(),k=portalOf(),q=MS.q.trim().toLowerCase();let L=msMine();
 const f=MS.f;if(f==='unread')L=L.filter(t=>msUnread(t));if(f==='reply')L=L.filter(t=>{const l=msLast(t);return l&&l.by!==me&&t.type!=='group'});if(f==='students')L=L.filter(t=>t.type==='student');if(f==='families')L=L.filter(t=>t.type==='family');if(f==='office')L=L.filter(t=>t.type==='office');if(f==='groups')L=L.filter(t=>t.type==='group');if(f==='held')L=L.filter(t=>t.msgs.some(m=>m.by===me&&(m.st==='held'||m.st==='returned')));
 if(q)L=L.filter(t=>(msTitle(t)+' '+(t.stu||'')+' '+(t.cls||'')+' '+t.msgs.map(m=>m.t).join(' ')).toLowerCase().includes(q));
 return L.sort((a,b)=>(b.pinned?1:0)-(a.pinned?1:0)||((msLast(b)||{}).at-(msLast(a)||{}).at))}
function msRow(t){const l=msLast(t),me=msMe(),u=msUnread(t),held=t.msgs.some(m=>m.by===me&&m.st==='held'),ret=t.msgs.some(m=>m.by===me&&m.st==='returned');
 const lw=msLast(t),waitD=lw&&lw.by!==me&&t.type!=='group'?Math.floor((NOW-lw.at)/864e5):-1;
 const sub=t.type==='student'?(t.copied&&t.copied.length?'Student · family copied':'Student'):t.type==='family'?esc((t.stu||'').split(' ')[0])+'’s family':t.type==='group'?'Class families':'Office';
 return '<button class="ms-r'+(MS.sel===t.id?' on':'')+(u?' un':'')+'" data-msopen="'+t.id+'">'+(t.type==='group'?'<span class="u-av ms-g">'+ic('users')+'</span>':t.type==='office'?'<span class="u-av ms-o">'+ic('building-2')+'</span>':avS(msTitle(t).split(' and ')[0].split(',')[0]))+
  '<span class="ms-rb"><span class="ms-rt"><b>'+esc(msTitle(t))+'</b><time>'+(l?msTime(l.at):'')+'</time></span><small class="ms-rs">'+sub+(t.cls?' · '+esc(t.cls):'')+'</small>'+
  '<span class="ms-rl">'+(held?'<em class="w">'+ic('shield-alert')+'Held for review</em>':ret?'<em class="w">'+ic('corner-up-left')+'Returned to you</em>':l?(l.by===me?'You: ':'')+esc(l.t):'')+'</span></span>'+(t.pinned?'<span class="ms-pin">'+ic('pin')+'</span>':'')+(u?'<i class="ms-u">'+u+'</i>':waitD>=1?'<i class="ms-wt" title="Waiting for your reply">'+waitD+'d</i>':'')+'</button>'}
function msConv(t){const me=msMe(),k=portalOf(),staff=msStaff(me),readOnly=(t.copied||[]).includes(me)&&!t.members.includes(me);MS.seen[t.id]=t.msgs.length;
 let lastDay='';const bubbles=t.msgs.filter(m=>msVis(t,m)||m.by===me).map(m=>{const day=m.at.toDateString(),dh=day!==lastDay?'<p class="ms-day">'+(day===NOW.toDateString()?'Today':m.at.toLocaleDateString('en-GB',{weekday:'long',day:'numeric',month:'long'}))+'</p>':'';lastDay=day;const mine=m.by===me;
  const state=m.st==='held'?'<span class="ms-st w">'+ic('shield-alert')+'Held for the office · '+esc(m.why)+'</span><span class="ms-cl">'+esc(m.clause)+'</span><span class="ms-ac"><button data-msedit="'+m.id+'">Edit and send</button><button data-mswd="'+m.id+'">Withdraw</button></span>':
   m.st==='returned'?'<span class="ms-st w">'+ic('corner-up-left')+'Returned by the office · '+esc(m.why)+'</span><span class="ms-ac"><button data-msedit="'+m.id+'">Edit and send</button><button data-mswd="'+m.id+'">Delete</button></span>':
   m.st==='blocked'?'<span class="ms-st b">'+ic('ban')+'Not sent · passed to the safeguarding lead</span>':m.st==='scheduled'?'<span class="ms-st">'+ic('clock')+'Sends at 07:00</span>':
   mine?'<span class="ms-st">'+(t.msgs.indexOf(m)<t.msgs.length-1||m.at<D.d(0)?'Seen':'Sent')+' · '+msTime(m.at).replace(/^(\d)/,'$1')+'</span>':'';
  return dh+'<div class="ms-b'+(mine?' me':'')+(m.st!=='sent'&&mine?' '+m.st:'')+'">'+(mine?'':avS(m.by))+'<div class="ms-bb">'+(!mine&&(t.type==='group'||t.members.length>2||readOnly)?'<small class="ms-by">'+esc(m.by)+'</small>':'')+'<p>'+esc(m.t)+'</p>'+(mine?'':'<small class="ms-tm">'+msTime(m.at)+'</small>')+state+'</div></div>'}).join('');
 const stu=t.stu&&STU.find(s=>s.name===t.stu);
 const notice=t.type==='student'?(k==='learn'?'<p class="ms-note">'+ic('users')+'Your family can see this conversation, and so can the office.</p>':staff?'<p class="ms-note">'+ic('shield-check')+esc((t.copied||[]).join(', ')||'The family')+' '+((t.copied||[]).length>1?'are':'is')+' copied in. Messages to students follow the handbook and are checked before they send.</p>':readOnly?'<p class="ms-note">'+ic('eye')+'You can see this because '+esc(t.stu.split(' ')[0])+' is your child. You can reply too.</p>':''):'';
 const head='<header class="ms-ch">'+(innerWidth<900?'<button class="ap-btn sm" data-msback aria-label="Back">'+ic('chevron-left')+'</button>':'')+(t.type==='group'?'<span class="u-av ms-g">'+ic('users')+'</span>':t.type==='office'?'<span class="u-av ms-o">'+ic('building-2')+'</span>':avS(msTitle(t).split(' and ')[0].split(',')[0]))+'<span class="ms-chb"><b>'+esc(msTitle(t))+'</b><small>'+(t.type==='student'?'Student'+(t.cls?' · '+esc(t.cls):''):t.type==='family'?'About '+esc(t.stu||'')+(t.cls?' · '+esc(t.cls):''):t.type==='group'?pl((T_CLS.find(c=>c.name===t.cls)||{n:8}).n,'family','families')+' · replies come to you one by one':'Usually replies the same day')+'</small></span>'+
  (k==='teach'&&stu?'<a class="ap-btn sm ms-rec" href="#teach/student/'+stu.id+'" title="Student record" aria-label="Student record">'+ic('id-card')+'</a>':'')+'<button class="ap-btn sm" data-msmenu="'+t.id+'" aria-label="More">'+ic('ellipsis')+'</button></header>';
 const d=MS.draft[t.id]||'',chk=d&&msCheck(d,me,t),lm=msLast(t);
 const smart=lm&&lm.by!==me&&!d?(/\?/.test(lm.t)?['Yes','Let me check and come back to you','Good question. Let’s talk on Saturday']:/thank/i.test(lm.t)?['You’re welcome','See you on Saturday']:/can’t make|cannot|can't make|miss/i.test(lm.t)?['Thanks for letting me know','The recording will be in the class']:['Thanks','Noted']):[];
 const comp='<form class="ms-cp" data-mssend="'+t.id+'">'+(msQuiet()&&t.type!=='office'?'<div class="ms-quiet">'+ic('moon')+'<span>It’s quiet hours (21:00–07:00). Your message sends at 07:00. Urgent? Call the office.</span></div>':'')+(smart.length&&!MS.tpl?'<div class="ms-smart">'+smart.map(x=>'<button type="button" data-mssmart="'+esc(x)+'">'+esc(x)+'</button>').join('')+'</div>':'')+(chk?'<div class="ms-warn">'+ic('shield-alert')+'<span><b>This will be held for the office: '+esc(chk.why.toLowerCase())+'.</b> '+esc(chk.clause)+'. Take it out to send now.</span></div>':'')+
  (MS.tpl?'<div class="ms-tpl">'+(MS_TPL[k]||[]).map((x,i)=>'<button type="button" data-mstpl="'+i+'">'+esc(x)+'</button>').join('')+'</div>':'')+
  '<div class="ms-cpr"><button type="button" class="ap-btn sm" data-mstplt aria-label="Quick replies" aria-pressed="'+MS.tpl+'">'+ic('zap')+'</button><button type="button" class="ap-btn sm" data-msatt aria-label="Attach">'+ic('paperclip')+'</button><textarea id="msq" rows="1" placeholder="'+(t.type==='group'?'Write to all '+esc(t.cls)+' families':'Message '+esc(msTitle(t).split(/,| and /)[0].split(' ')[0]==='Mr'||msTitle(t).startsWith('Mrs')?msTitle(t):msTitle(t).split(' ')[0]))+'">'+esc(d)+'</textarea><button class="ms-send'+(chk?' w':'')+'" aria-label="Send">'+ic(chk?'shield-alert':'arrow-up')+'</button></div></form>';
 return '<section class="ms-cv">'+head+notice+'<div class="ms-ms" id="msms">'+bubbles+'</div>'+comp+'</section>'}
function msPage(){const k=portalOf(),me=msMe(),L=msList(),all=msMine(),narrow=innerWidth<900;
 if(!MS.sel&&!narrow&&L[0])MS.sel=L[0].id;const t=MTH.find(x=>x.id===MS.sel);
 const fs=[['all','All'],['unread','Unread',all.filter(msUnread).length],['reply','Needs a reply',all.filter(t=>{const l=msLast(t);return l&&l.by!==me&&t.type!=='group'}).length]].concat(k==='teach'?[['students','Students'],['families','Families'],['groups','Classes'],['office','Office']]:k==='parent'?[['students','Your children'],['families','Teachers'],['office','Office']]:[['office','Office']]).concat(all.some(t=>t.msgs.some(m=>m.by===me&&(m.st==='held'||m.st==='returned')))?[['held','Held']]:[]);
 const shown=L.slice(0,MS.more);let grp='';
 const rows=shown.map(x=>{const l=msLast(x),g=x.pinned?'Pinned':!l?'':l.at>=new Date(new Date(NOW).setHours(0,0,0,0))?'Today':l.at>=D.d(-7)?'This week':'Earlier';const h=g!==grp?'<p class="ms-gh">'+g+'</p>':'';grp=g;return h+msRow(x)}).join('');
 const list='<aside class="ms-l'+(narrow&&t?' hide':'')+'"><div class="ms-lh"><h1>Messages</h1><button class="spill" data-msnew>'+ic('pen-line')+'New</button></div><label class="ms-s">'+ic('search')+'<input id="msqs" value="'+esc(MS.q)+'" placeholder="Search people and messages" aria-label="Search messages"></label>'+
  '<div class="ms-fs">'+fs.map(x=>'<button class="'+(MS.f===x[0]?'on':'')+'" data-msf="'+x[0]+'">'+x[1]+(x[2]?' <i>'+x[2]+'</i>':'')+'</button>').join('')+'</div><div class="ms-rows">'+(rows||'<div class="u-empty"><p>'+(MS.q?'Nothing matches “'+esc(MS.q)+'”.':'No conversations here.')+'</p></div>')+(L.length>MS.more?'<button class="ms-more" data-msmore>Show more · '+(L.length-MS.more)+' older</button>':'')+'</div>'+
  '<p class="ms-foot">'+pl(L.length,'conversation')+(k==='teach'?' · Messages to students are checked before they send':k==='learn'?' · Your family can see your messages':'')+'</p></aside>';
 const conv=t?msConv(t):'<section class="ms-cv ms-empty"><div class="u-empty"><p>Choose a conversation</p></div></section>';
 shell('messages',['Messages'],'<div class="ms'+(narrow&&t?' open':'')+'">'+list+(narrow&&!t?'':conv)+'</div>');
 const box=document.getElementById('msms');if(box)box.scrollTop=box.scrollHeight}
function msSend(t,text){const me=msMe(),chk=msCheck(text,me,t),staff=msStaff(me),toStu=t.type==='student'&&!(STU.find(s=>s.name===me));
 const m={id:t.id+'.'+t.msgs.length+'.'+Date.now(),by:me,at:new Date(NOW),t:text,st:'sent'};
 if(chk)Object.assign(m,{st:'held',why:chk.why,clause:chk.clause,sg:chk.sg});else if(msQuiet()&&t.type!=='office')m.st='scheduled';
 t.msgs.push(m);MS.seen[t.id]=t.msgs.length;MS.draft[t.id]='';msSyncInbox();return m}
const renderMS=_render;_render=function(){const [a,b]=location.hash.slice(1).split('/');if(['teach','learn','parent'].includes(a)&&b==='messages')return msPage();return renderMS()};
if(!PNAV.learn.some(g=>g[1].some(x=>x[0]==='messages')))PNAV.learn[0][1].push(['messages','Messages','message-circle',{n:()=>msMine().filter(msUnread).length||null}]);
document.addEventListener('click',e=>{if(!document.querySelector('.ms'))return;const t=e.target.closest('[data-mssmart],[data-msopen],[data-msf],[data-msnew],[data-msmore],[data-msback],[data-msedit],[data-mswd],[data-mstpl],[data-mstplt],[data-msatt],[data-msmenu]');if(!t)return;e.preventDefault();e.stopImmediatePropagation();const d=t.dataset,th=MTH.find(x=>x.id===MS.sel);
 if(d.mssmart!=null){MS.draft[th.id]=d.mssmart;render();const q=document.getElementById('msq');if(q){q.focus();q.setSelectionRange(q.value.length,q.value.length)}return}
 if(d.msopen){MS.sel=d.msopen;MS.tpl=false;render();const q=document.getElementById('msq');if(q&&innerWidth>=900)q.focus();return}
 if(d.msf){MS.f=d.msf;MS.more=25;return keepScroll(render)}
 if(t.hasAttribute('data-msmore')){MS.more+=25;return keepScroll(render)}
 if(t.hasAttribute('data-msback')){MS.sel=null;return render()}
 if(t.hasAttribute('data-mstplt')){MS.tpl=!MS.tpl;return keepScroll(render)}
 if(d.mstpl!=null){MS.draft[th.id]=(MS_TPL[portalOf()]||[])[+d.mstpl];MS.tpl=false;render();const q=document.getElementById('msq');if(q){q.focus();q.setSelectionRange(q.value.length,q.value.length)}return}
 if(t.hasAttribute('data-msatt'))return Dd.open(t,{items:[{id:'rec',label:'A recording',icon:'mic'},{id:'file',label:'A file or photo',icon:'paperclip'},{id:'class',label:'Something from the class',icon:'school'}],onPick:id=>toast(id==='class'?'Pick it from Classwork · it links to the class':'Attached')});
 if(d.msedit||d.mswd){const m=th.msgs.find(x=>x.id===(d.msedit||d.mswd));if(d.mswd){th.msgs.splice(th.msgs.indexOf(m),1);msSyncInbox();keepScroll(render);return toast('Withdrawn · nobody saw it')}th.msgs.splice(th.msgs.indexOf(m),1);MS.draft[th.id]=m.t;msSyncInbox();render();const q=document.getElementById('msq');if(q)q.focus();return}
 if(d.msmenu)return Dd.open(t,{items:[{id:'pin',label:th.pinned?'Unpin':'Pin',icon:'pin'},{id:'mute',label:th.muted?'Unmute':'Mute',icon:'bell-off'},msStaff(msMe())?null:{id:'help',label:'Tell someone I’m worried',icon:'life-buoy'},msStaff(msMe())&&th.type==='student'?{id:'concern',label:'Raise a safeguarding concern',icon:'shield-alert'}:null].filter(Boolean),onPick:id=>{if(id==='pin')th.pinned=!th.pinned;if(id==='mute'){th.muted=!th.muted;toast(th.muted?'Muted · you won’t be notified':'Unmuted')}if(id==='help')location.hash=portalOf()==='learn'?'learn/help':'parent/safeguarding';if(id==='concern')location.hash='teach/concern';keepScroll(render)}});
 if(t.hasAttribute('data-msnew')){const k=portalOf(),me=msMe();let opts=[];
  if(k==='teach')opts=[...new Set(T_CLS.flatMap(c=>rosterOf(c).filter(r=>r.stu).map(r=>'s|'+r.name+'|'+c.name)))].concat([...new Set(T_CLS.flatMap(c=>rosterOf(c).filter(r=>r.stu&&msGuardian(r.name)).map(r=>'f|'+r.name+'|'+c.name)))]).concat(T_CLS.map(c=>'g||'+c.name),['o||']);
  if(k==='learn')opts=ME_S.classes.map(clsById).filter(Boolean).map(c=>'t|'+c.teacher+'|'+c.name).concat(['o||']);
  if(k==='parent')opts=PKIDS.flatMap(x=>(STU.find(s=>s.name===x.name)||{classes:[]}).classes.map(clsById).filter(Boolean).map(c=>'t|'+c.teacher+'|'+c.name+'|'+x.name)).concat(['o||']);
  const lab=o=>{const [ty,n,c,kid]=o.split('|');return ty==='s'?n+' · student · '+c:ty==='f'?n.split(' ')[0]+'’s family ('+msGuardian(n)+')':ty==='g'?'All '+c+' families':ty==='t'?n+' · '+c+(kid?' · about '+kid.split(' ')[0]:''):'The office'};
  return Modal.open({title:'New message',sub:k==='teach'?'Messages to students copy in their family.':k==='learn'?'Your family can see your messages.':'',fields:[{id:'to',l:'To',type:'select',req:1,opts:opts.map(o=>[o,lab(o)])},{id:'m',l:'Message',type:'textarea',req:1}],submit:'Send',
   onSave:v=>{const [ty,n,c,kid]=v.to.split('|');let th;
    if(ty==='s')th=MTH.find(x=>x.type==='student'&&x.stu===n&&x.members.includes(me))||(MTH.unshift({id:'n'+Date.now(),type:'student',members:[me,n],stu:n,cls:c,copied:msGuardian(n)?[msGuardian(n)]:[],msgs:[]}),MTH[0]);
    if(ty==='f'){const g=msGuardian(n);th=MTH.find(x=>x.type==='family'&&x.stu===n&&x.members.includes(me))||(MTH.unshift({id:'n'+Date.now(),type:'family',members:[me,g],stu:n,cls:c,msgs:[]}),MTH[0])}
    if(ty==='g')th=MTH.find(x=>x.type==='group'&&x.cls===c)||(MTH.unshift({id:'n'+Date.now(),type:'group',members:[me],title:c+' families',cls:c,group:true,msgs:[]}),MTH[0]);
    if(ty==='t')th=MTH.find(x=>x.members.includes(me)&&x.members.includes(n))||(MTH.unshift({id:'n'+Date.now(),type:k==='learn'?'student':'family',members:[n,me],stu:k==='learn'?me:kid,cls:c,copied:k==='learn'&&PFAM.guardian?[PFAM.guardian]:[],msgs:[]}),MTH[0]);
    if(ty==='o')th=MTH.find(x=>x.type==='office'&&x.members.includes(me))||(MTH.unshift({id:'n'+Date.now(),type:'office',members:['MAM office',me],msgs:[]}),MTH[0]);
    const m=msSend(th,v.m);MS.sel=th.id;render();toast(m.st==='held'?'Held for the office: '+m.why.toLowerCase():m.st==='scheduled'?'Sends at 07:00':'Sent')}})}},true);
document.addEventListener('submit',e=>{const f=e.target;if(!f.matches||!f.matches('[data-mssend]'))return;e.preventDefault();e.stopImmediatePropagation();const t=MTH.find(x=>x.id===f.dataset.mssend),v=(MS.draft[t.id]||'').trim();if(!v)return;const m=msSend(t,v);render();
 if(m.st==='held')toast('Held for the office. They’ll approve it or send it back to you.');if(m.st==='scheduled')toast('Quiet hours · it sends at 07:00')},true);
document.addEventListener('input',e=>{if(e.target.id==='msq'){const t=MTH.find(x=>x.id===MS.sel);const was=!!msCheck(MS.draft[t.id]||'',msMe(),t);MS.draft[t.id]=e.target.value;e.target.style.height='auto';e.target.style.height=Math.min(e.target.scrollHeight,160)+'px';const now=!!msCheck(e.target.value,msMe(),t);if(was!==now){const pos=e.target.selectionStart;render();const q=document.getElementById('msq');if(q){q.focus();q.setSelectionRange(pos,pos)}}}
 if(e.target.id==='msqs'){MS.q=e.target.value;MS.more=25;const pos=e.target.selectionStart;render();const q=document.getElementById('msqs');if(q){q.focus();q.setSelectionRange(pos,pos)}}});
document.addEventListener('keydown',e=>{if(e.target.id==='msq'&&e.key==='Enter'&&!e.shiftKey&&!e.isComposing){e.preventDefault();e.target.form.requestSubmit()}});
