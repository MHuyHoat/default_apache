<?php

/**
 * Bảng màu cho tài liệu và slide do AI tạo.
 *
 * Mỗi theme gồm: màu nền, màu chữ, màu nhấn, gradient và font — dùng chung cho
 * DocxBuilder, PptxBuilder và phần xem trước HTML.
 */
class Theme
{
    /** @return array<string,array> */
    public static function all(): array
    {
        return [
            'aurora' => [
                'label'      => 'Aurora',
                'desc'       => 'Tím xanh hiện đại, hợp bài giảng công nghệ',
                'bg'         => '0B1020',
                'bg2'        => '1E1B4B',
                'surface'    => '161B33',
                'accent'     => '6366F1',
                'accent2'    => '22D3EE',
                'ink'        => 'F8FAFC',
                'ink_soft'   => 'A5B4FC',
                'font'       => 'Segoe UI',
                'font_head'  => 'Segoe UI Semibold',
                'size'       => 11,
                'css_grad'   => 'linear-gradient(135deg,#6366F1 0%,#22D3EE 100%)',
            ],
            'sunrise' => [
                'label'      => 'Sunrise',
                'desc'       => 'Cam vàng ấm, phù hợp khai giảng, tổng kết',
                'bg'         => '1A0F0A',
                'bg2'        => '451A03',
                'surface'    => '2A1408',
                'accent'     => 'F97316',
                'accent2'    => 'FBBF24',
                'ink'        => 'FFFBF5',
                'ink_soft'   => 'FDBA74',
                'font'       => 'Segoe UI',
                'font_head'  => 'Segoe UI Semibold',
                'size'       => 11,
                'css_grad'   => 'linear-gradient(135deg,#F97316 0%,#FBBF24 100%)',
            ],
            'forest' => [
                'label'      => 'Forest',
                'desc'       => 'Xanh lá dịu, dễ đọc khi chiếu sáng',
                'bg'         => '06140F',
                'bg2'        => '064E3B',
                'surface'    => '0B241B',
                'accent'     => '10B981',
                'accent2'    => 'A3E635',
                'ink'        => 'F0FDF4',
                'ink_soft'   => '6EE7B7',
                'font'       => 'Segoe UI',
                'font_head'  => 'Segoe UI Semibold',
                'size'       => 11,
                'css_grad'   => 'linear-gradient(135deg,#10B981 0%,#A3E635 100%)',
            ],
            'paper' => [
                'label'      => 'Paper',
                'desc'       => 'Trắng tối giản, an toàn khi in ấn',
                'bg'         => 'FFFFFF',
                'bg2'        => 'F8FAFC',
                'surface'    => 'F1F5F9',
                'accent'     => '2563EB',
                'accent2'    => '0EA5E9',
                'ink'        => '0F172A',
                'ink_soft'   => '475569',
                'font'       => 'Calibri',
                'font_head'  => 'Calibri Light',
                'size'       => 12,
                'css_grad'   => 'linear-gradient(135deg,#2563EB 0%,#0EA5E9 100%)',
            ],
        ];
    }

    public static function get(string $name): array
    {
        $all = self::all();
        return $all[$name] ?? $all['aurora'];
    }

    /** Theme cho tài liệu Word (chữ trên nền trắng nên accent đậm hơn). */
    public static function docx(string $name): array
    {
        $t = self::get($name);
        // Word in ra giấy: dùng accent dạng hex 6 ký tự, nền trắng
        $t['font'] = $t['font'] === 'Segoe UI' ? 'Calibri' : $t['font'];
        if ($name === 'paper') {
            $t['accent'] = '1D4ED8';
        }
        return $t;
    }
}
