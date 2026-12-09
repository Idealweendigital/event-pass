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

        if (! in_array('PANGO', $formats, true) || ! preg_match('/pango/', $buildDetails)) {
            throw new RuntimeException('The ImageMagick runtime must be built with Pango RTL shaping support.');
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

            if ($configuration['full_name']['enabled'] ?? false) {
                $name = trim((string) ($guest->first_name ?? '').' '.(string) ($guest->last_name ?? ''));
                $genderSettings = $configuration['full_name']['gender_enabled'] ?? false;
                $prefix = $genderSettings
                    ? ($guest->gender === 'male' ? ($configuration['full_name']['male_prefix'] ?? '') : ($guest->gender === 'female' ? ($configuration['full_name']['female_prefix'] ?? '') : ''))
                    : ($configuration['full_name']['prefix'] ?? '');
                $suffix = $genderSettings
                    ? ($guest->gender === 'male' ? ($configuration['full_name']['male_suffix'] ?? '') : ($guest->gender === 'female' ? ($configuration['full_name']['female_suffix'] ?? '') : ''))
                    : ($configuration['full_name']['suffix'] ?? '');
                $text = trim(implode(' ', array_filter([$prefix, $name, $suffix], static fn (string $part): bool => $part !== '')));

                $this->drawText($canvas, $text, $configuration['full_name'], $width, $height);
            } else {
                $this->drawText($canvas, (string) ($guest->first_name ?? ''), $configuration['first_name'], $width, $height);
                $this->drawText($canvas, (string) ($guest->last_name ?? ''), $configuration['last_name'], $width, $height);
            }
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

        $fontDescription = htmlspecialchars(
            trim((string) ($settings['font_family'] ?? 'Vazirmatn').' '.number_format((float) $settings['font_size'], 2, '.', '')),
            ENT_QUOTES | ENT_XML1,
            'UTF-8',
        );
        $color = (new \ImagickPixel($settings['color']))->getColor(true);
        $foreground = sprintf(
            '#%02X%02X%02X',
            (int) round($color['r'] * 255),
            (int) round($color['g'] * 255),
            (int) round($color['b'] * 255),
        );
        $opacity = (int) round(max(0, min(1, (float) $settings['opacity'])) * 65535);
        $markup = sprintf(
            '<span font_desc="%s" foreground="%s" alpha="%d" lang="fa">%s</span>',
            $fontDescription,
            $foreground,
            $opacity,
            htmlspecialchars($text, ENT_QUOTES | ENT_XML1, 'UTF-8'),
        );

        $textImage = new \Imagick;

        try {
            $resolution = $canvas->getImageResolution();
            $textImage->setResolution($resolution['x'] ?: 72, $resolution['y'] ?: 72);
            $textImage->setBackgroundColor(new \ImagickPixel('transparent'));
            $textImage->setOption('direction', 'right-to-left');
            $textImage->setOption('pango:language', 'fa');
            $textImage->setOption('pango:auto-dir', 'true');
            $textImage->setOption('pango:align', 'right');
            $textImage->readImage('pango:'.$markup);

            $x = (int) round(((float) $settings['x'] * $width) - $textImage->getImageWidth());
            $y = (int) round(((float) $settings['y'] * $height) - ($textImage->getImageHeight() / 2));
            if (! $canvas->compositeImage($textImage, constant('Imagick::COMPOSITE_OVER'), $x, $y)) {
                throw new RuntimeException('Unable to draw a guest name on the invitation.');
            }
        } finally {
            $textImage->clear();
            $textImage->destroy();
        }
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
