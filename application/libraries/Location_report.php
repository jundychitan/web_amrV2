<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Location_report {
    const SESSION_KEY = 'location_report_downloads';
    const TOKEN_SECONDS = 3600;
    const MAX_REQUESTS = 20;
    const MAX_ROWS = 5000;
    const MAX_BYTES = 52428800;
    const MIME = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
    private $temporary_root;
    private $directory = NULL;
    private $path = NULL;
    private $handle = NULL;

    public function __construct($parameters = array()) {
        $this->temporary_root = $parameters['temporary_root'] ?? sys_get_temp_dir();
    }

    private function total(array $rows) {
        $total = array_sum(array_column($rows, 11));
        if (!is_finite((float) $total)) {
            throw new UnexpectedValueException('Invalid report total.');
        }
        return round($total, 2);
    }

    public function identity($session) {
        $id = $session->userdata('user_id');
        $role = $session->userdata('currently_logged_in_as');
        if ((!is_string($id) && !is_int($id))
            || !preg_match('/\A[1-9][0-9]{0,9}\z/', (string) $id)
            || (float) $id > 2147483647 || !is_string($role) || $role === '') {
            return NULL;
        }
        return array('id' => (int) $id, 'role' => $role);
    }

    private function text($value, $maximum = 255) {
        if (!is_string($value) || strlen($value) > $maximum
            || preg_match('//u', $value) !== 1 || preg_match('/[\x00-\x1F\x7F]/', $value)) {
            throw new InvalidArgumentException('Invalid report filter.');
        }
        return trim($value);
    }

    public function parse(array $query) {
        if (array_diff(array_keys($query), array(
            'meter_name', 'meter_role', 'date_log', 'sap_info', 'building_list'))) {
            throw new InvalidArgumentException('Unexpected report filter.');
        }
        $site = $this->text($query['meter_name'] ?? '');
        $dates = $this->text($query['date_log'] ?? '', 23);
        $role = $this->text($query['meter_role'] ?? 'Client Meter', 20);
        $sap = $this->text($query['sap_info'] ?? 'No', 3);
        $building = $this->text($query['building_list'] ?? 'All');
        if ($site === '' || !preg_match('/\A(\d{4}-\d{2}-\d{2}) - (\d{4}-\d{2}-\d{2})\z/', $dates, $match)
            || !in_array($role, array('Client Meter', 'CUSA', 'Check Meter', 'Spare Meter'), TRUE)
            || !in_array($sap, array('Yes', 'No'), TRUE)) {
            throw new InvalidArgumentException('Provide a site, valid dates and report filters.');
        }
        $from = DateTimeImmutable::createFromFormat('!Y-m-d', $match[1]);
        $to = DateTimeImmutable::createFromFormat('!Y-m-d', $match[2]);
        if (!$from || !$to || $from->format('Y-m-d') !== $match[1] || $to->format('Y-m-d') !== $match[2]
            || (int) $from->format('Y') < 1 || $from > $to || $from->diff($to)->days > 366) {
            throw new InvalidArgumentException('Choose a valid date range of at most 366 days.');
        }
        return array('site' => $site, 'from' => $match[1], 'to' => $match[2],
                     'meter_role' => $role, 'sap_info' => $sap, 'building' => $building === '' ? 'All' : $building);
    }

    private function normalized_request($request) {
        if (!is_array($request) || count($request) !== 6) {
            throw new InvalidArgumentException('Invalid stored report request.');
        }
        foreach (array('site', 'from', 'to', 'meter_role', 'sap_info', 'building') as $key) {
            if (!isset($request[$key]) || !is_string($request[$key])) {
                throw new InvalidArgumentException('Invalid stored report request.');
            }
        }
        $normalized = $this->parse(array(
            'meter_name' => $request['site'], 'date_log' => $request['from'].' - '.$request['to'],
            'meter_role' => $request['meter_role'], 'sap_info' => $request['sap_info'],
            'building_list' => $request['building']));
        if ($normalized !== $request) {
            throw new InvalidArgumentException('Invalid stored report request.');
        }
        return $normalized;
    }

    public function register($session, $request, array $identity, $now = NULL) {
        $request = $this->normalized_request($request);
        $now = $now ?? time();
        $stored = $session->userdata(self::SESSION_KEY);
        $records = array();
        foreach (is_array($stored) ? $stored : array() as $key => $record) {
            if (is_array($record) && is_int($record['expires'] ?? NULL) && $record['expires'] > $now) {
                $records[$key] = $record;
            }
        }
        while (count($records) >= self::MAX_REQUESTS) {
            array_shift($records);
        }
        $token = bin2hex(random_bytes(32));
        $records[$token] = array('owner' => $identity['id'], 'role' => $identity['role'],
                                'expires' => $now + self::TOKEN_SECONDS, 'request' => $request);
        $session->set_userdata(self::SESSION_KEY, $records);
        return $token;
    }

    public function resolve($session, $token, array $identity, $now = NULL) {
        if (!is_string($token) || !preg_match('/\A[a-f0-9]{64}\z/', $token)) {
            return NULL;
        }
        $records = $session->userdata(self::SESSION_KEY);
        $record = is_array($records) ? ($records[$token] ?? NULL) : NULL;
        if (!is_array($record) || ($record['owner'] ?? NULL) !== $identity['id']
            || ($record['role'] ?? NULL) !== $identity['role']
            || !is_int($record['expires'] ?? NULL) || $record['expires'] <= ($now ?? time())) {
            return NULL;
        }
        try {
            return $this->normalized_request($record['request'] ?? NULL);
        } catch (InvalidArgumentException $error) {
            return NULL;
        }
    }

    private function number($value) {
        if ($value === NULL || $value === '') {
            return 0.0;
        }
        if (!is_numeric($value) || !is_finite((float) $value)) {
            throw new UnexpectedValueException('Invalid numeric report data.');
        }
        return (float) $value;
    }

    public function rows(array $records) {
        if (count($records) > self::MAX_ROWS) {
            throw new LengthException('Choose a building filter; the report exceeds 5000 meters.');
        }
        $rows = array();
        foreach ($records as $record) {
            $min = $this->number($record['min_wh_total'] ?? NULL);
            $max = $this->number($record['max_wh_total'] ?? NULL);
            $multiplier = $this->number($record['meter_multiplier'] ?? NULL);
            $start = $record['date_start'] ?? '';
            if ($min == 0) {
                $min = $max;
                $start = $record['date_end'] ?? '';
            }
            // Preserve the legacy two-decimal report rules without subtracting
            // number_format() strings, which may contain thousands separators.
            $min = round($min, 2);
            $max = round($max, 2);
            $consumption = $max == 0 ? 0.0 : round(($max - $min) * $multiplier, 2);
            if (!is_finite($consumption)) {
                throw new UnexpectedValueException('Invalid report calculation.');
            }
            $rows[] = array(
                $record['measuring_point'] ?? '', $record['customer_name'] ?? '',
                $record['meter_name'] ?? '', $record['rtu_sn_number'] ?? '',
                $record['building'] ?? '', $record['physical_location'] ?? '',
                $start, $min, $record['date_end'] ?? '', $max, $multiplier, $consumption);
        }
        return $rows;
    }

    private function escape($value) {
        return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public function preview(array $site, array $rows, array $request, $url) {
        $total = $this->total($rows);
        $html = '<div class="col-md-12"><div align="right"><a href="'.$this->escape($url).
            '" class="btn btn-primary">DOWNLOAD</a></div>';
        foreach (array('Business Entity' => $site['business_entity'], 'Site Code' => $site['site_code'],
                       'Site Name' => $site['site_name'], 'Date Start' => $request['from'],
                       'Date End' => $request['to'], 'Total KWh' => number_format($total, 2)) as $label => $value) {
            $html .= '<div><b>'.$label.':</b> '.$this->escape($value).'</div>';
        }
        $html .= '<div class="table-data-span"><table class="table table-striped"><thead><tr class="report">';
        foreach (array('#', 'Measuring Point', 'Customer', 'Meter ID', 'Gateway', 'Building',
                       'Physical Location', 'Date Start', 'Start', 'Date End', 'End', 'Multiplier', 'KWh') as $label) {
            $html .= '<th>'.$label.'</th>';
        }
        $html .= '</tr></thead><tbody>';
        foreach ($rows as $index => $row) {
            $html .= '<tr><td>'.($index + 1).'</td>';
            foreach ($row as $column => $value) {
                $html .= '<td>'.$this->escape(in_array($column, array(7, 9, 11), TRUE)
                    ? number_format($value, 2) : $value).'</td>';
            }
            $html .= '</tr>';
        }
        return $html.'<tr><td colspan="12"><b>Total KWh:</b></td><td>'.
            $this->escape(number_format($total, 2)).'</td></tr></tbody></table></div></div>';
    }

    public function open_download(array $site, array $rows, array $request) {
        $this->close();
        if (!$rows || count($rows) > self::MAX_ROWS) {
            throw new LengthException('Report row limit exceeded.');
        }
        $total = $this->total($rows);
        $temporary_root = realpath($this->temporary_root);
        $web_root = realpath(defined('FCPATH') ? FCPATH : APPPATH.'../');
        if ($temporary_root === FALSE || $web_root === FALSE
            || strncasecmp($temporary_root.DIRECTORY_SEPARATOR, $web_root.DIRECTORY_SEPARATOR,
                           strlen($web_root.DIRECTORY_SEPARATOR)) === 0) {
            throw new RuntimeException('A private temporary directory outside the web root is required.');
        }
        $directory = $temporary_root.DIRECTORY_SEPARATOR.'amr-location-'.bin2hex(random_bytes(16));
        if (!mkdir($directory, 0700)) {
            throw new RuntimeException('Unable to create temporary export.');
        }
        $this->directory = $directory;
        $this->path = $directory.DIRECTORY_SEPARATOR.'report.xlsx';
        register_shutdown_function(array($this, 'close'));
        $book = NULL;
        $mask = umask(0077);
        try {
            require_once APPPATH.'third_party/PHPExcel/PHPExcel.php';
            $book = new PHPExcel();
            $sheet = $book->getActiveSheet();
            $sheet->setTitle('Meter Logs');
            $book->getProperties()->setCreator('Meter Location Report')->setTitle('Meter Location Report');
            $text = array('A1' => 'Report', 'A2' => 'Business Entity', 'B2' => $site['business_entity'],
                          'A3' => 'Site Code', 'B3' => $site['site_code'], 'A4' => 'Site Description',
                          'B4' => $site['site_name'], 'A5' => 'Total KWH', 'D2' => 'Date Start',
                          'E2' => $request['from'], 'D3' => 'Date End', 'E3' => $request['to']);
            foreach ($text as $cell => $value) {
                $sheet->setCellValueExplicit($cell, (string) $value, PHPExcel_Cell_DataType::TYPE_STRING);
            }
            $sheet->mergeCells('A1:G1');
            $headers = array('#', 'Measuring Point', 'Customer Name', 'Meter ID', 'Gateway', 'Building',
                             'Physical Location', 'Date Start', 'Start', 'Date End', 'End', 'Multiplier', 'KWH');
            foreach ($headers as $index => $label) {
                $column = PHPExcel_Cell::stringFromColumnIndex($index);
                $sheet->setCellValueExplicit($column.'9', $label, PHPExcel_Cell_DataType::TYPE_STRING);
                // Fixed widths avoid legacy PHPExcel autosizing of empty cells.
                $sheet->getColumnDimension($column)->setWidth($index === 0 ? 6 : 22);
            }
            foreach ($rows as $index => $row) {
                $sheet->setCellValueExplicit('A'.($index + 10), $index + 1, PHPExcel_Cell_DataType::TYPE_NUMERIC);
                foreach ($row as $column => $value) {
                    $numeric = in_array($column, array(7, 9, 10, 11), TRUE);
                    $sheet->setCellValueExplicit(
                        PHPExcel_Cell::stringFromColumnIndex($column + 1).($index + 10),
                        $numeric ? $value : (string) ($value ?? ''),
                        $numeric ? PHPExcel_Cell_DataType::TYPE_NUMERIC : PHPExcel_Cell_DataType::TYPE_STRING);
                }
            }
            $sheet->setCellValueExplicit('B5', $total, PHPExcel_Cell_DataType::TYPE_NUMERIC);
            $sheet->getStyle('B5')->getNumberFormat()->setFormatCode('0.00');
            $sheet->getStyle('A1:M1')->getFont()->setBold(TRUE);
            $sheet->getStyle('A9:M9')->getFont()->setBold(TRUE);
            $sheet->getStyle('L10:L'.(count($rows) + 9))->getNumberFormat()->setFormatCode('0.###############');
            foreach (array('I', 'K', 'M') as $column) {
                $sheet->getStyle($column.'10:'.$column.(count($rows) + 9))->getNumberFormat()->setFormatCode('0.00');
            }
            PHPExcel_IOFactory::createWriter($book, 'Excel2007')->save($this->path);
            if (!chmod($this->path, 0600) || is_link($this->path)) {
                throw new RuntimeException('Unable to secure temporary export.');
            }
            $this->handle = fopen($this->path, 'rb');
            if ($this->handle === FALSE) {
                throw new RuntimeException('Unable to read temporary export.');
            }
            $metadata = fstat($this->handle);
            if (($metadata['mode'] & 0170000) !== 0100000
                || $metadata['size'] < 1 || $metadata['size'] > self::MAX_BYTES) {
                throw new LengthException('Generated report exceeds download limits.');
            }
            return array('stream' => $this->handle, 'size' => $metadata['size']);
        } catch (Throwable $error) {
            $this->close();
            throw $error;
        } finally {
            umask($mask);
            if ($book !== NULL) {
                $book->disconnectWorksheets();
            }
        }
    }

    public function close() {
        if (is_resource($this->handle)) {
            fclose($this->handle);
        }
        $this->handle = NULL;
        if ($this->path !== NULL && file_exists($this->path)) {
            unlink($this->path);
        }
        $this->path = NULL;
        if ($this->directory !== NULL && is_dir($this->directory)) {
            rmdir($this->directory);
        }
        $this->directory = NULL;
    }

    public function __destruct() {
        $this->close();
    }
}
