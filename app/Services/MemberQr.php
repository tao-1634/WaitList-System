<?php

namespace App\Services;

use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/**
 * 会員証QRコードを作る。
 * QRの中身は users.qr_token（ランダムな文字列）だけ。ニックネームなどの情報は入れない。
 */
class MemberQr
{
    public function svg(User $user): string
    {
        $renderer = new ImageRenderer(new RendererStyle(240, 2), new SvgImageBackEnd);
        $svg = (new Writer($renderer))->writeString($user->qr_token);

        // HTMLの中に直接埋め込むので、先頭の <?xml ... > 宣言は取り除く
        return trim(preg_replace('/^<\?xml[^>]*\?>/', '', $svg));
    }
}
