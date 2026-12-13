<?php
// Called by runtime.php in an isolated WordPress instance; synthetic data only.
$fixture = new TransitDepot\Ledger();
$seq = 0;
foreach (array(
    array('create', array('id'=>'CSV-1','reference'=>"'=cliente","destination"=>'MIL','expected'=>10,'location'=>'=A1')),
    array('receive', array('id'=>'CSV-1','good'=>8,'hold'=>2,'reason'=>'sintetico')),
    array('departure', array('id'=>'CSV-OUT','destination'=>'MIL')),
    array('allocate', array('id'=>'CSV-OUT','lot'=>'CSV-1','qty'=>8)),
    array('close', array('id'=>'CSV-OUT','loads'=>array('CSV-1'=>7),'reason'=>'residuo sintetico')),
    array('release', array('id'=>'CSV-1','qty'=>1,'reason'=>'sintetico'))
) as $command) { $fixture->execute($command[0], $command[1], 123, '=csv-request-' . ++$seq, true); }
$exchange_csv = TransitDepot\App::csv($fixture, 42);
$parsed = TransitDepot\Exchange::parse($exchange_csv);
rt_check($parsed->data() === $fixture->data(), 'CSV full roundtrip preserves closed departures, HOLD, events, formula strings and request tokens');
$rows = function($csv) {
    $f=fopen('php://temp','r+'); fwrite($f,$csv); rewind($f); $rows=array();
    while (($r=fgetcsv($f,0,',','"',''))!==false) { $rows[]=$r; } fclose($f); return $rows;
};
$encode = function($rows) { $f=fopen('php://temp','r+'); foreach($rows as $r) {fputcsv($f,$r,',','"','');} rewind($f); $csv=stream_get_contents($f); fclose($f); return $csv; };
$reject_csv = function($csv) { try { TransitDepot\Exchange::parse($csv); return false; } catch(Throwable $e) { return true; } };
$source_rows = $rows($exchange_csv);
$bad=$source_rows; $bad[]=$bad[2];
rt_check($reject_csv($encode($bad)), 'duplicate CSV entity rejected');
$bad=$source_rows; $bad[2][5]='999';
rt_check($reject_csv($encode($bad)), 'CSV display columns cannot contradict JSON');
$bad=$source_rows; $obj=json_decode($bad[2][9],true); $obj['shipped']=6; $bad[2][7]='6'; $bad[2][9]=wp_json_encode($obj);
rt_check($reject_csv($encode($bad)), 'tampered snapshot rejected by complete event replay');
$bad=$source_rows; $obj=json_decode($bad[2][9],true); $obj['expected']='10'; $bad[2][9]=wp_json_encode($obj);
rt_check($reject_csv($encode($bad)), 'snapshot quantities must retain integer JSON types');
$bad=$source_rows; array_pop($bad);
rt_check($reject_csv($encode($bad)), 'missing request record rejected');
$bad=$source_rows; foreach($bad as &$r){if($r[0]==='event' && $r[1]==='2'){ $e=json_decode($r[9],true); $e['input']['good']='-1'; $r[9]=wp_json_encode($e); }} unset($r);
rt_check($reject_csv($encode($bad)), 'invalid historical command rejected');
$bad=$source_rows; foreach($bad as &$r){if($r[0]==='event' && $r[1]==='2'){ $e=json_decode($r[9],true); $e['request']='=csv-request-1'; $r[9]=wp_json_encode($e); }} unset($r);
rt_check($reject_csv($encode($bad)), 'duplicate historical operation rejected');
rt_check($reject_csv(substr($exchange_csv,0,-12)) && $reject_csv("wrong,header\n") && $reject_csv($exchange_csv."unknown,x,,,,,,,,{}\n"), 'truncated CSV, unknown types and bad headers rejected');
rt_check($reject_csv(str_repeat('x',TransitDepot\Exchange::MAX_BYTES+1)) && $reject_csv("\xff") && $reject_csv($exchange_csv."\0"), 'CSV byte bound, UTF-8 and NUL checks');
$original=$store->load();
$store->save(new TransitDepot\Ledger(),$original['revision']);
$empty=$store->load();
$import_base=array('td_nonce'=>wp_create_nonce('transit_depot'),'revision'=>(string)$empty['revision']);
$failed=false; try{TransitDepot\App::process(array_merge($import_base,array('operation'=>'import_preview','csv_text'=>substr($exchange_csv,0,-12))));}catch(Throwable $e){$failed=true;}
rt_check($failed && $store->load()['revision']===$empty['revision'] && $store->load()['ledger']->data()===(new TransitDepot\Ledger())->data(), 'invalid last CSV row causes no partial persistent mutation');
$preview=TransitDepot\App::process(array_merge($import_base,array('operation'=>'import_preview','csv_text'=>$exchange_csv)));
rt_check(is_array($preview) && $store->load()['revision']===$empty['revision'], 'preview validates without changing persistent ledger');
$_GET=array('td_preview'=>$preview['preview']); $preview_html=TransitDepot\App::shortcode(); $_GET=array();
rt_check(strpos($preview_html,'Anteprima validata')!==false && strpos($preview_html,'CSV-1')!==false && strpos($preview_html,'confirm_import')!==false, 'UI renders preview counts, lot details and explicit confirmation');
$confirm=array_merge($import_base,array('operation'=>'import_confirm','preview_token'=>$preview['preview'],'confirm_import'=>'yes'));
$failed=false;try{TransitDepot\App::process(array_merge($confirm,array('confirm_import'=>'')));}catch(Throwable $e){$failed=true;}
rt_check($failed && $store->load()['revision']===$empty['revision'], 'import requires explicit affirmative confirmation');
wp_set_current_user($user);
$failed=false;try{TransitDepot\App::process(array_merge($import_base,array('td_nonce'=>wp_create_nonce('transit_depot'),'operation'=>'import_preview','csv_text'=>$exchange_csv)));}catch(Throwable $e){$failed=true;}
rt_check($failed && $store->load()['revision']===$empty['revision'], 'operator cannot import history or HOLD authorizations');
wp_set_current_user(1);
$failed=false;try{TransitDepot\App::process(array_merge($confirm,array('td_nonce'=>'wrong')));}catch(Throwable $e){$failed=true;}
rt_check($failed && $store->load()['revision']===$empty['revision'], 'import confirmation rejects bad nonce');
TransitDepot\App::process($confirm);
rt_check($store->load()['revision']===$empty['revision']+1 && $store->load()['ledger']->data()===$fixture->data(), 'confirmed full import commits once with original history');
$failed=false;try{TransitDepot\App::process(array_merge($confirm,array('revision'=>(string)$store->load()['revision'])));}catch(Throwable $e){$failed=true;}
rt_check($failed && $store->load()['ledger']->data()===$fixture->data(), 'replayed confirmation cannot duplicate or overwrite imported data');
$failed=false;try{TransitDepot\App::process(array('td_nonce'=>wp_create_nonce('transit_depot'),'revision'=>(string)$store->load()['revision'],'operation'=>'import_preview','csv_text'=>$exchange_csv));}catch(Throwable $e){$failed=true;}
rt_check($failed, 'import refuses merge into nonempty ledger');
$store->save(new TransitDepot\Ledger(),$store->load()['revision']);
$empty=$store->load(); $import_base['revision']=(string)$empty['revision'];
$preview=TransitDepot\App::process(array_merge($import_base,array('operation'=>'import_preview','csv_text'=>$exchange_csv)));
$confirm=array_merge($import_base,array('operation'=>'import_confirm','preview_token'=>$preview['preview'],'confirm_import'=>'yes'));
$store->save(new TransitDepot\Ledger(),$empty['revision']);
$failed=false;try{TransitDepot\App::process(array_merge($confirm,array('revision'=>(string)$store->load()['revision'])));}catch(Throwable $e){$failed=true;}
rt_check($failed && $store->load()['ledger']->data()===(new TransitDepot\Ledger())->data(), 'preview revision binding blocks concurrent change even if form revision is replaced');
$expired='11111111-1111-1111-1111-111111111111';
$failed=false;try{TransitDepot\App::process(array_merge($confirm,array('revision'=>(string)$store->load()['revision'],'preview_token'=>$expired)));}catch(Throwable $e){$failed=true;}
rt_check($failed, 'missing or expired preview cannot be confirmed');
$other=wp_insert_user(array('user_login'=>'td_other_admin','user_pass'=>'synthetic-only','role'=>'administrator'));
wp_set_current_user($other);
$failed=false;try{TransitDepot\App::process(array_merge($confirm,array('td_nonce'=>wp_create_nonce('transit_depot'),'revision'=>(string)$store->load()['revision'])));}catch(Throwable $e){$failed=true;}
rt_check($failed, 'preview bound to originating user even for another administrator');
wp_set_current_user(1); delete_transient('td_import_'.$preview['preview']);
$store->save($original['ledger'],$store->load()['revision']);
