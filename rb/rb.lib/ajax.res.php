<?php
include_once('../../common.php');

$mod_type = isset($_POST['mod_type']) ? $_POST['mod_type'] : '';
$is_shop  = (isset($_POST['is_shop']) && $_POST['is_shop'] == '1') ? 1 : 0;

// helpers
function run_q($sql)
{
    $result = sql_query($sql, false);
    if (!$result) {
        // Older tables can keep changes from earlier queries in the same request.
        rb_layout_cache_delete_all((bool) $GLOBALS['is_shop']);
        http_response_code(500);
        exit('Could not save module layout');
    }
    return $result;
}
function esc($s){ return sql_escape_string($s); } // 그누보드 기본 이스케이프
function to_int($v){ return (int)$v; }

// 이전 편집 화면에서 보낸 서브사이드 하위 경로도 숨겨지지 않도록 최상위에 저장한다.
function rb_module_save_layout($layout) {
    return preg_match('/^rb_sidemenu(?:-[0-9]+)+$/D', $layout) ? 'rb_sidemenu' : $layout;
}
function rb_ensure_module_section_columns($table){
    $res_key = sql_query("SHOW COLUMNS FROM {$table} LIKE 'md_sec_key'", false);
    if (!$res_key || sql_num_rows($res_key) == 0) {
        sql_query("ALTER TABLE {$table} ADD `md_sec_key` VARCHAR(255) NOT NULL DEFAULT '' AFTER `md_theme`", false);
    }

    $res_uid = sql_query("SHOW COLUMNS FROM {$table} LIKE 'md_sec_uid'", false);
    if (!$res_uid || sql_num_rows($res_uid) == 0) {
        sql_query("ALTER TABLE {$table} ADD `md_sec_uid` VARCHAR(255) NOT NULL DEFAULT '' AFTER `md_sec_key`", false);
    }
}
function rb_json_exit($data){
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data);
    exit;
}

if (in_array($mod_type, array('mod_sync_state', 'mod_order', 'sec_order', 'sec_move_to_layout', 'mod_update_sec', 'mod_move_to_layout'), true)) {
    if (empty($is_admin)) {
        http_response_code(403);
        rb_json_exit(array('status' => 'error', 'message' => 'Permission denied'));
    }
    require_once(__DIR__ . '/../rb.config/layout.cache.php');
}

/* ===== ca_name ===== */
if ($mod_type === "ca_name") {
    $md_bo_table = isset($_POST['md_bo_table']) ? $_POST['md_bo_table'] : '';
    if ($md_bo_table) {
        $res_ca = sql_fetch("SELECT bo_category_list FROM {$g5['board_table']} WHERE bo_table = '".esc($md_bo_table)."' AND bo_use_category = '1'");
        $cat = isset($res_ca['bo_category_list']) ? $res_ca['bo_category_list'] : '';
        $cat_opt = explode("|", $cat);
    }
    if (!empty($md_bo_table) && !empty($cat)) {
        ?>
        <ul class="mt-5 selected_latest selected_select">
            <select class="select w100" name="md_sca" id="md_sca">
                <option value="">전체 카테고리</option>
                <?php foreach($cat_opt as $option): ?>
                    <option value="<?php echo $option; ?>"><?php echo $option; ?></option>
                <?php endforeach; ?>
            </select>
        </ul>
        <?php
    }
    exit;
}

/* ===== ca_name_tab ===== */
if ($mod_type === "ca_name_tab") {
    $md_bo_table = isset($_POST['md_bo_table']) ? $_POST['md_bo_table'] : '';
    if ($md_bo_table) {
        $res_ca = sql_fetch("SELECT bo_category_list FROM {$g5['board_table']} WHERE bo_table = '".esc($md_bo_table)."' AND bo_use_category = '1'");
        $cat = isset($res_ca['bo_category_list']) ? $res_ca['bo_category_list'] : '';
        $cat_opt = explode("|", $cat);
    }
    if (!empty($md_bo_table)) {
        ?>
        <ul class="mt-5 selected_tab selected_select">
            <select class="select w100" name="md_sca_tab" id="md_sca">
                <option value="">카테고리를 선택하세요.</option>
                <?php if (!empty($cat_opt)) { foreach($cat_opt as $option): if($option){ ?>
                    <option value="<?php echo $option; ?>"><?php echo $option; ?></option>
                <?php } endforeach; } ?>
                <option value="">전체</option>
            </select>
        </ul>
        <?php
    }
    exit;
}

/* ===== mod_order: update module order ===== */
if ($mod_type === "mod_order") {
    $order = isset($_POST['order']) ? $_POST['order'] : array();
    if ($order && is_array($order)) {
        $table = $is_shop ? 'rb_module_shop' : 'rb_module';
        foreach ($order as $item) {
            $md_id    = isset($item['id']) ? to_int($item['id']) : 0;
            $order_id = isset($item['order_id']) ? to_int($item['order_id']) : 0;
            if ($md_id <= 0) continue;
            run_q("UPDATE {$table} SET md_order_id = {$order_id} WHERE md_id = {$md_id}");
        }
        rb_layout_cache_delete_all((bool) $is_shop);
        echo "success"; exit;
    }
    echo "Invalid order data"; exit;
}

/* ===== mod_sync_state: update modules and their shared order with sections ===== */
if ($mod_type === "mod_sync_state") {
    $mods_json = isset($_POST['mods']) ? $_POST['mods'] : '';
    if (is_string($mods_json)) {
        $mods_json = stripslashes($mods_json);
    }
    $mods = $mods_json ? json_decode($mods_json, true) : array();

    if (!is_array($mods) || !count($mods)) {
        rb_json_exit(array('status' => 'error', 'message' => 'Invalid mods', 'mods_json' => $mods_json));
    }

    $table = $is_shop ? 'rb_module_shop' : 'rb_module';
    rb_ensure_module_section_columns($table);

    $normalized = array();
    $seen_ids = array();

    foreach ($mods as $mod) {
        if (!is_array($mod)) {
            rb_json_exit(array('status' => 'error', 'message' => 'Invalid module state'));
        }

        $md_id = isset($mod['id']) ? to_int($mod['id']) : 0;
        $order_id = isset($mod['order_id']) ? to_int($mod['order_id']) : 0;
        $layout_raw = isset($mod['layout']) ? trim((string)$mod['layout']) : '';

        if ($md_id <= 0 || $order_id <= 0 || $layout_raw === '') {
            rb_json_exit(array('status' => 'error', 'message' => 'Invalid module state', 'mod' => $mod));
        }
        if (isset($seen_ids[$md_id])) {
            rb_json_exit(array('status' => 'error', 'message' => 'Duplicate module id', 'md_id' => $md_id));
        }
        $seen_ids[$md_id] = true;

        $normalized[] = array(
            'id' => $md_id,
            'order_id' => $order_id,
            'layout' => esc(rb_module_save_layout($layout_raw)),
            'sec_key' => isset($mod['sec_key']) ? esc($mod['sec_key']) : '',
            'sec_uid' => isset($mod['sec_uid']) ? esc($mod['sec_uid']) : ''
        );
    }

    $requested_ids = array_keys($seen_ids);
    $id_list = implode(',', array_map('intval', $requested_ids));
    $existing_ids = array();
    $existing_result = sql_query("SELECT md_id FROM {$table} WHERE md_id IN ({$id_list})", false);
    if (!$existing_result) {
        rb_json_exit(array('status' => 'error', 'message' => 'Module validation query failed'));
    }
    while ($existing = sql_fetch_array($existing_result)) {
        $existing_ids[] = (int)$existing['md_id'];
    }
    sort($requested_ids);
    sort($existing_ids);
    if ($requested_ids !== $existing_ids) {
        rb_json_exit(array('status' => 'error', 'message' => 'Unknown module id in request'));
    }

    // 구버전 요청은 모듈만 저장하고, 새 요청은 섹션 순번도 같은 트랜잭션으로 저장한다.
    $sections_json = isset($_POST['sections']) ? $_POST['sections'] : '[]';
    $sections = is_string($sections_json) ? json_decode(stripslashes($sections_json), true) : null;
    if (!is_array($sections)) {
        rb_json_exit(array('status' => 'error', 'message' => 'Invalid sections'));
    }

    $sec_table = $is_shop ? 'rb_section_shop' : 'rb_section';
    $section_orders = array();
    foreach ($sections as $section) {
        if (!is_array($section)) {
            rb_json_exit(array('status' => 'error', 'message' => 'Invalid section state'));
        }
        $sec_id = isset($section['id']) ? to_int($section['id']) : 0;
        $order_id = isset($section['order_id']) ? to_int($section['order_id']) : 0;
        if ($sec_id <= 0 || $order_id <= 0 || isset($section_orders[$sec_id])) {
            rb_json_exit(array('status' => 'error', 'message' => 'Invalid or duplicate section state'));
        }
        $section_orders[$sec_id] = $order_id;
    }

    $section_uids = array();
    if (count($section_orders)) {
        $section_ids = array_keys($section_orders);
        $section_id_list = implode(',', array_map('intval', $section_ids));
        $existing_section_ids = array();
        $section_result = sql_query("SELECT sec_id, sec_key FROM {$sec_table} WHERE sec_id IN ({$section_id_list})", false);
        if (!$section_result) {
            rb_json_exit(array('status' => 'error', 'message' => 'Section validation query failed'));
        }
        while ($section = sql_fetch_array($section_result)) {
            $sec_id = (int)$section['sec_id'];
            $existing_section_ids[] = $sec_id;
            $sec_key = (string)$section['sec_key'];
            if ($sec_key !== '') {
                $section_uids[esc($sec_key)] = esc($sec_key . '_' . $section_orders[$sec_id]);
            }
        }
        sort($section_ids);
        sort($existing_section_ids);
        if ($section_ids !== $existing_section_ids) {
            rb_json_exit(array('status' => 'error', 'message' => 'Unknown section id in request'));
        }
    }

    if (!sql_query('START TRANSACTION', false)) {
        rb_json_exit(array('status' => 'error', 'message' => 'Could not start module save transaction'));
    }

    foreach ($section_orders as $sec_id => $order_id) {
        $res = sql_query("UPDATE {$sec_table}
                         SET sec_order_id = {$order_id}, sec_uid = CONCAT(sec_key, '_', {$order_id})
                         WHERE sec_id = {$sec_id}", false);
        if (!$res) {
            sql_query('ROLLBACK', false);
            rb_layout_cache_delete_all((bool) $is_shop);
            rb_json_exit(array('status' => 'error', 'message' => 'Section order update failed'));
        }
    }

    $updated = array();

    foreach ($normalized as $mod) {
        $md_id = $mod['id'];
        $order_id = $mod['order_id'];
        $layout = $mod['layout'];
        $sec_key = $mod['sec_key'];
        $sec_uid = $mod['sec_uid'];
        if (isset($section_uids[$sec_key])) {
            $sec_uid = $section_uids[$sec_key];
        }

        $sql = "UPDATE {$table}
                SET md_order_id = {$order_id},
                    md_layout = '{$layout}',
                    md_sec_key = '{$sec_key}',
                    md_sec_uid = '{$sec_uid}'
                WHERE md_id = {$md_id}";
        $res = sql_query($sql, false);
        if (!$res) {
            $db_error = isset($GLOBALS['g5']['connect_db']) ? mysqli_error($GLOBALS['g5']['connect_db']) : 'sql_query failed';
            sql_query('ROLLBACK', false);
            rb_layout_cache_delete_all((bool) $is_shop);
            rb_json_exit(array(
                'status' => 'error',
                'message' => 'mod_sync_state update failed',
                'sql' => $sql,
                'db_error' => $db_error,
                'mod' => $mod
            ));
        }

        $updated[] = array(
            'id' => $md_id,
            'order_id' => $order_id,
            'layout' => $layout,
            'sec_key' => $sec_key,
            'sec_uid' => $sec_uid
        );
    }

    if (!sql_query('COMMIT', false)) {
        sql_query('ROLLBACK', false);
        rb_layout_cache_delete_all((bool) $is_shop);
        rb_json_exit(array('status' => 'error', 'message' => 'Could not commit module save transaction'));
    }

    rb_layout_cache_delete_all((bool) $is_shop);
    rb_json_exit(array('status' => 'success', 'updated' => $updated));
}

/* ===== sec_order: update section order + sec_uid 갱신 ===== */
if ($mod_type === "sec_order") {
    $order = isset($_POST['order']) ? $_POST['order'] : array();
    if ($order && is_array($order)) {
        $sec_table = $is_shop ? 'rb_section_shop' : 'rb_section';
        $mod_table = $is_shop ? 'rb_module_shop'  : 'rb_module';
        $ids = array();

        foreach ($order as $item) {
            $sec_id   = isset($item['id']) ? to_int($item['id']) : 0;
            $order_id = isset($item['order_id']) ? to_int($item['order_id']) : 0;
            if ($sec_id <= 0) continue;

            // 섹션 순서 갱신
            run_q("UPDATE {$sec_table} SET sec_order_id = {$order_id} WHERE sec_id = {$sec_id}");
            $ids[] = $sec_id;
        }

        // 해당 섹션들의 sec_uid 다시 계산
        if (count($ids)) {
            $in = implode(',', array_map('intval', $ids));
            run_q("UPDATE {$sec_table} SET sec_uid = CONCAT(sec_key, '_', sec_order_id) WHERE sec_id IN ({$in})");

            // ⬇ 섹션 내부 모듈들도 sec_uid 같이 갱신
            $res = sql_query("SELECT sec_id, sec_key, sec_order_id FROM {$sec_table} WHERE sec_id IN ({$in})");
            while ($row = sql_fetch_array($res)) {
                $sec_uid = $row['sec_key'] . '_' . $row['sec_order_id'];
                run_q("UPDATE {$mod_table} SET md_sec_key = '".esc($row['sec_key'])."', md_sec_uid = '".esc($sec_uid)."' WHERE md_sec_key = '".esc($row['sec_key'])."'");
            }
        }

        rb_layout_cache_delete_all((bool) $is_shop);
        echo "success"; exit;
    }
    echo "Invalid order data"; exit;
}

/* ===== sec_move_to_layout: 섹션의 레이아웃 문자열/숫자 모두 허용 ===== */
if ($mod_type === "sec_move_to_layout") {
    $maps_json = isset($_POST['maps']) ? $_POST['maps'] : '';
    $maps = $maps_json ? json_decode($maps_json, true) : array();

    if (!is_array($maps) || !count($maps)) { echo "Invalid maps"; exit; }

    $table = $is_shop ? 'rb_section_shop' : 'rb_section';

    foreach ($maps as $m) {
        $sec_id     = isset($m['sec_id']) ? to_int($m['sec_id']) : 0;
        $sec_layout = isset($m['sec_layout']) ? $m['sec_layout'] : '';
        if ($sec_id <= 0 || $sec_layout === '') continue;
        run_q("UPDATE {$table} SET sec_layout = '".esc($sec_layout)."' WHERE sec_id = {$sec_id}");
    }

    rb_layout_cache_delete_all((bool) $is_shop);
    echo "success"; exit;
}

/* ===== mod_update_sec: 모듈의 섹션 소속 키/UID 갱신 (NULL 허용) =====
   maps: [
     { md_sec_key: "sec_xxx", md_sec_uid: "sec_xxx_12", mod_ids: [1,2,3] },
     { md_sec_key: null, md_sec_uid: null, mod_ids: [4,5] }
   ]
*/
if ($mod_type === "mod_update_sec") {
    $maps_json = isset($_POST['maps']) ? $_POST['maps'] : '';
    $maps = $maps_json ? json_decode($maps_json, true) : array();

    if (!is_array($maps) || !count($maps)) { echo "Invalid maps"; exit; }

    $table = $is_shop ? 'rb_module_shop' : 'rb_module';
    rb_ensure_module_section_columns($table);

    foreach ($maps as $m) {
        $ids = isset($m['mod_ids']) && is_array($m['mod_ids']) ? $m['mod_ids'] : array();
        $ids = array_map('intval', $ids);
        $ids = array_filter($ids, function($v){ return $v > 0; });
        if (!count($ids)) continue;

        $in = implode(',', $ids);

        // 키/UID가 모두 null 이면 NULL 세팅
        if (array_key_exists('md_sec_key', $m) && array_key_exists('md_sec_uid', $m)
            && (is_null($m['md_sec_key']) && is_null($m['md_sec_uid']))) {
            run_q("UPDATE {$table} SET md_sec_key = '', md_sec_uid = '' WHERE md_id IN ({$in})");
        } else {
            $key = isset($m['md_sec_key']) ? esc($m['md_sec_key']) : '';
            $uid = isset($m['md_sec_uid']) ? esc($m['md_sec_uid']) : '';
            run_q("UPDATE {$table} SET md_sec_key = '{$key}', md_sec_uid = '{$uid}' WHERE md_id IN ({$in})");
        }
    }
    rb_layout_cache_delete_all((bool) $is_shop);
    echo "success"; exit;
}

/* ===== mod_move_to_layout: 모듈 md_layout 일괄 변경 (문자/숫자 허용) =====
   maps: [{ sec_layout: "L1", mod_ids: [1,2,3] }, ...]
*/
if ($mod_type === "mod_move_to_layout") {
    $maps_json = isset($_POST['maps']) ? $_POST['maps'] : '';
    $maps = $maps_json ? json_decode($maps_json, true) : array();

    if (!is_array($maps) || !count($maps)) { echo "Invalid maps"; exit; }

    $table = $is_shop ? 'rb_module_shop' : 'rb_module';

    foreach ($maps as $m) {
        $layout = isset($m['sec_layout']) ? $m['sec_layout'] : '';
        $ids    = isset($m['mod_ids']) && is_array($m['mod_ids']) ? $m['mod_ids'] : array();

        $ids = array_map('intval', $ids);
        $ids = array_filter($ids, function($v){ return $v > 0; });

        if ($layout === '' || !count($ids)) continue;

        $in = implode(',', $ids);
        run_q("UPDATE {$table} SET md_layout = '".esc(rb_module_save_layout($layout))."' WHERE md_id IN ({$in})");
    }

    rb_layout_cache_delete_all((bool) $is_shop);
    echo "success"; exit;
}

/* default */
echo "No action";
exit;
