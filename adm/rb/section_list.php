<?php
$sub_menu = '000210';
include_once('./_common.php');
include_once(__DIR__.'/rb_layout_filter.lib.php');

auth_check_menu($auth, $sub_menu, "r");

$g5['title'] = '섹션관리';
include_once (G5_ADMIN_PATH.'/admin.head.php');

?>

<?php
#ff4081

if(isset($_GET['tables']) && $_GET['tables'] == "rb_section_shop") {
    $table_name = $_GET['tables'];
    $cr2 = 'style="background-color:#ff4081"';
    $cr1 = "";
} else {
    $table_name = "rb_section";
    $cr1 = 'style="background-color:#ff4081"';
    $cr2 = "";
}

$module_table = ($table_name === 'rb_section_shop') ? 'rb_module_shop' : 'rb_module';

$listall = '<a href="'.$_SERVER['SCRIPT_NAME'].'" class="ov_listall" '.$cr1.'>커뮤니티섹션</a>';
$listall2 = '<a href="'.$_SERVER['SCRIPT_NAME'].'?tables=rb_section_shop" class="ov_listall" '.$cr2.'>마켓섹션</a>';

$filters = rb_layout_list_filters($_GET);
$sfl = in_array($sfl, array('sec_title', 'sec_theme', 'sec_layout_name'), true) ? $sfl : 'sec_title';
$sql_common = " from {$table_name} ".rb_layout_list_where('sec', $filters, $sfl, $stx);

// 테이블의 전체 레코드수만 얻음
$sql = " select count(*) as cnt " . $sql_common;
$row = sql_fetch($sql);
$total_count = isset($row['cnt']) ? (int)$row['cnt'] : 0;

$rows = $config['cf_page_rows'];
$total_page  = ceil($total_count / $rows);  // 전체 페이지 계산
if ($page < 1 || $page > $total_page) { $page = 1; }
$from_record = ($page - 1) * $rows; // 시작 열을 구함

$sort_fields = array('sec_id', 'sec_title', 'sec_theme', 'sec_layout_name', 'sec_layout', 'sec_uid', 'sec_order_id', 'sec_datetime');
if (!in_array($sst, $sort_fields, true)) $sst = 'sec_id';
$sod = strtolower((string)$sod) === 'desc' ? 'desc' : 'asc';
$sql_order = "order by $sst $sod";
$sort_query = http_build_query(array('tables'=>$table_name) + $filters, '', '&amp;');
$list_query = rb_layout_list_query($table_name, $filters);

// 출력할 레코드를 얻음
$sql  = " select *
             $sql_common
             $sql_order
             limit $from_record, $rows ";
$result = sql_query($sql);

/* 추가: 현재 페이지 섹션들 먼저 배열에 담고 sec_uid 수집 */
$rows_data = array();
$sec_uids  = array();

for ($i = 0; $row = sql_fetch_array($result); $i++) {
    $rows_data[] = $row;
    if (!empty($row['sec_uid'])) {
        $sec_uids[] = $row['sec_uid'];
    }
}

/* 추가: 모듈 개수 한 번에 GROUP BY로 가져오기 */
$module_counts = array();
if (!empty($sec_uids)) {
    // IN 절 구성 (DB 안전)
    $esc = array();
    foreach ($sec_uids as $u) $esc[] = "'".sql_escape_string($u)."'";
    $in = implode(',', $esc);

    $sql_cnt = "SELECT md_sec_uid, COUNT(*) AS cnt
                  FROM {$module_table}
                 WHERE md_sec_uid IN ({$in})
              GROUP BY md_sec_uid";
    $res_cnt = sql_query($sql_cnt);
    while ($r = sql_fetch_array($res_cnt)) {
        $module_counts[$r['md_sec_uid']] = (int)$r['cnt'];
    }
}

/* 기존 루프를 rows_data 기반으로 다시 돌 준비 */
$i = 0;

?>

<div class="local_ov01 local_ov">
    <?php echo $listall; ?> <?php echo $listall2; ?>
    <span class="btn_ov01"><span class="ov_txt">생성된 섹션 수</span><span class="ov_num">  <?php echo number_format($total_count); ?>개</span></span>
</div>

<?php rb_layout_list_search($table_name, 'sec', $filters, $sfl, $stx); ?>

<div class="local_desc01 local_desc">
    <p>
        섹션 삭제시 섹션 내부에 있는 모듈도 함께 삭제 됩니다.
    </p>
</div>

<form name="fsectionlist" method="post" action="./sectionlistupdate.php" autocomplete="off">
<input type="hidden" name="sst" value="<?php echo $sst; ?>">
<input type="hidden" name="sod" value="<?php echo $sod; ?>">
<input type="hidden" name="sfl" value="<?php echo $sfl; ?>">
<input type="hidden" name="stx" value="<?php echo htmlspecialchars($stx, ENT_QUOTES, 'UTF-8'); ?>">
<?php foreach ($filters as $key => $value) { ?>
<input type="hidden" name="<?php echo $key; ?>" value="<?php echo htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); ?>">
<?php } ?>
<input type="hidden" name="page" value="<?php echo $page; ?>">
<input type="hidden" name="tables" value="<?php echo $table_name; ?>">

<div id="sct" class="tbl_head01 tbl_wrap">
    <table>
    <caption><?php echo $g5['title']; ?> 목록</caption>
    <thead>
    <tr>
        <th scope="col"><?php echo subject_sort_link("sec_id", $sort_query); ?>ID</a></th>
        <th scope="col"><?php echo subject_sort_link("sec_title", $sort_query); ?>섹션명</a></th>
        <th scope="col"><?php echo subject_sort_link("sec_theme", $sort_query); ?>테마</a></th>
        <th scope="col"><?php echo subject_sort_link("sec_layout_name", $sort_query); ?>레이아웃</a></th>
        <th scope="col"><?php echo subject_sort_link("sec_layout", $sort_query); ?>영역</a></th>
        <th scope="col"><?php echo subject_sort_link("sec_uid", $sort_query); ?>고유키</a></th>
        <th scope="col">내부모듈</th>
        <th scope="col"><?php echo subject_sort_link("sec_order_id", $sort_query); ?>진열순서</a></th>
        <th scope="col"><?php echo subject_sort_link("sec_datetime", $sort_query); ?>생성일시</a></th>
        <th scope="col">관리</th>
    </tr>
    </thead>
    <tbody>
    <?php
    $s_add = $s_vie = $s_upd = $s_del = '';
    for ($i = 0; $i < count($rows_data); $i++) {
        $row = $rows_data[$i];

        if ($is_admin == 'super')
            $s_del = '<a href="./sectionformupdate.php?w=d&amp;sec_id='.$row['sec_id'].'&amp;'.$list_query.'" onclick="return delete_confirm(this);" class="btn btn_02"><span class="sound_only">'.get_text($row['sec_title']).' </span>삭제</a> ';

        $bg = 'bg'.($i%2);
    ?>
    <tr class="<?php echo $bg; ?>">


        <td class="td_code">
            <input type="hidden" name="sec_id[<?php echo $i; ?>]" value="<?php echo $row['sec_id']; ?>">
            <?php echo $row['sec_id']; ?>
        </td>

        <td>
            <label for="msec_title<?php echo $i; ?>" class="sound_only">섹션명</label>
            <input type="text" name="sec_title[<?php echo $i; ?>]" value="<?php echo get_text($row['sec_title']); ?>" id="sec_title<?php echo $i; ?>" class="tbl_input">
        </td>

        <td>
            <label for="sec_theme<?php echo $i; ?>" class="sound_only">테마</label>
            <input type="text" name="sec_theme[<?php echo $i; ?>]" value="<?php echo get_text($row['sec_theme']); ?>" id="sec_theme<?php echo $i; ?>" class="tbl_input">
        </td>

        <td>
            <label for="sec_layout_name<?php echo $i; ?>" class="sound_only">레이아웃</label>
            <input type="text" name="sec_layout_name[<?php echo $i; ?>]" value="<?php echo get_text($row['sec_layout_name']); ?>" id="sec_layout_name<?php echo $i; ?>" class="tbl_input">
        </td>

        <td>
            <label for="sec_layout<?php echo $i; ?>" class="sound_only">영역</label>
            <input type="text" name="sec_layout[<?php echo $i; ?>]" value="<?php echo get_text($row['sec_layout']); ?>" id="sec_layout<?php echo $i; ?>" class="tbl_input">
        </td>

        <td>
            <label for="sec_type<?php echo $i; ?>" class="sound_only">고유키</label>
            <?php echo get_text($row['sec_uid']) ?>
        </td>

        <td>
            <?php
            $n = isset($module_counts[$row['sec_uid']]) ? (int)$module_counts[$row['sec_uid']] : 0;
            echo number_format($n) . '개';
            ?>
        </td>

        <td>
            <label for="sec_order_id<?php echo $i; ?>" class="sound_only">진열순서</label>
            <?php echo $row['sec_order_id'] ?>
        </td>

        <td>
            <label for="sec_datetime<?php echo $i; ?>" class="sound_only">생성일시</label>
            <?php echo $row['sec_datetime'] ?>
        </td>

        <td class="td_mng td_mng_s">
            <?php echo $s_del; ?>
        </td>
    </tr>


    <?php }
    if ($i == 0) echo "<tr><td colspan=\"9\" class=\"empty_table\">데이터가 없습니다.</td></tr>\n";
    ?>
    </tbody>
    </table>
</div>

<div class="btn_fixed_top">
    <input type="submit" value="일괄수정" class="btn_submit btn">
</div>

</form>

<?php echo get_paging(G5_IS_MOBILE ? $config['cf_mobile_pages'] : $config['cf_write_pages'], $page, $total_page, "{$_SERVER['SCRIPT_NAME']}?{$list_query}&amp;page="); ?>

<?php
include_once (G5_ADMIN_PATH.'/admin.tail.php');
