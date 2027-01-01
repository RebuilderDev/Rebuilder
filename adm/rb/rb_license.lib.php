<?php
if (!defined('_GNUBOARD_')) {
    exit;
}

define('RB_LICENSE_API_BASE', 'https://rebuilder.co.kr/api/rb-license/v1');

/**
 * 이 테이블에는 공식 홈페이지가 발급한 설치 인증정보만 저장합니다.
 * 빌더의 실제 설치·업데이트 DB 구조는 공식 홈페이지 API에서만 내려옵니다.
 */
function rb_license_client_table_install()
{
    return sql_query("CREATE TABLE IF NOT EXISTS `rb_license_client` (
        `client_id` tinyint unsigned NOT NULL DEFAULT 1,
        `installation_uuid` char(36) NOT NULL DEFAULT '',
        `installation_secret` varchar(160) NOT NULL DEFAULT '',
        `registration_status` varchar(24) NOT NULL DEFAULT 'pending',
        `usage_type` varchar(32) NOT NULL DEFAULT '',
        `environment_type` varchar(20) NOT NULL DEFAULT 'unknown',
        `license_state` varchar(24) NOT NULL DEFAULT 'pending',
        `status_notice` varchar(255) NOT NULL DEFAULT '',
        `registered_at` datetime DEFAULT NULL,
        `last_checked_at` datetime DEFAULT NULL,
        `created_at` datetime NOT NULL,
        `updated_at` datetime NOT NULL,
        PRIMARY KEY (`client_id`)
    ) ENGINE=MyISAM DEFAULT CHARSET=utf8", false) ? true : false;
}

function rb_license_client_get()
{
    if (!rb_license_client_table_install()) {
        return array('error' => rb_license_db_failure_message('설치 인증 테이블 생성 실패'));
    }
    $row = sql_fetch("SELECT * FROM rb_license_client WHERE client_id=1 LIMIT 1", false);
    if (mysqli_errno($GLOBALS['g5']['connect_db'])) {
        return array('error' => rb_license_db_failure_message('설치 인증정보 조회 실패'));
    }
    return is_array($row) ? $row : array();
}

function rb_license_random_bytes($length)
{
    $bytes = false;
    if (function_exists('random_bytes')) {
        try {
            $bytes = random_bytes($length);
        } catch (Exception $e) {
            $bytes = false;
        }
    }
    if ($bytes === false && function_exists('openssl_random_pseudo_bytes')) {
        $strong = false;
        $bytes = openssl_random_pseudo_bytes($length, $strong);
        if (!$strong) {
            $bytes = false;
        }
    }
    return is_string($bytes) && strlen($bytes) === $length ? $bytes : false;
}

function rb_license_uuid_v4()
{
    $data = rb_license_random_bytes(16);
    if ($data === false) {
        return '';
    }
    $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
    $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
}

function rb_license_create_identity()
{
    $uuid = rb_license_uuid_v4();
    $secret_bytes = rb_license_random_bytes(32);
    if ($uuid === '' || $secret_bytes === false) {
        return array('error' => '안전한 설치 인증정보를 생성할 수 없는 서버 환경입니다.');
    }
    return array(
        'installation_uuid' => $uuid,
        'installation_secret' => 'RBC'.strtoupper(bin2hex($secret_bytes)),
    );
}

// 복제 등록 응답이 유실되어도 같은 토큰으로 같은 새 식별정보를 다시 만들 수 있게 합니다.
function rb_license_create_clone_identity($client, $install_token)
{
    if (empty($client['installation_uuid']) || empty($client['installation_secret'])) {
        return array('error' => '복제 원본의 설치 인증정보를 확인할 수 없습니다.');
    }
    $fingerprint = rb_license_server_fingerprint();
    $domain = rb_license_current_domain();
    $key = (string) $install_token.'|'.(string) $client['installation_secret'];
    $uuid_bytes = substr(hash_hmac(
        'sha256',
        'clone-uuid|'.$client['installation_uuid'].'|'.$fingerprint.'|'.$domain,
        $key,
        true
    ), 0, 16);
    $uuid_bytes[6] = chr((ord($uuid_bytes[6]) & 0x0f) | 0x40);
    $uuid_bytes[8] = chr((ord($uuid_bytes[8]) & 0x3f) | 0x80);
    $uuid = vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($uuid_bytes), 4));
    $secret = 'RBC'.strtoupper(hash_hmac(
        'sha256',
        'clone-secret|'.$client['installation_uuid'].'|'.$fingerprint.'|'.$domain,
        $key
    ));
    return array('installation_uuid' => $uuid, 'installation_secret' => $secret);
}

function rb_license_prepare_identity()
{
    $client = rb_license_client_get();
    if (isset($client['error'])) return $client;
    if (!empty($client['installation_uuid']) && !empty($client['installation_secret'])) {
        return $client;
    }

    $identity = rb_license_create_identity();
    if (isset($identity['error'])) {
        return $identity;
    }
    $uuid = $identity['installation_uuid'];
    $secret = $identity['installation_secret'];
    $now = defined('G5_TIME_YMDHIS') ? G5_TIME_YMDHIS : date('Y-m-d H:i:s');
    $saved = sql_query("INSERT INTO rb_license_client
            (client_id, installation_uuid, installation_secret, registration_status,
             usage_type, environment_type, license_state, status_notice, created_at, updated_at)
        VALUES
            (1, '".sql_real_escape_string($uuid)."', '".sql_real_escape_string($secret)."', 'pending',
             '', 'unknown', 'pending', '', '".sql_real_escape_string($now)."', '".sql_real_escape_string($now)."')
        ON DUPLICATE KEY UPDATE
            installation_uuid=IF(installation_uuid='', VALUES(installation_uuid), installation_uuid),
            installation_secret=IF(installation_secret='', VALUES(installation_secret), installation_secret),
            updated_at=VALUES(updated_at)", false);
    if (!$saved) {
        return array('error' => rb_license_db_failure_message('설치 인증정보 저장 실패'));
    }
    return rb_license_client_get();
}

function rb_license_current_domain()
{
    $host = isset($_SERVER['HTTP_HOST']) ? trim((string) $_SERVER['HTTP_HOST']) : '';
    if ($host === '' && isset($_SERVER['SERVER_NAME'])) {
        $host = trim((string) $_SERVER['SERVER_NAME']);
    }
    return substr($host, 0, 255);
}

function rb_license_server_fingerprint()
{
    $parts = array(
        defined('G5_PATH') ? G5_PATH : '',
        defined('G5_DATA_PATH') ? G5_DATA_PATH : '',
        defined('G5_MYSQL_HOST') ? G5_MYSQL_HOST : '',
        defined('G5_MYSQL_DB') ? G5_MYSQL_DB : '',
        isset($_SERVER['DOCUMENT_ROOT']) ? $_SERVER['DOCUMENT_ROOT'] : '',
        isset($_SERVER['SERVER_ADDR']) ? $_SERVER['SERVER_ADDR'] : '',
        function_exists('php_uname') ? php_uname('n') : '',
    );
    return hash('sha256', implode('|', $parts));
}

function rb_license_api_payload($client)
{
    return array(
        'installation_uuid' => isset($client['installation_uuid']) ? $client['installation_uuid'] : '',
        'installation_secret' => isset($client['installation_secret']) ? $client['installation_secret'] : '',
        'domain' => rb_license_current_domain(),
        'builder_version' => defined('RB_VER') ? RB_VER : '2.2.7',
        'gnuboard_version' => defined('G5_GNUBOARD_VER') ? G5_GNUBOARD_VER : '',
        'php_version' => PHP_VERSION,
        'server_fingerprint_hash' => rb_license_server_fingerprint(),
    );
}

function rb_license_db_reason($errno)
{
    $reasons = array(1044 => 'DB 접근 권한이 없습니다', 1045 => 'DB 계정 인증이 거절되었습니다',
        1054 => '필요한 DB 컬럼이 없습니다', 1061 => '같은 이름의 인덱스가 이미 있습니다',
        1062 => '중복된 DB 값입니다', 1064 => 'DB가 SQL 구문을 처리하지 못했습니다',
        1142 => 'DB 작업 권한이 없습니다', 1146 => '필요한 DB 테이블이 없습니다',
        1205 => 'DB 잠금 대기 시간이 초과되었습니다', 1213 => 'DB 작업 간 잠금 충돌이 발생했습니다',
        2002 => 'DB 서버에 연결하지 못했습니다', 2006 => 'DB 연결이 끊어졌습니다',
        2013 => 'DB 처리 중 연결이 끊어졌습니다');
    return isset($reasons[$errno]) ? $reasons[$errno] : 'DB가 요청을 처리하지 못했습니다';
}

function rb_license_db_failure_message($context)
{
    $errno = mysqli_errno($GLOBALS['g5']['connect_db']);
    return $context.': '.rb_license_db_reason($errno).' (DB '.$errno.').';
}

function rb_license_exception_result($error, $context)
{
    $type = get_class($error);
    $location = basename($error->getFile()).':'.$error->getLine();
    $code = 'php_exception';
    $reason = $type.' 오류';
    if (preg_match('/Call to undefined function ([A-Za-z0-9_\\\\]+)\(/', $error->getMessage(), $match)) {
        $reason = 'PHP 함수 '.$match[1].'()를 사용할 수 없습니다';
    }
    if ($error instanceof mysqli_sql_exception) {
        $code = 'database_error';
        $reason = rb_license_db_reason((int) $error->getCode()).' (DB '.(int) $error->getCode().')';
    }
    // 토큰·설치 비밀키·SQL 전문은 예외 응답이나 로그에 넣지 않습니다.
    error_log('[rb-license] '.$context.' '.$type.' at '.$location);
    return array('success' => false, 'code' => $code,
        'message' => $context.' 처리 실패: '.$reason.'. ('.$location.') ['.$code.']');
}

function rb_license_ajax_guard($context, $output_level)
{
    ini_set('display_errors', '0');
    $reserve = str_repeat(' ', 65536);
    register_shutdown_function(function() use ($context, $output_level, &$reserve) {
        $reserve = null;
        $error = error_get_last();
        if (!$error || !in_array($error['type'], array(E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR), true)) return;
        $reason = 'PHP 실행이 중단되었습니다';
        if (strpos($error['message'], 'Allowed memory size') !== false) $reason = 'PHP 메모리 한도를 초과했습니다';
        elseif (strpos($error['message'], 'Maximum execution time') !== false) $reason = 'PHP 실행시간 한도를 초과했습니다';
        $message = $context.' 실패: '.$reason.'. ('.basename($error['file']).':'.$error['line'].') [php_fatal]';
        set_session('ss_rb_db_update_result', array('success' => false, 'message' => $message));
        while (ob_get_level() > $output_level) ob_end_clean();
        if (!headers_sent()) {
            http_response_code(200);
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode(array('success' => false, 'message' => $message), JSON_UNESCAPED_UNICODE);
    });
}

function rb_license_curl_failure($errno)
{
    $reasons = array(5 => '인증 서버 통신에 사용하는 프록시 주소를 찾지 못했습니다',
        6 => '공식 인증 서버의 주소를 DNS에서 찾지 못했습니다',
        7 => '공식 인증 서버에 연결하지 못했습니다',
        28 => '공식 인증 서버 통신의 제한 시간이 초과되었습니다',
        35 => '공식 인증 서버와 TLS 암호화 연결을 맺지 못했습니다',
        52 => '공식 인증 서버가 응답 없이 연결을 종료했습니다',
        55 => '공식 인증 서버로 요청을 보내는 중 연결이 끊어졌습니다',
        56 => '공식 인증 서버의 응답을 받는 중 연결이 끊어졌습니다',
        60 => 'PHP가 공식 인증 서버의 SSL 인증서를 신뢰하지 못했습니다',
        77 => 'PHP가 SSL 검증용 CA 인증서 파일을 읽지 못했습니다');
    return isset($reasons[$errno]) ? $reasons[$errno] : '공식 인증 서버 통신에 실패했습니다';
}

function rb_license_prefers_https_stream($data_path = null)
{
    if ($data_path === null) $data_path = G5_DATA_PATH;
    return is_file($data_path.'/rb_license_https_stream.txt');
}

function rb_license_stream_failure($message)
{
    if (stripos($message, 'certificate verify failed') !== false) return 'PHP가 공식 인증 서버의 SSL 인증서를 신뢰하지 못했습니다';
    if (stripos($message, 'getaddrinfo') !== false || stripos($message, 'php_network_getaddresses') !== false) return '공식 인증 서버의 주소를 DNS에서 찾지 못했습니다';
    if (stripos($message, 'timed out') !== false) return '공식 인증 서버 통신의 제한 시간이 초과되었습니다';
    if (stripos($message, 'Connection refused') !== false) return '공식 인증 서버가 연결을 거절했습니다';
    if (stripos($message, 'Failed to enable crypto') !== false || stripos($message, 'SSL operation failed') !== false) return '공식 인증 서버와 TLS 암호화 연결을 맺지 못했습니다';
    return 'PHP HTTPS 통신이 정상적인 응답을 받지 못했습니다';
}

function rb_license_curl_ca_file()
{
    $ca_candidates = array(
        ini_get('curl.cainfo'),
        ini_get('openssl.cafile'),
        dirname(PHP_BINARY).'/curl-ca-bundle.crt',
        dirname(PHP_BINARY).'/extras/ssl/cacert.pem',
    );
    foreach ($ca_candidates as $ca_file) {
        // open_basedir 제한형 호스팅에서는 시스템 경로 조회 경고를 건너뜁니다.
        if ($ca_file && @is_readable($ca_file)) return $ca_file;
    }
    return '';
}

function rb_license_http_post($path, $payload)
{
    $url = RB_LICENSE_API_BASE.'/'.ltrim($path, '/');
    $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (!is_string($body)) {
        return array('success' => false, 'code' => 'request_encode_failed',
            'message' => '인증 요청의 JSON 생성 실패: '.json_last_error_msg().' [request_encode_failed]');
    }

    $response = false;
    $http_status = 0;
    $connection_error = '';
    $connection_code = 'connection_failed';
    // 별도 우회 파일을 설치한 환경에서만 PHP HTTPS 스트림으로 바로 통신합니다.
    // 네이티브 cURL 실행 중 PHP가 종료되면 예외 처리와 대체 통신도 실행되지 않습니다.
    // 일반 배포본은 기존 cURL 경로를 유지합니다. 명시적으로 우회한 환경에서는
    // HTTPS 지원이 없더라도 cURL을 재실행하지 않고 해당 설정 오류를 알려줍니다.
    $use_stream_only = rb_license_prefers_https_stream();
    if ($use_stream_only) {
        if (!(bool) ini_get('allow_url_fopen')) {
            return array('success' => false, 'code' => 'https_stream_disabled',
                'message' => 'HTTPS 인증 통신을 사용할 수 없습니다: PHP 설정 allow_url_fopen이 꺼져 있습니다. [https_stream_disabled]');
        }
        if (!function_exists('file_get_contents') || !function_exists('stream_get_wrappers') || !in_array('https', stream_get_wrappers(), true)) {
            return array('success' => false, 'code' => 'https_stream_unavailable',
                'message' => 'HTTPS 인증 통신을 사용할 수 없습니다: PHP의 HTTPS 스트림 지원이 없습니다. [https_stream_unavailable]');
        }
        $connection_code = 'https_stream_failed';
    }
    if (!$use_stream_only && function_exists('curl_init')) {
        $ch = false;
        try {
            $ch = curl_init($url);
            if ($ch === false) {
                $connection_code = 'curl_init_failed';
                $connection_error = 'cURL 통신 초기화에 실패했습니다.';
            } else {
                $curl_options = array(
                    CURLOPT_POST => true,
                    CURLOPT_POSTFIELDS => $body,
                    CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Accept: application/json'),
                    CURLOPT_USERAGENT => 'Rebuilder/'.(defined('RB_VER') ? RB_VER : '2.2.7'),
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_CONNECTTIMEOUT => 10,
                    CURLOPT_TIMEOUT => 30,
                    CURLOPT_SSL_VERIFYHOST => 2,
                    CURLOPT_SSL_VERIFYPEER => true,
                    CURLOPT_FOLLOWLOCATION => false,
                    CURLOPT_ENCODING => '',
                );
                $ca_file = rb_license_curl_ca_file();
                if ($ca_file) $curl_options[CURLOPT_CAINFO] = $ca_file;
                if (!curl_setopt_array($ch, $curl_options)) {
                    $connection_code = 'curl_setup_failed';
                    $connection_error = 'cURL 통신 설정에 실패했습니다.';
                } else {
                    $response = curl_exec($ch);
                    $http_status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
                    if ($response === false) {
                        $errno = curl_errno($ch);
                        $connection_code = 'curl_'.$errno;
                        $connection_error = rb_license_curl_failure($errno).' (cURL '.$errno.': '.curl_error($ch).')';
                    }
                }
            }
        } catch (Throwable $error) {
            $failure = rb_license_exception_result($error, '인증 서버 cURL 통신');
            $response = false;
            $connection_code = 'curl_exception';
            $connection_error = $failure['message'];
        } finally {
            if ($ch !== false && $ch !== null) {
                if (PHP_VERSION_ID < 80000) curl_close($ch);
                $ch = null;
            }
        }
    }

    // 일부 로컬 PHP는 cURL과 OpenSSL의 CA 설정이 서로 다르므로 검증을 유지한 대체 통신을 시도합니다.
    if ($response === false && function_exists('file_get_contents')) {
        try {
            $context = stream_context_create(array(
                'http' => array(
                    'method' => 'POST',
                    'header' => "Content-Type: application/json\r\nAccept: application/json\r\n",
                    'content' => $body,
                    'timeout' => 30,
                    'ignore_errors' => true,
                    'follow_location' => 0,
                ),
                'ssl' => array(
                    'verify_peer' => true,
                    'verify_peer_name' => true,
                    'allow_self_signed' => false,
                ),
            ));
            $http_response_header = array();
            if (function_exists('error_clear_last')) error_clear_last();
            $stream_warnings = array();
            if ($use_stream_only) {
                set_error_handler(function($severity, $message) use (&$stream_warnings) {
                    if (count($stream_warnings) < 8) $stream_warnings[] = (string) $message;
                    return true;
                }, E_WARNING | E_USER_WARNING);
            }
            try {
                $response = @file_get_contents($url, false, $context);
            } finally {
                if ($use_stream_only) restore_error_handler();
            }
            $http_status = 0;
            foreach ($http_response_header as $response_header) {
                if (preg_match('~^HTTP/\S+\s+(\d{3})\b~i', $response_header, $status_match)) {
                    $http_status = (int) $status_match[1];
                }
            }
            if ($response === false) {
                $last_error = error_get_last();
                $stream_error = implode(' / ', array_unique($stream_warnings));
                if ($stream_error === '' && isset($last_error['message'])) $stream_error = $last_error['message'];
                if ($use_stream_only) $connection_error = rb_license_stream_failure($stream_error);
                if ($stream_error !== '') {
                    $connection_error .= ($connection_error !== '' ? ' / ' : '').$stream_error;
                }
            }
        } catch (Throwable $error) {
            $failure = rb_license_exception_result($error, '인증 서버 대체 통신');
            $response = false;
            if ($use_stream_only) $connection_code = 'https_stream_exception';
            $connection_error .= ($connection_error !== '' ? ' / ' : '').$failure['message'];
        }
    }

    if ($response === '') {
        return array('success' => false, 'code' => 'empty_response',
            'message' => '공식 인증 서버가 처리 결과 없이 빈 응답을 반환했습니다. (HTTP '.$http_status.') [empty_response]');
    }
    if ($response === false) {
        $detail = $connection_error !== '' ? ' ('.$connection_error.')' : '';
        return array(
            'success' => false,
            'code' => $http_status >= 400 ? 'http_error' : $connection_code,
            'message' => $http_status >= 400
                ? '공식 인증 서버가 빈 오류 응답을 반환했습니다. (HTTP '.$http_status.')'
                : '공식 인증 서버 통신 실패'.$detail.' ['.$connection_code.']',
        );
    }
    if (strlen($response) > 5 * 1024 * 1024) {
        return array('success' => false, 'code' => 'response_too_large',
            'message' => '공식 인증 서버 응답이 크기 제한 5MB를 초과했습니다. ('.strlen($response).'바이트) [response_too_large]');
    }

    $decoded = json_decode(trim($response), true);
    if (!is_array($decoded) || !isset($decoded['success']) || !is_bool($decoded['success'])) {
        return array('success' => false, 'code' => 'invalid_response',
            'message' => '공식 인증 서버가 올바른 JSON 인증 응답을 반환하지 않았습니다. (HTTP '.$http_status.')');
    }
    if ($decoded['success'] === false) {
        $message = isset($decoded['error']['message']) && is_string($decoded['error']['message'])
            ? trim($decoded['error']['message']) : '요청을 처리하지 못했습니다.';
        $error_code = isset($decoded['error']['code']) && is_string($decoded['error']['code']) ? $decoded['error']['code'] : '';
        if ($error_code !== '' && strpos($message, '['.$error_code.']') === false) $message .= ' ['.$error_code.']';
        return array(
            'success' => false,
            'code' => $error_code,
            'message' => $message,
        );
    }
    if ($http_status < 200 || $http_status >= 300) {
        return array('success' => false, 'code' => 'http_error',
            'message' => '공식 인증 서버 요청이 실패했습니다. (HTTP '.$http_status.')');
    }
    return array('success' => true, 'data' => isset($decoded['data']) && is_array($decoded['data']) ? $decoded['data'] : array());
}

function rb_license_save_status($data, $registered = false)
{
    $registration_status = isset($data['installation_status'])
        ? substr((string) $data['installation_status'], 0, 24)
        : (isset($data['state']) ? substr((string) $data['state'], 0, 24) : 'registered');
    $usage_type = isset($data['usage_type']) ? substr((string) $data['usage_type'], 0, 32) : '';
    $environment = isset($data['environment_type']) ? substr((string) $data['environment_type'], 0, 20) : 'unknown';
    $license_state = isset($data['license_state']) ? substr((string) $data['license_state'], 0, 24) : 'pending';
    $notice = isset($data['notice']) ? substr((string) $data['notice'], 0, 255) : '';
    return sql_query("UPDATE rb_license_client
                         SET registration_status='".sql_real_escape_string($registration_status)."',
                             usage_type=IF('".sql_real_escape_string($usage_type)."'='', usage_type, '".sql_real_escape_string($usage_type)."'),
                             environment_type='".sql_real_escape_string($environment)."',
                             license_state='".sql_real_escape_string($license_state)."',
                             status_notice='".sql_real_escape_string($notice)."',
                             registered_at=".($registered ? 'IFNULL(registered_at, NOW())' : 'registered_at').",
                             last_checked_at=NOW(), updated_at=NOW()
                       WHERE client_id=1", false) ? true : false;
}

function rb_license_save_replacement_identity($identity, $data)
{
    if (empty($identity['installation_uuid']) || empty($identity['installation_secret'])) {
        return false;
    }
    $registration_status = isset($data['installation_status'])
        ? substr((string) $data['installation_status'], 0, 24)
        : (isset($data['state']) ? substr((string) $data['state'], 0, 24) : 'registered');
    $usage_type = isset($data['usage_type']) ? substr((string) $data['usage_type'], 0, 32) : '';
    $environment = isset($data['environment_type']) ? substr((string) $data['environment_type'], 0, 20) : 'unknown';
    $license_state = isset($data['license_state']) ? substr((string) $data['license_state'], 0, 24) : 'pending';
    $notice = isset($data['notice']) ? substr((string) $data['notice'], 0, 255) : '';
    return sql_query("UPDATE rb_license_client
                         SET installation_uuid='".sql_real_escape_string($identity['installation_uuid'])."',
                             installation_secret='".sql_real_escape_string($identity['installation_secret'])."',
                             registration_status='".sql_real_escape_string($registration_status)."',
                             usage_type='".sql_real_escape_string($usage_type)."',
                             environment_type='".sql_real_escape_string($environment)."',
                             license_state='".sql_real_escape_string($license_state)."',
                             status_notice='".sql_real_escape_string($notice)."',
                             registered_at=NOW(), last_checked_at=NOW(), updated_at=NOW()
                       WHERE client_id=1", false) ? true : false;
}

function rb_license_register_token($install_token, $registration_mode = 'clone')
{
    $install_token = preg_replace('/[^A-Z0-9]/', '', strtoupper((string) $install_token));
    if (!preg_match('/^RBI[A-F0-9]{32}$/', $install_token)) {
        return array('success' => false, 'message' => '인증 토큰 형식을 확인해 주세요.');
    }
    $client = rb_license_client_get();
    if (isset($client['error'])) return array('success' => false, 'message' => $client['error']);
    $is_clone_registration = !empty($client['registered_at'])
        && isset($client['registration_status'])
        && $client['registration_status'] === 'clone_pending';
    if (!$is_clone_registration) {
        $client = rb_license_prepare_identity();
    }
    if (isset($client['error'])) {
        return array('success' => false, 'message' => $client['error']);
    }
    if (!empty($client['registered_at']) && $client['registration_status'] !== 'pending' && !$is_clone_registration) {
        return array('success' => false, 'message' => '이미 인증 토큰이 등록된 빌더입니다.');
    }
    $request_client = $client;
    if ($is_clone_registration) {
        $identity = rb_license_create_clone_identity($client, $install_token);
        if (isset($identity['error'])) {
            return array('success' => false, 'message' => $identity['error']);
        }
        $request_client['installation_uuid'] = $identity['installation_uuid'];
        $request_client['installation_secret'] = $identity['installation_secret'];
    }
    $payload = rb_license_api_payload($request_client);
    $payload['install_token'] = $install_token;
    if ($is_clone_registration) {
        $payload['source_installation_uuid'] = $client['installation_uuid'];
        $payload['source_installation_secret'] = $client['installation_secret'];
        $payload['registration_mode'] = $registration_mode === 'move' ? 'move' : 'clone';
    }
    $response = rb_license_http_post('register.php', $payload);
    if (empty($response['success'])) {
        return $response;
    }
    $saved = $is_clone_registration
        ? rb_license_save_replacement_identity($identity, $response['data'])
        : rb_license_save_status($response['data'], true);
    if (!$saved) {
        return array('success' => false, 'message' => rb_license_db_failure_message('등록된 설치 인증정보 저장 실패'));
    }
    return array('success' => true, 'data' => $response['data']);
}

/**
 * 공식 인증 서버가 설치정보 없음 또는 사용중지를 명확히 응답한 경우에만
 * 로컬 표시상태를 동기화합니다. 통신·SSL 장애에는 기존 인증을 유지합니다.
 */
function rb_license_handle_remote_auth_failure($response)
{
    if (!is_array($response) || !empty($response['success']) || empty($response['code'])) {
        return '';
    }

    $code = (string) $response['code'];
    $now = defined('G5_TIME_YMDHIS') ? G5_TIME_YMDHIS : date('Y-m-d H:i:s');
    if ($code === 'invalid_credential') {
        $updated = sql_query("UPDATE rb_license_client
                                SET installation_uuid='', installation_secret='',
                                    registration_status='pending', usage_type='',
                                    environment_type='unknown', license_state='pending',
                                    status_notice='', registered_at=NULL,
                                    last_checked_at='".sql_real_escape_string($now)."',
                                    updated_at='".sql_real_escape_string($now)."'
                              WHERE client_id=1", false);
        return $updated ? 'token_required' : '';
    }

    if ($code === 'installation_disabled') {
        $notice = isset($response['message']) && trim((string) $response['message']) !== ''
            ? trim((string) $response['message'])
            : '사용이 중지된 설치입니다.';
        $updated = sql_query("UPDATE rb_license_client
                                SET registration_status='disabled', license_state='suspended',
                                    status_notice='".sql_real_escape_string(substr($notice, 0, 255))."',
                                    last_checked_at='".sql_real_escape_string($now)."',
                                    updated_at='".sql_real_escape_string($now)."'
                              WHERE client_id=1", false);
        return $updated ? 'disabled' : '';
    }

    return '';
}

function rb_service_version_valid($version)
{
    return is_string($version) && preg_match('/^[0-9]{1,9}(?:\.[0-9]{1,9}){1,7}$/D', $version);
}

// 인증 응답 전체를 저장하지 않고, 버전관리에 사용하는 키와 배포 버전만 보관합니다.
function rb_service_version_map($versions)
{
    $result = array();
    if (!is_array($versions)) return $result;
    foreach ($versions as $key => $version) {
        if (preg_match('/^[A-Za-z0-9_]{1,80}$/D', $key) && rb_service_version_valid($version)) {
            $result[$key] = $version;
        }
    }
    return $result;
}

function rb_service_versions_cache_write($versions)
{
    if (!defined('G5_DATA_PATH') || !function_exists('file_put_contents')
        || !function_exists('rename') || !function_exists('unlink')) return;
    $versions = rb_service_version_map($versions);
    if (!$versions) return;
    $json = json_encode($versions);
    if ($json === false || strlen($json) > 65536) return;

    // 파일을 완성한 뒤 교체해 갱신에 실패해도 이전 목록을 유지합니다.
    $path = G5_DATA_PATH.'/cache/rb_service_versions.json';
    $temp = $path.'.'.uniqid('', true).'.tmp';
    try {
        if (@file_put_contents($temp, $json, LOCK_EX) === strlen($json) && @rename($temp, $path)) return;
    } finally {
        if (is_file($temp)) @unlink($temp);
    }
}

function rb_service_versions_cache_read()
{
    if (!defined('G5_DATA_PATH') || !function_exists('file_get_contents')) return array();
    $path = G5_DATA_PATH.'/cache/rb_service_versions.json';
    try {
        if (!is_file($path)) return array();
        $json = @file_get_contents($path, false, null, 0, 65537);
    } catch (Throwable $error) {
        return array();
    }
    if ($json === false || strlen($json) > 65536) return array();
    return rb_service_version_map(json_decode($json, true, 4));
}

// 버전관리 화면에서만 공개 목록을 조회합니다. 인증정보와 설치된 기능 목록은 보내지 않습니다.
function rb_service_versions_fetch()
{
    $url = RB_LICENSE_API_BASE.'/versions.json?v='.time();
    $headers = array('Accept: application/json', 'Cache-Control: no-cache');
    $json = false;
    if (!rb_license_prefers_https_stream() && function_exists('curl_init')) {
        $ch = curl_init($url);
        if ($ch !== false) {
            try {
                $options = array(
                    CURLOPT_HTTPHEADER => $headers,
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_CONNECTTIMEOUT => 1,
                    CURLOPT_TIMEOUT => 2,
                    CURLOPT_SSL_VERIFYHOST => 2,
                    CURLOPT_SSL_VERIFYPEER => true,
                    CURLOPT_FOLLOWLOCATION => false,
                    CURLOPT_MAXFILESIZE => 65536,
                );
                $ca_file = rb_license_curl_ca_file();
                if ($ca_file) $options[CURLOPT_CAINFO] = $ca_file;
                if (curl_setopt_array($ch, $options)) {
                    $json = curl_exec($ch);
                    if ($json !== false && (int) curl_getinfo($ch, CURLINFO_HTTP_CODE) !== 200) return array();
                }
            } finally {
                if (PHP_VERSION_ID < 80000) curl_close($ch);
            }
        }
    }
    if ($json === false && function_exists('file_get_contents') && ini_get('allow_url_fopen')) {
        $context = stream_context_create(array(
            'http' => array('method' => 'GET', 'header' => implode("\r\n", $headers),
                'timeout' => 2, 'follow_location' => 0),
            'ssl' => array('verify_peer' => true, 'verify_peer_name' => true),
        ));
        $http_response_header = array();
        $json = @file_get_contents($url, false, $context, 0, 65537);
        if ($json === false) return array();
        $response_headers = function_exists('http_get_last_response_headers') ? http_get_last_response_headers() : $http_response_header;
        if (empty($response_headers[0]) || !preg_match('~^HTTP/\S+\s+200\b~i', $response_headers[0])) return array();
    }
    if (!is_string($json) || strlen($json) > 65536) return array();
    $versions = json_decode(preg_replace('/^\xEF\xBB\xBF/', '', $json), false, 4);
    return is_object($versions) ? rb_service_version_map((array) $versions) : array();
}

function rb_service_versions_for_admin($check)
{
    // 이번 요청에서 라이선스를 확인했다면 같은 응답의 버전을 곧바로 사용합니다.
    if (!empty($check['success']) && isset($check['data']['service_versions'])) {
        $versions = rb_service_version_map($check['data']['service_versions']);
        if ($versions) return $versions;
    }

    $cached = rb_service_versions_cache_read();
    try {
        $versions = rb_service_versions_fetch();
        if (!$versions) return $cached;
        if ($versions !== $cached) rb_service_versions_cache_write($versions);
    } catch (Throwable $error) {
        // 캐시를 쓸 수 없는 호스팅에서도 방금 받은 목록은 표시합니다.
        return !empty($versions) ? $versions : $cached;
    }
    return $versions;
}

function rb_license_check_remote()
{
    $client = rb_license_client_get();
    if (isset($client['error'])) return array('success' => false, 'message' => $client['error']);
    if (empty($client['installation_uuid']) || empty($client['installation_secret']) || empty($client['registered_at'])) {
        return array('success' => false, 'code' => 'token_required', 'message' => '인증 토큰을 먼저 등록해 주세요.');
    }
    $response = rb_license_http_post('check.php', rb_license_api_payload($client));
    if (!empty($response['success'])) {
        if (!rb_license_save_status($response['data'], false)) {
            return array('success' => false, 'message' => rb_license_db_failure_message('설치 인증상태 저장 실패'));
        }
        if (isset($response['data']['service_versions'])) {
            try {
                rb_service_versions_cache_write($response['data']['service_versions']);
            } catch (Throwable $error) {
                // 버전 목록을 저장하지 못하더라도 설치 인증과 DB 업데이트는 계속 진행합니다.
            }
        }
    } else {
        $failure_state = rb_license_handle_remote_auth_failure($response);
        if ($failure_state === 'token_required') {
            return array(
                'success' => false,
                'code' => 'token_required',
                'message' => '인증 토큰을 다시 등록해 주세요.',
            );
        }
    }
    return $response;
}

function rb_license_fetch_schema()
{
    $client = rb_license_client_get();
    if (isset($client['error'])) return array('success' => false, 'message' => $client['error']);
    if (empty($client['installation_uuid']) || empty($client['installation_secret']) || empty($client['registered_at'])) {
        return array('success' => false, 'code' => 'token_required', 'message' => '인증 토큰을 먼저 등록해 주세요.');
    }
    $payload = rb_license_api_payload($client);
    $payload['g5_table_prefix'] = defined('G5_TABLE_PREFIX') ? G5_TABLE_PREFIX : 'g5_';
    $payload['g5_shop_table_prefix'] = defined('G5_SHOP_TABLE_PREFIX') ? G5_SHOP_TABLE_PREFIX : 'g5_shop_';
    $response = rb_license_http_post('schema.php', $payload);
    $failure_state = rb_license_handle_remote_auth_failure($response);
    if ($failure_state === 'token_required') {
        return array(
            'success' => false,
            'code' => 'token_required',
            'message' => '인증 토큰을 다시 등록해 주세요.',
        );
    }
    return $response;
}

function rb_license_valid_identifier($name)
{
    return is_string($name) && preg_match('/^[A-Za-z0-9_]{1,64}$/', $name);
}

function rb_license_apply_bootstrap_sql($statements, &$changed)
{
    if (!is_array($statements)) {
        return '최초 설치 구조가 올바르지 않습니다.';
    }
    foreach ($statements as $sql) {
        $sql = trim((string) $sql);
        if (!preg_match('/^CREATE\s+TABLE\s+IF\s+NOT\s+EXISTS\s+`([A-Za-z0-9_]+)`\s*\(/i', $sql, $match)
            || strpos($sql, ';') !== false || strlen($sql) > 100000) {
            return '최초 설치 구조의 안전성을 확인할 수 없습니다.';
        }
        $table = $match[1];
        $before = sql_fetch("SELECT COUNT(*) AS cnt
                               FROM information_schema.TABLES
                              WHERE TABLE_SCHEMA='".sql_real_escape_string(G5_MYSQL_DB)."'
                                AND TABLE_NAME='".sql_real_escape_string($table)."'", false);
        if (!sql_query($sql, false)) {
            return rb_license_db_failure_message('['.$table.'] 기본 테이블 생성 실패');
        }
        if (empty($before['cnt'])) {
            $changed = true;
        }
    }
    return '';
}

function rb_license_schema_table_options($table, $info, &$error)
{
    global $g5;
    $error = '';
    if (empty($info['options'])) {
        return '';
    }
    if (!is_array($info['options'])) {
        $error = '['.$table.'] 테이블 옵션이 올바르지 않습니다.';
        return '';
    }

    $engine = isset($info['options']['engine']) ? (string) $info['options']['engine'] : '';
    $charset = isset($info['options']['charset']) ? strtolower((string) $info['options']['charset']) : '';
    $collation = isset($info['options']['collation']) ? strtolower((string) $info['options']['collation']) : '';
    if ($charset === 'g5_member' || $collation === 'g5_member') {
        $member_table = isset($g5['member_table']) ? (string) $g5['member_table'] : '';
        $member_charset = array();
        if (rb_license_valid_identifier($member_table)) {
            $member_charset = sql_fetch("SELECT CCSA.CHARACTER_SET_NAME AS charset_name,
                                                T.TABLE_COLLATION AS collation_name
                                           FROM information_schema.TABLES T
                                           JOIN information_schema.COLLATION_CHARACTER_SET_APPLICABILITY CCSA
                                             ON CCSA.COLLATION_NAME=T.TABLE_COLLATION
                                          WHERE T.TABLE_SCHEMA='".sql_real_escape_string(G5_MYSQL_DB)."'
                                            AND T.TABLE_NAME='".sql_real_escape_string($member_table)."'
                                          LIMIT 1", false);
        }
        $detected_charset = !empty($member_charset['charset_name']) ? strtolower($member_charset['charset_name']) : 'utf8mb4';
        $detected_collation = !empty($member_charset['collation_name']) ? strtolower($member_charset['collation_name']) : 'utf8mb4_unicode_ci';
        if (!in_array($detected_charset, array('utf8', 'utf8mb4'), true)
            || !preg_match('/^[a-z0-9_]{1,64}$/', $detected_collation)
            || strpos($detected_collation, $detected_charset.'_') !== 0) {
            $detected_charset = 'utf8mb4';
            $detected_collation = 'utf8mb4_unicode_ci';
        }
        $charset = $detected_charset;
        $collation = $detected_collation;
    }
    if ($engine !== '' && !in_array(strtolower($engine), array('innodb', 'myisam'), true)) {
        $error = '['.$table.'] 테이블 엔진을 확인할 수 없습니다.';
        return '';
    }
    if ($charset !== '' && !in_array($charset, array('utf8', 'utf8mb4'), true)) {
        $error = '['.$table.'] 문자셋을 확인할 수 없습니다.';
        return '';
    }
    if ($collation !== ''
        && (!preg_match('/^[a-z0-9_]{1,64}$/', $collation)
            || $charset === ''
            || strpos($collation, $charset.'_') !== 0)) {
        $error = '['.$table.'] 정렬규칙을 확인할 수 없습니다.';
        return '';
    }

    $sql = '';
    if ($engine !== '') {
        $sql .= ' ENGINE='.$engine;
    }
    if ($charset !== '') {
        $sql .= ' DEFAULT CHARACTER SET '.$charset;
    }
    if ($collation !== '') {
        $sql .= ' COLLATE '.$collation;
    }
    return $sql;
}

function rb_license_schema_indexes($table, $info, &$error)
{
    $error = '';
    $indexes = array();
    if (empty($info['indexes'])) {
        return $indexes;
    }
    if (!is_array($info['indexes'])) {
        $error = '['.$table.'] 인덱스 구조가 올바르지 않습니다.';
        return $indexes;
    }
    foreach ($info['indexes'] as $index_name => $columns) {
        if (!rb_license_valid_identifier($index_name) || !is_array($columns) || !$columns) {
            $error = '['.$table.'] 인덱스 정보를 확인할 수 없습니다.';
            return array();
        }
        $safe_columns = array();
        foreach ($columns as $column) {
            if (!rb_license_valid_identifier($column)) {
                $error = '['.$table.'] 인덱스 컬럼을 확인할 수 없습니다.';
                return array();
            }
            $safe_columns[] = '`'.$column.'`';
        }
        $indexes[$index_name] = $safe_columns;
    }
    return $indexes;
}

function rb_license_apply_schema_tables($schema, &$changed)
{
    if (empty($schema['tables']) || !is_array($schema['tables'])) {
        return 'DB 업데이트 구조가 올바르지 않습니다.';
    }
    foreach ($schema['tables'] as $table => $info) {
        if (!rb_license_valid_identifier($table) || empty($info['columns']) || !is_array($info['columns'])) {
            return 'DB 업데이트 테이블 정보를 확인할 수 없습니다.';
        }

        $option_error = '';
        $table_options = rb_license_schema_table_options($table, $info, $option_error);
        if ($option_error !== '') {
            return $option_error;
        }
        $index_error = '';
        $indexes = rb_license_schema_indexes($table, $info, $index_error);
        if ($index_error !== '') {
            return $index_error;
        }

        $exists = sql_fetch("SELECT COUNT(*) AS cnt
                               FROM information_schema.TABLES
                              WHERE TABLE_SCHEMA='".sql_real_escape_string(G5_MYSQL_DB)."'
                                AND TABLE_NAME='".sql_real_escape_string($table)."'", false);
        if (empty($exists['cnt'])) {
            $definitions = array();
            foreach ($info['columns'] as $column => $definition) {
                $definition = trim((string) $definition);
                if (!rb_license_valid_identifier($column) || $definition === '' || strlen($definition) > 1000
                    || strpos($definition, ';') !== false || strpos($definition, '--') !== false
                    || strpos($definition, '/*') !== false) {
                    return '['.$table.'] 생성 구조를 확인할 수 없습니다.';
                }
                $definitions[] = '`'.$column.'` '.$definition;
            }
            if (!empty($info['primary_key'])) {
                if (!rb_license_valid_identifier($info['primary_key'])) {
                    return '['.$table.'] 기본키 정보를 확인할 수 없습니다.';
                }
                $definitions[] = 'PRIMARY KEY (`'.$info['primary_key'].'`)';
            }
            foreach ($indexes as $index_name => $index_columns) {
                $definitions[] = 'KEY `'.$index_name.'` ('.implode(', ', $index_columns).')';
            }
            if (!sql_query('CREATE TABLE `'.$table.'` ('.implode(', ', $definitions).')'.$table_options, false)) {
                return rb_license_db_failure_message('['.$table.'] 테이블 생성 실패');
            }
            $changed = true;
            continue;
        }

        $add_columns = array();
        $added_column_names = array();
        foreach ($info['columns'] as $column => $definition) {
            $definition = trim((string) $definition);
            if (!rb_license_valid_identifier($column) || $definition === '' || strlen($definition) > 1000
                || strpos($definition, ';') !== false || strpos($definition, '--') !== false
                || strpos($definition, '/*') !== false) {
                return '['.$table.'] 컬럼 구조를 확인할 수 없습니다.';
            }
            $column_result = sql_query("SHOW COLUMNS FROM `{$table}` WHERE Field='".sql_real_escape_string($column)."'", false);
            if (!$column_result) {
                return rb_license_db_failure_message('['.$table.'] ['.$column.'] 컬럼 조회 실패');
            }
            if (mysqli_num_rows($column_result) === 0) {
                $add_columns[] = 'ADD `'.$column.'` '.$definition;
                $added_column_names[] = $column;
            }
        }
        if ($add_columns && !sql_query('ALTER TABLE `'.$table.'` '.implode(', ', $add_columns), false)) {
            return rb_license_db_failure_message('['.$table.'] 컬럼 업데이트 실패');
        }
        if ($add_columns) {
            $changed = true;
        }

        // 신규 컬럼을 추가한 최초 1회에만 기존 컬럼값을 승계합니다.
        if ($added_column_names && !empty($info['copy_on_add'])) {
            if (!is_array($info['copy_on_add'])) {
                return '['.$table.'] 컬럼 승계 정보를 확인할 수 없습니다.';
            }
            foreach ($info['copy_on_add'] as $target_column => $source_column) {
                if (!in_array($target_column, $added_column_names, true)) {
                    continue;
                }
                if (!rb_license_valid_identifier($target_column)
                    || !rb_license_valid_identifier($source_column)
                    || !isset($info['columns'][$target_column], $info['columns'][$source_column])) {
                    return '['.$table.'] 컬럼 승계 정보를 확인할 수 없습니다.';
                }
                $copy_sql = 'UPDATE `'.$table.'` SET `'.$target_column.'`=`'.$source_column.'`';
                // Nullable columns may have been edited between ALTER TABLE and the backfill.
                if (preg_match('/\bDEFAULT\s+NULL$/iD', trim($info['columns'][$target_column]))) {
                    $copy_sql .= ' WHERE `'.$target_column.'` IS NULL';
                }
                if (!sql_query($copy_sql, false)) {
                    return rb_license_db_failure_message('['.$table.'] ['.$target_column.'] 기존값 승계 실패');
                }
            }
        }

        if (!empty($info['enforce_options']) && !empty($info['options'])) {
            $current = sql_fetch("SELECT ENGINE, TABLE_COLLATION
                                    FROM information_schema.TABLES
                                   WHERE TABLE_SCHEMA='".sql_real_escape_string(G5_MYSQL_DB)."'
                                     AND TABLE_NAME='".sql_real_escape_string($table)."'
                                   LIMIT 1", false);
            $wanted_engine = isset($info['options']['engine']) ? strtolower((string) $info['options']['engine']) : '';
            if ($wanted_engine !== '' && strtolower((string) $current['ENGINE']) !== $wanted_engine) {
                if (!sql_query('ALTER TABLE `'.$table.'` ENGINE='.$info['options']['engine'], false)) {
                    return rb_license_db_failure_message('['.$table.'] 테이블 엔진 업데이트 실패');
                }
                $changed = true;
            }
            if (preg_match('/DEFAULT CHARACTER SET ([a-z0-9_]+) COLLATE ([a-z0-9_]+)/i', $table_options, $option_match)
                && strtolower((string) $current['TABLE_COLLATION']) !== strtolower($option_match[2])) {
                if (!sql_query('ALTER TABLE `'.$table.'` CONVERT TO CHARACTER SET '.$option_match[1].' COLLATE '.$option_match[2], false)) {
                    return rb_license_db_failure_message('['.$table.'] 문자셋 업데이트 실패');
                }
                $changed = true;
            }
        }

        foreach ($indexes as $index_name => $index_columns) {
            $index = sql_fetch("SELECT COUNT(*) AS cnt
                                  FROM information_schema.STATISTICS
                                 WHERE TABLE_SCHEMA='".sql_real_escape_string(G5_MYSQL_DB)."'
                                   AND TABLE_NAME='".sql_real_escape_string($table)."'
                                   AND INDEX_NAME='".sql_real_escape_string($index_name)."'", false);
            if (empty($index['cnt'])) {
                if (!sql_query('ALTER TABLE `'.$table.'` ADD KEY `'.$index_name.'` ('.implode(', ', $index_columns).')', false)) {
                    return rb_license_db_failure_message('['.$table.'] 인덱스 업데이트 실패');
                }
                $changed = true;
            }
        }
    }
    return '';
}

function rb_license_apply_seed($seeds, &$changed)
{
    if (!is_array($seeds)) {
        return '';
    }
    foreach ($seeds as $seed) {
        if (empty($seed['table']) || !rb_license_valid_identifier($seed['table'])
            || empty($seed['values']) || !is_array($seed['values'])) {
            return '기본 설정값 구조가 올바르지 않습니다.';
        }
        $table = $seed['table'];
        if (!empty($seed['when_empty'])) {
            $count = sql_fetch("SELECT COUNT(*) AS cnt FROM `{$table}`", false);
            if (!empty($count['cnt'])) {
                continue;
            }
        }
        $columns = array();
        $values = array();
        foreach ($seed['values'] as $column => $value) {
            if (!rb_license_valid_identifier($column) || is_array($value)) {
                return '기본 설정값 항목이 올바르지 않습니다.';
            }
            $columns[] = '`'.$column.'`';
            $value = $value === '__NOW__' ? (defined('G5_TIME_YMDHIS') ? G5_TIME_YMDHIS : date('Y-m-d H:i:s')) : (string) $value;
            $values[] = "'".sql_real_escape_string($value)."'";
        }
        if (!sql_query('INSERT INTO `'.$table.'` ('.implode(',', $columns).') VALUES ('.implode(',', $values).')', false)) {
            return rb_license_db_failure_message('['.$table.'] 기본 설정값 저장 실패');
        }
        $changed = true;
    }
    return '';
}

// 선택 조회 인덱스: 설치된 코어 테이블에만 추가하며 테이블/코어 컬럼을 생성하지 않는다.
function rb_license_apply_query_indexes($tables, &$changed)
{
    global $g5;
    if (!$tables) return '';
    if (!is_array($tables)) return '조회 인덱스 응답이 올바르지 않습니다.';
    $allowed = array();
    foreach (array('board_new_table','qa_content_table','g5_shop_item_table') as $key) if (!empty($g5[$key])) $allowed[] = $g5[$key];
    foreach ($tables as $table=>$indexes) {
        if (!in_array($table, $allowed, true) || !rb_license_valid_identifier($table)) continue;
        $exists = sql_fetch("SELECT COUNT(*) AS cnt FROM information_schema.TABLES WHERE TABLE_SCHEMA='".sql_real_escape_string(G5_MYSQL_DB)."' AND TABLE_NAME='".sql_real_escape_string($table)."'", false);
        if (empty($exists['cnt'])) continue;
        $error = ''; $safe = rb_license_schema_indexes($table, array('indexes'=>$indexes), $error);
        if ($error !== '') return $error;
        foreach ($safe as $name=>$columns) {
            $found = sql_fetch("SHOW INDEX FROM `{$table}` WHERE Key_name='".sql_real_escape_string($name)."'", false);
            if ($found) continue;
            foreach ($indexes[$name] as $column) {
                if (!sql_fetch("SHOW COLUMNS FROM `{$table}` WHERE Field='".sql_real_escape_string($column)."'", false)) return '['.$table.'] ['.$name.'] 조회 인덱스에 필요한 ['.$column.'] 컬럼이 없습니다.';
            }
            if (!sql_query('ALTER TABLE `'.$table.'` ADD INDEX `'.$name.'` ('.implode(',', $columns).')', false)) return rb_license_db_failure_message('['.$table.'] ['.$name.'] 조회 인덱스 생성 실패');
            $changed = true;
        }
    }
    if (function_exists('rb_hn_invalidate')) rb_hn_invalidate('indexes');
    return '';
}
function rb_license_apply_remote_schema($data)
{
    if (!is_array($data) || empty($data['schema_version'])) {
        return array('success' => false, 'message' => 'DB 업데이트 응답이 올바르지 않습니다.');
    }
    $changed = false;
    $error = rb_license_apply_bootstrap_sql(isset($data['bootstrap_sql']) ? $data['bootstrap_sql'] : array(), $changed);
    if ($error === '') {
        $error = rb_license_apply_schema_tables(isset($data['schema']) ? $data['schema'] : array(), $changed);
    }
    if ($error === '') {
        $error = rb_license_apply_query_indexes(isset($data['query_indexes']) ? $data['query_indexes'] : array(), $changed);
    }
    if ($error === '') {
        $error = rb_license_apply_seed(isset($data['bootstrap_seed']) ? $data['bootstrap_seed'] : array(), $changed);
    }
    if ($error !== '') {
        return array('success' => false, 'message' => $error);
    }
    return array(
        'success' => true,
        'changed' => $changed,
        'message' => $changed
            ? 'DB 설치 및 업데이트가 완료되었습니다.'
            : '현재 DB가 최신 상태입니다.',
    );
}
