<?php require __DIR__ . '/_boot.php'; ?>
<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Manage Categories</title><link rel="stylesheet" href="cartwall.css?v=4.7"></head><body>
<header class="cw-header"><h1>Manage Categories</h1><div class="controls" style="margin-left:auto;"><span class="badge">v4.7</span><a class="manage" href="index.php">Back</a></div></header>
<div style="max-width:900px;margin:20px auto;padding:16px;border:1px solid #222;border-radius:8px;background:#111">
  <h2>Your Categories</h2>
  <div id="mine"></div>
  <hr style="border-color:#222">
  <?php if ($IS_ADMIN): ?>
  <h2>Core Categories</h2>
  <div id="core"></div>
  <div style="margin-top:8px">
    <input id="newCoreName" placeholder="New core category name">
    <button class="arm" onclick="createCore()">Create Core</button>
  </div>
  <?php endif; ?>
  <h2>Create Personal Category</h2><div style="margin-top:8px"><input id="newUserName" placeholder="e.g., Maya’s Show FX"><button class="arm" onclick="createUser()">Create Personal Category</button></div>
</div>
<script>
async function getJSON(u){ const r=await fetch(u,{credentials:'same-origin'}); return await r.json(); }
async function postForm(u,d){ const r=await fetch(u,{method:'POST',body:d,credentials:'same-origin'}); return await r.json(); }

function renderList(elId, items, canEditFn){
  const el = document.getElementById(elId);
  if (!items.length){ el.innerHTML = '<em>None yet</em>'; return; }
  const html = items.map(c => {
    const can = canEditFn(c);
    return `<div class="cat-row">
      <span class="cat-name">${c.name}</span>
      ${can ? `<input class="rn" data-id="${c.id}" value="${c.name}" />` : ''}
      ${can ? `<button class="btn rn-btn" data-id="${c.id}">Rename</button>` : ''}
      ${can ? `<button class="btn del-btn" data-id="${c.id}">Delete</button>` : ''}
    </div>`;
  }).join('');
  el.innerHTML = html;
  el.querySelectorAll('.rn-btn').forEach(b=> b.onclick = async ()=>{
    const id=b.getAttribute('data-id');
    const val=(b.parentElement.querySelector('.rn').value||'').trim();
    if(!val) return;
    const fd=new FormData(); fd.append('action','rename_category'); fd.append('category_id', id); fd.append('name', val);
    await postForm('api.php', fd); load();
  });
  el.querySelectorAll('.del-btn').forEach(b=> b.onclick = async ()=>{
    if(!confirm('Delete this category and its pads?')) return;
    const id=b.getAttribute('data-id');
    const fd=new FormData(); fd.append('action','delete_category'); fd.append('category_id', id);
    await postForm('api.php', fd); load();
  });
}

async function load(){
  const data=await getJSON('api.php?action=list_categories');
  const mine = data.categories.filter(c=>c.type==='user' && c.owner_username===<?= json_encode($DJ_USERNAME) ?>);
  const core = data.categories.filter(c=>c.type==='core');
  renderList('mine', mine, c => true);
  <?php if ($IS_ADMIN): ?> renderList('core', core, c => true); <?php endif; ?>
}
async function createUser(){ const name=document.getElementById('newUserName').value.trim(); if(!name) return; const fd=new FormData(); fd.append('action','create_category'); fd.append('type','user'); fd.append('name',name); await postForm('api.php',fd); load(); }
async function createCore(){ const name=document.getElementById('newCoreName').value.trim(); if(!name) return; const fd=new FormData(); fd.append('action','create_category'); fd.append('type','core'); fd.append('name',name); await postForm('api.php',fd); load(); }
load();
</script></body></html>
