<?php

declare(strict_types=1);

namespace DearMenu\Modules\QRCode;

/**
 * Client-side QR Code Generator.
 *
 * Generates HTML/JS that renders QR codes via qrcode.js in the browser.
 * Zero server-side processing – ideal for CDN-cached pages.
 */
final class ClientSideQRGenerator implements QRCodeGeneratorInterface
{
    /**
     * Not applicable for client-side – returns empty string.
     * Use generateScript() instead for actual rendering.
     */
    public function generatePng(
        string $data,
        int    $size = 300,
        string $foreColor = '000000',
        string $bgColor   = 'FFFFFF'
    ): string {
        return '';
    }

    /**
     * Not applicable for client-side.
     */
    public function generateSvg(
        string $data,
        int    $size = 300,
        string $foreColor = '000000',
        string $bgColor   = 'FFFFFF'
    ): string {
        return '';
    }

    /**
     * Not applicable for client-side.
     */
    public function dataUri(
        string $data,
        int    $size = 300,
        string $foreColor = '000000',
        string $bgColor   = 'FFFFFF'
    ): string {
        return '';
    }

    /**
     * Generate a <script> block that creates a QR code in a target element.
     *
     * @param string $targetId  The DOM element ID to render into
     * @param string $data      The URL/data to encode
     * @param int    $size      Pixel size
     * @param string $foreColor Hex without #
     */
    public function generateScript(string $targetId, string $data, int $size = 300, string $foreColor = '000000'): string
    {
        $dataJson   = json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP);
        $sizeJson   = json_encode($size);
        $colorJson  = json_encode('#' . $foreColor);

        return <<<HTML
        <script>
        (function(){
            var el = document.getElementById('{$targetId}');
            if (!el) return;
            new QRCode(el, {
                text: {$dataJson},
                width: {$sizeJson},
                height: {$sizeJson},
                colorDark: {$colorJson},
                colorLight: '#FFFFFF',
                correctLevel: QRCode.CorrectLevel.H
            });
        })();
        </script>
        HTML;
    }

    /**
     * Generate multiple QR codes for table URLs.
     *
     * @param string $baseUrl   Restaurant menu URL
     * @param int    $tableCount Number of tables
     * @param string $targetClass CSS class for QR containers
     * @param string $foreColor Hex without #
     */
    public function generateTableScripts(
        string $baseUrl,
        int    $tableCount,
        string $targetClass = 'table-qr',
        string $foreColor   = '000000'
    ): string {
        $html = '<script>(function(){' . "\n";
        $html .= "var base=" . json_encode($baseUrl) . ";\n";
        $html .= "var color='#{$foreColor}';\n";
        $html .= "var els=document.querySelectorAll('.{$targetClass}');\n";
        $html .= "els.forEach(function(el,i){\n";
        $html .= "  new QRCode(el,{text:base+'?table='+(i+1),width:120,height:120,colorDark:color,colorLight:'#FFFFFF',correctLevel:QRCode.CorrectLevel.M});\n";
        $html .= "});\n";
        $html .= '})();</script>';

        return $html;
    }
}
