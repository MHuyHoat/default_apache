<?php

require_once __DIR__ . '/../../helpers/Security.php';
require_once __DIR__ . '/Theme.php';
require_once __DIR__ . '/SlideImageService.php';

/**
 * Sinh tệp .pptx từ outline slide — không cần thư viện ngoài.
 *
 * Phong cách "tạp chí ảnh": mỗi slide có ảnh nền hoặc ảnh lớn, chữ trắng đặt
 * trên lớp phủ gradient tối, tiêu đề đậm có từ khoá tô màu nhấn. Đây là kiểu
 * trình bày của Canva/Gamma, khác hẳn các bản chỉ có chữ.
 *
 * Layout hỗ trợ (trường "layout" của mỗi slide):
 *   cover    — bìa full ảnh + tiêu đề lớn
 *   image    — full ảnh + chữ đè (dùng cho slide nội dung giàu hình)
 *   content  — tiêu đề + bullets, ảnh bên phải nếu có
 *   split    — ảnh trái, panel chữ phải
 *   stats    — 2–4 thẻ số liệu
 *   cards    — 3 thẻ nội dung
 *   steps    — danh sách đánh số cỡ lớn
 *   gallery  — 3 ảnh + chú thích
 *   compare  — hai cột đối chiếu
 *   timeline — mốc thời gian ngang
 *   agenda   — mục lục đánh số
 *   section  — chuyển chương (số La Mã lớn)
 *   quote    — trích dẫn
 *   closing  — lời cảm ơn / kêu gọi
 *
 * Toạ độ trong PPTX dùng EMU: 1 inch = 914400. Slide 16:9 = 12192000 x 6858000.
 */
class PptxBuilder
{
    private const W = 12192000;
    private const H = 6858000;

    private array $theme;
    private string $brand;
    private string $author;
    private string $themeName;

    /** Ảnh cần nhúng: [slideNumber => [relId => đường dẫn tuyệt đối]] */
    private array $slideImages = [];
    private int $mediaSeq = 0;
    private int $nextId = 2;

    public function __construct(string $themeName = 'midnight', string $brand = 'Mai Huy Hoạt', string $author = '')
    {
        $this->themeName = $themeName;
        $this->theme  = Theme::get($themeName);
        $this->brand  = $brand;
        $this->author = $author !== '' ? $author : $brand;
    }

    /**
     * @param array $slides [['layout'=>string, 'title'=>string, 'subtitle'=>string,
     *                        'bullets'=>string[], 'text'=>string, 'stats'=>array,
     *                        'cards'=>array, 'steps'=>array, 'items'=>array,
     *                        'image_file'=>string, 'image_file2'=>string, 'image_file3'=>string], ...]
     */
    public function build(array $slides): string
    {
        if (!$slides) {
            $slides = [['layout' => 'cover', 'title' => 'Bài trình bày', 'subtitle' => '']];
        }

        $this->slideImages = [];
        $this->mediaSeq = 0;
        $this->nextId = 2;

        $files  = [];
        $ct     = [];
        $total  = count($slides);

        foreach ($slides as $i => $slide) {
            $n = $i + 1;
            $this->slideImages[$n] = [];
            $this->currentSlideNo = $n;
            $files["ppt/slides/slide{$n}.xml"] = $this->slideXml($slide, $n);

            $rels = '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/slideLayout" Target="../slideLayouts/slideLayout1.xml"/>';
            $rid = 2;
            foreach ($this->slideImages[$n] as $mediaName => $relId) {
                $rels .= '<Relationship Id="' . $relId . '" '
                    . 'Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" '
                    . 'Target="../media/' . $mediaName . '"/>';
                $rid++;
            }
            $files["ppt/slides/_rels/slide{$n}.xml.rels"] = $this->relsXml($rels);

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

        $files['ppt/_rels/presentation.xml.rels'] = $this->relsXml(
            '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/slideMaster" Target="slideMasters/slideMaster1.xml"/>'
            . $presRels
            . '<Relationship Id="rId' . ($total + 5) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/theme" Target="theme/theme1.xml"/>'
        );

        $files['ppt/slideMasters/slideMaster1.xml'] = $this->slideMasterXml();
        $files['ppt/slideMasters/_rels/slideMaster1.xml.rels'] = $this->relsXml(
            '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/slideLayout" Target="../slideLayouts/slideLayout1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/theme" Target="../theme/theme1.xml"/>'
        );

        $files['ppt/slideLayouts/slideLayout1.xml'] = $this->slideLayoutXml();
        $files['ppt/slideLayouts/_rels/slideLayout1.xml.rels'] = $this->relsXml(
            '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/slideMaster" Target="../slideMasters/slideMaster1.xml"/>'
        );

        $files['ppt/theme/theme1.xml'] = $this->themeXml();

        $files['[Content_Types].xml'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Default Extension="jpeg" ContentType="image/jpeg"/>'
            . '<Default Extension="jpg" ContentType="image/jpeg"/>'
            . '<Default Extension="png" ContentType="image/png"/>'
            . '<Override PartName="/ppt/presentation.xml" ContentType="application/vnd.openxmlformats-officedocument.presentationml.presentation.main+xml"/>'
            . '<Override PartName="/ppt/slideMasters/slideMaster1.xml" ContentType="application/vnd.openxmlformats-officedocument.presentationml.slideMaster+xml"/>'
            . '<Override PartName="/ppt/slideLayouts/slideLayout1.xml" ContentType="application/vnd.openxmlformats-officedocument.presentationml.slideLayout+xml"/>'
            . '<Override PartName="/ppt/theme/theme1.xml" ContentType="application/vnd.openxmlformats-officedocument.theme+xml"/>'
            . '<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
            . '<Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/>'
            . implode('', $ct)
            . '</Types>';

        $files['_rels/.rels'] = $this->relsXml(
            '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="ppt/presentation.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
            . '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/extended-properties" Target="docProps/app.xml"/>'
        );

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
            'cover'    => $this->coverSlide($s, $n),
            'image'    => $this->imageSlide($s, $n),
            'split'    => $this->splitSlide($s, $n),
            'stats'    => $this->statsSlide($s, $n),
            'cards'    => $this->cardsSlide($s, $n),
            'steps'    => $this->stepsSlide($s, $n),
            'gallery'  => $this->gallerySlide($s, $n),
            'compare'  => $this->compareSlide($s, $n),
            'timeline' => $this->timelineSlide($s, $n),
            'agenda'   => $this->agendaSlide($s, $n),
            'section'  => $this->sectionSlide($s, $n),
            'quote'    => $this->quoteSlide($s, $n),
            'closing'  => $this->closingSlide($s, $n),
            'portrait' => $this->portraitSlide($s, $n),
            'photo-cards' => $this->photoCardsSlide($s, $n),
            default    => $this->contentSlide($s, $n),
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

    /** Bìa: ảnh phủ toàn slide, gradient tối bên trái, tiêu đề lớn. */
    private function coverSlide(array $s, int $n): string
    {
        $t = $this->theme;
        $img = $this->imageRun((string) ($s['image_file'] ?? ''), 0, 0, self::W, self::H);
        if ($img === '') {
            $xml = $this->bgGradient();
            $xml .= $this->ellipse(8600000, -1600000, 6400000, 6400000, $t['accent'], 16);
            $xml .= $this->ellipse(9200000, 3400000, 4200000, 4200000, $t['accent2'], 12);
        } else {
            $xml = $img;
            $xml .= $this->scrim('left', 96, 30);
            $xml .= $this->scrim('bottom', 62, 0);
        }

        // Nhãn thương hiệu
        $xml .= $this->textBox(840000, 900000, 5200000, 380000, 1300, mb_strtoupper($this->brand), $t['accent'], bold: true, spacing: 20);

        $xml .= $this->richText(
            840000, 1360000, 7700000, 2500000,
            $this->titleSize((string) ($s['title'] ?? ''), 4600, 3000),
            (string) ($s['title'] ?? ''),
            $t['ink'], $t['accent'], bold: true, lineSpacing: 92, anchor: 'b'
        );

        $xml .= $this->accentBar(840000, 4060000, 1500000, 42000);

        $sub = (string) ($s['subtitle'] ?? '');
        if ($sub !== '') {
            $xml .= $this->textBox(840000, 4260000, 7400000, 900000, 2000, $sub, $t['ink_soft'], lineSpacing: 130);
        }

        if (!empty($s['meta'])) {
            $xml .= $this->textBox(840000, 5700000, 7400000, 400000, 1200, (string) $s['meta'], $t['ink_soft']);
        }
        return $xml;
    }

    /**
     * Slide có ảnh lớn. AI chọn cách đặt ảnh qua trường `image_side`:
     *   full   — ảnh phủ toàn slide, chữ đè lên lớp phủ (mạnh, ấn tượng)
     *   right  — ảnh panel bên phải, chữ bên trái (mặc định khi không nói gì)
     *   left   — ảnh panel bên trái, chữ bên phải
     *   top    — ảnh dải trên, chữ dưới
     *   bottom — ảnh dải dưới, chữ trên
     *   circle — ảnh tròn có viền nhấn, chữ bên trái
     *
     * Nhờ vậy bộ slide không bị "slide nào cũng ảnh nền" mà có nhịp điệu.
     */
    private function imageSlide(array $s, int $n): string
    {
        $t = $this->theme;
        $file = (string) ($s['image_file'] ?? '');
        $has = $this->hasImage($file);

        $place = (string) ($s['image_side'] ?? '');
        if (!in_array($place, ['full', 'right', 'left', 'top', 'bottom', 'circle'], true)) {
            $place = $has ? 'right' : 'full';
        }
        if (!$has) {
            $place = 'full';
        }

        if ($place === 'full') {
            return $this->imageFullBleed($s, $n);
        }

        $M = 760000;
        [$media, $text] = $this->imageRegions($place);

        $xml = $this->bgFill($t['bg']);

        // Ảnh
        if ($place === 'circle') {
            // Viền màu nhấn ôm quanh ảnh tròn
            $ring = 52000;
            $xml .= $this->ellipse($media[0] - $ring, $media[1] - $ring,
                $media[2] + $ring * 2, $media[3] + $ring * 2, $t['accent'], 100);
            $xml .= $this->imageRun($file, $media[0], $media[1], $media[2], $media[3], 'circle');
        } else {
            $xml .= $this->imageRun($file, $media[0], $media[1], $media[2], $media[3]);
            // Dải màu nhấn mảnh ở đường tiếp giáp ảnh / chữ
            if ($place === 'right' || $place === 'left') {
                $barX = $place === 'right' ? $media[0] - 26000 : $media[0] + $media[2] - 26000;
                $xml .= $this->rect($barX, 0, 52000, self::H, $t['accent'], 100);
            } elseif ($place === 'top') {
                $xml .= $this->rect(0, $media[1] + $media[3] - 26000, self::W, 52000, $t['accent'], 100);
            } else {
                $xml .= $this->rect(0, $media[1] - 26000, self::W, 52000, $t['accent'], 100);
            }
        }

        // Chữ trong vùng còn lại
        [$x, $y, $w, $h] = $text;
        $title = (string) ($s['title'] ?? '');
        $center = $place === 'top' || $place === 'bottom';
        $align = $center ? 'ctr' : 'l';

        $titleSize = $this->titleSize($title, $center ? 3000 : 3200, 2100);
        $xml .= $this->richText($x, $y, $w, (int) ($h * 0.42), $titleSize, $title,
            $t['ink'], $t['accent'], bold: true, align: $align, anchor: 'b');

        $ruleW = 880000;
        $ruleX = $center ? (int) ($x + ($w - $ruleW) / 2) : $x;
        $xml .= $this->accentBar($ruleX, (int) ($y + $h * 0.44), $ruleW, 32000, $t['accent2']);

        $bodyTop = (int) ($y + $h * 0.52);
        $bodyH = (int) ($h * 0.48);
        $bullets = $this->cleanBullets($s);

        if ($bullets) {
            $c = count($bullets);
            $size = $c >= 5 ? 1450 : ($c >= 4 ? 1600 : ($c >= 3 ? 1750 : 1900));
            if ($center) {
                // Hai cột đều cho slide dải ngang
                $half = (int) ceil($c / 2);
                $colW = (int) (($w - 500000) / 2);
                $xml .= $this->bulletBlock($x, $bodyTop, $colW, $bodyH, array_slice($bullets, 0, $half), $size, 140);
                if ($c > 1) {
                    $xml .= $this->bulletBlock($x + $colW + 500000, $bodyTop, $colW, $bodyH,
                        array_slice($bullets, $half), $size, 140);
                }
            } else {
                $xml .= $this->bulletBlock($x, $bodyTop, $w, $bodyH, $bullets, $size, 170);
            }
        } elseif (($s['text'] ?? '') !== '') {
            $xml .= $this->textBox($x, $bodyTop, $w, $bodyH, 1700, (string) $s['text'],
                $t['ink_soft'], lineSpacing: 150, align: $align);
        }

        return $xml . $this->footer($n);
    }

    /**
     * Vùng [x,y,w,h] cho ảnh và cho chữ theo kiểu đặt ảnh.
     * @return array{0:array,1:array}
     */
    private function imageRegions(string $place): array
    {
        $M = 760000;
        $imgW = (int) (self::W * 0.46);
        $bandH = (int) (self::H * 0.46);

        return match ($place) {
            'left' => [
                [0, 0, $imgW, self::H],
                [$imgW + $M, 900000, self::W - $imgW - $M * 2, 4900000],
            ],
            'top' => [
                [0, 0, self::W, $bandH],
                [$M * 2, $bandH + 420000, self::W - $M * 4, 2200000],
            ],
            'bottom' => [
                [0, self::H - $bandH, self::W, $bandH],
                [$M * 2, 620000, self::W - $M * 4, 2600000],
            ],
            'circle' => [
                [8200000, 1500000, 3800000, 3800000],
                [$M, 1300000, 7300000, 4200000],
            ],
            default => [ // right
                [self::W - $imgW, 0, $imgW, self::H],
                [$M + 40000, 900000, self::W - $imgW - $M * 2 - 40000, 4900000],
            ],
        };
    }

    /** Ảnh phủ toàn slide + chữ đè (dùng cho slide mở đầu mỗi ý lớn). */
    private function imageFullBleed(array $s, int $n): string
    {
        $t = $this->theme;
        $file = (string) ($s['image_file'] ?? '');
        $img = $this->imageRun($file, 0, 0, self::W, self::H);

        if ($img === '') {
            $xml = $this->bgGradient();
            $xml .= $this->ellipse(9000000, -1200000, 5000000, 5000000, $t['accent'], 14);
        } else {
            $xml = $img . $this->scrim('left', 97, 58)
                . $this->scrim('bottom', 80, 34)
                . $this->rect(0, 0, self::W, self::H, '000000', 24);
        }

        $title = (string) ($s['title'] ?? '');
        $xml .= $this->richText(
            840000, 620000, 7800000, 1700000,
            $this->titleSize($title, 3600, 2500),
            $title, $t['ink'], $t['accent'], bold: true, anchor: 'b', lineSpacing: 94
        );

        $bullets = $this->cleanBullets($s);
        $y = 2460000;
        if ($bullets) {
            $c = count($bullets);
            $size = $c >= 6 ? 1550 : ($c >= 5 ? 1700 : ($c >= 4 ? 1850 : ($c >= 3 ? 2000 : 2200)));
            $xml .= $this->bulletBlock(840000, $y, 7600000, 3100000, $bullets, $size, 190);
        } elseif (($s['text'] ?? '') !== '') {
            $xml .= $this->textBox(840000, $y, 7200000, 2000000, 1800, (string) $s['text'], $t['ink_soft'], lineSpacing: 150);
        }

        return $xml . $this->footer($n, true);
    }

    /** Ảnh trái 45% — panel chữ phải. */
    private function splitSlide(array $s, int $n): string
    {
        $t = $this->theme;
        $half = (int) (self::W * 0.46);

        $xml = $this->bgFill($t['bg']);
        $img = $this->imageRun((string) ($s['image_file'] ?? ''), 0, 0, $half, self::H);
        if ($img !== '') {
            $xml .= $img;
        } else {
            $xml .= $this->rect(0, 0, $half, self::H, $t['surface'], 100);
            $xml .= $this->ellipse(-900000, 2400000, 3600000, 3600000, $t['accent'], 14);
        }
        // Vệt màu nhấn mảnh ở ranh giới ảnh/panel
        $xml .= $this->rect($half - 52000, 0, 52000, self::H, $t['accent'], 100);

        $x = $half + 560000;
        $w = self::W - $x - 520000;

        $title = (string) ($s['title'] ?? '');
        $xml .= $this->richText(
            $x, 760000, $w, 1500000,
            $this->titleSize($title, 2900, 2000),
            $title, $t['ink'], $t['accent'], bold: true, anchor: 'b'
        );
        $xml .= $this->accentBar($x, 2380000, 900000, 34000, $t['accent2']);

        $bullets = $this->cleanBullets($s);
        $y = 2620000;
        if ($bullets) {
            $n = count($bullets);
            $size = $n >= 5 ? 1400 : ($n >= 4 ? 1550 : 1750);
            $xml .= $this->bulletBlock($x, $y, $w, 3100000, $bullets, $size, 140);
        } elseif (($s['text'] ?? '') !== '') {
            $xml .= $this->textBox($x, $y, $w, 3100000, 1500, (string) $s['text'], $t['ink_soft'], lineSpacing: 150);
        }

        return $xml . $this->footer($n);
    }

    /** Nội dung: tiêu đề + bullets; ảnh bên phải nếu có. */
    private function contentSlide(array $s, int $n): string
    {
        $t = $this->theme;
        $hasImg = $this->hasImage((string) ($s['image_file'] ?? ''));

        $xml = $this->bgFill($t['bg']);
        $xml .= $this->rect(0, 0, self::W, 62000, $t['accent'], 100);

        $textW = $hasImg ? 6300000 : 10800000;

        $title = (string) ($s['title'] ?? '');
        $xml .= $this->richText(
            760000, 500000, $textW, 1200000,
            $this->titleSize($title, 3000, 2100),
            $title, $t['ink'], $t['accent'], bold: true, anchor: 'b'
        );
        $xml .= $this->accentBar(760000, 1780000, 880000, 34000, $t['accent2']);

        $bullets = $this->cleanBullets($s);
        $bodyTop = 2000000;
        $bodyH = 3900000;

        if ($hasImg) {
            $xml .= $this->imageRun((string) $s['image_file'], 7420000, 1520000, 4060000, 4060000, true);
        }

        if ($bullets) {
            $count = count($bullets);
            $size = match (true) {
                $count <= 2 => 2000,
                $count <= 3 => 1850,
                $count <= 5 => 1650,
                $count <= 7 => 1450,
                default     => 1300,
            };
            // Slide có cả bullets và mã nguồn: chia đôi chiều cao
            $text = (string) ($s['text'] ?? '');
            if ($text !== '' && ($s['code'] ?? false) !== false) {
                $xml .= $this->bulletBlock(760000, $bodyTop, $textW, (int) ($bodyH * 0.46), $bullets, $size, 150);
                $xml .= $this->codeBlock(760000, $bodyTop + (int) ($bodyH * 0.50), $textW, (int) ($bodyH * 0.5), $text);
            } else {
                $xml .= $this->bulletBlock(760000, $bodyTop, $textW, $bodyH, $bullets, $size, $hasImg ? 150 : 170);
            }
        } elseif (($s['text'] ?? '') !== '') {
            $xml .= $this->textBox(760000, $bodyTop, $textW, $bodyH, 1700, (string) $s['text'], $t['ink_soft'], lineSpacing: 150);
        }

        return $xml . $this->footer($n);
    }

    /** Thẻ số liệu lớn. */
    private function statsSlide(array $s, int $n): string
    {
        $t = $this->theme;
        $xml = $this->bgFill($t['bg']);
        if ($this->hasImage((string) ($s['image_file'] ?? ''))) {
            $xml = $this->imageRun((string) $s['image_file'], 0, 0, self::W, self::H) . $this->scrim('full', 90, 0);
        }
        $xml .= $this->rect(0, 0, self::W, 56000, $t['accent'], 100);

        $title = (string) ($s['title'] ?? '');
        $xml .= $this->richText(760000, 520000, 10800000, 900000, 2600, $title, $t['ink'], $t['accent'], bold: true);

        $stats = array_slice(array_values((array) ($s['stats'] ?? [])), 0, 4);
        $count = max(1, count($stats));
        $gap = 260000;
        $left = 760000;
        $cardW = (int) ((self::W - $left * 2 - $gap * ($count - 1)) / $count);
        $x = $left;
        $cardH = 3300000;
        $top = 1820000;

        foreach ($stats as $st) {
            $xml .= $this->roundRect($x, $top, $cardW, $cardH, $t['surface'], 9000, 92);
            $xml .= $this->rect($x, $top, $cardW, 54000, $t['accent'], 100);
            $xml .= $this->textBox($x + 180000, $top + 340000, $cardW - 360000, 1000000, 4000,
                (string) ($st['value'] ?? ''), $t['accent'], bold: true);
            $xml .= $this->textBox($x + 200000, $top + 1620000, $cardW - 400000, 1300000, 1400,
                (string) ($st['label'] ?? ''), $t['ink_soft'], lineSpacing: 130);
            $x += $cardW + $gap;
        }

        return $xml . $this->footer($n);
    }

    /** 3 thẻ nội dung có số thứ tự. */
    private function cardsSlide(array $s, int $n): string
    {
        $t = $this->theme;
        $xml = $this->bgFill($t['bg']);

        $title = (string) ($s['title'] ?? '');
        $xml .= $this->richText(760000, 520000, 10800000, 900000, 2600, $title, $t['ink'], $t['accent'], bold: true);
        $xml .= $this->accentBar(760000, 1480000, 820000, 32000, $t['accent2']);

        $cards = array_slice(array_values((array) ($s['cards'] ?? $s['items'] ?? [])), 0, 3);
        if (!$cards) {
            $cards = array_map(static fn($b): array => ['title' => '', 'text' => (string) $b], $this->cleanBullets($s));
        }
        $count = max(1, min(3, count($cards)));
        $gap = 300000;
        $left = 760000;
        $cardW = (int) ((self::W - $left * 2 - $gap * ($count - 1)) / $count);
        $x = $left;
        $top = 1740000;
        $h = 4060000;

        foreach (array_slice($cards, 0, $count) as $i => $card) {
            $xml .= $this->roundRect($x, $top, $cardW, $h, $t['surface'], 6000, 96);
            $xml .= $this->roundRect($x + 180000, $top + 240000, 520000, 520000, $t['accent'], 32000, 20);
            $xml .= $this->textBox($x + 180000, $top + 300000, 520000, 420000, 1600,
                str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT), $t['accent'], bold: true, align: 'ctr');

            $cardTitle = trim((string) ($card['title'] ?? ''));
            $cardText  = trim((string) ($card['text'] ?? $card['desc'] ?? ''));
            $yy = $top + 920000;
            if ($cardTitle !== '') {
                $xml .= $this->richText($x + 180000, $yy, $cardW - 360000, 900000, 1550, $cardTitle, $t['ink'], $t['accent2'], bold: true);
                $yy += 940000;
            }
            if ($cardText !== '') {
                $xml .= $this->textBox($x + 200000, $yy, $cardW - 400000, $h - ($yy - $top) - 240000, 1300, $cardText, $t['ink_soft'], lineSpacing: 145);
            }
            $x += $cardW + $gap;
        }

        return $xml . $this->footer($n);
    }

    /** Danh sách đánh số cỡ lớn (kiểu "1. 2. 3." của trang 3 bộ slide mẫu). */
    private function stepsSlide(array $s, int $n): string
    {
        $t = $this->theme;
        $xml = $this->bgFill($t['bg']);
        $onImg = $this->hasImage((string) ($s['image_file'] ?? ''));
        if ($onImg) {
            $xml = $this->imageRun((string) $s['image_file'], 0, 0, self::W, self::H)
                . $this->scrim('left', 95, 0) . $this->scrim('bottom', 72, 40);
        }

        $title = (string) ($s['title'] ?? '');
        $xml .= $this->richText(800000, 560000, 9600000, 900000, 2800, $title, $t['ink'], $t['accent'], bold: true);

        $steps = array_slice(array_values((array) ($s['steps'] ?? $s['items'] ?? [])), 0, 5);
        if (!$steps) {
            $steps = $this->cleanBullets($s);
        }
        $count = max(1, count($steps));
        $slot = (int) min(1000000, (int) (4300000 / $count));
        $top = (int) (1650000 + (4300000 - $slot * $count) / 2);

        // Ray dọc nối các bước
        $xml .= $this->rect(940000, $top + 300000, 16000, max(0, $slot * $count - 600000), $t['line'], 100);

        foreach (array_slice($steps, 0, $count) as $i => $step) {
            $label = is_array($step) ? (string) ($step['text'] ?? $step['title'] ?? '') : (string) $step;
            $sub   = is_array($step) ? (string) ($step['desc'] ?? '') : '';
            if ($label === '') {
                continue;
            }
            $yy = $top + $slot * $i;

            $xml .= $this->ellipse(852000, $yy + 40000, 192000, 192000, $t['accent'], 100);
            $xml .= $this->textBox(1180000, $yy - 40000, 900000, 600000, 3400,
                (string) ($i + 1), $t['accent'], bold: true);
            $xml .= $this->textBox(1980000, $yy + 40000, 9200000, 480000, 1750, $label, $t['ink'], lineSpacing: 118);
            if ($sub !== '') {
                $xml .= $this->textBox(1980000, $yy + 480000, 9200000, 400000, 1200, $sub, $t['ink_soft']);
            }
        }

        return $xml . $this->footer($n, $onImg);
    }

    /** Ba ảnh cạnh nhau + chú thích (trang 5 bộ slide mẫu). */
    private function gallerySlide(array $s, int $n): string
    {
        $t = $this->theme;
        $xml = $this->bgFill($t['bg']);

        $title = (string) ($s['title'] ?? '');
        $xml .= $this->richText(760000, 480000, 10800000, 800000, 2600, $title, $t['ink'], $t['accent'], bold: true);

        $items = array_slice(array_values((array) ($s['items'] ?? $s['cards'] ?? [])), 0, 3);
        if (!$items) {
            $items = array_map(static fn($b): array => ['caption' => (string) $b], $this->cleanBullets($s));
        }
        $count = max(1, min(3, count($items)));
        $gap = 240000;
        $left = 620000;
        $cellW = (int) ((self::W - $left * 2 - $gap * ($count - 1)) / $count);
        $top = 1460000;
        $imgH = 3620000;
        $x = $left;

        foreach (array_slice($items, 0, $count) as $i => $item) {
            $file = (string) ($item['image_file'] ?? '');
            if ($file === '') {
                $file = (string) ($s['image_file' . ($i > 0 ? $i + 1 : '')] ?? '');
            }
            $pic = $this->imageRun($file, $x, $top, $cellW, $imgH);
            if ($pic !== '') {
                $xml .= $pic;
            } else {
                $xml .= $this->roundRect($x, $top, $cellW, $imgH, $t['surface'], 6000, 100);
                $xml .= $this->ellipse($x + (int) ($cellW / 2) - 300000, $top + (int) ($imgH / 2) - 300000, 600000, 600000, $t['accent'], 12);
            }
            $cap = (string) ($item['caption'] ?? $item['title'] ?? $item['text'] ?? '');
            if ($cap !== '') {
                $xml .= $this->richText($x, $top + $imgH + 170000, $cellW, 560000, 1400, $cap, $t['ink'], $t['accent'], bold: true);
            }
            $x += $cellW + $gap;
        }

        return $xml . $this->footer($n);
    }

    /** Hai cột đối chiếu (trước/sau, ưu/nhược điểm). */
    private function compareSlide(array $s, int $n): string
    {
        $t = $this->theme;
        $xml = $this->bgFill($t['bg']);

        $title = (string) ($s['title'] ?? '');
        $xml .= $this->richText(760000, 480000, 10800000, 800000, 2600, $title, $t['ink'], $t['accent'], bold: true);

        $cards = array_slice(array_values((array) ($s['cards'] ?? [])), 0, 2);
        $bullets = $this->cleanBullets($s);
        if (count($cards) < 2) {
            $half = (int) ceil(count($bullets) / 2);
            $cards = [
                ['title' => 'Hiện tại', 'bullets' => array_slice($bullets, 0, $half)],
                ['title' => 'Sau khi áp dụng', 'bullets' => array_slice($bullets, $half)],
            ];
        }

        $gap = 300000;
        $left = 760000;
        $cardW = (int) ((self::W - $left * 2 - $gap) / 2);
        $x = $left;
        $top = 1500000;
        $h = 4300000;
        $accents = [$t['accent2'], $t['accent']];

        foreach (array_slice($cards, 0, 2) as $i => $card) {
            $accent = $accents[$i] ?? $t['accent'];
            $xml .= $this->roundRect($x, $top, $cardW, $h, $t['surface'], 6000, 96);
            $xml .= $this->rect($x, $top, $cardW, 52000, $accent, 100);
            $xml .= $this->richText($x + 220000, $top + 240000, $cardW - 440000, 620000, 1550,
                (string) ($card['title'] ?? ($i === 0 ? 'Hiện tại' : 'Sau khi áp dụng')), $t['ink'], $accent, bold: true);

            $list = array_values(array_filter(array_map(
                static fn($b): string => is_array($b) ? (string) ($b['text'] ?? '') : (string) $b,
                (array) ($card['bullets'] ?? [])
            ), static fn(string $b): bool => trim($b) !== ''));

            if ($list) {
                $xml .= $this->bulletBlock($x + 240000, $top + 1000000, $cardW - 480000, $h - 1160000, $list, 1400, 150, $accent);
            } elseif (($card['text'] ?? '') !== '') {
                $xml .= $this->textBox($x + 220000, $top + 960000, $cardW - 440000, $h - 1120000, 1250,
                    (string) $card['text'], $t['ink_soft'], lineSpacing: 145);
            }
            $x += $cardW + $gap;
        }

        return $xml . $this->footer($n);
    }

    /** Mốc thời gian ngang. */
    private function timelineSlide(array $s, int $n): string
    {
        $t = $this->theme;
        $xml = $this->bgFill($t['bg']);

        $title = (string) ($s['title'] ?? '');
        $xml .= $this->richText(760000, 480000, 10800000, 800000, 2600, $title, $t['ink'], $t['accent'], bold: true);

        $items = array_slice(array_values((array) ($s['steps'] ?? $s['items'] ?? [])), 0, 4);
        if (!$items) {
            $items = array_map(static fn($b): array => ['text' => (string) $b], $this->cleanBullets($s));
        }
        $count = max(1, count($items));
        $left = 760000;
        $right = 760000;
        $span = self::W - $left - $right;
        $step = (int) ($span / $count);
        $lineY = 3180000;

        $xml .= $this->rect($left, $lineY, $span, 30000, $t['line'], 100);

        foreach (array_slice($items, 0, $count) as $i => $item) {
            $cx = $left + $step * $i + (int) ($step / 2);
            $when = (string) ($item['when'] ?? $item['title'] ?? '');
            $what = (string) ($item['text'] ?? $item['desc'] ?? '');

            $xml .= $this->ellipse($cx - 130000, $lineY - 115000, 260000, 260000, $t['accent'], 100);
            $xml .= $this->ellipse($cx - 55000, $lineY - 40000, 110000, 110000, $t['bg'], 100);
            if ($when !== '') {
                $xml .= $this->textBox($cx - (int) ($step / 2) + 60000, $lineY - 900000, $step - 120000, 600000, 1800,
                    $when, $t['accent'], bold: true, align: 'ctr', anchor: 'b');
            }
            if ($what !== '') {
                $xml .= $this->textBox($cx - (int) ($step / 2) + 60000, $lineY + 300000, $step - 120000, 1700000, 1300,
                    $what, $t['ink_soft'], lineSpacing: 138, align: 'ctr');
            }
        }

        return $xml . $this->footer($n);
    }

    /** Mục lục đánh số. */
    private function agendaSlide(array $s, int $n): string
    {
        $t = $this->theme;
        $xml = $this->bgFill($t['bg']);
        $xml .= $this->ellipse(9400000, -2200000, 5200000, 5200000, $t['accent'], 12);

        $title = (string) ($s['title'] ?? 'Nội dung');
        $xml .= $this->richText(900000, 620000, 9000000, 900000, 3000, $title, $t['ink'], $t['accent'], bold: true);
        $xml .= $this->accentBar(900000, 1620000, 820000, 32000, $t['accent2']);

        $items = array_slice(array_values((array) ($s['items'] ?? [])), 0, 6);
        if (!$items) {
            $items = array_map(static fn($b): array => ['text' => (string) $b], $this->cleanBullets($s));
        }
        $y = 1980000;
        $gap = (int) min(720000, (4000000 / max(1, count($items))));

        foreach ($items as $i => $item) {
            $label = (string) ($item['text'] ?? $item['title'] ?? '');
            if ($label === '') {
                continue;
            }
            $xml .= $this->textBox(900000, $y, 620000, 460000, 1800,
                str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT), $t['accent'], bold: true);
            $xml .= $this->textBox(1540000, $y, 8600000, 460000, 1600, $label, $t['ink']);
            $xml .= $this->rect(900000, $y + $gap - 120000, 9200000, 10000, $t['line'], 100);
            $y += $gap;
        }

        return $xml . $this->footer($n);
    }

    /** Chuyển chương: số lớn + tiêu đề. */
    private function sectionSlide(array $s, int $n): string
    {
        $t = $this->theme;
        $xml = $this->bgFill($t['bg']);
        if ($this->hasImage((string) ($s['image_file'] ?? ''))) {
            $xml = $this->imageRun((string) $s['image_file'], 0, 0, self::W, self::H) . $this->scrim('left', 94, 40);
        } else {
            $xml .= $this->ellipse(-1000000, -1000000, 5200000, 5200000, $t['accent'], 12);
            $xml .= $this->ellipse(9200000, 3600000, 4200000, 4200000, $t['accent2'], 10);
        }

        $num = str_pad((string) ($s['_section_no'] ?? $n), 2, '0', STR_PAD_LEFT);
        $xml .= $this->textBox(860000, 1420000, 3400000, 1800000, 8600, $num, $t['accent'], bold: true, anchor: 'b');
        $xml .= $this->accentBar(890000, 3320000, 1300000, 40000, $t['accent2']);

        $title = (string) ($s['title'] ?? '');
        $xml .= $this->richText(870000, 3480000, 9600000, 1300000,
            $this->titleSize($title, 3200, 2300), $title, $t['ink'], $t['accent'], bold: true);

        $sub = (string) ($s['subtitle'] ?? '');
        if ($sub !== '') {
            $xml .= $this->textBox(890000, 4820000, 9200000, 800000, 1600, $sub, $t['ink_soft'], lineSpacing: 140);
        }

        return $xml . $this->footer($n, $this->hasImage((string) ($s['image_file'] ?? '')));
    }

    /** Trích dẫn lớn. */
    private function quoteSlide(array $s, int $n): string
    {
        $t = $this->theme;
        $xml = $this->bgFill($t['bg2']);
        $onImg = $this->hasImage((string) ($s['image_file'] ?? ''));
        if ($onImg) {
            $xml = $this->imageRun((string) $s['image_file'], 0, 0, self::W, self::H) . $this->scrim('full', 90, 0);
        } else {
            $xml .= $this->ellipse(-1600000, 3400000, 5200000, 5200000, $t['accent'], 12);
            $xml .= $this->ellipse(9200000, -1200000, 4600000, 4600000, $t['accent2'], 10);
        }

        $text = (string) (($s['text'] ?? '') !== '' ? $s['text'] : ($s['title'] ?? ''));
        $len = mb_strlen($text);
        $size = $len > 190 ? 1850 : ($len > 130 ? 2150 : ($len > 70 ? 2350 : 2600));

        // Ước lượng số dòng để canh giữa cả khối (trích dẫn + tác giả) theo chiều dọc
        $boxW = 9800000;
        $charW = $size * 660;                        // EMU / ký tự (xấp xỉ, font semibold)
        $perLine = max(20, (int) ($boxW / $charW));
        $lines = max(1, (int) ceil($len / $perLine));
        $textH = (int) ($lines * $size * 205);
        $who = (string) ($s['subtitle'] ?? '');
        $whoH = $who !== '' ? 520000 : 0;
        $blockH = $textH + $whoH + 300000;
        $top = (int) max(900000, (self::H - $blockH) / 2);

        // Thanh nhấn dọc + nhãn nhỏ: an toàn về font, vẫn tạo điểm nhấn thị giác
        $xml .= $this->roundRect(1000000, $top, 96000, $textH, $t['accent'], 50000, 100);
        $xml .= $this->textBox(1220000, $top - 400000, 4200000, 320000, 1000,
            'TRÍCH DẪN', $t['ink_soft'], bold: true, spacing: 80);

        $xml .= $this->richText(1220000, $top, $boxW, $textH + 240000, $size, $text, $t['ink'], $t['accent'],
            italic: true, lineSpacing: 152, anchor: 't');

        if ($who !== '') {
            $xml .= $this->textBox(1220000, $top + $textH + 220000, $boxW, 520000, 1450, '— ' . $who,
                $t['accent2'], bold: true);
        }

        return $xml . $this->footer($n, $onImg);
    }

    /** Kết: cảm ơn + liên hệ. */
    private function closingSlide(array $s, int $n): string
    {
        $t = $this->theme;
        $xml = $this->bgFill($t['bg']);
        if ($this->hasImage((string) ($s['image_file'] ?? ''))) {
            $xml = $this->imageRun((string) $s['image_file'], 0, 0, self::W, self::H) . $this->scrim('full', 92, 0);
        } else {
            $xml .= $this->ellipse(8200000, -1400000, 6400000, 6400000, $t['accent'], 16);
            $xml .= $this->ellipse(-1200000, 3800000, 4200000, 4200000, $t['accent2'], 10);
        }

        $title = (string) (($s['title'] ?? '') !== '' ? $s['title'] : 'Xin cảm ơn!');
        $xml .= $this->richText(0, 1900000, self::W, 1700000, 4600, $title, $t['ink'], $t['accent'],
            bold: true, align: 'ctr', anchor: 'b');

        $xml .= $this->rect((int) (self::W / 2) - 780000, 3820000, 1560000, 40000, $t['accent'], 100);

        $sub = (string) ($s['subtitle'] ?? '');
        if ($sub !== '') {
            $xml .= $this->textBox(1200000, 4020000, self::W - 2400000, 900000, 1700, $sub, $t['ink_soft'], align: 'ctr', lineSpacing: 140);
        }
        $xml .= $this->textBox(0, 5980000, self::W, 400000, 1200, $this->brand, $t['ink_soft'], align: 'ctr');
        return $xml;
    }

    /** Giới thiệu một người: ảnh chân dung tròn bên trái, tên + mô tả bên phải. */
    private function portraitSlide(array $s, int $n): string
    {
        $t = $this->theme;
        $xml = $this->bgFill($t['bg']);
        $xml .= $this->ellipse(-1500000, 3600000, 4200000, 4200000, $t['accent'], 10);

        // Ảnh chân dung
        $size = 3400000;
        $cx = 900000;
        $cy = (int) ((self::H - $size) / 2);
        $xml .= $this->ellipse($cx, $cy, $size, $size, $t['accent'], 100);
        $ring = 52000;
        $pic = $this->imageRun((string) ($s['image_file'] ?? ''), $cx + $ring, $cy + $ring,
            $size - $ring * 2, $size - $ring * 2, 'circle');
        if ($pic !== '') {
            $xml .= $pic;
        }

        $x = $cx + $size + 620000;
        $w = self::W - $x - 620000;

        // Nhãn nhỏ phía trên
        $sub = (string) ($s['subtitle'] ?? '');
        if ($sub !== '') {
            $xml .= $this->textBox($x, 1180000, $w, 400000, 1100, mb_strtoupper($sub), $t['accent'], bold: true, spacing: 80);
        }

        $title = (string) ($s['title'] ?? '');
        $xml .= $this->richText($x, 1560000, $w, 1500000,
            $this->titleSize($title, 3400, 2200), $title, $t['ink'], $t['accent'], bold: true, anchor: 'b');

        $xml .= $this->accentBar($x, 3140000, 940000, 34000, $t['accent2']);

        $bullets = $this->cleanBullets($s);
        if ($bullets) {
            $xml .= $this->bulletBlock($x, 3380000, $w, 2600000, $bullets,
                count($bullets) >= 4 ? 1450 : 1600, 150);
        } elseif (($s['text'] ?? '') !== '') {
            $xml .= $this->textBox($x, 3380000, $w, 2600000, 1550, (string) $s['text'], $t['ink_soft'], lineSpacing: 150);
        }

        return $xml . $this->footer($n);
    }

    /** Ba thẻ có ảnh riêng phía trên, chữ phía dưới. */
    private function photoCardsSlide(array $s, int $n): string
    {
        $t = $this->theme;
        $xml = $this->bgFill($t['bg']);

        $title = (string) ($s['title'] ?? '');
        $xml .= $this->richText(720000, 520000, 10800000, 900000, 2600, $title, $t['ink'], $t['accent'], bold: true);
        $xml .= $this->accentBar(720000, 1440000, 820000, 32000, $t['accent2']);

        $cards = array_slice(array_values((array) ($s['cards'] ?? [])), 0, 3);
        $count = max(1, count($cards));
        $gap = 280000;
        $left = 720000;
        $cardW = (int) ((self::W - $left * 2 - $gap * ($count - 1)) / $count);
        $top = 1720000;
        $imgH = 2100000;
        $cardH = 3660000;
        $x = $left;

        foreach ($cards as $i => $card) {
            $file = (string) ($card['image_file'] ?? $s['image_file' . ($i + 1)] ?? '');

            $xml .= $this->roundRect($x, $top, $cardW, $cardH, $t['surface'], 5000, 100);
            $pic = $this->imageRun($file, $x, $top, $cardW, $imgH, true);
            if ($pic !== '') {
                $xml .= $pic;
            } else {
                $xml .= $this->ellipse($x + (int) ($cardW / 2) - 380000, $top + (int) ($imgH / 2) - 380000,
                    760000, 760000, $t['accent'], 14);
            }

            $yy = $top + $imgH + 220000;
            $cardTitle = trim((string) ($card['title'] ?? ''));
            $cardText  = trim((string) ($card['text'] ?? ''));

            if ($cardTitle !== '') {
                $xml .= $this->richText($x + 200000, $yy, $cardW - 400000, 520000, 1450,
                    $cardTitle, $t['ink'], $t['accent2'], bold: true);
                $yy += 560000;
            }
            if ($cardText !== '') {
                $xml .= $this->textBox($x + 200000, $yy, $cardW - 400000,
                    $top + $cardH - $yy - 200000, 1200, $cardText, $t['ink_soft'], lineSpacing: 145);
            }

            $x += $cardW + $gap;
        }

        return $xml . $this->footer($n);
    }

    /* =========================================================
       Khối dùng chung
       ========================================================= */

    private function footer(int $n, bool $onImage = false): string
    {
        $t = $this->theme;
        $xml = '';
        if ($onImage) {
            // Ảnh nền có thể sáng ở đáy → thêm dải mờ để chữ đọc được
            $xml .= '<p:sp><p:nvSpPr><p:cNvPr id="' . $this->id() . '" name="footscrim"/><p:cNvSpPr/><p:nvPr/></p:nvSpPr>'
                . '<p:spPr><a:xfrm><a:off x="0" y="6060000"/><a:ext cx="' . self::W . '" cy="' . (self::H - 6060000) . '"/></a:xfrm>'
                . '<a:prstGeom prst="rect"><a:avLst/></a:prstGeom>'
                . '<a:solidFill><a:srgbClr val="000000"><a:alpha val="38000"/></a:srgbClr></a:solidFill>'
                . '<a:ln><a:noFill/></a:ln></p:spPr></p:sp>';
        }
        return $xml . $this->textBox(760000, 6290000, 5200000, 380000, 1000, $this->brand, $t['ink_soft'])
            . $this->textBox(10900000, 6290000, 500000, 380000, 1000, (string) $n, $t['ink_soft'], align: 'r');
    }

    /** Lấy danh sách bullet đã làm sạch. */
    private function cleanBullets(array $s): array
    {
        return array_values(array_filter(
            array_map(static fn($b): string => trim((string) (is_array($b) ? ($b['text'] ?? '') : $b)), (array) ($s['bullets'] ?? [])),
            static fn(string $b): bool => $b !== ''
        ));
    }

    /** Cỡ tiêu đề co theo độ dài để không tràn khung. */
    private function titleSize(string $title, int $big, int $small): int
    {
        $len = mb_strlen($title);
        if ($len <= 22) {
            return $big;
        }
        if ($len <= 40) {
            return (int) ($big * 0.86);
        }
        if ($len <= 64) {
            return (int) ($big * 0.74);
        }
        return $small;
    }

    private function hasImage(string $file): bool
    {
        return SlideImageService::path($file) !== null;
    }

    /* =========================================================
       Ảnh
       ========================================================= */

    /**
     * Thêm ảnh vào slide hiện tại và trả về XML <p:pic>.
     * Trả về '' nếu không có tệp ảnh hợp lệ.
     */
    private function imageRun(string $file, int $x, int $y, int $w, int $h, bool|string $rounded = false): string
    {
        $path = SlideImageService::path($file);
        if ($path === null) {
            return '';
        }
        $info = @getimagesize($path);
        if ($info === false || $info[0] < 1 || $info[1] < 1) {
            return '';
        }

        $n = $this->currentSlideNo;
        $this->mediaSeq++;
        $mediaName = 'image' . $this->mediaSeq . '.jpg';
        $relId = 'rId' . (100 + $this->mediaSeq);

        if (!isset($this->slideImages[$n])) {
            $this->slideImages[$n] = [];
        }
        $this->slideImages[$n][$mediaName] = $relId;

        // Media gốc luôn là JPEG (SlideImageService chuẩn hoá) → đổi tên .jpg
        $this->pendingMedia[$mediaName] = $path;

        // Ảnh tròn: khung phải là hình vuông để prstGeom ellipse cắt ra hình tròn
        // đúng ý; nới khung ra ngoài sẽ làm ảnh tràn khỏi slide.
        $circle = $rounded === 'circle';
        if ($circle || $rounded === true) {
            $rounded = true;
            $side = min($w, $h);
            $x = $x + (int) (($w - $side) / 2);
            $y = $y + (int) (($h - $side) / 2);
            $w = $side;
            $h = $side;
        }

        // Cắt ảnh theo tỉ lệ khung (cover)
        $imgRatio = $info[0] / $info[1];
        $boxRatio = $w / max(1, $h);
        $l = $t = $r = $b = 0;
        if ($imgRatio > $boxRatio) {
            $crop = (int) round((1 - $boxRatio / $imgRatio) * 50000);
            $l = $crop;
            $r = $crop;
        } else {
            $crop = (int) round((1 - ($imgRatio / $boxRatio)) * 50000);
            $t = $crop;
            $b = $crop;
        }
        $srcRect = ($l + $t + $r + $b) > 0
            ? '<a:srcRect l="' . $l . '" t="' . $t . '" r="' . $r . '" b="' . $b . '"/>'
            : '';

        $geom = $circle
            ? '<a:prstGeom prst="ellipse"><a:avLst/></a:prstGeom>'
            : ($rounded
                ? '<a:prstGeom prst="roundRect"><a:avLst><a:gd name="adj" fmla="val 4000"/></a:avLst></a:prstGeom>'
                : '<a:prstGeom prst="rect"><a:avLst/></a:prstGeom>');

        return '<p:pic><p:nvPicPr><p:cNvPr id="' . $this->id() . '" name="' . $mediaName . '"/>'
            . '<p:cNvPicPr><a:picLocks noChangeAspect="1"/></p:cNvPicPr><p:nvPr/></p:nvPicPr>'
            . '<p:blipFill><a:blip r:embed="' . $relId . '"/>' . $srcRect
            . '<a:stretch><a:fillRect/></a:stretch></p:blipFill>'
            . '<p:spPr><a:xfrm><a:off x="' . $x . '" y="' . $y . '"/><a:ext cx="' . $w . '" cy="' . $h . '"/></a:xfrm>'
            . $geom . '</p:spPr></p:pic>';
    }

    /** Lớp phủ tối giúp chữ trắng đọc được trên ảnh. */
    private function scrim(string $dir, int $strength = 90, int $fadeAt = 20): string
    {
        if ($dir === 'full') {
            return $this->rect(0, 0, self::W, self::H, '000000', $strength);
        }

        // ang: 0 = trái→phải, 5400000 = trên→dưới
        $ang = $dir === 'bottom' ? 5400000 : 0;
        $a = max(1, min(100, $strength)) * 1000;
        $mid = (int) ($a * 0.52);
        $midPos = $dir === 'bottom' ? 42000 : 58000;

        return '<p:sp><p:nvSpPr><p:cNvPr id="' . $this->id() . '" name="scrim"/><p:cNvSpPr/><p:nvPr/></p:nvSpPr>'
            . '<p:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="' . self::W . '" cy="' . self::H . '"/></a:xfrm>'
            . '<a:prstGeom prst="rect"><a:avLst/></a:prstGeom>'
            . '<a:gradFill rotWithShape="1"><a:gsLst>'
            . '<a:gs pos="0"><a:srgbClr val="000000"><a:alpha val="' . $a . '"/></a:srgbClr></a:gs>'
            . '<a:gs pos="' . $midPos . '"><a:srgbClr val="000000"><a:alpha val="' . $mid . '"/></a:srgbClr></a:gs>'
            . '<a:gs pos="100000"><a:srgbClr val="000000"><a:alpha val="0"/></a:srgbClr></a:gs>'
            . '</a:gsLst><a:lin ang="' . $ang . '" scaled="0"/></a:gradFill>'
            . '<a:ln><a:noFill/></a:ln></p:spPr></p:sp>';
    }

    /* =========================================================
       Hình khối & chữ
       ========================================================= */

    private array $pendingMedia = [];

    /** Theo dõi slide đang dựng để gắn ảnh vào đúng rels. */
    private int $currentSlideNo = 1;

    private function bgFill(string $color): string
    {
        return $this->rect(0, 0, self::W, self::H, $color, 100);
    }

    /** Nền gradient chéo hai màu của theme. */
    private function bgGradient(): string
    {
        $t = $this->theme;
        return '<p:sp><p:nvSpPr><p:cNvPr id="' . $this->id() . '" name="bg"/><p:cNvSpPr/><p:nvPr/></p:nvSpPr>'
            . '<p:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="' . self::W . '" cy="' . self::H . '"/></a:xfrm>'
            . '<a:prstGeom prst="rect"><a:avLst/></a:prstGeom>'
            . '<a:gradFill rotWithShape="1"><a:gsLst>'
            . '<a:gs pos="0"><a:srgbClr val="' . $t['bg'] . '"/></a:gs>'
            . '<a:gs pos="100000"><a:srgbClr val="' . $t['bg2'] . '"/></a:gs>'
            . '</a:gsLst><a:lin ang="2700000" scaled="0"/></a:gradFill>'
            . '<a:ln><a:noFill/></a:ln></p:spPr></p:sp>';
    }

    private function accentBar(int $x, int $y, int $w, int $h, ?string $color = null): string
    {
        return $this->roundRect($x, $y, $w, $h, $color ?? $this->theme['accent'], 50000, 100);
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

    private function roundRect(int $x, int $y, int $w, int $h, string $color, int $radius = 12000, int $alpha = 100): string
    {
        $alphaXml = $alpha < 100 ? '<a:alpha val="' . ($alpha * 1000) . '"/>' : '';
        return '<p:sp><p:nvSpPr><p:cNvPr id="' . $this->id() . '" name="panel"/>'
            . '<p:cNvSpPr/><p:nvPr/></p:nvSpPr><p:spPr>'
            . '<a:xfrm><a:off x="' . $x . '" y="' . $y . '"/><a:ext cx="' . $w . '" cy="' . $h . '"/></a:xfrm>'
            . '<a:prstGeom prst="roundRect"><a:avLst>'
            . '<a:gd name="adj" fmla="val ' . $radius . '"/></a:avLst></a:prstGeom>'
            . '<a:solidFill><a:srgbClr val="' . $color . '">' . $alphaXml . '</a:srgbClr></a:solidFill>'
            . '<a:ln><a:noFill/></a:ln></p:spPr></p:sp>';
    }

    private function ellipse(int $x, int $y, int $w, int $h, string $color, int $alpha = 20): string
    {
        $alphaXml = $alpha > 0 ? '<a:alpha val="' . ($alpha * 1000) . '"/>' : '';
        return '<p:sp><p:nvSpPr><p:cNvPr id="' . $this->id() . '" name="blob"/>'
            . '<p:cNvSpPr/><p:nvPr/></p:nvSpPr><p:spPr>'
            . '<a:xfrm><a:off x="' . $x . '" y="' . $y . '"/><a:ext cx="' . $w . '" cy="' . $h . '"/></a:xfrm>'
            . '<a:prstGeom prst="ellipse"><a:avLst/></a:prstGeom>'
            . '<a:solidFill><a:srgbClr val="' . $color . '">' . $alphaXml . '</a:srgbClr></a:solidFill>'
            . '<a:ln><a:noFill/></a:ln></p:spPr></p:sp>';
    }

    /** Chia chuỗi thành các đoạn, đoạn nằm trong **...** sẽ tô màu nhấn. */
    private function segments(string $text): array
    {
        $text = $this->plain($text);
        if ($text === '') {
            return [];
        }
        // Tách **đậm** — xen kẽ thường/nhấn
        $parts = preg_split('~\*\*(.+?)\*\*~u', $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$text];
        $out = [];
        foreach ($parts as $i => $part) {
            if ($part === '') {
                continue;
            }
            $out[] = ['text' => $part, 'accent' => ($i % 2) === 1];
        }
        return $out;
    }

    /** Đoạn văn nhiều run, hỗ trợ **từ khoá nhấn màu**. */
    private function richText(
        int $x, int $y, int $w, int $h,
        int $size, string $text, string $color, string $accentColor,
        bool $bold = false, bool $italic = false, string $align = 'l',
        string $anchor = 't', int $lineSpacing = 100
    ): string {
        if (trim($text) === '') {
            return '';
        }
        $segs = $this->segments($text);
        if (!$segs) {
            return '';
        }

        $runs = '';
        foreach ($segs as $seg) {
            $c = $seg['accent'] ? $accentColor : $color;
            $b = $bold || $seg['accent'];
            $runs .= '<a:r><a:rPr lang="vi-VN" sz="' . $size . '"'
                . ($b ? ' b="1"' : '') . ($italic ? ' i="1"' : '')
                . ' dirty="0"><a:solidFill><a:srgbClr val="' . $c . '"/></a:solidFill>'
                . '<a:latin typeface="' . $this->theme['font_head'] . '"/>'
                . '<a:cs typeface="' . $this->theme['font_head'] . '"/></a:rPr>'
                . '<a:t>' . $this->esc($seg['text']) . '</a:t></a:r>';
        }

        return $this->textFrame($x, $y, $w, $h, $align, $anchor,
            '<a:p><a:pPr algn="' . $align . '"><a:lnSpc><a:spcPct val="' . $lineSpacing . '000"/></a:lnSpc></a:pPr>'
            . $runs . '</a:p>');
    }

    private function textBox(
        int $x, int $y, int $w, int $h,
        int $size, string $text, string $color,
        bool $bold = false, bool $italic = false, string $align = 'l',
        int $spacing = 0, int $lineSpacing = 100, string $anchor = 't'
    ): string {
        if ($text === '') {
            return '';
        }
        return '<p:sp><p:nvSpPr><p:cNvPr id="' . $this->id() . '" name="text"/>'
            . '<p:cNvSpPr txBox="1"/><p:nvPr/></p:nvSpPr><p:spPr>'
            . '<a:xfrm><a:off x="' . $x . '" y="' . $y . '"/><a:ext cx="' . $w . '" cy="' . $h . '"/></a:xfrm>'
            . '<a:prstGeom prst="rect"><a:avLst/></a:prstGeom><a:noFill/></p:spPr>'
            . '<p:txBody><a:bodyPr wrap="square" anchor="' . $anchor . '"><a:normAutofit/></a:bodyPr>'
            . '<a:lstStyle/>'
            . '<a:p><a:pPr algn="' . $align . '">'
            . '<a:lnSpc><a:spcPct val="' . $lineSpacing . '000"/></a:lnSpc>'
            . ($spacing > 0 ? '<a:spcBef><a:spcPts val="' . $spacing . '"/></a:spcBef>' : '')
            . '</a:pPr>'
            . '<a:r><a:rPr lang="vi-VN" sz="' . $size . '"'
            . ($bold ? ' b="1"' : '') . ($italic ? ' i="1"' : '')
            . ' dirty="0"><a:solidFill><a:srgbClr val="' . $color . '"/></a:solidFill>'
            . '<a:latin typeface="' . $this->theme['font_head'] . '"/></a:rPr>'
            . '<a:t>' . $this->esc($text) . '</a:t></a:r></a:p>'
            . '</p:txBody></p:sp>';
    }

    /**
     * Khối mã nguồn: nền tối hơn, chữ đơn cách, mỗi dòng một paragraph.
     * Dùng cho slide dạy lập trình — không thể minh hoạ bằng ảnh nên cần khối chữ rõ.
     */
    private function codeBlock(int $x, int $y, int $w, int $h, string $code): string
    {
        $t = $this->theme;
        $lines = preg_split('~\r?\n~', trim($code)) ?: [];
        if (!$lines) {
            return '';
        }

        // Cắt bớt nếu quá dài để không tràn khỏi khung
        $maxLines = 12;
        $truncated = count($lines) > $maxLines;
        $lines = array_slice($lines, 0, $maxLines);

        $size = count($lines) > 8 ? 1250 : (count($lines) > 5 ? 1400 : 1550);

        $paras = '';
        foreach ($lines as $line) {
            $paras .= '<a:p><a:pPr algn="l">'
                . '<a:lnSpc><a:spcPct val="126000"/></a:lnSpc>'
                . '<a:buNone/></a:pPr>'
                . '<a:r><a:rPr lang="en-US" sz="' . $size . '" dirty="0">'
                . '<a:solidFill><a:srgbClr val="' . $t['ink'] . '"/></a:solidFill>'
                . '<a:latin typeface="Consolas"/><a:cs typeface="Consolas"/></a:rPr>'
                . '<a:t>' . htmlspecialchars($line === '' ? ' ' : $line, ENT_QUOTES | ENT_XML1, 'UTF-8') . '</a:t>'
                . '</a:r></a:p>';
        }
        if ($truncated) {
            $paras .= '<a:p><a:pPr algn="l"><a:buNone/></a:pPr>'
                . '<a:r><a:rPr lang="vi-VN" sz="1100" i="1" dirty="0">'
                . '<a:solidFill><a:srgbClr val="' . $t['ink_soft'] . '"/></a:solidFill>'
                . '<a:latin typeface="' . $t['font'] . '"/></a:rPr>'
                . '<a:t>…</a:t></a:r></a:p>';
        }

        $xml = $this->roundRect($x, $y, $w, $h, $t['surface'], 5000, 100);
        // Ray nhấn dọc bên trái khối mã
        $xml .= $this->roundRect($x, $y, 62000, $h, $t['accent'], 50000, 100);
        return $xml . $this->textFrame($x + 240000, $y + 160000, $w - 400000, $h - 260000, 'l', 't', $paras);
    }

    private function textFrame(int $x, int $y, int $w, int $h, string $align, string $anchor, string $paras): string
    {
        return '<p:sp><p:nvSpPr><p:cNvPr id="' . $this->id() . '" name="rich"/>'
            . '<p:cNvSpPr txBox="1"/><p:nvPr/></p:nvSpPr><p:spPr>'
            . '<a:xfrm><a:off x="' . $x . '" y="' . $y . '"/><a:ext cx="' . $w . '" cy="' . $h . '"/></a:xfrm>'
            . '<a:prstGeom prst="rect"><a:avLst/></a:prstGeom><a:noFill/></p:spPr>'
            . '<p:txBody><a:bodyPr wrap="square" anchor="' . $anchor . '"><a:normAutofit/></a:bodyPr>'
            . '<a:lstStyle/>' . $paras . '</p:txBody></p:sp>';
    }

    /**
     * Danh sách bullet. Dùng chấm tròn nhỏ màu nhấn, giãn dòng rộng cho dễ đọc
     * trên máy chiếu; bullet cấp 2 (bắt đầu bằng "- ") thụt vào và nhạt hơn.
     */
    private function bulletBlock(
        int $x, int $y, int $w, int $h, array $items, int $size,
        int $gapPts = 150, ?string $dotColor = null
    ): string {
        $t = $this->theme;
        $dot = $dotColor ?? $t['accent'];

        $paras = '';
        foreach ($items as $item) {
            $isSub = str_starts_with($item, '- ');
            if ($isSub) {
                $item = substr($item, 2);
            }
            $sz = $isSub ? (int) ($size * 0.88) : $size;
            $indent = $isSub ? 2 : 1;
            $color = $isSub ? $t['ink_soft'] : $t['ink'];
            $bulletColor = $isSub ? $t['ink_soft'] : $dot;

            $runs = '';
            foreach ($this->segments($item) as $seg) {
                $runs .= '<a:r><a:rPr lang="vi-VN" sz="' . $sz . '"'
                    . ($seg['accent'] ? ' b="1"' : '') . ' dirty="0">'
                    . '<a:solidFill><a:srgbClr val="' . ($seg['accent'] ? $t['accent'] : $color) . '"/></a:solidFill>'
                    . '<a:latin typeface="' . $t['font'] . '"/></a:rPr>'
                    . '<a:t>' . $this->esc($seg['text']) . '</a:t></a:r>';
            }

            $paras .= '<a:p>'
                . '<a:pPr marL="' . ($indent * 400000) . '" indent="-400000" lvl="' . ($isSub ? 1 : 0) . '">'
                . '<a:lnSpc><a:spcPct val="118000"/></a:lnSpc>'
                . '<a:spcBef><a:spcPts val="' . ($isSub ? (int) ($gapPts * 0.5) : $gapPts) . '"/></a:spcBef>'
                . '<a:buClr><a:srgbClr val="' . $bulletColor . '"/></a:buClr>'
                . '<a:buSzPct val="100000"/>'
                . '<a:buFont typeface="Arial"/>'
                . '<a:buChar char="' . ($isSub ? '–' : '•') . '"/>'
                . '</a:pPr>' . $runs . '</a:p>';
        }

        return $this->textFrame($x, $y, $w, $h, 'l', 't', $paras);
    }

    /* =========================================================
       Master / layout / theme
       ========================================================= */

    private function relsXml(string $relationships): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . $relationships . '</Relationships>';
    }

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
            . '<a:accent3><a:srgbClr val="' . $t['accent3'] . '"/></a:accent3>'
            . '<a:accent4><a:srgbClr val="' . $t['ink_soft'] . '"/></a:accent4>'
            . '<a:accent5><a:srgbClr val="' . $t['surface2'] . '"/></a:accent5>'
            . '<a:accent6><a:srgbClr val="' . $t['line'] . '"/></a:accent6>'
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
        foreach ($this->pendingMedia as $mediaName => $path) {
            $zip->addFile($path, 'ppt/media/' . $mediaName);
        }
        $zip->close();
        $data = (string) file_get_contents($tmp);
        @unlink($tmp);
        return $data;
    }

    /** Bóc markdown nhẹ để chữ trên slide sạch (PPTX không render ** hay `). */
    private function plain(string $value): string
    {
        $value = preg_replace('~`([^`]+)`~u', '$1', $value) ?? $value;
        $value = preg_replace('~(?<![\w*])\*(?![\s*])(.+?)(?<![\s*])\*(?![\w*])~u', '$1', $value) ?? $value;
        return trim($value);
    }

    private function esc(string $value): string
    {
        // Ở đây KHÔNG gọi plain() để giữ nguyên dấu ** đã tách thành run nhấn màu.
        $value = str_replace('**', '', $value);
        return htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
}
