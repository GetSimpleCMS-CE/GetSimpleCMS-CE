<?php
/**
 * Help desk.
 *
 * @package SimplePress
 */

if (!defined('IN_GS')) {
    die('You cannot load this file directly.');
}

if (!function_exists('sp_helpdesk_nav')) {
    function sp_helpdesk_nav()
    {
        if (wp_simple_get_setting('helpdesk_enabled', '0') !== '1') {
            return;
        }
        $current = (($_GET['id'] ?? '') === 'simplepress' && ($_GET['sub'] ?? '') === 'helpdesk') ? 'current' : '';
        echo '<li class="wp-menu-helpdesk wp-custom-nav-item"><a href="load.php?id=simplepress&sub=helpdesk" class="' . $current . '"><span class="dashicons dashicons-sos"></span><span class="wp-nav-label">' . sp_e(wp_i18n('TAB_HELP', 'Help')) . '</span></a></li>';
    }
}
add_action('nav-tab', 'sp_helpdesk_nav');

if (!function_exists('wp_simple_handle_helpdesk_actions')) {
    function wp_simple_handle_helpdesk_actions()
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['sp_save_helpdesk']) && sp_is_administrator()) {
            sp_require_post('save_helpdesk');
            $content = (string) ($_POST['content'] ?? '');
            if (function_exists('xss_clean')) {
                $content = xss_clean($content);
            }
            wp_simple_save_setting('helpdesk_enabled', !empty($_POST['enabled']) ? '1' : '0');
            wp_simple_save_setting('helpdesk_content', substr($content, 0, 200000));
            sp_redirect(sp_admin_url('helpdesk', 'saved=1'));
        }
    }
}
add_action('admin-pre-header', 'wp_simple_handle_helpdesk_actions');

if (!function_exists('wp_simple_helpdesk_view')) {
    function wp_simple_helpdesk_view()
    {
        sp_require_authenticated();
        global $SITEURL, $TEMPLATE, $EDTOOL, $toolbar, $options, $EDOPTIONS, $EDLANG, $CMTHEME;

        wp_simple_handle_helpdesk_actions();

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

        $enabled = wp_simple_get_setting('helpdesk_enabled', '0') === '1';
        $content = (string) wp_simple_get_setting('helpdesk_content', '');
        ?>
        <div class="wrap">
            <?php wp_simple_render_subtabs(); ?>
            <h2><?php echo sp_e(wp_i18n('TAB_HELP', 'Help')); ?></h2>
            <?php if (isset($_GET['saved'])): ?><div class="notice notice-success"><p><?php echo sp_e(wp_i18n('HELP_SAVED', 'Help content saved.')); ?></p></div><?php endif; ?>
            <?php if ($content !== ''): ?><div class="postbox"><div class="inside sp-help-content"><?php echo $content; ?></div></div><?php endif; ?>
            <?php if (sp_is_administrator()): ?>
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

            <form method="post" action="<?php echo sp_e(sp_admin_url('helpdesk')); ?>" id="sp-helpdesk-form">
                <?php sp_nonce_field('save_helpdesk'); ?>
                <input type="hidden" name="sp_save_helpdesk" value="1">
                <p><label><input type="checkbox" name="enabled" value="1" <?php echo $enabled ? 'checked' : ''; ?>> <?php echo sp_e(wp_i18n('HELP_SHOW_LINK', 'Show "Help" link in navigation')); ?></label></p>
                <textarea id="sp-helpdesk-content" name="content" rows="16" class="large-text code"><?php echo sp_e($content); ?></textarea>
                <p><button type="submit" class="button button-primary"><?php echo sp_e(wp_i18n('HELP_SAVE', 'Save help')); ?></button></p>
            </form>

            <script>
            (function() {
                var activeEditor = <?php echo json_encode($active_editor); ?>;
                var tinymceToolbar = <?php echo json_encode($tinymce_toolbar); ?>;
                var textarea = document.getElementById("sp-helpdesk-content");
                var form = document.getElementById("sp-helpdesk-form");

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
                            selector: '#sp-helpdesk-content',
                            height: 320,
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
                        CKEDITOR.replace('sp-helpdesk-content', {
                            skin: 'getsimple',
                            forcePasteAsPlainText: true,
                            language: <?php echo json_encode($ck_lang); ?>,
                            defaultLanguage: 'en',
                            <?php if ($ck_contents_css !== ''): ?>
                            contentsCss: <?php echo json_encode($ck_contents_css); ?>,
                            <?php endif; ?>
                            entities: false,
                            height: '320px',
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
            <?php endif; ?>
        </div>
        <?php
    }
}
