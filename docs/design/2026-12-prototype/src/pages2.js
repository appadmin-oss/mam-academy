/* ── Money and Oversight, filled in: Payments (bank and card money in, matching, refunds, second checks),
   Staff pay (sessions × rates from the timetable, cover, approval by two admins), Price books (onsite and
   online prices, the online surcharge, sibling discount, bursary bands; invoices show these as lines),
   Reports, Safeguarding, Vetting, Data protection and an Audit log of everything done in the console. ── */
const usd=n=>'$'+Number(n).toLocaleString('en-US');
const amtC=(n,cur)=>cur==='USD'?usd(n):naira(n);

/* ── Price books ── */
const PRICES=[
 {id:'pb1',prog:'Saturday academy',what:'Group class, 1 instrument',centre:'Lagos main',term:120000,cur:'NGN',per:'term'},
 {id:'pb2',prog:'Saturday academy',what:'Each extra class',centre:'Lagos main',term:60000,cur:'NGN',per:'term'},
 {id:'pb3',prog:'Exam preparation',what:'Group class + theory',centre:'Lagos main',term:150000,cur:'NGN',per:'term'},
 {id:'pb4',prog:'Private lessons',what:'1:1, 30 minutes weekly',centre:'Lagos main',term:185000,cur:'NGN',per:'term'},
 {id:'pb5',prog:'Saturday academy',what:'Group class, 1 instrument',centre:'Lekki studio',term:110000,cur:'NGN',per:'term'},
 {id:'pb6',prog:'Online group class',what:'Live class + recordings',centre:'MAM Online',term:138000,cur:'NGN',per:'term',sur:15,note:'Nigeria-based families: onsite price + 15% online surcharge'},
 {id:'pb7',prog:'Online group class',what:'Live class + recordings',centre:'MAM Online',term:120,cur:'USD',per:'term',sur:0,note:'Families abroad pay in US dollars; surcharge built in'},
 {id:'pb8',prog:'Hybrid ensemble',what:'Hall or class link',centre:'Lagos main',term:120000,cur:'NGN',per:'term',sur:0},
 {id:'pb9',prog:'Discounts',what:'Sibling discount',centre:'All centres',pct:10,per:'each extra child'},
 {id:'pb10',prog:'Discounts',what:'Bursary band A / B / C',centre:'All centres',pct:'75 / 50 / 25',per:'of tuition'},
 {id:'pb11',prog:'Fees',what:'Registration (once)',centre:'All centres',term:15000,cur:'NGN',per:'once'},
 {id:'pb12',prog:'Fees',what:'Late payment after 30 days',centre:'All centres',term:5000,cur:'NGN',per:'invoice'}];
const PRICE_NEXT={}; // id -> {term, from, why}
COLL.prices={area:'Money',title:'Price books',search:'Search prices…',rows:()=>PRICES,
 actions:'<span class="u-tag">TONI 2027 prices</span>',
 stats:()=>[['Group class',naira(120000),'Lagos main · a term',''],['Online surcharge','15%','Nigeria-based online families',''],['Sibling discount','10%','Each child after the first','']],
 tabs:[['all','All','tag',()=>true],['onsite','Onsite','building-2',r=>!/Online|All/.test(r.centre)],['online','Online','globe',r=>r.centre==='MAM Online'],['disc','Discounts and fees','percent',r=>r.centre==='All centres']],
 chips:[['centre','Centre',r=>r.centre]],sorts:[['prog','By programme',(a,b)=>a.prog.localeCompare(b.prog)]],text:r=>r.prog+' '+r.what+' '+r.centre,
 cols:[['Price',r=>'<b>'+esc(r.what)+'</b><small class="sub2">'+esc(r.prog)+'</small>'],['Centre',r=>esc(r.centre),'opt'],['Charged',r=>esc(r.per)+(r.sur?' · incl. '+r.sur+'% online':''),'opt'],
  ['Amount',r=>'<span class="age">'+(r.pct!=null?r.pct+'%':amtC(r.term,r.cur))+'</span>'+(PRICE_NEXT[r.id]?'<small class="sub2">'+amtC(PRICE_NEXT[r.id].term,r.cur)+' from '+PRICE_NEXT[r.id].from+'</small>':''),'r']],
 panel:r=>({title:r.what,sub:r.prog+' · '+r.centre,pills:[PRICE_NEXT[r.id]?dot('wait','Changing '+PRICE_NEXT[r.id].from):dot('ok','In use')],notes:r.note?[['',r.note]]:[],
  groups:[{h:'Price',rows:[['Amount',r.pct!=null?r.pct+'%':amtC(r.term,r.cur)],['Charged',r.per],r.sur!=null?['Online surcharge',r.sur?r.sur+'% on the onsite price':'None']:null,['Families on it',String({pb1:9,pb2:3,pb3:2,pb4:1,pb5:2,pb6:1,pb7:2,pb8:4,pb9:3,pb10:1,pb11:0,pb12:2}[r.id])]].filter(Boolean)},
   PRICE_NEXT[r.id]?{h:'Next change',rows:[['New amount',amtC(PRICE_NEXT[r.id].term,r.cur)],['From',PRICE_NEXT[r.id].from],['Why',PRICE_NEXT[r.id].why]]}:null].filter(Boolean),
  actions:r.pct!=null?[['Change the discount','pen-line',1]]:[['Change the price','pen-line',1]].concat(PRICE_NEXT[r.id]?[['Cancel the change','undo-2']]:[])})};
SUB2COLL.prices='prices';
const priceModal=r=>Modal.open({title:'Change '+r.what,sub:r.centre+' · now '+(r.pct!=null?r.pct+'%':amtC(r.term,r.cur)),intro:'Prices change from the start of a term, never mid-term. Families are told 30 days before.',fields:[{id:'amt',l:r.pct!=null?'New percentage':'New amount ('+(r.cur||'NGN')+')',req:1,half:1,check:v=>/^\d+$/.test(v.replace(/[,₦$%]/g,''))?'':'A number'},{id:'from',l:'From',type:'select',req:1,half:1,opts:[['TONI 2027','TONI 2027 (18 Jan)'],['Summer 2027','Summer 2027 (19 Jul)']]},{id:'why',l:'Reason (kept in the audit log)',req:1,type:'textarea'}],submit:'Schedule the change',
 onSave:v=>{const n=+v.amt.replace(/[,₦$%]/g,'');if(r.pct!=null){const was=r.pct;r.pct=n;render();return toast(r.what+' now '+n+'%',()=>{r.pct=was;render()})}PRICE_NEXT[r.id]={term:n,from:v.from,why:v.why};render();toast(r.what+' becomes '+amtC(n,r.cur)+' from '+v.from,()=>{delete PRICE_NEXT[r.id];render()})}});
PACT.prices={'Change the price':priceModal,'Change the discount':priceModal,'Cancel the change':r=>{const was=PRICE_NEXT[r.id];delete PRICE_NEXT[r.id];render();toast('Change cancelled',()=>{PRICE_NEXT[r.id]=was;render()})}};

/* ── online families' invoices, in their currency, with the surcharge as a line ── */
if(!D.inv.some(v=>v.id==='INV-2090'))D.inv.push({id:'INV-2090',fam:'f11',amount:40,cur:'USD',due:D.d(-2),status:'overdue'},{id:'INV-2091',fam:'f12',amount:120,cur:'USD',due:D.d(-9),status:'overdue'},{id:'INV-2092',fam:'f10',amount:120,cur:'USD',due:D.d(-5),status:'paid'});
const linesOf=v=>{const f=famById(v.fam),kids=STU.filter(s=>s.fam===v.fam),out=[];if(!kids.length)return [['Tuition',amtC(v.amount,v.cur)]];
 if(v.cur==='USD'){kids.forEach(k=>out.push([k.first+' · '+(clsById(k.classes[0])||{}).name,usd(v.amount)]));out.push(['Online surcharge','built into the dollar price']);if(v.amount<120)out.push(['Paid already',usd(120-v.amount)+' of '+usd(120)]);return out}
 let base=0;kids.forEach((k,i)=>{k.classes.forEach((c,j)=>{const x=clsById(c);if(!x)return;const p=j?60000:x.mode==='online'?120000:x.centre==='Lekki studio'?110000:120000;base+=p;out.push([k.first+' · '+x.name,naira(p)]);if(x.mode==='online')out.push(['Online surcharge 15%',naira(p*.15)])})});
 if(kids.length>1)out.push(['Sibling discount 10%','−'+naira(Math.round(120000*.1))]);const bur=BURS_EXTRA.find(b=>b.fam===v.fam&&b.status==='awarded');if(bur)out.push(['Bursary '+bur.pct+'%','applied']);
 return out};
const invPanelP=COLL.invoices.panel;COLL.invoices.panel=r=>{const p=invPanelP(r);p.groups=[['What it’s for',linesOf(r).concat([['Total',amtC(r.amount,r.cur)]])]].concat(p.groups.slice(1));if(r.cur==='USD'){p.title=r.id+' · '+usd(r.amount);p.groups.push(['Currency',[['Charged in','US dollars · card via Paystack'],['In naira','about '+naira(r.amount*1580)+' at today’s rate']]])}return p};
const invCols=COLL.invoices.cols;invCols[invCols.length-1]=['Amount',r=>'<span class="age">'+amtC(r.amount,r.cur)+'</span>','r'];
const invStats=COLL.invoices.stats;COLL.invoices.stats=()=>{const s=invStats(),u=D.inv.filter(v=>v.cur==='USD'&&v.status==='overdue').reduce((n,v)=>n+v.amount,0);if(u)s[0][2]+=' · plus '+usd(u)+' online';return s};

/* ── Payments: money in ── */
const PAY=[
 {id:'TR-312',when:D.d(-1,9),amt:46000,cur:'NGN',from:'K. Bakare',via:'GTBank transfer',ref:'BAKARE FEMI T2',inv:'INV-2060',st:'inbox'},
 {id:'TR-313',when:D.d(-2,14),amt:23000,cur:'NGN',from:'A. Uba',via:'Access transfer',ref:'BAKARE',inv:'INV-2071',st:'second',by:'Kemi Okoro'},
 {id:'TR-309',when:D.d(-20,11),amt:120000,cur:'NGN',from:'F. Adebayo',via:'Paystack card',ref:'INV-2072',inv:'INV-2072',st:'matched',by:'Paystack'},
 {id:'TR-306',when:D.d(-18,12),amt:95000,cur:'NGN',from:'C. Eze',via:'Zenith transfer',ref:'EZE NGOZI',inv:'INV-2073',st:'matched',by:'Tunde Bello'},
 {id:'TR-305',when:D.d(-16,10),amt:95000,cur:'NGN',from:'S. Ajayi',via:'Paystack card',ref:'INV-2074',inv:'INV-2074',st:'matched',by:'Paystack'},
 {id:'TR-304',when:D.d(-10,16),amt:120000,cur:'NGN',from:'F. Ahmed',via:'GTBank transfer',ref:'ZARA AHMED',inv:'INV-2075',st:'matched',by:'Kemi Okoro'},
 {id:'TR-311',when:D.d(-5,8),amt:120,cur:'USD',from:'C. Nnamdi',via:'Paystack card (GBP→USD)',ref:'INV-2092',inv:'INV-2092',st:'matched',by:'Paystack'},
 {id:'TR-314',when:D.d(-1,15),amt:80,cur:'USD',from:'A. Mensah',via:'Paystack card',ref:'INV-2090',inv:'INV-2090',st:'matched',by:'Paystack',part:true},
 {id:'TR-315',when:D.d(0,11),amt:30000,cur:'NGN',from:'UNKNOWN · 0123…881',via:'Opay transfer',ref:'MUSIC',inv:null,st:'unmatched'},
 {id:'TR-301',when:D.d(-30,9),amt:15000,cur:'NGN',from:'M. Etim',via:'GTBank transfer',ref:'GRACE ETIM REG',inv:null,st:'refunded',note:'Registration paid twice; second refunded'}];
let payState=t=>{const v=t.inv&&invBy(t.inv);if((t.st==='inbox'||t.st==='second')&&v&&v.status==='paid')return 'matched';return t.st};
COLL.payments={area:'Money',title:'Payments',search:'Search payments, references, families…',rows:()=>PAY,
 actions:'<button class="lk" data-payimport>'+ic('upload')+'Import bank statement</button><button class="u-btn sm" data-payrec>'+ic('plus')+'Record a payment</button>',
 stats:()=>{const m=PAY.filter(t=>payState(t)==='matched'&&t.cur==='NGN').reduce((n,t)=>n+t.amt,0);return [['Matched this term',naira(m),PAY.filter(t=>payState(t)==='matched').length+' payments','ok'],['To match',String(PAY.filter(t=>['inbox','unmatched'].includes(payState(t))).length),naira(PAY.filter(t=>['inbox','unmatched'].includes(payState(t))).reduce((n,t)=>n+(t.cur==='NGN'?t.amt:0),0))+' waiting','bad'],['Second checks',String(PAY.filter(t=>payState(t)==='second').length),'Money needs two admins','']]},
 tabs:[['todo','To match','link',t=>['inbox','unmatched'].includes(payState(t))],['second','Second check','badge-check',t=>payState(t)==='second'],['matched','Matched','circle-check',t=>payState(t)==='matched'],['all','All','list',()=>true]],
 chips:[['via','Paid by',t=>t.via.split(' ')[0]==='Paystack'?'Card':'Transfer'],['cur','Currency',t=>t.cur]],sorts:[['when','Newest first',(a,b)=>b.when-a.when],['amt','Largest first',(a,b)=>b.amt-a.amt]],
 text:t=>t.id+' '+t.from+' '+t.ref+' '+(t.inv||''),
 cols:[['Payment',t=>'<b class="mono">'+t.id+'</b><small class="sub2">'+esc(t.from)+' · '+esc(t.via)+'</small>'],['Reference',t=>'<span class="mono">'+esc(t.ref)+'</span>','opt'],
  ['Status',t=>({inbox:dot('wait','Suggested · '+t.inv),unmatched:dot('bad','No match'),second:dot('wait','Second check · '+t.by),matched:dot('ok',t.inv+(t.part?' · part':'')),refunded:dot('','Refunded')})[payState(t)]],
  ['When',t=>'<span class="age">'+D.fd(t.when)+'</span>','opt'],['Amount',t=>'<span class="age">'+amtC(t.amt,t.cur)+'</span>','r']],
 panel:t=>{const st=payState(t),v=t.inv&&invBy(t.inv),f=v&&famById(v.fam);return {title:amtC(t.amt,t.cur)+' from '+t.from,sub:t.id+' · '+t.via+' · '+D.fd(t.when),
  pills:[({inbox:dot('wait','Suggested match'),unmatched:dot('bad','Not matched'),second:dot('wait','Needs a second admin'),matched:dot('ok','Matched'),refunded:dot('','Refunded')})[st]],
  notes:[st==='unmatched'?['bad','No family uses this account and the reference is vague. Matching by amount: 3 invoices are ₦30,000 or more; none exactly.']:null,st==='second'?['wait',t.by+' matched this. A different admin confirms before it counts.']:null,t.part?['','Part payment: '+usd(t.amt)+' of '+usd(120)+'. '+usd(v.amount)+' still owed.']:null,t.note?['',t.note]:null].filter(Boolean),
  groups:[{h:'Payment',rows:[['Reference',t.ref],['From',t.from],['Into','MAM Access · 0123'],['Received',D.fd(t.when)+' · '+hh(t.when.getHours())]]},v?{h:'Invoice',rows:[['Invoice',v.id+' · '+amtC(v.amount,v.cur)],['Family',f.name],['Status',v.status==='paid'?'Paid':'Open']]}:null].filter(Boolean),
  actions:{inbox:[['Apply to '+t.inv,'check',1],['Choose another invoice','list'],['Refund to sender','undo-2',0,'d']],unmatched:[['Match to an invoice','link',1],['Ask the bank for the sender','landmark'],['Refund to sender','undo-2',0,'d']],second:t.by===ME.name?[['Remind another admin','bell',1],['Withdraw the match','undo-2']]:[['Confirm','badge-check',1],['Send back','undo-2']],matched:[['Send receipt','receipt',1],['Open the invoice','file-text'],['Undo the match','unlink',0,'d']],refunded:[['Open the invoice','file-text',1]]}[st]}}};
SUB2COLL.payments='payments';
const pickInv=(t,title)=>{const open=D.inv.filter(v=>v.status!=='paid'&&v.status!=='draft'&&(v.cur||'NGN')===t.cur);Modal.open({title:title||'Match '+amtC(t.amt,t.cur),sub:'Open invoices, closest amount first',fields:[{id:'inv',l:'Invoice',type:'select',req:1,opts:open.sort((a,b)=>Math.abs(a.amount-t.amt)-Math.abs(b.amount-t.amt)).map(v=>[v.id,v.id+' · '+famById(v.fam).name+' · '+amtC(v.amount,v.cur)])}],submit:'Send for a second check',onSave:x=>{const was={st:t.st,inv:t.inv,by:t.by};Object.assign(t,{inv:x.inv,st:'second',by:ME.name});render();toast(t.id+' matched to '+x.inv+' · waiting for a second admin',()=>{Object.assign(t,was);render()})}})};
PACT.payments={
 'Choose another invoice':pickInv,'Match to an invoice':pickInv,
 'Confirm':t=>{if(t.by===ME.name)return toast('You matched this one. Another admin has to confirm it.');const u=payInv(t.inv);const was=t.st;t.st='matched';const it=items.find(i=>i.id==='p2');render();toast('Confirmed · '+t.inv+' paid · receipt sent',()=>{u();t.st=was;render()})},
 'Send back':t=>Modal.open({title:'Send back to '+t.by,fields:[{id:'m',l:'What to check',type:'textarea',req:1}],submit:'Send back',onSave:()=>{const was={st:t.st,inv:t.inv};t.st='unmatched';t.inv=null;render();toast('Sent back to '+t.by,()=>{Object.assign(t,was);render()})}}),
 'Refund to sender':t=>Modal.open({title:'Refund '+amtC(t.amt,t.cur)+' to '+t.from,intro:'Refunds over ₦20,000 need a second admin. The bank fee (₦50) is kept.',fields:[{id:'why',l:'Reason (kept on the ledger)',type:'textarea',req:1}],submit:'Refund',onSave:v=>{const was={st:t.st,note:t.note};t.st='refunded';t.note=v.why;render();toast('Refund sent for a second check',()=>{Object.assign(t,was);render()})}}),
 'Remind another admin':t=>toast('Tunde Bello asked to confirm '+t.id),
 'Withdraw the match':t=>{const was={st:t.st,inv:t.inv,by:t.by};t.st='unmatched';t.inv=null;render();toast('Match withdrawn',()=>{Object.assign(t,was);render()})},
 'Ask the bank for the sender':t=>toast('Request sent to Access Bank · usually answered in 2 working days'),
 'Send receipt':t=>toast('Receipt for '+t.id+' sent to '+famById(invBy(t.inv).fam).guardian),
 'Open the invoice':t=>{if(!t.inv)return toast('Not matched to an invoice');cs('invoices').sel=t.inv;location.hash='invoices'},
 'Undo the match':t=>Modal.open({title:'Undo the match?',sub:t.id+' · '+t.inv,intro:'The invoice goes back to open and the receipt is cancelled. Kept in the audit log.',fields:[{id:'why',l:'Reason',req:1}],submit:'Undo the match',onSave:()=>{const v=invBy(t.inv),was=v.status;v.status=v.due<NOW?'overdue':'due';syncOwed(v.fam);const w2={st:t.st};t.st='unmatched';render();toast('Match undone · '+v.id+' open again',()=>{v.status=was;syncOwed(v.fam);t.st=w2.st;render()})}})};
PAY.forEach(t=>{const k='Apply to '+t.inv;if(t.inv)PACT.payments[k]=x=>{const u=payInv(x.inv),was=x.st;x.st='matched';const ii=items.findIndex(i=>i.id==='p1');const snap=ii>-1?items.splice(ii,1)[0]:null;render();toast('Applied to '+x.inv+' · receipt sent',()=>{u();x.st=was;if(snap)items.splice(ii,0,snap);render()})}});
document.addEventListener('click',e=>{const b=e.target.closest('[data-payrec],[data-payimport]');if(!b)return;e.preventDefault();e.stopPropagation();
 if(b.hasAttribute('data-payimport'))return Modal.open({title:'Import a bank statement',intro:'Upload the CSV from Access Bank. Lines already imported are skipped; references are matched to invoices and anything unsure comes to you.',fields:[{id:'bank',l:'Bank account',type:'select',req:1,opts:[['access','MAM Access · 0123'],['gt','MAM GTBank · 0456']]},{id:'file',l:'File name',req:1,v:'access-0123-dec.csv'}],submit:'Import',onSave:()=>toast('Imported 14 lines · 12 already here · 2 new, both matched')});
 Modal.open({title:'Record a payment',sub:'Cash or a cheque at the front desk',fields:[{id:'inv',l:'Invoice',type:'select',req:1,opts:D.inv.filter(v=>v.status!=='paid'&&v.status!=='draft').map(v=>[v.id,v.id+' · '+famById(v.fam).name+' · '+amtC(v.amount,v.cur)])},{id:'amt',l:'Amount',req:1,half:1,check:v=>/^\d+$/.test(v.replace(/[,₦]/g,''))?'':'A number'},{id:'how',l:'How',type:'select',req:1,half:1,opts:[['Cash','Cash'],['Cheque','Cheque'],['POS','POS card']]}],submit:'Record',onSave:v=>{const t={id:'TR-'+(316+PAY.length),when:new Date(NOW),amt:+v.amt.replace(/[,₦]/g,''),cur:'NGN',from:famById(invBy(v.inv).fam).guardian,via:v.how+' · front desk',ref:v.inv,inv:v.inv,st:'second',by:ME.name};PAY.unshift(t);render();toast('Recorded · waiting for a second admin',()=>{PAY.shift();render()})}})},true);

/* ── Staff pay: from the timetable ── */
const PAYRUN={status:'draft',month:'November 2026',by:null};
const payLines=t=>{const x=STAFF_X[t.id]||{};const cls=D.classes.filter(c=>c.teacher===t.name);const weeks=4;const L=cls.map(c=>[c.name+' · '+weeks+' × '+c.dur+' h',(c.mode==='online'?x.online:x.rate)*weeks*c.dur,c.mode]);if(t.id==='t2')L.push(['Cover · Guitar 2 (1 session)',x.rate,'cover']);if(t.id==='t1')L.push(['Recital rehearsal · 2 h',x.rate*2,'extra']);if(t.id==='t3')L.push(['Absent 1 session (covered)',-x.rate,'deduct']);return L};
const payTotal=t=>payLines(t).reduce((n,l)=>n+l[1],0);
const PAY_Q={};
COLL.staffpay={area:'Money',title:'Staff pay',search:'Search staff…',rows:()=>D.staff.filter(t=>t.kind==='Teacher').map(t=>({id:'sp-'+t.id,t,total:payTotal(t),lines:payLines(t)})),
 actions:'<span class="u-tag">'+PAYRUN.month+'</span>',
 stats:()=>{const r=COLL.staffpay.rows();return [['This run',naira(r.reduce((n,x)=>n+x.total,0)),r.length+' teachers',''],['Teaching hours',String(r.reduce((n,x)=>n+x.lines.filter(l=>l[1]>0&&!/rehearsal|Cover/.test(l[0])).length*4,0)),'From the timetable and registers',''],['Status',{draft:'Draft',approved:'Approved by '+(PAYRUN.by||''),paid:'Paid'}[PAYRUN.status],PAYRUN.status==='draft'?'Needs two admins':PAYRUN.status==='approved'?'Ready to pay':'Payslips sent',PAYRUN.status==='paid'?'ok':'']]},
 tabs:[['all','All','users',()=>true],['q','Queried','message-circle-question',r=>PAY_Q[r.t.id]]],chips:[],sorts:[['n','Name A–Z',(a,b)=>a.t.name.localeCompare(b.t.name)],['amt','Largest first',(a,b)=>b.total-a.total]],text:r=>r.t.name,
 cols:[['Teacher',r=>avt(r.t.name,r.t.role)],['Sessions',r=>'<span class="age">'+r.lines.length+' lines</span>','opt'],['Status',r=>PAY_Q[r.t.id]?dot('wait','Queried'):!cleared(r.t)?dot('bad','Vetting expired · on hold'):dot(PAYRUN.status==='paid'?'ok':'',{draft:'Draft',approved:'Approved',paid:'Paid'}[PAYRUN.status])],['Amount',r=>'<span class="age">'+naira(r.total)+'</span>','r']],
 panel:r=>({title:r.t.name,sub:PAYRUN.month+' · '+r.t.role,pills:[dot(PAYRUN.status==='paid'?'ok':'',{draft:'Draft',approved:'Approved',paid:'Paid'}[PAYRUN.status])],
  notes:[!cleared(r.t)?['bad','Pay is held until vetting is renewed.']:null,PAY_Q[r.t.id]?['wait','Queried: '+PAY_Q[r.t.id]]:null].filter(Boolean),
  groups:[{h:'Lines',rows:r.lines.map(l=>[l[0],(l[1]<0?'−':'')+naira(Math.abs(l[1]))]).concat([['Total',naira(r.total)]])},{h:'Rates',rows:[['Onsite',naira((STAFF_X[r.t.id]||{}).rate||0)+' an hour'],['Online',naira((STAFF_X[r.t.id]||{}).online||0)+' an hour']]}],
  actions:PAYRUN.status==='draft'?[['Approve the run','badge-check',1],['Query a line','message-circle-question'],['Download payslip','download']]:PAYRUN.status==='approved'?[['Mark the run paid','banknote',1],['Download payslip','download']]:[['Download payslip','download',1]]})};
SUB2COLL.staffpay='staffpay';
PACT.staffpay={
 'Approve the run':()=>Modal.open({title:'Approve '+PAYRUN.month,sub:naira(COLL.staffpay.rows().reduce((n,x)=>n+x.total,0))+' · '+COLL.staffpay.rows().length+' teachers',intro:'You’re the second admin: Tunde Bello prepared this run. Approving locks the lines.',fields:[{id:'ok',l:'I checked the lines against the registers',type:'choices',req:1,opts:[['y','Yes']],check:v=>v&&v.length?'':'Tick to confirm'}],submit:'Approve',onSave:()=>{PAYRUN.status='approved';PAYRUN.by=ME.name;render();toast(PAYRUN.month+' pay approved',()=>{PAYRUN.status='draft';PAYRUN.by=null;render()})}}),
 'Mark the run paid':()=>{PAYRUN.status='paid';render();toast('Marked paid · payslips sent to teachers’ portals',()=>{PAYRUN.status='approved';render()})},
 'Query a line':r=>Modal.open({title:'Query '+r.t.name+'’s pay',fields:[{id:'l',l:'Line',type:'select',req:1,opts:r.lines.map(l=>[l[0],l[0]])},{id:'m',l:'What’s wrong',type:'textarea',req:1}],submit:'Send query',onSave:v=>{PAY_Q[r.t.id]=v.l+' · '+v.m;render();toast('Query sent to Tunde Bello',()=>{delete PAY_Q[r.t.id];render()})}}),
 'Download payslip':r=>{const t=r.t,txt='MAM Academy · payslip\n'+t.name+' · '+PAYRUN.month+'\n\n'+r.lines.map(l=>l[0]+'\t'+naira(l[1])).join('\n')+'\n\nTotal\t'+naira(r.total);saveFile('payslip-'+t.name.split(' ').pop().toLowerCase()+'-nov-2026.txt',txt);toast('Payslip downloaded')}};

/* ── Safeguarding ── */
const CASES=[
 {id:'SG-08',child:'Zara Ahmed',level:'Low',st:'open',opened:D.d(-12),lead:'Ngozi Obi',what:'Said she felt unwell after being collected late twice; collection plan agreed with mum.',review:D.d(2),log:[[D.d(-12),'Concern raised by Ms Ruth Alabi'],[D.d(-11),'Call with Fatima Ahmed · collection plan agreed'],[D.d(-4),'Collected on time two Saturdays running']]},
 {id:'SG-07',child:'Kelechi Uba',level:'Medium',st:'closed',opened:D.d(-60),lead:'Ngozi Obi',what:'Bruising noticed on arm; explained by a sports injury, confirmed by school.',review:null,outcome:'No further action',log:[[D.d(-60),'Noticed by Mr Segun Ade'],[D.d(-59),'Spoke with Ada Uba'],[D.d(-55),'School confirmed the injury'],[D.d(-50),'Closed · no further action']]}];
const caseRows=()=>{const c=CASES.slice();const ch=STU.find(s=>s.name==='Chidi Okonkwo');if(ch&&(ch.flags||[]).some(f=>/SG-09/.test(f[1]))&&!c.some(x=>x.id==='SG-09'))CASES.unshift({id:'SG-09',child:'Chidi Okonkwo',level:'High',st:'open',opened:new Date(NOW),lead:'Ngozi Obi',what:'Mother reports an older student in Violin 2 pushed Chidi and took his phone after class.',review:D.d(1),log:[[new Date(NOW),'Opened from the Inbox by '+ME.name],[new Date(NOW),'Ngozi Obi told']]});return CASES};
COLL.safeguarding={area:'Compliance',title:'Safeguarding',search:'Search cases…',rows:caseRows,
 actions:'<button class="u-btn sm" data-sgnew>'+ic('plus')+'Record a concern</button>',
 stats:()=>[['Open cases',String(caseRows().filter(c=>c.st==='open').length),caseRows().filter(c=>c.st==='open'&&c.level==='High').length+' high','bad'],['Reviews due',String(caseRows().filter(c=>c.review&&c.review-NOW<3*864e5).length),'In the next 3 days',''],['Lead','Ngozi Obi','Deputy: Funmi Adeyemi','']],
 tabs:[['open','Open','shield-alert',c=>c.st==='open'],['closed','Closed','shield-check',c=>c.st==='closed']],chips:[['level','Level',c=>c.level]],sorts:[['opened','Newest first',(a,b)=>b.opened-a.opened]],text:c=>c.id+' '+c.child,
 cols:[['Case',c=>'<b class="mono">'+c.id+'</b><small class="sub2">'+esc(c.child)+'</small>'],['Level',c=>dot(c.level==='High'?'bad':c.level==='Medium'?'wait':'',c.level)],['Next review',c=>c.review?'<span class="mono">'+D.fd(c.review)+'</span>':'<span class="muted">'+esc(c.outcome||'—')+'</span>'],['Lead',c=>esc(c.lead),'r opt']],
 panel:c=>({title:c.id+' · '+c.child,sub:c.level+' · opened '+D.fd(c.opened),pills:[dot(c.st==='open'?(c.level==='High'?'bad':'wait'):'ok',c.st==='open'?'Open':'Closed')],notes:[['','Only the safeguarding lead, the deputy and the owner can see this case. Every view is logged.']],
  groups:[{h:'What happened',quote:c.what},{h:'Timeline',list:c.log.map(l=>({i:'dot',t:l[1],s:D.fd(l[0])}))}],
  actions:c.st==='open'?[['Add a note','pen-line',1],['Escalate','arrow-up-right'],['Close the case','shield-check'],['Open the student','user-round']]:[['Reopen','undo-2',1],['Open the student','user-round']]})};
SUB2COLL.safeguarding='safeguarding';
PACT.safeguarding={
 'Add a note':c=>Modal.open({title:'Add to '+c.id,fields:[{id:'n',l:'Note (facts, who, when)',type:'textarea',req:1}],submit:'Add',onSave:v=>{c.log.push([new Date(NOW),v.n]);render();toast('Added to '+c.id,()=>{c.log.pop();render()})}}),
 'Escalate':c=>Modal.open({title:'Escalate '+c.id,intro:'For a child at immediate risk call 112 first. This records who you referred to.',fields:[{id:'to',l:'Referred to',type:'select',req:1,opts:[['Lagos State DSVRT','Lagos State DSVRT (0813 796 0048)'],['Police','Police'],['Social welfare','Ministry of Youth and Social Development']]},{id:'n',l:'Notes',type:'textarea',req:1}],submit:'Record the referral',onSave:v=>{const was=c.level;c.level='High';c.log.push([new Date(NOW),'Referred to '+v.to+': '+v.n]);render();toast(c.id+' escalated to '+v.to,()=>{c.level=was;c.log.pop();render()})}}),
 'Close the case':c=>Modal.open({title:'Close '+c.id,fields:[{id:'o',l:'Outcome',type:'select',req:1,opts:[['No further action','No further action'],['Resolved with the family','Resolved with the family'],['Referred, closed here','Referred, closed here']]},{id:'n',l:'Closing note',type:'textarea',req:1}],submit:'Close the case',onSave:v=>{const was={st:c.st,review:c.review};c.st='closed';c.outcome=v.o;c.review=null;c.log.push([new Date(NOW),'Closed · '+v.o]);render();toast(c.id+' closed',()=>{Object.assign(c,was);c.log.pop();render()})}}),
 'Reopen':c=>{c.st='open';c.review=D.d(3);c.log.push([new Date(NOW),'Reopened']);render();toast(c.id+' reopened')},
 'Open the student':c=>{const s=STU.find(x=>x.name===c.child);if(s)location.hash='members/'+s.id;else toast(c.child+' isn’t a current student')}};
document.addEventListener('click',e=>{if(!e.target.closest('[data-sgnew]'))return;e.preventDefault();e.stopPropagation();Modal.open({title:'Record a concern',intro:'Write what you saw or were told, in the words used. Don’t investigate. The safeguarding lead is told straight away.',fields:[{id:'c',l:'Child',type:'select',req:1,opts:STU.map(s=>[s.name,s.name])},{id:'lv',l:'How urgent',type:'select',req:1,opts:[['Low','Low · keep an eye'],['Medium','Medium · talk to the family'],['High','High · a child may be at risk']]},{id:'w',l:'What happened',type:'textarea',req:1}],submit:'Record and tell Ngozi',onSave:v=>{const c={id:'SG-'+String(10+CASES.length).padStart(2,'0'),child:v.c,level:v.lv,st:'open',opened:new Date(NOW),lead:'Ngozi Obi',what:v.w,review:D.d(v.lv==='High'?1:5),log:[[new Date(NOW),'Recorded by '+ME.name]]};CASES.unshift(c);cs('safeguarding').sel=c.id;render();toast(c.id+' recorded · Ngozi Obi told',()=>{CASES.shift();render()})}})},true);

/* ── Vetting ── */
const CHECKS={t1:{police:'2027-03',sg:'L2 · 2026-02',fa:'2026-11',refs:2},t2:{police:'2027-08',sg:'L2 · 2025-09',fa:'2027-01',refs:2},t3:{police:'2026-12',sg:'L1 · 2025-06',fa:'—',refs:2},t4:{police:'—',sg:'—',fa:'—',refs:1},t5:{police:'2027-05',sg:'L1 · 2026-04',fa:'2026-09',refs:2},t6:{police:'2027-01',sg:'L3 · 2026-01',fa:'2027-02',refs:2},t7:{police:'2027-09',sg:'L1 · 2026-07',fa:'—',refs:2}};
const expSoon=ym=>ym&&ym!=='—'&&(new Date(ym+'-28')-NOW)<60*864e5;
COLL.vetting={area:'Compliance',title:'Vetting',search:'Search staff…',rows:()=>D.staff.map(t=>({id:'vt-'+t.id,t,c:CHECKS[t.id]})),
 actions:'<button class="u-btn sm" data-ddo="vetadd">'+ic('plus')+'Record a check</button>',
 stats:()=>{const r=COLL.vetting.rows();return [['Cleared',r.filter(x=>cleared(x.t)).length+' of '+r.length,'Can be timetabled','ok'],['Expiring',String(r.filter(x=>expSoon(x.c.police)).length),'Police check in 60 days','wait'],['Not cleared',String(r.filter(x=>!cleared(x.t)).length),'Can’t teach until done','bad']]},
 tabs:[['all','All','users',()=>true],['act','Needs action','triangle-alert',x=>!cleared(x.t)||expSoon(x.c.police)||x.c.refs<2]],chips:[['kind','Role',x=>x.t.kind]],sorts:[['exp','Expiring first',(a,b)=>(a.t.expires||'0').localeCompare(b.t.expires||'0')]],text:x=>x.t.name,
 cols:[['Person',x=>avt(x.t.name,x.t.role)],['Police check',x=>x.c.police==='—'?dot('bad','Missing'):expSoon(x.c.police)?dot('wait','Expires '+x.c.police):dot('ok','Until '+x.c.police)],['Safeguarding training',x=>x.c.sg==='—'?dot('bad','None'):esc(x.c.sg),'opt'],['References',x=>x.c.refs<2?dot('bad',x.c.refs+' of 2'):'<span class="age">2 of 2</span>','opt'],['Cleared',x=>cleared(x.t)?dot('ok','Yes'):dot('bad','No'),'r']],
 panel:x=>({title:x.t.name,sub:x.t.role,pills:[cleared(x.t)?dot('ok','Cleared to teach'):dot('bad','Not cleared')],notes:[!cleared(x.t)?['bad','Not cleared: classes taught by '+x.t.name.split(' ').pop()+' show a warning on the timetable and pay is held.']:expSoon(x.c.police)?['wait','Police check expires '+x.c.police+'. Start the renewal now; it takes about 4 weeks.']:null].filter(Boolean),
  groups:[{h:'Checks',rows:[['Police check',x.c.police==='—'?'Missing':'Valid until '+x.c.police],['Safeguarding training',x.c.sg],['First aid',x.c.fa],['References',x.c.refs+' of 2'],['ID and right to work','Seen']]},{h:'Teaches',rows:D.classes.filter(c=>c.teacher===x.t.name).map(c=>[c.name,c.day+' '+hh(c.hour)])}].filter(g=>g.rows.length),
  actions:[[!cleared(x.t)||expSoon(x.c.police)?'Request a renewal':'Record a check','shield-check',1],['Record a check','clipboard-plus'],['Chase a reference','mail']].filter((a,i,arr)=>arr.findIndex(b=>b[0]===a[0])===i)})};
SUB2COLL.vetting='vetting';
const recCheck=x=>Modal.open({title:'Record a check · '+x.t.name,fields:[{id:'k',l:'Check',type:'select',req:1,opts:[['police','Police check'],['sg','Safeguarding training'],['fa','First aid'],['refs','Reference received']]},{id:'until',l:'Valid until (YYYY-MM)',req:1,v:'2029-12',check:v=>/^\d{4}-\d{2}$/.test(v)&&new Date(v+'-28')>NOW?'':'A future month, like 2029-12'}],submit:'Save',onSave:v=>{const c=x.c,was=JSON.stringify(c),wasT={v:x.t.vetted,e:x.t.expires};if(v.k==='refs')c.refs=Math.min(2,c.refs+1);else if(v.k==='sg')c.sg='L1 · '+v.until;else c[v.k]=v.until;if(v.k==='police'){x.t.expires=v.until}if(c.police!=='—'&&c.refs>=2&&c.sg!=='—'){x.t.vetted=true}render();toast(cleared(x.t)?x.t.name+' is cleared to teach':'Saved · '+x.t.name+' still needs '+[c.police==='—'?'a police check':null,c.refs<2?'a reference':null,c.sg==='—'?'safeguarding training':null].filter(Boolean).join(' and '),()=>{Object.assign(x.c,JSON.parse(was));x.t.vetted=wasT.v;x.t.expires=wasT.e;render()})}});
PACT.vetting={'Record a check':recCheck,'Request a renewal':x=>toast('Renewal link sent to '+x.t.name+' · the police check takes about 4 weeks'),'Chase a reference':x=>toast('Reminder sent to '+x.t.name+'’s referee')};
MENUS.vetadd=()=>({title:'Record a check for',width:280,items:D.staff.map(t=>({id:t.id,label:t.name,desc:t.role,icon:'user-round'})),onPick:id=>recCheck({t:D.staff.find(t=>t.id===id),c:CHECKS[id]})});

/* ── Data protection ── */
const DPR=[
 {id:'DP-04',kind:'Access',who:'Ibrahim Hassan',about:'Hassan family',got:D.d(-24),st:'open',note:'Asked for everything held on Zainab, including teacher notes.'},
 {id:'DP-05',kind:'Correction',who:'Chioma Eze',about:'Ngozi Eze',got:D.d(-3),st:'open',note:'Date of birth wrong on the record (12 not 21 March).'},
 {id:'DP-03',kind:'Deletion',who:'Former family (Okafor)',about:'Okafor family',got:D.d(-45),st:'done',note:'Left in 2023; deleted except invoices kept 6 years for tax.'}];
COLL.data={area:'Compliance',title:'Data protection',search:'Search requests…',rows:()=>DPR,
 actions:'<span class="u-tag">NDPA 2023</span>',
 stats:()=>{const m=STU.filter(s=>s.consent&&s.consent.media).length;return [['Open requests',String(DPR.filter(r=>r.st==='open').length),'Answer within 30 days',''],['Photo consent',(m||7)+' of '+STU.length,'Others are never shown in photos',''],['Kept after leaving','6 years','Invoices only; the rest is deleted','']]},
 tabs:[['open','Open','inbox',r=>r.st==='open'],['done','Done','circle-check',r=>r.st==='done']],chips:[['kind','Kind',r=>r.kind]],sorts:[['got','Due first',(a,b)=>a.got-b.got]],text:r=>r.id+' '+r.who+' '+r.about,
 cols:[['Request',r=>'<b>'+esc(r.kind)+' · '+esc(r.about)+'</b><small class="sub2">'+r.id+' · from '+esc(r.who)+'</small>'],['Due',r=>{const left=30-Math.round((NOW-r.got)/864e5);return r.st==='done'?dot('ok','Done'):dot(left<=7?'bad':'',left+' days left')}],['Received',r=>'<span class="age">'+D.fd(r.got)+'</span>','r opt']],
 panel:r=>({title:r.kind+' request · '+r.about,sub:r.id+' · received '+D.fd(r.got),pills:[r.st==='done'?dot('ok','Done'):dot(30-Math.round((NOW-r.got)/864e5)<=7?'bad':'wait','Due '+D.fd(new Date(+r.got+30*864e5)))],notes:[['',r.note]],
  groups:[{h:'What we hold',rows:[['Records','Student, family, invoices, attendance, messages'],['Teacher notes','Included in access requests'],['Safeguarding','Withheld where sharing could put a child at risk']]}],
  actions:r.st==='done'?[['Download what was sent','download',1]]:r.kind==='Access'?[['Export the data','download',1],['Mark complete','check'],['Extend by 30 days','calendar-plus']]:r.kind==='Correction'?[['Correct the record','pen-line',1],['Mark complete','check']]:[['Mark complete','check',1]]})};
SUB2COLL.data='data';
PACT.data={'Export the data':r=>{const f=D.fams.find(x=>x.name===r.about);const s=STU.filter(x=>x.fam===(f&&f.id));const blob={family:f,students:s.map(x=>({name:x.name,classes:x.classes.map(c=>clsById(c)?.name),attendance:x.att})),invoices:D.inv.filter(v=>v.fam===(f&&f.id))};saveFile(r.id+'-export.json',JSON.stringify(blob,null,2));toast('Exported · check it before you send it')},
 'Mark complete':r=>{r.st='done';render();toast(r.id+' complete',()=>{r.st='open';render()})},
 'Extend by 30 days':r=>Modal.open({title:'Extend '+r.id,intro:'Allowed once, for complex requests. The family is told why.',fields:[{id:'w',l:'Why',type:'textarea',req:1}],submit:'Extend',onSave:()=>{r.got=new Date(+r.got+30*864e5);render();toast('Extended · the family was told')}}),
 'Correct the record':r=>{const s=STU.find(x=>x.name===r.about);if(s)location.hash='members/'+s.id;toast('Opened '+r.about+'’s record · use Edit on Details')},
 'Download what was sent':r=>toast('Downloaded the export sent on '+D.fd(new Date(+r.got+20*864e5)))};

/* ── Audit log: every action in the console lands here ── */
const AUDIT=[[D.d(-1,16),'Tunde Bello','Payments','Matched TR-306 to INV-2073'],[D.d(-1,11),'Aisha Musa','Admissions','Booked an assessment for Grace Etim'],[D.d(-2,14),'Kemi Okoro','Payments','Matched TR-313 to INV-2071 · sent for a second check'],[D.d(-3,10),'Ngozi Obi','Safeguarding','Viewed SG-08'],[D.d(-4,9),'Funmi Adeyemi','People','Changed Zara Ahmed’s collection list'],[D.d(-6,15),'Tunde Bello','Staff pay','Prepared November pay run']].map((x,i)=>({id:'au'+i,at:x[0],by:x[1],area:x[2],what:x[3]}));
const toastAU=toast;toast=function(msg,undo){if(undo&&!/^(Nothing|Nobody|You matched|Choose)/.test(msg)){const page=location.hash.slice(1).split('/')[0]||'overview';AUDIT.unshift({id:'au'+(AUDIT.length+100),at:new Date(),by:ME.name,area:labelOf(page)==='inbox'?'Inbox':labelOf(page),what:msg})}return toastAU(msg,undo)};
COLL.audit={area:'Compliance',title:'Audit log',search:'Search what was done…',rows:()=>AUDIT,
 actions:'<button class="lk" data-audexp>'+ic('download')+'Export CSV</button>',
 tabs:[['all','Everything','scroll-text',()=>true],['money','Money','wallet',r=>/Payments|Staff pay|Invoices|Price/.test(r.area)],['people','People and safeguarding','shield',r=>/People|Safeguarding|Students|Vetting|Admissions/.test(r.area)]],chips:[['by','Who',r=>r.by],['area','Where',r=>r.area]],sorts:[['at','Newest first',(a,b)=>b.at-a.at]],text:r=>r.what+' '+r.by,
 cols:[['What',r=>'<b>'+esc(r.what)+'</b>'],['Who',r=>avt(r.by,r.area)],['When',r=>'<span class="age">'+D.fd(r.at)+' · '+r.at.toTimeString().slice(0,5)+'</span>','r']],
 panel:r=>({title:r.what,sub:r.by+' · '+D.fd(r.at),pills:[],notes:[],groups:[{h:'Details',rows:[['Who',r.by],['Where',r.area],['When',r.at.toLocaleString('en-GB')],['From','Admin console · Lagos']]}],actions:[]})};
SUB2COLL.audit='audit';
document.addEventListener('click',e=>{if(!e.target.closest('[data-audexp]'))return;e.preventDefault();e.stopPropagation();const csv='when,who,where,what\n'+AUDIT.map(r=>[r.at.toISOString(),r.by,r.area,'"'+r.what.replace(/"/g,'""')+'"'].join(',')).join('\n');saveFile('mam-audit-log.csv',csv);toastAU('Exported '+pl(AUDIT.length,'entry','entries'))},true);
