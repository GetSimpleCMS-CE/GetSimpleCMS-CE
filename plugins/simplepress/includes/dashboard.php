<?php
if (!defined('IN_GS')) { die('You cannot load this file directly!'); }

# ==============================================================================
# 1. PRZETWARZANIE SZYBKIEGO SZKICU (QUICK DRAFT)
# ==============================================================================
function wp_simple_process_quick_draft() {
    if (!isset($_POST['wp_quick_draft'])) {
        return;
    }
    sp_require_post('quick_draft');
    $title = trim(strip_tags((string) ($_POST['post_title'] ?? '')));
    $content = (string) ($_POST['post_content'] ?? '');
    if ($title === '') {
        return;
    }
    if (function_exists('xss_clean')) {
        $content = xss_clean($content);
    }
    $base = function_exists('clean_url') ? clean_url(to7bit($title)) : preg_replace('/[^a-z0-9_-]/', '-', strtolower($title));
    $base = trim($base, '-');
    if ($base === '') {
        $base = 'draft-' . time();
    }
    $url = $base;
    $count = 1;
    while (file_exists(GSDATAPAGESPATH . $url . '.xml')) {
        $url = $base . '-' . $count;
        $count++;
    }
    $xml = new SimpleXMLExtended('<?xml version="1.0" encoding="UTF-8"?><item></item>');
    $xml->addChild('url', $url);
    $xml->addChild('title')->addCData($title);
    $xml->addChild('pubDate', date('r'));
    $xml->addChild('content')->addCData($content);
    $xml->addChild('template', 'template.php');
    $xml->addChild('parent', '');
    $xml->addChild('menu', '');
    $xml->addChild('menuStatus', '');
    $xml->addChild('menuOrder', '0');
    $xml->addChild('private', 'Y');
    $xml->addChild('author', sp_current_user());
    if (XMLsave($xml, GSDATAPAGESPATH . $url . '.xml')) {
        @chmod(GSDATAPAGESPATH . $url . '.xml', 0640);
        if (function_exists('create_pagesxml')) {
            create_pagesxml(true);
        }
        sp_log('quick_draft', $url);
        sp_redirect(sp_admin_url('dashboard', 'saved=1'));
    }
    sp_redirect(sp_admin_url('dashboard', 'error=draft'));
}

# ==============================================================================
# 2. ŚLEDZENIE ODSŁON I WIZYT (STATYSTYKI)
# ==============================================================================
function wp_simple_track_views() {
    if (sp_is_authenticated()) {
        return;
    }
    $stats_file = GSDATAOTHERPATH . 'simplepress/stats.json';
    $today = date('Y-m-d');
    $page = isset($_GET['id']) ? clean_url((string) $_GET['id']) : 'index';
    if ($page === '') { $page = 'index'; }
    $ip = sha1(($GLOBALS['SALT'] ?? 'sp') . ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'));

    $data = sp_read_json($stats_file, ['days' => [], 'pages' => []]);
    if (!isset($data['days'][$today])) {
        $data['days'][$today] = ['views' => 0, 'visitors' => []];
    }
    $data['days'][$today]['views'] = (int) $data['days'][$today]['views'] + 1;
    $visitors = is_array($data['days'][$today]['visitors']) ? $data['days'][$today]['visitors'] : [];
    if (!in_array($ip, $visitors, true) && count($visitors) < 500) {
        $visitors[] = $ip;
    }
    $data['days'][$today]['visitors'] = $visitors;
    $data['pages'][$page] = (int) ($data['pages'][$page] ?? 0) + 1;

    // Keep the data bounded.
    krsort($data['days']);
    $data['days'] = array_slice($data['days'], 0, 90, true);
    arsort($data['pages']);
    $data['pages'] = array_slice($data['pages'], 0, 100, true);

    sp_write_json($stats_file, $data);
}

# ==============================================================================
# 3. GŁÓWNY WIDOK KOKPITU
# ==============================================================================
function wp_simple_dashboard_view() {
    global $SITEURL, $TEMPLATE;

    if (function_exists('sp_dashboard_can_access') && !sp_dashboard_can_access()) {
        ?>
        <style>#sidebar{display:none!important;}#maincontent{width:100%!important;float:none!important;margin-right:0!important;}</style>
        <div id="wpbody-content">
            <?php wp_simple_render_subtabs(); ?>
            <div style="background:var(--wp-card-bg); border:1px solid var(--wp-border); border-left:4px solid var(--wp-danger, #d63638); border-radius:4px; padding:18px 20px; margin-top:20px;">
                <h2 style="margin:0 0 8px; font-size:16px;"><?php echo sp_e(wp_i18n('TAB_DASHBOARD', 'Dashboard')); ?></h2>
                <p style="margin:0 0 12px; color:var(--wp-text-muted);"><?php echo sp_e(wp_i18n('DASH_ACCESS_DENIED', 'You do not have access to the dashboard. Contact an administrator.')); ?></p>
                <a class="button button-primary" href="pages.php"><?php echo sp_e(wp_i18n('NAV_PAGES', 'Pages')); ?></a>
            </div>
        </div>
        <?php
        return;
    }

    $pages_count = 0;
    $drafts_count = 0;
    $recent_pages = [];
    $data_file = GSDATAOTHERPATH . 'pages.xml';

    if (file_exists($data_file)) {
        $xml = getXML($data_file);
        if ($xml && isset($xml->item)) {
            $pages_count = count($xml->item);
            foreach ($xml->item as $page) {
                $is_private = ((string)$page->private === 'Y' || (string)$page->private === '1');
                if ($is_private) {
                    $drafts_count++;
                }

                $recent_pages[] = [
                    'url' => (string)$page->url,
                    'title' => (string)$page->title,
                    'date' => (string)$page->pubDate,
                    'private' => $is_private
                ];
            }
            usort($recent_pages, function($a, $b) {
                return strtotime($b['date']) - strtotime($a['date']);
            });
            $recent_pages = array_slice($recent_pages, 0, 5);
        }
    }

    $components_count = 0;
    $comp_file = GSDATAOTHERPATH . 'components.xml';
    if (file_exists($comp_file)) {
        $c_xml = getXML($comp_file);
        if ($c_xml && isset($c_xml->item)) {
            $components_count = count($c_xml->item);
        }
    }

    global $live_plugins;
    $active_plugins_count = is_array($live_plugins) ? count(array_filter($live_plugins, function ($v) { return $v === 'true'; })) : count(glob(GSPLUGINPATH . '*.php'));

    $upload_dir = defined('GSDATAUPLOADPATH') ? GSDATAUPLOADPATH : GSROOTPATH . 'data/uploads/';
    $files_count = 0;
    $uploads_size = 0;
    if (is_dir($upload_dir)) {
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($upload_dir, RecursiveDirectoryIterator::SKIP_DOTS));
        foreach ($iterator as $f) {
            if ($f->isFile()) {
                $files_count++;
                $uploads_size += $f->getSize();
            }
        }
    }
    $uploads_size_str = function_exists('fSize') ? strip_tags(fSize($uploads_size)) : round($uploads_size / 1048576, 2) . ' MB';
	
    $chart_days = [];
    for ($i = 6; $i >= 0; $i--) {
        $d = date('Y-m-d', strtotime("-$i days"));
        $chart_days[$d] = ['label' => date('d.m', strtotime($d)), 'views' => 0, 'visitors' => 0];
    }

    $stats_file = GSDATAOTHERPATH . 'simplepress/stats.json';
    if (!is_file($stats_file) && is_file(GSDATAOTHERPATH . 'wp_stats.xml')) {
        $oldXml = @simplexml_load_file(GSDATAOTHERPATH . 'wp_stats.xml');
        if ($oldXml) {
            $migrated = ['days' => [], 'pages' => []];
            foreach ($oldXml->day as $day) {
                $migrated['days'][(string) $day['date']] = [
                    'views' => (int) $day->views,
                    'visitors' => array_values(array_filter(explode(',', (string) $day->visitors))),
                ];
            }
            foreach ($oldXml->page as $page) {
                $migrated['pages'][(string) $page['slug']] = (int) $page->views;
            }
            sp_write_json($stats_file, $migrated);
        }
    }
    $stats = sp_read_json($stats_file, ['days' => [], 'pages' => []]);
    $total_views_week = 0;
    $total_visitors_week = 0;
    foreach ($chart_days as $date => $unused) {
        $day = $stats['days'][$date] ?? ['views' => 0, 'visitors' => []];
        $views = (int) ($day['views'] ?? 0);
        $visitors = is_array($day['visitors'] ?? null) ? count($day['visitors']) : 0;
        $chart_days[$date]['views'] = $views;
        $chart_days[$date]['visitors'] = $visitors;
        $total_views_week += $views;
        $total_visitors_week += $visitors;
    }

    $max_views = 1;
    foreach ($chart_days as $cd) {
        if ($cd['views'] > $max_views) { $max_views = $cd['views']; }
    }

    $php_ver = phpversion();
    $gd_installed = extension_loaded('gd');
    $sqlite_installed = class_exists('SQLite3');
    $upload_max = ini_get('upload_max_filesize');
    $memory_limit = ini_get('memory_limit');
    $uploads_writable = is_writable($upload_dir);
    $pages_writable = is_writable(GSDATAPAGESPATH);

    // Active grid plus the current user's personal layout (if saved).
    if (function_exists('sp_dashboard_effective_grid')) {
        $sp_grid = sp_dashboard_effective_grid();
    } else {
        $sp_grid = function_exists('sp_dashboard_active_grid') ? sp_dashboard_active_grid() : ['mode' => 'dashboard', 'hidden' => [], 'items' => []];
    }
    $sp_grid_hidden = isset($sp_grid['hidden']) && is_array($sp_grid['hidden']) ? $sp_grid['hidden'] : [];

    // Per-widget permissions managed in SimplePress > Dashboard access.
    $dash_can = function ($item) use ($sp_grid_hidden) {
        if (in_array((string) $item, $sp_grid_hidden, true)) {
            return false;
        }
        return !function_exists('sp_dashboard_can_see_item') || sp_dashboard_can_see_item($item);
    };
    // Merge the enabled widgets from the Dashboard plugin into this cockpit.
    // Dashboard mode keeps gs-x/y/w/h saved by the Dashboard plugin; custom mode
    // uses the order, width and height of the active SimplePress grid.
    $dash_modules = [];
    if (function_exists('dash_get_modules') && function_exists('dash_get_layout') && function_exists('sp_dashboard_resolve_modules')) {
        $dash_layout = dash_get_layout();
        $dash_enabled = isset($dash_layout['enabled']) && is_array($dash_layout['enabled']) ? $dash_layout['enabled'] : [];
        $dash_defs = dash_get_modules();
        $dash_positions = [];
        if (!empty($dash_layout['grid']) && is_array($dash_layout['grid'])) {
            foreach ($dash_layout['grid'] as $dash_pos) {
                if (isset($dash_pos['id'])) {
                    $dash_positions[$dash_pos['id']] = $dash_pos;
                }
            }
        }
        $dash_modules = sp_dashboard_resolve_modules($dash_enabled, $dash_defs, $dash_positions, $sp_grid, $dash_can);
    }

    // SimplePress widgets join the same grid as the Dashboard modules.
    $sp_widget_ids = [];
    $sp_widget_layout = [];
    if (function_exists('sp_dashboard_widget_sizes') && function_exists('sp_dashboard_place_widgets')) {
        foreach (array_keys(sp_dashboard_widget_sizes()) as $sp_wid) {
            if ($dash_can($sp_wid)) {
                $sp_widget_ids[] = $sp_wid;
            }
        }
        $dash_bottom = 0;
        foreach ($dash_modules as $dash_minfo) {
            $dash_bottom = max($dash_bottom, (int) $dash_minfo['y'] + (int) $dash_minfo['h']);
        }
        $sp_widget_layout = sp_dashboard_place_widgets($sp_widget_ids, $sp_grid, $sp_grid['mode'], $dash_bottom);
    }

    // Items the current user may arrange, even when they are all hidden.
    $sp_arrangeable = [];
    if (function_exists('sp_dashboard_available_item_ids')) {
        $sp_admin_grid = function_exists('sp_dashboard_active_grid') ? sp_dashboard_active_grid() : ['hidden' => []];
        $sp_admin_hidden_all = isset($sp_admin_grid['hidden']) && is_array($sp_admin_grid['hidden']) ? $sp_admin_grid['hidden'] : [];
        foreach (sp_dashboard_available_item_ids() as $sp_arrange_id) {
            if (in_array($sp_arrange_id, $sp_admin_hidden_all, true)) {
                continue;
            }
            if (function_exists('sp_dashboard_can_see_item') && !sp_dashboard_can_see_item($sp_arrange_id)) {
                continue;
            }
            $sp_arrangeable[] = $sp_arrange_id;
        }
    } else {
        $sp_arrangeable = array_merge(array_keys($dash_modules), $sp_widget_ids);
    }

    // Items hidden personally by the user (available to restore while editing).
    $sp_user_hidden_chips = [];
    $sp_user_hidden_ids = [];
    if (function_exists('sp_dashboard_user_layout')) {
        $sp_user_layout = sp_dashboard_user_layout();
        if (is_array($sp_user_layout)) {
            $sp_user_hidden_ids = isset($sp_user_layout['hidden']) ? array_values(array_map('strval', $sp_user_layout['hidden'])) : [];
            $sp_all_items = function_exists('sp_dashboard_items') ? sp_dashboard_items() : [];
            $sp_admin_hidden = function_exists('sp_dashboard_active_grid') ? (sp_dashboard_active_grid()['hidden'] ?? []) : [];
            $sp_available_ids = function_exists('sp_dashboard_available_item_ids') ? sp_dashboard_available_item_ids() : [];
            foreach ($sp_user_hidden_ids as $sp_hidden_id) {
                if (function_exists('sp_dashboard_can_see_item') && !sp_dashboard_can_see_item($sp_hidden_id)) {
                    continue;
                }
                // Items the administrator hides are not the user's to restore.
                if (in_array($sp_hidden_id, $sp_admin_hidden, true)) {
                    continue;
                }
                if ($sp_available_ids && !in_array($sp_hidden_id, $sp_available_ids, true)) {
                    continue;
                }
                $sp_user_hidden_chips[$sp_hidden_id] = isset($sp_all_items[$sp_hidden_id]['label']) ? $sp_all_items[$sp_hidden_id]['label'] : $sp_hidden_id;
            }
        }
    }
    ?>
    <?php if (!empty($dash_modules) || !empty($sp_widget_ids)): ?>
        <link rel="stylesheet" href="<?php echo $SITEURL; ?>plugins/Dashboard/assets/css/gridstack.min.css"/>
    <?php endif; ?>
    <style>
        /* UKRYCIE PRAWEGO SIDEBARA ORAZ ROZCIĄGNIĘCIE KOKPITU NA PEŁNĄ SZEROKOŚĆ */
        #sidebar {
            display: none !important;
        }
        #maincontent {
            width: 100% !important;
            float: none !important;
            margin-right: 0 !important;
        }
        .bodycontent.clearfix {
            display: block !important;
        }

        /* Siatka widgetów kokpitu */
        .wp-dashboard-grid {
            display: flex;
            gap: 20px;
            margin-top: 15px;
        }
        .wp-dashboard-grid .postbox-container {
            flex: 1;
            min-width: 0;
            display: flex;
            flex-direction: column;
            gap: 20px;
        }
        .wp-dashboard-grid.single-column {
            flex-direction: column !important;
        }
        .wp-dashboard-grid.single-column .postbox-container {
            width: 100% !important;
        }

        .postbox {
            background: var(--wp-card-bg);
            border: 1px solid var(--wp-border, var(--wp-border));
            border-radius: 4px;
            box-shadow: 0 1px 2px rgba(0,0,0,0.04);
            overflow: hidden;
            transition: all 0.2s;
        }
        .postbox-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 12px 16px;
            border-bottom: 1px solid var(--wp-border);
            background: var(--wp-surface-alt);
            cursor: pointer;
            user-select: none;
        }
        .postbox-header h2 {
            margin: 0 !important;
            font-size: 14px !important;
            font-weight: 600 !important;
            color: var(--wp-text-strong);
        }
        .postbox-header .toggle-indicator {
            color: var(--wp-text-faint);
            font-size: 14px;
            transition: transform 0.2s;
        }
        .postbox.closed .postbox-header {
            border-bottom: none;
        }
        .postbox.closed .inside {
            display: none !important;
        }
        .postbox.closed .toggle-indicator {
            transform: rotate(-90deg);
        }
        .postbox .inside {
            padding: 16px;
        }

        .stats-summary {
            display: flex;
            gap: 15px;
            margin-bottom: 16px;
        }
        .stat-box {
            flex: 1;
            background: var(--wp-surface-alt);
            border: 1px solid var(--wp-border);
            border-radius: 4px;
            padding: 12px;
            text-align: center;
        }
        .stat-box .stat-num {
            display: block;
            font-size: 22px;
            font-weight: 700;
            color: var(--wp-blue);
            line-height: 1.2;
        }
        .stat-box .stat-desc {
            font-size: 11px;
            color: var(--wp-text-muted);
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .stats-bar-chart {
            display: flex;
            align-items: flex-end;
            justify-content: space-between;
            height: 120px;
            padding-top: 15px;
            border-bottom: 1px solid var(--wp-border);
            gap: 8px;
        }
        .chart-col {
            flex: 1;
            display: flex;
            flex-direction: column;
            align-items: center;
            height: 100%;
            justify-content: flex-end;
        }
        .bar-fill {
            width: 100%;
            max-width: 24px;
            background: var(--wp-blue);
            border-radius: 3px 3px 0 0;
            transition: height 0.3s ease, background 0.2s;
            cursor: pointer;
        }
        .bar-fill:hover {
            background: var(--wp-blue-hover);
        }
        .bar-label {
            font-size: 10px;
            color: var(--wp-text-muted);
            margin-top: 6px;
        }

        #wp-screen-meta-panel {
            background: var(--wp-card-bg);
            border: 1px solid var(--wp-border, var(--wp-border));
            padding: 16px 20px;
            margin-bottom: 20px;
            display: none;
            box-shadow: 0 2px 6px rgba(0,0,0,0.06);
            border-radius: 4px;
        }

        /* Widgets merged from the Dashboard plugin */
        .sp-dash-section-title {
            font-size: 15px;
            font-weight: 600;
            color: var(--wp-text-strong);
            margin: 0 0 10px 0;
        }
        .sp-dash-grid {
            margin-bottom: 24px;
        }
        .sp-dash-grid > .grid-stack-item > .grid-stack-item-content {
            background: var(--wp-card-bg);
            border: 1px solid var(--wp-border);
            border-radius: 4px;
            padding: 12px;
            /* Same look as Dashboard: overflow stays reachable but no visible scrollbars. */
            overflow: auto;
            scrollbar-width: none;
            -ms-overflow-style: none;
        }
        .sp-dash-grid > .grid-stack-item > .grid-stack-item-content::-webkit-scrollbar {
            display: none;
        }
        .sp-dash-widget {
            display: flex;
            flex-direction: column;
        }
        .sp-dash-widget-title {
            font-size: 13px;
            font-weight: 600;
            color: var(--wp-text-strong);
            margin: 0 0 10px 0;
            padding-bottom: 8px;
            border-bottom: 1px solid var(--wp-border-light);
        }
        .sp-dash-widget-body {
            flex: 1;
            min-height: 0;
            overflow: auto;
            scrollbar-width: none;
            -ms-overflow-style: none;
        }
        .sp-dash-widget-body::-webkit-scrollbar {
            display: none;
        }
        .sp-grid-edit-mode > .grid-stack-item > .grid-stack-item-content {
            outline: 2px dashed var(--wp-blue);
            outline-offset: -2px;
            cursor: move;
        }
        .sp-grid-hide {
            position: absolute;
            top: 4px;
            right: 4px;
            z-index: 5;
            width: 22px;
            height: 22px;
            border: 0;
            border-radius: 50%;
            background: var(--wp-danger, #d63638);
            color: #fff;
            font-size: 15px;
            line-height: 1;
            cursor: pointer;
        }
        .sp-grid-available {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
        }
        .sp-grid-chip {
            border: 1px dashed var(--wp-border);
            background: var(--wp-card-bg);
            border-radius: 3px;
            padding: 6px 10px;
            cursor: pointer;
            font-size: 12px;
        }
        .sp-grid-chip:hover {
            border-color: var(--wp-blue);
            color: var(--wp-blue);
        }
        .sp-dash-grid-fallback {
            display: grid !important;
            grid-template-columns: repeat(12, minmax(0, 1fr));
            gap: 20px;
            position: static !important;
        }
        .sp-dash-grid-fallback > .grid-stack-item {
            position: static !important;
            grid-column: span 12;
            transform: none !important;
        }
		
		.cl-gear {
			display: inline-flex;
			width: 16px;
			height: 16px;
			align-items: center;
			justify-content: center;
			cursor: pointer;
			color: #9aa5b1;
			background: transparent;
			border: none;
			padding: 0;
			transition: color 0.2s, transform 0.2s;
		}
		.cl-gear:hover {
			color: var(--wp-blue);
		}
		.cl-gear.active {
			color: var(--wp-blue);
			transform: rotate(45deg);
		}
		
		.nav-dash .button {
			padding: 3px 7px !important;
			border-radius: 5px !important;
		}

    </style>

    <div id="wpbody-content">
        <?php wp_simple_render_subtabs(); ?>

        <div id="wp-screen-meta-panel">
            <div style="font-size:13px;">
                <legend style="font-weight:600; margin-bottom:12px; color:var(--wp-text-strong); font-size:14px;"><?php echo sp_e(wp_i18n('DASH_WIDGET_VISIBILITY', 'Dashboard widget visibility')); ?></legend>
                <div style="display:flex; gap:22px; flex-wrap:wrap; align-items:center;">
                    <?php if ($dash_can('sp_stats')): ?><label style="cursor:pointer;"><input type="checkbox" class="screen-meta-toggle-box" data-target="widget-stats" checked> <?php echo sp_e(wp_i18n('DASH_WIDGET_STATS', 'Views statistics')); ?></label><?php endif; ?>
                    <?php if ($dash_can('sp_glance')): ?><label style="cursor:pointer;"><input type="checkbox" class="screen-meta-toggle-box" data-target="widget-glance" checked> <?php echo sp_e(wp_i18n('DASH_WIDGET_GLANCE', 'At a glance')); ?></label><?php endif; ?>
                    <?php if ($dash_can('sp_health')): ?><label style="cursor:pointer;"><input type="checkbox" class="screen-meta-toggle-box" data-target="widget-health" checked> <?php echo sp_e(wp_i18n('DASH_WIDGET_HEALTH', 'Site and server health')); ?></label><?php endif; ?>
                    <?php if ($dash_can('sp_draft')): ?><label style="cursor:pointer;"><input type="checkbox" class="screen-meta-toggle-box" data-target="widget-draft" checked> <?php echo sp_e(wp_i18n('DASH_WIDGET_DRAFT', 'Quick draft')); ?></label><?php endif; ?>
                    <?php if ($dash_can('sp_activity')): ?><label style="cursor:pointer;"><input type="checkbox" class="screen-meta-toggle-box" data-target="widget-activity" checked> <?php echo sp_e(wp_i18n('DASH_WIDGET_ACTIVITY', 'Activity')); ?></label><?php endif; ?>
                    <?php foreach ($dash_modules as $dash_mid => $dash_minfo): ?>
                        <label style="cursor:pointer;"><input type="checkbox" class="screen-meta-toggle-box" data-target="widget-<?php echo htmlspecialchars($dash_mid); ?>" checked> <?php echo htmlspecialchars($dash_minfo['def']['Module Name']); ?></label>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:20px; flex-wrap:wrap; gap:10px;">
            <h2 style="margin:0 !important; font-size:22px; font-weight:600;"><?php echo sp_e(wp_i18n('TAB_DASHBOARD', 'Dashboard')); ?></h2>
            <div style="display:flex; align-items:center; gap:8px;">
                <div class="nav-dash" style="display:none; align-items:center; gap:8px; flex-wrap:wrap;">
                    <?php if (sp_is_administrator()): ?>
                        <a class="button" href="<?php echo sp_e(sp_admin_url('dashboard-layout')); ?>" style="font-size:12px; padding:5px 12px; border-radius:3px; text-decoration:none;">
                            <?php echo sp_e(wp_i18n('TAB_DASHBOARD_LAYOUT', 'Dashboard grids')); ?>
                        </a>
                        <a class="button" href="<?php echo sp_e(sp_admin_url('dashboard-access')); ?>" style="font-size:12px; padding:5px 12px; border-radius:3px; text-decoration:none;">
                            <?php echo sp_e(wp_i18n('TAB_DASHBOARD_ACCESS', 'Dashboard access')); ?>
                        </a>
                    <?php endif; ?>
                    <button type="button" class="button" id="sp-grid-edit" title="<?php echo sp_e(wp_i18n('DASH_GRID_EDIT_HINT', 'Drag and resize widgets, hide them with ×, then save your own grid.')); ?>"><?php echo sp_e(wp_i18n('DASH_GRID_EDIT', 'Edit grid')); ?></button>
                    <button type="button" class="button button-primary" id="sp-grid-save" style="display:none;"><?php echo sp_e(wp_i18n('DASH_GRID_SAVE', 'Save grid')); ?></button>
                    <button type="button" class="button" id="sp-grid-cancel" style="display:none;"><?php echo sp_e(wp_i18n('DASH_GRID_CANCEL', 'Cancel')); ?></button>
                    <button type="button" class="button" id="sp-grid-reset" style="display:none;"><?php echo sp_e(wp_i18n('DASH_GRID_RESET', 'Reset to default')); ?></button>
                    <input type="hidden" id="sp-grid-user-nonce" value="<?php echo sp_e(sp_nonce('user_grid')); ?>">
                    <button type="button" id="wp-screen-options-toggle" class="button" style="font-size:12px; background:var(--wp-surface-alt); border-color:var(--wp-border); color:var(--wp-blue); cursor:pointer; padding:5px 12px; border-radius:3px;">
                        <?php echo sp_e(wp_i18n('DASH_SCREEN_OPTIONS', 'Screen options')); ?> <span id="wp-screen-arrow">▼</span>
                    </button>
                </div>
                <button type="button" class="cl-gear" id="cl-gear-toggle" title="<?php echo sp_e(wp_i18n('DASH_SETTINGS_TOGGLE', 'Toggle dashboard options')); ?>">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z"></path><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1Z"></path></svg>
                </button>
            </div>
        </div>

        <?php if (isset($_GET['saved'])): ?>
            <div class="updated" style="background: var(--wp-card-bg); border-left:4px solid var(--wp-success); padding:10px 15px; margin-bottom:20px; box-shadow:0 1px 2px rgba(0,0,0,0.04);">
                <p style="margin:0; color:var(--wp-text-strong);"><?php echo sp_e(wp_i18n('DASH_DRAFT_SAVED', 'Page draft saved successfully.')); ?></p>
            </div>
        <?php endif; ?>

        <?php if (empty($sp_arrangeable)): ?>
            <div class="postbox"><div class="inside"><?php echo sp_e(wp_i18n('DASH_ACCESS_EMPTY', 'No dashboard widgets are available for your account.')); ?></div></div>
        <?php else: ?>
        <div class="grid-stack sp-dash-grid" id="sp-dash-grid">
            <?php foreach ($dash_modules as $dash_mid => $dash_minfo):
                $dash_mod = $dash_minfo['def'];
            ?>
            <div class="grid-stack-item sp-dash-module" id="widget-<?php echo htmlspecialchars($dash_mid); ?>"
                 data-name="<?php echo htmlspecialchars($dash_mod['Module Name']); ?>"
                 gs-id="<?php echo htmlspecialchars($dash_mid); ?>"
                 gs-x="<?php echo (int) $dash_minfo['x']; ?>" gs-y="<?php echo (int) $dash_minfo['y']; ?>"
                 gs-w="<?php echo (int) $dash_minfo['w']; ?>" gs-h="<?php echo (int) $dash_minfo['h']; ?>">
                <div class="grid-stack-item-content">
                    <?php include(GSPLUGINPATH . 'Dashboard/modules/' . $dash_mod['file']); ?>
                </div>
            </div>
            <?php endforeach; ?>

            <?php if ($dash_can('sp_welcome') && isset($sp_widget_layout['sp_welcome'])): $spw = $sp_widget_layout['sp_welcome']; ?>
            <div class="grid-stack-item" id="widget-welcome" gs-id="sp_welcome" data-name="<?php echo sp_e(wp_i18n('DASH_WIDGET_WELCOME', 'Welcome panel and shortcuts')); ?>"
                 gs-x="<?php echo (int) $spw['x']; ?>" gs-y="<?php echo (int) $spw['y']; ?>"
                 gs-w="<?php echo (int) $spw['w']; ?>" gs-h="<?php echo (int) $spw['h']; ?>">
                <div class="grid-stack-item-content sp-dash-widget">
                    <div class="sp-dash-widget-body">
                        <h2 style="margin:0 0 8px 0; font-size:18px;"><?php echo sp_e(wp_i18n('WELCOME_TO_WORDPRESS', 'Welcome to SimplePress!')); ?></h2>
                        <p style="margin:0 0 16px 0; color:var(--wp-text-muted); font-size:13px;"><?php echo sp_e(wp_i18n('DASH_SHORTCUTS', 'Shortcuts to the most important areas of your site:')); ?></p>
                        <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(200px, 1fr)); gap:20px;">
                            <div>
                                <h3 style="font-size:14px; margin:0 0 10px 0;"><?php echo sp_e(wp_i18n('DASH_GET_STARTED', 'Get started')); ?></h3>
                                <a class="button button-primary" href="theme.php" style="padding:6px 14px;"><?php echo sp_e(wp_i18n('DASH_CUSTOMIZE_THEME', 'Customize theme')); ?></a>
                            </div>
                            <div>
                                <h3 style="font-size:14px; margin:0 0 10px 0;"><?php echo sp_e(wp_i18n('DASH_CONTENT_CREATION', 'Content creation')); ?></h3>
                                <ul style="margin:0; padding-left:18px; line-height:1.8; font-size:13px;">
                                    <li><a href="edit.php" style="text-decoration:none; color:var(--wp-blue);"><?php echo sp_e(wp_i18n('DASH_ADD_NEW_PAGE', 'Add new page')); ?></a></li>
                                    <li><a href="upload.php" style="text-decoration:none; color:var(--wp-blue);"><?php echo sp_e(wp_i18n('DASH_MEDIA_LIBRARY', 'Media library')); ?></a></li>
                                    <li><a href="<?php echo $SITEURL; ?>" target="_blank" style="text-decoration:none; color:var(--wp-blue);"><?php echo sp_e(wp_i18n('DASH_VISIT_SITE', 'Visit site ↗')); ?></a></li>
                                </ul>
                            </div>
                            <div>
                                <h3 style="font-size:14px; margin:0 0 10px 0;"><?php echo sp_e(wp_i18n('DASH_MANAGEMENT', 'Management')); ?></h3>
                                <ul style="margin:0; padding-left:18px; line-height:1.8; font-size:13px;">
                                    <li><a href="load.php?id=simplepress&sub=plugin-repo" style="text-decoration:none; color:var(--wp-blue); font-weight:600;"><?php echo sp_e(wp_i18n('DASH_PLUGIN_INSTALLER', 'Plugin installer')); ?></a></li>
                                    <li><a href="components.php" style="text-decoration:none; color:var(--wp-blue);"><?php echo sp_e(wp_i18n('DASH_COMPONENTS', 'Components')); ?></a></li>
                                    <li><a href="plugins.php" style="text-decoration:none; color:var(--wp-blue);"><?php echo sp_e(sprintf(wp_i18n('DASH_INSTALLED_PLUGINS', 'Installed plugins (%d)'), $active_plugins_count)); ?></a></li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <?php if ($dash_can('sp_stats') && isset($sp_widget_layout['sp_stats'])): $spw = $sp_widget_layout['sp_stats']; ?>
            <div class="grid-stack-item" id="widget-stats" gs-id="sp_stats" data-name="<?php echo sp_e(wp_i18n('STATS_VIEWS', 'Views Statistics (Last 7 Days)')); ?>"
                 gs-x="<?php echo (int) $spw['x']; ?>" gs-y="<?php echo (int) $spw['y']; ?>"
                 gs-w="<?php echo (int) $spw['w']; ?>" gs-h="<?php echo (int) $spw['h']; ?>">
                <div class="grid-stack-item-content sp-dash-widget">
                    <div class="sp-dash-widget-title"><?php echo sp_e(wp_i18n('STATS_VIEWS', 'Views Statistics (Last 7 Days)')); ?></div>
                    <div class="sp-dash-widget-body">
                        <div class="stats-summary">
                            <div class="stat-box">
                                <span class="stat-num"><?php echo $total_views_week; ?></span>
                                <span class="stat-desc"><?php echo sp_e(wp_i18n('DASH_ALL_VIEWS', 'All views')); ?></span>
                            </div>
                            <div class="stat-box">
                                <span class="stat-num"><?php echo $total_visitors_week; ?></span>
                                <span class="stat-desc"><?php echo sp_e(wp_i18n('DASH_UNIQUE_VISITS', 'Unique visits')); ?></span>
                            </div>
                        </div>
                        <div class="stats-bar-chart">
                            <?php foreach ($chart_days as $ddata):
                                $pct = ($max_views > 0 && $ddata['views'] > 0) ? round(($ddata['views'] / $max_views) * 100) : 4;
                            ?>
                                <div class="chart-col">
                                    <div class="bar-fill" style="height: <?php echo max(5, $pct); ?>%;" title="<?php echo sp_e(sprintf(wp_i18n('DASH_VIEWS_VISITS', '%1$d views / %2$d visits'), $ddata['views'], $ddata['visitors'])); ?>"></div>
                                    <span class="bar-label"><?php echo $ddata['label']; ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <?php if ($dash_can('sp_glance') && isset($sp_widget_layout['sp_glance'])): $spw = $sp_widget_layout['sp_glance']; ?>
            <div class="grid-stack-item" id="widget-glance" gs-id="sp_glance" data-name="<?php echo sp_e(wp_i18n('DASH_WIDGET_GLANCE', 'At a glance')); ?>"
                 gs-x="<?php echo (int) $spw['x']; ?>" gs-y="<?php echo (int) $spw['y']; ?>"
                 gs-w="<?php echo (int) $spw['w']; ?>" gs-h="<?php echo (int) $spw['h']; ?>">
                <div class="grid-stack-item-content sp-dash-widget">
                    <div class="sp-dash-widget-title"><?php echo sp_e(wp_i18n('DASH_WIDGET_GLANCE', 'At a glance')); ?></div>
                    <div class="sp-dash-widget-body">
                        <ul style="display:grid; grid-template-columns:1fr 1fr; gap:12px; margin:0; padding:0; list-style:none; font-size:13px;">
                            <li><a href="pages.php" style="text-decoration:none; color:var(--wp-blue); font-weight:600;">📄 <?php echo ($pages_count - $drafts_count); ?> <?php echo sp_e(wp_i18n('DASH_PUBLISHED_PAGES', 'Published pages')); ?></a></li>
                            <li><a href="pages.php" style="text-decoration:none; color:var(--wp-text-muted);">📝 <?php echo $drafts_count; ?> <?php echo sp_e(wp_i18n('DASH_DRAFTS', 'Drafts')); ?></a></li>
                            <li><a href="upload.php" style="text-decoration:none; color:var(--wp-blue); font-weight:600;">🖼️ <?php echo $files_count; ?> <?php echo sp_e(wp_i18n('DASH_MEDIA_FILES', 'Media files')); ?></a></li>
                            <li><span style="color:var(--wp-text-muted); font-weight:600;">💾 <?php echo sp_e(sprintf(wp_i18n('DASH_UPLOADS_SIZE', '%s in Uploads'), $uploads_size_str)); ?></span></li>
                            <li><a href="components.php" style="text-decoration:none; color:var(--wp-blue);">🧩 <?php echo $components_count; ?> <?php echo sp_e(wp_i18n('DASH_COMPONENTS_COUNT', 'Components')); ?></a></li>
                            <li><a href="plugins.php" style="text-decoration:none; color:var(--wp-blue);">🔌 <?php echo $active_plugins_count; ?> <?php echo sp_e(wp_i18n('DASH_ACTIVE_PLUGINS', 'Active plugins')); ?></a></li>
                        </ul>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <?php if ($dash_can('sp_health') && isset($sp_widget_layout['sp_health'])): $spw = $sp_widget_layout['sp_health']; ?>
            <div class="grid-stack-item" id="widget-health" gs-id="sp_health" data-name="<?php echo sp_e(wp_i18n('DASH_SERVER_HEALTH', 'Environment and server health')); ?>"
                 gs-x="<?php echo (int) $spw['x']; ?>" gs-y="<?php echo (int) $spw['y']; ?>"
                 gs-w="<?php echo (int) $spw['w']; ?>" gs-h="<?php echo (int) $spw['h']; ?>">
                <div class="grid-stack-item-content sp-dash-widget">
                    <div class="sp-dash-widget-title"><?php echo sp_e(wp_i18n('DASH_SERVER_HEALTH', 'Environment and server health')); ?></div>
                    <div class="sp-dash-widget-body">
                        <table style="width:100%; border-collapse:collapse; font-size:12px; line-height:2.2;">
                            <tr style="border-bottom: 1px solid var(--wp-border-light);">
                                <td><?php echo sp_e(wp_i18n('DASH_PHP_VERSION', 'PHP version')); ?>:</td>
                                <td style="text-align:right;"><strong><?php echo $php_ver; ?></strong></td>
                            </tr>
                            <tr style="border-bottom: 1px solid var(--wp-border-light);">
                                <td><?php echo sp_e(wp_i18n('DASH_SQLITE', 'SQLite3 database')); ?>:</td>
                                <td style="text-align:right;">
                                    <?php if ($sqlite_installed): ?>
                                        <span style="color:var(--wp-success); font-weight:600;"><?php echo sp_e(wp_i18n('DASH_ACTIVE', 'Active')); ?></span>
                                    <?php else: ?>
                                        <span style="color:var(--wp-danger); font-weight:600;"><?php echo sp_e(wp_i18n('DASH_UNAVAILABLE', 'Unavailable')); ?></span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <tr style="border-bottom: 1px solid var(--wp-border-light);">
                                <td><?php echo sp_e(wp_i18n('DASH_GD_LIBRARY', 'GD graphics library')); ?>:</td>
                                <td style="text-align:right;">
                                    <?php if ($gd_installed): ?>
                                        <span style="color:var(--wp-success);"><?php echo sp_e(wp_i18n('DASH_GD_AVAILABLE', 'Available (thumbnail generation)')); ?></span>
                                    <?php else: ?>
                                        <span style="color:var(--wp-danger);"><?php echo sp_e(wp_i18n('DASH_GD_MISSING', 'GD missing')); ?></span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <tr style="border-bottom: 1px solid var(--wp-border-light);">
                                <td><?php echo sp_e(wp_i18n('DASH_MEMORY_LIMIT', 'Memory limit')); ?>:</td>
                                <td style="text-align:right;"><strong><?php echo $memory_limit; ?></strong></td>
                            </tr>
                            <tr style="border-bottom: 1px solid var(--wp-border-light);">
                                <td><?php echo sp_e(wp_i18n('DASH_MAX_UPLOAD', 'Max upload size')); ?>:</td>
                                <td style="text-align:right;"><strong><?php echo $upload_max; ?></strong></td>
                            </tr>
                            <tr>
                                <td><?php echo sp_e(wp_i18n('DASH_WRITE_PERMISSIONS', 'Write permissions (Uploads / Pages)')); ?>:</td>
                                <td style="text-align:right;">
                                    <?php if ($uploads_writable && $pages_writable): ?>
                                        <span style="color:var(--wp-success); font-weight:600;"><?php echo sp_e(wp_i18n('DASH_PERMISSIONS_OK', 'OK')); ?></span>
                                    <?php else: ?>
                                        <span style="color:var(--wp-danger); font-weight:600;"><?php echo sp_e(wp_i18n('DASH_PERMISSIONS_FIX', 'Permission fix required')); ?></span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        </table>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <?php if ($dash_can('sp_draft') && isset($sp_widget_layout['sp_draft'])): $spw = $sp_widget_layout['sp_draft']; ?>
            <div class="grid-stack-item" id="widget-draft" gs-id="sp_draft" data-name="<?php echo sp_e(wp_i18n('QUICK_DRAFT', 'Quick Draft')); ?>"
                 gs-x="<?php echo (int) $spw['x']; ?>" gs-y="<?php echo (int) $spw['y']; ?>"
                 gs-w="<?php echo (int) $spw['w']; ?>" gs-h="<?php echo (int) $spw['h']; ?>">
                <div class="grid-stack-item-content sp-dash-widget">
                    <div class="sp-dash-widget-title"><?php echo sp_e(wp_i18n('QUICK_DRAFT', 'Quick Draft')); ?></div>
                    <div class="sp-dash-widget-body">
                        <form method="post" action="load.php?id=simplepress&sub=dashboard">
                            <?php sp_nonce_field('quick_draft'); ?>
                            <p style="margin:0 0 10px 0;">
                                <input type="text" name="post_title" placeholder="<?php echo sp_e(wp_i18n('DASH_POST_TITLE_PLACEHOLDER', 'Post or page title...')); ?>" style="width:100%; box-sizing:border-box; padding:7px 10px; border: 1px solid var(--wp-input-border); border-radius:4px; font-size:13px;" required />
                            </p>
                            <p style="margin:0 0 12px 0;">
                                <textarea name="post_content" placeholder="<?php echo sp_e(wp_i18n('DASH_POST_CONTENT_PLACEHOLDER', 'What do you want to write about?')); ?>" rows="4" style="width:100%; box-sizing:border-box; padding:8px 10px; border: 1px solid var(--wp-input-border); border-radius:4px; font-size:13px;"></textarea>
                            </p>
                            <p style="margin:0;">
                                <input type="submit" name="wp_quick_draft" class="button button-primary" value="<?php echo sp_e(wp_i18n('DASH_SAVE_DRAFT', 'Save draft')); ?>" style="cursor:pointer;" />
                            </p>
                        </form>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <?php if ($dash_can('sp_activity') && isset($sp_widget_layout['sp_activity'])): $spw = $sp_widget_layout['sp_activity']; ?>
            <div class="grid-stack-item" id="widget-activity" gs-id="sp_activity" data-name="<?php echo sp_e(wp_i18n('ACTIVITY', 'Activity')); ?>"
                 gs-x="<?php echo (int) $spw['x']; ?>" gs-y="<?php echo (int) $spw['y']; ?>"
                 gs-w="<?php echo (int) $spw['w']; ?>" gs-h="<?php echo (int) $spw['h']; ?>">
                <div class="grid-stack-item-content sp-dash-widget">
                    <div class="sp-dash-widget-title"><?php echo sp_e(wp_i18n('ACTIVITY', 'Activity')); ?></div>
                    <div class="sp-dash-widget-body">
                        <p style="margin:0 0 10px 0; font-size:12px; color:var(--wp-text-muted);"><?php echo sp_e(wp_i18n('DASH_RECENTLY_MODIFIED', 'Recently modified pages:')); ?></p>
                        <ul style="margin:0; padding:0; list-style:none;">
                            <?php foreach ($recent_pages as $p): ?>
                                <li style="padding:7px 0; border-bottom: 1px solid var(--wp-border-light); display:flex; justify-content:space-between; align-items:center; font-size:12px;">
                                    <a href="edit.php?id=<?php echo urlencode($p['url']); ?>" style="text-decoration:none; font-weight:600; color:var(--wp-blue);">
                                        <?php echo htmlspecialchars($p['title']); ?>
                                        <?php if (!empty($p['private'])): ?>
                                            <span style="color:var(--wp-danger); font-weight:normal; font-size:11px;"><?php echo sp_e(wp_i18n('DASH_DRAFT_BADGE', '[Draft]')); ?></span>
                                        <?php endif; ?>
                                    </a>
                                    <span style="color:var(--wp-text-faint);"><?php echo date('d.m, H:i', strtotime($p['date'])); ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <div id="sp-grid-user-tray" style="display:none; margin-bottom:20px;">
            <p class="description" style="margin:0 0 8px;"><?php echo sp_e(wp_i18n('DASH_GRID_AVAILABLE', 'Hidden widgets — click to add back')); ?></p>
            <div id="sp-grid-user-hidden" class="sp-grid-available">
                <?php foreach ($sp_user_hidden_chips as $sp_hidden_id => $sp_hidden_name): $sp_hidden_size = sp_dashboard_item_size($sp_hidden_id); ?>
                    <button type="button" class="sp-grid-chip"
                            data-id="<?php echo sp_e($sp_hidden_id); ?>"
                            data-name="<?php echo sp_e($sp_hidden_name); ?>"
                            data-w="<?php echo (int) $sp_hidden_size[0]; ?>"
                            data-h="<?php echo (int) $sp_hidden_size[1]; ?>">+ <?php echo sp_e($sp_hidden_name); ?></button>
                <?php endforeach; ?>
            </div>
        </div>

        <script src="<?php echo $SITEURL; ?>plugins/Dashboard/assets/js/gridstack-all.js"></script>
        <script>
        (function () {
            var gridEl = document.getElementById('sp-dash-grid');
            if (!gridEl) { return; }

            var grid = null;
            if (window.GridStack) {
                grid = GridStack.init({
                    staticGrid: true,
                    cellHeight: 80,
                    margin: 10,
                    columnOpts: {
                        breakpoints: [
                            { w: 1024, c: 2 },
                            { w: 768, c: 1 }
                        ]
                    }
                }, '#sp-dash-grid');
            } else {
                gridEl.classList.add('sp-dash-grid-fallback');
            }

            var editBtn = document.getElementById('sp-grid-edit');
            var saveBtn = document.getElementById('sp-grid-save');
            var cancelBtn = document.getElementById('sp-grid-cancel');
            var resetBtn = document.getElementById('sp-grid-reset');
            var tray = document.getElementById('sp-grid-user-tray');
            var trayList = document.getElementById('sp-grid-user-hidden');
            var nonceEl = document.getElementById('sp-grid-user-nonce');
            if (!grid || !editBtn || !saveBtn || !nonceEl) {
                if (editBtn) { editBtn.style.display = 'none'; }
                return;
            }

            var hiddenIds = <?php echo json_encode(array_values(array_keys($sp_user_hidden_chips)), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
            var hideLabel = <?php echo json_encode(wp_i18n('DASH_GRID_REMOVE', 'Hide widget'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
            var errorLabel = <?php echo json_encode(wp_i18n('DASH_GRID_ERROR', 'The grid could not be saved. Check the name and try again.'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
            var resetLabel = <?php echo json_encode(wp_i18n('DASH_GRID_RESET_CONFIRM', 'Reset your grid to the administrator layout?'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

            function addHideButton(el) {
                if (!el || el.querySelector('.sp-grid-hide')) { return; }
                var btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'sp-grid-hide';
                btn.textContent = '×';
                btn.title = hideLabel;
                btn.addEventListener('click', function (event) {
                    event.preventDefault();
                    event.stopPropagation();
                    var node = el.gridstackNode || {};
                    var id = node.id || el.getAttribute('gs-id');
                    var name = el.dataset.name || id;
                    grid.removeWidget(el);
                    if (hiddenIds.indexOf(id) === -1) { hiddenIds.push(id); }
                    addChip(id, name, node.w || 6, node.h || 3);
                });
                el.appendChild(btn);
            }

            function addChip(id, name, w, h) {
                if (!trayList) { return; }
                var chip = document.createElement('button');
                chip.type = 'button';
                chip.className = 'sp-grid-chip';
                chip.textContent = '+ ' + name;
                chip.dataset.id = id;
                chip.dataset.name = name;
                chip.dataset.w = w;
                chip.dataset.h = h;
                bindChip(chip);
                trayList.appendChild(chip);
            }

            function bindChip(chip) {
                chip.addEventListener('click', function () {
                    var id = chip.dataset.id;
                    var name = chip.dataset.name || id;
                    var w = parseInt(chip.dataset.w, 10) || 6;
                    var h = parseInt(chip.dataset.h, 10) || 3;
                    var el = grid.addWidget({ id: id, w: w, h: h });
                    if (el) {
                        el.dataset.name = name;
                        el.setAttribute('gs-id', id);
                        var content = el.querySelector('.grid-stack-item-content');
                        if (content) { content.textContent = name; }
                        addHideButton(el);
                    }
                    var idx = hiddenIds.indexOf(id);
                    if (idx !== -1) { hiddenIds.splice(idx, 1); }
                    chip.remove();
                });
            }

            if (trayList) {
                trayList.querySelectorAll('.sp-grid-chip').forEach(bindChip);
                var initialHidden = trayList.querySelectorAll('.sp-grid-chip');
                if (initialHidden.length) { tray.style.display = 'none'; }
            }

            editBtn.addEventListener('click', function () {
                grid.setStatic(false);
                grid.enableMove(true);
                grid.enableResize(true);
                gridEl.classList.add('sp-grid-edit-mode');
                editBtn.style.display = 'none';
                saveBtn.style.display = '';
                cancelBtn.style.display = '';
                resetBtn.style.display = '';
                if (tray) { tray.style.display = 'block'; }
                gridEl.querySelectorAll('.grid-stack-item').forEach(addHideButton);
            });

            cancelBtn.addEventListener('click', function () { window.location.reload(); });

            function send(action) {
                var layout = [];
                if (action !== 'reset') {
                    layout = grid.engine.nodes.map(function (node) {
                        return { id: node.id, x: node.x, y: node.y, w: node.w, h: node.h };
                    });
                }
                var body = 'sp_save_user_grid=1&user_grid_action=' + encodeURIComponent(action)
                    + '&sp_nonce=' + encodeURIComponent(nonceEl.value)
                    + '&layout=' + encodeURIComponent(JSON.stringify(layout));
                hiddenIds.forEach(function (id) {
                    body += '&hidden[]=' + encodeURIComponent(id);
                });
                saveBtn.disabled = true;
                var xhr = new XMLHttpRequest();
                xhr.open('POST', 'load.php?id=simplepress&sub=dashboard');
                xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
                xhr.onload = function () {
                    try {
                        var res = JSON.parse(xhr.responseText);
                        if (res.status === 'ok') { window.location.reload(); return; }
                    } catch (e) {}
                    saveBtn.disabled = false;
                    window.alert(errorLabel);
                };
                xhr.onerror = function () { saveBtn.disabled = false; };
                xhr.send(body);
            }

            saveBtn.addEventListener('click', function () { send('save'); });
            resetBtn.addEventListener('click', function () {
                if (window.confirm(resetLabel)) { send('reset'); }
            });
        })();
        </script>
        <?php endif; ?>
    </div>
    <script>
    (function() {
        var gearBtn = document.getElementById("cl-gear-toggle");
        var navDash = document.querySelector(".nav-dash");
        var screenMeta = document.getElementById("wp-screen-meta-panel");
        var screenArrow = document.getElementById("wp-screen-arrow");

        if (gearBtn && navDash) {
            gearBtn.addEventListener("click", function() {
                var isHidden = (navDash.style.display === "none" || navDash.style.display === "");
                navDash.style.display = isHidden ? "flex" : "none";
                gearBtn.classList.toggle("active", isHidden);

                if (!isHidden && screenMeta && screenMeta.style.display === "block") {
                    screenMeta.style.display = "none";
                    if (screenArrow) screenArrow.textContent = "▼";
                }
            });
        }

        var screenToggle = document.getElementById("wp-screen-options-toggle");

        if (screenToggle && screenMeta) {
            screenToggle.addEventListener("click", function() {
                var isOpen = (screenMeta.style.display === "block");
                screenMeta.style.display = isOpen ? "none" : "block";
                screenArrow.textContent = isOpen ? "▼" : "▲";
            });
        }

        document.querySelectorAll(".screen-meta-toggle-box").forEach(function(checkbox) {
            var targetId = checkbox.dataset.target;
            var targetBox = document.getElementById(targetId);

            if (localStorage.getItem("wp_box_hidden_" + targetId) === "true") {
                checkbox.checked = false;
                if (targetBox) targetBox.style.display = "none";
            } else {
                checkbox.checked = true;
                if (targetBox) targetBox.style.display = "block";
            }

            checkbox.addEventListener("change", function() {
                if (targetBox) {
                    targetBox.style.display = this.checked ? "block" : "none";
                    localStorage.setItem("wp_box_hidden_" + targetId, this.checked ? "false" : "true");
                }
            });
        });
    })();
    </script>
    <?php
}