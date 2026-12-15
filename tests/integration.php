<?php
if(PHP_SAPI!=='cli') { http_response_code(404); exit; }
require __DIR__.'/../includes/usage_service.php';
require __DIR__.'/../includes/supplier_service.php';
date_default_timezone_set('Asia/Bangkok');
$db=new PDO('mysql:host=127.0.0.1;charset=utf8mb4','root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$name='hm_test_'.bin2hex(random_bytes(6));$db->exec("CREATE DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");$db->exec("USE `$name`");
$passed=0;
function ok($condition,$label){global $passed;if(!$condition)throw new RuntimeException('FAIL '.$label);$passed++;echo "PASS $label\n";}
function fails(callable $fn,$label){try{$fn();}catch(RuntimeException $e){ok(true,$label);return;}throw new RuntimeException('FAIL '.$label);}
try{
    foreach(['units','users','materials','unit_stocks','unit_usages','stock_movements','suppliers'] as $t)$db->exec("CREATE TABLE `$t` LIKE hospital_materials.`$t`");
    usageSchema($db);usageSchema($db);
    $db->exec("INSERT INTO units(unit_id,unit_code,unit_name) VALUES (2,'TEST-A','Test A'),(3,'TEST-B','Test B')");
    $db->exec("INSERT INTO users(user_id,username,password,full_name,role,unit_id) VALUES (1,'test','unused','Test recorder','unit_admin',2)");
    $db->exec("INSERT INTO materials(material_id,material_code,material_name,unit_unit,unit_price,supplier,lot_no,exp_date) VALUES (1,'TEST-1','Test one','box',10,'Test supplier','LOT-A','2099-01-01'),(2,'TEST-2','Test two','piece',5,'Test supplier','LOT-B','2099-01-01'),(3,'TEST-3','Expired','box',1,'Test supplier','LOT-C','2000-01-01')");
    $db->exec('INSERT INTO unit_stocks(unit_id,material_id,quantity) VALUES (2,1,10),(2,2,2),(2,3,5),(3,1,8)');
    $session=['user_id'=>1,'role'=>'unit_admin','unit_id'=>2];
    $key=bin2hex(random_bytes(24));
    $no=createUsage($db,$session,2,[1=>3,2=>1],'Actual user','morning,room','test',$key);
    ok((int)$db->query('SELECT quantity FROM unit_stocks WHERE unit_id=2 AND material_id=1')->fetchColumn()===7,'batch deducts stock');
    ok((int)$db->query('SELECT COUNT(*) FROM unit_usages')->fetchColumn()===2,'batch creates item history');
    ok(createUsage($db,$session,2,[1=>3,2=>1],'Actual user','morning,room','test',$key)===$no,'duplicate submission returns same receipt');
    ok((int)$db->query('SELECT quantity FROM unit_stocks WHERE unit_id=2 AND material_id=1')->fetchColumn()===7,'duplicate does not deduct twice');
    fails(fn()=>createUsage($db,$session,2,[1=>1,2=>100],'A','','',bin2hex(random_bytes(24))),'insufficient second item rejected');
    ok((int)$db->query('SELECT quantity FROM unit_stocks WHERE unit_id=2 AND material_id=1')->fetchColumn()===7,'whole batch rollback');
    fails(fn()=>createUsage($db,$session,3,[1=>1],'A','','',bin2hex(random_bytes(24))),'cross-unit confirmation rejected');
    fails(fn()=>createUsage($db,$session,2,[1=>1.5],'A','','',bin2hex(random_bytes(24))),'fraction rejected');
    fails(fn()=>createUsage($db,$session,2,[3=>1],'A','','',bin2hex(random_bytes(24))),'expired stock rejected');
    $id=(int)$db->query('SELECT usage_id FROM unit_usages WHERE material_id=1')->fetchColumn();
    reverseUsage($db,$session,2,$id,1,'return','unused');
    ok((int)$db->query('SELECT quantity FROM unit_stocks WHERE unit_id=2 AND material_id=1')->fetchColumn()===8,'partial return restores stock');
    fails(fn()=>reverseUsage($db,$session,2,$id,3,'return','too many'),'over-return rejected');
    reverseUsage($db,$session,2,$id,2,'cancel','cancel remainder');
    fails(fn()=>reverseUsage($db,$session,2,$id,1,'return','duplicate'),'duplicate cancellation cannot restore twice');
    ok((int)$db->query('SELECT COUNT(*) FROM unit_usage_events')->fetchColumn()===2,'return and cancellation audit preserved');
    ok((int)$db->query('SELECT COUNT(*) FROM stock_movements')->fetchColumn()===4,'all stock changes logged');
    saveSupplier($db,'add_supplier',['supplier_name'=>'Unused']);$sid=(int)$db->lastInsertId();
    ok((int)$db->query("SELECT COUNT(*) FROM suppliers WHERE supplier_name='Unused'")->fetchColumn()===1,'supplier add');
    fails(fn()=>saveSupplier($db,'add_supplier',['supplier_name'=>'unused']),'case-insensitive duplicate rejected');
    saveSupplier($db,'edit_supplier',['supplier_id'=>$sid,'supplier_name'=>'Renamed','phone'=>'123']);
    ok($db->query("SELECT phone FROM suppliers WHERE supplier_id=$sid")->fetchColumn()==='123','supplier edit');
    saveSupplier($db,'delete_supplier',['supplier_id'=>$sid]);ok((int)$db->query('SELECT COUNT(*) FROM suppliers')->fetchColumn()===0,'unused supplier delete');
    saveSupplier($db,'add_supplier',['supplier_name'=>'Test supplier']);$sid=(int)$db->lastInsertId();
    fails(fn()=>saveSupplier($db,'delete_supplier',['supplier_id'=>$sid]),'referenced supplier delete rejected');
    fails(fn()=>saveSupplier($db,'edit_supplier',['supplier_id'=>$sid,'supplier_name'=>'Changed']),'historical supplier name protected');
    saveSupplier($db,'edit_supplier',['supplier_id'=>$sid,'supplier_name'=>'Test supplier','phone'=>'456']);
    ok((int)$db->query("SELECT COUNT(*) FROM stock_movements WHERE supplier='Test supplier'")->fetchColumn()===4,'supplier history unchanged');
    fails(fn()=>saveSupplier($db,'edit_supplier',['supplier_id'=>99999,'supplier_name'=>'X']),'missing supplier rejected');
    echo "TOTAL $passed passed\n";
}finally{ $db->exec("DROP DATABASE `$name`"); }
