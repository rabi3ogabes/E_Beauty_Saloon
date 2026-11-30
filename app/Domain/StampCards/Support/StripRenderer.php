<?php

namespace App\Domain\StampCards\Support;

use App\Domain\StampCards\Models\StampCard;
use App\Domain\StampCards\Models\StampProgram;
use GdImage;
use Illuminate\Support\Facades\Storage;

/**
 * The stamp grid as a PNG, for Apple Wallet's strip image (750×246 @2x) and Google Wallet's hero image (1032×336).
 * Mirrors the HTML card: same layout, frames, empty styles, colours and milestone badges. Drawn 3× larger and
 * downsampled so circles and ovals come out smooth.
 */
class StripRenderer
{
    private const SS = 3; // supersampling

    public function render(StampProgram $program, ?StampCard $card, int $width, int $height, ?int $stamps = null): string
    {
        $design = CardDesign::normalize((array) $program->design);
        $required = max(1, min(StampProgram::MAX_STAMPS, (int) $program->stamps_required));
        $count = $stamps ?? (int) ($card?->stamps ?? 0);
        $rows = CardDesign::rows($design['layout'], $required);
        $milestones = $program->milestoneLabels();

        $W = $width * self::SS;
        $H = $height * self::SS;
        $img = imagecreatetruecolor($W, $H);
        imagealphablending($img, true);
        $bg = $this->rgb($design['background']);
        imagefilledrectangle($img, 0, 0, $W, $H, $this->col($img, $bg));

        $frame = $design['frame'];
        $aspect = $frame === 'oval' ? 0.74 : 1.0;
        $perRow = CardDesign::perRow($design['layout'], $required);
        $nRows = count($rows);
        $gapY = (int) round($H * 0.07);
        $padY = (int) round($H * 0.1);
        $slotH = (int) floor(($H - 2 * $padY - ($nRows - 1) * $gapY) / $nRows);
        $padX = (int) round($W * 0.05);
        $gapX = (int) round($W * 0.035);
        $slotW = (int) min($slotH * $aspect, floor(($W - 2 * $padX - ($perRow - 1) * $gapX) / $perRow));
        $slotH = (int) round($slotW / $aspect);
        $blockH = $nRows * $slotH + ($nRows - 1) * $gapY;
        $y = (int) round(($H - $blockH) / 2);

        $filledImg = $this->photo($design['image']);
        $emptyImg = $design['empty_style'] === 'icon' ? $this->photo($design['empty_image']) : null;

        foreach ($rows as $row) {
            $rowW = count($row) * $slotW + (count($row) - 1) * $gapX;
            $x = (int) round(($W - $rowW) / 2);
            foreach ($row as $n) {
                $this->slot($img, $x, $y, $slotW, $slotH, $n <= $count, $design, $bg, $filledImg, $emptyImg);
                if (isset($milestones[$n])) {
                    $this->badge($img, $x + $slotW, $y, $slotW, $milestones[$n]['en'], $design);
                }
                $x += $slotW + $gapX;
            }
            $y += $slotH + $gapY;
        }

        $out = imagecreatetruecolor($width, $height);
        imagecopyresampled($out, $img, 0, 0, 0, 0, $width, $height, $W, $H);
        ob_start();
        imagepng($out, null, 6);

        return (string) ob_get_clean();
    }

    protected function slot(GdImage $img, int $x, int $y, int $w, int $h, bool $on, array $d, array $bg, ?GdImage $filledImg, ?GdImage $emptyImg): void
    {
        $frame = $d['frame'];
        $style = $d['empty_style'];
        $stampRgb = $this->rgb($d['stamp']);
        $emptyRgb = $this->rgb($d['empty']);
        $line = max(3, (int) round($w * 0.045));
        $radius = match ($frame) {
            'oval', 'circle' => (int) floor(min($w, $h) / 2),
            'square' => (int) round($w * 0.24),
            default => 0,
        };

        if ($on) {
            if ($filledImg) {
                $this->pasteShaped($img, $filledImg, $x, $y, $w, $h, $frame === 'none' ? (int) floor(min($w, $h) / 2) : $radius, $bg);

                return;
            }
            if ($frame !== 'none') {
                $this->ring($img, $x, $y, $w, $h, $radius, $line, $stampRgb, $bg);
            }
            $this->icon($img, $d['icon'], $x, $y, $w, $h, $frame === 'none' ? 1.0 : 0.74, $stampRgb);

            return;
        }

        // Empty stamp
        $faded = $this->mix($emptyRgb, $bg, 0.22);
        switch ($style) {
            case 'solid':
                $this->roundRect($img, $x, $y, $w, $h, $frame === 'none' ? (int) floor(min($w, $h) / 2) : $radius, $emptyRgb);
                break;
            case 'outline':
                $ringRgb = $this->mix($emptyRgb, $bg, $frame === 'none' ? 0.45 : 0.75);
                $this->ring($img, $x, $y, $w, $h, $frame === 'none' ? (int) floor(min($w, $h) / 2) : $radius, $line, $ringRgb, $bg);
                break;
            case 'faded':
                if ($frame !== 'none') {
                    $this->ring($img, $x, $y, $w, $h, $radius, $line, $this->mix($emptyRgb, $bg, 0.25), $bg);
                }
                if ($filledImg) {
                    $this->pasteShaped($img, $filledImg, $x, $y, $w, $h, $frame === 'none' ? (int) floor(min($w, $h) / 2) : $radius, $bg, 0.22);
                } else {
                    $this->icon($img, $d['icon'], $x, $y, $w, $h, $frame === 'none' ? 1.0 : 0.74, $faded);
                }
                break;
            case 'icon':
                if ($frame !== 'none') {
                    $this->ring($img, $x, $y, $w, $h, $radius, $line, $emptyRgb, $bg);
                }
                if ($emptyImg) {
                    $this->pasteShaped($img, $emptyImg, $x, $y, $w, $h, $frame === 'none' ? 0 : $radius, $bg);
                } else {
                    $this->icon($img, $d['empty_icon'] ?? $d['icon'], $x, $y, $w, $h, $frame === 'none' ? 1.0 : 0.74, $emptyRgb);
                }
                break;
            default: // tinted
                if ($frame !== 'none') {
                    $this->ring($img, $x, $y, $w, $h, $radius, $line, $emptyRgb, $bg);
                }
                $this->icon($img, $d['icon'], $x, $y, $w, $h, $frame === 'none' ? 1.0 : 0.74, $emptyRgb);
        }
    }

    /** Tinted icon mask, centred in the slot. */
    protected function icon(GdImage $img, string $key, int $x, int $y, int $w, int $h, float $scale, array $rgb): void
    {
        $path = StampIcons::maskPath($key);
        $mask = is_file($path) ? @imagecreatefrompng($path) : false;
        if (! $mask) {
            return;
        }
        imagesavealpha($mask, true);
        imagefilter($mask, IMG_FILTER_COLORIZE, $rgb[0], $rgb[1], $rgb[2]);
        $size = (int) round(min($w, $h) * $scale);
        imagecopyresampled($img, $mask, $x + (int) round(($w - $size) / 2), $y + (int) round(($h - $size) / 2), 0, 0, $size, $size, imagesx($mask), imagesy($mask));
    }

    /** A frame outline: an outer rounded shape in the line colour with the background punched back in. */
    protected function ring(GdImage $img, int $x, int $y, int $w, int $h, int $r, int $line, array $rgb, array $bg): void
    {
        $this->roundRect($img, $x, $y, $w, $h, $r, $rgb);
        $this->roundRect($img, $x + $line, $y + $line, $w - 2 * $line, $h - 2 * $line, max(0, $r - $line), $bg);
    }

    protected function roundRect(GdImage $img, int $x, int $y, int $w, int $h, int $r, array $rgb): void
    {
        $c = $this->col($img, $rgb);
        $r = min($r, (int) floor(min($w, $h) / 2));
        if ($r <= 0) {
            imagefilledrectangle($img, $x, $y, $x + $w - 1, $y + $h - 1, $c);

            return;
        }
        imagefilledrectangle($img, $x + $r, $y, $x + $w - 1 - $r, $y + $h - 1, $c);
        imagefilledrectangle($img, $x, $y + $r, $x + $w - 1, $y + $h - 1 - $r, $c);
        foreach ([[$x + $r, $y + $r], [$x + $w - 1 - $r, $y + $r], [$x + $r, $y + $h - 1 - $r], [$x + $w - 1 - $r, $y + $h - 1 - $r]] as [$cx, $cy]) {
            imagefilledellipse($img, $cx, $cy, 2 * $r, 2 * $r, $c);
        }
    }

    /** Paste an uploaded image cropped (cover) into a rounded shape; outside the shape keeps the card colour. */
    protected function pasteShaped(GdImage $img, GdImage $src, int $x, int $y, int $w, int $h, int $r, array $bg, float $opacity = 1.0): void
    {
        $tile = imagecreatetruecolor($w, $h);
        $sw = imagesx($src);
        $sh = imagesy($src);
        $k = max($w / $sw, $h / $sh);
        $cw = (int) round($w / $k);
        $ch = (int) round($h / $k);
        imagecopyresampled($tile, $src, 0, 0, (int) (($sw - $cw) / 2), (int) (($sh - $ch) / 2), $w, $h, $cw, $ch);
        $r = min($r, (int) floor(min($w, $h) / 2));
        for ($py = 0; $py < $h; $py++) {
            for ($px = 0; $px < $w; $px++) {
                if ($r > 0 && ! $this->inside($px, $py, $w, $h, $r)) {
                    continue;
                }
                $p = imagecolorat($tile, $px, $py);
                $rgb = [($p >> 16) & 255, ($p >> 8) & 255, $p & 255];
                if ($opacity < 1) {
                    $rgb = $this->mix($rgb, $bg, $opacity);
                }
                imagesetpixel($img, $x + $px, $y + $py, $this->col($img, $rgb));
            }
        }
    }

    protected function inside(int $px, int $py, int $w, int $h, int $r): bool
    {
        $cx = $px < $r ? $r : ($px >= $w - $r ? $w - 1 - $r : $px);
        $cy = $py < $r ? $r : ($py >= $h - $r ? $h - 1 - $r : $py);

        return ($px - $cx) ** 2 + ($py - $cy) ** 2 <= $r * $r;
    }

    /** "50% OFF" pill, tilted, at the slot's top corner. */
    protected function badge(GdImage $img, int $right, int $top, int $slotW, string $text, array $d): void
    {
        $font = base_path('vendor/mpdf/mpdf/ttfonts/DejaVuSansCondensed-Bold.ttf');
        $text = mb_strtoupper($text);
        if (! is_file($font) || preg_match('/\p{Arabic}/u', $text)) {
            return; // GD cannot shape Arabic; the HTML card shows it
        }
        $size = max(8, $slotW * 0.16);
        $box = imagettfbbox($size, 0, $font, $text);
        $tw = abs($box[2] - $box[0]);
        $th = abs($box[7] - $box[1]);
        $pad = (int) round($size * 0.45);
        $pill = imagecreatetruecolor($tw + 2 * $pad, $th + 2 * $pad);
        imagesavealpha($pill, true);
        imagefill($pill, 0, 0, imagecolorallocatealpha($pill, 0, 0, 0, 127));
        $accent = $this->rgb($d['accent']);
        $bgRgb = $this->rgb($d['background']);
        $this->roundRect($pill, 0, 0, $tw + 2 * $pad, $th + 2 * $pad, (int) (($th + 2 * $pad) / 2), $accent);
        imagettftext($pill, $size, 0, $pad, $pad + $th, $this->col($pill, $bgRgb), $font, $text);
        $rot = imagerotate($pill, 14, imagecolorallocatealpha($pill, 0, 0, 0, 127));
        imagesavealpha($rot, true);
        imagecopy($img, $rot, $right - (int) (imagesx($rot) * 0.7), $top - (int) (imagesy($rot) * 0.45), 0, 0, imagesx($rot), imagesy($rot));
    }

    protected function photo(?string $path): ?GdImage
    {
        if (! $path || ! Storage::disk('public')->exists($path)) {
            return null;
        }
        $im = @imagecreatefromstring((string) Storage::disk('public')->get($path));

        return $im ?: null;
    }

    protected function rgb(string $hex): array
    {
        return sscanf($hex, '#%02x%02x%02x');
    }

    protected function mix(array $a, array $b, float $t): array
    {
        return [(int) round($a[0] * $t + $b[0] * (1 - $t)), (int) round($a[1] * $t + $b[1] * (1 - $t)), (int) round($a[2] * $t + $b[2] * (1 - $t))];
    }

    protected function col(GdImage $img, array $rgb): int
    {
        return imagecolorallocate($img, $rgb[0], $rgb[1], $rgb[2]);
    }
}
