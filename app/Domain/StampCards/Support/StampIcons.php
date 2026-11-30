<?php

namespace App\Domain\StampCards\Support;

/**
 * The stamp icon library: line icons on a 64×64 grid, drawn with currentColor so one icon serves the filled stamp
 * (stamp colour) and the empty one (faded / tinted). PNG masks for wallet images live in resources/stamp-icons.
 */
class StampIcons
{
    private const S = 'fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"';

    /** @return array<string, array{en: string, ar: string, group: string, svg: string}> */
    public static function all(): array
    {
        $s = self::S;

        return [
            'lady' => ['en' => 'Muse', 'ar' => 'ملهمة', 'group' => 'beauty', 'svg' => "<g $s><path d=\"M31.5 7.5c-9.5 1-15 8.5-15 18.5 0 8-1.5 13.5-6 18.5 4.5.8 7.5 4 8.5 8.5\"/><path d=\"M32.5 7.5c9.5 1 15 8.5 15 18.5 0 8 1.5 13.5 6 18.5-4.5.8-7.5 4-8.5 8.5\"/><path d=\"M32 7.6c-1.5 4-5 7.4-10 8.9\"/><path d=\"M23.5 26c0-7.4 3.8-12.5 8.5-12.5s8.5 5.1 8.5 12.5c0 8.6-3.8 14.5-8.5 14.5s-8.5-5.9-8.5-14.5z\"/><path d=\"M26.4 26.8c1.2 1.1 2.8 1.1 4 0M33.6 26.8c1.2 1.1 2.8 1.1 4 0\"/><path d=\"M32 29.2v4.2c0 .9-.7 1.4-1.5 1.4\"/><path d=\"M30.1 36.8c1.3.7 2.5.7 3.8 0\"/><path d=\"M28.5 40.2v5.3M35.5 40.2v5.3\"/><path d=\"M18 52.5c4.5-3 9-3.2 14-.5s9.5 2.5 14-.5\"/><path d=\"M12.5 58c6.2-3 12.7-3 19.5.4s13.3 3.4 19.5-.4\"/></g>"],
            'flower' => ['en' => 'Flower', 'ar' => 'وردة', 'group' => 'nature', 'svg' => '<g fill="currentColor" fill-opacity=".6"><circle cx="32" cy="20" r="11.5"/><circle cx="44" cy="32" r="11.5"/><circle cx="32" cy="44" r="11.5"/><circle cx="20" cy="32" r="11.5"/></g><path d="M26 26l12 12M38 26L26 38" stroke="currentColor" stroke-width="2.6" stroke-linecap="round"/>'],
            'polish' => ['en' => 'Nail polish', 'ar' => 'طلاء أظافر', 'group' => 'nails', 'svg' => "<g $s><rect x=\"26.5\" y=\"6\" width=\"11\" height=\"16\" rx=\"2\"/><path d=\"M24 22h16v4.5H24z\"/><path d=\"M21 26.5h22a3 3 0 0 1 3 3V52a6 6 0 0 1-6 6H24a6 6 0 0 1-6-6V29.5a3 3 0 0 1 3-3z\"/></g><path d=\"M22.5 33h19v18a3.5 3.5 0 0 1-3.5 3.5H26a3.5 3.5 0 0 1-3.5-3.5z\" fill=\"currentColor\" fill-opacity=\".85\"/><path d=\"M26 36v12\" stroke=\"#fff\" stroke-opacity=\".55\" stroke-width=\"2.2\" stroke-linecap=\"round\"/>"],
            'nail' => ['en' => 'Manicure', 'ar' => 'مانيكير', 'group' => 'nails', 'svg' => "<g $s><path d=\"M21 58V24a11 11 0 0 1 22 0v34\"/><path d=\"M21 46c4 2 8 2 11 2s7 0 11-2\"/></g><path d=\"M25.5 24a6.5 6.5 0 0 1 13 0v11a6.5 6.5 0 0 1-13 0z\" fill=\"currentColor\" fill-opacity=\".85\"/><path d=\"M29 23.5v6\" stroke=\"#fff\" stroke-opacity=\".55\" stroke-width=\"2\" stroke-linecap=\"round\"/>"],
            'dryer' => ['en' => 'Blow-dry', 'ar' => 'سشوار', 'group' => 'hair', 'svg' => "<g $s><path d=\"M9 18.5c0-2.5 2-4.5 4.5-4.5H34a11.5 11.5 0 0 1 0 23H24.5\"/><path d=\"M9 18.5v12.5c0 2.5 2 4.5 4.5 4.5\"/><circle cx=\"34\" cy=\"25.5\" r=\"6\"/><path d=\"M26.5 37l-4.5 15.5h7.5l3.2-12\"/><path d=\"M25.8 52.5c-.4 4 2.4 6 5.4 5.3s4.8 1 4.6 4.2\"/><path d=\"M4 21h3M4 26h3M4 31h3\"/></g>"],
            'lashes' => ['en' => 'Lashes', 'ar' => 'رموش', 'group' => 'beauty', 'svg' => "<g $s><path d=\"M7 36c7-8.5 15.5-13 25-13s18 4.5 25 13c-7 8.5-15.5 13-25 13S14 44.5 7 36z\"/><circle cx=\"32\" cy=\"36\" r=\"7\"/><path d=\"M13 28.5l-3.5-4.5M19.5 24.5L17 19M26 22.2L25 16.5M32 21.5v-6M38 22.2l1-5.7M44.5 24.5L47 19M51 28.5l3.5-4.5\"/></g><circle cx=\"32\" cy=\"36\" r=\"3\" fill=\"currentColor\"/>"],
            'brow' => ['en' => 'Brows', 'ar' => 'حواجب', 'group' => 'beauty', 'svg' => "<g $s><path d=\"M8 38c6-9 15-14 26-14 9 0 16 3.5 22 9\"/><path d=\"M8 38c7-5 15-7.5 24-7.5 9 0 16 2 21 5\"/><path d=\"M15 33.5l2-4M21 30l1.5-4.5M27.5 28l1-4.5M34 27.5l.5-4.5M40 28.5V24M46 30.5l-.5-4.5\"/></g>"],
            'lips' => ['en' => 'Lips', 'ar' => 'شفاه', 'group' => 'beauty', 'svg' => "<g $s><path d=\"M7 33c6.5-1 10.5-10 17-10 4 0 6 3 8 3s4-3 8-3c6.5 0 10.5 9 17 10-6.5 3.5-12.5 14-25 14S13.5 36.5 7 33z\"/><path d=\"M7 33c8.5 1.6 16.5 2 25 2s16.5-.4 25-2\"/></g>"],
            'lipstick' => ['en' => 'Lipstick', 'ar' => 'أحمر شفاه', 'group' => 'beauty', 'svg' => "<g $s><rect x=\"21\" y=\"35\" width=\"22\" height=\"23\" rx=\"2.5\"/><path d=\"M24 27h16v8H24z\"/><path d=\"M21 46h22\"/></g><path d=\"M26 27V16.5L38 8.5V27z\" fill=\"currentColor\" fill-opacity=\".85\"/>"],
            'scissors' => ['en' => 'Haircut', 'ar' => 'قص', 'group' => 'hair', 'svg' => "<g $s><circle cx=\"18\" cy=\"47\" r=\"7.5\"/><circle cx=\"46\" cy=\"47\" r=\"7.5\"/><path d=\"M23.5 41.5L45 8M40.5 41.5L19 8\"/></g><circle cx=\"32\" cy=\"25\" r=\"1.8\" fill=\"currentColor\"/>"],
            'comb' => ['en' => 'Styling', 'ar' => 'تصفيف', 'group' => 'hair', 'svg' => "<g $s><rect x=\"8\" y=\"20\" width=\"48\" height=\"10\" rx=\"3\"/><path d=\"M12 30v16M17 30v16M22 30v16M27 30v16M32 30v16M37 30v16M42 30v16M47 30v16M52 30v16\"/></g>"],
            'brush' => ['en' => 'Makeup', 'ar' => 'مكياج', 'group' => 'beauty', 'svg' => "<g $s><path d=\"M29 58h6l-.8-22h-4.4z\"/><path d=\"M27.5 36h9v-6h-9z\"/></g><path d=\"M27.5 30c-4.5-6-3.5-16.5 4.5-23 8 6.5 9 17 4.5 23z\" fill=\"currentColor\" fill-opacity=\".85\"/>"],
            'mirror' => ['en' => 'Mirror', 'ar' => 'مرآة', 'group' => 'beauty', 'svg' => "<g $s><circle cx=\"32\" cy=\"24\" r=\"15\"/><circle cx=\"32\" cy=\"24\" r=\"10.5\"/><path d=\"M29 39h6v16.5a3 3 0 0 1-6 0z\"/><path d=\"M27 19.5c1.2-2 3-3.2 5-3.5\"/></g>"],
            'perfume' => ['en' => 'Perfume', 'ar' => 'عطر', 'group' => 'luxury', 'svg' => "<g $s><rect x=\"26\" y=\"7\" width=\"12\" height=\"8\" rx=\"1.5\"/><path d=\"M29 15h6v6h-6z\"/><path d=\"M17 21h30a4 4 0 0 1 4 4v24a9 9 0 0 1-9 9H22a9 9 0 0 1-9-9V25a4 4 0 0 1 4-4z\"/><rect x=\"23\" y=\"32\" width=\"18\" height=\"13\" rx=\"1.5\"/></g>"],
            'diamond' => ['en' => 'Diamond', 'ar' => 'ألماسة', 'group' => 'luxury', 'svg' => "<g $s><path d=\"M18 13h28l11 13-25 32L7 26z\"/><path d=\"M7 26h50\"/><path d=\"M24.5 13L20 26l12 32 12-32-4.5-13\"/><path d=\"M32 13l-12 13M32 13l12 13\"/></g>"],
            'crown' => ['en' => 'Crown', 'ar' => 'تاج', 'group' => 'luxury', 'svg' => "<g $s><path d=\"M10 46L8 19l13 11 11-18 11 18 13-11-2 27z\"/><path d=\"M10 53h44\"/></g><g fill=\"currentColor\"><circle cx=\"8\" cy=\"17\" r=\"2.4\"/><circle cx=\"32\" cy=\"10\" r=\"2.4\"/><circle cx=\"56\" cy=\"17\" r=\"2.4\"/></g>"],
            'heart' => ['en' => 'Heart', 'ar' => 'قلب', 'group' => 'luxury', 'svg' => "<path d=\"M32 54.5S8 40.5 8 24.5c0-8 6-13.5 12.5-13.5 5 0 9 3 11.5 8 2.5-5 6.5-8 11.5-8C50 11 56 16.5 56 24.5c0 16-24 30-24 30z\" $s/><path d=\"M18.5 23.5c.5-3 2.5-5 5-5.5\" $s/>"],
            'star' => ['en' => 'Star', 'ar' => 'نجمة', 'group' => 'luxury', 'svg' => "<path d=\"M32 7.5l7.4 15.3 16.6 2.3-12.1 11.6 3 16.6L32 45.4l-14.9 7.9 3-16.6L8 25.1l16.6-2.3z\" $s/>"],
            'sparkle' => ['en' => 'Glow', 'ar' => 'إشراقة', 'group' => 'luxury', 'svg' => "<path d=\"M28 8c1.8 13 5.6 18.6 19 22-13.4 3.4-17.2 9-19 22-1.8-13-5.6-18.6-19-22 13.4-3.4 17.2-9 19-22z\" $s/><path d=\"M48 40c.8 5 2.4 7.2 7 8.5-4.6 1.3-6.2 3.5-7 8.5-.8-5-2.4-7.2-7-8.5 4.6-1.3 6.2-3.5 7-8.5z\" $s/>"],
            'leaf' => ['en' => 'Leaf', 'ar' => 'ورقة', 'group' => 'nature', 'svg' => "<g $s><path d=\"M13 51C13 27 29 12 53 11c0 23-15 40-40 40z\"/><path d=\"M13 51L39 25\"/><path d=\"M24 40h9M30 34h8M35 29h6\"/></g>"],
            'lotus' => ['en' => 'Lotus', 'ar' => 'لوتس', 'group' => 'spa', 'svg' => "<g $s><path d=\"M32 50c-6.5-5.5-9-13.5-9-23 4 2 7 5 9 9 2-4 5-7 9-9 0 9.5-2.5 17.5-9 23z\"/><path d=\"M32 50c-10 .5-19-5-23-14 6.5-1.5 13 .5 17.5 5\"/><path d=\"M32 50c10 .5 19-5 23-14-6.5-1.5-13 .5-17.5 5\"/><path d=\"M14 56h36\"/></g>"],
            'stones' => ['en' => 'Spa stones', 'ar' => 'أحجار سبا', 'group' => 'spa', 'svg' => "<g $s><ellipse cx=\"32\" cy=\"49\" rx=\"19\" ry=\"6.5\"/><ellipse cx=\"32\" cy=\"37\" rx=\"14\" ry=\"5.5\"/><ellipse cx=\"32\" cy=\"26.5\" rx=\"9.5\" ry=\"4.5\"/><path d=\"M32 22c0-6 3.5-10 9-12-1 6-4 10-9 12z\"/></g>"],
            'drop' => ['en' => 'Facial', 'ar' => 'عناية بالبشرة', 'group' => 'spa', 'svg' => "<path d=\"M32 7C24 21 16 29.5 16 40a16 16 0 0 0 32 0C48 29.5 40 21 32 7z\" $s/><path d=\"M24.5 41c.4 4 3 7 6.5 7.8\" $s/>"],
            'crescent' => ['en' => 'Crescent', 'ar' => 'هلال', 'group' => 'luxury', 'svg' => "<path d=\"M40 9A23 23 0 1 0 55 46 19 19 0 0 1 40 9z\" $s/><path d=\"M47 18l1.4 3.6 3.6 1.4-3.6 1.4L47 28l-1.4-3.6-3.6-1.4 3.6-1.4z\" fill=\"currentColor\"/>"],
            'coffee' => ['en' => 'Coffee', 'ar' => 'قهوة', 'group' => 'lifestyle', 'svg' => "<g $s><path d=\"M13 27h31v13a12 12 0 0 1-12 12h-7a12 12 0 0 1-12-12z\"/><path d=\"M44 31h4a6 6 0 0 1 0 12h-5.5\"/><path d=\"M10 57h38\"/><path d=\"M23 9c-3 4 3 6 0 10M31 7c-3 4 3 6 0 10\"/></g>"],
        ];
    }

    public static function has(string $key): bool
    {
        return isset(self::all()[$key]);
    }

    /** Full inline SVG. */
    public static function svg(string $key, string $class = ''): string
    {
        $icon = self::all()[$key] ?? self::all()['star'];

        return '<svg viewBox="0 0 64 64" class="'.e($class).'" aria-hidden="true" focusable="false">'.$icon['svg'].'</svg>';
    }

    /** PNG mask (black on transparent) used to tint stamps in wallet images. */
    public static function maskPath(string $key): string
    {
        return resource_path('stamp-icons/'.(self::has($key) ? $key : 'star').'.png');
    }
}
