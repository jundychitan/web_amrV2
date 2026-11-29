<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Throttles log lines for discarded gateway readings.
 *
 * Gateways resend a reading until they receive "OK", so a corrupt record used
 * to be retried (and logged) thousands of times per minute. The receiver now
 * acknowledges and discards such records; this class keeps the log readable by
 * allowing one line per key (gateway + reason) per window and counting the rest.
 */
class Meter_discard_log {
    const WINDOW = 600;          // seconds between log lines for the same key
    const FORGET = 86400;        // drop idle keys after a day
    const MAX_KEYS = 500;

    private $path;

    public function __construct($params = array()) {
        $this->path = is_array($params) && isset($params['path'])
            ? $params['path'] : APPPATH.'cache/meter_ingest_discards.json';
    }

    /**
     * Record one discard. Returns the number of discards suppressed since the
     * key was last logged when a line should be written now, or NULL when this
     * discard should be counted silently.
     */
    public function record($key, $now = NULL) {
        $now = $now === NULL ? time() : (int) $now;
        $key = substr(hash('sha256', (string) $key), 0, 32);
        $handle = @fopen($this->path, 'c+');
        if ($handle === FALSE) return 0;     // fail open: log rather than lose visibility
        try {
            if (!flock($handle, LOCK_EX)) return 0;
            $raw = stream_get_contents($handle);
            $state = json_decode($raw === FALSE ? '' : $raw, TRUE);
            if (!is_array($state)) $state = array();
            foreach ($state as $name => $item) {
                if (!is_array($item) || !isset($item['last'], $item['seen'], $item['suppressed'])
                    || $now - (int) $item['seen'] > self::FORGET) unset($state[$name]);
            }

            $result = NULL;
            $entry = isset($state[$key]) ? $state[$key] : NULL;
            if ($entry === NULL || $now - (int) $entry['last'] >= self::WINDOW) {
                $result = $entry === NULL ? 0 : (int) $entry['suppressed'];
                $state[$key] = array('last' => $now, 'suppressed' => 0, 'seen' => $now);
            } else {
                $state[$key]['suppressed'] = (int) $entry['suppressed'] + 1;
                $state[$key]['seen'] = $now;
            }

            if (count($state) > self::MAX_KEYS) {
                uasort($state, function ($a, $b) { return $b['seen'] - $a['seen']; });
                $state = array_slice($state, 0, self::MAX_KEYS, TRUE);
            }

            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, json_encode($state));
            fflush($handle);
            flock($handle, LOCK_UN);
            return $result;
        } finally {
            fclose($handle);
        }
    }

    /** Printable, bounded rendering of an untrusted gateway value for the log. */
    public static function printable($value) {
        if (!is_scalar($value)) return '<invalid>';
        $value = substr((string) $value, 0, 40);
        return preg_replace_callback('/[^\x20-\x7e]/', function ($m) {
            return sprintf('\\x%02x', ord($m[0]));
        }, $value);
    }
}
