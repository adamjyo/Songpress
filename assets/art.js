(function(){
var C=JSON.parse(document.getElementById('spa-cfg').textContent);
var L=C.layers,sel=L.length>1?L.length-1:0,id=C.id,imgs={},REF=400,dirty=false;
var cv=document.getElementById('spa-canvas'),sq=document.getElementById('spa-square'),box=document.getElementById('spa-sel'),hd=document.getElementById('spa-handle'),msg=document.getElementById('spa-msg');
var SYS=/^(sans-serif|serif|system-ui|monospace|cursive|fantasy|impact|arial|helvetica|georgia|times new roman|verdana|courier new|tahoma|trebuchet ms)$/i;
function $(i){return document.getElementById(i)}
$('spa-back').addEventListener('click',function(e){e.preventDefault();var go=function(){var r=document.referrer;if(r&&r.indexOf(location.origin)===0&&!/[?&]sp_page=art\b/.test(r)&&history.length>1){history.back()}else{location.href=$('spa-back').href}};if(dirty&&!window.confirm('This art has changes that are not saved. Leave without saving?'))return;dirty=false;go()});
$('spa-name').value=C.name||'';$('spa-serial').value=C.serial||'';
function say(t){msg.textContent=t||''}
function esc(s){return String(s).replace(/[&<>"]/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]})}
function fontCss(n){n=n||'sans-serif';return SYS.test(n)&&/^(sans-serif|serif|system-ui|monospace|cursive|fantasy)$/i.test(n)?n:'"'+n.replace(/"/g,'')+'"'}
var fontsAsked={};
function needFonts(){L.forEach(function(l){if(l.type!=='text'||!l.font||SYS.test(l.font)||fontsAsked[l.font])return;fontsAsked[l.font]=1;var k=document.createElement('link');k.rel='stylesheet';k.href='https://fonts.googleapis.com/css2?family='+encodeURIComponent(l.font).replace(/%20/g,'+')+'&display=swap';document.head.appendChild(k);if(document.fonts&&document.fonts.load){document.fonts.load('16px "'+l.font+'"').then(function(){draw()},function(){})}})}
function image(src,cb){if(imgs[src]){return imgs[src]}var im=new Image();im.crossOrigin='anonymous';imgs[src]={img:im,ok:false};im.onload=function(){imgs[src].ok=true;cb&&cb()};im.onerror=function(){var i2=new Image();i2.onload=function(){imgs[src]={img:i2,ok:true,tainted:true};cb&&cb()};i2.src=src};im.src=src;return imgs[src]}
function paint(ctx,S,list){
 var px=S/REF;
 (list||L).forEach(function(l){
  if(!l.visible)return;var x=l.x/100*S,y=l.y/100*S,w=l.w/100*S,h=l.h/100*S;
  ctx.save();ctx.globalAlpha=l.opacity;
  if(l.rotate){ctx.translate(x+w/2,y+h/2);ctx.rotate(l.rotate*Math.PI/180);ctx.translate(-(x+w/2),-(y+h/2))}
  if(l.flip){ctx.translate(x+w/2,0);ctx.scale(-1,1);ctx.translate(-(x+w/2),0)}
  if(l.type==='canvas'){ctx.fillStyle=l.color||'#000';ctx.fillRect(0,0,S,S)}
  else if(l.type==='image'&&l._bm){ctx.drawImage(l._bm,0,0,l._bm.width,l._bm.height,x,y,w,h);if(l._st){ctx.globalAlpha=l.opacity*l._sa;ctx.drawImage(l._st,0,0,l._bm.width,l._bm.height,x,y,w,h)}}
  else if(l.type==='image'&&l.src){var r=image(l.src,draw);if(r.ok){var n=r.img,c=l.crop;ctx.drawImage(n,c.x*n.naturalWidth,c.y*n.naturalHeight,c.w*n.naturalWidth,c.h*n.naturalHeight,x,y,w,h)}}
  else if(l.type==='shape'){ctx.fillStyle=l.color||'#fff';if(l.shape==='ellipse'){ctx.beginPath();ctx.ellipse(x+w/2,y+h/2,Math.max(1,w/2),Math.max(1,h/2),0,0,Math.PI*2);ctx.fill()}else{ctx.fillRect(x,y,w,h)}}
  else if(l.type==='text'){
   ctx.fillStyle=l.color||'#fff';ctx.textAlign=l.align;ctx.textBaseline=l.valign==='top'?'top':(l.valign==='bottom'?'bottom':'middle');
   var fs=Math.max(8,l.size*px);ctx.font=(l.italic?'italic ':'')+(l.bold?'700 ':'400 ')+fs+'px '+fontCss(l.font);
   if(l.shadow){ctx.shadowColor='rgba(0,0,0,'+(0.35+l.shadow*0.55)+')';ctx.shadowBlur=(2+l.shadow*14)*px;ctx.shadowOffsetY=(1+l.shadow*3)*px}
   var t=l.caps?String(l.text).toUpperCase():String(l.text),lines=t.split('\n'),step=fs*1.15,tx=l.align==='left'?x:(l.align==='right'?x+w:x+w/2);
   var total=step*lines.length,top=l.valign==='top'?y:(l.valign==='bottom'?y+h-total:y+(h-total)/2);
   if(l.flow==='stack'){var colW=fs*1.15,tw=Math.max(colW,lines.length*colW),ox=l.align==='left'?x+colW/2:(l.align==='right'?x+w-tw+colW/2:x+(w-tw)/2+colW/2);ctx.textAlign='center';ctx.textBaseline='middle';
    lines.forEach(function(col,ci){var chars=Array.from(col),th=Math.max(step,chars.length*step),sy=l.valign==='top'?y+step/2:(l.valign==='bottom'?y+h-th+step/2:y+(h-th)/2+step/2);chars.forEach(function(ch,n){ctx.fillText(ch,ox+ci*colW,sy+n*step)})})}
   else if(l.flow==='turn'){ctx.translate(x+w/2,y+h/2);ctx.rotate(Math.PI/2);ctx.textAlign=l.align;ctx.textBaseline='middle';ctx.fillText(t,0,0)}
   else lines.forEach(function(s,i){var ty=l.valign==='top'?top+i*step:(l.valign==='bottom'?top+i*step+step:top+i*step+step/2);ctx.fillText(s,tx,ty)});
  }
  ctx.restore();
 });
}
function draw(){var ctx=cv.getContext('2d');ctx.clearRect(0,0,1000,1000);paint(ctx,1000);place();smalls()}
function smalls(){if($('spa-smallprev').hidden)return;[64,120].forEach(function(n){var c=$('spa-sp'+n),x=c.getContext('2d');x.clearRect(0,0,n,n);x.drawImage(cv,0,0,n,n)})}
function place(){var l=L[sel];if(!l||l.type==='canvas'){box.hidden=true;return}box.hidden=false;box.style.left=l.x+'%';box.style.top=l.y+'%';box.style.width=l.w+'%';box.style.height=l.h+'%';box.style.transform=l.rotate?'rotate('+l.rotate+'deg)':''}
function blank(o){return Object.assign({type:'image',name:'',src:'',x:0,y:0,w:100,h:100,crop:{x:0,y:0,w:1,h:1},visible:1,opacity:1,rotate:0,text:'',font:'',size:32,color:'#ffffff',bold:0,italic:0,caps:0,align:'center',valign:'middle',shadow:0,shape:'rect',flow:'',flip:0},o||{})}
function thumb(l){var c=document.createElement('canvas');c.width=c.height=36;var x=c.getContext('2d');x.fillStyle='#2A3254';x.fillRect(0,0,36,36);x.fillStyle='#3a3e46';for(var i=0;i<6;i++)for(var j=0;j<6;j++)if((i+j)%2)x.fillRect(i*6,j*6,6,6);
 var t=Object.assign({},l,{visible:1,opacity:1,rotate:0});if(l.type==='canvas'){t.x=0;t.y=0;t.w=100;t.h=100}else{var m=Math.max(l.w,l.h,1),k=100/m;t.x=(100-l.w*k)/2;t.y=(100-l.h*k)/2;t.w=l.w*k;t.h=l.h*k;t.shadow=0}
 try{paint(x,36,[t])}catch(e){}return c}
function lname(l){return l.type==='text'&&l.text?l.text.split('\n')[0]:(l.name||(l.type==='canvas'?'Canvas':l.type))}
var dragI=-1;
function rail(){
 var ul=$('spa-layers');ul.innerHTML='';
 for(var i=L.length-1;i>=0;i--){(function(i){var l=L[i],li=document.createElement('li');li.className=(i===sel?'on':'')+(l.visible?'':' off');li.draggable=l.type!=='canvas';
  var th=document.createElement('span');th.className='spa-lt';th.appendChild(thumb(l));
  var nm=document.createElement('span');nm.className='spa-nm';nm.textContent=lname(l);nm.title='Double-click to rename';
  var eye=document.createElement('button');eye.type='button';eye.className='spa-eye';eye.title=l.visible?'Hide':'Show';eye.innerHTML=l.visible?'<svg viewBox="0 0 16 16"><path d="M1 8s2.5-4.5 7-4.5S15 8 15 8s-2.5 4.5-7 4.5S1 8 1 8z" fill="none" stroke="currentColor" stroke-width="1.3"/><circle cx="8" cy="8" r="2" fill="currentColor"/></svg>':'<svg viewBox="0 0 16 16"><path d="M1 8s2.5-4.5 7-4.5S15 8 15 8s-2.5 4.5-7 4.5S1 8 1 8zM2 14L14 2" fill="none" stroke="currentColor" stroke-width="1.3"/></svg>';
  var dl=document.createElement('button');dl.type='button';dl.className='spa-x';dl.title='Delete this layer';dl.setAttribute('aria-label','Delete layer');dl.innerHTML='<svg viewBox="0 0 16 16"><path d="M3.5 3.5l9 9M12.5 3.5l-9 9" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>';
  li.appendChild(th);li.appendChild(nm);li.appendChild(eye);if(l.type!=='canvas')li.appendChild(dl);
  eye.onclick=function(e){e.stopPropagation();snap();l.visible=l.visible?0:1;dirty=true;all()};
  dl.onclick=function(e){e.stopPropagation();snap();L.splice(i,1);sel=Math.max(0,Math.min(sel,L.length-1));dirty=true;all()};
  li.onclick=function(){sel=i;all()};
  nm.ondblclick=function(e){e.stopPropagation();var v=window.prompt('Layer name',lname(l));if(v&&v.trim()){snap();l.name=v.trim().slice(0,80);if(l.type==='text'&&false)l.text=l.text;rail()}};
  li.ondragstart=function(e){dragI=i;e.dataTransfer.effectAllowed='move';try{e.dataTransfer.setData('text/plain','layer')}catch(x){}};
  li.ondragover=function(e){if(dragI>=0&&i>0){e.preventDefault();li.classList.add('ov')}};li.ondragleave=function(){li.classList.remove('ov')};
  li.ondrop=function(e){e.preventDefault();li.classList.remove('ov');if(dragI<0||dragI===i||i<1)return;snap();var m=L.splice(dragI,1)[0];L.splice(i,0,m);sel=i;dragI=-1;dirty=true;all()};
  ul.appendChild(li)})(i)}
}
var FONTS=[['Rubik Dirt','Aa'],['Frijole','Aa'],['Klee One','あア'],['Noto Sans JP','あア'],['Noto Serif JP','あア'],['Zen Antique','あア'],['Alfa Slab One','Aa'],['Playfair Display','Aa'],['Bebas Neue','Aa'],['Oswald','Aa'],['Pacifico','Aa'],['Lobster','Aa'],['Special Elite','Aa'],['Permanent Marker','Aa'],['Georgia','Aa'],['Impact','Aa'],['Arial','Aa'],['Courier New','Aa'],['system-ui','Aa']],fontMenuLoaded=false;
function loadMenuFonts(){if(fontMenuLoaded)return;fontMenuLoaded=true;var fam=FONTS.filter(function(f){return !SYS.test(f[0])&&f[0]!=='system-ui'}).map(function(f){return 'family='+encodeURIComponent(f[0]).replace(/%20/g,'+')}).join('&');var k=document.createElement('link');k.rel='stylesheet';k.href='https://fonts.googleapis.com/css2?'+fam+'&display=swap';document.head.appendChild(k)}
function fld(label,key,type,extra){var l=L[sel];return '<label class="spe-field"><span>'+label+'</span><input data-k="'+key+'" type="'+(type||'number')+'" '+(extra||'')+' value="'+esc(l[key]==null?'':l[key])+'"></label>'}
function props(){
 var l=L[sel],p=$('spa-props');if(!l){p.innerHTML='';return}
 var h='',pos='<div class="spa-pos"><div class="spa-grid">'+fld('X %','x','number','step="0.5"')+fld('Y %','y','number','step="0.5"')+fld('Width %','w','number','step="0.5"')+fld('Height %','h','number','step="0.5"')+fld('Opacity','opacity','number','min="0" max="1" step="0.05"')+fld('Rotate °','rotate','number','step="1"')+'</div></div>';
 if(l.type==='canvas'){h='<h4>Canvas</h4>'+fld('Colour','color','color')}
 else if(l.type==='text'){
  h='<h4>Text</h4><label class="spe-field"><textarea id="spa-text" data-k="text" rows="3">'+esc(l.text)+'</textarea></label>'
   +'<div class="spa-fontpick"><button type="button" class="spa-fontbtn" id="spa-fontbtn" aria-haspopup="listbox" style="font-family:'+fontCss(l.font||'sans-serif')+'">'+esc(l.font||'Font')+'</button><div class="spa-fontmenu" id="spa-fontmenu" hidden role="listbox">'+FONTS.map(function(f){return '<button type="button" role="option" data-font="'+esc(f[0])+'"><span class="spa-fs" style="font-family:'+fontCss(f[0])+'">'+f[1]+'</span><span>'+esc(f[0])+'</span></button>'}).join('')+'</div></div>'
   +'<div class="spa-grid">'+fld('Size','size','number','min="4" step="1"')+fld('Colour','color','color')+'</div>'
   +'<div class="spa-fmt"><button type="button" data-t="bold" class="'+(l.bold?'on':'')+'" title="Bold"><b>B</b></button><button type="button" data-t="italic" class="'+(l.italic?'on':'')+'" title="Italic"><i>I</i></button><button type="button" data-t="caps" class="'+(l.caps?'on':'')+'" title="All caps"><svg viewBox="0 0 24 16" width="22" height="14"><path d="M2.2 14L6 2.2 9.8 14M3.6 9.6h4.8M14.2 14L18 2.2 21.8 14M15.6 9.6h4.8" fill="none" stroke="currentColor" stroke-width="1.6"/></svg></button></div>'
   +'<label class="spe-field"><span>Shadow</span><input data-k="shadow" type="range" min="0" max="1" step="0.05" value="'+l.shadow+'"></label>'
   +'<div class="spa-grid"><label class="spe-field"><span>Align</span><select data-k="align"><option>left</option><option>center</option><option>right</option></select></label><label class="spe-field"><span>Vertical</span><select data-k="valign"><option>top</option><option>middle</option><option>bottom</option></select></label><label class="spe-field"><span>Direction</span><select data-k="flow"><option value="">Horizontal</option><option value="stack">Stack</option><option value="turn">Turn</option></select></label></div>'+pos}
 else{h='';if(l.type==='shape')h+=fld('Colour','color','color');h+=pos}
 p.innerHTML=h;
 p.querySelectorAll('[data-k]').forEach(function(e){var k=e.getAttribute('data-k');if(e.tagName==='SELECT'){e.value=l[k]}
  var fresh=true;e.addEventListener('focus',function(){fresh=true});
  e.addEventListener('input',function(){if(fresh){snap();fresh=false}var v=e.type==='number'||e.type==='range'?parseFloat(e.value):e.value;if((e.type==='number'||e.type==='range')&&isNaN(v))return;l[k]=v;dirty=true;if(k==='text'){var nm=document.querySelector('#spa-layers li.on .spa-nm');if(nm)nm.textContent=lname(l)}draw()})});
 p.querySelectorAll('.spa-fmt [data-t]').forEach(function(b){b.onclick=function(){snap();var k=b.getAttribute('data-t');l[k]=l[k]?0:1;b.classList.toggle('on',!!l[k]);dirty=true;draw()}});
 var fb=$('spa-fontbtn'),fm=$('spa-fontmenu');
 if(fb){fb.onclick=function(e){e.stopPropagation();loadMenuFonts();fm.hidden=!fm.hidden};fm.onclick=function(e){var b=e.target.closest('[data-font]');if(!b)return;snap();l.font=b.getAttribute('data-font');fm.hidden=true;dirty=true;fb.textContent=l.font;fb.style.fontFamily=fontCss(l.font);needFonts();draw()}}
}
function all(){draw();rail();props();needFonts();upd()}
document.addEventListener('click',function(e){var fm=$('spa-fontmenu');if(fm&&!fm.hidden&&!e.target.closest('.spa-fontpick'))fm.hidden=true;var am=$('spa-addmenu');if(am&&!am.hidden&&!e.target.closest('#spa-addmenu')&&e.target.id!=='spa-ladd')am.hidden=true});
$('spa-ladd').onclick=function(e){e.stopPropagation();$('spa-addmenu').hidden=!$('spa-addmenu').hidden};
function addLayer(n){snap();var l=blank(n);L.push(l);sel=L.length-1;dirty=true;all();return l}
function addKind(t){$('spa-addmenu').hidden=true;if(t==='text'){addLayer({type:'text',name:'Text',x:10,y:40,w:80,h:18,text:'Your words',font:'Impact',size:60,color:'#ffffff'});var tx=$('spa-text');if(tx){tx.focus();tx.select()}}else addLayer({type:'shape',name:t==='rect'?'Box':'Circle',x:30,y:30,w:40,h:40,color:'#f5a623',shape:t==='ellipse'?'ellipse':'rect'})}
document.querySelectorAll('[data-add]').forEach(function(b){b.onclick=function(){addKind(b.getAttribute('data-add'))}});
$('spa-addtext').onclick=function(){setTool('move');addKind('text')};
function addPicture(url,name,asBack){var im=new Image();im.onload=function(){var ar=im.naturalWidth/im.naturalHeight,top=asBack==='top',w=asBack===true?100:(top?(ar>=1?100:100*ar):50),h=w/ar;if(top)asBack=false;snap();var l=blank({type:'image',name:name||'Picture',src:url,x:asBack?0:(top?(100-w)/2:25),y:asBack?0:(top?(100-h)/2:25),w:w,h:h});if(asBack){if(h<100){l.h=100;l.w=100*ar;l.x=(100-l.w)/2}else{l.y=(100-h)/2}L.splice(1,0,l);sel=1}else{L.push(l);sel=L.length-1}dirty=true;say('');all()};im.src=url}
function uploadPics(files){Array.prototype.slice.call(files).reduce(function(pr,f){return pr.then(function(){say('Uploading '+f.name+'…');var fd=new FormData();fd.append('action','songpress_upload');fd.append('nonce',C.upload);fd.append('file',f);
 return fetch(C.ajax,{method:'POST',body:fd,credentials:'same-origin'}).then(function(r){return r.json()}).then(function(j){if(!j.success){say((j.data&&j.data.message)||'Upload failed');return}addPicture(j.data.url,f.name.replace(/\.[^.]+$/,''))})})},Promise.resolve()).catch(function(){say('Upload failed')})}
$('spa-file').onchange=function(e){uploadPics(e.target.files);e.target.value=''};
(function(){var s=$('spa-square');['dragenter','dragover'].forEach(function(n){s.addEventListener(n,function(e){if(e.dataTransfer&&(e.dataTransfer.files&&e.dataTransfer.files.length||[].indexOf.call(e.dataTransfer.types||[],'application/x-spa-pick')>-1||[].indexOf.call(e.dataTransfer.types||[],'Files')>-1)){e.preventDefault();s.classList.add('over')}})});
 s.addEventListener('dragleave',function(){s.classList.remove('over')});
 s.addEventListener('drop',function(e){s.classList.remove('over');var pk=e.dataTransfer&&e.dataTransfer.getData&&e.dataTransfer.getData('application/x-spa-pick');if(pk){e.preventDefault();claimPick(pk);return}if(e.dataTransfer&&e.dataTransfer.files&&e.dataTransfer.files.length){e.preventDefault();uploadPics(e.dataTransfer.files)}})})();
document.addEventListener('paste',function(e){var d=e.clipboardData;if(!d||!d.files||!d.files.length||/INPUT|TEXTAREA|SELECT/.test((e.target.tagName||'')))return;e.preventDefault();uploadPics(d.files)});
/* draw tools */
function clone(l){var c=JSON.parse(JSON.stringify(l,function(k,v){return k.charAt(0)==='_'?undefined:v}));if(l._bm){c._bm=cvCopy(l._bm);c._dirty=true;c.src=''}return c}
function cvCopy(b){var c=document.createElement('canvas');c.width=b.width;c.height=b.height;c.getContext('2d').drawImage(b,0,0);return c}
var tool='move',undos=[],snaps=[],redos=[],order=[],stroke=null,BM=1600;
function pushU(u){undos.push(u);if(undos.length>6)undos.shift();order.push('d')}
function copyL(a){return a.map(function(l){return Object.assign({},l,{crop:Object.assign({},l.crop)})})}
function snap(){snaps.push({L:copyL(L),sel:sel});if(snaps.length>60)snaps.shift();order.push('s');redos.length=0;upd()}
function upd(){$('spa-undo').disabled=!order.length;$('spa-redo').disabled=!redos.length}
function plain(l){return l&&l.type==='image'&&!l.rotate&&l.crop.x===0&&l.crop.y===0&&l.crop.w===1&&l.crop.h===1}
function mkBitmap(l,done){
 if(l._bm){done(true);return}
 if(!l.src){var c=document.createElement('canvas');c.width=c.height=BM;l._bm=c;l._dirty=true;done(true);return}
 var r=image(l.src,function(){});var go=function(){if(r.tainted){say('That picture is hosted elsewhere, so it cannot be drawn on. Upload it here first.');done(false);return}
  var n=r.img,k=Math.min(1,BM/Math.max(n.naturalWidth,n.naturalHeight)),c=document.createElement('canvas');c.width=Math.max(1,Math.round(n.naturalWidth*k));c.height=Math.max(1,Math.round(n.naturalHeight*k));c.getContext('2d').drawImage(n,0,0,c.width,c.height);l._bm=c;done(true)};
 if(r.ok)go();else{var t=setInterval(function(){if(imgs[l.src]&&imgs[l.src].ok){clearInterval(t);r=imgs[l.src];go()}},100);setTimeout(function(){clearInterval(t)},8000)}}
function newDrawing(){L.push({type:'image',name:'Drawing',src:'',x:0,y:0,w:100,h:100,crop:{x:0,y:0,w:1,h:1},visible:1,opacity:1,rotate:0,text:'',font:'',size:32,color:'#ffffff',bold:0,italic:0,caps:0,align:'center',valign:'middle',shadow:0,shape:'rect'});sel=L.length-1;mkBitmap(L[sel],function(){});dirty=true;all();return L[sel]}
var TIPS={move:['Move','Drag a layer on the square to move it. The corner handle scales it.'],brush:['Draw','Paint on the selected picture or drawing layer. Press + Drawing to start a new transparent layer.'],eraser:['Eraser','Rub out parts of the selected picture or drawing layer.'],heal:['Remove text','Paint over the text (or any mark) you want gone, using a brush a little wider than the letters, then lift. That area is rebuilt from the picture around it. Undo brings it back.'],bucket:['Fill','Click an area to fill it with the colour.'],gradient:['Gradient','Drag across the layer from one colour to the other.'],rect:['Rectangle','Drag out a box on the selected picture or drawing layer.'],ellipse:['Ellipse','Drag out an ellipse on the selected picture or drawing layer.'],marquee:['Select','Drag to choose an area; drawing then stays inside it. Delete clears it.'],eyedrop:['Pick colour','Click the square to take a colour from it.']};
function setTool(t){tool=t;document.querySelectorAll('[data-tool]').forEach(function(b){b.classList.toggle('on',b.getAttribute('data-tool')===t)});sq.style.touchAction=t==='move'?'':'none';sq.style.cursor=t==='move'?'':'crosshair';
 var tp=TIPS[t]||TIPS.move;$('spa-opt-title').textContent=tp[0];$('spa-hint').textContent=tp[1];$('spa-ink').hidden=t==='move';['spa-bcolor','spa-bcolor2'].forEach(function(i){$(i).style.display=t==='heal'?'none':''});$('spa-outline').parentNode.style.display=t==='heal'?'none':'';
 if(t!=='move'&&t!=='eyedrop'){var l=L[sel];if(!l||l.type!=='image'){newDrawing()}else if(!plain(l)){say('Set Rotate to 0 on this picture to draw on it, or press + Drawing.')}else{say('');if(!l._bm)mkBitmap(l,function(ok){if(ok)all()})}}else say('')}
document.querySelectorAll('[data-tool]').forEach(function(b){b.onclick=function(){setTool(b.getAttribute('data-tool'))}});
$('spa-newdraw').onclick=function(){newDrawing();if(tool==='move')setTool('brush')};
function lp(e,l){var r=sq.getBoundingClientRect(),px=(e.clientX-r.left)/r.width*100,py=(e.clientY-r.top)/r.height*100;return{x:(px-l.x)/l.w*l._bm.width,y:(py-l.y)/l.h*l._bm.height,k:l._bm.width/(l.w/100*1000)}}
function seg(c,a,b,wd){c.lineWidth=wd;c.lineCap=c.lineJoin='round';c.beginPath();c.moveTo(a.x,a.y);c.lineTo(b.x+0.01,b.y);c.stroke()}
function drawStart(e){if(tool==='eyedrop'){eyedrop(e);return false}var l=L[sel];if(!l||l.type!=='image'||!plain(l)){say('Pick a picture or press + Drawing first.');return false}
 if(!l._bm){mkBitmap(l,function(ok){if(ok)all()});return true}
 if(tool==='bucket'){flood(l,lp(e,l));return false}
 if(tool==='heal'){pushU({l:l,c:cvCopy(l._bm),d:!!l._dirty});var hm=document.createElement('canvas');hm.width=l._bm.width;hm.height=l._bm.height;l._st=hm;l._sa=0.6;stroke={l:l,heal:true,last:lp(e,l)};drawMove(e,true);e.preventDefault();return true}
 if(SHAPET[tool]){var a=lp(e,l);pushU({l:l,c:cvCopy(l._bm),d:!!l._dirty});stroke={l:l,t:tool,a:a,fl:parseInt($('spa-bflow').value,10)/100};if(tool!=='marquee'){var st=document.createElement('canvas');st.width=l._bm.width;st.height=l._bm.height;l._st=st;l._sa=stroke.fl}else msel=null;e.preventDefault();return true}
 pushU({l:l,c:cvCopy(l._bm),d:!!l._dirty});
 var er=tool==='eraser',fl=parseInt($('spa-bflow').value,10)/100;
 stroke={l:l,er:er,fl:fl,last:lp(e,l),pen:e.pointerType==='pen'};
 if(!er){var st=document.createElement('canvas');st.width=l._bm.width;st.height=l._bm.height;l._st=st;l._sa=fl}
 drawMove(e,true);e.preventDefault();return true}
function drawMove(e,first){if(!stroke)return;if(stroke.t){shapePreview(stroke.a,lp(e,stroke.l));return}var l=stroke.l,p=lp(e,l),pr=stroke.pen&&e.pressure?Math.max(0.15,e.pressure*1.6):1,wd=Math.max(1,parseInt($('spa-bsize').value,10)*p.k*pr),c;
 if(stroke.heal){c=l._st.getContext('2d');c.save();clipTo(c,l);c.strokeStyle='#ff2d55';seg(c,stroke.last,p,wd);c.restore()}
 else if(stroke.er){c=l._bm.getContext('2d');c.save();clipTo(c,l);c.globalCompositeOperation='destination-out';c.globalAlpha=stroke.fl;c.strokeStyle='#000';seg(c,stroke.last,p,wd);c.restore()}
 else{c=l._st.getContext('2d');c.save();clipTo(c,l);c.strokeStyle=$('spa-bcolor').value;seg(c,stroke.last,p,wd);c.restore()}
 stroke.last=p;l._dirty=true;dirty=true;draw()}
function drawEnd(){if(!stroke)return;var l=stroke.l;if(stroke.heal){var hs=l._st;l._st=null;stroke=null;healRun(l,hs);return}if(stroke.t==='marquee'){stroke=null;if(msel&&(msel.w<3||msel.h<3)){msel=null}showSel();return}if(l._st){if(stroke.t)l._dirty=true;var c=l._bm.getContext('2d');c.save();c.globalAlpha=stroke.fl;clipTo(c,l);c.drawImage(l._st,0,0);c.restore();l._st=null}stroke=null;draw()}

/* remove text: rebuild what you painted over from the picture around it */
function healRun(l,mc){var b=l._bm,W=b.width,H=b.height,m=mc.getContext('2d').getImageData(0,0,W,H).data,x0=W,y0=H,x1=-1,y1=-1,i,x,y;
 for(i=0;i<W*H;i++){if(m[i*4+3]>20){x=i%W;y=(i/W)|0;if(x<x0)x0=x;if(x>x1)x1=x;if(y<y0)y0=y;if(y>y1)y1=y}}
 if(x1<0){draw();return}
 say('Healing...');draw();setTimeout(function(){var ok=healFill(l,m,x0,y0,x1,y1);l._dirty=true;dirty=true;draw();say(ok?'Done. Undo brings the text back.':'There was not enough picture around that to rebuild it. Try a smaller area.')},40)}
function healFill(l,m,bx0,by0,bx1,by1){
 /* 1 smooth the hole shut from its edge inward and relax it, so gradients carry across; 2 put the picture's own grain back in, taken from nearby clean pieces */
 var b=l._bm,c=b.getContext('2d'),W=b.width,H=b.height,PAD=50,x0=Math.max(0,bx0-PAD),y0=Math.max(0,by0-PAD),x1=Math.min(W-1,bx1+PAD),y1=Math.min(H-1,by1+PAD),w=x1-x0+1,h=y1-y0+1,N=w*h,x,y,i,j,k,t;
 var im=c.getImageData(x0,y0,w,h),d=im.data,hole=new Uint8Array(N);
 for(y=0;y<h;y++)for(x=0;x<w;x++){if(m[((y+y0)*W+x+x0)*4+3]>20)hole[y*w+x]=1}
 for(k=0;k<3;k++){var g=hole.slice();for(y=0;y<h;y++)for(x=0;x<w;x++){if(!hole[y*w+x])continue;if(x>0)g[y*w+x-1]=1;if(x<w-1)g[y*w+x+1]=1;if(y>0)g[(y-1)*w+x]=1;if(y<h-1)g[(y+1)*w+x]=1}hole=g}
 var orig=hole.slice(),kn=new Uint8Array(N),todo=[],ch=[new Float32Array(N),new Float32Array(N),new Float32Array(N)];
 for(i=0;i<N;i++){for(k=0;k<3;k++)ch[k][i]=d[i*4+k];if(hole[i])todo.push(i);else kn[i]=1}
 if(!todo.length)return true;if(todo.length>N*0.85)return false;
 var holes=todo.slice(),guard=0,dx,dy;
 while(todo.length&&guard++<600){var fr=[],rest=[],vals=[];
  for(j=0;j<todo.length;j++){i=todo[j];x=i%w;y=(i/w)|0;var s0=0,s1=0,s2=0,cn=0;
   for(dy=-1;dy<=1;dy++)for(dx=-1;dx<=1;dx++){var xx=x+dx,yy=y+dy;if(xx<0||yy<0||xx>=w||yy>=h||(!dx&&!dy))continue;var q=yy*w+xx;if(kn[q]){s0+=ch[0][q];s1+=ch[1][q];s2+=ch[2][q];cn++}}
   if(cn){fr.push(i);vals.push(s0/cn,s1/cn,s2/cn)}else rest.push(i)}
  if(!fr.length)break;
  for(j=0;j<fr.length;j++){i=fr[j];ch[0][i]=vals[j*3];ch[1][i]=vals[j*3+1];ch[2][i]=vals[j*3+2];kn[i]=1}
  todo=rest}
 if(todo.length)return false;
 var IT=Math.min(500,80+Math.round(Math.sqrt(holes.length)*4)),om=1.7,it;
 for(it=0;it<IT;it++){for(j=0;j<holes.length;j++){i=holes[j];x=i%w;y=(i/w)|0;var cn2=0,a0=0,a1=0,a2=0;
   if(x>0){a0+=ch[0][i-1];a1+=ch[1][i-1];a2+=ch[2][i-1];cn2++}if(x<w-1){a0+=ch[0][i+1];a1+=ch[1][i+1];a2+=ch[2][i+1];cn2++}
   if(y>0){a0+=ch[0][i-w];a1+=ch[1][i-w];a2+=ch[2][i-w];cn2++}if(y<h-1){a0+=ch[0][i+w];a1+=ch[1][i+w];a2+=ch[2][i+w];cn2++}
   ch[0][i]+=om*(a0/cn2-ch[0][i]);ch[1][i]+=om*(a1/cn2-ch[1][i]);ch[2][i]+=om*(a2/cn2-ch[2][i])}}
 /* grain: what is left of each clean pixel once its 7x7 neighbourhood average is taken away */
 var res=[new Float32Array(N),new Float32Array(N),new Float32Array(N)],R=3,tmp=new Float32Array(N),bl=new Float32Array(N);
 for(k=0;k<3;k++){var src=ch[k];
  for(y=0;y<h;y++){var sum=0,cnt=0;for(x=-R;x<=R;x++){if(x>=0&&x<w){sum+=src[y*w+x];cnt++}}for(x=0;x<w;x++){tmp[y*w+x]=sum/cnt;var xo=x-R,xn=x+R+1;if(xo>=0){sum-=src[y*w+xo];cnt--}if(xn<w){sum+=src[y*w+xn];cnt++}}}
  for(x=0;x<w;x++){var sum2=0,cnt2=0;for(y=-R;y<=R;y++){if(y>=0&&y<h){sum2+=tmp[y*w+x];cnt2++}}for(y=0;y<h;y++){bl[y*w+x]=sum2/cnt2;var yo=y-R,yn=y+R+1;if(yo>=0){sum2-=tmp[yo*w+x];cnt2--}if(yn<h){sum2+=tmp[yn*w+x];cnt2++}}}
  for(i=0;i<N;i++)res[k][i]=orig[i]?0:src[i]-bl[i]}
 var sg=0,sn=0;for(i=0;i<N;i+=3){if(!orig[i]){sg+=Math.abs(res[0][i])+Math.abs(res[1][i])+Math.abs(res[2][i]);sn+=3}}sg=Math.max(1.5,(sn?sg/sn:2)*1.3);
 var T=10,RANGE=Math.max(50,Math.round(Math.max(bx1-bx0,by1-by0)*0.8)),add=[new Float32Array(N),new Float32Array(N),new Float32Array(N)];
 for(var ty=0;ty<h;ty+=T)for(var tx=0;tx<w;tx+=T){var any=false;for(dy=0;dy<T&&!any;dy++)for(dx=0;dx<T;dx++){if(tx+dx<w&&ty+dy<h&&hole[(ty+dy)*w+tx+dx]){any=true;break}}
  if(!any)continue;var ok=false,sx=0,sy=0;
  for(t=0;t<150&&!ok;t++){sx=tx+Math.round((Math.random()*2-1)*RANGE);sy=ty+Math.round((Math.random()*2-1)*RANGE);if(sx<0||sy<0||sx+T>w||sy+T>h)continue;ok=true;
   for(dy=0;dy<T&&ok;dy++)for(dx=0;dx<T;dx++){var qi=(sy+dy)*w+sx+dx;if(orig[qi]||Math.abs(res[0][qi])>sg*4||Math.abs(res[1][qi])>sg*4||Math.abs(res[2][qi])>sg*4){ok=false;break}}}
  if(!ok)continue;
  for(dy=0;dy<T;dy++)for(dx=0;dx<T;dx++){if(tx+dx>=w||ty+dy>=h)continue;var di=(ty+dy)*w+tx+dx,si=(sy+dy)*w+sx+dx;if(hole[di]){add[0][di]=res[0][si];add[1][di]=res[1][si];add[2][di]=res[2][si]}}}
 for(j=0;j<holes.length;j++){i=holes[j];for(k=0;k<3;k++){var v=ch[k][i]+add[k][i];d[i*4+k]=v<0?0:v>255?255:Math.round(v)}d[i*4+3]=255}
 c.putImageData(im,x0,y0);return true}
function undo(){var k=order.pop();if(!k){say('Nothing to undo.');return}
 if(k==='d'){var u=undos.pop();if(u&&L.indexOf(u.l)>=0){var c=u.l._bm.getContext('2d');c.save();c.globalCompositeOperation='copy';c.drawImage(u.c,0,0);c.restore();u.l._dirty=true}draw();upd();return}
 var sn=snaps.pop();if(!sn){upd();return}redos.push({L:copyL(L),sel:sel});L=sn.L;sel=Math.min(sel,L.length-1);dirty=true;all();upd()}
function redo(){var r=redos.pop();if(!r)return;snaps.push({L:copyL(L),sel:sel});order.push('s');L=r.L;sel=Math.min(sel,L.length-1);dirty=true;all();upd()}
$('spa-undo').onclick=undo;$('spa-redo').onclick=redo;

/* more tools: fill, gradient, shapes, select, eyedropper */
var DRAWT={brush:1,eraser:1},SHAPET={gradient:1,rect:1,ellipse:1,marquee:1},msel=null,mbox=document.createElement('div');
mbox.style.cssText='position:absolute;border:1px dashed #fff;outline:1px dashed #000;pointer-events:none;display:none';sq.appendChild(mbox);
function showSel(){var l=msel&&msel.l;if(!l||L.indexOf(l)<0||!l._bm){mbox.style.display='none';return}mbox.style.display='block';mbox.style.left=(l.x+msel.x/l._bm.width*l.w)+'%';mbox.style.top=(l.y+msel.y/l._bm.height*l.h)+'%';mbox.style.width=(msel.w/l._bm.width*l.w)+'%';mbox.style.height=(msel.h/l._bm.height*l.h)+'%'}
function clipTo(c,l){if(msel&&msel.l===l){c.beginPath();c.rect(msel.x,msel.y,msel.w,msel.h);c.clip()}}
function hex(h){return[parseInt(h.substr(1,2),16),parseInt(h.substr(3,2),16),parseInt(h.substr(5,2),16)]}
function flood(l,pt){var b=l._bm,c=b.getContext('2d'),W=b.width,H=b.height,sx=Math.floor(pt.x),sy=Math.floor(pt.y);if(sx<0||sy<0||sx>=W||sy>=H)return;
 var x0=0,y0=0,x1=W,y1=H;if(msel&&msel.l===l){x0=Math.max(0,Math.floor(msel.x));y0=Math.max(0,Math.floor(msel.y));x1=Math.min(W,Math.ceil(msel.x+msel.w));y1=Math.min(H,Math.ceil(msel.y+msel.h));if(sx<x0||sx>=x1||sy<y0||sy>=y1)return}
 pushU({l:l,c:cvCopy(b),d:!!l._dirty});
 var im=c.getImageData(0,0,W,H),d=im.data,i0=(sy*W+sx)*4,t=[d[i0],d[i0+1],d[i0+2],d[i0+3]],col=hex($('spa-bcolor').value),a=parseInt($('spa-bflow').value,10)/100,TOL=40;
 function same(i){return Math.abs(d[i]-t[0])+Math.abs(d[i+1]-t[1])+Math.abs(d[i+2]-t[2])+Math.abs(d[i+3]-t[3])<=TOL*2}
 var seen=new Uint8Array(W*H),st=[sx,sy];
 while(st.length){var y=st.pop(),x=st.pop();if(x<x0||x>=x1||y<y0||y>=y1||seen[y*W+x])continue;var i=(y*W+x)*4;if(!same(i))continue;seen[y*W+x]=1;
  d[i]=Math.round(d[i]*(1-a)+col[0]*a);d[i+1]=Math.round(d[i+1]*(1-a)+col[1]*a);d[i+2]=Math.round(d[i+2]*(1-a)+col[2]*a);d[i+3]=Math.round(d[i+3]*(1-a)+255*a);
  st.push(x+1,y,x-1,y,x,y+1,x,y-1)}
 c.putImageData(im,0,0);l._dirty=true;dirty=true;draw()}
function eyedrop(e){var r=sq.getBoundingClientRect(),x=Math.floor((e.clientX-r.left)/r.width*1000),y=Math.floor((e.clientY-r.top)/r.height*1000);if(x<0||y<0||x>999||y>999)return;try{var d=cv.getContext('2d').getImageData(x,y,1,1).data;$('spa-bcolor').value='#'+[d[0],d[1],d[2]].map(function(v){return('0'+v.toString(16)).slice(-2)}).join('');say('Colour picked.')}catch(err){say('Could not read that colour.')}}
function shapePreview(a,b){var s=stroke,l=s.l;if(s.t==='marquee'){msel={l:l,x:Math.min(a.x,b.x),y:Math.min(a.y,b.y),w:Math.abs(b.x-a.x),h:Math.abs(b.y-a.y)};showSel();return}
 var c=l._st.getContext('2d');c.clearRect(0,0,l._st.width,l._st.height);c.save();clipTo(c,l);var col=$('spa-bcolor').value;
 if(s.t==='gradient'){var g=c.createLinearGradient(a.x,a.y,b.x,b.y);g.addColorStop(0,col);g.addColorStop(1,$('spa-bcolor2').value);c.fillStyle=g;c.fillRect(0,0,l._st.width,l._st.height)}
 else{var x=Math.min(a.x,b.x),y=Math.min(a.y,b.y),w=Math.abs(b.x-a.x),h=Math.abs(b.y-a.y);c.beginPath();if(s.t==='rect')c.rect(x,y,w,h);else c.ellipse(x+w/2,y+h/2,Math.max(0.5,w/2),Math.max(0.5,h/2),0,0,Math.PI*2);
  if($('spa-outline').checked){c.strokeStyle=col;c.lineWidth=Math.max(1,parseInt($('spa-bsize').value,10)*l._bm.width/(l.w/100*1000)/4);c.stroke()}else{c.fillStyle=col;c.fill()}}
 c.restore();draw()}
document.addEventListener('keydown',function(e){if((e.key==='Delete'||e.key==='Backspace')&&msel&&tool==='marquee'&&!/INPUT|TEXTAREA|SELECT/.test((e.target.tagName||''))){var l=msel.l;if(!l._bm)return;pushU({l:l,c:cvCopy(l._bm),d:!!l._dirty});var c=l._bm.getContext('2d');c.clearRect(msel.x,msel.y,msel.w,msel.h);l._dirty=true;dirty=true;draw();e.preventDefault()}});
/* AI pictures */
var ai=$('spa-ai');
function aiOpen(){ai.hidden=false;provUi();if(!$('spa-prompt').value)$('spa-prompt').value=C.prompt||$('spa-name').value||''}
$('spa-aibtn').onclick=function(){if(ai.hidden)aiOpen();else ai.hidden=true};
$('spa-aiclose').onclick=function(){ai.hidden=true};
function aimsg(t){$('spa-aimsg').textContent=t||''}
function post(action,data){var fd=new FormData();fd.append('action',action);fd.append('nonce',C.nonce);for(var k in data)fd.append(k,data[k]);return fetch(C.ajax,{method:'POST',body:fd,credentials:'same-origin'}).then(function(r){return r.json()})}
function fam(){var v=C.prov;return v==='openai'?'openai':(v==='gemini'?'gemini':(/^together/.test(v)?'together':''))}
function provUi(){$('spa-provname').textContent=(C.provs&&C.provs[C.prov])||C.prov}
function claimPick(u){addPicture(u,'AI picture','top');aimsg('Added on top.');return Promise.resolve()}
function backPick(u){addPicture(u,'AI picture',true);aimsg('Added to the back layer.')}
var prevU='';
function prevOpen(u){prevU=u;$('spa-previmg').src=u;$('spa-prev').hidden=false}
function prevClose(){$('spa-prev').hidden=true;$('spa-previmg').removeAttribute('src')}
$('spa-prevx').onclick=prevClose;$('spa-prev').addEventListener('click',function(e){if(e.target===$('spa-prev'))prevClose()});
$('spa-prevtop').onclick=function(){claimPick(prevU);prevClose()};$('spa-prevback').onclick=function(){backPick(prevU);prevClose()};
function aiShow(u){var g=$('spa-aigrid'),b=document.createElement('button');b.type='button';b.className='spa-aipic';b.draggable=true;var im=document.createElement('img');im.src=u;im.alt='';b.appendChild(im);
 b.addEventListener('dragstart',function(e){e.dataTransfer.setData('application/x-spa-pick',u);e.dataTransfer.effectAllowed='copy'});b.onclick=function(){prevOpen(u)};g.insertBefore(b,g.firstChild)}
var hPage=0,hBusy=false,hMore=false;function hSync(){$('spa-aihmore').hidden=$('spa-aihgrid').hidden||!hMore}
function aiHist(it){var g=$('spa-aihgrid'),b=document.createElement('button');b.type='button';b.className='spa-aipic';b.draggable=true;b.title=(it.p?it.p+' - ':'')+it.d;var im=document.createElement('img');im.loading='lazy';im.src=it.t;im.alt='';b.appendChild(im);
 b.addEventListener('dragstart',function(e){e.dataTransfer.setData('application/x-spa-pick',it.u);e.dataTransfer.effectAllowed='copy'});b.onclick=function(){if(it.p&&!$('spa-prompt').value)$('spa-prompt').value=it.p;prevOpen(it.u)};g.appendChild(b)}
function histLoad(){if(hBusy)return;hBusy=true;$('spa-aihmsg').textContent='Loading...';post('songpress_art_history',{page:hPage+1}).then(function(j){hBusy=false;if(!j.success){$('spa-aihmsg').textContent='Could not load them.';return}hPage++;j.data.items.forEach(aiHist);hMore=!!j.data.more;hSync();$('spa-aihmsg').textContent=hPage===1&&!j.data.items.length?'Nothing here yet. Pictures you make are kept and show up here.':(hPage===1?'Press one to see it larger or drag it onto the square. Pressing it also brings back its description.':'')}).catch(function(){hBusy=false;$('spa-aihmsg').textContent='Could not load them.'})}
$('spa-aihbtn').onclick=function(){var g=$('spa-aihgrid');g.hidden=!g.hidden;$('spa-aihbtn').textContent=g.hidden?'Show':'Hide';hSync();if(!g.hidden&&!hPage)histLoad()};
$('spa-aihmore').onclick=histLoad;
function aiShowAll(a){a.slice().reverse().forEach(aiShow);aimsg('Press a picture to see it larger, or drag one onto the square to put it on the top layer.')}
function aiDone(){$('spa-aigo').disabled=false}
function aiFail(j){aiDone();aimsg((j&&j.data&&j.data.message)||'Nothing came back');if(j&&j.data&&j.data.need_key)provUi()}
function hordePoll(job,n){if(n>90){aiDone();aimsg('The AI Horde is busy. Try again in a few minutes.');return}
 setTimeout(function(){post('songpress_art_horde',{job:job}).then(function(j){if(!j.success){aiFail(j);return}if(j.data.images){aiDone();aiShowAll(j.data.images);return}aimsg('Waiting in the AI Horde queue'+(j.data.queue?' (place '+j.data.queue+')':'')+(j.data.wait?', about '+j.data.wait+' s':'')+'…');hordePoll(job,n+1)}).catch(function(){aiDone();aimsg('The request failed. Try again.')})},n?4000:500)}
$('spa-aigo').onclick=function(){var pv=C.prov;
 aimsg(pv==='horde'?'Sending to the AI Horde…':'Making three pictures… this takes a few seconds.');$('spa-aigo').disabled=true;var d={prompt:$('spa-prompt').value,cover:$('spa-aicover').checked?1:0};
 if(pv==='horde'){post('songpress_art_horde',d).then(function(j){if(!j.success){aiFail(j);return}hordePoll(j.data.job,0)}).catch(function(){aiDone();aimsg('The request failed. Try again.')});return}
 d.provider=pv;post('songpress_art_generate',d).then(function(j){if(!j.success){aiFail(j);return}aiDone();aiShowAll(j.data.images)}).catch(function(){aiDone();aimsg('The request failed. Try again.')})};
/* drag to move, corner to resize */
var hitc=document.createElement('canvas');hitc.width=hitc.height=200;
function inBox(l,p){return p.x>=l.x&&p.x<=l.x+l.w&&p.y>=l.y&&p.y<=l.y+l.h}
function hitAt(l,p){if(!inBox(l,p))return false;if(l.type!=='image')return true;try{var x=hitc.getContext('2d');x.clearRect(0,0,200,200);paint(x,200,[Object.assign({},l,{visible:1,opacity:1})]);var d=x.getImageData(Math.max(0,Math.min(199,Math.floor(p.x*2))),Math.max(0,Math.min(199,Math.floor(p.y*2))),1,1).data;return d[3]>12}catch(err){return true}}
var ted=null;
function editText(i){var l=L[i];if(!l||l.type!=='text')return;sel=i;all();closeEd();var ta=document.createElement('textarea');ta.className='spa-inline';ta.value=l.text;ta.style.left=l.x+'%';ta.style.top=l.y+'%';ta.style.width=Math.max(l.w,12)+'%';ta.style.height=Math.max(l.h,8)+'%';ta.style.fontFamily=fontCss(l.font||'sans-serif');ta.style.textAlign=l.align;sq.appendChild(ta);ted=ta;var fresh=true;
 ta.addEventListener('input',function(){if(fresh){snap();fresh=false}l.text=ta.value;dirty=true;draw();var pt2=$('spa-text');if(pt2)pt2.value=ta.value;var nm=document.querySelector('#spa-layers li.on .spa-nm');if(nm)nm.textContent=lname(l)});
 ta.addEventListener('keydown',function(e){e.stopPropagation();if(e.key==='Escape'||(e.key==='Enter'&&(e.metaKey||e.ctrlKey))){closeEd()}});ta.addEventListener('blur',closeEd);ta.addEventListener('pointerdown',function(e){e.stopPropagation()});ta.focus();ta.select()}
function closeEd(){if(ted){var t=ted;ted=null;if(t.parentNode)t.parentNode.removeChild(t)}}
sq.addEventListener('dblclick',function(e){if(tool!=='move')return;var p=pt(e);for(var i=L.length-1;i>=0;i--){var l=L[i];if(l.type==='text'&&l.visible&&inBox(l,p)){e.preventDefault();editText(i);return}}});
var drag=null;
function pt(e){var r=sq.getBoundingClientRect();return{x:(e.clientX-r.left)/r.width*100,y:(e.clientY-r.top)/r.height*100}}
sq.addEventListener('pointerdown',function(e){if(tool!=='move'){if(drawStart(e)){sq.setPointerCapture(e.pointerId)}return}var p=pt(e);
 if(e.target===hd){snap();drag={m:'size',p:p,l:L[sel],o:{w:L[sel].w,h:L[sel].h}};sq.setPointerCapture(e.pointerId);e.preventDefault();return}
 var hit=-1,cur=L[sel];if(cur&&cur.type!=='canvas'&&cur.visible&&!e.altKey&&hitAt(cur,p))hit=sel;
 if(hit<0){for(var i=L.length-1;i>=0;i--){var l=L[i];if(l.type==='canvas'||!l.visible)continue;if(e.altKey&&i===sel)continue;if(hitAt(l,p)){hit=i;break}}}
 if(hit>=0){snap();sel=hit;drag={m:'move',p:p,l:L[sel],o:{x:L[sel].x,y:L[sel].y}};sq.setPointerCapture(e.pointerId);rail();props();draw()}
});
sq.addEventListener('pointermove',function(e){if(stroke){drawMove(e);return}if(!drag)return;var p=pt(e),dx=p.x-drag.p.x,dy=p.y-drag.p.y,l=drag.l;
 if(drag.m==='move'){l.x=Math.round((drag.o.x+dx)*10)/10;l.y=Math.round((drag.o.y+dy)*10)/10}else{l.w=Math.max(1,Math.round((drag.o.w+dx)*10)/10);l.h=Math.max(1,Math.round((drag.o.h+dy)*10)/10)}
 dirty=true;draw()});
function end(){if(stroke){drawEnd();return}if(drag){drag=null;props()}}sq.addEventListener('pointerup',end);sq.addEventListener('pointercancel',end);
/* output */
function render(size){var c=document.createElement('canvas'),x=c.getContext('2d');c.width=c.height=size;x.imageSmoothingQuality='high';paint(x,size);return c}
function mime(){return $('spa-type').value||'image/png'}
function ext(t){var m=t||mime();return m==='image/jpeg'?'.jpg':(m==='image/webp'?'.webp':'.png')}
function blob(size,type,q){return new Promise(function(res,rej){var c=render(size);try{c.toBlob(function(b){b?res(b):rej(new Error('x'))},type||'image/png',q||0.92)}catch(e){rej(e)}})}
function thumbData(){try{var c=document.createElement('canvas');c.width=c.height=120;c.getContext('2d').drawImage(cv,0,0,120,120);return c.toDataURL('image/jpeg',0.7)}catch(e){return ''}}
/* A finished cover is 3000 x 3000, the size DistroKid and the stores ask for. A PNG that size can be too heavy to upload or carry around, so past HEAVY it becomes a JPEG. */
var FULL=3000,HEAVY=8e6;
function fname(){var s=($('spa-serial').value||'').trim(),n=($('spa-name').value||'cover').trim();return (s&&n.indexOf(s)<0?s+' ':'')+n}
/* cover is the work the picture goes on ({serial, title}), or nothing to save the project alone */
function save(cover){
 var fd=new FormData();fd.append('action','songpress_art_save');fd.append('nonce',C.nonce);fd.append('id',id);fd.append('for',C.for||0);fd.append('name',$('spa-name').value);fd.append('serial',$('spa-serial').value);fd.append('layers',JSON.stringify(L,function(k,v){return k.charAt(0)==='_'?undefined:v}));fd.append('thumb',thumbData());
 say(cover?'Rendering the cover…':'Saving…');
 var go=function(b){if(b){fd.append('file',b,'cover-'+Date.now()+ext(type));if(cover)fd.append('set_cover','1')}
  return fetch(C.ajax,{method:'POST',body:fd,credentials:'same-origin'}).then(function(r){return r.json()}).then(function(j){if(!j.success){say((j.data&&j.data.message)||'Could not save');return}
   id=j.data.id;dirty=false;say(cover?(j.data.cover?'Saved, and set as the cover of '+cover.serial+' '+cover.title+(used<w?' (shrunk to '+used+'px to fit this server\'s upload limit)':'')+'.':(j.data.note||'Saved. Add the work\'s serial to set it as the cover.')):(j.data.note||'Saved.'));if(!C.id||(C.for||0)!==(j.data.for||0)){C.id=id;history.replaceState(null,'',j.data.url)}onWork(j.data);refreshList(j.data.id)}).catch(function(){say('Could not save')})};
 var w=cover?FULL:1000,used=w,limit=C.max?C.max*0.9:Infinity,type=cover?mime():'image/png',fit=function(x){return blob(x,type).then(function(b){if(cover&&type!=='image/jpeg'&&b.size>Math.min(limit,HEAVY)){type='image/jpeg';return fit(x)}if(cover&&b.size>limit&&x>600){return fit(Math.round(x*0.8))}used=x;return b})};
 return fit(w).then(go,function(){say('A picture on this project could not be copied into the cover (it is hosted elsewhere). Save the project without the cover, or upload that picture here.')});
}
function flush(){var jobs=L.filter(function(l){return l._bm&&l._dirty});if(!jobs.length)return Promise.resolve();say('Saving your drawing…');
 return jobs.reduce(function(p,l){return p.then(function(){return new Promise(function(res,rej){try{l._bm.toBlob(function(b){if(!b){rej(new Error('x'));return}var fd=new FormData();fd.append('action','songpress_upload');fd.append('nonce',C.upload);fd.append('file',b,'drawing-'+Date.now()+'.png');
  fetch(C.ajax,{method:'POST',body:fd,credentials:'same-origin'}).then(function(r){return r.json()}).then(function(j){if(!j.success){rej(new Error((j.data&&j.data.message)||'Upload failed'));return}l.src=j.data.url;l._dirty=false;res()},rej)},'image/png')}catch(e){rej(e)}})})},Promise.resolve())}
function go(c){return flush().then(function(){return save(c)},function(e){say('Could not save the drawing: '+(e&&e.message||''))})}
$('spa-save').onclick=function(){go(false)};
/* Apply to serial: one press finds the work and sets its cover. A second press while the first is on its way does nothing. */
var applying=false;
$('spa-cover').onclick=function(){if(applying)return;var s=$('spa-serial').value.trim();if(!s){say('Type the work\'s serial first (for example 2008-02).');return}
 applying=true;
 post('songpress_art_lookup',{serial:s}).then(function(j){if(!j.success){say((j.data&&j.data.message)||'No work has that serial.');return}
  $('spa-serial').value=j.data.serial;return go(j.data)},function(){say('Could not reach the site. The cover was not changed.')}).then(function(){applying=false},function(){applying=false;say('Could not save')})};
$('spa-down').onclick=function(){blob(FULL,mime()).then(function(b){var a=document.createElement('a');a.href=URL.createObjectURL(b);a.download=fname().replace(/[\\/:*?"<>|]+/g,'-')+ext();document.body.appendChild(a);a.click();setTimeout(function(){URL.revokeObjectURL(a.href);a.remove()},500)},function(){say('A picture on this project is hosted elsewhere and cannot be exported.')})};
window.addEventListener('beforeunload',function(e){if(dirty){e.preventDefault();e.returnValue=''}});
/* helpers: grid, safe area, small sizes, shortcuts, flip, title and band */
function tog(id,fn){var b=$(id);b.onclick=function(){var on=b.getAttribute('aria-pressed')!=='true';b.setAttribute('aria-pressed',on?'true':'false');b.classList.toggle('on',on);fn(on)}}
$('spa-grid').onclick=function(){var g=$('spa-gridov');g.hidden=!g.hidden;this.classList.toggle('on',!g.hidden)};
tog('spa-safe',function(on){$('spa-safeov').hidden=!on});
tog('spa-small',function(on){$('spa-smallprev').hidden=!on;smalls()});
$('spa-keys').onclick=function(){$('spa-keyhelp').hidden=!$('spa-keyhelp').hidden};
$('spa-flip').onclick=function(){var l=L[sel];if(!l||l.type==='canvas'){say('Pick a layer to flip.');return}snap();l.flip=l.flip?0:1;dirty=true;draw();rail()};
$('spa-addtitle').onclick=function(){var s=$('spa-serial').value.trim(),go2=function(t,b){snap();var n=0;if(t){L.push(blank({type:'text',name:'Title',x:6,y:6,w:88,h:22,text:t,font:'Impact',size:90,color:'#ffffff',valign:'top',shadow:0.6}));n++}if(b){L.push(blank({type:'text',name:'Band',x:6,y:80,w:88,h:14,text:b,font:'Impact',size:48,color:'#ffffff',valign:'bottom',shadow:0.6}));n++}if(n){sel=L.length-1;dirty=true;all()}if(b&&LIB.logo){var m=LIB.logo.filter(function(g){return g.name.toLowerCase()===String(b).toLowerCase()})[0];if(m)addLogo(m)}};
 if(s){post('songpress_art_lookup',{serial:s}).then(function(j){if(j.success)go2(j.data.title,j.data.band);else go2($('spa-name').value,'')})}else go2($('spa-name').value,'')};
document.addEventListener('keydown',function(e){var tg=(e.target.tagName||'');if(/INPUT|TEXTAREA|SELECT/.test(tg)||e.target.isContentEditable)return;
 var m=e.metaKey||e.ctrlKey;if(m&&(e.key==='z'||e.key==='Z')){e.preventDefault();if(e.shiftKey)redo();else undo();return}if(m&&(e.key==='y')){e.preventDefault();redo();return}
 var l=L[sel];if(!l||l.type==='canvas'||tool!=='move')return;
 if(e.key==='Delete'||e.key==='Backspace'){e.preventDefault();snap();L.splice(sel,1);sel=Math.max(0,Math.min(sel,L.length-1));dirty=true;all();return}
 var st=e.shiftKey?2:0.5,mv={ArrowLeft:[-st,0],ArrowRight:[st,0],ArrowUp:[0,-st],ArrowDown:[0,st]}[e.key];if(mv){e.preventDefault();snap();l.x=Math.round((l.x+mv[0])*10)/10;l.y=Math.round((l.y+mv[1])*10)/10;dirty=true;draw();props()}});
/* projects on the left. C.for is the work you came from: every project you open is for that work, and another work's project opens as a copy, so that work keeps its own. */
function onWork(d){if(d.serial)C.serial=d.serial;if(!d.for||d.for===C.for)return;C.for=d.for;document.querySelectorAll('#spa-plist a, .spa-projects a.spa-plus').forEach(function(a){a.setAttribute('href',a.getAttribute('href').replace(/([?&]for=)\d+/,'$1'+d.for))})}
function refreshList(cur){document.querySelectorAll('#spa-plist li').forEach(function(li){li.classList.toggle('on',+li.getAttribute('data-id')===cur)});var has=document.querySelector('#spa-plist li[data-id="'+cur+'"]');if(!has){var li=document.createElement('li');li.setAttribute('data-id',cur);li.className='on';li.innerHTML='<a href="'+esc(location.href)+'"><span class="spa-pt"></span><span class="spa-pn">x</span></a>';$('spa-plist').insertBefore(li,$('spa-plist').firstChild);has=li}
 var t=thumbData(),sp=has.querySelector('.spa-pt');if(t)sp.innerHTML='<img alt="" src="'+t+'">';var pn=has.querySelector('.spa-pn');if(pn&&pn.firstChild)pn.firstChild.nodeValue=$('spa-name').value||'Untitled art'}
$('spa-plist').addEventListener('click',function(e){var a=e.target.closest('a');if(!a)return;var li=a.closest('li');if(li&&+li.getAttribute('data-id')===id)return;
 if(C.for&&$('spa-serial').value.trim()===C.serial){if(dirty&&!window.confirm('This art has changes that are not saved. Leave without saving?')){e.preventDefault();return}dirty=false;return}
 e.preventDefault();askOpen(li,a.href)});
function askOpen(li,href){var old=document.getElementById('spa-ask');if(old)old.remove();var nm=li.querySelector('.spa-pn').firstChild.nodeValue,ser=li.getAttribute('data-serial')||'',ed=li.getAttribute('data-edit')||'',pid=li.getAttribute('data-id');
 var d=document.createElement('div');d.id='spa-ask';d.className='spa-ask';d.innerHTML='<div class="spa-askbox" role="dialog"><h4></h4><p></p><div class="spa-askbtns"></div></div>';document.body.appendChild(d);
 d.querySelector('h4').textContent=nm;var cur=($('spa-serial').value||'').trim(),tgt=cur||ser;d.querySelector('p').textContent='Is this a new project? A new one starts as a copy and is added to '+(tgt?'the work '+tgt:'no work yet')+'. Or update the old one.';
 var bx=d.querySelector('.spa-askbtns');
 function btn(t,cls,fn){var b=document.createElement('button');b.type='button';b.className=cls;b.textContent=t;b.onclick=fn;bx.appendChild(b)}
 function leave(u){if(dirty&&!window.confirm('This art has changes that are not saved. Leave without saving?'))return;dirty=false;location.href=u}
 btn('New project'+(tgt?' for '+tgt:''),'spe-save',function(){leave(C.list+(C.list.indexOf('?')<0?'?':'&')+'art=new&from='+pid+(cur?'&to='+encodeURIComponent(cur):''))});
 btn('Update the old one','spe-btn',function(){leave(href)});
 if(ed)btn('Open its work in the Works editor','spe-btn',function(){leave(ed)});
 btn('Cancel','spe-btn',function(){d.remove()});
 d.addEventListener('click',function(e){if(e.target===d)d.remove()});document.addEventListener('keydown',function k(e){if(e.key==='Escape'){d.remove();document.removeEventListener('keydown',k)}})}
$('spa-plist').addEventListener('dblclick',function(e){var li=e.target.closest('li');if(!li||!e.target.closest('.spa-pn'))return;e.preventDefault();var pid=+li.getAttribute('data-id'),cur=li.querySelector('.spa-pn').firstChild.nodeValue,v=window.prompt('Rename this art',cur);if(!v||!v.trim()||v===cur)return;post('songpress_art_rename',{id:pid,name:v.trim()}).then(function(j){if(j.success){li.querySelector('.spa-pn').firstChild.nodeValue=j.data.name;if(pid===id)$('spa-name').value=j.data.name}else say((j.data&&j.data.message)||'Could not rename')})});
/* elements and templates */
var LIB={el:[],tpl:[],logo:[]};
function libCall(kind,op,extra){return post('songpress_art_lib',Object.assign({kind:kind,op:op},extra||{})).then(function(j){if(j.success){LIB=j.data;libDraw()}else say((j.data&&j.data.message)||'Could not do that');return j})}
function libDraw(){logoDraw();var e=$('spa-els');e.innerHTML='';if(!LIB.el.length)e.innerHTML='<p class="spe-help">Press + to keep the selected layer here.</p>';
 LIB.el.forEach(function(it){var b=document.createElement('div');b.className='spa-el';b.title=it.name+' (click to add, double-click to rename, × to remove)';var th=thumb(blank(it.layer));var wrap=document.createElement('button');wrap.type='button';wrap.appendChild(th);var x=document.createElement('i');x.textContent='×';b.appendChild(wrap);b.appendChild(x);
  wrap.onclick=function(){snap();var l=blank(JSON.parse(JSON.stringify(it.layer)));l.x=Math.min(l.x+3,90);L.push(l);sel=L.length-1;dirty=true;all()};
  wrap.ondblclick=function(){var v=window.prompt('Name',it.name);if(v&&v.trim())libCall('el','rename',{item:it.id,name:v.trim()})};
  x.onclick=function(ev){ev.stopPropagation();if(window.confirm('Remove "'+it.name+'" from Elements?'))libCall('el','delete',{item:it.id})};e.appendChild(b)});
 var t=$('spa-tpls');t.innerHTML='';if(!LIB.tpl.length)t.innerHTML='<li class="spe-help">Press + to keep the layers above the canvas as a template.</li>';
 LIB.tpl.forEach(function(it){var li=document.createElement('li');li.innerHTML='<button type="button"></button><i>×</i>';var b=li.firstChild;b.textContent=it.name+' ('+it.layers.length+')';
  b.onclick=function(){snap();it.layers.forEach(function(l){L.push(blank(JSON.parse(JSON.stringify(l))))});sel=L.length-1;dirty=true;all()};
  b.ondblclick=function(){var v=window.prompt('Name',it.name);if(v&&v.trim())libCall('tpl','rename',{item:it.id,name:v.trim()})};
  li.lastChild.onclick=function(){if(window.confirm('Remove template "'+it.name+'"?'))libCall('tpl','delete',{item:it.id})};t.appendChild(li)})}
function clean(o){return JSON.parse(JSON.stringify(o,function(k,v){return k.charAt(0)==='_'?undefined:v}))}
$('spa-elsave').onclick=function(){var l=L[sel];if(!l||l.type==='canvas'){say('Pick a layer first, then press + to keep it.');return}
 flush().then(function(){libCall('el','save',{data:JSON.stringify({name:lname(l),layer:clean(l)})}).then(function(j){if(j&&j.success)say('Kept in Elements.')})},function(e){say('Could not keep it: '+(e&&e.message||''))})};
$('spa-tplsave').onclick=function(){var ls=L.filter(function(l){return l.type!=='canvas'});if(!ls.length){say('Add layers above the canvas first.');return}var v=window.prompt('Name this template',($('spa-name').value||'Template'));if(!v||!v.trim())return;
 flush().then(function(){libCall('tpl','save',{data:JSON.stringify({name:v.trim(),layers:clean(L.filter(function(l){return l.type!=='canvas'}))})}).then(function(j){if(j&&j.success)say('Template saved.')})},function(e){say('Could not save it: '+(e&&e.message||''))})};
function addLogo(lg){var im=new Image();im.onload=function(){var ar=im.naturalWidth/im.naturalHeight,w=ar>=1?34:20,h=w/ar;if(h>34){h=34;w=h*ar}snap();var l=blank({type:'image',name:lg.name+' logo',src:lg.url,x:3,y:Math.max(0,100-h-3),w:w,h:h});L.push(l);sel=L.length-1;dirty=true;all()};im.onerror=function(){say('That logo could not be loaded.')};im.src=lg.url}
function logoDraw(){var e=$('spa-logos');e.innerHTML='';var ls=LIB.logo||[];if(!ls.length){e.innerHTML='<p class="spe-help">Press + or drop logo pictures here. These are only for the art, separate from the pictures on People.</p>';return}
 ls.forEach(function(lg){var b=document.createElement('div');b.className='spa-el';b.title=lg.name+' (click to add as an editable layer, double-click to rename, × to remove)';var btn=document.createElement('button');btn.type='button';var im=document.createElement('img');im.src=lg.url;im.alt=lg.name;im.loading='lazy';btn.appendChild(im);var x=document.createElement('i');x.textContent='×';b.appendChild(btn);b.appendChild(x);
  btn.onclick=function(){addLogo(lg)};btn.ondblclick=function(){var v=window.prompt('Name',lg.name);if(v&&v.trim())libCall('logo','rename',{item:lg.id,name:v.trim()})};
  x.onclick=function(ev){ev.stopPropagation();if(window.confirm('Remove "'+lg.name+'" from Band logos? Art already using it keeps it.'))libCall('logo','delete',{item:lg.id})};e.appendChild(b)})}
function uploadLogos(files){var list=Array.prototype.slice.call(files).filter(function(f){return /^image\//.test(f.type)});if(!list.length){say('Choose picture files.');return}
 list.reduce(function(pr,f){return pr.then(function(){say('Uploading '+f.name+'…');var fd=new FormData();fd.append('action','songpress_upload');fd.append('nonce',C.upload);fd.append('file',f);
  return fetch(C.ajax,{method:'POST',body:fd,credentials:'same-origin'}).then(function(r){return r.json()}).then(function(j){if(!j.success){say((j.data&&j.data.message)||'Upload failed');return}
   return libCall('logo','save',{data:JSON.stringify({name:f.name.replace(/\.[^.]+$/,'').replace(/[-_]+/g,' ').trim()||'Logo',url:j.data.url})})})})},Promise.resolve()).then(function(){say('Logos saved.')},function(){say('Upload failed')})}
$('spa-logofile').onchange=function(e){uploadLogos(e.target.files);e.target.value=''};
(function(){var e=$('spa-logos');['dragenter','dragover'].forEach(function(n){e.addEventListener(n,function(ev){if(ev.dataTransfer&&[].indexOf.call(ev.dataTransfer.types||[],'Files')>-1){ev.preventDefault();e.classList.add('over')}})});e.addEventListener('dragleave',function(){e.classList.remove('over')});e.addEventListener('drop',function(ev){e.classList.remove('over');if(ev.dataTransfer&&ev.dataTransfer.files&&ev.dataTransfer.files.length){ev.preventDefault();uploadLogos(ev.dataTransfer.files)}})})();
libCall('el','list');
setTool('move');all();
if(C.copy)say('This is a copy of "'+C.copy.name+'"'+(C.serial?' for '+C.serial:'')+'. '+(C.copy.serial?C.copy.serial+' keeps its own project and cover.':'The project itself stays as it is.'));
})();
