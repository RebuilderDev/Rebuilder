<?php
if (!defined('_GNUBOARD_')) {
    exit;
}

// 부가기능별 상품관리 화면에서 상품등록 폼을 바로 열 때 상품타입을 미리 선택합니다.
if (basename(isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : '') === 'itemform.php'
    && (!isset($w) || $w === '')
    && isset($it) && is_array($it)
    && isset($_GET['rb_item_type'])) {
    $rb_requested_item_type = (string) $_GET['rb_item_type'];
    $rb_item_type_available = false;

    if ($rb_requested_item_type === '1') {
        $rb_item_type_available = isset($rb_item_res['res_is']) && (int) $rb_item_res['res_is'] === 1;
    } elseif ($rb_requested_item_type === '2') {
        $rb_item_type_available = function_exists('rb_file_is_enabled') && rb_file_is_enabled();
    } elseif ($rb_requested_item_type === '3') {
        $rb_item_type_available = function_exists('rb_media_is_enabled') && rb_media_is_enabled();
    }

    if ($rb_item_type_available) {
        $it['it_types'] = (int) $rb_requested_item_type;
    }
}

add_stylesheet('<link rel="stylesheet" href="'.G5_ADMIN_URL.'/fonts/Pretendard/Pretendard.css" />', 0);

$g5_debug['php']['begin_time'] = $begin_time = get_microtime();

$files = glob(G5_ADMIN_PATH . '/css/admin_extend_*');
if (is_array($files)) {
    foreach ((array) $files as $k => $css_file) {

        $fileinfo = pathinfo($css_file);
        $ext = $fileinfo['extension'];

        if ($ext !== 'css') {
            continue;
        }

        $css_version = @filemtime($css_file);
        $css_file = str_replace(G5_ADMIN_PATH, G5_ADMIN_URL, $css_file);
        if ($css_version) {
            $css_file .= '?ver=' . $css_version;
        }
        add_stylesheet('<link rel="stylesheet" href="' . $css_file . '">', $k);
    }
}

require_once G5_PATH . '/head.sub.php';
add_javascript('<script src="'.G5_ADMIN_URL.'/js/rb.common.js"></script>', 0);

function print_menu1($key, $no = '')
{
    global $menu;

    $str = print_menu2($key, $no);

    return $str;
}

function print_menu2($key, $no = '')
{
    global $menu, $auth_menu, $is_admin, $auth, $g5, $sub_menu;

    $str = "<ul>";
    for ($i = 1; $i < count($menu[$key]); $i++) {
        if (!isset($menu[$key][$i])) {
            continue;
        }

        if ($is_admin != 'super' && (!array_key_exists($menu[$key][$i][0], $auth) || strpos($auth[$menu[$key][$i][0]], 'r') === false)) {
            continue;
        }

        $gnb_grp_div = $gnb_grp_style = '';

        if (isset($menu[$key][$i][4])) {
            if (($menu[$key][$i][4] == 1 && $gnb_grp_style == false) || ($menu[$key][$i][4] != 1 && $gnb_grp_style == true)) {
                $gnb_grp_div = 'gnb_grp_div';
            }

            if ($menu[$key][$i][4] == 1) {
                $gnb_grp_style = 'gnb_grp_style';
            }
        }

        $current_class = '';

        if ($menu[$key][$i][0] == $sub_menu) {
            $current_class = ' on';
        }

        $str .= '<li data-menu="' . $menu[$key][$i][0] . '"><a href="' . $menu[$key][$i][2] . '" class="gnb_2da ' . $gnb_grp_style . ' ' . $gnb_grp_div . $current_class . '">' . $menu[$key][$i][1] . '</a></li>';

        $auth_menu[$menu[$key][$i][0]] = $menu[$key][$i][1];
    }
    $str .= "</ul>";

    return $str;
}

$adm_menu_cookie = array(
    'container' => '',
    'gnb'       => '',
    'btn_gnb'   => '',
);

$rb_adm_responsive = (defined('RB_MASTER_SKIN_ENABLED') && RB_MASTER_SKIN_ENABLED)
    || (defined('RB_MASTER') && RB_MASTER);

if(is_mobile() && $rb_adm_responsive) {
    $adm_menu_cookie['container'] = 'container-small';
    $adm_menu_cookie['gnb'] = 'gnb_small';
    $adm_menu_cookie['btn_gnb'] = 'btn_gnb_open';
} else {
    if( ! empty($_COOKIE['g5_admin_btn_gnb']) ){
        $adm_menu_cookie['container'] = 'container-small';
        $adm_menu_cookie['gnb'] = 'gnb_small';
        $adm_menu_cookie['btn_gnb'] = 'btn_gnb_open';
    }
}


// 오늘 날짜
$today = date("Y-m-d");
$timestamp = strtotime($today);

// 요일 숫자 (0=일, 6=토)
$weekday_num = date("w", $timestamp);

// 요일 한글 매핑
$week_map = array("일요일","월요일","화요일","수요일","목요일","금요일","토요일");
$week_kor = $week_map[$weekday_num];

// 색상 지정
$color = "black";
if ($weekday_num == 0) {
    $color = "red";   // 일요일
} else if ($weekday_num == 6) {
    $color = "blue";  // 토요일
}

?>

<script>
    var g5_admin_csrf_token_key = "<?php echo (function_exists('admin_csrf_token_key')) ? admin_csrf_token_key() : ''; ?>";
    var tempX = 0;
    var tempY = 0;

    function imageview(id, w, h) {

        menu(id);

        var el_id = document.getElementById(id);

        //submenu = eval(name+".style");
        submenu = el_id.style;
        submenu.left = tempX - (w + 11);
        submenu.top = tempY - (h / 2);

        selectBoxVisible();

        if (el_id.style.display != 'none')
            selectBoxHidden(id);
    }
</script>

<div id="to_content"><a href="#container">본문 바로가기</a></div>

<header id="hd">
    <h1><?php echo $config['cf_title'] ?></h1>
    <div id="hd_top">
        <button type="button" id="btn_gnb" class="btn_gnb_close <?php echo $adm_menu_cookie['btn_gnb']; ?>">메뉴</button>
        <div id="logo" <?php if(is_mobile() && $rb_adm_responsive) { ?>style="padding-left:90px;"<?php } ?>>
        <a href="<?php echo correct_goto_url(G5_ADMIN_URL); ?>" title="<?php echo get_text($config['cf_title']); ?> 관리자모드"><strong>CMS</strong></a>
        </div>


        <div class="top_gnb_wrap">
            <ul class="top_gnb_ul">
            <?php
            $jj = 1;
            foreach ($amenu as $key => $value) {
                // 링크 없으면 스킵
                if (empty($menu['menu'.$key][0][2])) continue;

                // 활성화 표시
                $current_class = "";
                if (isset($sub_menu) && (substr($sub_menu,0,3) === substr($menu['menu'.$key][0][0],0,3))) {
                    $current_class = " on";
                }

                // 제목 안전하게 추출 (undefined 대비)
                $button_title = isset($menu['menu'.$key][0][1]) ? (string)$menu['menu'.$key][0][1] : '';

                // 공백만(스페이스/탭/개행/전각 공백)인지 체크
                $is_blank_title = (preg_replace('/[\s\x{3000}]+/u', '', $button_title) === '');

                if (!function_exists('rb_filter_empty_submenu')) {
                    function rb_filter_empty_submenu($html) {
                        $pattern = '~<li\b[^>]*>\s*<a\b[^>]*>(?:&nbsp;|&#160;|&#xA0;|[\s\x{3000}])*</a>\s*</li>~u';
                        return preg_replace($pattern, '', $html);
                    }
                }
                ?>
                <li class="top-gnb-item<?php echo $current_class; ?>">
                <button type="button"
                        class="top-menu-<?php echo $key; ?> top-menu-order-<?php echo $jj; ?> top-gnb-btn"
                        aria-haspopup="true" aria-expanded="false"
                        title="<?php echo $button_title; ?>"><?php echo $button_title; ?></button>

                <?php
                // 드롭다운 렌더링 (제목이 비어있지 않을 때만)
                $button_title = isset($menu['menu'.$key][0][1]) ? (string)$menu['menu'.$key][0][1] : '';
                $is_blank_title = (preg_replace('/[\s\x{3000}]+/u', '', $button_title) === '');

                if (!$is_blank_title) {
                    ob_start();
                    echo print_menu1('menu'.$key, 1);
                    $submenu_html = ob_get_clean();
                    // 공백 a 만 있는 li 제거
                    $submenu_html = rb_filter_empty_submenu($submenu_html);

                    // 모두 제거돼서 내용이 비면 드롭다운 자체를 출력하지 않음
                    if (trim(strip_tags($submenu_html)) !== '') {
                        ?>
                        <div class="top_gnb_oparea_wr" role="menu">
                            <div class="top_gnb_oparea">
                                <h3><?php echo $button_title; ?></h3>
                                <?php echo $submenu_html; ?>
                            </div>
                        </div>
                        <?php
                    }
                }
                ?>
            </li>
                <?php
                $jj++;
            } // end foreach
            ?>
            </ul>
        </div>

        <div id="tnb">
            <ul>
                <li class="tnb_li adm-dark-toggle" id="admDarkToggle" role="button" aria-label="다크모드 토글" tabindex="0">
                    <span class="adm-dark-toggle__knob"></span>
                </li>

                <?php if (defined('G5_USE_SHOP') && G5_USE_SHOP) { ?>
                    <li class="tnb_li"><a href="<?php echo G5_SHOP_URL ?>/" target="_blank" title="쇼핑몰 바로가기"><img src="<?php echo G5_ADMIN_URL ?>/img/sh.svg"></a></li>
                <?php } ?>
                <li class="tnb_li"><a href="<?php echo G5_URL ?>/" target="_blank" title="커뮤니티 바로가기"><img src="<?php echo G5_ADMIN_URL ?>/img/hm.svg"></a></li>
                <?php include_once G5_ADMIN_PATH.'/rb/admin_notification.php'; ?>
                <!--
                <li class="tnb_li"><a href="<?php echo G5_ADMIN_URL ?>/service.php" class="tnb_service">부가서비스</a></li>
                -->
                <li><a href="<?php echo G5_ADMIN_URL ?>/member_form.php?w=u&amp;mb_id=<?php echo $member['mb_id'] ?>" title="관리자 정보수정"><img src="<?php echo G5_ADMIN_URL ?>/img/am.svg"></a></li>
                <li id="tnb_logout"><a href="<?php echo G5_BBS_URL ?>/logout.php" title="로그아웃">로그아웃</a></li>
            </ul>
        </div>
    </div>
    <nav id="gnb" class="gnb_large <?php echo $adm_menu_cookie['gnb']; ?>">
        <h2>관리자 주메뉴</h2>
        <ul class="gnb_ul">
             <li class="gnb_li gnb_intro <?php if(isset($sub_menu) && !$sub_menu) { ?>on<?php } ?>">
                <button type="button" class="btn_op menu-intro" title="정보" onclick="location.href='<?php echo G5_ADMIN_URL ?>';">정보</button>
                <div class="gnb_oparea_wr">
                    <div class="gnb_oparea">
                        <?php
                        include_once(G5_ADMIN_PATH.'/rb/rb_admin.php');
                        ?>
                    </div>
                </div>
            </li>
            <?php
            $jj = 1;
            foreach ($amenu as $key => $value) {
                $href1 = $href2 = '';

                if (isset($menu['menu' . $key][0][2]) && $menu['menu' . $key][0][2]) {
                    $href1 = '<a href="' . $menu['menu' . $key][0][2] . '" class="gnb_1da">';
                    $href2 = '</a>';
                } else {
                    continue;
                }

                $current_class = "";
                if (isset($sub_menu) && (substr($sub_menu, 0, 3) == substr($menu['menu' . $key][0][0], 0, 3))) {
                    $current_class = " on";
                }

                $button_title = $menu['menu' . $key][0][1];
            ?>
                <li class="gnb_li<?php echo $current_class; ?>">
                    <button type="button" class="btn_op menu-<?php echo $key; ?> menu-order-<?php echo $jj; ?>" title="<?php echo $button_title; ?>"><?php echo $button_title; ?></button>
                    <div class="gnb_oparea_wr">
                        <div class="gnb_oparea">
                            <h3><?php echo $menu['menu' . $key][0][1]; ?></h3>
                            <?php echo print_menu1('menu' . $key, 1); ?>
                        </div>
                    </div>
                </li>
            <?php
                $jj++;
            }     //end foreach
            ?>
        </ul>
    </nav>

</header>

<script>
(function(){
    function setCookie(name, value, days) {
        var date = new Date();
        date.setTime(date.getTime() + (days * 24 * 60 * 60 * 1000));
        var expires = "expires=" + date.toUTCString();
        document.cookie = name + "=" + encodeURIComponent(value) + ";" + expires + ";path=/;SameSite=Lax";
    }

    function delCookie(name) {
        document.cookie = name + "=;expires=Thu, 01 Jan 1970 00:00:00 GMT;path=/;SameSite=Lax";
    }

    var el = document.getElementById('admDarkToggle');
    if (!el) return;

    function toggleDark(){
        var isOn = document.body.classList.contains('adm-dark');
        if (isOn) {
            document.body.classList.remove('adm-dark');
            delCookie('adm_dark');
        } else {
            document.body.classList.add('adm-dark');
            setCookie('adm_dark', '1', 365);
        }
    }

    el.addEventListener('click', toggleDark);
    el.addEventListener('keydown', function(e){
        if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            toggleDark();
        }
    });
})();
</script>

<script>
jQuery(function($){
  var $items = $('ul.top_gnb_ul > li.top-gnb-item');

  // 드롭다운 내부 클릭은 닫히지 않도록
  $('ul.top_gnb_ul').on('click', '.top_gnb_oparea_wr', function(e){
    e.stopPropagation();
  });

});
</script>

<script>
    jQuery(function($) {
        var menu_cookie_key = 'g5_admin_btn_gnb';

        $(".tnb_mb_btn").click(function() {
            $(".tnb_mb_area").toggle();
        });

        $("#btn_gnb").click(function() {
            var $this = $(this);

            try {
                if (!$this.hasClass("btn_gnb_open")) {
                    // 열릴 때 쿠키 저장
                    set_cookie(menu_cookie_key, 1, 60 * 60 * 24 * 365);
                } else {
                    // 닫을 때 쿠키 삭제
                    delete_cookie(menu_cookie_key);
                }
            } catch (err) {}

            $("#container").toggleClass("container-small");
            $("#container_title").toggleClass("container_title-small");
            $("#gnb").toggleClass("gnb_small");
            $("#logo").toggleClass("logo_small");
            $this.toggleClass("btn_gnb_open");
        });

        $(".gnb_ul li .btn_op").click(function() {
            $(this).parent().addClass("on").siblings().removeClass("on");
        });

        // 페이지 로딩 시 쿠키값 확인 → 클래스 적용
        if (get_cookie(menu_cookie_key)) {
            $("#container").addClass("container-small");
            $("#gnb").addClass("gnb_small");
            $("#logo").addClass("logo_small");
            $("#btn_gnb").addClass("btn_gnb_open");
        }
    });

    jQuery(function($){
      $('.btn_fixed_top').each(function(){
        if (this.getAttribute('style') && this.style.right === '60px') {
          this.style.right = '80px';
        }
      });
    });
</script>


<div id="wrapper">

    <div id="container" class="<?php echo $adm_menu_cookie['container']; ?>">

        <h1 id="container_title"><?php echo $g5['title'] ?></h1>
        <div class="container_wr">
<?php if ($is_admin === 'super' && is_file(G5_LIB_PATH.'/abuse_rate.lib.php')) {
    include_once G5_LIB_PATH.'/abuse_rate.lib.php';
    $head_abuse_rate_messages = null;
    if (function_exists('g5_abuse_rate_storage_state') && function_exists('g5_abuse_rate_storage_messages')) {
        $abuse_rate_state = g5_abuse_rate_storage_state();
        $abuse_rate_ready = $abuse_rate_state['ready'];
        if (!$abuse_rate_ready) {
            $head_abuse_rate_messages = g5_abuse_rate_storage_messages($abuse_rate_state);
        }
    } else {
        // 그누보드 5.6.56 이하의 저장소 점검 함수도 지원합니다.
        $abuse_rate_ready = !function_exists('g5_abuse_rate_storage_ready') || g5_abuse_rate_storage_ready();
    }
    if (!$abuse_rate_ready) { ?>
        <div class="local_desc01 local_desc" role="alert">
            <p><strong>비밀번호 찾기 요청 제한 저장소를 확인할 수 없습니다.</strong>
            <?php if ($head_abuse_rate_messages !== null) { ?>
            <?php echo htmlspecialchars($head_abuse_rate_messages['reason'], ENT_QUOTES, 'UTF-8'); ?>
            <a href="<?php echo G5_ADMIN_URL; ?>/dbupgrade.php#abuse_rate_storage">DB 업그레이드</a>의 저장소 점검에서 조치 방법을 확인해 주세요.
            <?php } else { ?>
            <a href="<?php echo G5_ADMIN_URL; ?>/dbupgrade.php">DB 업그레이드</a>에서 대기 중인 변경을 적용해 주세요.
            이미 적용했다면 테이블 구조와 DB 권한을 확인해 주세요.
            <?php } ?>
            준비 전에는 비밀번호 찾기가 제한됩니다.</p>
        </div>
<?php }
} ?>
