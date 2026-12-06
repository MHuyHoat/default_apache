/* Nhắc việc — danh sách, tạo/sửa/xoá, done, snooze, gửi thử. */
(function () {
  'use strict';
  var A = window.Admin;

  var state = { items: [], filter: 'today', editing: null };

  var TABS = [
    { key: 'today', label: 'Hôm nay' },
    { key: 'upcoming', label: 'Sắp tới' },
    { key: 'overdue', label: 'Quá hạn' },
    { key: 'done', label: 'Đã xong' },
    { key: 'all', label: 'Tất cả' }
  ];

  function isoFromSec(sec) {
    return sec ? new Date(sec * 1000).toISOString() : '';
  }

  /* ---------------- Danh sách ---------------- */

  function load() {
    var q = '/api/admin/reminders?status=' + encodeURIComponent(state.filter);
    var search = (document.getElementById('search') || {}).value || '';
    if (search.trim()) { q += '&q=' + encodeURIComponent(search.trim()); }

    A.api(q).then(function (res) {
      state.items = res.items || [];
      renderList();
    }).catch(function (err) { A.toast(err.message, 'error'); });
  }

  function renderTabs(container) {
    var tabs = A.el('div', { class: 'tabs', role: 'tablist' });
    TABS.forEach(function (t) {
      tabs.appendChild(A.el('button', {
        class: 'tab', type: 'button', role: 'tab', text: t.label,
        'aria-selected': state.filter === t.key ? 'true' : 'false',
        onclick: function () { state.filter = t.key; load(); renderAll(); }
      }));
    });
    container.appendChild(tabs);
  }

  function badgeFor(t) {
    if (t.status === 'done') { return A.el('span', { class: 'pill pill-done', text: 'Xong' }); }
    if (t.due_at && t.due_at * 1000 < Date.now() && t.status === 'pending') {
      return A.el('span', { class: 'pill pill-overdue', text: 'Quá hạn' });
    }
    if (t.priority === 'high') { return A.el('span', { class: 'pill pill-high', text: 'Cao' }); }
    return null;
  }

  function itemNode(t) {
    var when = t.remind_at ? A.fmtTime(isoFromSec(t.remind_at)) : 'Chưa đặt giờ';
    var actions = A.el('div', { class: 'item-actions' });

    if (t.status !== 'done') {
      actions.appendChild(A.el('button', {
        class: 'btn btn-sm btn-primary', type: 'button', text: '✓ Xong',
        onclick: function () { act(t.uid, 'done'); }
      }));
      actions.appendChild(A.el('button', {
        class: 'btn btn-sm', type: 'button', text: '⏰ 10 phút',
        onclick: function () { snooze(t.uid, 10); }
      }));
      actions.appendChild(A.el('button', {
        class: 'btn btn-sm', type: 'button', text: '⏰ 1 giờ',
        onclick: function () { snooze(t.uid, 60); }
      }));
    } else {
      actions.appendChild(A.el('button', {
        class: 'btn btn-sm', type: 'button', text: 'Mở lại',
        onclick: function () { act(t.uid, 'reopen'); }
      }));
    }
    actions.appendChild(A.el('button', {
      class: 'btn btn-sm btn-ghost', type: 'button', text: 'Gửi thử',
      onclick: function (e) { testSend(t.uid, e.target); }
    }));
    actions.appendChild(A.el('button', {
      class: 'btn btn-sm btn-ghost', type: 'button', text: 'Sửa',
      onclick: function () { openEditor(t); }
    }));
    actions.appendChild(A.el('button', {
      class: 'btn btn-sm btn-ghost', type: 'button', text: 'Xoá',
      onclick: function () { removeTask(t); }
    }));

    var meta = [when, A.categoryLabel(t.category)];
    if (t.snoozed_until) { meta.push('đã dời'); }
    if (t.origin === 'phone') { meta.push('tạo trên điện thoại'); }

    return A.el('li', { class: 'item' }, [
      A.el('div', { class: 'item-top' }, [
        A.el('div', {}, [
          A.el('div', { class: 'item-title', text: t.title }),
          A.el('div', { class: 'item-meta', text: meta.join(' · ') })
        ]),
        badgeFor(t)
      ]),
      t.detail ? A.el('div', { class: 'item-detail', text: t.detail }) : null,
      actions
    ]);
  }

  function renderList() {
    var box = document.getElementById('list');
    if (!box) { return; }
    box.textContent = '';
    if (!state.items.length) {
      box.appendChild(A.el('li', { class: 'empty', text: 'Không có công việc nào.' }));
      return;
    }
    var list = A.el('ul', { class: 'list' });
    state.items.forEach(function (t) { list.appendChild(itemNode(t)); });
    box.appendChild(list);
  }

  /* ---------------- Hành động ---------------- */

  function act(uid, action) {
    A.api('/api/admin/reminders/' + uid + '/' + action, { method: 'POST' })
      .then(function () { A.toast('Đã cập nhật', 'ok'); load(); })
      .catch(function (err) { A.toast(err.message, 'error'); });
  }

  function snooze(uid, minutes) {
    A.api('/api/admin/reminders/' + uid + '/snooze', {
      method: 'POST', body: { minutes: minutes }
    }).then(function () {
      A.toast('Đã dời ' + minutes + ' phút', 'ok');
      load();
    }).catch(function (err) { A.toast(err.message, 'error'); });
  }

  function testSend(uid, btn) {
    btn.disabled = true;
    A.api('/api/admin/reminders/' + uid + '/test', { method: 'POST' })
      .then(function (res) { A.toast(res.detail || 'Đã gửi thử', 'ok'); })
      .catch(function (err) { A.toast(err.message, 'error'); })
      .finally(function () { btn.disabled = false; });
  }

  function removeTask(t) {
    if (!confirm('Xoá "' + t.title + '"? Thao tác này sẽ đồng bộ sang PC.')) { return; }
    A.api('/api/admin/reminders/' + t.uid, { method: 'DELETE' })
      .then(function () { A.toast('Đã xoá', 'ok'); load(); })
      .catch(function (err) { A.toast(err.message, 'error'); });
  }

  /* ---------------- Form ---------------- */

  function openEditor(t) {
    state.editing = t || null;
    var dlg = document.getElementById('editor');
    var form = document.getElementById('editor-form');
    form.reset();

    document.getElementById('editor-title').textContent = t ? 'Sửa công việc' : 'Tạo công việc';

    document.getElementById('f-title').value = t ? t.title : '';
    document.getElementById('f-detail').value = t ? t.detail : '';
    document.getElementById('f-category').value = t ? t.category : 'khac';
    document.getElementById('f-priority').value = t ? t.priority : 'normal';
    document.getElementById('f-due').value = t ? A.toLocalInput(isoFromSec(t.due_at)) : '';
    document.getElementById('f-remind').value = t ? A.toLocalInput(isoFromSec(t.remind_at)) : '';
    document.getElementById('f-lead').value = t ? t.remind_lead : 30;
    var ch = (t && t.channels && t.channels[0]) || { kind: 'telegram', address: '' };
    document.getElementById('f-channel-kind').value = ch.kind;
    document.getElementById('f-channel-addr').value = ch.address;

    var errBox = document.getElementById('editor-error');
    errBox.hidden = true;

    if (typeof dlg.showModal === 'function') { dlg.showModal(); }
    else { dlg.setAttribute('open', ''); }
  }

  function closeEditor() {
    var dlg = document.getElementById('editor');
    if (typeof dlg.close === 'function') { dlg.close(); }
    else { dlg.removeAttribute('open'); }
  }

  function submitEditor(e) {
    e.preventDefault();
    var errBox = document.getElementById('editor-error');
    errBox.hidden = true;

    var kind = document.getElementById('f-channel-kind').value;
    var addr = document.getElementById('f-channel-addr').value.trim();
    var body = {
      title: document.getElementById('f-title').value.trim(),
      detail: document.getElementById('f-detail').value.trim(),
      category: document.getElementById('f-category').value,
      priority: document.getElementById('f-priority').value,
      due_at: A.toRFC3339(document.getElementById('f-due').value),
      remind_at: A.toRFC3339(document.getElementById('f-remind').value),
      remind_lead: Number(document.getElementById('f-lead').value) || 30,
      channels: addr ? [{ kind: kind, address: addr }] : []
    };

    if (!body.title) {
      errBox.textContent = 'Chưa nhập tiêu đề.';
      errBox.hidden = false;
      return;
    }

    var btn = document.getElementById('editor-save');
    btn.disabled = true;

    var req = state.editing
      ? A.api('/api/admin/reminders/' + state.editing.uid, { method: 'PATCH', body: body })
      : A.api('/api/admin/reminders', { method: 'POST', body: body });

    req.then(function () {
      A.toast(state.editing ? 'Đã lưu' : 'Đã tạo công việc', 'ok');
      closeEditor();
      load();
    }).catch(function (err) {
      errBox.textContent = err.message;
      errBox.hidden = false;
    }).finally(function () { btn.disabled = false; });
  }

  /* ---------------- Khung trang ---------------- */

  function renderAll() {
    var main = document.getElementById('main');
    if (!main) { return; }
    main.textContent = '';

    main.appendChild(A.el('div', { class: 'spread' }, [
      A.el('h1', { class: 'mb-0', text: 'Nhắc việc' }),
      A.el('button', {
        class: 'btn btn-primary btn-sm', type: 'button', text: '+ Tạo',
        onclick: function () { openEditor(null); }
      })
    ]));

    renderTabs(main);

    var searchRow = A.el('div', { class: 'row mt-8' }, [
      A.el('input', {
        id: 'search', type: 'search', placeholder: 'Tìm công việc…',
        'aria-label': 'Tìm công việc',
        onkeydown: function (e) { if (e.key === 'Enter') { load(); } }
      }),
      A.el('button', { class: 'btn btn-sm', type: 'button', text: 'Tìm', onclick: load })
    ]);
    main.appendChild(searchRow);

    main.appendChild(A.el('div', { id: 'list', class: 'mt-12' }));

    // Dialog tạo/sửa
    main.appendChild(editorDialog());
  }

  function editorDialog() {
    var dlg = A.el('dialog', { id: 'editor', 'aria-labelledby': 'editor-title' }, [
      A.el('div', { class: 'dialog-head' }, [
        A.el('h2', { id: 'editor-title', class: 'mb-0', text: 'Tạo công việc' }),
        A.el('button', {
          class: 'btn btn-sm btn-ghost', type: 'button', text: '✕', 'aria-label': 'Đóng',
          onclick: closeEditor
        })
      ]),
      A.el('form', { id: 'editor-form', onsubmit: submitEditor }, [
        A.el('div', { class: 'dialog-body' }, [
          A.el('div', { class: 'field' }, [
            A.el('label', { for: 'f-title', text: 'Tiêu đề *' }),
            A.el('input', { id: 'f-title', required: 'required', maxlength: '300' })
          ]),
          A.el('div', { class: 'field' }, [
            A.el('label', { for: 'f-detail', text: 'Mô tả' }),
            A.el('textarea', { id: 'f-detail', maxlength: '4000', rows: '3' })
          ]),
          A.el('div', { class: 'field-row' }, [
            A.el('div', { class: 'field' }, [
              A.el('label', { for: 'f-category', text: 'Nhóm' }),
              A.el('select', { id: 'f-category' }, [
                A.el('option', { value: 'khac', text: 'Khác' }),
                A.el('option', { value: 'day', text: 'Dạy học' }),
                A.el('option', { value: 'grading', text: 'Chấm bài' }),
                A.el('option', { value: 'exam', text: 'Thi cử' }),
                A.el('option', { value: 'meeting', text: 'Họp' }),
                A.el('option', { value: 'admin', text: 'Hành chính' }),
                A.el('option', { value: 'personal', text: 'Cá nhân' })
              ])
            ]),
            A.el('div', { class: 'field' }, [
              A.el('label', { for: 'f-priority', text: 'Ưu tiên' }),
              A.el('select', { id: 'f-priority' }, [
                A.el('option', { value: 'normal', text: 'Vừa' }),
                A.el('option', { value: 'high', text: 'Cao' }),
                A.el('option', { value: 'low', text: 'Thấp' })
              ])
            ])
          ]),
          A.el('div', { class: 'field-row' }, [
            A.el('div', { class: 'field' }, [
              A.el('label', { for: 'f-due', text: 'Hạn (due)' }),
              A.el('input', { id: 'f-due', type: 'datetime-local' })
            ]),
            A.el('div', { class: 'field' }, [
              A.el('label', { for: 'f-remind', text: 'Giờ nhắc' }),
              A.el('input', { id: 'f-remind', type: 'datetime-local' })
            ])
          ]),
          A.el('div', { class: 'field' }, [
            A.el('label', { for: 'f-lead', text: 'Nhắc trước (phút) — dùng khi bỏ trống giờ nhắc' }),
            A.el('input', { id: 'f-lead', type: 'number', min: '1', max: '10080', value: '30' })
          ]),
          A.el('div', { class: 'field-row' }, [
            A.el('div', { class: 'field' }, [
              A.el('label', { for: 'f-channel-kind', text: 'Kênh nhắc' }),
              A.el('select', { id: 'f-channel-kind' }, [
                A.el('option', { value: 'telegram', text: 'Telegram' }),
                A.el('option', { value: 'email', text: 'Email' })
              ])
            ]),
            A.el('div', { class: 'field' }, [
              A.el('label', { for: 'f-channel-addr', text: 'Chat ID / Email' }),
              A.el('input', { id: 'f-channel-addr', placeholder: '123456789 hoặc ban@email.com' })
            ])
          ]),
          A.el('div', { id: 'editor-error', class: 'alert alert-error', role: 'alert', hidden: 'hidden' })
        ]),
        A.el('div', { class: 'dialog-foot' }, [
          A.el('button', { class: 'btn btn-ghost', type: 'button', text: 'Huỷ', onclick: closeEditor }),
          A.el('button', { class: 'btn btn-primary', type: 'submit', id: 'editor-save', text: 'Lưu' })
        ])
      ])
    ]);
    return dlg;
  }

  function init() {
    A.boot().then(function (me) {
      A.buildShell('Nhắc việc');
      var who = document.getElementById('who');
      if (who) { who.textContent = me.user; }
      renderAll();
      load();
    }).catch(function () { location.href = '/login'; });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else { init(); }
})();
