<?php

namespace App\Service;

use Cloudinary\Cloudinary;
use Cloudinary\Api\Upload\UploadApi;

/**
 * CloudinaryService — File upload to Cloudinary CDN.
 * Equivalent to services/cloudinaryService.js in the Node app.
 */
class CloudinaryService
{
    private UploadApi $uploadApi;

    public function __construct(string $cloudinaryUrl)
    {
        new Cloudinary(['url' => $cloudinaryUrl]);
        $this->uploadApi = new UploadApi();
    }

    /**
     * Upload a file to Cloudinary.
     *
     * @param string|resource $file File path or resource
     * @param string          $folder Folder in Cloudinary (e.g., 'afyabridge/profiles')
     * @param array           $options Additional upload options
     *
     * @return array{url?: string, publicId?: string, error?: string}
     */
    public function upload($file, string $folder = 'afyabridge', array $options = []): array
    {
        try {
            $result = $this->uploadApi->upload($file, array_merge([
                'folder'      => $folder,
                'resource_type' => 'auto',
            ], $options));

            return [
                'url'      => $result['secure_url'],
                'publicId' => $result['public_id'],
            ];
        } catch (\Throwable $e) {
            return ['error' => 'Upload failed: ' . $e->getMessage()];
        }
    }

    /**
     * Delete a file from Cloudinary by public ID.
     *
     * @param string $publicId
     *
     * @return array{success: bool, error?: string}
     */
    public function delete(string $publicId): array
    {
        try {
            $this->uploadApi->destroy($publicId);
            return ['success' => true];
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }
}
