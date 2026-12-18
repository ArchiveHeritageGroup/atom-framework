<?php

declare(strict_types=1);

namespace AtomExtensions\Services;

use AtomExtensions\Helpers\CultureHelper;

use Illuminate\Database\Capsule\Manager as DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Http\UploadedFile;
use AtomExtensions\Config\DigitalObjectConfig;
use AtomExtensions\Extensions\MetadataExtraction\Handlers\MetadataExtractionHandler;

/**
 * Digital Object Service
 *
 * Comprehensive service for handling digital object uploads, derivatives,
 * and metadata extraction. Uses Laravel Query Builder for all database operations.
 *
 * @author Johan Pieterse <johan@theahg.co.za>
 */
class DigitalObjectService
{
    protected int $referenceMaxWidth;
    protected int $referenceMaxHeight;
    protected int $thumbnailMaxWidth;
    protected int $thumbnailMaxHeight;
    protected string $uploadDir;
    protected array $thumbnailableFormats;
    protected array $webCompatibleFormats;
    protected array $mimeExtensions;
    protected int $jpegQuality;

    public function __construct()
    {
        $this->uploadDir = DigitalObjectConfig::uploadDirectory();
        $this->referenceMaxWidth = DigitalObjectConfig::referenceMaxWidth();
        $this->referenceMaxHeight = DigitalObjectConfig::referenceMaxHeight();
        $this->thumbnailMaxWidth = DigitalObjectConfig::thumbnailMaxWidth();
        $this->thumbnailMaxHeight = DigitalObjectConfig::thumbnailMaxHeight();
        $this->thumbnailableFormats = DigitalObjectConfig::thumbnailableFormats();
        $this->webCompatibleFormats = DigitalObjectConfig::webCompatibleFormats();
        $this->mimeExtensions = DigitalObjectConfig::mimeExtensions();
        $this->jpegQuality = DigitalObjectConfig::jpegQuality();

        // Override from sfConfig if available (backward compatibility)
        if (class_exists('sfConfig')) {
            $refWidth = \sfConfig::get('app_reference_image_maxwidth');
            if ($refWidth) {
                $this->referenceMaxWidth = (int) $refWidth;
            }

            $uploadDir = \sfConfig::get('sf_upload_dir');
            if ($uploadDir) {
                $this->uploadDir = $uploadDir;
            }
        }
    }

    /**
     * Upload a digital object from a file
     */
    public function uploadFromFile(int $objectId, $file, array $options = []): array
    {
        try {
            $object = $this->getInformationObjectById($objectId);
            if (!$object) {
                return $this->error('Information object not found');
            }

            $limitCheck = $this->checkUploadLimits($object);
            if (!$limitCheck['allowed']) {
                return $this->error($limitCheck['message']);
            }

            $existingDO = $this->getDigitalObjectByObjectId($objectId);
            if ($existingDO) {
                if (!($options['replace'] ?? false)) {
                    return $this->error('Object already has a digital object. Use replace option to overwrite.');
                }
                if (!$this->deleteDigitalObject($existingDO->id)) {
                    return $this->error('The existing digital object could not be replaced (its files could not be moved to the trash)');
                }
            }

            if ($file instanceof UploadedFile) {
                $filename = $file->getClientOriginalName();
                $tempPath = $file->getPathname();
                $mimeType = $file->getMimeType();
            } elseif (is_array($file)) {
                $filename = $file['name'] ?? basename($file['tmp_name']);
                $tempPath = $file['tmp_name'];
                $mimeType = $file['type'] ?? mime_content_type($tempPath);

                if (isset($file['error']) && $file['error'] !== UPLOAD_ERR_OK) {
                    return $this->error($this->getUploadErrorMessage($file['error']));
                }
            } else {
                return $this->error('Invalid file input');
            }

            if (!file_exists($tempPath)) {
                return $this->error('Uploaded file not found');
            }

            $contents = file_get_contents($tempPath);
            if ($contents === false) {
                return $this->error('Could not read uploaded file');
            }

            $digitalObject = $this->createDigitalObject($object, $filename, $contents, [
                'usageId' => DigitalObjectConfig::usageMaster(),
                'mimeType' => $mimeType,
                'createDerivatives' => $options['createDerivatives'] ?? true,
                'extractMetadata' => $options['extractMetadata'] ?? DigitalObjectConfig::extractMetadataOnUpload(),
            ]);

            return $this->success('Digital object uploaded successfully', [
                'digital_object_id' => $digitalObject->id,
                'filename' => $filename,
                'mime_type' => $digitalObject->mime_type,
                'byte_size' => $digitalObject->byte_size,
                'checksum' => $digitalObject->checksum,
            ]);

        } catch (\Exception $e) {
            Log::error('DigitalObjectService::uploadFromFile failed: ' . $e->getMessage());
            return $this->error('Upload failed: ' . $e->getMessage());
        }
    }

    /**
     * Import digital object from URL
     */
    public function importFromUrl(int $objectId, string $url, array $options = []): array
    {
        try {
            if (!filter_var($url, FILTER_VALIDATE_URL)) {
                return $this->error('Invalid URL format');
            }

            $object = $this->getInformationObjectById($objectId);
            if (!$object) {
                return $this->error('Information object not found');
            }

            $limitCheck = $this->checkUploadLimits($object);
            if (!$limitCheck['allowed']) {
                return $this->error($limitCheck['message']);
            }

            $existingDO = $this->getDigitalObjectByObjectId($objectId);
            if ($existingDO) {
                if (!($options['replace'] ?? false)) {
                    return $this->error('Object already has a digital object');
                }
                if (!$this->deleteDigitalObject($existingDO->id)) {
                    return $this->error('The existing digital object could not be replaced (its files could not be moved to the trash)');
                }
            }

            $tempFile = tempnam(sys_get_temp_dir(), 'atom_import_');
            $contents = @file_get_contents($url);
            if ($contents === false) {
                return $this->error('Could not download file from URL');
            }
            file_put_contents($tempFile, $contents);

            $filename = basename(parse_url($url, PHP_URL_PATH)) ?: 'imported_file';
            $mimeType = mime_content_type($tempFile);

            $digitalObjectId = $this->insertDigitalObject([
                'object_id' => $objectId,
                'usage_id' => DigitalObjectConfig::usageMaster(),
                'mime_type' => $mimeType,
                'byte_size' => strlen($contents),
                'checksum' => md5($contents),
                'checksum_type' => 'md5',
                'name' => $filename,
                'media_type_id' => $this->determineMediaType($mimeType),
            ]);

            $this->storeDigitalObjectFile($digitalObjectId, $filename, $contents);

            if ($options['createDerivatives'] ?? true) {
                $this->createDerivatives($digitalObjectId, $tempFile, $mimeType);
            }

            $this->updateSearchIndex($objectId);

            @unlink($tempFile);

            return $this->success('Digital object imported from URL', [
                'digital_object_id' => $digitalObjectId,
                'url' => $url,
                'mime_type' => $mimeType,
            ]);

        } catch (\Exception $e) {
            Log::error('DigitalObjectService::importFromUrl failed: ' . $e->getMessage());
            return $this->error('Import failed: ' . $e->getMessage());
        }
    }

    /**
     * Create a digital object with proper file handling
     */
    protected function createDigitalObject(
        object $object,
        string $filename,
        string $contents,
        array $options = []
    ): object {
        $mimeType = $options['mimeType'] ?? mime_content_type('data://text/plain;base64,' . base64_encode($contents));
        $byteSize = strlen($contents);
        $checksum = md5($contents);

        $digitalObjectId = $this->insertDigitalObject([
            'object_id' => $object->id,
            'usage_id' => $options['usageId'] ?? DigitalObjectConfig::usageMaster(),
            'mime_type' => $mimeType,
            'byte_size' => $byteSize,
            'checksum' => $checksum,
            'checksum_type' => 'md5',
            'name' => $filename,
            'media_type_id' => $this->determineMediaType($mimeType),
        ]);

        $this->storeDigitalObjectFile($digitalObjectId, $filename, $contents);

        if ($options['createDerivatives'] ?? true) {
            $tempFile = tempnam(sys_get_temp_dir(), 'atom_');
            file_put_contents($tempFile, $contents);
            $this->createDerivatives($digitalObjectId, $tempFile, $mimeType);
            @unlink($tempFile);
        }

        if ($options['extractMetadata'] ?? true) {
            $this->extractMetadataForObject($digitalObjectId, $object->id);
        }

        $this->updateSearchIndex($object->id);

        return $this->getDigitalObjectById($digitalObjectId);
    }

    /**
     * Insert digital object record
     */
    protected function insertDigitalObject(array $data): int
    {
        $objectId = DB::table('object')->insertGetId([
            'class_name' => DigitalObjectConfig::classDigitalObject(),
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);

        DB::table('digital_object')->insert([
            'id' => $objectId,
            'object_id' => $data['object_id'],
            'usage_id' => $data['usage_id'] ?? DigitalObjectConfig::usageMaster(),
            'mime_type' => $data['mime_type'] ?? null,
            'media_type_id' => $data['media_type_id'] ?? null,
            'name' => $data['name'] ?? '',
            'path' => $data['path'] ?? '',
            'byte_size' => $data['byte_size'] ?? null,
            'checksum' => $data['checksum'] ?? null,
            'checksum_type' => $data['checksum_type'] ?? null,
            'sequence' => $data['sequence'] ?? null,
        ]);

        return $objectId;
    }

    /**
     * Store digital object file to filesystem
     */
    protected function storeDigitalObjectFile(int $digitalObjectId, string $filename, string $contents): string
    {
        $this->assertObjectStoreAvailable();

        $path = $this->generateStoragePath($digitalObjectId);
        $fullPath = $this->uploadDir . '/' . $path;

        if (!is_dir($fullPath) && !mkdir($fullPath, 0755, true) && !is_dir($fullPath)) {
            throw new \RuntimeException(sprintf(
                'Could not create the digital object directory %s. The object store may be unavailable.',
                $fullPath
            ));
        }

        $storedFilename = $digitalObjectId . '_' . $this->sanitizeFilename($filename);
        $fullFilePath = $fullPath . '/' . $storedFilename;

        // file_put_contents returning false was previously ignored, so a failed
        // write updated the database row and reported success - the record then
        // pointed at a file that was never created.
        $written = file_put_contents($fullFilePath, $contents);
        if (false === $written || $written !== strlen($contents)) {
            throw new \RuntimeException(sprintf(
                'Wrote %s of %d bytes to %s. The digital object was NOT stored.',
                false === $written ? 'none' : $written,
                strlen($contents),
                $fullFilePath
            ));
        }
        chmod($fullFilePath, 0644);

        DB::table('digital_object')
            ->where('id', $digitalObjectId)
            ->update(['path' => $path . '/' . $storedFilename]);

        return $fullFilePath;
    }

    /**
     * Refuse to write when the object store is not actually there.
     *
     * Digital objects commonly live on network storage reached through a
     * symlink or an on-demand mount. When that storage is absent the directory
     * can still exist and still be writable, so an upload succeeds, the
     * database row is updated, and the file is lost the moment the storage
     * returns. The write reports success; nothing surfaces until someone opens
     * the record.
     *
     * The check is a sentinel file inside the object store, named by
     * `app_digital_object_store_sentinel` (a path relative to the upload
     * directory). The sentinel lives ON the storage, so its absence means the
     * storage is absent.
     *
     * OPT-IN BY DESIGN. With the setting unconfigured this does nothing, which
     * is correct for installs whose objects sit on ordinary local disk - there
     * is no mount to lose, and a check that cannot fail is only a cost. Guessing
     * instead (comparing device ids, testing for a non-empty directory) would
     * refuse legitimate writes on a fresh install.
     *
     * See issue #313.
     */
    protected function assertObjectStoreAvailable(): void
    {
        self::assertObjectStoreAvailableAt($this->uploadDir);
    }

    /**
     * The same check for code that writes into the object store without going
     * through this service. ahgIngestPlugin's commit copies files straight into
     * uploads/r/, so it bypasses the check above (#313).
     *
     * @throws \RuntimeException when a sentinel is configured and missing
     */
    public static function assertObjectStoreAvailableAt(string $uploadDir): void
    {
        if (!class_exists('sfConfig')) {
            return;
        }

        $sentinel = (string) \sfConfig::get('app_digital_object_store_sentinel', '');
        if ('' === trim($sentinel)) {
            return;
        }

        $path = rtrim($uploadDir, '/') . '/' . ltrim($sentinel, '/');
        clearstatcache(true, $path);

        if (!file_exists($path)) {
            throw new \RuntimeException(sprintf(
                'The digital object store is not available: the sentinel %s is missing. '
                . 'Refusing to write, because a file written now would be lost when the '
                . 'storage returns. Check that the object store is mounted.',
                $path
            ));
        }
    }

    /**
     * Generate storage path for digital object
     */
    protected function generateStoragePath(int $id): string
    {
        $parts = str_split(str_pad((string)$id, 9, '0', STR_PAD_LEFT), 3);
        return implode('/', $parts);
    }

    /**
     * Sanitize filename
     */
    protected function sanitizeFilename(string $filename): string
    {
        return preg_replace('/[^a-z0-9_\.-]/i', '_', $filename);
    }

    /**
     * Determine media type from MIME type
     */
    protected function determineMediaType(string $mimeType): int
    {
        if (strpos($mimeType, 'image/') === 0) {
            return DigitalObjectConfig::mediaImage();
        }
        if (strpos($mimeType, 'audio/') === 0) {
            return DigitalObjectConfig::mediaAudio();
        }
        if (strpos($mimeType, 'video/') === 0) {
            return DigitalObjectConfig::mediaVideo();
        }
        if (strpos($mimeType, 'text/') === 0 || $mimeType === 'application/pdf') {
            return DigitalObjectConfig::mediaText();
        }
        return DigitalObjectConfig::mediaOther();
    }

    /**
     * Create derivatives (reference and thumbnail)
     */
    protected function createDerivatives(int $parentId, string $sourcePath, string $mimeType): void
    {
        if (!in_array($mimeType, $this->thumbnailableFormats)) {
            return;
        }

        try {
            $this->createDerivative(
                $parentId,
                $sourcePath,
                DigitalObjectConfig::usageReference(),
                $this->referenceMaxWidth,
                $this->referenceMaxHeight
            );

            $this->createDerivative(
                $parentId,
                $sourcePath,
                DigitalObjectConfig::usageThumbnail(),
                $this->thumbnailMaxWidth,
                $this->thumbnailMaxHeight
            );

        } catch (\Exception $e) {
            Log::warning('Failed to create derivatives: ' . $e->getMessage());
        }
    }

    /**
     * Create a single derivative
     */
    protected function createDerivative(int $parentId, string $sourcePath, int $usageId, int $maxWidth, int $maxHeight): void
    {
        $imageInfo = @getimagesize($sourcePath);
        if (!$imageInfo) {
            return;
        }

        $srcWidth = $imageInfo[0];
        $srcHeight = $imageInfo[1];

        $ratio = min($maxWidth / $srcWidth, $maxHeight / $srcHeight);
        if ($ratio >= 1) {
            $ratio = 1;
        }
        $newWidth = (int)($srcWidth * $ratio);
        $newHeight = (int)($srcHeight * $ratio);

        $srcImage = $this->createImageFromFile($sourcePath, $imageInfo['mime']);
        if (!$srcImage) {
            return;
        }

        $dstImage = imagecreatetruecolor($newWidth, $newHeight);

        if ($imageInfo['mime'] === 'image/png') {
            imagealphablending($dstImage, false);
            imagesavealpha($dstImage, true);
        }

        imagecopyresampled($dstImage, $srcImage, 0, 0, 0, 0, $newWidth, $newHeight, $srcWidth, $srcHeight);

        $tempFile = tempnam(sys_get_temp_dir(), 'derivative_');
        imagejpeg($dstImage, $tempFile, $this->jpegQuality);

        $contents = file_get_contents($tempFile);

        $derivativeName = ($usageId === DigitalObjectConfig::usageReference() ? 'reference' : 'thumbnail') . '.jpg';

        $derivativeId = $this->insertDigitalObject([
            'object_id' => null,
            'usage_id' => $usageId,
            'mime_type' => 'image/jpeg',
            'byte_size' => strlen($contents),
            'checksum' => md5($contents),
            'checksum_type' => 'md5',
            'name' => $derivativeName,
            'media_type_id' => DigitalObjectConfig::mediaImage(),
        ]);

        DB::table('digital_object')
            ->where('id', $derivativeId)
            ->update(['parent_id' => $parentId]);

        $this->storeDigitalObjectFile($derivativeId, $derivativeName, $contents);

        imagedestroy($srcImage);
        imagedestroy($dstImage);
        @unlink($tempFile);
    }

    /**
     * Create image resource from file
     */
    protected function createImageFromFile(string $path, string $mimeType)
    {
        switch ($mimeType) {
            case 'image/jpeg':
                return @imagecreatefromjpeg($path);
            case 'image/png':
                return @imagecreatefrompng($path);
            case 'image/gif':
                return @imagecreatefromgif($path);
            case 'image/webp':
                return @imagecreatefromwebp($path);
            default:
                return false;
        }
    }

    /**
     * Check upload limits
     */
    public function checkUploadLimits(object $object): array
    {
        if (!$this->isUploadAllowed()) {
            return [
                'allowed' => false,
                'message' => 'Uploads are disabled',
            ];
        }

        if ($this->reachedAppUploadLimit()) {
            $limit = class_exists('sfConfig') ? \sfConfig::get('app_upload_limit', 0) : 0;
            return [
                'allowed' => false,
                'message' => "The maximum disk space of {$limit} GB for uploads has been reached",
            ];
        }

        $repositoryId = $this->getRepositoryIdForObject($object->id);
        if ($repositoryId) {
            $repository = DB::table('repository')
                ->where('id', $repositoryId)
                ->first();

            if ($repository) {
                $repoLimit = $repository->upload_limit ?? -1;

                if ($repoLimit === 0) {
                    $repoName = $this->getRepositoryName($repositoryId);
                    return [
                        'allowed' => false,
                        'message' => "Uploads are disabled for repository: {$repoName}",
                    ];
                }

                if ($repoLimit > 0) {
                    $diskUsage = $this->getRepositoryDiskUsage($repositoryId) / pow(10, 9);
                    if ($diskUsage >= $repoLimit) {
                        $repoName = $this->getRepositoryName($repositoryId);
                        return [
                            'allowed' => false,
                            'message' => "Upload limit of {$repoLimit} GB for {$repoName} has been reached",
                        ];
                    }
                }
            }
        }

        return ['allowed' => true, 'message' => 'OK'];
    }

    /**
     * Check if uploads are allowed globally
     */
    protected function isUploadAllowed(): bool
    {
        if (class_exists('sfConfig')) {
            return 0 !== \sfConfig::get('app_upload_limit', 0);
        }
        return true;
    }

    /**
     * Check if app upload limit reached
     */
    protected function reachedAppUploadLimit(): bool
    {
        $limit = class_exists('sfConfig') ? \sfConfig::get('app_upload_limit', 0) : 0;
        if ($limit <= 0) {
            return false;
        }

        $totalSize = DB::table('digital_object')->sum('byte_size') ?? 0;
        $totalSizeGb = $totalSize / pow(10, 9);

        return $totalSizeGb >= $limit;
    }

    /**
     * Get repository ID for an information object (with inheritance)
     */
    protected function getRepositoryIdForObject(int $objectId): ?int
    {
        $result = DB::table('information_object')
            ->where('id', $objectId)
            ->first();

        if (!$result) {
            return null;
        }

        if ($result->repository_id) {
            return $result->repository_id;
        }

        if ($result->parent_id) {
            return $this->getRepositoryIdForObject($result->parent_id);
        }

        return null;
    }

    /**
     * Get repository name
     */
    protected function getRepositoryName(int $repositoryId): string
    {
        $name = DB::table('actor_i18n')
            ->where('id', $repositoryId)
            ->where('culture', CultureHelper::getCulture())
            ->value('authorized_form_of_name');

        return $name ?? 'Unknown Repository';
    }

    /**
     * Get repository disk usage
     */
    protected function getRepositoryDiskUsage(int $repositoryId): int
    {
        $objectIds = DB::table('information_object')
            ->where('repository_id', $repositoryId)
            ->pluck('id')
            ->all();

        if (empty($objectIds)) {
            return 0;
        }

        return (int) DB::table('digital_object')
            ->whereIn('object_id', $objectIds)
            ->sum('byte_size');
    }

    /**
     * Get maximum upload size in bytes
     */
    public function getMaxUploadSize(): int
    {
        $uploadMax = $this->parseSize(ini_get('upload_max_filesize'));
        $postMax = $this->parseSize(ini_get('post_max_size'));

        return min($uploadMax, $postMax);
    }

    /**
     * Get maximum post size in bytes
     */
    public function getMaxPostSize(): int
    {
        return $this->parseSize(ini_get('post_max_size'));
    }

    /**
     * Parse PHP size string to bytes
     */
    protected function parseSize(string $size): int
    {
        $unit = strtoupper(substr($size, -1));
        $value = (int) $size;

        switch ($unit) {
            case 'G':
                $value *= 1024 * 1024 * 1024;
                break;
            case 'M':
                $value *= 1024 * 1024;
                break;
            case 'K':
                $value *= 1024;
                break;
        }

        return $value;
    }

    /**
     * Format bytes to human readable
     */
    public function formatBytes(int $bytes, int $precision = 2): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];

        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);

        $bytes /= pow(1024, $pow);

        return round($bytes, $precision) . ' ' . $units[$pow];
    }

    /**
     * Get information object by ID
     */
    public function getInformationObjectById(int $id): ?object
    {
        return DB::table('information_object as io')
            ->join('object as o', 'io.id', '=', 'o.id')
            ->leftJoin('information_object_i18n as i18n', function ($join) {
                $join->on('io.id', '=', 'i18n.id')
                    ->where('i18n.culture', '=', CultureHelper::getCulture());
            })
            ->where('io.id', $id)
            ->where('o.class_name', DigitalObjectConfig::classInformationObject())
            ->select(
                'io.id',
                'io.identifier',
                'io.parent_id as parentId',
                'io.repository_id as repositoryId',
                'io.level_of_description_id as levelOfDescriptionId',
                'io.publication_status_id as publicationStatusId',
                'i18n.title',
                'i18n.scope_and_content as scopeAndContent',
                'i18n.physical_characteristics as physicalCharacteristics'
            )
            ->first();
    }

    /**
     * Get digital object by ID
     */
    public function getDigitalObjectById(int $id): ?object
    {
        return DB::table('digital_object')
            ->where('id', $id)
            ->select(
                'id',
                'object_id',
                'usage_id',
                'mime_type',
                'media_type_id',
                'name',
                'path',
                'byte_size',
                'checksum',
                'checksum_type',
                'parent_id'
            )
            ->first();
    }

    /**
     * Get digital object by object ID (information object)
     */
    public function getDigitalObjectByObjectId(int $objectId): ?object
    {
        return DB::table('digital_object')
            ->where('object_id', $objectId)
            ->first();
    }

    /**
     * Extract metadata for object using the handler
     */
    protected function extractMetadataForObject(int $digitalObjectId, int $objectId): void
    {
        try {
            // Use the dedicated metadata extraction handler
            $handler = new MetadataExtractionHandler();
            
            if ($handler->isEnabled()) {
                $result = $handler->extractAndApply($digitalObjectId, $objectId);
                
                if ($result) {
                    Log::info('Metadata extraction completed via handler for DO: ' . $digitalObjectId);
                    return;
                }
            }
            
            // Fallback to basic extraction if handler fails or is disabled
            $this->extractMetadataBasic($digitalObjectId, $objectId);
            
        } catch (\Exception $e) {
            Log::warning('Metadata extraction failed: ' . $e->getMessage());
            // Try basic extraction as fallback
            $this->extractMetadataBasic($digitalObjectId, $objectId);
        }
    }

/**
     * Basic metadata extraction (fallback when handler unavailable)
     */
    protected function extractMetadataBasic(int $digitalObjectId, int $objectId): void
    {
        try {
            $digitalObject = $this->getDigitalObjectById($digitalObjectId);
            if (!$digitalObject || !$digitalObject->path) {
                return;
            }

            $absPath = $this->uploadDir . '/' . $digitalObject->path;
            if (!is_readable($absPath)) {
                Log::warning('Metadata extraction: file not readable: ' . $absPath);
                return;
            }

            $metadata = $this->extractMetadataFromFile($absPath);

            if (empty($metadata)) {
                Log::info('No metadata found in: ' . $absPath);
                return;
            }

            Log::info('Extracted metadata (basic): ' . json_encode(array_keys($metadata)));

            $this->applyMetadataToObject($metadata, $objectId);

        } catch (\Exception $e) {
            Log::warning('Basic metadata extraction failed: ' . $e->getMessage());
        }
    }
	
    /**
     * Apply extracted metadata to information object
     */
    protected function applyMetadataToObject(array $metadata, int $objectId): void
    {
        $ioI18n = DB::table('information_object_i18n')
            ->where('id', $objectId)
            ->where('culture', CultureHelper::getCulture())
            ->first();

        $updates = [];

        if (DigitalObjectConfig::applyMetadataToTitle()) {
            if (empty($ioI18n->title ?? null) && !empty($metadata['title'])) {
                $updates['title'] = $metadata['title'];
            }
        }

        if (DigitalObjectConfig::get('metadata.apply_to_description')) {
            if (empty($ioI18n->scope_and_content ?? null) && !empty($metadata['description'])) {
                $updates['scope_and_content'] = $metadata['description'];
            }
        }

        if (DigitalObjectConfig::get('metadata.apply_gps') && !empty($metadata['gps'])) {
            $existing = $ioI18n->physical_characteristics ?? '';
            $gpsNote = sprintf("GPS: %s, %s", $metadata['gps']['latitude'], $metadata['gps']['longitude']);
            if (strpos($existing, 'GPS:') === false) {
                $updates['physical_characteristics'] = trim($existing . "\n" . $gpsNote);
            }
        }

        $techInfo = $this->formatTechnicalMetadata($metadata);
        if ($techInfo) {
            $existing = $ioI18n->physical_characteristics ?? $updates['physical_characteristics'] ?? '';
            if (strpos($existing, 'Technical:') === false) {
                $updates['physical_characteristics'] = trim($existing . "\n\n--- Technical Metadata ---\n" . $techInfo);
            }
        }

        if (!empty($updates)) {
            DB::table('information_object_i18n')
                ->where('id', $objectId)
                ->where('culture', CultureHelper::getCulture())
                ->update($updates);
            Log::info('Metadata applied to object: ' . $objectId);
        }

        if (DigitalObjectConfig::get('metadata.apply_creator') && !empty($metadata['creator'])) {
            $this->addCreatorEvent($objectId, $metadata['creator']);
        }

        if (DigitalObjectConfig::get('metadata.apply_date') && !empty($metadata['date_created'])) {
            $this->addDateEvent($objectId, $metadata['date_created']);
        }
    }

    /**
     * Extract metadata directly from file
     */
    protected function extractMetadataFromFile(string $filePath): array
    {
        $metadata = [];
        $mimeType = mime_content_type($filePath);

        if (strpos($mimeType, 'image/') === 0) {
            if (function_exists('exif_read_data')) {
                $exif = @exif_read_data($filePath, 'ANY_TAG', true);
                if ($exif !== false) {
                    if (isset($exif['IFD0']['Make'])) {
                        $metadata['camera_make'] = $exif['IFD0']['Make'];
                    }
                    if (isset($exif['IFD0']['Model'])) {
                        $metadata['camera_model'] = $exif['IFD0']['Model'];
                    }

                    if (isset($exif['EXIF']['DateTimeOriginal'])) {
                        $metadata['date_created'] = $exif['EXIF']['DateTimeOriginal'];
                    } elseif (isset($exif['IFD0']['DateTime'])) {
                        $metadata['date_created'] = $exif['IFD0']['DateTime'];
                    }

                    if (isset($exif['GPS']['GPSLatitude'], $exif['GPS']['GPSLongitude'])) {
                        $lat = $this->gpsToDecimal($exif['GPS']['GPSLatitude'], $exif['GPS']['GPSLatitudeRef'] ?? 'N');
                        $lon = $this->gpsToDecimal($exif['GPS']['GPSLongitude'], $exif['GPS']['GPSLongitudeRef'] ?? 'E');
                        if ($lat && $lon) {
                            $metadata['gps'] = ['latitude' => $lat, 'longitude' => $lon];
                        }
                    }

                    if (isset($exif['COMPUTED']['Width'])) {
                        $metadata['width'] = $exif['COMPUTED']['Width'];
                    }
                    if (isset($exif['COMPUTED']['Height'])) {
                        $metadata['height'] = $exif['COMPUTED']['Height'];
                    }

                    if (isset($exif['IFD0']['Artist'])) {
                        $metadata['creator'] = $exif['IFD0']['Artist'];
                    }
                    if (isset($exif['IFD0']['Software'])) {
                        $metadata['software'] = $exif['IFD0']['Software'];
                    }
                    if (isset($exif['EXIF']['ISOSpeedRatings'])) {
                        $metadata['iso'] = $exif['EXIF']['ISOSpeedRatings'];
                    }
                    if (isset($exif['EXIF']['ExposureTime'])) {
                        $metadata['exposure'] = $exif['EXIF']['ExposureTime'];
                    }
                    if (isset($exif['EXIF']['FNumber'])) {
                        $metadata['fnumber'] = $exif['EXIF']['FNumber'];
                    }
                }
            }

            $size = @getimagesize($filePath, $info);
            if (isset($info['APP13'])) {
                $iptc = @iptcparse($info['APP13']);
                if ($iptc) {
                    if (isset($iptc['2#105'][0])) {
                        $metadata['title'] = $iptc['2#105'][0];
                    }
                    if (isset($iptc['2#120'][0])) {
                        $metadata['description'] = $iptc['2#120'][0];
                    }
                    if (isset($iptc['2#080'][0])) {
                        $metadata['creator'] = $iptc['2#080'][0];
                    }
                    if (isset($iptc['2#025'])) {
                        $metadata['keywords'] = $iptc['2#025'];
                    }
                    if (isset($iptc['2#116'][0])) {
                        $metadata['copyright'] = $iptc['2#116'][0];
                    }
                }
            }

            if ($size) {
                $metadata['width'] = $metadata['width'] ?? $size[0];
                $metadata['height'] = $metadata['height'] ?? $size[1];
            }
        }

        if ($mimeType === 'application/pdf') {
            $metadata['format'] = 'PDF';
        }

        return $metadata;
    }

    /**
     * Convert GPS EXIF data to decimal degrees
     */
    protected function gpsToDecimal(array $coordinate, string $ref): ?float
    {
        if (count($coordinate) < 3) {
            return null;
        }

        $degrees = $this->exifRationalToFloat($coordinate[0]);
        $minutes = $this->exifRationalToFloat($coordinate[1]);
        $seconds = $this->exifRationalToFloat($coordinate[2]);

        $decimal = $degrees + ($minutes / 60) + ($seconds / 3600);

        if ($ref === 'S' || $ref === 'W') {
            $decimal *= -1;
        }

        return round($decimal, 6);
    }

    /**
     * Convert EXIF rational number to float
     */
    protected function exifRationalToFloat($value): float
    {
        if (is_string($value) && strpos($value, '/') !== false) {
            $parts = explode('/', $value);
            if (count($parts) === 2 && (float) $parts[1] !== 0.0) {
                return (float) $parts[0] / (float) $parts[1];
            }
        }
        return (float) $value;
    }

    /**
     * Format technical metadata as readable string
     */
    protected function formatTechnicalMetadata(array $metadata): string
    {
        $lines = [];

        if (isset($metadata['camera_make']) || isset($metadata['camera_model'])) {
            $camera = trim(($metadata['camera_make'] ?? '') . ' ' . ($metadata['camera_model'] ?? ''));
            $lines[] = "Camera: {$camera}";
        }

        if (isset($metadata['width']) && isset($metadata['height'])) {
            $lines[] = "Dimensions: {$metadata['width']} x {$metadata['height']} px";
        }

        if (isset($metadata['iso'])) {
            $lines[] = "ISO: {$metadata['iso']}";
        }

        if (isset($metadata['exposure'])) {
            $lines[] = "Exposure: {$metadata['exposure']}";
        }

        if (isset($metadata['fnumber'])) {
            $fn = $this->exifRationalToFloat($metadata['fnumber']);
            $lines[] = "F-Number: f/{$fn}";
        }

        if (isset($metadata['software'])) {
            $lines[] = "Software: {$metadata['software']}";
        }

        return implode("\n", $lines);
    }

    /**
     * Add creator event for information object
     */
    protected function addCreatorEvent(int $objectId, string $creatorName): void
    {
        try {
            // Check if actor already exists
            $actor = DB::table('actor_i18n')
                ->where('authorized_form_of_name', $creatorName)
                ->where('culture', CultureHelper::getCulture())
                ->first();

            if (!$actor) {
                // Create actor
                $actorObjId = DB::table('object')->insertGetId([
                    'class_name' => 'QubitActor',
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);

                DB::table('actor')->insert([
                    'id' => $actorObjId,
                    'parent_id' => \QubitActor::ROOT_ID,
                ]);

                DB::table('actor_i18n')->insert([
                    'id' => $actorObjId,
                    'culture' => CultureHelper::getCulture(),
                    'authorized_form_of_name' => $creatorName,
                ]);

                $actorId = $actorObjId;
            } else {
                $actorId = $actor->id;
            }

            // Check if creation event already exists
            $existingEvent = DB::table('event')
                ->where('object_id', $objectId)
                ->where('actor_id', $actorId)
                ->where('type_id', \QubitTerm::CREATION_ID)
                ->first();

            if (!$existingEvent) {
                $eventObjId = DB::table('object')->insertGetId([
                    'class_name' => 'QubitEvent',
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);

                DB::table('event')->insert([
                    'id' => $eventObjId,
                    'object_id' => $objectId,
                    'actor_id' => $actorId,
                    'type_id' => \QubitTerm::CREATION_ID,
                ]);
            }
        } catch (\Exception $e) {
            Log::warning('Failed to add creator event: ' . $e->getMessage());
        }
    }

    /**
     * Add date event for information object
     */
    protected function addDateEvent(int $objectId, string $dateString): void
    {
        try {
            // Parse EXIF date format (YYYY:MM:DD HH:MM:SS)
            $date = str_replace(':', '-', substr($dateString, 0, 10));

            // Check if a creation event already exists with a date
            $existingEvent = DB::table('event')
                ->where('object_id', $objectId)
                ->where('type_id', \QubitTerm::CREATION_ID)
                ->whereNotNull('start_date')
                ->first();

            if ($existingEvent) {
                return;
            }

            // Find existing creation event without date
            $event = DB::table('event')
                ->where('object_id', $objectId)
                ->where('type_id', \QubitTerm::CREATION_ID)
                ->first();

            if ($event) {
                DB::table('event')
                    ->where('id', $event->id)
                    ->update([
                        'start_date' => $date,
                        'end_date' => $date,
                    ]);

                DB::table('event_i18n')
                    ->updateOrInsert(
                        ['id' => $event->id, 'culture' => CultureHelper::getCulture()],
                        ['date' => $date]
                    );
            } else {
                $eventObjId = DB::table('object')->insertGetId([
                    'class_name' => 'QubitEvent',
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);

                DB::table('event')->insert([
                    'id' => $eventObjId,
                    'object_id' => $objectId,
                    'type_id' => \QubitTerm::CREATION_ID,
                    'start_date' => $date,
                    'end_date' => $date,
                ]);

                DB::table('event_i18n')->insert([
                    'id' => $eventObjId,
                    'culture' => CultureHelper::getCulture(),
                    'date' => $date,
                ]);
            }
        } catch (\Exception $e) {
            Log::warning('Failed to add date event: ' . $e->getMessage());
        }
    }

    /**
     * Get human-readable upload error message
     */
    protected function getUploadErrorMessage(int $errorCode): string
    {
        $messages = [
            UPLOAD_ERR_INI_SIZE => 'The uploaded file exceeds the server limit',
            UPLOAD_ERR_FORM_SIZE => 'The uploaded file exceeds the form limit',
            UPLOAD_ERR_PARTIAL => 'The uploaded file was only partially uploaded',
            UPLOAD_ERR_NO_FILE => 'No file was uploaded',
            UPLOAD_ERR_NO_TMP_DIR => 'Missing temporary folder',
            UPLOAD_ERR_CANT_WRITE => 'Failed to write file to disk',
            UPLOAD_ERR_EXTENSION => 'A PHP extension stopped the file upload',
        ];

        return $messages[$errorCode] ?? 'Unknown upload error';
    }

    /**
     * Return a success response array.
     */
    protected function success(string $message, array $data = []): array
    {
        return [
            'success' => true,
            'message' => $message,
            'data' => $data,
        ];
    }

    /**
     * Return an error response array.
     */
    protected function error(string $message, array $data = []): array
    {
        return [
            'success' => false,
            'message' => $message,
            'data' => $data,
        ];
    }

    /**
     * Update Elasticsearch index for an information object.
     */
    protected function updateSearchIndex(int $objectId): void
    {
        try {
            if (class_exists('QubitSearch') && method_exists('QubitSearch', 'getInstance')) {
                $instance = \QubitSearch::getInstance();
                if ($instance && method_exists($instance, 'update')) {
                    $io = \QubitInformationObject::getById($objectId);
                    if ($io) {
                        $instance->update($io);
                    }
                }
            }
        } catch (\Exception $e) {
            // Search index update is non-critical
        }
    }

    // =========================================================================
    // WRITE OPERATIONS
    // =========================================================================

    /**
     * Delete a digital object and all its derivatives.
     */
    public function deleteDigitalObject(int $id): bool
    {
        try {
            $do = $this->getDigitalObjectById($id);
            if (!$do) {
                return false;
            }

            // #233: with the trash on, the files go there first (a replaced
            // file can be restored); refuse when they cannot be moved.
            if (\AtomExtensions\Services\DigitalObjectTrashService::enabled()
                && null === \AtomExtensions\Services\DigitalObjectTrashService::put($id, $this->uploadDir)) {
                return false;
            }

            // Delete children (derivatives) first
            $children = DB::table('digital_object')
                ->where('parent_id', $id)
                ->pluck('id');

            foreach ($children as $childId) {
                $this->deleteDigitalObjectRecord($childId);
            }

            // Get the parent information object ID before deletion
            $objectId = $do->object_id ?? null;

            // Delete main digital object
            $this->deleteDigitalObjectRecord($id);

            // Update search index for parent
            if ($objectId) {
                $this->updateSearchIndex($objectId);
            }

            return true;
        } catch (\Exception $e) {
            Log::error('DigitalObjectService::deleteDigitalObject failed: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Delete a single digital object record and its files.
     */
    protected function deleteDigitalObjectRecord(int $id): void
    {
        $do = DB::table('digital_object')->where('id', $id)->first();

        // Delete physical file
        if ($do && $do->path) {
            $path = $do->path;
            if (strpos($path, '/uploads/') === 0) {
                $path = substr($path, 9);
            }
            $fullPath = $this->uploadDir . '/' . ltrim($path, '/');
            if (file_exists($fullPath)) {
                @unlink($fullPath);
            }
            // Try to remove empty parent directories
            $dir = dirname($fullPath);
            for ($i = 0; $i < 3; $i++) {
                if (is_dir($dir) && count(scandir($dir)) === 2) {
                    @rmdir($dir);
                    $dir = dirname($dir);
                } else {
                    break;
                }
            }
        }

        // Delete slug
        DB::table('slug')->where('object_id', $id)->delete();

        // Delete properties
        $propIds = DB::table('property')->where('object_id', $id)->pluck('id');
        if ($propIds->isNotEmpty()) {
            DB::table('property_i18n')->whereIn('id', $propIds)->delete();
            DB::table('property')->whereIn('id', $propIds)->delete();
            DB::table('object')->whereIn('id', $propIds)->delete();
        }

        // Delete digital object record
        DB::table('digital_object')->where('id', $id)->delete();

        // Delete base object record
        DB::table('object')->where('id', $id)->delete();
    }

    /**
     * Update digital object metadata.
     */
    public function updateDigitalObject(int $id, array $data): array
    {
        try {
            $do = $this->getDigitalObjectById($id);
            if (!$do) {
                return $this->error('Digital object not found');
            }

            $updateData = [];
            $allowedFields = ['mime_type', 'media_type_id', 'usage_id', 'name'];
            foreach ($allowedFields as $field) {
                if (isset($data[$field])) {
                    $updateData[$field] = $data[$field];
                }
            }

            if (!empty($updateData)) {
                DB::table('digital_object')
                    ->where('id', $id)
                    ->update($updateData);

                DB::table('object')
                    ->where('id', $id)
                    ->update(['updated_at' => date('Y-m-d H:i:s')]);
            }

            if ($do->object_id) {
                $this->updateSearchIndex($do->object_id);
            }

            return $this->success('Digital object updated', ['id' => $id]);
        } catch (\Exception $e) {
            Log::error('DigitalObjectService::updateDigitalObject failed: ' . $e->getMessage());
            return $this->error('Update failed: ' . $e->getMessage());
        }
    }

    /**
     * Replace an existing digital object with a new file.
     */
    public function replaceDigitalObject(int $objectId, $file, array $options = []): array
    {
        $options['replace'] = true;
        return $this->uploadFromFile($objectId, $file, $options);
    }

    /**
     * Regenerate derivatives for an existing digital object.
     */
    public function regenerateDerivatives(int $digitalObjectId): array
    {
        try {
            $do = $this->getDigitalObjectById($digitalObjectId);
            if (!$do) {
                return $this->error('Digital object not found');
            }

            if (!$do->path) {
                return $this->error('Digital object has no file path');
            }

            $fullPath = $this->uploadDir . '/' . ltrim($do->path, '/');
            if (!file_exists($fullPath)) {
                return $this->error('Source file not found: ' . $do->path);
            }

            // Delete existing derivatives
            $existingDerivatives = DB::table('digital_object')
                ->where('parent_id', $digitalObjectId)
                ->pluck('id');

            foreach ($existingDerivatives as $derivId) {
                $this->deleteDigitalObjectRecord($derivId);
            }

            // Create new derivatives
            $this->createDerivatives($digitalObjectId, $fullPath, $do->mime_type);

            return $this->success('Derivatives regenerated', [
                'digital_object_id' => $digitalObjectId,
            ]);
        } catch (\Exception $e) {
            Log::error('DigitalObjectService::regenerateDerivatives failed: ' . $e->getMessage());
            return $this->error('Regeneration failed: ' . $e->getMessage());
        }
    }
}