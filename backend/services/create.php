<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_method('POST');
require_user('admin');
require_csrf();
$d=request_data();$name=trim((string)($d['name']??''));$description=trim((string)($d['description']??''));$price=filter_var($d['price']??0,FILTER_VALIDATE_FLOAT);
if(strlen($name)<2||strlen($name)>120||$price===false||$price<0||strlen($description)>2000)json_response(['error'=>'Enter a service name, optional description, and nonnegative price.'],422);
try{$stmt=db()->prepare('INSERT INTO services (name,description,price) VALUES (?,?,?)');$stmt->execute([$name,$description?:null,$price]);json_response(['ok'=>true,'service_id'=>(int)db()->lastInsertId()],201);}catch(PDOException $e){if($e->getCode()==='23000')json_response(['error'=>'A service with that name already exists.'],409);error_log($e->getMessage());json_response(['error'=>'Service could not be saved.'],500);}
