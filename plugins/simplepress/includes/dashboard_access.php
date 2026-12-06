<?php
if (!defined('IN_GS')) { die('You cannot load this file directly!'); }

# ==============================================================================
# DOSTĘP DO KOKPITU (SimplePress + wtyczka Dashboard)
# ==============================================================================

if (!function_exists('sp_dashboard_widget_items')) {
    function sp_dashboard_widget_items()
    {
        return [
            'sp_welcome'  => ['label' => wp_i18n('DASH_WIDGET_WELCOME', 'Welcome panel and shortcuts'), 'group' => 'simplepress'],
            'sp_stats'    => ['label' => wp_i18n('DASH_WIDGET_STATS', 'Views statistics'), 'group' => 'simplepress'],
            'sp_glance'   => ['label' => wp_i18n('DASH_WIDGET_GLANCE', 'At a glance'), 'group' => 'simplepress'],
            'sp_health'   => ['label' => wp_i18n('DASH_WIDGET_HEALTH', 'Site and server health'), 'group' => 'simplepress'],
            'sp_draft'    => ['label' => wp_i18n('DASH_WIDGET_DRAFT', 'Quick draft'), 'group' => 'simplepress'],
            'sp_activity' => ['label' => wp_i18n('DASH_WIDGET_ACTIVITY', 'Activity'), 'group' => 'simplepress'],
        ];
    }
}

if (!function_exists('sp_dashboard_module_items')) {
    function sp_dashboard_module_items()
    {
        $items = [];
        if (!function_exists('dash_get_modules')) {
            return $items;
        }
        foreach (dash_get_modules() as $id => $module) {
            $items[(string) $id] = [
                'label' => (string) $module['Module Name'],
                'group' => 'dashboard',
            ];
        }
        return $items;
    }
}

if (!function_exists('sp_dashboard_items')) {
    function sp_dashboard_items()
    {
        static $items = null;
        if ($items === null) {
            $items = sp_dashboard_widget_items() + sp_dashboard_module_items();
        }
        return $items;
    }
}

if (!function_exists('sp_dashboard_access_map')) {
    function sp_dashboard_access_map()
    {
        static $map = null;
        if ($map !== null) {
            return $map;
        }
        $raw = function_exists('wp_simple_get_setting') ? wp_simple_get_setting('dashboard_access', '') : '';
        if (is_array($raw)) {
            $map = $raw;
            return $map;
        }
        $data = json_decode((string) $raw, true);
        $map = is_array($data) ? $data : [];
        return $map;
    }
}

if (!function_exists('sp_dashboard_access_entry')) {
    function sp_dashboard_access_entry($username = null)
    {
        if ($username === null) {
            $username = function_exists('sp_current_user') ? sp_current_user() : '';
        }
        $username = function_exists('sp_user_id') ? sp_user_id($username) : strtolower(trim((string) $username));
        $all = array_keys(sp_dashboard_items());
        if ($username === false || $username === '') {
            return ['access' => false, 'items' => []];
        }

        // Administrators always keep full access so the cockpit cannot be locked out.
        $role = function_exists('sp_user_role') ? sp_user_role($username) : 'administrator';
        if ($role === 'administrator') {
            return ['access' => true, 'items' => $all];
        }

        $map = sp_dashboard_access_map();
        if (!isset($map['users'][$username]) || !is_array($map['users'][$username])) {
            // Users without a saved entry keep the previous behaviour: full access.
            return ['access' => true, 'items' => $all];
        }

        $entry = $map['users'][$username];
        $items = isset($entry['items']) && is_array($entry['items'])
            ? array_values(array_intersect(array_map('strval', $entry['items']), $all))
            : $all;

        return [
            'access' => !isset($entry['access']) || (string) $entry['access'] === '1',
            'items'  => $items,
        ];
    }
}

if (!function_exists('sp_dashboard_can_access')) {
    function sp_dashboard_can_access($username = null)
    {
        $entry = sp_dashboard_access_entry($username);
        return !empty($entry['access']);
    }
}

if (!function_exists('sp_dashboard_can_see_item')) {
    function sp_dashboard_can_see_item($item, $username = null)
    {
        $entry = sp_dashboard_access_entry($username);
        return !empty($entry['access']) && in_array((string) $item, $entry['items'], true);
    }
}

# ==============================================================================
# ZAPIS UPRAWNIEŃ
# ==============================================================================
if (!function_exists('wp_simple_handle_dashboard_access_actions')) {
    function wp_simple_handle_dashboard_access_actions()
    {
        if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || !isset($_POST['sp_save_dashboard_access'])) {
            return;
        }
        if (!function_exists('sp_require_admin')) {
            return;
        }
        sp_require_admin();
        sp_require_post('dashboard_access');

        $valid  = array_keys(sp_dashboard_items());
        $access = isset($_POST['access']) && is_array($_POST['access']) ? $_POST['access'] : [];
        $items  = isset($_POST['items']) && is_array($_POST['items']) ? $_POST['items'] : [];
        $data   = ['users' => []];

        $files = glob(GSUSERSPATH . '*.xml');
        if (is_array($files)) {
            foreach ($files as $file) {
                $user = basename($file, '.xml');
                $uid  = sp_user_id($user);
                if ($uid === false) {
                    continue;
                }
                if (sp_user_role($uid) === 'administrator') {
                    continue; // Administrators are always granted full access.
                }
                $user_items = isset($items[$uid]) && is_array($items[$uid]) ? array_map('strval', $items[$uid]) : [];
                $data['users'][$uid] = [
                    'access' => isset($access[$uid]) ? '1' : '0',
                    'items'  => array_values(array_intersect($user_items, $valid)),
                ];
            }
        }

        wp_simple_save_setting('dashboard_access', json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        sp_log('dashboard_access', implode(', ', array_keys($data['users'])));
        sp_redirect(sp_admin_url('dashboard-access', 'saved=1'));
    }
}

# ==============================================================================
# WIDOK USTAWIEŃ DOSTĘPU
# ==============================================================================
if (!function_exists('wp_simple_dashboard_access_view')) {
    function wp_simple_dashboard_access_view()
    {
        sp_require_admin();
        wp_simple_handle_dashboard_access_actions();

        $items  = sp_dashboard_items();
        $groups = ['simplepress' => [], 'dashboard' => []];
        foreach ($items as $id => $meta) {
            if (isset($groups[$meta['group']])) {
                $groups[$meta['group']][$id] = $meta;
            }
        }

        $user_files = glob(GSUSERSPATH . '*.xml');
        if (!is_array($user_files)) {
            $user_files = [];
        }
        sort($user_files);

        $has_dashboard_plugin = function_exists('dash_get_modules');
        ?>
        <div id="wpbody-content">
            <div class="wrap">
                <?php if (function_exists('wp_simple_render_subtabs')) { wp_simple_render_subtabs(); } ?>

                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px; flex-wrap:wrap; gap:12px;">
                    <h2 style="margin:0 !important;"><?php echo sp_e(wp_i18n('DASH_ACCESS_TITLE', 'Dashboard access control')); ?></h2>
                    <a href="load.php?id=simplepress&amp;sub=dashboard" class="button"><?php echo sp_e(wp_i18n('TAB_DASHBOARD', 'Dashboard')); ?></a>
                </div>

                <?php if (isset($_GET['saved'])): ?>
                    <div class="updated"><p><?php echo sp_e(wp_i18n('DASH_ACCESS_SAVED', 'Dashboard permissions saved.')); ?></p></div>
                <?php endif; ?>

                <p class="description" style="max-width:900px; margin-bottom:16px;">
                    <?php echo sp_e(wp_i18n('DASH_ACCESS_DESC', 'Choose who can open the cockpit and which widgets each user can see. Administrators always have full access. Users without saved permissions keep full access until you change them here.')); ?>
                </p>

                <?php if (!$has_dashboard_plugin): ?>
                    <div class="notice notice-warning" style="margin:0 0 16px; padding:10px 14px; background:#fff8e5; border-left:4px solid #dba617;">
                        <p style="margin:0;"><?php echo sp_e(wp_i18n('DASH_ACCESS_NO_MODULES', 'The Dashboard plugin is not active, so only the SimplePress cockpit widgets are listed.')); ?></p>
                    </div>
                <?php endif; ?>

                <form method="post" action="load.php?id=simplepress&amp;sub=dashboard-access">
                    <?php sp_nonce_field('dashboard_access'); ?>
                    <input type="hidden" name="sp_save_dashboard_access" value="1">

                    <div style="background:var(--wp-card-bg); border:1px solid var(--wp-border); border-radius:3px; overflow-x:auto; box-shadow:0 1px 1px rgba(0,0,0,0.04);">
                        <table class="highlight" style="width:100%; margin:0; border:none; border-collapse:collapse;">
                            <thead>
                                <tr style="background:var(--wp-surface-alt); border-bottom:1px solid var(--wp-border); text-align:left;">
                                    <th style="width:220px; padding:12px 16px;"><?php echo sp_e(wp_i18n('DASH_ACCESS_USER', 'User')); ?></th>
                                    <th style="width:150px; padding:12px 16px;"><?php echo sp_e(wp_i18n('DASH_ACCESS_CAN_VIEW', 'Cockpit access')); ?></th>
                                    <th style="padding:12px 16px;"><?php echo sp_e(wp_i18n('DASH_ACCESS_WIDGETS', 'Visible widgets and modules')); ?></th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php if (empty($user_files)): ?>
                                <tr><td colspan="3" style="padding:24px; text-align:center; color:var(--wp-text-muted);"><?php echo sp_e(wp_i18n('USERS_NONE', 'No registered user accounts.')); ?></td></tr>
                            <?php else: ?>
                                <?php foreach ($user_files as $ufile):
                                    $uname = basename($ufile, '.xml');
                                    $uid = sp_user_id($uname);
                                    if ($uid === false) { continue; }
                                    $role = sp_user_role($uid);
                                    $is_admin = ($role === 'administrator');
                                    $entry = sp_dashboard_access_entry($uid);
                                ?>
                                <tr style="border-bottom:1px solid var(--wp-border-light); vertical-align:top;">
                                    <td style="padding:14px 16px;">
                                        <strong style="font-size:14px; color:var(--wp-text-strong);"><?php echo sp_e($uname); ?></strong>
                                        <div style="font-size:11px; color:var(--wp-text-muted); margin-top:2px;">
                                            <?php echo $is_admin ? sp_e(wp_i18n('ROLE_ADMIN', 'Administrator')) : sp_e(wp_i18n('ROLE_EDITOR', 'Editor')); ?>
                                        </div>
                                    </td>
                                    <td style="padding:14px 16px;">
                                        <?php if ($is_admin): ?>
                                            <span style="display:inline-flex; align-items:center; gap:4px; font-size:12px; color:var(--wp-success); font-weight:600;">
                                                <span class="dashicons dashicons-lock" style="font-size:15px; width:15px; height:15px;"></span>
                                                <?php echo sp_e(wp_i18n('DASH_ACCESS_FULL', 'Full access')); ?>
                                            </span>
                                        <?php else: ?>
                                            <label style="cursor:pointer; display:inline-flex; align-items:center; gap:6px;">
                                                <input type="checkbox" name="access[<?php echo sp_e($uid); ?>]" value="1" <?php echo $entry['access'] ? 'checked' : ''; ?>>
                                                <?php echo sp_e(wp_i18n('DASH_ACCESS_ENABLED', 'Can open cockpit')); ?>
                                            </label>
                                        <?php endif; ?>
                                    </td>
                                    <td style="padding:14px 16px;">
                                        <?php if ($is_admin): ?>
                                            <span style="font-size:12px; color:var(--wp-text-muted);"><?php echo sp_e(wp_i18n('DASH_ACCESS_ALL', 'All widgets and modules')); ?></span>
                                        <?php else: ?>
                                            <div style="font-size:11px; text-transform:uppercase; letter-spacing:.4px; color:var(--wp-text-muted); margin-bottom:4px;"><?php echo sp_e(wp_i18n('DASH_ACCESS_SIMPLEPRESS', 'SimplePress cockpit')); ?></div>
                                            <div style="display:flex; flex-wrap:wrap; gap:6px 16px; margin-bottom:10px;">
                                                <?php foreach ($groups['simplepress'] as $id => $meta): ?>
                                                    <label style="cursor:pointer; font-size:12px; display:inline-flex; align-items:center; gap:5px;">
                                                        <input type="checkbox" name="items[<?php echo sp_e($uid); ?>][]" value="<?php echo sp_e($id); ?>" <?php echo in_array($id, $entry['items'], true) ? 'checked' : ''; ?>>
                                                        <?php echo sp_e($meta['label']); ?>
                                                    </label>
                                                <?php endforeach; ?>
                                            </div>
                                            <?php if (!empty($groups['dashboard'])): ?>
                                                <div style="font-size:11px; text-transform:uppercase; letter-spacing:.4px; color:var(--wp-text-muted); margin-bottom:4px;"><?php echo sp_e(wp_i18n('DASH_ACCESS_MODULES', 'Dashboard plugin modules')); ?></div>
                                                <div style="display:flex; flex-wrap:wrap; gap:6px 16px;">
                                                    <?php foreach ($groups['dashboard'] as $id => $meta): ?>
                                                        <label style="cursor:pointer; font-size:12px; display:inline-flex; align-items:center; gap:5px;">
                                                            <input type="checkbox" name="items[<?php echo sp_e($uid); ?>][]" value="<?php echo sp_e($id); ?>" <?php echo in_array($id, $entry['items'], true) ? 'checked' : ''; ?>>
                                                            <?php echo sp_e($meta['label']); ?>
                                                        </label>
                                                    <?php endforeach; ?>
                                                </div>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <p class="submit" style="margin-top:20px;">
                        <input type="submit" class="button button-primary" value="<?php echo sp_e(wp_i18n('DASH_ACCESS_SAVE', 'Save permissions')); ?>">
                    </p>
                </form>
            </div>
        </div>
        <?php
    }
}
