/* Điều khiển điện thoại — ảnh chụp định kỳ + tap/swipe/text/key.
   Không phải video live; ảnh cập nhật ~1.5 giây/lần. */
(function () {
  'use strict';
  var A = window.Admin;

  var st = {
    enabled: false,
    width: 0,
    height: 0,
    img: null,
    status: null,
    timer: null,
    down: null,
    busy: false
  };

  function $(id) { return document.getElementById(id); }

  function setStatus(text, isError) {
    if (!st.status) { return; }
    st.status.textContent = text;
    st.status.className = 'device-status' + (isError ? ' text-danger' : '');
  }

  function toDevice(clientX, clientY) {
    var r = st.img.getBoundingClientRect();
    var w = st.width || st.img.naturalWidth || 1080;
    var h = st.height || st.img.naturalHeight || 2340;
    var x = Math.round((clientX - r.left) * w / r.width);
    var y = Math.round((clientY - r.top) * h / r.height);
    return {
      x: Math.max(0, Math.min(w - 1, x)),
      y: Math.max(0, Math.min(h - 1, y))
    };
  }

  function refresh() {
    if (!st.enabled || !st.img || document.hidden) { return; }
    st.img.src = '/api/admin/device/screenshot?t=' + Date.now();
  }

  function startRefresh() {
    if (st.timer) { clearInterval(st.timer); }
    refresh();
    st.timer = setInterval(refresh, 1600);
  }

  function stopRefresh() {
    if (st.timer) { clearInterval(st.timer); st.timer = null; }
  }

  function send(payload) {
    if (!st.enabled) { return; }
    if (st.busy) { return; }
    st.busy = true;
    A.api('/api/admin/device/input', { method: 'POST', body: payload })
      .then(function () {
        A.toast('Đã gửi lệnh');
        setTimeout(refresh, 250);
      })
      .catch(function (err) {
        A.toast(err.message || 'Lỗi điều khiển', 'error');
      })
      .finally(function () { st.busy = false; });
  }

  function keyButton(label, code) {
    return A.el('button', {
      class: 'btn btn-ghost', type: 'button', text: label,
      onclick: function () { send({ action: 'key', key: code }); }
    });
  }

  function render() {
    var main = $('main');
    if (!main) { return; }
    main.textContent = '';
    main.appendChild(A.el('h1', { text: 'Điều khiển điện thoại' }));
    main.appendChild(A.el('p', { class: 'muted small', text:
      'Chạm để tap, kéo để swipe. Ảnh cập nhật ~1.5 giây/lần (không phải video live). ' +
      'Gõ tiếng Việt có thể không đúng vì Android input text chỉ hỗ trợ ASCII.' }));

    if (!st.enabled) {
      main.appendChild(A.el('div', {
        class: 'alert alert-error',
        text: 'Điều khiển điện thoại đang tắt (DEVICE_ENABLED=0).'
      }));
      return;
    }

    st.img = A.el('img', {
      id: 'device-screen', class: 'device-screen', alt: 'Màn hình điện thoại',
      draggable: 'false'
    });
    st.img.addEventListener('load', function () {
      if (st.width && st.height) {
        setStatus('Ảnh ' + st.width + '×' + st.height + ' · cập nhật ' +
          new Date().toLocaleTimeString('vi-VN'));
      }
    });
    st.img.addEventListener('error', function () {
      setStatus('Không lấy được ảnh màn hình (helper chưa chạy?)', true);
    });

    // Tap / swipe bằng pointer.
    st.img.addEventListener('pointerdown', function (e) {
      if (!st.enabled) { return; }
      st.down = { x: e.clientX, y: e.clientY };
      try { st.img.setPointerCapture(e.pointerId); } catch (err) { /* ignore */ }
      e.preventDefault();
    });
    st.img.addEventListener('pointerup', function (e) {
      if (!st.down) { return; }
      var start = st.down;
      st.down = null;
      var dx = e.clientX - start.x;
      var dy = e.clientY - start.y;
      var p0 = toDevice(start.x, start.y);
      var p1 = toDevice(e.clientX, e.clientY);
      if (Math.sqrt(dx * dx + dy * dy) >= 24) {
        send({ action: 'swipe', x: p0.x, y: p0.y, x2: p1.x, y2: p1.y, duration: 300 });
      } else {
        send({ action: 'tap', x: p1.x, y: p1.y });
      }
      e.preventDefault();
    });
    st.img.addEventListener('pointercancel', function () { st.down = null; });

    var stage = A.el('div', { class: 'device-stage' }, [st.img]);
    main.appendChild(stage);

    st.status = A.el('p', { class: 'device-status', text: 'Đang kết nối…' });
    main.appendChild(st.status);

    var text = A.el('input', {
      id: 'device-text', class: 'device-text', type: 'text',
      maxlength: '200', placeholder: 'Nhập văn bản (ASCII) rồi Gửi',
      autocomplete: 'off'
    });
    var sendBtn = A.el('button', {
      class: 'btn', type: 'button', text: 'Gửi chữ',
      onclick: function () {
        var v = text.value.trim();
        if (!v) { return; }
        send({ action: 'text', text: v });
        text.value = '';
      }
    });
    text.addEventListener('keydown', function (e) {
      if (e.key === 'Enter') { sendBtn.click(); }
    });

    var controls = A.el('div', { class: 'device-controls' }, [
      keyButton('◀ Back', 4),
      keyButton('● Home', 3),
      keyButton('■ Gần đây', 187),
      keyButton('⏻ Nguồn', 26),
      keyButton('Vol +', 24),
      keyButton('Vol −', 25),
      A.el('button', {
        class: 'btn btn-ghost', type: 'button', text: 'Tải lại ảnh',
        onclick: refresh
      })
    ]);
    main.appendChild(controls);
    main.appendChild(A.el('div', { class: 'device-controls' }, [
      text, sendBtn
    ]));
  }

  function loadStatus() {
    return A.api('/api/admin/device/status').then(function (s) {
      st.enabled = !!s.enabled;
      st.width = s.width || 0;
      st.height = s.height || 0;
      render();
      if (st.enabled) { startRefresh(); } else { stopRefresh(); }
    }).catch(function (err) {
      var main = $('main');
      if (main) {
        main.textContent = '';
        main.appendChild(A.el('h1', { text: 'Điều khiển điện thoại' }));
        main.appendChild(A.el('div', { class: 'alert alert-error', text: err.message }));
      }
    });
  }

  function init() {
    A.boot().then(function (me) {
      A.buildShell('Điều khiển điện thoại');
      var who = $('who');
      if (who) { who.textContent = me.user; }
      loadStatus();
    }).catch(function () { location.href = '/login'; });

    document.addEventListener('visibilitychange', function () {
      if (document.hidden) { stopRefresh(); } else { startRefresh(); }
    });
    window.addEventListener('pagehide', stopRefresh);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else { init(); }
})();
