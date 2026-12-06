<?php
/**
 * Maintenance mode.
 *
 * @package SimplePress
 */

if (!defined('IN_GS')) {
    die('You cannot load this file directly.');
}

if (!function_exists('sp_maybe_maintenance')) {
    function sp_maybe_maintenance()
    {
        if (!is_frontend()) {
            return;
        }
        if (wp_simple_get_setting('maintenance_mode', '0') !== '1') {
            return;
        }
        if (sp_is_authenticated()) {
            return;
        }
        $content = (string) wp_simple_get_setting('maintenance_content', '');
        if (function_exists('xss_clean')) {
            $content = xss_clean($content);
        }
        if (trim($content) === '') {
            $content = '<h1>' . sp_e(wp_i18n('MAINTENANCE_TITLE', 'Maintenance')) . '</h1><p>' . sp_e(wp_i18n('MAINTENANCE_TEXT', 'We are performing scheduled maintenance. Please check back soon.')) . '</p>';
        }
        if (!headers_sent()) {
            http_response_code(503);
            header('Retry-After: 3600');
            header('Content-Type: text/html; charset=utf-8');
        }
        echo '<!doctype html><html lang="' . sp_e(str_replace('_', '-', sp_lang_code())) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>' . sp_e(wp_i18n('MAINTENANCE_TITLE', 'Maintenance')) . '</title><style>html,body{height:100%;margin:0}body{display:flex;align-items:center;justify-content:center;background:#f0f0f1;color:#3c434a;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;font-size:16px;line-height:1.6}.sp-maintenance{max-width:680px;margin:24px;padding:40px;background:#fff;border:1px solid #c3c4c7;border-radius:8px;box-shadow:0 1px 3px rgba(0,0,0,.04)}.sp-maintenance h1{font-size:28px;font-weight:400;margin-top:0;color:#1d2327}.sp-maintenance a{color:#2271b1}</style></head><body><div class="sp-maintenance">' . $content . '</div></body></html>';
        exit;
    }
}

if (!function_exists('wp_simple_handle_maintenance_actions')) {
    function wp_simple_handle_maintenance_actions()
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['sp_save_maintenance'])) {
            sp_require_admin();
            sp_require_post('save_maintenance');
            $content = (string) ($_POST['maintenance_content'] ?? '');
            if (function_exists('xss_clean')) {
                $content = xss_clean($content);
            }
            wp_simple_save_setting('maintenance_mode', !empty($_POST['maintenance_mode']) ? '1' : '0');
            wp_simple_save_setting('maintenance_content', substr($content, 0, 200000));
            sp_log('maintenance_save', !empty($_POST['maintenance_mode']) ? 'enabled' : 'disabled');
            sp_redirect(sp_admin_url('maintenance', 'saved=1'));
        }
    }
}
add_action('admin-pre-header', 'wp_simple_handle_maintenance_actions');

if (!function_exists('wp_simple_maintenance_view')) {
    function wp_simple_maintenance_view()
    {
        sp_require_admin();
        global $SITEURL, $TEMPLATE, $EDTOOL, $toolbar, $options, $EDOPTIONS, $EDLANG, $CMTHEME;

        wp_simple_handle_maintenance_actions();

        $active_editor = function_exists('sp_active_editor') ? sp_active_editor() : 'ckeditor';
        if ($active_editor !== 'tinymce') {
            $active_editor = 'ckeditor';
        }

        $default_toolbar = 'undo redo | blocks | bold italic underline | alignleft aligncenter alignright | bullist numlist | link image media | code fullscreen';
        $tinymce_toolbar = function_exists('wp_simple_get_setting') ? wp_simple_get_setting('tinymce_toolbar', $default_toolbar) : $default_toolbar;

        if (isset($EDTOOL) && function_exists('returnJsArray')) {
            $EDTOOL = returnJsArray($EDTOOL);
        }
        if (isset($toolbar) && function_exists('returnJsArray')) {
            $toolbar = returnJsArray($toolbar);
        }
        if (isset($EDTOOL) && is_string($EDTOOL) && strpos(trim($EDTOOL), '[[') !== 0 && strpos(trim($EDTOOL), '[') === 0) {
            $EDTOOL = "[$EDTOOL]";
        }
        if (isset($toolbar) && is_string($toolbar) && strpos(trim($toolbar), '[[') !== 0 && strpos(trim($toolbar), '[') === 0) {
            $toolbar = "[$toolbar]";
        }
        $ck_toolbar = (isset($EDTOOL) && trim((string) $EDTOOL, ', ') !== '') ? ',toolbar: ' . trim((string) $EDTOOL, ',') : '';
        $ck_options = (isset($EDOPTIONS) && trim((string) $EDOPTIONS, ', ') !== '') ? ',' . trim((string) $EDOPTIONS, ',') : '';
        $ck_lang = !empty($EDLANG) ? $EDLANG : 'en';
        $ck_cm_theme = !empty($CMTHEME) ? $CMTHEME : (defined('GSCMTHEME') ? constant('GSCMTHEME') : 'blackboard');
        $ck_contents_css = (isset($TEMPLATE) && file_exists(GSTHEMESPATH . $TEMPLATE . '/editor.css'))
            ? rtrim((string) $SITEURL, '/') . '/theme/' . $TEMPLATE . '/editor.css'
            : '';

        $enabled = wp_simple_get_setting('maintenance_mode', '0') === '1';
        $content = (string) wp_simple_get_setting('maintenance_content', '');
        ?>
        <style>
            .tox-tinymce { border: 1px solid var(--wp-border) !important; border-radius: 3px !important; }
        </style>

        <?php if ($active_editor === 'tinymce'): ?>
            <script src="<?php echo sp_e(sp_plugin_url('lib/tinymce/tinymce.min.js')); ?>"></script>
        <?php else: ?>
            <script type="text/javascript" src="template/js/ckeditor/ckeditor.js<?php echo (function_exists('getDef') && getDef('GSCKETSTAMP', true)) ? '?t=' . getDef('GSCKETSTAMP') : '?t=3.3.18.1'; ?>"></script>
            <script type="text/javascript">
                CKEDITOR.config.codemirror = {
                    theme: <?php echo json_encode($ck_cm_theme); ?>
                };
                <?php if (function_exists('getDef') && getDef('GSCKETSTAMP', true)): ?>
                CKEDITOR.timestamp = <?php echo json_encode(getDef('GSCKETSTAMP')); ?>;
                <?php endif; ?>
            </script>
        <?php endif; ?>

        <div class="wrap">
            <?php wp_simple_render_subtabs(); ?>
            <h2><?php echo sp_e(wp_i18n('MAINTENANCE_TITLE', 'Maintenance')); ?></h2>
            <?php if (isset($_GET['saved'])): ?><div class="notice notice-success"><p><?php echo sp_e(wp_i18n('SAVED', 'Changes saved.')); ?></p></div><?php endif; ?>
            <form method="post" action="<?php echo sp_e(sp_admin_url('maintenance')); ?>" id="sp-maintenance-form">
                <?php sp_nonce_field('save_maintenance'); ?>
                <input type="hidden" name="sp_save_maintenance" value="1">
                <table class="form-table">
                    <tr>
                        <th scope="row"><?php echo sp_e(wp_i18n('MAINTENANCE_ENABLE', 'Enable maintenance mode')); ?></th>
                        <td><label><input type="checkbox" name="maintenance_mode" value="1" <?php echo $enabled ? 'checked' : ''; ?>> <?php echo sp_e(wp_i18n('MAINTENANCE_ENABLE_HINT', 'Visitors will see a 503 page; administrators keep access.')); ?></label></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="maintenance_content"><?php echo sp_e(wp_i18n('MAINTENANCE_CONTENT', 'Page content')); ?></label></th>
                        <td><textarea id="maintenance_content" name="maintenance_content" rows="12" class="large-text code"><?php echo sp_e($content); ?></textarea></td>
                    </tr>
                </table>
                <p class="submit"><button type="submit" name="sp_save_maintenance" value="1" class="button button-primary"><?php echo sp_e(wp_i18n('SAVE', 'Save changes')); ?></button></p>
            </form>
        </div>

        <script>
        (function() {
            var activeEditor = <?php echo json_encode($active_editor); ?>;
            var tinymceToolbar = <?php echo json_encode($tinymce_toolbar); ?>;
            var textarea = document.getElementById("maintenance_content");
            var form = document.getElementById("sp-maintenance-form");

            function uploadHandler(blobInfo, progress) {
                return new Promise(function (resolve, reject) {
                    var xhr = new XMLHttpRequest();
                    xhr.open('POST', 'load.php?id=simplepress&action=wp_simple_editor_upload');
                    xhr.upload.onprogress = function (e) {
                        progress(e.loaded / e.total * 100);
                    };
                    xhr.onload = function () {
                        if (xhr.status < 200 || xhr.status >= 300) {
                            reject('Server error: ' + xhr.status);
                            return;
                        }
                        try {
                            var json = JSON.parse(xhr.responseText.trim());
                            if (!json || (!json.location && !json.url)) {
                                reject(json.error || 'Invalid JSON response.');
                                return;
                            }
                            resolve(json.location || json.url);
                        } catch (err) {
                            reject('Error parsing the server response.');
                        }
                    };
                    xhr.onerror = function () { reject('Network error while sending.'); };
                    var formData = new FormData();
                    formData.append('file', blobInfo.blob(), blobInfo.filename());
                    formData.append('sp_nonce', '<?php echo sp_e(sp_nonce('editor_upload')); ?>');
                    xhr.send(formData);
                });
            }

            function initEditor() {
                if (!textarea) return;
                if (activeEditor === 'tinymce' && typeof tinymce !== 'undefined') {
                    tinymce.init({
                        selector: '#maintenance_content',
                        height: 300,
                        menubar: false,
                        plugins: 'advlist autolink lists link image charmap preview searchreplace code fullscreen table help',
                        toolbar: tinymceToolbar,
                        branding: false,
                        promotion: false,
                        base_url: '<?php echo sp_e(sp_plugin_url('lib/tinymce')); ?>',
                        suffix: '.min',
                        skin_url: '<?php echo sp_e(sp_plugin_url('lib/tinymce/skins/ui/oxide')); ?>',
                        content_css: '<?php echo sp_e(sp_plugin_url('lib/tinymce/skins/content/default/content.min.css')); ?>',
                        skin: 'oxide',
                        automatic_uploads: true,
                        images_upload_handler: uploadHandler,
                        setup: function (editor) {
                            editor.on('change keyup NodeChange blur', function () {
                                editor.save();
                            });
                        }
                    });
                } else if (activeEditor === 'ckeditor' && typeof CKEDITOR !== 'undefined') {
                    CKEDITOR.replace('maintenance_content', {
                        skin: 'getsimple',
                        forcePasteAsPlainText: true,
                        language: <?php echo json_encode($ck_lang); ?>,
                        defaultLanguage: 'en',
                        <?php if ($ck_contents_css !== ''): ?>
                        contentsCss: <?php echo json_encode($ck_contents_css); ?>,
                        <?php endif; ?>
                        entities: false,
                        height: '280px',
                        baseHref: <?php echo json_encode((string) $SITEURL); ?>,
                        tabSpaces: 10,
                        filebrowserBrowseUrl: 'filebrowser.php?type=all',
                        filebrowserImageBrowseUrl: 'filebrowser.php?type=images',
                        filebrowserWindowWidth: '730',
                        filebrowserWindowHeight: '500'
                        <?php echo $ck_toolbar; ?>
                        <?php echo $ck_options; ?>
                    });
                }
            }

            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', initEditor);
            } else {
                initEditor();
            }

            if (form) {
                form.addEventListener('submit', function () {
                    if (activeEditor === 'tinymce' && typeof tinymce !== 'undefined') {
                        tinymce.triggerSave();
                    } else if (activeEditor === 'ckeditor' && typeof CKEDITOR !== 'undefined') {
                        for (var instance in CKEDITOR.instances) {
                            CKEDITOR.instances[instance].updateElement();
                        }
                    }
                });
            }
        })();
        </script>
        <?php
    }
}