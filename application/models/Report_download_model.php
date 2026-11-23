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

    public function authorized_all_sites($user_id, $role) {
        if (!is_int($user_id) || $user_id < 1 || !in_array($role, self::ROLES, TRUE)) { return FALSE; }
        return $this->guarded(function () use ($user_id, $role) {
            $users = $this->rows('SELECT id, user_type, user_access FROM user_tb WHERE id = ? LIMIT 2', array($user_id));
            return count($users) === 1 && $users[0]['user_type'] === $role
                && ($role === 'Admin' || $users[0]['user_access'] === 'All');
        });
    }

    public function authorized_site_id($user_id, $role, $site_id) {
        return $this->guarded(function () use ($user_id, $role, $site_id) {
            $sites = $this->rows('SELECT site_code FROM meter_site WHERE id = ? LIMIT 2', array($site_id));
            return count($sites) === 1 ? $this->authorized_site($user_id, $role, $sites[0]['site_code']) : NULL;
        });
    }

    public function authorized_meter($user_id, $role, $site_code, $meter_name) {
        if (!is_int($user_id) || $user_id < 1 || !is_string($site_code) || !is_string($meter_name)
            || !in_array($role, array_merge(self::ROLES, array('Client')), TRUE)) { return NULL; }
        return $this->guarded(function () use ($user_id, $role, $site_code, $meter_name) {
            if ($role === 'Client') {
                $users = $this->rows('SELECT id, user_type FROM user_tb WHERE id = ? LIMIT 2', array($user_id));
                if (count($users) !== 1 || $users[0]['user_type'] !== 'Client') { return NULL; }
                $sites = $this->rows(
                    'SELECT id, site_code, site_name, business_entity FROM meter_site WHERE site_code = ? LIMIT 2',
                    array($site_code));
                $site = count($sites) === 1 ? $sites[0] : NULL;
            } else {
                $site = $this->authorized_site($user_id, $role, $site_code);
            }
            if ($site === NULL) { return NULL; }
            $meters = $this->rows(
                'SELECT id FROM meter_details WHERE meter_site_id = ? AND meter_site_name = ? AND meter_name = ? LIMIT 2',
                array($site['id'], $site['site_code'], $meter_name));
            if (count($meters) !== 1) { return NULL; }
            if ($role === 'Client' && !$this->rows(
                'SELECT meter_id FROM user_client_meter_access WHERE user_id = ? AND meter_id = ? LIMIT 1',
                array($user_id, $meters[0]['id']))) { return NULL; }
            return $site;
        });
    }

    public function gateway_in_site($gateway_id, $site_id) {
        return $this->guarded(function () use ($gateway_id, $site_id) {
            return count($this->rows('SELECT id FROM meter_rtu WHERE id = ? AND rtu_site_id = ? LIMIT 2',
                                    array($gateway_id, $site_id))) === 1;
        });
    }

    private function guarded(callable $operation) {
        $debug = $this->db->db_debug;
        $this->db->db_debug = FALSE;
        try { return $operation(); } finally { $this->db->db_debug = $debug; }
    }

    private function rows($sql, $parameters) {
        $query = $this->db->query($sql, $parameters);
        if ($query === FALSE) {
            throw new RuntimeException('Report authorization storage unavailable.');
        }
        return $query->result_array();
    }
}
