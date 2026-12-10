<?php
require_once __DIR__ . '/../config/database.php';require_once __DIR__ . '/../includes/functions.php';
$id=filter_input(INPUT_POST,'product_id',FILTER_VALIDATE_INT);
if($id){if(!empty($_SESSION['user_id'])){$uid=(int)$_SESSION['user_id'];$stmt=$conn->prepare("DELETE wi FROM wishlistitems wi JOIN wishlists w ON w.wishlist_id=wi.wishlist_id WHERE w.user_id=? AND wi.product_id=?");$stmt->bind_param("ii",$uid,$id);$stmt->execute();$stmt->close();}else{$_SESSION['guest_wishlist']=array_values(array_diff($_SESSION['guest_wishlist']??[],[$id]));}}
flash_set('Removed from your wishlist.');redirect_to('wishlist.php');
