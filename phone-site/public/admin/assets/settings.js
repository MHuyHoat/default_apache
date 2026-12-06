/* Cài đặt — đổi mật khẩu, phiên đăng nhập, thông tin sync. */
(function () {
  'use strict';
  var A = window.Admin;

  function render() {
    var main = document.getElementById('main');
    if (!main) { return; }
    main.textContent = '';

    main.appendChild(A.el('h1', { text: 'Cài đặt' }));

    // Đổi mật khẩu
    main.appendChild(A.el('div', { class: 'card' }, [
      A.el('h2', { text: 'Đổi mật khẩu' }),
      A.el('form', { id: 'pw-form', onsubmit: changePassword }, [
        A.el('div', { class: 'field' }, [
          A.el('label', { for: 'pw-old', text: 'Mật khẩu hiện tại' }),
          A.el('input', { id: 'pw-old', type: 'password', autocomplete: 'current-password', required: 'required' })
        ]),
        A.el('div', { class: 'field' }, [
          A.el('label', { for: 'pw-new', text: 'Mật khẩu mới (≥ 8 ký tự)' }),
          A.el('input', { id: 'pw-new', type: 'password', autocomplete: 'new-password', required: 'required', minlength: '8' })
        ]),
        A.el('div', { class: 'field' }, [
          A.el('label', { for: 'pw-confirm', text: 'Nhập lại mật khẩu mới' }),
          A.el('input', { id: 'pw-confirm', type: 'password', autocomplete: 'new-password', required: 'required', minlength: '8' })
        ]),
        A.el('div', { id: 'pw-error', class: 'alert alert-error', role: 'alert', hidden: 'hidden' }),
        A.el('button', { class: 'btn btn-primary', type: 'submit', text: 'Đổi mật khẩu' })
      ]),
      A.el('p', { class: 'muted small mt-8 mb-0', text:
        'Mật khẩu lưu dạng argon2id. Đổi xong nên cập nhật ADMIN_PASSWORD_HASH trong .env để giữ sau khi khởi động lại.' })
    ]));

    // Phiên đăng nhập
    var sessCard = A.el('div', { class: 'card mt-12' }, [
      A.el('div', { class: 'spread' }, [
        A.el('h2', { class: 'mb-0', text: 'Phiên đăng nhập' }),
        A.el('button', {
          class: 'btn btn-sm btn-danger', type: 'button', text: 'Đăng xuất mọi thiết bị',
          onclick: revokeAll
        })
      ]),
      A.el('div', { id: 'sessions', class: 'mt-12' }, [
        A.el('p', { class: 'muted small', text: 'Đang tải…' })
      ])
    ]);
    main.appendChild(sessCard);

    // Sync info
    main.appendChild(A.el('div', { class: 'card mt-12' }, [
      A.el('h2', { text: 'Đồng bộ với PC' }),
      A.el('div', { id: 'sync-box' }, [A.el('p', { class: 'muted small', text: 'Đang tải…' })])
    ]));

    loadSessions();
    loadSync();
  }

  function changePassword(e) {
    e.preventDefault();
    var errBox = document.getElementById('pw-error');
    errBox.hidden = true;

    var oldPass = document.getElementById('pw-old').value;
    var newPass = document.getElementById('pw-new').value;
    var confirmPass = document.getElementById('pw-confirm').value;

    if (newPass !== confirmPass) {
      errBox.textContent = 'Mật khẩu mới nhập lại không khớp.';
      errBox.hidden = false;
      return;
    }
    if (newPass.length < 8) {
      errBox.textContent = 'Mật khẩu mới phải có ít nhất 8 ký tự.';
      errBox.hidden = false;
      return;
    }

    A.api('/api/admin/password', {
      method: 'POST',
      body: { old_password: oldPass, new_password: newPass }
    }).then(function () {
      A.toast('Đã đổi mật khẩu', 'ok');
      document.getElementById('pw-form').reset();
    }).catch(function (err) {
      errBox.textContent = err.message;
      errBox.hidden = false;
    });
  }

  function loadSessions() {
    A.api('/api/admin/sessions').then(function (res) {
      var box = document.getElementById('sessions');
      if (!box) { return; }
      box.textContent = '';
      var items = res.sessions || [];
      if (!items.length) {
        box.appendChild(A.el('p', { class: 'muted small mb-0', text: 'Không có phiên nào.' }));
        return;
      }
      var list = A.el('ul', { class: 'list' });
      items.forEach(function (s) {
        var ua = s.user_agent || 'Thiết bị không rõ';
        list.appendChild(A.el('li', { class: 'item' }, [
          A.el('div', { class: 'item-top' }, [
            A.el('div', {}, [
              A.el('div', { class: 'item-title', text: ua.slice(0, 50) }),
              A.el('div', { class: 'item-meta', text:
                s.ip + ' · hoạt động ' + A.fmtTime(new Date(s.last_seen * 1000).toISOString()) })
            ]),
            A.el('button', {
              class: 'btn btn-sm btn-ghost', type: 'button', text: 'Thu hồi',
              onclick: function () { revokeOne(s.id); }
            })
          ])
        ]));
      });
      box.appendChild(list);
    }).catch(function (err) {
      var box = document.getElementById('sessions');
      if (box) { box.textContent = ''; box.appendChild(A.el('div', { class: 'alert alert-error', text: err.message })); }
    });
  }

  function revokeOne(id) {
    A.api('/api/admin/sessions/revoke', { method: 'POST', body: { id: id } })
      .then(function () { A.toast('Đã thu hồi phiên', 'ok'); loadSessions(); })
      .catch(function (err) { A.toast(err.message, 'error'); });
  }

  function revokeAll() {
    if (!confirm('Đăng xuất khỏi mọi thiết bị (kể cả phiên này)?')) { return; }
    A.api('/api/admin/sessions/revoke', { method: 'POST', body: { all: true } })
      .then(function () { location.href = '/login'; })
      .catch(function (err) { A.toast(err.message, 'error'); });
  }

  function loadSync() {
    A.api('/api/admin/sync/status').then(function (res) {
      var box = document.getElementById('sync-box');
      if (!box) { return; }
      box.textContent = '';
      var s = res.sync || {};
      if (!s.enabled) {
        box.appendChild(A.el('p', { class: 'alert alert-warn mb-0', text:
          'Đồng bộ đang tắt. Đặt SYNC_ENABLED=1 và SYNC_HUB_URL/SYNC_SECRET trong .env.' }));
        return;
      }
      var rows = [
        ['Hub', s.hub_url || '—'],
        ['Thiết bị', s.device_id || '—'],
        ['Chu kỳ', (s.interval_s || 0) + ' giây'],
        ['Outbox chờ', String(s.pending_outbox || 0)],
        ['Lần cuối', s.last_ok ? A.fmtTime(new Date(s.last_ok * 1000).toISOString()) : 'chưa'],
        ['Cursor', s.cursor || '—']
      ];
      rows.forEach(function (r) {
        box.appendChild(A.el('div', { class: 'spread mt-8' }, [
          A.el('span', { class: 'muted small', text: r[0] }),
          A.el('span', { class: 'small', text: r[1] })
        ]));
      });
      if (s.last_error) {
        box.appendChild(A.el('div', { class: 'alert alert-error mt-8', text: s.last_error }));
      }
    }).catch(function (err) {
      var box = document.getElementById('sync-box');
      if (box) { box.textContent = ''; box.appendChild(A.el('div', { class: 'alert alert-error', text: err.message })); }
    });
  }

  function init() {
    A.boot().then(function (me) {
      A.buildShell('Cài đặt');
      var who = document.getElementById('who');
      if (who) { who.textContent = me.user; }
      render();
    }).catch(function () { location.href = '/login'; });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else { init(); }
})();
