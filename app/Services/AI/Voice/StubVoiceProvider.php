<?php

namespace App\Services\AI\Voice;

use App\Services\AI\Contracts\STTProviderInterface;
use App\Services\AI\Contracts\TTSProviderInterface;

class StubVoiceProvider implements STTProviderInterface, TTSProviderInterface
{
    /** @var callable|null */
    private static $sttResponder = null;
    /** @var callable|null */
    private static $ttsResponder = null;

    public static function fakeSttUsing(?callable $responder): void
    {
        self::$sttResponder = $responder;
    }

    public static function fakeTtsUsing(?callable $responder): void
    {
        self::$ttsResponder = $responder;
    }

    public function driver(): string
    {
        return 'stub';
    }

    public function transcribe(string $filePath, string $mimeType, string $language = 'auto', array $options = []): array
    {
        if (self::$sttResponder !== null) {
            return (self::$sttResponder)($filePath, $mimeType, $language, $options);
        }

        $isBangla = $language === 'bn';

        return [
            'text' => $isBangla ? 'আজকের মোট বিক্রি কত?' : 'Summarize today sales report.',
            'language' => $isBangla ? 'bn' : 'en',
            'duration_seconds' => 2.5,
        ];
    }

    public function synthesize(string $text, string $language = 'auto', ?string $voice = null): array
    {
        if (self::$ttsResponder !== null) {
            return (self::$ttsResponder)($text, $language, $voice);
        }

        $resolvedLang = $language === 'auto'
            ? (preg_match('/[\x{0980}-\x{09FF}]/u', $text) === 1 ? 'bn' : 'en')
            : $language;

        // Minimal silent MP3 frame stub for offline testing
        return [
            'audio_binary' => "ID3\x03\x00\x00\x00\x00\x00\x00STUB_AUDIO_{$resolvedLang}",
            'mime_type' => 'audio/mpeg',
            'chars' => mb_strlen($text),
            'language' => $resolvedLang,
        ];
    }
}
