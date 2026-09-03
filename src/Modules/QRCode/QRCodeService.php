<?php

declare(strict_types=1);

namespace DearMenu\Modules\QRCode;

/**
 * QRCode Service – Orchestrates QR code generation.
 *
 * Uses the interface to swap between client-side and server-side rendering.
 */
final class QRCodeService
{
    private QRCodeGeneratorInterface $generator;
    private string $baseUrl;

    public function __construct(?QRCodeGeneratorInterface $generator = null)
    {
        $this->generator = $generator ?? new ClientSideQRGenerator();

        $cfg = require dirname(__DIR__, 3) . '/config/app.php';
        $this->baseUrl = $cfg['base_url'];
    }

    /**
     * Get the QR URL for a restaurant's main menu.
     */
    public function getMainUrl(string $slug): string
    {
        return $this->baseUrl . '/' . $slug;
    }

    /**
     * Get the QR URL for a specific table.
     */
    public function getTableUrl(string $slug, int $tableNumber): string
    {
        return $this->baseUrl . '/' . $slug . '?table=' . $tableNumber;
    }

    /**
     * Generate the QR script for the main restaurant QR code.
     */
    public function renderMainQrScript(string $slug, string $targetId, int $size = 220, string $color = '000000'): string
    {
        if ($this->generator instanceof ClientSideQRGenerator) {
            return $this->generator->generateScript(
                $targetId,
                $this->getMainUrl($slug),
                $size,
                $color
            );
        }

        return '';
    }

    /**
     * Generate scripts for all table QR codes.
     */
    public function renderTableQrScripts(string $slug, int $tableCount, string $targetClass = 'table-qr', string $color = '000000'): string
    {
        if ($this->generator instanceof ClientSideQRGenerator) {
            return $this->generator->generateTableScripts(
                $this->getMainUrl($slug),
                $tableCount,
                $targetClass,
                $color
            );
        }

        return '';
    }

    /**
     * Strip hex prefix from a color string.
     */
    public function stripHash(string $color): string
    {
        return ltrim($color, '#');
    }
}
