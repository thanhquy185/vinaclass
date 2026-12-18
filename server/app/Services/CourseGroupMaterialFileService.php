<?php

namespace App\Services;

use App\Models\CourseGroupMaterial;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use RuntimeException;
use Throwable;

class CourseGroupMaterialFileService
{
    public function storeOnCloudinary(
        UploadedFile $file,
        string $directory,
        string $failureMessage
    ): string
    {
        $credentials = $this->cloudinaryCredentials();
        $extension = Str::lower((string) $file->getClientOriginalExtension());
        $extension = preg_replace('/[^a-z0-9]/', '', $extension) ?: 'bin';
        $publicId = trim($directory, '/') . '/' . Str::uuid() . '.' . $extension;
        $stream = fopen($file->getRealPath(), 'rb');

        if ($stream === false) {
            throw new RuntimeException($failureMessage);
        }

        try {
            $response = Http::withBasicAuth($credentials['api_key'], $credentials['api_secret'])
                ->timeout($credentials['timeout'])
                ->attach(
                    'file',
                    $stream,
                    $file->getClientOriginalName(),
                    ['Content-Type' => $file->getMimeType() ?: 'application/octet-stream']
                )
                ->post($this->cloudinaryEndpoint($credentials, 'raw/upload'), [
                    'public_id' => $publicId,
                    'type' => 'private',
                    'overwrite' => 'false',
                ]);
        } catch (Throwable $exception) {
            Log::error('Course material upload request to Cloudinary failed.', [
                'exception' => $exception,
            ]);
            throw new RuntimeException($failureMessage);
        } finally {
            fclose($stream);
        }

        if (!$response->successful() || !is_string($response->json('public_id'))) {
            Log::error('Cloudinary rejected a course material upload.', [
                'status' => $response->status(),
                'cloudinary_error' => $response->json('error.message'),
                'has_public_id' => is_string($response->json('public_id')),
            ]);
            throw new RuntimeException($failureMessage);
        }

        return $response->json('public_id');
    }

    public function delete(string $disk, string $path): void
    {
        if ($disk === 'cloudinary') {
            $this->deleteFromCloudinary($path);

            return;
        }

        Storage::disk($disk)->delete($path);
    }

    public function download(CourseGroupMaterial $material)
    {
        if ($material->storage_disk === 'cloudinary') {
            return $this->downloadFromCloudinary($material);
        }

        $disk = Storage::disk($material->storage_disk);
        abort_unless($disk->exists($material->storage_path), 404);

        $fileName = basename(str_replace('\\', '/', $material->original_file_name));
        $fileName = preg_replace('/[\x00-\x1F\x7F"\\\\]/u', '_', $fileName) ?: 'material';

        return $disk->download($material->storage_path, $fileName, [
            'Content-Type' => $material->mime_type ?: 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function deleteFromCloudinary(string $publicId): void
    {
        $credentials = $this->cloudinaryCredentials();

        try {
            $response = Http::withBasicAuth($credentials['api_key'], $credentials['api_secret'])
                ->timeout($credentials['timeout'])
                ->post($this->cloudinaryEndpoint($credentials, 'raw/destroy'), [
                    'public_id' => $publicId,
                    'type' => 'private',
                    'invalidate' => true,
                ]);
        } catch (Throwable $exception) {
            throw new RuntimeException('Unable to delete the class material from Cloudinary.');
        }

        $result = $response->json('result');
        if (!$response->successful() || !in_array($result, ['ok', 'not found'], true)) {
            throw new RuntimeException('Unable to delete the class material from Cloudinary.');
        }
    }

    private function downloadFromCloudinary(CourseGroupMaterial $material)
    {
        $credentials = $this->cloudinaryCredentials();
        $publicId = $material->storage_path;
        $format = strtolower(pathinfo($publicId, PATHINFO_EXTENSION));
        abort_if($format === '', 404);

        $timestamp = time();
        $parameters = [
            'attachment' => 'true',
            'expires_at' => $timestamp + 300,
            'format' => $format,
            'public_id' => $publicId,
            'timestamp' => $timestamp,
        ];
        $query = array_merge($parameters, [
            'api_key' => $credentials['api_key'],
            'signature' => $this->signature($parameters, $credentials['api_secret']),
        ]);
        $downloadUrl = $this->cloudinaryEndpoint($credentials, 'raw/download') . '?' . http_build_query($query);

        try {
            $remoteResponse = (new Client(['timeout' => $credentials['timeout']]))
                ->request('GET', $downloadUrl, ['stream' => true]);
        } catch (GuzzleException $exception) {
            throw new RuntimeException('Unable to download the class material from Cloudinary.');
        }

        if ($remoteResponse->getStatusCode() !== 200) {
            abort($remoteResponse->getStatusCode() === 404 ? 404 : 502);
        }

        $stream = $remoteResponse->getBody();
        $fileName = basename(str_replace('\\', '/', $material->original_file_name));
        $fileName = preg_replace('/[\x00-\x1F\x7F"\\\\]/u', '_', $fileName) ?: 'material';

        return response()->streamDownload(static function () use ($stream): void {
            try {
                while (!$stream->eof()) {
                    echo $stream->read(8192);
                    flush();
                }
            } finally {
                $stream->close();
            }
        }, $fileName, [
            'Content-Type' => $material->mime_type ?: 'application/octet-stream',
            'Content-Length' => (string) $material->file_size,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function cloudinaryCredentials(): array
    {
        $cloudName = config('services.cloudinary.cloud_name');
        $apiKey = config('services.cloudinary.api_key');
        $apiSecret = config('services.cloudinary.api_secret');

        if (!is_string($cloudName) || $cloudName === '' || !is_string($apiKey) || $apiKey === '' || !is_string($apiSecret) || $apiSecret === '') {
            throw new RuntimeException(
                'Cloudinary is not configured. Set CLOUDINARY_CLOUD_NAME, CLOUDINARY_API_KEY, and CLOUDINARY_API_SECRET.'
            );
        }

        return [
            'cloud_name' => $cloudName,
            'api_key' => $apiKey,
            'api_secret' => $apiSecret,
            'timeout' => max(10, (int) config('services.cloudinary.timeout', 120)),
        ];
    }

    private function cloudinaryEndpoint(array $credentials, string $path): string
    {
        return 'https://api.cloudinary.com/v1_1/' . rawurlencode($credentials['cloud_name']) . '/' . $path;
    }

    private function signature(array $parameters, string $apiSecret): string
    {
        ksort($parameters);
        $parts = [];
        foreach ($parameters as $key => $value) {
            $parts[] = $key . '=' . $value;
        }

        return sha1(implode('&', $parts) . $apiSecret);
    }
}
