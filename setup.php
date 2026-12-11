<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}require __DIR__.'/config/bootstrap.php';
$email=$argv[1]??'';$password=$argv[2]??'';
if(!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($password)<12){exit("Usage: php setup.php admin@example.com 'a-strong-password-at-least-12-chars'\n");}
store(function(&$d)use($email,$password){if($d['admins'])throw new RuntimeException('Admin already exists');$d['admins'][]=['id'=>uid(),'email'=>$email,'password'=>password_hash($password,PASSWORD_DEFAULT)];},true);echo "Admin created.\n";
