<?php
if (!defined('_GNUBOARD_')) exit;

// 설치된 코어를 우선 사용하고 없는 보안 검사만 동일 규칙으로 보완한다.

if (!function_exists('get_super_admin_type')) {
    function get_super_admin_type($admin_type)
    {
        return $admin_type === 'super' ? 'super' : '';
    }
}

if (!function_exists('is_content_include_allowed')) {
    function is_content_include_allowed($path){
        if( !is_string($path) || $path === '' ){
            return false;
        }

        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if( !in_array($ext, array('php', 'htm', 'html')) ){
            return false;
        }

        $real = @realpath($path);
        if( $real !== false && defined('G5_DATA_PATH') ){
            $data_real = @realpath(G5_DATA_PATH);
            if( $data_real !== false ){
                $real_norm = str_replace('\\', '/', $real);
                $data_norm = rtrim(str_replace('\\', '/', $data_real), '/').'/';
                if( strpos($real_norm, $data_norm) === 0 ){
                    return false;
                }
            }
        }

        return true;
    }
}

if (!function_exists('is_disallowed_active_filename')) {
    function is_disallowed_active_filename($filename)
    {
        if (!is_string($filename)) return true;
        if (preg_match('/[\x00-\x1f\x7f]/', $filename)) return true;
        $filename = basename(str_replace('\\', '/', $filename));
        $filename = rtrim($filename, ' .');
        // 다중 확장자 및 Windows 대체 데이터 스트림 표기도 차단한다.
        return (bool) preg_match('/\.(?:svgz?|xhtml|xht|xml|xsl|xslt|mht|mhtml|htc)(?:[. :]|$)/i', $filename);
    }
}

function rb_admin_image_head_is_safe($head)
{
    return is_string($head) && strlen($head) >= 12
        && !preg_match('/<\?php|<\?=|<script|<html|<body|<svg|<iframe|<!doctype|<\?xml-stylesheet/i', $head);
}

if (!function_exists('get_admin_upload_image_ext')) {
    function get_admin_upload_image_ext($tmp_file)
    {
        if (!is_string($tmp_file) || $tmp_file === '' || !@is_file($tmp_file) || @filesize($tmp_file) < 12) {
            return '';
        }

        $size = @getimagesize($tmp_file);
        if (!is_array($size) || empty($size[2])) {
            return '';
        }

        // 기존 배너·쿠폰 이미지가 BMP를 받아 왔으므로 호환을 위해 BMP도 허용한다.
        $allowed = array(IMAGETYPE_GIF => 'gif', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_BMP => 'bmp');
        if (defined('IMAGETYPE_WEBP')) {
            $allowed[IMAGETYPE_WEBP] = 'webp';
        }
        if (!isset($allowed[$size[2]])) {
            return '';
        }

        $head = @file_get_contents($tmp_file, false, null, 0, 8192);
        if (!is_string($head) || strlen($head) < 12) {
            return '';
        }

        // getimagesize()와 별개로 파일 첫 바이트가 형식 서명과 일치해야 브라우저가 문서로 해석하지 않는다.
        $signatures = array(
            'gif' => '/^GIF8[79]a/',
            'jpg' => '/^\xFF\xD8\xFF/',
            'png' => '/^\x89PNG\r\n\x1A\n/',
            'bmp' => '/^BM/',
            'webp' => '/^RIFF.{4}WEBP/s',
        );
        $ext = $allowed[$size[2]];
        if (!preg_match($signatures[$ext], $head)) {
            return '';
        }

        // 이미지 헤더 안팎에 문서·스크립트 태그를 섞은 파일(폴리글랏)도 거부한다.
        // 압축된 이미지 자료에서 우연히 나올 수 있는 두 글자 '<?'는 오탐이 잦아 검사하지 않는다.
        if (!rb_admin_image_head_is_safe($head)) {
            return '';
        }

        return $ext;
    }
}

// 관리자 라이브러리는 extend 이후 로드될 수 있어 호출 시점에 확인합니다.
function rb_admin_check_upload_images($fields, $message)
{
    if (function_exists('admin_check_upload_images')) {
        admin_check_upload_images($fields, $message);
        return;
    }

    foreach ($fields as $field) {
        if (empty($_FILES[$field]['name'])) {
            continue;
        }
        $tmp = isset($_FILES[$field]['tmp_name']) ? $_FILES[$field]['tmp_name'] : '';
        if (!is_string($tmp) || !is_uploaded_file($tmp) || get_admin_upload_image_ext($tmp) === '') {
            alert($message);
        }
    }
}

if (!function_exists('get_sql_affected_rows')) {
    function get_sql_affected_rows($link=null)
    {
        global $g5;

        if (!$link) {
            $link = $g5['connect_db'];
        }

        // 5.6.68부터는 G5_MYSQLI_USE 설정과 실제 연결 방식이 다를 수 있다.
        if ($link instanceof mysqli) {
            return (int) mysqli_affected_rows($link);
        }
        return is_resource($link) && function_exists('mysql_affected_rows') ? (int) mysql_affected_rows($link) : 0;
    }
}

if (!function_exists('get_email_certify_token')) {
    function get_email_certify_token()
    {
        return get_random_token_string(16) . '.' . G5_SERVER_TIME;
    }
}

if (!function_exists('check_request_origin')) {
    function check_request_origin($redirect_url = '')
    {
        // 환경에 따라 opt-out 가능
        if (defined('G5_DISABLE_ORIGIN_CHECK') && G5_DISABLE_ORIGIN_CHECK) {
            return true;
        }

        // GET 요청은 검증하지 않음 (CSRF는 상태 변경 요청에만 의미 있음)
        $method = isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : '';
        if ($method === 'GET' || $method === 'HEAD') {
            return true;
        }

        if (!$redirect_url) {
            $redirect_url = defined('G5_URL') ? G5_URL : '/';
        }

        // Origin 우선, 없으면 Referer 사용
        $origin  = isset($_SERVER['HTTP_ORIGIN'])  ? trim($_SERVER['HTTP_ORIGIN'])  : '';
        $referer = isset($_SERVER['HTTP_REFERER']) ? trim($_SERVER['HTTP_REFERER']) : '';
        $source  = $origin !== '' ? $origin : $referer;

        if ($source === '') {
            alert('올바른 경로로 접근해 주십시오.', $redirect_url);
        }

        $source_host = @parse_url($source, PHP_URL_HOST);
        if (!$source_host) {
            alert('올바른 경로로 접근해 주십시오.', $redirect_url);
        }

        // config.php의 G5_URL에서 호스트 추출 (HTTP_HOST보다 신뢰할 수 있음)
        $server_host = defined('G5_URL') ? @parse_url(G5_URL, PHP_URL_HOST) : '';
        if (!$server_host) {
            $server_host = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : '';
            $colon = strpos($server_host, ':');
            if ($colon !== false) {
                $server_host = substr($server_host, 0, $colon);
            }
        }

        // www. 접두사 제거하여 비교 (www.example.com == example.com)
        $source_host = preg_replace('/^www\./i', '', $source_host);
        $server_host = preg_replace('/^www\./i', '', $server_host);

        if (!$server_host || strcasecmp($source_host, $server_host) !== 0) {
            alert('올바른 경로로 접근해 주십시오.', $redirect_url);
        }

        return true;
    }
}

function rb_legacy_security_mail_base_url($domain = null)
{
    if ($domain === null) {
        $domain = defined('G5_DOMAIN') ? G5_DOMAIN : '';
    }
    if (!is_string($domain) || $domain === '' || preg_match('/[\x00-\x20\x7f\\\\<>"\']/', $domain)) {
        return false;
    }
    $parts = @parse_url($domain);
    if (!$parts || empty($parts['scheme']) || !in_array(strtolower($parts['scheme']), array('http', 'https'), true)
        || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])
        || isset($parts['query']) || isset($parts['fragment'])) {
        return false;
    }
    // 호스트에는 포트 구분용 IPv6 대괄호 외의 URL 구문을 허용하지 않는다.
    $host = $parts['host'];
    if ($host[0] === '[') {
        if (substr($host, -1) !== ']' || !filter_var(substr($host, 1, -1), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) return false;
    } elseif (!preg_match('/^[a-z0-9](?:[a-z0-9.-]*[a-z0-9.])?$/i', $host)) {
        return false;
    }
    if ($host[0] !== '[') {
        if (strlen($host) > 254) return false;
        $hostname = substr($host, -1) === '.' ? substr($host, 0, -1) : $host;
        foreach (explode('.', $hostname) as $label) {
            if (!preg_match('/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/i', $label)) return false;
        }
    }
    if (isset($parts['port']) && ($parts['port'] < 1 || $parts['port'] > 65535)) return false;
    if (isset($parts['path']) && (preg_match('/%(?:0[0-9a-f]|1[0-9a-f]|7f|2f|5c)/i', $parts['path'])
        || preg_match('~(?:^|/)(?:\.|%2e){1,2}(?:/|$)~i', $parts['path']))) return false;

    return rtrim($domain, '/');
}

// 신 코어의 고정 도메인 정책을 유지한다. 구 코어만 기존 사이트 URL 규약을 따른다.
function rb_security_mail_base_url()
{
    if (function_exists('g5_security_mail_base_url')) return g5_security_mail_base_url();
    return rb_legacy_security_mail_base_url(defined('G5_DOMAIN') && G5_DOMAIN ? G5_DOMAIN : G5_URL);
}
function rb_require_security_mail_url()
{
    if (function_exists('g5_require_security_mail_url')) return g5_require_security_mail_url();
    $url = rb_security_mail_base_url();
    if ($url === false) { alert('메일 인증을 위한 사이트 주소를 확인해 주세요.'); exit; }
    return $url;
}
function rb_email_cert_key($member)
{
    return function_exists('get_email_cert_key') ? get_email_cert_key($member['mb_id'], $member['mb_datetime'])
        : md5($member['mb_ip'].$member['mb_datetime']);
}

function rb_core_table_has_column($table, $column)
{
    static $columns = array();
    if (!preg_match('/\A[A-Za-z0-9_]+\z/', (string)$table)) return false;
    if (!isset($columns[$table])) {
        $columns[$table] = array();
        $result = sql_query('SHOW COLUMNS FROM `'.$table.'`', false);
        if ($result) while ($row = sql_fetch_array($result)) $columns[$table][$row['Field']] = true;
    }
    return isset($columns[$table][$column]);
}

// 구 회원 테이블에서도 기본 가입·수정은 유지하고 동의 이력은 회원 메모에 보존한다.
function rb_member_consent_sql($marketing, $thirdparty, $log)
{
    global $g5;
    $sql = '';
    foreach (array('mb_marketing_agree'=>$marketing, 'mb_thirdparty_agree'=>$thirdparty) as $column=>$value) {
        if (rb_core_table_has_column($g5['member_table'], $column)) $sql .= ', '.$column.'='.(int)(bool)$value;
    }
    if ($log !== '') {
        $column = rb_core_table_has_column($g5['member_table'], 'mb_agree_log') ? 'mb_agree_log' : 'mb_memo';
        $sql .= ', '.$column."=CONCAT('".sql_real_escape_string($log)."', IFNULL(".$column.", ''))";
    }
    return $sql;
}

// Check the target board before reading a feed, a module, or its cache.
function rb_board_can_read($board)
{
    return rb_board_visible($board, true);
}

// 목록만 확인할 때도 그룹과 본인·성인인증 제한은 동일하게 적용한다.
function rb_board_visible($board, $read)
{
    global $g5, $member, $config;
    if (empty($board['bo_table'])) return false;
    if (function_exists('g5_board_visible')) return g5_board_visible($board, $read);

    $level = (int)($member['mb_level'] ?? 1);
    if ($level < (int)($board['bo_list_level'] ?? 1) || ($read && $level < (int)($board['bo_read_level'] ?? 1))) return false;
    $group = get_group($board['gr_id'], true);
    $id = (string)($member['mb_id'] ?? '');
    $super = $id !== '' && $id === (string)($config['cf_admin'] ?? '');
    $group_admin = $id !== '' && $id === (string)($group['gr_admin'] ?? '');
    if (!empty($group['gr_use_access']) && !$super && !$group_admin) {
        if ($id === '') return false;
        static $memberships = array();
        $key = $id.'|'.$board['gr_id'];
        if (!isset($memberships[$key])) {
            $gr_id = sql_real_escape_string($board['gr_id']);
            $mb_id = sql_real_escape_string($id);
            $row = sql_fetch("select gr_id from {$g5['group_member_table']} where gr_id = '$gr_id' and mb_id = '$mb_id'");
            $memberships[$key] = !empty($row['gr_id']);
        }
        if (!$memberships[$key]) return false;
    }

    $board_admin = $id !== '' && $id === (string)($board['bo_admin'] ?? '');
    $cert = $board['bo_use_cert'] ?? '';
    if (!$cert || empty($config['cf_cert_use']) || $super || $group_admin || $board_admin) return true;
    if ($id === '' || (!empty($member['mb_certify']) && strlen((string)($member['mb_dupinfo'] ?? '')) === 64)) return false;
    if ($cert === 'cert') return !empty($member['mb_certify']);
    if ($cert === 'adult') return !empty($member['mb_adult']);
    return true;
}

function rb_board_can_share_latest($board)
{
    global $config;
    if (function_exists('g5_board_public')) return g5_board_public($board);
    $group = get_group($board['gr_id'], true);
    return empty($group['gr_use_access']) && (int)$board['bo_list_level'] <= 1
        && (int)$board['bo_read_level'] <= 1
        && (empty($board['bo_use_cert']) || empty($config['cf_cert_use']));
}

function rb_visible_board_ids()
{
    global $g5;
    if (function_exists('g5_visible_board_ids')) return g5_visible_board_ids(true);

    $ids = array();
    $result = sql_query("select * from {$g5['board_table']}");
    while ($board = sql_fetch_array($result)) {
        if (rb_board_can_read($board)) $ids[] = "'".sql_real_escape_string($board['bo_table'])."'";
    }
    return $ids ? implode(',', $ids) : "''";
}

// Use the same category rules on core versions that lack the visibility library.
function rb_shop_visibility_sql($alias = '')
{
    if (function_exists('shop_item_visibility_sql')) return shop_item_visibility_sql($alias);

    global $g5, $member, $config;
    if (!empty($member['mb_id']) && $member['mb_id'] === ($config['cf_admin'] ?? '')) return '1=1';
    if ($alias === '') $alias = $g5['g5_shop_item_table'];
    if (!preg_match('/^[a-zA-Z0-9_]+$/D', $alias)) return '1=0';
    $cert = !empty($member['mb_id']) && !empty($member['mb_certify']);
    $adult = !empty($member['mb_id']) && !empty($member['mb_adult']);
    $refresh = $cert && strlen((string)($member['mb_dupinfo'] ?? '')) === 64;
    $deny = array();
    if (!$cert || $refresh) $deny[] = 'rb_visible_category.ca_cert_use <> 0';
    if (!$adult || $refresh) $deny[] = 'rb_visible_category.ca_adult_use <> 0';
    if (!$deny) return '1=1';
    return "not exists (select 1 from {$g5['g5_shop_category_table']} rb_visible_category"
        ." where rb_visible_category.ca_id in ({$alias}.ca_id, {$alias}.ca_id2, {$alias}.ca_id3)"
        ." and (".implode(' or ', $deny)."))";
}

function rb_shop_item_visible($it_id)
{
    if (function_exists('shop_item_visible')) return shop_item_visible($it_id);
    $visibility = rb_shop_visibility_sql();
    if ($visibility === '1=1') return true;

    global $g5;
    $id = sql_real_escape_string((string)$it_id);
    $row = sql_fetch("select it_id from {$g5['g5_shop_item_table']} where it_id = '$id' and {$visibility}");
    return !empty($row['it_id']);
}
// Per-member form tokens for the builder's own handlers, including older cores.
function rb_get_form_token($name, $member_id)
{
    if (function_exists('g5_get_form_token')) return g5_get_form_token($name, $member_id);

    $token = get_random_token_string(32);
    set_session('ss_form_token_'.$name, array('token' => $token, 'bind' => (string)$member_id, 'time' => G5_SERVER_TIME));
    return $token;
}

function rb_peek_form_token($name, $member_id, $token, $ttl = 1800)
{
    if (function_exists('g5_peek_form_token')) return g5_peek_form_token($name, $member_id, $token, $ttl);

    $saved = get_session('ss_form_token_'.$name);
    return is_array($saved) && isset($saved['token'], $saved['bind'], $saved['time'])
        && (string)$member_id !== '' && $saved['bind'] === (string)$member_id
        && is_string($token) && $token !== '' && is_string($saved['token']) && $saved['token'] !== ''
        && abs(G5_SERVER_TIME - (int)$saved['time']) <= $ttl
        && hash_equals($saved['token'], $token);
}

function rb_check_form_token($name, $member_id, $token, $ttl = 1800)
{
    if (function_exists('g5_check_form_token')) return g5_check_form_token($name, $member_id, $token, $ttl);

    $valid = rb_peek_form_token($name, $member_id, $token, $ttl);
    set_session('ss_form_token_'.$name, '');
    return $valid;
}

function rb_set_member_reconfirm($member_id)
{
    if (function_exists('g5_set_member_reconfirm')) {
        g5_set_member_reconfirm($member_id);
        return;
    }
    set_session('ss_member_reconfirm', array('mb_id' => (string)$member_id, 'time' => G5_SERVER_TIME));
}

function rb_check_member_reconfirm($member_id)
{
    if (function_exists('g5_check_member_reconfirm')) return g5_check_member_reconfirm($member_id);

    $saved = get_session('ss_member_reconfirm');
    return (string)$member_id !== '' && is_array($saved) && isset($saved['mb_id'], $saved['time'])
        && $saved['mb_id'] === (string)$member_id && (int)$saved['time'] <= G5_SERVER_TIME
        && G5_SERVER_TIME - (int)$saved['time'] <= 600;
}

function rb_admin_board_owner_check($board)
{
    if (function_exists('admin_board_owner_check')) return admin_board_owner_check($board['bo_table']);

    global $is_admin, $member;
    if ($is_admin === 'super') return true;
    if (empty($board['gr_id']) || empty($member['mb_id'])) return false;
    $group = get_group($board['gr_id']);
    return isset($group['gr_admin']) && (string)$group['gr_admin'] === (string)$member['mb_id'];
}
