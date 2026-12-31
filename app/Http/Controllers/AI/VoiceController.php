<?php

namespace App\Http\Controllers\AI;

use App\Http\Controllers\AppBaseController;
use App\Services\AI\DTO\AICopilotContext;
use App\Services\AI\Providers\AIProviderException;
use App\Services\AI\Voice\VoiceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

class VoiceController extends AppBaseController
{
    public function __construct(private readonly VoiceService $voiceService)
    {
    }

    public function transcribe(Request $request): JsonResponse
    {
        $maxKb = max(256, app(\App\Services\AI\Config\AIConfigurationService::class)->int('ai_voice_max_audio_kb', 'ai.voice.max_audio_kb', 10240, 256));
        $validated = $request->validate([
            'audio' => ['required', 'file', "max:{$maxKb}", 'mimetypes:audio/webm,video/webm,audio/ogg,audio/mpeg,audio/mp3,audio/wav,audio/x-wav,audio/mp4,audio/m4a,audio/x-m4a,audio/aac,audio/flac,application/octet-stream'],
            'language' => ['nullable', 'string', 'in:auto,en,bn'],
        ]);

        $context = AICopilotContext::fromAuthenticatedUser(Auth::user(), $validated['language'] ?? 'auto');

        try {
            $result = $this->voiceService->transcribeUpload(
                $request->file('audio'),
                $context,
                $validated['language'] ?? 'auto'
            );

            return $this->sendResponse($result, 'Voice transcription completed.');
        } catch (AIProviderException $e) {
            return $this->sendError($e->toClientSafeMessage(), $e->httpStatus ?: 503);
        }
    }

    public function synthesize(Request $request): Response|JsonResponse
    {
        $maxChars = max(100, app(\App\Services\AI\Config\AIConfigurationService::class)->int('ai_voice_max_tts_chars', 'ai.voice.max_tts_chars', 1500, 100));
        $validated = $request->validate([
            'text' => ['required', 'string', "max:{$maxChars}"],
            'language' => ['nullable', 'string', 'in:auto,en,bn'],
            'voice' => ['nullable', 'string', 'max:64'],
            'speed' => ['nullable', 'numeric', 'min:0.5', 'max:2.0'],
        ]);

        $context = AICopilotContext::fromAuthenticatedUser(Auth::user(), $validated['language'] ?? 'auto');

        try {
            $result = $this->voiceService->synthesizeSpeech(
                $validated['text'],
                $context,
                $validated['language'] ?? 'auto',
                $validated['voice'] ?? null,
                isset($validated['speed']) ? (float) $validated['speed'] : null,
            );

            return response($result['audio_binary'], 200, [
                'Content-Type' => $result['mime_type'],
                'X-AI-Provider' => $result['provider'],
                'X-AI-Model' => $result['model'],
                'X-AI-Language' => $result['language'],
                'X-AI-Voice' => $result['voice'],
                'X-AI-Speed' => (string) $result['speed'],
                'Cache-Control' => 'no-store',
            ]);
        } catch (AIProviderException $e) {
            return $this->sendError($e->toClientSafeMessage(), $e->httpStatus ?: 503);
        }
    }
}
