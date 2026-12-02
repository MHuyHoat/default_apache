<?php

require_once __DIR__ . '/../../helpers/Security.php';
require_once __DIR__ . '/Theme.php';

/**
 * Sinh tệp .docx từ cấu trúc outline (không cần thư viện ngoài).
 *
 * Outline: danh sách block, mỗi block là
 *   ['type' => 'h1|h2|h3|p|bullet|number|quote|code|table|pagebreak', ...]
 *
 * Tự đóng gói OOXML tối thiểu nhưng hợp lệ với Word/LibreOffice.
 */
class DocxBuilder
{
    /** @var array{font:string,accent:string,size:int} */
    private array $theme;

    public function __construct(string $themeName = 'aurora')
    {
        $this->theme = Theme::docx($themeName);
    }

    /**
     * @param array $outline [['type'=>..., 'text'=>..., ...], ...]
     * @return string Nội dung nhị phân .docx
     */
    public function build(string $title, array $outline, string $subtitle = ''): string
    {
        $body = '';

        // Trang bìa
        $body .= $this->paragraph($title, ['style' => 'Title']);
        if ($subtitle !== '') {
            $body .= $this->paragraph($subtitle, ['style' => 'Subtitle']);
        }
        $body .= $this->paragraph('', ['style' => 'Normal']);

        foreach ($outline as $block) {
            $type = (string) ($block['type'] ?? 'p');
            $text = (string) ($block['text'] ?? '');

            $body .= match ($type) {
                'h1'     => $this->paragraph($text, ['style' => 'Heading1']),
                'h2'     => $this->paragraph($text, ['style' => 'Heading2']),
                'h3'     => $this->paragraph($text, ['style' => 'Heading3']),
                'bullet' => $this->paragraph($text, ['style' => 'ListBullet']),
                'number' => $this->paragraph($text, ['style' => 'ListNumber']),
                'quote'  => $this->paragraph($text, ['style' => 'Quote']),
                'code'   => $this->codeBlock($text),
                'table'  => $this->table($block['rows'] ?? []),
                'pagebreak' => '<w:p><w:r><w:br w:type="page"/></w:r></w:p>',
                'image'  => $this->paragraph('[Hình ảnh: ' . $text . ']', ['style' => 'Caption']),
                default  => $this->paragraph($text),
            };
        }

        $document = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"'
            . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<w:body>' . $body
            . '<w:sectPr><w:pgSz w:w="11906" w:h="16838"/>'
            . '<w:pgMar w:top="1134" w:right="1134" w:bottom="1134" w:left="1418"/></w:sectPr>'
            . '</w:body></w:document>';

        return $this->package([
            '[Content_Types].xml'      => $this->contentTypes(),
            '_rels/.rels'              => $this->rootRels(),
            'word/document.xml'        => $document,
            'word/styles.xml'          => $this->styles(),
            'docProps/core.xml'        => $this->coreProps($title),
        ]);
    }

    /* ---------------- Đóng gói ---------------- */

    private function package(array $files): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'docx');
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

    private function contentTypes(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
            . '<Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/>'
            . '<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
            . '</Types>';
    }

    private function rootRels(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
            . '</Relationships>';
    }

    private function coreProps(string $title): string
    {
        $now = gmdate('Y-m-d\TH:i:s\Z');
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties"'
            . ' xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/"'
            . ' xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
            . '<dc:title>' . $this->esc($title) . '</dc:title>'
            . '<dc:creator>Mai Huy Hoạt</dc:creator>'
            . '<cp:lastModifiedBy>Trợ lý AI</cp:lastModifiedBy>'
            . '<dcterms:created xsi:type="dcterms:W3CDTF">' . $now . '</dcterms:created>'
            . '<dcterms:modified xsi:type="dcterms:W3CDTF">' . $now . '</dcterms:modified>'
            . '</cp:coreProperties>';
    }

    /* ---------------- Nội dung ---------------- */

    private function paragraph(string $text, array $opt = []): string
    {
        $style = $opt['style'] ?? 'Normal';
        $runs  = $this->runs($text);

        return '<w:p><w:pPr><w:pStyle w:val="' . $style . '"/>'
            . '<w:spacing w:after="120" w:line="300" w:lineRule="auto"/>'
            . '</w:pPr>' . $runs . '</w:p>';
    }

    /**
     * Chuyển text có markdown nhẹ (**đậm**, *nghiêng*, `code`) thành các run.
     * Giúp nội dung do AI sinh hiển thị đúng định dạng.
     */
    private function runs(string $text): string
    {
        if ($text === '') {
            return '<w:r><w:t xml:space="preserve"> </w:t></w:r>';
        }

        $pattern = '/(\*\*[^*]+\*\*|\*[^*]+\*|`[^`]+`)/u';
        $parts = preg_split($pattern, $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$text];

        $out = '';
        foreach ($parts as $part) {
            if ($part === '') {
                continue;
            }
            $bold = $italic = $mono = false;
            $value = $part;

            if (preg_match('/^\*\*(.+)\*\*$/u', $part, $m)) {
                $bold = true;
                $value = $m[1];
            } elseif (preg_match('/^\*(.+)\*$/u', $part, $m)) {
                $italic = true;
                $value = $m[1];
            } elseif (preg_match('/^`(.+)`$/u', $part, $m)) {
                $mono = true;
                $value = $m[1];
            }

            $rPr = '<w:rPr>'
                . ($bold ? '<w:b/>' : '')
                . ($italic ? '<w:i/>' : '')
                . ($mono ? '<w:rFonts w:ascii="Consolas" w:hAnsi="Consolas"/><w:sz w:val="20"/>' : '')
                . '</w:rPr>';

            $out .= '<w:r>' . $rPr . '<w:t xml:space="preserve">' . $this->esc($value) . '</w:t></w:r>';
        }

        return $out !== '' ? $out : '<w:r><w:t xml:space="preserve"> </w:t></w:r>';
    }

    private function codeBlock(string $code): string
    {
        $out = '';
        foreach (explode("\n", $code) as $line) {
            $out .= '<w:p><w:pPr><w:pStyle w:val="CodeBlock"/>'
                . '<w:shd w:val="clear" w:color="auto" w:fill="F1F5F9"/>'
                . '<w:spacing w:after="0" w:line="240" w:lineRule="auto"/></w:pPr>'
                . '<w:r><w:rPr><w:rFonts w:ascii="Consolas" w:hAnsi="Consolas"/><w:sz w:val="18"/></w:rPr>'
                . '<w:t xml:space="preserve">' . $this->esc($line === '' ? ' ' : $line) . '</w:t></w:r></w:p>';
        }
        return $out . $this->paragraph('');
    }

    private function table(array $rows): string
    {
        if (!$rows) {
            return '';
        }

        $xml = '<w:tbl><w:tblPr><w:tblStyle w:val="TableGrid"/>'
            . '<w:tblW w:w="0" w:type="auto"/></w:tblPr><w:tblGrid>';

        $cols = max(array_map('count', $rows));
        for ($i = 0; $i < $cols; $i++) {
            $xml .= '<w:gridCol w:w="' . (int) (9000 / max(1, $cols)) . '"/>';
        }
        $xml .= '</w:tblGrid>';

        foreach ($rows as $r => $cells) {
            $xml .= '<w:tr>';
            foreach ((array) $cells as $cell) {
                $isHeader = $r === 0;
                $xml .= '<w:tc><w:tcPr><w:shd w:val="clear" w:color="auto" w:fill="'
                    . ($isHeader ? $this->theme['accent'] : 'FFFFFF') . '"/></w:tcPr>'
                    . '<w:p><w:pPr><w:spacing w:after="40"/></w:pPr><w:r><w:rPr>'
                    . ($isHeader ? '<w:b/><w:color w:val="FFFFFF"/>' : '')
                    . '</w:rPr><w:t xml:space="preserve">'
                    . $this->esc((string) $cell) . '</w:t></w:r></w:p></w:tc>';
            }
            $xml .= '</w:tr>';
        }
        $xml .= '</w:tbl>';

        return $xml . $this->paragraph('');
    }

    private function styles(): string
    {
        $accent = $this->theme['accent'];

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
            . '<w:docDefaults><w:rPrDefault><w:rPr>'
            . '<w:rFonts w:ascii="' . $this->theme['font'] . '" w:hAnsi="' . $this->theme['font'] . '"'
            . ' w:eastAsia="' . $this->theme['font'] . '" w:cs="' . $this->theme['font'] . '"/>'
            . '<w:sz w:val="' . ($this->theme['size'] * 2) . '"/><w:color w:val="1F2937"/>'
            . '</w:rPr></w:rPrDefault>'
            . '<w:pPrDefault><w:pPr><w:spacing w:after="120" w:line="300" w:lineRule="auto"/></w:pPr></w:pPrDefault>'
            . '</w:docDefaults>'
            . $this->style('Normal',      'Normal',      22, '1F2937', false)
            . $this->style('Title',       'Title',       52, '111827', true,  'center')
            . $this->style('Subtitle',    'Subtitle',    26, '6B7280', false, 'center')
            . $this->style('Heading1',    'Heading 1',   36, $accent,  true)
            . $this->style('Heading2',    'Heading 2',   30, $accent,  true)
            . $this->style('Heading3',    'Heading 3',   26, '111827', true)
            . $this->style('Quote',       'Quote',       22, '4B5563', false, 'left', true)
            . $this->style('Caption',     'Caption',     20, '6B7280', false, 'center')
            . $this->listStyle('ListBullet', false)
            . $this->listStyle('ListNumber', true)
            . $this->style('CodeBlock',   'Code',        18, '0F172A', false)
            . $this->tableStyle()
            . '</w:styles>';
    }

    private function style(string $id, string $name, int $halfPoints, string $color, bool $bold, string $align = 'left', bool $italic = false): string
    {
        $pPr = '<w:pPr>';
        if ($align !== 'left') {
            $pPr .= '<w:jc w:val="' . $align . '"/>';
        }
        if ($id === 'Title') {
            $pPr .= '<w:spacing w:before="2400" w:after="200"/>';
        }
        if (str_starts_with($id, 'Heading')) {
            $pPr .= '<w:spacing w:before="280" w:after="140"/>';
            $pPr .= '<w:outlineLvl w:val="' . (int) substr($id, -1) . '"/>';
        }
        $pPr .= '</w:pPr>';

        return '<w:style w:type="paragraph" w:styleId="' . $id . '">'
            . '<w:name w:val="' . $name . '"/>'
            . '<w:qFormat/>' . $pPr
            . '<w:rPr>' . ($bold ? '<w:b/>' : '') . ($italic ? '<w:i/>' : '')
            . '<w:color w:val="' . $color . '"/><w:sz w:val="' . $halfPoints . '"/></w:rPr>'
            . '</w:style>';
    }

    private function listStyle(string $id, bool $numbered): string
    {
        return '<w:style w:type="paragraph" w:styleId="' . $id . '">'
            . '<w:name w:val="' . ($numbered ? 'List Number' : 'List Bullet') . '"/>'
            . '<w:pPr><w:ind w:left="567" w:hanging="284"/></w:pPr>'
            . '<w:rPr><w:sz w:val="22"/></w:rPr></w:style>';
    }

    private function tableStyle(): string
    {
        return '<w:style w:type="table" w:styleId="TableGrid">'
            . '<w:name w:val="Table Grid"/>'
            . '<w:tblPr><w:tblBorders>'
            . '<w:top w:val="single" w:sz="4" w:color="D1D5DB"/>'
            . '<w:left w:val="single" w:sz="4" w:color="D1D5DB"/>'
            . '<w:bottom w:val="single" w:sz="4" w:color="D1D5DB"/>'
            . '<w:right w:val="single" w:sz="4" w:color="D1D5DB"/>'
            . '<w:insideH w:val="single" w:sz="4" w:color="D1D5DB"/>'
            . '<w:insideV w:val="single" w:sz="4" w:color="D1D5DB"/>'
            . '</w:tblBorders></w:tblPr></w:style>';
    }

    private function esc(string $value): string
    {
        // Giữ ký tự xuống dòng trong run dưới dạng <w:br/>
        $value = htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
        return str_replace(["\r\n", "\n", "\t"], ['<w:br/>', '<w:br/>', '  '], $value);
    }
}
