<?php
// Additional patch regressions; the original 32 domain / 64 runtime cases stay unchanged.
use TransitDepot\App;
use TransitDepot\I18n;
use TransitDepot\Ledger;
use TransitDepot\Store;
$patch_cases = array();
function td_patch_check($ok, $label) {
    global $patch_cases;
    if (!$ok) { throw new RuntimeException('PATCH FAIL: ' . $label); }
    $patch_cases[] = $label;
}
function td_patch_normalize($html) {
    $html = preg_replace('/name="request" value="[a-f0-9-]+"/', 'name="request" value="UUID"', $html);
    return html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
}
require __DIR__ . '/baseline-i18n.php';
require __DIR__ . '/baseline-app.php';
wp_set_current_user(1);
$store = new Store($GLOBALS['wpdb']);
$before = $store->load();
try {
    foreach (array('it','en') as $language) {
        update_user_meta(1, 'transit_depot_language', $language);
        $_GET = array();
        $html = App::shortcode();
        td_patch_check(td_patch_normalize($html) === td_patch_normalize(TransitDepot\AppBaseline::shortcode()), $language . ' populated renderer matches immutable 0.3.0 text and markup');
        td_patch_check(strpos($html, '<main class="td-app" lang="' . $language . '">') !== false, $language . ' valid language attribute');
        $_GET = array('td_message'=>'A & B "quoted"', 'td_type'=>'success');
        $html = App::shortcode();
        td_patch_check(strpos($html,'A &amp; B &quot;quoted&quot;') !== false && strpos($html,'&amp;amp;') === false, $language . ' notice text escaped once');
        $_GET = array('td_message'=>'<script>alert(1)</script>', 'td_type'=>'" onclick="alert(1)');
        $html = App::shortcode();
        td_patch_check(strpos($html,'<script>') === false && strpos($html,'onclick=') === false, $language . ' hostile notice and style parameter do not inject markup');
        $method = new ReflectionMethod(Ledger::class, 'text');
        $method->setAccessible(true);
        $plain = false;
        try { $method->invoke(new Ledger(), '', 'A & B'); } catch (Throwable $e) { $plain = strpos($e->getMessage(), 'A & B:') === 0 && strpos($e->getMessage(), '&amp;') === false; }
        td_patch_check($plain, $language . ' domain exception retains plain ampersand text');
    }
    $store->save(new Ledger(), $store->load()['revision']);
    $csv = App::csv($before['ledger'], $before['revision']);
    foreach (array('it','en') as $language) {
        update_user_meta(1, 'transit_depot_language', $language);
        $r = App::process(array('td_nonce'=>wp_create_nonce('transit_depot'), 'operation'=>'import_preview', 'revision'=>(string)$store->load()['revision'], 'csv_text'=>$csv));
        $_GET = array('td_preview'=>'  '.$r['preview'].'  ');
        $revision = $store->load()['revision'];
        $html = App::shortcode();
        td_patch_check(strpos($html,'name="preview_token" value="'.$r['preview'].'"') !== false && strpos($html,'name="confirm_import" value="yes" required') !== false, $language . ' single sanitized preview token and complete checkbox survive rendering');
        td_patch_check($store->load()['revision'] === $revision && count($store->load()['ledger']->data()['lots']) === 0, $language . ' preview GET needs no nonce and cannot mutate ledger');
        $_GET = array('td_preview'=>array($r['preview']));
        $html = App::shortcode();
        td_patch_check(strpos($html,'name="preview_token"') === false && strpos($html,'role="alert"') !== false, $language . ' array preview rejected safely');
        $rejected = false;
        try { App::process(array('operation'=>'import_confirm','revision'=>(string)$revision,'preview_token'=>$r['preview'],'confirm_import'=>'yes','td_nonce'=>'bad')); } catch (Throwable $e) { $rejected = true; }
        td_patch_check($rejected && $store->load()['revision'] === $revision, $language . ' import mutation still requires valid nonce');
        delete_transient('td_import_'.$r['preview']);
    }
} finally {
    $_GET = array();
    $store->save($before['ledger'], $store->load()['revision']);
    update_user_meta(1, 'transit_depot_language', 'it');
}
file_put_contents(WP_PLUGIN_DIR.'/transit-depot/submission-results.json', wp_json_encode(array('passed'=>count($patch_cases),'cases'=>$patch_cases),JSON_PRETTY_PRINT));
