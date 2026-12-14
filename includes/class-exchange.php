<?php
namespace TransitDepot;
/** Complete, bounded snapshot exchange. Never merges two ledgers. */
final class Exchange {
    const MAX_BYTES = 2097152;
    // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain-text domain error; App::page() escapes at HTML sinks, post() redirects to the escaped notice.
    private static function fail() { throw new \InvalidArgumentException(I18n::t('CSV non valido o incoerente con lo storico. Nessun dato importato.')); }
    private static function cell($value) {
        $value = (string) $value;
        return preg_match('/^[\s]*[=+@-]/', $value) ? "'" . $value : $value;
    }
    private static function date($value) {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\+00:00$/D', $value) && strtotime($value) !== false && gmdate('c', strtotime($value)) === $value;
    }
    public static function parse($csv) {
        if (!is_string($csv) || $csv === '' || strlen($csv) > self::MAX_BYTES || strpos($csv, "\0") !== false || !preg_match('//u', $csv)) { self::fail(); }
        // php://temp is a bounded in-memory CSV stream, not a site filesystem path.
        $f = fopen('php://temp', 'r+'); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Temporary CSV stream.
        fwrite($f, $csv); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Temporary CSV stream.
        rewind($f);
        try {
            if (fgetcsv($f, 0, ',', '"', '') !== array('type','id','reference','destination','expected','received','hold','shipped','location','data_json')) { self::fail(); }
            $data = array('schema'=>1,'lots'=>array(),'departures'=>array(),'events'=>array(),'requests'=>array());
            $meta = null; $seen = array(); $rows = 0;
            while (($row = fgetcsv($f, 0, ',', '"', '')) !== false) {
                if (++$rows > 15001 || count($row) !== 10 || !is_string($row[9])) { self::fail(); }
                $obj = json_decode($row[9], true, 32, JSON_THROW_ON_ERROR);
                if (!is_array($obj)) { self::fail(); }
                $type = $row[0]; $id = $row[1];
                // Formula protection is ambiguous for literal apostrophes. Resolve request
                // identity from its event sequence, never by stripping a prefix blindly.
                $identity = $type === 'request' ? ($obj['seq'] ?? '') : $id;
                if (!is_scalar($identity) || isset($seen[$type . ':' . $identity])) { self::fail(); }
                $seen[$type . ':' . $identity] = true;
                $expected = array($type, $row[1], '', '', '', '', '', '', '', $row[9]);
                if ($type === 'meta') {
                    if ($meta !== null || $id !== '1' || ($obj['schema'] ?? null) !== 1 || !isset($obj['revision']) || !is_int($obj['revision']) || $obj['revision'] < 0 || !self::date($obj['exported_at'] ?? null)) { self::fail(); }
                    $meta = $obj;
                } elseif ($type === 'lot') {
                    if (($obj['id'] ?? null) !== $id) { self::fail(); }
                    foreach (array(2=>'reference',3=>'destination',4=>'expected',5=>'received',6=>'hold',7=>'shipped',8=>'location') as $col=>$key) {
                        if (!isset($obj[$key]) || !is_scalar($obj[$key])) { self::fail(); } $expected[$col] = self::cell($obj[$key]);
                    }
                    $data['lots'][$id] = $obj;
                } elseif ($type === 'departure') {
                    if (($obj['id'] ?? null) !== $id || !is_string($obj['destination'] ?? null)) { self::fail(); }
                    $expected[3] = self::cell($obj['destination']); $data['departures'][$id] = $obj;
                } elseif ($type === 'event') {
                    if (!is_int($obj['seq'] ?? null) || (string)$obj['seq'] !== $id || $obj['seq'] !== count($data['events']) + 1 || !self::date($obj['at'] ?? null) || !is_int($obj['actor'] ?? null) || $obj['actor'] < 0 || !is_string($obj['action'] ?? null) || !is_array($obj['input'] ?? null) || !is_string($obj['request'] ?? null)) { self::fail(); }
                    if (count($data['events']) >= 5000) { self::fail(); }
                    $data['events'][] = $obj;
                } elseif ($type === 'request') {
                    if (array_keys($obj) !== array('seq') || !is_int($obj['seq']) || $obj['seq'] < 1) { self::fail(); }
                    $request = $data['events'][$obj['seq'] - 1]['request'] ?? null;
                    if (!is_string($request)) { self::fail(); }
                    $expected[1] = self::cell($request);
                    $data['requests'][$request] = $obj['seq'];
                } else { self::fail(); }
                if ($row !== $expected) { self::fail(); }
            }
            if ($meta === null) { self::fail(); }
            // Replaying every event validates domain rules and proves every balance and request.
            // This is consistency validation, not authentication of the exporting operator.
            $replay = new Ledger();
            foreach ($data['events'] as $event) {
                if (array_keys($event) !== array('seq','at','actor','action','input','request')) { self::fail(); }
                $replay->execute($event['action'], $event['input'], $event['actor'], $event['request'], true);
            }
            $verified = $replay->data();
            foreach ($verified['departures'] as $id=>&$departure) {
                if ($departure['status'] === 'closed') {
                    $at = $data['departures'][$id]['closed_at'] ?? null;
                    if (!self::date($at)) { self::fail(); }
                    // close_at is generated before the event; at most a one-second boundary.
                    $closed_event = null;
                    foreach ($data['events'] as $event) { if ($event['action'] === 'close' && strtoupper(trim($event['input']['id'] ?? '')) === (string) $id) { $closed_event = $event['at']; } }
                    if ($closed_event === null || abs(strtotime($at) - strtotime($closed_event)) > 1) { self::fail(); }
                    $departure['closed_at'] = $at;
                }
            }
            unset($departure);
            foreach ($verified['events'] as $i=>&$event) { $event['at'] = $data['events'][$i]['at']; } unset($event);
            if ($verified !== $data) { self::fail(); }
            // Return replay-derived typed quantities rather than trusting supplied JSON types.
            return new Ledger($verified);
        } finally {
            fclose($f); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close temporary CSV stream.
        }
    }
    public static function csv(Ledger $ledger, $revision) {
        $stream = fopen('php://temp', 'r+'); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Export to temporary CSV stream, not site files.
        $write = function($row) use ($stream) {
            $safe = array_map(function($v) {
                $v = (string) $v;
                return preg_match('/^[\s]*[=+@-]/', $v) ? "'" . $v : $v;
            }, $row);
            fputcsv($stream, $safe, ',', '"', '');
        };
        $write(array('type','id','reference','destination','expected','received','hold','shipped','location','data_json'));
        $data = $ledger->data();
        $write(array('meta','1','','','','','','','', json_encode(array('schema' => $data['schema'], 'revision' => $revision, 'exported_at' => gmdate('c')))));
        foreach ($data['lots'] as $id => $lot) {
            $write(array('lot',$id,$lot['reference'],$lot['destination'],$lot['expected'],$lot['received'],$lot['hold'],$lot['shipped'],$lot['location'],json_encode($lot)));
        }
        foreach ($data['departures'] as $id => $d) { $write(array('departure',$id,'',$d['destination'],'','','','','',json_encode($d))); }
        foreach ($data['events'] as $e) { $write(array('event',$e['seq'],'','','','','','','',json_encode($e))); }
        foreach ($data['requests'] as $id => $seq) { $write(array('request',$id,'','','','','','','',json_encode(array('seq' => $seq)))); }
        rewind($stream); $csv = stream_get_contents($stream);
        fclose($stream); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close temporary CSV stream.
        return $csv;
    }
    public static function assertEmpty(Ledger $ledger) {
        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain-text domain error; App::page() escapes at HTML sinks, post() redirects to the escaped notice.
        if ($ledger->data() !== (new Ledger())->data()) { throw new \DomainException(I18n::t('Import consentito solo su registro completamente vuoto. Nessuna unione o sovrascrittura: evita duplicati.')); }
    }
}
