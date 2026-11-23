<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Report_download_model extends CI_Model {
    const ROLES = array('Admin', 'BA', 'OM', 'RE', 'Supervisor', 'Manager', 'Officer');

    // Match Location page access: selected-site grants use the local user ID.
    // Return NULL for denied/ambiguous access; throw on storage failure.
    public function authorized_site($user_id, $role, $site_code) {
        if (!is_int($user_id) || $user_id < 1 || $user_id > 2147483647
            || !is_string($site_code) || $site_code === '' || strlen($site_code) > 255
            || !in_array($role, self::ROLES, TRUE)) {
            return NULL;
        }
        $debug = $this->db->db_debug;
        $this->db->db_debug = FALSE;
        try {
            $users = $this->rows(
                'SELECT id, user_type, user_access FROM user_tb WHERE id = ? LIMIT 2',
                array($user_id));
            if (count($users) !== 1 || $users[0]['user_type'] !== $role) {
                return NULL;
            }
            $sites = $this->rows(
                'SELECT id, site_code, site_name, business_entity FROM meter_site WHERE site_code = ? LIMIT 2',
                array($site_code));
            if (count($sites) !== 1) {
                return NULL;
            }
            $site = $sites[0];
            if ($role !== 'Admin' && $users[0]['user_access'] !== 'All') {
                $access = $this->rows(
                    'SELECT meter_site_id FROM meter_site_user WHERE user_id = ? AND meter_site_id = ? LIMIT 1',
                    array((string) $user_id, $site['id']));
                if (!$access) {
                    return NULL;
                }
            }
            return $site;
        } finally {
            $this->db->db_debug = $debug;
        }
    }

    private function rows($sql, $parameters) {
        $query = $this->db->query($sql, $parameters);
        if ($query === FALSE) {
            throw new RuntimeException('Report authorization storage unavailable.');
        }
        return $query->result_array();
    }
}
