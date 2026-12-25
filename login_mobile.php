<?php
include 'config.php'; include 'mobile_api_common.php';
$d=mobile_data(); $username=trim((string)($d['username']??'')); $password=(string)($d['password']??'');
if($username===''||$password==='') mobile_json(['status'=>'error','message'=>'Username and password are required.'],422);
$stmt=$conn->prepare("SELECT u.user_id,u.role_id,u.department_id,u.username,u.password,u.full_name,u.account_status,r.role_name,d.department_name FROM users u JOIN roles r ON u.role_id=r.role_id LEFT JOIN departments d ON u.department_id=d.department_id WHERE u.username=? LIMIT 1");
$stmt->bind_param('s',$username); $stmt->execute(); $u=$stmt->get_result()->fetch_assoc();
if(!$u) mobile_json(['status'=>'error','message'=>'Invalid username or password.'],401);
$ok=password_verify($password,(string)$u['password']) || hash_equals((string)$u['password'],$password);
if(!$ok) mobile_json(['status'=>'error','message'=>'Invalid username or password.'],401);
if(strtolower((string)$u['account_status'])!=='active') mobile_json(['status'=>'error','message'=>'This account is inactive.'],403);
mobile_json(['status'=>'success','user'=>[
'user_id'=>(int)$u['user_id'],'role_id'=>(int)$u['role_id'],'department_id'=>(int)($u['department_id']??0),'username'=>$u['username'],'full_name'=>$u['full_name'],'role_name'=>$u['role_name'],'department_name'=>$u['department_name']??'Not assigned'
]]);
?>
