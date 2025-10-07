<?php

// v6.5-stable-refresh helpers
function vdr_json_load($name){
  $p = __DIR__ . '/data/' . $name . '.json';
  if (!is_file($p)) return [];
  $raw = file_get_contents($p);
  $j = json_decode($raw, true);
  return is_array($j)? $j : [];
}
function vdr_json_save($name, $data){
  $p = __DIR__ . '/data/' . $name . '.json';
  @file_put_contents($p, json_encode($data, JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES), LOCK_EX);
}

require __DIR__ . '/_boot.php';
function auto_color(int $pad_index): string { $p=['#C07F00','#7A3E9D','#D4483B','#1A8F3A','#2962FF','#C2185B','#00897B','#FF8F00','#6D4C41','#0091EA','#7CB342','#5D4037']; return $p[$pad_index % count($p)]; }
$isAjax = isset($_GET['ajax']) || (isset($_SERVER['HTTP_ACCEPT']) && str_contains($_SERVER['HTTP_ACCEPT'], 'application/json'));
$err=''; $ok='';
if($_SERVER['REQUEST_METHOD']==='POST' && isset($_FILES['file'])){
  $f=$_FILES['file']; if($f['error']!==UPLOAD_ERR_OK){ $err='Upload error: '.$f['error']; }
  else {
    $name=$f['name']; $ext=strtolower(pathinfo($name, PATHINFO_EXTENSION));
    if(!in_array($ext,['mp3','wav'])){ $err='Only MP3 and WAV files are allowed.'; }
    else if($f['size']>100*1024*1024){ $err='Max size 100MB.'; }
    else {
      $mime=($ext==='mp3'?'audio/mpeg':'audio/wav'); $safe=bin2hex(random_bytes(8)).'.'.$ext; $dest=$UPLOADS_DIR.'/'.$safe;
      if(!move_uploaded_file($f['tmp_name'],$dest)){ $err='Failed to move upload.'; }
      else{
        $assets=json_load('assets'); $id=meta_next_id('assets');
        $assets[]=['id'=>$id,'owner_username'=>dj_username(),'path'=>$dest,'original_name'=>$name,'mime'=>$mime,'size_bytes'=>(int)filesize($dest),'created_utc'=>now_utc()];
        json_save('assets',$assets);
        $cid=(int)($_POST['category_id'] ?? 0); $pad=(int)($_POST['pad_index'] ?? -1);
        if($cid && $pad>=0){
          $carts=json_load('carts'); $found=false;
          foreach($carts as &$c){
            if((int)$c['category_id']===$cid && (int)$c['pad_index']===$pad){
              $c['asset_id']=$id; $c['label']=pathinfo($name, PATHINFO_FILENAME);
              if(empty($c['color']) || $c['color']==='#2a2a2a'){ $c['color']=auto_color($pad); }
              $found=true; break;
            }
          }
          if(!$found){
            $carts[]=['id'=>meta_next_id('carts'),'category_id'=>$cid,'pad_index'=>$pad,'asset_id'=>$id,'label'=>pathinfo($name, PATHINFO_FILENAME),'color'=>auto_color($pad),'gain_db'=>0,'start_ms'=>0,'end_ms'=>null,'loop'=>false];
          }
          json_save('carts',$carts);
        }
        if($isAjax){ header('Content-Type: application/json'); echo json_encode(['ok'=>true,'asset_id'=>$id,'original_name'=>$name,'base_name'=>pathinfo($name, PATHINFO_FILENAME)]); exit; }
        else { $ok='Uploaded '.htmlspecialchars($name).' ✔'; }
      }
    }
  }
  if($isAjax){ header('Content-Type: application/json'); echo json_encode(['ok'=>($err===''), 'error'=>$err ?: null]); exit; }
}
?>
<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Upload Audio</title><link rel="stylesheet" href="cartwall.css?v=4.7"></head><body>
<header class="cw-header"><h1>Upload Audio</h1><div class="controls" style="margin-left:auto;"><span class="badge">v4.7</span><a class="manage" href="index.php">Back</a></div></header>
<div style="max-width:720px;margin:30px auto;padding:16px;border:1px solid #222;border-radius:8px;background:#111">
  <?php if ($err): ?><div style="color:#f55;margin-bottom:10px;"><?= $err ?></div><?php endif; ?>
  <?php if ($ok): ?><div style="color:#5f5;margin-bottom:10px;"><?= $ok ?></div><?php endif; ?>
  <form method="post" enctype="multipart/form-data">
    <p>Upload MP3 or WAV (max 100MB). Filenames will be used as default cart names (editable later).</p>
    <input type="file" name="file" accept=".mp3,.wav,audio/mpeg,audio/wav" required>
    <div style="margin-top:12px"><button class="arm" type="submit">Upload</button></div>
  </form>
</div></body></html>


// VDUB_HASH_UPLOAD_MIN
if (isset($_POST['category_id'], $_POST['pad_index']) && isset($_FILES['file']) && is_uploaded_file($_FILES['file']['tmp_name'])){
  $cat_id = (int)$_POST['category_id'];
  $pad_idx= (int)$_POST['pad_index'];
  $tmp    = $_FILES['file']['tmp_name'];
  $orig   = $_FILES['file']['name'] ?? 'audio';
  $ext    = strtolower(pathinfo($orig, PATHINFO_EXTENSION) ?: 'mp3');
  $buf    = @file_get_contents($tmp);

  if ($buf !== false){
    $hash = substr(sha1($buf), 0, 12);
    $base = preg_replace('/[^a-z0-9_\-]/i', '_', pathinfo($orig, PATHINFO_FILENAME));
    $finalName = $base . '_' . $hash . '.' . $ext;
    $finalPath = __DIR__ . '/uploads/' . $finalName;
    @rename($tmp, $finalPath);

    // Update carts.json
    $carts = vdr_json_load('carts');
    foreach ($carts as &$c){
      if ((int)($c['category_id'] ?? -1) === $cat_id && (int)($c['pad_index'] ?? -1) === $pad_idx){
        $c['asset_url'] = 'uploads/' . $finalName;
        $c['has_asset'] = true;
        $c['label']     = $base;
        $c['updated_at']= time();
        break;
      }
    }
    unset($c);
    vdr_json_save('carts', $carts);

    header('Content-Type: application/json');
    echo json_encode(['ok'=>true, 'asset_url'=>'uploads/'.$finalName, 'base_name'=>$base, 'updated_at'=>time()]);
    exit;
  }
}
