<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Report_requests {
    const KEY = 'protected_report_requests';
    const TTL = 3600;
    const LIMIT = 20;

    public function register($session, array $request, array $identity, $now = NULL) {
        $now = $now ?? time();
        $saved = $session->userdata(self::KEY);
        $records = array();
        foreach (is_array($saved) ? $saved : array() as $key => $record) {
            if (is_array($record) && ($record['owner'] ?? NULL) === $identity['id']
                && ($record['role'] ?? NULL) === $identity['role']
                && is_int($record['expires'] ?? NULL) && $record['expires'] > $now) {
                $records[$key] = $record;
            }
        }
        while (count($records) >= self::LIMIT) { array_shift($records); }
        $token = bin2hex(random_bytes(32));
        $records[$token] = array('owner' => $identity['id'], 'role' => $identity['role'],
                                'expires' => $now + self::TTL, 'request' => $request);
        $session->set_userdata(self::KEY, $records);
        return $token;
    }

    public function resolve($session, $token, array $identity, $now = NULL) {
        if (!is_string($token) || !preg_match('/\A[a-f0-9]{64}\z/', $token)) { return NULL; }
        $records = $session->userdata(self::KEY);
        $record = is_array($records) ? ($records[$token] ?? NULL) : NULL;
        if (!is_array($record) || ($record['owner'] ?? NULL) !== $identity['id']
            || ($record['role'] ?? NULL) !== $identity['role']
            || !is_int($record['expires'] ?? NULL) || $record['expires'] <= ($now ?? time())
            || !is_array($record['request'] ?? NULL)) { return NULL; }
        return $record['request'];
    }
}
