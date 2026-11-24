<?php

namespace App\Services;

use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/**
 * QRコード（SVG画像）を作る。
 *   - 会員証QR … 中身は users.qr_token（ランダムな文字列）だけ。ニックネームなどの情報は入れない。
 *   - 同行者用QR … 中身は、同行者として参加する画面のURL（ランダムな文字列入り）。
 */
class MemberQr
{
    public function svg(User $user): string
    {
        return $this->forText($user->qr_token);
    }

    public function forText(string $text): string
    {
        $renderer = new ImageRenderer(new RendererStyle(240, 2), new SvgImageBackEnd);
        $svg = (new Writer($renderer))->writeString($text);

        // HTMLの中に直接埋め込むので、先頭の <?xml ... > 宣言は取り除く
        return trim(preg_replace('/^<\?xml[^>]*\?>/', '', $svg));
    }
}
