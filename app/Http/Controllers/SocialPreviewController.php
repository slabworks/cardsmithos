<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

class SocialPreviewController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $section = $request->string('section')->toString();
        $title = $request->string('title')->toString();
        $detail = $request->string('detail')->toString();
        $canvas = imagecreatetruecolor(1200, 630);
        $paper = 0xF8F9F6;
        $ink = 0x172422;
        $accent = 0x1E6552;
        imagefill($canvas, 0, 0, $paper);
        imagefilledrectangle($canvas, 0, 0, 19, 630, $accent);
        $regular = base_path('vendor/dompdf/dompdf/lib/fonts/DejaVuSans.ttf');
        $bold = base_path('vendor/dompdf/dompdf/lib/fonts/DejaVuSans-Bold.ttf');
        $mark = imagecreatefrompng(public_path('apple-touch-icon.png'));
        if ($mark !== false) {
            imagecopyresampled($canvas, $mark, 72, 48, 0, 0, 66, 66, imagesx($mark), imagesy($mark));
        }
        imagettftext($canvas, 24, 0, 156, 92, $ink, $bold, config()->string('app.name'));
        imagettftext($canvas, 22, 0, 72, 195, $accent, $regular, $section);
        $lines = $this->lines($title, $bold, 44, 3);
        foreach ($lines as $index => $line) {
            imagettftext($canvas, 44, 0, 72, 285 + $index * 74, $ink, $bold, $line);
        }
        imagefilledrectangle($canvas, 72, 475, 1128, 477, $accent);
        foreach ($this->lines($detail, $regular, 22, 2) as $index => $line) {
            imagettftext($canvas, 22, 0, 72, 534 + $index * 40, $ink, $regular, $line);
        }
        ob_start();
        imagepng($canvas);
        $bytes = ob_get_clean();

        return response($bytes, 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'public, max-age=86400']);
    }

    /** @return list<string> */
    private function lines(string $text, string $font, int $size, int $limit): array
    {
        $lines = [];
        $remaining = Str::squish($text);
        while ($remaining !== '' && count($lines) < $limit) {
            $line = $remaining;
            while (mb_strlen($line) > 1 && (imagettfbbox($size, 0, $font, $line)[2] ?? 0) > 1040) {
                $line = mb_substr($line, 0, -1);
            }
            if ($line !== $remaining) {
                $space = mb_strrpos($line, ' ');
                if ($space !== false && $space > 0) {
                    $line = mb_substr($line, 0, $space);
                }
            }
            $remaining = ltrim(mb_substr($remaining, mb_strlen($line)));
            $lines[] = $remaining !== '' && count($lines) === $limit - 1 ? rtrim($line).'…' : $line;
        }

        return $lines;
    }
}
