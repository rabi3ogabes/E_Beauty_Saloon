<?php

namespace App\Domain\StampCards\Jobs;

use App\Domain\Messaging\DTOs\OutboundMessage;
use App\Domain\Messaging\MessagingManager;
use App\Domain\StampCards\Models\StampReward;
use App\Domain\Tenancy\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** "Your reward is ready" — WhatsApp, then SMS, with the card link. Never blocks a sale. */
class NotifyRewardUnlocked implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(public int $tenantId, public int $rewardId) {}

    public function handle(TenantContext $context, MessagingManager $messaging): void
    {
        $tenant = Tenant::find($this->tenantId);
        if (! $tenant || ! $tenant->setting('stamp_cards.notify_rewards', true)) {
            return;
        }
        $context->run($tenant, function () use ($messaging, $tenant) {
            $reward = StampReward::with('card.client', 'card.program')->find($this->rewardId);
            $client = $reward?->card?->client;
            if (! $reward || ! $client?->phone || ! $reward->isUsable()) {
                return;
            }
            $locale = in_array($client->locale, ['ar', 'en'], true) ? $client->locale : 'en';
            $url = $reward->card->url();
            $vars = [
                'name' => $client->firstName(), 'salon' => $tenant->name, 'url' => $url,
                'reward' => $reward->getTranslation('label', $locale, false) ?: $reward->getTranslation('label', 'en', false),
                'card' => $reward->card->program->getTranslation('name', $locale, false) ?: $reward->card->program->getTranslation('name', 'en', false),
            ];
            $body = __('stamps.notify.reward_body', $vars, $locale);
            $buttons = [['type' => 'url', 'text' => __('stamps.notify.open_card', [], $locale), 'url' => $url]];
            try {
                $messaging->sendWithFallback(['whatsapp', 'sms'], fn ($ch) => new OutboundMessage(
                    to: $client->phone, body: $ch === 'sms' ? $body."\n".$url : $body, template: $ch === 'whatsapp' ? 'stamp_reward_unlocked' : null,
                    variables: $vars, buttons: $ch === 'whatsapp' ? $buttons : [], locale: $locale, meta: ['type' => 'stamp_reward', 'reward_id' => $reward->id],
                ));
            } catch (\Throwable $e) {
                report($e);
            }
        });
    }
}
