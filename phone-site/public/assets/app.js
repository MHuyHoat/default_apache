/* Phone-site — trang bảo trì + widget chat.
   Không dùng thư viện/CDN ngoài. Toàn bộ nội dung người dùng được render bằng
   textContent (không innerHTML) để tránh XSS. */
(function () {
  "use strict";

  var CFG = Object.assign({
    siteName: "Mai Huy Hoạt",
    domain: "maihuyhoat.io.vn",
    statusBadge: "Đang bảo trì",
    description: "Trang đang được bảo trì.",
    eta: "",
    lastUpdated: "",
    telegramUrl: "https://t.me/",
    checkIntervalSeconds: 60,
    sessionStorageKey: "mhh.chat.session",
    useSSE: false
  }, window.PHONE_SITE_CONFIG || {});

  var POLL_MS = 4000;
  var BUSY_FALLBACK_MS = 180000;

  function $(sel, root) { return (root || document).querySelector(sel); }
  function $$(sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); }

  /* ---------------- Config rendering ---------------- */

  function applyConfig() {
    $$("[data-config]").forEach(function (el) {
      var key = el.getAttribute("data-config");
      if (key && CFG[key]) el.textContent = CFG[key];
    });
    $$("#telegram-fallback, #chat-telegram").forEach(function (a) {
      a.href = CFG.telegramUrl;
    });
    var dlg = $("#chat-telegram");
    if (dlg && CFG.telegramUrl) {
      // Link dự phòng luôn dùng được kể cả khi JS lỗi giữa chừng.
      dlg.setAttribute("target", "_blank");
      dlg.setAttribute("rel", "noopener noreferrer");
    }
    var year = $("#year");
    if (year) year.textContent = String(new Date().getFullYear());
  }

  /* ---------------- Health check ---------------- */

  var healthEl = null;

  function setHealth(state, text) {
    if (!healthEl) return;
    healthEl.className = "health health--" + state;
    healthEl.textContent = text;
  }

  function checkHealth() {
    setHealth("unknown", "Đang kiểm tra…");
    var ctrl = typeof AbortController !== "undefined" ? new AbortController() : null;
    var timer = setTimeout(function () { if (ctrl) ctrl.abort(); }, 6000);

    fetch("/healthz", { cache: "no-store", signal: ctrl ? ctrl.signal : undefined })
      .then(function (r) {
        if (!r.ok) throw new Error("HTTP " + r.status);
        return r.json();
      })
      .then(function (data) {
        if (data && data.ok && data.tasks !== undefined) {
          setHealth("ok", "Máy chủ hoạt động · " + data.tasks + " việc đã đồng bộ");
        } else {
          setHealth("warn", "Máy chủ phản hồi bất thường");
        }
      })
      .catch(function () {
        setHealth("down", "Không kết nối được máy chủ — vẫn có thể chat qua Telegram");
      })
      .finally(function () { clearTimeout(timer); });
  }

  /* ---------------- Chat API ---------------- */

  function api(path, options) {
    var opts = Object.assign({ cache: "no-store", headers: { "Content-Type": "application/json" } }, options || {});
    return fetch(path, opts).then(function (r) {
      return r.json().catch(function () { return {}; }).then(function (body) {
        if (!r.ok || body.ok === false) {
          var msg = (body && body.error) ? body.error : ("Lỗi HTTP " + r.status);
          var err = new Error(msg);
          err.status = r.status;
          throw err;
        }
        return body;
      });
    });
  }

  var chat = {
    sessionId: null,
    lastId: 0,
    opened: false,
    pollTimer: null,
    statusTimer: null,
    busyUntil: 0,
    sending: false,
    es: null
  };

  function getStoredSession() {
    try { return window.localStorage.getItem(CFG.sessionStorageKey); } catch (e) { return null; }
  }
  function storeSession(id) {
    try { window.localStorage.setItem(CFG.sessionStorageKey, id); } catch (e) { /* private mode */ }
  }

  function ensureSession() {
    if (chat.sessionId) return Promise.resolve(chat.sessionId);

    var stored = getStoredSession();
    if (stored) {
      chat.sessionId = stored;
      // Kiểm tra còn sống không; nếu chết thì tạo mới bên dưới.
      return api("/api/chat/status?session_id=" + encodeURIComponent(stored))
        .then(function () { return stored; })
        .catch(function () {
          chat.sessionId = null;
          return createSession();
        });
    }
    return createSession();
  }

  function createSession() {
    return api("/api/chat/session", { method: "POST", body: "{}" }).then(function (res) {
      chat.sessionId = res.session_id;
      storeSession(res.session_id);
      return res.session_id;
    });
  }

  /* ---------------- Rendering ---------------- */

  var logEl, statusEl, bannerEl, inputEl, sendBtn;

  function appendMessage(m) {
    if (!logEl) return;
    if (m.id && m.id <= chat.lastId) return;
    if (m.id) chat.lastId = Math.max(chat.lastId, m.id);

    var li = document.createElement("li");
    var role = m.role === "admin" ? "admin" : (m.role === "system" ? "system" : "user");
    li.className = "msg msg--" + role;

    var text = document.createElement("span");
    text.className = "msg__text";
    text.textContent = m.text; // chống XSS: luôn dùng textContent
    li.appendChild(text);

    if (m.ts) {
      var meta = document.createElement("time");
      meta.className = "msg__meta";
      var d = new Date(m.ts);
      if (!isNaN(d.getTime())) {
        meta.dateTime = m.ts;
        meta.textContent = d.toLocaleTimeString("vi-VN", { hour: "2-digit", minute: "2-digit" });
      }
      li.appendChild(meta);
    }

    logEl.appendChild(li);
    logEl.scrollTop = logEl.scrollHeight;
  }

  function setStatusLabel(text) { if (statusEl) statusEl.textContent = text; }

  function applyStatus(status, busyUntil) {
    if (busyUntil) {
      var t = Date.parse(busyUntil);
      if (!isNaN(t)) chat.busyUntil = t;
    }
    var busy = status === "admin_busy";
    if (bannerEl) bannerEl.hidden = !busy;

    if (busy) {
      setStatusLabel("Admin đang bận");
    } else if (status === "answered") {
      setStatusLabel("Admin đã trả lời");
    } else if (status === "closed") {
      setStatusLabel("Phiên đã đóng");
    } else if (chat.lastId === 0) {
      setStatusLabel("Kết nối trực tiếp với admin");
    } else {
      setStatusLabel("Đã gửi tới admin — chờ trả lời");
    }
  }

  /* ---------------- Polling ---------------- */

  function pollMessages() {
    if (!chat.sessionId) return;
    api("/api/chat/messages?session_id=" + encodeURIComponent(chat.sessionId) + "&since=" + chat.lastId)
      .then(function (res) {
        (res.messages || []).forEach(appendMessage);
        applyStatus(res.status, res.busy_until);
      })
      .catch(function (err) {
        if (err.status === 404 || err.status === 410) {
          chat.sessionId = null;
          chat.lastId = 0;
          if (logEl) logEl.replaceChildren();
          ensureSession().then(startSessionSync);
        }
      });
  }

  function pollStatus() {
    if (!chat.sessionId) return;
    api("/api/chat/status?session_id=" + encodeURIComponent(chat.sessionId))
      .then(function (res) { applyStatus(res.status, res.busy_until); })
      .catch(function () { /* bỏ qua: vòng poll sau thử lại */ });
  }

  function startPolling() {
    stopPolling();
    chat.pollTimer = setInterval(pollMessages, POLL_MS);
    chat.statusTimer = setInterval(pollStatus, 10000);
  }

  function stopPolling() {
    if (chat.pollTimer) clearInterval(chat.pollTimer);
    if (chat.statusTimer) clearInterval(chat.statusTimer);
    chat.pollTimer = chat.statusTimer = null;
  }

  function startSSE() {
    if (!("EventSource" in window) || !chat.sessionId) return;
    try {
      chat.es = new EventSource("/api/chat/stream?session_id=" + encodeURIComponent(chat.sessionId) + "&since=" + chat.lastId);
      chat.es.addEventListener("message", function (ev) {
        try { appendMessage(JSON.parse(ev.data)); } catch (e) { /* bỏ qua */ }
      });
      chat.es.addEventListener("status", function (ev) {
        try { applyStatus(JSON.parse(ev.data).status, null); } catch (e) { /* bỏ qua */ }
      });
      chat.es.onerror = function () {
        if (chat.es) chat.es.close();
        chat.es = null;
        startPolling();
      };
      stopPolling();
    } catch (e) {
      startPolling();
    }
  }

  /* ---------------- Send ---------------- */

  function sendMessage(text) {
    text = String(text || "").trim();
    if (!text || chat.sending) return;
    if (text.length > 2000) text = text.slice(0, 2000);

    chat.sending = true;
    if (sendBtn) sendBtn.disabled = true;
    setStatusLabel("Đang gửi…");

    ensureSession()
      .then(function () {
        return api("/api/chat/messages", {
          method: "POST",
          body: JSON.stringify({ session_id: chat.sessionId, text: text })
        });
      })
      .then(function (res) {
        chat.busyUntil = Date.now() + BUSY_FALLBACK_MS;
        applyStatus(res.status || "waiting", res.busy_until);
        if (inputEl) {
          inputEl.value = "";
          autoGrow(inputEl);
        }
        // Chỉ hiển thị bản ghi thật từ server để không bị trùng tin.
        pollMessages();
      })
      .catch(function (err) {
        appendSystem(err.status === 429
          ? "Bạn gửi hơi nhanh, vui lòng chờ vài giây rồi thử lại."
          : "Không gửi được tin nhắn. Vui lòng thử lại hoặc dùng Telegram.");
      })
      .finally(function () {
        chat.sending = false;
        if (sendBtn) sendBtn.disabled = false;
        if (inputEl) inputEl.focus();
      });
  }

  function appendSystem(text) {
    appendMessage({ role: "system", text: text, ts: new Date().toISOString(), id: chat.lastId + 1 });
  }

  function autoGrow(el) {
    el.style.height = "auto";
    el.style.height = Math.min(el.scrollHeight, 130) + "px";
  }

  /* ---------------- Open/close ---------------- */

  var lastFocused = null;

  function startSessionSync() {
    if (!chat.sessionId) return;
    pollMessages();
    if (CFG.useSSE) startSSE(); else startPolling();
  }

  function openChat() {
    var root = $("#chat-root");
    if (!root) {
      window.location.href = CFG.telegramUrl;
      return;
    }
    lastFocused = document.activeElement;
    root.hidden = false;
    document.body.classList.add("chat-open");
    chat.opened = true;
    setStatusLabel("Đang kết nối…");

    ensureSession()
      .then(function () {
        startSessionSync();
        if (inputEl) inputEl.focus();
      })
      .catch(function () {
        setStatusLabel("Không tạo được phiên chat");
        appendSystem("Không kết nối được máy chủ chat. Vui lòng dùng Telegram.");
      });
  }

  function closeChat() {
    var root = $("#chat-root");
    if (root) root.hidden = true;
    document.body.classList.remove("chat-open");
    chat.opened = false;
    stopPolling();
    if (chat.es) { chat.es.close(); chat.es = null; }
    if (lastFocused && lastFocused.focus) lastFocused.focus();
  }

  /* ---------------- Boot ---------------- */

  function boot() {
    applyConfig();
    healthEl = $("#health-state");
    logEl = $("#chat-log");
    statusEl = $("#chat-status");
    bannerEl = $("#chat-banner");
    inputEl = $("#chat-input");
    sendBtn = $("#chat-send");

    checkHealth();
    setInterval(checkHealth, Math.max(30, Number(CFG.checkIntervalSeconds) || 60) * 1000);

    var openBtn = $("#open-chat");
    if (openBtn) openBtn.addEventListener("click", openChat);

    var reloadBtn = $("#reload");
    if (reloadBtn) {
      reloadBtn.addEventListener("click", function () {
        checkHealth();
        if (chat.opened) { pollMessages(); pollStatus(); }
        if (reloadBtn) {
          var old = reloadBtn.textContent;
          reloadBtn.textContent = "✓ Đã kiểm tra";
          setTimeout(function () { reloadBtn.textContent = old; }, 1800);
        }
      });
    }

    $$("[data-chat-close]").forEach(function (el) {
      el.addEventListener("click", closeChat);
    });

    document.addEventListener("keydown", function (e) {
      if (e.key === "Escape" && chat.opened) closeChat();
    });

    var form = $("#chat-form");
    if (form) {
      form.addEventListener("submit", function (e) {
        e.preventDefault();
        sendMessage(inputEl ? inputEl.value : "");
      });
    }

    if (inputEl) {
      inputEl.addEventListener("keydown", function (e) {
        if (e.key === "Enter" && (e.ctrlKey || e.metaKey)) {
          e.preventDefault();
          sendMessage(inputEl.value);
        }
      });
      inputEl.addEventListener("input", function () { autoGrow(inputEl); });
    }

    // Dọn khi rời trang.
    window.addEventListener("pagehide", function () {
      stopPolling();
      if (chat.es) chat.es.close();
    });
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", boot);
  } else {
    boot();
  }
})();
