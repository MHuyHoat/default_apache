#!/usr/bin/env node
/**
 * Kiểm thử logic nhập giọng nói dùng chung (assets/js/voice-input.js).
 *
 * Chạy:  node tests/voice-input.test.js
 *
 * Các case dưới đây mã hoá lỗi thật đã gặp trên Chrome Android:
 *   - results TÍCH LUỸ + resultIndex nhảy → code cũ gán đè, mất nửa câu
 *   - results rỗng không được xoá văn bản đang có
 *   - nói lại cả câu không được lặp từ
 *   - không hỗ trợ Web Speech phải báo hướng dẫn, không im lặng
 *   - lỗi quyền/mạng phải ra tiếng Việt, không lộ mã thô
 *   - HTTP (không secure context) phải báo cần HTTPS, không gọi SR
 */
'use strict';

const vm = require('vm');
const fs = require('fs');
const path = require('path');
const assert = require('assert');

const SRC = path.join(__dirname, '..', 'assets', 'js', 'voice-input.js');
const CODE = fs.readFileSync(SRC, 'utf8');

function load(win) {
  const sandbox = { window: win, console };
  sandbox.globalThis = sandbox;
  vm.createContext(sandbox);
  vm.runInContext(CODE, sandbox);
  return sandbox.window.HubVoice;
}

/** Tạo SpeechRecognitionResult giống trình duyệt: mảng có thuộc tính isFinal. */
function result(text, isFinal) {
  const r = [{ transcript: text, confidence: 1 }];
  r.isFinal = isFinal;
  return r;
}

const tests = [];
function test(name, fn) { tests.push({ name, fn }); }

/* ------------------------------------------------------------------ */

test('giữ đủ câu khi results tích luỹ (lỗi Chrome Android)', () => {
  const HV = load({ navigator: {}, isSecureContext: true });
  const events = [
    { resultIndex: 0, results: [result('nhắc tôi nộp báo cáo', false)] },
    { resultIndex: 1, results: [result('nhắc tôi nộp báo cáo', false), result('tháng 11', false)] },
    { resultIndex: 1, results: [result('nhắc tôi nộp báo cáo', true), result('tháng 11 trước 5h chiều', true)] },
  ];
  let text = '';
  events.forEach((ev) => { text = HV.joinResults(ev.results, '').text; });
  assert.strictEqual(text, 'nhắc tôi nộp báo cáo tháng 11 trước 5h chiều');
});

test('nối tiếp văn bản đã gõ tay', () => {
  const HV = load({ navigator: {}, isSecureContext: true });
  assert.strictEqual(
    HV.joinResults([result('nộp báo cáo', true)], 'nhắc tôi').text,
    'nhắc tôi nộp báo cáo'
  );
});

test('nói lại cả câu thì thay thế, không lặp từ', () => {
  const HV = load({ navigator: {}, isSecureContext: true });
  assert.strictEqual(
    HV.joinResults([result('nhắc tôi nộp báo cáo', true)], 'nhắc tôi').text,
    'nhắc tôi nộp báo cáo'
  );
  assert.strictEqual(
    HV.joinResults([result('trước 5h chiều', true)], 'nhắc tôi nộp báo cáo').text,
    'nhắc tôi nộp báo cáo trước 5h chiều'
  );
});

test('nhiều cụm final ghép đúng, không dư dấu cách', () => {
  const HV = load({ navigator: {}, isSecureContext: true });
  const j = HV.joinResults([result('một', true), result('hai', true)], '');
  assert.strictEqual(j.text, 'một hai');
  assert.strictEqual(j.text, j.text.trim());
  assert.strictEqual(j.hasSpeech, true);
});

test('results rỗng không xoá văn bản đang có', () => {
  const HV = load({ navigator: {}, isSecureContext: true });
  const j = HV.joinResults([], 'đang gõ dở');
  assert.strictEqual(j.text, 'đang gõ dở');
  assert.strictEqual(j.hasSpeech, false);
});

test('thông báo lỗi bằng tiếng Việt, không lộ mã thô', () => {
  const HV = load({ navigator: {}, isSecureContext: true });
  assert.match(HV.errorMessage('not-allowed'), /quyền micro/i);
  assert.match(HV.errorMessage('network'), /mạng|VPN/i);
  assert.match(HV.errorMessage('service-not-allowed'), /Chrome/i);
  assert.match(HV.errorMessage('audio-capture'), /micro/i);
  assert.strictEqual(HV.errorMessage('aborted'), '', 'huỷ im lặng');
  assert.match(HV.errorMessage('ma-la'), /không nghe được/i);
});

test('trình duyệt không hỗ trợ: start() báo hướng dẫn, không im lặng', () => {
  const HV = load({ navigator: {}, isSecureContext: true });
  const hints = [];
  const v = HV.create({ onHint: (m, l) => hints.push(`${l}|${m}`) });
  assert.strictEqual(v.supported, false);
  v.start();
  assert.strictEqual(hints.length, 1);
  assert.match(hints[0], /^warn\|/);
  assert.match(hints[0], /Chrome/);
});

test('HTTP (không secure context) báo cần HTTPS và không gọi SR', async () => {
  let started = false;
  function FakeSR() {
    this.start = () => { started = true; };
    this.stop = () => {};
  }
  const HV = load({ SpeechRecognition: FakeSR, navigator: {}, isSecureContext: false });
  const hints = [];
  const v = HV.create({ onHint: (m, l) => hints.push(`${l}|${m}`) });
  const ok = await v.start();
  assert.strictEqual(ok, false);
  assert.strictEqual(started, false);
  assert.match(hints[0], /^error\|/);
  assert.match(hints[0], /HTTPS/);
});

test('onerror → onHint level error; aborted thì không báo', async () => {
  let inst = null;
  function FakeSR() {
    inst = this;
    this.start = () => { setTimeout(() => this.onerror && this.onerror({ error: 'network' }), 5); };
    this.stop = () => {};
  }
  const HV = load({ SpeechRecognition: FakeSR, navigator: {}, isSecureContext: true });
  const hints = [];
  const v = HV.create({ onHint: (m, l) => hints.push(`${l}|${m}`) });
  await v.start();
  await new Promise((r) => setTimeout(r, 40));

  // hints[0] là "Đang nghe…" (info); lỗi là hint mức error cuối cùng.
  const errors = hints.filter((h) => h.indexOf('error|') === 0);
  assert.strictEqual(errors.length, 1, 'phải báo đúng 1 lỗi, nhận: ' + JSON.stringify(hints));
  assert.match(errors[0], /mạng/);

  hints.length = 0;
  inst.onerror({ error: 'aborted' });
  assert.strictEqual(hints.length, 0, 'huỷ không báo lỗi');
});

test('onText nhận transcript đầy đủ và chuyển state đúng', async () => {
  function FakeSR() {
    this.start = () => {
      this.onstart && this.onstart();
      setTimeout(() => {
        this.onresult && this.onresult({
          resultIndex: 1,
          results: [result('soạn giáo án', true), result('tin học 8', false)],
        });
      }, 5);
    };
    this.stop = () => { this.onend && this.onend(); };
  }
  const HV = load({ SpeechRecognition: FakeSR, navigator: {}, isSecureContext: true });
  const texts = [];
  const states = [];
  const v = HV.create({
    getBase: () => '',
    onText: (t) => texts.push(t),
    onState: (s) => states.push(s),
  });
  await v.start();
  await new Promise((r) => setTimeout(r, 40));
  assert.strictEqual(texts[texts.length - 1], 'soạn giáo án tin học 8');
  assert.ok(states.indexOf('listening') !== -1, 'phải có state listening');
});

test('start() gọi SR ĐỒNG BỘ (không qua getUserMedia) — giữ user activation', async () => {
  // Chrome chặn SpeechRecognition nếu start() chạy sau một Promise
  // (user activation đã mất). Đây là nguyên nhân "bấm nút không nghe được"
  // dù đã cấp quyền micro.
  let startCalledSynchronously = false;
  let getUserMediaCalled = false;

  function FakeSR() {
    this.start = () => { startCalledSynchronously = true; };
    this.stop = () => {};
  }

  const win = {
    SpeechRecognition: FakeSR,
    isSecureContext: true,
    navigator: {
      mediaDevices: {
        getUserMedia: () => { getUserMediaCalled = true; return Promise.resolve({ getTracks: () => [] }); },
      },
    },
  };
  const HV = load(win);
  const v = HV.create({});
  const p = v.start();

  // Ngay sau lời gọi (chưa await), SR.start() phải đã chạy.
  assert.strictEqual(startCalledSynchronously, true, 'SR.start() phải chạy đồng bộ');
  assert.strictEqual(getUserMediaCalled, false, 'không được xin quyền trước khi start()');
  assert.strictEqual(await p, true);
});

test('start() không phụ thuộc Promise: activation giữ nguyên', async () => {
  // Biến thể: getUserMedia luôn treo (không resolve). Nếu code chờ nó thì
  // SR.start() sẽ không bao giờ chạy → nút "chết".
  let started = false;
  function FakeSR() {
    this.start = () => { started = true; };
    this.stop = () => {};
  }
  const win = {
    SpeechRecognition: FakeSR,
    isSecureContext: true,
    navigator: { mediaDevices: { getUserMedia: () => new Promise(() => {}) } },
  };
  const HV = load(win);
  HV.create({}).start();
  await new Promise((r) => setTimeout(r, 30));
  assert.strictEqual(started, true, 'SR phải start dù getUserMedia treo');
});

test('phát hiện WebView trong app (Zalo/Facebook/Messenger)', () => {
  const uas = {
    'Zalo': 'Mozilla/5.0 (Linux; Android 10) AppleWebKit/537.36 Zalo/23.01.01',
    'Facebook': 'Mozilla/5.0 (Linux; Android 10) [FBAN/FB4A;FBAV/400.0]',
    'Messenger': 'Mozilla/5.0 (Linux; Android 10) Messenger/400.0',
    'Android WebView': 'Mozilla/5.0 (Linux; Android 10; SM-G955F Build/QP1A; wv) AppleWebKit/537.36',
    'Chrome thật': 'Mozilla/5.0 (Linux; Android 10) AppleWebKit/537.36 Chrome/120.0 Mobile Safari/537.36',
  };
  Object.keys(uas).forEach((name) => {
    const HV = load({ navigator: { userAgent: uas[name] }, isSecureContext: true });
    const detected = HV.detectInApp();
    if (name === 'Chrome thật') {
      assert.strictEqual(detected, false, 'Chrome thật không được coi là WebView');
    } else {
      assert.strictEqual(detected, true, `${name} phải bị phát hiện là WebView`);
    }
  });
});

test('not-allowed trong WebView → gợi ý mở bằng Chrome', () => {
  const HV = load({
    navigator: { userAgent: 'Mozilla/5.0 (Linux; Android 10) Zalo/23.01.01' },
    isSecureContext: true,
  });
  const d = HV.describeError('not-allowed');
  assert.strictEqual(d.action, 'chrome');
  assert.match(d.text, /Zalo|trình duyệt/i);
});

test('start() trong WebView báo ngay, không gọi SR', async () => {
  let started = false;
  function FakeSR() { this.start = () => { started = true; }; this.stop = () => {}; }
  const HV = load({
    SpeechRecognition: FakeSR,
    navigator: { userAgent: 'Mozilla/5.0 (Linux; Android 10) [FBAN/FB4A]' },
    isSecureContext: true,
  });
  const errs = [];
  const v = HV.create({ onError: (e) => errs.push(e) });
  await v.start();
  assert.strictEqual(started, false, 'không nên bật SR trong WebView');
  assert.strictEqual(errs.length, 1);
  assert.strictEqual(errs[0].action, 'chrome');
});

test('hết phiên không có chữ → báo "không nghe được" (không im lặng)', async () => {
  function FakeSR() {
    this.start = () => { setTimeout(() => this.onend && this.onend(), 5); };
    this.stop = () => {};
  }
  const HV = load({
    SpeechRecognition: FakeSR,
    navigator: { userAgent: 'Mozilla/5.0 (Linux; Android 10) Chrome/120' },
    isSecureContext: true,
  });
  const errs = [];
  const hints = [];
  const v = HV.create({ onError: (e) => errs.push(e), onHint: (m, l) => hints.push(l) });
  await v.start();
  await new Promise((r) => setTimeout(r, 40));
  assert.strictEqual(errs.length, 1);
  assert.strictEqual(errs[0].code, 'no-result');
  assert.ok(hints.indexOf('error') !== -1, 'phải hiện thông báo lỗi');
});

test('chromeIntentUrl tạo intent đúng', () => {
  const HV = load({ navigator: {}, isSecureContext: true });
  const u = HV.chromeIntentUrl('https://maihuyhoat.io.vn/admin/tasks');
  assert.match(u, /^intent:\/\//);
  assert.match(u, /package=com\.android\.chrome/);
  assert.match(u, /scheme=https/);
});

/* ------------------------------------------------------------------ */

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
  if (failed) { process.exit(1); }
})();
