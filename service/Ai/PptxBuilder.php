<?php

require_once __DIR__ . '/../../helpers/Security.php';
require_once __DIR__ . '/Theme.php';

/**
 * Sinh tệp .pptx từ outline slide (không cần thư viện ngoài).
 *
 * Thiết kế theo phong cách Gamma/Canva: nền gradient tối, dải nhấn màu, số thứ
 * tự slide, footer thương hiệu. Mỗi slide khai báo layout:
 *   cover   — trang bìa: tiêu đề lớn + phụ đề
 *   section — chuyển mục: số La Mã lớn + tiêu đề
 *   content — nội dung: tiêu đề + bullets (tự co chữ theo số dòng)
 *   quote   — câu trích dẫn lớn giữa slide
 *   stats   — 3 số liệu nổi bật (dùng cho tổng kết)
 *   image   — tiêu đề + khung mô tả hình
 *
 * Toạ độ trong PPTX dùng EMU: 1 inch = 914400. Slide 16:9 = 12192000 x 6858000.
 */
class PptxBuilder
{
    private const W = 12192000;
    private const H = 6858000;
    private const EMU_IN = 914400;

    private array $theme;
    private string $brand;
    private string $author;

    public function __construct(string $themeName = 'aurora', string $brand = 'Mai Huy Hoạt', string $author = '')
    {
        $this->theme  = Theme::get($themeName);
        $this->brand  = $brand;
        $this->author = $author !== '' ? $author : $brand;
    }

    /**
     * @param array $slides [['layout'=>'cover|section|content|quote|stats|image','title'=>string,
     *                        'subtitle'=>string,'bullets'=>string[],'text'=>string,'stats'=>array], ...]
     */
    public function build(array $slides): string
    {
        if (!$slides) {
            $slides = [['layout' => 'cover', 'title' => 'Bài trình bày', 'subtitle' => '']];
        }

        $files  = [];
        $rels   = [];
        $ct     = [];
        $total  = count($slides);

        foreach ($slides as $i => $slide) {
            $n = $i + 1;
            $files["ppt/slides/slide{$n}.xml"] = $this->slideXml($slide, $n);
            $rels["ppt/slides/_rels/slide{$n}.xml.rels"] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/slideLayout" Target="../slideLayouts/slideLayout1.xml"/>'
                . '</Relationships>';
            $ct[] = '<Override PartName="/ppt/slides/slide' . $n . '.xml" '
                . 'ContentType="application/vnd.openxmlformats-officedocument.presentationml.slide+xml"/>';
        }

        // presentation.xml
        $sldIds = '';
        $presRels = '';
        for ($n = 1; $n <= $total; $n++) {
            $sldIds  .= '<p:sldId id="' . (255 + $n) . '" r:id="rId' . ($n + 1) . '"/>';
            $presRels .= '<Relationship Id="rId' . ($n + 1) . '" '
                . 'Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/slide" '
                . 'Target="slides/slide' . $n . '.xml"/>';
        }

        $files['ppt/presentation.xml'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<p:presentation xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main"'
            . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"'
            . ' xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main">'
            . '<p:sldMasterIdLst><p:sldMasterId id="2147483648" r:id="rId1"/></p:sldMasterIdLst>'
            . '<p:sldIdLst>' . $sldIds . '</p:sldIdLst>'
            . '<p:sldSz cx="' . self::W . '" cy="' . self::H . '"/>'
            . '<p:notesSz cx="6858000" cy="9144000"/>'
            . '</p:presentation>';

        $files['ppt/_rels/presentation.xml.rels'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/slideMaster" Target="slideMasters/slideMaster1.xml"/>'
            . $presRels
            . '<Relationship Id="rId' . ($total + 5) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/theme" Target="theme/theme1.xml"/>'
            . '</Relationships>';

        $files['ppt/slideMasters/slideMaster1.xml'] = $this->slideMasterXml();
        $files['ppt/slideMasters/_rels/slideMaster1.xml.rels'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/slideLayout" Target="../slideLayouts/slideLayout1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/theme" Target="../theme/theme1.xml"/>'
            . '</Relationships>';

        $files['ppt/slideLayouts/slideLayout1.xml'] = $this->slideLayoutXml();
        $files['ppt/slideLayouts/_rels/slideLayout1.xml.rels'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/slideMaster" Target="../slideMasters/slideMaster1.xml"/>'
            . '</Relationships>';

        $files['ppt/theme/theme1.xml'] = $this->themeXml();

        $files['[Content_Types].xml'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/ppt/presentation.xml" ContentType="application/vnd.openxmlformats-officedocument.presentationml.presentation.main+xml"/>'
            . '<Override PartName="/ppt/slideMasters/slideMaster1.xml" ContentType="application/vnd.openxmlformats-officedocument.presentationml.slideMaster+xml"/>'
            . '<Override PartName="/ppt/slideLayouts/slideLayout1.xml" ContentType="application/vnd.openxmlformats-officedocument.presentationml.slideLayout+xml"/>'
            . '<Override PartName="/ppt/theme/theme1.xml" ContentType="application/vnd.openxmlformats-officedocument.theme+xml"/>'
            . '<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
            . '<Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/>'
            . implode('', $ct)
            . '</Types>';

        $files['_rels/.rels'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="ppt/presentation.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
            . '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/extended-properties" Target="docProps/app.xml"/>'
            . '</Relationships>';

        $title = (string) ($slides[0]['title'] ?? 'Bài trình bày');
        $files['docProps/core.xml'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties"'
            . ' xmlns:dc="http://purl.org/dc/elements/1.1/">'
            . '<dc:title>' . $this->esc($title) . '</dc:title>'
            . '<dc:creator>' . $this->esc($this->author) . '</dc:creator>'
            . '</cp:coreProperties>';

        $files['docProps/app.xml'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties">'
            . '<Application>Hub AI Slide</Application><Slides>' . $total . '</Slides>'
            . '</Properties>';

        return $this->package($files);
    }

    /* =========================================================
       Slide
       ========================================================= */

    private function slideXml(array $s, int $n): string
    {
        $layout = (string) ($s['layout'] ?? 'content');
        $body = match ($layout) {
            'cover'   => $this->coverSlide($s),
            'section' => $this->sectionSlide($s, $n),
            'quote'   => $this->quoteSlide($s),
            'stats'   => $this->statsSlide($s),
            'image'   => $this->imageSlide($s),
            default   => $this->contentSlide($s, $n),
        };

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<p:sld xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main"'
            . ' xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"'
            . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<p:cSld><p:spTree>'
            . '<p:nvGrpSpPr><p:cNvPr id="1" name=""/><p:cNvGrpSpPr/><p:nvPr/></p:nvGrpSpPr>'
            . '<p:grpSpPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="0" cy="0"/>'
            . '<a:chOff x="0" y="0"/><a:chExt cx="0" cy="0"/></a:xfrm></p:grpSpPr>'
            . $body
            . '</p:spTree></p:cSld>'
            . '<p:clrMapOvr><a:masterClrMapping/></p:clrMapOvr></p:sld>';
    }

    /** Trang bìa: nền gradient + dải nhấn + tiêu đề lớn. */
    private function coverSlide(array $s): string
    {
        $t = $this->theme;
        $xml = $this->bgRect($t['bg']);
        // Hai khối màu mờ tạo chiều sâu
        $xml .= $this->ellipse(8800000, -1400000, 6200000, 6200000, $t['accent'], 22);
        $xml .= $this->ellipse(9600000, 3200000, 4400000, 4400000, $t['accent2'], 16);
        // Chip thương hiệu bo tròn ở góc trên
        $xml .= $this->roundRect(900000, 1380000, 2100000, 460000, $t['surface'], 40000);
        $xml .= $this->textBox(1100000, 1470000, 1800000, 320000, 1400, $this->brand, $t['accent2'], bold: true);
        $xml .= $this->textBox(900000, 2100000, 10200000, 2000000, 4400, (string) ($s['title'] ?? ''), $t['ink'], bold: true);
        $sub = (string) ($s['subtitle'] ?? '');
        if ($sub !== '') {
            $xml .= $this->textBox(900000, 4200000, 9600000, 1100000, 2000, $sub, $t['ink_soft']);
        }
        // Đường kẻ nhấn
        $xml .= $this->rect(900000, 4000000, 1600000, 46000, $t['accent'], 100);
        return $xml;
    }

    /** Chuyển mục: số thứ tự lớn mờ + tiêu đề. */
    private function sectionSlide(array $s, int $n): string
    {
        $t = $this->theme;
        $xml = $this->bgRect($t['bg']);
        $xml .= $this->ellipse(-900000, -900000, 5000000, 5000000, $t['accent'], 14);

        $num = str_pad((string) $n, 2, '0', STR_PAD_LEFT);
        $xml .= $this->textBox(800000, 1300000, 3000000, 2200000, 9600, $num, $t['accent'], bold: true);
        $xml .= $this->rect(820000, 3400000, 1300000, 42000, $t['accent2'], 100);
        $xml .= $this->textBox(820000, 3600000, 9600000, 1500000, 3400, (string) ($s['title'] ?? ''), $t['ink'], bold: true);
        $sub = (string) ($s['subtitle'] ?? '');
        if ($sub !== '') {
            $xml .= $this->textBox(820000, 5000000, 9600000, 900000, 1700, $sub, $t['ink_soft']);
        }
        $xml .= $this->textBox(10800000, 6180000, 700000, 400000, 1100, (string) $n, $t['ink_soft'], align: 'r');
        return $xml;
    }

    /** Nội dung: tiêu đề + bullets, tự co cỡ chữ theo số dòng. */
    private function contentSlide(array $s, int $n): string
    {
        $t = $this->theme;
        $xml = $this->bgRect($t['bg']);
        $xml .= $this->rect(0, 0, self::W, 105000, $t['accent'], 100);

        $xml .= $this->textBox(720000, 480000, 10400000, 1000000, 3000, (string) ($s['title'] ?? ''), $t['ink'], bold: true);
        $xml .= $this->rect(720000, 1520000, 1100000, 40000, $t['accent2'], 100);

        $bullets = array_values(array_filter(
            array_map(static fn($b): string => trim((string) $b), (array) ($s['bullets'] ?? [])),
            static fn(string $b): bool => $b !== ''
        ));

        if ($bullets) {
            // Co chữ: 1 dòng to, nhiều dòng nhỏ dần (giữ trong khung 4.3 inch)
            $count = count($bullets);
            $size  = match (true) {
                $count <= 2 => 2800,
                $count <= 3 => 2500,
                $count <= 5 => 2100,
                $count <= 7 => 1800,
                default     => 1550,
            };
            // Card nền vừa đủ nội dung: mỗi dòng ≈ size × 190 EMU + lề trên/dưới.
            // (size tính bằng 1/100 pt; 1 pt = 12700 EMU, giãn dòng ~1.25)
            $cardH = min(4400000, 520000 + $count * (int) ($size * 195));
            $xml .= $this->roundRect(680000, 1700000, 10832000, $cardH, $t['surface'], 6000);
            $xml .= $this->rect(680000, 1700000, 70000, $cardH, $t['accent'], 100);
            $xml .= $this->bulletList(900000, 1900000, 10200000, $cardH - 200000, $bullets, $size);
        }

        return $xml . $this->footer($n);
    }

    /** Trích dẫn lớn — căn giữa theo trục dọc của slide. */
    private function quoteSlide(array $s): string
    {
        $t = $this->theme;
        $xml = $this->bgRect($t['bg2']);
        // Vệt sáng lớn mờ ở góc tạo chiều sâu
        $xml .= $this->ellipse(-1600000, 3400000, 5200000, 5200000, $t['accent'], 13);
        $xml .= $this->ellipse(9200000, -1200000, 4600000, 4600000, $t['accent2'], 11);

        // Thanh nhấn dọc thay cho dấu ngoặc kép (font an toàn, luôn render đúng)
        $xml .= $this->rect(1000000, 1950000, 90000, 1500000, $t['accent'], 100);
        $xml .= $this->roundRect(1000000, 1950000, 260000, 260000, $t['accent2'], 20000);

        $text = (string) ($s['text'] ?? $s['title'] ?? '');
        $xml .= $this->textBox(1350000, 2000000, 9500000, 2400000, 3000, $text, $t['ink'], italic: true, spacing: 34);

        $who = (string) ($s['subtitle'] ?? '');
        if ($who !== '') {
            $xml .= $this->rect(1380000, 4520000, 880000, 34000, $t['accent2'], 100);
            $xml .= $this->textBox(1380000, 4660000, 8000000, 700000, 1600, $who, $t['ink_soft'], bold: true);
        }
        return $xml;
    }

    /** 3 số liệu nổi bật. */
    private function statsSlide(array $s): string
    {
        $t = $this->theme;
        $xml = $this->bgRect($t['bg']);
        $xml .= $this->textBox(720000, 600000, 10400000, 900000, 2800, (string) ($s['title'] ?? ''), $t['ink'], bold: true);

        $stats = array_slice((array) ($s['stats'] ?? []), 0, 3);
        $count = max(1, count($stats));
        $gap   = 300000;
        $cardW = (int) ((self::W - 1440000 - $gap * ($count - 1)) / $count);
        $x     = 720000;

        foreach ($stats as $st) {
            $xml .= $this->roundRect($x, 2100000, $cardW, 2300000, $t['surface'], 14000);
            $xml .= $this->rect($x, 2100000, $cardW, 60000, $t['accent'], 100);
            $xml .= $this->textBox($x + 200000, 2400000, $cardW - 400000, 1000000, 4000,
                (string) ($st['value'] ?? ''), $t['accent2'], bold: true);
            $xml .= $this->textBox($x + 200000, 3450000, $cardW - 400000, 800000, 1500,
                (string) ($st['label'] ?? ''), $t['ink_soft']);
            $x += $cardW + $gap;
        }

        return $xml;
    }

    /** Tiêu đề + khung mô tả hình minh hoạ. */
    private function imageSlide(array $s): string
    {
        $t = $this->theme;
        $xml = $this->bgRect($t['bg']);
        $xml .= $this->textBox(720000, 480000, 10400000, 900000, 2800, (string) ($s['title'] ?? ''), $t['ink'], bold: true);
        $xml .= $this->roundRect(720000, 1550000, 10752000, 4200000, $t['surface'], 12000);
        $xml .= $this->textBox(1000000, 3200000, 9800000, 900000, 1600,
            (string) ($s['text'] ?? 'Hình minh hoạ'), $t['ink_soft'], align: 'ctr');
        return $xml;
    }

    /** Footer: thương hiệu + số trang. */
    private function footer(int $n): string
    {
        $t = $this->theme;
        return $this->textBox(720000, 6180000, 6000000, 400000, 1100, $this->brand, $t['ink_soft'])
            . $this->textBox(10800000, 6180000, 700000, 400000, 1100, (string) $n, $t['ink_soft'], align: 'r');
    }

    /* =========================================================
       Hình khối & chữ
       ========================================================= */

    private function bgRect(string $color): string
    {
        return $this->rect(0, 0, self::W, self::H, $color, 100);
    }

    private function rect(int $x, int $y, int $w, int $h, string $color, int $alpha = 100): string
    {
        $alphaXml = $alpha < 100 ? '<a:alpha val="' . ($alpha * 1000) . '"/>' : '';
        return '<p:sp><p:nvSpPr><p:cNvPr id="' . $this->id() . '" name="shape"/>'
            . '<p:cNvSpPr/><p:nvPr/></p:nvSpPr><p:spPr>'
            . '<a:xfrm><a:off x="' . $x . '" y="' . $y . '"/><a:ext cx="' . $w . '" cy="' . $h . '"/></a:xfrm>'
            . '<a:prstGeom prst="rect"><a:avLst/></a:prstGeom>'
            . '<a:solidFill><a:srgbClr val="' . $color . '">' . $alphaXml . '</a:srgbClr></a:solidFill>'
            . '<a:ln><a:noFill/></a:ln></p:spPr></p:sp>';
    }

    private function roundRect(int $x, int $y, int $w, int $h, string $color, int $radius = 12000): string
    {
        return '<p:sp><p:nvSpPr><p:cNvPr id="' . $this->id() . '" name="panel"/>'
            . '<p:cNvSpPr/><p:nvPr/></p:nvSpPr><p:spPr>'
            . '<a:xfrm><a:off x="' . $x . '" y="' . $y . '"/><a:ext cx="' . $w . '" cy="' . $h . '"/></a:xfrm>'
            . '<a:prstGeom prst="roundRect"><a:avLst>'
            . '<a:gd name="adj" fmla="val ' . $radius . '"/></a:avLst></a:prstGeom>'
            . '<a:solidFill><a:srgbClr val="' . $color . '"/></a:solidFill>'
            . '<a:ln><a:noFill/></a:ln></p:spPr></p:sp>';
    }

    private function ellipse(int $x, int $y, int $w, int $h, string $color, int $alpha = 20): string
    {
        return '<p:sp><p:nvSpPr><p:cNvPr id="' . $this->id() . '" name="blob"/>'
            . '<p:cNvSpPr/><p:nvPr/></p:nvSpPr><p:spPr>'
            . '<a:xfrm><a:off x="' . $x . '" y="' . $y . '"/><a:ext cx="' . $w . '" cy="' . $h . '"/></a:xfrm>'
            . '<a:prstGeom prst="ellipse"><a:avLst/></a:prstGeom>'
            . '<a:solidFill><a:srgbClr val="' . $color . '"><a:alpha val="' . ($alpha * 1000) . '"/></a:srgbClr></a:solidFill>'
            . '<a:ln><a:noFill/></a:ln></p:spPr></p:sp>';
    }

    private function textBox(
        int $x, int $y, int $w, int $h,
        int $size, string $text, string $color,
        bool $bold = false, bool $italic = false, string $align = 'l', int $spacing = 0
    ): string {
        if ($text === '') {
            return '';
        }
        $alignXml = '<a:pPr algn="' . $align . '"/>';

        return '<p:sp><p:nvSpPr><p:cNvPr id="' . $this->id() . '" name="text"/>'
            . '<p:cNvSpPr txBox="1"/><p:nvPr/></p:nvSpPr><p:spPr>'
            . '<a:xfrm><a:off x="' . $x . '" y="' . $y . '"/><a:ext cx="' . $w . '" cy="' . $h . '"/></a:xfrm>'
            . '<a:prstGeom prst="rect"><a:avLst/></a:prstGeom><a:noFill/></p:spPr>'
            . '<p:txBody><a:bodyPr wrap="square" anchor="t"><a:normAutofit/></a:bodyPr>'
            . '<a:lstStyle/>'
            . '<a:p>' . $alignXml
            . '<a:pPr algn="' . $align . '"><a:lnSpc><a:spcPct val="' . (100 + $spacing) . '000"/></a:lnSpc></a:pPr>'
            . '<a:r><a:rPr lang="vi-VN" sz="' . $size . '"'
            . ($bold ? ' b="1"' : '') . ($italic ? ' i="1"' : '')
            . ' dirty="0"><a:solidFill><a:srgbClr val="' . $color . '"/></a:solidFill>'
            . '<a:latin typeface="' . $this->theme['font_head'] . '"/></a:rPr>'
            . '<a:t>' . $this->esc($text) . '</a:t></a:r></a:p>'
            . '</p:txBody></p:sp>';
    }

    /** Danh sách bullet có dấu chấm tròn màu nhấn. */
    private function bulletList(int $x, int $y, int $w, int $h, array $items, int $size): string
    {
        $t = $this->theme;
        $paras = '';
        foreach ($items as $item) {
            // Bullet cấp 2 nếu bắt đầu bằng '- ' hoặc '  '
            $isSub = str_starts_with($item, '- ');
            if ($isSub) {
                $item = substr($item, 2);
            }
            $indent = $isSub ? 2 : 1;
            $sz = $isSub ? (int) ($size * 0.86) : $size;

            $paras .= '<a:p>'
                . '<a:pPr marL="' . ($indent * 342900) . '" indent="-342900" lvl="' . ($isSub ? 1 : 0) . '">'
                . '<a:spcBef><a:spcPts val="' . ($isSub ? 400 : 900) . '"/></a:spcBef>'
                . '<a:buClr><a:srgbClr val="' . ($isSub ? $t['ink_soft'] : $t['accent2']) . '"/></a:buClr>'
                . '<a:buSzPct val="90000"/>'
                . '<a:buFont typeface="Arial"/>'
                . '<a:buChar char="' . ($isSub ? '–' : '●') . '"/>'
                . '</a:pPr>'
                . '<a:r><a:rPr lang="vi-VN" sz="' . $sz . '" dirty="0">'
                . '<a:solidFill><a:srgbClr val="' . ($isSub ? $t['ink_soft'] : $t['ink']) . '"/></a:solidFill>'
                . '<a:latin typeface="' . $this->theme['font'] . '"/></a:rPr>'
                . '<a:t>' . $this->esc($item) . '</a:t></a:r></a:p>';
        }

        return '<p:sp><p:nvSpPr><p:cNvPr id="' . $this->id() . '" name="bullets"/>'
            . '<p:cNvSpPr txBox="1"/><p:nvPr/></p:nvSpPr><p:spPr>'
            . '<a:xfrm><a:off x="' . $x . '" y="' . $y . '"/><a:ext cx="' . $w . '" cy="' . $h . '"/></a:xfrm>'
            . '<a:prstGeom prst="rect"><a:avLst/></a:prstGeom><a:noFill/></p:spPr>'
            . '<p:txBody><a:bodyPr wrap="square" anchor="t"><a:normAutofit/></a:bodyPr>'
            . '<a:lstStyle/>' . $paras . '</p:txBody></p:sp>';
    }

    /* =========================================================
       Master / layout / theme
       ========================================================= */

    private function slideMasterXml(): string
    {
        $t = $this->theme;
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<p:sldMaster xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main"'
            . ' xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"'
            . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<p:cSld><p:bg><p:bgPr><a:solidFill><a:srgbClr val="' . $t['bg'] . '"/></a:solidFill>'
            . '<a:effectLst/></p:bgPr></p:bg>'
            . '<p:spTree><p:nvGrpSpPr><p:cNvPr id="1" name=""/><p:cNvGrpSpPr/><p:nvPr/></p:nvGrpSpPr>'
            . '<p:grpSpPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="0" cy="0"/>'
            . '<a:chOff x="0" y="0"/><a:chExt cx="0" cy="0"/></a:xfrm></p:grpSpPr>'
            . '</p:spTree></p:cSld>'
            . '<p:clrMap bg1="lt1" tx1="dk1" bg2="lt2" tx2="dk2" accent1="accent1" accent2="accent2"'
            . ' accent3="accent3" accent4="accent4" accent5="accent5" accent6="accent6"'
            . ' hlink="hlink" folHlink="folHlink"/>'
            . '<p:sldLayoutIdLst><p:sldLayoutId id="2147483649" r:id="rId1"/></p:sldLayoutIdLst>'
            . '</p:sldMaster>';
    }

    private function slideLayoutXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<p:sldLayout xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main"'
            . ' xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"'
            . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"'
            . ' type="blank" preserve="1">'
            . '<p:cSld name="Blank"><p:spTree><p:nvGrpSpPr><p:cNvPr id="1" name=""/>'
            . '<p:cNvGrpSpPr/><p:nvPr/></p:nvGrpSpPr>'
            . '<p:grpSpPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="0" cy="0"/>'
            . '<a:chOff x="0" y="0"/><a:chExt cx="0" cy="0"/></a:xfrm></p:grpSpPr>'
            . '</p:spTree></p:cSld>'
            . '<p:clrMapOvr><a:masterClrMapping/></p:clrMapOvr></p:sldLayout>';
    }

    private function themeXml(): string
    {
        $t = $this->theme;
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<a:theme xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" name="Hub AI">'
            . '<a:themeElements>'
            . '<a:clrScheme name="Hub">'
            . '<a:dk1><a:srgbClr val="' . $t['ink'] . '"/></a:dk1>'
            . '<a:lt1><a:srgbClr val="' . $t['bg'] . '"/></a:lt1>'
            . '<a:dk2><a:srgbClr val="' . $t['surface'] . '"/></a:dk2>'
            . '<a:lt2><a:srgbClr val="' . $t['bg2'] . '"/></a:lt2>'
            . '<a:accent1><a:srgbClr val="' . $t['accent'] . '"/></a:accent1>'
            . '<a:accent2><a:srgbClr val="' . $t['accent2'] . '"/></a:accent2>'
            . '<a:accent3><a:srgbClr val="' . $t['accent'] . '"/></a:accent3>'
            . '<a:accent4><a:srgbClr val="' . $t['accent2'] . '"/></a:accent4>'
            . '<a:accent5><a:srgbClr val="' . $t['ink_soft'] . '"/></a:accent5>'
            . '<a:accent6><a:srgbClr val="' . $t['surface'] . '"/></a:accent6>'
            . '<a:hlink><a:srgbClr val="' . $t['accent2'] . '"/></a:hlink>'
            . '<a:folHlink><a:srgbClr val="' . $t['accent'] . '"/></a:folHlink>'
            . '</a:clrScheme>'
            . '<a:fontScheme name="Hub"><a:majorFont><a:latin typeface="' . $t['font_head'] . '"/>'
            . '<a:ea typeface=""/><a:cs typeface=""/></a:majorFont>'
            . '<a:minorFont><a:latin typeface="' . $t['font'] . '"/>'
            . '<a:ea typeface=""/><a:cs typeface=""/></a:minorFont></a:fontScheme>'
            . '<a:fmtScheme name="Hub"><a:fillStyleLst>'
            . '<a:solidFill><a:schemeClr val="phClr"/></a:solidFill>'
            . '<a:solidFill><a:schemeClr val="phClr"/></a:solidFill>'
            . '<a:solidFill><a:schemeClr val="phClr"/></a:solidFill>'
            . '</a:fillStyleLst><a:lnStyleLst>'
            . '<a:ln w="9525"><a:solidFill><a:schemeClr val="phClr"/></a:solidFill></a:ln>'
            . '<a:ln w="9525"><a:solidFill><a:schemeClr val="phClr"/></a:solidFill></a:ln>'
            . '<a:ln w="9525"><a:solidFill><a:schemeClr val="phClr"/></a:solidFill></a:ln>'
            . '</a:lnStyleLst><a:effectStyleLst>'
            . '<a:effectStyle><a:effectLst/></a:effectStyle>'
            . '<a:effectStyle><a:effectLst/></a:effectStyle>'
            . '<a:effectStyle><a:effectLst/></a:effectStyle>'
            . '</a:effectStyleLst><a:bgFillStyleLst>'
            . '<a:solidFill><a:schemeClr val="phClr"/></a:solidFill>'
            . '<a:solidFill><a:schemeClr val="phClr"/></a:solidFill>'
            . '<a:solidFill><a:schemeClr val="phClr"/></a:solidFill>'
            . '</a:bgFillStyleLst></a:fmtScheme>'
            . '</a:themeElements></a:theme>';
    }

    /* ---------------- Tiện ích ---------------- */

    private int $nextId = 2;

    private function id(): int
    {
        return $this->nextId++;
    }

    private function package(array $files): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'pptx');
        $zip = new ZipArchive();
        $zip->open($tmp, ZipArchive::OVERWRITE);
        foreach ($files as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();
        $data = (string) file_get_contents($tmp);
        @unlink($tmp);
        return $data;
    }

    /** Bóc markdown nhẹ để chữ trên slide sạch (PPTX không render ** hay `). */
    private function plain(string $value): string
    {
        $value = preg_replace('~\*\*(.+?)\*\*~u', '$1', $value) ?? $value;
        $value = preg_replace('~(?<![\w*])\*(?!\s)(.+?)(?<!\s)\*(?![\w*])~u', '$1', $value) ?? $value;
        $value = preg_replace('~`([^`]+)`~u', '$1', $value) ?? $value;
        return $value;
    }

    private function esc(string $value): string
    {
        return htmlspecialchars($this->plain($value), ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
}
