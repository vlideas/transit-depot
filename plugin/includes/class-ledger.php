<?php
/** Local domain model. No WordPress dependency. GPL-2.0-or-later. */
namespace TransitDepot;
require_once __DIR__ . "/class-i18n.php";

final class Ledger {
    private $data;

    public function __construct(array $data = array()) {
        $this->data = $data ?: array('schema' => 1, 'lots' => array(), 'departures' => array(), 'events' => array(), 'requests' => array());
        if (($this->data['schema'] ?? null) !== 1) {
            throw new \RuntimeException(I18n::t('Versione registro non supportata.'));
        }
    }

    public function data() { return $this->data; }

    private function text($value, $name) {
        if (!is_scalar($value)) { throw new \InvalidArgumentException($name . I18n::t(' non valido.')); }
        $value = trim((string) $value);
        if ($value === '' || strlen($value) > 160) { throw new \InvalidArgumentException($name . I18n::t(': richiesti 1–160 caratteri.')); }
        return $value;
    }

    private function id($value) {
        $value = strtoupper($this->text($value, 'ID'));
        if (!preg_match('/^[A-Z0-9][A-Z0-9._-]{0,63}$/D', $value)) {
            throw new \InvalidArgumentException(I18n::t('ID: usa massimo 64 lettere, numeri, punti, trattini.'));
        }
        return $value;
    }

    private function qty($value, $positive = false) {
        if (!is_scalar($value) || !preg_match('/^[0-9]{1,7}$/D', (string) $value)) {
            throw new \InvalidArgumentException(I18n::t('Quantità intera richiesta (0–9999999).'));
        }
        $value = (int) $value;
        if ($positive && $value === 0) { throw new \InvalidArgumentException(I18n::t('Quantità maggiore di zero richiesta.')); }
        return $value;
    }

    public function reserved($lot_id) {
        $n = 0;
        foreach ($this->data['departures'] as $departure) {
            if ($departure['status'] === 'open') { $n += $departure['assigned'][$lot_id] ?? 0; }
        }
        return $n;
    }

    public function balance($id) {
        $lot = $this->data['lots'][$id];
        $reserved = $this->reserved($id);
        return array('remaining' => $lot['received'] - $lot['shipped'], 'reserved' => $reserved,
            'available' => $lot['received'] - $lot['shipped'] - $lot['hold'] - $reserved,
            'missing' => max(0, $lot['expected'] - $lot['received']), 'over' => max(0, $lot['received'] - $lot['expected']));
    }

    /** Transactional in memory too: any rejected command leaves state untouched. */
    public function execute($action, array $input, $actor, $request, $can_release = false) {
        $request = $this->text($request, I18n::t('Richiesta'));
        if (isset($this->data['requests'][$request])) {
            throw new \DomainException(I18n::t('Richiesta già registrata: ricarica il registro, non ripetere il movimento.'));
        }
        $before = $this->data;
        try {
            $this->apply($action, $input, $can_release);
            foreach ($this->data['lots'] as $id => $lot) {
                if ($this->balance($id)['available'] < 0 || $lot['hold'] < 0 || $lot['shipped'] < 0) {
                    throw new \DomainException(I18n::t('Saldo non valido. Nessun movimento salvato.'));
                }
            }
            $this->data['events'][] = array('seq' => count($this->data['events']) + 1, 'at' => gmdate('c'),
                'actor' => (int) $actor, 'action' => $action, 'input' => $input, 'request' => $request);
            $this->data['requests'][$request] = count($this->data['events']);
        } catch (\Throwable $e) {
            $this->data = $before;
            throw $e;
        }
    }

    private function apply($action, array $p, $can_release) {
        $id = $this->id($p['id'] ?? '');
        if ($action === 'create') {
            if (isset($this->data['lots'][$id])) { throw new \DomainException(I18n::t('ID collo/lotto già esistente.')); }
            $location = $this->text($p['location'] ?? '', I18n::t('Ubicazione buoni'));
            if (strtoupper($location) === 'HOLD') { throw new \DomainException(I18n::t('HOLD è riservata ai colli bloccati.')); }
            $this->data['lots'][$id] = array('id' => $id, 'reference' => $this->text($p['reference'] ?? '', I18n::t('Riferimento cliente')),
                'destination' => $this->text($p['destination'] ?? '', I18n::t('Destinazione')), 'expected' => $this->qty($p['expected'] ?? ''),
                'received' => 0, 'hold' => 0, 'shipped' => 0, 'location' => $location, 'hold_location' => 'HOLD');
            return;
        }
        if ($action === 'departure') {
            if (isset($this->data['departures'][$id])) { throw new \DomainException(I18n::t('ID partenza già esistente.')); }
            $this->data['departures'][$id] = array('id' => $id, 'destination' => $this->text($p['destination'] ?? '', I18n::t('Destinazione')),
                'status' => 'open', 'assigned' => array(), 'loaded' => array());
            return;
        }
        if (in_array($action, array('allocate', 'close'), true)) {
            if (!isset($this->data['departures'][$id]) || $this->data['departures'][$id]['status'] !== 'open') {
                throw new \DomainException(I18n::t('Partenza inesistente o già chiusa.'));
            }
            $d =& $this->data['departures'][$id];
            if ($action === 'allocate') {
                $lot_id = $this->id($p['lot'] ?? '');
                if (!isset($this->data['lots'][$lot_id])) { throw new \DomainException(I18n::t('Collo non trovato.')); }
                $lot = $this->data['lots'][$lot_id];
                if (strcasecmp($lot['destination'], $d['destination']) !== 0) { throw new \DomainException(I18n::t('Destinazione diversa: assegnazione bloccata.')); }
                $qty = $this->qty($p['qty'] ?? '');
                $old = $d['assigned'][$lot_id] ?? 0;
                if ($qty > $this->balance($lot_id)['available'] + $old) { throw new \DomainException(I18n::t('Quantità buona disponibile insufficiente (HOLD esclusi).')); }
                if ($qty === 0) { unset($d['assigned'][$lot_id]); } else { $d['assigned'][$lot_id] = $qty; }
            } else {
                $loads = $p['loads'] ?? array();
                if (!is_array($loads)) { throw new \InvalidArgumentException(I18n::t('Elenco carico non valido.')); }
                if (empty($d['assigned'])) { throw new \DomainException(I18n::t('Nessuna quantità assegnata.')); }
                foreach ($loads as $lot_id => $qty) {
                    if (!array_key_exists($lot_id, $d['assigned'])) { throw new \DomainException(I18n::t('Collo non assegnato alla partenza.')); }
                }
                $actual = array();
                foreach ($d['assigned'] as $lot_id => $assigned) {
                    $qty = $this->qty($loads[$lot_id] ?? '0');
                    if ($qty > $assigned) { throw new \DomainException(I18n::t('Caricato superiore all’assegnato.')); }
                    $actual[$lot_id] = $qty;
                }
                $this->text($p['reason'] ?? '', I18n::t('Nota conferma / residui'));
                foreach ($actual as $lot_id => $qty) { $this->data['lots'][$lot_id]['shipped'] += $qty; }
                $d['loaded'] = $actual;
                $d['status'] = 'closed';
                $d['closed_at'] = gmdate('c');
            }
            return;
        }
        if (!isset($this->data['lots'][$id])) { throw new \DomainException(I18n::t('Collo non trovato.')); }
        $lot =& $this->data['lots'][$id];
        if ($action === 'receive') {
            $good = $this->qty($p['good'] ?? '');
            $hold = $this->qty($p['hold'] ?? '');
            if ($good + $hold === 0) { throw new \DomainException(I18n::t('Nessun collo ricevuto.')); }
            if ($hold > 0) { $this->text($p['reason'] ?? '', I18n::t('Nota danni')); }
            if ($lot['received'] + $good + $hold > 9999999) { throw new \DomainException(I18n::t('Quantità totale troppo grande.')); }
            $lot['received'] += $good + $hold;
            $lot['hold'] += $hold;
        } elseif ($action === 'move') {
            $location = $this->text($p['location'] ?? '', I18n::t('Ubicazione'));
            if (strtoupper($location) === 'HOLD') { throw new \DomainException(I18n::t('Usa blocca HOLD per separare i danni.')); }
            $lot['location'] = $location;
        } elseif ($action === 'hold') {
            $qty = $this->qty($p['qty'] ?? '', true);
            $this->text($p['reason'] ?? '', I18n::t('Motivo HOLD'));
            if ($qty > $this->balance($id)['available']) { throw new \DomainException(I18n::t('Prima disassegna i colli prenotati; i partiti non sono bloccabili.')); }
            $lot['hold'] += $qty;
        } elseif ($action === 'release') {
            if (!$can_release) { throw new \DomainException(I18n::t('Sblocco HOLD consentito solo al supervisore.')); }
            $qty = $this->qty($p['qty'] ?? '', true);
            $this->text($p['reason'] ?? '', I18n::t('Autorizzazione sblocco'));
            if ($qty > $lot['hold']) { throw new \DomainException(I18n::t('Quantità superiore a HOLD.')); }
            $lot['hold'] -= $qty;
        } elseif ($action === 'correct') {
            $this->text($p['reason'] ?? '', I18n::t('Motivo rettifica'));
            $received = $this->qty($p['received'] ?? '');
            $hold = $this->qty($p['hold'] ?? '');
            if ($hold < $lot['hold'] && !$can_release) { throw new \DomainException(I18n::t('Ridurre HOLD richiede supervisore.')); }
            if ($received < $lot['shipped'] + $this->reserved($id) + $hold) { throw new \DomainException(I18n::t('Rettifica incompatibile con partiti, prenotati o HOLD.')); }
            $lot['received'] = $received;
            $lot['hold'] = $hold;
        } else { throw new \InvalidArgumentException(I18n::t('Azione sconosciuta.')); }
    }
}
