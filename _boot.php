<?php
declare(strict_types=1);
if (session_status() === PHP_SESSION_NONE) { session_start(); }
if (empty($_SESSION['dj_logged_in']) || empty($_SESSION['dj_username'])) {
  http_response_code(401); echo "Not authenticated. Please log in via DJ Hub first."; exit;
}
$DJ_USERNAME = (string)$_SESSION['dj_username'];
$DJ_PRIV     = (string)($_SESSION['dj_privilege'] ?? 'user');
$IS_ADMIN    = ($DJ_PRIV === 'admin');

$APP_DIR = __DIR__;
$DATA_DIR = $APP_DIR . '/data';
$UPLOADS_DIR = $APP_DIR . '/uploads';
if (!is_dir($DATA_DIR))   { @mkdir($DATA_DIR, 0775, true); }
if (!is_dir($UPLOADS_DIR)){ @mkdir($UPLOADS_DIR, 0775, true); }

function data_file(string $name): string { global $DATA_DIR; return $DATA_DIR . '/' . $name . '.json'; }
function json_load(string $name): array { $f = data_file($name); if (!is_file($f)) return []; $raw = @file_get_contents($f); if ($raw === false || $raw === '') return []; $d = @json_decode($raw, true); return is_array($d) ? $d : []; }
function json_save(string $name, array $data): void {
  $f = data_file($name);
  $tmp = $f . '.tmp.' . bin2hex(random_bytes(5));
  $ok = @file_put_contents($tmp, json_encode($data, JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES), LOCK_EX);
  if ($ok === false) { http_response_code(500); echo "Cannot write $f. Check permissions on /data."; exit; }
  @chmod($tmp, 0664); @rename($tmp, $f);
}
function meta_next_id(string $bucket): int { $m = json_load('_meta'); $m[$bucket] = (int)($m[$bucket] ?? 0) + 1; json_save('_meta', $m); return (int)$m[$bucket]; }
function now_utc(): string { return gmdate('Y-m-d\TH:i:s\Z'); }
function hmac_for_asset(string $id): string { $key = $_ENV['MEDIA_KEY'] ?? 'change-this-long-secret-key'; return hash_hmac('sha256', $id . (string)($_SESSION['dj_username'] ?? '') . session_id(), $key); }
function is_admin(): bool { return !empty($_SESSION['dj_privilege']) && $_SESSION['dj_privilege']==='admin'; }
function dj_username(): string { return (string)($_SESSION['dj_username'] ?? ''); }

// Seed core + personal categories
$cats = json_load('categories'); $changed=false;
$core = ['General 1','General 2','ToH','Adverts','FX'];
foreach($core as $i=>$name){
  $found=false; foreach($cats as $c){ if(($c['type']??'')==='core' && strcasecmp($c['name']??'',$name)===0){ $found=true; break; } }
  if(!$found){ $cats[]=['id'=>meta_next_id('categories'),'name'=>$name,'type'=>'core','owner_username'=>null,'sort_index'=>$i,'created_utc'=>now_utc()]; $changed=true; }
}
$personal = 'DJ ' . $DJ_USERNAME;
$has=false; foreach($cats as $c){ if(($c['type']??'')==='user' && ($c['owner_username']??'')===$DJ_USERNAME && ($c['name']??'')===$personal){ $has=true; break; } }
if(!$has){ $cats[]=['id'=>meta_next_id('categories'),'name'=>$personal,'type'=>'user','owner_username'=>$DJ_USERNAME,'sort_index'=>999,'created_utc'=>now_utc()]; $changed=true; }
if($changed) json_save('categories', $cats);

// Ensure 24 placeholders per category
$carts = json_load('carts'); $seen=[];
foreach($carts as $ct){ $seen[$ct['category_id'].':'.$ct['pad_index']] = true; }
foreach($cats as $cat){
  for($i=0;$i<25;$i++){
    $k = $cat['id'].':'.$i;
    if (empty($seen[$k])){
      $carts[] = ['id'=>meta_next_id('carts'),'category_id'=>$cat['id'],'pad_index'=>$i,'asset_id'=>null,'label'=>'Pad '.($i+1),'color'=>'#2a2a2a','gain_db'=>0,'start_ms'=>0,'end_ms'=>null,'loop'=>false];
      $seen[$k]=true;
    }
  }
}
json_save('carts', $carts);
?>