<?php
if (!defined('_GNUBOARD_') || empty($rb_social_sms)) return;
?>
<style>
    #fregisterform .rb-social-sms {display:flex; flex-wrap:wrap; align-items:center; gap:6px; margin-top:6px;}
    #fregisterform .rb-social-sms .btn_frmline {margin:0; padding:0 10px; height:36px; line-height:36px; white-space:nowrap;}
    #fregisterform .rb-social-sms #rb_sms_cert_code {flex:1 1 94px; min-width:94px; width:110px; height:36px; padding:0 9px;}
    #fregisterform .rb-social-sms #rb_sms_cert_time {margin:0; font-variant-numeric:tabular-nums;}
    #fregisterform .rb-social-sms .rb-sms-label {margin:0;}
    #fregisterform #rb_sms_cert_msg:empty {display:none;}
</style>
<input type="hidden" name="rb_sms_cert_ticket" value="" autocomplete="off">
<div class="rb-social-sms">
    <span class="rb-sms-label">SMS 인증 (<?php echo !empty($rb_social_sms['sms_cert_required']) ? '필수' : '선택'; ?>)</span>
    <input type="text" class="input" id="rb_sms_cert_code" placeholder="인증번호" aria-label="SMS 인증번호 6자리"
           inputmode="numeric" autocomplete="one-time-code" maxlength="6" disabled style="display:none">
    <span class="font-B" id="rb_sms_cert_time"></span>
    <button type="button" class="btn_frmline" id="rb_sms_cert_send">인증번호 발송</button>
    <button type="button" class="btn_frmline" id="rb_sms_cert_verify" style="display:none">인증확인</button>
</div>
<span class="result_message main_color font-R" id="rb_sms_cert_msg" role="status"></span>
<script>
var rbSocialSmsReady = (function ($) {
    var required = <?php echo !empty($rb_social_sms['sms_cert_required']) ? 'true' : 'false'; ?>;
    var base = <?php echo json_encode(G5_URL . '/rb/rb.mod/smscert/'); ?>;
    var $hp = $('#reg_mb_hp'), $code = $('#rb_sms_cert_code'), $ticket = $('#fregisterform [name=rb_sms_cert_ticket]');
    var $send = $('#rb_sms_cert_send'), $verify = $('#rb_sms_cert_verify');
    var $time = $('#rb_sms_cert_time'), $msg = $('#rb_sms_cert_msg'), $label = $('.rb-social-sms .rb-sms-label');
    var sentHp = '', busy = false, timer;

    function phone() {
        return $hp.val().replace(/[^0-9]/g, '');
    }

    function setMessage(message, type) {
        $msg.removeClass('success error');
        if (message) $msg.addClass(type === 'error' ? 'error' : 'success');
        $msg.text(message || '');
    }

    function stopTimer() {
        clearInterval(timer);
        $time.empty();
    }

    function reset() {
        stopTimer();
        sentHp = '';
        $ticket.val('');
        $code.val('').prop('disabled', true).hide();
        $verify.hide();
        $label.show();
        $send.text('인증번호 발송').show();
        setMessage('');
    }

    function startTimer(seconds) {
        stopTimer();
        var end = Date.now() + seconds * 1000;
        function tick() {
            var left = Math.ceil((end - Date.now()) / 1000);
            if (left <= 0) {
                stopTimer();
                $code.prop('disabled', true);
                $verify.hide();
                setMessage('인증시간이 만료되었습니다. 재발송해 주세요.', 'error');
                return;
            }
            $time.text(Math.floor(left / 60) + ':' + ('0' + left % 60).slice(-2));
        }
        timer = setInterval(tick, 1000);
        tick();
    }

    function request(verify) {
        if (busy) return;
        var hp = phone();
        if (!/^01[0-9]{8,9}$/.test(hp)) {
            setMessage('휴대폰번호를 정확히 입력해 주세요.', 'error');
            $hp.focus();
            return;
        }
        if (verify && sentHp !== hp) {
            reset();
            setMessage('변경한 번호로 인증번호를 다시 받아 주세요.', 'error');
            return;
        }
        if (verify && !/^[0-9]{6}$/.test($code.val())) {
            setMessage('인증번호 6자리를 입력해 주세요.', 'error');
            $code.focus();
            return;
        }

        busy = true;
        $send.add($verify).prop('disabled', true);
        setMessage(verify ? '인증번호 확인 중입니다.' : '인증번호 발송 중입니다.');
        var data = {mb_hp: hp, sms_context: 'social'};
        if (verify) data.cert_code = $code.val();
        $.ajax({
            type: 'POST', url: base + (verify ? 'ajax.sms_cert_verify.php' : 'ajax.sms_cert_send.php'),
            data: data, dataType: 'json', timeout: 30000
        }).done(function (res) {
            if (hp !== phone() || (verify && sentHp !== hp)) return;
            if (!res || res.status !== 'success' || (verify && !res.cert_no)) {
                setMessage((res && res.msg) || 'SMS 인증을 처리할 수 없습니다. 다시 시도해 주세요.', 'error');
                return;
            }
            if (verify) {
                stopTimer();
                $ticket.val(res.cert_no);
                $code.val('').prop('disabled', true).hide();
                $send.add($verify).hide();
                setMessage('휴대폰 인증이 완료되었습니다.');
            } else {
                sentHp = hp;
                $label.hide();
                $send.text('재발송');
                $code.val('').prop('disabled', false).show().focus();
                $verify.show();
                setMessage('인증번호를 발송했습니다.');
                startTimer(Number(res.limit_seconds) || 300);
            }
        }).fail(function () {
            if (hp === phone()) setMessage('서버와 연결할 수 없습니다. 다시 시도해 주세요.', 'error');
        }).always(function () {
            busy = false;
            $send.add($verify).prop('disabled', false);
        });
    }

    $hp.on('input change', function () { if (sentHp !== phone()) reset(); });
    $send.on('click', function () { request(false); });
    $verify.on('click', function () { request(true); });
    $code.on('keydown', function (e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            request(true);
        }
    });

    return function () {
        if (busy) return false;
        if (sentHp !== phone()) reset();
        if (required && !$ticket.val()) {
            alert('SMS 인증을 완료해 주세요.');
            ($code.prop('disabled') ? $send : $code).focus();
            return false;
        }
        return true;
    };
})(jQuery);
</script>
