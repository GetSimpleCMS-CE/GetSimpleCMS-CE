<?php
/**
 * gsconfig.php editor and developer switches.
 *
 * @package SimplePress
 */

if (!defined('IN_GS')) {
    die('You cannot load this file directly.');
}

if (!function_exists('wp_simple_handle_tools_actions')) {
    function wp_simple_handle_tools_actions()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            return;
        }
        if (isset($_POST['sp_save_gsconfig'])) {
            sp_require_post('save_gsconfig');
            if (wp_simple_get_setting('developer_code', '1') !== '1') {
                sp_redirect(sp_admin_url('tools', 'error=disabled'));
            }
            $content = (string) ($_POST['content'] ?? '');
            if (strlen($content) > 500000 || trim($content) === '') {
                sp_redirect(sp_admin_url('tools', 'error=invalid'));
            }
            $file = GSROOTPATH . 'gsconfig.php';
            $backupDir = sp_storage_dir() . '/backups/gsconfig';
            sp_private_dir($backupDir);
            if (is_file($file)) {
                @copy($file, $backupDir . '/gsconfig-' . date('Ymd-His') . '.php');
            }
            if (sp_write_file($file, $content, 0644)) {
                sp_log('gsconfig_save', 'gsconfig.php');
                sp_redirect(sp_admin_url('tools', 'saved=config'));
            }
            sp_redirect(sp_admin_url('tools', 'error=write'));
        }
        if (isset($_POST['sp_save_developer'])) {
            sp_require_post('save_developer');
            wp_simple_save_setting('developer_code', !empty($_POST['developer_code']) ? '1' : '0');
            sp_redirect(sp_admin_url('tools', 'saved=developer'));
        }
    }
}

if (!function_exists('wp_simple_tools_view')) {
    function wp_simple_tools_view()
    {
        sp_require_admin();
        wp_simple_handle_tools_actions();
        $config = is_file(GSROOTPATH . 'gsconfig.php') ? (string) @file_get_contents(GSROOTPATH . 'gsconfig.php') : '';
        $codeAllowed = wp_simple_get_setting('developer_code', '1') === '1';
        global $SITEURL, $GSADMIN, $CMTHEME;
        $adminSlug = defined('GSADMIN') ? GSADMIN : (!empty($GSADMIN) ? $GSADMIN : 'admin');
        $cmBase = rtrim((string) $SITEURL, '/') . '/' . trim($adminSlug, '/') . '/template/js/codemirror/';
        $cmTheme = defined('GSCMTHEME') ? (string) constant('GSCMTHEME') : (!empty($CMTHEME) ? (string) $CMTHEME : 'blackboard');
        $cmScripts = ['codemirror.min.js', 'xml.min.js', 'javascript.min.js', 'css.min.js', 'htmlmixed.min.js', 'clike.min.js', 'php.min.js', 'matchbrackets.min.js', 'comment.min.js'];
        ?>
        <div class="wrap">
            <?php wp_simple_render_subtabs(); ?>
            <h2><?php echo sp_e(wp_i18n('TAB_TOOLS', 'Tools')); ?></h2>
            <?php if (isset($_GET['saved'])): ?><div class="notice notice-success"><p><?php echo sp_e(wp_i18n('GSCONFIG_SAVED', 'Settings saved.')); ?></p></div><?php endif; ?>
            <?php if (isset($_GET['error'])): ?><div class="notice notice-error"><p><?php echo sp_e(wp_i18n('GSCONFIG_ERROR', 'Operation failed.')); ?></p></div><?php endif; ?>
            <div class="postbox"><div class="postbox-header"><h2><?php echo sp_e(wp_i18n('GSCONFIG_SECURITY', 'Developer feature security')); ?></h2></div><div class="inside">
                <form method="post" action="<?php echo sp_e(sp_admin_url('tools')); ?>">
                    <?php sp_nonce_field('save_developer'); ?>
                    <input type="hidden" name="sp_save_developer" value="1">
                    <label><input type="checkbox" name="developer_code" value="1" <?php echo $codeAllowed ? 'checked' : ''; ?>> <?php echo sp_e(wp_i18n('GSCONFIG_ALLOW', 'Allow custom header/footer code and gsconfig.php editing')); ?></label>
                    <p><button type="submit" class="button button-primary"><?php echo sp_e(wp_i18n('SAVE', 'Save changes')); ?></button></p>
                </form>
            </div></div>
            <?php if ($codeAllowed): ?>
            <link rel="stylesheet" href="<?php echo sp_e($cmBase . 'codemirror.min.css'); ?>">
            <?php if (is_file(GSADMINPATH . 'template/js/codemirror/' . $cmTheme . '.min.css')): ?>
            <link rel="stylesheet" href="<?php echo sp_e($cmBase . $cmTheme . '.min.css'); ?>">
            <?php else: ?>
            <link rel="stylesheet" href="<?php echo sp_e($cmBase . 'blackboard.min.css'); ?>">
            <?php endif; ?>
            <?php foreach ($cmScripts as $cmFile): ?>
                <?php if (is_file(GSADMINPATH . 'template/js/codemirror/' . $cmFile)): ?>
                <script src="<?php echo sp_e($cmBase . $cmFile); ?>"></script>
                <?php endif; ?>
            <?php endforeach; ?>
            <style>
                #sp-gsconfig-form .CodeMirror {
                    font-size: 14px;
                    width: 100%;
                    height: 500px;
                    border: 1px solid var(--wp-border);
                    border-radius: 4px;
                    margin-bottom: 12px;
                }
            </style>
            <div class="postbox"><div class="postbox-header"><h2>gsconfig.php</h2></div><div class="inside">
                <p class="description"><?php echo sp_e(wp_i18n('GSCONFIG_BACKUP', 'A backup is created in a protected directory before every save.')); ?></p>
                <form id="sp-gsconfig-form" method="post" action="<?php echo sp_e(sp_admin_url('tools')); ?>">
                    <?php sp_nonce_field('save_gsconfig'); ?>
                    <input type="hidden" name="sp_save_gsconfig" value="1">
                    <textarea id="sp-gsconfig-textarea" name="content" rows="22" class="large-text code" wrap="off"><?php echo sp_e($config); ?></textarea>
                    <p><button type="submit" id="sp-gsconfig-save-btn" class="button button-primary"><?php echo sp_e(wp_i18n('GSCONFIG_SAVE', 'Save settings')); ?></button></p>
                </form>
            </div></div>
            <script>
            (function() {
                var textarea = document.getElementById("sp-gsconfig-textarea");
                var form = document.getElementById("sp-gsconfig-form");
                var saveBtn = document.getElementById("sp-gsconfig-save-btn");
                var cmEditor = null;

                function initEditor() {
                    if (!textarea || textarea.dataset.spCm || typeof CodeMirror === "undefined") {
                        return;
                    }
                    textarea.dataset.spCm = "1";
                    cmEditor = CodeMirror.fromTextArea(textarea, {
                        theme: <?php echo json_encode($cmTheme); ?>,
                        lineNumbers: true,
                        matchBrackets: true,
                        indentUnit: 4,
                        indentWithTabs: true,
                        lineWrapping: false,
                        mode: "application/x-httpd-php"
                    });
                    cmEditor.on("change", function() {
                        textarea.value = cmEditor.getValue();
                    });
                    if (form) {
                        form.addEventListener("submit", function() {
                            if (cmEditor) {
                                textarea.value = cmEditor.getValue();
                            }
                        });
                    }
                }

                if (document.readyState === "loading") {
                    document.addEventListener("DOMContentLoaded", initEditor);
                } else {
                    initEditor();
                }

                document.addEventListener("keydown", function(e) {
                    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === "s") {
                        if (form && saveBtn) {
                            e.preventDefault();
                            if (cmEditor) {
                                textarea.value = cmEditor.getValue();
                            }
                            saveBtn.click();
                        }
                    }
                });
            })();
            </script>
            <?php endif; ?>
        </div>
        <?php
    }
}
