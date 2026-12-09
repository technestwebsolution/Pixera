<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Http\Controllers;

use App\Modules\MediaAndGalleries\Exceptions\MediaStorageAuthorizationException;
use App\Modules\MediaAndGalleries\Services\GoogleDrive\GoogleDriveChannelService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class GoogleDriveWebhookController
{
    public function receive(Request $request, GoogleDriveChannelService $channels): JsonResponse
    {
        if (config('media.google_drive.enabled') !== true || config('media.google_drive.webhook_enabled') !== true) {
            return response()->json(['message' => 'Google Drive webhook receiver is disabled.'], 503);
        }

        $rawMsgNum = $request->header('X-Goog-Message-Number');
        $messageNumber = is_string($rawMsgNum) && ctype_digit(trim($rawMsgNum)) ? (int) trim($rawMsgNum) : null;

        try {
            $result = $channels->handleWebhookNotification([
                'channel_id' => (string) $request->header('X-Goog-Channel-ID', ''),
                'channel_secret' => (string) $request->header('X-Goog-Channel-Token', ''),
                'resource_id' => (string) $request->header('X-Goog-Resource-ID', ''),
                'resource_state' => (string) $request->header('X-Goog-Resource-State', ''),
                'message_number' => $messageNumber,
            ]);

            return response()->json(['data' => $result], 202);
        } catch (MediaStorageAuthorizationException $e) {
            $status = match ($e->errorCode) {
                'webhook_disabled' => 503,
                'invalid_channel_credential', 'unknown_channel' => 401,
                'invalid_webhook_headers' => 400,
                default => 403,
            };

            return response()->json(['message' => $e->getMessage(), 'code' => $e->errorCode], $status);
        }
    }
}
