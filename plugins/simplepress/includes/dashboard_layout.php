<?php
if (!defined('IN_GS')) { die('You cannot load this file directly!'); }

# ==============================================================================
# SIATKI KOKPITU (SimplePress + wtyczka Dashboard)
# ==============================================================================

if (!function_exists('sp_dashboard_grid_defaults')) {
    function sp_dashboard_grid_defaults()
    {
        return [
            'active' => 'default',
            'grids'  => [
                'default' => [
                    'label'  => wp_i18n('DASH_GRID_DEFAULT', 'Dashboard layout'),
                    'mode'   => 'dashboard',
                    'hidden' => [],
                    'items'  => [],
                ],
            ],
        ];
    }
}

if (!function_exists('sp_dashboard_grid_key')) {
    function sp_dashboard_grid_key($label)
    {
        $key = strtolower(trim((string) $label));
        $key = preg_replace('/[^a-z0-9_-]+/', '-', $key);
        $key = trim((string) $key, '-');
        return $key;
    }
}

if (!function_exists('sp_dashboard_grids')) {
    function sp_dashboard_grids()
    {
        $defaults = sp_dashboard_grid_defaults();
        $raw = function_exists('wp_simple_get_setting') ? wp_simple_get_setting('dashboard_grids', '') : '';
        $data = is_array($raw) ? $raw : json_decode((string) $raw, true);
        if (!is_array($data) || empty($data['grids']) || !is_array($data['grids'])) {
            return $defaults;
        }

        $grids = [];
        foreach ($data['grids'] as $key => $grid) {
            $key = sp_dashboard_grid_key($key);
            if ($key === '' || !is_array($grid)) {
                continue;
            }
            $items = [];
            if (!empty($grid['items']) && is_array($grid['items'])) {
                foreach ($grid['items'] as $id => $cfg) {
                    $id = (string) $id;
                    if ($id === '' || !is_array($cfg)) {
                        continue;
                    }
                    $item = [
                        'w'     => max(1, min(12, (int) ($cfg['w'] ?? 4))),
                        'h'     => max(1, min(6, (int) ($cfg['h'] ?? 2))),
                        'order' => (int) ($cfg['order'] ?? 0),
                    ];
                    if (isset($cfg['x'], $cfg['y'])) {
                        $item['x'] = max(0, min(11, (int) $cfg['x']));
                        $item['y'] = max(0, (int) $cfg['y']);
                    }
                    $items[$id] = $item;
                }
            }
            $hidden = [];
            if (!empty($grid['hidden']) && is_array($grid['hidden'])) {
                $hidden = array_values(array_unique(array_map('strval', $grid['hidden'])));
            }
            $grids[$key] = [
                'label'  => (string) ($grid['label'] ?? $key),
                'mode'   => (isset($grid['mode']) && $grid['mode'] === 'custom') ? 'custom' : 'dashboard',
                'hidden' => $hidden,
                'items'  => $items,
            ];
        }

        if (empty($grids)) {
            return $defaults;
        }
        if (!isset($grids['default'])) {
            $grids = ['default' => $defaults['grids']['default']] + $grids;
        }

        $active = sp_dashboard_grid_key($data['active'] ?? 'default');
        if ($active === '' || !isset($grids[$active])) {
            $active = 'default';
        }

        return ['active' => $active, 'grids' => $grids];
    }
}

if (!function_exists('sp_dashboard_save_grids')) {
    function sp_dashboard_save_grids($grids)
    {
        if (!function_exists('wp_simple_save_setting')) {
            return false;
        }
        return wp_simple_save_setting('dashboard_grids', json_encode($grids, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}

if (!function_exists('sp_dashboard_active_grid')) {
    function sp_dashboard_active_grid()
    {
        $data = sp_dashboard_grids();
        $active = $data['active'] ?? 'default';
        return $data['grids'][$active] ?? $data['grids']['default'];
    }
}

if (!function_exists('sp_dashboard_grid_hidden')) {
    function sp_dashboard_grid_hidden()
    {
        $grid = sp_dashboard_active_grid();
        return isset($grid['hidden']) && is_array($grid['hidden']) ? $grid['hidden'] : [];
    }
}

if (!function_exists('sp_dashboard_user_layouts')) {
    function sp_dashboard_user_layouts()
    {
        $raw = function_exists('wp_simple_get_setting') ? wp_simple_get_setting('dashboard_grid_users', '') : '';
        $data = is_array($raw) ? $raw : json_decode((string) $raw, true);
        if (!is_array($data) || empty($data['users']) || !is_array($data['users'])) {
            return ['users' => []];
        }
        return ['users' => $data['users']];
    }
}

if (!function_exists('sp_dashboard_user_layout')) {
    /**
     * Personal cockpit layout of a user for the currently active grid.
     * Returns null when the user still follows the administrator's grid.
     */
    function sp_dashboard_user_layout($username = null)
    {
        if ($username === null) {
            $username = function_exists('sp_current_user') ? sp_current_user() : '';
        }
        $uid = function_exists('sp_user_id') ? sp_user_id($username) : false;
        if ($uid === false || $uid === '') {
            return null;
        }
        $data = sp_dashboard_grids();
        $key = $data['active'];
        $layouts = sp_dashboard_user_layouts();
        $entry = $layouts['users'][$uid][$key] ?? null;
        if (!is_array($entry)) {
            return null;
        }

        $items = [];
        if (!empty($entry['items']) && is_array($entry['items'])) {
            foreach ($entry['items'] as $id => $cfg) {
                if (!is_array($cfg) || !isset($cfg['x'], $cfg['y'])) {
                    continue;
                }
                $items[(string) $id] = [
                    'x' => max(0, min(11, (int) $cfg['x'])),
                    'y' => max(0, (int) $cfg['y']),
                    'w' => max(1, min(12, (int) ($cfg['w'] ?? 4))),
                    'h' => max(1, min(6, (int) ($cfg['h'] ?? 2))),
                    'order' => 0,
                ];
            }
        }
        $hidden = [];
        if (!empty($entry['hidden']) && is_array($entry['hidden'])) {
            $hidden = array_values(array_unique(array_map('strval', $entry['hidden'])));
        }
        return ['items' => $items, 'hidden' => $hidden];
    }
}

if (!function_exists('sp_dashboard_effective_grid')) {
    /**
     * Administrator grid merged with the current user's personal layout.
     */
    function sp_dashboard_effective_grid()
    {
        $grid = sp_dashboard_active_grid();
        $user = sp_dashboard_user_layout();
        if ($user !== null) {
            $grid['mode'] = 'custom';
            $grid['items'] = array_merge(
                isset($grid['items']) && is_array($grid['items']) ? $grid['items'] : [],
                $user['items']
            );
            $grid['hidden'] = array_values(array_unique(array_merge(
                isset($grid['hidden']) && is_array($grid['hidden']) ? $grid['hidden'] : [],
                $user['hidden']
            )));
        }
        return $grid;
    }
}

if (!function_exists('sp_dashboard_save_user_layout')) {
    function sp_dashboard_save_user_layout($uid, $key, $items, $hidden)
    {
        $layouts = sp_dashboard_user_layouts();
        $layouts['users'][$uid][$key] = [
            'items'  => $items,
            'hidden' => array_values($hidden),
        ];
        if (!function_exists('wp_simple_save_setting')) {
            return false;
        }
        return wp_simple_save_setting('dashboard_grid_users', json_encode($layouts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}

if (!function_exists('sp_dashboard_reset_user_layout')) {
    function sp_dashboard_reset_user_layout($uid, $key)
    {
        $layouts = sp_dashboard_user_layouts();
        if (isset($layouts['users'][$uid][$key])) {
            unset($layouts['users'][$uid][$key]);
            if (empty($layouts['users'][$uid])) {
                unset($layouts['users'][$uid]);
            }
        }
        if (!function_exists('wp_simple_save_setting')) {
            return false;
        }
        return wp_simple_save_setting('dashboard_grid_users', json_encode($layouts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}

if (!function_exists('sp_dashboard_available_item_ids')) {
    function sp_dashboard_available_item_ids()
    {
        if (!function_exists('sp_dashboard_items')) {
            return [];
        }
        $enabled = [];
        if (function_exists('dash_get_layout')) {
            $layout = dash_get_layout();
            $enabled = isset($layout['enabled']) && is_array($layout['enabled']) ? $layout['enabled'] : [];
        }
        $ids = [];
        foreach (sp_dashboard_items() as $id => $meta) {
            if (isset($meta['group']) && $meta['group'] === 'simplepress') {
                $ids[] = (string) $id;
            } elseif (in_array($id, $enabled, true)) {
                $ids[] = (string) $id;
            }
        }
        return $ids;
    }
}

if (!function_exists('sp_dashboard_widget_sizes')) {
    function sp_dashboard_widget_sizes()
    {
        return [
            'sp_welcome'  => [12, 3],
            'sp_stats'    => [6, 4],
            'sp_glance'   => [6, 2],
            'sp_health'   => [6, 3],
            'sp_draft'    => [6, 3],
            'sp_activity' => [6, 3],
        ];
    }
}

if (!function_exists('sp_dashboard_item_size')) {
    function sp_dashboard_item_size($id)
    {
        $sizes = sp_dashboard_widget_sizes();
        if (isset($sizes[$id])) {
            return $sizes[$id];
        }
        if (function_exists('dash_get_modules')) {
            $modules = dash_get_modules();
            if (isset($modules[$id])) {
                return [
                    max(1, min(12, (int) ($modules[$id]['Default W'] ?? 4))),
                    max(1, min(6, (int) ($modules[$id]['Default H'] ?? 2))),
                ];
            }
        }
        return [4, 2];
    }
}

if (!function_exists('sp_dashboard_place_widgets')) {
    /**
     * Positions for SimplePress widgets in the shared cockpit grid.
     * Custom grids use saved coordinates; everything else flows below the
     * Dashboard modules (or the given start row).
     */
    function sp_dashboard_place_widgets($ids, $grid, $mode = 'dashboard', $start_y = 0)
    {
        $sizes = sp_dashboard_widget_sizes();
        $items = isset($grid['items']) && is_array($grid['items']) ? $grid['items'] : [];
        $result = [];
        $x = 0;
        $y = max(0, (int) $start_y);
        $row_h = 0;

        foreach ($ids as $id) {
            $id = (string) $id;
            $w = isset($items[$id]['w']) ? (int) $items[$id]['w'] : (int) ($sizes[$id][0] ?? 6);
            $h = isset($items[$id]['h']) ? (int) $items[$id]['h'] : (int) ($sizes[$id][1] ?? 3);
            $w = max(1, min(12, $w));
            $h = max(1, min(6, $h));

            if ($mode === 'custom' && isset($items[$id]['x'], $items[$id]['y'])) {
                $result[$id] = [
                    'x' => max(0, min(11, (int) $items[$id]['x'])),
                    'y' => max(0, (int) $items[$id]['y']),
                    'w' => $w, 'h' => $h,
                ];
                $y = max($y, (int) $items[$id]['y'] + $h);
                continue;
            }

            if ($x > 0 && $x + $w > 12) {
                $x = 0;
                $y += $row_h;
                $row_h = 0;
            }
            $result[$id] = ['x' => $x, 'y' => $y, 'w' => $w, 'h' => $h];
            $x += $w;
            $row_h = max($row_h, $h);
        }
        return $result;
    }
}

if (!function_exists('sp_dashboard_resolve_modules')) {
    /**
     * Resolve Dashboard modules to grid stack coordinates.
     *
     * Dashboard mode keeps gs-x/y/w/h saved by the Dashboard plugin. Custom
     * mode uses the positions stored by the SimplePress visual grid editor.
     */
    function sp_dashboard_resolve_modules($enabled, $defs, $positions, $grid, $can = null)
    {
        $mode = (isset($grid['mode']) && $grid['mode'] === 'custom') ? 'custom' : 'dashboard';
        $cfg_items = isset($grid['items']) && is_array($grid['items']) ? $grid['items'] : [];
        $result = [];

        $allowed = function ($id) use ($defs, $can) {
            if (!isset($defs[$id])) {
                return false;
            }
            return $can === null ? true : (bool) call_user_func($can, $id);
        };

        if ($mode === 'custom') {
            $ordered = [];
            foreach ($enabled as $id) {
                if (!$allowed($id)) {
                    continue;
                }
                $ordered[$id] = isset($cfg_items[$id]['order']) ? (int) $cfg_items[$id]['order'] : 999;
            }
            asort($ordered, SORT_NUMERIC);

            // Saved coordinates from the visual editor take precedence.
            $bottom = 0;
            $fallback = [];
            foreach (array_keys($ordered) as $id) {
                $cfg = isset($cfg_items[$id]) ? $cfg_items[$id] : [];
                if (isset($cfg['x'], $cfg['y'])) {
                    $w = max(1, min(12, (int) ($cfg['w'] ?? $defs[$id]['Default W'])));
                    $h = max(1, min(6, (int) ($cfg['h'] ?? $defs[$id]['Default H'])));
                    $result[$id] = [
                        'def' => $defs[$id],
                        'x' => (int) $cfg['x'], 'y' => (int) $cfg['y'],
                        'w' => $w, 'h' => $h,
                    ];
                    $bottom = max($bottom, (int) $cfg['y'] + $h);
                } else {
                    $fallback[] = $id;
                }
            }

            // Items without coordinates (legacy grids) flow below the saved ones.
            $x = 0;
            $y = $bottom;
            $row_h = 0;
            foreach ($fallback as $id) {
                $cfg = isset($cfg_items[$id]) ? $cfg_items[$id] : [];
                $w = max(1, min(12, (int) ($cfg['w'] ?? $defs[$id]['Default W'])));
                $h = max(1, min(6, (int) ($cfg['h'] ?? $defs[$id]['Default H'])));
                if ($x > 0 && $x + $w > 12) {
                    $x = 0;
                    $y += $row_h;
                    $row_h = 0;
                }
                $result[$id] = [
                    'def' => $defs[$id],
                    'x' => $x, 'y' => $y,
                    'w' => $w, 'h' => $h,
                ];
                $x += $w;
                $row_h = max($row_h, $h);
            }
            return $result;
        }

        $next_y = 0;
        foreach ($enabled as $id) {
            if (!$allowed($id)) {
                continue;
            }
            $pos = isset($positions[$id]) ? $positions[$id] : [];
            $x = isset($pos['x']) ? max(0, min(11, (int) $pos['x'])) : 0;
            $y = isset($pos['y']) ? max(0, (int) $pos['y']) : $next_y;
            $w = isset($pos['w']) ? (int) $pos['w'] : (int) $defs[$id]['Default W'];
            $h = isset($pos['h']) ? (int) $pos['h'] : (int) $defs[$id]['Default H'];
            $w = max(1, min(12, $w));
            $h = max(1, min(6, $h));
            $result[$id] = [
                'def' => $defs[$id],
                'x' => $x, 'y' => $y,
                'w' => $w, 'h' => $h,
            ];
            $next_y = max($next_y, $y + $h);
        }
        return $result;
    }
}

if (!function_exists('sp_dashboard_grid_item_ids')) {
    function sp_dashboard_grid_item_ids()
    {
        return function_exists('sp_dashboard_items') ? array_keys(sp_dashboard_items()) : [];
    }
}

# ==============================================================================
# ZAPIS SIATEK
# ==============================================================================
if (!function_exists('wp_simple_handle_dashboard_grid_actions')) {
    function wp_simple_handle_dashboard_grid_actions()
    {
        if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || !isset($_POST['sp_save_dashboard_grid'])) {
            return;
        }
        if (!function_exists('sp_require_admin')) {
            return;
        }
        sp_require_admin();
        sp_require_post('dashboard_grids');

        $data   = sp_dashboard_grids();
        $grids  = $data['grids'];
        $active = $data['active'];
        $action = isset($_POST['grid_action']) ? (string) $_POST['grid_action'] : 'save';

        if ($action === 'create') {
            $label = trim(strip_tags((string) ($_POST['grid_label'] ?? '')));
            $key   = sp_dashboard_grid_key($label);
            if ($key === '' || isset($grids[$key])) {
                sp_redirect(sp_admin_url('dashboard-layout', 'error=exists'));
            }
            $grids[$key] = [
                'label'  => $label,
                'mode'   => 'custom',
                'hidden' => [],
                'items'  => [],
            ];
            $active = $key;
            sp_dashboard_save_grids(['active' => $active, 'grids' => $grids]);
            sp_log('dashboard_grid_create', $key);
            sp_redirect(sp_admin_url('dashboard-layout', 'created=1'));
        }

        if ($action === 'activate') {
            $key = sp_dashboard_grid_key($_POST['grid_key'] ?? '');
            if ($key === '' || !isset($grids[$key])) {
                sp_redirect(sp_admin_url('dashboard-layout', 'error=invalid'));
            }
            $active = $key;
            sp_dashboard_save_grids(['active' => $active, 'grids' => $grids]);
            sp_log('dashboard_grid_activate', $key);
            sp_redirect(sp_admin_url('dashboard-layout', 'saved=1'));
        }

        if ($action === 'delete') {
            $key = sp_dashboard_grid_key($_POST['grid_key'] ?? '');
            if ($key === '' || $key === 'default' || !isset($grids[$key])) {
                sp_redirect(sp_admin_url('dashboard-layout', 'error=delete'));
            }
            unset($grids[$key]);
            if ($active === $key) {
                $active = 'default';
            }
            sp_dashboard_save_grids(['active' => $active, 'grids' => $grids]);
            sp_log('dashboard_grid_delete', $key);
            sp_redirect(sp_admin_url('dashboard-layout', 'deleted=1'));
        }

        // Save the active grid (visual editor payload + SimplePress visibility).
        $grid = $grids[$active] ?? sp_dashboard_grid_defaults()['grids']['default'];
        $mode = (isset($_POST['grid_mode']) && $_POST['grid_mode'] === 'custom') ? 'custom' : 'dashboard';
        $available = sp_dashboard_available_item_ids();
        $layout_raw = isset($_POST['sp_grid_layout']) ? stripslashes((string) $_POST['sp_grid_layout']) : '';
        $layout = json_decode($layout_raw, true);

        $items = isset($grid['items']) && is_array($grid['items']) ? $grid['items'] : [];
        $layout_ids = null;
        if (is_array($layout)) {
            $layout_ids = [];
            foreach ($layout as $node) {
                $id = isset($node['id']) ? (string) $node['id'] : '';
                if ($id === '' || !in_array($id, $available, true)) {
                    continue;
                }
                $items[$id] = [
                    'x'     => max(0, min(11, (int) ($node['x'] ?? 0))),
                    'y'     => max(0, (int) ($node['y'] ?? 0)),
                    'w'     => max(1, min(12, (int) ($node['w'] ?? 4))),
                    'h'     => max(1, min(6, (int) ($node['h'] ?? 2))),
                    'order' => (int) ($items[$id]['order'] ?? 0),
                ];
                $layout_ids[] = $id;
            }
        }

        $hidden = [];
        foreach ($available as $id) {
            $visible = $layout_ids !== null
                ? in_array($id, $layout_ids, true)
                : !in_array($id, $grid['hidden'], true);
            if (!$visible) {
                $hidden[] = $id;
            }
        }

        $grid['mode'] = $mode;
        $grid['hidden'] = $hidden;
        $grid['items'] = $items;
        $grids[$active] = $grid;
        sp_dashboard_save_grids(['active' => $active, 'grids' => $grids]);
        sp_log('dashboard_grid_save', $active);
        sp_redirect(sp_admin_url('dashboard-layout', 'saved=1'));
    }
}

# ==============================================================================
# OSOBISTY UKŁAD GRIDU ( każdy użytkownik )
# ==============================================================================
if (!function_exists('wp_simple_handle_user_grid_actions')) {
    function wp_simple_handle_user_grid_actions()
    {
        if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || !isset($_POST['sp_save_user_grid'])) {
            return;
        }
        if (!function_exists('sp_is_authenticated') || !sp_is_authenticated()) {
            sp_json(['status' => 'error', 'message' => 'Authentication required.'], 403);
        }
        if (!sp_verify_nonce('user_grid')) {
            sp_json(['status' => 'error', 'message' => 'Security validation failed.'], 403);
        }
        if (function_exists('sp_dashboard_can_access') && !sp_dashboard_can_access()) {
            sp_json(['status' => 'error', 'message' => 'Dashboard access required.'], 403);
        }

        $uid = sp_user_id(sp_current_user());
        if ($uid === false || $uid === '') {
            sp_json(['status' => 'error', 'message' => 'Invalid user.'], 403);
        }
        $data   = sp_dashboard_grids();
        $key    = $data['active'];
        $action = isset($_POST['user_grid_action']) ? (string) $_POST['user_grid_action'] : 'save';

        if ($action === 'reset') {
            sp_dashboard_reset_user_layout($uid, $key);
            sp_log('dashboard_user_grid_reset', $uid . ' ' . $key);
            sp_json(['status' => 'ok']);
        }

        // Only items the user may see can be arranged or hidden.
        $allowed = [];
        foreach (sp_dashboard_available_item_ids() as $id) {
            if (!function_exists('sp_dashboard_can_see_item') || sp_dashboard_can_see_item($id)) {
                $allowed[] = (string) $id;
            }
        }

        $layout = json_decode(stripslashes((string) ($_POST['layout'] ?? '')), true);
        $items  = [];
        if (is_array($layout)) {
            foreach ($layout as $node) {
                $id = isset($node['id']) ? (string) $node['id'] : '';
                if ($id === '' || !in_array($id, $allowed, true) || !isset($node['x'], $node['y'])) {
                    continue;
                }
                $items[$id] = [
                    'x'     => max(0, min(11, (int) $node['x'])),
                    'y'     => max(0, (int) $node['y']),
                    'w'     => max(1, min(12, (int) ($node['w'] ?? 4))),
                    'h'     => max(1, min(6, (int) ($node['h'] ?? 2))),
                    'order' => 0,
                ];
            }
        }

        $hidden_raw = isset($_POST['hidden']) && is_array($_POST['hidden']) ? array_map('strval', $_POST['hidden']) : [];
        $hidden     = array_values(array_intersect($hidden_raw, $allowed));

        sp_dashboard_save_user_layout($uid, $key, $items, $hidden);
        sp_log('dashboard_user_grid', $uid . ' ' . $key);
        sp_json(['status' => 'ok']);
    }
}
add_action('admin-pre-header', 'wp_simple_handle_user_grid_actions');

# ==============================================================================
# WIDOK USTAWIEŃ SIATEK (WYSIWYG)
# ==============================================================================
if (!function_exists('wp_simple_dashboard_layout_view')) {
    function wp_simple_dashboard_layout_view()
    {
        global $SITEURL;

        sp_require_admin();
        wp_simple_handle_dashboard_grid_actions();

        $data   = sp_dashboard_grids();
        $grids  = $data['grids'];
        $active = $data['active'];
        $grid   = $grids[$active];
        $items  = function_exists('sp_dashboard_items') ? sp_dashboard_items() : [];
        $hidden = isset($grid['hidden']) ? $grid['hidden'] : [];
        $sp_items = [];
        foreach ($items as $id => $meta) {
            if (isset($meta['group']) && $meta['group'] === 'simplepress') {
                $sp_items[$id] = $meta;
            }
        }

        $has_dashboard = function_exists('dash_get_modules') && function_exists('dash_get_layout');
        $module_cards = [];
        $module_bottom = 0;
        if ($has_dashboard) {
            $dash_layout = dash_get_layout();
            $dash_enabled = isset($dash_layout['enabled']) && is_array($dash_layout['enabled']) ? $dash_layout['enabled'] : [];
            $dash_defs = dash_get_modules();
            $positions = [];
            if (!empty($dash_layout['grid']) && is_array($dash_layout['grid'])) {
                foreach ($dash_layout['grid'] as $pos) {
                    if (isset($pos['id'])) {
                        $positions[$pos['id']] = $pos;
                    }
                }
            }
            $resolved = sp_dashboard_resolve_modules(
                $dash_enabled,
                $dash_defs,
                $positions,
                $grid['mode'] === 'dashboard' ? ['mode' => 'dashboard'] : $grid
            );
            foreach ($resolved as $id => $info) {
                $module_cards[(string) $id] = [
                    'name' => (string) $info['def']['Module Name'],
                    'x'    => (int) $info['x'],
                    'y'    => (int) $info['y'],
                    'w'    => (int) $info['w'],
                    'h'    => (int) $info['h'],
                ];
                $module_bottom = max($module_bottom, (int) $info['y'] + (int) $info['h']);
            }
        }

        // SimplePress widgets share the same grid as Dashboard modules.
        $widget_sizes = sp_dashboard_widget_sizes();
        $widget_cards = [];
        foreach ($sp_items as $id => $meta) {
            $widget_cards[(string) $id] = [
                'name' => (string) $meta['label'],
                'w'    => (int) ($widget_sizes[$id][0] ?? 6),
                'h'    => (int) ($widget_sizes[$id][1] ?? 3),
            ];
        }
        $widget_positions = sp_dashboard_place_widgets(array_keys($widget_cards), $grid, $grid['mode'], $module_bottom);
        foreach ($widget_cards as $id => $card) {
            $pos = $widget_positions[$id] ?? ['x' => 0, 'y' => $module_bottom, 'w' => $card['w'], 'h' => $card['h']];
            $widget_cards[$id]['x'] = (int) $pos['x'];
            $widget_cards[$id]['y'] = (int) $pos['y'];
            $widget_cards[$id]['w'] = (int) $pos['w'];
            $widget_cards[$id]['h'] = (int) $pos['h'];
        }

        $cards = [];
        $hidden_cards = [];
        foreach ($module_cards + $widget_cards as $id => $card) {
            if (in_array((string) $id, $hidden, true)) {
                $hidden_cards[$id] = $card;
            } else {
                $card['id'] = (string) $id;
                $cards[] = $card;
            }
        }
        $has_grid = !empty($cards) || !empty($hidden_cards);
        $editor_json = json_encode($cards, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $remove_label = wp_i18n('DASH_GRID_REMOVE', 'Hide widget');
        ?>
        <?php if ($has_grid): ?>
            <link rel="stylesheet" href="<?php echo sp_e(rtrim((string) $SITEURL, '/') . '/plugins/Dashboard/assets/css/gridstack.min.css'); ?>"/>
        <?php endif; ?>
        <div id="wpbody-content">
            <div class="wrap">
                <?php if (function_exists('wp_simple_render_subtabs')) { wp_simple_render_subtabs(); } ?>

                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px; flex-wrap:wrap; gap:12px;">
                    <h2 style="margin:0 !important;"><?php echo sp_e(wp_i18n('DASH_GRID_TITLE', 'Dashboard grids')); ?></h2>
                    <a href="load.php?id=simplepress&amp;sub=dashboard" class="button"><?php echo sp_e(wp_i18n('TAB_DASHBOARD', 'Dashboard')); ?></a>
                </div>

                <?php if (isset($_GET['saved'])): ?>
                    <div class="updated"><p><?php echo sp_e(wp_i18n('DASH_GRID_SAVED', 'Grid settings saved.')); ?></p></div>
                <?php elseif (isset($_GET['created'])): ?>
                    <div class="updated"><p><?php echo sp_e(wp_i18n('DASH_GRID_CREATED', 'New grid created and activated.')); ?></p></div>
                <?php elseif (isset($_GET['deleted'])): ?>
                    <div class="updated"><p><?php echo sp_e(wp_i18n('DASH_GRID_DELETED', 'Grid deleted.')); ?></p></div>
                <?php elseif (isset($_GET['error'])): ?>
                    <div class="error"><p><?php echo sp_e(wp_i18n('DASH_GRID_ERROR', 'The grid could not be saved. Check the name and try again.')); ?></p></div>
                <?php endif; ?>

                <p class="description" style="max-width:900px; margin-bottom:16px;">
                    <?php echo sp_e(wp_i18n('DASH_GRID_INTRO', 'Create several cockpit grids and switch between them. The "Dashboard layout" grid keeps the positions and sizes saved in the Dashboard plugin. Custom grids use their own order, width and hidden widgets.')); ?>
                </p>

                <style>
                    .sp-grid-toolbar { display:flex; gap:20px; flex-wrap:wrap; align-items:flex-start; margin-bottom:20px; }
                    .sp-grid-toolbar form { background:var(--wp-card-bg); border:1px solid var(--wp-border); border-radius:3px; padding:14px 16px; }
                    .sp-grid-toolbar label { display:block; font-weight:600; margin-bottom:6px; }
                    #sp-grid-editor {
                        background:var(--wp-surface-alt);
                        border:1px solid var(--wp-border);
                        border-radius:4px;
                        min-height:160px;
                        padding:6px;
                    }
                    .sp-grid-card {
                        background:var(--wp-card-bg);
                        border:1px solid var(--wp-blue);
                        border-radius:4px;
                        padding:12px 14px;
                        display:flex;
                        align-items:flex-start;
                        justify-content:space-between;
                        gap:10px;
                        box-shadow:0 1px 3px rgba(0,0,0,.08);
                        overflow:hidden;
                    }
                    .sp-grid-card-title { font-weight:600; font-size:13px; color:var(--wp-text-strong); }
                    .sp-grid-card-size { font-size:11px; color:var(--wp-text-muted); }
                    .sp-grid-card-actions { display:flex; align-items:center; gap:8px; }
                    .sp-grid-remove {
                        border:none; background:none; color:var(--wp-danger, #d63638);
                        font-size:18px; line-height:1; cursor:pointer; padding:0 2px;
                    }
                    .sp-grid-available { display:flex; flex-wrap:wrap; gap:8px; margin-top:12px; }
                    .sp-grid-chip {
                        border:1px dashed var(--wp-border); background:var(--wp-card-bg);
                        border-radius:3px; padding:6px 10px; cursor:pointer; font-size:12px;
                    }
                    .sp-grid-chip:hover { border-color:var(--wp-blue); color:var(--wp-blue); }
                    .sp-grid-editor-fallback { display:grid !important; grid-template-columns:repeat(12,minmax(0,1fr)); gap:12px; }
                    .sp-grid-editor-fallback .grid-stack-item { grid-column:span 12; }
                    .sp-grid-section { background:var(--wp-card-bg); border:1px solid var(--wp-border); border-radius:3px; padding:14px 16px; margin-bottom:16px; }
                    .sp-grid-mode-row label { margin-right:20px; font-weight:400; }
                </style>

                <div class="sp-grid-toolbar">
                    <form method="post" action="<?php echo sp_e(sp_admin_url('dashboard-layout')); ?>">
                        <?php sp_nonce_field('dashboard_grids'); ?>
                        <input type="hidden" name="sp_save_dashboard_grid" value="1">
                        <input type="hidden" name="grid_action" value="create">
                        <label for="sp-grid-label"><?php echo sp_e(wp_i18n('DASH_GRID_NEW', 'New grid')); ?></label>
                        <input type="text" id="sp-grid-label" name="grid_label" required maxlength="60" placeholder="<?php echo sp_e(wp_i18n('DASH_GRID_NAME', 'Grid name')); ?>" style="min-width:200px;">
                        <button type="submit" class="button button-primary"><?php echo sp_e(wp_i18n('DASH_GRID_CREATE', 'Create grid')); ?></button>
                    </form>

                    <form method="post" action="<?php echo sp_e(sp_admin_url('dashboard-layout')); ?>">
                        <?php sp_nonce_field('dashboard_grids'); ?>
                        <input type="hidden" name="sp_save_dashboard_grid" value="1">
                        <input type="hidden" name="grid_action" value="activate">
                        <label for="sp-grid-active"><?php echo sp_e(wp_i18n('DASH_GRID_ACTIVE', 'Active grid')); ?></label>
                        <select id="sp-grid-active" name="grid_key" style="min-width:200px;">
                            <?php foreach ($grids as $key => $candidate): ?>
                                <option value="<?php echo sp_e($key); ?>" <?php echo $key === $active ? 'selected' : ''; ?>><?php echo sp_e($candidate['label']); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit" class="button"><?php echo sp_e(wp_i18n('DASH_GRID_ACTIVATE', 'Use this grid')); ?></button>
                    </form>

                    <?php if ($active !== 'default'): ?>
                        <form method="post" action="<?php echo sp_e(sp_admin_url('dashboard-layout')); ?>" onsubmit="return confirm('<?php echo sp_e(wp_i18n('DASH_GRID_DELETE_CONFIRM', 'Delete this grid?')); ?>');" style="padding:14px 0; border:none; background:none;">
                            <?php sp_nonce_field('dashboard_grids'); ?>
                            <input type="hidden" name="sp_save_dashboard_grid" value="1">
                            <input type="hidden" name="grid_action" value="delete">
                            <input type="hidden" name="grid_key" value="<?php echo sp_e($active); ?>">
                            <button type="submit" class="button"><?php echo sp_e(wp_i18n('DASH_GRID_DELETE', 'Delete grid')); ?></button>
                        </form>
                    <?php endif; ?>
                </div>

                <?php if (!$has_dashboard): ?>
                    <div class="notice notice-warning" style="margin:0 0 16px; padding:10px 14px; background:#fff8e5; border-left:4px solid #dba617;">
                        <p style="margin:0;"><?php echo sp_e(wp_i18n('DASH_GRID_NO_DASHBOARD', 'The Dashboard plugin is not active. Only the SimplePress cockpit widgets are available in the grid.')); ?></p>
                    </div>
                <?php endif; ?>

                <form method="post" action="<?php echo sp_e(sp_admin_url('dashboard-layout')); ?>" id="sp-grid-form">
                    <?php sp_nonce_field('dashboard_grids'); ?>
                    <input type="hidden" name="sp_save_dashboard_grid" value="1">
                    <input type="hidden" name="grid_action" value="save">
                    <input type="hidden" name="sp_grid_layout" id="sp-grid-layout" value="<?php echo sp_e($editor_json); ?>">

                    <div class="sp-grid-section">
                        <strong style="display:block; margin-bottom:8px;"><?php echo sp_e(wp_i18n('DASH_GRID_MODE', 'Layout source')); ?></strong>
                        <div class="sp-grid-mode-row">
                            <label style="display:inline-flex; align-items:center; gap:6px;">
                                <input type="radio" name="grid_mode" value="dashboard" <?php echo $grid['mode'] === 'dashboard' ? 'checked' : ''; ?>>
                                <?php echo sp_e(wp_i18n('DASH_GRID_MODE_DASHBOARD', 'Keep the Dashboard plugin grid')); ?>
                            </label>
                            <label style="display:inline-flex; align-items:center; gap:6px;">
                                <input type="radio" name="grid_mode" value="custom" <?php echo $grid['mode'] === 'custom' ? 'checked' : ''; ?>>
                                <?php echo sp_e(wp_i18n('DASH_GRID_MODE_CUSTOM', 'Use this custom grid')); ?>
                            </label>
                        </div>
                        <p class="description" style="margin:8px 0 0;"><?php echo sp_e(wp_i18n('DASH_GRID_MODE_HINT', 'Custom mode uses the order, width, height and visibility set below. Dashboard mode ignores them and follows the layout saved in Dashboard > Layout.')); ?></p>
                    </div>

                    <?php if ($has_grid): ?>
                        <div class="sp-grid-section">
                            <strong style="display:block; margin-bottom:4px;"><?php echo sp_e(wp_i18n('DASH_GRID_EDITOR', 'Grid editor')); ?></strong>
                            <p class="description" style="margin:0 0 12px;"><?php echo sp_e(wp_i18n('DASH_GRID_EDITOR_HINT', 'Drag and resize the cards to build the cockpit grid. Click × to hide a widget; click a hidden widget below to add it back.')); ?></p>
                            <div class="grid-stack" id="sp-grid-editor">
                                <?php foreach ($cards as $card): ?>
                                    <div class="grid-stack-item" gs-id="<?php echo sp_e($card['id']); ?>" data-name="<?php echo sp_e($card['name']); ?>"
                                         gs-x="<?php echo $card['x']; ?>" gs-y="<?php echo $card['y']; ?>"
                                         gs-w="<?php echo $card['w']; ?>" gs-h="<?php echo $card['h']; ?>">
                                        <div class="grid-stack-item-content sp-grid-card">
                                            <span>
                                                <span class="sp-grid-card-title"><?php echo sp_e($card['name']); ?></span><br>
                                                <span class="sp-grid-card-size"><?php echo $card['w'] . '×' . $card['h']; ?></span>
                                            </span>
                                            <span class="sp-grid-card-actions">
                                                <button type="button" class="sp-grid-remove" title="<?php echo sp_e($remove_label); ?>" aria-label="<?php echo sp_e($remove_label); ?>">×</button>
                                            </span>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <?php if (!empty($hidden_cards)): ?>
                                <p class="description" style="margin:14px 0 0;"><?php echo sp_e(wp_i18n('DASH_GRID_AVAILABLE', 'Hidden widgets — click to add back')); ?></p>
                                <div class="sp-grid-available" id="sp-grid-available">
                                    <?php foreach ($hidden_cards as $id => $card): ?>
                                        <button type="button" class="sp-grid-chip"
                                                data-id="<?php echo sp_e($id); ?>"
                                                data-name="<?php echo sp_e($card['name']); ?>"
                                                data-w="<?php echo (int) $card['w']; ?>"
                                                data-h="<?php echo (int) $card['h']; ?>">+ <?php echo sp_e($card['name']); ?></button>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <div class="sp-grid-available" id="sp-grid-available"></div>
                            <?php endif; ?>
                            <p class="description" style="margin:12px 0 0;"><?php echo sp_e(wp_i18n('DASH_GRID_DRAG_HINT', 'Dragging or resizing a card switches the layout source to the custom grid.')); ?></p>
                        </div>
                    <?php endif; ?>

                    <p class="submit">
                        <input type="submit" class="button button-primary" value="<?php echo sp_e(wp_i18n('DASH_GRID_SAVE', 'Save grid')); ?>">
                    </p>
                </form>
            </div>
        </div>

        <?php if ($has_grid): ?>
            <script src="<?php echo sp_e(rtrim((string) $SITEURL, '/') . '/plugins/Dashboard/assets/js/gridstack-all.js'); ?>"></script>
            <script>
            (function () {
                var form = document.getElementById('sp-grid-form');
                var gridEl = document.getElementById('sp-grid-editor');
                if (!form || !gridEl) { return; }

                var layoutInput = document.getElementById('sp-grid-layout');
                var available = document.getElementById('sp-grid-available');
                var removeTitle = <?php echo json_encode($remove_label, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

                if (!window.GridStack) {
                    gridEl.classList.add('sp-grid-editor-fallback');
                    return;
                }

                var editor = GridStack.init({
                    cellHeight: 80,
                    margin: 10,
                    float: false,
                    minRow: 3,
                    column: 12
                }, '#sp-grid-editor');

                function useCustom() {
                    var radio = form.querySelector('input[name="grid_mode"][value="custom"]');
                    if (radio) { radio.checked = true; }
                }

                function cardMarkup(name) {
                    var frag = document.createDocumentFragment();
                    var text = document.createElement('span');
                    var title = document.createElement('span');
                    title.className = 'sp-grid-card-title';
                    title.textContent = name;
                    var size = document.createElement('span');
                    size.className = 'sp-grid-card-size';
                    size.textContent = '4×2';
                    text.appendChild(title);
                    text.appendChild(document.createElement('br'));
                    text.appendChild(size);
                    var actions = document.createElement('span');
                    actions.className = 'sp-grid-card-actions';
                    var btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = 'sp-grid-remove';
                    btn.textContent = '×';
                    btn.title = removeTitle;
                    btn.setAttribute('aria-label', removeTitle);
                    actions.appendChild(btn);
                    frag.appendChild(text);
                    frag.appendChild(actions);
                    return frag;
                }

                function bindRemove(widgetEl) {
                    var btn = widgetEl.querySelector('.sp-grid-remove');
                    if (!btn || btn.dataset.bound) { return; }
                    btn.dataset.bound = '1';
                    btn.addEventListener('click', function () {
                        var node = widgetEl.gridstackNode || {};
                        var id = node.id || widgetEl.getAttribute('gs-id');
                        var name = widgetEl.dataset.name || '';
                        var w = node.w || 4;
                        var h = node.h || 2;
                        editor.removeWidget(widgetEl);
                        addChip(id, name, w, h);
                    });
                }

                function addChip(id, name, w, h) {
                    if (!available) { return; }
                    var chip = document.createElement('button');
                    chip.type = 'button';
                    chip.className = 'sp-grid-chip';
                    chip.textContent = '+ ' + name;
                    chip.addEventListener('click', function () {
                        addCard(id, name, w, h);
                        chip.remove();
                    });
                    available.appendChild(chip);
                }

                function addCard(id, name, w, h) {
                    var el = editor.addWidget({ id: id, w: w || 4, h: h || 2 });
                    if (!el) { return; }
                    var content = el.querySelector('.grid-stack-item-content');
                    if (!content) {
                        content = document.createElement('div');
                        content.className = 'grid-stack-item-content';
                        el.appendChild(content);
                    }
                    // Keep the existing content element so GridStack resize handles survive.
                    content.classList.add('sp-grid-card');
                    content.appendChild(cardMarkup(name));
                    el.dataset.name = name;
                    el.setAttribute('gs-id', id);
                    bindRemove(el);
                    var node = el.gridstackNode || {};
                    var size = el.querySelector('.sp-grid-card-size');
                    if (size && node.w) { size.textContent = node.w + '×' + node.h; }
                }

                editor.engine.nodes.forEach(function (node) { bindRemove(node.el); });

                editor.on('dragstop', useCustom);
                editor.on('resizestop', useCustom);
                editor.on('change', function (event, nodes) {
                    (nodes || []).forEach(function (node) {
                        if (!node.el) { return; }
                        var size = node.el.querySelector('.sp-grid-card-size');
                        if (size) { size.textContent = node.w + '×' + node.h; }
                    });
                });

                form.addEventListener('submit', function () {
                    var layout = editor.engine.nodes.map(function (node) {
                        return { id: node.id, x: node.x, y: node.y, w: node.w, h: node.h };
                    });
                    if (layoutInput) { layoutInput.value = JSON.stringify(layout); }
                });
            })();
            </script>
        <?php endif; ?>
        <?php
    }
}
