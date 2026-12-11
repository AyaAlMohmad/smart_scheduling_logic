<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePushSubscriptionRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use NotificationChannels\WebPush\PushSubscription;

class PushSubscriptionController extends Controller
{
    //
    public function store(StorePushSubscriptionRequest $request): JsonResponse
    {
        $data = $request->validated();
        $subscription = PushSubscription::findByEndpoint($data['endpoint']);
        abort_if($subscription && ! $request->user()->ownsPushSubscription($subscription), 409, 'هذا الاشتراك مرتبط بحساب آخر. عطلي إشعاراته أولاً.');
        $request->user()->updatePushSubscription($data['endpoint'], $data['keys']['p256dh'], $data['keys']['auth'], 'aes128gcm');

        return response()->json(['saved' => true]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $data = $request->validate(['endpoint' => ['required', 'string', 'max:1024']]);
        $request->user()->deletePushSubscription($data['endpoint']);

        return response()->json(['deleted' => true]);
    }
}
