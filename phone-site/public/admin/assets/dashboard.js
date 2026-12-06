/* Dashboard — thẻ trạng thái + nhắc sắp tới + camera + sync. */
(function () {
  'use strict';
  var A = window.Admin;

  function statCard(label, value, cls) {
    return A.el('div', { class: 'stat' }, [
      A.el('div', { class: 'stat-label', text: label }),
      A.el('div', { class: 'stat-value' + (cls ? ' ' + cls : ''), text: String(value) })
    ]);
  }

  function batteryText(b) {
    if (!b || b.capacity === null || b.capacity === undefined) { return 'Không đọc được'; }
    var parts = [b.capacity + '%'];
    if (b.temp !== null && b.temp !== undefined) { parts.push(b.temp.toFixed(1) + '°C'); }
    if (b.status) { parts.push(b.status); }
    return parts.join(' · ');
  }

  function render(main, d) {
    main.textContent = '';

    main.appendChild(A.el('h1', { text: 'Tổng quan' }));

    // Cảnh báo cấu hình
    if (d.dry_run) {
      main.appendChild(A.el('div', { class: 'alert alert-warn' }, [
        'DRY_RUN đang BẬT — nhắc việc sẽ không gửi thật. Đặt DRY_RUN=0 trong .env.'
      ]));
    }
    if (!d.cam_enabled) {
      main.appendChild(A.el('div', { class: 'alert alert-warn mt-8' }, [
        'Camera đang tắt (CAM_ENABLED=0).'
      ]));
    }

    // Thẻ số liệu
    var grid = A.el('div', { class: 'grid mt-12' }, [
      statCard('Đang chờ', d.counts.pending),
      statCard('Hôm nay', d.counts.today, 'is-ok'),
      statCard('Quá hạn', d.counts.overdue, d.counts.overdue > 0 ? 'is-danger' : ''),
      statCard('Xong 7 ngày', d.counts.done_week)
    ]);
    main.appendChild(grid);

    // Camera + sync + máy
    var camState = d.camera_state || 'off';
    var camPill = A.el('span', {
      class: 'pill ' + (camState === 'on' ? 'pill-on' : 'pill-off'),
      text: camState === 'on' ? 'Đang bật'
        : camState === 'starting' ? 'Đang bật…'
        : camState === 'error' ? 'Lỗi' : 'Đang tắt'
    });

    var sync = d.sync || {};
    var syncPill = A.el('span', {
      class: 'pill ' + (sync.last_error ? 'pill-overdue' : (sync.last_ok ? 'pill-on' : 'pill-off')),
      text: !sync.enabled ? 'Tắt' : (sync.last_error ? 'Lỗi' : (sync.last_ok ? 'OK' : 'Chưa chạy'))
    });

    main.appendChild(A.el('div', { class: 'card mt-12' }, [
      A.el('h2', { text: 'Trạng thái hệ thống' }),
      A.el('div', { class: 'spread mt-8' }, [
        A.el('span', { class: 'muted small', text: 'Camera' }), camPill
      ]),
      A.el('div', { class: 'spread mt-8' }, [
        A.el('span', { class: 'muted small', text: 'Đồng bộ PC' }), syncPill
      ]),
      A.el('p', { class: 'muted small mt-8 mb-0', text:
        'Pin: ' + batteryText(d.battery) + ' · cloudflared: ' + (d.cloudflared ? 'đang chạy' : 'không thấy') }),
      A.el('p', { class: 'muted small mt-8 mb-0', text:
        'Phiên bản ' + d.version + ' · hoạt động ' + Math.round(d.uptime_s / 60) + ' phút · ' +
        'Telegram: ' + d.telegram_mode })
    ]));

    // Sync chi tiết
    if (sync.enabled) {
      var syncInfo = A.el('div', { class: 'card mt-12' }, [
        A.el('div', { class: 'spread' }, [
          A.el('h2', { class: 'mb-0', text: 'Đồng bộ' }),
          A.el('button', {
            class: 'btn btn-sm', type: 'button', text: 'Đồng bộ ngay',
            onclick: function (e) { syncNow(e.target); }
          })
        ]),
        A.el('p', { class: 'muted small mt-8 mb-0', id: 'sync-line', text:
          'Outbox chờ: ' + (sync.pending_outbox || 0) +
          ' · Lần cuối: ' + (sync.last_ok ? A.fmtTime(new Date(sync.last_ok * 1000).toISOString()) : 'chưa') })
      ]);
      if (sync.last_error) {
        syncInfo.appendChild(A.el('div', { class: 'alert alert-error mt-8', text: sync.last_error }));
      }
      main.appendChild(syncInfo);
    }

    // Nhắc sắp tới
    var list = A.el('ul', { class: 'list' });
    var upcoming = d.upcoming || [];
    if (!upcoming.length) {
      list.appendChild(A.el('li', { class: 'empty', text: 'Không có nhắc việc sắp tới.' }));
    } else {
      upcoming.forEach(function (t) {
        list.appendChild(A.el('li', { class: 'item' }, [
          A.el('div', { class: 'item-top' }, [
            A.el('div', {}, [
              A.el('div', { class: 'item-title', text: t.title }),
              A.el('div', { class: 'item-meta', text:
                A.fmtTime(t.remind_at ? new Date(t.remind_at * 1000).toISOString() : '') +
                ' · ' + A.categoryLabel(t.category) })
            ]),
            t.priority === 'high' ? A.el('span', { class: 'pill pill-high', text: 'Cao' }) : null
          ])
        ]));
      });
    }
    main.appendChild(A.el('div', { class: 'card mt-12' }, [
      A.el('div', { class: 'spread' }, [
        A.el('h2', { class: 'mb-0', text: 'Nhắc việc sắp tới' }),
        A.el('a', { class: 'btn btn-sm', href: '/reminders', text: 'Xem tất cả' })
      ]),
      A.el('div', { class: 'mt-12' }, [list])
    ]));
  }

  function syncNow(btn) {
    btn.disabled = true;
    btn.textContent = 'Đang đồng bộ…';
    A.api('/api/admin/sync/now', { method: 'POST' })
      .then(function (res) {
        var r = res.result || {};
        if (r.ok) {
          A.toast('Đồng bộ xong: gửi ' + (r.pushed || 0) + ', nhận ' + (r.pulled || 0), 'ok');
        } else {
          A.toast('Lỗi: ' + (r.error || 'không rõ'), 'error');
        }
        load();
      })
      .catch(function (err) { A.toast(err.message, 'error'); })
      .finally(function () { btn.disabled = false; btn.textContent = 'Đồng bộ ngay'; });
  }

  function load() {
    A.api('/api/admin/dashboard').then(function (res) {
      render(document.getElementById('main'), res.dashboard);
    }).catch(function (err) {
      var main = document.getElementById('main');
      main.textContent = '';
      main.appendChild(A.el('div', { class: 'alert alert-error', text: err.message }));
    });
  }

  function init() {
    A.boot().then(function (me) {
      A.buildShell('Tổng quan');
      var who = document.getElementById('who');
      if (who) { who.textContent = me.user; }
      load();
      // Tự làm mới mỗi 30s (dashboard nhẹ).
      setInterval(function () {
        if (document.visibilityState === 'visible') { load(); }
      }, 30000);
    }).catch(function () { location.href = '/login'; });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else { init(); }
})();
