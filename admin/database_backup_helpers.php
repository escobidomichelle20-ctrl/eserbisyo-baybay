<?php

require_once __DIR__ . '/../api/config.php';

function databaseBackupSigningKey(): string
{
    return hash_hmac(
        'sha256',
        'E-Serbisyo Baybay database backup signature v1',
        ESERBISYO_API_SECRET,
        true
    );
}

function databaseBackupWriteContents($handle, string $contents): void
{
    $offset = 0;
    $length = strlen($contents);
    while ($offset < $length) {
        $written = fwrite($handle, substr($contents, $offset));
        if ($written === false || $written === 0) {
            throw new RuntimeException('Unable to write the database backup file.');
        }
        $offset += $written;
    }
}

function databaseBackupWriteSqlBody(mysqli $conn, $handle): void
{
    databaseBackupWriteContents($handle, "SET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';\n");
    databaseBackupWriteContents($handle, "SET NAMES utf8mb4;\n");
    databaseBackupWriteContents($handle, "SET FOREIGN_KEY_CHECKS = 0;\n\n");

    $tables_result = $conn->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'");
    if (!$tables_result) {
        throw new RuntimeException('Unable to list database tables for backup.');
    }

    $tables = [];
    while ($table_row = $tables_result->fetch_row()) {
        $table_name = (string) $table_row[0];
        $quoted_table_name = '`' . str_replace('`', '``', $table_name) . '`';
        $create_result = $conn->query('SHOW CREATE TABLE ' . $quoted_table_name);
        $create_row = $create_result ? $create_result->fetch_row() : false;
        if ($create_result) {
            $create_result->free();
        }
        if (!$create_row || !isset($create_row[1])) {
            throw new RuntimeException('Unable to read a table definition for the database backup.');
        }

        $tables[] = [
            'quoted_name' => $quoted_table_name,
            'create_statement' => $create_row[1],
        ];
    }
    $tables_result->free();

    if (!$tables) {
        throw new RuntimeException('The connected database contains no tables to back up.');
    }

    foreach ($tables as $table) {
        databaseBackupWriteContents($handle, '-- Table structure and data' . "\n");
        databaseBackupWriteContents($handle, 'DROP TABLE IF EXISTS ' . $table['quoted_name'] . ";\n");
        databaseBackupWriteContents($handle, $table['create_statement'] . ";\n\n");

        $data_result = $conn->query(
            'SELECT * FROM ' . $table['quoted_name'],
            MYSQLI_USE_RESULT
        );
        if (!$data_result) {
            throw new RuntimeException('Unable to read table data for the database backup.');
        }

        $columns = array_map(
            static function ($field): string {
                return '`' . str_replace('`', '``', $field->name) . '`';
            },
            $data_result->fetch_fields()
        );

        while ($row = $data_result->fetch_row()) {
            $values = array_map(
                static function ($value) use ($conn): string {
                    return $value === null
                        ? 'NULL'
                        : "'" . $conn->real_escape_string((string) $value) . "'";
                },
                $row
            );

            databaseBackupWriteContents(
                $handle,
                'INSERT INTO ' . $table['quoted_name']
                . ' (' . implode(', ', $columns) . ') VALUES ('
                . implode(', ', $values) . ");\n"
            );
        }

        $data_result->free();
        databaseBackupWriteContents($handle, "\n");
    }

    databaseBackupWriteContents($handle, "SET FOREIGN_KEY_CHECKS = 1;\n");
}

function databaseBackupCreateFile(mysqli $conn): array
{
    $body_path = tempnam(sys_get_temp_dir(), 'esb-body-');
    $backup_path = tempnam(sys_get_temp_dir(), 'esb-backup-');
    if ($body_path === false || $backup_path === false) {
        if (is_string($body_path) && is_file($body_path)) {
            unlink($body_path);
        }
        if (is_string($backup_path) && is_file($backup_path)) {
            unlink($backup_path);
        }
        throw new RuntimeException('Unable to prepare database backup files.');
    }

    $body_handle = null;
    $backup_handle = null;
    try {
        $body_handle = fopen($body_path, 'wb');
        if ($body_handle === false) {
            throw new RuntimeException('Unable to create the database backup file.');
        }
        databaseBackupWriteSqlBody($conn, $body_handle);
        if (!fclose($body_handle)) {
            throw new RuntimeException('Unable to finish writing the database backup.');
        }
        $body_handle = null;

        $signature = hash_hmac_file('sha256', $body_path, databaseBackupSigningKey());
        if ($signature === false) {
            throw new RuntimeException('Unable to sign the database backup.');
        }

        $generated_at = date('Y-m-d H:i:s');
        $backup_handle = fopen($backup_path, 'wb');
        if ($backup_handle === false) {
            throw new RuntimeException('Unable to create the signed database backup.');
        }
        databaseBackupWriteContents(
            $backup_handle,
            "-- E-Serbisyo Baybay Database Backup v1\n"
            . '-- HMAC-SHA256: ' . $signature . "\n"
            . '-- Generated at: ' . $generated_at . "\n"
        );

        $body_handle = fopen($body_path, 'rb');
        if ($body_handle === false || stream_copy_to_stream($body_handle, $backup_handle) === false) {
            throw new RuntimeException('Unable to finalize the database backup.');
        }
        fclose($body_handle);
        $body_handle = null;
        if (!fclose($backup_handle)) {
            throw new RuntimeException('Unable to finalize the database backup.');
        }
        $backup_handle = null;

        $signed_path = sys_get_temp_dir()
            . DIRECTORY_SEPARATOR
            . 'esb-backup-'
            . bin2hex(random_bytes(16))
            . '.sql';
        if (!rename($backup_path, $signed_path)) {
            throw new RuntimeException('Unable to prepare the downloadable SQL file.');
        }
        $backup_path = $signed_path;

        return [
            'path' => $backup_path,
            'generated_at' => $generated_at,
        ];
    } catch (Throwable $error) {
        if (is_resource($body_handle)) {
            fclose($body_handle);
        }
        if (is_resource($backup_handle)) {
            fclose($backup_handle);
        }
        if (is_file($backup_path)) {
            unlink($backup_path);
        }
        throw $error;
    } finally {
        if (is_file($body_path)) {
            unlink($body_path);
        }
    }
}

function databaseBackupReadSignedFile(string $path): string
{
    $handle = fopen($path, 'rb');
    if ($handle === false) {
        throw new RuntimeException('Unable to read the uploaded SQL backup.');
    }

    try {
        $format_line = fgets($handle);
        $signature_line = fgets($handle);
        $generated_line = fgets($handle);
        if (
            $format_line !== "-- E-Serbisyo Baybay Database Backup v1\n"
            && $format_line !== "-- E-Serbisyo Baybay Database Backup v1\r\n"
        ) {
            throw new InvalidArgumentException('This is not a supported E-Serbisyo database backup.');
        }
        if (
            !is_string($signature_line)
            || !preg_match('/^-- HMAC-SHA256: ([a-f0-9]{64})\r?\n$/', $signature_line, $signature_match)
            || !is_string($generated_line)
            || !preg_match('/^-- Generated at: \d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\r?\n$/', $generated_line)
        ) {
            throw new InvalidArgumentException('The SQL backup header is invalid.');
        }

        $sql = stream_get_contents($handle);
        if ($sql === false || $sql === '') {
            throw new InvalidArgumentException('The SQL backup contains no database data.');
        }
        $expected_signature = hash_hmac('sha256', $sql, databaseBackupSigningKey());
        if (!hash_equals($signature_match[1], $expected_signature)) {
            throw new InvalidArgumentException('The SQL backup signature is invalid or the file has been changed.');
        }
        if (strpos($sql, "SET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';\n") !== 0) {
            throw new InvalidArgumentException('The SQL backup does not have a supported database export format.');
        }

        return $sql;
    } finally {
        fclose($handle);
    }
}

function databaseBackupDropTables(mysqli $conn): void
{
    $conn->query('SET FOREIGN_KEY_CHECKS = 0');
    $tables_result = $conn->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'");
    if (!$tables_result) {
        throw new RuntimeException('Unable to inspect the current database before restore.');
    }

    $tables = [];
    while ($row = $tables_result->fetch_row()) {
        $tables[] = '`' . str_replace('`', '``', (string) $row[0]) . '`';
    }
    $tables_result->free();

    foreach ($tables as $table) {
        $conn->query('DROP TABLE ' . $table);
    }
}

function databaseBackupImportSql(mysqli $conn, string $sql): void
{
    if (!$conn->multi_query($sql)) {
        throw new RuntimeException('Unable to import the database backup.');
    }

    do {
        $result = $conn->store_result();
        if ($result instanceof mysqli_result) {
            $result->free();
        }
        if ($conn->more_results() && !$conn->next_result()) {
            throw new RuntimeException('Unable to complete the database import.');
        }
    } while ($conn->more_results());
}
