/**
 * Test Cloudflare Worker hub-maintenance-fallback, không cần wrangler/Cloudflare.
 *
 *   node tests/worker-fallback.test.js
 *
 * Mô phỏng `fetch` (global) trả các mã khác nhau rồi kiểm tra hành vi Worker:
 *  - origin sống (200/301/404) → trả NGUYÊN VĂN, không can thiệp
 *  - origin 502/521/522/530 hoặc throw → trang bảo trì 200, giữ URL cũ
 *  - /api/* lỗi → JSON 503 (không HTML)
 *  - /assets/* lỗi → 503 text ngắn
 *  - POST khi origin lỗi → 503 JSON (không 200 giả)
 *  - 503 JSON/HTML từ chính app → trả nguyên văn (bảo trì chủ động)
 */
'use strict';

const assert = require('assert');
const path = require('path');

const workerPath = path.join(__dirname, '..', 'phone-site', 'cloudflare', 'worker.js');

/* ---------------- Nạp worker (ESM) bằng cách chuyển sang CJS ---------------- */

const fs = require('fs');
const src = fs.readFileSync(workerPath, 'utf8');

// Đổi ESM → CJS để require được (export default + named exports).
let cjs = src.replace(/export\s+default\s*\{/, 'module.exports = {');
const named = [];
cjs = cjs.replace(/export\s*\{([^}]+)\}\s*;/g, (_, names) => {
  names.split(',').map((n) => n.trim()).filter(Boolean).forEach((n) => named.push(n));
  return '';
});
if (named.length) {
  cjs += '\n' + named.map((n) => `module.exports.${n} = ${n};`).join('\n') + '\n';
}
const tmp = path.join(__dirname, '.worker.cjs');
fs.writeFileSync(tmp, cjs);
delete require.cache[tmp];
const worker = require(tmp);
fs.unlinkSync(tmp);

const handler = worker.default || worker;
const resetCache = worker.__resetBaotriCache || (() => {});

/* ---------------- Tiện ích ---------------- */

function req(url, method = 'GET') {
  return { url, method, headers: new Headers() };
}

/** Gán global.fetch giả rồi chạy Worker. */
async function withOrigin(originBehavior, fn, env) {
  const realFetch = globalThis.fetch;
  globalThis.fetch = async (input) => {
    // Gọi kiểm tra baotri → trả theo `baotriBehavior` nếu có.
    const url = typeof input === 'string' ? input : (input && input.url) || '';
    // Health check: worker gọi fetch(MAINT_URL) với URL đúng gốc, KHÔNG có path.
    // Mọi origin request đều có path (fetch(request) → request.url đầy đủ).
    const bare = url.split('?')[0].replace(/\/$/, '');
    const isHealthCheck = bare === 'https://baotri.maihuyhoat.io.vn';
    if (isHealthCheck) {
      if (globalThis.__baotriBehavior) {
        return typeof globalThis.__baotriBehavior === 'function'
          ? globalThis.__baotriBehavior()
          : resp(200, 'ok', 'text/html');
      }
      return resp(200, 'ok', 'text/html');
    }
    if (typeof originBehavior === 'function') { return originBehavior(); }
    throw originBehavior; // ném lỗi = không kết nối được
  };
  resetCache();
  try {
    return await fn(env || {});
  } finally {
    globalThis.fetch = realFetch;
    globalThis.__baotriBehavior = undefined;
  }
}

function resp(status, body, contentType) {
  const headers = new Headers();
  if (contentType) { headers.set('Content-Type', contentType); }
  return new Response(body === undefined ? null : body, { status, headers });
}

const tests = [];
function test(name, fn) { tests.push({ name, fn }); }

/* ---------------- Origin SỐNG: không can thiệp ---------------- */

test('origin 200 → trả nguyên văn, không thêm nhãn bảo trì', async () => {
  const out = await withOrigin(
    () => resp(200, '<h1>Bài viết</h1>', 'text/html; charset=utf-8'),
    () => handler.fetch(req('https://maihuyhoat.io.vn/blog/bai-viet'))
  );
  assert.strictEqual(out.status, 200);
  assert.strictEqual(out.headers.get('X-Maintenance'), null, 'không được đánh dấu bảo trì');
  assert.match(await out.text(), /Bài viết/);
});

test('origin 404 → giữ 404 (KHÔNG đổi thành trang bảo trì)', async () => {
  const out = await withOrigin(
    () => resp(404, 'not found', 'text/html'),
    () => handler.fetch(req('https://maihuyhoat.io.vn/blog/khong-ton-tai'))
  );
  assert.strictEqual(out.status, 404, '404 phải giữ nguyên để SEO + học sinh hiểu đúng');
});

test('origin 301 → giữ 301 + Location', async () => {
  const r = resp(301, null);
  r.headers.set('Location', '/new-path');
  const out = await withOrigin(() => r,
    () => handler.fetch(req('https://maihuyhoat.io.vn/old')));
  assert.strictEqual(out.status, 301);
  assert.strictEqual(out.headers.get('Location'), '/new-path');
});

test('origin 302 /admin → giữ 302 (admin vẫn hoạt động)', async () => {
  const r = resp(302, null);
  r.headers.set('Location', '/login');
  const out = await withOrigin(() => r,
    () => handler.fetch(req('https://maihuyhoat.io.vn/admin/tasks')));
  assert.strictEqual(out.status, 302);
  assert.strictEqual(out.headers.get('Location'), '/login');
});

test('app trả 503 JSON → trả nguyên văn (bảo trì chủ động qua API)', async () => {
  const json = JSON.stringify({ ok: false, error: 'Hệ thống đang bảo trì.' });
  const out = await withOrigin(
    () => resp(503, json, 'application/json; charset=utf-8'),
    () => handler.fetch(req('https://maihuyhoat.io.vn/api/ai/widget/config'))
  );
  assert.strictEqual(out.status, 503);
  assert.strictEqual(out.headers.get('X-Maintenance'), null, 'app đã xử lý, Worker không chèn');
  assert.match(await out.text(), /đang bảo trì/);
});

test('app trả 503 HTML → trả nguyên văn (trang bảo trì của app)', async () => {
  const out = await withOrigin(
    () => resp(503, '<html>bảo trì</html>', 'text/html; charset=utf-8'),
    () => handler.fetch(req('https://maihuyhoat.io.vn/blog'))
  );
  assert.strictEqual(out.status, 503);
  assert.match(await out.text(), /bảo trì/);
});

/* ---------------- Origin CHẾT: can thiệp ---------------- */

for (const code of [502, 521, 522, 523, 524, 530]) {
  test(`origin ${code} → 302 sang baotri (mặc định)`, async () => {
    const out = await withOrigin(
      () => resp(code, 'cloudflare error'),
      (env) => handler.fetch(req('https://maihuyhoat.io.vn/ky-thi/5'), env)
    );
    assert.strictEqual(out.status, 302, `${code}: mặc định phải REDIRECT 302`);
    assert.strictEqual(out.headers.get('Location'), 'https://baotri.maihuyhoat.io.vn');
    assert.strictEqual(out.headers.get('X-Maintenance'), 'origin-down');
    assert.strictEqual(out.headers.get('Retry-After'), '300');
  });
}

test('origin không kết nối được (throw) → 302 sang baotri', async () => {
  const out = await withOrigin(
    new Error('connect ECONNREFUSED'),
    (env) => handler.fetch(req('https://maihuyhoat.io.vn/'), env)
  );
  assert.strictEqual(out.status, 302);
  assert.strictEqual(out.headers.get('Location'), 'https://baotri.maihuyhoat.io.vn');
});

/* ---------------- Nhánh đặc biệt khi origin chết ---------------- */

test('/api/* lỗi → JSON 503, KHÔNG redirect (fetch().json() không vỡ)', async () => {
  const out = await withOrigin(
    () => resp(522, 'timeout'),
    (env) => handler.fetch(req('https://maihuyhoat.io.vn/api/ai/chat'), env)
  );
  assert.strictEqual(out.headers.get('Location'), null, 'API KHÔNG được redirect');
  assert.strictEqual(out.status, 503);
  assert.match(out.headers.get('Content-Type'), /application\/json/);
  const body = await out.json();       // phải parse được
  assert.strictEqual(body.ok, false);
  assert.match(body.error, /bảo trì/);
});

test('/assets/* lỗi → 503 text ngắn, Content-Type thật là text/plain', async () => {
  const out = await withOrigin(
    () => resp(521, 'down'),
    (env) => handler.fetch(req('https://maihuyhoat.io.vn/assets/css/hub.css'), env)
  );
  assert.strictEqual(out.status, 503, 'asset phải 503, không redirect');
  // Bắt bug: Object.assign() không set được header trên Headers → null.
  const ct = out.headers.get('Content-Type');
  assert.ok(ct !== null, 'Content-Type phải được SET (Object.assign trên Headers không có tác dụng)');
  assert.match(ct, /text\/plain/);
  assert.strictEqual(await out.text(), 'maintenance');
});

test('mặc định redirect: không trả body HTML (nhẹ, 0 byte)', async () => {
  const out = await withOrigin(() => resp(522, ''),
    (env) => handler.fetch(req('https://maihuyhoat.io.vn/blog'), env));
  assert.strictEqual(out.status, 302);
  assert.strictEqual((await out.text()).length, 0);
});

test('không dùng Object.assign trên Headers (luôn dùng headers.set)', () => {
  assert.ok(!/Object\.assign\(\s*headers/.test(src),
    'Object.assign(headers, …) không set được header — phải dùng headers.set()');
});

test('POST khi origin chết → 503 JSON (không 200 giả)', async () => {
  const out = await withOrigin(
    () => resp(521, 'down'),
    (env) => handler.fetch(req('https://maihuyhoat.io.vn/ky-thi/5/nop-bai', 'POST'), env)
  );
  assert.strictEqual(out.status, 503, 'POST không được trả 200 — người dùng phải biết chưa nộp được');
  const body = await out.json();
  assert.strictEqual(body.ok, false);
  assert.match(body.error, /chưa được thực hiện/);
});

/* ---------------- An toàn nội dung ---------------- */

test('không có secret/token trong mã Worker', () => {
  const lower = src.toLowerCase();
  for (const bad of ['bearer ', 'api_key', 'apikey', 'token=', 'secret=']) {
    assert.ok(!lower.includes(bad), `không được chứa ${bad}`);
  }
});

/* ---------------- Endpoint chẩn đoán ---------------- */

test('/__maint-info → JSON có version + mode, không gọi origin', async () => {
  // Nếu gọi origin thì test này sẽ ném (fetch bị thay bằng hàm ném lỗi).
  const out = await withOrigin(new Error('KHÔNG được gọi origin'),
    (env) => handler.fetch(req('https://maihuyhoat.io.vn/__maint-info'), env));
  assert.strictEqual(out.status, 200);
  const body = await out.json();
  assert.match(body.version, /^2026-/);
  assert.match(body.behavior, /redirect 302/);
});

/* ---------------- Mọi host có route đều redirect ---------------- */

test('mọi hostname (trừ chính baotri) → 302', async () => {
  const hosts = ['maihuyhoat.io.vn', 'www.maihuyhoat.io.vn',
    'code.maihuyhoat.io.vn', 'admin.maihuyhoat.io.vn'];
  for (const h of hosts) {
    const out = await withOrigin(() => resp(522, ''),
      (env) => handler.fetch(req('https://' + h + '/some-page'), env));
    assert.strictEqual(out.status, 302, h + ' phải 302');
    assert.strictEqual(out.headers.get('Location'), 'https://baotri.maihuyhoat.io.vn');
  }
});

test('route nhầm cho baotri. KHÔNG gây vòng lặp (trả 503)', async () => {
  // Origin CHẾT (đúng kịch bản baotri cũng sập cùng)
  const out = await withOrigin(new Error('origin unreachable'),
    (env) => handler.fetch(req('https://baotri.maihuyhoat.io.vn/x'), env));
  assert.strictEqual(out.status, 503, 'không được redirect vào chính mình');
  assert.strictEqual(out.headers.get('Location'), null);
});

test('/__maint-info có version, không có host-allowlist', async () => {
  const out = await withOrigin(new Error('không gọi origin'),
    (env) => handler.fetch(req('https://bat-ky-host-nao.test/__maint-info'), env));
  const body = await out.json();
  assert.match(body.version, /^2026-/);
  assert.strictEqual(body.applies_here, undefined, 'không còn khái niệm host allowlist');
  assert.strictEqual(body.mode, undefined, 'không còn mode inline/redirect');
  assert.match(body.scope, /mọi hostname/i);
});

/* ---------------- Baotri sống/chết ---------------- */

test('baotri SỐNG → 302 (không trả HTML)', async () => {
  globalThis.__baotriBehavior = () => resp(200, '<html>baotri</html>', 'text/html');
  const out = await withOrigin(() => resp(522, ''),
    (env) => handler.fetch(req('https://maihuyhoat.io.vn/blog'), env));
  assert.strictEqual(out.status, 302);
  assert.strictEqual((await out.text()).length, 0, 'không được trả HTML');
  delete globalThis.__baotriBehavior;
});

test('baotri CHẾT → trang dự phòng 503 (không redirect vòng)', async () => {
  globalThis.__baotriBehavior = () => new Response('down', { status: 522 });
  const out = await withOrigin(() => resp(522, ''),
    (env) => handler.fetch(req('https://maihuyhoat.io.vn/blog'), env),
    {});
  assert.strictEqual(out.status, 503);
  assert.strictEqual(out.headers.get('Location'), null, 'không được redirect sang trang cũng chết');
  const body = await out.text();
  assert.match(body, /Đang bảo trì/);
  delete globalThis.__baotriBehavior;
});

test('trang dự phòng KHÔNG có nút/HTML cũ và không CDN', async () => {
  globalThis.__baotriBehavior = () => new Response('', { status: 522 });
  const out = await withOrigin(() => resp(522, ''),
    (env) => handler.fetch(req('https://maihuyhoat.io.vn/'), env), {});
  const body = await out.text();
  assert.ok(!/<link[^>]+href="https?:/.test(body), 'không CDN ngoài');
  assert.ok(!/<script/.test(body), 'không JS');
  delete globalThis.__baotriBehavior;
});

test('API khi baotri chết vẫn 503 JSON (không HTML)', async () => {
  globalThis.__baotriBehavior = () => new Response('', { status: 522 });
  const out = await withOrigin(() => resp(522, ''),
    (env) => handler.fetch(req('https://maihuyhoat.io.vn/api/x'), env), {});
  assert.strictEqual(out.status, 503);
  assert.match(out.headers.get('Content-Type'), /application\/json/);
  delete globalThis.__baotriBehavior;
});

/* ---------------- Chạy ---------------- */

(async () => {
  let failed = 0;
  for (const t of tests) {
    try {
      await t.fn();
      console.log(`  ok   ${t.name}`);
    } catch (err) {
      failed++;
      console.error(`  FAIL ${t.name}\n       ${err.message}`);
    }
  }
  console.log(`\n${tests.length - failed}/${tests.length} test pass`);
  process.exit(failed === 0 ? 0 : 1);
})();
