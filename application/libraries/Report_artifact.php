<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Report_artifact {
    const MAX_BYTES = 52428800;
    private $root;
    private $directory = NULL;
    private $path = NULL;
    private $stream = NULL;

    public function __construct($root = NULL) { $this->root = $root ?? sys_get_temp_dir(); }

    public function write($extension, callable $writer) {
        if (!in_array($extension, array('xlsx', 'csv', 'txt'), TRUE)) {
            throw new InvalidArgumentException('Unsupported report format.');
        }
        $this->close();
        $root = realpath($this->root);
        $web = realpath(defined('FCPATH') ? FCPATH : APPPATH.'../');
        if ($root === FALSE || $web === FALSE
            || strncasecmp($root.DIRECTORY_SEPARATOR, $web.DIRECTORY_SEPARATOR, strlen($web.DIRECTORY_SEPARATOR)) === 0) {
            throw new RuntimeException('Private temporary storage required.');
        }
        $directory = $root.DIRECTORY_SEPARATOR.'amr-export-'.bin2hex(random_bytes(16));
        if (!mkdir($directory, 0700)) { throw new RuntimeException('Temporary export unavailable.'); }
        $this->directory = $directory;
        $this->path = $directory.DIRECTORY_SEPARATOR.'report.'.$extension;
        register_shutdown_function(array($this, 'close'));
        $mask = umask(0077);
        try {
            $writer($this->path);
            if (is_link($this->path) || !chmod($this->path, 0600)) {
                throw new RuntimeException('Unable to secure export.');
            }
            $this->stream = fopen($this->path, 'rb');
            if ($this->stream === FALSE) { throw new RuntimeException('Unable to open export.'); }
            $info = fstat($this->stream);
            if (($info['mode'] & 0170000) !== 0100000 || $info['size'] < 1 || $info['size'] > self::MAX_BYTES) {
                throw new LengthException('Report exceeds download limits.');
            }
            return array('stream' => $this->stream, 'size' => $info['size']);
        } catch (Throwable $error) {
            $this->close();
            throw $error;
        } finally { umask($mask); }
    }

    public function close() {
        if (is_resource($this->stream)) { fclose($this->stream); }
        $this->stream = NULL;
        if ($this->path !== NULL && file_exists($this->path)) { unlink($this->path); }
        $this->path = NULL;
        if ($this->directory !== NULL && is_dir($this->directory)) { rmdir($this->directory); }
        $this->directory = NULL;
    }
    public function __destruct() { $this->close(); }
}
