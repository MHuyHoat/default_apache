/* Nhật ký — 100 hành động gần nhất. */
(function () {
  'use strict';
  var A = window.Admin;

  function rowLabel(action) {
    return {
      login_ok: 'Đăng nhập', login_failed: 'Đăng nhập sai', login_locked: 'Bị khoá đăng nhập',
      login_totp_failed: 'Sai mã 2 lớp', password_change: 'Đổi mật khẩu',
      session_revoke: 'Thu hồi phiên', task_create: 'Tạo công việc',
      task_update: 'Sửa công việc', task_delete: 'Xoá công việc',
      task_done: 'Xong công việc', task_snooze: 'Dời nhắc',
      task_test: 'Gửi thử', camera_create: 'Thêm camera',
      camera_update: 'Sửa camera', camera_delete: 'Xoá camera',
      camera_start: 'Bật camera', camera_stop: 'Tắt camera',
      camera_start_fail: 'Bật camera lỗi', sync_now: 'Đồng bộ ngay'
    }[action] || action;
  }

  function load() {
    A.api('/api/admin/audit?limit=100').then(function (res) {
      var box = document.getElementById('audit-list');
      if (!box) { return; }
      box.textContent = '';
      var items = res.items || [];
      if (!items.length) {
        box.appendChild(A.el('div', { class: 'empty', text: 'Chưa có hoạt động nào.' }));
        return;
      }
      var list = A.el('ul', { class: 'list' });
      items.forEach(function (it) {
        list.appendChild(A.el('li', { class: 'item' }, [
          A.el('div', { class: 'item-top' }, [
            A.el('div', {}, [
              A.el('div', { class: 'item-title', text: rowLabel(it.action) }),
              A.el('div', { class: 'item-meta', text:
                A.fmtTime(new Date(it.at * 1000).toISOString()) +
                (it.user ? ' · ' + it.user : '') + (it.ip ? ' · ' + it.ip : '') })
            ])
          ]),
          it.target || it.detail
            ? A.el('div', { class: 'item-detail', text: [it.target, it.detail].filter(Boolean).join(' — ') })
            : null
        ]));
      });
      box.appendChild(list);
    }).catch(function (err) {
      var box = document.getElementById('audit-list');
      if (box) { box.textContent = ''; box.appendChild(A.el('div', { class: 'alert alert-error', text: err.message })); }
    });
  }

  function init() {
    A.boot().then(function (me) {
      A.buildShell('Nhật ký');
      var who = document.getElementById('who');
      if (who) { who.textContent = me.user; }
      var main = document.getElementById('main');
      main.appendChild(A.el('div', { class: 'spread' }, [
        A.el('h1', { class: 'mb-0', text: 'Nhật ký hoạt động' }),
        A.el('button', { class: 'btn btn-sm', type: 'button', text: 'Tải lại', onclick: load })
      ]));
      main.appendChild(A.el('div', { id: 'audit-list', class: 'mt-12' }));
      load();
    }).catch(function () { location.href = '/login'; });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else { init(); }
})();
