<?php
namespace TransitDepot;
final class App {
    private static $file;
    private static $hook;
    public static function boot($file) {
        self::$file = $file;
        add_action('admin_menu', array(__CLASS__, 'menu'));
        add_action('admin_enqueue_scripts', array(__CLASS__, 'assets'));
        add_action('wp_enqueue_scripts', array(__CLASS__, 'front_assets'));
        add_action('admin_post_transit_depot', array(__CLASS__, 'post'));
        add_shortcode('transit_depot', array(__CLASS__, 'shortcode'));
    }
    public static function activate($network_wide = false) {
        if ($network_wide) { wp_die(esc_html(I18n::t('Attivare su un singolo sito; rete multisito non supportata in questa versione.'))); }
        (new Store($GLOBALS['wpdb']))->install();
        $admin = get_role('administrator');
        if ($admin) { $admin->add_cap('td_operate'); $admin->add_cap('td_release_hold'); }
        add_role('td_operator', I18n::t('Operatore Transit Depot'), array('read' => true, 'td_operate' => true));
    }
    public static function menu() {
        self::$hook = add_menu_page('Transit Depot', 'Transit Depot', 'td_operate', 'transit-depot', array(__CLASS__, 'page'), 'dashicons-location');
    }
    public static function assets($hook) {
        if (self::$hook && $hook === self::$hook) { self::enqueue(); }
    }
    private static function enqueue() {
        wp_enqueue_style('transit-depot', plugins_url('assets/app.css', self::$file), array(), '0.3.1');
    }
    public static function front_assets() {
        $post = get_post();
        if ($post && has_shortcode($post->post_content, 'transit_depot') && current_user_can('td_operate')) {
            self::enqueue();
            // Operational pages must not be cached by WordPress caches.
            if (!defined('DONOTCACHEPAGE')) { define('DONOTCACHEPAGE', true); } // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Standard cache-plugin interoperability constant.
            nocache_headers();
        }
    }
    public static function shortcode() {
        if (!is_user_logged_in() || !current_user_can('td_operate')) {
            return '<p>' . esc_html(I18n::t('Transit Depot: accesso riservato agli operatori autenticati.')) . '</p>';
        }
        self::enqueue();
        ob_start(); self::page(); return ob_get_clean();
    }
    /** Same authorization/nonce path used by HTTP and runtime tests. */
    public static function process(array $post) {
        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain-text domain error; App::page() escapes at HTML sinks, post() redirects to the escaped notice.
        if (!current_user_can('td_operate')) { throw new \RuntimeException(I18n::t('Accesso negato.')); }
        if (!isset($post['td_nonce']) || !is_string($post['td_nonce']) || !wp_verify_nonce($post['td_nonce'], 'transit_depot')) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain-text domain error; App::page() escapes at HTML sinks, post() redirects to the escaped notice.
            throw new \RuntimeException(I18n::t('Sessione scaduta o nonce non valido. Nessun movimento salvato.'));
        }
        if (($post['operation'] ?? '') === 'language') {
            $language = $post['language'] ?? '';
            if (!is_string($language) || !in_array($language, array('auto', 'it', 'en'), true)) {
                // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain-text domain error; App::page() escapes at HTML sinks, post() redirects to the escaped notice.
                throw new \InvalidArgumentException(I18n::t('Lingua non valida.'));
            }
            update_user_meta(get_current_user_id(), 'transit_depot_language', $language);
            return null;
        }
        $store = new Store($GLOBALS['wpdb']);
        $snapshot = $store->load();
        $action = isset($post['operation']) && is_string($post['operation']) ? sanitize_key($post['operation']) : '';
        if ($action === 'export') { return self::csv($snapshot['ledger'], $snapshot['revision']); }
        if (!isset($post['revision']) || !is_scalar($post['revision']) || !ctype_digit((string) $post['revision']) || (int) $post['revision'] !== $snapshot['revision']) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain-text domain error; App::page() escapes at HTML sinks, post() redirects to the escaped notice.
            throw new \RuntimeException(I18n::t('Questa schermata è superata. Ricarica: nessun movimento salvato.'));
        }
        if (in_array($action, array('import_preview', 'import_confirm'), true)) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain-text domain error; App::page() escapes at HTML sinks, post() redirects to the escaped notice.
            if (!current_user_can('manage_options')) { throw new \RuntimeException(I18n::t('Import riservato all’amministratore del sito.')); }
            Exchange::assertEmpty($snapshot['ledger']);
            if ($action === 'import_preview') {
                $csv = $post['csv_text'] ?? null;
                $candidate = Exchange::parse($csv);
                $token = wp_generate_uuid4();
                // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain-text domain error; App::page() escapes at HTML sinks, post() redirects to the escaped notice.
                if (!set_transient('td_import_' . $token, array('user'=>get_current_user_id(), 'revision'=>$snapshot['revision'], 'csv'=>$csv), 15 * MINUTE_IN_SECONDS)) { throw new \RuntimeException(I18n::t('Anteprima non salvata. Riprova.')); }
                return array('preview'=>$token);
            }
            $token = $post['preview_token'] ?? '';
            $preview = self::preview($token);
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain-text domain error; App::page() escapes at HTML sinks, post() redirects to the escaped notice.
            if (($post['confirm_import'] ?? '') !== 'yes' || $preview['revision'] !== $snapshot['revision']) { throw new \RuntimeException(I18n::t('Conferma mancante o anteprima superata.')); }
            $candidate = Exchange::parse($preview['csv']);
            $store->save($candidate, $snapshot['revision']);
            delete_transient('td_import_' . $token);
            return null;
        }
        $input = array();
        foreach (array('id','reference','destination','expected','location','good','hold','reason','lot','qty','received') as $key) {
            if (isset($post[$key])) {
                // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain-text domain error; App::page() escapes at HTML sinks, post() redirects to the escaped notice.
                if (!is_scalar($post[$key])) { throw new \InvalidArgumentException(I18n::t('Campo non valido.')); }
                $input[$key] = sanitize_text_field((string) $post[$key]);
            }
        }
        if (isset($post['loads'])) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain-text domain error; App::page() escapes at HTML sinks, post() redirects to the escaped notice.
            if (!is_array($post['loads'])) { throw new \InvalidArgumentException(I18n::t('Carico non valido.')); }
            $input['loads'] = array();
            foreach ($post['loads'] as $id => $qty) {
                // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain-text domain error; App::page() escapes at HTML sinks, post() redirects to the escaped notice.
                if (!is_scalar($qty)) { throw new \InvalidArgumentException(I18n::t('Quantità non valida.')); }
                $input['loads'][sanitize_text_field((string) $id)] = sanitize_text_field((string) $qty);
            }
        }
        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain-text domain error; App::page() escapes at HTML sinks, post() redirects to the escaped notice.
        if (!isset($post['request']) || !is_string($post['request'])) { throw new \InvalidArgumentException(I18n::t('Richiesta mancante.')); }
        $snapshot['ledger']->execute($action, $input, get_current_user_id(), sanitize_text_field($post['request']), current_user_can('td_release_hold'));
        $store->save($snapshot['ledger'], $snapshot['revision']);
        return null;
    }
    public static function post() {
        try {
            $post = wp_unslash($_POST);
            if (($post['operation'] ?? '') === 'import_preview') {
                // Authorize before reading the uploaded file. Never store it in public uploads.
                // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain-text domain error; App::page() escapes at HTML sinks, post() redirects to the escaped notice.
                if (!current_user_can('td_operate') || !current_user_can('manage_options') || !is_string($post['td_nonce'] ?? null) || !wp_verify_nonce($post['td_nonce'], 'transit_depot')) { throw new \RuntimeException(I18n::t('Import non autorizzato.')); }
                $upload_error = isset($_FILES['csv_file']['error']) && is_scalar($_FILES['csv_file']['error']) ? absint($_FILES['csv_file']['error']) : UPLOAD_ERR_NO_FILE;
                $upload_path = isset($_FILES['csv_file']['tmp_name']) && is_string($_FILES['csv_file']['tmp_name']) ? sanitize_text_field(wp_unslash($_FILES['csv_file']['tmp_name'])) : '';
                // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain-text domain error; App::page() escapes at HTML sinks, post() redirects to the escaped notice.
                if ($upload_error !== UPLOAD_ERR_OK || !is_uploaded_file($upload_path) || filesize($upload_path) > Exchange::MAX_BYTES) { throw new \RuntimeException(I18n::t('Carica un CSV completo, massimo 2 MiB.')); }
                $post['csv_text'] = file_get_contents($upload_path);
            }
            $result = self::process($post);
            if (is_array($result)) {
                wp_safe_redirect(add_query_arg('td_preview', $result['preview'], admin_url('admin.php?page=transit-depot')));
                exit;
            }
            if ($result !== null) {
                nocache_headers();
                header('Content-Type: text/csv; charset=utf-8');
                header('Content-Disposition: attachment; filename="transit-depot.csv"');
                // Generated CSV contains local ledger data; no HTML context.
                echo $result; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                exit;
            }
            $message = ($post['operation'] ?? '') === 'language' ? I18n::t('Lingua personale salvata.') : I18n::t('Movimento salvato nel registro locale.');
            $type = 'success';
        } catch (\Throwable $e) { $message = $e->getMessage(); $type = 'error'; }
        $return = isset($_POST['return']) && is_string($_POST['return']) ? esc_url_raw(wp_unslash($_POST['return'])) : '';
        $return = wp_validate_redirect($return, admin_url('admin.php?page=transit-depot'));
        wp_safe_redirect(add_query_arg(array('td_message' => $message, 'td_type' => $type), $return));
        exit;
    }
    private static function preview($token) {
        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain-text domain error; App::page() escapes at HTML sinks, post() redirects to the escaped notice.
        if (!is_string($token) || !preg_match('/^[a-f0-9-]{36}$/D', $token)) { throw new \RuntimeException(I18n::t('Anteprima non valida.')); }
        $preview = get_transient('td_import_' . $token);
        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain-text domain error; App::page() escapes at HTML sinks, post() redirects to the escaped notice.
        if (!is_array($preview) || $preview['user'] !== get_current_user_id()) { throw new \RuntimeException(I18n::t('Anteprima scaduta o di un altro utente. Ricarica il CSV.')); }
        return $preview;
    }
    /** All objects, events, request IDs and schema exported, not just remaining stock. */
    public static function csv(Ledger $ledger, $revision) {
        return Exchange::csv($ledger, $revision);
    }
    private static function start($operation, $revision, $id = '') {
        $return = is_admin() ? admin_url('admin.php?page=transit-depot') : get_permalink();
        echo '<form method="post" enctype="multipart/form-data" action="' . esc_url(admin_url('admin-post.php')) . '">';
        foreach (array('action'=>'transit_depot','operation'=>$operation,'revision'=>$revision,'id'=>$id,'request'=>wp_generate_uuid4(),'return'=>$return) as $key=>$value) {
            echo '<input type="hidden" name="' . esc_attr($key) . '" value="' . esc_attr($value) . '">';
        }
        wp_nonce_field('transit_depot','td_nonce');
    }
    private static function field($label, $name, $value = '', $type = 'text', $required = true) {
        echo '<label>' . esc_html($label) . '<input type="' . esc_attr($type) . '" name="' . esc_attr($name) . '" value="' . esc_attr($value) . '" ' . ($required ? 'required ' : '') . ($type === 'number' ? 'min="0" max="9999999" step="1"' : 'maxlength="160"') . '></label>';
    }
    private static function end($label) { echo '<button type="submit">' . esc_html($label) . '</button></form>'; }
    private static function select($label, $name, $items) {
        echo '<label>' . esc_html($label) . '<select name="' . esc_attr($name) . '" required>';
        foreach ($items as $value=>$text) { echo '<option value="' . esc_attr($value) . '">' . esc_html($text) . '</option>'; }
        echo '</select></label>';
    }
    public static function page() {
        if (!current_user_can('td_operate')) { wp_die(esc_html(I18n::t('Accesso negato.'))); }
        try { $snapshot = (new Store($GLOBALS['wpdb']))->load(); }
        catch (\Throwable $e) { echo '<p>' . esc_html($e->getMessage()) . '</p>'; return; }
        $ledger = $snapshot['ledger']; $data = $ledger->data(); $rev = $snapshot['revision'];
        // Read-only view parameters: no state change; all mutations use process() capability + nonce.
        $message = isset($_GET['td_message']) && is_string($_GET['td_message']) ? sanitize_text_field(wp_unslash($_GET['td_message'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only notice, escaped below.
        $notice_type = isset($_GET['td_type']) && is_string($_GET['td_type']) ? sanitize_key(wp_unslash($_GET['td_type'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only notice styling.
        $preview_requested = isset($_GET['td_preview']); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only preview; confirmation has its own nonce.
        $preview_token = isset($_GET['td_preview']) && is_string($_GET['td_preview']) ? sanitize_text_field(wp_unslash($_GET['td_preview'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Owner-checked preview lookup, not an import.

        echo '<main class="td-app" lang="' . esc_attr(I18n::language()) . '">' . '<header>' . '<p class="td-eyebrow">' . esc_html(I18n::t('REGISTRO LOCALE · UN DEPOSITO')) . '</p>' . '<h1>' . esc_html(I18n::t('Transit Depot')) . '</h1>' . '<p>' . esc_html(I18n::t('Ricevi. Ubica. Separa i danni. Conferma cosa parte.')) . '</p>' . '</header>';
        if ($message !== '') {
            $error = $notice_type !== 'success';
            echo '<p class="td-notice ' . ($error ? 'td-error' : 'td-success') . '" role="' . ($error ? 'alert' : 'status') . '"><strong>' . esc_html($error ? I18n::t('Non salvato: ') : I18n::t('Salvato: ')) . '</strong>' . esc_html($message) . '</p>';
        }
        self::start('language', $rev);
        $choice = get_user_meta(get_current_user_id(), 'transit_depot_language', true) ?: 'auto';
        echo '<label>' . esc_html(I18n::t('Lingua interfaccia')) . '<select name="language">';
        foreach (array('auto'=>I18n::t('Lingua WordPress'), 'it'=>'Italiano', 'en'=>'English') as $value=>$label) {
            echo '<option value="' . esc_attr($value) . '" ' . selected($choice, $value, false) . '>' . esc_html($label) . '</option>';
        }
        echo '</select></label>';
        self::end(I18n::t('Salva lingua personale'));
        echo '<nav>' . '<a href="#td-stock">' . esc_html(I18n::t('Giacenza')) . '</a>' . '<a href="#td-arrival">' . esc_html(I18n::t('Ricevimento')) . '</a>' . '<a href="#td-out">' . esc_html(I18n::t('Partenze')) . '</a>' . '<a href="#td-history">' . esc_html(I18n::t('Storico')) . '</a>' . '</nav>';
        $totals = array('remaining'=>0,'hold'=>0,'available'=>0,'shipped'=>0);
        foreach ($data['lots'] as $id=>$lot) { $balance=$ledger->balance($id); foreach ($totals as $k=>$v) { $totals[$k] += $balance[$k] ?? $lot[$k]; } }
        echo '<section class="td-metrics">';
        foreach (array('remaining'=>I18n::t('In deposito'),'hold'=>I18n::t('In HOLD'),'available'=>I18n::t('Buoni liberi'),'shipped'=>I18n::t('Partiti')) as $k=>$label) { echo '<div><strong>' . esc_html($totals[$k]) . '</strong><span>' . esc_html($label) . '</span></div>'; }
        echo '</section>' . '<section id="td-stock">' . '<h2>' . esc_html(I18n::t('Giacenza e rimanenze')) . '</h2>' . '<p>' . esc_html(I18n::t('Un ID identifica un collo singolo (quantità 1) o un lotto omogeneo di colli interi, stessa destinazione e ubicazione. I danni sono sempre separati in HOLD.')) . '</p>';
        if (!$data['lots']) { echo '<p class="td-empty">' . esc_html(I18n::t('Registro vuoto. Crea il primo ID qui sotto, poi registra l’arrivo.')) . '</p>'; }
        $lot_options = array();
        foreach ($data['lots'] as $id=>$lot) {
            $b=$ledger->balance($id); $lot_options[$id] = $id . ' · ' . $lot['destination'] . I18n::t(' · liberi ') . $b['available'];
            echo '<article class="td-card"><h3>' . esc_html($id) . ' <small>' . esc_html($lot['destination']) . '</small></h3><p>' . esc_html($lot['reference']) . esc_html(I18n::t(' · Ubicazione buoni: ')) . '<b>' . esc_html($lot['location']) . '</b>' . esc_html(I18n::t(' · Danni: HOLD')) . '</p>' . '<dl>';
            foreach (array(I18n::t('Attesi')=>$lot['expected'],I18n::t('Ricevuti')=>$lot['received'],I18n::t('Mancanti')=>$b['missing'],I18n::t('Eccedenza')=>$b['over'],'HOLD'=>$lot['hold'],I18n::t('Prenotati')=>$b['reserved'],I18n::t('Buoni liberi')=>$b['available'],I18n::t('Partiti')=>$lot['shipped'],I18n::t('Residuo totale')=>$b['remaining']) as $label=>$value) { echo '<div><dt>' . esc_html($label) . '</dt><dd>' . esc_html($value) . '</dd></div>'; }
            echo '</dl>' . '<details>' . '<summary>' . esc_html(I18n::t('Movimenti e rettifiche · ')) . esc_html($id) . '</summary><div class="td-grid">';
            self::start('receive',$rev,$id); echo '<h4>' . esc_html(I18n::t('Registra un arrivo aggiuntivo')) . '</h4>'; self::field(I18n::t('Buoni arrivati'),'good',0,'number'); self::field(I18n::t('Danneggiati → HOLD'),'hold',0,'number'); self::field(I18n::t('Nota danni (se presenti)'),'reason','','text',false); self::end(I18n::t('Salva ricevimento'));
            self::start('move',$rev,$id); echo '<h4>' . esc_html(I18n::t('Sposta tutti i buoni del lotto')) . '</h4>' . '<p>' . esc_html(I18n::t('La nuova ubicazione vale per tutti i colli buoni di questo ID, non per una quantità parziale.')) . '</p>'; self::field(I18n::t('Nuova ubicazione buoni'),'location',$lot['location']); self::end(I18n::t('Salva ubicazione'));
            self::start('hold',$rev,$id); echo '<h4>' . esc_html(I18n::t('Blocca buoni liberi')) . '</h4>'; self::field(I18n::t('Colli da bloccare'),'qty',1,'number'); self::field(I18n::t('Motivo'),'reason'); self::end(I18n::t('Sposta in HOLD'));
            if (current_user_can('td_release_hold')) { self::start('release',$rev,$id); echo '<h4>' . esc_html(I18n::t('Autorizza sblocco HOLD')) . '</h4>'; self::field(I18n::t('Quantità'),'qty',1,'number'); self::field(I18n::t('Motivo autorizzazione'),'reason'); self::end(I18n::t('Sblocca in ubicazione buoni')); }
            self::start('correct',$rev,$id); echo '<h4>' . esc_html(I18n::t('Rettifica conta storicizzata')) . '</h4>' . '<p>' . esc_html(I18n::t('Nuovi totali, non incrementi. I partiti non si riscrivono.')) . '</p>'; self::field(I18n::t('Totale ricevuto corretto'),'received',$lot['received'],'number'); self::field(I18n::t('Totale HOLD corretto'),'hold',$lot['hold'],'number'); self::field(I18n::t('Motivo rettifica'),'reason'); self::end(I18n::t('Registra rettifica'));
            echo '</div></details></article>';
        }
        echo '</section>' . '<section id="td-arrival">' . '<h2>' . esc_html(I18n::t('1. Preavviso / nuovo ID')) . '</h2>' . '<p>' . esc_html(I18n::t('L’atteso non entra nella giacenza. Dopo la creazione apri “Movimenti e rettifiche” per ricevere i colli.')) . '</p>';
        self::start('create',$rev); self::field(I18n::t('ID univoco collo / lotto'),'id'); self::field(I18n::t('Riferimento cliente / TMS'),'reference'); self::field(I18n::t('Destinazione (stesso codice della partenza)'),'destination'); self::field(I18n::t('Quantità attesa'),'expected',1,'number'); self::field(I18n::t('Ubicazione iniziale buoni'),'location','RICEVIMENTO'); self::end(I18n::t('Crea ID senza inventariare'));
        echo '</section>' . '<section id="td-out">' . '<h2>' . esc_html(I18n::t('2. Partenze per destinazione')) . '</h2>';
        self::start('departure',$rev); self::field(I18n::t('ID partenza'),'id'); self::field(I18n::t('Destinazione'),'destination'); self::end(I18n::t('Apri partenza'));
        foreach ($data['departures'] as $id=>$d) {
            echo '<article class="td-card"><h3>' . esc_html($id) . ' → ' . esc_html($d['destination']) . ' <small>' . esc_html($d['status']==='open' ? I18n::t('APERTA') : I18n::t('CHIUSA')) . '</small></h3>';
            if ($d['status']==='open') {
                foreach ($data['lots'] as $lot_id => $lot) {
                    if ($lot['destination'] !== $d['destination']) { continue; }
                    $assigned = $d['assigned'][$lot_id] ?? 0;
                    $available = $ledger->balance($lot_id)['available'];
                    if (!$assigned && !$available) { continue; }
                    self::start('allocate', $rev, $id);
                    echo '<h4>' . esc_html($lot_id) . esc_html(I18n::t(' · già assegnati ')) . esc_html($assigned) . esc_html(I18n::t(' · buoni liberi ')) . esc_html($available) . '</h4>';
                    echo '<input type="hidden" name="lot" value="' . esc_attr($lot_id) . '">';
                    self::field(I18n::t('Nuovo totale assegnato (0 per disassegnare)'), 'qty', $assigned, 'number');
                    self::end(I18n::t('Aggiorna assegnazione di ') . $lot_id);
                }
                if ($d['assigned']) {
                    self::start('close',$rev,$id); echo '<h4>' . esc_html(I18n::t('3. Conferma carico e chiudi partenza')) . '</h4>' . '<p>' . esc_html(I18n::t('Conta fisicamente: inserisci il caricato effettivo. Il non caricato torna libero; 0 su tutte le righe chiude senza spedire. ')) . '<strong>' . esc_html(I18n::t('Chiusura definitiva: questa versione non permette annullamento o rettifica del caricato. Controlla ogni quantità prima di confermare.')) . '</strong>' . '</p>';
                    foreach ($d['assigned'] as $lot_id=>$qty) { self::field($lot_id . I18n::t(' · assegnati ') . $qty,'loads['.$lot_id.']','','number'); }
                    self::field(I18n::t('Nota carico / motivo residui'),'reason'); self::end(I18n::t('Confermo le quantità: chiudi definitivamente'));
                }
            } else {
                echo '<ul>'; foreach ($d['assigned'] as $lot_id=>$qty) { echo '<li>' . esc_html($lot_id) . esc_html(I18n::t(': assegnati ')) . esc_html($qty) . esc_html(I18n::t(', caricati ')) . esc_html($d['loaded'][$lot_id] ?? 0) . esc_html(I18n::t(', residui liberati ')) . esc_html($qty - ($d['loaded'][$lot_id] ?? 0)) . '</li>'; } echo '</ul>';
            }
            echo '</article>';
        }
        echo '</section>' . '<section id="td-history">' . '<h2>' . esc_html(I18n::t('Storico e dati locali')) . '</h2>' . '<p>' . esc_html(I18n::t('Revisione ')) . esc_html($rev) . esc_html(I18n::t('. Gli eventi precedenti non vengono cancellati dalle rettifiche. Export completo: colli, partenze, storico e ID operazioni.')) . '</p>';
        self::start('export',$rev); self::end(I18n::t('Scarica CSV completo locale'));
        if (current_user_can('manage_options')) {
            echo '<details' . ($preview_requested ? ' open' : '') . '>' . '<summary>' . esc_html(I18n::t('Importa CSV completo su registro vuoto')) . '</summary>' . '<p>' . esc_html(I18n::t('Solo CSV esportato da Transit Depot, massimo 2 MiB e 5000 eventi. Non importa fogli generici, non unisce e non sovrascrive registri. Tutte le righe e lo storico sono validati prima della conferma. ID operatori originali conservati: possono non corrispondere agli utenti di questo sito. File e anteprima restano locali; anteprima valida 15 minuti.')) . '</p>';
            self::start('import_preview', $rev);
            echo '<label>' . esc_html(I18n::t('CSV locale')) . '<input type="file" name="csv_file" accept=".csv,text/csv" required>' . '</label>';
            self::end(I18n::t('Valida tutto e mostra anteprima'));
            if ($preview_requested) {
                try {
                    Exchange::assertEmpty($ledger);
                    $preview = self::preview($preview_token);
                    // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain-text domain error; App::page() escapes at HTML sinks, post() redirects to the escaped notice.
                    if ($preview['revision'] !== $rev) { throw new \RuntimeException(I18n::t('Anteprima superata. Ricarica il CSV.')); }
                    $candidate = Exchange::parse($preview['csv']); $incoming = $candidate->data();
                    echo '<h3>' . esc_html(I18n::t('Anteprima validata — nessun dato ancora importato')) . '</h3>' . '<p>' . esc_html(count($incoming['lots'])) . esc_html(I18n::t(' lotti, ')) . esc_html(count($incoming['departures'])) . esc_html(I18n::t(' partenze, ')) . esc_html(count($incoming['events'])) . esc_html(I18n::t(' eventi.')) . '</p>' . '<ul>';
                    foreach ($incoming['lots'] as $id=>$lot) { echo '<li>' . esc_html($id . ' · ' . $lot['reference'] . ' → ' . $lot['destination'] . I18n::t(' · ricevuti ') . $lot['received'] . ', HOLD ' . $lot['hold'] . I18n::t(', partiti ') . $lot['shipped'] . I18n::t(', ubicazione ') . $lot['location']) . '</li>'; }
                    echo '</ul>' . '<p>' . esc_html(I18n::t('Il registro sarà importato in un solo salvataggio, con storico originale. Nessuna autenticità certificata del CSV. Puoi abbandonare questa pagina senza importare.')) . '</p>';
                    self::start('import_confirm', $rev);
                    echo '<input type="hidden" name="preview_token" value="' . esc_attr($preview_token) . '">' . '<label>' . '<input type="checkbox" name="confirm_import" value="yes" required>' . esc_html(I18n::t(' Confermo origine del CSV e importazione completa nel registro vuoto')) . '</label>';
                    self::end(I18n::t('Conferma importazione completa'));
                } catch (\Throwable $e) { echo '<p role="alert">' . esc_html($e->getMessage()) . '</p>'; }
            }
            echo '</details>';
        }
        echo '<div class="td-scroll">' . '<table>' . '<thead>' . '<tr>' . '<th>' . esc_html(I18n::t('Evento / UTC')) . '</th>' . '<th>' . esc_html(I18n::t('Operatore WP')) . '</th>' . '<th>' . esc_html(I18n::t('Azione')) . '</th>' . '<th>' . esc_html(I18n::t('Dettagli')) . '</th>' . '</tr>' . '</thead>' . '<tbody>';
        foreach (array_slice(array_reverse($data['events']),0,50) as $event) { echo '<tr><td>' . esc_html($event['seq'] . ' · ' . $event['at']) . '</td><td>' . esc_html($event['actor']) . '</td><td>' . esc_html(I18n::action($event['action']) . ' [' . $event['action'] . ']') . '</td><td><code>' . esc_html(wp_json_encode($event['input'], JSON_UNESCAPED_UNICODE)) . '</code></td></tr>'; }
        echo '</tbody>' . '</table>' . '</div>' . '<p>' . esc_html(I18n::t('Ultimi 50 eventi a schermo; tutti gli eventi nel CSV.')) . '</p>' . '</section>' . '<footer>' . '<h2>' . esc_html(I18n::t('Locale gratuito, senza scadenza')) . '</h2>' . '<p>' . esc_html(I18n::t('Nessun dato inviato, nessuna telemetria, nessun servizio esterno. Pro cloud ipotizzata a 99 €/mese per sede: ')) . '<strong>' . esc_html(I18n::t('NON disponibile')) . '</strong>' . esc_html(I18n::t('. Migrazione Pro, collaborazione cloud e collegamenti TMS non implementati. Non usare questo primo prototipo come unico registro di operazioni reali senza collaudo e backup.')) . '</p>' . '</footer>' . '</main>';
    }
}
