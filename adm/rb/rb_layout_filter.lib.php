<?php
if (!defined('_GNUBOARD_')) exit;

// 목록, 일괄수정, 삭제에서 같은 검색 조건으로 돌아간다.
function rb_layout_list_filters($request)
{
    $filters = array();
    foreach (array('filter_theme', 'filter_layout') as $key) {
        $filters[$key] = isset($request[$key]) && is_string($request[$key]) ? stripslashes($request[$key]) : '';
    }
    return $filters;
}

function rb_layout_list_query($table, $filters)
{
    global $sfl, $stx, $sst, $sod, $page;
    $params = array('tables'=>$table, 'sfl'=>$sfl, 'stx'=>$stx, 'sst'=>$sst, 'sod'=>$sod, 'page'=>(int)$page) + $filters;
    return http_build_query($params, '', '&amp;');
}

function rb_layout_list_where($prefix, $filters, $sfl, $stx)
{
    $conditions = array();
    if ($filters['filter_theme'] !== '') {
        $conditions[] = $prefix."_theme = '".sql_real_escape_string($filters['filter_theme'])."'";
    }
    if ($filters['filter_layout'] === ':empty') {
        // 콘텐츠 페이지는 레이아웃명을 비워서 저장한다.
        $conditions[] = "({$prefix}_layout_name = '' OR {$prefix}_layout_name IS NULL)";
    } elseif ($filters['filter_layout'] !== '') {
        $conditions[] = $prefix."_layout_name = '".sql_real_escape_string($filters['filter_layout'])."'";
    }
    if ($stx !== '' && in_array($sfl, array($prefix.'_title', $prefix.'_theme', $prefix.'_layout_name'), true)) {
        $conditions[] = $sfl." LIKE '%".sql_real_escape_string($stx)."%'";
    }
    return $conditions ? ' WHERE '.implode(' AND ', $conditions) : '';
}

function rb_layout_list_search($table, $prefix, $filters, $sfl, $stx)
{
    $theme = $filters['filter_theme'];
    $layout = $filters['filter_layout'];
    $shop = $table === 'rb_module_shop' || $table === 'rb_section_shop';
    $title = $prefix === 'md' ? '모듈명' : '섹션명';
    $themes = get_theme_dir();
    $layouts = array();

    // 폴더 경로는 설치된 테마 목록에서만 구성한다.
    foreach ($themes as $dir) {
        if ($theme !== '' && $theme !== $dir) continue;
        $base = G5_PATH.'/'.G5_THEME_DIR.'/'.$dir.($shop ? '/shop' : '');
        $layouts = array_merge($layouts, rb_skin_dir('rb.layout', $base));
    }

    // 테마 폴더가 변경되어도 기존에 저장한 항목을 찾을 수 있게 한다.
    $result = sql_query("SELECT DISTINCT {$prefix}_theme AS theme_name, {$prefix}_layout_name AS layout_name FROM {$table}");
    while ($row = sql_fetch_array($result)) {
        $saved_theme = (string)$row['theme_name'];
        $saved_layout = (string)$row['layout_name'];
        if ($saved_theme !== '') $themes[] = $saved_theme;
        if ($saved_layout !== '' && ($theme === '' || $theme === $saved_theme)) $layouts[] = $saved_layout;
    }
    if ($theme !== '') $themes[] = $theme;
    if ($layout !== '' && $layout !== ':empty') $layouts[] = $layout;
    $themes = array_unique($themes);
    $layouts = array_unique($layouts);
    natcasesort($themes);
    natcasesort($layouts);
    $page_url = $prefix === 'md' ? './module_list.php' : './section_list.php';
    ?>
    <form name="flist" class="local_sch01 local_sch" method="get" action="<?php echo $page_url; ?>">
        <input type="hidden" name="page" value="1">
        <input type="hidden" name="tables" value="<?php echo $table; ?>">
        <label for="sfl" class="sound_only">검색대상</label>
        <select name="sfl" id="sfl">
            <?php foreach (array('_title'=>$title, '_theme'=>'적용테마', '_layout_name'=>'적용레이아웃') as $key=>$label) { ?>
                <option value="<?php echo $prefix.$key; ?>"<?php echo get_selected($sfl, $prefix.$key); ?>><?php echo $label; ?></option>
            <?php } ?>
        </select>
        <label for="filter_theme" class="sound_only">적용 테마</label>
        <select name="filter_theme" id="filter_theme" onchange="this.form.elements.filter_layout.value=''; this.form.submit();">
            <option value="">전체 테마</option>
            <?php foreach ($themes as $name) { ?>
                <option value="<?php echo htmlspecialchars($name, ENT_QUOTES, 'UTF-8'); ?>"<?php echo get_selected($theme, $name); ?>><?php echo htmlspecialchars($name, ENT_QUOTES, 'UTF-8'); ?></option>
            <?php } ?>
        </select>
        <label for="filter_layout" class="sound_only">적용 레이아웃</label>
        <select name="filter_layout" id="filter_layout" onchange="this.form.submit();">
            <option value="">전체 레이아웃</option>
            <option value=":empty"<?php echo get_selected($layout, ':empty'); ?>>레이아웃 없음</option>
            <?php foreach ($layouts as $name) { ?>
                <option value="<?php echo htmlspecialchars($name, ENT_QUOTES, 'UTF-8'); ?>"<?php echo get_selected($layout, $name); ?>><?php echo htmlspecialchars($name, ENT_QUOTES, 'UTF-8'); ?></option>
            <?php } ?>
        </select>
        <label for="stx" class="sound_only">검색어</label>
        <input type="text" name="stx" value="<?php echo htmlspecialchars($stx, ENT_QUOTES, 'UTF-8'); ?>" id="stx" class="frm_input" placeholder="검색어 입력">
        <input type="submit" value="검색" class="btn_submit">
        <a href="<?php echo $page_url; ?>?tables=<?php echo $table; ?>" class="btn btn_02">초기화</a>
    </form>
    <?php
}
