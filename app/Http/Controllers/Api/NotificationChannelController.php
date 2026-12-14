<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PushSubscription;
use App\Services\BrowserPush;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class NotificationChannelController extends Controller
{
    public function configuration(Request $request): JsonResponse
    {
        $url = config('notification_channels.realtime_url');
        $key = config('broadcasting.connections.reverb.key');
        $realtime = config('broadcasting.default') === 'reverb' && filled($key) && filled($url);

        return response()->json([
            'realtime' => $realtime ? ['key' => $key, 'url' => $url, 'channel' => 'private-notifications.'.$request->user()->id] : null,
            'push_public_key' => BrowserPush::enabled() ? config('notification_channels.push.public_key') : null,
        ]);
    }

    public function store(Request $request): Response
    {
        abort_unless(BrowserPush::enabled(), 503, 'Les notifications navigateur sont indisponibles.');
        $data = $request->validate([
            'endpoint' => ['required', 'url:https', 'max:2048'],
            'keys' => ['required', 'array:p256dh,auth'],
            'keys.p256dh' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{87}$/D'],
            'keys.auth' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{22}$/D'],
            'expirationTime' => ['nullable', 'numeric'],
        ]);

        if (! BrowserPush::supportedEndpoint($data['endpoint'])) {
            throw ValidationException::withMessages(['endpoint' => 'Le fournisseur push de ce navigateur est indisponible.']);
        }

        $publicKey = base64_decode(strtr($data['keys']['p256dh'], '-_', '+/'), true);
        if ($publicKey === false || strlen($publicKey) !== 65 || $publicKey[0] !== "\x04") {
            throw ValidationException::withMessages(['keys.p256dh' => 'La clé push est invalide.']);
        }

        DB::transaction(function () use ($data, $request) {
            $userId = $request->user()->id;
            $hash = hash('sha256', $data['endpoint']);
            $values = ['endpoint' => $data['endpoint']] + $data['keys'];
            $subscription = PushSubscription::withTrashed()->firstOrCreate(['endpoint_hash' => $hash], $values + ['user_id' => $userId]);
            $subscription = PushSubscription::withTrashed()->lockForUpdate()->findOrFail($subscription->id);
            abort_unless($subscription->user_id === $userId, 409, 'Cet abonnement est associé à un autre compte.');
            $subscription->fill($values);
            if ($subscription->trashed()) {
                $subscription->restore();
            } else {
                $subscription->save();
            }
        }, attempts: 3);

        return response()->noContent();
    }

    public function status(Request $request, string $hash): JsonResponse
    {
        return response()->json(['active' => PushSubscription::where('user_id', $request->user()->id)
            ->where('endpoint_hash', $hash)->exists()]);
    }

    public function destroy(Request $request, string $hash): Response
    {
        PushSubscription::where('user_id', $request->user()->id)->where('endpoint_hash', $hash)->delete();

        return response()->noContent();
    }
}
