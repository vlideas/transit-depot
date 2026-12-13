<?php
require '/wordpress/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
$root=WP_PLUGIN_DIR.'/transit-depot';
$cases=array();
function rt_check($ok,$label) { global $cases; if (!$ok) { throw new RuntimeException('FAIL '.$label); } $cases[]=$label; }
$iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root));
foreach ($iterator as $f) {
    if ($f->isFile() && substr($f->getFilename(),-4)==='.php') { token_get_all(file_get_contents($f->getPathname()), TOKEN_PARSE); }
}
rt_check(true,'PHP parser lint of all source and tests');
$result=activate_plugin('transit-depot/transit-depot.php');
rt_check(!is_wp_error($result) && is_plugin_active('transit-depot/transit-depot.php'),'clean WordPress activation');
wp_set_current_user(1);
update_user_meta(1, 'transit_depot_language', 'it');
ob_start();
try { require $root.'/tests/domain.php'; }
catch (Throwable $e) { $output=ob_get_clean(); echo $output . '\nDOMAIN FAILURE: ' . $e->getMessage() . '\n' . $e->getTraceAsString(); exit(1); }
$domain_output=ob_get_clean();
rt_check(strpos($domain_output,'checks passed')!==false,'independent domain suite');
wp_set_current_user(1);
rt_check(current_user_can('td_operate') && current_user_can('td_release_hold'),'administrator capabilities');
$store=new TransitDepot\Store($wpdb);
rt_check($store->load()['revision']===0,'empty persisted ledger');
$base=array('td_nonce'=>wp_create_nonce('transit_depot'),'revision'=>'0','request'=>'runtime-create','operation'=>'create','id'=>'RT-1','reference'=>'=CSV-test','destination'=>'MIL','location'=>'A1','expected'=>'100');
TransitDepot\App::process($base);
rt_check($store->load()['revision']===1,'valid nonce writes persisted ledger');
$failed=false; try { TransitDepot\App::process(array_merge($base,array('request'=>'stale'))); } catch(Throwable $e){$failed=true;}
rt_check($failed && $store->load()['revision']===1,'stale form rejected');
$failed=false; try { TransitDepot\App::process(array_merge($base,array('td_nonce'=>'bad','revision'=>'1'))); } catch(Throwable $e){$failed=true;}
rt_check($failed,'invalid nonce denied');
$a=$store->load(); $b=$store->load();
$a['ledger']->execute('move',array('id'=>'RT-1','location'=>'B1'),1,'a');
$store->save($a['ledger'],$a['revision']);
$failed=false; try { $store->save($b['ledger'],$b['revision']); } catch(Throwable $e){$failed=true;}
rt_check($failed && $store->load()['ledger']->data()['lots']['RT-1']['location']==='B1','atomic CAS rejects concurrent stale write');
TransitDepot\App::process(array('td_nonce'=>wp_create_nonce('transit_depot'),'revision'=>'2','request'=>'runtime-receive','operation'=>'receive','id'=>'RT-1','good'=>'94','hold'=>'3','reason'=>'danni'));
$csv=TransitDepot\App::process(array('td_nonce'=>wp_create_nonce('transit_depot'),'operation'=>'export'));
rt_check(strpos($csv,"'=CSV-test")!==false && strpos($csv,'event,')!==false && strpos($csv,'request,')!==false,'complete CSV and spreadsheet formula neutralization');
TransitDepot\App::menu();
TransitDepot\App::assets('dashboard');
rt_check(!wp_style_is('transit-depot','enqueued'),'CSS skipped unrelated admin');
// Actual hook is returned by WordPress and stored in global menu registrations.
TransitDepot\App::assets(get_plugin_page_hookname('transit-depot',''));
rt_check(wp_style_is('transit-depot','enqueued'),'CSS on actual menu hook');
$html=TransitDepot\App::shortcode();
rt_check(strpos($html,'td_nonce')!==false && strpos($html,'RT-1')!==false && strpos($html,'NON disponibile')!==false,'authenticated shortcode renders inventory forms and honest cloud notice');
$user=wp_insert_user(array('user_login'=>'td_operator_test','user_pass'=>'local-test-only','role'=>'td_operator'));
wp_set_current_user($user);
rt_check(current_user_can('td_operate') && !current_user_can('td_release_hold'),'operator cannot release HOLD');
$failed=false; try { TransitDepot\App::process(array('td_nonce'=>wp_create_nonce('transit_depot'),'revision'=>'3','request'=>'no-release','operation'=>'release','id'=>'RT-1','qty'=>'1','reason'=>'test')); } catch(Throwable $e){$failed=true;}
rt_check($failed && $store->load()['ledger']->data()['lots']['RT-1']['hold']===3,'operator release blocked through WP adapter');
wp_set_current_user(0);
rt_check(strpos(TransitDepot\App::shortcode(),'RT-1')===false,'anonymous shortcode hides inventory');
$failed=false; try { TransitDepot\App::process($base); } catch(Throwable $e){$failed=true;}
rt_check($failed,'anonymous mutation denied');
// Focused checks for the three findings from the single visual review.
wp_set_current_user(1);
foreach (array(
    array('operation'=>'departure','id'=>'UI-OUT','destination'=>'MIL'),
    array('operation'=>'allocate','id'=>'UI-OUT','lot'=>'RT-1','qty'=>'90')
) as $command) {
    $snapshot=$store->load();
    TransitDepot\App::process(array_merge($command,array('td_nonce'=>wp_create_nonce('transit_depot'),'revision'=>(string)$snapshot['revision'],'request'=>wp_generate_uuid4())));
}
$html=TransitDepot\App::shortcode();
rt_check(strpos($html,'name="qty" value="90"')!==false,'existing allocation is prefilled, not reset to zero');
rt_check(strpos($html,'name="loads[RT-1]" value=""')!==false && strpos($html,'Chiusura definitiva')!==false,'actual load requires explicit input and irreversible close warning');
$_GET=array('td_message'=>'Prova errore','td_type'=>'error');
$error_html=TransitDepot\App::shortcode();
$_GET=array('td_message'=>'Prova salvato','td_type'=>'success');
$success_html=TransitDepot\App::shortcode();
$_GET=array();
rt_check(strpos($error_html,'td-error')!==false && strpos($error_html,'role="alert"')!==false && strpos($success_html,'td-success')!==false && strpos($success_html,'role="status"')!==false,'error and success have distinct semantic and visual classes');
$_GET=array('td_preview'=>'not-a-preview');
$preview_html=TransitDepot\App::shortcode();
$_GET=array();
rt_check(strpos($preview_html,'<details open><summary>')!==false,'import preview stays visible after redirect');
require $root.'/tests/exchange.php';
require $root.'/tests/i18n.php';
file_put_contents($root.'/runtime-results.json',wp_json_encode(array('passed'=>count($cases),'cases'=>$cases,'domain_output'=>$domain_output,'runtime'=>'WordPress '.$wp_version.' / PHP '.PHP_VERSION),JSON_PRETTY_PRINT));
