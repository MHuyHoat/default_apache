/* Admin console — JS dùng chung.
   Quy ước: mọi dữ liệu động render bằng textContent / createElement (không
   innerHTML) để chống XSS. Không có secret nào trong tệp này. */
(function () {
  'use strict';

  var state = { csrf: '', user: '', totp: false };

  /* ---------------- Tiện ích ---------------- */

  function $(sel, root) { return (root || document).querySelector(sel); }
  function $$(sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); }

  function el(tag, attrs, children) {
    var node = document.createElement(tag);
    if (attrs) {
      Object.keys(attrs).forEach(function (k) {
        var v = attrs[k];
        if (v === null || v === undefined || v === false) { return; }
        if (k === 'class') { node.className = v; }
        else if (k === 'text') { node.textContent = v; }
        else if (k === 'dataset') { Object.keys(v).forEach(function (d) { node.dataset[d] = v[d]; }); }
        else if (k.indexOf('on') === 0 && typeof v === 'function') { node.addEventListener(k.slice(2), v); }
        else { node.setAttribute(k, v); }
      });
    }
    (children || []).forEach(function (c) {
      if (c === null || c === undefined || c === false) { return; }
      node.appendChild(typeof c === 'string' ? document.createTextNode(c) : c);
    });
    return node;
  }

  function toast(msg, kind) {
    var t = $('#toast');
    if (!t) { return; }
    t.textContent = msg;
    t.className = 'is-show' + (kind ? ' is-' + kind : '');
    t.hidden = false;
    clearTimeout(toast._timer);
    toast._timer = setTimeout(function () { t.className = ''; t.hidden = true; }, 3200);
  }

  /* ---------------- API ---------------- */

  function api(path, options) {
    var opts = Object.assign({ credentials: 'same-origin' }, options || {});
    opts.headers = Object.assign({ 'Accept': 'application/json' }, opts.headers || {});
    if (opts.body && typeof opts.body !== 'string') {
      opts.headers['Content-Type'] = 'application/json';
      opts.body = JSON.stringify(opts.body);
    }
    var method = (opts.method || 'GET').toUpperCase();
    if (method !== 'GET' && state.csrf) {
      opts.headers['X-CSRF-Token'] = state.csrf;
    }
    return fetch(path, opts).then(function (r) {
      return r.json().catch(function () { return {}; }).then(function (body) {
        if (r.status === 401) {
          if (location.pathname !== '/login') { location.href = '/login'; }
          throw new Error('chưa đăng nhập');
        }
        if (!r.ok || body.ok === false) {
          throw new Error(body.error || ('Lỗi HTTP ' + r.status));
        }
        return body;
      });
    });
  }

  /* ---------------- Định dạng ---------------- */

  function fmtTime(iso) {
    if (!iso) { return ''; }
    var d = new Date(iso);
    if (isNaN(d.getTime())) { return ''; }
    var days = ['CN', 'T2', 'T3', 'T4', 'T5', 'T6', 'T7'];
    var pad = function (n) { return n < 10 ? '0' + n : '' + n; };
    return days[d.getDay()] + ', ' + pad(d.getDate()) + '/' + pad(d.getMonth() + 1) + '/' +
      d.getFullYear() + ' ' + pad(d.getHours()) + ':' + pad(d.getMinutes());
  }

  /** ISO → giá trị cho <input type="datetime-local"> (giờ địa phương). */
  function toLocalInput(iso) {
    if (!iso) { return ''; }
    var d = new Date(iso);
    if (isNaN(d.getTime())) { return ''; }
    var pad = function (n) { return n < 10 ? '0' + n : '' + n; };
    return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()) +
      'T' + pad(d.getHours()) + ':' + pad(d.getMinutes());
  }

  /** datetime-local → RFC3339 kèm offset +07:00 (múi giờ VN). */
  function toRFC3339(localValue) {
    if (!localValue) { return ''; }
    var d = new Date(localValue);
    if (isNaN(d.getTime())) { return ''; }
    // Lấy offset thực của máy để không lệch múi giờ khi đi đường.
    var off = -d.getTimezoneOffset();
    var sign = off >= 0 ? '+' : '-';
    var abs = Math.abs(off);
    var pad = function (n) { return n < 10 ? '0' + n : '' + n; };
    return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()) +
      'T' + pad(d.getHours()) + ':' + pad(d.getMinutes()) + ':' + pad(d.getSeconds()) +
      sign + pad(Math.floor(abs / 60)) + ':' + pad(abs % 60);
  }

  function categoryLabel(k) {
    return { day: 'Dạy học', grading: 'Chấm bài', exam: 'Thi cử', meeting: 'Họp',
      admin: 'Hành chính', personal: 'Cá nhân' }[k] || 'Khác';
  }
  function priorityLabel(k) {
    return { high: 'Cao', normal: 'Vừa', low: 'Thấp' }[k] || 'Vừa';
  }

  /* ---------------- Khung trang ---------------- */

  var NAV = [
    { href: '/', label: 'Tổng quan' },
    { href: '/reminders', label: 'Nhắc việc' },
    { href: '/cameras', label: 'Camera' },
    { href: '/device', label: 'Điều khiển' },
    { href: '/settings', label: 'Cài đặt' },
    { href: '/audit', label: 'Nhật ký' }
  ];

  function activePath() {
    var p = location.pathname.replace(/\/$/, '') || '/';
    return p;
  }

  /** Dựng topbar + nav + main rồi trả về phần main để trang con đổ nội dung. */
  function buildShell(pageTitle) {
    var cur = activePath();
    var body = document.body;

    var top = el('header', { class: 'topbar' }, [
      el('div', { class: 'brand' }, [
        el('span', { class: 'brand-mark', 'aria-hidden': 'true', text: 'MH' }),
        el('span', { text: pageTitle || 'Quản trị' })
      ]),
      el('div', { class: 'topbar-actions' }, [
        el('span', { class: 'muted small', id: 'who' }),
        el('button', {
          class: 'btn btn-sm btn-ghost', type: 'button', text: 'Đăng xuất',
          onclick: doLogout
        })
      ])
    ]);

    var nav = el('nav', { class: 'nav', 'aria-label': 'Điều hướng' },
      NAV.map(function (n) {
        var match = n.href === '/' ? cur === '/' : cur.indexOf(n.href) === 0;
        return el('a', {
          href: n.href, text: n.label,
          'aria-current': match ? 'page' : null
        });
      }));

    var main = el('main', { id: 'main' });
    body.appendChild(top);
    body.appendChild(nav);
    body.appendChild(main);

    if (!$('#toast')) {
      body.appendChild(el('div', { id: 'toast', role: 'status', 'aria-live': 'polite', hidden: 'hidden' }));
    }
    return main;
  }

  function doLogout() {
    api('/api/admin/logout', { method: 'POST' })
      .catch(function () { /* bỏ qua */ })
      .finally(function () { location.href = '/login'; });
  }

  /** Xác thực phiên; trả Promise<me>. Chuyển /login nếu chưa đăng nhập. */
  function boot() {
    return api('/api/admin/me').then(function (me) {
      state.csrf = me.csrf_token;
      state.user = me.user;
      state.totp = !!me.totp;
      return me;
    });
  }

  /* ---------------- Trang login ---------------- */

  function initLogin() {
    var form = $('#login-form');
    if (!form) { return; }


    // Nếu đã đăng nhập thì vào thẳng dashboard.
    api('/api/admin/me').then(function () { location.href = '/'; }).catch(function () { /* chưa đăng nhập */ });

    var alertBox = $('#login-alert');
    var btn = $('#login-btn');

    form.addEventListener('submit', function (e) {
      e.preventDefault();
      alertBox.hidden = true;
      btn.disabled = true;
      btn.textContent = 'Đang đăng nhập…';

      api('/api/admin/login', {
        method: 'POST',
        body: {
          username: $('#username').value.trim(),
          password: $('#password').value,
          totp: ($('#totp') || {}).value || ''
        }
      }).then(function () {
        location.href = '/';
      }).catch(function (err) {
        alertBox.textContent = err.message || 'Đăng nhập thất bại.';
        alertBox.hidden = false;
        // Sai mật khẩu có thể do cần TOTP: hiện ô TOTP để lần sau nhập.
        if (/2 lớp|xác thực/i.test(err.message || '')) {
          $('#totp-field').hidden = false;
          $('#totp').focus();
        }
        btn.disabled = false;
        btn.textContent = 'Đăng nhập';
      });
    });
  }

  /* ---------------- Tự khởi động trang login ---------------- */

  function autoInit() {
    if (document.getElementById('login-form')) {
      initLogin();
    }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', autoInit);
  } else {
    autoInit();
  }

  /* ---------------- Xuất ---------------- */

  window.Admin = {
    state: state,
    $: $, $$: $$, el: el, toast: toast, api: api,
    fmtTime: fmtTime, toLocalInput: toLocalInput, toRFC3339: toRFC3339,
    categoryLabel: categoryLabel, priorityLabel: priorityLabel,
    buildShell: buildShell, boot: boot, doLogout: doLogout,
    initLogin: initLogin
  };
})();
