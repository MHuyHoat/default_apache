<?php

/**
 * Tiện ích chuỗi: bỏ dấu tiếng Việt, tạo slug.
 */
class Str
{
    /** Bảng chuyển ký tự có dấu → không dấu (chiều đúng: có dấu => ASCII). */
    private const MAP = [
        'a' => 'áàảãạăắằẳẵặâấầẩẫậäåÁÀẢÃẠĂẮẰẲẴẶÂẤẦẨẪẬÄÅ',
        'd' => 'đĐ',
        'e' => 'éèẻẽẹêếềểễệëÉÈẺẼẸÊẾỀỂỄỆË',
        'i' => 'íìỉĩịîïÍÌỈĨỊÎÏ',
        'o' => 'óòỏõọôốồổỗộơớờởỡợöÓÒỎÕỌÔỐỒỔỖỘƠỚỜỞỠỢÖ',
        'u' => 'úùủũụưứừửữựûüÚÙỦŨỤƯỨỪỬỮỰÛÜ',
        'y' => 'ýỳỷỹỵÿÝỲỶỸỴŸ',
    ];

    /** Chuyển "Dạy đệ quy" → "Day de quy". */
    public static function ascii(string $text): string
    {
        return strtr($text, self::reverseMap());
    }

    /** Tạo slug: "Dạy đệ quy cho lớp 8" → "day-de-quy-cho-lop-8". */
    public static function slug(string $text, string $fallback = 'bai-viet'): string
    {
        $slug = mb_strtolower(self::ascii($text), 'UTF-8');
        $slug = preg_replace('/[^a-z0-9]+/', '-', $slug) ?? '';
        $slug = trim($slug, '-');
        return $slug === '' ? $fallback : $slug;
    }

    /** @return array<string,string> map ký tự có dấu => ký tự ASCII */
    private static function reverseMap(): array
    {
        static $map = null;
        if ($map !== null) {
            return $map;
        }
        $map = [];
        foreach (self::MAP as $ascii => $chars) {
            foreach (preg_split('//u', $chars, -1, PREG_SPLIT_NO_EMPTY) as $char) {
                $map[$char] = $ascii;
            }
        }
        return $map;
    }
}
