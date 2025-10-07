<?php require __DIR__ .'/_boot.php'; ?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>VDubRadio Cart Wall</title>
<link rel="stylesheet" href="cartwall.css?v=6.4">
<meta http-equiv="Cache-Control" content="no-store, no-cache, must-revalidate, max-age=0">
<meta http-equiv="Pragma" content="no-cache">
<meta http-equiv="Expires" content="0">
</head>
<body>
<header class="cw-header">
  <div class="left">
    <h1>VDubRadio Cart Wall</h1>
    <div class="subtitle">Logged in as <strong><?= htmlspecialchars($DJ_USERNAME) ?></strong> <?= $IS_ADMIN?'(Admin)':'' ?></div>
  </div>
  <div class="banks-wrap"><div class="banks" id="banks"></div><div class="banks-other"><button id="otherToggle" class="bank-btn other">Other Pads ▾</button><div id="otherMenu" class="other-menu hidden"></div></div><a class="manage" href="admin.php">Manage</a></div></header>

<main>
  <div id="grid" class="grid"></div>
  <div id="status" class="status hidden"></div>
</main>

<input type="file" id="padUploadInput" accept=".mp3,.wav,audio/mpeg,audio/wav" class="hidden">

<!-- Edit modal -->
<div id="editorModal" class="modal hidden" aria-hidden="true">
  <div class="modal-card" role="dialog" aria-modal="true">
    <div class="modal-header">
      <h3>Edit Cart</h3>
      <button id="editorClose" class="icon-btn" aria-label="Close">✕</button>
    </div>
    <div class="modal-body">
      <div class="form-row">
        <label for="edLabel">Label</label>
        <input id="edLabel" placeholder="Cart label">
      </div>
      <div class="form-row">
        <label>Colour</label>
        <div class="swatch-row" id="edPalette"></div>
        <input id="edColor" placeholder="#RRGGBB" style="max-width:140px;margin-left:8px">
      </div>
      <div class="form-row">
        <label>Trim (ms)</label>
        <input id="edIn" type="number" min="0" step="10" value="0"> to <input id="edOut" type="number" min="0" step="10" placeholder="end">
      </div>
      <div class="form-row">
        <label>Waveform</label>
        <canvas id="edWave" width="560" height="160" class="wave"></canvas>
      </div>
      <div class="form-row">
        <label>Preview</label>
        <button id="edPlay" class="icon-btn">Play Selection</button>
      </div>
      <div class="form-row">
        <label>Upload audio</label>
        <button id="edUploadBtn" class="icon-btn">Choose File…</button>
        <span id="edUploadName" class="muted" style="margin-left:8px"></span>
        <input id="edUploadInput" type="file" accept=".mp3,.wav,audio/mpeg,audio/wav" class="hidden">
      </div>
    </div>
    <div class="modal-actions">
      <button id="editorSave" class="arm">Save</button>
    </div>
  </div>
</div>

<script>
let audioCtx=null, masterGain, armed=false, buffers=new Map(), playing=new Set();

// v6.5-stable-refresh-mute globals
window.padMute = window.padMute || new Map();
window.playingById = window.playingById || new Map();
const padMute = window.padMute;
const playingById = window.playingById;
let activeCategoryId=null, categories=[], username=<?= json_encode($DJ_USERNAME) ?>, isAdmin=<?= json_encode($IS_ADMIN) ?>;

function dbToGain(db){ return Math.pow(10, db/20); }
async function armAudio(){ if(armed)return; const Ctx = window.AudioContext||window.webkitAudioContext; audioCtx = new Ctx({latencyHint:'interactive'}); masterGain = audioCtx.createGain(); masterGain.connect(audioCtx.destination); armed=true; }
let unlocking=false;
async function unlockAudio(){
  if(!audioCtx){ await armAudio(); }
  if(unlocking) return;
  unlocking = true;
  try { await audioCtx.resume(); } catch(_){}
  try {
    const b = audioCtx.createBuffer(1, 1, 22050); // 1-sample buffer
    const s = audioCtx.createBufferSource(); s.buffer = b; s.connect(masterGain); s.start(0);
  } catch(_){}
  // extra resume after start() helps on iOS
  try { await audioCtx.resume(); } catch(_){}
  setTimeout(()=>{ unlocking=false; }, 0);
}
let armedHook=false; function ensureAudio(){ if(!armedHook){ armedHook=true; armAudio(); } }
['pointerdown','touchstart','keydown'].forEach(evt=>document.addEventListener(evt, async ()=>{ ensureAudio(); await unlockAudio(); }, {once:true}));
document.addEventListener('visibilitychange', async ()=>{ if(document.visibilityState==='visible'){ await unlockAudio(); } });

async function fetchJSON(url,opts={}){
  const res = await fetch(url,Object.assign({credentials:'same-origin'},opts));
  if(!res.ok) { throw new Error('HTTP '+res.status); }
  return await res.json();
}

function showStatus(msg){ const s=document.getElementById('status'); s.textContent=msg; s.classList.remove('hidden'); }
function hideStatus(){ document.getElementById('status').classList.add('hidden'); }

async function loadCategories(){
  try{
    const data=await fetchJSON('api.php?action=list_categories');
    categories=data.categories;

    const bar=document.getElementById('banks'); bar.innerHTML='';
    const otherMenu = document.getElementById('otherMenu'); otherMenu.innerHTML='';

    const core = categories.filter(c=>c.type==='core');
    const mine = categories.filter(c=>c.type==='user' && c.owner_username===username);
    const others = categories.filter(c=>c.type==='user' && c.owner_username!==username);

    function addBtn(container, c){
      const b=document.createElement('button');
      b.className='bank-btn'; b.textContent=c.name;
      b.title=c.type==='core'?'Core category (admin-managed)':(c.owner_username===username?'Your category':'User category');
      b.onclick=()=>{ switchCategory(c.id); hideOtherMenu(); };
      container.appendChild(b);
    }

    core.forEach(c=>addBtn(bar,c));
    mine.forEach(c=>addBtn(bar,c));

    // Build Other Pads dropdown
    if (others.length){
      const ol = document.createElement('div');
      ol.className = 'other-list';
      others.forEach(c=>{
        const it = document.createElement('button');
        it.className = 'other-item';
        it.textContent = c.name;
        it.onclick=()=>{ switchCategory(c.id); hideOtherMenu(); };
        ol.appendChild(it);
      });
      otherMenu.appendChild(ol);
    } else {
      otherMenu.appendChild(document.createTextNode('No other pads'));
    }

    // Toggle behaviour
    const toggle = document.getElementById('otherToggle');
    toggle.onclick = (e)=>{
      e.stopPropagation();
      otherMenu.classList.toggle('hidden');
      toggle.classList.toggle('open');
    };
    document.addEventListener('click', hideOtherMenu);

    // pick first category sensibly: mine first, else core, else others
    const first = (mine[0] || core[0] || others[0]);
    if(first) switchCategory(first.id);
  }catch(e){ showStatus('Error loading categories: '+e.message); }
}
function hideOtherMenu(){ const m=document.getElementById('otherMenu'); const t=document.getElementById('otherToggle'); if(!m) return; m.classList.add('hidden'); t&&t.classList.remove('open'); }

async function switchCategory(categoryId){
  activeCategoryId=categoryId;
  // Clear all actives
  document.querySelectorAll('.bank-btn').forEach(btn=>btn.classList.remove('active'));
  document.querySelectorAll('.other-item').forEach(btn=>btn.classList.remove('active'));
  // Try to find the button in main banks
  const barBtns = Array.from(document.querySelectorAll('#banks .bank-btn'));
  const idx = categories.findIndex(c=>c.id===categoryId);
  const targetCat = categories[idx];
  let applied = false;
  barBtns.forEach(btn => {
    if (btn.textContent === (targetCat?targetCat.name:'')) {
      btn.classList.add('active'); applied = true;
    }
  });
  // If not in main, try in Other Pads list
  if (!applied) {
    Array.from(document.querySelectorAll('.other-item')).forEach(btn => {
      if (btn.textContent === (targetCat?targetCat.name:'')) {
        btn.classList.add('active');
      }
    });
  }
  // Ensure the toggle itself is not highlighted as active
  const toggle = document.getElementById('otherToggle');
  toggle && toggle.classList.remove('active');

  try{
    const data=await fetchJSON('api.php?action=get_category&category_id='+categoryId);
    renderGrid(data.carts);
    if(!armed) ensureAudio();
    await Promise.all(data.carts.filter(c=>c.has_asset).map(c=>preload(c.asset_url,c.id)));
    hideStatus();
  }catch(e){ showStatus('Error loading pads: '+e.message); }
}

async function preload(url,key){
  if(buffers.has(key) || !url) return;
  const resp=await fetch(url,{credentials:'same-origin',cache:'reload'});
  const arr=await resp.arrayBuffer();
  const buf=await audioCtx.decodeAudioData(arr);
  buffers.set(key,buf);
}


// v6.5-stable-refresh-mute2: helper to (re)add a mute icon to a pad
function addMuteIcon(pad, cart){
  try{
    // avoid duplicates
    const existing = pad.querySelector('.mute-icon');
    if (existing) return;
    const m = document.createElement('button');
    m.className = 'mute-icon';
    m.setAttribute('aria-label','Mute');
    m.innerHTML = `<svg class="mut-svg" viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false">
      <path d="M5 9v6h4l5 5V4L9 9H5z" fill="currentColor"/><path d="M16 9l5 5M21 9l-5 5" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
    </svg>`;
    const cid = cart && cart.id ? cart.id : null;
    if (cid!=null && padMute.get(cid)===true) m.classList.add('active');
    m.onclick = (e)=>{
      e.stopPropagation();
      if (cid==null) return;
      const willMute = !(padMute.get(cid)===true);
      padMute.set(cid, willMute);
      m.classList.toggle('active', willMute);
      const arr = playingById.get(cid)||[];
      const target = willMute ? 0.0 : dbToGain((cart && cart.gain_db)||0);
      const now = window.audioCtx ? window.audioCtx.currentTime : 0;
      arr.forEach(rec=>{
        try{ const g = rec.gain.gain; g.cancelScheduledValues(now); g.setValueAtTime(target, now); }catch(_){}
      });
    };
    pad.appendChild(m);
  }catch(_){}
}

function renderGrid(carts){
  const grid=document.getElementById('grid'); grid.innerHTML='';
  const cat=categories.find(x=>x.id===activeCategoryId);
  const editable=cat && ((cat.type==='user' && cat.owner_username===username) || (cat.type==='core' && isAdmin));

  for(let i=0;i<25;i++){
    const c=carts[i];
    const pad=document.createElement('div'); pad.className='pad'+(c && c.has_asset?'':' empty');
      pad.dataset.padIndex=String(i); if(c && c.id){ pad.dataset.cartId = String(c.id); }
    const btn=document.createElement('button'); btn.className='pad-btn';
    btn.innerHTML=`<div class="pad-title">${c?c.label:('Pad '+(i+1))}</div><div class="countdown" data-id="${c?c.id:''}"></div>`;
    if(c && c.has_asset){ btn.style.setProperty('--pad-color', c.color); btn.onclick=()=>{ ensureAudio(); trigger(c, pad); }; }
    else if(editable){ btn.onclick=()=>uploadToPad(i); btn.setAttribute('aria-label',`Upload to Pad ${i+1}`); }
    else { btn.disabled=true; }
    pad.appendChild(btn);


        // --- Mute icon (toggle; immediate) ---
        (function(){
          const m=document.createElement('button'); m.className='mute-icon'; m.setAttribute('aria-label','Mute');
          m.innerHTML=`<svg class="mut-svg" viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false">
            <path d="M5 9v6h4l5 5V4L9 9H5z" fill="currentColor"/><path d="M16 9l5 5M21 9l-5 5" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
          </svg>`;
          const cid = (c && c.id) ? c.id : null;
          if (cid!=null && padMute.get(cid)===true) m.classList.add('active');
          m.onclick=(e)=>{
            e.stopPropagation();
            if (cid==null) return;
            const willMute = !(padMute.get(cid)===true);
            padMute.set(cid, willMute);
            m.classList.toggle('active', willMute);
            const arr = playingById.get(cid)||[];
            const target = willMute ? 0.0 : dbToGain((c && c.gain_db)||0);
            const now = audioCtx ? audioCtx.currentTime : 0;
            arr.forEach(rec=>{
              try{ const g = rec.gain.gain; g.cancelScheduledValues(now); g.setValueAtTime(target, now); }catch(_){}
            });
          };
          pad.appendChild(m);
        })();
// --- Upload icon (ALWAYS visible) ---
const up = document.createElement('button');
up.className = 'upload-icon';
up.innerHTML = `<svg class="upl-svg" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false">
  <path d="M12 16V5m0 0l-4 4m4-4l4 4" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
  <path d="M4 19h16" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
</svg>`;
up.title = (c && c.has_asset) ? 'Replace audio' : 'Upload audio';
up.setAttribute('aria-label', up.title);
if (editable) up.onclick = (e)=>{ e.stopPropagation(); uploadToPad(i); };
else { up.disabled=true; up.title='Read-only'; }
pad.appendChild(up);

// --- Edit icon (SVG) ---
const edit = document.createElement('button');
edit.className='edit-icon';
edit.setAttribute('aria-label','Edit cart');
edit.title='Edit cart';
edit.innerHTML = `<svg class="edt-svg" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false">
  <path d="M4 15.5V20h4.5L19 9.5 14.5 5 4 15.5z" fill="currentColor"/>
  <path d="M13.5 5.5l5 5" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
</svg>`;
edit.onclick=()=> openEditor(i, c || { pad_index:i, has_asset:false, label:'Pad '+(i+1), color:'#2a2a2a', gain_db:0, start_ms:0, end_ms:null, loop:false });
pad.appendChild(edit);

grid.appendChild(pad);
  }
}

async function trigger(cart, padEl){
  ensureAudio();
  try{
    // legacy buffer fetch (reuse existing code if present)
    let audioUrl = cart.asset_url;
    // Backward compatibility if you had buffers/decoding handled elsewhere:
    let source = audioCtx.createBufferSource();
    // Try to use preloaded buffer if available
    let useLegacy = false;
    try{
      if (typeof buffers!=='undefined' && buffers.has && buffers.has(cart.id)){
        source.buffer = buffers.get(cart.id);
        useLegacy = True
      }
    }catch(_){}
    if (!source.buffer){
      // fallback: fetch+decode
      const resp = await fetch(audioUrl, {credentials:'same-origin', cache:'no-store'});
      const ab = await resp.arrayBuffer();
      source.buffer = await new Promise((res,rej)=>audioCtx.decodeAudioData(ab,res,rej));
    }
    const gain = audioCtx.createGain();
    gain.gain.value = (padMute.get(cart.id)===true) ? 0 : dbToGain(cart.gain_db||0);
    source.connect(gain).connect(masterGain);

    const dur = source.buffer ? source.buffer.duration : 0;
    const rec = { id:cart.id, source, gain, startedAt: audioCtx.currentTime, duration: dur };
    try{
      if (typeof playing!=='undefined' && playing && playing.add) playing.add(rec);
      const arr = playingById.get(cart.id)||[]; arr.push(rec); playingById.set(cart.id, arr);
      source.onended = () => {
        if (playing && playing.delete) playing.delete(rec);
        const a = playingById.get(cart.id)||[]; const i = a.indexOf(rec); if (i>=0) a.splice(i,1);
        if (a.length) playingById.set(cart.id,a); else playingById.delete(cart.id);
        if (padEl) padEl.classList.remove('playing');
      };
    }catch(_){}
    if (padEl) padEl.classList.add('playing');
    source.start(0);
  }catch(e){ console.warn('trigger failed', e); }
}

const uploadInput=document.getElementById('padUploadInput'); let pendingPadIndex=null;
function uploadToPad(padIndex){ pendingPadIndex=padIndex; uploadInput.value=''; uploadInput.click(); }
uploadInput.addEventListener('change', async ()=>{
  if(pendingPadIndex===null || !uploadInput.files.length) return;
  const file=uploadInput.files[0];
  const fd=new FormData(); fd.append('file',file); fd.append('ajax','1'); fd.append('category_id', String(activeCategoryId)); fd.append('pad_index', String(pendingPadIndex));
  const res = await fetch('upload.php?ajax=1', {method:'POST', body:fd, credentials:'same-origin'});
  const j = await res.json();
  
    // Force a full reload with cache-buster so the new audio & label are guaranteed fresh
    try {
      window.location.replace(window.location.pathname + '?v=' + Date.now());
      return;
    } catch (e) {
      window.location.href = window.location.pathname + '?v=' + Date.now();
      return;
    }
// After upload, we still reload the category; server will set label if needed
  pendingPadIndex=null; switchCategory(activeCategoryId);
});


// ---- Waveform editor (red highlight) ----
let edWave=null, edWctx=null, edBuf=null, edIn=null, edOut=null, edPlayBtn=null, edSource=null;

function msClamp(v){ v = Math.max(0, Math.floor(v)); return v; }
function drawWave(){
  if(!edWave || !edWctx){ return; }
  const W = edWave.width, H = edWave.height;
  edWctx.fillStyle = '#0d0d0d'; edWctx.fillRect(0,0,W,H);
  if(!edBuf){ edWctx.strokeStyle='#333'; edWctx.beginPath(); edWctx.moveTo(0,H/2); edWctx.lineTo(W,H/2); edWctx.stroke(); return; }
  const ch = edBuf.getChannelData(0);
  const step = Math.ceil(ch.length / W);
  const amp = H/2 - 4;
  edWctx.strokeStyle = '#888';
  edWctx.beginPath();
  for(let x=0; x<W; x++){
    const start = x*step;
    let min=1, max=-1;
    for(let i=0;i<step;i++){
      const v = ch[start+i] || 0;
      if (v<min) min=v; if (v>max) max=v;
    }
    edWctx.moveTo(x, H/2 + min*amp);
    edWctx.lineTo(x, H/2 + max*amp);
  }
  edWctx.stroke();
  // selection highlight in RED
  if(edIn && (edIn.value!=='')){
    const startSec = (parseInt(edIn.value||'0')||0)/1000;
    const endMs = edOut.value===''? (edBuf.duration*1000) : (parseInt(edOut.value||'0')||0);
    const endSec = Math.max(startSec, endMs/1000);
    const sx = Math.min(W-1, Math.floor((startSec/edBuf.duration)*W));
    const ex = Math.min(W, Math.floor((endSec/edBuf.duration)*W));
    edWctx.fillStyle = 'rgba(220,40,40,0.35)';
    edWctx.fillRect(sx, 0, Math.max(1, ex-sx), H);
    // edges
    edWctx.fillStyle = 'rgba(220,40,40,0.9)';
    edWctx.fillRect(sx, 0, 2, H);
    edWctx.fillRect(ex-2, 0, 2, H);
  }
}

function loadWaveFromURL(url){
  if(!url){ edBuf=null; drawWave(); return; }
  ensureAudio();
  fetch(url, {credentials:'same-origin', cache:'reload'})
    .then(r=>r.arrayBuffer())
    .then(ab=>audioCtx.decodeAudioData(ab))
    .then(buf=>{ edBuf=buf; drawWave(); syncOutDefault(); });
}
function loadWaveFromFile(file){
  ensureAudio();
  file.arrayBuffer().then(ab=>audioCtx.decodeAudioData(ab)).then(buf=>{ edBuf=buf; drawWave(); syncOutDefault(); });
}

function syncOutDefault(){
  if(!edBuf) return;
  if(edOut.value===''){ edOut.placeholder = String(Math.floor(edBuf.duration*1000)); }
}

function waveClickSet(e){
  if(!edBuf) return;
  const rect = edWave.getBoundingClientRect();
  const x = e.clientX - rect.left;
  const frac = Math.min(1, Math.max(0, x / rect.width));
  const atMs = Math.floor(frac * edBuf.duration * 1000);
  if (e.shiftKey){
    // set OUT
    edOut.value = msClamp(atMs);
  }else{
    // set IN
    edIn.value = msClamp(atMs);
  }
  // keep invariant: out >= in
  const i=parseInt(edIn.value||'0')||0;
  const o=(edOut.value===''?i:parseInt(edOut.value||'0')||0);
  if(o<i){ edOut.value = i; }
  drawWave();
}

function stopPreview(){ try{ edSource && edSource.stop(0); } catch(_){} edSource=null; }
function playPreview(){
  if(!edBuf){ return; }
  stopPreview();
  const i = (parseInt(edIn.value||'0')||0)/1000;
  const o = (edOut.value===''? edBuf.duration*1000 : (parseInt(edOut.value||'0')||0))/1000;
  const dur = Math.max(0.01, o - i);
  edSource = audioCtx.createBufferSource();
  edSource.buffer = edBuf;
  edSource.connect(masterGain);
  edSource.start(0, i, dur);
}



// ---- Waveform drag/resize selection ----
let dragMode=null; // 'move' | 'left' | 'right' | null
let dragStartX=0, startInMs=0, startOutMs=0;
const HANDLE_PX = 8;

function xToMs(x){
  if(!edBuf) return 0;
  const rect = edWave.getBoundingClientRect();
  const frac = Math.min(1, Math.max(0, (x - rect.left) / rect.width));
  return Math.floor(frac * edBuf.duration * 1000);
}
function msToX(ms){
  if(!edBuf) return 0;
  const rect = edWave.getBoundingClientRect();
  const frac = Math.min(1, Math.max(0, (ms/1000) / edBuf.duration));
  return Math.floor(frac * rect.width) + rect.left;
}

function drawWave(){
  if(!edWave || !edWctx){ return; }
  const W = edWave.width, H = edWave.height;
  // scale canvas for device pixel ratio
  const dpr = window.devicePixelRatio || 1;
  if (edWave.width !== Math.floor(edWave.clientWidth * dpr) || edWave.height !== Math.floor(edWave.clientHeight * dpr)){
    edWave.width = Math.floor(edWave.clientWidth * dpr);
    edWave.height = Math.floor(edWave.clientHeight * dpr);
  }
  const WW = edWave.width, HH = edWave.height;
  edWctx.setTransform(1,0,0,1,0,0);
  edWctx.clearRect(0,0,WW,HH);
  edWctx.fillStyle = '#0d0d0d'; edWctx.fillRect(0,0,WW,HH);
  if(!edBuf){
    edWctx.strokeStyle='#333'; edWctx.beginPath(); edWctx.moveTo(0,HH/2); edWctx.lineTo(WW,HH/2); edWctx.stroke(); return;
  }
  const ch = edBuf.getChannelData(0);
  const step = Math.max(1, Math.floor(ch.length / WW));
  const amp = HH/2 - 4;
  edWctx.strokeStyle = '#888';
  edWctx.beginPath();
  for(let x=0; x<WW; x++){
    const start = x*step;
    let min=1, max=-1;
    for(let i=0;i<step;i++){
      const v = ch[start+i] || 0;
      if (v<min) min=v; if (v>max) max=v;
    }
    edWctx.moveTo(x, HH/2 + min*amp);
    edWctx.lineTo(x, HH/2 + max*amp);
  }
  edWctx.stroke();

  // selection highlight in RED
  const inMs = parseInt(edIn.value||'0')||0;
  const outMs = (edOut.value===''? Math.floor(edBuf.duration*1000) : (parseInt(edOut.value||'0')||0));
  const sx = Math.floor((inMs/1000) / edBuf.duration * WW);
  const ex = Math.floor((outMs/1000) / edBuf.duration * WW);
  edWctx.fillStyle = 'rgba(220,40,40,0.35)';
  edWctx.fillRect(sx, 0, Math.max(1, ex-sx), HH);
  // edges/handles
  edWctx.fillStyle = 'rgba(220,40,40,0.9)';
  edWctx.fillRect(sx, 0, Math.max(2, Math.floor(2*dpr)), HH);
  edWctx.fillRect(ex - Math.max(2, Math.floor(2*dpr)), 0, Math.max(2, Math.floor(2*dpr)), HH);
  // draw handle caps
  const handleW = Math.max(6, Math.floor(6*dpr));
  const handleH = Math.min(20*dpr, HH-4);
  edWctx.fillRect(sx - Math.floor(handleW/2), Math.floor((HH-handleH)/2), handleW, handleH);
  edWctx.fillRect(ex - Math.floor(handleW/2), Math.floor((HH-handleH)/2), handleW, handleH);
}

function onWavePointerDown(e){
  if(!edBuf) return;
  edWave.setPointerCapture(e.pointerId);
  const rect = edWave.getBoundingClientRect();
  const x = e.clientX - rect.left;
  const W = rect.width;
  const inMs = parseInt(edIn.value||'0')||0;
  const outMs = (edOut.value===''? Math.floor(edBuf.duration*1000) : (parseInt(edOut.value||'0')||0));
  const sx = (inMs/1000) / edBuf.duration * W;
  const ex = (outMs/1000) / edBuf.duration * W;

  dragStartX = x;
  startInMs = inMs;
  startOutMs = outMs;

  if (Math.abs(x - sx) <= HANDLE_PX){ dragMode='left'; }
  else if (Math.abs(x - ex) <= HANDLE_PX){ dragMode='right'; }
  else if (x > sx && x < ex){ dragMode='move'; }
  else { // start new selection
    dragMode='right';
    const m = xToMs(e.clientX);
    edIn.value = m;
    edOut.value = m;
  }
  drawWave();
}
function onWavePointerMove(e){
  if(!edBuf || !dragMode) return;
  const rect = edWave.getBoundingClientRect();
  const x = Math.min(rect.width, Math.max(0, e.clientX - rect.left));
  const totalMs = Math.floor(edBuf.duration * 1000);

  if (dragMode==='left'){
    const newIn = Math.min(startOutMs, Math.max(0, xToMs(e.clientX)));
    edIn.value = newIn;
  } else if (dragMode==='right'){
    const newOut = Math.max(startInMs, Math.min(totalMs, xToMs(e.clientX)));
    edOut.value = newOut;
  } else if (dragMode==='move'){
    const deltaPx = x - dragStartX;
    const frac = deltaPx / rect.width;
    const deltaMs = Math.floor(frac * totalMs);
    let newIn = startInMs + deltaMs;
    let newOut = startOutMs + deltaMs;
    const span = startOutMs - startInMs;
    if (newIn < 0){ newIn = 0; newOut = span; }
    if (newOut > totalMs){ newOut = totalMs; newIn = totalMs - span; }
    edIn.value = newIn; edOut.value = newOut;
  }
  drawWave();
}
function onWavePointerUp(e){
  if(!edBuf) return;
  try{ edWave.releasePointerCapture(e.pointerId); }catch(_){}
  dragMode=null;
}


// ---- Editor modal ----
const palette = ['#C07F00','#7A3E9D','#D4483B','#1A8F3A','#2962FF','#C2185B','#00897B','#FF8F00','#6D4C41','#0091EA','#7CB342','#5D4037'];
function randomColor(){ return palette[Math.floor(Math.random()*palette.length)]; }

let modal, edLabel, edColor, edPalette, edUploadBtn, edUploadInput, edUploadName, edSave, edClose;
let edCurrentPadIndex=null, edCurrentCart=null, edUploaded=null;

function el(id){ return document.getElementById(id); }
function openEditor(padIndex, cart){
  edWave = document.getElementById('edWave'); edWctx = edWave.getContext('2d'); edIn = document.getElementById('edIn'); edOut = document.getElementById('edOut'); edPlayBtn = document.getElementById('edPlay'); edWave.onclick = waveClickSet; edPlayBtn.onclick = (e)=>{ e.preventDefault(); ensureAudio(); playPreview(); };
  modal = el('editorModal'); edLabel=el('edLabel'); edColor=el('edColor'); edPalette=el('edPalette');
  edUploadBtn=el('edUploadBtn'); edUploadInput=el('edUploadInput'); edUploadName=el('edUploadName'); edSave=el('editorSave'); edClose=el('editorClose');
  edWave.onpointerdown = onWavePointerDown; edWave.onpointermove = onWavePointerMove; edWave.onpointerup = onWavePointerUp;
  edCurrentPadIndex = padIndex; edCurrentCart = cart; edUploaded=null;

  edLabel.value = cart.label || ('Pad '+(padIndex+1));
  edColor.value = cart.color || '#2a2a2a';
  edUploadName.textContent = '';
  // Load current waveform
  if(cart && cart.has_asset && cart.asset_url){ loadWaveFromURL(cart.asset_url); } else { edBuf=null; drawWave(); }
  // Seed trims
  edIn.value = cart.start_ms || 0; edOut.value = (cart.end_ms===null||cart.end_ms===undefined)?'':cart.end_ms; syncOutDefault();

  // build swatches
  edPalette.innerHTML='';
  palette.forEach(col => {
    const s=document.createElement('div'); s.className='swatch'; s.style.background=col;
    if (col.toLowerCase() === (edColor.value||'').toLowerCase()) s.classList.add('selected');
    s.onclick=()=>{ edColor.value = col; edPalette.querySelectorAll('.swatch').forEach(x=>x.classList.remove('selected')); s.classList.add('selected'); };
    edPalette.appendChild(s);
  });

  edUploadBtn.onclick=()=> edUploadInput.click();
  edUploadInput.onchange=()=>{
    if (!edUploadInput.files.length) return;
    const f = edUploadInput.files[0];
    edUploadName.textContent = f.name;
    loadWaveFromFile(f);
    const fd = new FormData();
    fd.append('file', f);
    fd.append('ajax','1');
    fd.append('category_id', String(activeCategoryId));
    fd.append('pad_index', String(edCurrentPadIndex));
    fetch('upload.php?ajax=1', {method:'POST', body:fd, credentials:'same-origin'})
      .then(r=>r.json())
      .then(j=>{
        if (!j.ok) { edUploadName.textContent = 'Upload failed'; return; }
        edUploaded = j; // {asset_id, original_name, base_name}
        edLabel.value = j.base_name || j.original_name || edLabel.value;
        edColor.value = randomColor();
        // Update swatch selection
        Array.from(edPalette.children).forEach(sw => { sw.classList.toggle('selected', sw.style.backgroundColor.toLowerCase() === edColor.value.toLowerCase()); });
      });
  };

  edSave.onclick = async ()=>{
    const updated = {
      asset_id: (edUploaded && edUploaded.asset_id) ? edUploaded.asset_id : (cart.asset_id || null),
      label: edLabel.value.trim() || ('Pad '+(padIndex+1)),
      color: edColor.value && /^#[0-9a-fA-F]{6}$/.test(edColor.value) ? edColor.value : (cart.color || randomColor()),
      gain_db: cart.gain_db || 0,
      start_ms: parseInt(edIn.value||'0')||0,
      end_ms: (edOut.value==='' ? null : (parseInt(edOut.value||'0')||0)),
      loop: !!cart.loop,
    };
    await fetchJSON('api.php', {method:'POST', headers:{'Content-Type':'application/json'}, body:JSON.stringify({action:'upsert_cart', category_id:activeCategoryId, pad_index:padIndex, cart:updated})});
    closeEditor();
    switchCategory(activeCategoryId);
  };

  edClose.onclick = closeEditor;
  modal.classList.remove('hidden');
}

function closeEditor(){
  if (!modal) return;
  modal.classList.add('hidden');
  edCurrentPadIndex=null; edCurrentCart=null; edUploaded=null;
}


// ---- Countdown updater ----
function formatTime(sec){
  sec = Math.max(0, sec|0);
  const m = Math.floor(sec/60), s = sec%60;
  return m + ':' + (s<10?'0':'') + s;
}
function refreshCountdowns(){
  const nodes = document.querySelectorAll('.countdown');
  nodes.forEach(n => { n.textContent = ''; });
  const now = audioCtx ? audioCtx.currentTime : 0;
  playing.forEach(rec => {
    const remain = Math.max(0, Math.ceil(rec.duration - (now - rec.startedAt)));
    const el = document.querySelector(`.countdown[data-id="${rec.id}"]`);
    if (el) el.textContent = formatTime(remain);
  });
  requestAnimationFrame(refreshCountdowns);
}
requestAnimationFrame(refreshCountdowns);


// ---- Autosize pads to fill viewport ----
function computeRows(){
  // rows = 5 on desktop (>=1200px), else based on media queries below
  const w = window.innerWidth;
  if (w > 1200) return 5;
  if (w > 820) return 4;
  if (w > 560) return 3;
  if (w > 380) return 2;
  return 1;
}
function applyPadSizing(){
  const header = document.querySelector('.cw-header');
  const headerH = header ? header.offsetHeight : 0;
  const rows = computeRows();
  const gap = parseInt(getComputedStyle(document.documentElement).getPropertyValue('--gap') || '12',10);
  const padH = Math.max(90, Math.floor((window.innerHeight - headerH - 24 - (gap*(rows-1)))));
  // Divide evenly across rows
  let perRow = Math.floor(padH / rows);
  // On mobile (<=560px), make pads half the size for better fit
  if (window.innerWidth <= 560) { perRow = Math.max(70, Math.floor(perRow / 2)); }
  document.documentElement.style.setProperty('--pad-h', perRow + 'px');
}
window.addEventListener('resize', applyPadSizing);
window.addEventListener('orientationchange', applyPadSizing);
document.addEventListener('DOMContentLoaded', applyPadSizing);


function relayoutControls(){
  const manage = document.getElementById('manageBtn');
  const banksOther = document.querySelector('.banks-other');
  const controls = document.querySelector('.controls');
  if (!manage || !banksOther || !controls) return;
  if (window.innerWidth <= 560){
    if (manage.parentElement !== banksOther){
      banksOther.insertBefore(manage, banksOther.firstChild);
    }
  } else {
    if (manage.parentElement !== controls){
      controls.appendChild(manage);
    }
  }
}
window.addEventListener('resize', relayoutControls);
document.addEventListener('DOMContentLoaded', relayoutControls);

loadCategories();
applyPadSizing();
</script>
</body>
</html>
