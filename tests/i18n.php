<?php
// Real WordPress user/site locales, personal override, nonce-protected preference and POST path.
use TransitDepot\I18n;
wp_set_current_user(1);
update_option('WPLANG', 'it_IT');
update_user_meta(1, 'locale', 'it_IT');
delete_user_meta(1, 'transit_depot_language');
rt_check(I18n::language()==='it', 'Italian WordPress site/user defaults to Italian');
update_user_meta(1, 'locale', 'en_US');
rt_check(I18n::language()==='en', 'English WordPress user locale selects real English catalogue');
update_user_meta(1, 'locale', 'it_IT');
$before=$store->load();
$bad=false; try { TransitDepot\App::process(array('operation'=>'language','language'=>'en','td_nonce'=>'bad')); } catch(Throwable $e) { $bad=true; }
rt_check($bad && I18n::language()==='it', 'language preference rejects invalid nonce');
$bad=false; try { TransitDepot\App::process(array('operation'=>'language','language'=>array('en'),'td_nonce'=>wp_create_nonce('transit_depot'))); } catch(Throwable $e) { $bad=true; }
rt_check($bad && I18n::language()==='it', 'language preference rejects nonscalar input');
TransitDepot\App::process(array('operation'=>'language','language'=>'en','td_nonce'=>wp_create_nonce('transit_depot')));
rt_check(I18n::language()==='en' && $store->load()['revision']===$before['revision'], 'personal language POST changes no ledger data or revision');
wp_set_current_user($user);
update_user_meta($user, 'transit_depot_language', 'it');
rt_check(I18n::language()==='it', 'personal language is isolated between operators');
wp_set_current_user(1);
$html=TransitDepot\App::shortcode();
rt_check(strpos($html,'Stock and remainders')!==false && strpos($html,'Permanent closure')!==false && strpos($html,'NOT available')!==false && strpos($html,'Import complete CSV')!==false && strpos($html,'Giacenza e rimanenze')===false, 'English renders populated UI, irreversible warning, import and honest footer');
// Unknown locales deliberately fall back to Italian, not partially translated English.
delete_user_meta(1, 'transit_depot_language'); update_user_meta(1, 'locale', 'fr_FR');
rt_check(I18n::language()==='it', 'unsupported WordPress locale has documented Italian fallback');
$results=array();
foreach (array('it','en') as $language) {
    update_user_meta(1, 'transit_depot_language', $language);
    $store->save(new TransitDepot\Ledger(),$store->load()['revision']);
    $command=function($operation,$input) use ($store) {
        return TransitDepot\App::process(array_merge($input,array('operation'=>$operation,'td_nonce'=>wp_create_nonce('transit_depot'),'revision'=>(string)$store->load()['revision'],'request'=>wp_generate_uuid4())));
    };
    $command('create',array('id'=>'LANG-1','reference'=>'Motivo / customer note unchanged','destination'=>'MIL','location'=>'RICEVIMENTO','expected'=>'100'));
    $command('receive',array('id'=>'LANG-1','good'=>'94','hold'=>'3','reason'=>'Tre colli danneggiati'));
    $command('departure',array('id'=>'LANG-OUT','destination'=>'MIL'));
    $command('allocate',array('id'=>'LANG-OUT','lot'=>'LANG-1','qty'=>'90'));
    $saved=$store->load();
    $bad=false; try { $command('allocate',array('id'=>'LANG-OUT','lot'=>'LANG-1','qty'=>'95')); } catch(Throwable $e) {
        $bad=$e->getMessage()===($language==='en'?'Insufficient available good stock (HOLD excluded).':'Quantità buona disponibile insufficiente (HOLD esclusi).');
    }
    rt_check($bad && $store->load()['revision']===$saved['revision'], $language.' localized core rejection leaves persisted state unchanged');
    $bad=false; try { TransitDepot\App::process(array('operation'=>'export','td_nonce'=>'bad')); } catch(Throwable $e) {
        $bad=$e->getMessage()===($language==='en'?'Session expired or invalid nonce. No movement saved.':'Sessione scaduta o nonce non valido. Nessun movimento salvato.');
    }
    rt_check($bad, $language.' invalid nonce reports localized adapter error');
    $command('close',array('id'=>'LANG-OUT','loads'=>array('LANG-1'=>'88'),'reason'=>'Due non caricati'));
    $ledger=$store->load()['ledger'];
    $results[$language]=array('lots'=>$ledger->data()['lots'],'balance'=>$ledger->balance('LANG-1'));
    $csv=TransitDepot\App::process(array('operation'=>'export','td_nonce'=>wp_create_nonce('transit_depot')));
    rt_check(TransitDepot\Exchange::parse($csv)->data()===$ledger->data() && strpos($csv,'RICEVIMENTO')!==false && strpos($csv,'Tre colli danneggiati')!==false, $language.' CSV roundtrip preserves operator text, original location, IDs and events');
    $bad=false; try { TransitDepot\Exchange::parse('invalid'); } catch(Throwable $e) {
        $bad=$e->getMessage()===($language==='en'?'Invalid CSV or inconsistent history. No data imported.':'CSV non valido o incoerente con lo storico. Nessun dato importato.');
    }
    rt_check($bad, $language.' exchange rejection uses localized catalogue');
    $store->save(new TransitDepot\Ledger(),$store->load()['revision']);
    $preview=$command('import_preview',array('csv_text'=>$csv));
    $_GET=array('td_preview'=>$preview['preview']); $html=TransitDepot\App::shortcode(); $_GET=array();
    rt_check(strpos($html,$language==='en'?'Validated preview':'Anteprima validata')!==false && strpos($html,'td_nonce')!==false, $language.' validated import preview and nonce form render');
    $command('import_confirm',array('preview_token'=>$preview['preview'],'confirm_import'=>'yes'));
    rt_check($store->load()['ledger']->data()===$ledger->data(), $language.' nonce-protected import confirmation restores equivalent complete ledger');
}
rt_check($results['it']===$results['en'] && $results['en']['balance']['available']===6 && $results['en']['balance']['remaining']===9, 'IT and EN operations yield identical quantities and stored values');
$store->save($before['ledger'],$store->load()['revision']);
update_user_meta(1,'locale','it_IT'); update_user_meta(1,'transit_depot_language','it');
