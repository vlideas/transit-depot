<?php
namespace TransitDepot;
/** One authoritative ledger per WordPress site. CAS prevents lost updates. */
final class Store {
    private $db;
    private $table;
    public function __construct($db) { $this->db = $db; $this->table = $db->prefix . 'transit_depot'; }
    public function install() {
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $this->db->get_charset_collate();
        dbDelta("CREATE TABLE {$this->table} (
            id bigint(20) unsigned NOT NULL,
            revision bigint(20) unsigned NOT NULL DEFAULT 0,
            payload longtext NOT NULL,
            PRIMARY KEY  (id)
        ) $charset;");
        $this->db->query($this->db->prepare("INSERT IGNORE INTO {$this->table} (id, revision, payload) VALUES (1, 0, %s)", wp_json_encode((new Ledger())->data())));
    }
    public function load() {
        $row = $this->db->get_row("SELECT revision,payload FROM {$this->table} WHERE id=1", ARRAY_A);
        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain-text domain error; App::page() escapes at HTML sinks, post() redirects to the escaped notice.
        if (!$row) { throw new \RuntimeException(I18n::t('Registro non disponibile: riattivare il plugin o controllare il database.')); }
        $data = json_decode($row['payload'], true);
        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain-text domain error; App::page() escapes at HTML sinks, post() redirects to the escaped notice.
        if (!is_array($data)) { throw new \RuntimeException(I18n::t('Registro non leggibile. Nessuna sovrascrittura eseguita.')); }
        return array('revision' => (int) $row['revision'], 'ledger' => new Ledger($data));
    }
    public function save(Ledger $ledger, $revision) {
        $result = $this->db->query($this->db->prepare("UPDATE {$this->table} SET payload=%s, revision=revision+1 WHERE id=1 AND revision=%d", wp_json_encode($ledger->data()), $revision));
        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain-text domain error; App::page() escapes at HTML sinks, post() redirects to the escaped notice.
        if ($result !== 1) { throw new \RuntimeException(I18n::t('Registro cambiato o salvataggio fallito. Ricarica e verifica prima di riprovare.')); }
    }
}
