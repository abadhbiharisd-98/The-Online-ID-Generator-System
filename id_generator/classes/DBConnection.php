<?php
if (!defined('DB_SERVER')) {
    require_once(__DIR__ . "/../initialize.php");
}

class DBConnection {

    private $host;
    private $port;
    private $username;
    private $password;
    private $database;
    private $ssl;
    private $sslCa;

    public $conn;
    public $activeDatabase = '';
    public $connect_error_msg = '';
    public $serverConnectedOnly = false;

    public function __construct() {
        // Initialize properties inside constructor for PHP 8.x compatibility
        $this->host     = defined('DB_SERVER') ? DB_SERVER : (getenv('DB_SERVER') ?: 'localhost');
        $this->port     = (int) (defined('DB_PORT') ? DB_PORT : (getenv('DB_PORT') ?: 3306));
        $this->username = defined('DB_USERNAME') ? DB_USERNAME : (getenv('DB_USERNAME') ?: 'root');
        $this->password = defined('DB_PASSWORD') ? DB_PASSWORD : (getenv('DB_PASSWORD') ?: '');
        $this->database = defined('DB_NAME') ? DB_NAME : (getenv('DB_NAME') ?: 'id_generator_db');
        $this->ssl      = defined('DB_SSL') ? DB_SSL : (getenv('DB_SSL') ?: 'false');
        $this->sslCa    = defined('DB_SSL_CA') ? DB_SSL_CA : (getenv('DB_SSL_CA') ?: '');

        if (!isset($this->conn)) {
            mysqli_report(MYSQLI_REPORT_OFF);

            $mysqli = $this->connectInternal($this->database);
            // If configured database doesn't exist yet (1049), connect without DB so installer can create it
            if (!$mysqli && stripos($this->connect_error_msg, 'Unknown database') !== false) {
                $mysqli = $this->connectInternal('');
                if ($mysqli) {
                    $this->serverConnectedOnly = true;
                    $this->connect_error_msg = '';
                }
            }

            if (!$mysqli) {
                $this->conn = null;
                return;
            }

            @$mysqli->set_charset('utf8mb4');
            $this->activeDatabase = $this->serverConnectedOnly ? '' : $this->database;

            // If DB_NAME is 'defaultdb' (shared Aiven DB), prefer dedicated 'id_generator_db' if present
            // so other apps in 'defaultdb' (e.g. Car Driving School) are never overwritten or loaded.
            if ($this->database === 'defaultdb' && !$this->serverConnectedOnly) {
                $chkDb = @$mysqli->query("SHOW TABLES FROM `id_generator_db` LIKE 'generated_id'");
                if ($chkDb && $chkDb instanceof mysqli_result && $chkDb->num_rows > 0) {
                    if (@$mysqli->select_db('id_generator_db')) {
                        $this->activeDatabase = 'id_generator_db';
                    }
                }
            }

            $this->conn = $mysqli;
        }
    }

    private function connectInternal($dbName) {
        $this->connect_error_msg = '';
        $mysqli = mysqli_init();
        if (!$mysqli) {
            $this->connect_error_msg = 'mysqli_init() failed';
            return null;
        }

        mysqli_options($mysqli, MYSQLI_OPT_CONNECT_TIMEOUT, 10);

        $useSsl = in_array(strtolower((string) $this->ssl), array('1', 'true', 'yes', 'on', 'required'), true);
        if (!$useSsl && stripos((string) $this->host, 'aivencloud.com') !== false) {
            $useSsl = true;
        }

        $flags = 0;
        if ($useSsl) {
            $caPath = (!empty($this->sslCa) && is_file($this->sslCa)) ? $this->sslCa : null;
            $mysqli->ssl_set(null, null, $caPath, null, null);
            $flags = MYSQLI_CLIENT_SSL;
            if ($caPath === null && defined('MYSQLI_CLIENT_SSL_DONT_VERIFY_SERVER_CERT')) {
                $flags |= MYSQLI_CLIENT_SSL_DONT_VERIFY_SERVER_CERT;
            }
            if ($caPath === null && defined('MYSQLI_OPT_SSL_VERIFY_SERVER_CERT')) {
                @mysqli_options($mysqli, MYSQLI_OPT_SSL_VERIFY_SERVER_CERT, false);
            }
        }

        $connected = false;
        try {
            $connected = @$mysqli->real_connect(
                $this->host,
                $this->username,
                $this->password,
                $dbName,
                $this->port,
                null,
                $flags
            );
        } catch (\Throwable $e) {
            $this->connect_error_msg = $e->getMessage();
            $connected = false;
        }

        if (!$connected || $mysqli->connect_errno) {
            if (empty($this->connect_error_msg)) {
                $this->connect_error_msg = $mysqli->connect_error ?: 'Cannot connect to database server';
            }
            @$mysqli->close();
            return null;
        }

        return $mysqli;
    }

    public function __destruct() {
        if ($this->conn instanceof mysqli) {
            try {
                @$this->conn->close();
            } catch (\Throwable $e) {
                // Ignore close errors during shutdown
            }
        }
    }
}
?>
