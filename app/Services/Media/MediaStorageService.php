<?php

namespace App\Services\Media;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class MediaStorageService
{
    private const PREFIX = 'cloudinary:';

    public function store(UploadedFile $file, string $folder): string
    {
        if (! $this->isConfigured()) {
            if (app()->environment('production')) {
                throw new RuntimeException('Le stockage Cloudinary n’est pas correctement configuré.');
            }

            $path = $file->store($folder, 'public');
            if (! is_string($path) || $path === '') {
                throw new RuntimeException('Impossible d’enregistrer le fichier image.');
            }

            return $path;
        }

        $cloud = (string) config('services.cloudinary.cloud_name');
        $key = (string) config('services.cloudinary.api_key');
        $secret = (string) config('services.cloudinary.api_secret');
        $timestamp = time();
        $folder = trim('logeFacile/'.$folder, '/');
        $parameters = [
            'folder' => $folder,
            'public_id' => (string) Str::uuid(),
            'timestamp' => $timestamp,
        ];

        try {
            $response = Http::timeout(60)
                ->attach('file', $file->get(), $file->getClientOriginalName())
                ->post("https://api.cloudinary.com/v1_1/{$cloud}/image/upload", [
                    ...$parameters,
                    'api_key' => $key,
                    'signature' => $this->signature($parameters, $secret),
                ]);
        } catch (ConnectionException $exception) {
            Log::error('Cloudinary upload connection failed.', [
                'folder' => $folder,
                'exception' => $exception->getMessage(),
            ]);
            throw new RuntimeException('Le service d’images est momentanément indisponible.', 0, $exception);
        }

        if (! $response->successful()) {
            Log::error('Cloudinary rejected an image upload.', [
                'folder' => $folder,
                'status' => $response->status(),
                'response' => $response->json('error.message'),
            ]);
            throw new RuntimeException('Cloudinary n’a pas pu enregistrer cette image.');
        }

        $publicId = $response->json('public_id');
        if (! is_string($publicId) || trim($publicId) === '') {
            throw new RuntimeException('Cloudinary a retourné une référence d’image invalide.');
        }

        return self::PREFIX.$publicId;
    }

    public function url(?string $path): ?string
    {
        if (! is_string($path) || trim($path) === '') {
            return null;
        }

        $path = trim($path);
        if (preg_match('~^https?://~i', $path) === 1) {
            return $path;
        }

        if (str_starts_with($path, self::PREFIX)) {
            $cloud = (string) config('services.cloudinary.cloud_name');
            if ($cloud === '') {
                return null;
            }

            $publicId = substr($path, strlen(self::PREFIX));
            $encodedId = str_replace('%2F', '/', rawurlencode($publicId));

            return "https://res.cloudinary.com/{$cloud}/image/upload/f_auto,q_auto/{$encodedId}";
        }

        return Storage::disk('public')->url($path);
    }

    public function exists(?string $path): bool
    {
        if (! is_string($path) || trim($path) === '') {
            return false;
        }

        return str_starts_with($path, self::PREFIX)
            || preg_match('~^https?://~i', $path) === 1
            || Storage::disk('public')->exists($path);
    }

    public function delete(?string $path): bool
    {
        if (! is_string($path) || trim($path) === '') {
            return false;
        }

        if (! str_starts_with($path, self::PREFIX)) {
            return Storage::disk('public')->delete($path);
        }

        if (! $this->isConfigured()) {
            Log::warning('Cannot delete Cloudinary image because credentials are missing.');
            return false;
        }

        $publicId = substr($path, strlen(self::PREFIX));
        $timestamp = time();
        $parameters = ['invalidate' => 'true', 'public_id' => $publicId, 'timestamp' => $timestamp];

        try {
            $response = Http::asForm()
                ->timeout(30)
                ->post(
                    'https://api.cloudinary.com/v1_1/'.config('services.cloudinary.cloud_name').'/image/destroy',
                    [
                        ...$parameters,
                        'api_key' => config('services.cloudinary.api_key'),
                        'signature' => $this->signature($parameters, (string) config('services.cloudinary.api_secret')),
                    ],
                );
        } catch (Throwable $exception) {
            Log::warning('Cloudinary image deletion failed.', [
                'public_id' => $publicId,
                'exception' => $exception->getMessage(),
            ]);
            return false;
        }

        $result = $response->json('result');

        return $response->successful() && in_array($result, ['ok', 'not found'], true);
    }

    private function isConfigured(): bool
    {
        return filled(config('services.cloudinary.cloud_name'))
            && filled(config('services.cloudinary.api_key'))
            && filled(config('services.cloudinary.api_secret'));
    }

    private function signature(array $parameters, string $secret): string
    {
        ksort($parameters);
        $payload = collect($parameters)
            ->map(fn ($value, $key) => $key.'='.$value)
            ->implode('&');

        return sha1($payload.$secret);
    }
}
