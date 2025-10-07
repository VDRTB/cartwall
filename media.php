<?php
require __DIR__ . '/_boot.php';
$id = (int)($_GET['id'] ?? 0);
$token = (string)($_GET['t'] ?? '');
$expect = hmac_for_asset((string)$id);
if (!hash_equals($expect, $token)) { http_response_code(403); exit('Forbidden'); }
$assets = json_load('assets'); $asset=null; foreach ($assets as $a){ if((int)$a['id']===$id){ $asset=$a; break; } }
if(!$asset){ http_response_code(404); exit('Not found'); }
$path=(string)$asset['path']; if(!is_file($path)){ http_response_code(404); exit('Missing file'); }
$mime=(string)($asset['mime'] ?? 'application/octet-stream'); header('Content-Type: '.$mime); header('Cache-Control: private, max-age=3600');
$size=filesize($path);
if(isset($_SERVER['HTTP_RANGE'])){
  if(preg_match('/bytes=(\d+)-(\d+)?/', $_SERVER['HTTP_RANGE'], $m)){
    $start=(int)$m[1]; $end=isset($m[2])?(int)$m[2]:($size-1);
    $start=max(0,$start); $end=min($size-1,$end); $len=$end-$start+1;
    http_response_code(206); header("Content-Range: bytes $start-$end/$size"); header("Content-Length: $len");
    $fp=fopen($path,'rb'); fseek($fp,$start); $left=$len; while($left>0 && !feof($fp)){ echo fread($fp, min(8192,$left)); $left-=8192; } fclose($fp); exit;
  }
}
header('Content-Length: '.$size); readfile($path);
