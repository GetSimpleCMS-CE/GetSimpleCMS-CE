<?php
/**
 * Secure plugin catalog, installer and uninstaller.
 *
 * @package SimplePress
 */

if (!defined('IN_GS')) {
    die('You cannot load this file directly.');
}

if (!function_exists('sp_plugin_hosts')) {
    function sp_plugin_hosts()
    {
        return ['github.com', 'codeload.github.com', 'api.github.com', 'raw.githubusercontent.com', 'objects.githubusercontent.com', 'github-releases.githubusercontent.com', 'getsimple-ce.ovh', 'www.getsimple-ce.ovh'];
    }
}

if (!function_exists('sp_plugin_normalize_url')) {
    function sp_plugin_normalize_url($url)
    {
        $url = trim((string) $url);
        $parts = parse_url($url);
        if (!is_array($parts) || empty($parts['host'])) {
            return $url;
        }
        $host = strtolower((string) $parts['host']);
        if ($host !== 'github.com') {
            return $url;
        }
        $segments = array_values(array_filter(explode('/', trim((string) ($parts['path'] ?? ''), '/')), 'strlen'));
        if (count($segments) < 2) {
            return $url;
        }
        $owner = $segments[0];
        $repo = preg_replace('/\.git$/i', '', $segments[1]);
        if (!preg_match('/^[A-Za-z0-9_.\-]+$/', $owner) || !preg_match('/^[A-Za-z0-9_.\-]+$/', $repo)) {
            return $url;
        }
        if (count($segments) > 2) {
            if ($segments[2] === 'tree' && !empty($segments[3])) {
                $branch = implode('/', array_slice($segments, 3));
                return 'https://github.com/' . $owner . '/' . $repo . '/archive/refs/heads/' . $branch . '.zip';
            }
            return $url;
        }
        return 'https://github.com/' . $owner . '/' . $repo . '/archive/refs/heads/main.zip';
    }
}

if (!function_exists('sp_plugin_detect_main')) {
    function sp_plugin_detect_main($dir)
    {
        $fallback = null;
        foreach ((array) @scandir($dir) as $item) {
            if ($item === '.' || $item === '..') { continue; }
            $path = rtrim($dir, '/\\') . '/' . $item;
            if (!is_file($path) || is_link($path) || strtolower(pathinfo($item, PATHINFO_EXTENSION)) !== 'php') {
                continue;
            }
            $head = (string) @file_get_contents($path, false, null, 0, 16384);
            if (preg_match('/register_plugin\s*\(/', $head) || preg_match('/\*\s*Plugin Name\s*:/i', $head)) {
                return $path;
            }
            if ($fallback === null && strtolower($item) !== 'index.php') {
                $fallback = $path;
            }
        }
        return $fallback;
    }
}

if (!function_exists('sp_plugin_should_skip')) {
    function sp_plugin_should_skip($item)
    {
        $item = strtolower((string) $item);
        if (in_array($item, [
            '.git', '.github', '.gitignore', '.gitattributes', '.editorconfig',
            '.idea', '.vscode', '__macosx', '.ds_store', 'thumbs.db',
            'composer.json', 'composer.lock', 'package.json', 'package-lock.json',
            'yarn.lock', 'phpunit.xml', 'phpunit.xml.dist', '.travis.yml', '.gitlab-ci.yml',
        ], true)) {
            return true;
        }
        return (bool) preg_match('/^(readme|license|licence|changelog|copying|contributing|code_of_conduct)(\..*)?$/i', $item);
    }
}

if (!function_exists('sp_plugin_catalog')) {
    function sp_plugin_catalog()
    {
        $cache = GSCACHEPATH . 'simplepress_plugin_catalog.json';
        if (is_file($cache) && filemtime($cache) > time() - 21600) {
            $data = sp_read_json($cache, []);
            if (is_array($data) && !empty($data)) {
                return $data;
            }
        }
        $url = 'https://getsimplecms-ce-plugins.github.io/db.json';
        $raw = false;
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
            curl_setopt($ch, CURLOPT_MAXREDIRS, 3);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 8);
            curl_setopt($ch, CURLOPT_TIMEOUT, 20);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
            curl_setopt($ch, CURLOPT_USERAGENT, 'SimplePress/' . SP_VERSION);
            curl_setopt($ch, CURLOPT_MAXFILESIZE, 5 * 1024 * 1024);
            $raw = curl_exec($ch);
            curl_close($ch);
        } else {
            $ctx = stream_context_create(['http' => ['timeout' => 20, 'follow_location' => 0, 'user_agent' => 'SimplePress/' . SP_VERSION], 'ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
            $raw = @file_get_contents($url, false, $ctx, 0, 5 * 1024 * 1024);
        }
        $data = is_string($raw) ? json_decode($raw, true) : null;
        if (is_array($data)) {
            sp_write_json($cache, $data);
            return $data;
        }
        return [];
    }
}

if (!function_exists('sp_plugin_fetch')) {
    function sp_plugin_fetch($url, $target)
    {
        if (function_exists('curl_init')) {
            $fp = @fopen($target, 'wb');
            if (!$fp) {
                return [false, wp_i18n('REPO_ERR_TMP', 'Cannot write temporary file.')];
            }
            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_FILE, $fp);
            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
            curl_setopt($ch, CURLOPT_MAXREDIRS, 3);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 15);
            curl_setopt($ch, CURLOPT_TIMEOUT, 120);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
            curl_setopt($ch, CURLOPT_MAXFILESIZE, 50 * 1024 * 1024);
            curl_setopt($ch, CURLOPT_USERAGENT, 'SimplePress/' . SP_VERSION);
            $ok = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $effective = (string) curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
            curl_close($ch);
            fclose($fp);
            if (!$ok || $status < 200 || $status >= 300) {
                @unlink($target);
                return [false, wp_i18n('REPO_ERR_DOWNLOAD', 'Could not download the archive.')];
            }
            $host = strtolower((string) parse_url($effective, PHP_URL_HOST));
            if (!in_array($host, sp_plugin_hosts(), true)) {
                @unlink($target);
                return [false, wp_i18n('REPO_ERR_REDIRECT', 'Redirect to a disallowed host.')];
            }
            if (filesize($target) > 50 * 1024 * 1024) {
                @unlink($target);
                return [false, wp_i18n('REPO_ERR_TOO_LARGE', 'Archive is too large.')];
            }
            return [true, ''];
        }
        $ctx = stream_context_create(['http' => ['timeout' => 120, 'follow_location' => 0, 'user_agent' => 'SimplePress/' . SP_VERSION], 'ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
        $data = @file_get_contents($url, false, $ctx, 0, 50 * 1024 * 1024 + 1);
        if ($data === false || strlen($data) > 50 * 1024 * 1024) {
            return [false, wp_i18n('REPO_ERR_DOWNLOAD', 'Could not download the archive.')];
        }
        return sp_write_file($target, $data, 0640) ? [true, ''] : [false, wp_i18n('REPO_ERR_WRITE', 'Cannot save the archive.')];
    }
}

if (!function_exists('sp_plugin_contains_php')) {
    function sp_plugin_contains_php($dir)
    {
        foreach ((array) @scandir($dir) as $item) {
            if ($item === '.' || $item === '..') { continue; }
            $path = $dir . '/' . $item;
            if (is_link($path)) { continue; }
            if (is_file($path) && strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'php') { return true; }
            if (is_dir($path) && sp_plugin_contains_php($path)) { return true; }
        }
        return false;
    }
}

if (!function_exists('sp_plugin_copy')) {
    function sp_plugin_copy($source, $destination, $skipTop = false)
    {
        $base = realpath($destination);
        if ($base === false) { return false; }
        $ok = true;
        foreach ((array) @scandir($source) as $item) {
            if ($item === '.' || $item === '..') { continue; }
            if ($skipTop && sp_plugin_should_skip($item)) { continue; }
            $src = $source . '/' . $item;
            $dst = rtrim($destination, '/\\') . '/' . $item;
            if (is_link($src)) { continue; }
            if (is_dir($src)) {
                if (!is_dir($dst) && !@mkdir($dst, 0755, true)) { $ok = false; continue; }
                if (!sp_path_within($dst, $base, true) || !sp_plugin_copy($src, $dst)) { $ok = false; }
            } elseif (is_file($src)) {
                if (!sp_path_within($dst, $base, false) || !@copy($src, $dst)) { $ok = false; }
                else { @chmod($dst, 0644); }
            }
        }
        return $ok;
    }
}

if (!function_exists('sp_install_plugin_zip')) {
    function sp_install_plugin_zip($url)
    {
        $url = sp_url($url, false);
        if (!$url || stripos($url, 'https://') !== 0) {
            return [false, wp_i18n('REPO_ERR_HTTPS', 'Enter a valid HTTPS address.')];
        }
        $normalized = sp_plugin_normalize_url($url);
        $candidates = [$normalized];
        if ($normalized !== $url && preg_match('#/archive/refs/heads/main\.zip$#', $normalized)) {
            $candidates[] = preg_replace('#/main\.zip$#', '/master.zip', $normalized);
        }
        foreach ($candidates as $candidate) {
            $host = strtolower((string) parse_url($candidate, PHP_URL_HOST));
            if (!in_array($host, sp_plugin_hosts(), true)) {
                return [false, wp_i18n('REPO_ERR_HOST', 'This host is not allowed.')];
            }
        }
        if (!class_exists('ZipArchive')) {
            return [false, wp_i18n('REPO_ERR_ZIP', 'ZIP extension is not available.')];
        }
        $tmpRoot = sp_storage_dir() . '/tmp';
        sp_private_dir($tmpRoot);
        $zipFile = $tmpRoot . '/download-' . bin2hex(random_bytes(8)) . '.zip';
        $fetched = [false, wp_i18n('REPO_ERR_DOWNLOAD', 'Could not download the archive.')];
        foreach ($candidates as $candidate) {
            $fetched = sp_plugin_fetch($candidate, $zipFile);
            if ($fetched[0]) {
                $url = $candidate;
                break;
            }
            @unlink($zipFile);
        }
        if (!$fetched[0]) {
            @unlink($zipFile);
            return $fetched;
        }
        $extract = $tmpRoot . '/extract-' . bin2hex(random_bytes(8));
        @mkdir($extract, 0755, true);
        $zip = new ZipArchive();
        if ($zip->open($zipFile) !== true) {
            @unlink($zipFile);
            sp_security_delete_tree($extract, $tmpRoot);
            return [false, wp_i18n('REPO_ERR_OPEN', 'Cannot open ZIP archive.')];
        }
        $total = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            $name = str_replace('\\', '/', (string) ($stat['name'] ?? ''));
            $mode = (int) (($stat['external_attr'] ?? 0) >> 16) & 0170000;
            if ($name === '' || $name[0] === '/' || strpos($name, "\0") !== false || preg_match('#(^|/)\.\.(/|$)#', $name) || $mode === 0120000) {
                $zip->close();
                @unlink($zipFile);
                sp_security_delete_tree($extract, $tmpRoot);
                return [false, wp_i18n('REPO_ERR_DANGEROUS', 'Archive contains dangerous entries.')];
            }
            $total += (int) ($stat['size'] ?? 0);
            if ($total > 100 * 1024 * 1024 || $zip->numFiles > 3000) {
                $zip->close();
                @unlink($zipFile);
                sp_security_delete_tree($extract, $tmpRoot);
                return [false, wp_i18n('REPO_ERR_TOO_LARGE', 'Archive is too large.')];
            }
        }
        if (!$zip->extractTo($extract)) {
            $zip->close();
            @unlink($zipFile);
            sp_security_delete_tree($extract, $tmpRoot);
            return [false, wp_i18n('REPO_ERR_EXTRACT', 'Could not extract the archive.')];
        }
        $zip->close();
        @unlink($zipFile);
        $items = array_values(array_filter((array) @scandir($extract), function ($v) { return $v !== '.' && $v !== '..'; }));
        $source = $extract;
        if (count($items) === 1 && is_dir($extract . '/' . $items[0])) {
            $source = $extract . '/' . $items[0];
        }
        $mainFile = sp_plugin_detect_main($source);
        if ($mainFile === null) {
            foreach ((array) @scandir($source) as $item) {
                if ($item === '.' || $item === '..') { continue; }
                $candidate = rtrim($source, '/\\') . '/' . $item;
                if (!is_dir($candidate) || is_link($candidate)) { continue; }
                $nestedMain = sp_plugin_detect_main($candidate);
                if ($nestedMain !== null) {
                    $source = $candidate;
                    $mainFile = $nestedMain;
                    break;
                }
            }
        }
        if ($mainFile === null) {
            sp_security_delete_tree($extract, $tmpRoot);
            return [false, wp_i18n('REPO_ERR_NO_MAIN', 'Archive does not contain a main plugin file.')];
        }
        $pluginId = basename($mainFile, '.php');
        if (!preg_match('/^[A-Za-z0-9_\-]+$/', (string) $pluginId) || strtolower($pluginId) === 'simplepress') {
            sp_security_delete_tree($extract, $tmpRoot);
            return [false, wp_i18n('REPO_ERR_BAD_PLUGIN', 'Archive does not contain a valid plugin.')];
        }
        foreach ((array) @scandir($source) as $item) {
            if ($item === '.' || $item === '..') { continue; }
            if (strtolower($item) === 'simplepress' || strtolower($item) === 'simplepress.php') {
                sp_security_delete_tree($extract, $tmpRoot);
                return [false, wp_i18n('REPO_ERR_OVERWRITE', 'Archive tries to overwrite SimplePress.')];
            }
        }
        $ok = sp_plugin_copy($source, GSPLUGINPATH, true);
        sp_security_delete_tree($extract, $tmpRoot);
        if (!$ok) {
            return [false, wp_i18n('REPO_ERR_COPY', 'Could not copy plugin files.')];
        }
        sp_log('plugin_install', $pluginId . ' ' . $url);
        return [true, sprintf(wp_i18n('REPO_INSTALL_SUCCESS', 'Plugin %s installed.'), $pluginId)];
    }
}

if (!function_exists('sp_security_delete_tree')) {
    function sp_security_delete_tree($path, $base)
    {
        $path = rtrim($path, '/\\');
        $base = rtrim($base, '/\\');
        if ($path === '' || $base === '' || realpath($path) === realpath($base) || !sp_path_within($path, $base, true)) {
            return false;
        }
        if (is_link($path) || is_file($path)) { return @unlink($path); }
        if (is_dir($path)) {
            foreach ((array) @scandir($path) as $item) {
                if ($item === '.' || $item === '..') { continue; }
                sp_security_delete_tree($path . '/' . $item, $base);
            }
            return @rmdir($path);
        }
        return false;
    }
}

if (!function_exists('sp_uninstall_plugin')) {
    function sp_uninstall_plugin($id)
    {
        $id = (string) $id;
        if (!preg_match('/^[A-Za-z0-9_\-]+$/', $id) || $id === 'simplepress') {
            return [false, wp_i18n('REPO_ERR_BAD_NAME', 'Invalid plugin name.')];
        }
        $root = realpath(GSPLUGINPATH);
        if ($root === false) { return [false, wp_i18n('REPO_ERR_NO_PLUGIN_DIR', 'Cannot determine the plugins directory.')]; }
        $did = false;
        $dir = GSPLUGINPATH . $id;
        if (is_dir($dir) && sp_path_within($dir, $root, true)) {
            $did = sp_security_delete_tree($dir, $root) || $did;
        }
        $file = GSPLUGINPATH . $id . '.php';
        if (is_file($file) && sp_path_within($file, $root, true)) {
            $did = @unlink($file) || $did;
        }
        if (!$did) { return [false, wp_i18n('REPO_UNINSTALL_ERROR', 'Plugin not found.')]; }
        sp_log('plugin_uninstall', $id);
        return [true, sprintf(wp_i18n('REPO_UNINSTALL_SUCCESS', 'Plugin %s removed.'), $id)];
    }
}

if (!function_exists('wp_simple_handle_repo_actions')) {
    function wp_simple_handle_repo_actions()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            return;
        }
        if (isset($_POST['sp_install_plugin'])) {
            sp_require_post('install_plugin');
            $result = sp_install_plugin_zip((string) ($_POST['url'] ?? ''));
            sp_redirect(sp_admin_url('plugin-repo', $result[0] ? 'saved=install' : 'error=' . rawurlencode($result[1])));
        }
        if (isset($_POST['sp_uninstall_plugin'])) {
            sp_require_post('uninstall_plugin');
            $result = sp_uninstall_plugin((string) ($_POST['plugin'] ?? ''));
            sp_redirect(sp_admin_url('plugin-repo', $result[0] ? 'saved=uninstall' : 'error=' . rawurlencode($result[1])));
        }
    }
}

if (!function_exists('wp_simple_plugin_repo_view')) {
    function wp_simple_plugin_repo_view()
    {
        sp_require_admin();
        wp_simple_handle_repo_actions();
        $catalog = sp_plugin_catalog();
        $installed = [];
        foreach (glob(GSPLUGINPATH . '*.php') as $file) {
            $id = basename($file, '.php');
            if ($id === 'index' || $id === 'simplepress') { continue; }
            $head = (string) @file_get_contents($file, false, null, 0, 8192);
            if (strpos($head, 'register_plugin') === false) { continue; }
            $installed[$id] = isset($GLOBALS['plugin_info'][$id]['name']) ? $GLOBALS['plugin_info'][$id]['name'] : $id;
        }
        ?>
        <div class="wrap">
            <?php wp_simple_render_subtabs(); ?>
            <h2><?php echo sp_e(wp_i18n('REPO_TITLE', 'Plugins')); ?></h2>
            <?php if (isset($_GET['saved'])): ?><div class="notice notice-success"><p><?php echo sp_e(wp_i18n('REPO_SUCCESS', 'Operation completed successfully.')); ?></p></div><?php endif; ?>
            <?php if (isset($_GET['error'])): ?><div class="notice notice-error"><p><?php echo sp_e((string) $_GET['error']); ?></p></div><?php endif; ?>
            <div class="postbox"><div class="postbox-header"><h2><?php echo sp_e(wp_i18n('REPO_INSTALL_ZIP', 'Install from ZIP archive')); ?></h2></div><div class="inside">
                <form method="post" action="<?php echo sp_e(sp_admin_url('plugin-repo')); ?>">
                    <?php sp_nonce_field('install_plugin'); ?>
                    <input type="hidden" name="sp_install_plugin" value="1">
                    <input type="url" class="large-text" name="url" placeholder="https://github.com/..." required>
                    <p class="description"><?php echo sp_e(wp_i18n('REPO_ALLOWED_HOSTS', 'Allowed hosts: GitHub and getsimple-ce.ovh (HTTPS only).')); ?></p>
                    <p><button type="submit" class="button button-primary"><?php echo sp_e(wp_i18n('REPO_INSTALL', 'Install')); ?></button></p>
                </form>
            </div></div>
            <?php if (!empty($catalog)): ?>
            <div class="postbox"><div class="postbox-header"><h2><?php echo sp_e(wp_i18n('REPO_CATALOG', 'GetSimple CE catalog')); ?></h2></div><div class="inside">
                <input type="search" id="sp-catalog-search" class="regular-text" placeholder="<?php echo sp_e(wp_i18n('REPO_SEARCH', 'Search plugins...')); ?>">
                <div class="sp-catalog" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:12px;margin-top:12px">
                    <?php foreach ($catalog as $item): if (!is_array($item)) { continue; } ?>
                    <?php
                    $repoUrl = !empty($item['repo']) ? (sp_url($item['repo'], false) ?: '') : '';
                    $wikiUrl = !empty($item['wiki']) ? (sp_url($item['wiki'], false) ?: '') : '';
                    ?>
                    <div class="postbox sp-catalog-item" style="margin:0;padding:12px;display:flex;flex-direction:column;justify-content:space-between" data-search="<?php echo sp_e(strtolower(($item['name'] ?? '') . ' ' . ($item['info'] ?? '') . ' ' . ($item['tags'] ?? ''))); ?>">
                        <div>
                            <strong><?php echo sp_e($item['name'] ?? ''); ?></strong>
                            <p style="font-size:12px"><?php echo sp_e($item['info'] ?? ''); ?></p>
                        </div>
                        <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;margin-top:8px">
                            <form method="post" action="<?php echo sp_e(sp_admin_url('plugin-repo')); ?>" style="margin:0">
                                <?php sp_nonce_field('install_plugin'); ?>
                                <input type="hidden" name="sp_install_plugin" value="1">
                                <input type="hidden" name="url" value="<?php echo sp_e($item['url'] ?? ''); ?>">
                                <button type="submit" class="button"><?php echo sp_e(wp_i18n('REPO_INSTALL', 'Install')); ?></button>
                            </form>
                            <?php if ($repoUrl !== '' || $wikiUrl !== ''): ?>
                            <div style="display:inline-flex;align-items:center;gap:8px">
                                <?php if ($repoUrl !== ''): ?>
                                <a title="Repo" href="<?php echo sp_e($repoUrl); ?>" target="_blank" rel="noopener noreferrer" style="display:inline-flex;align-items:center;color:currentColor"><svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" fill-rule="evenodd" d="M12 0C5.37 0 0 5.37 0 12c0 5.31 3.435 9.795 8.205 11.385c.6.105.825-.255.825-.57c0-.285-.015-1.23-.015-2.235c-3.015.555-3.795-.735-4.035-1.41c-.135-.345-.72-1.41-1.23-1.695c-.42-.225-1.02-.78-.015-.795c.945-.015 1.62.87 1.845 1.23c1.08 1.815 2.805 1.305 3.495.99c.105-.78.42-1.305.765-1.605c-2.67-.3-5.46-1.335-5.46-5.925c0-1.305.465-2.385 1.23-3.225c-.12-.3-.54-1.53.12-3.18c0 0 1.005-.315 3.3 1.23c.96-.27 1.98-.405 3-.405s2.04.135 3 .405c2.295-1.56 3.3-1.23 3.3-1.23c.66 1.65.24 2.88.12 3.18c.765.84 1.23 1.905 1.23 3.225c0 4.605-2.805 5.625-5.475 5.925c.435.375.81 1.095.81 2.22c0 1.605-.015 2.895-.015 3.3c0 .315.225.69.825.57A12.02 12.02 0 0 0 24 12c0-6.63-5.37-12-12-12" clip-rule="evenodd"/></svg></a>
                                <?php endif; ?>
                                <?php if ($wikiUrl !== ''): ?>
                                <a title="Wiki" href="<?php echo sp_e($wikiUrl); ?>" target="_blank" rel="noopener noreferrer" style="display:inline-flex;align-items:center"><svg xmlns="http://www.w3.org/2000/svg" width="17" height="17" viewBox="0 0 48 48" aria-hidden="true"><circle cx="24" cy="24" r="21" fill="#2196f3"/><path fill="#fff" d="M22 22h4v11h-4z"/><circle cx="24" cy="16.5" r="2.5" fill="#fff"/></svg></a>
                                <?php endif; ?>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div></div>
            <script>(function(){var i=document.getElementById("sp-catalog-search");if(!i)return;i.addEventListener("input",function(){var q=this.value.toLowerCase();document.querySelectorAll(".sp-catalog-item").forEach(function(el){el.style.display=el.dataset.search.indexOf(q)!==-1?"":"none";});});})();</script>
            <?php endif; ?>
            <div class="postbox"><div class="postbox-header"><h2><?php echo sp_e(wp_i18n('REPO_INSTALLED', 'Installed plugins')); ?></h2></div><div class="inside">
                <table class="widefat striped">
                    <thead><tr><th><?php echo sp_e(wp_i18n('REPO_PLUGIN', 'Plugin')); ?></th><th><?php echo sp_e(wp_i18n('REPO_ACTIONS', 'Actions')); ?></th></tr></thead><tbody>
                    <?php foreach ($installed as $id => $name): ?>
                    <tr><td><strong><?php echo sp_e($name); ?></strong> <code><?php echo sp_e($id); ?></code></td><td>
                        <form method="post" action="<?php echo sp_e(sp_admin_url('plugin-repo')); ?>" style="display:inline" onsubmit="return confirm(<?php echo sp_e(sp_js(wp_i18n('REPO_UNINSTALL_CONFIRM', 'Remove this plugin?'))); ?>);">
                            <?php sp_nonce_field('uninstall_plugin'); ?>
                            <input type="hidden" name="sp_uninstall_plugin" value="1">
                            <input type="hidden" name="plugin" value="<?php echo sp_e($id); ?>">
                            <button type="submit" class="button button-link-delete"><?php echo sp_e(wp_i18n('REPO_UNINSTALL', 'Uninstall')); ?></button>
                        </form>
                    </td></tr>
                    <?php endforeach; ?>
                    <?php if (empty($installed)): ?><tr><td colspan="2"><?php echo sp_e(wp_i18n('REPO_NO_PLUGINS', 'No plugins.')); ?></td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div></div>
        </div>
        <?php
    }
}
