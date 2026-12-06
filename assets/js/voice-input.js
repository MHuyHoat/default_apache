/* ============================================================
   HubVoice — nhập giọng nói dùng chung cho mọi ô nhập của hub.
   Tách ra để trang Công việc và Trợ lý AI dùng chung một logic đúng.

   Vì sao cần module này (các lỗi đã gặp trên Chrome Android):

   1. MẤT CHỮ: code cũ đọc `ev.resultIndex .. ev.results.length` rồi GÁN ĐÈ
      vào ô nhập. Chrome Android trả `results` TÍCH LUỸ, nên khi resultIndex
      nhảy sang cụm tiếp theo, phần đầu câu bị xoá. Ví dụ nói
      "nhắc tôi nộp báo cáo tháng 11 trước 5h chiều" chỉ còn
      "tháng 11 trước 5h chiều". Ở đây ta dựng lại toàn bộ từ results.
   2. IM LẶNG KHI KHÔNG HỖ TRỢ: trình duyệt không có Web Speech API thì nút
      chỉ bị làm mờ, bấm không có phản hồi nào → người dùng tưởng "không nghe
      được". Giờ bấm vào sẽ hiện hướng dẫn rõ ràng.
   3. LỖI TIẾNG ANH: `onerror` in ra mã thô (`network`, `not-allowed`…).
      Giờ dịch sang tiếng Việt kèm cách xử lý.
   4. USER ACTIVATION: KHÔNG được chờ Promise trước khi gọi start(). Chrome
      chỉ cấp micro khi start() chạy đồng bộ trong cú chạm.
   5. WEBVIEW TRONG APP: Zalo/Facebook/Messenger/Google app có
      `webkitSpeechRecognition` nhưng dịch vụ nhận dạng bị chặn → luôn trả
      `not-allowed` dù đã cấp quyền. Phát hiện và đưa nút "mở bằng Chrome".
   ============================================================ */
(function (global) {
    'use strict';

    /**
     * Hết phiên mà không nhận được chữ nào. Phân biệt để báo đúng việc cần làm.
     */
    function diagnoseNoSpeech() {
        if (detectInApp()) {
            return { text: WEBVIEW_TEXT, action: 'chrome' };
        }
        var ua = (global.navigator && global.navigator.userAgent) || '';
        if (/Android/i.test(ua)) {
            return {
                text: 'Không nhận được giọng nói. Trên Android hãy kiểm tra: '
                    + '(1) Google app đã bật, (2) Gboard có quyền micro, '
                    + '(3) ngôn ngữ nhận dạng là Tiếng Việt — hoặc bấm 🎤 trên bàn phím Gboard.',
                action: 'keyboard'
            };
        }
        return {
            text: 'Không nghe thấy gì. Bấm micro rồi nói to, gần micro hơn.',
            action: ''
        };
    }

    var ERROR_TEXT = {
        'not-allowed':
            'Chưa được cấp quyền micro. Bấm biểu tượng 🔒 cạnh địa chỉ → Quyền → Micro → Cho phép, rồi thử lại.',
        'service-not-allowed':
            'Trình duyệt chặn dịch vụ nhận giọng nói. Hãy mở trang bằng Chrome (không dùng trình duyệt trong app Zalo/Facebook).',
        'audio-capture': 'Không tìm thấy micro. Kiểm tra tai nghe/micro rồi thử lại.',
        'network':
            'Không kết nối được dịch vụ nhận giọng nói. Kiểm tra mạng (hoặc tắt VPN) rồi thử lại.',
        'no-speech': 'Chưa nghe thấy gì. Bấm micro rồi nói lại, gần micro hơn.',
        'language-not-supported': 'Thiết bị chưa hỗ trợ nhận tiếng Việt. Bạn thử nói lại, hoặc gõ tay.',
        'aborted': ''
    };

    var UNSUPPORTED_TEXT =
        'Trình duyệt này không hỗ trợ nhận giọng nói. Hãy dùng Chrome trên Android, '
        + 'hoặc bấm nút 🎤 trên bàn phím để nhập bằng giọng nói (Gboard hỗ trợ sẵn).';

    var WEBVIEW_TEXT =
        'Bạn đang mở trang trong trình duyệt của một ứng dụng (Zalo, Facebook, Messenger…). '
        + 'Các trình duyệt này CHẶN dịch vụ nhận giọng nói nên luôn báo lỗi dù đã cấp quyền. '
        + 'Hãy bấm "Mở bằng Chrome" bên dưới.';

    /**
     * Phát hiện trình duyệt nhúng trong app (WebView). Đây là nguyên nhân phổ
     * biến nhất của lỗi not-allowed trên Android dù quyền micro đã cấp.
     */
    function detectInApp() {
        var ua = (global.navigator && global.navigator.userAgent) || '';
        var patterns = [
            /FBAN|FBAV|FB_IAB|FBIOS/i,            // Facebook
            /Instagram/i,
            /Zalo/i,                              // Zalo
            /Messenger/i,
            /Line\//i,
            /\bwv\b/i,                           // Android WebView
            /\bVersion\/4\.0/i                   // WebView mặc định cũ
        ];
        for (var i = 0; i < patterns.length; i++) {
            if (patterns[i].test(ua)) { return true; }
        }
        // Android + có WebView marker, hoặc Chrome < 25 (WebView mặc định)
        if (/Android/i.test(ua) && /; wv\)/i.test(ua)) { return true; }
        return false;
    }

    /** Link mở lại trang hiện tại bằng Chrome thật trên Android. */
    function chromeIntentUrl(href) {
        href = href || (global.location && global.location.href) || '';
        var noScheme = String(href).replace(/^https?:\/\//, '');
        return 'intent://' + noScheme
            + '#Intent;scheme=https;package=com.android.chrome;'
            + 'S.browser_fallback_url=' + encodeURIComponent(href) + ';end';
    }

    /**
     * Đoán nguyên nhân not-allowed để báo cho đúng người, đúng việc.
     * Trả về { text, action: 'chrome'|'permission'|'keyboard' }.
     */
    function diagnoseNotAllowed() {
        if (detectInApp()) {
            return { text: WEBVIEW_TEXT, action: 'chrome' };
        }
        var conn = (global.navigator && global.navigator.connection) || {};
        if (conn.saveData === true) {
            return {
                text: 'Chrome đang bật "Tiết kiệm dữ liệu" nên chặn micro. '
                    + 'Tắt trong Cài đặt Chrome → Tiết kiệm dữ liệu → Tắt, rồi thử lại.',
                action: 'keyboard'
            };
        }
        return {
            text: 'Chrome đã có quyền micro nhưng dịch vụ nhận dạng vẫn bị chặn. '
                + 'Trên Android, nhận dạng giọng nói dùng dịch vụ của ứng dụng Google. '
                + 'Hãy kiểm tra: (1) ứng dụng Google chưa bị tắt/vô hiệu hoá, '
                + '(2) Cài đặt → Ứng dụng → Google → Quyền → Micro = Cho phép, '
                + '(3) tắt VPN, (4) hoặc dùng 🎤 trên bàn phím Gboard.',
            action: 'chrome'
        };
    }

    function getSR() {
        return global.SpeechRecognition || global.webkitSpeechRecognition || null;
    }

    function isSupported() {
        return !!getSR();
    }

    function isSecure() {
        // getUserMedia/Web Speech chỉ chạy trong secure context (https hoặc localhost).
        return global.isSecureContext !== false;
    }

    /** Ghép toàn bộ results (tích luỹ) thành văn bản — KHÔNG dùng resultIndex. */
    function joinResults(results, base) {
        var finals = '';
        var interim = '';
        if (results) {
            for (var i = 0; i < results.length; i++) {
                var r = results[i];
                var alt = r && r[0];
                var text = alt && typeof alt.transcript === 'string' ? alt.transcript : '';
                if (!text) { continue; }
                if (r.isFinal) { finals += text + ' '; }
                else { interim += text + ' '; }
            }
        }
        return {
            finalText: merge(base, finals),
            text: merge(base, finals + interim),
            hasSpeech: !!(finals.trim() || interim.trim())
        };
    }

    function merge(base, spoken) {
        base = (base || '').replace(/\s+$/, '');
        spoken = (spoken || '').replace(/\s+/g, ' ').replace(/^\s+/, '').replace(/\s+$/, '');
        if (!spoken) { return base; }
        if (!base) { return spoken; }

        // Người dùng nói lại CẢ câu (bắt đầu bằng đúng phần đã có) → thay thế,
        // tránh kết quả lặp kiểu "nhắc tôi nhắc tôi nộp báo cáo".
        var b = base.toLowerCase();
        var s = spoken.toLowerCase();
        if (s === b || s.indexOf(b + ' ') === 0) { return spoken; }
        // Câu nói đã chứa nguyên văn bản cũ ở giữa/cuối → giữ câu nói.
        if (s.indexOf(b) !== -1) { return spoken; }

        return base + ' ' + spoken;
    }

    /**
     * Mô tả lỗi chi tiết: { text, action }.
     * action = 'chrome'   → hiện nút "Mở bằng Chrome"
     *          'keyboard' → chỉ cần dùng 🎤 Gboard
     *          ''         → chỉ cần đọc thông báo
     */
    function describeError(code) {
        if (code === 'not-allowed') {
            var d = diagnoseNotAllowed();
            return { text: d.text, action: d.action };
        }
        if (code === 'service-not-allowed') {
            return { text: ERROR_TEXT['service-not-allowed'], action: detectInApp() ? 'chrome' : '' };
        }
        return { text: errorMessage(code), action: '' };
    }

    function errorMessage(code) {
        if (Object.prototype.hasOwnProperty.call(ERROR_TEXT, code)) {
            return ERROR_TEXT[code];
        }
        return 'Không nghe được (' + code + '). Thử lại, hoặc gõ tay.';
    }

    /**
     * Xin quyền micro trước để HĐH hiện hộp thoại hỏi quyền.
     * Trả về Promise<string>: 'granted' | 'denied' | 'unknown'
     */
    function preflightPermission() {
        var md = global.navigator && global.navigator.mediaDevices;
        if (!md || typeof md.getUserMedia !== 'function') {
            return Promise.resolve('unknown');
        }
        return md.getUserMedia({ audio: true }).then(function (stream) {
            if (stream && stream.getTracks) {
                stream.getTracks().forEach(function (t) { try { t.stop(); } catch (e) { /* bỏ qua */ } });
            }
            return 'granted';
        }).catch(function (err) {
            var name = (err && err.name) || '';
            if (name === 'NotAllowedError' || name === 'SecurityError') { return 'denied'; }
            return 'unknown';
        });
    }

    /**
     * Tạo bộ nhận giọng nói.
     * @param {object} o
     *   o.lang     ngôn ngữ, mặc định lấy <html lang>
     *   o.getBase  hàm trả về văn bản đang có trong ô (để nối tiếp)
     *   o.onText   nhận (text) mỗi khi có kết quả
     *   o.onState  nhận ('listening' | 'idle')
     *   o.onHint   nhận (message, level) với level = 'info' | 'warn' | 'error' | 'ok'
     */
    function create(o) {
        o = o || {};
        var SR = getSR();
        var base = '';
        var listening = false;
        var recog = null;
        var stopped = false;

        function hint(msg, level) {
            if (typeof o.onHint === 'function') { o.onHint(msg, level || 'info'); }
        }

        function setState(s) {
            listening = s === 'listening';
            if (typeof o.onState === 'function') { o.onState(s); }
        }

        function buildLang() {
            if (o.lang) { return o.lang; }
            var htmlLang = (global.document && global.document.documentElement.getAttribute('lang')) || 'vi';
            return /^vi/i.test(htmlLang) ? 'vi-VN' : htmlLang;
        }

        if (!SR) {
            return {
                supported: false,
                isListening: function () { return false; },
                start: function () { hint(UNSUPPORTED_TEXT, 'warn'); },
                stop: function () {},
                toggle: function () { hint(UNSUPPORTED_TEXT, 'warn'); }
            };
        }

        function makeRecognizer() {
            var r = new SR();
            r.lang = buildLang();
            r.continuous = false;
            r.interimResults = true;
            r.maxAlternatives = 1;

            r.onstart = function () { setState('listening'); };

            r.onresult = function (ev) {
                var joined = joinResults(ev.results, base);
                if (!joined.text) { return; }
                if (typeof o.onText === 'function') { o.onText(joined.text); }
            };

            r.onerror = function (ev) {
                var code = (ev && ev.error) || 'unknown';
                if (code === 'aborted') { return; }
                setState('idle');
                var info = describeError(code);
                if (info.text) {
                    hint(info.text, code === 'no-speech' ? 'warn' : 'error');
                }
                if (typeof o.onError === 'function') {
                    o.onError({ code: code, text: info.text, action: info.action });
                }
            };

            r.onend = function () {
                setState('idle');
                if (stopped) { return; }
                var joined = joinResults(r.__lastResults, base);
                if (joined.hasSpeech) {
                    hint('Đã nghe xong. Bấm nút phân tích/gửi, hoặc sửa lại nếu cần.', 'ok');
                    return;
                }
                // Hết phiên mà KHÔNG có chữ nào: đây mới là "không nghe được" thật.
                var d = diagnoseNoSpeech();
                hint(d.text, 'error');
                if (typeof o.onError === 'function') {
                    o.onError({ code: 'no-result', text: d.text, action: d.action });
                }
            };

            // Giữ kết quả cuối để dùng ở onend (một số bản không gọi onresult trước onend).
            var origOnResult = r.onresult;
            r.onresult = function (ev) {
                r.__lastResults = ev.results;
                origOnResult(ev);
            };

            return r;
        }

        function stop() {
            stopped = true;
            if (recog) {
                try { recog.stop(); } catch (e) { /* bỏ qua */ }
            }
            setState('idle');
        }

        function start() {
            stopped = false;
            base = typeof o.getBase === 'function' ? String(o.getBase() || '').replace(/\s+$/, '') : '';

            // Mặc định chặn khi không phải secure context: Chrome chặn micro trên
            // HTTP thường (vd. mở bằng http://192.168.1.x trên điện thoại).
            if (o.disallowInsecure !== false && !isSecure()) {
                hint('Cần HTTPS để dùng micro. Trang đang mở bằng HTTP nên trình duyệt chặn micro — '
                    + 'hãy mở bằng https:// hoặc dùng nút 🎤 trên bàn phím.', 'error');
                return Promise.resolve(false);
            }

            // WebView trong app luôn trả not-allowed → báo trước, khỏi bật vô ích.
            if (detectInApp()) {
                var d0 = diagnoseNotAllowed();
                hint(d0.text, 'error');
                if (typeof o.onError === 'function') {
                    o.onError({ code: 'not-allowed', text: d0.text, action: d0.action });
                }
                return Promise.resolve(false);
            }

            // QUAN TRỌNG: recog.start() PHẢI chạy đồng bộ ngay trong cú chạm.
            // Chrome chỉ cấp quyền micro khi còn "user activation"; nếu chờ
            // getUserMedia()/Promise rồi mới start() thì activation đã mất và
            // Chrome chặn hoàn toàn — đây chính là lý do bấm nút "không nghe được"
            // dù đã cấp quyền micro trong Cài đặt.
            function begin() {
                hint('Đang nghe… hãy nói câu lệnh.', 'info');
                try {
                    recog = makeRecognizer();
                    recog.start();
                    setState('listening');
                    return true;
                } catch (err) {
                    setState('idle');
                    var name = (err && err.name) || '';
                    if (name === 'InvalidStateError') {
                        hint('Đang nhận giọng nói rồi. Chờ một chút rồi thử lại.', 'warn');
                    } else {
                        hint('Không bật được micro (' + (name || 'lỗi') + '). Thử lại hoặc gõ tay.', 'error');
                    }
                    return false;
                }
            }

            // Chế độ mặc định: gọi start() ngay, không preflight.
            if (!o.preflight) {
                return Promise.resolve(begin());
            }

            // Tuỳ chọn: xin quyền trước (chỉ dùng khi đã có user activation từ trước,
            // ví dụ mở bằng nút trong modal). Không dùng cho luồng bấm nút thường.
            return preflightPermission().then(function (perm) {
                if (perm === 'denied') {
                    hint(ERROR_TEXT['not-allowed'], 'error');
                    return false;
                }
                return begin();
            });
        }

        return {
            supported: true,
            isListening: function () { return listening; },
            start: start,
            stop: stop,
            toggle: function () {
                if (listening) { stop(); return Promise.resolve(false); }
                return start();
            }
        };
    }

    global.HubVoice = {
        isSupported: isSupported,
        isSecure: isSecure,
        create: create,
        joinResults: joinResults,
        errorMessage: errorMessage,
        describeError: describeError,
        detectInApp: detectInApp,
        chromeIntentUrl: chromeIntentUrl,
        diagnoseNotAllowed: diagnoseNotAllowed,
        diagnoseNoSpeech: diagnoseNoSpeech,
        UNSUPPORTED_TEXT: UNSUPPORTED_TEXT,
        WEBVIEW_TEXT: WEBVIEW_TEXT
    };
})(typeof window !== 'undefined' ? window : globalThis);
