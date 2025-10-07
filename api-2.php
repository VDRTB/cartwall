<?php
require __DIR__ . '/_boot.php'; header('Content-Type: application/json');

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? null;
if ($method==='POST' && !$action) {
  if (isset($_POST['action'])) { $action = $_POST['action']; }
  else { $in=json_decode(file_get_contents('php://input'), true); $action=$in['action'] ?? null; }
}

function can_edit_category(array $cat): bool {
  if (($cat['type'] ?? '') === 'core') return is_admin();
  return (($cat['type'] ?? '') === 'user') && (($cat['owner_username'] ?? '') === dj_username());
}
function find_category(int $id): ?array { $cats = json_load('categories'); foreach ($cats as $c) { if ((int)$c['id']===$id) return $c; } return null; }
function backfill(int $cid): void {
  $carts = json_load('carts'); $pad = []; foreach ($carts as $c) { if ((int)$c['category_id']===$cid) $pad[(int)$c['pad_index']] = true; }
  $changed=false; for($i=0;$i<25;$i++){ if(!isset($pad[$i])){ $carts[]=['id'=>meta_next_id('carts'),'category_id'=>$cid,'pad_index'=>$i,'asset_id'=>null,'label'=>'Pad '.($i+1),'color'=>'#2a2a2a','gain_db'=>0,'start_ms'=>0,'end_ms'=>null,'loop'=>false]; $changed=true; } }
  if ($changed) json_save('carts', $carts);
}

switch ($action) {
  case 'list_categories': {
    $cats = json_load('categories');
    usort($cats, function($a,$b){
      $ac=(($a['type']??'')==='core')?0:1; $bc=(($b['type']??'')==='core')?0:1;
      if($ac!==$bc) return $ac-$bc;
      $as=(int)($a['sort_index'] ?? 999); $bs=(int)($b['sort_index'] ?? 999);
      if($as!==$bs) return $as-$bs;
      return strcmp((string)$a['name'], (string)$b['name']);
    });
    echo json_encode(['ok'=>true,'categories'=>$cats]); break;
  }

  case 'get_category': {
    $cid = (int)($_GET['category_id'] ?? 0);
    backfill($cid);
    $carts = json_load('carts'); $assets = json_load('assets');
    $byAsset = []; foreach($assets as $a){ $byAsset[(int)$a['id']]=$a; }
    $rows = [];
    foreach ($carts as $c) {
      if ((int)$c['category_id'] !== $cid) continue;
      $i = (int)$c['pad_index'];
      $a = $c['asset_id'] ? ($byAsset[(int)$c['asset_id']] ?? null) : null;
      $rows[$i] = [
        'id'=>(int)$c['id'],
        'pad_index'=>$i,
        'asset_id'=>$c['asset_id'] ? (int)$c['asset_id'] : null,
        'label'=>(string)($c['label'] ?? ('Pad '.($i+1))),
        'color'=>(string)($c['color'] ?? '#2a2a2a'),
        'gain_db'=>(float)($c['gain_db'] ?? 0),
        'start_ms'=>(int)($c['start_ms'] ?? 0),
        'end_ms'=>isset($c['end_ms']) ? (int)$c['end_ms'] : null,
        'loop'=>!empty($c['loop']),
        'has_asset'=>(bool)$c['asset_id'],
        'asset_url'=>$a ? ('media.php?id='.$a['id'].'&t='.hmac_for_asset((string)$a['id'])) : null
      ];
    }
    $ordered=[]; for($i=0;$i<25;$i++){ $ordered[] = $rows[$i] ?? ['id'=>0,'pad_index'=>$i,'asset_id'=>null,'label'=>'Pad '.($i+1),'color'=>'#2a2a2a','gain_db'=>0,'start_ms'=>0,'end_ms'=>null,'loop'=>false,'has_asset'=>false,'asset_url'=>null]; }
    echo json_encode(['ok'=>true,'carts'=>$ordered]); break;
  }

  case 'upsert_cart': {
    $in=json_decode(file_get_contents('php://input'), true);
    $cid=(int)($in['category_id'] ?? 0); $pad=(int)($in['pad_index'] ?? 0);
    $cat=find_category($cid);
    if(!$cat){ http_response_code(404); echo json_encode(['ok'=>false,'error'=>'Missing category']); break; }
    if(!can_edit_category($cat)){ http_response_code(403); echo json_encode(['ok'=>false,'error'=>'Forbidden']); break; }
    $cart=$in['cart'] ?? [];
    $carts=json_load('carts'); $found=false;
    foreach($carts as &$c){
      if((int)$c['category_id']===$cid && (int)$c['pad_index']===$pad){
        $c['asset_id']=isset($cart['asset_id'])?(int)$cart['asset_id']:null;
        $c['label']=substr((string)($cart['label'] ?? ''),0,60);
        $c['color']=preg_match('/^#[0-9a-fA-F]{6}$/',(string)($cart['color'] ?? '#2a2a2a'))?$cart['color']:'#2a2a2a';
        $c['gain_db']=(float)($cart['gain_db'] ?? 0);
        $c['start_ms']=(int)($cart['start_ms'] ?? 0);
        $c['end_ms']=isset($cart['end_ms'])?(int)$cart['end_ms']:null;
        $c['loop']=!empty($cart['loop']);
        $found=true; break;
      }
    }
    if(!$found){
      $carts[]=['id'=>meta_next_id('carts'),'category_id'=>$cid,'pad_index'=>$pad,'asset_id'=>isset($cart['asset_id'])?(int)$cart['asset_id']:null,'label'=>substr((string)($cart['label'] ?? ''),0,60),'color'=>preg_match('/^#[0-9a-fA-F]{6}$/',(string)($cart['color'] ?? '#2a2a2a'))?$cart['color']:'#2a2a2a','gain_db'=>(float)($cart['gain_db'] ?? 0),'start_ms'=>(int)($cart['start_ms'] ?? 0),'end_ms'=>isset($cart['end_ms'])?(int)$cart['end_ms']:null,'loop'=>!empty($cart['loop'])];
    }
    json_save('carts',$carts);
    echo json_encode(['ok'=>true]); break;
  }

  case 'create_category': {
    $name=trim((string)($_POST['name'] ?? $_GET['name'] ?? ''));
    $type=trim((string)($_POST['type'] ?? $_GET['type'] ?? 'user'));
    $cats=json_load('categories');
    if($type==='core'){
      if(!is_admin()){ http_response_code(403); echo json_encode(['ok'=>false,'error'=>'Only admins']); break; }
      $cats[]=['id'=>meta_next_id('categories'),'name'=>$name,'type'=>'core','owner_username'=>null,'sort_index'=>999,'created_utc'=>now_utc()];
    } else {
      $cats[]=['id'=>meta_next_id('categories'),'name'=>$name,'type'=>'user','owner_username'=>dj_username(),'sort_index'=>999,'created_utc'=>now_utc()];
    }
    json_save('categories',$cats);
    echo json_encode(['ok'=>true]); break;
  }

  case 'search_assets': {
    $q=strtolower((string)($_GET['q'] ?? '')); $assets=json_load('assets'); $out=[];
    foreach($assets as $a){
      if($q==='' || strpos(strtolower((string)$a['original_name']),$q)!==false){
        $out[]=['id'=>(int)$a['id'],'original_name'=>$a['original_name'],'mime'=>$a['mime'],'size_bytes'=>(int)$a['size_bytes'],'asset_url'=>'media.php?id='.$a['id'].'&t='.hmac_for_asset((string)$a['id'])];
        if(count($out)>=50) break;
      }
    }
    echo json_encode(['ok'=>true,'assets'=>$out]); break;
  }


  case 'rename_category': {
    $cid = (int)($_POST['category_id'] ?? $_GET['category_id'] ?? 0);
    $new = trim((string)($_POST['name'] ?? $_GET['name'] ?? ''));
    if ($cid<=0 || $new===''){ http_response_code(400); echo json_encode(['ok'=>false,'error'=>'Bad request']); break; }
    $cats = json_load('categories'); $changed=false; $ok=false;
    foreach($cats as &$c){
      if ((int)$c['id']===$cid){
        // perms: core => admin only; user => owner
        if (($c['type']??'')==='core' && !is_admin()){ http_response_code(403); echo json_encode(['ok'=>false,'error'=>'Only admins can rename core']); break 2; }
        if (($c['type']??'')==='user' && (($c['owner_username']??'')!==dj_username()) && !is_admin()){ http_response_code(403); echo json_encode(['ok'=>false,'error'=>'Forbidden']); break 2; }
        $c['name'] = $new; $changed=true; $ok=true; break;
      }
    }
    if ($changed) json_save('categories', $cats);
    echo json_encode(['ok'=>$ok]); break;
  }

  case 'delete_category': {
    $cid = (int)($_POST['category_id'] ?? $_GET['category_id'] ?? 0);
    if ($cid<=0){ http_response_code(400); echo json_encode(['ok'=>false,'error'=>'Bad request']); break; }
    $cats = json_load('categories'); $found=null;
    foreach($cats as $c){ if((int)$c['id']===$cid){ $found=$c; break; } }
    if(!$found){ http_response_code(404); echo json_encode(['ok'=>false,'error'=>'Not found']); break; }
    // perms
    if (($found['type']??'')==='core' && !is_admin()){ http_response_code(403); echo json_encode(['ok'=>false,'error'=>'Only admins can delete core']); break; }
    if (($found['type']??'')==='user' && (($found['owner_username']??'')!==dj_username()) && !is_admin()){ http_response_code(403); echo json_encode(['ok'=>false,'error'=>'Forbidden']); break; }
    // delete carts for this category
    $carts = json_load('carts'); $newc=[]; foreach($carts as $ct){ if((int)$ct['category_id']!==$cid) $newc[]=$ct; }
    json_save('carts', $newc);
    // delete category
    $newcats=[]; foreach($cats as $c){ if((int)$c['id']!==$cid) $newcats[]=$c; }
    json_save('categories', $newcats);
    echo json_encode(['ok'=>true]); break;
  }

  default: echo json_encode(['ok'=>false,'error'=>'Unknown action']);
} ?>