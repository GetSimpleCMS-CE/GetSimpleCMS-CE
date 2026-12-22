<?php
/**
 * Storage layer for GetSimple CE.
 *
 * XML remains the default storage engine. When GSSTORAGE is set to "sqlite"
 * the canonical data store is a single SQLite database. For maximum backward
 * compatibility, every request gets a private, temporary workspace containing
 * a hydrated view of the stored files. Core code and legacy XML plugins keep
 * working with normal files while the database remains the only persistent
 * source of truth. Changes made during the request are written back to SQLite
 * in a transaction at shutdown and the temporary workspace is removed.
 *
 * @package GetSimple
 * @subpackage Storage
 */

if (!defined('IN_GS')) {
    die('You cannot load this file directly.');
}

if (!isset($GLOBALS['GS_STORAGE']) || !is_array($GLOBALS['GS_STORAGE'])) {
    $GLOBALS['GS_STORAGE'] = [
        'engine' => null,
        'active' => false,
        'finalized' => false,
        'db' => null,
        'db_path' => null,
        'root' => null,
        'workspace' => null,
        'baseline' => [],
    ];
}

/**
 * Return the configured storage engine.
 *
 * @return string "sqlite" or "xml"
 */
function gs_storage_engine() {
    if (defined('GSSTORAGE') && strtolower((string) GSSTORAGE) === 'sqlite') {
        return 'sqlite';
    }
    return 'xml';
}

/**
 * Whether the SQLite3 extension is available.
 *
 * @return bool
 */
function gs_storage_sqlite_available() {
    return extension_loaded('sqlite3') && class_exists('SQLite3');
}

/**
 * Path to the canonical SQLite database.
 *
 * @return string
 */
function gs_storage_db_path() {
    return rtrim(GSROOTPATH, '/\\') . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'gsdata.sqlite';
}

/**
 * Normalize a path to forward slashes.
 *
 * @param string $path
 * @return string
 */
function gs_storage_slash($path) {
    return str_replace('\\', '/', $path);
}

/**
 * Return true if a path (relative to the site root) is a live database file
 * that belongs to a plugin or to the storage layer itself.
 *
 * @param string $path
 * @return bool
 */
function gs_storage_is_database_file($path) {
    $base = basename(gs_storage_slash($path));
    if (strpos($base, 'gsdata.sqlite') === 0) return true;
    if (preg_match('/\.(db|sqlite|sqlite3)(-(wal|shm|journal))?$/i', $base)) return true;
    if (preg_match('/\.(db|sqlite|sqlite3)-(wal|shm|journal)$/i', $base)) return true;
    return false;
}

/**
 * Return true if a relative path belongs to the managed (database-backed)
 * data set.
 *
 * @param string $rel Path relative to the site root, e.g. data/other/website.xml
 * @return bool
 */
function gs_storage_is_storable_path($rel) {
    $rel = ltrim(gs_storage_slash($rel), '/');
    if ($rel === '') return false;

    if (strpos($rel, 'data/') === 0) {
        $sub = substr($rel, 5);
        if (preg_match('#^(uploads|thumbs|cache)(/|$)#', $sub)) return false;
        if ($sub === '.htaccess' || $sub === 'index.php') return false;
        if (gs_storage_is_database_file($rel)) return false;
        $base = basename($rel);
        if (substr($base, 0, 1) === '.') return false;
        // PHP files in data/ are executable plugin support files, keep them on disk.
        if (strtolower(pathinfo($base, PATHINFO_EXTENSION)) === 'php') return false;
        return true;
    }

    if (strpos($rel, 'backups/') === 0) {
        $sub = substr($rel, 8);
        if (!preg_match('#^(pages|other|users)/#', $sub)) return false;
        if (gs_storage_is_database_file($rel)) return false;
        $base = basename($rel);
        if (substr($base, 0, 1) === '.') return false;
        if (strtolower(pathinfo($base, PATHINFO_EXTENSION)) === 'php') return false;
        return true;
    }

    return false;
}

/**
 * Return true if a relative directory is passed through from/to the real
 * filesystem and must not be walked as part of the workspace.
 *
 * @param string $rel
 * @return bool
 */
function gs_storage_is_passthrough_dir($rel) {
    $rel = trim(gs_storage_slash($rel), '/');
    if (in_array($rel, ['data/uploads', 'data/thumbs', 'data/cache'], true)) return true;
    if (strpos($rel, 'backups/') === 0) {
        $sub = substr($rel, 8);
        if ($sub === 'pages' || $sub === 'other' || $sub === 'users') return false;
        if (strpos($sub, 'pages/') === 0 || strpos($sub, 'other/') === 0 || strpos($sub, 'users/') === 0) return false;
        return true;
    }
    return false;
}

/**
 * Open (and if necessary initialize) the SQLite database.
 *
 * @return SQLite3|null
 */
function gs_storage_open_db() {
    if (!gs_storage_sqlite_available()) return null;

    $path = gs_storage_db_path();
    $dir = dirname($path);
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }

    try {
        $db = new SQLite3($path, SQLITE3_OPEN_READWRITE | SQLITE3_OPEN_CREATE);
        $db->busyTimeout(5000);
        $db->exec('PRAGMA journal_mode = WAL');
        $db->exec('PRAGMA synchronous = NORMAL');
        $db->exec('CREATE TABLE IF NOT EXISTS objects (
            path TEXT PRIMARY KEY,
            content BLOB NOT NULL,
            size INTEGER NOT NULL DEFAULT 0,
            sha256 TEXT NOT NULL DEFAULT "",
            mtime INTEGER NOT NULL DEFAULT 0,
            updated_at INTEGER NOT NULL DEFAULT 0
        )');
        $db->exec('CREATE TABLE IF NOT EXISTS meta (
            key TEXT PRIMARY KEY,
            value TEXT NOT NULL DEFAULT ""
        )');
        @chmod($path, 0640);
        return $db;
    } catch (Throwable $e) {
        error_log('GetSimple storage: cannot open SQLite database: ' . $e->getMessage());
        return null;
    }
}

/**
 * Return the workspace path mapped to a core constant, or the default path.
 *
 * @param string $name
 * @param string $default
 * @return string
 */
function gs_storage_constant_path($name, $default) {
    global $GS_STORAGE;
    if (empty($GS_STORAGE['active']) || empty($GS_STORAGE['workspace'])) return $default;
    $ws = rtrim($GS_STORAGE['workspace'], '/\\') . DIRECTORY_SEPARATOR;
    $map = [
        'GSDATAPATH'       => $ws . 'data' . DIRECTORY_SEPARATOR,
        'GSDATAOTHERPATH'  => $ws . 'data' . DIRECTORY_SEPARATOR . 'other' . DIRECTORY_SEPARATOR,
        'GSDATAPAGESPATH'  => $ws . 'data' . DIRECTORY_SEPARATOR . 'pages' . DIRECTORY_SEPARATOR,
        'GSUSERSPATH'      => $ws . 'data' . DIRECTORY_SEPARATOR . 'users' . DIRECTORY_SEPARATOR,
        'GSBACKUPSPATH'    => $ws . 'backups' . DIRECTORY_SEPARATOR,
        'GSBACKUSERSPATH'  => $ws . 'backups' . DIRECTORY_SEPARATOR . 'users' . DIRECTORY_SEPARATOR,
        'GSAUTOSAVEPATH'   => $ws . 'data' . DIRECTORY_SEPARATOR . 'pages' . DIRECTORY_SEPARATOR . 'autosave' . DIRECTORY_SEPARATOR,
    ];
    return isset($map[$name]) ? $map[$name] : $default;
}

/**
 * Recursively create a directory.
 *
 * @param string $dir
 * @param int $mode
 * @return bool
 */
function gs_storage_mkdir($dir, $mode = 0700) {
    if (is_dir($dir)) return true;
    return @mkdir($dir, $mode, true);
}

/**
 * Recursively remove a directory without following symlinks.
 *
 * @param string $dir
 * @return void
 */
function gs_storage_rmtree($dir) {
    if (is_link($dir)) {
        @unlink($dir);
        return;
    }
    if (!file_exists($dir)) return;
    if (!is_dir($dir)) {
        @unlink($dir);
        return;
    }
    $items = @scandir($dir);
    if ($items) {
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') continue;
            gs_storage_rmtree($dir . DIRECTORY_SEPARATOR . $item);
        }
    }
    @rmdir($dir);
}

/**
 * Remove stale temporary workspaces left behind by crashed requests.
 *
 * @return void
 */
function gs_storage_cleanup_stale() {
    $tmp = rtrim(sys_get_temp_dir(), '/\\');
    $prefix = 'gsdata-' . substr(sha1(rtrim(GSROOTPATH, '/\\')), 0, 10) . '-';
    $items = @glob($tmp . DIRECTORY_SEPARATOR . $prefix . '*');
    if (!$items) return;
    $cutoff = time() - 7200;
    foreach ($items as $item) {
        if (is_dir($item) && @filemtime($item) < $cutoff) {
            gs_storage_rmtree($item);
        }
    }
}

/**
 * Symlink real files that are not stored in the database into the workspace.
 * This keeps plugin-owned databases and pass-through directories usable.
 *
 * @param string $realDir
 * @param string $wsDir
 * @param string $relDir
 * @param array $baseline
 * @return void
 */
function gs_storage_link_passthrough($realDir, $wsDir, $relDir, $baseline) {
    if (!is_dir($realDir)) return;
    $items = @scandir($realDir);
    if (!$items) return;

    foreach ($items as $item) {
        if ($item === '.' || $item === '..') continue;
        $rel = ($relDir === '' ? '' : $relDir . '/') . $item;
        $src = $realDir . DIRECTORY_SEPARATOR . $item;
        $dst = $wsDir . DIRECTORY_SEPARATOR . $item;

        if (is_link($src)) continue;

        if (is_dir($src)) {
            if (gs_storage_is_passthrough_dir($rel)) {
                if (!file_exists($dst) && !is_link($dst)) {
                    @symlink($src, $dst);
                }
            } else {
                if (!is_dir($dst) && !is_link($dst)) {
                    @mkdir($dst, 0700, true);
                }
                if (is_dir($dst) && !is_link($dst)) {
                    gs_storage_link_passthrough($src, $dst, $rel, $baseline);
                }
            }
            continue;
        }

        if (is_file($src)) {
            // Never link the storage database itself into the workspace.
            if (strpos($rel, 'data/gsdata.sqlite') === 0) continue;
            if (!file_exists($dst) && !is_link($dst)) {
                // If the path is already hydrated from the database, keep it.
                if (isset($baseline[$rel])) continue;
                @symlink($src, $dst);
            }
        }
    }
}

/**
 * Populate a fresh workspace from the database.
 *
 * @param SQLite3 $db
 * @param string $ws
 * @param string $root
 * @return void
 */
function gs_storage_hydrate($db, $ws, $root) {
    global $GS_STORAGE;

    $baseDirs = [
        'data',
        'data/other',
        'data/other/logs',
        'data/pages',
        'data/pages/autosave',
        'data/users',
        'data/posts',
        'backups',
        'backups/pages',
        'backups/other',
        'backups/users',
    ];
    foreach ($baseDirs as $dir) {
        gs_storage_mkdir($ws . '/' . $dir, 0700);
    }

    $baseline = [];
    $res = @$db->query('SELECT path, content FROM objects');
    if ($res) {
        while ($row = $res->fetchArray(SQLITE3_ASSOC)) {
            $rel = ltrim(gs_storage_slash($row['path']), '/');
            if (!gs_storage_is_storable_path($rel)) continue;
            $content = (string) $row['content'];
            $full = $ws . '/' . $rel;
            gs_storage_mkdir(dirname($full), 0700);
            if (@file_put_contents($full, $content) === false) {
                error_log('GetSimple storage: failed to hydrate ' . $rel);
                continue;
            }
            @chmod($full, 0600);
            $baseline[$rel] = hash('sha256', $content);
        }
    }

    $GS_STORAGE['baseline'] = $baseline;

    // Link real pass-through files and plugin-owned databases.
    gs_storage_link_passthrough($root . 'data', $ws . '/data', 'data', $baseline);
    gs_storage_link_passthrough($root . 'backups', $ws . '/backups', 'backups', $baseline);
}

/**
 * Persist a pass-through file created or changed in the workspace back to the
 * real filesystem (e.g. .htaccess or a plugin-created SQLite file).
 *
 * @param string $rel
 * @param string $source
 * @param string $root
 * @return void
 */
function gs_storage_persist_passthrough($rel, $source, $root) {
    if (strpos($rel, 'data/gsdata.sqlite') === 0) return;
    // Uploads/thumbs/cache/zip are symlinked and never reached as regular files.
    $dest = $root . $rel;
    gs_storage_mkdir(dirname($dest), 0755);
    @copy($source, $dest);
}

/**
 * Walk a workspace directory and collect regular files (not symlinks).
 *
 * @param string $dir
 * @param string $ws
 * @param array $files
 * @return void
 */
function gs_storage_collect_workspace_files($dir, $ws, &$files) {
    if (is_link($dir) || !is_dir($dir)) return;
    $items = @scandir($dir);
    if (!$items) return;
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') continue;
        $full = $dir . DIRECTORY_SEPARATOR . $item;
        if (is_link($full)) continue;
        if (is_dir($full)) {
            gs_storage_collect_workspace_files($full, $ws, $files);
        } elseif (is_file($full)) {
            $rel = ltrim(gs_storage_slash(substr($full, strlen($ws))), '/');
            $files[$rel] = $full;
        }
    }
}

/**
 * Store or update one object.
 *
 * @param SQLite3 $db
 * @param string $path
 * @param string $content
 * @return bool
 */
function gs_storage_put_object($db, $path, $content) {
    $stmt = $db->prepare('INSERT INTO objects (path, content, size, sha256, mtime, updated_at)
        VALUES (:path, :content, :size, :sha256, :mtime, :updated_at)
        ON CONFLICT(path) DO UPDATE SET
            content = excluded.content,
            size = excluded.size,
            sha256 = excluded.sha256,
            mtime = excluded.mtime,
            updated_at = excluded.updated_at');
    if (!$stmt) return false;
    $hash = hash('sha256', $content);
    $stmt->bindValue(':path', $path, SQLITE3_TEXT);
    $stmt->bindValue(':content', $content, SQLITE3_BLOB);
    $stmt->bindValue(':size', strlen($content), SQLITE3_INTEGER);
    $stmt->bindValue(':sha256', $hash, SQLITE3_TEXT);
    $stmt->bindValue(':mtime', time(), SQLITE3_INTEGER);
    $stmt->bindValue(':updated_at', time(), SQLITE3_INTEGER);
    return (bool) @$stmt->execute();
}

/**
 * Synchronize workspace changes back to SQLite and remove the workspace.
 * Registered as a shutdown function in SQLite mode.
 *
 * @return void
 */
function gs_storage_shutdown() {
    global $GS_STORAGE;
    if (empty($GS_STORAGE['active']) || !empty($GS_STORAGE['finalized'])) return;
    $GS_STORAGE['finalized'] = true;

    $ws = $GS_STORAGE['workspace'];
    $root = rtrim($GS_STORAGE['root'], '/\\') . DIRECTORY_SEPARATOR;
    $db = $GS_STORAGE['db'];
    $baseline = isset($GS_STORAGE['baseline']) ? $GS_STORAGE['baseline'] : [];

    if (!$ws || !is_dir($ws)) {
        if ($ws) gs_storage_rmtree($ws);
        if ($db) @$db->close();
        return;
    }

    $files = [];
    gs_storage_collect_workspace_files($ws . '/data', $ws, $files);
    gs_storage_collect_workspace_files($ws . '/backups', $ws, $files);

    $ok = true;
    if ($db) {
        try {
            $db->exec('BEGIN IMMEDIATE');
        } catch (Throwable $e) {
            $ok = false;
            error_log('GetSimple storage: cannot start sync transaction: ' . $e->getMessage());
        }
    } else {
        $ok = false;
    }

    $seen = [];
    if ($ok) {
        try {
            foreach ($files as $rel => $full) {
                if (!gs_storage_is_storable_path($rel)) {
                    gs_storage_persist_passthrough($rel, $full, $root);
                    continue;
                }
                $content = @file_get_contents($full);
                if ($content === false) continue;
                $seen[$rel] = true;
                $hash = hash('sha256', $content);
                if (!isset($baseline[$rel]) || $baseline[$rel] !== $hash) {
                    if (!gs_storage_put_object($db, $rel, $content)) {
                        throw new Exception('failed to write object ' . $rel);
                    }
                }
            }

            // Delete objects whose workspace files were removed.
            $toDelete = [];
            foreach ($baseline as $rel => $hash) {
                if (!isset($seen[$rel])) $toDelete[] = $rel;
            }
            if ($toDelete) {
                $stmt = $db->prepare('DELETE FROM objects WHERE path = :path');
                if ($stmt) {
                    foreach ($toDelete as $rel) {
                        $stmt->reset();
                        $stmt->clear();
                        $stmt->bindValue(':path', $rel, SQLITE3_TEXT);
                        @$stmt->execute();
                    }
                }
            }
            $db->exec('COMMIT');
        } catch (Throwable $e) {
            $db->exec('ROLLBACK');
            error_log('GetSimple storage: sync failed: ' . $e->getMessage());
        }
    }

    if ($db && method_exists($db, 'close')) {
        @$db->close();
    }
    $GS_STORAGE['db'] = null;
    gs_storage_rmtree($ws);
    $GS_STORAGE['workspace'] = null;
}

/**
 * Initialize SQLite storage for the current request.
 *
 * @return void
 */
function gs_storage_bootstrap() {
    global $GS_STORAGE;
    $engine = gs_storage_engine();
    $GS_STORAGE['engine'] = $engine;

    if ($engine !== 'sqlite') {
        $GS_STORAGE['active'] = false;
        return;
    }

    if (!gs_storage_sqlite_available()) {
        http_response_code(500);
        die('SQLite3 storage is enabled in gsconfig.php, but the SQLite3 PHP extension is not available.');
    }

    $root = rtrim(GSROOTPATH, '/\\') . DIRECTORY_SEPARATOR;
    $db = gs_storage_open_db();
    if (!$db) {
        http_response_code(500);
        die('Unable to open the GetSimple SQLite database.');
    }

    gs_storage_cleanup_stale();

    $tmp = rtrim(sys_get_temp_dir(), '/\\');
    $ws = $tmp . DIRECTORY_SEPARATOR . 'gsdata-' . substr(sha1($root), 0, 10) . '-' . getmypid() . '-' . uniqid('', true);
    if (!@mkdir($ws, 0700, true)) {
        @$db->close();
        http_response_code(500);
        die('Unable to create a temporary storage workspace.');
    }

    $GS_STORAGE['active'] = true;
    $GS_STORAGE['finalized'] = false;
    $GS_STORAGE['db'] = $db;
    $GS_STORAGE['db_path'] = gs_storage_db_path();
    $GS_STORAGE['root'] = $root;
    $GS_STORAGE['workspace'] = $ws;

    gs_storage_hydrate($db, $ws, $root);
    // Register a launcher so the actual sync runs after shutdown handlers
    // registered later by plugins.
    register_shutdown_function('gs_storage_shutdown_launcher');
}

/**
 * Defer the storage sync until other shutdown functions have finished.
 *
 * @return void
 */
function gs_storage_shutdown_launcher() {
    register_shutdown_function('gs_storage_shutdown');
}

/**
 * Discard the current workspace without writing it back to SQLite.
 * Used when switching back to the XML engine during a request.
 *
 * @return void
 */
function gs_storage_discard_workspace() {
    global $GS_STORAGE;
    if (empty($GS_STORAGE['active'])) return;
    $GS_STORAGE['finalized'] = true;
    $ws = $GS_STORAGE['workspace'];
    $db = $GS_STORAGE['db'];
    if ($ws) gs_storage_rmtree($ws);
    if ($db && method_exists($db, 'close')) @$db->close();
    $GS_STORAGE['db'] = null;
    $GS_STORAGE['workspace'] = null;
    $GS_STORAGE['active'] = false;
}

/**
 * Scan the real filesystem for data files that should be migrated.
 *
 * @param string $dir
 * @param string $root
 * @param array $files
 * @return void
 */
function gs_storage_scan_real_files($dir, $root, &$files) {
    if (is_link($dir) || !is_dir($dir)) return;
    $items = @scandir($dir);
    if (!$items) return;
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') continue;
        $full = $dir . DIRECTORY_SEPARATOR . $item;
        if (is_link($full)) continue;
        $rel = ltrim(gs_storage_slash(substr($full, strlen($root))), '/');
        if (is_dir($full)) {
            if (gs_storage_is_passthrough_dir($rel)) continue;
            gs_storage_scan_real_files($full, $root, $files);
        } elseif (is_file($full)) {
            if (!gs_storage_is_storable_path($rel)) continue;
            $files[$rel] = $full;
        }
    }
}

/**
 * Create a ZIP archive with copies of the files that are about to be migrated.
 *
 * @param array $files rel => full path
 * @param string $root
 * @return string|false archive path relative to site root
 */
function gs_storage_archive_files($files, $root) {
    if (!class_exists('ZipArchive') || empty($files)) return false;
    $zipDir = $root . 'backups' . DIRECTORY_SEPARATOR . 'zip' . DIRECTORY_SEPARATOR;
    gs_storage_mkdir($zipDir, 0755);
    $name = 'pre-sqlite-' . date('Ymd-His') . '.zip';
    $zipPath = $zipDir . $name;
    $zip = new ZipArchive();
    if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) return false;
    foreach ($files as $rel => $full) {
        $zip->addFile($full, $rel);
    }
    if (!$zip->close()) return false;
    return 'backups/zip/' . $name;
}

/**
 * Write the storage engine choice to gsconfig.php.
 *
 * @param string $engine "sqlite" or "xml"
 * @return bool
 */
function gs_storage_write_engine_config($engine) {
    $file = rtrim(GSROOTPATH, '/\\') . DIRECTORY_SEPARATOR . 'gsconfig.php';
    $engine = ($engine === 'sqlite') ? 'sqlite' : 'xml';

    if (file_exists($file)) {
        if (!is_writable($file)) return false;
        $content = @file_get_contents($file);
        if ($content === false) return false;
        // Keep a backup copy of the configuration file.
        $bakDir = rtrim(GSROOTPATH, '/\\') . DIRECTORY_SEPARATOR . 'backups' . DIRECTORY_SEPARATOR . 'gsconfig' . DIRECTORY_SEPARATOR;
        if (@mkdir($bakDir, 0755, true) || is_dir($bakDir)) {
            @copy($file, $bakDir . 'gsconfig.php.' . date('Ymd-His') . '.pre-storage.bak');
        }
    } else {
        $content = "<?php\n/** GetSimple configuration */\nif (basename(\$_SERVER['PHP_SELF']) == 'gsconfig.php') { die('You cannot load this page directly.'); }\n?>\n";
    }

    // Remove any existing GSSTORAGE definition.
    $content = preg_replace('/^[ \t]*define\s*\(\s*[\'"]GSSTORAGE[\'"]\s*,[^;]*\)\s*;[ \t]*\r?\n?/m', '', $content);
    if ($engine === 'sqlite') {
        $line = "define('GSSTORAGE', 'sqlite');\n";
        if (preg_match('/\?>\s*$/', $content)) {
            $content = preg_replace('/\?>\s*$/', $line . "?>\n", $content);
        } else {
            $content = rtrim($content) . "\n" . $line;
        }
    }

    $tmp = $file . '.tmp-' . getmypid();
    if (@file_put_contents($tmp, $content, LOCK_EX) === false) return false;
    @chmod($tmp, file_exists($file) ? (fileperms($file) & 0777) : 0644);
    if (!@rename($tmp, $file)) {
        @unlink($tmp);
        return false;
    }
    if (function_exists('opcache_invalidate')) @opcache_invalidate($file, true);
    return true;
}

/**
 * Export all database objects back to real files and switch to XML storage.
 *
 * @return array
 */
function gs_storage_migrate_to_xml() {
    if (gs_storage_engine() !== 'sqlite') {
        return ['ok' => false, 'error' => 'Site is not using SQLite storage.'];
    }
    $db = gs_storage_open_db();
    if (!$db) return ['ok' => false, 'error' => 'Unable to open SQLite database.'];

    $root = rtrim(GSROOTPATH, '/\\') . DIRECTORY_SEPARATOR;
    $written = [];
    $res = @$db->query('SELECT path, content FROM objects');
    if (!$res) {
        @$db->close();
        return ['ok' => false, 'error' => 'Unable to read objects from database.'];
    }
    while ($row = $res->fetchArray(SQLITE3_ASSOC)) {
        $rel = ltrim(gs_storage_slash($row['path']), '/');
        if (!gs_storage_is_storable_path($rel)) continue;
        $full = $root . $rel;
        gs_storage_mkdir(dirname($full), 0755);
        if (@file_put_contents($full, $row['content']) === false) {
            @$db->close();
            return ['ok' => false, 'error' => 'Unable to write file: ' . $rel];
        }
        @chmod($full, 0644);
        $written[] = $rel;
    }
    @$db->close();

    if (!gs_storage_write_engine_config('xml')) {
        return ['ok' => false, 'error' => 'Unable to update gsconfig.php.'];
    }

    gs_storage_discard_workspace();
    return ['ok' => true, 'files' => count($written)];
}

/**
 * Migrate all existing XML/data files into SQLite and enable SQLite storage.
 *
 * @return array
 */
function gs_storage_migrate_to_sqlite() {
    if (gs_storage_engine() === 'sqlite') {
        return ['ok' => false, 'error' => 'Site is already using SQLite storage.'];
    }
    if (!gs_storage_sqlite_available()) {
        return ['ok' => false, 'error' => 'The SQLite3 PHP extension is not available.'];
    }

    $root = rtrim(GSROOTPATH, '/\\') . DIRECTORY_SEPARATOR;
    $files = [];
    gs_storage_scan_real_files($root . 'data', $root, $files);
    foreach (['backups/pages', 'backups/other', 'backups/users'] as $sub) {
        gs_storage_scan_real_files($root . $sub, $root, $files);
    }

    $db = gs_storage_open_db();
    if (!$db) {
        return ['ok' => false, 'error' => 'Unable to create or open the SQLite database.'];
    }

    // Build a compatible archive before touching any file.
    $archive = gs_storage_archive_files($files, $root);

    $imported = 0;
    try {
        $db->exec('BEGIN IMMEDIATE');
        $db->exec('DELETE FROM objects');

        $stmt = $db->prepare('INSERT INTO objects (path, content, size, sha256, mtime, updated_at)
            VALUES (:path, :content, :size, :sha256, :mtime, :updated_at)');
        if (!$stmt) throw new Exception('cannot prepare insert statement');

        foreach ($files as $rel => $full) {
            $content = @file_get_contents($full);
            if ($content === false) throw new Exception('cannot read ' . $rel);
            $hash = hash('sha256', $content);
            $stmt->reset();
            $stmt->clear();
            $stmt->bindValue(':path', $rel, SQLITE3_TEXT);
            $stmt->bindValue(':content', $content, SQLITE3_BLOB);
            $stmt->bindValue(':size', strlen($content), SQLITE3_INTEGER);
            $stmt->bindValue(':sha256', $hash, SQLITE3_TEXT);
            $stmt->bindValue(':mtime', @filemtime($full) ?: time(), SQLITE3_INTEGER);
            $stmt->bindValue(':updated_at', time(), SQLITE3_INTEGER);
            if (!@$stmt->execute()) throw new Exception('cannot insert ' . $rel);
            $imported++;
        }

        // Verify the number of objects in the transaction.
        $countRes = $db->querySingle('SELECT COUNT(*) FROM objects');
        if ((int) $countRes !== $imported) {
            throw new Exception('object count verification failed');
        }

        $db->exec('COMMIT');
    } catch (Throwable $e) {
        @$db->exec('ROLLBACK');
        @$db->close();
        return ['ok' => false, 'error' => 'Migration failed: ' . $e->getMessage()];
    }
    @$db->close();

    if (!gs_storage_write_engine_config('sqlite')) {
        // Leave files untouched; the database can be reused by a later attempt.
        return ['ok' => false, 'error' => 'Unable to update gsconfig.php. Make sure the file is writable.'];
    }

    // Remove migrated files from active storage. Keep excluded files intact.
    $deleted = 0;
    $failed = [];
    foreach ($files as $rel => $full) {
        if (@unlink($full)) $deleted++;
        else $failed[] = $rel;
    }

    // Remove now-empty managed directories (but keep the base directory tree).
    $baseKeep = ['data', 'data/other', 'data/pages', 'data/pages/autosave', 'data/users', 'backups/pages', 'backups/other', 'backups/users'];
    $allDirs = [];
    foreach (array_keys($files) as $rel) {
        $d = dirname($rel);
        while ($d !== '.' && $d !== '' && (strpos($d, 'data/') === 0 || strpos($d, 'backups/') === 0)) {
            $allDirs[$d] = true;
            $d = dirname($d);
        }
    }
    $dirs = array_keys($allDirs);
    usort($dirs, function($a, $b) { return strlen($b) - strlen($a); });
    foreach ($dirs as $rel) {
        if (in_array($rel, $baseKeep, true)) continue;
        @rmdir($root . $rel);
    }

    return [
        'ok' => true,
        'files' => $imported,
        'deleted' => $deleted,
        'failed' => $failed,
        'archive' => $archive,
    ];
}
