<?php

/**
 * Bảng màu cho tài liệu và slide do AI tạo.
 *
 * Mỗi theme gồm: màu nền, màu chữ, màu nhấn, gradient và font — dùng chung cho
 * DocxBuilder, PptxBuilder, phần xem trước HTML và canvas JS trong chat.
 *
 * Khoá dùng chung với assets/js/ai-slides.js nên khi thêm theme chỉ cần sửa ở
 * đây là cả 3 nơi (PPTX, trang xem trước, khung chat) đổi theo.
 */
class Theme
{
    /**
     * @return array<string,array>
     *
     * mode    — 'dark' | 'light': quyết định màu lớp phủ trên ảnh nền
     * surface — nền thẻ/card trên slide
     * line    — màu viền/đường kẻ mảnh
     * overlay — lớp phủ giúp chữ đọc được trên ảnh
     */
    public static function all(): array
    {
        return [
            'midnight' => [
                'label'      => 'Midnight',
                'desc'       => 'Xanh navy + teal, phong cách Canva hiện đại',
                'mode'       => 'dark',
                'bg'         => '0E2438',
                'bg2'        => '123A52',
                'surface'    => '17334A',
                'surface2'   => '1E405A',
                'accent'     => '2DD4BF',
                'accent2'    => '38BDF8',
                'accent3'    => 'A78BFA',
                'ink'        => 'FFFFFF',
                'ink_soft'   => 'A9C2D6',
                'line'       => '2A4A63',
                'font'       => 'Segoe UI',
                'font_head'  => 'Segoe UI Semibold',
                'size'       => 11,
                'css_grad'   => 'linear-gradient(135deg,#0E2438 0%,#2DD4BF 130%)',
                'overlay'    => 'rgba(8,24,38,.74)',
            ],
            'aurora' => [
                'label'      => 'Aurora',
                'desc'       => 'Tím xanh hiện đại, hợp bài giảng công nghệ',
                'mode'       => 'dark',
                'bg'         => '0B1020',
                'bg2'        => '1E1B4B',
                'surface'    => '161B33',
                'surface2'   => '1E2545',
                'accent'     => '6366F1',
                'accent2'    => '22D3EE',
                'accent3'    => 'F472B6',
                'ink'        => 'F8FAFC',
                'ink_soft'   => 'A5B4FC',
                'line'       => '2A3358',
                'font'       => 'Segoe UI',
                'font_head'  => 'Segoe UI Semibold',
                'size'       => 11,
                'css_grad'   => 'linear-gradient(135deg,#6366F1 0%,#22D3EE 100%)',
                'overlay'    => 'rgba(9,12,32,.70)',
            ],
            'ocean' => [
                'label'      => 'Ocean',
                'desc'       => 'Xanh biển sâu, sạch và chuyên nghiệp',
                'mode'       => 'dark',
                'bg'         => '071C33',
                'bg2'        => '0C2E4F',
                'surface'    => '10314F',
                'surface2'   => '164068',
                'accent'     => '38BDF8',
                'accent2'    => '818CF8',
                'accent3'    => '34D399',
                'ink'        => 'F0F9FF',
                'ink_soft'   => '9FC4DE',
                'line'       => '1E4468',
                'font'       => 'Segoe UI',
                'font_head'  => 'Segoe UI Semibold',
                'size'       => 11,
                'css_grad'   => 'linear-gradient(135deg,#38BDF8 0%,#818CF8 100%)',
                'overlay'    => 'rgba(5,20,38,.72)',
            ],
            'sunrise' => [
                'label'      => 'Sunrise',
                'desc'       => 'Cam vàng ấm, phù hợp khai giảng, tổng kết',
                'mode'       => 'dark',
                'bg'         => '1A0F0A',
                'bg2'        => '451A03',
                'surface'    => '2A1408',
                'surface2'   => '3A1C0B',
                'accent'     => 'F97316',
                'accent2'    => 'FBBF24',
                'accent3'    => 'FB7185',
                'ink'        => 'FFFBF5',
                'ink_soft'   => 'FDBA74',
                'line'       => '4A2710',
                'font'       => 'Segoe UI',
                'font_head'  => 'Segoe UI Semibold',
                'size'       => 11,
                'css_grad'   => 'linear-gradient(135deg,#F97316 0%,#FBBF24 100%)',
                'overlay'    => 'rgba(26,15,10,.70)',
            ],
            'forest' => [
                'label'      => 'Forest',
                'desc'       => 'Xanh lá dịu, dễ đọc khi chiếu sáng',
                'mode'       => 'dark',
                'bg'         => '06140F',
                'bg2'        => '064E3B',
                'surface'    => '0B241B',
                'surface2'   => '123024',
                'accent'     => '10B981',
                'accent2'    => 'A3E635',
                'accent3'    => '22D3EE',
                'ink'        => 'F0FDF4',
                'ink_soft'   => '6EE7B7',
                'line'       => '17402F',
                'font'       => 'Segoe UI',
                'font_head'  => 'Segoe UI Semibold',
                'size'       => 11,
                'css_grad'   => 'linear-gradient(135deg,#10B981 0%,#A3E635 100%)',
                'overlay'    => 'rgba(6,20,15,.70)',
            ],
            'rose' => [
                'label'      => 'Rose',
                'desc'       => 'Hồng đô thị, hợp bài nói truyền cảm hứng',
                'mode'       => 'dark',
                'bg'         => '1A0714',
                'bg2'        => '4C0519',
                'surface'    => '2A0C1E',
                'surface2'   => '3A1028',
                'accent'     => 'F43F5E',
                'accent2'    => 'FB923C',
                'accent3'    => 'C084FC',
                'ink'        => 'FFF1F2',
                'ink_soft'   => 'FDA4AF',
                'line'       => '4A1226',
                'font'       => 'Segoe UI',
                'font_head'  => 'Segoe UI Semibold',
                'size'       => 11,
                'css_grad'   => 'linear-gradient(135deg,#F43F5E 0%,#FB923C 100%)',
                'overlay'    => 'rgba(26,7,20,.70)',
            ],
            'graphite' => [
                'label'      => 'Graphite',
                'desc'       => 'Xám than + vàng, tối giản kiểu tạp chí',
                'mode'       => 'dark',
                'bg'         => '0B0B0D',
                'bg2'        => '1C1C22',
                'surface'    => '16161B',
                'surface2'   => '22222A',
                'accent'     => 'FACC15',
                'accent2'    => 'F8FAFC',
                'accent3'    => '94A3B8',
                'ink'        => 'FAFAFA',
                'ink_soft'   => 'A1A1AA',
                'line'       => '2C2C36',
                'font'       => 'Segoe UI',
                'font_head'  => 'Segoe UI Semibold',
                'size'       => 11,
                'css_grad'   => 'linear-gradient(135deg,#FACC15 0%,#A3A3A3 100%)',
                'overlay'    => 'rgba(11,11,13,.72)',
            ],
            'canvas' => [
                'label'      => 'Canvas',
                'desc'       => 'Kem ấm + cam đất, đậm chất tạp chí',
                'mode'       => 'light',
                'bg'         => 'FFFBF3',
                'bg2'        => 'FBEEDC',
                'surface'    => 'FFF3E2',
                'surface2'   => 'F7E4CC',
                'accent'     => 'E4572E',
                'accent2'    => '1E7A6B',
                'accent3'    => 'C2410C',
                'ink'        => '1F2937',
                'ink_soft'   => '6B5B4B',
                'line'       => 'E7D8C3',
                'font'       => 'Calibri',
                'font_head'  => 'Calibri Light',
                'size'       => 12,
                'css_grad'   => 'linear-gradient(135deg,#E4572E 0%,#1E7A6B 100%)',
                'overlay'    => 'rgba(255,251,243,.86)',
            ],
            'paper' => [
                'label'      => 'Paper',
                'desc'       => 'Trắng tối giản, an toàn khi in ấn',
                'mode'       => 'light',
                'bg'         => 'FFFFFF',
                'bg2'        => 'F8FAFC',
                'surface'    => 'F1F5F9',
                'surface2'   => 'E2E8F0',
                'accent'     => '2563EB',
                'accent2'    => '0EA5E9',
                'accent3'    => '7C3AED',
                'ink'        => '0F172A',
                'ink_soft'   => '475569',
                'line'       => 'E2E8F0',
                'font'       => 'Calibri',
                'font_head'  => 'Calibri Light',
                'size'       => 12,
                'css_grad'   => 'linear-gradient(135deg,#2563EB 0%,#0EA5E9 100%)',
                'overlay'    => 'rgba(255,255,255,.88)',
            ],
            'sky' => [
                'label'      => 'Sky',
                'desc'       => 'Xanh nhạt thoáng, hợp lớp học màn hình sáng',
                'mode'       => 'light',
                'bg'         => 'F2F8FF',
                'bg2'        => 'E0EFFE',
                'surface'    => 'FFFFFF',
                'surface2'   => 'DBEAFE',
                'accent'     => '0284C7',
                'accent2'    => '0F766E',
                'accent3'    => '6366F1',
                'ink'        => '0C2A44',
                'ink_soft'   => '4A6B85',
                'line'       => 'D5E5F5',
                'font'       => 'Segoe UI',
                'font_head'  => 'Segoe UI Semibold',
                'size'       => 11,
                'css_grad'   => 'linear-gradient(135deg,#0284C7 0%,#0F766E 100%)',
                'overlay'    => 'rgba(242,248,255,.88)',
            ],
        ];
    }

    public static function get(string $name): array
    {
        $all = self::all();
        return $all[$name] ?? $all['midnight'];
    }

    /** Danh sách key để truyền xuống JS. */
    public static function keys(): array
    {
        return array_keys(self::all());
    }

    /** Theme cho tài liệu Word (chữ trên nền trắng nên accent đậm hơn). */
    public static function docx(string $name): array
    {
        $t = self::get($name);
        $t['font'] = $t['font'] === 'Segoe UI' ? 'Calibri' : $t['font'];
        // Word in ra giấy: nền trắng, màu nhấn phải đủ đậm để đọc trên giấy.
        if ($t['mode'] === 'dark') {
            $t['accent']   = '1D4ED8';
            $t['accent2']  = '0F766E';
            $t['ink']      = '0F172A';
            $t['ink_soft'] = '475569';
        }
        return $t;
    }
}
