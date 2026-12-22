<?php 
/**
 * Health Check
 *
 * Displays the status and health check of your installation	
 *
 * @package GetSimple
 * @subpackage Support
 */

// Setup inclusions
$load['plugin'] = true;

// Include common.php
include('inc/common.php');
login_cookie_check();
$php_modules = get_loaded_extensions();

# Storage engine migration actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['gs_storage_action'])) {
	if (!defined('GSNOCSRF') || GSNOCSRF == false) {
		$nonce = isset($_POST['nonce']) ? $_POST['nonce'] : '';
		if (!check_nonce($nonce, 'gs_storage', 'health-check.php')) {
			die('CSRF detected!');
		}
	}
	$action = $_POST['gs_storage_action'];
	if ($action === 'to_sqlite') {
		$res = gs_storage_migrate_to_sqlite();
		if (!empty($res['ok'])) {
			$q = 'storage_migrated=1&files=' . (int) $res['files'];
			if (!empty($res['archive'])) $q .= '&archive=' . urlencode($res['archive']);
			redirect('health-check.php?' . $q);
		} else {
			redirect('health-check.php?storage_error=' . urlencode($res['error']));
		}
	} elseif ($action === 'to_xml') {
		$res = gs_storage_migrate_to_xml();
		if (!empty($res['ok'])) {
			redirect('health-check.php?storage_reverted=1&files=' . (int) $res['files']);
		} else {
			redirect('health-check.php?storage_error=' . urlencode($res['error']));
		}
	}
}

get_template('header', cl($SITENAME).' &raquo; '.i18n_r('SUPPORT').' &raquo; '.i18n_r('WEB_HEALTH_CHECK')); 

?>

<?php include('template/include-nav.php'); ?>

<div class="bodycontent clearfix">

	<div id="maincontent">
		<div class="main">
			<h3><?php echo $site_full_name; ?></h3>
			<table class="highlight healthcheck">
				<?php

				// check to see if there is a core update needed
				try {
					if (function_exists('curl_init')) {
						$ch = curl_init();
						curl_setopt($ch, CURLOPT_URL, 'https://getsimplecms-ce.github.io/upgrade.json');
						curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
						curl_setopt($ch, CURLOPT_TIMEOUT, 5); // 5 second timeout
						curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3); // 3 second connection timeout
						$db = curl_exec($ch);
						if (PHP_VERSION_ID < 80000) {
							curl_close($ch);
						}
					} else {
						// Fall back to file_get_contents if cURL not available
						$context = stream_context_create([
							'http' => [
								'timeout' => 5 // 5 second timeout
							]
						]);
						$db = @file_get_contents('https://getsimplecms-ce.github.io/upgrade.json', false, $context);
					}
					
					if ($db !== false) {
						$jsondb = json_decode($db);
						$updateAvailable = false;
						$latestVersion = '';
						
						if (!is_array($jsondb) && !is_object($jsondb)) {
							// invalid JSON, or an HTML error page came back
							throw new Exception('Invalid upgrade data');
						}
						
						foreach ($jsondb as $key => $value) {
							if (isset($value->version) && version_compare($value->version, $site_version_no, '>')) {
								$updateAvailable = true;
								$latestVersion = $value->version;
								break;
							}
						}
						
						if ($updateAvailable) {
							$ver = '<span class="ERRmsg" ><b>'.$site_version_no.'</b><br /> '. i18n_r('UPG_NEEDED').' (<b>'.$latestVersion.'</b>)<br /><a href="https://github.com/GetSimpleCMS-CE/update-GetSimpleCMS-CE/tree/main" target="_blank">'. i18n_r('DOWNLOAD').'</a></span> '. i18n_r('OR').' <a href="load.php?id=UpdateCE" style="text-decoration:none;font-weight:600!important;color:darkorange;">'.i18n_r('UpdateCE/lang_Update_Now').' <svg xmlns="http://www.w3.org/2000/svg" style="vertical-align:middle" width="1.2em" height="1.2em" viewBox="0 0 24 24"><rect width="24" height="24" fill="none"/><path fill="none" stroke="currentColor" stroke-width="2" d="M1.75 16.002C3.353 20.098 7.338 23 12 23c6.075 0 11-4.925 11-11m-.75-4.002C20.649 3.901 16.663 1 12 1C5.925 1 1 5.925 1 12m8 4H1v8M23 0v8h-8"/></svg></a>';
						} else {
							$ver = '<span class="OKmsg" ><b>'.$site_version_no.'</b><br />'. i18n_r('LATEST_VERSION').'</span>';
						}
					} else {
						$ver = '<span class="WARNmsg" ><b>'.$site_version_no.'</b><br />'. i18n_r('CANNOT_CHECK').'<br /><a href="https://github.com/GetSimpleCMS-CE/GetSimpleCMS-CE/releases/latest" target="_blank">'. i18n_r('DOWNLOAD').'</a></span>';
					}
				} catch (Exception $e) {
					$ver = '<span class="WARNmsg" ><b>'.$site_version_no.'</b><br />'. i18n_r('CANNOT_CHECK').'<br /><a href="https://github.com/GetSimpleCMS-CE/GetSimpleCMS-CE/releases/latest" target="_blank">'. i18n_r('DOWNLOAD').'</a></span>';
				}
				?>
				<tr>
					<td style="width:445px;" ><?php echo $site_full_name; ?> <?php i18n('VERSION');?></td><td><?php echo $ver; ?></td>
				</tr>
				<?php 
				if(defined('GSADMIN') && GSADMIN!='admin') echo '<tr><td>GSADMIN</td><td><span class="hint">'.GSADMIN.'</span></td></tr>'; 

				if(defined('GSLOGINSALT') && GSLOGINSALT!='') echo '<tr><td>GSLOGINSALT</td><td><span class="hint">'. i18n_r('YES').'</span></td></tr>'; 
				else echo '<tr><td>GSLOGINSALT</td><td><span class="hint">'. i18n_r('NO').'</span></td></tr>'; 

				if(defined('GSUSECUSTOMSALT') && GSUSECUSTOMSALT!='') echo '<tr><td>GSUSECUSTOMSALT</td><td><span class="hint">'. i18n_r('YES').'</span></td></tr>'; 
				else echo '<tr><td>GSUSECUSTOMSALT</td><td><span class="hint">'. i18n_r('NO').'</span></td></tr>';				 
				?>
			</table>

			<h3><?php i18n('SERVER_SETUP');?></h3>
			<table class="highlight healthcheck">
				<tr><td style="width:445px;" >
				<?php

					if (version_compare(PHP_VERSION, "7.2", "<")) {
						echo 'PHP '.i18n_r('VERSION').'</td><td><span class="ERRmsg" ><b>'. PHP_VERSION.'</b> - PHP 7.2 '.i18n_r('OR_GREATER_REQ').' - '.i18n_r('ERROR').'</span></td></tr>';
					} else {
						echo 'PHP '.i18n_r('VERSION').'</td><td><span class="OKmsg" ><b>'. PHP_VERSION.'</b> - '.i18n_r('OK').'</span></td></tr>';
					}

					if  (in_arrayi('curl', $php_modules) && function_exists('curl_init') && function_exists('curl_exec')) {
						echo '<tr><td>cURL Module</td><td><span class="OKmsg" >'.i18n_r('INSTALLED').' - '.i18n_r('OK').'</span></td></tr>';
					} else{
						echo '<tr><td>cURL Module</td><td><span class="WARNmsg" >'.i18n_r('NOT_INSTALLED').' - '.i18n_r('WARNING').'</span></td></tr>';
					}
					if  (in_arrayi('gd', $php_modules) ) {
						echo '<tr><td>GD Library</td><td><span class="OKmsg" >'.i18n_r('INSTALLED').' - '.i18n_r('OK').'</span></td></tr>';
					} else{
						echo '<tr><td>GD Library</td><td><span class="WARNmsg" >'.i18n_r('NOT_INSTALLED').' - '.i18n_r('WARNING').'</span></td></tr>';
					}
					if  (in_arrayi('zip', $php_modules) ) {
						echo '<tr><td>ZipArchive</td><td><span class="OKmsg" >'.i18n_r('INSTALLED').' - '.i18n_r('OK').'</span></td></tr>';
					} else{
						echo '<tr><td>ZipArchive</td><td><span class="WARNmsg" >'.i18n_r('NOT_INSTALLED').' - '.i18n_r('WARNING').'</span></td></tr>';
					}
					if (! in_arrayi('SimpleXML', $php_modules) ) {
						echo '<tr><td>SimpleXML Module</td><td><span class="ERRmsg" >'.i18n_r('NOT_INSTALLED').' - '.i18n_r('ERROR').'</span></td></tr>';
					} else {
						echo '<tr><td>SimpleXML Module</td><td><span class="OKmsg" >'.i18n_r('INSTALLED').' - '.i18n_r('OK').'</span></td></tr>';
					}
					if (!function_exists('chmod') ) {
						echo '<tr><td>chmod</td><td><span class="ERRmsg" >'.i18n_r('NOT_INSTALLED').' - '.i18n_r('ERROR').'</span></td></tr>';
					} else {
						echo '<tr><td>chmod</td><td><span class="OKmsg" >chmod - '.i18n_r('OK').'</span></td></tr>';
					}

					if (server_is_apache()) {
						echo '<tr><td>Apache Web Server</td><td><span class="OKmsg" >'.$_SERVER['SERVER_SOFTWARE'].' - '.i18n_r('OK').'</span></td></tr>';
						if ( function_exists('apache_get_modules') ) {
							if(! in_arrayi('mod_rewrite',apache_get_modules())) {
								echo '<tr><td>Apache Mod Rewrite</td><td><span class="WARNmsg" >'.i18n_r('NOT_INSTALLED').' - '.i18n_r('WARNING').'</span></td></tr>';
							} else {
								echo '<tr><td>Apache Mod Rewrite</td><td><span class="OKmsg" >'.i18n_r('INSTALLED').' - '.i18n_r('OK').'</span></td></tr>';
							}
						} else {
							echo '<tr><td>Apache Mod Rewrite</td><td><span class="OKmsg" >'.i18n_r('INSTALLED').' - '.i18n_r('OK').'</span></td></tr>';
						}
					} else {
						if (!defined('GSNOAPACHECHECK') || GSNOAPACHECHECK == false) {
							echo '<tr><td>Apache web server</td><td><span class="WARNmsg" >'.$_SERVER['SERVER_SOFTWARE'].' - <b>'.i18n_r('WARNING').'</b></span></td></tr>';
						}
					}
					
					if (!extension_loaded('sqlite3') || !class_exists('SQLite3')) {
						echo '<tr><td>SQLite3</td><td><span class="WARNmsg" >'.i18n_r('NOT_INSTALLED').'</span></td></tr>';
					} else {
						echo '<tr><td>SQLite3</td><td><span class="OKmsg" >'.i18n_r('INSTALLED').' - '.i18n_r('OK').'</span></td></tr>';
					}

				$disabled_funcs = ini_get('disable_functions');
				if(!empty($disabled_funcs)) echo '<tr><td colspan=2>PHP disable_functions<span class="WARNmsg"> ' . $disabled_funcs . '</span></td></tr>';
	?>
			</table>
			<p class="hint"><?php echo sprintf(i18n_r('REQS_MORE_INFO'), "https://github.com/GetSimpleCMS-CE/GetSimpleCMS-CE/wiki/Server-Requirements"); ?></p>

			<h3>Storage engine</h3>
			<table class="highlight healthcheck">
				<?php if (isset($_GET['storage_migrated'])): ?>
					<tr><td colspan="2"><span class="OKmsg">Data migrated to SQLite: <?php echo (int) $_GET['files']; ?> files.<?php if (!empty($_GET['archive'])): ?> Backup archive: <code><?php echo htmlspecialchars($_GET['archive'], ENT_QUOTES, 'UTF-8'); ?></code><?php endif; ?></span></td></tr>
				<?php elseif (isset($_GET['storage_reverted'])): ?>
					<tr><td colspan="2"><span class="OKmsg">Data exported back to XML files: <?php echo (int) $_GET['files']; ?> files.</span></td></tr>
				<?php elseif (isset($_GET['storage_error'])): ?>
					<tr><td colspan="2"><span class="ERRmsg"><?php echo htmlspecialchars($_GET['storage_error'], ENT_QUOTES, 'UTF-8'); ?></span></td></tr>
				<?php endif; ?>
				<tr>
					<td style="width:380px;">Active engine</td>
					<td><b><?php echo gs_storage_engine() === 'sqlite' ? 'SQLite' : 'XML files'; ?></b>
					<?php if (gs_storage_engine() === 'sqlite'): ?> - <code>data/gsdata.sqlite</code><?php endif; ?></td>
				</tr>
				<tr>
					<td>SQLite3 extension</td>
					<td><?php echo gs_storage_sqlite_available() ? '<span class="OKmsg">Installed - OK</span>' : '<span class="WARNmsg">Not installed</span>'; ?></td>
				</tr>
				<tr>
					<td>Storage action</td>
					<td>
						<?php if (gs_storage_engine() === 'xml'): ?>
							<?php if (gs_storage_sqlite_available()): ?>
								<form method="post" action="health-check.php" style="margin:0;" onsubmit="return confirm('Migrate all XML data and plugin data to SQLite? A backup archive of the migrated files will be created first.');">
									<input type="hidden" name="gs_storage_action" value="to_sqlite" />
									<input type="hidden" name="nonce" value="<?php echo get_nonce('gs_storage', 'health-check.php'); ?>" />
									<button type="submit" class="submit">Migrate to SQLite</button>
								</form>
							<?php else: ?>
								<span class="WARNmsg">SQLite3 extension is required to migrate.</span>
							<?php endif; ?>
						<?php else: ?>
							<form method="post" action="health-check.php" style="margin:0;" onsubmit="return confirm('Export all SQLite data back to XML files and switch to XML storage?');">
								<input type="hidden" name="gs_storage_action" value="to_xml" />
								<input type="hidden" name="nonce" value="<?php echo get_nonce('gs_storage', 'health-check.php'); ?>" />
								<button type="submit" class="submit">Export back to XML</button>
							</form>
						<?php endif; ?>
					</td>
				</tr>
			</table>

			<h3><?php i18n('DATA_FILE_CHECK');?></h3>
			<table class="highlight healthcheck">
				<?php 
						$path = GSDATAPAGESPATH;
						$data = getFiles($path);
						sort($data);
						foreach($data as $file) {
							if( isFile($file, $path) ) {
								echo '<tr><td style="width:445px;" >/data/pages/' . $file .'</td><td>' . valid_xml($path . $file) .'</td></tr>';
							}							
						}

						$path = GSDATAOTHERPATH;
						$data = getFiles($path);
						sort($data);
						foreach($data as $file) {
							if( isFile($file, $path) ) {
								echo '<tr><td>/data/other/' . $file .'</td><td>' . valid_xml($path . $file) .'</td></tr>';
							}							
						}

						$path = GSDATAOTHERPATH.'logs/';
						$data = getFiles($path);
						sort($data);
						foreach($data as $file) {
							if( isFile($file, $path, '.log') ) {
								echo '<tr><td>/data/other/logs/' . $file .'</td><td>' . valid_xml($path . $file) .'</td></tr>';
							}							
						}

						$path = GSUSERSPATH;
						$data = getFiles($path);
						sort($data);
						foreach($data as $file) {
							if( isFile($file, $path) ) {
								echo '<tr><td>/backups/users/' . $file .'</td><td>' . valid_xml($path . $file) .'</td></tr>';
							}							
						}
				?>
			</table>

			<h3><?php i18n('DIR_PERMISSIONS');?></h3>
			<table class="highlight healthcheck">
				<?php $me = check_perms(GSDATAOTHERPATH.'plugins.xml'); ?><tr><td><?php i18n('FILE_NAME'); ?>: /data/other/plugins.xml</td><td><?php if( $me >= '0644' ) { echo '<span class="OKmsg" >'. $me .' '.i18n_r('WRITABLE').' - '.i18n_r('OK').'</span>'; } else { echo '<span class="ERRmsg" >'. $me .' '.i18n_r('NOT_WRITABLE').' - '.i18n_r('ERROR').'!</span>'; } ?></td></tr>			
				<?php $me = check_perms(GSDATAPAGESPATH); ?><tr><td style="width:445px;" >/data/pages/</td><td><?php if( $me >= '0755' ) { echo '<span class="OKmsg" >'. $me .' '.i18n_r('WRITABLE').' - '.i18n_r('OK').'</span>'; } else { echo '<span class="ERRmsg" >'. $me .' '.i18n_r('NOT_WRITABLE').' - '.i18n_r('ERROR').'!</span>'; } ?></td></tr>
				<?php $me = check_perms(GSDATAOTHERPATH); ?><tr><td>/data/other/</td><td><?php if( $me >= '0755' ) { echo '<span class="OKmsg" >'. $me .' '.i18n_r('WRITABLE').' - '.i18n_r('OK').'</span>'; } else { echo '<span class="ERRmsg" >'. $me .' '.i18n_r('NOT_WRITABLE').' - '.i18n_r('ERROR').'!</span>'; } ?></td></tr>
				<?php $me = check_perms(GSDATAOTHERPATH.'logs/'); ?><tr><td>/data/other/logs/</td><td><?php if( $me >= '0755' ) { echo '<span class="OKmsg" >'. $me .' '.i18n_r('WRITABLE').' - '.i18n_r('OK').'</span>'; } else { echo '<span class="ERRmsg" >'. $me .' '.i18n_r('NOT_WRITABLE').' - '.i18n_r('ERROR').'!</span>'; } ?></td></tr>
				<?php $me = check_perms(GSTHUMBNAILPATH); ?><tr><td>/data/thumbs/</td><td><?php if( $me >= '0755' ) { echo '<span class="OKmsg" >'. $me .' '.i18n_r('WRITABLE').' - '.i18n_r('OK').'</span>'; } else { echo '<span class="ERRmsg" >'. $me .' '.i18n_r('NOT_WRITABLE').' - '.i18n_r('ERROR').'!</span>'; } ?></td></tr>
				<?php $me = check_perms(GSDATAUPLOADPATH); ?><tr><td>/data/uploads/</td><td><?php if( $me >= '0755' ) { echo '<span class="OKmsg" >'. $me .' '.i18n_r('WRITABLE').' - '.i18n_r('OK').'</span>'; } else { echo '<span class="ERRmsg" >'. $me .' '.i18n_r('NOT_WRITABLE').' - '.i18n_r('ERROR').'!</span>'; } ?></td></tr>
				<?php $me = check_perms(GSUSERSPATH); ?><tr><td>/data/users/</td><td><?php if( $me >= '0755' ) { echo '<span class="OKmsg" >'. $me .' '.i18n_r('WRITABLE').' - '.i18n_r('OK').'</span>'; } else { echo '<span class="ERRmsg" >'. $me .' '.i18n_r('NOT_WRITABLE').' - '.i18n_r('ERROR').'!</span>'; } ?></td></tr>
				<?php $me = check_perms(GSCACHEPATH); ?><tr><td>/data/cache/</td><td><?php if( $me >= '0755' ) { echo '<span class="OKmsg" >'. $me .' '.i18n_r('WRITABLE').' - '.i18n_r('OK').'</span>'; } else { echo '<span class="ERRmsg" >'. $me .' '.i18n_r('NOT_WRITABLE').' - '.i18n_r('ERROR').'!</span>'; } ?></td></tr>
				<?php $me = check_perms(GSBACKUPSPATH.'zip/'); ?><tr><td>/backups/zip/</td><td><?php if( $me >= '0755' ) { echo '<span class="OKmsg" >'. $me .' '.i18n_r('WRITABLE').' - '.i18n_r('OK').'</span>'; } else { echo '<span class="ERRmsg" >'. $me .' '.i18n_r('NOT_WRITABLE').' - '.i18n_r('ERROR').'!</span>'; } ?></td></tr>
				<?php $me = check_perms(GSBACKUPSPATH.'pages/'); ?><tr><td>/backups/pages/</td><td><?php if( $me >= '0755' ) { echo '<span class="OKmsg" >'. $me .' '.i18n_r('WRITABLE').' - '.i18n_r('OK').'</span>'; } else { echo '<span class="ERRmsg" >'. $me .' '.i18n_r('NOT_WRITABLE').' - '.i18n_r('ERROR').'!</span>'; } ?></td></tr>
				<?php $me = check_perms(GSBACKUPSPATH.'other/'); ?><tr><td>/backups/other/</td><td><?php if( $me >= '0755' ) { echo '<span class="OKmsg" >'. $me .' '.i18n_r('WRITABLE').' - '.i18n_r('OK').'</span>'; } else { echo '<span class="ERRmsg" >'. $me .' '.i18n_r('NOT_WRITABLE').' - '.i18n_r('ERROR').'!</span>'; } ?></td></tr>
				<?php $me = check_perms(GSBACKUSERSPATH); ?><tr><td>/backups/users/</td><td><?php if( $me >= '0755' ) { echo '<span class="OKmsg" >'. $me .' '.i18n_r('WRITABLE').' - '.i18n_r('OK').'</span>'; } else { echo '<span class="ERRmsg" >'. $me .' '.i18n_r('NOT_WRITABLE').' - '.i18n_r('ERROR').'!</span>'; } ?></td></tr>
			</table>


			<h3><?php echo sprintf(i18n_r('EXISTANCE'), '.htaccess');?></h3>
			<table class="highlight healthcheck">
				<tr><td style="width:445px;" >/data/</td><td> 
				<?php	
					$file = GSDATAPATH.".htaccess";
					if (! file_exists($file)) {
						copy (GSADMININCPATH.'tmp/tmp.deny.htaccess', $file);
					} 
					if (! file_exists($file)) {
						echo '<span class="WARNmsg" >'.i18n_r('MISSING_FILE').' - '.i18n_r('WARNING').'</span>';
					} else {
						$res = file_get_contents($file);
						if ( !strstr($res, 'Deny from all')) {
							echo '<span class="WARNmsg" >'.i18n_r('BAD_FILE').' - '.i18n_r('WARNING').'</span>';
						} else {
							echo '<span class="OKmsg" >'.i18n_r('GOOD_D_FILE').' - '.i18n_r('OK').'</span>';
						}
					}
				?>
			</td></tr>

				<tr><td>/data/uploads/</td><td>
				<?php	
					$file = GSDATAUPLOADPATH.".htaccess";
					if (! file_exists($file)) {
						copy (GSADMININCPATH.'tmp/tmp.allow.htaccess', $file);
					} 
					if (! file_exists($file)) {
						echo ' <span class="WARNmsg" >'.i18n_r('MISSING_FILE').' - '.i18n_r('WARNING').'</span>';
					} else {
						$res = file_get_contents($file);
						if ( !strstr($res, 'Allow from all')) {
							echo ' <span class="WARNmsg" >'.i18n_r('BAD_FILE').' - '.i18n_r('WARNING').'</span>';
						} else {
							echo ' <span class="OKmsg" >'.i18n_r('GOOD_A_FILE').' - '.i18n_r('OK').'</span>';
						}
					}
				?>
				</td></tr>

				<tr><td>/data/users/</td><td>
				<?php	
					$file = GSUSERSPATH.".htaccess";
					if (! file_exists($file)) {
						copy (GSADMININCPATH.'tmp/tmp.deny.htaccess', $file);
					} 
					if (! file_exists($file)) {
						echo '<span class="WARNmsg" >'.i18n_r('MISSING_FILE').' - '.i18n_r('WARNING').'</span>';
					} else {
						$res = file_get_contents($file);
						if ( !strstr($res, 'Deny from all')) {
							echo '<span class="WARNmsg" >'.i18n_r('BAD_FILE').' - '.i18n_r('WARNING').'</span>';
						} else {
							echo '<span class="OKmsg" >'.i18n_r('GOOD_D_FILE').' - '.i18n_r('OK').'</span>';
						}
					}
				?>
				</td></tr>

				<tr><td>/data/cache/</td><td>
				<?php	
					$file = GSCACHEPATH.".htaccess";
					if (! file_exists($file)) {
						copy (GSADMININCPATH.'tmp/tmp.deny.htaccess', $file);
					} 
					if (! file_exists($file)) {
						echo '<span class="WARNmsg" >'.i18n_r('MISSING_FILE').' - '.i18n_r('WARNING').'</span>';
					} else {
						$res = file_get_contents($file);
						if ( !strstr($res, 'Deny from all')) {
							echo '<span class="WARNmsg" >'.i18n_r('BAD_FILE').' - '.i18n_r('WARNING').'</span>';
						} else {
							echo '<span class="OKmsg" >'.i18n_r('GOOD_D_FILE').' - '.i18n_r('OK').'</span>';
						}
					}
				?>
				</td></tr>

				<tr><td>/data/thumbs/</td><td> 
				<?php	
					$file = GSTHUMBNAILPATH.".htaccess";
					if (! file_exists($file)) {
						copy (GSADMININCPATH.'tmp/tmp.allow.htaccess', $file);
					} 
					if (! file_exists($file)) {
						echo ' <span class="WARNmsg" >'.i18n_r('MISSING_FILE').' - '.i18n_r('WARNING').'</span>';
					} else {
						$res = file_get_contents($file);
						if ( !strstr($res, 'Allow from all')) {
							echo ' <span class="WARNmsg" >'.i18n_r('BAD_FILE').' - '.i18n_r('WARNING').'</span>';
						} else {
							echo ' <span class="OKmsg" >'.i18n_r('GOOD_A_FILE').' - '.i18n_r('OK').'</span>';
						}
					}
				?>
				</td></tr>

				<tr><td>/data/pages/</td><td>
				<?php	
					$file = GSDATAPAGESPATH.".htaccess";
					if (! file_exists($file)) {
						copy (GSADMININCPATH.'tmp/tmp.deny.htaccess', $file);
					} 
					if (! file_exists($file)) {
						echo ' <span class="WARNmsg" >'.i18n_r('MISSING_FILE').' - '.i18n_r('WARNING').'</span>';
					} else {
						$res = file_get_contents($file);
						if ( !strstr($res, 'Deny from all')) {
							echo ' <span class="WARNmsg" >'.i18n_r('BAD_FILE').' - '.i18n_r('WARNING').'</span>';
						} else {
							echo ' <span class="OKmsg" >'.i18n_r('GOOD_D_FILE').' - '.i18n_r('OK').'</span>';
						}
					}
				?>
				</td></tr>

				<tr><td>/plugins/</td><td>
				<?php	
					$file = GSPLUGINPATH.".htaccess";
					if (! file_exists($file)) {
						copy (GSADMININCPATH.'tmp/tmp.deny.htaccess', $file);
					} 
					if (! file_exists($file)) {
						echo ' <span class="WARNmsg" >'.i18n_r('MISSING_FILE').' - '.i18n_r('WARNING').'</span>';
					} else {
						$res = file_get_contents($file);
						if ( !strstr($res, 'Deny from all')) {
							echo ' <span class="WARNmsg" >'.i18n_r('BAD_FILE').' - '.i18n_r('WARNING').'</span>';
						} else {
							echo ' <span class="OKmsg" >'.i18n_r('GOOD_D_FILE').' - '.i18n_r('OK').'</span>';
						}
					}
				?>
				</td></tr>

				<tr><td>/data/other/</td><td> 
				<?php	
					$file = GSDATAOTHERPATH.".htaccess";
					if (! file_exists($file)) {
						copy (GSADMININCPATH.'tmp/tmp.deny.htaccess', $file);
					} 
					if (! file_exists($file)) {
						echo ' <span class="WARNmsg" >'.i18n_r('MISSING_FILE').' - '.i18n_r('WARNING').'</span>';
					} else {
						$res = file_get_contents($file);
						if ( !strstr($res, 'Deny from all')) {
							echo ' <span class="WARNmsg" >'.i18n_r('BAD_FILE').' - '.i18n_r('WARNING').'</span>';
						} else {
							echo ' <span class="OKmsg" >'.i18n_r('GOOD_D_FILE').' - '.i18n_r('OK').'</span>';
						}
					}
				?>
				</td></tr>

				<tr><td>/data/other/logs/</td><td>
				<?php	
					$file = GSDATAOTHERPATH."logs/.htaccess";
					if (! file_exists($file)) {
						copy (GSADMININCPATH.'tmp/tmp.deny.htaccess', $file);
					} 
					if (! file_exists($file)) {
						echo ' <span class="WARNmsg" >'.i18n_r('MISSING_FILE').' - '.i18n_r('WARNING').'</span>';
					} else {
						$res = file_get_contents($file);
						if ( !strstr($res, 'Deny from all')) {
							echo ' <span class="WARNmsg" >'.i18n_r('BAD_FILE').' - '.i18n_r('WARNING').'</span>';
						} else {
							echo ' <span class="OKmsg" >'.i18n_r('GOOD_D_FILE').' - '.i18n_r('OK').'</span>';
						}
					}
				?>
				</td></tr>

				<tr><td>/theme/</td><td>
				<?php	
					$file = GSTHEMESPATH.".htaccess";
					if (file_exists($file)) {
						unlink($file);
					} 
					if (file_exists($file)) {
						echo ' <span class="ERRmsg" >'.i18n_r('CANNOT_DEL_FILE').' - '.i18n_r('ERROR').'</span>';
					} else {
						echo ' <span class="OKmsg" >'.i18n_r('NO_FILE').' - '.i18n_r('OK').'</span>';
					}
				?>
				</td></tr>
			</table>
			
			<h3><?php echo i18n_r('SECURITY') . ' - .htaccess ' . i18n_r('EFFECTIVENESS'); ?></h3>
			<table class="highlight healthcheck">
				<tr>
					<td colspan="2">
						<p style="margin: 10px 0; padding: 10px; background: #fff3cd; border-left: 4px solid #ffc107;">
							<strong><?php i18n('SECURITY'); ?>:</strong> 
							<?php echo i18n_r('HTACCESS_TEST_EXPLANATION'); ?>
						</p>
					</td>
				</tr>
				<?php
				/**
				 * Test if .htaccess protection is actually working
				 * 
				 * This test attempts to access a known sensitive file via HTTP.
				 * If the file is accessible, .htaccess is NOT working (AllowOverride likely disabled).
				 */
				
				// Construct the base URL for testing (normalized & guarded against missing HTTP_HOST)
				$protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
				$host = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : '';
				$script_name = isset($_SERVER['SCRIPT_NAME']) ? str_replace('\\', '/', dirname(dirname($_SERVER['SCRIPT_NAME']))) : '';
				$base_dir = rtrim($script_name, '/');
				$base_url = !empty($host) ? $protocol . '://' . $host . $base_dir : '';
				
				// Only skip TLS certificate verification for local/dev hosts, or when explicitly enabled
				$host_only = strtolower(preg_replace('/:\d+$/', '', $host));
				$is_local_host = in_array($host_only, array('localhost', '127.0.0.1', '[::1]'), true)
					|| (bool) preg_match('/\.(localhost|local|test)$/', $host_only);
				$allow_insecure_ssl = $is_local_host
					|| (defined('GS_HEALTHCHECK_INSECURE_SSL') && GS_HEALTHCHECK_INSECURE_SSL);
				$ssl_cert_error = defined('CURLE_PEER_FAILED_VERIFICATION') ? CURLE_PEER_FAILED_VERIFICATION : 60;
				
				// Test critical files
				$test_files = array(
					'data/other/authorization.xml' => 'API Keys & Salts',
					'data/users/' => 'User Data',
					'backups/users/' => 'User Backups'
				);
				
				$all_protected = true;
				
				foreach ($test_files as $test_path => $description) {
					$test_url = $base_url . '/' . $test_path;
					
					echo '<tr><td style="width:445px;">/' . htmlspecialchars($test_path) . '<br><small style="color:#666;">' . htmlspecialchars($description) . '</small></td><td>';
					
					$status_code = 0;
					$ssl_unverified = false;

					if (!empty($base_url)) {
						if (function_exists('curl_init')) {
							// 1. cURL Method (Fast HEAD check, SSL enabled with local fallback)
							$ch = curl_init();
							curl_setopt($ch, CURLOPT_URL, $test_url);
							curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
							curl_setopt($ch, CURLOPT_NOBODY, true); // HEAD request only
							curl_setopt($ch, CURLOPT_TIMEOUT, 3);
							curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 2);
							curl_setopt($ch, CURLOPT_USERAGENT, 'GetSimple-HealthCheck');
							curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
							curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
							curl_exec($ch);
							$status_code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);

							// Retry without verification only for local/dev hosts or when explicitly enabled
							if ($status_code === 0 && $allow_insecure_ssl && curl_errno($ch) === $ssl_cert_error) {
								curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
								curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
								curl_exec($ch);
								$status_code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
								$ssl_unverified = ($status_code > 0);
							}

							if (PHP_VERSION_ID < 80000) {
								curl_close($ch);
							}
						} else {
							// 2. Single-pass Stream fallback (Compatible with PHP 7.4 through 8.5+)
							$ssl_opts = ['verify_peer' => true, 'verify_peer_name' => true];
							$context = stream_context_create(array(
								'http' => array(
									'method'        => 'GET',
									'timeout'       => 3,
									'ignore_errors' => true,
									'header'        => "User-Agent: GetSimple-HealthCheck\r\n"
								),
								'ssl' => $ssl_opts
							));

							$fp = @fopen($test_url, 'r', false, $context);
							
							// Retry without verification only for local/dev hosts or when explicitly enabled
							if (!$fp && $protocol === 'https' && $allow_insecure_ssl) {
								$context_insecure = stream_context_create(array(
									'http' => array(
										'method'        => 'GET',
										'timeout'       => 3,
										'ignore_errors' => true,
										'header'        => "User-Agent: GetSimple-HealthCheck\r\n"
									),
									'ssl' => array(
										'verify_peer'      => false,
										'verify_peer_name' => false
									)
								));
								$fp = @fopen($test_url, 'r', false, $context_insecure);
								$ssl_unverified = (bool) $fp;
							}

							if ($fp) {
								$meta = stream_get_meta_data($fp);
								fclose($fp);
								
								if (!empty($meta['wrapper_data'])) {
									foreach ($meta['wrapper_data'] as $header_line) {
										if (preg_match('#^HTTP/\S+\s+(\d{3})#', $header_line, $matches)) {
											$status_code = (int) $matches[1];
										}
									}
								}
							}
						}
					}
					
					// Evaluate HTTP response code
					if ($status_code === 403 || $status_code === 404) {
						// Protected - Good!
						echo '<span class="OKmsg"><b>✓ Protected</b> - HTTP ' . $status_code . ' - ' . i18n_r('OK') . '</span>';
					} elseif ($status_code === 200) {
						// Accessible - BAD!
						echo '<span class="ERRmsg"><b>✗ EXPOSED</b> - HTTP 200 - <b>' . i18n_r('CRITICAL_SECURITY_RISK') . '</b></span>';
						$all_protected = false;
					} elseif ($status_code > 0) {
						// Unknown status
						echo '<span class="WARNmsg">HTTP ' . $status_code . ' - ' . i18n_r('CANNOT_VERIFY') . '</span>';
					} else {
						// Connection timed out, failed, or base URL missing
						echo '<span class="WARNmsg">' . i18n_r('CANNOT_TEST') . '</span>';
					}
					
					if ($ssl_unverified) {
						echo '<br><small style="color:#666;">TLS certificate was not verified (local/dev host)</small>';
					}
					
					echo '</td></tr>';
				}
				
				// Display warning if protection is insufficient
				if (!$all_protected) {
					echo '<tr><td colspan="2" style="padding: 15px;">';
					echo '<div style="background: #f8d7da; border: 2px solid #dc3545; padding: 15px; border-radius: 5px;">';
					echo '<h4 style="margin: 0 0 10px 0; color: #721c24;"><b>⚠ CRITICAL SECURITY WARNING</b></h4>';
					echo '<p style="margin: 5px 0; color: #721c24;">';
					echo '<b>Your sensitive files are publicly accessible!</b><br>';
					echo 'This means .htaccess files are being ignored by your server (AllowOverride likely disabled).<br><br>';
					echo '<b>Immediate Actions Required:</b></p>';
					echo '<ol style="margin: 10px 0; padding-left: 20px; color: #721c24;">';
					echo '<li>Ensure <code>index.php</code> protection files are in place (see below)</li>';
					echo '<li>Contact your hosting provider to enable AllowOverride in Apache configuration</li>';
					echo '<li>Consider moving sensitive directories outside the web root</li>';
					echo '<li>Review server logs for unauthorized access attempts</li>';
					echo '</ol>';
					echo '</div>';
					echo '</td></tr>';
				}
				?>
			</table>
			
			<h3><?php echo i18n_r('APPLICATION_LEVEL_PROTECTION'); ?></h3>
			<table class="highlight healthcheck">
				<tr>
					<td colspan="2">
						<p style="margin: 10px 0; padding: 10px; background: #d4edda; border-left: 4px solid #28a745;">
							<strong><?php i18n('DEFENSE_IN_DEPTH'); ?>:</strong> 
							<?php echo i18n_r('INDEX_PHP_EXPLANATION'); ?>
						</p>
					</td>
				</tr>
				<?php
				// Check for application-level protection files
				$protection_dirs = array(
					GSDATAPATH => 'data/',
					GSBACKUPSPATH => 'backups/'
				);
				
				$missing_protection = false; // Track if any files are missing
				
				foreach ($protection_dirs as $dir_path => $display_name) {
					$index_file = $dir_path . 'index.php';
					
					echo '<tr><td style="width:445px;">/' . htmlspecialchars($display_name) . 'index.php</td><td>';
					
					if (file_exists($index_file)) {
						// Verify it's a protection file (check for "403" in content)
						$content = file_get_contents($index_file);
						if (strpos($content, '403') !== false && strpos($content, 'Forbidden') !== false) {
							echo '<span class="OKmsg"><b>✓ Installed</b> - ' . i18n_r('OK') . '</span>';
						} else {
							echo '<span class="WARNmsg"><b>Found but Invalid</b> - ' . i18n_r('WARNING') . '</span>';
							$missing_protection = true; // Invalid file counts as missing
						}
					} else {
						echo '<span class="ERRmsg"><b>✗ Missing</b> - <b>' . i18n_r('CRITICAL') . '</b></span>';
						$missing_protection = true; // File is missing
					}
					
					echo '</td></tr>';
				}
				
				// Only show recommendation if any protection files are missing or invalid
				if ($missing_protection) {
				?>
				<tr>
					<td colspan="2" style="padding: 15px;">
						<p style="margin: 5px 0;">
							<b><?php i18n('RECOMMENDATION'); ?>:</b> 
							<?php echo i18n_r('INDEX_PHP_RECOMMENDATION'); ?>
						</p>
						<pre style="background: #f8f9fa; padding: 10px; border-radius: 3px; font-size: 12px; overflow-x: auto;">
<?php echo i18n_r('PLACE_INDEX'); ?>:
• /data/index.php
• /backups/index.php

<?php echo i18n_r('FILES_PROVIDE'); ?>
						</pre>
					</td>
				</tr>
				<?php
				} // End of missing_protection check
				?>
			</table>
			
			<?php exec_action('healthcheck-extras'); ?>
	</div>

	</div>

	<div id="sidebar" >
		<?php include('template/sidebar-support.php'); ?>
	</div>	

</div>
<?php get_template('footer'); ?>