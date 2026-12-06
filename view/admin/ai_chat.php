<?php
/** @var array $providers @var array $scope @var array $themes
 *  @var bool $ragEnabled @var bool $graphEnabled
 *  @var array $conversations @var array $generated */
?>
<link rel="stylesheet" href="<?= asset('/assets/css/ai-chat.css') ?>">

<div class="flex spread items-center mb-16 wrap gap-12">
    <div>
        <h1 style="font-size:20px;margin:0 0 3px">Trợ lý AI</h1>
        <p class="muted small mb-0">Chat, đọc tệp, tạo Word &amp; PowerPoint — dùng model trong Cài đặt.</p>
    </div>
    <div class="flex gap-8">
        <button class="btn btn-ghost btn-sm" type="button" id="btn-gen-doc">
            <i class="fa-regular fa-file-word"></i> Tạo Word
        </button>
        <button class="btn btn-primary btn-sm" type="button" id="btn-gen-slide">
            <i class="fa-regular fa-file-powerpoint"></i> Tạo slide
        </button>
    </div>
</div>

<div class="aic" id="aic"
     data-csrf="<?= e(Security::csrfToken()) ?>"
     data-provider="<?= e($scope['provider_id']) ?>"
     data-model="<?= e($scope['model']) ?>"
     data-rag="<?= $ragEnabled ? '1' : '0' ?>"
     data-graph="<?= $graphEnabled ? '1' : '0' ?>">

    <!-- ============ Danh sách hội thoại ============ -->
    <aside class="aic-side">
        <div class="aic-side-head">
            <button class="aic-new" type="button" id="aic-new">
                <i class="fa-solid fa-plus"></i> Cuộc trò chuyện mới
            </button>
        </div>
        <div class="aic-list" id="aic-list">
            <?php foreach ($conversations as $c): ?>
                <div class="aic-item" data-id="<?= (int) $c['id'] ?>">
                    <i class="fa-regular fa-message"></i>
                    <span class="aic-item-title"><?= e($c['title']) ?></span>
                    <button class="aic-item-del" type="button" title="Xoá" data-id="<?= (int) $c['id'] ?>">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>
            <?php endforeach; ?>
        </div>
    </aside>

    <!-- ============ Khung chat ============ -->
    <div class="aic-main">
        <div class="aic-top">
            <i class="fa-solid fa-server" style="color:#64748b;font-size:13px"></i>
            <select id="aic-provider" title="Nhà cung cấp">
                <?php foreach ($providers as $id => $p): ?>
                    <option value="<?= e($id) ?>" <?= $id === $scope['provider_id'] ? 'selected' : '' ?>
                        <?= $p['available'] ? '' : 'disabled' ?>>
                        <?= e($p['label']) ?><?= $p['available'] ? '' : ' — chưa sẵn sàng' ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <i class="fa-solid fa-microchip" style="color:#64748b;font-size:13px"></i>
            <select id="aic-model" title="Model"></select>

            <label class="aic-chip <?= $ragEnabled ? 'is-on' : '' ?>" id="chip-rag"
                   title="Trả lời dựa trên tài liệu đã nạp">
                <input type="checkbox" id="aic-rag" <?= $ragEnabled ? 'checked' : '' ?>>
                <i class="fa-solid fa-book-open"></i> RAG
            </label>

            <label class="aic-chip <?= $graphEnabled ? 'is-on' : '' ?>" id="chip-graph"
                   title="Mở rộng ngữ cảnh theo đồ thị tri thức">
                <input type="checkbox" id="aic-graph" <?= $graphEnabled ? 'checked' : '' ?>>
                <i class="fa-solid fa-diagram-project"></i> Graph
            </label>

            <span style="margin-left:auto"></span>
            <a class="aic-chip" href="/admin/settings#ai" title="Cấu hình model &amp; API key">
                <i class="fa-solid fa-gear"></i>
            </a>
        </div>

        <div class="aic-scroll" id="aic-scroll">
            <div class="aic-inner">
                <div class="aic-hero" id="aic-hero">
                    <h2>Hôm nay thầy cần gì?</h2>
                    <p>Soạn giáo án, tạo slide, tóm tắt tài liệu, viết đề kiểm tra…</p>
                    <div class="aic-suggests">
                        <button class="aic-suggest" data-prompt="Soạn giáo án Tin học lớp 8 bài Thuật toán, gồm mục tiêu, tiến trình, củng cố.">
                            <b>Soạn giáo án</b><span>Tin học 8 — Bài Thuật toán</span>
                        </button>
                        <button class="aic-suggest" data-prompt="Tạo bộ slide 10 trang về Cấu trúc dữ liệu và giải thuật cho học sinh lớp 10.">
                            <b>Tạo slide bài giảng</b><span>Cấu trúc dữ liệu lớp 10</span>
                        </button>
                        <button class="aic-suggest" data-prompt="Viết 5 câu hỏi trắc nghiệm về vòng lặp trong Python, có đáp án và giải thích.">
                            <b>Ra đề trắc nghiệm</b><span>Vòng lặp Python</span>
                        </button>
                        <button class="aic-suggest" data-prompt="Tóm tắt tài liệu tôi vừa gửi kèm thành 10 ý chính cho học sinh.">
                            <b>Tóm tắt tài liệu</b><span>Gửi kèm tệp PDF/Word</span>
                        </button>
                    </div>
                </div>
                <div id="aic-thread"></div>
            </div>
        </div>

        <div class="aic-composer">
            <div class="aic-composer-inner">
                <div class="aic-files" id="aic-files"></div>
                <div class="aic-box">
                    <button class="aic-icon-btn" type="button" id="aic-attach" title="Gửi tệp (PDF, Word, Excel, ảnh…)">
                        <i class="fa-solid fa-paperclip"></i>
                    </button>
                    <textarea class="aic-input" id="aic-input" rows="1"
                              placeholder="Nhập câu hỏi, hoặc gửi kèm tệp để phân tích…"></textarea>
                    <button class="aic-icon-btn" type="button" id="aic-mic" title="Nhập bằng giọng nói">
                        <i class="fa-solid fa-microphone"></i>
                    </button>
                    <button class="aic-icon-btn" type="button" id="aic-speak" title="Đọc câu trả lời">
                        <i class="fa-solid fa-volume-high"></i>
                    </button>
                    <button class="aic-send" type="button" id="aic-send" title="Gửi (Enter)">
                        <i class="fa-solid fa-arrow-up"></i>
                    </button>
                </div>
                <div class="aic-tools">
                    <button class="aic-chip" type="button" id="tool-slide">
                        <i class="fa-regular fa-file-powerpoint"></i> Tạo slide
                    </button>
                    <button class="aic-chip" type="button" id="tool-word">
                        <i class="fa-regular fa-file-word"></i> Tạo Word
                    </button>
                    <button class="aic-chip" type="button" id="tool-summary">
                        <i class="fa-solid fa-list-ul"></i> Tóm tắt tệp
                    </button>
                    <button class="aic-chip" type="button" id="tool-quiz">
                        <i class="fa-regular fa-circle-question"></i> Ra đề trắc nghiệm
                    </button>
                </div>
                <div class="aic-hint" id="aic-hint">
                    Enter để gửi · Shift+Enter xuống dòng · nội dung do AI tạo, hãy kiểm chứng
                </div>
            </div>
        </div>
    </div>
</div>

<input type="file" id="aic-file-input" multiple hidden
       accept=".pdf,.doc,.docx,.ppt,.pptx,.xls,.xlsx,.odt,.odp,.ods,.txt,.md,.csv,.json,.xml,.yml,.yaml,.html,.py,.js,.php,.java,.cpp,.c,.sql,.png,.jpg,.jpeg,.gif,.webp">

<!-- ============ Modal tạo tài liệu ============ -->
<div class="aic-modal" id="aic-modal">
    <div class="aic-modal-box">
        <h3 id="aic-modal-title">Tạo tài liệu</h3>
        <p>AI soạn kịch bản trước để thầy duyệt và chỉnh sửa. Khi đã hài lòng, bấm
            <b>Tạo slide</b> để AI tìm ảnh cho từng slide rồi dựng tệp thật.</p>

        <div class="aic-field">
            <label>Yêu cầu / chủ đề</label>
            <textarea id="aic-gen-prompt" placeholder="VD: Bộ slide giới thiệu hệ thống quản lý kho thông minh cho buổi họp phụ huynh: vấn đề, giải pháp AI, quy trình nhập kho, kết quả thử nghiệm, lộ trình triển khai."></textarea>
        </div>

        <div class="aic-field">
            <label>Loại tài liệu</label>
            <select id="aic-gen-kind">
                <option value="pptx">Bài trình bày (PowerPoint)</option>
                <option value="docx">Văn bản (Word)</option>
            </select>
        </div>

        <div class="aic-field">
            <label>Tệp nguồn (tuỳ chọn)</label>
            <div id="aic-gen-files" style="margin-bottom:8px"></div>
            <button class="btn btn-ghost btn-sm" type="button" id="aic-gen-attach">
                <i class="fa-solid fa-paperclip"></i> Đính kèm tệp để AI đọc
            </button>
            <div class="hint" style="margin-top:6px">
                AI sẽ đọc nội dung tệp (PDF, Word, Excel, PowerPoint) rồi dựng slide/văn bản theo đó.
            </div>
        </div>

        <div class="aic-field">
            <label>Bộ màu</label>
            <div class="aic-themes" id="aic-themes">
                <?php foreach ($themes as $key => $t): ?>
                    <div class="aic-theme <?= $key === ($defaultTheme ?? 'midnight') ? 'is-on' : '' ?>" data-theme="<?= e($key) ?>">
                        <div class="aic-theme-preview" style="background:<?= e($t['css_grad']) ?>">
                            <?= e($t['label']) ?>
                        </div>
                        <b><?= e($t['label']) ?></b>
                        <small><?= e($t['desc']) ?></small>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="flex gap-8" style="margin-top:18px">
            <button class="btn btn-primary" type="button" id="aic-gen-run">
                <i class="fa-solid fa-wand-magic-sparkles"></i> Soạn kịch bản
            </button>
            <button class="btn btn-ghost" type="button" id="aic-gen-cancel">Huỷ</button>
        </div>

        <div id="aic-gen-status" style="margin-top:14px"></div>
    </div>
</div>

<script>
window.AIC_CONFIG = {
    csrf: <?= json_encode(Security::csrfToken()) ?>,
    providers: <?= json_encode($providers, JSON_UNESCAPED_UNICODE) ?>,
    theme: <?= json_encode($defaultTheme ?? 'midnight') ?>,
    brand: <?= json_encode($brand ?? 'Mai Huy Hoạt') ?>,
    imagesEnabled: <?= !empty($imagesEnabled) ? 'true' : 'false' ?>,
    initialModel: <?= json_encode($scope['model']) ?>,
};
</script>
<script src="<?= asset('/assets/js/ai-slides.js') ?>"></script>
<script src="<?= asset('/assets/js/voice-input.js') ?>"></script>
<script src="<?= asset('/assets/js/ai-chat.js') ?>"></script>
