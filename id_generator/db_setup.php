<?php
require_once(__DIR__ . '/initialize.php');
require_once(__DIR__ . '/classes/DBConnection.php');

$db = new DBConnection();
$conn = $db->conn;
$connectError = $db->connect_error_msg;

$expectedTables = array('generated_id', 'id_format', 'system_info', 'users');
$sqlFilePath = __DIR__ . '/database/id_generator_db.sql';
$preferredDedicatedDb = 'id_generator_db';

/**
 * Inspect database connection, SSL status, tables, and admin user.
 */
function inspectDatabaseState($conn, $dbObj, $connectError, $expectedTables, $preferredDedicatedDb) {
    $activeDb = ($dbObj && !empty($dbObj->activeDatabase)) ? $dbObj->activeDatabase : DB_NAME;
    $state = array(
        'status'              => 'error',
        'db_connected'        => false,
        'ssl_enabled'         => false,
        'ssl_cipher'          => '',
        'server_version'      => '',
        'host'                => DB_SERVER,
        'port'                => DB_PORT,
        'configured_database' => DB_NAME,
        'database'            => $activeDb,
        'foreign_db_detected' => false,
        'foreign_app_name'    => '',
        'tables_ready'        => false,
        'tables'              => array(),
        'admin_exists'        => false,
        'error'               => $connectError,
    );

    if (!$conn || !($conn instanceof mysqli) || $conn->connect_errno) {
        return $state;
    }

    $state['db_connected'] = true;
    $state['server_version'] = $conn->server_info;
    $state['error'] = '';

    $sslQry = @$conn->query("SHOW STATUS LIKE 'Ssl_cipher'");
    if ($sslQry && $sslQry instanceof mysqli_result) {
        $sslRow = $sslQry->fetch_assoc();
        if (!empty($sslRow['Value'])) {
            $state['ssl_enabled'] = true;
            $state['ssl_cipher'] = $sslRow['Value'];
        }
    }

    // If no DB selected yet (e.g. id_generator_db hasn't been created yet), inspect cleanly
    if ($dbObj && $dbObj->serverConnectedOnly) {
        foreach ($expectedTables as $tbl) {
            $state['tables'][$tbl] = array('exists' => false, 'rows' => null);
        }
        $state['status'] = 'needs_import';
        return $state;
    }

    $allExist = true;
    foreach ($expectedTables as $tbl) {
        $tblEsc = $conn->real_escape_string($tbl);
        $existsQry = @$conn->query("SHOW TABLES LIKE '{$tblEsc}'");
        $exists = ($existsQry && $existsQry instanceof mysqli_result && $existsQry->num_rows > 0);
        $count = null;
        if ($exists) {
            $cntQry = @$conn->query("SELECT COUNT(*) AS cnt FROM `{$tbl}`");
            if ($cntQry && $cntQry instanceof mysqli_result) {
                $cntRow = $cntQry->fetch_assoc();
                $count = isset($cntRow['cnt']) ? (int)$cntRow['cnt'] : 0;
            }
        } else {
            $allExist = false;
        }
        $state['tables'][$tbl] = array(
            'exists' => $exists,
            'rows'   => $count,
        );
    }
    $state['tables_ready'] = $allExist;

    // Detect if current DB has another app's system_info (e.g. Car Driving School in defaultdb)
    if (!empty($state['tables']['system_info']['exists']) && empty($state['tables']['generated_id']['exists'])) {
        $state['foreign_db_detected'] = true;
        $nameQry = @$conn->query("SELECT meta_value FROM `system_info` WHERE meta_field = 'name' LIMIT 1");
        if ($nameQry && $nameQry instanceof mysqli_result && $nameQry->num_rows > 0) {
            $nameRow = $nameQry->fetch_assoc();
            $state['foreign_app_name'] = isset($nameRow['meta_value']) ? $nameRow['meta_value'] : '';
        }
    }

    if (!empty($state['tables']['users']['exists']) && !$state['foreign_db_detected']) {
        $admQry = @$conn->query("SELECT id, username, type FROM `users` WHERE username = 'admin' LIMIT 1");
        if ($admQry && $admQry instanceof mysqli_result && $admQry->num_rows > 0) {
            $state['admin_exists'] = true;
        }
    }

    $state['status'] = ($state['db_connected'] && $state['tables_ready'] && $state['admin_exists'] && !$state['foreign_db_detected']) ? 'ok' : 'needs_import';
    return $state;
}

/**
 * Split a SQL dump into individual executable statements while respecting quotes and comments.
 */
function splitSqlStatements($sql) {
    $statements = array();
    $buffer = '';
    $len = strlen($sql);
    $inSingle = false;
    $inDouble = false;
    $inBacktick = false;

    for ($i = 0; $i < $len; $i++) {
        $ch = $sql[$i];
        $next = ($i + 1 < $len) ? $sql[$i + 1] : '';

        if (!$inSingle && !$inDouble && !$inBacktick) {
            if (($ch === '-' && $next === '-' && ($i + 2 >= $len || $sql[$i + 2] === ' ' || $sql[$i + 2] === "\t" || $sql[$i + 2] === "\r" || $sql[$i + 2] === "\n")) || $ch === '#') {
                while ($i < $len && $sql[$i] !== "\n") {
                    $i++;
                }
                continue;
            }
            if ($ch === '/' && $next === '*') {
                $i += 2;
                while ($i + 1 < $len && !($sql[$i] === '*' && $sql[$i + 1] === '/')) {
                    $i++;
                }
                $i++;
                continue;
            }
        }

        if ($ch === '\\' && ($inSingle || $inDouble)) {
            $buffer .= $ch;
            if ($i + 1 < $len) {
                $i++;
                $buffer .= $sql[$i];
            }
            continue;
        }

        if ($ch === "'" && !$inDouble && !$inBacktick) {
            if ($inSingle && $next === "'") {
                $buffer .= "''";
                $i++;
                continue;
            }
            $inSingle = !$inSingle;
            $buffer .= $ch;
            continue;
        }

        if ($ch === '"' && !$inSingle && !$inBacktick) {
            if ($inDouble && $next === '"') {
                $buffer .= '""';
                $i++;
                continue;
            }
            $inDouble = !$inDouble;
            $buffer .= $ch;
            continue;
        }

        if ($ch === '`' && !$inSingle && !$inDouble) {
            $inBacktick = !$inBacktick;
            $buffer .= $ch;
            continue;
        }

        if ($ch === ';' && !$inSingle && !$inDouble && !$inBacktick) {
            $trimmed = trim($buffer);
            if ($trimmed !== '') {
                $statements[] = $trimmed;
            }
            $buffer = '';
            continue;
        }

        $buffer .= $ch;
    }

    $trimmed = trim($buffer);
    if ($trimmed !== '') {
        $statements[] = $trimmed;
    }

    return $statements;
}

/**
 * Make phpMyAdmin SQL statements compatible with Aiven MySQL 8 (e.g. sql_require_primary_key=ON).
 */
function normalizeStatementForAiven($stmt) {
    $upper = strtoupper(ltrim($stmt));

    if (preg_match('/^(SET\s+SQL_MODE|SET\s+AUTOCOMMIT|START\s+TRANSACTION|COMMIT|SET\s+time_zone)/i', $upper)) {
        return null;
    }

    if (preg_match('/^CREATE\s+TABLE\s+`?([a-zA-Z0-9_]+)`?/i', $stmt)) {
        if (stripos($stmt, 'PRIMARY KEY') === false && preg_match('/`id`\s+int/i', $stmt)) {
            $stmt = preg_replace(
                '/\)\s*(ENGINE=)/i',
                ",\n  PRIMARY KEY (`id`)\n) $1",
                $stmt,
                1
            );
        }
        $stmt = preg_replace('/^CREATE\s+TABLE\s+(?!IF\s+NOT\s+EXISTS)/i', 'CREATE TABLE IF NOT EXISTS ', $stmt, 1);
    }

    return $stmt;
}

// Health check JSON endpoint
if (isset($_GET['health'])) {
    header('Content-Type: application/json; charset=utf-8');
    $state = inspectDatabaseState($conn, $db, $connectError, $expectedTables, $preferredDedicatedDb);
    echo json_encode($state, JSON_PRETTY_PRINT);
    exit;
}

$importResult = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'import') {
    $importResult = array(
        'success'   => false,
        'target_db' => '',
        'executed'  => 0,
        'skipped'   => 0,
        'warnings'  => array(),
        'error'     => '',
    );

    if (!$conn || !($conn instanceof mysqli) || $conn->connect_errno) {
        $importResult['error'] = 'Cannot connect to MySQL server: ' . ($connectError ?: 'Unknown connection error');
    } elseif (!is_file($sqlFilePath)) {
        $importResult['error'] = 'SQL dump file not found at database/id_generator_db.sql';
    } else {
        $targetMode = isset($_POST['target_db']) ? $_POST['target_db'] : 'dedicated';
        $targetDbName = ($targetMode === 'current' && !$db->serverConnectedOnly) ? $db->activeDatabase : $preferredDedicatedDb;
        if (!preg_match('/^[a-zA-Z0-9_]+$/', $targetDbName)) {
            $targetDbName = $preferredDedicatedDb;
        }
        $importResult['target_db'] = $targetDbName;

        $dbCreated = @$conn->query("CREATE DATABASE IF NOT EXISTS `{$targetDbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        if (!$dbCreated || !@$conn->select_db($targetDbName)) {
            $importResult['error'] = "Unable to create/select database `{$targetDbName}`: " . $conn->error;
        } else {
            $db->activeDatabase = $targetDbName;
            $db->serverConnectedOnly = false;

            $rawSql = file_get_contents($sqlFilePath);
            $statements = splitSqlStatements($rawSql);

            @$conn->query("SET FOREIGN_KEY_CHECKS = 0");
            @$conn->query("SET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO'");
            @$conn->query("SET SESSION sql_require_primary_key = 0");

            if (!empty($_POST['drop_existing'])) {
                foreach (array_reverse($expectedTables) as $tbl) {
                    @$conn->query("DROP TABLE IF EXISTS `{$tbl}`");
                }
            }

            $fatalErr = '';
            foreach ($statements as $rawStmt) {
                $stmt = normalizeStatementForAiven($rawStmt);
                if ($stmt === null) {
                    $importResult['skipped']++;
                    continue;
                }

                $ok = @$conn->query($stmt);
                if (!$ok) {
                    $errno = $conn->errno;
                    $err = $conn->error;
                    if (in_array($errno, array(1068, 1062, 1050), true)) {
                        $importResult['warnings'][] = "Skipped ({$errno}): {$err}";
                        $importResult['skipped']++;
                        continue;
                    }
                    $fatalErr = "SQL Error ({$errno}): {$err}";
                    break;
                }
                $importResult['executed']++;
            }

            @$conn->query("SET FOREIGN_KEY_CHECKS = 1");

            if ($fatalErr !== '') {
                $importResult['error'] = $fatalErr;
            } else {
                $importResult['success'] = true;
            }
        }
    }
}

$state = inspectDatabaseState($conn, $db, $connectError, $expectedTables, $preferredDedicatedDb);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Aiven DB Setup &amp; Health Check | Online ID Generator System</title>
    <link rel="stylesheet" href="<?php echo base_url; ?>plugins/fontawesome-free/css/all.min.css">
    <link rel="stylesheet" href="<?php echo base_url; ?>dist/css/adminlte.min.css">
    <style>
        body {
            background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
            min-height: 100vh;
            padding: 2rem 1rem;
            font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
        }
        .setup-container {
            max-width: 820px;
            margin: 0 auto;
        }
        .card {
            border-radius: 12px;
            box-shadow: 0 20px 45px rgba(0,0,0,0.35);
            border: none;
        }
        .badge-pill-lg {
            font-size: 0.85rem;
            padding: 0.45em 0.9em;
            border-radius: 999px;
        }
        code {
            background: #f1f5f9;
            padding: 2px 6px;
            border-radius: 4px;
            color: #0f172a;
        }
    </style>
</head>
<body>
<div class="setup-container">
    <div class="card">
        <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center" style="border-radius: 12px 12px 0 0;">
            <div>
                <h4 class="mb-0"><i class="fas fa-database mr-2"></i>Aiven Cloud MySQL Setup &amp; Health Check</h4>
                <small class="text-white-50">Online ID Generator System — 1-Click Database Importer</small>
            </div>
            <span class="badge badge-pill-lg <?php echo $state['status'] === 'ok' ? 'badge-success' : ($state['db_connected'] ? 'badge-warning' : 'badge-danger'); ?>">
                <?php
                if ($state['status'] === 'ok') echo 'READY';
                elseif ($state['db_connected']) echo 'NEEDS IMPORT';
                else echo 'DB DISCONNECTED';
                ?>
            </span>
        </div>

        <div class="card-body">
            <?php if ($state['foreign_db_detected']): ?>
                <div class="alert alert-warning">
                    <h5><i class="fas fa-exclamation-triangle mr-1"></i> Another Project Database Detected in <code><?php echo htmlspecialchars($state['database']); ?></code></h5>
                    <p class="mb-0">
                        Current database contains <strong><?php echo htmlspecialchars($state['foreign_app_name'] ?: 'another app'); ?></strong>.
                        Click <strong>1-Click Import SQL Dump</strong> below to create a dedicated <code><?php echo htmlspecialchars($preferredDedicatedDb); ?></code> database without deleting your other app's data!
                    </p>
                </div>
            <?php endif; ?>

            <?php if ($importResult !== null): ?>
                <?php if ($importResult['success']): ?>
                    <div class="alert alert-success">
                        <h5><i class="fas fa-check-circle mr-1"></i> Database Import Successful into <code><?php echo htmlspecialchars($importResult['target_db']); ?></code>!</h5>
                        <p class="mb-1">Executed <strong><?php echo (int)$importResult['executed']; ?></strong> SQL statements (skipped <?php echo (int)$importResult['skipped']; ?>).</p>
                        <?php if (!empty($importResult['warnings'])): ?>
                            <small class="d-block text-muted">Notes: <?php echo htmlspecialchars(implode(' | ', $importResult['warnings'])); ?></small>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <div class="alert alert-danger">
                        <h5><i class="fas fa-times-circle mr-1"></i> Database Import Failed</h5>
                        <p class="mb-0"><?php echo htmlspecialchars($importResult['error']); ?></p>
                    </div>
                <?php endif; ?>
            <?php endif; ?>

            <h5 class="mb-3"><i class="fas fa-heartbeat mr-1 text-danger"></i> Connection &amp; SSL Health</h5>
            <div class="table-responsive mb-4">
                <table class="table table-sm table-bordered mb-0">
                    <tbody>
                        <tr>
                            <th style="width: 30%;">Connection Status</th>
                            <td>
                                <?php if ($state['db_connected']): ?>
                                    <span class="text-success font-weight-bold"><i class="fas fa-check-circle"></i> Connected</span>
                                    (MySQL <?php echo htmlspecialchars($state['server_version']); ?>)
                                <?php else: ?>
                                    <span class="text-danger font-weight-bold"><i class="fas fa-exclamation-triangle"></i> Failed</span>
                                    — <?php echo htmlspecialchars($state['error']); ?>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <tr>
                            <th>Host / Port / Active DB</th>
                            <td><code><?php echo htmlspecialchars(DB_SERVER); ?></code> : <code><?php echo (int)DB_PORT; ?></code> / <code><?php echo htmlspecialchars($state['database'] ?: $preferredDedicatedDb); ?></code></td>
                        </tr>
                        <tr>
                            <th>SSL Encryption</th>
                            <td>
                                <?php if ($state['ssl_enabled']): ?>
                                    <span class="badge badge-success"><i class="fas fa-lock"></i> Encrypted</span>
                                    Cipher: <code><?php echo htmlspecialchars($state['ssl_cipher']); ?></code>
                                <?php else: ?>
                                    <span class="badge badge-secondary">Not Active / Local</span>
                                    (<code>DB_SSL=<?php echo htmlspecialchars((string)DB_SSL); ?></code>)
                                <?php endif; ?>
                            </td>
                        </tr>
                        <tr>
                            <th>Resolved Base URL</th>
                            <td><code><?php echo htmlspecialchars(base_url); ?></code></td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <h5 class="mb-3"><i class="fas fa-table mr-1 text-primary"></i> Database Tables &amp; Admin Verification</h5>
            <div class="table-responsive mb-4">
                <table class="table table-sm table-striped table-bordered mb-0">
                    <thead class="thead-light">
                        <tr>
                            <th>Table Name</th>
                            <th>Status</th>
                            <th>Row Count</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($state['tables'] as $tbl => $info): ?>
                            <tr>
                                <td><code><?php echo htmlspecialchars($tbl); ?></code></td>
                                <td>
                                    <?php if ($info['exists']): ?>
                                        <span class="badge badge-success">Exists</span>
                                    <?php else: ?>
                                        <span class="badge badge-danger">Missing</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo $info['rows'] !== null ? (int)$info['rows'] : '—'; ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <tr>
                            <td><strong>Admin User (<code>admin</code>)</strong></td>
                            <td colspan="2">
                                <?php if ($state['admin_exists']): ?>
                                    <span class="badge badge-success"><i class="fas fa-user-shield"></i> Verified Ready</span>
                                    <small class="text-muted ml-2">Default Login: <code>admin</code> / <code>admin123</code></small>
                                <?php else: ?>
                                    <span class="badge badge-warning">Not Found Yet</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="d-flex flex-wrap justify-content-between align-items-center pt-2 border-top">
                <form method="post" action="" class="d-flex flex-wrap align-items-center mb-2">
                    <input type="hidden" name="action" value="import">
                    <input type="hidden" name="target_db" value="dedicated">
                    <div class="custom-control custom-checkbox mr-3">
                        <input type="checkbox" class="custom-control-input" id="drop_existing" name="drop_existing" value="1">
                        <label class="custom-control-label" for="drop_existing">Clean Re-import into <code><?php echo htmlspecialchars($preferredDedicatedDb); ?></code></label>
                    </div>
                    <button type="submit" class="btn btn-primary" <?php echo !$state['db_connected'] ? 'disabled' : ''; ?>>
                        <i class="fas fa-cloud-upload-alt mr-1"></i> 1-Click Import SQL Dump
                    </button>
                </form>

                <div class="mb-2">
                    <a href="<?php echo base_url; ?>db_setup.php?health=1" target="_blank" class="btn btn-outline-secondary mr-2">
                        <i class="fas fa-code mr-1"></i> JSON Health
                    </a>
                    <?php if ($state['tables_ready'] && $state['admin_exists'] && !$state['foreign_db_detected']): ?>
                        <a href="<?php echo base_url; ?>admin/login.php" class="btn btn-success">
                            <i class="fas fa-sign-in-alt mr-1"></i> Go to Admin Login
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>
</body>
</html>
