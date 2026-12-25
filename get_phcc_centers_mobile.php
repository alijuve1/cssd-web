<?php
include 'config.php';include 'mobile_api_common.php';$u=mobile_user($conn,(int)($_GET['user_id']??0));$r=$conn->query("SELECT center_id,center_name FROM phcc_centers ORDER BY center_name");$centers=[];while($x=$r->fetch_assoc())$centers[]=['center_id'=>(int)$x['center_id'],'center_name'=>$x['center_name']];mobile_json(['status'=>'success','centers'=>$centers]);?>
