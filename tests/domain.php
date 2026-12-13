<?php
if (!class_exists('TransitDepot\\Ledger')) { require_once __DIR__ . '/../plugin/includes/class-ledger.php'; }
use TransitDepot\Ledger;
$count = 0;
function td_check($value, $name) {
    global $count;
    if (!$value) { throw new RuntimeException('FAIL: ' . $name); }
    ++$count; echo "PASS: $name\n";
}
function td_reject($fn, $name) {
    $rejected=false;
    try { $fn(); } catch (Throwable $e) { $rejected=true; }
    td_check($rejected,$name);
}
$l = new Ledger(); $n=0;
$run = function($action,$p,$release=false) use ($l,&$n) { $l->execute($action,$p,1,'r'.++$n,$release); };
$run('create',array('id'=>'COL-1','reference'=>'CLIENT-A','destination'=>'MIL','location'=>'A-01','expected'=>100));
td_check($l->balance('COL-1')['remaining']===0,'expected is not inventory');
$run('receive',array('id'=>'COL-1','good'=>94,'hold'=>3,'reason'=>'Tre colli danneggiati'));
td_check($l->balance('COL-1')['available']===94 && $l->balance('COL-1')['missing']===3,'97 received, 3 HOLD, 94 good, 3 missing');
td_reject(function() use ($run) { $run('create',array('id'=>'col-1')); },'duplicate case-insensitive ID rejected');
td_reject(function() use ($run) { $run('receive',array('id'=>'COL-1','good'=>-1,'hold'=>0)); },'negative received rejected');
td_reject(function() use ($run) { $run('receive',array('id'=>'COL-1','good'=>'1.5','hold'=>0)); },'fraction rejected');
$run('move',array('id'=>'COL-1','location'=>'B-02'));
$run('departure',array('id'=>'OUT-A','destination'=>'MIL'));
$run('departure',array('id'=>'OUT-B','destination'=>'MIL'));
$run('departure',array('id'=>'WRONG','destination'=>'ROM'));
td_reject(function() use ($run) { $run('allocate',array('id'=>'WRONG','lot'=>'COL-1','qty'=>1)); },'wrong destination rejected');
$run('allocate',array('id'=>'OUT-A','lot'=>'COL-1','qty'=>90));
$before=$l->data();
td_reject(function() use ($run) { $run('allocate',array('id'=>'OUT-B','lot'=>'COL-1','qty'=>5)); },'over-allocation / HOLD shipment rejected');
td_check($before===$l->data(),'failed command leaves state unchanged');
$run('allocate',array('id'=>'OUT-B','lot'=>'COL-1','qty'=>4));
td_reject(function() use ($run) { $run('hold',array('id'=>'COL-1','qty'=>1,'reason'=>'danno')); },'cannot damage reserved or shipped quantities');
td_reject(function() use ($run) { $run('correct',array('id'=>'COL-1','received'=>96,'hold'=>3,'reason'=>'riconta')); },'correction cannot erase reservations');
td_reject(function() use ($run) { $run('release',array('id'=>'COL-1','qty'=>1,'reason'=>'ok')); },'HOLD requires supervisor');
td_reject(function() use ($run) { $run('correct',array('id'=>'COL-1','received'=>97,'hold'=>2,'reason'=>'ok')); },'correction cannot bypass HOLD permission');
td_reject(function() use ($run) { $run('close',array('id'=>'OUT-A','loads'=>array('COL-1'=>91),'reason'=>'carico')); },'overload rejected');
$run('close',array('id'=>'OUT-A','loads'=>array('COL-1'=>88),'reason'=>'Due colli non caricati'));
td_check($l->balance('COL-1')['available']===2 && $l->balance('COL-1')['remaining']===9,'partial close returns 2 free, 9 total remaining');
td_reject(function() use ($run) { $run('close',array('id'=>'OUT-A','loads'=>array('COL-1'=>88),'reason'=>'again')); },'closed departure cannot ship twice');
$run('close',array('id'=>'OUT-B','loads'=>array('COL-1'=>4),'reason'=>'carico contato'));
td_check($l->data()['lots']['COL-1']['shipped']===92 && $l->balance('COL-1')['remaining']===5,'92 shipped, 5 remain including 3 HOLD');
$run('release',array('id'=>'COL-1','qty'=>1,'reason'=>'Verifica supervisore'),true);
$events=count($l->data()['events']);
$run('correct',array('id'=>'COL-1','received'=>98,'hold'=>2,'reason'=>'Riconta: un collo buono aggiuntivo'));
td_check(count($l->data()['events'])===$events+1 && $l->balance('COL-1')['over']===0,'correction appends history');
$run('receive',array('id'=>'COL-1','good'=>4,'hold'=>0));
td_check($l->balance('COL-1')['over']===2,'overage remains distinguishable');
td_reject(function() use ($l,$n) { $l->execute('move',array('id'=>'COL-1','location'=>'C'),1,'r'.$n); },'repeated request rejected');
$run('create',array('id'=>'COL-2','reference'=>'CLIENT-B','destination'=>'MIL','location'=>'A-02','expected'=>2));
$run('receive',array('id'=>'COL-2','good'=>2,'hold'=>0));
$run('departure',array('id'=>'OUT-C','destination'=>'MIL'));
$run('allocate',array('id'=>'OUT-C','lot'=>'COL-1','qty'=>1));
$run('allocate',array('id'=>'OUT-C','lot'=>'COL-2','qty'=>2));
$before=$l->data();
td_reject(function() use ($run) { $run('close',array('id'=>'OUT-C','loads'=>array('COL-1'=>1,'COL-2'=>3),'reason'=>'invalid last line')); },'multi-line load validates all lines before shipping');
td_check($before===$l->data(),'invalid multi-line load is atomic');
$run('close',array('id'=>'OUT-C','loads'=>array('COL-1'=>1,'COL-2'=>1),'reason'=>'consolidato parziale'));
td_check($l->balance('COL-2')['available']===1,'multiple receipts consolidate with partial residue');
td_check((new Ledger($l->data()))->data()===$l->data(),'ledger serialization roundtrip');
if (!class_exists('TransitDepot\\Exchange')) { require_once __DIR__ . '/../plugin/includes/class-exchange.php'; }
$csv=TransitDepot\Exchange::csv($l, 100);
td_check(TransitDepot\Exchange::parse($csv)->data()===$l->data(),'pure CSV roundtrip of multi-departure historical ledger');
$empty_csv=TransitDepot\Exchange::csv(new Ledger(),0);
td_check(TransitDepot\Exchange::parse($empty_csv)->data()===(new Ledger())->data(),'empty CSV roundtrip');
td_reject(function() use ($csv) { TransitDepot\Exchange::parse($csv . "\0"); },'CSV NUL rejected');
td_reject(function() { TransitDepot\Exchange::parse(str_repeat('x',2097153)); },'CSV over 2 MiB rejected');
td_reject(function() { TransitDepot\Exchange::parse("\xff"); },'invalid UTF-8 rejected');
td_reject(function() use ($csv) { TransitDepot\Exchange::parse(str_replace('type,id,reference','wrong,id,reference',$csv)); },'CSV header must match schema');
td_reject(function() use ($l) { TransitDepot\Exchange::assertEmpty($l); },'nonempty ledger cannot receive snapshot import');
TransitDepot\Exchange::assertEmpty(new Ledger());
td_check(true,'empty ledger eligible for snapshot import');
$quotes = new Ledger();
$quotes->execute('create',array('id'=>'QUOTE','reference'=>"'=cliente",'destination'=>'MIL','location'=>'=ubicazione','expected'=>1),1,'=request');
$quotes->execute('move',array('id'=>'QUOTE','location'=>"'=ubicazione"),1,"'=request");
$quotes->execute('create',array('id'=>'123','reference'=>'numeric','destination'=>'MIL','location'=>'A1','expected'=>1),1,'numeric-create');
$quotes->execute('receive',array('id'=>'123','good'=>1,'hold'=>0),1,'numeric-receive');
$quotes->execute('departure',array('id'=>'456','destination'=>'MIL'),1,'numeric-departure');
$quotes->execute('allocate',array('id'=>'456','lot'=>'123','qty'=>1),1,'numeric-assign');
$quotes->execute('close',array('id'=>'456','loads'=>array('123'=>1),'reason'=>'synthetic'),1,'numeric-close');
td_check(TransitDepot\Exchange::parse(TransitDepot\Exchange::csv($quotes,7))->data()===$quotes->data(),'formula protection preserves literal apostrophes, ambiguous requests and numeric IDs');
echo "DOMAIN: $count checks passed\n";
