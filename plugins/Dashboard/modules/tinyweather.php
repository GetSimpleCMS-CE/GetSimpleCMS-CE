<?php
/**
 * Module Name: Tiny Weather
 * Module ID: tinyweather
 * Description: Display the current weather for a chosen location or IP.
 * Version: 1.1
 * Default W: 4
 * Default H: 2
 */
if (!defined('IN_GS')) { die('You cannot load this page directly.'); }

// Add $i18n_m for i18n lang files in Modules
$i18n_m = dash_module_i18n('tinyweather');

// Unique ID to avoid conflicts between modules (optional)
$tw_uid = 'tw_' . substr(md5(__FILE__), 0, 6);

// -------------------------------------------------------
// Storage helpers
// -------------------------------------------------------
if (!function_exists('tw_h')) {
	function tw_h($s) {
		return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	}
}

if (!function_exists('tw_data_file')) {
	function tw_data_file() {
		return GSDATAOTHERPATH . 'dashboard/tinyweather.json';
	}
}

// Returns a float within [$min, $max], or null if the value is not a valid coordinate.
// Accepts a decimal comma ("28,4167") as well as a decimal point.
if (!function_exists('tw_parse_coord')) {
	function tw_parse_coord($v, $min, $max) {
		if (!is_scalar($v)) return null;
		$v = str_replace(',', '.', trim((string)$v));
		if ($v === '' || !is_numeric($v)) return null;
		$f = (float)$v;
		if ($f < $min || $f > $max) return null;
		return round($f, 4);
	}
}

if (!function_exists('tw_clean_name')) {
	function tw_clean_name($v) {
		if (!is_scalar($v)) return '';
		$n = preg_replace('/\s+/u', ' ', trim(strip_tags((string)$v)));
		if ($n === null) return '';
		return function_exists('mb_substr') ? mb_substr($n, 0, 80, 'UTF-8') : substr($n, 0, 80);
	}
}

if (!function_exists('tw_post')) {
	function tw_post($key) {
		return (isset($_POST[$key]) && is_scalar($_POST[$key])) ? (string)$_POST[$key] : '';
	}
}

if (!function_exists('tw_get_config')) {
	function tw_get_config() {
		$cfg = ['mode' => 'ip', 'name' => '', 'lat' => null, 'lon' => null, 'unit' => 'C'];
		$file = tw_data_file();
		if (file_exists($file)) {
			$data = json_decode((string)file_get_contents($file), true);
			if (is_array($data)) {
				$cfg['name'] = tw_clean_name($data['name'] ?? '');
				$cfg['lat']  = tw_parse_coord($data['lat'] ?? '', -90, 90);
				$cfg['lon']  = tw_parse_coord($data['lon'] ?? '', -180, 180);
				$cfg['unit'] = (($data['unit'] ?? '') === 'F') ? 'F' : 'C';
				// Manual mode only counts if there are usable coordinates to go with it
				$cfg['mode'] = (($data['mode'] ?? '') === 'manual' && $cfg['lat'] !== null && $cfg['lon'] !== null) ? 'manual' : 'ip';
			}
		}
		return $cfg;
	}
}

if (!function_exists('tw_save_config')) {
	function tw_save_config($cfg) {
		$dir = GSDATAOTHERPATH . 'dashboard/';
		if (!is_dir($dir) && !@mkdir($dir, 0755, true)) return false;
		$json = json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		if ($json === false) return false;
		return @file_put_contents(tw_data_file(), $json, LOCK_EX) !== false;
	}
}

// Translated + HTML-escaped string, for use in markup
$tw_t = function ($key) use ($i18n_m) {
	return tw_h($i18n_m($key));
};

// Unit option label, e.g. "Celsius (&deg;C)".
$tw_unit_label = function ($key, $fallback, $symbol) use ($i18n_m) {
	$name = trim(tw_h($i18n_m($key)));
	if ($name === '') $name = $fallback;
	return $name . ' (&deg;' . $symbol . ')';
};

// -------------------------------------------------------
// CSRF token
// -------------------------------------------------------
global $SALT, $USR;
$tw_csrf = hash('sha256', $SALT . '|' . $USR . '|tinyweather');

// -------------------------------------------------------
// Handle Save (plain POST + re-render, like CustomLinks)
// -------------------------------------------------------
$tw_cfg        = tw_get_config();
$tw_just_saved = false;
$tw_error      = '';
$tw_posted     = null; // values to re-show in the form if saving failed

if (!empty($_POST['tinyweather_save']) && isset($_POST['tw_csrf']) && hash_equals($tw_csrf, (string)$_POST['tw_csrf'])) {
	$p_mode = (tw_post('tw_mode') === 'manual') ? 'manual' : 'ip';
	$p_unit = (tw_post('tw_unit') === 'F') ? 'F' : 'C';
	$p_name = tw_clean_name(tw_post('tw_name'));
	$p_lat  = tw_parse_coord(tw_post('tw_lat'), -90, 90);
	$p_lon  = tw_parse_coord(tw_post('tw_lon'), -180, 180);

	$tw_posted = [
		'mode' => $p_mode,
		'name' => $p_name,
		'lat'  => trim(strip_tags(tw_post('tw_lat'))),
		'lon'  => trim(strip_tags(tw_post('tw_lon'))),
		'unit' => $p_unit,
	];

	if ($p_mode === 'manual' && ($p_lat === null || $p_lon === null)) {
		$tw_error = $i18n_m('tw_lang_Err_coords');
	} else {
		// Valid coordinates are kept even in IP mode, so switching back to manual later is painless
		$new_cfg = ['mode' => $p_mode, 'name' => $p_name, 'lat' => $p_lat, 'lon' => $p_lon, 'unit' => $p_unit];
		if (tw_save_config($new_cfg)) {
			$tw_cfg        = tw_get_config();
			$tw_just_saved = true;
			$tw_posted     = null;
		} else {
			$tw_error = $i18n_m('tw_lang_Err_save');
		}
	}
}

// Values shown in the settings form
$tw_form = $tw_posted ?: [
	'mode' => $tw_cfg['mode'],
	'name' => $tw_cfg['name'],
	'lat'  => ($tw_cfg['lat'] === null) ? '' : $tw_cfg['lat'],
	'lon'  => ($tw_cfg['lon'] === null) ? '' : $tw_cfg['lon'],
	'unit' => $tw_cfg['unit'],
];

// Data handed to the script (saved config only, not unsaved form input)
$tw_js_flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE;
$tw_js_cfg   = json_encode($tw_cfg, $tw_js_flags);
$tw_js_text  = json_encode([
	'unknown'     => $i18n_m('tw_lang_Unknown'),
	'errLoad'     => $i18n_m('tw_lang_Err_load'),
	'errLoc'      => $i18n_m('tw_lang_Err_loc'),
	'searching'   => $i18n_m('tw_lang_Searching'),
	'noResults'   => $i18n_m('tw_lang_No_results'),
	'searchError' => $i18n_m('tw_lang_Search_error'),
	'geoLang'     => $i18n_m('tw_lang_Geo_lang'),
], $tw_js_flags);
?>

<style>
.weather-widget {
	display: flex;
	align-items: center;
	gap: 14px;
	font-family: sans-serif;
	padding: 10px 10px 0 10px;
}

.weather-icon-wrap  {
	width:40%;
	text-align:center;
	display: flex;
	justify-content: center;
	align-items: center;
}

.weather-icon  {
	width:60px;
	height:60px;
	background: #2A7B9B;
	background: radial-gradient(circle,rgba(42, 123, 155, 0.5) 0%, rgba(87, 199, 133, 0.25) 35%, rgba(255, 255, 255, 0.25) 75%);
	border-radius:50%;
}

.weather-icon svg {
	width: 52px;
	height: 52px;
	flex-shrink: 0;
}

.weather-info {
	display: flex;
	flex-direction: column;
	gap: 2px;
}

.weather-temp {
	font-size: 22px;
	font-weight: 600;
	line-height: 1;
}

.weather-loc {
	font-size: 14px;
	opacity: .8;
}

.weather-text {
	font-size: 13px;
	opacity: .7;
}
</style>

<style>
.tw-widget-<?php echo $tw_uid; ?> { position: relative; }
.tw-widget-<?php echo $tw_uid; ?> .tw-gear {
	position: absolute; top: 0; right: 0; z-index: 5;
	width: 26px; height: 26px;
	display: flex; align-items: center; justify-content: center;
	border-radius: 4px; cursor: pointer; color: #9aa5b1;
	background: transparent; border: none; padding: 0;
}
.tw-widget-<?php echo $tw_uid; ?> .tw-gear:hover { color: #4a90d9; background: #f0f4f9; }
.tw-widget-<?php echo $tw_uid; ?> .tw-gear svg { width: 16px; height: 16px; }
.tw-widget-<?php echo $tw_uid; ?> .tw-saved-msg { color: #28a745; font-size: 12px; font-weight: 600; padding: 6px 10px 0; transition: opacity .6s ease; }

.tw-widget-<?php echo $tw_uid; ?> .tw-modal-backdrop {
	display: none; position: fixed; inset: 0; background: rgba(20,22,26,.5); z-index: 100000;
}
.tw-widget-<?php echo $tw_uid; ?>.tw-modal-open .tw-modal-backdrop { display: block; }

.tw-widget-<?php echo $tw_uid; ?> .tw-edit { display: none; }
.tw-widget-<?php echo $tw_uid; ?>.tw-modal-open .tw-edit {
	display: block; position: fixed; top: 50%; left: 50%; transform: translate(-50%, -50%);
	z-index: 100001; background: #fff; border-radius: 8px; box-shadow: 0 12px 40px rgba(0,0,0,.3);
	width: min(520px, 92vw); max-height: 86vh; overflow-y: auto; padding: 18px 20px 16px; box-sizing: border-box;
}
.tw-widget-<?php echo $tw_uid; ?> .tw-modal-header {
	display: flex; align-items: center; justify-content: space-between;
	margin-bottom: 14px; padding-bottom: 10px; border-bottom: 1px solid #e3e6ea;
}
.tw-widget-<?php echo $tw_uid; ?> .tw-modal-title { font-size: 14px; font-weight: 700; color: #2b2f38; }
.tw-widget-<?php echo $tw_uid; ?> .tw-modal-close {
	width: 26px; height: 26px; display: flex; align-items: center; justify-content: center;
	border: none; background: transparent; cursor: pointer; color: #9aa5b1; font-size: 18px; border-radius: 4px;
}
.tw-widget-<?php echo $tw_uid; ?> .tw-modal-close:hover { color: #d9534f; background: #f7f8fa; }

.tw-widget-<?php echo $tw_uid; ?> .tw-field { display: flex; flex-direction: column; gap: 3px; margin-bottom: 12px; }
.tw-widget-<?php echo $tw_uid; ?> .tw-field label { font-size: 10px; text-transform: uppercase; letter-spacing: .03em; color: #8a94a0; font-weight: 600; }
.tw-widget-<?php echo $tw_uid; ?> .tw-field input[type=text],
.tw-widget-<?php echo $tw_uid; ?> .tw-field select {
	border: 1px solid #d0d5dd; border-radius: 6px !important; padding: 8px 10px; font-size: 12px;
	background: #fff; font-family: inherit; width: 100%; box-sizing: border-box; margin: 0;
}
.tw-widget-<?php echo $tw_uid; ?> .tw-field-row { display: flex; gap: 10px; }
.tw-widget-<?php echo $tw_uid; ?> .tw-field-row .tw-field { flex: 1; }
.tw-widget-<?php echo $tw_uid; ?> .tw-search-row { display: flex; gap: 6px; }
.tw-widget-<?php echo $tw_uid; ?> .tw-search-row input { flex: 1; }
.tw-widget-<?php echo $tw_uid; ?> .tw-results { font-size: 12px; color: #666; }
.tw-widget-<?php echo $tw_uid; ?> .tw-results:not(:empty) { margin-top: 6px; }
.tw-widget-<?php echo $tw_uid; ?> .tw-result {
	display: flex; justify-content: space-between; gap: 10px; width: 100%; text-align: left;
	background: #fff; border: 1px solid #e3e6ea; border-radius: 4px; padding: 6px 8px; margin-bottom: 4px;
	cursor: pointer; font-size: 12px; color: #2b2f38;
}
.tw-widget-<?php echo $tw_uid; ?> .tw-result:hover { background: #f0f4f9; }
.tw-widget-<?php echo $tw_uid; ?> .tw-result small { color: #8a94a0; white-space: nowrap; }
.tw-widget-<?php echo $tw_uid; ?> .tw-error { background: #fbe6e5; color: #b23430; border-radius: 4px; padding: 8px 10px; font-size: 12px; margin-bottom: 12px; }
.tw-widget-<?php echo $tw_uid; ?> .tw-hidden { display: none !important; }

.tw-widget-<?php echo $tw_uid; ?> .tw-actions { margin-top: 4px; display: flex; align-items: center; gap: 10px; }
.tw-widget-<?php echo $tw_uid; ?> .tw-btn,
.tw-widget-<?php echo $tw_uid; ?> .tw-save-btn {
	padding: 6px 14px; border-radius: 4px; border: 1px solid #d0d5dd; background: #fff;
	font-size: 12px; font-weight: 600; cursor: pointer; color: #333;
}
.tw-widget-<?php echo $tw_uid; ?> .tw-save-btn { background: #4a90d9; border-color: #4a90d9; color: #fff; }
.tw-widget-<?php echo $tw_uid; ?> .tw-save-btn:hover { background: #357abd; }
.tw-widget-<?php echo $tw_uid; ?> .tw-btn:hover { background: #f0f4f9; }
</style>

<div class="tw-widget-<?php echo $tw_uid; ?>" id="<?php echo $tw_uid; ?>">

	<h3><svg xmlns="http://www.w3.org/2000/svg" style="vertical-align:middle;" width="24" height="24" viewBox="0 0 24 24"><rect width="24" height="24" fill="none"/><path fill="currentColor" d="m12 2l2.39 3.42C13.65 5.15 12.84 5 12 5s-1.65.15-2.39.42zM3.34 7l4.16-.35A7.2 7.2 0 0 0 5.94 8.5c-.44.74-.69 1.5-.83 2.29zm17.31 0l-1.77 3.79a7.02 7.02 0 0 0-2.38-4.15M14 15a1 1 0 0 0-1-1H3a1 1 0 0 0-1 1a1 1 0 0 0 1 1h10a1 1 0 0 0 1-1m8 0a1 1 0 0 0-1-1h-4a1 1 0 0 0-1 1a1 1 0 0 0 1 1h4a1 1 0 0 0 1-1m-12 4a1 1 0 0 0 1 1h9a1 1 0 0 0 1-1a1 1 0 0 0-1-1h-9a1 1 0 0 0-1 1m-7 0a1 1 0 0 0 1 1h3a1 1 0 0 0 1-1a1 1 0 0 0-1-1H4a1 1 0 0 0-1 1m9-10a3 3 0 0 1 3 3h2a5 5 0 0 0-5-5a5 5 0 0 0-5 5h2a3 3 0 0 1 3-3"/></svg> <?php echo $i18n_m('tw_title'); ?></h3>

	<div class="weather-widget">
		<div class="weather-icon-wrap">
			<div class="weather-icon" id="<?php echo $tw_uid ?>-icon"></div>
		</div>
		<div class="weather-info">
			<div class="weather-temp" id="<?php echo $tw_uid ?>-temp"></div>
			<div class="weather-loc"  id="<?php echo $tw_uid ?>-loc"></div>
			<div class="weather-text" id="<?php echo $tw_uid ?>-text"></div>
		</div>
	</div>

	<?php if ($tw_just_saved): ?>
		<div class="tw-saved-msg" id="<?php echo $tw_uid; ?>-saved">&#10003; <?php echo $tw_t('tw_lang_Saved'); ?></div>
	<?php endif; ?>

	<!-- Gear comes last in the DOM and has a z-index, so the title/widget can never cover it -->
	<button type="button" class="tw-gear" id="<?php echo $tw_uid; ?>-gear" title="<?php echo $tw_t('tw_lang_Edit'); ?>">
		<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1Z"/></svg>
	</button>
</div>

<!-- SETTINGS MODAL (moved to <body> by the script below) -->
<div class="tw-widget-<?php echo $tw_uid; ?> tw-modal-root<?php echo ($tw_error !== '') ? ' tw-modal-open' : ''; ?>" id="<?php echo $tw_uid; ?>-modal-root">

	<div class="tw-modal-backdrop" id="<?php echo $tw_uid; ?>-backdrop"></div>

	<div class="tw-edit">
		<div class="tw-modal-header">
			<div class="tw-modal-title"><?php echo $tw_t('tw_lang_Modal_Title'); ?></div>
			<button type="button" class="tw-modal-close" id="<?php echo $tw_uid; ?>-close" title="<?php echo $tw_t('tw_lang_Close'); ?>">&times;</button>
		</div>

		<?php if ($tw_error !== ''): ?>
			<div class="tw-error"><?php echo tw_h($tw_error); ?></div>
		<?php endif; ?>

		<form method="post" id="<?php echo $tw_uid; ?>-form">
			<input type="hidden" name="tinyweather_save" value="1">
			<input type="hidden" name="tw_csrf" value="<?php echo tw_h($tw_csrf); ?>">

			<div class="tw-field">
				<label for="<?php echo $tw_uid; ?>-mode"><?php echo $tw_t('tw_lang_Mode'); ?></label>
				<select name="tw_mode" id="<?php echo $tw_uid; ?>-mode">
					<option value="manual"<?php echo ($tw_form['mode'] === 'manual') ? ' selected' : ''; ?>><?php echo $tw_t('tw_lang_Mode_manual'); ?></option>
					<option value="ip"<?php echo ($tw_form['mode'] === 'ip') ? ' selected' : ''; ?>><?php echo $tw_t('tw_lang_Mode_ip'); ?></option>
				</select>
			</div>

			<div id="<?php echo $tw_uid; ?>-manual">
				<div class="tw-field">
					<label for="<?php echo $tw_uid; ?>-search"><?php echo $tw_t('tw_lang_Search'); ?></label>
					<div class="tw-search-row">
						<input type="text" id="<?php echo $tw_uid; ?>-search" autocomplete="off" placeholder="<?php echo $tw_t('tw_lang_Search_placeholder'); ?>">
						<button type="button" class="tw-btn" id="<?php echo $tw_uid; ?>-search-btn"><?php echo $tw_t('tw_lang_Search_btn'); ?></button>
					</div>
					<div class="tw-results" id="<?php echo $tw_uid; ?>-results"></div>
				</div>

				<div class="tw-field">
					<label for="<?php echo $tw_uid; ?>-name"><?php echo $tw_t('tw_lang_Name'); ?></label>
					<input type="text" name="tw_name" id="<?php echo $tw_uid; ?>-name" maxlength="80" value="<?php echo tw_h($tw_form['name']); ?>">
				</div>

				<div class="tw-field-row">
					<div class="tw-field">
						<label for="<?php echo $tw_uid; ?>-lat"><?php echo $tw_t('tw_lang_Latitude'); ?></label>
						<input type="text" name="tw_lat" id="<?php echo $tw_uid; ?>-lat" inputmode="decimal" value="<?php echo tw_h($tw_form['lat']); ?>">
					</div>
					<div class="tw-field">
						<label for="<?php echo $tw_uid; ?>-lon"><?php echo $tw_t('tw_lang_Longitude'); ?></label>
						<input type="text" name="tw_lon" id="<?php echo $tw_uid; ?>-lon" inputmode="decimal" value="<?php echo tw_h($tw_form['lon']); ?>">
					</div>
				</div>
			</div>

			<div class="tw-field">
				<label for="<?php echo $tw_uid; ?>-unit"><?php echo $tw_t('tw_lang_Unit'); ?></label>
				<select name="tw_unit" id="<?php echo $tw_uid; ?>-unit">
					<option value="C"<?php echo ($tw_form['unit'] === 'C') ? ' selected' : ''; ?>><?php echo $tw_unit_label('tw_lang_Unit_C', 'Celsius', 'C'); ?></option>
					<option value="F"<?php echo ($tw_form['unit'] === 'F') ? ' selected' : ''; ?>><?php echo $tw_unit_label('tw_lang_Unit_F', 'Fahrenheit', 'F'); ?></option>
				</select>
			</div>

			<div class="tw-actions">
				<button type="submit" class="tw-save-btn"><?php echo $tw_t('tw_lang_Save'); ?></button>
				<button type="button" class="tw-btn" id="<?php echo $tw_uid; ?>-done"><?php echo $tw_t('tw_lang_Close'); ?></button>
			</div>
		</form>
	</div>
</div>

<script>
(function() {
	var uid = '<?php echo $tw_uid; ?>';
	var cfg = <?php echo $tw_js_cfg; ?>;
	var T   = <?php echo $tw_js_text; ?>;

	function byId(s) { return document.getElementById(uid + '-' + s); }

	async function getJson(url) {
		var res = await fetch(url);
		if (!res.ok) throw new Error('HTTP ' + res.status);
		return res.json();
	}

	// Manual location if one is configured, otherwise fall back to IP lookup
	async function resolveLocation() {
		if (cfg.mode === 'manual' && typeof cfg.lat === 'number' && typeof cfg.lon === 'number') {
			return {
				lat: cfg.lat,
				lon: cfg.lon,
				label: cfg.name || (cfg.lat.toFixed(2) + ', ' + cfg.lon.toFixed(2))
			};
		}
		var d = await getJson('https://ipapi.co/json/');
		if (!d || d.error || typeof d.latitude !== 'number' || typeof d.longitude !== 'number') {
			throw new Error('IP lookup failed');
		}
		return {
			lat: d.latitude,
			lon: d.longitude,
			label: [d.city, d.country].filter(Boolean).join(', ')
		};
	}

	async function loadWeather() {
		var loc;
		try {
			loc = await resolveLocation();
		} catch (e) {
			byId('loc').textContent = T.errLoc;
			return;
		}
		byId('loc').textContent = loc.label;

		try {
			var fahrenheit = (cfg.unit === 'F');
			var data = await getJson(
				'https://api.open-meteo.com/v1/forecast?latitude=' + encodeURIComponent(loc.lat) +
				'&longitude=' + encodeURIComponent(loc.lon) +
				'&current_weather=true' + (fahrenheit ? '&temperature_unit=fahrenheit' : '')
			);
			var w = data && data.current_weather;
			if (!w) throw new Error('No weather data');

			byId('temp').textContent = Math.round(w.temperature) + (fahrenheit ? '\u00B0F' : '\u00B0C');
			byId('text').textContent = weatherText(w.weathercode);
			byId('icon').innerHTML   = weatherIcon(w.weathercode, w.is_day);
		} catch (e) {
			byId('text').textContent = T.errLoad;
		}
	}

	// ---------------------------------------------------
	// Settings modal
	// ---------------------------------------------------
	function initSettings() {
		var modalRoot = document.getElementById(uid + '-modal-root');
		if (!modalRoot) return;
		document.body.appendChild(modalRoot);

		var gear      = byId('gear');
		var closeBtn  = byId('close');
		var doneBtn   = byId('done');
		var backdrop  = byId('backdrop');
		var modeSel   = byId('mode');
		var manual    = byId('manual');
		var searchIn  = byId('search');
		var searchBtn = byId('search-btn');
		var results   = byId('results');
		var nameIn    = byId('name');
		var latIn     = byId('lat');
		var lonIn     = byId('lon');

		function openModal()  { modalRoot.classList.add('tw-modal-open'); }
		function closeModal() { modalRoot.classList.remove('tw-modal-open'); }

		if (gear)     gear.addEventListener('click', openModal);
		if (closeBtn) closeBtn.addEventListener('click', closeModal);
		if (doneBtn)  doneBtn.addEventListener('click', closeModal);
		if (backdrop) backdrop.addEventListener('click', closeModal);
		document.addEventListener('keydown', function(e) {
			if (e.key === 'Escape' && modalRoot.classList.contains('tw-modal-open')) closeModal();
		});

		function syncMode() {
			manual.classList.toggle('tw-hidden', modeSel.value !== 'manual');
		}
		modeSel.addEventListener('change', syncMode);
		syncMode();

		// Place search via Open-Meteo's geocoding API (no key needed)
		function round4(n) { return Math.round(n * 10000) / 10000; }

		async function doSearch() {
			var term = searchIn.value.trim();
			if (term.length < 2) return;
			results.textContent = T.searching;
			try {
				var d = await getJson(
					'https://geocoding-api.open-meteo.com/v1/search?name=' + encodeURIComponent(term) +
					'&count=6&format=json&language=' + encodeURIComponent(T.geoLang)
				);
				results.textContent = '';
				if (!d || !d.results || !d.results.length) {
					results.textContent = T.noResults;
					return;
				}
				d.results.forEach(function(r) {
					var parts = [r.name];
					if (r.admin1 && r.admin1 !== r.name) parts.push(r.admin1);
					if (r.country) parts.push(r.country);

					var btn = document.createElement('button');
					btn.type = 'button';
					btn.className = 'tw-result';

					var label = document.createElement('span');
					label.textContent = parts.join(', ');
					var coords = document.createElement('small');
					coords.textContent = round4(r.latitude) + ', ' + round4(r.longitude);
					btn.appendChild(label);
					btn.appendChild(coords);

					btn.addEventListener('click', function() {
						nameIn.value = r.name + (r.country_code ? ', ' + r.country_code : '');
						latIn.value  = round4(r.latitude);
						lonIn.value  = round4(r.longitude);
						modeSel.value = 'manual';
						syncMode();
						results.textContent = '';
					});
					results.appendChild(btn);
				});
			} catch (e) {
				results.textContent = T.searchError;
			}
		}

		searchBtn.addEventListener('click', doSearch);
		searchIn.addEventListener('keydown', function(e) {
			if (e.key === 'Enter') { e.preventDefault(); doSearch(); }  // don't submit the form
		});
	}

	// "Saved!" message: stays for a few seconds, fades out, then leaves the layout
	function fadeSavedMessage() {
		var msg = byId('saved');
		if (!msg) return;
		setTimeout(function() {
			msg.style.opacity = '0';
			setTimeout(function() { msg.style.display = 'none'; }, 700);
		}, 3000);
	}

	loadWeather();
	initSettings();
	fadeSavedMessage();

	function weatherText(code) {
		const weatherCodes = {
			0: "<?php echo $i18n_m('tw_lang_0_Clear'); ?>",
			1: "<?php echo $i18n_m('tw_lang_1_Mainly'); ?>",
			2: "<?php echo $i18n_m('tw_lang_2_Partly'); ?>",
			3: "<?php echo $i18n_m('tw_lang_3_Overcast'); ?>",
			45: "<?php echo $i18n_m('tw_lang_45_Fog'); ?>",
			48: "<?php echo $i18n_m('tw_lang_48_Rime'); ?>",
			51: "<?php echo $i18n_m('tw_lang_51_Light'); ?>",
			53: "<?php echo $i18n_m('tw_lang_53_Moderate'); ?>",
			55: "<?php echo $i18n_m('tw_lang_55_Dense'); ?>",
			56: "<?php echo $i18n_m('tw_lang_56_Freezing'); ?>",
			57: "<?php echo $i18n_m('tw_lang_57_Dense'); ?>",
			61: "<?php echo $i18n_m('tw_lang_61_Slight'); ?>",
			63: "<?php echo $i18n_m('tw_lang_63_Moderate'); ?>",
			65: "<?php echo $i18n_m('tw_lang_65_Heavy'); ?>",
			66: "<?php echo $i18n_m('tw_lang_66_Freezing'); ?>",
			67: "<?php echo $i18n_m('tw_lang_67_Heavy'); ?>",
			71: "<?php echo $i18n_m('tw_lang_71_Slight'); ?>",
			73: "<?php echo $i18n_m('tw_lang_73_Moderate'); ?>",
			75: "<?php echo $i18n_m('tw_lang_75_Heavy'); ?>",
			77: "<?php echo $i18n_m('tw_lang_77_Snow'); ?>",
			80: "<?php echo $i18n_m('tw_lang_80_Slight'); ?>",
			81: "<?php echo $i18n_m('tw_lang_81_Moderate'); ?>",
			82: "<?php echo $i18n_m('tw_lang_82_Violent'); ?>",
			85: "<?php echo $i18n_m('tw_lang_85_Slight'); ?>",
			86: "<?php echo $i18n_m('tw_lang_86_Heavy'); ?>",
			95: "<?php echo $i18n_m('tw_lang_95_Thunderstorm'); ?>",
			96: "<?php echo $i18n_m('tw_lang_96_Thunderstorm'); ?>",
			99: "<?php echo $i18n_m('tw_lang_99_Thunderstorm'); ?>"
		};
		return weatherCodes[code] || T.unknown;
	}

	function weatherIcon(code, isDay = 1){
		// Clear sky
		if(code === 0){
			if (!isDay) return `<svg xmlns="http://www.w3.org/2000/svg" width="512" height="512" viewBox="0 0 512 512"><rect width="512" height="512" fill="none"/><defs><linearGradient id="SVGpS2jccQh" x1="54.3" x2="187.2" y1="29" y2="259.1" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#86c3db"/><stop offset=".5" stop-color="#86c3db"/><stop offset="1" stop-color="#5eafcf"/></linearGradient><symbol id="SVG7sC0PeQg" viewBox="0 0 270 270"><path fill="url(#SVGpS2jccQh)" stroke="#72b9d5" stroke-linecap="round" stroke-linejoin="round" stroke-width="6" d="M252.3 168.6A133.4 133.4 0 0 1 118 36.2A130.5 130.5 0 0 1 122.5 3A133 133 0 0 0 3 134.6C3 207.7 63 267 137.2 267c62.5 0 114.8-42.2 129.8-99.2a135.6 135.6 0 0 1-14.8.8Z"><animateTransform additive="sum" attributeName="transform" dur="6s" repeatCount="indefinite" type="rotate" values="-15 135 135; 9 135 135; -15 135 135"/></path></symbol></defs><use width="270" height="270" href="#SVG7sC0PeQg" transform="translate(121 121)"/></svg>`;
			return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512"><rect fill="none"/><defs><linearGradient id="SVGeq4GoeLw" x1="150" x2="234" y1="119.2" y2="264.8" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#fbbf24"/><stop offset=".5" stop-color="#fbbf24"/><stop offset="1" stop-color="#f59e0b"/></linearGradient><symbol id="SVG0a04Kbxn" viewBox="0 0 384 384"><circle cx="192" cy="192" r="84" fill="url(#SVGeq4GoeLw)" stroke="#f8af18" stroke-miterlimit="10" stroke-width="6"/><path fill="none" stroke="#fbbf24" stroke-linecap="round" stroke-miterlimit="10" stroke-width="24" d="M192 61.7V12m0 360v-49.7m92.2-222.5l35-35M64.8 319.2l35.1-35.1m0-184.4l-35-35m254.5 254.5l-35.1-35.1M61.7 192H12m360 0h-49.7"><animateTransform additive="sum" attributeName="transform" dur="6s" repeatCount="indefinite" type="rotate" values="0 192 192; 45 192 192"/></path></symbol></defs><use width="384" height="384" href="#SVG0a04Kbxn" transform="translate(64 64)"/></svg>`;
		}
	
		// Partly cloudy (1-2)
		if(code >= 1 && code <= 2){
			if (!isDay) return `<svg xmlns="http://www.w3.org/2000/svg" width="512" height="512" viewBox="0 0 512 512"><rect width="512" height="512" fill="none"/><defs><linearGradient id="SVGMeEfudbH" x1="99.5" x2="232.6" y1="30.7" y2="261.4" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#f3f7fe"/><stop offset=".5" stop-color="#f3f7fe"/><stop offset="1" stop-color="#deeafb"/></linearGradient><linearGradient id="SVGZtvutewA" x1="34.7" x2="119.2" y1="18.6" y2="165" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#86c3db"/><stop offset=".5" stop-color="#86c3db"/><stop offset="1" stop-color="#5eafcf"/></linearGradient><linearGradient id="SVGUW5ypsFl" x1="1301.9" x2="1311.3" y1="-576" y2="-551.3" gradientTransform="rotate(-9 6634.063 6929.524)" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#0b65ed"/><stop offset=".5" stop-color="#0a5ad4"/><stop offset="1" stop-color="#0950bc"/></linearGradient><linearGradient id="SVGaaXiFFDQ" x1="1357.2" x2="1366.6" y1="-567.2" y2="-542.6" href="#SVGUW5ypsFl"/><linearGradient id="SVGlKmhHd7q" x1="1412.5" x2="1422" y1="-558.5" y2="-533.8" href="#SVGUW5ypsFl"/><symbol id="SVGsJRxDb0X" viewBox="0 0 172 172"><path fill="url(#SVGZtvutewA)" stroke="#72b9d5" stroke-linecap="round" stroke-linejoin="round" stroke-width="4" d="M160.6 107.4a84.8 84.8 0 0 1-85.4-84.3A83.3 83.3 0 0 1 78 2A84.7 84.7 0 0 0 2 85.7A84.8 84.8 0 0 0 87.4 170a85.2 85.2 0 0 0 82.6-63.1a88 88 0 0 1-9.4.5Z"><animateTransform additive="sum" attributeName="transform" dur="6s" repeatCount="indefinite" type="rotate" values="-15 86 86; 9 86 86; -15 86 86"/></path></symbol><symbol id="SVGMnBDAb4I" viewBox="0 0 350 222"><path fill="url(#SVGMeEfudbH)" stroke="#e6effc" stroke-miterlimit="10" stroke-width="6" d="m291 107l-2.5.1A83.9 83.9 0 0 0 135.6 43A56 56 0 0 0 51 91a56.6 56.6 0 0 0 .8 9A60 60 0 0 0 63 219l4-.2v.2h224a56 56 0 0 0 0-112Z"/></symbol><symbol id="SVG28kZBITK" viewBox="0 0 351 246"><use width="172" height="172" href="#SVGsJRxDb0X"/><use width="350" height="222" href="#SVGMnBDAb4I" transform="translate(1 24)"/></symbol></defs><use width="351" height="246" href="#SVG28kZBITK" transform="translate(80 121)"/><path fill="url(#SVGUW5ypsFl)" stroke="#0a5ad4" stroke-miterlimit="10" d="M200 376a8 8 0 0 1-8-8v-12a8 8 0 0 1 16 0v12a8 8 0 0 1-8 8Z" opacity="0" stroke-width="1"><animateTransform id="SVGrlcZbNlx" additive="sum" attributeName="transform" begin="0s; x1.end+1s" dur="1s" keyTimes="0; .25; 1" type="translate" values="0 -32; 0 -32; 0 120;"/><animate id="SVGDBsQHdnN" attributeName="opacity" begin="0s; y1.end+1s" dur="1s" keyTimes="0; .25; 1" values="0; 1; 0"/></path><path fill="url(#SVGaaXiFFDQ)" stroke="#0a5ad4" stroke-miterlimit="10" d="M256 376a8 8 0 0 1-8-8v-12a8 8 0 0 1 16 0v12a8 8 0 0 1-8 8Z" opacity="0" stroke-width="1"><animateTransform id="SVGEVn9QcNq" additive="sum" attributeName="transform" begin="1.34s; x2.end+1s" dur="1s" keyTimes="0; .25; 1" type="translate" values="0 -32; 0 -32; 0 120;"/><animate id="SVGRCC8vSuH" attributeName="opacity" begin="1.34s; y2.end+1s" dur="1s" keyTimes="0; .25; 1" values="0; 1; 0"/></path><path fill="url(#SVGlKmhHd7q)" stroke="#0a5ad4" stroke-miterlimit="10" d="M312 376a8 8 0 0 1-8-8v-12a8 8 0 0 1 16 0v12a8 8 0 0 1-8 8Z" opacity="0" stroke-width="1"><animateTransform id="SVGrt4lBeZs" additive="sum" attributeName="transform" begin=".67s; x3.end+1s" dur="1s" keyTimes="0; .25; 1" type="translate" values="0 -32; 0 -32; 0 120;"/><animate id="SVG7zB4JYvE" attributeName="opacity" begin=".67s; y3.end+1s" dur="1s" keyTimes="0; .25; 1" values="0; 1; 0"/></path></svg>`;
			return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512"><rect fill="none"/><defs><symbol id="SVGnoI23bPp" viewBox="0 0 196 196"><circle cx="98" cy="98" r="40" fill="url(#SVG9IEgDxri)" stroke="#f8af18" stroke-miterlimit="10" stroke-width="4"/><path fill="none" stroke="#fbbf24" stroke-linecap="round" stroke-miterlimit="10" stroke-width="12" d="M98 31.4V6m0 184v-25.4M145.1 51l18-17.9M33 163l18-17.9M51 51L33 33m130.1 130.1l-18-18M6 98h25.4M190 98h-25.4"><animateTransform additive="sum" attributeName="transform" dur="6s" repeatCount="indefinite" type="rotate" values="0 98 98; 45 98 98"/></path></symbol><symbol id="SVGMnBDAb4I" viewBox="0 0 350 222"><path fill="url(#SVGMeEfudbH)" stroke="#e6effc" stroke-miterlimit="10" stroke-width="6" d="m291 107l-2.5.1A83.9 83.9 0 0 0 135.6 43A56 56 0 0 0 51 91a56.6 56.6 0 0 0 .8 9A60 60 0 0 0 63 219l4-.2v.2h224a56 56 0 0 0 0-112Z"/></symbol><symbol id="SVGpSsklbqg" viewBox="0 0 363 258"><use width="196" height="196" href="#SVGnoI23bPp"/><use width="350" height="222" href="#SVGMnBDAb4I" transform="translate(13 36)"/></symbol><linearGradient id="SVGMeEfudbH" x1="99.5" x2="232.6" y1="30.7" y2="261.4" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#f3f7fe"/><stop offset=".5" stop-color="#f3f7fe"/><stop offset="1" stop-color="#deeafb"/></linearGradient><linearGradient id="SVG9IEgDxri" x1="78" x2="118" y1="63.4" y2="132.7" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#fbbf24"/><stop offset=".5" stop-color="#fbbf24"/><stop offset="1" stop-color="#f59e0b"/></linearGradient></defs><use width="363" height="258" href="#SVGpSsklbqg" transform="translate(68 109)"/></svg>`;
		}
	
		// Cloudy (3)
		if(code === 3){
			if (!isDay) return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512"><rect fill="none"/><defs><linearGradient id="SVGMeEfudbH" x1="99.5" x2="232.6" y1="30.7" y2="261.4" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#f3f7fe"/><stop offset=".5" stop-color="#f3f7fe"/><stop offset="1" stop-color="#deeafb"/></linearGradient><symbol id="SVGMnBDAb4I" viewBox="0 0 350 222"><path fill="url(#SVGMeEfudbH)" stroke="#e6effc" stroke-miterlimit="10" stroke-width="6" d="m291 107l-2.5.1A83.9 83.9 0 0 0 135.6 43A56 56 0 0 0 51 91a56.6 56.6 0 0 0 .8 9A60 60 0 0 0 63 219l4-.2v.2h224a56 56 0 0 0 0-112Z"/></symbol></defs><use width="350" height="222" href="#SVGMnBDAb4I" transform="translate(81 145)"><animateTransform additive="sum" attributeName="transform" dur="6s" repeatCount="indefinite" type="translate" values="-18 0; 18 0; -18 0"/></use></svg>`;
			return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512"><rect fill="none"/><defs><linearGradient id="SVGMeEfudbH" x1="99.5" x2="232.6" y1="30.7" y2="261.4" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#f3f7fe"/><stop offset=".5" stop-color="#f3f7fe"/><stop offset="1" stop-color="#deeafb"/></linearGradient><symbol id="SVGMnBDAb4I" viewBox="0 0 350 222"><path fill="url(#SVGMeEfudbH)" stroke="#e6effc" stroke-miterlimit="10" stroke-width="6" d="m291 107l-2.5.1A83.9 83.9 0 0 0 135.6 43A56 56 0 0 0 51 91a56.6 56.6 0 0 0 .8 9A60 60 0 0 0 63 219l4-.2v.2h224a56 56 0 0 0 0-112Z"/></symbol></defs><use width="350" height="222" href="#SVGMnBDAb4I" transform="translate(81 145)"><animateTransform additive="sum" attributeName="transform" dur="6s" repeatCount="indefinite" type="translate" values="-18 0; 18 0; -18 0"/></use></svg>`;
		}
	
		// Fog (45,48)
		if(code === 45 || code === 48){
			if (!isDay) return `<svg xmlns="http://www.w3.org/2000/svg" width="512" height="512" viewBox="0 0 512 512"><rect width="512" height="512" fill="none"/><defs><symbol id="SVGMICv9dhY" viewBox="0 0 178 178"><path fill="none" stroke="#72b9d5" stroke-linecap="round" stroke-linejoin="round" stroke-width="10" d="M163.6 110.4a84.8 84.8 0 0 1-85.4-84.3A83.3 83.3 0 0 1 81 5A84.7 84.7 0 0 0 5 88.7A84.8 84.8 0 0 0 90.4 173a85.2 85.2 0 0 0 82.6-63.1a88 88 0 0 1-9.4.5Z"><animateTransform additive="sum" attributeName="transform" dur="6s" repeatCount="indefinite" type="rotate" values="-15 86 86; 9 86 86; -15 86 86"/></path></symbol><symbol id="SVGGql3Mc2V" viewBox="0 0 214.3 140.1"><path fill="none" stroke="#94a3b8" stroke-linejoin="round" stroke-width="15" d="M7.5 100.2a32.4 32.4 0 0 0 32.4 32.4h129.8v-.1l2.3.1a34.8 34.8 0 0 0 6.5-68.9a32.4 32.4 0 0 0-48.5-33a48.6 48.6 0 0 0-88.6 37.1h-1.5a32.4 32.4 0 0 0-32.4 32.4Z"/></symbol><symbol id="SVGxJJWFcTP" viewBox="0 0 359 231"><path fill="none" stroke="#475569" stroke-linecap="round" stroke-linejoin="round" stroke-width="15" d="M295.5 223.5a56 56 0 0 0 0-112l-2.5.1a83.9 83.9 0 0 0-153-64.2a56 56 0 0 0-84.6 48.1a56.6 56.6 0 0 0 .8 9a60 60 0 0 0 11.2 119"/></symbol><symbol id="SVGJwkTzdGs" viewBox="0 0 447.7 371.5"><g clip-path="url(#SVGbs3NKdtF)"><use width="214.3" height="140.1" href="#SVGGql3Mc2V" transform="translate(195.51 165.01)"><animateTransform additive="sum" attributeName="transform" dur="6s" repeatCount="indefinite" type="translate" values="-9 0; 9 0; -9 0"/></use></g><use width="359" height="231" href="#SVGxJJWFcTP" transform="translate(0 140.5)"><animateTransform additive="sum" attributeName="transform" dur="6s" repeatCount="indefinite" type="translate" values="-18 0; 18 0; -18 0"/></use></symbol><symbol id="SVG5OpcybMM" viewBox="0 0 512 371.5"><g clip-path="url(#SVGwuhjOdBO)"><use width="178" height="178" href="#SVGMICv9dhY" transform="translate(65 118)"/></g><use width="447.7" height="371.5" href="#SVGJwkTzdGs" transform="translate(64.34)"/></symbol><symbol id="SVGHcBoxeJL" viewBox="0 0 258 66"><path fill="none" stroke="#e2e8f0" stroke-linecap="round" stroke-miterlimit="10" stroke-width="18" d="M9 57h240"><animateTransform additive="sum" attributeName="transform" dur="6s" repeatCount="indefinite" type="translate" values="-24 0; 24 0; -24 0"/></path><path fill="none" stroke="#e2e8f0" stroke-linecap="round" stroke-miterlimit="10" stroke-width="18" d="M9 9h240"><animateTransform additive="sum" attributeName="transform" dur="6s" repeatCount="indefinite" type="translate" values="24 0; -24 0; 24 0"/></path></symbol><clipPath id="SVGbs3NKdtF"><path fill="none" d="M351.5 308a56 56 0 0 0-56-56l-2.5.1A83.7 83.7 0 0 0 211.5 148V0h236.2v308Z"><animateTransform additive="sum" attributeName="transform" dur="6s" repeatCount="indefinite" type="translate" values="-18 0; 18 0; -18 0"/></path></clipPath><clipPath id="SVGwuhjOdBO"><path fill="none" d="M276 148a83.8 83.8 0 0 0-71.4 40a56 56 0 0 0-84.6 48a56.6 56.6 0 0 0 .8 9A60 60 0 0 0 72 304H0V0h276Z"><animateTransform additive="sum" attributeName="transform" dur="6s" repeatCount="indefinite" type="translate" values="-18 0; 18 0; -18 0"/></path></clipPath></defs><use width="512" height="371.5" href="#SVG5OpcybMM"/><use width="258" height="66" href="#SVGHcBoxeJL" transform="translate(127 405)"/></svg>`;
			return `<svg xmlns="http://www.w3.org/2000/svg" width="512" height="512" viewBox="0 0 512 512"><rect width="512" height="512" fill="none"/><defs><symbol id="SVGMICv9dhY" viewBox="0 0 178 178"><path fill="none" stroke="#72b9d5" stroke-linecap="round" stroke-linejoin="round" stroke-width="10" d="M163.6 110.4a84.8 84.8 0 0 1-85.4-84.3A83.3 83.3 0 0 1 81 5A84.7 84.7 0 0 0 5 88.7A84.8 84.8 0 0 0 90.4 173a85.2 85.2 0 0 0 82.6-63.1a88 88 0 0 1-9.4.5Z"><animateTransform additive="sum" attributeName="transform" dur="6s" repeatCount="indefinite" type="rotate" values="-15 86 86; 9 86 86; -15 86 86"/></path></symbol><symbol id="SVGGql3Mc2V" viewBox="0 0 214.3 140.1"><path fill="none" stroke="#94a3b8" stroke-linejoin="round" stroke-width="15" d="M7.5 100.2a32.4 32.4 0 0 0 32.4 32.4h129.8v-.1l2.3.1a34.8 34.8 0 0 0 6.5-68.9a32.4 32.4 0 0 0-48.5-33a48.6 48.6 0 0 0-88.6 37.1h-1.5a32.4 32.4 0 0 0-32.4 32.4Z"/></symbol><symbol id="SVGLlWB2cAN" viewBox="0 0 359 231"><path fill="none" stroke="#e2e8f0" stroke-linecap="round" stroke-linejoin="round" stroke-width="15" d="M295.5 223.5a56 56 0 0 0 0-112l-2.5.1a83.9 83.9 0 0 0-153-64.2a56 56 0 0 0-84.6 48.1a56.6 56.6 0 0 0 .8 9a60 60 0 0 0 11.2 119"/></symbol><symbol id="SVGtlWWFd9k" viewBox="0 0 447.7 371.5"><g clip-path="url(#SVGbs3NKdtF)"><use width="214.3" height="140.1" href="#SVGGql3Mc2V" transform="translate(195.51 165.01)"><animateTransform additive="sum" attributeName="transform" dur="6s" repeatCount="indefinite" type="translate" values="-9 0; 9 0; -9 0"/></use></g><use width="359" height="231" href="#SVGLlWB2cAN" transform="translate(0 140.5)"><animateTransform additive="sum" attributeName="transform" dur="6s" repeatCount="indefinite" type="translate" values="-18 0; 18 0; -18 0"/></use></symbol><symbol id="SVGQgLT7OLt" viewBox="0 0 512 371.5"><g clip-path="url(#SVGwuhjOdBO)"><use width="178" height="178" href="#SVGMICv9dhY" transform="translate(65 118)"/></g><use width="447.7" height="371.5" href="#SVGtlWWFd9k" transform="translate(64.34)"/></symbol><symbol id="SVGHcBoxeJL" viewBox="0 0 258 66"><path fill="none" stroke="#e2e8f0" stroke-linecap="round" stroke-miterlimit="10" stroke-width="18" d="M9 57h240"><animateTransform additive="sum" attributeName="transform" dur="6s" repeatCount="indefinite" type="translate" values="-24 0; 24 0; -24 0"/></path><path fill="none" stroke="#e2e8f0" stroke-linecap="round" stroke-miterlimit="10" stroke-width="18" d="M9 9h240"><animateTransform additive="sum" attributeName="transform" dur="6s" repeatCount="indefinite" type="translate" values="24 0; -24 0; 24 0"/></path></symbol><clipPath id="SVGbs3NKdtF"><path fill="none" d="M351.5 308a56 56 0 0 0-56-56l-2.5.1A83.7 83.7 0 0 0 211.5 148V0h236.2v308Z"><animateTransform additive="sum" attributeName="transform" dur="6s" repeatCount="indefinite" type="translate" values="-18 0; 18 0; -18 0"/></path></clipPath><clipPath id="SVGwuhjOdBO"><path fill="none" d="M276 148a83.8 83.8 0 0 0-71.4 40a56 56 0 0 0-84.6 48a56.6 56.6 0 0 0 .8 9A60 60 0 0 0 72 304H0V0h276Z"><animateTransform additive="sum" attributeName="transform" dur="6s" repeatCount="indefinite" type="translate" values="-18 0; 18 0; -18 0"/></path></clipPath></defs><use width="512" height="371.5" href="#SVGQgLT7OLt"/><use width="258" height="66" href="#SVGHcBoxeJL" transform="translate(127 405)"/></svg>`;
		}
	
		// Drizzle (51-57)
		if(code >= 51 && code <= 57){
			if (!isDay) return `<svg xmlns="http://www.w3.org/2000/svg" width="512" height="512" viewBox="0 0 512 512"><rect width="512" height="512" fill="none"/><defs><linearGradient id="SVGMeEfudbH" x1="99.5" x2="232.6" y1="30.7" y2="261.4" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#f3f7fe"/><stop offset=".5" stop-color="#f3f7fe"/><stop offset="1" stop-color="#deeafb"/></linearGradient><linearGradient id="SVGqOTCtbDJ" x1="52.7" x2="133.4" y1="9.6" y2="149.3" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#9ca3af"/><stop offset=".5" stop-color="#9ca3af"/><stop offset="1" stop-color="#6b7280"/></linearGradient><linearGradient id="SVGZtvutewA" x1="34.7" x2="119.2" y1="18.6" y2="165" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#86c3db"/><stop offset=".5" stop-color="#86c3db"/><stop offset="1" stop-color="#5eafcf"/></linearGradient><linearGradient id="SVGBEN27cYG" x1="1243.8" x2="1253.3" y1="161.8" y2="186.4" gradientTransform="rotate(-9 1918.027 6929.573)" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#0b65ed"/><stop offset=".5" stop-color="#0a5ad4"/><stop offset="1" stop-color="#0950bc"/></linearGradient><linearGradient id="SVGNC6nmdPA" x1="1299.1" x2="1308.6" y1="170.5" y2="195.2" href="#SVGBEN27cYG"/><linearGradient id="SVGqIwlGram" x1="1354.4" x2="1363.9" y1="179.3" y2="203.9" href="#SVGBEN27cYG"/><symbol id="SVGsJRxDb0X" viewBox="0 0 172 172"><path fill="url(#SVGZtvutewA)" stroke="#72b9d5" stroke-linecap="round" stroke-linejoin="round" stroke-width="4" d="M160.6 107.4a84.8 84.8 0 0 1-85.4-84.3A83.3 83.3 0 0 1 78 2A84.7 84.7 0 0 0 2 85.7A84.8 84.8 0 0 0 87.4 170a85.2 85.2 0 0 0 82.6-63.1a88 88 0 0 1-9.4.5Z"><animateTransform additive="sum" attributeName="transform" dur="6s" repeatCount="indefinite" type="rotate" values="-15 86 86; 9 86 86; -15 86 86"/></path></symbol><symbol id="SVGa7dgPttN" viewBox="0 0 200.3 126.1"><path fill="url(#SVGqOTCtbDJ)" stroke="#848b98" stroke-miterlimit="10" d="M.5 93.2a32.4 32.4 0 0 0 32.4 32.4h129.8v-.1l2.3.1a34.8 34.8 0 0 0 6.5-68.9a32.4 32.4 0 0 0-48.5-33a48.6 48.6 0 0 0-88.6 37.1h-1.5A32.4 32.4 0 0 0 .5 93.1Z" stroke-width="1"/></symbol><symbol id="SVGMnBDAb4I" viewBox="0 0 350 222"><path fill="url(#SVGMeEfudbH)" stroke="#e6effc" stroke-miterlimit="10" stroke-width="6" d="m291 107l-2.5.1A83.9 83.9 0 0 0 135.6 43A56 56 0 0 0 51 91a56.6 56.6 0 0 0 .8 9A60 60 0 0 0 63 219l4-.2v.2h224a56 56 0 0 0 0-112Z"/></symbol><symbol id="SVGxmf1dE1T" viewBox="0 0 398 222"><use width="200.3" height="126.1" href="#SVGa7dgPttN" transform="translate(198 27)"><animateTransform additive="sum" attributeName="transform" dur="6s" repeatCount="indefinite" type="translate" values="-9 0; 9 0; -9 0"/></use><use width="350" height="222" href="#SVGMnBDAb4I"><animateTransform additive="sum" attributeName="transform" dur="6s" repeatCount="indefinite" type="translate" values="-18 0; 18 0; -18 0"/></use></symbol><symbol id="SVGqqKY7JAX" viewBox="0 0 398.8 246"><use width="172" height="172" href="#SVGsJRxDb0X"/><use width="398" height="222" href="#SVGxmf1dE1T" transform="translate(.84 24)"/></symbol></defs><use width="398.8" height="246" href="#SVGqqKY7JAX" transform="translate(68 121)"/><path fill="url(#SVGBEN27cYG)" stroke="#0a5ad4" stroke-miterlimit="10" d="M200 376a8 8 0 0 1-8-8v-12a8 8 0 0 1 16 0v12a8 8 0 0 1-8 8Z" opacity="0" stroke-width="1"><animateTransform id="SVGrlcZbNlx" additive="sum" attributeName="transform" begin="0s; x1.end+1s" dur="1s" keyTimes="0; .25; 1" type="translate" values="0 -32; 0 -32; 0 120;"/><animate id="SVGDBsQHdnN" attributeName="opacity" begin="0s; y1.end+1s" dur="1s" keyTimes="0; .25; 1" values="0; 1; 0"/></path><path fill="url(#SVGNC6nmdPA)" stroke="#0a5ad4" stroke-miterlimit="10" d="M256 376a8 8 0 0 1-8-8v-12a8 8 0 0 1 16 0v12a8 8 0 0 1-8 8Z" opacity="0" stroke-width="1"><animateTransform id="SVGEVn9QcNq" additive="sum" attributeName="transform" begin="1.34s; x2.end+1s" dur="1s" keyTimes="0; .25; 1" type="translate" values="0 -32; 0 -32; 0 120;"/><animate id="SVGRCC8vSuH" attributeName="opacity" begin="1.34s; y2.end+1s" dur="1s" keyTimes="0; .25; 1" values="0; 1; 0"/></path><path fill="url(#SVGqIwlGram)" stroke="#0a5ad4" stroke-miterlimit="10" d="M312 376a8 8 0 0 1-8-8v-12a8 8 0 0 1 16 0v12a8 8 0 0 1-8 8Z" opacity="0" stroke-width="1"><animateTransform id="SVGrt4lBeZs" additive="sum" attributeName="transform" begin=".67s; x3.end+1s" dur="1s" keyTimes="0; .25; 1" type="translate" values="0 -32; 0 -32; 0 120;"/><animate id="SVG7zB4JYvE" attributeName="opacity" begin=".67s; y3.end+1s" dur="1s" keyTimes="0; .25; 1" values="0; 1; 0"/></path></svg>`;
			return `<svg xmlns="http://www.w3.org/2000/svg" width="512" height="512" viewBox="0 0 512 512"><rect width="512" height="512" fill="none"/><defs><linearGradient id="SVGMeEfudbH" x1="99.5" x2="232.6" y1="30.7" y2="261.4" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#f3f7fe"/><stop offset=".5" stop-color="#f3f7fe"/><stop offset="1" stop-color="#deeafb"/></linearGradient><linearGradient id="SVGqOTCtbDJ" x1="52.7" x2="133.4" y1="9.6" y2="149.3" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#9ca3af"/><stop offset=".5" stop-color="#9ca3af"/><stop offset="1" stop-color="#6b7280"/></linearGradient><linearGradient id="SVG9IEgDxri" x1="78" x2="118" y1="63.4" y2="132.7" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#fbbf24"/><stop offset=".5" stop-color="#fbbf24"/><stop offset="1" stop-color="#f59e0b"/></linearGradient><linearGradient id="SVGTNPabbOH" x1="1250.3" x2="1259.7" y1="79.8" y2="104.5" gradientTransform="rotate(-9 2442.02 6929.517)" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#0b65ed"/><stop offset=".5" stop-color="#0a5ad4"/><stop offset="1" stop-color="#0950bc"/></linearGradient><linearGradient id="SVGB69uveXL" x1="1305.6" x2="1315" y1="88.6" y2="113.2" href="#SVGTNPabbOH"/><linearGradient id="SVGXSuwdbLk" x1="1360.9" x2="1370.3" y1="97.3" y2="122" href="#SVGTNPabbOH"/><symbol id="SVGnoI23bPp" viewBox="0 0 196 196"><circle cx="98" cy="98" r="40" fill="url(#SVG9IEgDxri)" stroke="#f8af18" stroke-miterlimit="10" stroke-width="4"/><path fill="none" stroke="#fbbf24" stroke-linecap="round" stroke-miterlimit="10" stroke-width="12" d="M98 31.4V6m0 184v-25.4M145.1 51l18-17.9M33 163l18-17.9M51 51L33 33m130.1 130.1l-18-18M6 98h25.4M190 98h-25.4"><animateTransform additive="sum" attributeName="transform" dur="6s" repeatCount="indefinite" type="rotate" values="0 98 98; 45 98 98"/></path></symbol><symbol id="SVGa7dgPttN" viewBox="0 0 200.3 126.1"><path fill="url(#SVGqOTCtbDJ)" stroke="#848b98" stroke-miterlimit="10" d="M.5 93.2a32.4 32.4 0 0 0 32.4 32.4h129.8v-.1l2.3.1a34.8 34.8 0 0 0 6.5-68.9a32.4 32.4 0 0 0-48.5-33a48.6 48.6 0 0 0-88.6 37.1h-1.5A32.4 32.4 0 0 0 .5 93.1Z" stroke-width="1"/></symbol><symbol id="SVGMnBDAb4I" viewBox="0 0 350 222"><path fill="url(#SVGMeEfudbH)" stroke="#e6effc" stroke-miterlimit="10" stroke-width="6" d="m291 107l-2.5.1A83.9 83.9 0 0 0 135.6 43A56 56 0 0 0 51 91a56.6 56.6 0 0 0 .8 9A60 60 0 0 0 63 219l4-.2v.2h224a56 56 0 0 0 0-112Z"/></symbol><symbol id="SVGxmf1dE1T" viewBox="0 0 398 222"><use width="200.3" height="126.1" href="#SVGa7dgPttN" transform="translate(198 27)"><animateTransform additive="sum" attributeName="transform" dur="6s" repeatCount="indefinite" type="translate" values="-9 0; 9 0; -9 0"/></use><use width="350" height="222" href="#SVGMnBDAb4I"><animateTransform additive="sum" attributeName="transform" dur="6s" repeatCount="indefinite" type="translate" values="-18 0; 18 0; -18 0"/></use></symbol><symbol id="SVGNAp6fHCs" viewBox="0 0 410.8 258"><use width="196" height="196" href="#SVGnoI23bPp"/><use width="398" height="222" href="#SVGxmf1dE1T" transform="translate(12.84 36)"/></symbol></defs><use width="410.8" height="258" href="#SVGNAp6fHCs" transform="translate(56 109)"/><path fill="url(#SVGTNPabbOH)" stroke="#0a5ad4" stroke-miterlimit="10" d="M200 376a8 8 0 0 1-8-8v-12a8 8 0 0 1 16 0v12a8 8 0 0 1-8 8Z" opacity="0" stroke-width="1"><animateTransform id="SVGrlcZbNlx" additive="sum" attributeName="transform" begin="0s; x1.end+1s" dur="1s" keyTimes="0; .25; 1" type="translate" values="0 -32; 0 -32; 0 120;"/><animate id="SVGDBsQHdnN" attributeName="opacity" begin="0s; y1.end+1s" dur="1s" keyTimes="0; .25; 1" values="0; 1; 0"/></path><path fill="url(#SVGB69uveXL)" stroke="#0a5ad4" stroke-miterlimit="10" d="M256 376a8 8 0 0 1-8-8v-12a8 8 0 0 1 16 0v12a8 8 0 0 1-8 8Z" opacity="0" stroke-width="1"><animateTransform id="SVGEVn9QcNq" additive="sum" attributeName="transform" begin="1.34s; x2.end+1s" dur="1s" keyTimes="0; .25; 1" type="translate" values="0 -32; 0 -32; 0 120;"/><animate id="SVGRCC8vSuH" attributeName="opacity" begin="1.34s; y2.end+1s" dur="1s" keyTimes="0; .25; 1" values="0; 1; 0"/></path><path fill="url(#SVGXSuwdbLk)" stroke="#0a5ad4" stroke-miterlimit="10" d="M312 376a8 8 0 0 1-8-8v-12a8 8 0 0 1 16 0v12a8 8 0 0 1-8 8Z" opacity="0" stroke-width="1"><animateTransform id="SVGrt4lBeZs" additive="sum" attributeName="transform" begin=".67s; x3.end+1s" dur="1s" keyTimes="0; .25; 1" type="translate" values="0 -32; 0 -32; 0 120;"/><animate id="SVG7zB4JYvE" attributeName="opacity" begin=".67s; y3.end+1s" dur="1s" keyTimes="0; .25; 1" values="0; 1; 0"/></path></svg>`;
		}
	
		// Rain (61-67)
		if(code >= 61 && code <= 67){
			if (!isDay) return `<svg xmlns="http://www.w3.org/2000/svg" width="512" height="512" viewBox="0 0 512 512"><rect width="512" height="512" fill="none"/><defs><linearGradient id="SVGqOTCtbDJ" x1="52.7" x2="133.4" y1="9.6" y2="149.3" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#9ca3af"/><stop offset=".5" stop-color="#9ca3af"/><stop offset="1" stop-color="#6b7280"/></linearGradient><linearGradient id="SVGKHU6KYct" x1="99.5" x2="232.6" y1="30.7" y2="261.4" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#6b7280"/><stop offset=".5" stop-color="#6b7280"/><stop offset="1" stop-color="#4b5563"/></linearGradient><linearGradient id="SVGZtvutewA" x1="34.7" x2="119.2" y1="18.6" y2="165" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#86c3db"/><stop offset=".5" stop-color="#86c3db"/><stop offset="1" stop-color="#5eafcf"/></linearGradient><linearGradient id="SVGOUYaMden" x1="1381.3" x2="1399.5" y1="-1144.7" y2="-1097.4" gradientTransform="rotate(-9 8002.567 8233.063)" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#0b65ed"/><stop offset=".5" stop-color="#0a5ad4"/><stop offset="1" stop-color="#0950bc"/></linearGradient><linearGradient id="SVGnYYdJbFG" x1="1436.7" x2="1454.9" y1="-1137" y2="-1089.7" gradientTransform="rotate(-9 8009.537 8233.037)" href="#SVGOUYaMden"/><linearGradient id="SVGFxZAUheB" x1="1492.1" x2="1510.3" y1="-1129.3" y2="-1082.1" gradientTransform="rotate(-9 8016.566 8233.078)" href="#SVGOUYaMden"/><symbol id="SVGsJRxDb0X" viewBox="0 0 172 172"><path fill="url(#SVGZtvutewA)" stroke="#72b9d5" stroke-linecap="round" stroke-linejoin="round" stroke-width="4" d="M160.6 107.4a84.8 84.8 0 0 1-85.4-84.3A83.3 83.3 0 0 1 78 2A84.7 84.7 0 0 0 2 85.7A84.8 84.8 0 0 0 87.4 170a85.2 85.2 0 0 0 82.6-63.1a88 88 0 0 1-9.4.5Z"><animateTransform additive="sum" attributeName="transform" dur="6s" repeatCount="indefinite" type="rotate" values="-15 86 86; 9 86 86; -15 86 86"/></path></symbol><symbol id="SVGa7dgPttN" viewBox="0 0 200.3 126.1"><path fill="url(#SVGqOTCtbDJ)" stroke="#848b98" stroke-miterlimit="10" d="M.5 93.2a32.4 32.4 0 0 0 32.4 32.4h129.8v-.1l2.3.1a34.8 34.8 0 0 0 6.5-68.9a32.4 32.4 0 0 0-48.5-33a48.6 48.6 0 0 0-88.6 37.1h-1.5A32.4 32.4 0 0 0 .5 93.1Z" stroke-width="1"/></symbol><symbol id="SVGo1fHjXNB" viewBox="0 0 350 222"><path fill="url(#SVGKHU6KYct)" stroke="#5b6472" stroke-miterlimit="10" stroke-width="6" d="m291 107l-2.5.1A83.9 83.9 0 0 0 135.6 43A56 56 0 0 0 51 91a56.6 56.6 0 0 0 .8 9A60 60 0 0 0 63 219l4-.2v.2h224a56 56 0 0 0 0-112Z"/></symbol><symbol id="SVGZLwYnbfk" viewBox="0 0 398 222"><use width="200.3" height="126.1" href="#SVGa7dgPttN" transform="translate(198 27)"><animateTransform additive="sum" attributeName="transform" dur="6s" repeatCount="indefinite" type="translate" values="-9 0; 9 0; -9 0"/></use><use width="350" height="222" href="#SVGo1fHjXNB"><animateTransform additive="sum" attributeName="transform" dur="6s" repeatCount="indefinite" type="translate" values="-18 0; 18 0; -18 0"/></use></symbol><symbol id="SVGiEm7dcBe" viewBox="0 0 398.8 246"><use width="172" height="172" href="#SVGsJRxDb0X"/><use width="398" height="222" href="#SVGZLwYnbfk" transform="translate(.84 24)"/></symbol><symbol id="SVG4jYpjbKi" viewBox="0 0 129 57"><path fill="url(#SVGOUYaMden)" stroke="#0a5ad4" stroke-miterlimit="10" d="M8.5 56.5a8 8 0 0 1-8-8v-40a8 8 0 0 1 16 0v40a8 8 0 0 1-8 8Z" opacity="0" stroke-width="1"><animateTransform id="SVGCFxShKvC" additive="sum" attributeName="transform" begin="0s; x1.end+.33s" dur=".67s" type="translate" values="0 -60; 0 60"/><animate id="SVGSmLlNdMf" attributeName="opacity" begin="0s; y1.end+.33s" dur=".67s" keyTimes="0; .25; 1" values="0; 1; 0"/></path><path fill="url(#SVGnYYdJbFG)" stroke="#0a5ad4" stroke-miterlimit="10" d="M64.5 56.5a8 8 0 0 1-8-8v-40a8 8 0 0 1 16 0v40a8 8 0 0 1-8 8Z" opacity="0" stroke-width="1"><animateTransform id="SVGwqEgsd0M" additive="sum" attributeName="transform" begin=".33s; x2.end+.33s" dur=".67s" type="translate" values="0 -60; 0 60"/><animate id="SVG0HsVRbPu" attributeName="opacity" begin=".33s; y2.end+.33s" dur=".67s" keyTimes="0; .25; 1" values="0; 1; 0"/></path><path fill="url(#SVGFxZAUheB)" stroke="#0a5ad4" stroke-miterlimit="10" d="M120.5 56.5a8 8 0 0 1-8-8v-40a8 8 0 0 1 16 0v40a8 8 0 0 1-8 8Z" opacity="0" stroke-width="1"><animateTransform id="SVG2d2hbc3a" additive="sum" attributeName="transform" begin="-.33s; x3.end+.33s" dur=".67s" type="translate" values="0 -60; 0 60"/><animate id="SVGL0RBhe2i" attributeName="opacity" begin="-.33s; y3.end+.33s" dur=".67s" keyTimes="0; .25; 1" values="0; 1; 0"/></path></symbol></defs><use width="398.8" height="246" href="#SVGiEm7dcBe" transform="translate(68 121)"/><use width="129" height="57" href="#SVG4jYpjbKi" transform="translate(191.5 343.5)"/></svg>`;
			return `<svg xmlns="http://www.w3.org/2000/svg" width="512" height="512" viewBox="0 0 512 512"><rect width="512" height="512" fill="none"/><defs><linearGradient id="SVGqOTCtbDJ" x1="52.7" x2="133.4" y1="9.6" y2="149.3" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#9ca3af"/><stop offset=".5" stop-color="#9ca3af"/><stop offset="1" stop-color="#6b7280"/></linearGradient><linearGradient id="SVGKHU6KYct" x1="99.5" x2="232.6" y1="30.7" y2="261.4" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#6b7280"/><stop offset=".5" stop-color="#6b7280"/><stop offset="1" stop-color="#4b5563"/></linearGradient><linearGradient id="SVGOUYaMden" x1="1381.3" x2="1399.5" y1="-1144.7" y2="-1097.4" gradientTransform="rotate(-9 8002.567 8233.063)" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#0b65ed"/><stop offset=".5" stop-color="#0a5ad4"/><stop offset="1" stop-color="#0950bc"/></linearGradient><linearGradient id="SVGnYYdJbFG" x1="1436.7" x2="1454.9" y1="-1137" y2="-1089.7" gradientTransform="rotate(-9 8009.537 8233.037)" href="#SVGOUYaMden"/><linearGradient id="SVGFxZAUheB" x1="1492.1" x2="1510.3" y1="-1129.3" y2="-1082.1" gradientTransform="rotate(-9 8016.566 8233.078)" href="#SVGOUYaMden"/><linearGradient id="SVG9IEgDxri" x1="78" x2="118" y1="63.4" y2="132.7" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#fbbf24"/><stop offset=".5" stop-color="#fbbf24"/><stop offset="1" stop-color="#f59e0b"/></linearGradient><symbol id="SVGnoI23bPp" viewBox="0 0 196 196"><circle cx="98" cy="98" r="40" fill="url(#SVG9IEgDxri)" stroke="#f8af18" stroke-miterlimit="10" stroke-width="4"/><path fill="none" stroke="#fbbf24" stroke-linecap="round" stroke-miterlimit="10" stroke-width="12" d="M98 31.4V6m0 184v-25.4M145.1 51l18-17.9M33 163l18-17.9M51 51L33 33m130.1 130.1l-18-18M6 98h25.4M190 98h-25.4"><animateTransform additive="sum" attributeName="transform" dur="6s" repeatCount="indefinite" type="rotate" values="0 98 98; 45 98 98"/></path></symbol><symbol id="SVGa7dgPttN" viewBox="0 0 200.3 126.1"><path fill="url(#SVGqOTCtbDJ)" stroke="#848b98" stroke-miterlimit="10" d="M.5 93.2a32.4 32.4 0 0 0 32.4 32.4h129.8v-.1l2.3.1a34.8 34.8 0 0 0 6.5-68.9a32.4 32.4 0 0 0-48.5-33a48.6 48.6 0 0 0-88.6 37.1h-1.5A32.4 32.4 0 0 0 .5 93.1Z" stroke-width="1"/></symbol><symbol id="SVGo1fHjXNB" viewBox="0 0 350 222"><path fill="url(#SVGKHU6KYct)" stroke="#5b6472" stroke-miterlimit="10" stroke-width="6" d="m291 107l-2.5.1A83.9 83.9 0 0 0 135.6 43A56 56 0 0 0 51 91a56.6 56.6 0 0 0 .8 9A60 60 0 0 0 63 219l4-.2v.2h224a56 56 0 0 0 0-112Z"/></symbol><symbol id="SVGZLwYnbfk" viewBox="0 0 398 222"><use width="200.3" height="126.1" href="#SVGa7dgPttN" transform="translate(198 27)"><animateTransform additive="sum" attributeName="transform" dur="6s" repeatCount="indefinite" type="translate" values="-9 0; 9 0; -9 0"/></use><use width="350" height="222" href="#SVGo1fHjXNB"><animateTransform additive="sum" attributeName="transform" dur="6s" repeatCount="indefinite" type="translate" values="-18 0; 18 0; -18 0"/></use></symbol><symbol id="SVG4Xyeed3f" viewBox="0 0 410.8 258"><use width="196" height="196" href="#SVGnoI23bPp"/><use width="398" height="222" href="#SVGZLwYnbfk" transform="translate(12.84 36)"/></symbol><symbol id="SVGbMaCubGp" viewBox="0 0 129 57"><path fill="url(#SVGOUYaMden)" stroke="#0a5ad4" stroke-miterlimit="10" d="M8.5 56.5a8 8 0 0 1-8-8v-40a8 8 0 0 1 16 0v40a8 8 0 0 1-8 8Z" opacity="0" stroke-width="1"><animateTransform id="SVGCFxShKvC" additive="sum" attributeName="transform" begin="0s; x1.end+.33s" dur=".67s" type="translate" values="0 -60; 0 60"/><animate id="SVGSmLlNdMf" attributeName="opacity" begin="0s; y1.end+.33s" dur=".67s" keyTimes="0; .25; 1" values="0; 1; 0"/></path><path fill="url(#SVGnYYdJbFG)" stroke="#0a5ad4" stroke-miterlimit="10" d="M64.5 56.5a8 8 0 0 1-8-8v-40a8 8 0 0 1 16 0v40a8 8 0 0 1-8 8Z" opacity="0" stroke-width="1"><animateTransform id="SVGwqEgsd0M" additive="sum" attributeName="transform" begin=".33s; x2.end+.33s" dur=".67s" type="translate" values="0 -60; 0 60"/><animate id="SVG0HsVRbPu" attributeName="opacity" begin=".33s; y2.end+.33s" dur=".67s" keyTimes="0; .25; 1" values="0; 1; 0"/></path><path fill="url(#SVGFxZAUheB)" stroke="#0a5ad4" stroke-miterlimit="10" d="M120.5 56.5a8 8 0 0 1-8-8v-40a8 8 0 0 1 16 0v40a8 8 0 0 1-8 8Z" opacity="0" stroke-width="1"><animateTransform id="SVG2d2hbc3a" additive="sum" attributeName="transform" begin="-.33s; x3.end+.33s" dur=".67s" type="translate" values="0 -60; 0 60"/><animate id="SVGL0RBhe2i" attributeName="opacity" begin="-.33s; y3.end+.33s" dur=".67s" keyTimes="0; .25; 1" values="0; 1; 0"/></path></symbol></defs><use width="410.8" height="258" href="#SVG4Xyeed3f" transform="translate(56 109)"/><use width="129" height="57" href="#SVGbMaCubGp" transform="translate(191.5 343.5)"/></svg>`;
		}
	
		// Snow (71-77) and snow showers (85-86)
		if((code >= 71 && code <= 77) || code === 85 || code === 86){
			if (!isDay) return `<svg xmlns="http://www.w3.org/2000/svg" width="512" height="512" viewBox="0 0 512 512"><rect width="512" height="512" fill="none"/><defs><linearGradient id="SVGqOTCtbDJ" x1="52.7" x2="133.4" y1="9.6" y2="149.3" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#9ca3af"/><stop offset=".5" stop-color="#9ca3af"/><stop offset="1" stop-color="#6b7280"/></linearGradient><linearGradient id="SVGKHU6KYct" x1="99.5" x2="232.6" y1="30.7" y2="261.4" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#6b7280"/><stop offset=".5" stop-color="#6b7280"/><stop offset="1" stop-color="#4b5563"/></linearGradient><linearGradient id="SVGZtvutewA" x1="34.7" x2="119.2" y1="18.6" y2="165" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#86c3db"/><stop offset=".5" stop-color="#86c3db"/><stop offset="1" stop-color="#5eafcf"/></linearGradient><linearGradient id="SVGnK1vQdoS" x1="11.4" x2="32.8" y1="5.9" y2="43.1" href="#SVGZtvutewA"/><linearGradient id="SVGCgQdGRIO" x1="67.4" x2="88.8" y1="5.9" y2="43.1" href="#SVGZtvutewA"/><linearGradient id="SVG5lnOW19b" x1="123.4" x2="144.8" y1="5.9" y2="43.1" href="#SVGZtvutewA"/><symbol id="SVGsJRxDb0X" viewBox="0 0 172 172"><path fill="url(#SVGZtvutewA)" stroke="#72b9d5" stroke-linecap="round" stroke-linejoin="round" stroke-width="4" d="M160.6 107.4a84.8 84.8 0 0 1-85.4-84.3A83.3 83.3 0 0 1 78 2A84.7 84.7 0 0 0 2 85.7A84.8 84.8 0 0 0 87.4 170a85.2 85.2 0 0 0 82.6-63.1a88 88 0 0 1-9.4.5Z"><animateTransform additive="sum" attributeName="transform" dur="6s" repeatCount="indefinite" type="rotate" values="-15 86 86; 9 86 86; -15 86 86"/></path></symbol><symbol id="SVGa7dgPttN" viewBox="0 0 200.3 126.1"><path fill="url(#SVGqOTCtbDJ)" stroke="#848b98" stroke-miterlimit="10" d="M.5 93.2a32.4 32.4 0 0 0 32.4 32.4h129.8v-.1l2.3.1a34.8 34.8 0 0 0 6.5-68.9a32.4 32.4 0 0 0-48.5-33a48.6 48.6 0 0 0-88.6 37.1h-1.5A32.4 32.4 0 0 0 .5 93.1Z" stroke-width="1"/></symbol><symbol id="SVGo1fHjXNB" viewBox="0 0 350 222"><path fill="url(#SVGKHU6KYct)" stroke="#5b6472" stroke-miterlimit="10" stroke-width="6" d="m291 107l-2.5.1A83.9 83.9 0 0 0 135.6 43A56 56 0 0 0 51 91a56.6 56.6 0 0 0 .8 9A60 60 0 0 0 63 219l4-.2v.2h224a56 56 0 0 0 0-112Z"/></symbol><symbol id="SVGZLwYnbfk" viewBox="0 0 398 222"><use width="200.3" height="126.1" href="#SVGa7dgPttN" transform="translate(198 27)"><animateTransform additive="sum" attributeName="transform" dur="6s" repeatCount="indefinite" type="translate" values="-9 0; 9 0; -9 0"/></use><use width="350" height="222" href="#SVGo1fHjXNB"><animateTransform additive="sum" attributeName="transform" dur="6s" repeatCount="indefinite" type="translate" values="-18 0; 18 0; -18 0"/></use></symbol><symbol id="SVGiEm7dcBe" viewBox="0 0 398.8 246"><use width="172" height="172" href="#SVGsJRxDb0X"/><use width="398" height="222" href="#SVGZLwYnbfk" transform="translate(.84 24)"/></symbol><symbol id="SVGFfLtHE8d" viewBox="0 0 156.2 49"><g><path fill="url(#SVGnK1vQdoS)" stroke="#86c3db" stroke-miterlimit="10" d="m41.7 31l-5.8-3.3a13.7 13.7 0 0 0 0-6.5l5.8-3.2a4 4 0 0 0 1.5-5.5a4 4 0 0 0-5.6-1.5l-5.8 3.3a13.6 13.6 0 0 0-2.6-2a13.8 13.8 0 0 0-3-1.3V4.5a4 4 0 0 0-8.1 0v6.6a14.3 14.3 0 0 0-5.7 3.2L6.6 11A4 4 0 0 0 1 12.5A4 4 0 0 0 2.5 18l5.8 3.3a13.7 13.7 0 0 0 0 6.5L2.5 31A4 4 0 0 0 1 36.5a4 4 0 0 0 3.5 2a4 4 0 0 0 2-.5l5.8-3.3a13.6 13.6 0 0 0 2.6 2a13.8 13.8 0 0 0 3 1.2v6.6a4 4 0 0 0 8.2 0v-6.6a14.2 14.2 0 0 0 5.6-3.2l6 3.3a4 4 0 0 0 2 .5a4 4 0 0 0 3.4-2a4 4 0 0 0-1.4-5.5ZM19 29.7a6 6 0 0 1-2.3-8.2a6.1 6.1 0 0 1 5.3-3a6.2 6.2 0 0 1 3 .8a6 6 0 0 1 2.2 8.2a6.1 6.1 0 0 1-8.2 2.2Z" opacity="0" stroke-width="1"><animateTransform additive="sum" attributeName="transform" dur="6s" repeatCount="indefinite" type="rotate" values="0 24 24; 360 24 24"/><animate id="SVGifbapeDh" attributeName="opacity" begin="0s; t1.end+1s" dur="2s" keyTimes="0; .17; .83; 1" values="0; 1; 1; 0"/></path><animateTransform id="SVGd5cUtb9b" additive="sum" attributeName="transform" begin="0s; s1.end+1s" dur="2s" type="translate" values="0 -36; 0 92;"/></g><g><path fill="url(#SVGCgQdGRIO)" stroke="#86c3db" stroke-miterlimit="10" d="m97.7 31l-5.8-3.3a13.7 13.7 0 0 0 0-6.5l5.8-3.2a4 4 0 0 0 1.5-5.5a4 4 0 0 0-5.6-1.5l-5.8 3.3a13.6 13.6 0 0 0-2.6-2a13.8 13.8 0 0 0-3-1.3V4.5a4 4 0 0 0-8.1 0v6.6a14.3 14.3 0 0 0-5.7 3.2L62.6 11a4 4 0 0 0-5.6 1.5a4 4 0 0 0 1.5 5.5l5.8 3.3a13.7 13.7 0 0 0 0 6.5L58.5 31a4 4 0 0 0-1.5 5.5a4 4 0 0 0 3.5 2a4 4 0 0 0 2-.5l5.8-3.3a13.6 13.6 0 0 0 2.7 2a13.8 13.8 0 0 0 3 1.2v6.6a4 4 0 0 0 8 0v-6.6a14.2 14.2 0 0 0 5.7-3.2l6 3.3a4 4 0 0 0 2 .5a4 4 0 0 0 3.4-2a4 4 0 0 0-1.4-5.5ZM75 29.7a6 6 0 0 1-2.3-8.2a6.1 6.1 0 0 1 5.3-3a6.2 6.2 0 0 1 3 .8a6 6 0 0 1 2.2 8.2a6.1 6.1 0 0 1-8.2 2.2Z" opacity="0" stroke-width="1"><animateTransform additive="sum" attributeName="transform" dur="6s" repeatCount="indefinite" type="rotate" values="0 80 24; 360 80 24"/><animate id="SVGs0wz2HfD" attributeName="opacity" begin="-.83s; t2.end+1s" dur="2s" keyTimes="0; .17; .83; 1" values="0; 1; 1; 0"/></path><animateTransform id="SVGiZIbbC1N" additive="sum" attributeName="transform" begin="-.83s; s2.end+1s" dur="2s" type="translate" values="0 -36; 0 92;"/></g><g><path fill="url(#SVG5lnOW19b)" stroke="#86c3db" stroke-miterlimit="10" d="m153.7 31l-5.8-3.3a13.7 13.7 0 0 0 0-6.5l5.8-3.2a4 4 0 0 0 1.5-5.5a4 4 0 0 0-5.6-1.5l-5.8 3.3a13.6 13.6 0 0 0-2.6-2a13.8 13.8 0 0 0-3-1.3V4.5a4 4 0 0 0-8.1 0v6.6a14.3 14.3 0 0 0-5.7 3.2l-5.8-3.3a4 4 0 0 0-5.6 1.5a4 4 0 0 0 1.5 5.5l5.8 3.3a13.7 13.7 0 0 0 0 6.5l-5.8 3.2a4 4 0 0 0-1.5 5.5a4 4 0 0 0 3.5 2a4 4 0 0 0 2-.5l5.8-3.3a13.6 13.6 0 0 0 2.7 2a13.8 13.8 0 0 0 3 1.2v6.6a4 4 0 0 0 8 0v-6.6a14.2 14.2 0 0 0 5.7-3.2l5.8 3.3a4 4 0 0 0 2 .5a4 4 0 0 0 3.5-2a4 4 0 0 0-1.3-5.5ZM131 29.7a6 6 0 0 1-2.3-8.2a6.1 6.1 0 0 1 5.3-3a6.2 6.2 0 0 1 3 .8a6 6 0 0 1 2.2 8.2a6.1 6.1 0 0 1-8.2 2.2Z" opacity="0" stroke-width="1"><animateTransform additive="sum" attributeName="transform" dur="6s" repeatCount="indefinite" type="rotate" values="0 136 24; 360 136 24"/><animate id="SVGI61N2d1g" attributeName="opacity" begin=".83s; t3.end+1s" dur="2s" keyTimes="0; .17; .83; 1" values="0; 1; 1; 0"/></path><animateTransform id="SVGM9wm8dfc" additive="sum" attributeName="transform" begin=".83s; s3.end+1s" dur="2s" type="translate" values="0 -36; 0 92;"/></g></symbol></defs><use width="398.8" height="246" href="#SVGiEm7dcBe" transform="translate(68 121)"/><use width="156.2" height="49" href="#SVGFfLtHE8d" transform="translate(177.9 337.5)"/></svg>`;
			return `<svg xmlns="http://www.w3.org/2000/svg" width="512" height="512" viewBox="0 0 512 512"><rect width="512" height="512" fill="none"/><defs><linearGradient id="SVGqOTCtbDJ" x1="52.7" x2="133.4" y1="9.6" y2="149.3" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#9ca3af"/><stop offset=".5" stop-color="#9ca3af"/><stop offset="1" stop-color="#6b7280"/></linearGradient><linearGradient id="SVGKHU6KYct" x1="99.5" x2="232.6" y1="30.7" y2="261.4" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#6b7280"/><stop offset=".5" stop-color="#6b7280"/><stop offset="1" stop-color="#4b5563"/></linearGradient><linearGradient id="SVGHakO1cdU" x1="11.4" x2="32.8" y1="5.9" y2="43.1" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#86c3db"/><stop offset=".5" stop-color="#86c3db"/><stop offset="1" stop-color="#5eafcf"/></linearGradient><linearGradient id="SVGkrkRYmMF" x1="67.4" x2="88.8" y1="5.9" y2="43.1" href="#SVGHakO1cdU"/><linearGradient id="SVGS0exAdfk" x1="123.4" x2="144.8" y1="5.9" y2="43.1" href="#SVGHakO1cdU"/><linearGradient id="SVG9IEgDxri" x1="78" x2="118" y1="63.4" y2="132.7" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#fbbf24"/><stop offset=".5" stop-color="#fbbf24"/><stop offset="1" stop-color="#f59e0b"/></linearGradient><symbol id="SVGnoI23bPp" viewBox="0 0 196 196"><circle cx="98" cy="98" r="40" fill="url(#SVG9IEgDxri)" stroke="#f8af18" stroke-miterlimit="10" stroke-width="4"/><path fill="none" stroke="#fbbf24" stroke-linecap="round" stroke-miterlimit="10" stroke-width="12" d="M98 31.4V6m0 184v-25.4M145.1 51l18-17.9M33 163l18-17.9M51 51L33 33m130.1 130.1l-18-18M6 98h25.4M190 98h-25.4"><animateTransform additive="sum" attributeName="transform" dur="6s" repeatCount="indefinite" type="rotate" values="0 98 98; 45 98 98"/></path></symbol><symbol id="SVGa7dgPttN" viewBox="0 0 200.3 126.1"><path fill="url(#SVGqOTCtbDJ)" stroke="#848b98" stroke-miterlimit="10" d="M.5 93.2a32.4 32.4 0 0 0 32.4 32.4h129.8v-.1l2.3.1a34.8 34.8 0 0 0 6.5-68.9a32.4 32.4 0 0 0-48.5-33a48.6 48.6 0 0 0-88.6 37.1h-1.5A32.4 32.4 0 0 0 .5 93.1Z" stroke-width="1"/></symbol><symbol id="SVGo1fHjXNB" viewBox="0 0 350 222"><path fill="url(#SVGKHU6KYct)" stroke="#5b6472" stroke-miterlimit="10" stroke-width="6" d="m291 107l-2.5.1A83.9 83.9 0 0 0 135.6 43A56 56 0 0 0 51 91a56.6 56.6 0 0 0 .8 9A60 60 0 0 0 63 219l4-.2v.2h224a56 56 0 0 0 0-112Z"/></symbol><symbol id="SVGZLwYnbfk" viewBox="0 0 398 222"><use width="200.3" height="126.1" href="#SVGa7dgPttN" transform="translate(198 27)"><animateTransform additive="sum" attributeName="transform" dur="6s" repeatCount="indefinite" type="translate" values="-9 0; 9 0; -9 0"/></use><use width="350" height="222" href="#SVGo1fHjXNB"><animateTransform additive="sum" attributeName="transform" dur="6s" repeatCount="indefinite" type="translate" values="-18 0; 18 0; -18 0"/></use></symbol><symbol id="SVG4Xyeed3f" viewBox="0 0 410.8 258"><use width="196" height="196" href="#SVGnoI23bPp"/><use width="398" height="222" href="#SVGZLwYnbfk" transform="translate(12.84 36)"/></symbol><symbol id="SVGaSNRfeFU" viewBox="0 0 156.2 49"><g><path fill="url(#SVGHakO1cdU)" stroke="#86c3db" stroke-miterlimit="10" d="m41.7 31l-5.8-3.3a13.7 13.7 0 0 0 0-6.5l5.8-3.2a4 4 0 0 0 1.5-5.5a4 4 0 0 0-5.6-1.5l-5.8 3.3a13.6 13.6 0 0 0-2.6-2a13.8 13.8 0 0 0-3-1.3V4.5a4 4 0 0 0-8.1 0v6.6a14.3 14.3 0 0 0-5.7 3.2L6.6 11A4 4 0 0 0 1 12.5A4 4 0 0 0 2.5 18l5.8 3.3a13.7 13.7 0 0 0 0 6.5L2.5 31A4 4 0 0 0 1 36.5a4 4 0 0 0 3.5 2a4 4 0 0 0 2-.5l5.8-3.3a13.6 13.6 0 0 0 2.6 2a13.8 13.8 0 0 0 3 1.2v6.6a4 4 0 0 0 8.2 0v-6.6a14.2 14.2 0 0 0 5.6-3.2l6 3.3a4 4 0 0 0 2 .5a4 4 0 0 0 3.4-2a4 4 0 0 0-1.4-5.5ZM19 29.7a6 6 0 0 1-2.3-8.2a6.1 6.1 0 0 1 5.3-3a6.2 6.2 0 0 1 3 .8a6 6 0 0 1 2.2 8.2a6.1 6.1 0 0 1-8.2 2.2Z" opacity="0" stroke-width="1"><animateTransform additive="sum" attributeName="transform" dur="6s" repeatCount="indefinite" type="rotate" values="0 24 24; 360 24 24"/><animate id="SVGifbapeDh" attributeName="opacity" begin="0s; t1.end+1s" dur="2s" keyTimes="0; .17; .83; 1" values="0; 1; 1; 0"/></path><animateTransform id="SVGd5cUtb9b" additive="sum" attributeName="transform" begin="0s; s1.end+1s" dur="2s" type="translate" values="0 -36; 0 92;"/></g><g><path fill="url(#SVGkrkRYmMF)" stroke="#86c3db" stroke-miterlimit="10" d="m97.7 31l-5.8-3.3a13.7 13.7 0 0 0 0-6.5l5.8-3.2a4 4 0 0 0 1.5-5.5a4 4 0 0 0-5.6-1.5l-5.8 3.3a13.6 13.6 0 0 0-2.6-2a13.8 13.8 0 0 0-3-1.3V4.5a4 4 0 0 0-8.1 0v6.6a14.3 14.3 0 0 0-5.7 3.2L62.6 11a4 4 0 0 0-5.6 1.5a4 4 0 0 0 1.5 5.5l5.8 3.3a13.7 13.7 0 0 0 0 6.5L58.5 31a4 4 0 0 0-1.5 5.5a4 4 0 0 0 3.5 2a4 4 0 0 0 2-.5l5.8-3.3a13.6 13.6 0 0 0 2.7 2a13.8 13.8 0 0 0 3 1.2v6.6a4 4 0 0 0 8 0v-6.6a14.2 14.2 0 0 0 5.7-3.2l6 3.3a4 4 0 0 0 2 .5a4 4 0 0 0 3.4-2a4 4 0 0 0-1.4-5.5ZM75 29.7a6 6 0 0 1-2.3-8.2a6.1 6.1 0 0 1 5.3-3a6.2 6.2 0 0 1 3 .8a6 6 0 0 1 2.2 8.2a6.1 6.1 0 0 1-8.2 2.2Z" opacity="0" stroke-width="1"><animateTransform additive="sum" attributeName="transform" dur="6s" repeatCount="indefinite" type="rotate" values="0 80 24; 360 80 24"/><animate id="SVGs0wz2HfD" attributeName="opacity" begin="-.83s; t2.end+1s" dur="2s" keyTimes="0; .17; .83; 1" values="0; 1; 1; 0"/></path><animateTransform id="SVGiZIbbC1N" additive="sum" attributeName="transform" begin="-.83s; s2.end+1s" dur="2s" type="translate" values="0 -36; 0 92;"/></g><g><path fill="url(#SVGS0exAdfk)" stroke="#86c3db" stroke-miterlimit="10" d="m153.7 31l-5.8-3.3a13.7 13.7 0 0 0 0-6.5l5.8-3.2a4 4 0 0 0 1.5-5.5a4 4 0 0 0-5.6-1.5l-5.8 3.3a13.6 13.6 0 0 0-2.6-2a13.8 13.8 0 0 0-3-1.3V4.5a4 4 0 0 0-8.1 0v6.6a14.3 14.3 0 0 0-5.7 3.2l-5.8-3.3a4 4 0 0 0-5.6 1.5a4 4 0 0 0 1.5 5.5l5.8 3.3a13.7 13.7 0 0 0 0 6.5l-5.8 3.2a4 4 0 0 0-1.5 5.5a4 4 0 0 0 3.5 2a4 4 0 0 0 2-.5l5.8-3.3a13.6 13.6 0 0 0 2.7 2a13.8 13.8 0 0 0 3 1.2v6.6a4 4 0 0 0 8 0v-6.6a14.2 14.2 0 0 0 5.7-3.2l5.8 3.3a4 4 0 0 0 2 .5a4 4 0 0 0 3.5-2a4 4 0 0 0-1.3-5.5ZM131 29.7a6 6 0 0 1-2.3-8.2a6.1 6.1 0 0 1 5.3-3a6.2 6.2 0 0 1 3 .8a6 6 0 0 1 2.2 8.2a6.1 6.1 0 0 1-8.2 2.2Z" opacity="0" stroke-width="1"><animateTransform additive="sum" attributeName="transform" dur="6s" repeatCount="indefinite" type="rotate" values="0 136 24; 360 136 24"/><animate id="SVGI61N2d1g" attributeName="opacity" begin=".83s; t3.end+1s" dur="2s" keyTimes="0; .17; .83; 1" values="0; 1; 1; 0"/></path><animateTransform id="SVGM9wm8dfc" additive="sum" attributeName="transform" begin=".83s; s3.end+1s" dur="2s" type="translate" values="0 -36; 0 92;"/></g></symbol></defs><use width="410.8" height="258" href="#SVG4Xyeed3f" transform="translate(56 109)"/><use width="156.2" height="49" href="#SVGaSNRfeFU" transform="translate(177.9 337.5)"/></svg>`;
		}
	
		// Showers (80-82)
		if(code >= 80 && code <= 82){
			if (!isDay) return `<svg xmlns="http://www.w3.org/2000/svg" width="512" height="512" viewBox="0 0 512 512"><rect width="512" height="512" fill="none"/><defs><linearGradient id="SVGqOTCtbDJ" x1="52.7" x2="133.4" y1="9.6" y2="149.3" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#9ca3af"/><stop offset=".5" stop-color="#9ca3af"/><stop offset="1" stop-color="#6b7280"/></linearGradient><linearGradient id="SVGKHU6KYct" x1="99.5" x2="232.6" y1="30.7" y2="261.4" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#6b7280"/><stop offset=".5" stop-color="#6b7280"/><stop offset="1" stop-color="#4b5563"/></linearGradient><linearGradient id="SVGZtvutewA" x1="34.7" x2="119.2" y1="18.6" y2="165" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#86c3db"/><stop offset=".5" stop-color="#86c3db"/><stop offset="1" stop-color="#5eafcf"/></linearGradient><linearGradient id="SVGOUYaMden" x1="1381.3" x2="1399.5" y1="-1144.7" y2="-1097.4" gradientTransform="rotate(-9 8002.567 8233.063)" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#0b65ed"/><stop offset=".5" stop-color="#0a5ad4"/><stop offset="1" stop-color="#0950bc"/></linearGradient><linearGradient id="SVGnYYdJbFG" x1="1436.7" x2="1454.9" y1="-1137" y2="-1089.7" gradientTransform="rotate(-9 8009.537 8233.037)" href="#SVGOUYaMden"/><linearGradient id="SVGFxZAUheB" x1="1492.1" x2="1510.3" y1="-1129.3" y2="-1082.1" gradientTransform="rotate(-9 8016.566 8233.078)" href="#SVGOUYaMden"/><symbol id="SVGsJRxDb0X" viewBox="0 0 172 172"><path fill="url(#SVGZtvutewA)" stroke="#72b9d5" stroke-linecap="round" stroke-linejoin="round" stroke-width="4" d="M160.6 107.4a84.8 84.8 0 0 1-85.4-84.3A83.3 83.3 0 0 1 78 2A84.7 84.7 0 0 0 2 85.7A84.8 84.8 0 0 0 87.4 170a85.2 85.2 0 0 0 82.6-63.1a88 88 0 0 1-9.4.5Z"><animateTransform additive="sum" attributeName="transform" dur="6s" repeatCount="indefinite" type="rotate" values="-15 86 86; 9 86 86; -15 86 86"/></path></symbol><symbol id="SVGa7dgPttN" viewBox="0 0 200.3 126.1"><path fill="url(#SVGqOTCtbDJ)" stroke="#848b98" stroke-miterlimit="10" d="M.5 93.2a32.4 32.4 0 0 0 32.4 32.4h129.8v-.1l2.3.1a34.8 34.8 0 0 0 6.5-68.9a32.4 32.4 0 0 0-48.5-33a48.6 48.6 0 0 0-88.6 37.1h-1.5A32.4 32.4 0 0 0 .5 93.1Z" stroke-width="1"/></symbol><symbol id="SVGo1fHjXNB" viewBox="0 0 350 222"><path fill="url(#SVGKHU6KYct)" stroke="#5b6472" stroke-miterlimit="10" stroke-width="6" d="m291 107l-2.5.1A83.9 83.9 0 0 0 135.6 43A56 56 0 0 0 51 91a56.6 56.6 0 0 0 .8 9A60 60 0 0 0 63 219l4-.2v.2h224a56 56 0 0 0 0-112Z"/></symbol><symbol id="SVGZLwYnbfk" viewBox="0 0 398 222"><use width="200.3" height="126.1" href="#SVGa7dgPttN" transform="translate(198 27)"><animateTransform additive="sum" attributeName="transform" dur="6s" repeatCount="indefinite" type="translate" values="-9 0; 9 0; -9 0"/></use><use width="350" height="222" href="#SVGo1fHjXNB"><animateTransform additive="sum" attributeName="transform" dur="6s" repeatCount="indefinite" type="translate" values="-18 0; 18 0; -18 0"/></use></symbol><symbol id="SVGiEm7dcBe" viewBox="0 0 398.8 246"><use width="172" height="172" href="#SVGsJRxDb0X"/><use width="398" height="222" href="#SVGZLwYnbfk" transform="translate(.84 24)"/></symbol><symbol id="SVG4jYpjbKi" viewBox="0 0 129 57"><path fill="url(#SVGOUYaMden)" stroke="#0a5ad4" stroke-miterlimit="10" d="M8.5 56.5a8 8 0 0 1-8-8v-40a8 8 0 0 1 16 0v40a8 8 0 0 1-8 8Z" opacity="0" stroke-width="1"><animateTransform id="SVGCFxShKvC" additive="sum" attributeName="transform" begin="0s; x1.end+.33s" dur=".67s" type="translate" values="0 -60; 0 60"/><animate id="SVGSmLlNdMf" attributeName="opacity" begin="0s; y1.end+.33s" dur=".67s" keyTimes="0; .25; 1" values="0; 1; 0"/></path><path fill="url(#SVGnYYdJbFG)" stroke="#0a5ad4" stroke-miterlimit="10" d="M64.5 56.5a8 8 0 0 1-8-8v-40a8 8 0 0 1 16 0v40a8 8 0 0 1-8 8Z" opacity="0" stroke-width="1"><animateTransform id="SVGwqEgsd0M" additive="sum" attributeName="transform" begin=".33s; x2.end+.33s" dur=".67s" type="translate" values="0 -60; 0 60"/><animate id="SVG0HsVRbPu" attributeName="opacity" begin=".33s; y2.end+.33s" dur=".67s" keyTimes="0; .25; 1" values="0; 1; 0"/></path><path fill="url(#SVGFxZAUheB)" stroke="#0a5ad4" stroke-miterlimit="10" d="M120.5 56.5a8 8 0 0 1-8-8v-40a8 8 0 0 1 16 0v40a8 8 0 0 1-8 8Z" opacity="0" stroke-width="1"><animateTransform id="SVG2d2hbc3a" additive="sum" attributeName="transform" begin="-.33s; x3.end+.33s" dur=".67s" type="translate" values="0 -60; 0 60"/><animate id="SVGL0RBhe2i" attributeName="opacity" begin="-.33s; y3.end+.33s" dur=".67s" keyTimes="0; .25; 1" values="0; 1; 0"/></path></symbol></defs><use width="398.8" height="246" href="#SVGiEm7dcBe" transform="translate(68 121)"/><use width="129" height="57" href="#SVG4jYpjbKi" transform="translate(191.5 343.5)"/></svg>`;
			return `<svg xmlns="http://www.w3.org/2000/svg" width="512" height="512" viewBox="0 0 512 512"><rect width="512" height="512" fill="none"/><defs><linearGradient id="SVGqOTCtbDJ" x1="52.7" x2="133.4" y1="9.6" y2="149.3" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#9ca3af"/><stop offset=".5" stop-color="#9ca3af"/><stop offset="1" stop-color="#6b7280"/></linearGradient><linearGradient id="SVGKHU6KYct" x1="99.5" x2="232.6" y1="30.7" y2="261.4" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#6b7280"/><stop offset=".5" stop-color="#6b7280"/><stop offset="1" stop-color="#4b5563"/></linearGradient><linearGradient id="SVGOUYaMden" x1="1381.3" x2="1399.5" y1="-1144.7" y2="-1097.4" gradientTransform="rotate(-9 8002.567 8233.063)" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#0b65ed"/><stop offset=".5" stop-color="#0a5ad4"/><stop offset="1" stop-color="#0950bc"/></linearGradient><linearGradient id="SVGnYYdJbFG" x1="1436.7" x2="1454.9" y1="-1137" y2="-1089.7" gradientTransform="rotate(-9 8009.537 8233.037)" href="#SVGOUYaMden"/><linearGradient id="SVGFxZAUheB" x1="1492.1" x2="1510.3" y1="-1129.3" y2="-1082.1" gradientTransform="rotate(-9 8016.566 8233.078)" href="#SVGOUYaMden"/><linearGradient id="SVG9IEgDxri" x1="78" x2="118" y1="63.4" y2="132.7" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#fbbf24"/><stop offset=".5" stop-color="#fbbf24"/><stop offset="1" stop-color="#f59e0b"/></linearGradient><symbol id="SVGnoI23bPp" viewBox="0 0 196 196"><circle cx="98" cy="98" r="40" fill="url(#SVG9IEgDxri)" stroke="#f8af18" stroke-miterlimit="10" stroke-width="4"/><path fill="none" stroke="#fbbf24" stroke-linecap="round" stroke-miterlimit="10" stroke-width="12" d="M98 31.4V6m0 184v-25.4M145.1 51l18-17.9M33 163l18-17.9M51 51L33 33m130.1 130.1l-18-18M6 98h25.4M190 98h-25.4"><animateTransform additive="sum" attributeName="transform" dur="6s" repeatCount="indefinite" type="rotate" values="0 98 98; 45 98 98"/></path></symbol><symbol id="SVGa7dgPttN" viewBox="0 0 200.3 126.1"><path fill="url(#SVGqOTCtbDJ)" stroke="#848b98" stroke-miterlimit="10" d="M.5 93.2a32.4 32.4 0 0 0 32.4 32.4h129.8v-.1l2.3.1a34.8 34.8 0 0 0 6.5-68.9a32.4 32.4 0 0 0-48.5-33a48.6 48.6 0 0 0-88.6 37.1h-1.5A32.4 32.4 0 0 0 .5 93.1Z" stroke-width="1"/></symbol><symbol id="SVGo1fHjXNB" viewBox="0 0 350 222"><path fill="url(#SVGKHU6KYct)" stroke="#5b6472" stroke-miterlimit="10" stroke-width="6" d="m291 107l-2.5.1A83.9 83.9 0 0 0 135.6 43A56 56 0 0 0 51 91a56.6 56.6 0 0 0 .8 9A60 60 0 0 0 63 219l4-.2v.2h224a56 56 0 0 0 0-112Z"/></symbol><symbol id="SVGZLwYnbfk" viewBox="0 0 398 222"><use width="200.3" height="126.1" href="#SVGa7dgPttN" transform="translate(198 27)"><animateTransform additive="sum" attributeName="transform" dur="6s" repeatCount="indefinite" type="translate" values="-9 0; 9 0; -9 0"/></use><use width="350" height="222" href="#SVGo1fHjXNB"><animateTransform additive="sum" attributeName="transform" dur="6s" repeatCount="indefinite" type="translate" values="-18 0; 18 0; -18 0"/></use></symbol><symbol id="SVG4Xyeed3f" viewBox="0 0 410.8 258"><use width="196" height="196" href="#SVGnoI23bPp"/><use width="398" height="222" href="#SVGZLwYnbfk" transform="translate(12.84 36)"/></symbol><symbol id="SVGbMaCubGp" viewBox="0 0 129 57"><path fill="url(#SVGOUYaMden)" stroke="#0a5ad4" stroke-miterlimit="10" d="M8.5 56.5a8 8 0 0 1-8-8v-40a8 8 0 0 1 16 0v40a8 8 0 0 1-8 8Z" opacity="0" stroke-width="1"><animateTransform id="SVGCFxShKvC" additive="sum" attributeName="transform" begin="0s; x1.end+.33s" dur=".67s" type="translate" values="0 -60; 0 60"/><animate id="SVGSmLlNdMf" attributeName="opacity" begin="0s; y1.end+.33s" dur=".67s" keyTimes="0; .25; 1" values="0; 1; 0"/></path><path fill="url(#SVGnYYdJbFG)" stroke="#0a5ad4" stroke-miterlimit="10" d="M64.5 56.5a8 8 0 0 1-8-8v-40a8 8 0 0 1 16 0v40a8 8 0 0 1-8 8Z" opacity="0" stroke-width="1"><animateTransform id="SVGwqEgsd0M" additive="sum" attributeName="transform" begin=".33s; x2.end+.33s" dur=".67s" type="translate" values="0 -60; 0 60"/><animate id="SVG0HsVRbPu" attributeName="opacity" begin=".33s; y2.end+.33s" dur=".67s" keyTimes="0; .25; 1" values="0; 1; 0"/></path><path fill="url(#SVGFxZAUheB)" stroke="#0a5ad4" stroke-miterlimit="10" d="M120.5 56.5a8 8 0 0 1-8-8v-40a8 8 0 0 1 16 0v40a8 8 0 0 1-8 8Z" opacity="0" stroke-width="1"><animateTransform id="SVG2d2hbc3a" additive="sum" attributeName="transform" begin="-.33s; x3.end+.33s" dur=".67s" type="translate" values="0 -60; 0 60"/><animate id="SVGL0RBhe2i" attributeName="opacity" begin="-.33s; y3.end+.33s" dur=".67s" keyTimes="0; .25; 1" values="0; 1; 0"/></path></symbol></defs><use width="410.8" height="258" href="#SVG4Xyeed3f" transform="translate(56 109)"/><use width="129" height="57" href="#SVGbMaCubGp" transform="translate(191.5 343.5)"/></svg>`;
		}
	
		// Thunderstorm (95-99)
		if(code >= 95){
			if (!isDay) return `<svg xmlns="http://www.w3.org/2000/svg" width="512" height="512" viewBox="0 0 512 512"><rect width="512" height="512" fill="none"/><defs><symbol id="SVGsJRxDb0X" viewBox="0 0 172 172"><path fill="url(#SVGZtvutewA)" stroke="#72b9d5" stroke-linecap="round" stroke-linejoin="round" stroke-width="4" d="M160.6 107.4a84.8 84.8 0 0 1-85.4-84.3A83.3 83.3 0 0 1 78 2A84.7 84.7 0 0 0 2 85.7A84.8 84.8 0 0 0 87.4 170a85.2 85.2 0 0 0 82.6-63.1a88 88 0 0 1-9.4.5Z"><animateTransform additive="sum" attributeName="transform" dur="6s" repeatCount="indefinite" type="rotate" values="-15 86 86; 9 86 86; -15 86 86"/></path></symbol><symbol id="SVGa7dgPttN" viewBox="0 0 200.3 126.1"><path fill="url(#SVGqOTCtbDJ)" stroke="#848b98" stroke-miterlimit="10" d="M.5 93.2a32.4 32.4 0 0 0 32.4 32.4h129.8v-.1l2.3.1a34.8 34.8 0 0 0 6.5-68.9a32.4 32.4 0 0 0-48.5-33a48.6 48.6 0 0 0-88.6 37.1h-1.5A32.4 32.4 0 0 0 .5 93.1Z" stroke-width="1"/></symbol><symbol id="SVGo1fHjXNB" viewBox="0 0 350 222"><path fill="url(#SVGKHU6KYct)" stroke="#5b6472" stroke-miterlimit="10" stroke-width="6" d="m291 107l-2.5.1A83.9 83.9 0 0 0 135.6 43A56 56 0 0 0 51 91a56.6 56.6 0 0 0 .8 9A60 60 0 0 0 63 219l4-.2v.2h224a56 56 0 0 0 0-112Z"/></symbol><symbol id="SVGZLwYnbfk" viewBox="0 0 398 222"><use width="200.3" height="126.1" href="#SVGa7dgPttN" transform="translate(198 27)"><animateTransform additive="sum" attributeName="transform" dur="6s" repeatCount="indefinite" type="translate" values="-9 0; 9 0; -9 0"/></use><use width="350" height="222" href="#SVGo1fHjXNB"><animateTransform additive="sum" attributeName="transform" dur="6s" repeatCount="indefinite" type="translate" values="-18 0; 18 0; -18 0"/></use></symbol><symbol id="SVGiEm7dcBe" viewBox="0 0 398.8 246"><use width="172" height="172" href="#SVGsJRxDb0X"/><use width="398" height="222" href="#SVGZLwYnbfk" transform="translate(.84 24)"/></symbol><symbol id="SVGD00Kwd0A" viewBox="0 0 102.7 186.8"><path fill="url(#SVGvnYDXzed)" stroke="#f6a823" stroke-miterlimit="10" stroke-width="4" d="m34.8 2l-32 96h32l-16 80l80-112h-48l32-64h-48z"><animate id="SVGbxDaaeoE" attributeName="opacity" begin="0s; x1.end+.67s" dur="1.33s" keyTimes="0; .38; .5; .63; .75; .86; .94; 1" values="1; 1; 0; 1; 0; 1; 0; 1"/></path></symbol><linearGradient id="SVGqOTCtbDJ" x1="52.7" x2="133.4" y1="9.6" y2="149.3" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#9ca3af"/><stop offset=".5" stop-color="#9ca3af"/><stop offset="1" stop-color="#6b7280"/></linearGradient><linearGradient id="SVGKHU6KYct" x1="99.5" x2="232.6" y1="30.7" y2="261.4" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#6b7280"/><stop offset=".5" stop-color="#6b7280"/><stop offset="1" stop-color="#4b5563"/></linearGradient><linearGradient id="SVGvnYDXzed" x1="8.7" x2="80.9" y1="17.1" y2="142.1" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#f7b23b"/><stop offset=".5" stop-color="#f7b23b"/><stop offset="1" stop-color="#f59e0b"/></linearGradient><linearGradient id="SVGZtvutewA" x1="34.7" x2="119.2" y1="18.6" y2="165" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#86c3db"/><stop offset=".5" stop-color="#86c3db"/><stop offset="1" stop-color="#5eafcf"/></linearGradient></defs><use width="398.8" height="246" href="#SVGiEm7dcBe" transform="translate(68 121)"/><use width="102.7" height="186.7" href="#SVGD00Kwd0A" transform="translate(205.23 291)"/></svg>`;
			return `<svg xmlns="http://www.w3.org/2000/svg" width="512" height="512" viewBox="0 0 512 512"><rect width="512" height="512" fill="none"/><defs><symbol id="SVGnoI23bPp" viewBox="0 0 196 196"><circle cx="98" cy="98" r="40" fill="url(#SVG9IEgDxri)" stroke="#f8af18" stroke-miterlimit="10" stroke-width="4"/><path fill="none" stroke="#fbbf24" stroke-linecap="round" stroke-miterlimit="10" stroke-width="12" d="M98 31.4V6m0 184v-25.4M145.1 51l18-17.9M33 163l18-17.9M51 51L33 33m130.1 130.1l-18-18M6 98h25.4M190 98h-25.4"><animateTransform additive="sum" attributeName="transform" dur="6s" repeatCount="indefinite" type="rotate" values="0 98 98; 45 98 98"/></path></symbol><symbol id="SVGa7dgPttN" viewBox="0 0 200.3 126.1"><path fill="url(#SVGqOTCtbDJ)" stroke="#848b98" stroke-miterlimit="10" d="M.5 93.2a32.4 32.4 0 0 0 32.4 32.4h129.8v-.1l2.3.1a34.8 34.8 0 0 0 6.5-68.9a32.4 32.4 0 0 0-48.5-33a48.6 48.6 0 0 0-88.6 37.1h-1.5A32.4 32.4 0 0 0 .5 93.1Z" stroke-width="1"/></symbol><symbol id="SVGo1fHjXNB" viewBox="0 0 350 222"><path fill="url(#SVGKHU6KYct)" stroke="#5b6472" stroke-miterlimit="10" stroke-width="6" d="m291 107l-2.5.1A83.9 83.9 0 0 0 135.6 43A56 56 0 0 0 51 91a56.6 56.6 0 0 0 .8 9A60 60 0 0 0 63 219l4-.2v.2h224a56 56 0 0 0 0-112Z"/></symbol><symbol id="SVGZLwYnbfk" viewBox="0 0 398 222"><use width="200.3" height="126.1" href="#SVGa7dgPttN" transform="translate(198 27)"><animateTransform additive="sum" attributeName="transform" dur="6s" repeatCount="indefinite" type="translate" values="-9 0; 9 0; -9 0"/></use><use width="350" height="222" href="#SVGo1fHjXNB"><animateTransform additive="sum" attributeName="transform" dur="6s" repeatCount="indefinite" type="translate" values="-18 0; 18 0; -18 0"/></use></symbol><symbol id="SVG4Xyeed3f" viewBox="0 0 410.8 258"><use width="196" height="196" href="#SVGnoI23bPp"/><use width="398" height="222" href="#SVGZLwYnbfk" transform="translate(12.84 36)"/></symbol><symbol id="SVGD00Kwd0A" viewBox="0 0 102.7 186.8"><path fill="url(#SVGvnYDXzed)" stroke="#f6a823" stroke-miterlimit="10" stroke-width="4" d="m34.8 2l-32 96h32l-16 80l80-112h-48l32-64h-48z"><animate id="SVGbxDaaeoE" attributeName="opacity" begin="0s; x1.end+.67s" dur="1.33s" keyTimes="0; .38; .5; .63; .75; .86; .94; 1" values="1; 1; 0; 1; 0; 1; 0; 1"/></path></symbol><linearGradient id="SVGqOTCtbDJ" x1="52.7" x2="133.4" y1="9.6" y2="149.3" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#9ca3af"/><stop offset=".5" stop-color="#9ca3af"/><stop offset="1" stop-color="#6b7280"/></linearGradient><linearGradient id="SVGKHU6KYct" x1="99.5" x2="232.6" y1="30.7" y2="261.4" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#6b7280"/><stop offset=".5" stop-color="#6b7280"/><stop offset="1" stop-color="#4b5563"/></linearGradient><linearGradient id="SVGvnYDXzed" x1="8.7" x2="80.9" y1="17.1" y2="142.1" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#f7b23b"/><stop offset=".5" stop-color="#f7b23b"/><stop offset="1" stop-color="#f59e0b"/></linearGradient><linearGradient id="SVG9IEgDxri" x1="78" x2="118" y1="63.4" y2="132.7" gradientUnits="userSpaceOnUse"><stop offset="0" stop-color="#fbbf24"/><stop offset=".5" stop-color="#fbbf24"/><stop offset="1" stop-color="#f59e0b"/></linearGradient></defs><use width="410.8" height="258" href="#SVG4Xyeed3f" transform="translate(56 109)"/><use width="102.7" height="186.7" href="#SVGD00Kwd0A" transform="translate(205.23 291)"/></svg>`;
		}
	
		// Default: (Unknown)
			return `<svg xmlns="http://www.w3.org/2000/svg" width="512" height="512" viewBox="0 0 512 512"><rect width="512" height="512" fill="none"/><defs><symbol id="SVG0NOCgbUl" viewBox="0 0 304 96"><circle cx="152" cy="16" r="16" fill="#f8af18"><animateTransform attributeName="transform" begin="-0.33s" calcMode="spline" dur="3s" keySplines=".42, 0, .58, 1; .42, 0, .58, 1" repeatCount="indefinite" type="translate" values="0 -30; 0 30; 0 -30"/></circle><circle cx="200" cy="72" r="21.3" fill="#f8af18"><animateTransform attributeName="transform" begin="-1.17s" calcMode="spline" dur="3s" keySplines=".42, 0, .58, 1; .42, 0, .58, 1" repeatCount="indefinite" type="translate" values="0 -30; 0 30; 0 -30"/></circle><circle cx="104" cy="72" r="21.3" fill="#f8af18"><animateTransform attributeName="transform" begin="-1s" calcMode="spline" dur="3s" keySplines=".42, 0, .58, 1; .42, 0, .58, 1" repeatCount="indefinite" type="translate" values="0 -30; 0 30; 0 -30"/></circle><circle cx="16" cy="80" r="16" fill="#f8af18"><animateTransform attributeName="transform" begin="-.67s" calcMode="spline" dur="3s" keySplines=".42, 0, .58, 1; .42, 0, .58, 1" repeatCount="indefinite" type="translate" values="0 -30; 0 30; 0 -30"/></circle><circle cx="288" cy="80" r="16" fill="#f8af18"><animateTransform attributeName="transform" begin="-1.5s" calcMode="spline" dur="3s" keySplines=".42, 0, .58, 1; .42, 0, .58, 1" repeatCount="indefinite" type="translate" values="0 -30; 0 30; 0 -30"/></circle><circle cx="232" cy="24" r="10.7" fill="#f8af18"><animateTransform attributeName="transform" begin="-1.33s" calcMode="spline" dur="3s" keySplines=".42, 0, .58, 1; .42, 0, .58, 1" repeatCount="indefinite" type="translate" values="0 -30; 0 30; 0 -30"/></circle><circle cx="72" cy="24" r="10.7" fill="#f8af18"><animateTransform attributeName="transform" begin="-.83s" calcMode="spline" dur="3s" keySplines=".42, 0, .58, 1; .42, 0, .58, 1" repeatCount="indefinite" type="translate" values="0 -30; 0 30; 0 -30"/></circle></symbol></defs><use width="304" height="96" href="#SVG0NOCgbUl" transform="translate(104 208)"/></svg>`;
	
	}
})();
</script>