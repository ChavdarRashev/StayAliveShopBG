<?php

declare(strict_types=1);

namespace Rashev\SupportDesk\Model;

use Imagick;
use ImagickException;
use ImagickPixel;
use InvalidArgumentException;

/**
 * Checks and prepares uploaded files. The server never trusts the browser: JavaScript may
 * shrink a photo to save traffic, but this class does the whole job again, so a direct
 * HTTP POST gets exactly the same treatment.
 *
 * Images (JPEG, PNG, WebP, HEIC, HEIF):
 *  - the type is read from the BYTES (client MIME type and extension are ignored);
 *  - the pixel count is checked before decoding (decompression bombs);
 *  - the image is ALWAYS decoded and encoded again as JPEG: this removes EXIF/GPS and any
 *    data hidden in the file, and makes a "polyglot" file harmless;
 *  - the EXIF orientation is applied first, the long side is reduced to MAX_IMAGE_DIMENSION
 *    with the proportions kept, and quality is lowered until the result fits
 *    MAX_STORED_IMAGE_SIZE.
 * HEIC/HEIF need the Imagick extension (GD cannot read them); they are first converted to JPEG.
 *
 * PDF: kept as it is (it cannot be re-encoded). The header is checked and files with active
 * content (JavaScript, auto-actions, embedded files) are refused. This is only a first filter:
 * the safety comes from AttachmentResponder_CC, which never shows a PDF inside a page.
 *
 * Every refusal is an InvalidArgumentException whose message is safe to show to the user.
 *
 *     $files = AttachmentProcessor_CC::fromFilesArray_CC($_FILES['attachments'] ?? null);
 *     $processed = AttachmentProcessor_CC::process_CC($files);
 */
final class AttachmentProcessor_CC
{
    public const MAX_ATTACHMENTS = 5;

    /** Largest file the customer may send, before processing. */
    public const MAX_UPLOAD_IMAGE_SIZE = 20 * 1024 * 1024;

    public const MAX_UPLOAD_PDF_SIZE = 10 * 1024 * 1024;

    /** Sum of the sizes of all files of one message, before processing. */
    public const MAX_TOTAL_UPLOAD_SIZE = 100 * 1024 * 1024;

    /** Largest image that is stored (after re-encoding). */
    public const MAX_STORED_IMAGE_SIZE = 2 * 1024 * 1024;

    /** Longest side in pixels of a stored image. */
    public const MAX_IMAGE_DIMENSION = 2500;

    public const JPEG_QUALITY = 85;

    /** Refuses larger images before decoding (width x height). */
    public const MAX_IMAGE_PIXELS = 40_000_000;

    public const NAME_MAX_LENGTH = 100;

    private const MIN_JPEG_QUALITY = 50;

    /** Major brands of HEIC / HEIF files (bytes 8-11 of the file). */
    private const HEIF_BRANDS = ['heic', 'heix', 'hevc', 'hevx', 'heim', 'heis', 'hevm', 'hevs', 'mif1', 'msf1'];

    /** Names that make a PDF active (script, automatic action, embedded file). */
    private const PDF_ACTIVE_PATTERN = '#/(?:JavaScript|JS|Launch|OpenAction|AA|EmbeddedFile|RichMedia|XFA)(?![A-Za-z0-9])#';

    private function __construct()
    {
    }


    /* ============================================================
     * INPUT
     * ============================================================ */

    /**
     * Turns the $_FILES entry of `<input type="file" name="attachments[]" multiple>` into a plain
     * list. Empty slots (no file chosen) are dropped.
     *
     * @return list<array{name: string, tmp_name: string, size: int, error: int}>
     */
    public static function fromFilesArray_CC(mixed $entry): array
    {
        if (!is_array($entry) || !isset($entry['name'])) {
            return [];
        }

        $uploads = [];
        if (is_array($entry['name'])) {
            foreach (array_keys($entry['name']) as $i) {
                $uploads[] = [
                    'name'     => (string) $entry['name'][$i],
                    'tmp_name' => (string) ($entry['tmp_name'][$i] ?? ''),
                    'size'     => (int) ($entry['size'][$i] ?? 0),
                    'error'    => (int) ($entry['error'][$i] ?? UPLOAD_ERR_NO_FILE),
                ];
            }
        } else {
            $uploads[] = [
                'name'     => (string) $entry['name'],
                'tmp_name' => (string) ($entry['tmp_name'] ?? ''),
                'size'     => (int) ($entry['size'] ?? 0),
                'error'    => (int) ($entry['error'] ?? UPLOAD_ERR_NO_FILE),
            ];
        }

        return array_values(array_filter(
            $uploads,
            static fn (array $u): bool => $u['error'] !== UPLOAD_ERR_NO_FILE
        ));
    }

    /**
     * Checks the whole set and returns the files ready to be stored. Nothing is written anywhere.
     *
     * @param list<array{name: string, tmp_name: string, size: int, error: int}> $uploads
     * @return list<ProcessedAttachment_CC>
     * @throws InvalidArgumentException
     */
    public static function process_CC(array $uploads): array
    {
        if (count($uploads) > self::MAX_ATTACHMENTS) {
            throw new InvalidArgumentException('Можете да прикачите до ' . self::MAX_ATTACHMENTS . ' файла към едно съобщение.');
        }

        $total = 0;
        foreach ($uploads as $upload) {
            $total += max(0, $upload['size']);
        }
        if ($total > self::MAX_TOTAL_UPLOAD_SIZE) {
            throw new InvalidArgumentException('Файловете са твърде големи общо.');
        }

        $result = [];
        $seen = [];
        foreach ($uploads as $upload) {
            $label = self::cleanName_CC($upload['name']);

            if ($upload['error'] === UPLOAD_ERR_INI_SIZE || $upload['error'] === UPLOAD_ERR_FORM_SIZE) {
                throw new InvalidArgumentException('Файлът "' . $label . '" е твърде голям.');
            }
            if ($upload['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name'])) {
                throw new InvalidArgumentException('Файлът "' . $label . '" не можа да бъде качен. Опитайте отново.');
            }

            $size = filesize($upload['tmp_name']);
            if ($size === false || $size === 0) {
                throw new InvalidArgumentException('Файлът "' . $label . '" е празен.');
            }
            if ($size > self::MAX_UPLOAD_IMAGE_SIZE) {
                throw new InvalidArgumentException('Файлът "' . $label . '" е твърде голям.');
            }

            $bytes = file_get_contents($upload['tmp_name']);
            if ($bytes === false) {
                throw new InvalidArgumentException('Файлът "' . $label . '" не можа да бъде прочетен.');
            }

            $file = self::processBytes_CC($upload['name'], $bytes);

            // The same file twice in one message is kept once
            if (isset($seen[$file->sha256])) {
                continue;
            }
            $seen[$file->sha256] = true;
            $result[] = $file;
        }

        return $result;
    }

    /**
     * Checks and prepares ONE file given as bytes (no $_FILES, no temporary file).
     *
     * @throws InvalidArgumentException
     */
    public static function processBytes_CC(string $originalName, string $bytes): ProcessedAttachment_CC
    {
        $name = self::cleanName_CC($originalName);

        if ($bytes === '') {
            throw new InvalidArgumentException('Файлът "' . $name . '" е празен.');
        }

        switch (self::detectKind_CC($bytes)) {
            case 'pdf':
                if (strlen($bytes) > self::MAX_UPLOAD_PDF_SIZE) {
                    throw new InvalidArgumentException('PDF файлът "' . $name . '" е твърде голям (лимит ' . (self::MAX_UPLOAD_PDF_SIZE / 1048576) . ' MB).');
                }
                self::assertPdfIsPassive_CC($bytes, $name);

                return new ProcessedAttachment_CC($name, 'application/pdf', $bytes);

            case 'heif':
                $bytes = self::heifToJpeg_CC($bytes, $name);
                break;

            case 'image':
                break;

            default:
                throw new InvalidArgumentException(
                    'Файлът "' . $name . '" не е позволен. Използвайте JPG, PNG, WEBP, HEIC, HEIF или PDF.'
                );
        }

        if (strlen($bytes) > self::MAX_UPLOAD_IMAGE_SIZE) {
            throw new InvalidArgumentException('Файлът "' . $name . '" е твърде голям.');
        }

        $jpeg = self::reencodeImage_CC($bytes, $name);

        return new ProcessedAttachment_CC(
            (preg_replace('/\.[^.\/]{1,10}$/u', '', $name) ?? $name) . '.jpg',
            'image/jpeg',
            $jpeg
        );
    }


    /* ============================================================
     * NAMES
     * ============================================================ */

    /**
     * A name that is safe to SHOW (it is never used as a file name): no path, no control or
     * direction-changing characters, limited length. It must still be escaped on output.
     */
    public static function cleanName_CC(string $name): string
    {
        $name = str_replace('\\', '/', $name);
        $slash = strrpos($name, '/');
        if ($slash !== false) {
            $name = substr($name, $slash + 1);
        }

        $name = preg_replace(
            '/[\x00-\x1F\x7F\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}\x{FEFF}]/u',
            '',
            $name
        ) ?? '';
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '');

        if (mb_strlen($name) > self::NAME_MAX_LENGTH) {
            $name = mb_substr($name, 0, self::NAME_MAX_LENGTH);
        }

        return $name === '' ? 'file' : $name;
    }


    /* ============================================================
     * TYPE DETECTION (from the bytes only)
     * ============================================================ */

    /** @return 'pdf'|'image'|'heif'|null */
    private static function detectKind_CC(string $bytes): ?string
    {
        if (str_contains(substr($bytes, 0, 1024), '%PDF-')) {
            return 'pdf';
        }

        if (str_starts_with($bytes, "\xFF\xD8\xFF")
            || str_starts_with($bytes, "\x89PNG\r\n\x1a\n")
            || (str_starts_with($bytes, 'RIFF') && substr($bytes, 8, 4) === 'WEBP')) {
            return 'image';
        }

        if (substr($bytes, 4, 4) === 'ftyp' && in_array(substr($bytes, 8, 4), self::HEIF_BRANDS, true)) {
            return 'heif';
        }

        return null;
    }

    private static function assertPdfIsPassive_CC(string $bytes, string $name): void
    {
        // A failed regular expression (false) is treated like a hit: refuse when unsure.
        if (preg_match(self::PDF_ACTIVE_PATTERN, $bytes) !== 0) {
            throw new InvalidArgumentException(
                'PDF файлът "' . $name . '" съдържа активно съдържание и не може да бъде приет. Изпратете снимка или обикновен PDF.'
            );
        }
    }


    /* ============================================================
     * IMAGES
     * ============================================================ */

    /**
     * HEIC/HEIF to a JPEG with Imagick (GD cannot read them). Only called after the "ftyp"
     * brand was checked. Resource limits keep one bad file from using the whole server.
     */
    private static function heifToJpeg_CC(string $bytes, string $name): string
    {
        if (!class_exists(Imagick::class)) {
            throw new InvalidArgumentException(
                'Снимки HEIC/HEIF не се поддържат. Изпратете снимката като JPEG.'
            );
        }

        try {
            Imagick::setResourceLimit(Imagick::RESOURCETYPE_MEMORY, 256 * 1024 * 1024);
            Imagick::setResourceLimit(Imagick::RESOURCETYPE_MAP, 512 * 1024 * 1024);
            Imagick::setResourceLimit(Imagick::RESOURCETYPE_AREA, self::MAX_IMAGE_PIXELS);

            $image = new Imagick();
            $image->readImageBlob($bytes);
            $image->setFirstIterator();

            // Same orientation rule as for JPEG: apply it, then forget it
            if (method_exists($image, 'autoOrient')) {
                $image->autoOrient();
            } else {
                $degrees = match ($image->getImageOrientation()) {
                    Imagick::ORIENTATION_BOTTOMRIGHT => 180,
                    Imagick::ORIENTATION_RIGHTTOP    => 90,
                    Imagick::ORIENTATION_LEFTBOTTOM  => 270,
                    default                          => 0,
                };
                if ($degrees !== 0) {
                    $image->rotateImage(new ImagickPixel('white'), $degrees);
                }
            }

            $image->setImageBackgroundColor(new ImagickPixel('white'));
            $flat = $image->mergeImageLayers(Imagick::LAYERMETHOD_FLATTEN);
            $flat->stripImage();
            $flat->setImageFormat('jpeg');
            $flat->setImageCompressionQuality(92);
            $jpeg = $flat->getImageBlob();

            $flat->clear();
            $image->clear();
        } catch (ImagickException) {
            throw new InvalidArgumentException('Снимката "' . $name . '" не можа да бъде прочетена. Изпратете я като JPEG.');
        }

        return $jpeg;
    }

    /**
     * Decodes a JPEG/PNG/WebP with GD and returns a new JPEG: orientation applied, long side
     * reduced to MAX_IMAGE_DIMENSION, no metadata, not larger than MAX_STORED_IMAGE_SIZE.
     */
    private static function reencodeImage_CC(string $bytes, string $name): string
    {
        if (!function_exists('imagecreatefromstring')) {
            throw new InvalidArgumentException('В момента снимките не могат да се обработват на сървъра.');
        }

        $info = @getimagesizefromstring($bytes);
        if ($info === false) {
            throw new InvalidArgumentException('Файлът "' . $name . '" не е валидно изображение.');
        }

        [$width, $height, $type] = $info;
        if ($width < 1 || $height < 1 || $width * $height > self::MAX_IMAGE_PIXELS) {
            throw new InvalidArgumentException('Изображението "' . $name . '" има твърде много пиксели.');
        }
        if (!in_array($type, [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            throw new InvalidArgumentException('Файлът "' . $name . '" не е поддържано изображение.');
        }

        self::allowMemory_CC();

        $source = @imagecreatefromstring($bytes);
        if ($source === false) {
            throw new InvalidArgumentException('Файлът "' . $name . '" не е валидно изображение.');
        }

        if ($type === IMAGETYPE_JPEG) {
            $source = self::applyOrientation_CC($source, self::exifOrientation_CC($bytes));
        }

        $width = imagesx($source);
        $height = imagesy($source);
        $longSide = max($width, $height);
        $scale = $longSide > self::MAX_IMAGE_DIMENSION ? self::MAX_IMAGE_DIMENSION / $longSide : 1.0;

        // A new canvas on a white background: transparency of PNG/WebP becomes white
        $canvas = self::resample_CC($source, max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)));
        unset($source);

        $quality = self::JPEG_QUALITY;
        for ($attempt = 0; $attempt < 12; $attempt++) {
            ob_start();
            $written = imagejpeg($canvas, null, $quality);
            $jpeg = (string) ob_get_clean();

            if (!$written || $jpeg === '') {
                throw new InvalidArgumentException('Изображението "' . $name . '" не можа да бъде обработено.');
            }
            if (strlen($jpeg) <= self::MAX_STORED_IMAGE_SIZE) {
                return $jpeg;
            }

            if ($quality > self::MIN_JPEG_QUALITY) {
                $quality = max(self::MIN_JPEG_QUALITY, $quality - 10);
            } else {
                $canvas = self::resample_CC(
                    $canvas,
                    max(1, (int) round(imagesx($canvas) * 0.85)),
                    max(1, (int) round(imagesy($canvas) * 0.85))
                );
            }
        }

        throw new InvalidArgumentException('Изображението "' . $name . '" е твърде детайлно, за да бъде смалено. Изпратете по-малка снимка.');
    }

    /** Copies $source into a new true-colour image of the given size on a white background. */
    private static function resample_CC(\GdImage $source, int $width, int $height): \GdImage
    {
        $canvas = imagecreatetruecolor($width, $height);
        imagefill($canvas, 0, 0, (int) imagecolorallocate($canvas, 255, 255, 255));
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $width, $height, imagesx($source), imagesy($source));

        return $canvas;
    }

    private static function exifOrientation_CC(string $bytes): int
    {
        if (!function_exists('exif_read_data')) {
            return 1;
        }

        $stream = fopen('php://temp', 'r+b');
        if ($stream === false) {
            return 1;
        }
        fwrite($stream, $bytes);
        rewind($stream);
        $exif = @exif_read_data($stream, 'IFD0');
        fclose($stream);

        return is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;
    }

    /** Rotates/mirrors the image so that it is shown the way the camera held it. */
    private static function applyOrientation_CC(\GdImage $image, int $orientation): \GdImage
    {
        // imagerotate() turns COUNTER-clockwise
        $steps = match ($orientation) {
            2 => [['flip']],
            3 => [['rotate', 180]],
            4 => [['rotate', 180], ['flip']],
            5 => [['rotate', 270], ['flip']],
            6 => [['rotate', 270]],
            7 => [['rotate', 90], ['flip']],
            8 => [['rotate', 90]],
            default => [],
        };

        foreach ($steps as $step) {
            if ($step[0] === 'flip') {
                imageflip($image, IMG_FLIP_HORIZONTAL);
            } else {
                $rotated = imagerotate($image, (float) $step[1], 0);
                if ($rotated !== false) {
                    $image = $rotated;
                }
            }
        }

        return $image;
    }

    /** Raises memory_limit for decoding a large photo (never lowers it). */
    private static function allowMemory_CC(): void
    {
        $limit = trim((string) ini_get('memory_limit'));
        if ($limit === '-1') {
            return;
        }

        $bytes = (int) $limit;
        $unit = strtolower(substr($limit, -1));
        $bytes *= match ($unit) {
            'g' => 1073741824,
            'm' => 1048576,
            'k' => 1024,
            default => 1,
        };

        if ($bytes < 512 * 1048576) {
            @ini_set('memory_limit', '512M');
        }
    }
}
