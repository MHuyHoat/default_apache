/* Camera — danh sách thiết bị, live MJPEG, snapshot, idle stop. */
(function () {
  'use strict';
  var A = window.Admin;

  var state = { items: [], current: null, keepalive: null, statusTimer: null };

  function load() {
    A.api('/api/admin/cameras').then(function (res) {
      state.items = res.items || [];
      render();
    }).catch(function (err) {
      var main = document.getElementById('main');
      if (!main) { return; }
      main.textContent = '';
      main.appendChild(A.el('h1', { text: 'Camera' }));
      main.appendChild(A.el('div', { class: 'alert alert-error', text: err.message }));
    });
  }

  function stateLabel(s) {
    return { on: 'Đang bật', starting: 'Đang bật…', stopping: 'Đang tắt…',
      error: 'Lỗi', off: 'Đang tắt' }[s] || s;
  }

  function openLive(cam) {
    state.current = cam;
    render();
    startKeepalive(cam.uid);
  }

  function closeLive() {
    stopKeepalive();
    state.current = null;
    render();
  }

  /* ---------------- Keepalive ---------------- */

  function startKeepalive(uid) {
    stopKeepalive();
    var ping = function () {
      A.api('/api/admin/cameras/' + uid + '/keepalive', { method: 'POST' }).catch(function () {});
    };
    ping();
    state.keepalive = setInterval(ping, 10000);
  }

  function stopKeepalive() {
    if (state.keepalive) { clearInterval(state.keepalive); state.keepalive = null; }
  }

  /* ---------------- Render ---------------- */

  function render() {
    var main = document.getElementById('main');
    if (!main) { return; }
    main.textContent = '';
    main.appendChild(A.el('h1', { text: 'Camera' }));

    if (state.current) {
      main.appendChild(liveView(state.current));
      main.appendChild(A.el('div', { class: 'card mt-12' }, [
        A.el('p', { class: 'muted small mb-0', text:
          'Camera tự tắt sau 60 giây không có người xem. Đóng tab này cũng sẽ tắt camera.' })
      ]));
      return;
    }

    if (!state.items.length) {
      main.appendChild(A.el('div', { class: 'empty', text: 'Chưa có camera nào được cấu hình.' }));
      return;
    }

    var list = A.el('ul', { class: 'list mt-12' });
    state.items.forEach(function (c) {
      var pill = A.el('span', {
        class: 'pill ' + (c.state === 'on' ? 'pill-on' : c.state === 'error' ? 'pill-overdue' : 'pill-off'),
        text: stateLabel(c.state)
      });

      var actions = A.el('div', { class: 'item-actions' });
      if (c.state !== 'on') {
        actions.appendChild(A.el('button', {
          class: 'btn btn-sm btn-primary', type: 'button', text: 'Bật camera',
          onclick: function (e) { start(c.uid, e.target); }
        }));
      } else {
        actions.appendChild(A.el('button', {
          class: 'btn btn-sm btn-primary', type: 'button', text: 'Xem live',
          onclick: function () { openLive(c); }
        }));
        actions.appendChild(A.el('button', {
          class: 'btn btn-sm', type: 'button', text: 'Tắt',
          onclick: function (e) { stop(c.uid, e.target); }
        }));
      }

      list.appendChild(A.el('li', { class: 'item' }, [
        A.el('div', { class: 'item-top' }, [
          A.el('div', {}, [
            A.el('div', { class: 'item-title', text: c.name }),
            A.el('div', { class: 'item-meta', text: c.base_url +
              (c.viewers ? ' · ' + c.viewers + ' người xem' : '') })
          ]),
          pill
        ]),
        c.last_error ? A.el('div', { class: 'alert alert-error mt-8', text: c.last_error }) : null,
        actions
      ]));
    });
    main.appendChild(list);
  }

  function liveView(cam) {
    var img = A.el('img', {
      alt: 'Luồng camera ' + cam.name,
      src: '/cam/' + cam.uid + '/shot.jpg?t=' + Date.now()
    });
    var badge = A.el('span', { class: 'cam-badge', text: stateLabel(cam.state) });
    var preview = A.el('div', { class: 'cam-preview' }, [badge, img]);

    // Ảnh fallback tự làm mới 1s (MJPEG có thể bị buffer qua Cloudflare).
    var refresh = setInterval(function () {
      img.src = '/cam/' + cam.uid + '/shot.jpg?t=' + Date.now();
    }, 1000);
    // Dọn khi rời trang.
    window.addEventListener('pagehide', function () { clearInterval(refresh); });

    return A.el('div', { class: 'card' }, [
      A.el('div', { class: 'spread' }, [
        A.el('h2', { class: 'mb-0', text: cam.name }),
        A.el('button', {
          class: 'btn btn-sm btn-ghost', type: 'button', text: '← Danh sách',
          onclick: function () { clearInterval(refresh); closeLive(); }
        })
      ]),
      A.el('div', { class: 'mt-12' }, [preview]),
      A.el('div', { class: 'cam-actions' }, [
        A.el('button', {
          class: 'btn', type: 'button', text: 'Chụp ảnh',
          onclick: function () { snapshot(cam.uid); }
        }),
        A.el('button', {
          class: 'btn', type: 'button', text: 'Tắt camera',
          onclick: function () { clearInterval(refresh); stop(cam.uid); }
        })
      ])
    ]);
  }

  function start(uid, btn) {
    btn.disabled = true;
    btn.textContent = 'Đang bật…';
    A.api('/api/admin/cameras/' + uid + '/start', { method: 'POST' })
      .then(function (res) {
        if (res.state === 'on') {
          A.toast('Camera đã sẵn sàng', 'ok');
        } else {
          A.toast('Camera đang khởi động…');
        }
        load();
      })
      .catch(function (err) {
        A.toast(err.message, 'error');
        btn.disabled = false;
        btn.textContent = 'Bật camera';
      });
  }

  function stop(uid, btn) {
    if (btn) { btn.disabled = true; }
    A.api('/api/admin/cameras/' + uid + '/stop', { method: 'POST' })
      .then(function () { A.toast('Đã tắt camera', 'ok'); closeLive(); load(); })
      .catch(function (err) {
        A.toast(err.message, 'error');
        if (btn) { btn.disabled = false; }
      });
  }

  function snapshot(uid) {
    // Mở ảnh trong tab mới để lưu/chia sẻ.
    window.open('/cam/' + uid + '/shot.jpg?t=' + Date.now(), '_blank', 'noopener');
  }

  /* ---------------- Vòng đời ---------------- */

  function init() {
    A.boot().then(function (me) {
      A.buildShell('Camera');
      var who = document.getElementById('who');
      if (who) { who.textContent = me.user; }
      load();
      state.statusTimer = setInterval(function () {
        if (document.visibilityState === 'visible' && !state.current) { load(); }
      }, 15000);
    }).catch(function () { location.href = '/login'; });

    // Đóng tab / ẩn trang → báo tắt camera để tiết kiệm pin.
    window.addEventListener('pagehide', function () {
      stopKeepalive();
      // sendBeacon gửi POST; CSRF không gắn được bằng header nên dùng
      // query token — server chấp nhận cho endpoint keepalive (idempotent).
      if (state.current && navigator.sendBeacon && A.state.csrf) {
        navigator.sendBeacon('/api/admin/cameras/' + state.current.uid +
          '/keepalive?csrf=' + encodeURIComponent(A.state.csrf),
          new Blob([], { type: 'application/json' }));
      }
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else { init(); }
})();
