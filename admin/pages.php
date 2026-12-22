<?php
/**
 * All Pages
 *
 * Displays all pages 
 *
 * @package GetSimple
 * @subpackage Page-Edit
 */

// Setup inclusions
$load['plugin'] = true;

// Include common.php
include('inc/common.php');

// Variable settings
login_cookie_check();
$id      =  isset($_GET['id']) ? $_GET['id'] : null;
$ptype   = isset($_GET['type']) ? $_GET['type'] : null; 
$path    = GSDATAPAGESPATH;
$counter = '0';
$table   = '';

// Get sort parameters
$sortby = isset($_GET['sortby']) ? $_GET['sortby'] : 'menu';
$sortorder = isset($_GET['sortorder']) ? $_GET['sortorder'] : 'asc';

# clone attempt happening
if ( isset($_GET['action']) && isset($_GET['id']) && $_GET['action'] == 'clone') {
	
	// check for csrf
	if (!defined('GSNOCSRF') || (GSNOCSRF == FALSE) ) {
		$nonce = $_GET['nonce'];
		if(!check_nonce($nonce, "clone", "pages.php")) {
			die("CSRF detected!");	
		}
	}

	# check to not overwrite
	$count = 1;
	$newfile = GSDATAPAGESPATH . $_GET['id'] ."-".$count.".xml";
	if (file_exists($newfile)) {
		while ( file_exists($newfile) ) {
			$count++;
			$newfile = GSDATAPAGESPATH . $_GET['id'] ."-".$count.".xml";
		}
	}
	$newurl = $_GET['id'] .'-'. $count;
	
	# do the copy
	$status = copy($path.$_GET['id'].'.xml', $path.$newurl.'.xml');
	if ($status) {
		$newxml = getXML($path.$newurl.'.xml');
		$newxml->url = $newurl;
		$newxml->title = $newxml->title.' ['.i18n_r('COPY').']';
		$newxml->pubDate = date('r');
		$status = XMLsave($newxml, $path.$newurl.'.xml');
		if ($status) {
			create_pagesxml('true');
			header('Location: pages.php?upd=clone-success&id='.$newurl);
		} else {
			$error = sprintf(i18n_r('CLONE_ERROR'), $_GET['id']);
			header('Location: pages.php?error='.$error);
		}
	} else {
		$error = sprintf(i18n_r('CLONE_ERROR'), $_GET['id']);
		header('Location: pages.php?error='.$error);
	}
}

getPagesXmlValues(true);

// CE admin sort page 
$count = 0;
foreach ($pagesArray as $page) {
	
	if ($sortby == 'title') {
		if ($page['parent'] != '') {
			$parentTitle = returnPageField($page['parent'], "title");
			$sort = $parentTitle .' '. $page['title'];		
		} else {
			$sort = $page['title'];
		}
	} elseif ($sortby == 'date') {
		$sort = $page['pubDate'];
	} else {
		if ($page['parent'] != '') {
			$parentTitle = returnPageField($page['parent'], "menuOrder");
			$sort = $parentTitle .' '. $page['menuOrder'];		
		} else {
			$sort = $page['menuOrder'];
		}
	}
	
	$page = array_merge($page, ['sort' => $sort]);
	$pagesArray_tmp[$count] = $page;
	$count++;
}

// Sort with specified order
$pagesSorted = subval_sort($pagesArray_tmp, 'sort');
if ($sortorder == 'desc') {
	$pagesSorted = array_reverse($pagesSorted);
}

$totalPagesCount = count($pagesSorted);

// Server-side search filter (matches page title/url and keeps ancestor pages visible)
$q = isset($_GET['q']) ? trim((string)$_GET['q']) : '';
if ($q !== '') {
	$pagesByUrl = array();
	foreach ($pagesSorted as $page) {
		$pagesByUrl[(string)$page['url']] = $page;
	}
	$needle = function_exists('mb_strtolower') ? mb_strtolower($q, 'UTF-8') : strtolower($q);
	$matchingUrls = array();
	foreach ($pagesSorted as $page) {
		$title = function_exists('mb_strtolower') ? mb_strtolower((string)$page['title'], 'UTF-8') : strtolower((string)$page['title']);
		$url = strtolower((string)$page['url']);
		if (strpos($title, $needle) !== false || strpos($url, $needle) !== false) {
			$current = $page;
			$guard = 0;
			while ($current) {
				$currentUrl = (string)$current['url'];
				if (isset($matchingUrls[$currentUrl])) break;
				$matchingUrls[$currentUrl] = true;
				$parentUrl = (string)$current['parent'];
				if ($parentUrl !== '' && isset($pagesByUrl[$parentUrl])) {
					$current = $pagesByUrl[$parentUrl];
				} else {
					break;
				}
				if (++$guard > 1000) break;
			}
		}
	}
	$filteredPages = array();
	foreach ($pagesSorted as $page) {
		if (isset($matchingUrls[(string)$page['url']])) {
			$filteredPages[] = $page;
		}
	}
	$pagesSorted = $filteredPages;
}

// Paginate top-level page trees so children stay with their parent
$perPage = isset($PAGES_PER_PAGE) ? (int)$PAGES_PER_PAGE : 20;
$rootPages = array();
foreach ($pagesSorted as $page) {
	if ($page['parent'] == '') {
		$rootPages[] = $page;
	}
}
$totalPaginationPages = ($perPage > 0) ? max(1, (int)ceil(count($rootPages) / $perPage)) : 1;
$currentPage = isset($_GET['page']) ? (int)$_GET['page'] : 1;
if ($currentPage < 1) $currentPage = 1;
if ($currentPage > $totalPaginationPages) $currentPage = $totalPaginationPages;

$rootUrls = null;
$displayedPagesCount = count($pagesSorted);
if ($perPage > 0) {
	$selectedRoots = array_slice($rootPages, ($currentPage - 1) * $perPage, $perPage);
	$rootUrls = array();
	foreach ($selectedRoots as $page) {
		$rootUrls[(string)$page['url']] = true;
	}
	$childrenByParent = array();
	foreach ($pagesSorted as $page) {
		$childrenByParent[(string)$page['parent']][] = (string)$page['url'];
	}
	$displayedPagesCount = 0;
	$stack = array_keys($rootUrls);
	while ($stack) {
		$currentUrl = array_pop($stack);
		$displayedPagesCount++;
		if (isset($childrenByParent[$currentUrl])) {
			foreach ($childrenByParent[$currentUrl] as $childUrl) {
				$stack[] = $childUrl;
			}
		}
	}
}

$sortUrl = function($field) use ($sortby, $sortorder, $q) {
	$order = ($sortby == $field && $sortorder == 'asc') ? 'desc' : 'asc';
	$params = array('sortby' => $field, 'sortorder' => $order);
	if ($q !== '') $params['q'] = $q;
	return 'pages.php?'.http_build_query($params);
};
$pageUrl = function($page) use ($sortby, $sortorder, $q) {
	$params = array('sortby' => $sortby, 'sortorder' => $sortorder);
	if ($q !== '') $params['q'] = $q;
	if ($page > 1) $params['page'] = $page;
	return 'pages.php?'.http_build_query($params);
};
$cancelParams = array('sortby' => $sortby, 'sortorder' => $sortorder);
$cancelUrl = 'pages.php?'.http_build_query($cancelParams);

$table = get_pages_menu('','',0, $rootUrls);

get_template('header', cl($SITENAME).' &raquo; '.i18n_r('PAGE_MANAGEMENT')); 

?>

<?php include('template/include-nav.php'); ?>
	
<div class="bodycontent clearfix">
	
	<div id="maincontent">
	<?php exec_action('pages-main'); ?>
		<div class="main">
			<h3 class="floated"><?php i18n('PAGE_MANAGEMENT'); ?></h3>
			<div class="edit-nav clearfix" >
				<a href="#" id="filtertable" accesskey="<?php echo find_accesskey(i18n_r('FILTER'));?>" ><?php i18n('FILTER'); ?></a>
				<a href="#" id="show-characters" accesskey="<?php echo find_accesskey(i18n_r('TOGGLE_STATUS'));?>" ><?php i18n('TOGGLE_STATUS'); ?></a>
			</div>
			<div id="filter-search">
				<form method="get" action="pages.php">
					<input type="hidden" name="sortby" value="<?php echo var_out($sortby); ?>" />
					<input type="hidden" name="sortorder" value="<?php echo var_out($sortorder); ?>" />
					<input type="text" autocomplete="off" class="text" id="q" name="q" data-server-filter="1" placeholder="<?php echo strip_tags(lowercase(i18n_r('FILTER'))); ?>..." value="<?php echo var_out($q); ?>" /> &nbsp;
					<button type="submit" class="button"><?php i18n('FILTER'); ?></button> &nbsp; <a href="<?php echo var_out($cancelUrl); ?>" class="cancel"><?php i18n('CANCEL'); ?></a>
				</form>
			</div>
			
			<table id="editpages" class="edittable highlight paginate">
				<tr>
					<th class="sortable" data-sort="title">
						<a href="<?php echo var_out($sortUrl('title')); ?>">
							<?php i18n('PAGE_TITLE'); ?>
							<?php if ($sortby == 'title'): ?>
								<span class="sort-indicator"><?php echo $sortorder == 'asc' ? '▲' : '▼'; ?></span>
							<?php endif; ?>
						</a>
					</th>
					<th style="text-align:center;"><?php i18n('IS_TEMPLATE'); ?></th>
					<th style="text-align:center;"><?php i18n('IN_MENU'); ?></th>
					<th class="sortable" style="text-align:right;" data-sort="date">
						<a href="<?php echo var_out($sortUrl('date')); ?>">
							<?php i18n('DATE'); ?>
							<?php if ($sortby == 'date'): ?>
								<span class="sort-indicator"><?php echo $sortorder == 'asc' ? '▲' : '▼'; ?></span>
							<?php endif; ?>
						</a>
					</th>
					<th></th>
					<th></th>
				</tr>
				<?php echo $table; ?>
			</table>
			<?php if ($totalPaginationPages > 1): ?>
			<div class="pagination clearfix">
				<?php if ($currentPage > 1): ?>
					<a href="<?php echo var_out($pageUrl($currentPage - 1)); ?>" class="prev">&laquo; <?php i18n('PREVIOUS_PAGE'); ?></a>
				<?php endif; ?>
				<?php
				$startPage = max(1, $currentPage - 2);
				$endPage = min($totalPaginationPages, $currentPage + 2);
				if ($startPage > 1) {
					echo '<a href="'.var_out($pageUrl(1)).'">1</a>';
					if ($startPage > 2) echo '<span class="ellipsis">&hellip;</span>';
				}
				for ($p = $startPage; $p <= $endPage; $p++) {
					if ($p == $currentPage) {
						echo '<span class="current">'.$p.'</span>';
					} else {
						echo '<a href="'.var_out($pageUrl($p)).'">'.$p.'</a>';
					}
				}
				if ($endPage < $totalPaginationPages) {
					if ($endPage < $totalPaginationPages - 1) echo '<span class="ellipsis">&hellip;</span>';
					echo '<a href="'.var_out($pageUrl($totalPaginationPages)).'">'.$totalPaginationPages.'</a>';
				}
				?>
				<?php if ($currentPage < $totalPaginationPages): ?>
					<a href="<?php echo var_out($pageUrl($currentPage + 1)); ?>" class="next"><?php i18n('NEXT_PAGE'); ?> &raquo;</a>
				<?php endif; ?>
				<span class="pagination-info"><?php echo sprintf(i18n_r('PAGE_OF'), $currentPage, $totalPaginationPages); ?></span>
			</div>
			<?php endif; ?>
			<p><em><b><span id="pg_counter"><?php echo $totalPagesCount; ?></span></b> <?php i18n('TOTAL_PAGES'); ?><?php if ($q !== '' || ($totalPaginationPages > 1)): ?> &mdash; <?php echo sprintf(i18n_r('SHOWING_PAGES'), $displayedPagesCount, count($pagesSorted)); ?><?php endif; ?></em></p>
			
		</div>
	</div><!-- end maincontent -->
	
	<div id="sidebar" >
		<?php include('template/sidebar-pages.php'); ?>
	</div>

</div>

<style>
.sortable {
	cursor: pointer;
	user-select: none;
}
.sortable a {
	color: #222!important;
	text-decoration: none!important;
	display: block;
	width: 100%;
}
.sortable a:hover {
	text-decoration: underline!important;
}
.sort-indicator {
	font-size: 0.8em;
	margin-left: 5px;
}
#editpages tr.l-0:nth-child(1) {
	background:#E1E1E1!important
}
.wrapper table.highlight {
	text-shadow: none;
}
.pagination {
	margin: 10px 0;
}
.pagination a,
.pagination span.current {
	display: inline-block;
	padding: 3px 8px;
	margin: 0 2px 4px 0;
	border: 1px solid #ccc;
	background: #fff;
	color: #222;
	text-decoration: none;
	font-size: 12px;
}
.pagination a:hover {
	background: #f0f0f0;
	text-decoration: none;
}
.pagination span.current {
	background: #333;
	border-color: #333;
	color: #fff;
}
.pagination span.ellipsis {
	border: 0;
	background: transparent;
	padding: 3px 2px;
}
.pagination .pagination-info {
	border: 0;
	background: transparent;
	color: #777;
	margin-left: 8px;
}
</style>

<?php get_template('footer'); ?>
