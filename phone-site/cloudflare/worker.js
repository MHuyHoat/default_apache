/**
 * hub-maintenance-fallback — Cloudflare Worker
 *
 * Mục đích: khi PC (origin) TẮT HẲN, Cloudflare trả 502/521/522/530. Worker
 * này chặn các mã lỗi đó và **302 sang https://baotri.maihuyhoat.io.vn**.
 *
 * Nguyên tắc:
 *  - Áp dụng cho MỌI hostname có route tới Worker này (không cần danh sách).
 *  - CHỈ can thiệp khi origin thật sự lỗi (5xx/không tới được/timeout).
 *  - Origin trả 2xx/3xx/4xx → trả NGUYÊN VĂN (không đổi 404, không chặn /admin).
 *  - /api/* lỗi → JSON 503 (redirect sẽ làm fetch().json() vỡ).
 *  - Không có secret, không log dữ liệu người dùng.
 *
 * Deploy: xem docs/CLOUDFLARE-FALLBACK.md
 */

const MAINT_URL = 'https://baotri.maihuyhoat.io.vn';

/**
 * Phiên bản code — DÙNG ĐỂ KIỂM TRA DEPLOY.
 * Mở https://maihuyhoat.io.vn/__maint-info → phải thấy "version": "2026-12-06d".
 * Nếu thấy trang 404 của Hub → code chưa được cập nhật.
 */
const WORKER_VERSION = '2026-12-06e';

// Mã lỗi "origin không phản hồi được" — không có origin response để dùng.
const BROKEN = new Set([502, 503, 504, 520, 521, 522, 523, 524, 525, 526, 527, 530]);

// Mã lỗi từ origin mà ta cũng coi là "hub đang hỏng".
const ORIGIN_BROKEN = new Set([500, 502, 503, 504]);

/* ---------- Trang dự phòng CUỐI CÙNG ----------
 * Chỉ hiển thị khi CẢ origin VÀ baotri.maihuyhoat.io.vn đều chết.
 * Bình thường luôn 302 sang baotri, không bao giờ thấy trang này.
 */

let baotriCache = { ok: true, at: 0 };
const BAOTRI_CHECK_TTL_MS = 60 * 1000; // cache 60s để không spam subrequest

/** baotri còn sống không? Cache 60s. */
async function baotriAlive() {
  const now = Date.now();
  if (now - baotriCache.at < BAOTRI_CHECK_TTL_MS) {
    return baotriCache.ok;
  }
  let ok = false;
  try {
    const r = await fetch(MAINT_URL, {
      method: 'HEAD',
      redirect: 'follow',
      cf: { cacheTtl: 0, cacheEverything: false },
    });
    ok = r.status < 500;
  } catch (err) {
    ok = false;
  }
  baotriCache = { ok, at: now };
  return ok;
}

function escapeHTML(s) {
  return String(s)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');
}

/** Trang dự phòng khi baotri cũng chết (hiếm). */
function lastResortHTML(request) {
  return `<!DOCTYPE html>
<html lang="vi"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex">
<title>Đang bảo trì — Mai Huy Hoạt</title>
<style>
:root{color-scheme:light dark;--bg:#f6f7fb;--fg:#0f172a;--muted:#52607a;--brand:#4f46e5}
@media (prefers-color-scheme:dark){:root{--bg:#0b1220;--fg:#e8eefc;--muted:#9aabc9;--brand:#818cf8}}
*{box-sizing:border-box}
body{margin:0;min-height:100dvh;display:grid;place-items:center;padding:24px;
background:var(--bg);color:var(--fg);text-align:center;
font:16px/1.6 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Arial,sans-serif}
h1{font-size:1.35rem;margin:0 0 10px}p{color:var(--muted);margin:0;max-width:44ch}
.box{display:grid;place-items:center;gap:14px}
.mark{display:grid;place-items:center;width:52px;height:52px;border-radius:16px;
background:var(--brand);color:#fff;font-weight:800;font-size:17px}
</style></head>
<body><div class="box">
<span class="mark" aria-hidden="true">MH</span>
<h1>Đang bảo trì</h1>
<p>Máy chủ tạm thời không phản hồi. Vui lòng quay lại sau ít phút — dữ liệu của bạn vẫn an toàn.</p>
</div></body></html>`;
}

function isAPIPath(pathname) {
  return pathname.startsWith('/api/');
}

function isAssetPath(pathname) {
  return pathname.startsWith('/assets/') ||
    pathname.startsWith('/storage/') ||
    pathname.startsWith('/favicon');
}

/**
 * Phản hồi bảo trì: 302 → MAINT_URL.
 *
 * Chỉ khi baotri cũng chết mới hiển thị trang dự phòng (tránh đưa người dùng
 * sang một trang cũng lỗi). API/asset có nhánh riêng để frontend không vỡ.
 */
async function maintenanceResponse(request) {
  const url = new URL(request.url);
  const headers = new Headers({
    'Cache-Control': 'no-store, must-revalidate',
    'Retry-After': '300',
    'X-Maintenance': 'origin-down',
  });

  // API PHẢI kiểm tra TRƯỚC redirect: 302 sẽ khiến fetch().json() vỡ.
  if (isAPIPath(url.pathname)) {
    headers.set('Content-Type', 'application/json; charset=utf-8');
    return new Response(JSON.stringify({
      ok: false,
      error: 'Hệ thống đang bảo trì. Vui lòng thử lại sau ít phút.',
      maintenance_url: MAINT_URL,
    }), { status: 503, headers });
  }

  // Tài nguyên tĩnh: trả 503 ngắn, KHÔNG redirect (tránh tải cả trang cho 1 CSS).
  if (isAssetPath(url.pathname)) {
    headers.set('Content-Type', 'text/plain; charset=utf-8');
    return new Response('maintenance', { status: 503, headers });
  }

  // Chống vòng lặp: request đang ở chính host baotri thì KHÔNG redirect nữa
  // (xảy ra nếu ai đó lỡ thêm route cho baotri.).
  const baotriHost = new URL(MAINT_URL).hostname;
  if (url.hostname === baotriHost) {
    headers.set('Content-Type', 'text/html; charset=utf-8');
    return new Response(lastResortHTML(request), { status: 503, headers });
  }

  // Trang HTML: 302 sang baotri.
  if (await baotriAlive()) {
    headers.set('Location', MAINT_URL);
    return new Response(null, { status: 302, headers });
  }

  // Baotri cũng chết → trang dự phòng (hiếm, không có nút chuyển hướng).
  headers.set('Content-Type', 'text/html; charset=utf-8');
  return new Response(lastResortHTML(request), { status: 503, headers });
}

/** Chỉ dùng cho test: xoá cache kiểm tra baotri. */
function __resetBaotriCache() {
  baotriCache = { ok: true, at: 0 };
}

export { __resetBaotriCache };

export default {
  async fetch(request, env, ctx) {
    // Không xử lý method thay đổi dữ liệu: POST/PUT/PATCH gửi đến lúc origin
    // chết sẽ thất bại ở tầng kết nối; trả 503 rõ ràng thay vì 200 giả.
    const method = request.method.toUpperCase();
    const mutating = method !== 'GET' && method !== 'HEAD';

    // Endpoint chẩn đoán: cho biết code nào đang chạy, KHÔNG gọi origin.
    // Hoạt động cả trên workers.dev để kiểm tra khi chưa gắn route.
    const reqURL = new URL(request.url);
    if (reqURL.pathname === '/__maint-info') {
      return new Response(JSON.stringify({
        version: WORKER_VERSION,
        behavior: 'redirect 302 khi origin chết; API → 503 JSON',
        maintenance_url: MAINT_URL,
        host: reqURL.hostname,
        scope: 'mọi hostname có route tới Worker này',
      }, null, 2), {
        status: 200,
        headers: {
          'Content-Type': 'application/json; charset=utf-8',
          'Cache-Control': 'no-store',
          'X-Worker-Version': WORKER_VERSION,
        },
      });
    }

    let resp;
    try {
      // Cache API của Cloudflare: giữ nguyên hành vi cache của zone bằng cách
      // chuyển tiếp request "sạch" (không thêm header lạ vào cache key).
      resp = await fetch(request);
    } catch (err) {
      // Cloudflare không kết nối được origin (PC tắt, DNS, timeout).
      return await maintenanceResponse(request);
    }

    if (!resp) {
      return await maintenanceResponse(request);
    }

    // Origin trả lỗi "hub hỏng" → thay bằng trang bảo trì.
    if (ORIGIN_BROKEN.has(resp.status) || BROKEN.has(resp.status)) {
      // 503 do chính app trả (bảo trì chủ động + API) thì trả nguyên văn —
      // app đã có JSON/HTML đúng ý.
      if (resp.status === 503) {
        const ct = resp.headers.get('Content-Type') || '';
        if (ct.includes('application/json')) {
          return resp;
        }
        // 503 HTML đã là trang bảo trì của app → giữ.
        if (ct.includes('text/html')) {
          return resp;
        }
      }
      if (mutating) {
        return new Response(JSON.stringify({
          ok: false,
          error: 'Máy chủ đang bảo trì, thao tác chưa được thực hiện.',
          maintenance_url: MAINT_URL,
        }), {
          status: 503,
          headers: {
            'Content-Type': 'application/json; charset=utf-8',
            'Cache-Control': 'no-store',
            'Retry-After': '300',
          },
        });
      }
      return await maintenanceResponse(request);
    }

    return resp;
  },
};
