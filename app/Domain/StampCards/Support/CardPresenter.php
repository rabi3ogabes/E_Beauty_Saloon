<?php

namespace App\Domain\StampCards\Support;

use App\Domain\StampCards\Models\StampCard;
use App\Domain\StampCards\Models\StampProgram;
use chillerlan\QRCode\Output\QRMarkupSVG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Illuminate\Support\Facades\Storage;

/**
 * Everything the card view needs, in the viewer's language: the same data drives the public card, the designer
 * preview, the dashboard, the POS and the wallet images, so a card looks the same everywhere.
 */
class CardPresenter
{
    public static function make(StampProgram $program, ?StampCard $card = null, array $sample = [], ?string $locale = null, ?array $designOverride = null): array
    {
        $l = ($locale ?? app()->getLocale()) === 'ar' ? 'ar' : 'en';
        $tenant = $program->tenant ?? tenant();
        $design = CardDesign::normalize($designOverride ?? (array) $program->design);
        $required = max(1, min(StampProgram::MAX_STAMPS, (int) $program->stamps_required));
        $count = $card ? (int) $card->stamps : max(0, min($required, (int) ($sample['stamps'] ?? (int) floor($required * 0.6))));
        $milestones = $program->milestoneLabels();
        $url = fn (?string $p) => $p && Storage::disk('public')->exists($p) ? Storage::disk('public')->url($p) : null;
        $logo = $url($design['logo']) ?? (($p = $tenant?->brand('logo_path')) ? $url($p) : null);

        $rows = array_map(fn (array $row) => array_map(fn (int $n) => [
            'n' => $n,
            'filled' => $n <= $count,
            'milestone' => isset($milestones[$n]) ? $milestones[$n][$l] : null,
            'last' => $n === $required,
        ], $row), CardDesign::rows($design['layout'], $required));

        $ready = $card ? $card->availableRewards()->orderBy('id')->get()->map(fn ($r) => $r->getTranslation('label', $l, false) ?: $r->getTranslation('label', 'en', false))->all() : [];
        $qrPayload = $card ? $card->url() : ($sample['qr'] ?? ($tenant ? $tenant->url('/card/preview') : url('/card/preview')));

        return [
            'design' => $design,
            'l' => $l,
            'dir' => $l === 'ar' ? 'rtl' : 'ltr',
            'logo' => $logo,
            'wordmark' => $design['wordmark'] ?: ($tenant?->name ?? ''),
            'count' => $count,
            'required' => $required,
            'rows' => $rows,
            'perRow' => CardDesign::perRow($design['layout'], $required),
            'labelStamps' => $design['label_stamps'][$l],
            'labelName' => $design['label_name'][$l],
            'name' => $card?->client?->name ?? ($sample['name'] ?? ($l === 'ar' ? 'فاطمة السعدي' : 'Fatima Saoudi')),
            'programName' => $program->getTranslation('name', $l, false) ?: $program->getTranslation('name', 'en', false),
            'reward' => $program->getTranslation('reward', $l, false) ?: $program->getTranslation('reward', 'en', false),
            'ready' => $ready,
            'filledSrc' => $url($design['image']),
            'emptySrc' => $design['empty_style'] === 'icon' ? $url($design['empty_image']) : null,
            'icon' => StampIcons::svg($design['icon'], 'sc-ico'),
            'emptyIcon' => $design['empty_style'] === 'icon' ? StampIcons::svg($design['empty_icon'] ?? $design['icon'], 'sc-ico') : StampIcons::svg($design['icon'], 'sc-ico'),
            'qr' => self::qr($qrPayload),
            'code' => $card?->formattedCode() ?? ($sample['code'] ?? 'K7QM-4XPA'),
            'dark' => CardDesign::isDark($design['background']),
        ];
    }

    public static function qr(string $payload): string
    {
        $options = new QROptions([
            'outputInterface' => QRMarkupSVG::class, 'outputBase64' => false, 'svgAddXmlHeader' => false,
            'addQuietzone' => false, 'connectPaths' => true, 'drawLightModules' => false, 'eccLevel' => 0b01,
        ]);

        return (new QRCode($options))->render($payload);
    }
}
