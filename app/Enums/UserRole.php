<?php

namespace App\Enums;

/**
 * アカウントの種類。
 * いまはスタッフ共用アカウント1つの運用だが、staff のアカウントを増やせば個人別にもできる。
 */
enum UserRole: string
{
    case Guest = 'guest';   // 参加者
    case Staff = 'staff';   // 店舗スタッフ
}
