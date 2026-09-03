<?php

declare(strict_types=1);

namespace DearMenu\Modules\QRCode;

/**
 * QR Code Generator Interface.
 *
 * Strategy pattern: allows swapping between client-side JS rendering
 * and server-side PHP generation without changing controllers.
 */
interface QRCodeGeneratorInterface
{
    /**
     * Generate QR code as a raw PNG binary string.
     *
     * @param string $data      The data to encode (URL, text, etc.)
     * @param int    $size      Width/height in pixels
     * @param string $foreColor Hex color without # (e.g. "722F37")
     * @param string $bgColor   Hex color without # (e.g. "FFFFFF")
     * @return string  Raw PNG binary data
     */
    public function generatePng(
        string $data,
        int    $size = 300,
        string $foreColor = '000000',
        string $bgColor   = 'FFFFFF'
    ): string;

    /**
     * Generate QR code as an SVG string.
     */
    public function generateSvg(
        string $data,
        int    $size = 300,
        string $foreColor = '000000',
        string $bgColor   = 'FFFFFF'
    ): string;

    /**
     * Generate a data URI for inline HTML embedding.
     */
    public function dataUri(
        string $data,
        int    $size = 300,
        string $foreColor = '000000',
        string $bgColor   = 'FFFFFF'
    ): string;
}
