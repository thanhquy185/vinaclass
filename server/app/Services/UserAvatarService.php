<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class UserAvatarService
{
    public function uploadToCloudinary(UploadedFile $file): string
    {
        $cloudName = config('services.cloudinary.cloud_name');
        $apiKey = config('services.cloudinary.api_key');
        $apiSecret = config('services.cloudinary.api_secret');

        if (!is_string($cloudName) || $cloudName === ''
            || !is_string($apiKey) || $apiKey === ''
            || !is_string($apiSecret) || $apiSecret === '') {
            throw new RuntimeException('Cloudinary is not configured for avatar uploads.');
        }

        $stream = fopen($file->getRealPath(), 'rb');
        if ($stream === false) {
            throw new RuntimeException('Unable to read the uploaded avatar.');
        }

        $endpoint = 'https://api.cloudinary.com/v1_1/'
            . rawurlencode($cloudName)
            . '/image/upload';

        try {
            $response = Http::withBasicAuth($apiKey, $apiSecret)
                ->timeout(max(10, (int) config('services.cloudinary.timeout', 120)))
                ->attach(
                    'file',
                    $stream,
                    $file->getClientOriginalName(),
                    ['Content-Type' => $file->getMimeType() ?: 'application/octet-stream']
                )
                ->post($endpoint, [
                    'folder' => 'vinaclass/user-avatars',
                    'public_id' => (string) Str::uuid(),
                    'overwrite' => 'false',
                ]);
        } catch (Throwable) {
            throw new RuntimeException('Unable to upload the avatar to Cloudinary.');
        } finally {
            fclose($stream);
        }

        $secureUrl = $response->json('secure_url');
        if (!$response->successful()
            || !is_string($secureUrl)
            || !str_starts_with($secureUrl, 'https://res.cloudinary.com/')) {
            throw new RuntimeException('Cloudinary did not return a valid secure avatar URL.');
        }

        return $secureUrl;
    }
}
