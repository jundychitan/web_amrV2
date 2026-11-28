<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Meter_ingest_model extends CI_Model {
    public function store(array $reading) {
        $data = $reading['data'];
        $this->db->trans_begin();
        $ok = TRUE;
        if ($reading['historical']) {
            $ok = $this->db->insert('meter_data', $data);
            if ($ok && $data['mac_addr'] !== '') {
                $ok = $this->db->where('rtu_site_name', $data['location'])
                    ->where('mac_addr', $data['mac_addr'])
                    ->update('meter_rtu', array('last_log_update' => $data['datetime'], 'soft_rev' => $data['soft_rev']));
            }
            if ($ok) {
                $ok = $this->db->where('meter_site_name', $data['location'])->where('meter_name', $data['meter_id'])
                    ->update('meter_details', array('last_log_update' => $data['datetime']));
            }
        }
        // Every reading (historical or live) refreshes live_meter_data.
        if ($ok) {
            $ok = $this->upsert_live($data);
        }
        if ($ok) {
            $ok = $this->db->where('site_code', $data['location'])
                ->update('meter_site', array('last_log_update' => $data['datetime']));
        }
        if (!$ok || $this->db->trans_status() === FALSE) {
            $this->db->trans_rollback();
            return FALSE;
        }
        return $this->db->trans_commit();
    }

    /**
     * One row per meter serial (UNIQUE KEY uq_live_meter_data_meter_id, see
     * database/live_meter_data_unique_meter_id.sql). An existing row is only
     * overwritten by a reading of the same age or newer, so back-filled
     * historical uploads never replace a fresher live value.
     */
    private function upsert_live(array $data) {
        // datetime must be assigned last: the other assignments compare against the stored value.
        $datetime = $data['datetime'];
        unset($data['datetime']);
        $data['datetime'] = $datetime;

        $columns = array();
        $updates = array();
        foreach (array_keys($data) as $column) {
            $quoted = $this->db->protect_identifiers($column);
            $columns[] = $quoted;
            $updates[] = $quoted.' = IF(VALUES(`datetime`) >= `datetime`, VALUES('.$quoted.'), '.$quoted.')';
        }
        $sql = 'INSERT INTO '.$this->db->protect_identifiers('live_meter_data', TRUE)
            .' ('.implode(', ', $columns).') VALUES ('.implode(', ', array_fill(0, count($columns), '?')).')'
            .' ON DUPLICATE KEY UPDATE '.implode(', ', $updates);
        return $this->db->query($sql, array_values($data)) !== FALSE;
    }
}
