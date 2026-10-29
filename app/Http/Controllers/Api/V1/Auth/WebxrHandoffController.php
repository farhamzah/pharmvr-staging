<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\Auth\UserResource;
use App\Models\WebxrHandoffToken;
use App\Traits\ApiResponse;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class WebxrHandoffController extends Controller
{
    use ApiResponse;

    private const EXPIRY_SECONDS = 120;

    public function create(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'target_path' => ['sometimes', 'string', 'max:120'],
        ]);

        $user = $request->user();
        $plainToken = Str::random(64);
        $expiresAt = now()->addSeconds(self::EXPIRY_SECONDS);

        WebxrHandoffToken::create([
            'user_id' => $user->id,
            'token_hash' => WebxrHandoffToken::hashPlainToken($plainToken),
            'expires_at' => $expiresAt,
        ]);

        $webxrBaseUrl = rtrim(config('app.webxr_base_url', env('WEBXR_BASE_URL', 'https://xr.pharmvr.cloud')), '/');
        $targetPath = $this->normalizeTargetPath($validated['target_path'] ?? '/lobby');
        $webxrUrl = $webxrBaseUrl . $targetPath . '?handoff_token=' . rawurlencode($plainToken);

        return $this->successResponse([
            'handoff_token' => $plainToken,
            'expires_at' => $expiresAt->toISOString(),
            'webxr_url' => $webxrUrl,
        ], 'WebXR handoff token created.');
    }

    private function normalizeTargetPath(string $targetPath): string
    {
        $path = parse_url($targetPath, PHP_URL_PATH) ?: '/lobby';
        $path = '/' . ltrim($path, '/');

        if ($path === '/lobby' || $path === '/report/production-path') {
            return $path;
        }

        if (preg_match('/^\/scene\/[a-z0-9_-]+$/', $path) === 1) {
            return $path;
        }

        return '/lobby';
    }

    public function exchange(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'handoff_token' => ['required', 'string'],
        ]);

        $tokenHash = WebxrHandoffToken::hashPlainToken($validated['handoff_token']);
        $connection = (new WebxrHandoffToken)->getConnection();

        try {
            return $connection->transaction(function () use ($tokenHash): JsonResponse {
                $handoff = WebxrHandoffToken::query()
                    ->where('token_hash', $tokenHash)
                    ->lockForUpdate()
                    ->first();

                if (!$handoff) {
                    return $this->errorResponse('Invalid WebXR handoff token.', 422);
                }
                if ($handoff->isUsed()) {
                    return $this->errorResponse('WebXR handoff token has already been used.', 422);
                }
                if ($handoff->isExpired()) {
                    return $this->errorResponse('WebXR handoff token has expired.', 422);
                }

                // Hold eligibility stable through issuance on transactional row-locking engines.
                $user = $handoff->user()->lockForUpdate()->with(['profile', 'preferences'])->first();
                if (!$user || !$user->isActive()) {
                    return $this->errorResponse('Invalid WebXR handoff token.', 422);
                }

                // Re-evaluate after any lock wait; stale snapshots cannot authorize consumption.
                $consumedAt = now();
                $consumed = WebxrHandoffToken::query()
                    ->whereKey($handoff->getKey())
                    ->where('token_hash', $tokenHash)
                    ->where('user_id', $user->getKey())
                    ->whereNull('used_at')
                    ->where('expires_at', '>', $consumedAt)
                    ->update(['used_at' => $consumedAt, 'updated_at' => $consumedAt]);

                if ($consumed !== 1) {
                    $current = $handoff->fresh();
                    if ($current && $current->isUsed()) {
                        return $this->errorResponse('WebXR handoff token has already been used.', 422);
                    }
                    if ($current && $current->expires_at->lessThanOrEqualTo($consumedAt)) {
                        return $this->errorResponse('WebXR handoff token has expired.', 422);
                    }
                    return $this->errorResponse('Invalid WebXR handoff token.', 422);
                }

                $accessToken = $user->createToken('webxr-session');
                // A cancelled Eloquent insert may return an unsaved model without throwing.
                if (!$accessToken->accessToken->exists || !$accessToken->accessToken->getKey()) {
                    throw new \RuntimeException('WebXR bearer persistence failed.');
                }

                return $this->successResponse([
                    'token' => $accessToken->plainTextToken,
                    'token_type' => 'Bearer',
                    'user' => new UserResource($user),
                ], 'WebXR handoff token exchanged.');
            });
        } catch (\PDOException $exception) {
            // Preserve error handling without exposing SQL bindings or driver PII.
            throw new QueryException($connection->getName(), 'WebXR handoff exchange', [],
                new \RuntimeException('WebXR handoff database operation failed.'));
        }
    }
}
