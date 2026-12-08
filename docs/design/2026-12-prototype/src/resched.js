/* ── Rescheduling is a paid service, set by the admin: a fee per move, a number of free moves each term,
   and a notice period. Moves the academy makes (cover, room changes, cancellations) are always free. ── */
const RESFEE={fee:5000,free:1,notice:24,online:3000,on:true};
const RES_USED={};
const reschedFee=(k,s)=>{if(!RESFEE.on)return 0;if((RES_USED[k.id]||0)<RESFEE.free)return 0;return s&&s.cls.mode!=='onsite'?RESFEE.online:RESFEE.fee};
const reschedLate=s=>s&&(startOf(s)-NOW)/36e5<RESFEE.notice;
const reschedPrice=(k,s)=>{const f=reschedFee(k,s);return f?naira(f):'free'+(RESFEE.free?' ('+(RESFEE.free-(RES_USED[k.id]||0))+' of '+RESFEE.free+' free left this term)':'')};
const reschedHelp=(k,s)=>(reschedLate(s)?'Less than '+RESFEE.notice+' hours’ notice: we’ll try, but a place isn’t guaranteed. ':'')+(RESFEE.on?(RESFEE.free?RESFEE.free+' free move'+(RESFEE.free>1?'s':'')+' a term, then '+naira(RESFEE.fee)+' a move ('+naira(RESFEE.online)+' online). ':'Each move is '+naira(RESFEE.fee)+' ('+naira(RESFEE.online)+' online). ')+'If we change the class, it’s always free.':'Moving to another session is free.');
SETTINGS_NAV[0][1].push(['rescheduling','Rescheduling','calendar-clock']);
const rsRow=(label,help,val,on)=>'<div><dt><b>'+esc(label)+'</b><small>'+esc(help)+'</small></dt><dd class="st-dd"><span class="st-v">'+esc(val)+'</span>'+(on===false?'':'<button class="u-btn s sm" data-rsedit>Change</button>')+'</dd></div>';
SETP.rescheduling=()=>'<p class="pintro">What a family pays to move a class to another session. They see the fee before they confirm, and it goes on their next invoice as its own line. It never stops a child coming to class.</p>'+
 setCard('Moving a class','When a family asks for another session',
  rsRow('Charge for moving a class','Turn off to make every move free',RESFEE.on?'On':'Off')+
  rsRow('Fee per move','For a class at a centre',naira(RESFEE.fee))+
  rsRow('Online class','For a class on Google Meet',naira(RESFEE.online))+
  rsRow('Free moves each term','Before any fee applies',String(RESFEE.free))+
  rsRow('Notice needed','Less notice counts as a missed class',RESFEE.notice+' hours'))+
 setCard('Always free','No fee, whatever the settings above',
  rsRow('The academy moves a class','Cover, closures, a room change','Free',false)+
  rsRow('Waived by the office','From the make-up record, e.g. a payment plan or bursary','Free',false));
document.addEventListener('click',e=>{if(!e.target.closest('[data-rsedit]'))return;e.preventDefault();e.stopPropagation();Modal.open({title:'Rescheduling',sub:'Applies from the next request',fields:[{id:'on',l:'Charge for moving a class',type:'select',v:RESFEE.on?'yes':'no',opts:[['yes','Yes'],['no','No, it’s free']]},{id:'fee',l:'Fee per move (₦)',v:String(RESFEE.fee),half:1},{id:'online',l:'Online class (₦)',v:String(RESFEE.online),half:1},{id:'free',l:'Free moves each term',type:'select',v:String(RESFEE.free),opts:['0','1','2','3'],half:1},{id:'notice',l:'Notice needed',type:'select',v:String(RESFEE.notice),opts:[['12','12 hours'],['24','24 hours'],['48','48 hours']],half:1}],submit:'Save',
 onSave:v=>{Object.assign(RESFEE,{on:v.on==='yes',fee:+v.fee.replace(/\D/g,'')||0,online:+v.online.replace(/\D/g,'')||0,free:+v.free,notice:+v.notice});render();toast('Saved · families see the new fee from their next request')}})},true);
/* the make-up record shows the fee, and lets the office waive it */
if(COLL.makeups){const mkPanel=COLL.makeups.panel;COLL.makeups.panel=m=>{const p=mkPanel(m);if(m.fee!=null){(p.groups=p.groups||[]).push({h:'Fee',rows:[['Rescheduling fee',m.fee?naira(m.fee)+(m.waived?' · waived':' · on the next invoice'):'Free move']]});if(m.fee&&!m.waived)p.actions=(p.actions||[]).concat([['Waive the fee','badge-percent']])}return p};
 PACT.makeups=PACT.makeups||{};PACT.makeups['Waive the fee']=m=>{m.waived=true;render();toast('Fee waived · the invoice line is removed',()=>{m.waived=false;render()})}}
