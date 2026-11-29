<?php

namespace App\Http\Controllers;

use App\Models\PixelforgeWebhookEvent;
use App\Services\GenerationSyncService;
use App\Services\Pixelforge\WebhookSignatureVerifier;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class PixelforgeWebhookController extends Controller
{
    public function __invoke(
        Request $request,
        WebhookSignatureVerifier $verifier,
        GenerationSyncService $syncService,
    ): Response {
        $rawPayload = $request->getContent();

        try {
            $verifier->verify($rawPayload, $request->header('Pixelforge-Signature'));
        } catch (InvalidArgumentException $exception) {
            abort(400, $exception->getMessage());
        }

        $event = json_decode($rawPayload, true);

        if (! is_array($event) || empty($event['id']) || empty($event['type'])) {
            abort(400, 'Invalid webhook payload.');
        }

        $eventId = (string) $event['id'];
        $eventType = (string) $event['type'];
        $providerObject = is_array($event['data']['object'] ?? null) ? $event['data']['object'] : null;
        $providerGenerationId = isset($providerObject['id']) ? (string) $providerObject['id'] : null;
        $deliveryAttempt = max(1, (int) $request->header('Pixelforge-Delivery-Attempt', 1));

        // Atomic deduplication: insertOrIgnore returns 0 if event_id already exists.
        $inserted = DB::table('pixelforge_webhook_events')->insertOrIgnore([
            'event_id' => $eventId,
            'event_type' => $eventType,
            'pixelforge_generation_id' => $providerGenerationId,
            'delivery_attempt' => $deliveryAttempt,
            'payload' => $rawPayload,
            'received_at' => now('UTC'),
        ]);

        if ($inserted === 0) {
            return response()->noContent();
        }

        if ($eventType !== 'ping' && $providerObject !== null) {
            $syncService->applyProviderPayload($providerObject);
        }

        PixelforgeWebhookEvent::query()
            ->where('event_id', $eventId)
            ->update(['processed_at' => now('UTC')]);

        return response()->noContent();
    }
}
