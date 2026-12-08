<?php

namespace App\Services;

use App\Models\EventInvitationDesign;
use App\Models\Guest;
use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class InvitationRenderer
{
    public function assertAvailable(): void
    {
        if (! extension_loaded('imagick') || ! class_exists('Imagick')) {
            throw new RuntimeException('Invitation rendering requires the PHP Imagick extension and ImageMagick.');
        }

        $probe = new \Imagick;
        $formats = array_map('strtoupper', $probe->queryFormats());
        $configureOptions = $probe->getConfigureOptions();
        $buildDetails = strtolower(implode(' ', array_map(
            static fn (mixed $value): string => is_scalar($value) ? (string) $value : '',
            $configureOptions,
        )));

        if (! in_array('PNG', $formats, true)) {
            throw new RuntimeException('The ImageMagick runtime must support PNG rendering.');
        }

        if (! preg_match('/raqm|pango/', $buildDetails)) {
            throw new RuntimeException('The ImageMagick runtime must be built with Pango/libraqm RTL shaping support.');
        }

        if (! is_file($this->fontPath()) || ! is_readable($this->fontPath())) {
            throw new RuntimeException('The configured Persian invitation font is missing: '.$this->fontPath());
        }
    }

    public function render(EventInvitationDesign $design, Guest $guest, string $outputPath): void
    {
        $this->assertAvailable();

        $configuration = $design->configuration;
        $width = $design->template_width;
        $height = $design->template_height;
        $templatePath = Storage::disk('local')->path($design->template_path);
        $canvas = new \Imagick;

        try {
            $canvas->readImage($templatePath);
            $canvas->setIteratorIndex(0);
            $canvas->setImageFormat('png');
            $canvas->setImagePage(0, 0, 0, 0);

            $this->drawText($canvas, (string) ($guest->first_name ?? ''), $configuration['first_name'], $width, $height);
            $this->drawText($canvas, (string) ($guest->last_name ?? ''), $configuration['last_name'], $width, $height);
            $this->drawQr($canvas, $guest->uuid, $configuration['qr'], $width, $height);

            if ($canvas->getImageWidth() !== $width || $canvas->getImageHeight() !== $height) {
                throw new RuntimeException('Invitation rendering changed the template dimensions.');
            }

            $canvas->setOption('png:compression-level', '9');
            $canvas->setImageFormat('png');
            if (! $canvas->writeImage($outputPath)) {
                throw new RuntimeException('Unable to save the generated invitation image.');
            }
        } catch (Throwable $exception) {
            throw new RuntimeException('Invitation rendering failed: '.$exception->getMessage(), 0, $exception);
        } finally {
            $canvas->clear();
            $canvas->destroy();
        }
    }

    private function drawText(\Imagick $canvas, string $text, array $settings, int $width, int $height): void
    {
        if ($text === '') {
            return;
        }

        $draw = new \ImagickDraw;
        $draw->setFont($this->fontPath());
        $draw->setFontSize((float) $settings['font_size']);
        $draw->setFillColor($settings['color']);
        $draw->setFillOpacity((float) $settings['opacity']);
        $draw->setTextAntialias(true);

        if (method_exists($draw, 'setTextEncoding')) {
            $draw->setTextEncoding('UTF-8');
        }

        if (! method_exists($draw, 'setTextDirection')) {
            throw new RuntimeException('The installed Imagick build does not expose RTL text direction support.');
        }

        $draw->setTextDirection(constant('Imagick::DIRECTION_RIGHT_TO_LEFT'));
        $draw->setTextAlignment(constant('Imagick::ALIGN_CENTER'));
        $canvas->setOption('raqm:language', 'fa');
        $canvas->setOption('raqm:direction', 'rtl');

        $x = (float) $settings['x'] * $width;
        $y = ((float) $settings['y'] * $height) + ((float) $settings['font_size'] * 0.35);
        if (! $canvas->annotateImage($draw, $x, $y, 0, $text)) {
            throw new RuntimeException('Unable to draw a guest name on the invitation.');
        }
        $draw->clear();
        $draw->destroy();
    }

    private function drawQr(\Imagick $canvas, string $uuid, array $settings, int $width, int $height): void
    {
        $targetWidth = max(1, (int) round((float) $settings['width'] * $width));
        $targetHeight = max(1, (int) round((float) $settings['height'] * $height));
        $targetSize = min($targetWidth, $targetHeight);

        $options = new QROptions;
        $options->outputType = QROutputInterface::GDIMAGE_PNG;
        $options->outputBase64 = false;
        $options->imageTransparent = true;
        $options->drawLightModules = false;
        $options->scale = max(1, intdiv($targetSize, 33));

        $qrImage = new \Imagick;
        $qrImage->readImageBlob((new QRCode($options))->render($uuid));
        $qrImage->setImageFormat('png');
        $qrImage->resizeImage($targetSize, $targetSize, constant('Imagick::FILTER_POINT'), 1);

        $x = (int) round((float) $settings['x'] * $width - ($targetSize / 2));
        $y = (int) round((float) $settings['y'] * $height - ($targetSize / 2));
        if (! $canvas->compositeImage($qrImage, constant('Imagick::COMPOSITE_OVER'), $x, $y)) {
            throw new RuntimeException('Unable to place the guest QR code on the invitation.');
        }
        $qrImage->clear();
        $qrImage->destroy();
    }

    private function fontPath(): string
    {
        return (string) config('invitations.font_path');
    }
}
