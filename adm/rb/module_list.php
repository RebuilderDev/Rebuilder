<?php
$sub_menu = '000200';
include_once('./_common.php');
include_once(__DIR__.'/rb_layout_filter.lib.php');

auth_check_menu($auth, $sub_menu, "r");

$g5['title'] = '모듈관리';
include_once (G5_ADMIN_PATH.'/admin.head.php');

?>

<?php
#ff4081

if(isset($_GET['tables']) && $_GET['tables'] == "rb_module_shop") {
    $table_name = $_GET['tables'];
    $cr2 = 'style="background-color:#ff4081"';
    $cr1 = "";
} else {
    $table_name = "rb_module";
    $cr1 = 'style="background-color:#ff4081"';
    $cr2 = "";
}

$listall = '<a href="'.$_SERVER['SCRIPT_NAME'].'" class="ov_listall" '.$cr1.'>커뮤니티모듈</a>';
$listall2 = '<a href="'.$_SERVER['SCRIPT_NAME'].'?tables=rb_module_shop" class="ov_listall" '.$cr2.'>마켓모듈</a>';

$filters = rb_layout_list_filters($_GET);
$sfl = in_array($sfl, array('md_title', 'md_theme', 'md_layout_name'), true) ? $sfl : 'md_title';
$sql_common = " from {$table_name} ".rb_layout_list_where('md', $filters, $sfl, $stx);

// 테이블의 전체 레코드수만 얻음
$sql = " select count(*) as cnt " . $sql_common;
$row = sql_fetch($sql);
$total_count = isset($row['cnt']) ? (int) $row['cnt'] : 0;

$rows = $config['cf_page_rows'];
$total_page  = ceil($total_count / $rows);  // 전체 페이지 계산
if ($page < 1 || $page > $total_page) { $page = 1; }
$from_record = ($page - 1) * $rows; // 시작 열을 구함

$sort_fields = array('md_id', 'md_title', 'md_theme', 'md_layout_name', 'md_layout', 'md_sec_uid', 'md_type', 'md_order_id', 'md_datetime');
if (!in_array($sst, $sort_fields, true)) $sst = 'md_id';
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

?>

<div class="local_ov01 local_ov">
    <?php echo $listall; ?> <?php echo $listall2; ?>
    <span class="btn_ov01"><span class="ov_txt">생성된 모듈 수</span><span class="ov_num">  <?php echo number_format($total_count); ?>개</span></span>
</div>

<?php rb_layout_list_search($table_name, 'md', $filters, $sfl, $stx); ?>

<form name="fmodulelist" method="post" action="./modulelistupdate.php" autocomplete="off">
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
        <th scope="col"><?php echo subject_sort_link("md_id", $sort_query); ?>ID</a></th>
        <th scope="col"><?php echo subject_sort_link("md_title", $sort_query); ?>모듈명</a></th>
        <th scope="col"><?php echo subject_sort_link("md_theme", $sort_query); ?>테마</a></th>
        <th scope="col"><?php echo subject_sort_link("md_layout_name", $sort_query); ?>레이아웃</a></th>
        <th scope="col"><?php echo subject_sort_link("md_layout", $sort_query); ?>영역</a></th>
        <th scope="col"><?php echo subject_sort_link("md_sec_uid", $sort_query); ?>부모섹션</a></th>
        <th scope="col"><?php echo subject_sort_link("md_type", $sort_query); ?>타입</a></th>
        <th scope="col"><?php echo subject_sort_link("md_order_id", $sort_query); ?>진열순서</a></th>
        <th scope="col"><?php echo subject_sort_link("md_datetime", $sort_query); ?>생성일시</a></th>
        <th scope="col">관리</th>
    </tr>
    </thead>
    <tbody>
    <?php
    $s_add = $s_vie = $s_upd = $s_del = '';
    for ($i=0; $row=sql_fetch_array($result); $i++)
    {

        if ($is_admin == 'super')
            $s_del = '<a href="./moduleformupdate.php?w=d&amp;md_id='.$row['md_id'].'&amp;'.$list_query.'" onclick="return delete_confirm(this);" class="btn btn_02"><span class="sound_only">'.get_text($row['md_title']).' </span>삭제</a> ';

        if($row['md_type'] == "latest") {
            $md_type = "최신글";
        } else if($row['md_type'] == "tab") {
            $md_type = "최신글탭";
        } else if($row['md_type'] == "widget") {
            $md_type = "위젯";
        } else if($row['md_type'] == "poll") {
            $md_type = "투표";
        } else if($row['md_type'] == "banner") {
            $md_type = "배너";
        } else if($row['md_type'] == "item") {
            $md_type = "상품";
        } else {
            $md_type = "-";
        }

        $bg = 'bg'.($i%2);
    ?>
    <tr class="<?php echo $bg; ?>">


        <td class="td_code">
            <input type="hidden" name="md_id[<?php echo $i; ?>]" value="<?php echo $row['md_id']; ?>">
            <?php echo $row['md_id']; ?>
        </td>

        <td>
            <label for="md_title<?php echo $i; ?>" class="sound_only">모듈명</label>
            <input type="text" name="md_title[<?php echo $i; ?>]" value="<?php echo get_text($row['md_title']); ?>" id="md_title<?php echo $i; ?>" class="tbl_input">
        </td>

        <td>
            <label for="md_theme<?php echo $i; ?>" class="sound_only">테마</label>
            <input type="text" name="md_theme[<?php echo $i; ?>]" value="<?php echo get_text($row['md_theme']); ?>" id="md_theme<?php echo $i; ?>" class="tbl_input">
        </td>

        <td>
            <label for="md_layout_name<?php echo $i; ?>" class="sound_only">레이아웃</label>
            <input type="text" name="md_layout_name[<?php echo $i; ?>]" value="<?php echo get_text($row['md_layout_name']); ?>" id="md_layout_name<?php echo $i; ?>" class="tbl_input">
        </td>

        <td>
            <label for="md_layout<?php echo $i; ?>" class="sound_only">영역</label>
            <input type="text" name="md_layout[<?php echo $i; ?>]" value="<?php echo get_text($row['md_layout']); ?>" id="md_layout<?php echo $i; ?>" class="tbl_input">
        </td>

        <td>
            <label for="md_layout<?php echo $i; ?>" class="sound_only">부모섹션</label>
            <?php echo $row['md_sec_uid'] ?>
        </td>

        <td>
            <label for="md_type<?php echo $i; ?>" class="sound_only">타입</label>
            <?php echo $md_type ?>
        </td>

        <td>
            <label for="md_order_id<?php echo $i; ?>" class="sound_only">진열순서</label>
            <?php echo $row['md_order_id'] ?>
        </td>

        <td>
            <label for="md_datetime<?php echo $i; ?>" class="sound_only">생성일시</label>
            <?php echo $row['md_datetime'] ?>
        </td>

        <td class="td_mng td_mng_s">
            <?php echo $s_del; ?>
        </td>
    </tr>


    <?php }
    if ($i == 0) echo "<tr><td colspan=\"10\" class=\"empty_table\">데이터가 없습니다.</td></tr>\n";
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
