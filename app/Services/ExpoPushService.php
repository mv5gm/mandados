<?php

namespace App\Services;

use App\Models\TokenDispositivo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ExpoPushService
{
    private const EXPO_PUSH_URL = 'https://exp.host/--/api/v2/push/send';

    /**
     * @param  Collection<int, TokenDispositivo>|array<int, TokenDispositivo>  $tokens
     * @param  array<string, mixed>  $data
     */
    public function send(Collection|array $tokens, string $title, string $body, array $data = []): void
    {
        $messages = collect($tokens)
            ->pluck('token')
            ->filter(fn ($token): bool => is_string($token) && $this->isExpoPushToken($token))
            ->unique()
            ->values()
            ->map(fn (string $token): array => [
                'to' => $token,
                'sound' => 'default',
                'title' => $title,
                'body' => $body,
                'data' => $data,
                'priority' => 'high',
                'channelId' => 'default',
            ])
            ->all();

        if ($messages === []) {
            Log::info('Expo push skipped: no valid device tokens.', [
                'title' => $title,
            ]);

            return;
        }

        foreach (array_chunk($messages, 100) as $chunk) {
            try {
                $response = Http::timeout(10)
                    ->acceptJson()
                    ->asJson()
                    ->post(self::EXPO_PUSH_URL, $chunk);

                if (! $response->successful()) {
                    Log::warning('Expo push request failed.', [
                        'status' => $response->status(),
                        'body' => $response->body(),
                    ]);

                    continue;
                }

                $tickets = $response->json('data');
                $this->cleanupInvalidTokens($chunk, $tickets);
                $this->logTicketErrors($chunk, $tickets);

                Log::info('Expo push sent.', [
                    'count' => count($chunk),
                    'title' => $title,
                ]);
            } catch (\Throwable $e) {
                Log::warning('Expo push request exception.', [
                    'message' => $e->getMessage(),
                ]);
            }
        }
    }

    public function isExpoPushToken(string $token): bool
    {
        return str_starts_with($token, 'ExponentPushToken[')
            || str_starts_with($token, 'ExpoPushToken[');
    }

    /**
     * @param  array<int, array<string, mixed>>  $messages
     * @param  mixed  $tickets
     */
    private function cleanupInvalidTokens(array $messages, mixed $tickets): void
    {
        if (! is_array($tickets)) {
            return;
        }

        foreach ($tickets as $index => $ticket) {
            if (! is_array($ticket)) {
                continue;
            }

            $error = $ticket['details']['error'] ?? $ticket['error'] ?? null;
            if ($error !== 'DeviceNotRegistered') {
                continue;
            }

            $token = $messages[$index]['to'] ?? null;
            if (! is_string($token) || $token === '') {
                continue;
            }

            TokenDispositivo::query()->where('token', $token)->delete();
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $messages
     * @param  mixed  $tickets
     */
    private function logTicketErrors(array $messages, mixed $tickets): void
    {
        if (! is_array($tickets)) {
            Log::warning('Expo push response missing tickets.', [
                'tickets' => $tickets,
            ]);

            return;
        }

        foreach ($tickets as $index => $ticket) {
            if (! is_array($ticket)) {
                continue;
            }

            $status = $ticket['status'] ?? null;
            if ($status === 'ok') {
                continue;
            }

            Log::warning('Expo push ticket error.', [
                'token' => $messages[$index]['to'] ?? null,
                'status' => $status,
                'message' => $ticket['message'] ?? null,
                'details' => $ticket['details'] ?? null,
            ]);
        }
    }
}
