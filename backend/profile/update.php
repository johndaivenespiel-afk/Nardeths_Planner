<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_method('POST'); $user=require_user(); require_csrf();
$name=trim((string)($_POST['full_name']??'')); $email=strtolower(trim((string)($_POST['email']??'')));
$username=trim((string)($_POST['username']??'')); $phone=trim((string)($_POST['phone']??'')); $position=trim((string)($_POST['position']??''));
$address=trim((string)($_POST['address']??''));
if (mb_strlen($name)<2||mb_strlen($name)>120||!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($phone)>30||strlen($address)>255||strlen($username)<3||strlen($username)>80||!preg_match('/^[A-Za-z0-9_.-]+$/',$username)||($user['role']==='admin'&&strlen($position)>120)) json_response(['error'=>'Check the name, email, username, phone, address, and role fields.'],422);
$picture=null;
if (!empty($_FILES['profile_picture']['name'])) {
 $file=$_FILES['profile_picture'];
 if (($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK||($file['size']??0)>2*1024*1024) json_response(['error'=>'Profile pictures must be no larger than 2 MB.'],422);
 $info=@getimagesize($file['tmp_name']); $mime=$info['mime']??''; $ext=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'][$mime]??null;
 if (!$ext) json_response(['error'=>'Upload a JPG, PNG, or WebP image.'],422);
 $dir=__DIR__.'/../../Assets/uploads/profile'; if(!is_dir($dir)&&!mkdir($dir,0755,true))json_response(['error'=>'Profile picture storage is unavailable.'],500);
 $filename=bin2hex(random_bytes(18)).'.'.$ext;
 if(!move_uploaded_file($file['tmp_name'],$dir.'/'.$filename))json_response(['error'=>'Profile picture could not be saved.'],500);
 $picture='Assets/uploads/profile/'.$filename;
}
try {
 $pdo=db();
 if($user['role']==='customer') {
  $pdo->beginTransaction();
  $sql='UPDATE users SET email=?,username=?'.($picture!==null?',profile_picture=?':'').' WHERE id=?'; $values=[$email,$username]; if($picture!==null)$values[]=$picture; $values[]=(int)$user['id'];
  $pdo->prepare($sql)->execute($values);
  $pdo->prepare('UPDATE customers SET full_name=?,phone=?,address=? WHERE user_id=?')->execute([$name,$phone?:null,$address?:null,(int)$user['id']]);
  $pdo->commit();
 } else {
  $sql='UPDATE users SET email=?,username=?,full_name=?,phone=?,position=?'.($picture!==null?',profile_picture=?':'').' WHERE id=?';
  $values=[$email,$username,$name,$phone?:null,$position?:null]; if($picture!==null)$values[]=$picture; $values[]=(int)$user['id']; $pdo->prepare($sql)->execute($values);
 }
 if(session_status()===PHP_SESSION_ACTIVE&&isset($_SESSION['user'])&&(int)($_SESSION['user']['id']??0)===(int)$user['id']){$_SESSION['user']['email']=$email;$_SESSION['user']['name']=$name;}
 json_response(['ok'=>true,'message'=>'Profile saved.']);
} catch(PDOException $e) { if(isset($pdo)&&$pdo->inTransaction())$pdo->rollBack(); if($e->getCode()==='23000')json_response(['error'=>'That email or username is already in use.'],409); error_log($e->getMessage()); json_response(['error'=>'Profile could not be saved.'],500); }
