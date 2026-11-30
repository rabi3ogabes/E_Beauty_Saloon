<?php

namespace App\Domain\StampCards\Wallet;

use App\Domain\StampCards\Models\StampProgram;
use App\Domain\StampCards\Support\CardDesign;
use GdImage;
use Illuminate\Support\Facades\Storage;

/** Logo and icon PNGs for the wallet passes, from the card's logo, the salon logo, or an elegant monogram. */
class WalletImages
{
    private const FONT = 'vendor/mpdf/mpdf/ttfonts/DejaVuSansCondensed-Bold.ttf';

    /** The logo fitted inside $w×$h on a transparent background, or null when the salon has no logo. */
    public function logo(StampProgram $program, int $w, int $h): ?string
    {
        $src = $this->source($program);
        if (! $src) {
            return null;
        }
        $img = $this->canvas($w, $h);
        $this->fit($img, $src, 0, 0, $w, $h, 'start');

        return $this->png($img);
    }

    /** A square icon: the logo on the card colour, or the salon's initial. */
    public function icon(StampProgram $program, int $size): string
    {
        $design = CardDesign::normalize((array) $program->design);
        $img = imagecreatetruecolor($size, $size);
        [$r, $g, $b] = $this->rgb($design['background']);
        imagefilledrectangle($img, 0, 0, $size, $size, imagecolorallocate($img, $r, $g, $b));
        if ($src = $this->source($program)) {
            $pad = (int) round($size * 0.14);
            $this->fit($img, $src, $pad, $pad, $size - 2 * $pad, $size - 2 * $pad, 'center');
        } else {
            $this->monogram($img, $size, $design);
        }

        return $this->png($img);
    }

    protected function monogram(GdImage $img, int $size, array $design): void
    {
        $name = trim((string) ($design['wordmark'] ?: (tenant()?->name ?? 'L')));
        $letter = mb_strtoupper(mb_substr(preg_replace('/[^\p{Latin}0-9]/u', '', $name) ?: 'L', 0, 1));
        [$r, $g, $b] = $this->rgb($design['text']);
        $font = base_path(self::FONT);
        $pt = $size * 0.42;
        $box = imagettfbbox($pt, 0, $font, $letter);
        $x = (int) round(($size - ($box[2] - $box[0])) / 2 - $box[0]);
        $y = (int) round(($size - ($box[1] - $box[7])) / 2 - $box[7]);
        imagettftext($img, $pt, 0, $x, $y, imagecolorallocate($img, $r, $g, $b), $font, $letter);
    }

    protected function source(StampProgram $program): ?GdImage
    {
        $design = CardDesign::normalize((array) $program->design);
        $tenant = $program->tenant ?? tenant();
        foreach ([$design['logo'], $tenant?->brand('logo_path')] as $path) {
            if (! $path || ! Storage::disk('public')->exists($path)) {
                continue;
            }
            $img = @imagecreatefromstring((string) Storage::disk('public')->get($path));
            if ($img instanceof GdImage) {
                imagepalettetotruecolor($img);
                imagealphablending($img, true);
                imagesavealpha($img, true);

                return $img;
            }
        }

        return null;
    }

    protected function fit(GdImage $dst, GdImage $src, int $x, int $y, int $w, int $h, string $align): void
    {
        $sw = imagesx($src);
        $sh = imagesy($src);
        $scale = min($w / $sw, $h / $sh);
        $tw = max(1, (int) round($sw * $scale));
        $th = max(1, (int) round($sh * $scale));
        $dx = $align === 'center' ? $x + (int) (($w - $tw) / 2) : $x;
        imagealphablending($dst, true);
        imagecopyresampled($dst, $src, $dx, $y + (int) (($h - $th) / 2), 0, 0, $tw, $th, $sw, $sh);
    }

    protected function canvas(int $w, int $h): GdImage
    {
        $img = imagecreatetruecolor($w, $h);
        imagealphablending($img, false);
        imagesavealpha($img, true);
        imagefilledrectangle($img, 0, 0, $w, $h, imagecolorallocatealpha($img, 0, 0, 0, 127));
        imagealphablending($img, true);

        return $img;
    }

    protected function png(GdImage $img): string
    {
        imagesavealpha($img, true);
        ob_start();
        imagepng($img, null, 6);

        return (string) ob_get_clean();
    }

    /** @return array{int,int,int} */
    public function rgb(string $hex): array
    {
        $hex = ltrim($hex, '#');

        return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    }
}
