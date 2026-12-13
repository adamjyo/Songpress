(function(){
var LEAF=((document.currentScript&&document.currentScript.src)||'').replace(/notes\.js.*$/,'vendor/leaflet/'); // Leaflet ships with SongPress
var root=document.getElementById('spn');if(!root)return;
var D=JSON.parse(document.getElementById('spn-data').textContent),notes=D.notes;
var $=function(i){return document.getElementById(i)};
var cur=null,tag='',q='',asc=false,sel={},selMode=false,busy=false,again=false,timer=null,dirty=false,showPrev=false;
var MON=['January','February','March','April','May','June','July','August','September','October','November','December'],DOW=['SUN','MON','TUE','WED','THU','FRI','SAT'];
function esc(s){return String(s==null?'':s).replace(/[&<>"]/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]})}
function pd(d){var m=/^(\d{4})-(\d{2})-(\d{2})/.exec(d||'');return m?new Date(Date.UTC(+m[1],+m[2]-1,+m[3])):null}
function longDate(d){var x=pd(d);return x?MON[x.getUTCMonth()]+' '+x.getUTCDate()+', '+x.getUTCFullYear():''}
function head(n){return (n.title||'').trim()||longDate(n.date)||'Untitled'}
function prose(t){return String(t||'').replace(/```[\s\S]*?```/g,' ')}
function tagsOf(n){if(n.slim)return n.tags||[];if(n._ts===n.notes)return n._t;var o={};prose(n.notes).replace(/(^|[\s(])#([A-Za-z][A-Za-z0-9\/_-]*)/g,function(_,a,t){o[t.toLowerCase()]=t});n._ts=n.notes;n._t=Object.keys(o);return n._t}
function preview(n){if(n.slim)return n.pv||'';return prose(String(n.notes||'').slice(0,600)).replace(/[#*_>`\[\]]/g,'').replace(/\s+/g,' ').trim().slice(0,240)}
var day='',calY=0,calM=0;
function two(x){return (x<10?'0':'')+x}
function renderCal(){var c=$('spn-cal');if(!c)return;if(!calY){var b0=pd(cur&&cur.date)||new Date();calY=b0.getUTCFullYear();calM=b0.getUTCMonth()}
 var has={};notes.forEach(function(n){if(!n.archived&&n.date)has[String(n.date).slice(0,10)]=1});
 var first=new Date(Date.UTC(calY,calM,1)).getUTCDay(),dim=new Date(Date.UTC(calY,calM+1,0)).getUTCDate(),h='<div class="spn-calh"><button type="button" data-m="-1" aria-label="Previous month">‹</button><b>'+MON[calM].slice(0,3)+' '+calY+'</b><button type="button" data-m="1" aria-label="Next month">›</button></div><div class="spn-calg">',i;
 ['S','M','T','W','T','F','S'].forEach(function(x){h+='<i>'+x+'</i>'});
 for(i=0;i<first;i++)h+='<span></span>';
 for(i=1;i<=dim;i++){var k=calY+'-'+two(calM+1)+'-'+two(i);h+='<button type="button" data-d="'+k+'" class="'+(has[k]?'has ':'')+(day===k?'on':'')+'">'+i+'</button>'}
 c.innerHTML=h+'</div>'}
function visible(){
 var k=q.toLowerCase();
 var r=notes.filter(function(n){
  if(tag==='@arch')return n.archived;
  if(n.archived)return false;
  if(tag==='@pin'&&!n.pinned)return false;
  if(tag&&tag.charAt(0)!=='@'&&tagsOf(n).indexOf(tag)<0)return false;
  if(day&&String(n.date||'').slice(0,10)!==day)return false;
  if(k&&(n.title+' '+(n.slim?n.pv:n.notes)+' '+n.place+' '+n.authors).toLowerCase().indexOf(k)<0&&!(FQ===k&&FS[n.id]))return false;
  return true});
 r.sort(function(a,b){if(a.pinned!==b.pinned)return b.pinned-a.pinned;var c=(a.date<b.date?-1:a.date>b.date?1:0)||(a.id-b.id);return asc?c:-c});
 return r}
function renderTags(){
 var all={},pins=0,arch=0;
 notes.forEach(function(n){if(n.archived){arch++;return}if(n.pinned)pins++;tagsOf(n).forEach(function(t){all[t.toLowerCase()]=t})});
 var h='<h3>#\'s</h3>';
 function b(k,l,on){return '<button type="button" class="spn-tag'+(on?' on':'')+'" data-tag="'+esc(k)+'">'+esc(l)+'</button>'}
 h+=b('','All',!tag);
 if(pins)h+=b('@pin','Pinned',tag==='@pin');
 Object.keys(all).sort().forEach(function(k){h+=b(k,'#'+all[k],tag===k)});
 if(arch)h+=b('@arch','Archived',tag==='@arch');
 $('spn-tags').innerHTML=h}
var LIM=150,lk='',FQ='',FS={},fT=null,want=0;
function renderList(){
 var r=visible(),h='',key=q+'|'+tag+'|'+day+'|'+(asc?1:0);if(key!==lk){lk=key;LIM=150}var total=r.length;r=r.slice(0,LIM);
 r.forEach(function(n){
  var x=pd(n.date);
  h+='<div class="spn-row'+(cur&&cur.id===n.id?' on':'')+(sel[n.id]?' sel':'')+'" data-id="'+n.id+'"><span class="spn-date"><b>'+(x?DOW[x.getUTCDay()]:'')+'</b><em>'+(x?x.getUTCDate():'')+'</em><small>'+(x?x.getUTCFullYear():'')+'</small></span><span class="spn-info2"><span class="spn-t">'+(n.pinned?'★ ':'')+esc(head(n))+'</span><span class="spn-p">'+esc(preview(n))+'</span></span></div>'});
 var nsel=Object.keys(sel).length;if(selMode)h='<div class="spn-selbar" style="padding:8px 10px;position:sticky;top:0;background:inherit"><button type="button" class="spe-btn" data-delsel="1"'+(nsel?'':' disabled')+'>Delete '+nsel+' selected</button> <button type="button" class="spe-btn" data-allsel="1">Select all shown</button></div>'+h;
 if(total>r.length)h+='<button type="button" class="spe-btn" data-more="1" style="margin:10px">Show more ('+(total-r.length)+' left)</button>';
 $('spn-list').innerHTML=h||'<p class="spn-empty">No notes here.</p>';renderCal()}
function setStatus(s){$('spn-status').textContent=s||''}
function mark(id){try{var u=new URL(location.href);if(id)u.searchParams.set('note',id);else u.searchParams.delete('note');var k=q.trim();if(k)u.searchParams.set('nq',k);else u.searchParams.delete('nq');history.replaceState(null,'',u)}catch(e){}}
function gone(id,msg){ // the note asked for no longer exists: drop it, clear it from the address, and show the list with the first note
 notes=notes.filter(function(x){return x.id!==id});try{var u=new URL(location.href);u.searchParams.delete('note');history.replaceState(null,'',u)}catch(e){}
 renderTags();var v=visible();want=0;if(v[0])fill(v[0]);else{fill(blank());renderList()}setStatus(msg||'That note is gone.')}
function fill(n){
 want=n.id||0;mark(want);
 if(n.slim){setStatus('Opening…');var w0=n.id;post({op:'get',entry_id:w0}).then(function(r){if(want!==w0)return;if(r.ok){fill(merge(r.note));setStatus('')}else{gone(w0,r.error)}}).catch(function(){setStatus('Could not reach the server');renderList()});return}
 cur=n;pos=(n.lat!==''&&n.lat!=null&&n.lng!=='')?{lat:+n.lat,lng:+n.lng}:null;
 $('spn-title').value=n.title||'';AL=[];$('spn-body').value=toDisp(n.notes||'');
 $('spn-f-date').value=n.date||D.today;$('spn-f-created').value=n.created||'';
 $('spn-f-place').value=n.place||'';$('spn-f-authors').value=n.authors||'';
 $('spn-f-key').value=n.key||'';$('spn-f-tempo').value=n.tempo||'';$('spn-f-kind').value=n.kind||'day';
 dirty=false;setStatus('');
 root.querySelector('[data-t=pin]').classList.toggle('on',!!n.pinned);
 root.querySelector('[data-t=arch]').classList.toggle('on',!!n.archived);
 sizeBody();showPrev=false;$('spn-prev').hidden=true;$('spn-body').hidden=false;
 songs();renderList();chips();showPos();$('spn-hist').hidden=true}
function blank(){return {id:0,date:D.today,kind:'day',title:'',notes:'',place:'',key:'',tempo:'',authors:'',lat:'',lng:'',created:'',pinned:0,archived:0}}
function sizeBody(){var t=$('spn-body');t.style.height='auto';t.style.height=Math.max(t.scrollHeight,300)+'px';if(typeof auds==='function')auds()}
function post(f,sig){
 var fd=new FormData();fd.append('action','songpress_journal_ajax');fd.append('_wpnonce',D.nonce);
 Object.keys(f).forEach(function(k){fd.append(k,f[k])});
 return fetch(D.ajax,{method:'POST',body:fd,credentials:'same-origin',signal:sig}).then(function(r){return r.json()})}
var PF={},fCtl=null;
/* Read a note ahead of the click: pointing at a row starts fetching it, so by the time it is clicked it is usually already here. */
function prefetch(id){var n=notes.find(function(x){return x.id===id});if(!n||!n.slim||PF[id])return;PF[id]=1;post({op:'get',entry_id:id}).then(function(r){if(r.ok){var i=notes.findIndex(function(x){return x.id===id});if(i>=0&&notes[i].slim&&!(cur&&cur.id===id&&dirty))notes[i]=r.note}delete PF[id]}).catch(function(){delete PF[id]})}
function collect(){return {op:'save',entry_id:cur?cur.id:0,title:$('spn-title').value,notes:toRaw($('spn-body').value),log_date:$('spn-f-date').value,created_at:$('spn-f-created').value,place:$('spn-f-place').value,authors:$('spn-f-authors').value,song_key:$('spn-f-key').value,tempo:$('spn-f-tempo').value,kind:$('spn-f-kind').value,lat:pos?pos.lat:'',lng:pos?pos.lng:''}}
function merge(n){
 var i=notes.findIndex(function(x){return x.id===n.id});
 if(i<0)notes.unshift(n);else notes[i]=n;return n}
var edits=0;
function save(quiet){
 if(busy){again=true;return Promise.resolve()}
 var f=collect();if(!f.title.trim()&&!f.notes.trim()&&!f.entry_id)return Promise.resolve();
 busy=true;again=false;var mark=edits;setStatus('Saving…');
 return post(f).then(function(r){busy=false;
  if(!r.ok){setStatus(r.error||'Could not save');return}
  var n=merge(r.note);cur=n;dirty=(edits!==mark);renderTags();renderList();songs();
  if(dirty||again){again=false;clearTimeout(timer);timer=setTimeout(function(){if(dirty)save(true)},300);setStatus('Saving…');return}
  setStatus('Saved');setTimeout(function(){if(!dirty)setStatus('')},1500)
 }).catch(function(){busy=false;setStatus('Could not save. Retrying…');clearTimeout(timer);timer=setTimeout(function(){if(dirty)save(true)},4000)})}
function touch(){edits++;dirty=true;setStatus('');clearTimeout(timer);timer=setTimeout(function(){if(dirty)save(true)},700)}
function flush(){if(!dirty||busy)return;var f=collect();if(!f.title.trim()&&!f.notes.trim()&&!f.entry_id)return;var fd=new FormData();fd.append('action','songpress_journal_ajax');fd.append('_wpnonce',D.nonce);Object.keys(f).forEach(function(k){fd.append(k,f[k])});try{navigator.sendBeacon(D.ajax,fd)}catch(e){}}
document.addEventListener('visibilitychange',function(){if(document.visibilityState==='hidden')flush()});window.addEventListener('pagehide',flush);
function songs(){
 var box=$('spn-songs'),t=($('spn-title').value+'\n'+$('spn-body').value);
 if(!/[\^#]\d{3,5}/.test(t)){box.innerHTML='<small>None</small>';return}
 post({op:'songs',text:t}).then(function(r){
  box.innerHTML=(r.songs&&r.songs.length)?r.songs.map(function(s){return '<a href="'+esc(s.url)+'"><b>'+esc(s.serial)+'</b> '+esc(s.title)+'</a>'}).join(''):'<small>None</small>'})}
function wrap(a,b,ph){
 var t=$('spn-body'),s=t.selectionStart,e=t.selectionEnd,v=t.value,m=v.slice(s,e)||ph||'';
 t.value=v.slice(0,s)+a+m+b+v.slice(e);t.focus();t.selectionStart=s+a.length;t.selectionEnd=s+a.length+m.length;sizeBody();touch()}
function lineStart(p){var t=$('spn-body'),v=t.value,s=t.selectionStart,ls=v.lastIndexOf('\n',s-1)+1;t.value=v.slice(0,ls)+p+v.slice(ls);t.focus();t.selectionStart=t.selectionEnd=s+p.length;sizeBody();touch()}
function md(t){
 var s=esc(String(t).replace(/(\[[^\]\n]*\])[ \t]*\n[ \t]*\(/g,'$1(')),out=[],inCode=false,inList=false;
 s.split('\n').forEach(function(l){
  if(/^```/.test(l)){out.push(inCode?'</pre>':'<pre class="spn-cp">');inCode=!inCode;return}
  if(inCode){out.push(l);return}
  var li=/^\s*[-*•]\s+(.*)/.exec(l);
  if(li){if(!inList){out.push('<ul>');inList=true}out.push('<li>'+inl(li[1])+'</li>');return}
  if(inList){out.push('</ul>');inList=false}
  var h=/^(#{1,3})\s+(.*)/.exec(l);
  if(h){out.push('<h'+h[1].length+'>'+inl(h[2])+'</h'+h[1].length+'>');return}
  out.push(l.trim()?'<p>'+inl(l)+'</p>':'')});
 if(inList)out.push('</ul>');if(inCode)out.push('</pre>');
 return out.join('\n')}
function inl(s){
 return s.replace(/\[(♪\s*)?([^\]]*)\]\s*\((https?:[^)\s]+)\)/g,function(m,n,t,u){return (n||isAud(u))?'<span class="spn-aui"><span>♪ '+(t||'Audio')+'</span><audio controls preload="none" src="'+u+'"></audio></span>':m})
  .replace(/!\[([^\]]*)\]\((https?:[^)\s]+)\)/g,'<img src="$2" alt="$1">')
  .replace(/\[([^\]]+)\]\((https?:[^)\s]+)\)/g,'<a href="$2" target="_blank" rel="noopener">$1</a>')
  .replace(/\*\*([^*]+)\*\*/g,'<b>$1</b>').replace(/(^|[\s(])\*([^*]+)\*/g,'$1<i>$2</i>')
  .replace(/(^|[\s(])#([A-Za-z][A-Za-z0-9\/_-]*)/g,'$1<span class="spn-hash">#$2</span>')
  .replace(/([\^#])(\d{3,5}(?:-\d{1,2})?)/g,'<span class="spn-hash">$1$2</span>')}

var pos=null,lmap=null,lmark=null,lload=null;
function chips(){var a=$('spn-f-authors').value.split(',').map(function(x){return x.trim()}).filter(Boolean);$('spn-chips').innerHTML=a.map(function(x){return '<button type="button" class="spn-chip" data-au="'+esc(x)+'">'+esc(x)+'</button>'}).join('');
 var seen={};notes.forEach(function(n){String(n.authors||'').split(',').forEach(function(x){x=x.trim();if(x)seen[x]=1})});$('spn-authors').innerHTML=Object.keys(seen).sort().map(function(x){return '<option value="'+esc(x)+'">'}).join('')}
$('spn-chips').addEventListener('click',function(e){var b=e.target.closest('[data-au]');if(!b)return;q=b.getAttribute('data-au');$('spn-search').value=q;tag='';renderTags();renderList()});
$('spn-f-authors').addEventListener('input',chips);
function showPos(){$('spn-pos-txt').textContent=pos?pos.lat.toFixed(4)+', '+pos.lng.toFixed(4):'No position';if(lmap){if(pos){lmark.setLatLng([pos.lat,pos.lng]);lmark.addTo(lmap);lmap.setView([pos.lat,pos.lng],Math.max(lmap.getZoom(),10))}else lmark.remove()}}
function loadMap(){return lload||(lload=new Promise(function(res,rej){if(window.L){res();return}var c=document.createElement('link');c.rel='stylesheet';c.href=LEAF+'leaflet.css';document.head.appendChild(c);var s=document.createElement('script');s.src=LEAF+'leaflet.js';s.onload=res;s.onerror=function(){lload=null;rej()};document.head.appendChild(s)}))}
function openMap(){$('spn-map').hidden=false;loadMap().then(function(){if(!lmap){lmap=L.map('spn-map').setView(pos?[pos.lat,pos.lng]:[39,-98],pos?10:3);L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png',{maxZoom:18,attribution:'&copy; OpenStreetMap'}).addTo(lmap);lmark=L.marker([0,0]);lmap.on('click',function(e){pos={lat:e.latlng.lat,lng:e.latlng.lng};showPos();touch()})}showPos();setTimeout(function(){lmap.invalidateSize()},50)},function(){setStatus('The map could not load')})}
$('spn-pos-clear').addEventListener('click',function(e){e.preventDefault();pos=null;showPos();touch()});
$('spn-pos-here').addEventListener('click',function(e){e.preventDefault();if(!navigator.geolocation){setStatus('Location is not available here');return}navigator.geolocation.getCurrentPosition(function(p){pos={lat:p.coords.latitude,lng:p.coords.longitude};showPos();touch()},function(){setStatus('Location was not shared')})});
$('spn-hist-show').addEventListener('click',function(e){e.preventDefault();var h=$('spn-hist');if(!h.hidden){h.hidden=true;return}
 if(!cur||!cur.id){h.hidden=false;h.innerHTML='<em>Save the note first.</em>';return}
 post({op:'versions',entry_id:cur.id}).then(function(r){h.hidden=false;if(!r.versions||!r.versions.length){h.innerHTML='<em>No earlier versions yet. One is kept each time you change a note (at most every five minutes).</em>';return}
  h.innerHTML=r.versions.map(function(v,i){return '<div class="spn-ver"><span>'+esc(longDate(v.at)+' '+v.at.slice(11))+'<small>'+esc((v.title||v.notes).replace(/\s+/g,' ').slice(0,60))+'</small></span><button type="button" data-v="'+i+'">Restore</button></div>'}).join('');
  h.onclick=function(ev){var b=ev.target.closest('[data-v]');if(!b)return;var v=r.versions[+b.getAttribute('data-v')];$('spn-title').value=v.title;AL=[];$('spn-body').value=toDisp(v.notes);sizeBody();touch();setStatus('Restored. The version you replaced is kept too.')}})});
function upload(file,kind){if(!D.canup){setStatus('You cannot upload files');return Promise.resolve()}setStatus('Uploading '+file.name+'…');var fd=new FormData();fd.append('action','songpress_upload');fd.append('nonce',D.upnon);fd.append('file',file);fd.append('allow_pdf','1');
 return fetch(D.aj,{method:'POST',body:fd,credentials:'same-origin'}).then(function(r){return r.json()}).then(function(j){if(!j.success){setStatus((j.data&&j.data.message)||'Upload failed');return}setStatus('');var nm=file.name.replace(/\.[^.]+$/,'');if(kind==='img')addMedia(j.data.field==='pdf'?'p':'i',j.data.field==='pdf'?file.name:nm,j.data.url);else addAud(nm,j.data.url)}).catch(function(){setStatus('Upload failed')})}
function pickFile(kind,accept){var i=document.createElement('input');i.type='file';i.accept=accept;i.multiple=true;i.onchange=function(){if(i.files.length)dropFiles(i.files)};i.click()}
function caretXY(t,pos){var d=document.createElement('div'),c=getComputedStyle(t),p=['fontFamily','fontSize','fontWeight','lineHeight','letterSpacing','paddingTop','paddingRight','paddingBottom','paddingLeft','borderTopWidth','borderLeftWidth','boxSizing','whiteSpace','wordWrap','overflowWrap','tabSize'];p.forEach(function(k){d.style[k]=c[k]});d.style.position='absolute';d.style.visibility='hidden';d.style.top='0';d.style.left='-9999px';d.style.width=t.clientWidth+'px';d.style.whiteSpace='pre-wrap';d.style.wordWrap='break-word';d.textContent=t.value.slice(0,pos==null?t.selectionStart:pos);var m=document.createElement('span');m.textContent='\u200b';d.appendChild(m);document.body.appendChild(d);var r={x:m.offsetLeft,y:m.offsetTop,h:parseFloat(c.lineHeight)||m.offsetHeight||24};d.remove();return r}
function placeBox(){var t=$('spn-body'),b=$('spn-audbox'),xy=caretXY(t),w=Math.min(420,t.clientWidth),l=Math.max(0,Math.min(xy.x,t.clientWidth-w));b.style.width=w+'px';b.style.left=(t.offsetLeft+l)+'px';b.style.top=(t.offsetTop+xy.y+xy.h-t.scrollTop+4)+'px'}
function isAud(u){return /\.(mp3|wav|m4a|aac|ogg|oga|flac)(\?|#|$)/i.test(u)}
var AL=[],TOK=/\[([♪▣▤])(?: ([^\]\n]*))?\]⟦(\d+)⟧([ ]?\n{0,8})/g;
var MK={a:'♪',i:'▣',p:'▤'},PAD={a:'\n',i:'\n\n\n\n',p:'\n\n\n\n'},AT={},AN={};
function kindOfLink(bang,mk,u){if(mk)return mk.charAt(0)==='♪'?'a':mk.charAt(0)==='▣'?'i':'p';if(bang)return 'i';if(isAud(u))return 'a';if(/\.pdf(\?|#|$)/i.test(u))return 'p';return ''}
function toDisp(t){t=String(t);var re=/(!?)\[([♪▣▤]\s*)?([^\]]*)\]\s*\((https?:[^)\s]+)\)(\n{0,2})/g,m,ms=[],out='',last=0,i,c,nx,id,gn;
 while((m=re.exec(t))){var k=kindOfLink(m[1],m[2],m[4]);if(k)ms.push({m:m,k:k,s:m.index,e:m.index+m[0].length})}
 for(i=0;i<ms.length;i++){c=ms[i];nx=ms[i+1];out+=t.slice(last,c.s);last=c.e;AL.push(c.m[4]);id=AL.length-1;AT[id]=c.k;
  if(c.k==='a'){out+='['+MK.a+' '+c.m[3].replace(/\n/g,' ')+']⟦'+id+'⟧'+PAD.a+c.m[5];continue}
  AN[id]=c.m[3].replace(/\n/g,' ');gn=nx&&nx.k!=='a'&&!/\S/.test(t.slice(c.e,nx.s));
  out+='['+MK[c.k]+']⟦'+id+'⟧'+(gn?' ':PAD[c.k]);if(gn)last=nx.s}
 return out+t.slice(last)}
function toRaw(t){return String(t).replace(TOK,function(m,mk,x,k,pad){if(!AL[+k])return m;var ty=AT[+k]||'a';if(ty==='a')return '[♪ '+(x||'')+']('+AL[+k]+')'+(pad.charAt(0)==='\n'?pad.slice(1):pad);return (ty==='i'?'!':'')+'['+(AN[+k]!=null?AN[+k]:(x||''))+']('+AL[+k]+')\n\n'})}
function audLinks(t){var r=/\[([♪▣▤])(?: ([^\]\n]*))?\]⟦(\d+)⟧([ ]?\n{0,8})/g,m,o=[],e,ty;t=String(t);while((m=r.exec(t)))if(AL[+m[3]]){ty=AT[+m[3]]||'a';e=m.index+m[0].length-(ty==='a'?Math.max(0,m[4].length-1):0);o.push([ty==='a'?(m[2]||''):(AN[+m[3]]!=null?AN[+m[3]]:(m[2]||'')),AL[+m[3]],m.index,e,+m[3],ty])}return o}
var audKey='',pdfP=null;
function loadPdfJs(){return pdfP||(pdfP=new Promise(function(res,rej){if(window.pdfjsLib){res(window.pdfjsLib);return}var s=document.createElement('script');s.src='https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js';s.onload=function(){try{window.pdfjsLib.GlobalWorkerOptions.workerSrc='https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js'}catch(e){}res(window.pdfjsLib)};s.onerror=function(){pdfP=null;rej()};document.head.appendChild(s)}))}
function pdfThumbs(root){var cs=root.querySelectorAll('canvas.spn-pdfc');if(!cs.length)return;var no=function(c){if(c.parentNode)c.parentNode.innerHTML='<span class="spn-pdfno">Preview not available. Use Open the PDF.</span>'};
 loadPdfJs().then(function(lib){Array.prototype.forEach.call(cs,function(c){lib.getDocument({url:c.getAttribute('data-u')}).promise.then(function(d){return d.getPage(1)}).then(function(pg){var v0=pg.getViewport({scale:1}),H=+c.getAttribute('data-h')||150,sc=H/v0.height,v=pg.getViewport({scale:sc*(window.devicePixelRatio||1)});c.width=v.width;c.height=v.height;c.style.height=H+'px';c.style.width=(v0.width*sc)+'px';return pg.render({canvasContext:c.getContext('2d'),viewport:v}).promise}).catch(function(){no(c)})})}).catch(function(){Array.prototype.forEach.call(cs,no)})}
function auds(){var t=$('spn-body'),a=audLinks(t.value),h=$('spn-auds');if(t.hidden){h.innerHTML='';audKey='';return}
 var G=[],i,x,L;for(i=0;i<a.length;i++){x=a[i];L=G[G.length-1];if(L&&x[5]!=='a'&&L.t!=='a'&&!/\S/.test(t.value.slice(L.end,x[2]))){L.it.push(x);L.end=x[3]}else G.push({t:x[5],it:[x],start:x[2],end:x[3]})}
 G.forEach(function(g){var y1=caretXY(t,g.start),y2=caretXY(t,g.end);g.top=t.offsetTop+y1.y-t.scrollTop;g.h=(g.t!=='a'&&t.value.charAt(g.end-1)==='\n')?y2.y-y1.y-4:y2.y+y2.h-y1.y;g.hp=g.it.some(function(x){return x[5]==='p'});g.th=g.t==='a'?0:Math.max(60,Math.round(g.h-16-(g.hp?22:0)));g.h=Math.max(g.h,g.t==='a'?54:80)});
 var key=G.map(function(g){return g.th+':'+g.it.map(function(x){return x[5]+x[1]+x[0]}).join(',')}).join('|');
 if(key!==audKey){audKey=key;h.innerHTML=G.map(function(g){
  function ed(x){return '<button type="button" class="spn-auedit" data-k="'+x[4]+'" title="Change the address" aria-label="Change the address">✎</button>'}
  if(g.t==='a'){var x=g.it[0];return '<div class="spn-au"><span>♪ '+esc(x[0]||'Audio')+'</span><audio controls preload="none" src="'+esc(x[1])+'"></audio>'+ed(x)+'</div>'}
  return '<div class="spn-au spn-grp" style="--th:'+g.th+'px">'+g.it.map(function(x){
   if(x[5]==='i')return '<div class="spn-tile"><img src="'+esc(x[1])+'" alt="'+esc(x[0])+'" title="'+esc(x[0])+'" loading="lazy">'+ed(x)+'</div>';
   return '<div class="spn-tile"><a class="spn-pdfa" href="'+esc(x[1])+'" target="_blank" rel="noopener" title="Open the PDF"><canvas class="spn-pdfc" data-h="'+g.th+'" data-u="'+esc(x[1])+'"></canvas></a><div class="spn-cap">▤ '+esc(x[0]||'PDF')+'</div>'+ed(x)+'</div>'}).join('')+'</div>'}).join('');pdfThumbs(h)}
 var n=h.children,foc=document.activeElement===t,ss=t.selectionStart,se=t.selectionEnd,g,j;
 for(j=0;j<G.length&&j<n.length;j++){g=G[j];n[j].style.left=t.offsetLeft+'px';n[j].style.width=t.clientWidth+'px';n[j].style.top=g.top+'px';n[j].style.height=g.h+'px';n[j].hidden=foc&&ss<g.end-1&&se>g.start}}$('spn-auds').addEventListener('click',function(e){var b=e.target.closest('.spn-auedit');if(!b)return;var k=+b.getAttribute('data-k');if(!AL[k])return;var u=window.prompt('Address',AL[k]);if(u&&/^https?:/.test(u)){AL[k]=u;audKey='';auds();touch()}});
document.addEventListener('selectionchange',function(){if(document.activeElement===$('spn-body'))auds()});
$('spn-body').addEventListener('blur',function(){auds()});
window.addEventListener('resize',function(){auds()});
function addMedia(k,name,url){var t=$('spn-body'),v=t.value,s=t.selectionStart,e=t.selectionEnd,nm=String(name||(k==='a'?'Audio':k==='i'?'Image':'PDF')).replace(/[\]\n]/g,' '),pre=v.slice(0,s),tok,m;AL.push(url);var id=AL.length-1;AT[id]=k;
 if(k==='a'){tok=(s>0&&v.charAt(s-1)!=='\n'?'\n':'')+'['+MK.a+' '+nm+']⟦'+id+'⟧\n\n'}
 else{AN[id]=nm;m=/(\[[▣▤]\]⟦\d+⟧)\s*$/.exec(pre);if(m){pre=pre.slice(0,m.index)+m[1]+' ';tok='['+MK[k]+']⟦'+id+'⟧'+PAD[k]}else tok=(s>0&&v.charAt(s-1)!=='\n'?'\n':'')+'['+MK[k]+']⟦'+id+'⟧'+PAD[k]}
 t.value=pre+tok+v.slice(e);t.focus();t.selectionStart=t.selectionEnd=(pre+tok).length;$('spn-audbox').hidden=true;sizeBody();touch()}
function addAud(name,url){addMedia('a',name,url)}
var audN=0,boxMode='aud';
function openBox(mode){boxMode=mode;var bx=$('spn-audbox');$('spn-drop').textContent=mode==='img'?'Drop images or PDFs here, paste one with ⌘V, or click to search WordPress media':'Drop audio here to add it to WordPress media, or click to search or upload';$('spn-audq').placeholder=mode==='img'?'Search images and PDFs in WordPress media':'Search WordPress media';$('spn-audup').textContent=mode==='img'?'Browse images or PDFs on this computer…':'Upload from this computer…';$('spn-audres').className='spn-audres'+(mode==='img'?' grid':'');bx.hidden=false;$('spn-audpick').hidden=true;placeBox();var dz=$('spn-drop');dz.contentEditable='true';dz.spellcheck=false;try{dz.focus({preventScroll:true})}catch(x){dz.focus()}}
function audSearch(){var qv=$('spn-audq').value,my=++audN,md=boxMode;post({op:'media',q:qv,kind:md}).then(function(r){if(my!==audN)return;var h=$('spn-audres');if(!r.items||!r.items.length){h.innerHTML='<em>Nothing found in WordPress media.</em>';return}h.innerHTML=r.items.map(function(x,i){return '<button type="button" data-i="'+i+'" title="'+esc(x.title)+'">'+(x.type==='img'&&x.thumb?'<img src="'+esc(x.thumb)+'" alt="">':x.type==='pdf'?'<b>PDF</b>':'')+'<span>'+(x.type==='aud'?'♪ ':'')+esc(x.title||'File')+'</span></button>'}).join('');h.onclick=function(ev){var b=ev.target.closest('[data-i]');if(!b)return;var x=r.items[+b.getAttribute('data-i')];if(x.type==='aud')addAud(x.title,x.url);else addMedia(x.type==='pdf'?'p':'i',x.title,x.url)}})}
function dropFiles(fl){var list=Array.prototype.slice.call(fl||[]),t=$('spn-body');if(!list.length)return;if(document.activeElement!==t){t.selectionStart=t.selectionEnd=t.value.length}
 list.reduce(function(p,f){return p.then(function(){var n=f.name||'';if(/^audio\//.test(f.type)||/\.(mp3|wav|m4a|aac|ogg|flac)$/i.test(n))return upload(f,'aud');if(/^image\//.test(f.type)||f.type==='application/pdf'||/\.(png|jpe?g|gif|webp|avif|heic|pdf)$/i.test(n))return upload(f,'img');setStatus(n+' is not an image, PDF or audio file')})},Promise.resolve()).then(function(){setTimeout(function(){if(/^Uploading/.test($('spn-status').textContent))setStatus('')},300)})}
function audFiles(fl){dropFiles(fl)}
function audFilesOld(fl){Array.prototype.forEach.call(fl,function(f){if(/^audio\//.test(f.type)||/\.(mp3|wav|m4a|aac|ogg|flac)$/i.test(f.name))upload(f,'aud');else setStatus('That is not an audio file')})}
$('spn-drop').addEventListener('click',function(){$('spn-audpick').hidden=false;$('spn-audq').focus();audSearch()});
$('spn-drop').addEventListener('keydown',function(e){if(e.key==='Enter'||e.key===' '){e.preventDefault();this.click()}});
(function(){var cd=root.querySelector('.spn-card');if(!cd)return;var depth=0;function has(e){var d=e.dataTransfer;return d&&Array.prototype.indexOf.call(d.types||[],'Files')>=0}
 cd.addEventListener('dragenter',function(e){if(!has(e))return;e.preventDefault();depth++;cd.classList.add('over')});
 cd.addEventListener('dragover',function(e){if(!has(e))return;e.preventDefault();e.dataTransfer.dropEffect='copy'});
 cd.addEventListener('dragleave',function(e){if(!has(e))return;depth=Math.max(0,depth-1);if(!depth)cd.classList.remove('over')});
 cd.addEventListener('drop',function(e){if(!has(e))return;e.preventDefault();depth=0;cd.classList.remove('over');dropFiles(e.dataTransfer.files)})})();
['dragenter','dragover'].forEach(function(n){$('spn-drop').addEventListener(n,function(e){e.preventDefault();this.classList.add('over')})});
['dragleave','drop'].forEach(function(n){$('spn-drop').addEventListener(n,function(e){e.preventDefault();this.classList.remove('over');if(n==='drop'&&e.dataTransfer)audFiles(e.dataTransfer.files)})});
$('spn-audq').addEventListener('input',function(){clearTimeout(audT);audT=setTimeout(audSearch,250)});
$('spn-audup').addEventListener('click',function(){pickFile(boxMode,boxMode==='img'?'image/*,application/pdf,.pdf':'audio/*')});
$('spn-audx').addEventListener('click',function(){$('spn-audbox').hidden=true});
document.addEventListener('paste',function(e){var d=e.clipboardData;var ed=$('spn-editor');if(!ed||ed.hidden||ed.offsetParent===null)return;var fs=[];if(d){if(d.files&&d.files.length)fs=d.files;else if(d.items){for(var i=0;i<d.items.length;i++){if(d.items[i].kind==='file'){var f=d.items[i].getAsFile();if(f)fs.push(f)}}}}
if(!fs.length){if(e.target&&e.target.id==='spn-drop')e.preventDefault();return}
e.preventDefault();dropFiles(fs)});
(function(){var dz=$('spn-drop');if(!dz)return;dz.addEventListener('beforeinput',function(e){e.preventDefault()});dz.addEventListener('keydown',function(e){if(!(e.metaKey||e.ctrlKey)&&e.key.length===1)e.preventDefault()})})();
$('spn-body').addEventListener('input',auds);
function expSel(){var ids=Object.keys(sel).map(Number),ns=ids.length?notes.filter(function(n){return sel[n.id]}):(cur&&cur.id?[cur]:[]);
 if(!ns.length){setStatus('Open or select a note first');return}
 var need=ns.filter(function(n){return n.slim}).map(function(n){return n.id});
 if(need.length){setStatus('Getting '+need.length+' notes…');var ch=[],i;for(i=0;i<need.length;i+=100)ch.push(need.slice(i,i+100));ch.reduce(function(pr,c){return pr.then(function(){return post({op:'getmany',ids:c.join(',')}).then(function(r){(r.notes||[]).forEach(merge)})})},Promise.resolve()).then(function(){setStatus('');var ids2=ns.map(function(n){return n.id});expSel2(notes.filter(function(n){return ids2.indexOf(n.id)>=0}))}).catch(function(){setStatus('Could not reach the server')});return}
 expSel2(ns)}
function expSel2(ns){
 download(ns.length===1?(head(ns[0]).replace(/[^\w -]+/g,'').trim()||'note')+'.md':'notes.md',ns.map(mdFile).join('\n---\n\n'))}
$('spn-pop').addEventListener('click',function(e){var x=e.target.closest('[data-go]');if(!x)return;var g=x.getAttribute('data-go');this.hidden=true;var eb=root.querySelector('[data-act=exp]');if(eb)eb.classList.remove('on');if(g==='sel')expSel();else if(D.urls[g])location.href=D.urls[g]});
document.addEventListener('click',function(e){var pm=$('spn-pop');if(!pm||pm.hidden)return;if(e.target.closest('#spn-pop')||e.target.closest('[data-act=exp]'))return;pm.hidden=true;var eb=root.querySelector('[data-act=exp]');if(eb)eb.classList.remove('on')});
$('spn-cal').addEventListener('click',function(e){var m=e.target.closest('[data-m]'),d=e.target.closest('[data-d]');if(m){calM+=+m.getAttribute('data-m');if(calM<0){calM=11;calY--}if(calM>11){calM=0;calY++}renderCal();return}if(d){var v=d.getAttribute('data-d');day=day===v?'':v;renderList()}});
function mdFile(n){return '# '+head(n)+'\n\n'+(n.notes||'')+'\n'}
function download(name,text){var a=document.createElement('a');a.href=URL.createObjectURL(new Blob([text],{type:'text/markdown'}));a.download=name;document.body.appendChild(a);a.click();setTimeout(function(){URL.revokeObjectURL(a.href);a.remove()},500)}
function pick(id){if(fCtl){try{fCtl.abort()}catch(e){}fCtl=null}clearTimeout(fT);var n=notes.find(function(x){return x.id===id});if(!n)return;(dirty?save(true):Promise.resolve()).then(function(){fill(n);if(window.innerWidth<=800)root.classList.remove('m-list')})}
function newNote(){(dirty?save(true):Promise.resolve()).then(function(){fill(blank());$('spn-title').focus()})}

$('spn-tags').addEventListener('click',function(e){var b=e.target.closest('[data-tag]');if(!b)return;tag=b.getAttribute('data-tag');renderTags();renderList()});
$('spn-list').addEventListener('click',function(e){if(e.target.closest&&e.target.closest('[data-more]')){LIM+=300;renderList();return}
 if(e.target.closest('[data-allsel]')){visible().slice(0,LIM).forEach(function(n){sel[n.id]=true});renderList();return}
 if(e.target.closest('[data-delsel]')){var ids=Object.keys(sel);if(!ids.length)return;setStatus('Deleting…');post({op:'delete_many',ids:ids.join(',')}).then(function(r){if(!r.ok){setStatus(r.error||'Could not delete');return}var g={};r.deleted.forEach(function(i){g[i]=1});notes=notes.filter(function(x){return !g[x.id]});sel={};if(cur&&g[cur.id]){var v=visible();fill(v[0]||blank())}renderTags();renderList();setStatus('Deleted '+r.deleted.length+' notes.')}).catch(function(){setStatus('Could not reach the server')});return}

 var r=e.target.closest('.spn-row');if(!r)return;var id=+r.getAttribute('data-id');
 if(selMode||e.metaKey||e.ctrlKey||e.shiftKey){sel[id]=!sel[id];if(!sel[id])delete sel[id];renderList();return}
 pick(id)});
(function(){
 function msg(t,html){var m=$('spn-junk-msg');if(!m)return;if(html)m.innerHTML=t;else m.textContent=t}
 function btn(off){var b=$('spn-junk');if(b)b.disabled=off}
 var seen=0,eg=[];
 function run(op,after,nn,ll,done){post({op:op,after:after}).then(function(r){if(!r.ok){msg(r.error||'Failed');btn(false);return}nn+=r.notes;ll+=r.lines;seen+=r.seen;(r.names||[]).forEach(function(x){if(eg.length<5)eg.push(x)});msg((op==='junk_scan'?'Scanning… ':'Cleaning… ')+seen+' of '+r.total+' notes checked, '+nn+' with unreadable data');if(r.next)run(op,r.next,nn,ll,done);else done(nn,ll)}).catch(function(){msg('Could not reach the server');btn(false)})}
 $('spn-tags').addEventListener('click',function(e){
  if(e.target.closest('#spn-junk-go')){e.preventDefault();msg('Cleaning…');btn(true);seen=0;run('junk_clean',0,0,0,function(n2,l2){msg('Removed '+l2+' lines from '+n2+' notes. Reloading…');setTimeout(function(){location.reload()},1200)});return}
  if(e.target.closest('#spn-daily')){var dm=$('spn-daily-msg'),db=$('spn-daily');db.disabled=true;dm.textContent='Building…';post({op:'daily_build'}).then(function(r){if(!r.ok){dm.textContent=r.error||'Failed';db.disabled=false;return}dm.textContent=r.days+' days: '+r.created+' new, '+r.updated+' updated. Reloading…';setTimeout(function(){location.reload()},1000)}).catch(function(){dm.textContent='Could not reach the server';db.disabled=false});return}
  if(!e.target.closest('#spn-junk'))return;
  btn(true);msg('Scanning…');seen=0;eg=[];
  run('junk_scan',0,0,0,function(nn,ll){btn(false);if(!nn){msg('Checked '+seen+' notes. No unreadable data found.');return}
   msg('Checked '+seen+' notes: '+nn+' have '+ll+' unreadable lines (for example '+eg.map(function(x){return esc(x)}).join(', ')+'). <a href="#" id="spn-junk-go">Remove them</a> (the original of each note stays under Earlier versions)',true)})})})();
var hv=null;$('spn-list').addEventListener('mouseover',function(e){var r=e.target.closest&&e.target.closest('.spn-row');if(!r)return;var id=+r.getAttribute('data-id');clearTimeout(hv);hv=setTimeout(function(){prefetch(id)},120)});
$('spn-search').addEventListener('input',function(){q=this.value;mark(cur&&cur.id);renderList();clearTimeout(fT);var k=q.trim().toLowerCase();if(k.length<2){FQ='';FS={};return}fT=setTimeout(function(){if(fCtl){try{fCtl.abort()}catch(e){}}fCtl=window.AbortController?new AbortController():null;post({op:'find',q:k},fCtl?fCtl.signal:undefined).then(function(r){if(r.ok&&q.trim().toLowerCase()===k){FS={};r.ids.forEach(function(i){FS[i]=1});FQ=k;renderList()}}).catch(function(){})},350)});
root.querySelector('.spn-top').addEventListener('click',function(e){
 var b=e.target.closest('[data-act]');if(!b)return;var a=b.getAttribute('data-act');
 if(a==='new')newNote();
 else if(a==='imp')location.href=D.urls.import;
 else if(a==='exp'){var pm=$('spn-pop');pm.hidden=!pm.hidden;b.classList.toggle('on',!pm.hidden)}
 else if(a==='sel'){selMode=!selMode;b.classList.toggle('on',selMode);if(!selMode)sel={};renderList()}
 else if(a==='sort'){asc=!asc;renderList()}
 else if(a==='lay')root.classList.toggle('no-tags');else if(a==='foc')root.classList.toggle('focus')});
root.querySelector('.spn-main').addEventListener('click',function(e){
 var g=e.target.closest('[data-act]');if(!g)return;
 if(root.classList.contains('focus')){root.classList.remove('focus');return}
 if(g.getAttribute('data-act')==='list')root.classList.toggle('no-list');
 if(g.getAttribute('data-act')==='info')root.classList.toggle('no-info')});
$('spn-bar').addEventListener('click',function(e){
 var b=e.target.closest('[data-t]');if(!b)return;var t=b.getAttribute('data-t'),u;
 if(t==='b')wrap('**','**','bold');else if(t==='i')wrap('*','*','italic');else if(t==='h')lineStart('## ');else if(t==='ul')lineStart('- ');
 else if(t==='a'){u=window.prompt('Link address (https://…)');if(u)wrap('[',']('+u+')','link')}
 else if(t==='cp')wrap('\n```chordpro\n','\n```\n','[C]Words with [G]chords');
 else if(t==='img'){if(e.shiftKey||!D.canup){u=window.prompt('Image or PDF address');if(u)wrap('![',']('+u+')','image')}else{var bi=$('spn-audbox');if(!bi.hidden&&boxMode==='img')bi.hidden=true;else openBox('img')}}
 else if(t==='aud'){if(e.shiftKey||!D.canup){u=window.prompt('Audio address');if(u)addAud(decodeURIComponent(u.split('/').pop().split('?')[0]).replace(/\.[^.]+$/,''),u)}else{var bx=$('spn-audbox');if(!bx.hidden&&boxMode==='aud')bx.hidden=true;else openBox('aud')}}
 else if(t==='eye'){showPrev=!showPrev;$('spn-prev').hidden=!showPrev;$('spn-body').hidden=showPrev;if(showPrev)$('spn-prev').innerHTML=md(toRaw($('spn-body').value));b.classList.toggle('on',showPrev);auds()}
 else if(t==='pin'||t==='arch'){
  if(!cur||!cur.id){setStatus('Save the note first');return}
  post({op:'flag',entry_id:cur.id,flag:t==='pin'?'pinned':'archived'}).then(function(r){if(r.ok){cur=merge(r.note);b.classList.toggle('on',!!(t==='pin'?cur.pinned:cur.archived));renderTags();renderList()}})}
 else if(t==='del'){
  if(!cur||!cur.id){fill(blank());return}
  post({op:'delete',entry_id:cur.id}).then(function(r){if(r.ok){notes=notes.filter(function(x){return x.id!==r.deleted});var v=visible();fill(v[0]||blank());renderTags();renderList();setStatus('Deleted.')}else setStatus(r.error||'Could not delete')}).catch(function(){setStatus('Could not reach the server')})}});
['spn-title','spn-body','spn-f-date','spn-f-created','spn-f-place','spn-f-authors','spn-f-key','spn-f-tempo','spn-f-kind'].forEach(function(i){$(i).addEventListener('input',function(){if(i==='spn-body')sizeBody();touch()})});
$('spn-f-tag').addEventListener('keydown',function(e){
 if(e.key!=='Enter')return;e.preventDefault();var v=this.value.trim().replace(/^[#$]+/,'').replace(/\s+/g,'-');if(!v)return;
 var t=$('spn-body');t.value=t.value.replace(/\s*$/,'')+(t.value.trim()?'\n\n':'')+'#'+v;this.value='';sizeBody();touch()});
$('spn-body').addEventListener('keydown',function(e){if((e.metaKey||e.ctrlKey)&&e.key==='s'){e.preventDefault();save()}});
document.addEventListener('keydown',function(e){if(e.key==='Escape')root.classList.remove('focus')});
window.addEventListener('beforeunload',function(e){if(dirty){e.preventDefault();e.returnValue=''}});
var ks=$('spn-f-kind');Object.keys(D.kinds).forEach(function(k){var o=document.createElement('option');o.value=k;o.textContent=D.kinds[k];ks.appendChild(o)});
var secs=document.createElement('div');
renderTags();
var P=new URLSearchParams(location.search),pq=P.get('nq')||'',pn=parseInt(P.get('note')||'0',10);
if(pq){$('spn-search').value=pq;$('spn-search').dispatchEvent(new Event('input'))}
var v=visible(),bk=pn?notes.find(function(x){return x.id===pn}):null;
fill(bk||(pn?{id:pn,slim:true}:(v[0]||blank())));openMap();
})();
