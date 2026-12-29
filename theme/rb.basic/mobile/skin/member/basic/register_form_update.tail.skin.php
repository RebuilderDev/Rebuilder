<?php
if (!defined('_GNUBOARD_')) exit; // 개별 페이지 접근 불가

//----------------------------------------------------------
// SMS 문자전송 시작
//----------------------------------------------------------

$sms_contents = (isset($default['de_sms_cont1']) ? $default['de_sms_cont1'] : '');
$sms_contents = str_replace("{이름}", $mb_name, $sms_contents);
$sms_contents = str_replace("{회원아이디}", $mb_id, $sms_contents);
$sms_contents = str_replace("{회사명}", (isset($default['de_admin_company_name']) ? $default['de_admin_company_name'] : ''), $sms_contents);

// 핸드폰번호에서 숫자만 취한다
$receive_number = preg_replace("/[^0-9]/", "", isset($mb_hp) ? $mb_hp : '');  // 수신자번호 (회원님의 핸드폰번호)
$send_number = preg_replace("/[^0-9]/", "", (isset($default['de_admin_company_tel']) ? $default['de_admin_company_tel'] : '')); // 발신자번호

if ($w == "" && !empty($default['de_sms_use1']) && $receive_number)
{
    // 테마만 업데이트한 경우에도 그누보드의 문자 업체 설정을 사용한다.
    if (function_exists('g5_sms_is_api_provider') && g5_sms_is_api_provider()) {
        if (!function_exists('g5_sms_send') && is_file(G5_LIB_PATH.'/sms.lib.php')) {
            include_once G5_LIB_PATH.'/sms.lib.php';
        }
        if (function_exists('g5_sms_send')) {
            g5_sms_send($receive_number, $send_number, stripslashes($sms_contents), array(
                'alimtalk_event' => 'member_register',
                'alimtalk_vars' => array('이름' => $mb_name, '회원아이디' => $mb_id,
                    '회사명' => isset($default['de_admin_company_name']) ? $default['de_admin_company_name'] : ''),
            ));
        }
    } elseif (isset($config['cf_sms_use']) && $config['cf_sms_use'] === 'icode')
	{
		if($config['cf_sms_type'] == 'LMS') {
            include_once(G5_LIB_PATH.'/icode.lms.lib.php');

            $port_setting = get_icode_port_type($config['cf_icode_id'], $config['cf_icode_pw']);

            // SMS 모듈 클래스 생성
            if($port_setting !== false) {
                $SMS = new LMS;
                $SMS->SMS_con($config['cf_icode_server_ip'], $config['cf_icode_id'], $config['cf_icode_pw'], $port_setting);

                $strDest     = array();
                $strDest[]   = $receive_number;
                $strCallBack = $send_number;
                $strCaller   = iconv_euckr(trim((isset($default['de_admin_company_name']) ? $default['de_admin_company_name'] : '')));
                $strSubject  = '';
                $strURL      = '';
                $strData     = iconv_euckr($sms_contents);
                $strDate     = '';
                $nCount      = count($strDest);

                $res = $SMS->Add($strDest, $strCallBack, $strCaller, $strSubject, $strURL, $strData, $strDate, $nCount);

                $SMS->Send();
                $SMS->Init(); // 보관하고 있던 결과값을 지웁니다.
            }
        } else {
            include_once(G5_LIB_PATH.'/icode.sms.lib.php');

            $SMS = new SMS; // SMS 연결
            $SMS->SMS_con($config['cf_icode_server_ip'], $config['cf_icode_id'], $config['cf_icode_pw'], $config['cf_icode_server_port']);
            $SMS->Add($receive_number, $send_number, $config['cf_icode_id'], iconv_euckr(stripslashes($sms_contents)), "");
            $SMS->Send();
            $SMS->Init(); // 보관하고 있던 결과값을 지웁니다.
        }
	}
}
//----------------------------------------------------------
// SMS 문자전송 끝
//----------------------------------------------------------;
