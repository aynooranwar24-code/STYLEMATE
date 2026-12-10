<?php
require_once __DIR__ . '/../config/database.php';require_once __DIR__ . '/../includes/functions.php';
if(empty($_SESSION['user_id'])){flash_set('Please sign in to save your outfit.','error');redirect_to('../auth/login.php');}
if($_SERVER['REQUEST_METHOD']!=='POST')redirect_to('builder.php');
$name=trim($_POST['outfit_name']??'');if($name===''){flash_set('Please name your outfit.','error');redirect_to('builder.php');}
$keys=['top','bottom','shoes','outerwear','accessory'];$ids=[];foreach($keys as $k){$v=(int)($_POST[$k]??0);if($v>0)$ids[]=$v;}if(!$ids){flash_set('Choose at least one product for your outfit.','error');redirect_to('builder.php');}
$uid=(int)$_SESSION['user_id'];$conn->begin_transaction();
try{$stmt=$conn->prepare("INSERT INTO outfits(user_id,outfit_name) VALUES(?,?)");$stmt->bind_param("is",$uid,$name);$stmt->execute();$outfitId=(int)$conn->insert_id;$stmt->close();$ins=$conn->prepare("INSERT INTO outfititems(outfit_id,product_id) VALUES(?,?)");foreach(array_unique($ids) as $pid){$check=$conn->prepare("SELECT product_id FROM products WHERE product_id=?");$check->bind_param("i",$pid);$check->execute();$ok=$check->get_result()->fetch_assoc();$check->close();if($ok){$ins->bind_param("ii",$outfitId,$pid);$ins->execute();}}$ins->close();$conn->commit();flash_set('Your outfit has been saved.');redirect_to('../pages/profile.php');}catch(Throwable $e){$conn->rollback();flash_set('We could not save this outfit. Please try again.','error');redirect_to('builder.php');}
