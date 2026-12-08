/* ── NGG-style admissions in the Inbox (cr-tab-inbox "applications"): the desk decides where it reads.
   Every open application (received, under review, waitlisted) is an Inbox item with the facts, the warnings and
   the decisions on number keys: 1 Accept · 2 Waitlist · 3 Reject · Offer another centre · Ask for something.
   Telling decisions carry a drafted message the desk edits first; emptying it changes only the status (NGG).
   "Offer another centre" lists centres with room, nearest first; the family answers with one tap.
   The item and the application are the same record: deciding in either place updates both. ── */
const CENTRE_KM={'Lagos main':{'Lekki studio':14,'Abuja':520,'MAM Online':0},'Lekki studio':{'Lagos main':14,'Abuja':530,'MAM Online':0},'Abuja':{'Lagos main':520,'Lekki studio':530,'MAM Online':0}};
const roomAt=(centre,inst)=>{const ks=D.classes.filter(c=>c.name.toLowerCase().startsWith(inst.toLowerCase().slice(0,4))&&(centre==='MAM Online'?c.mode!=='onsite':c.mode!=='online'));return ks.reduce((n,c)=>n+Math.max(0,c.cap-c.n),0)+(centre==='Lekki studio'?3:centre==='Abuja'?2:0)};
const draft=(a,what)=>{const f=a.p1[0].split(' ')[0],p=KINDS[a.kind]+(a.centre?' at '+a.centre:'');
 if(what==='waitlist')return 'Hello '+f+',\n\nThank you for '+a.first+'’s application to '+p+'. The places for this intake are full, so '+a.first+' is on our waiting list. We’ll write the moment a place opens.\n\n'+ME.first+', MAM Academy';
 if(what==='reject')return 'Hello '+f+',\n\nThank you for '+a.first+'’s application to '+p+'. We’re not able to offer a place this time. '+(a.age<6?'We take students from age 6; we’d love to hear from you then.':'You’re welcome to apply again next term.')+'\n\n'+ME.first+', MAM Academy';
 const need=[!a.photo?'a clear photo of '+a.first:'',!agreedAll(a)?'the agreements on the form':''].filter(Boolean);
 return 'Hello '+f+',\n\nThank you for '+a.first+'’s application. Before we can go on, we need '+(need.join(' and ')||'a little more information')+'.\n\n'+ME.first+', MAM Academy'};
const openForDesk=a=>['submitted','under_review'].includes(a.stage)||(a.stage==='decision_made'&&a.outcome==='waitlist');
function admItem(a){const n=appNotes(a);return {id:'app:'+a.id,appId:a.id,cat:'applications',kind:'Application',icon:'user-plus',who:a.name,at:a.applied.toISOString(),unread:a.stage==='submitted',urgent:false,
 title:[KINDS[a.kind],a.inst.join(' · '),a.outcome==='waitlist'?'Waitlisted':''].filter(Boolean).join(' · '),body:a.why,
 facts:[['Already with us',a.known?a.known.note:''],['Age',String(a.age)],['Centre',a.centre],['Mode',a.mode+(a.tz?' · '+a.tz.city:'')],['Instrument',a.inst.join(', ')+' · '+a.level],['School',a.school+' · '+a.cls],['Main contact',a.p1[0]+' ('+a.p1[1].toLowerCase()+') · '+mask(a.p1[2])],['Agreements',agreedAll(a)?'All agreed':'Incomplete'],['Bursary',a.bursary?a.bursary.pct+'% asked':''],['Reference',a.ref]].filter(f=>f[1]),
 note:n.filter(x=>x[0]!=='info').map(x=>x[1]).join(' '),thread:a.thread.length>1?a.thread:null,reply:null,
 actions:[{l:'Accept',tone:'primary',adm:'accept'},a.outcome==='waitlist'?null:{l:'Waitlist',adm:'waitlist',note:{l:'Message to the family',dflt:draft(a,'waitlist'),help:'Emailed to '+a.p1[3]+' and kept on the application. Empty it to change the status without writing.',req:false}},{l:'Reject',adm:'reject',note:{l:'Message to the family',dflt:draft(a,'reject'),help:'Emailed to '+a.p1[3]+'. Empty it to change the status without writing.',req:false}},{l:'Offer another centre',adm:'centre'},{l:'Ask for something',adm:'ask',keep:true,note:{l:'What you need (emailed)',dflt:draft(a,'ask'),help:'Sent to '+a.p1[3]+'. The application stays here, marked as in hand.',req:true}}].filter(Boolean)}}
/* keep the Inbox in step with the applications */
function syncAdm(){for(let k=items.length-1;k>=0;k--){const i=items[k];if(i.cat==='applications'&&(!i.appId||!openForDesk(R.A.find(a=>a.id===i.appId)||{})))items.splice(k,1)}
 R.A.filter(openForDesk).forEach(a=>{const i=items.find(x=>x.appId===a.id);const fresh=admItem(a);if(i)Object.assign(i,fresh,{unread:i.unread&&fresh.unread});else items.push(fresh)})}
const inboxN=inbox;inbox=function(){syncAdm();inboxN()};
const overviewN=overview;overview=function(){syncAdm();overviewN()};
syncAdm();
/* decisions from the Inbox run the same moves */
const chooseN=choose;choose=function(k){const i=items.find(x=>x.id===S.sel);if(i&&i.appId){const ac=i.actions[k],a=R.A.find(x=>x.id===i.appId);
 if(ac&&ac.adm==='accept'){ACT['Make an offer'](a);return}if(ac&&ac.adm==='centre'){ACT['Offer another centre'](a);return}}chooseN(k)};
const resolveN=resolve;resolve=function(i,a,why){if(i&&i.appId){const app=R.A.find(x=>x.id===i.appId),ac=i.actions[S.mode],txt=(S.text||'').trim();
 if(ac&&ac.adm==='waitlist'){app.stage='decision_made';app.outcome='waitlist';app.stageAt=new Date(NOW);if(txt)app.thread.push({who:'You',mine:true,at:new Date(NOW),body:txt});logEv(app,'Waitlisted from the Inbox'+(txt?' · family told':''));a={l:a.l,done:'Waitlisted · '+app.name+(txt?' · family told by email':' · status only')}}
 if(ac&&ac.adm==='reject'){app.stage='closed';app.outcome=null;app.closedReason='other';app.stageAt=new Date(NOW);if(txt)app.thread.push({who:'You',mine:true,at:new Date(NOW),body:txt});logEv(app,'Rejected from the Inbox'+(txt?' · family told':''));a={l:a.l,done:'Rejected · '+app.name+(txt?' · family told by email':' · status only')}}
 if(ac&&ac.adm==='ask'){app.thread.push({who:'You',mine:true,at:new Date(NOW),body:txt});logEv(app,'Asked the family');S.mode=null;S.text='';render();toast('Asked · '+app.p1[3]);return}}
 resolveN(i,a,why)};
/* Offer another centre: centres with room, nearest first; the family answers with one tap */
ACT['Offer another centre']=a=>{const opts=Object.keys(CENTRE_KM).concat(['MAM Online']).filter(c=>c!==a.centre).map(c=>({c,km:(CENTRE_KM[a.centre]||{})[c],room:roomAt(c,a.inst[0])})).filter(o=>o.room>0).sort((x,y)=>(x.c==='MAM Online')-(y.c==='MAM Online')||(x.km||0)-(y.km||0));
 Modal.open({title:'Offer '+a.first+' another centre',sub:(a.centre||'Their centre')+' has no '+a.inst[0].toLowerCase()+' place this intake',intro:opts.length?'Centres with room, nearest first. The family answers with one tap: yes accepts the place there; no keeps them waiting for '+a.centre+'.':'No other centre has room right now.',
  fields:[{id:'c',l:'Centre to offer',type:'select',req:1,v:opts[0]?opts[0].c:'',opts:opts.map(o=>[o.c,o.c+(o.c==='MAM Online'?' · live online classes':' · '+o.km+' km')+' · '+o.room+' place'+(o.room===1?'':'s')+' left'])},{id:'note',l:'A line for the family (optional)',type:'textarea',v:''}],submit:'Email the offer',
  onSave:v=>move(a,x=>{x.offerCentre=v.c;x.stage='decision_made';x.outcome='centre';x.thread.push({who:'You',mine:true,at:new Date(NOW),body:'We can offer '+x.first+' a place at '+v.c+'. Reply yes to accept, or no to keep waiting for '+x.centre+'.'+(v.note?'\n\n'+v.note:'')});logEv(x,'Offered '+v.c+' · waiting on the family')},'Offer emailed · '+v.c+' · waiting on '+a.p1[0].split(' ')[0])})};
const stageLabelN=stageLabel;stageLabel=a=>a.stage==='decision_made'&&a.outcome==='centre'?'Offered '+a.offerCentre+' · waiting on the family':stageLabelN(a);
COLL.applications.tabs=COLL.applications.tabs.map(t=>t[0]==='decided'?['decided','Offers out','send',r=>(r.outcome==='offer'||r.outcome==='centre')&&r.stage==='decision_made']:t);
const appPanelN=COLL.applications.panel;COLL.applications.panel=r=>{const p=appPanelN(r);if(r.stage==='decision_made'&&r.outcome==='centre')p.actions=[['Family said yes','check',1],['Family said no','x'],['Send a reminder','bell']];return p};
Object.assign(ACT,{'Family said yes':a=>move(a,x=>{x.centre=x.offerCentre;x.outcome='offer';x.deposit={amt:45000,paid:false};x.letter={ref:'MAM/OFF/26/0'+(260+R.A.indexOf(x)),issued:new Date(NOW),viewed:0,answered:null};logEv(x,'Accepted '+x.offerCentre)},a.first+' accepted '+a.offerCentre),
 'Family said no':a=>move(a,x=>{x.outcome='waitlist';logEv(x,'Kept waiting for '+x.centre)},'Kept on the waiting list for '+a.centre)});
/* related "Open the full application" in the Inbox panel */
document.addEventListener('click',e=>{const r=e.target.closest('[data-open^="goapp:"]');if(!r)return;e.preventDefault();e.stopImmediatePropagation();const id=r.dataset.open.slice(6);S.sel=null;location.hash='admissions/'+id},true);
